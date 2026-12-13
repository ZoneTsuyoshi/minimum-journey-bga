<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\GameFramework\StateType;
use Bga\Games\MinimumJourney\Flow\DisposeEffects;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\CardSet;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\PlaythroughChecker;
use MinimumJourneyTests\Support\Framework\RandomHumans;
use MinimumJourneyTests\Support\Framework\StateMachine;
use MinimumJourneyTests\Support\Schema;
use MinimumJourneyTests\Support\SeededRandom;

/**
 * ABYSS を入れたゲームの通しのテスト（021 §14-1。I-48）。`TwoPlayerPlaythroughTest`（5B）と同じ作りで、準備（setupNewGame）から
 * 最終得点（状態 60）まで、本物の `Game` と `States/*.php` の全部の状態クラスを、BGA の代用品（`tests/Support/Bga/`・`tests/Support/Framework/`）の上で流す。
 * 人の操作は `RandomHumans`（種を固定した乱数）、見張りは `PlaythroughChecker`。
 *
 * 組み合わせ: 2 人 + AI・3 人・4 人 × コスト 10（104）あり／なし × 選び方（105）2 通り、5・6 人（コスト 10・ABYSS は常にあり）× 選び方 2 通り。
 * ゲームオプション 103〜106 は `Environment::$options` に入れる（テストの土台が `GameSetup::$abyssOptionsDefined` を true にする。021 §7-5）。
 *
 * 通しの中に混ぜるもの:
 * - ゾンビ: 種が 5 の倍数のゲームでは、最後の人が 3〜8 ラウンドの間だけ離脱した人になり、その人の番が来るたびに `StateMachine::zombie` を呼ぶ。
 * - 再読み込み: 一定の手数ごとに、`getAllDatas` を 2 回（同じ値になる）、状態の `getArgs` を前後で（変わらない）呼び直す。
 *
 * 数えるもの（`MJ_PLAYTHROUGH_REPORT=1` のとき標準エラーに出す）: ABYSS の状態への入場数、状態 27 の要求の種類と `prompt`、ABYSS のカードごとの効果の観測数
 * （効果の解決の列 `effect_queue` から外れた回数・選択の要求の発動元・通知の発動元）、ゲームのハッシュ（`[digest abyss …]`）。
 * `MJ_ABYSS_SEEDS` に整数を入れると、組み合わせごとの種の数をその数に変える（既定は {@see self::DEFAULT_SEEDS}）。
 */
final class AbyssPlaythroughTest extends DatabaseTestCase
{
    private const FIRST_PLAYER_ID = 2480001;
    /** 2 人 + AI・3 人・4 人の、組み合わせ（コスト 10 × 選び方 = 4 通り）ごとの種の既定の数 */
    private const DEFAULT_SEEDS = 5;
    /** 5・6 人の、人数と選び方ごとの種の数 */
    private const LARGE_SEEDS = 2;
    /** 2 人 + AI は、AI の席が絡む動き（強制の効果・整備場の「いちばん左」）が多いので、組み合わせごとの種を増やす */
    private const EXTRA_AI_SEEDS = 3;
    /** 状態 27 の選択で、動かす量を抑える確率（%）。無作為に除外すると山札が空になりゲームが終わらない（RandomHumans の $frugalPercent） */
    private const FRUGAL_PERCENT = 90;
    /** これ以上ラウンドが続くゲームは「進まなくなった」として失敗にする（通常は 20 ラウンド前後で終わる） */
    private const MAX_ROUNDS = 150;
    /** 離脱した人（種が 5 の倍数のゲームの最後の人）が離脱している間のラウンド。ずっと離脱したままだと、ほかの人が 1 人でドローして毎回準備失敗になり、ゲームが終わらなくなる */
    private const ZOMBIE_FIRST_ROUND = 3;
    private const ZOMBIE_LAST_ROUND = 8;

    /** ABYSS の状態（名前 => 状態 ID。021 §13-1） */
    private const ABYSS_STATES = [
        'PrepSwitchChoice' => 25,
        'DrawSwitchChoice' => 26,
        'EffectChoice' => 27,
        'PrepChoiceLateMulti' => 28,
        'ReturnStart' => 54,
        'ReturnLate' => 55,
    ];

