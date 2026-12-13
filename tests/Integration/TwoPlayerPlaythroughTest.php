<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\StateType;
use Bga\GameFramework\UserException;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\PlaythroughChecker;
use MinimumJourneyTests\Support\Framework\RandomHumans;
use MinimumJourneyTests\Support\Schema;
use MinimumJourneyTests\Support\SeededRandom;

/**
 * 2 人用ルール（人 2 人 + AI）の通しのテスト（仕様書 020 §10、I-36）。ゲームの準備（setupNewGame）から最終得点（状態 60）まで、
 * 同じ種で多数のゲームを最後まで流す。
 *
 * 【どこまでが本物か】
 * - 本物: `Game`（setupNewGame・getAllDatas・getGameProgression・mj*）と、`States/*.php` の全部の状態クラス
 *   （onEnteringState・getArgs・act*・遷移の宣言）、`Flow/*`・`Data/*`・`Ai/*`・`Setup/*`・`Stats/*`、MariaDB の実テーブル（dbmodel.sql）。
 * - 代用品（tests/Support/Bga/・tests/Support/Framework/）: BGA のフレームワークそのもの（Table・GameState・StateType・属性・通知・
 *   gamestate の状態機械・得点・統計・globals・DB の口・bga_rand）。本物の動きを勝手に緩めない作りで、StateMachine の説明に詳しく書いた。
 * - 置き換えは無い（Flow/ を直接呼ぶ運転役は使っていない）。
 * - 人 2 人の操作: 状態クラスの getArgs（本物がクライアントに送る値）から「その時点で許される操作」を作り、種を固定した乱数で選び、
 *   本物の act* を StateMachine::act 経由で呼ぶ（RandomHumans）。
 * - 見張り: PlaythroughChecker が状態に入る直前ごとに、カードの総数・置き場所の不変条件、AI のダイスと探査の規則を確かめる。
 *
 * 【本物とのずれ（把握している範囲）】タイマー・undo は扱わない（離脱は StateMachine::zombie で 1 人ずつ呼べる。通しのゲームでは呼ばない）。setPlayersMultiactive に空の配列を渡したときの
 * 即時遷移は記憶による（公式ドキュメントでは確かめられていない）。行の値は本物と同じく文字列で返す。
 */
final class TwoPlayerPlaythroughTest extends DatabaseTestCase
{
    private const TWO_PLAYER_GAMES = 100;
    private const OTHER_GAMES_EACH = 3;
    private const FIRST_PLAYER_ID = 2400001;

    /** @var array<string, int> */
    private static array $totals = [];

    /** @var array<string, int> */
    private static array $stateEntries = [];

    /** @var array<string, int> */
    private static array $actions = [];

    /** @var list<string> */
    private static array $digests = [];

    /** @var list<string> `player_score_aux` を除いたハッシュ（同点処理の符号化を直した前後で、ほかが変わらないことの確かめ。I-46a） */
    private static array $digestsNoAux = [];

    private int $rounds = 0;

