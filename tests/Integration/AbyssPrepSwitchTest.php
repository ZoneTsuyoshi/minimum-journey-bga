<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\GameFramework\UserException;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Flow\StopSwitch;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Schema;

/**
 * 準備の選択に関わる ABYSS の効果（021 §6-1・§6-2c・§13-1。I-44a2）: A150（後選び）・A136（状態 25）・A120（状態 26）。
 * 本物の `Game` と状態クラスを、代用品の状態機械の上で動かす。ABYSS のカードは本物のゲームに出ない（I-46 まで）ので、
 * カードをすべて消して必要なカードだけを置き、グローバル値 abyss を true にして、準備の最初（状態 20）か解決（30）から始める。
 * 期待値は 021 §6-1・§9・§13-1、裁定（Q 番号をテスト名に付けたもの）から導く（実装に合わせない）。席順は人 3 人 [A, B, C]（AI なし）。
 */
final class AbyssPrepSwitchTest extends DatabaseTestCase
{
    private const A = 2442001;
    private const B = 2442002;
    private const C = 2442003;

    private Game $game;
    /** @var list<int> */
    private array $humans = [];
    /** @var list<int> 入ったら止める状態 */
    private array $stopAt = [];

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    // ---- 組み立て ----

    /**
     * @param list<int> $ids
     * @param list<int> $stopAt 入ったら止める状態の ID
     */
    private function newGame(array $ids = [self::A, self::B, self::C], array $stopAt = [StateId::EXPLORE_START]): void
    {
        $this->humans = $ids;
        $this->stopAt = $stopAt;
        $options = [100 => 1, 101 => 1, 102 => 1];
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(7);
        Environment::reset($this->db, $options, $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'P' . $id];
        }
        $game->frameworkSetup($players, $options);
        $this->db->execute('DELETE FROM `card`');
        $game->globalValues->setAbyss(true);
        $game->globalValues->setRoundNo(2);
        $game->globalValues->setPhase(GlobalValues::PHASE_PREP);
        $this->adopt($game);
    }

    private function adopt(Game $game): void
    {
        $this->game = $game;
        $this->cards = $game->cards;
        $this->globals = $game->globalValues;
        $this->players = $game->playerValues;
        // 静的な関数にする（テストケースを握ると、Game と DB 接続が解放されず、次のテストのスキーマの作り直しが待たされる）
        $stopAt = &$this->stopAt;
        $game->gamestate->beforeEnter = static function ($state) use (&$stopAt): void {
            if (in_array($state->frameworkId(), $stopAt, true)) {
                throw new QueueEnded();
            }
        };
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * 山札を作る（先頭が一番上）。
     *
     * @param list<CardKey> $keys
     * @return list<Card> 上から順
     */
    private function deck(int $playerId, array $keys): array
    {
        $cards = [];
        $n = count($keys);
        foreach ($keys as $i => $key) {
            $cards[] = $this->mk($key, Zone::Deck, $playerId, $n - $i);
        }
        return $cards;
    }

    private function docked(CardKey $key, int $playerId, int $order, bool $sideways = false): Card
    {
        $card = $this->mk($key, Zone::Dock, $playerId, $order);
        $this->cards->setSideways($card, $sideways);
        return $this->cards->get($card->id);
    }

    /**
     * @param list<int> $ids
     */
    private function fill(array $ids = [self::A, self::B, self::C]): void
    {
        foreach ($ids as $id) {
            $this->deck($id, [CardKey::Flag, CardKey::Crew, CardKey::Flag, CardKey::Crew, CardKey::Flag]);
        }
    }

    private function begin(int $stateId): void
    {
        try {
            $this->game->gamestate->start($stateId);
        } catch (QueueEnded) {
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    private function act(int $playerId, string $method, array $args = []): void
    {
        try {
            $this->game->gamestate->act($playerId, $method, $args);
        } catch (QueueEnded) {
        }
    }

    private function zombie(int $playerId): void
    {
        try {
            $this->game->gamestate->zombie($playerId);
        } catch (QueueEnded) {
        }
    }

    private function stateName(): string
    {
        return (new \ReflectionClass($this->game->gamestate->current()))->getShortName();
    }

    private function choose(int $playerId, string $choice): void
    {
        $this->act($playerId, 'actSelectPrep', ['choice' => $choice]);
    }

    /**
     * @return list<string>
     */
    private function names(int $from = 0): array
    {
        return array_column(array_slice($this->game->bga->notify->log, $from), 'name');
    }

    private function logCount(): int
    {
        return count($this->game->bga->notify->log);
    }

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
    }

    private function expectUserFailure(\Closure $call): void
    {
        try {
            $call();
        } catch (UserException) {
            return;
        }
        self::fail('the action should have been rejected with a user error');
    }

    /**
     * DB とグローバル値だけを残して、Game と状態機械を作り直す（再読み込み）。指定の状態から始め、アクティブな人を戻す。
     *
     * @param list<int> $active
     */
    private function reload(int $stateId, array $active): void
    {
        $store = new \ReflectionProperty($this->game->bga->globals, 'store');
        $values = $store->getValue($this->game->bga->globals);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $this->humans;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $store->setValue($game->bga->globals, $values);
        $this->adopt($game);
        $this->stopAt = [];
        $game->gamestate->start($stateId);
        $game->gamestate->activePlayers = $active;
    }

    /**
     * 準備の最初から、全員の選択を終えて 22 のあと（後選びがいれば 23）まで進める。
     *
     * @param array<int, string> $choices 人 → draw|stop（後選び以外）
     */
    private function startPrep(array $choices): void
    {
        $this->begin(StateId::PREP_STEP_START);
        foreach ($choices as $playerId => $choice) {
            $this->choose($playerId, $choice);
        }
    }

    // ================= A150 カイロスグラス・後選び（状態 23） =================

    public function testA150AndTheTimeStopperRecordChooseAtTheSameTimeAfterTheOthersQ350(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::DRAW_RESOLVE, StateId::EXPLORE_START]);
        $this->fill();
        $this->docked(CardKey::KairosGlass, self::A, 1);
        $records = GlobalValues::emptyNextChoiceRecords();
        $records['late'] = self::B; // 時間停止装置（150）の記録
        $this->globals->setNextChoiceRecords($records);

        $this->begin(StateId::PREP_STEP_START);
        self::assertSame([self::C], $this->globals->prepSelectors(), '後選びの人は先に選ばない');
        self::assertSame([self::A, self::B], $this->globals->prepLatePlayers());
        $this->choose(self::C, 'draw');

        self::assertSame('PrepChoiceLateMulti', $this->stateName(), '後選びが 2 人以上は新しい状態');
        self::assertSame([self::A, self::B], $this->game->gamestate->activePlayers, '同時に選ぶ');
        $args = $this->game->gamestate->args();
        self::assertSame([self::C => 'draw'], $args['revealedChoices'], '後選び以外の選択だけ公開済み');
        self::assertTrue($args['_private'][self::A]['canDraw']);

        $from = $this->logCount();
        $this->act(self::A, 'actSelectPrepLate', ['choice' => 'draw']);
        self::assertSame('PrepChoiceLateMulti', $this->stateName(), '全員が選ぶまで待つ');
        self::assertSame([self::B], $this->game->gamestate->activePlayers);
        self::assertSame([], $this->names($from), '後選びの選択は、全員が選ぶまで開示しない');
        $this->act(self::B, 'actSelectPrepLate', ['choice' => 'stop']);

        self::assertSame('DrawResolve', $this->stateName());
        $revealed = array_values(array_filter(array_slice($this->game->bga->notify->log, $from), static fn(array $n): bool => $n['name'] === 'choiceRevealed'));
        self::assertEqualsCanonicalizing([self::A, self::B], array_map(static fn(array $n): int => $n['args']['player_id'], $revealed));
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::A));
        self::assertSame([], $this->globals->prepLatePlayers());
    }

    public function testA150IsALateChooserEveryRoundNotOnlyTheNextOneQ415(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_REVEAL]);
        $this->fill();
        $this->docked(CardKey::KairosGlass, self::B, 1, true); // 横向きでも働く（整備場のカードは縦・横とも）
        $this->begin(StateId::PREP_STEP_START);
        self::assertSame([self::B], $this->globals->prepLatePlayers());
        // 次の準備選択の記録がなくても、毎回
        $this->choose(self::A, 'stop');
        $this->choose(self::C, 'stop');
        self::assertSame('PrepChoiceLate', $this->stateName(), '後選びが 1 人は 5A の状態 23');
        self::assertSame(self::B, $this->game->gamestate->activePlayerId);
        self::assertTrue($this->game->gamestate->args()['canDraw']);
        $this->act(self::B, 'actSelectPrepLate', ['choice' => 'stop']);
        self::assertSame('PrepReveal', $this->stateName());
    }

    public function testA150IsIgnoredWithoutAbyssAndForTheAiAndAForcedChoiceDecidesFirst(): void
    {
        $this->newGame();
        $this->fill();
        $this->docked(CardKey::KairosGlass, self::A, 1);
        $this->globals->setAbyss(false);
        $this->begin(StateId::PREP_STEP_START);
        self::assertSame([], $this->globals->prepLatePlayers(), 'ABYSS を入れていないゲームでは働かない');

        $this->newGame();
        $this->fill();
        $this->docked(CardKey::KairosGlass, self::A, 1);
        $records = GlobalValues::emptyNextChoiceRecords();
        $records['restrictions'][] = ['player' => self::A, 'mode' => GlobalValues::RESTRICT_STOP_ONLY, 'priority' => 1, 'seq' => 0];
        $this->globals->setNextChoiceRecords($records);
        $this->begin(StateId::PREP_STEP_START);
        self::assertSame([], $this->globals->prepLatePlayers(), '強制された選択（132）は、後選びにならない');
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::A));
    }

    public function testALatePlayerWithAnEmptyDeckCannotDrawAndAZombieStops(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_REVEAL]);
        $this->fill();
        $this->docked(CardKey::KairosGlass, self::A, 1);
        $this->docked(CardKey::KairosGlass, self::B, 1);
        $this->begin(StateId::PREP_STEP_START);
        $this->choose(self::C, 'stop');
        $this->zombie(self::A);
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::A));
        self::assertSame('PrepChoiceLateMulti', $this->stateName());
        self::assertSame([self::B], $this->game->gamestate->activePlayers);
        $this->act(self::B, 'actSelectPrepLate', ['choice' => 'stop']);
        self::assertSame('PrepReveal', $this->stateName());
    }

    public function testASingleLatePlayerAZombieStopsInState23(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_REVEAL]);
        $this->fill();
        $this->docked(CardKey::KairosGlass, self::A, 1);
        $this->begin(StateId::PREP_STEP_START);
        $this->choose(self::B, 'stop');
        $this->choose(self::C, 'stop');
        self::assertSame('PrepChoiceLate', $this->stateName());
        $this->zombie(self::A);
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::A));
        self::assertSame('PrepReveal', $this->stateName());
    }

    public function testReloadingDuringALateChoiceGivesTheSameArgs(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_REVEAL]);
        $this->fill();
        $this->docked(CardKey::KairosGlass, self::A, 1);
        $this->docked(CardKey::KairosGlass, self::B, 1);
        $this->begin(StateId::PREP_STEP_START);
        $this->choose(self::C, 'draw');
        $this->act(self::A, 'actSelectPrepLate', ['choice' => 'draw']);
        $before = $this->game->gamestate->args();

        $this->reload(StateId::PREP_CHOICE_LATE_MULTI, [self::B]);

        self::assertSame($before, $this->game->gamestate->args());
        $this->stopAt = [StateId::PREP_REVEAL];
        $this->act(self::B, 'actSelectPrepLate', ['choice' => 'stop']);
        self::assertSame('PrepReveal', $this->stateName());
    }

    public function testTheOldSinglePlayerLateValueIsReadAsAList(): void
    {
        $this->globals->setPrepLatePlayer(self::B);
        self::assertSame([self::B], $this->globals->prepLatePlayers());
        $this->rawGlobals->set('prep_late_players', null);
        $this->rawGlobals->set('prep_late_player', self::C);
        self::assertSame([self::C], $this->globals->prepLatePlayers(), '古い値（1 人）は配列にして読む');
        self::assertSame(self::C, $this->globals->prepLatePlayer());
    }

    // ================= A136 認識書き換え装置・ストップ→ドロー（状態 25） =================

    public function testA136LetsAStopperSwitchToDrawAndTheCardIsPlayedFaceUpQ405(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::DRAW_RESOLVE]);
        $this->fill();
        $this->docked(CardKey::PerceptionRewriter, self::B, 1);
        $this->startPrep([self::A => 'draw', self::B => 'stop', self::C => 'draw']);

        self::assertSame('PrepSwitchChoice', $this->stateName());
        self::assertSame([self::B], $this->game->gamestate->activePlayers);
        $args = $this->game->gamestate->args();
        self::assertTrue($args['_private'][self::B]['canSwitch']);
        self::assertSame(CardKey::PerceptionRewriter->typeId(), $args['_private'][self::B]['source']['cardNo']);
        self::assertArrayNotHasKey('faceDown', $args['_private'][self::B], '裏向きのカードは見せない（見ずに決める）');
        self::assertSame(1, $this->cards->count(Zone::Facedown, self::B));
        self::assertTrue($this->players->prepFinished(self::B));
        $facedown = $this->cards->list(Zone::Facedown, self::B)[0];

        $from = $this->logCount();
        $this->act(self::B, 'actDecideSwitch', ['doSwitch' => true]);

        self::assertSame(Zone::Prep, $this->zoneOf($facedown));
        self::assertSame(0, $this->cards->count(Zone::Facedown, self::B));
        self::assertFalse($this->players->prepFinished(self::B), '準備終了ではない（次の準備選択も選べる）');
        self::assertContains('stopSwitched', $this->names($from));
        self::assertSame('DrawResolve', $this->stateName());
        // 同じドローの行になる（引いたカードの行）
        self::assertNotNull($this->game->drawResolver->drawnCardOf(self::B));
    }

    public function testA136IsNotOfferedToAStopperWhoDoesNotOwnItOrWhenOnlyOnePlayerDrawsQ399Q404Q405(): void
    {
        // 1 人だけのドロー: 解決しないので出ない
        $this->newGame();
        $this->fill();
        $this->docked(CardKey::PerceptionRewriter, self::B, 1);
        $this->startPrep([self::A => 'draw', self::B => 'stop', self::C => 'stop']);
        self::assertSame('ExploreStart', $this->stateName(), '1 人だけのドロー（準備失敗）');
        self::assertArrayNotHasKey('PrepSwitchChoice', $this->game->gamestate->entryCounts);

        // 縛りでストップしかできない人（132）は変えられない（Q404）
        $this->newGame([self::A, self::B, self::C], [StateId::DRAW_RESOLVE]);
        $this->fill();
        $this->docked(CardKey::PerceptionRewriter, self::B, 1);
        $records = GlobalValues::emptyNextChoiceRecords();
        $records['restrictions'][] = ['player' => self::B, 'mode' => GlobalValues::RESTRICT_STOP_ONLY, 'priority' => 1, 'seq' => 0];
        $this->globals->setNextChoiceRecords($records);
        $this->startPrep([self::A => 'draw', self::C => 'draw']);
        self::assertSame('DrawResolve', $this->stateName());
        self::assertArrayNotHasKey('PrepSwitchChoice', $this->game->gamestate->entryCounts);

        // 持っていない人には出ない。前にストップして準備終了した人は変えられない（Q405）
        $this->newGame([self::A, self::B, self::C], [StateId::DRAW_RESOLVE]);
        $this->fill();
        $this->docked(CardKey::PerceptionRewriter, self::B, 1);
        $this->players->setPrepFinished(self::B, true);
        $this->startPrep([self::A => 'draw', self::C => 'draw']);
        self::assertArrayNotHasKey('PrepSwitchChoice', $this->game->gamestate->entryCounts);
        self::assertTrue($this->players->prepFinished(self::B));
    }

    public function testA136CanBeDeclinedAndTheStopperStaysFinished(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::DRAW_RESOLVE]);
        $this->fill();
        $this->docked(CardKey::PerceptionRewriter, self::B, 1);
        $this->startPrep([self::A => 'draw', self::B => 'stop', self::C => 'draw']);
        $this->act(self::B, 'actDecideSwitch', ['doSwitch' => false]);
        self::assertSame('DrawResolve', $this->stateName());
        self::assertTrue($this->players->prepFinished(self::B));
        self::assertSame(1, $this->cards->count(Zone::Facedown, self::B));
        self::assertNotContains('stopSwitched', $this->names());
    }

    public function testAZombieDoesNotSwitchAndAReloadKeepsTheArgsAndTheDecisionsAreHidden(): void
    {
        $this->newGame([self::A, self::B, self::C, 2442004], [StateId::DRAW_RESOLVE]);
        $this->fill([self::A, self::B, self::C, 2442004]);
        $this->docked(CardKey::PerceptionRewriter, self::B, 1);
        $this->players->setPrepFinished(2442004, true);
        $this->startPrep([self::A => 'draw', self::B => 'stop', self::C => 'draw']);
        self::assertSame('PrepSwitchChoice', $this->stateName());
        $before = $this->game->gamestate->args();
        $this->reload(StateId::PREP_SWITCH_CHOICE, [self::B]);
        self::assertSame($before, $this->game->gamestate->args());

        $this->stopAt = [StateId::DRAW_RESOLVE];
        $this->zombie(self::B);
        self::assertTrue($this->players->prepFinished(self::B), '離脱した人は変えない');
        self::assertSame('DrawResolve', $this->stateName());
    }

    public function testAnAiIsNeverOfferedTheSwitch(): void
    {
        $this->newGame();
        $this->globals->setSwitchWait(['stoppers' => [AiSeat::ID, self::B], 'kind' => null, 'players' => [], 'decisions' => []]);
        $this->deck(self::B, [CardKey::Flag]);
        $this->mk(CardKey::Crew, Zone::Facedown, self::B);
        $this->mk(CardKey::Crew, Zone::Facedown, AiSeat::ID);
        $switch = new StopSwitch($this->cards, $this->players, $this->globals, static fn(int $id): string => "P$id");
        self::assertSame([self::B], $switch->eligible());
    }

    // ================= A120 特大拡声器・ストップ→ドロー（状態 26） =================

    /**
     * 解決（30）から始める。A が A120 を持ってドロー。B もドロー。C はストップして裏向きのカードがある。
     */
    private function resolveWithA120(bool $cForced = false): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_STEP_START]);
        $this->docked(CardKey::MegaMegaphone, self::A, 1);
        $a = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Crew, Zone::Prep, self::B);
        $this->mk(CardKey::Flag, Zone::Facedown, self::C);
        $this->deck(self::C, [CardKey::Crew, CardKey::Flag]);
        $this->globals->setSwitchWait(['stoppers' => $cForced ? [] : [self::C], 'kind' => null, 'players' => [], 'decisions' => []]);
        $this->players->setPrepFinished(self::C, true);
        $this->game->drawResolver->enqueue([self::A => $a, self::B => $b]);
        $this->begin(StateId::DRAW_RESOLVE);
    }

    public function testA120LetsTheStopperSwitchAndTheirCardIsResolvedAsTheSameDrawQ405(): void
    {
        $this->resolveWithA120();

        self::assertSame('DrawSwitchChoice', $this->stateName());
        self::assertSame([self::C], $this->game->gamestate->activePlayers);
        $args = $this->game->gamestate->args();
        self::assertSame([self::C], $args['targets']);
        self::assertTrue($args['_private'][self::C]['canSwitch']);
        self::assertSame(CardKey::MegaMegaphone->typeId(), $args['_private'][self::C]['source']['cardNo']);
        $facedown = $this->cards->list(Zone::Facedown, self::C)[0];

        $from = $this->logCount();
        $this->act(self::C, 'actDecideSwitch', ['doSwitch' => true]);

        self::assertSame(Zone::Prep, $this->zoneOf($facedown));
        self::assertFalse($this->players->prepFinished(self::C));
        self::assertContains('stopSwitched', $this->names($from));
        self::assertSame(2, $this->game->gamestate->entryCounts['DrawResolve'], '26 から 30 へ戻った');
        self::assertSame('PrepStepStart', $this->stateName());
    }

    public function testA120StoppersWhoAreForcedOrDecliningStayStoppedAndTheDecisionIsHiddenUntilAllDecideQ404(): void
    {
        $this->resolveWithA120(true);
        self::assertArrayNotHasKey('DrawSwitchChoice', $this->game->gamestate->entryCounts, '変えられる人がいなければ出ない');

        $this->resolveWithA120();
        $from = $this->logCount();
        $this->act(self::C, 'actDecideSwitch', ['doSwitch' => false]);
        self::assertTrue($this->players->prepFinished(self::C));
        self::assertSame(1, $this->cards->count(Zone::Facedown, self::C));
        self::assertNotContains('stopSwitched', $this->names($from));
    }

    public function testA120IsNotOfferedWhenTheOwnerDidNotDraw(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_STEP_START]);
        $this->docked(CardKey::MegaMegaphone, self::A, 1);
        $b = $this->mk(CardKey::Crew, Zone::Prep, self::B);
        $c = $this->mk(CardKey::Flag, Zone::Prep, self::C);
        $this->mk(CardKey::Flag, Zone::Facedown, self::A);
        $this->globals->setSwitchWait(['stoppers' => [self::A], 'kind' => null, 'players' => [], 'decisions' => []]);
        $this->game->drawResolver->enqueue([self::B => $b, self::C => $c]);
        $this->begin(StateId::DRAW_RESOLVE);
        self::assertArrayNotHasKey('DrawSwitchChoice', $this->game->gamestate->entryCounts, '持ち主がドローしたときだけ');
    }

    public function testReloadingAndAZombieInTheA120Choice(): void
    {
        $this->resolveWithA120();
        $before = $this->game->gamestate->args();
        $this->reload(StateId::DRAW_SWITCH_CHOICE, [self::C]);
        self::assertSame($before, $this->game->gamestate->args());
        $this->stopAt = [StateId::PREP_STEP_START];
        $this->zombie(self::C);
        self::assertTrue($this->players->prepFinished(self::C), '離脱した人は変えない');
        self::assertSame('PrepStepStart', $this->stateName());
    }

    public function testASwitchedCardWithALowerPriorityWaitsAndAHigherOneResolvesNowNo2(): void
    {
        // C が引き直した STANDARD のカード（ロボットアーム。優先度 2）は、優先度 3 の A120 の後に解決する
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_STEP_START]);
        $this->docked(CardKey::MegaMegaphone, self::A, 1);
        $a = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Crew, Zone::Prep, self::B);
        $arm = $this->mk(CardKey::RobotArm, Zone::Facedown, self::C);
        $this->deck(self::C, [CardKey::Crew, CardKey::Flag]);
        $this->globals->setSwitchWait(['stoppers' => [self::C], 'kind' => null, 'players' => [], 'decisions' => []]);
        $this->players->setPrepFinished(self::C, true);
        $this->game->drawResolver->enqueue([self::A => $a, self::B => $b]);
        $this->begin(StateId::DRAW_RESOLVE);
        $this->act(self::C, 'actDecideSwitch', ['doSwitch' => true]);

        self::assertSame('SimultaneousEffects', $this->stateName(), '引き直したロボットアームの優先度 2 の効果が解決される');
        self::assertSame([self::C], $this->game->gamestate->activePlayers);
        self::assertSame(Zone::Prep, $this->zoneOf($arm));
    }
}