    /** @var array<string, int> */
    private static array $stateEntries = [];
    /** @var array<string, int> 状態 27 の要求の種類 => 回数 */
    private static array $requestTypes = [];
    /** @var array<string, int> 状態 27 の prompt => 回数 */
    private static array $prompts = [];
    /** @var array<string, array<string, int>> 印刷の ID（A1NN）=> 観測の種類 => 回数 */
    private static array $cardSeen = [];
    /** @var list<string> */
    private static array $digests = [];
    /** @var list<string> */
    private static array $digestsNoAux = [];
    /** @var array<string, array{games: int, ended: int, min: int, max: int, sum: int}> */
    private static array $combos = [];
    /** @var array<string, int> */
    private static array $misc = [];
    private static float $elapsed = 0.0;

    public static function setUpBeforeClass(): void
    {
        self::$stateEntries = [];
        self::$requestTypes = [];
        self::$prompts = [];
        self::$cardSeen = [];
        self::$digests = [];
        self::$digestsNoAux = [];
        self::$combos = [];
        self::$misc = [];
        self::$elapsed = 0.0;
    }

    protected function tearDown(): void
    {
        try {
            $this->db->execute('ROLLBACK');
        } catch (\Throwable) {
        }
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    public function testTwoHumansWithTheAiRunFromSetupToTheFinalScoring(): void
    {
        $this->playCombos(2, 1000, self::seedsPerCombo() + self::EXTRA_AI_SEEDS);
        self::assertSame((self::seedsPerCombo() + self::EXTRA_AI_SEEDS) * 4, self::$misc['abyss_games_with_ai'] ?? 0);
    }

    public function testThreeHumansRunFromSetupToTheFinalScoring(): void
    {
        $this->playCombos(3, 2000, self::seedsPerCombo());
    }

    public function testFourHumansRunFromSetupToTheFinalScoring(): void
    {
        $this->playCombos(4, 3000, self::seedsPerCombo());
    }

    public function testFiveAndSixHumansRunFromSetupToTheFinalScoring(): void
    {
        $started = microtime(true);
        foreach ([5, 6] as $humans) {
            foreach ([1, 2] as $selection) {
                for ($i = 1; $i <= self::LARGE_SEEDS; $i++) {
                    $this->play(4000 + $humans * 100 + $selection * 10 + $i, $humans, 2, $selection);
                }
            }
        }
        self::$elapsed += microtime(true) - $started;
        self::assertSame(self::LARGE_SEEDS * 4, self::$combos['5-6 players']['ended'] ?? 0);
    }

    /**
     * 後選びが 2 人以上（状態 28 PrepChoiceLateMulti）は、無作為なゲームではほぼ起きない（A150 はコスト 10 のカードで、整備場にあり、同時に別の後選びが要る）。
     * そこで準備の直後に、探査場のカード 2 枚を A150（カイロスグラス）に書き換えて 2 人の整備場に置き、毎ラウンド状態 28 を通るゲームを最後まで流す。
     * 書き換えるのは card_no だけで、カードの総数・置き場所の不変条件は変わらない。
     */
    public function testGamesWithTwoLateChoosersEveryRoundReachStateTwentyEightAndEnd(): void
    {
        $started = microtime(true);
        foreach ([6001, 6002, 6003] as $seed) {
            $this->play($seed, 3, 2, $seed % 2 === 0 ? 2 : 1, function (array $ids): void {
                $rows = $this->db->rows("SELECT `card_id` FROM `card` WHERE `card_location` IN ('row', 'explore_deck') AND `card_no` >= 1000 ORDER BY `card_id` LIMIT 2");
                self::assertCount(2, $rows);
                foreach ($rows as $i => $row) {
                    $this->db->execute(
                        'UPDATE `card` SET `card_no` = ' . CardKey::KairosGlass->typeId() . ', `card_art` = 0, `card_location` = \'dock\', `card_location_arg` = ' . $ids[$i]
                        . ', `card_order` = 1, `card_sideways` = 0 WHERE `card_id` = ' . (int) $row['card_id'],
                    );
                }
            }, 'late choosers (A150 x2)');
        }
        self::$elapsed += microtime(true) - $started;
        self::assertGreaterThan(0, self::$stateEntries['PrepChoiceLateMulti'] ?? 0);
    }

    /**
     * 全部の通しのあとの集計。ABYSS の状態・要求の種類が一度は通ったことを確かめ、通らなかったものを報告に出す。
     */
    public function testEveryAbyssStateAndRequestKindWasReached(): void
    {
        if (getenv('MJ_PLAYTHROUGH_REPORT') !== false) {
            ksort(self::$stateEntries);
            ksort(self::$requestTypes);
            ksort(self::$prompts);
            ksort(self::$misc);
            ksort(self::$combos);
            fwrite(STDERR, sprintf("\n[abyss playthrough] %.1f s (games of this class)\n", self::$elapsed));
            foreach (self::$combos as $name => $c) {
                fwrite(STDERR, sprintf(
                    "[abyss combo] %s: %d games, %d ended, rounds min/avg/max = %d/%.1f/%d\n",
                    $name,
                    $c['games'],
                    $c['ended'],
                    $c['min'],
                    $c['sum'] / max(1, $c['games']),
                    $c['max'],
                ));
            }
            fwrite(STDERR, '[abyss states] ' . json_encode(self::$stateEntries) . "\n");
            fwrite(STDERR, '[abyss request types] ' . json_encode(self::$requestTypes) . "\n");
            fwrite(STDERR, '[abyss prompts] ' . json_encode(self::$prompts) . "\n");
            fwrite(STDERR, '[abyss misc] ' . json_encode(self::$misc) . "\n");
            $lines = [];
            $unseen = [];
            foreach (CardDefinitions::all(CardSet::Abyss) as $definition) {
                $seen = self::$cardSeen[$definition->printedId] ?? [];
                ksort($seen);
                $lines[] = sprintf('%s %s', $definition->printedId, $seen === [] ? '-' : json_encode($seen));
                if ($seen === []) {
                    $unseen[] = $definition->printedId;
                }
            }
            fwrite(STDERR, "[abyss cards]\n" . implode("\n", $lines) . "\n");
            fwrite(STDERR, '[abyss unseen cards] ' . implode(',', $unseen) . "\n");
            $allPrompts = [];
            foreach ((new \ReflectionClass(DisposeEffects::class))->getConstants() as $name => $value) {
                if (str_starts_with($name, 'PROMPT_') && is_string($value)) {
                    $allPrompts[] = $value;
                }
            }
            fwrite(STDERR, '[abyss unseen prompts] ' . implode(',', array_values(array_diff($allPrompts, array_keys(self::$prompts)))) . ' (of ' . count($allPrompts) . ")\n");
            fwrite(STDERR, '[digest abyss] ' . md5(implode(',', self::$digests)) . "\n");
            fwrite(STDERR, '[digest-no-aux abyss] ' . md5(implode(',', self::$digestsNoAux)) . "\n");
        }

        foreach (array_keys(self::ABYSS_STATES) as $name) {
            self::assertGreaterThan(0, self::$stateEntries[$name] ?? 0, "the ABYSS state $name was never entered");
        }
        foreach (['pick', 'assign', 'order', 'confirm'] as $type) {
            self::assertGreaterThan(0, self::$requestTypes[$type] ?? 0, "no EffectChoice request of type $type");
        }
        self::assertGreaterThan(0, self::$misc['zombie_calls'] ?? 0, 'no zombie call was exercised');
        self::assertGreaterThan(0, self::$misc['reload_checks'] ?? 0, 'no reload check was exercised');
        self::assertGreaterThan(0, self::$misc['games_with_cost10_end'] ?? 0, 'no game ended by the Cost 10 pile');
    }

    // ---- 運転 ----

    private static function seedsPerCombo(): int
    {
        $env = getenv('MJ_ABYSS_SEEDS');
        return $env !== false && ctype_digit($env) && (int) $env > 0 ? (int) $env : self::DEFAULT_SEEDS;
    }

    private function playCombos(int $humans, int $base, int $n): void
    {
        $started = microtime(true);
        foreach ([[1, 1], [1, 2], [2, 1], [2, 2]] as [$cost10, $selection]) {
            for ($i = 1; $i <= $n; $i++) {
                $this->play($base + $cost10 * 100 + $selection * 10 + $i, $humans, $cost10, $selection);
            }
        }
        self::$elapsed += microtime(true) - $started;
    }

    /**
     * 1 ゲームを最後まで流し、集計に足す。失敗したら、種と直近の状態を添えて例外にする。
     *
     * @param int $cost10Option 104（1 = なし、2 = あり。5〜6 人は常にあり）
     * @param int $selection 105（1 = 全部から、2 = ABYSS を優先）
     * @param (\Closure(list<int>): void)|null $tweak 準備の直後（見張りが始まる前）に、盤面を整える口（人の ID の並びを受ける）。カードの総数は変えない
     */
    private function play(int $seed, int $humanCount, int $cost10Option, int $selection, ?\Closure $tweak = null, string $comboName = ''): void
    {
        $ids = range(self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + $humanCount - 1);
        $rng = new SeededRandom($seed * 19 + $humanCount);
        $options = [100 => $rng(1, 2), 101 => $rng(1, 2), 102 => $rng(1, 2), 103 => 2, 104 => $cost10Option, 105 => $selection];
        if ($humanCount >= 5) {
            $options[106] = $rng(1, 2);
        }
        if (getenv('MJ_PLAYTHROUGH_VERBOSE') !== false) {
            fwrite(STDERR, sprintf("[abyss game] seed %d, %d humans, cost10 %d, selection %d, mem %d MB\n", $seed, $humanCount, $cost10Option, $selection, memory_get_usage() / 1048576));
            if (getenv('MJ_ONLY_SEED') !== false && (int) getenv('MJ_ONLY_SEED') !== $seed) {
                return;
            }
        }
        $zombie = $seed % 5 === 0 ? $ids[$humanCount - 1] : null;
        $withAi = $humanCount === 2;

        Schema::reset($this->db);
        if ($humanCount !== 2) {
            $this->db->execute('DROP TABLE `playerextra`');
        }
        $this->db->execute('START TRANSACTION');
        GameRandom::seed($seed);
        Environment::reset($this->db, $options, $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $machine = $game->gamestate;
        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'P' . $id];
        }

        $previous = set_error_handler(static function (int $no, string $message, string $file, int $line): bool {
            throw new \ErrorException($message, 0, $no, $file, $line);
        });
        $seenRequests = [];
        $local = ['zombie_calls' => 0, 'reload_checks' => 0];
        try {
            $checker = new PlaythroughChecker($game, $machine, $this->db, $ids, $withAi);
            $humans = new RandomHumans(
                $machine,
                $rng,
                $ids,
                fn(int $playerId): int => (int) $this->db->value("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'prep' AND `card_location_arg` = $playerId"),
                self::FRUGAL_PERCENT,
                static fn(): int => max(0, (($machine->entryCounts['RoundStart'] ?? 0) - 10) * 6),
            );
            $initial = $game->frameworkSetup($players, $options);
            self::assertTrue($game->globalValues->isAbyss());
            self::assertSame($humanCount >= 5 || $cost10Option === 2, $game->globalValues->isCost10());
            if ($tweak !== null) {
                $tweak($ids);
            }
            $checker->start();
            $machine->beforeEnter = function (\Bga\GameFramework\States\GameState $state) use ($checker, $game, $machine, $withAi, $humanCount): void {
                // 実行した SQL の記録は、3〜6 人で playerextra に触れていないかを見て、そのつど捨てる（長いゲームでメモリを使い切らないため）
                if (!$withAi) {
                    foreach (Environment::$sqlLog as $sql) {
                        if (str_contains($sql, 'playerextra')) {
                            throw new \LogicException("$humanCount players: SQL touched playerextra: $sql");
                        }
                    }
                }
                Environment::$sqlLog = [];
                // 止まらない自動の遷移（GAME 状態の巡回）は、通知が積み上がってメモリを使い切る前に、診断つきで失敗にする
                if (($machine->entryCounts['RoundStart'] ?? 0) > self::MAX_ROUNDS || count($game->bga->notify->log) > 60000) {
                    throw new \LogicException('the game does not end (rounds ' . ($machine->entryCounts['RoundStart'] ?? 0) . ')');
                }
                if (getenv('MJ_PLAYTHROUGH_VERBOSE') !== false && $machine->entries % 3000 === 0) {
                    fwrite(STDERR, sprintf("[entries %d] mem %d MB, notices %d, rounds %d: %s\n", $machine->entries, memory_get_usage() / 1048576, count($game->bga->notify->log), $machine->entryCounts['RoundStart'] ?? 0, implode(' > ', array_slice($machine->recent, -12))));
                }
                if ((new \ReflectionClass($state))->getShortName() === 'ExploreStart') {
                    // 探査力変動・コストの増減・探査開始時などの「常に働く効果」は、探査出力を決めるときに読まれる。準備場の表向きのカードと整備場のカードを数える
                    foreach (
                        Environment::db()->rows(
                            "SELECT `card_no`, `card_location` AS l, COUNT(*) AS n FROM `card` WHERE `card_no` BETWEEN 1000 AND 1099 "
                            . "AND ((`card_location` = 'prep' AND `card_sideways` = 0) OR `card_location` = 'dock') GROUP BY `card_no`, `card_location`",
                        ) as $row
                    ) {
                        $this->seeCard((int) $row['card_no'], 'in_' . $row['l'], (int) $row['n']);
                    }
                }
                $checker->onEnter($state);
            };
            $machine->start($initial);
            $moves = 0;
            while (!$machine->hasEnded()) {
                if (++$moves > 60000) {
                    throw new \LogicException('too many human moves: the game does not end');
                }
                if ($moves % 200 === 0 && count($game->bga->notify->log) > 30000) {
                    throw new \LogicException('too many notifications: the game does not end (rounds ' . ($machine->entryCounts['RoundStart'] ?? 0) . ')');
                }
                $round = $machine->entryCounts['RoundStart'] ?? 0;
                if ($zombie !== null && $round >= self::ZOMBIE_FIRST_ROUND && $round <= self::ZOMBIE_LAST_ROUND) {
                    $guard = 0;
                    while (!$machine->hasEnded() && $this->isWaiting($machine, $zombie)) {
                        if (++$guard > 200) {
                            throw new \LogicException('the zombie keeps waiting');
                        }
                        $machine->zombie($zombie);
                        $local['zombie_calls']++;
                    }
                    if ($machine->hasEnded()) {
                        break;
                    }
                }
                $this->observeRequests($machine, $seenRequests);
                if ($moves % 23 === 0) {
                    $this->reloadCheck($game, $machine, $ids, $moves);
                    $local['reload_checks']++;
                }
                $humans->move();
            }
            $checker->finish();
            if (($machine->entryCounts['FinalScoring'] ?? 0) !== 1) {
                throw new \LogicException('FinalScoring was not entered exactly once');
            }
            $this->checkEnd($game, $ids, $withAi, $cost10Option === 2 || $humanCount >= 5);
            $this->collectNotificationSources($game);
        } catch (\Throwable $e) {
            throw new \RuntimeException(sprintf(
                "[seed %d, %d humans, cost10 option %d, selection %d] %s\nrecent states: %s",
                $seed,
                $humanCount,
                $cost10Option,
                $selection,
                $e->getMessage(),
                implode(' > ', $machine->recent),
            ), 0, $e);
        } finally {
            restore_error_handler();
            unset($previous);
        }

        // 集計
        $rounds = $machine->entryCounts['RoundStart'] ?? 0;
        $name = $comboName !== '' ? $comboName : ($humanCount >= 5 ? '5-6 players' : sprintf('%d%s cost10 %s selection %d', $humanCount, $withAi ? '+AI' : '', $cost10Option === 2 ? 'on' : 'off', $selection));
        $c = self::$combos[$name] ?? ['games' => 0, 'ended' => 0, 'min' => PHP_INT_MAX, 'max' => 0, 'sum' => 0];
        $c['games']++;
        $c['ended'] += $machine->hasEnded() ? 1 : 0;
        $c['min'] = min($c['min'], $rounds);
        $c['max'] = max($c['max'], $rounds);
        $c['sum'] += $rounds;
        self::$combos[$name] = $c;
        foreach ($machine->entryCounts as $state => $n) {
            self::$stateEntries[$state] = (self::$stateEntries[$state] ?? 0) + $n;
        }
        foreach ($local as $key => $n) {
            self::$misc[$key] = (self::$misc[$key] ?? 0) + $n;
        }
        if ($withAi) {
            self::$misc['abyss_games_with_ai'] = (self::$misc['abyss_games_with_ai'] ?? 0) + 1;
        }
        if ($zombie !== null) {
            self::$misc['games_with_zombie'] = (self::$misc['games_with_zombie'] ?? 0) + 1;
        }
        if (($game->bga->tableStats->values['end_reason'] ?? null) === 3) {
            self::$misc['games_with_cost10_end'] = (self::$misc['games_with_cost10_end'] ?? 0) + 1;
        }
        $reason = 'end_reason_' . (string) ($game->bga->tableStats->values['end_reason'] ?? '?');
        self::$misc[$reason] = (self::$misc[$reason] ?? 0) + 1;
        foreach ($checker->counters as $key => $n) {
            self::$misc[$key] = (self::$misc[$key] ?? 0) + $n;
        }

        // 挙動が変わっていないことの確かめ用（5B と同じ作り）: 全通知と最後のカード・プレイヤーの表のハッシュ
        $notifyJson = json_encode($game->bga->notify->log, JSON_THROW_ON_ERROR);
        $cardsJson = json_encode($this->db->rows('SELECT * FROM `card` ORDER BY `card_id`'), JSON_THROW_ON_ERROR);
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
    }