    protected function setUp(): void
    {
        parent::setUp();
        self::$totals = [];
        self::$stateEntries = [];
        self::$actions = [];
        self::$digests = [];
        self::$digestsNoAux = [];
    }

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    public function testHundredTwoPlayerGamesRunFromSetupToTheFinalScoring(): void
    {
        $started = microtime(true);
        $rounds = [];
        for ($seed = 1; $seed <= self::TWO_PLAYER_GAMES; $seed++) {
            $this->play($seed, 2);
            $rounds[] = $this->rounds;
        }
        $elapsed = microtime(true) - $started;

        // 規則の検査が実際に働いたこと（通らなかった規則があれば、運転役の選び方が偏っているので気づけるようにする）
        self::assertSame(self::TWO_PLAYER_GAMES, self::$totals['games_with_ai'] ?? 0);
        foreach (
            ['ai_rolls', 'ai_roll_draw', 'ai_roll_stop', 'ai_roll_empty_rig', 'ai_no_roll_finished', 'ai_no_roll_forced', 'ai_explore_unknown',
            'ai_explore_row', 'ai_explore_deckTop', 'ai_explore_none'] as $key
        ) {
            self::assertGreaterThan(0, self::$totals[$key] ?? 0, "rule check never exercised: $key");
        }
        self::assertGreaterThan(0, self::$totals['both_lost'] ?? 0, 'no game ended with both humans losing to the AI');

        // AI の強制の効果の 7 枚と 145 が、AI の持ち物として一度ずつは解決された（ドロー時の 105・108・110・152 と 145 は解決済みの行で、
        // 獲得時の 107・136・155 は AI の獲得で数える。個別の動きは Ai*Test が確かめる）
        foreach ([105, 108, 110, 152, 145] as $no) {
            self::assertGreaterThan(0, self::$totals["ai_resolved_$no"] ?? 0, "the AI never resolved card $no");
        }
        foreach ([107, 136, 155] as $no) {
            self::assertGreaterThan(0, self::$totals["ai_acquired_$no"] ?? 0, "the AI never gained card $no");
        }

        // 状態の網羅: 毎ゲーム必ず通る状態は必須。割り込みの状態（特定のカードが要る）は、通らなかったものを報告に出す
        $all = [];
        foreach ($this->newGame(2, [])->gamestate->states() as $state) {
            $all[] = (new \ReflectionClass($state))->getShortName();
        }
        foreach (
            ['RoundStart', 'PrepStepStart', 'PrepChoice', 'PrepLock', 'PrepReveal', 'DrawResolve', 'ExploreStart', 'ExploreTurnStart',
            'ExploreAiTurn', 'ExploreChoose', 'AcquireDispatch', 'ExploreTurnEnd', 'ReturnAmulet', 'ReturnShuffle', 'ReturnRefill',
            'FinalScoring'] as $required
        ) {
            self::assertArrayHasKey($required, self::$stateEntries, "$required was never entered");
        }
        $unreached = array_values(array_diff($all, array_keys(self::$stateEntries)));

        if (getenv('MJ_PLAYTHROUGH_REPORT') !== false) {
            ksort(self::$totals);
            ksort(self::$stateEntries);
            ksort(self::$actions);
            fwrite(STDERR, sprintf(
                "\n[playthrough] %d games, %.1f s, rounds min/avg/max = %d/%.1f/%d\n",
                self::TWO_PLAYER_GAMES,
                $elapsed,
                min($rounds),
                array_sum($rounds) / count($rounds),
                max($rounds),
            ));
            fwrite(STDERR, '[totals] ' . json_encode(self::$totals) . "\n");
            fwrite(STDERR, '[states] ' . json_encode(self::$stateEntries) . "\n");
            fwrite(STDERR, '[unreached states] ' . implode(',', $unreached) . "\n");
            fwrite(STDERR, '[actions] ' . json_encode(self::$actions) . "\n");
            fwrite(STDERR, '[digest] ' . md5(implode(',', self::$digests)) . "\n");
            fwrite(STDERR, '[digest-no-aux] ' . md5(implode(',', self::$digestsNoAux)) . "\n");
        }
    }

    public function testThreeAndFourPlayerGamesRunWithoutTheAiAndWithoutTouchingPlayerextra(): void
    {
        foreach ([3, 4] as $humans) {
            for ($i = 1; $i <= self::OTHER_GAMES_EACH; $i++) {
                $this->play(5000 + $humans * 100 + $i, $humans);
            }
        }
        self::assertSame(0, self::$totals['games_with_ai'] ?? 0);
        self::assertSame(0, self::$totals['ai_rolls'] ?? 0);
        if (getenv('MJ_PLAYTHROUGH_REPORT') !== false) {
            fwrite(STDERR, '[digest 3-4 players] ' . md5(implode(',', self::$digests)) . "\n");
            fwrite(STDERR, '[digest-no-aux 3-4 players] ' . md5(implode(',', self::$digestsNoAux)) . "\n");
        }
    }

    public function testTheForcedAiCardsAreMappedToTheRightCardTypes(): void
    {
        // 検査役が使う「改訂版の番号 => typeId」の対応（017 の対応表）
        self::assertSame(
            [105 => CardKey::RobotArm, 107 => CardKey::ColonyCamp, 108 => CardKey::LaserSight, 110 => CardKey::LeanDevManual,
                136 => CardKey::DustVacuum, 152 => CardKey::ScalesOfFate, 155 => CardKey::BlackHoleGenerator],
            array_map(
                static fn(int $typeId): CardKey => CardKey::tryFromTypeId($typeId) ?? throw new \LogicException("no card for $typeId"),
                PlaythroughChecker::FORCED_CARDS,
            ),
        );
        self::assertSame(CardKey::RunawayTeleportPod->typeId(), 43);
    }