    private function isWaiting(StateMachine $machine, int $playerId): bool
    {
        return match ($machine->current()->frameworkType()) {
            StateType::ACTIVE_PLAYER => $machine->activePlayerId === $playerId,
            StateType::MULTIPLE_ACTIVE_PLAYER => in_array($playerId, $machine->activePlayers, true),
            StateType::GAME => false,
        };
    }

    /**
     * 状態 27 の、人ごとの要求の種類・prompt・発動元のカードを数える（同じ状態への入場の同じ人の要求は 1 回）。
     *
     * @param array<string, true> $seen
     */
    private function observeRequests(StateMachine $machine, array &$seen): void
    {
        if ((new \ReflectionClass($machine->current()))->getShortName() !== 'EffectChoice') {
            return;
        }
        $args = $machine->args();
        foreach ($args['_private'] as $playerId => $request) {
            $key = $machine->entries . '-' . $playerId;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $type = (string) $request['type'];
            $prompt = (string) $request['prompt'];
            self::$requestTypes[$type] = (self::$requestTypes[$type] ?? 0) + 1;
            self::$prompts[$prompt] = (self::$prompts[$prompt] ?? 0) + 1;
            $this->seeCard((int) $request['source']['cardNo'], 'request');
        }
    }

    private function seeCard(int $cardNo, string $kind, int $times = 1): void
    {
        $definition = $cardNo >= 1000 ? CardDefinitions::get((string) $cardNo) : null;
        if ($definition !== null) {
            self::$cardSeen[$definition->printedId][$kind] = (self::$cardSeen[$definition->printedId][$kind] ?? 0) + $times;
        }
    }

    /**
     * 通知の発動元（source_card_id）のカードを数える（ゲームの終わりに、カード ID から番号を引く）。
     */
    private function collectNotificationSources(Game $game): void
    {
        $numbers = [];
        foreach ($this->db->rows('SELECT `card_id`, `card_no` FROM `card`') as $row) {
            $numbers[(int) $row['card_id']] = (int) $row['card_no'];
        }
        foreach ($game->bga->notify->log as $n) {
            $id = $n['args']['source_card_id'] ?? null;
            if (is_int($id) && isset($numbers[$id])) {
                $this->seeCard($numbers[$id], 'notice');
            }
        }
    }

    /**
     * 再読み込み: getAllDatas を 2 回（同じ値）、getArgs を前後で（同じ値）呼ぶ。例外にならず、形が保たれる。
     *
     * @param list<int> $ids
     */
    private function reloadCheck(Game $game, StateMachine $machine, array $ids, int $moves): void
    {
        $viewer = $moves % 2 === 0 ? $ids[intdiv($moves, 23) % count($ids)] : 0;
        $before = json_encode($machine->args(), JSON_THROW_ON_ERROR);
        $first = json_encode($game->frameworkGetAllDatas($viewer), JSON_THROW_ON_ERROR);
        $second = json_encode($game->frameworkGetAllDatas($viewer), JSON_THROW_ON_ERROR);
        $after = json_encode($machine->args(), JSON_THROW_ON_ERROR);
        if ($first !== $second) {
            throw new \LogicException('getAllDatas changed between two calls (viewer ' . $viewer . ')');
        }
        if ($before !== $after) {
            throw new \LogicException('getArgs changed after getAllDatas in ' . (new \ReflectionClass($machine->current()))->getShortName());
        }
    }