    public function testTheGameInfoOffersTwoToSixPlayers(): void
    {
        // I-36 で 2 人のテーブルを作れるようにし（020 §8）、I-49 で 5〜6 人も作れるようにした（021 §12-2）
        $info = $this->newGame(2, [])->getGameinfos();
        self::assertSame([2, 3, 4, 5, 6], $info['players']);
        self::assertSame(3, $info['suggest_player_number']);
        self::assertNull($info['not_recommend_player_number']);
        self::assertFalse($info['losers_not_ranked']);
    }

    // ---- 代用品が本物の BGA と同じように厳しいことの確認 ----

    public function testTheStateMachineRejectsWhatTheRealFrameworkRejects(): void
    {
        $game = $this->newGame(2, [self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + 1]);
        $machine = $game->gamestate;
        $machine->start($game->frameworkSetup($this->playersFor([self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + 1]), []));
        // 最初の人の選択を待つ状態（PrepChoice）で止まっている
        self::assertSame('PrepChoice', (new \ReflectionClass($machine->current()))->getShortName());
        self::assertSame(StateType::MULTIPLE_ACTIVE_PLAYER, $machine->current()->frameworkType());
        self::assertSame([self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + 1], $machine->activePlayers);

        // AI（player テーブルにいない）はアクティブにできない
        try {
            $game->mjChangeActivePlayer(AiSeat::ID);
            self::fail('the AI must not become the active player');
        } catch (\LogicException $e) {
            self::assertStringContainsString('AI seat', $e->getMessage());
        }
        // 存在しないアクション・不正な引数
        $this->expectFailure(fn() => $machine->act(self::FIRST_PLAYER_ID, 'getArgs'));
        $this->expectFailure(fn() => $machine->act(self::FIRST_PLAYER_ID, 'actSelectPrep', ['choice' => 'draw', 'extra' => 1]));
        $this->expectFailure(fn() => $machine->act(self::FIRST_PLAYER_ID, 'actSelectPrep', []));
        $this->expectFailure(fn() => $machine->act(self::FIRST_PLAYER_ID, 'actSelectPrep', ['choice' => 7]));
        // 選び終えた人は非アクティブ。CheckAction(false) の actSelectPrep は変更できるが、ほかの状態のアクションは呼べない
        $machine->act(self::FIRST_PLAYER_ID, 'actSelectPrep', ['choice' => 'stop']);
        self::assertSame([self::FIRST_PLAYER_ID + 1], $machine->activePlayers);
        $method = new \ReflectionMethod($machine->current(), 'actSelectPrep');
        self::assertFalse($method->getAttributes(CheckAction::class)[0]->newInstance()->enabled);
        // CheckAction(false) の actSelectPrep は、ゲームが自分で呼んだ人を検証する。AI は選択者ではないので、ゲームが断る
        try {
            $machine->act(AiSeat::ID, 'actSelectPrep', ['choice' => 'draw']);
            self::fail('the AI must not be able to select in the prep phase');
        } catch (UserException) {
            self::assertTrue(true);
        }
    }

    // ---- 運転 ----