    /**
     * 最終の整合性: 保存された得点・同点処理の aux（31 ビットに収まる）・統計 38〜40・終了理由。
     *
     * @param list<int> $ids
     */
    private function checkEnd(Game $game, array $ids, bool $withAi, bool $cost10): void
    {
        $fames = [];
        foreach ($game->bga->notify->log as $n) {
            if ($n['name'] === 'finalScore') {
                $fames[(int) $n['args']['player_id']] = (int) $n['args']['fame'];
            }
        }
        $rows = $this->db->rows('SELECT `player_id`, `player_score`, `player_score_aux` FROM `player` ORDER BY `player_id`');
        if (count($rows) !== count($ids)) {
            throw new \LogicException('the player rows changed');
        }
        foreach ($rows as $row) {
            $aux = (int) $row['player_score_aux'];
            if ($aux < 0 || $aux > 2147483647) {
                throw new \LogicException("player_score_aux does not fit in 31 bits: $aux");
            }
            if (!$withAi && (int) $row['player_score'] !== $fames[(int) $row['player_id']]) {
                throw new \LogicException('the stored score is not the fame');
            }
        }
        // 名声の合計: finalScore の通知は席ごとに 1 件（PlaythroughChecker が確かめる）。名声はすべて整数
        $seats = $withAi ? count($ids) + 1 : count($ids);
        if (count($fames) !== $seats) {
            throw new \LogicException('finalScore: the number of seats does not match');
        }
        $stats = $game->bga->playerStats->values;
        self::assertArrayHasKey('cards_docked', $stats, 'stat 38 cards_docked is missing in an ABYSS game');
        foreach ($ids as $id) {
            if (($stats['cards_docked'][$id] ?? 0) < 0) {
                throw new \LogicException('cards_docked is negative');
            }
            if ($cost10 && !array_key_exists('deck_abyss', $stats)) {
                throw new \LogicException('stat 39 deck_abyss is missing in a Cost 10 game');
            }
        }
        if (!$cost10 && array_key_exists('deck_abyss', $stats)) {
            throw new \LogicException('stat 39 deck_abyss exists in a game without Cost 10');
        }
        $strong = array_key_exists('strong_amulet_rounds', $stats);
        if ($strong !== (count($ids) >= 5)) {
            throw new \LogicException('stat 40 strong_amulet_rounds does not match the number of players');
        }
        $docked = array_sum(array_map('intval', $stats['cards_docked']));
        self::$misc['cards_docked_total'] = (self::$misc['cards_docked_total'] ?? 0) + $docked;
        // 最終のデッキの枚数と統計 32 が一致する。数え方は FameTotals::deckCardNos と同じ（山札・準備場・獲得・裏向き・整備場と、そこにあるカードの付加カード。除外したカードとお守りは含まない）
        foreach ($ids as $id) {
            $count = (int) $this->db->value(
                "SELECT COUNT(*) FROM `card` WHERE `card_location_arg` = $id AND `card_location` IN ('deck','prep','facedown','acquired','dock')",
            );
            $attached = (int) $this->db->value(
                "SELECT COUNT(*) FROM `card` a JOIN `card` h ON h.`card_id` = a.`card_location_arg` WHERE a.`card_location` = 'attached' "
                . "AND h.`card_location_arg` = $id AND h.`card_location` IN ('deck','prep','facedown','acquired','dock')",
            );
            $recorded = (int) ($stats['deck_size_final'][$id] ?? -1);
            if ($recorded !== $count + $attached) {
                throw new \LogicException("deck_size_final $recorded does not match the cards of player $id ($count + $attached attached)");
            }
        }
    }
}