    /**
     * 1 ゲームを最後まで流し、集計に足す。失敗したら、種と直近の状態を添えて例外にする。
     */
    private function play(int $seed, int $humanCount): void
    {
        $ids = range(self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + $humanCount - 1);
        $rng = new SeededRandom($seed * 7 + 3);
        $options = [100 => $rng(1, 2), 101 => $rng(1, 2), 102 => $rng(1, 2)];
        $game = $this->newGame($humanCount, $ids, $seed, $options);
        $machine = $game->gamestate;

        // BGA は exception_on_warning: true（gameinfos）。警告・注意・非推奨は例外にする
        $previous = set_error_handler(static function (int $no, string $message, string $file, int $line): bool {
            throw new \ErrorException($message, 0, $no, $file, $line);
        });
        $checker = new PlaythroughChecker($game, $machine, $this->db, $ids, $humanCount === 2);
        $humans = new RandomHumans(
            $machine,
            $rng,
            $ids,
            fn(int $playerId): int => (int) $this->db->value("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'prep' AND `card_location_arg` = $playerId"),
        );
        try {
            $initial = $game->frameworkSetup($this->playersFor($ids), $options);
            $checker->start();
            $machine->beforeEnter = $checker->onEnter(...);
            $machine->start($initial);
            $moves = 0;
            while (!$machine->hasEnded()) {
                if (++$moves > 20000) {
                    throw new \LogicException('too many human moves: the game does not end');
                }
                $humans->move();
            }
            $checker->finish();
            if ($humanCount !== 2) {
                foreach (Environment::$sqlLog as $sql) {
                    if (str_contains($sql, 'playerextra')) {
                        throw new \LogicException("$humanCount players: SQL touched playerextra: $sql");
                    }
                }
            }
            if (($machine->entryCounts['FinalScoring'] ?? 0) !== 1) {
                throw new \LogicException('FinalScoring was not entered exactly once');
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException(sprintf(
                "[seed %d, %d humans] %s\nrecent states: %s",
                $seed,
                $humanCount,
                $e->getMessage(),
                implode(' > ', $machine->recent),
            ), 0, $e);
        } finally {
            restore_error_handler();
            unset($previous);
        }

        $this->rounds = $machine->entryCounts['RoundStart'] ?? 0;
        // 挙動が変わっていないことの確かめ用: 全通知と最後のカード・プレイヤーの表を、ゲームごとにハッシュして連ねる
        $notifyJson = json_encode($game->bga->notify->log, JSON_THROW_ON_ERROR);
        $cardsJson = json_encode($this->db->rows('SELECT * FROM `card` ORDER BY `card_id`'), JSON_THROW_ON_ERROR);
        // 席ごとの値は player の追加列から seat_values に移した（I-41b）。ハッシュは同じ入力（player の列に 4 つの値を続けた行）から作る
        $playerRows = $this->db->rows(
            'SELECT p.*, s.`prep_finished`, s.`prep_choice`, s.`is_halved`, s.`explore_output` '
            . 'FROM `player` p JOIN `seat_values` s ON s.`player_id` = p.`player_id` ORDER BY p.`player_id`',
        );
        self::$digests[] = md5($notifyJson . $cardsJson . json_encode($playerRows, JSON_THROW_ON_ERROR));
        $withoutAux = array_map(static function (array $row): array {
            unset($row['player_score_aux']);
            return $row;
        }, $playerRows);
        self::$digestsNoAux[] = md5($notifyJson . $cardsJson . json_encode($withoutAux, JSON_THROW_ON_ERROR));
        foreach ($checker->counters as $key => $n) {
            self::$totals[$key] = (self::$totals[$key] ?? 0) + $n;
        }
        foreach ($machine->entryCounts as $name => $n) {
            self::$stateEntries[$name] = (self::$stateEntries[$name] ?? 0) + $n;
        }
        foreach ($humans->actionCounts as $name => $n) {
            self::$actions[$name] = (self::$actions[$name] ?? 0) + $n;
        }
    }

    /**
     * @param list<int> $ids
     * @param array<int, int|null> $options
     */
    private function newGame(int $humanCount, array $ids, int $seed = 1, array $options = []): Game
    {
        Schema::reset($this->db);
        if ($humanCount !== 2) {
            // 3〜4 人のテーブルは playerextra を持たない（進行中の古いテーブルと同じ）。触れたら SQL がエラーになる
            $this->db->execute('DROP TABLE `playerextra`');
        }
        // 1 ゲームを 1 つのトランザクションに入れる（文ごとの書き込みの待ちをなくして速くする。DDL のあとに始める）
        $this->db->execute('START TRANSACTION');
        GameRandom::seed($seed);
        Environment::reset($this->db, $options, $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        return $game;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{player_name: string}>
     */
    private function playersFor(array $ids): array
    {
        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'Player' . $id];
        }
        return $players;
    }

    private function expectFailure(\Closure $call): void
    {
        try {
            $call();
        } catch (\LogicException) {
            return;
        }
        self::fail('the state machine accepted an action the real framework would reject');
    }
}
