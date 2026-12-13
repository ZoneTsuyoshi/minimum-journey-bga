<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\GameFramework\StateType;
use Bga\GameFramework\UserException;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\DockService;
use Bga\Games\MinimumJourney\Flow\DrawEffects;
use Bga\Games\MinimumJourney\Flow\EffectQueue;
use Bga\Games\MinimumJourney\Flow\EffectRequests;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\Trigger;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Framework\RandomHumans;
use MinimumJourneyTests\Support\Schema;
use MinimumJourneyTests\Support\SeededRandom;

/**
 * 状態 27 EffectChoice（021 §6-6・§13-1。I-43b）を、本物の `Game` と状態クラスで、代用品の状態機械の上で動かす。
 * ABYSS のカードは本物のゲームに出ない（I-46 まで）ので、準備のあとに DB のカードをすべて消して必要なカードだけを置き、
 * グローバル値 abyss を true にして、状態 44（または 27）から始める。列が尽きて状態 30（DrawResolve）か 48（ExploreTurnEnd）に入ろうとしたところで止める。
 * 期待値は 021 §9・§13-1 と、EffectRunnerTest（カードごとの効果）から導く。
 */
final class EffectChoiceStateTest extends DatabaseTestCase
{
    private const A = 2440001;
    private const B = 2440002;

    private Game $game;

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    // ---- 組み立て ----

    /**
     * 準備を済ませたゲーム（人 2 人 + AI）の、カードをすべて消して ABYSS を有効にする。
     */
    private function newGame(): void
    {
        $ids = [self::A, self::B];
        $options = [100 => 1, 101 => 1, 102 => 1];
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(7);
        Environment::reset($this->db, $options, $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $game->frameworkSetup([self::A => ['player_name' => 'A'], self::B => ['player_name' => 'B']], $options);
        $this->db->execute('DELETE FROM `card`');
        $game->globalValues->setAbyss(true);
        $game->stats->init(false, true); // setupNewGame は abyss が false のまま（I-46b まで）。ABYSS の統計をここで初期化する
        $game->globalValues->setRoundNo(2);
        $game->globalValues->setPhase(GlobalValues::PHASE_PREP);
        $this->adopt($game);
    }

    private function adopt(Game $game): void
    {
        $this->game = $game;
        $this->cards = $game->cards;
        $this->globals = $game->globalValues;
        // 列が尽きて 44 が次の段へ進むところ（30・48）に入る直前で止める
        $game->gamestate->beforeEnter = static function ($state): void {
            if (in_array($state->frameworkId(), [StateId::DRAW_RESOLVE, StateId::EXPLORE_TURN_END], true)) {
                throw new QueueEnded();
            }
        };
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    private function begin(int $stateId = StateId::ACQUIRE_DISPATCH): void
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

    /**
     * @return array<string, mixed>
     */
    private function args(): array
    {
        return $this->game->gamestate->args();
    }

    private function runner(): EffectRunner
    {
        return $this->game->explorePhase->acquirePhase()->effectRunner();
    }

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
    }

    /**
     * @param list<array<string, mixed>> $views
     * @return list<int>
     */
    private static function idsOf(array $views): array
    {
        return array_map(static fn(array $v): int => (int) $v['id'], $views);
    }

    // ---- (a) 107 で A109 を除外 → 除外時の選択（27）→ 獲得時へ続く ----

    public function testBanishingAnA109ThroughColonyCampAsksInStateTwentySevenAndContinuesWithTheGainedCardsEffects(): void
    {
        $this->newGame();
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);
        $vacuum = $this->mk(CardKey::DustVacuum, Zone::Row, 4, 0);
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $this->game->explorePhase->acquirePhase()->enqueue($camp->id, self::A);

        $this->begin();
        self::assertSame('AcquireExcludeChoice', $this->stateName());
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $a109->id]);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame(StateType::MULTIPLE_ACTIVE_PLAYER, $this->game->gamestate->current()->frameworkType());
        self::assertSame([self::A], $this->game->gamestate->activePlayers, '選ぶ本人だけがアクティブ');
        self::assertSame(StateId::ACQUIRE_DISPATCH, $this->runner()->resumeState());
        $request = $this->args()['_private'][self::A];
        self::assertSame('pick', $request['type']);
        self::assertSame($a109->cardNo, $request['source']['cardNo']);
        self::assertEqualsCanonicalizing([$vacuum->id, $map->id], self::idsOf($request['candidates']));

        $this->act(self::A, 'actEffectPick', ['cardIds' => [$vacuum->id]]);

        self::assertSame(Zone::Void, $this->zoneOf($a109));
        self::assertSame(Zone::Deck, $this->zoneOf($vacuum), '獲得して山札の上');
        self::assertSame('FreeAcquireChoice', $this->stateName(), '獲得した 136 の獲得時の効果が、続けて解決される');
        self::assertNull($this->runner()->resumeState(), '戻り先は、戻ったときに消す');
        self::assertSame([], $this->globals->effectRequests());
    }

    // ---- (b) 整備時（A114） ----

    public function testDockingAnA114AsksInStateTwentySevenAndGainsOnTopOfTheDeck(): void
    {
        $this->newGame();
        $a114 = $this->mk(CardKey::WeaversTear, Zone::Prep, self::A);
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $dock = new DockService($this->cards, static fn(int $id): string => 'P' . $id, new EffectQueue($this->globals));
        $dock->dock(self::A, [$a114]);

        $this->begin();

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->args()['_private'][self::A];
        self::assertSame('pick', $request['type']);
        self::assertSame([$map->id], self::idsOf($request['candidates']));
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$map->id]]);

        self::assertSame(Zone::Dock, $this->zoneOf($a114));
        self::assertSame($map->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(2, $this->game->gamestate->entryCounts['AcquireDispatch'], '27 から 44 へ戻った');
    }

    // ---- (c) 入れ子で選択が続く（E-4） ----

    public function testNestedChoicesGoThroughStateTwentySevenTwiceAndBackToTheDispatchE4(): void
    {
        $this->newGame();
        // A115 で山札の上の A109 を除外 → 除外時で 136 を獲得して山札の上 → 獲得時で 107 を無料獲得 → 獲得時で準備場の 1 枚を除外
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Deck, self::A, 1);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $vacuum = $this->mk(CardKey::DustVacuum, Zone::Row, 4, 0);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Row, 4, 1);
        $victim = $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $this->runner()->enqueueEffect(self::A, $a115, Trigger::Draw, 0);

        $this->begin();
        self::assertSame('EffectChoice', $this->stateName());
        $first = $this->args()['_private'][self::A];
        self::assertSame('assign', $first['type']);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$a109->id], 'destIndexes' => [(int) array_search('banish', $first['dests'], true)]]);

        self::assertSame('EffectChoice', $this->stateName(), '除外時の選択（2 回目）');
        $second = $this->args()['_private'][self::A];
        self::assertSame('pick', $second['type']);
        self::assertSame($a109->cardNo, $second['source']['cardNo']);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$vacuum->id]]);

        self::assertSame('FreeAcquireChoice', $this->stateName());
        $this->act(self::A, 'actFreeAcquire', ['type' => 'row', 'ref' => $camp->id]);
        self::assertSame('AcquireExcludeChoice', $this->stateName());
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $victim->id]);

        self::assertSame(Zone::Void, $this->zoneOf($victim));
        self::assertSame(Zone::Acquired, $this->zoneOf($camp));
        self::assertSame(Zone::Deck, $this->zoneOf($vacuum));
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(2, $this->game->gamestate->entryCounts['EffectChoice']);
    }

    // ---- (c2) 同じ人への続きの要求は、通知で届く（I-68） ----

    public function testAContinuingRequestForTheSamePlayerIsSentByEffectRequestAndEffectPending(): void
    {
        $this->newGame();
        // A134: 整備場の 1 枚を選ぶ → 同じコストの探査列の 1 枚を選ぶ（同じ人への続きの要求）
        $a134 = $this->mk(CardKey::MassSyncGate, Zone::Prep, self::A);
        $docked = $this->mk(CardKey::VeteransToolkit, Zone::Dock, self::A, 1);
        $row = $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0);
        $this->runner()->enqueueEffect(self::A, $a134, Trigger::Draw, 0);
        $this->begin();
        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame('swapDockCard', $this->args()['_private'][self::A]['prompt']);
        $before = count($this->game->bga->notify->log);

        $this->act(self::A, 'actEffectPick', ['cardIds' => [$docked->id]]);

        $sent = array_slice($this->game->bga->notify->log, $before);
        $byName = [];
        foreach ($sent as $entry) {
            $byName[$entry['name']][] = $entry;
        }
        self::assertCount(1, $byName['effectRequest'] ?? [], '本人への次の要求');
        self::assertCount(1, $byName['effectPending'] ?? [], '全員への待ちの一覧');
        $args = $this->args();
        $request = $byName['effectRequest'][0]['args']['request'];
        self::assertSame($args['_private'][self::A], $request, '要求は getArgs の _private と同じ形');
        self::assertSame('swapRowCard', $request['prompt']);
        self::assertSame($args['pending'], $byName['effectPending'][0]['args']['pending']);
        self::assertSame('', $byName['effectRequest'][0]['message'] ?? '');
        self::assertSame('EffectChoice', $this->stateName(), '同じ状態の中で続く');

        $before = count($this->game->bga->notify->log);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$row->id]]);
        $names = array_column(array_slice($this->game->bga->notify->log, $before), 'name');
        self::assertNotContains('effectRequest', $names, '続きがなければ送らない');
    }

    // ---- (d) 2 人が同時に要求を持つ ----

    public function testTwoPlayersWithRequestsAnswerIndependentlyAndTheLastOneMovesOn(): void
    {
        $this->newGame();
        $aFlag = $this->setUpTwoRequests();

        $this->begin(StateId::EFFECT_CHOICE);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertEqualsCanonicalizing([self::A, self::B], $this->game->gamestate->activePlayers);
        self::assertEqualsCanonicalizing([self::A, self::B], array_keys($this->args()['_private']));

        $this->act(self::A, 'actEffectPick', ['cardIds' => [$aFlag->id]]);
        self::assertSame('EffectChoice', $this->stateName(), 'もう一方の答えを待つ');
        self::assertSame([self::B], $this->game->gamestate->activePlayers);
        self::assertSame([self::B], array_keys($this->args()['_private']), '答えた人の要求は消える');
        self::assertSame(Zone::Dock, $this->zoneOf($aFlag));
        self::assertSame(StateId::ACQUIRE_DISPATCH, $this->runner()->resumeState(), '全員が終わるまで戻り先は残る');
        // 答えた人は、もう操作できない
        $this->expectLogicFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => [$aFlag->id]]));

        $bFlagId = $this->args()['_private'][self::B]['candidates'][0]['id'];
        $this->act(self::B, 'actEffectPick', ['cardIds' => [$bFlagId]]);

        self::assertSame(Zone::Dock, $this->cards->get($bFlagId)->zone);
        self::assertNull($this->runner()->resumeState());
        self::assertSame(1, $this->game->gamestate->entryCounts['AcquireDispatch'], '呼び出し元の 44 に戻った');
    }

    /**
     * A と B の両方が A105 の要求（山札の[地球]を 1 枚整備）を持つ場面。drain() は 1 人ずつしか要求を出さないので、B の要求は直接作る
     * （I-44a のドロー時の優先度 2 の同時の組が、同じ形で複数人の要求を出す）。
     *
     * @return Card A の候補のカード（[地球]）
     */
    private function setUpTwoRequests(): Card
    {
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $b105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::B);
        $aFlag = $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $this->mk(CardKey::TornMap, Zone::Deck, self::A, 1);
        $bFlag = $this->mk(CardKey::Flag, Zone::Deck, self::B, 0);
        $this->runner()->enqueueEffect(self::A, $a105, Trigger::Draw, 0);
        self::assertSame('effect', $this->runner()->drain()->transition);
        $requests = $this->globals->effectRequests();
        $requests[self::B] = EffectRequests::build(
            self::B,
            EffectRequests::PICK,
            $b105,
            Trigger::Draw,
            0,
            [DrawEffects::cardView($bFlag) + ['zone' => Zone::Deck->value]],
            1,
            1,
            ['dock'],
            false,
            'test',
        );
        $this->globals->setEffectRequests($requests);
        $this->runner()->setResumeState(StateId::ACQUIRE_DISPATCH);
        return $aFlag;
    }

    // ---- (e) ゾンビ ----

    public function testAZombieChoosesNothingAndMovesNothingButTheDeckIsStillShuffledE21(): void
    {
        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $flag = $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $this->runner()->enqueueEffect(self::A, $a105, Trigger::Draw, 0);
        $this->begin();
        self::assertSame('EffectChoice', $this->stateName());
        $before = count($this->game->bga->notify->log);

        $this->zombie(self::A);

        self::assertSame(Zone::Deck, $this->zoneOf($flag), '整備しない');
        self::assertSame([], $this->globals->effectRequests());
        $names = array_column(array_slice($this->game->bga->notify->log, $before), 'name');
        self::assertContains('deckShuffled', $names, '山札を見た効果のシャッフルは行う');
        self::assertSame(2, $this->game->gamestate->entryCounts['AcquireDispatch'], '呼び出し元へ戻って続きを解決した');
    }

    public function testAZombieAnswersAssignWithoutMovingTheCard(): void
    {
        $this->newGame();
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        $this->mk(CardKey::Crew, Zone::Deck, self::A, 0);
        $top = $this->mk(CardKey::Flag, Zone::Deck, self::A, 1);
        $this->runner()->enqueueEffect(self::A, $a104, Trigger::Draw, 0);
        $this->begin();

        $this->zombie(self::A);

        self::assertSame($top->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id, '上に戻す（動かさない）');
        self::assertSame(Zone::Prep, $this->zoneOf($a104));
        self::assertSame([], $this->globals->effectRequests());
    }

    // ---- (f) 再読み込み ----

    public function testReloadingMidChoiceGivesTheSameRequestAndTheChoiceCanBeFinished(): void
    {
        $this->newGame();
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $this->runner()->enqueueEffect(self::A, $a109, Trigger::Banish, 0);
        $this->begin();
        self::assertSame('EffectChoice', $this->stateName());
        $before = $this->args();
        $active = $this->game->gamestate->activePlayers;

        $this->reload($active);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame($active, $this->game->gamestate->activePlayers);
        self::assertSame($before, $this->args(), '同じ要求を返す');
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$map->id]]);
        self::assertSame($map->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(1, $this->game->gamestate->entryCounts['AcquireDispatch'], '再読み込みのあとも 44 へ戻れた');
    }

    /**
     * DB とグローバル値だけを残して、Game と状態機械を作り直す（再読み込み）。作り直した状態機械は、状態 27 から始め、アクティブな人を戻す。
     *
     * @param list<int> $active
     */
    private function reload(array $active): void
    {
        $store = new \ReflectionProperty($this->game->bga->globals, 'store');
        $values = $store->getValue($this->game->bga->globals);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = [self::A, self::B];
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $store->setValue($game->bga->globals, $values);
        // 統計も DB に残るもの。新しい Game の統計の入れ物に、前の値を移す
        foreach ([[$this->game->bga->playerStats, $game->bga->playerStats], [$this->game->bga->tableStats, $game->bga->tableStats]] as [$old, $new]) {
            foreach ((new \ReflectionObject($old))->getProperties() as $property) {
                $property->setValue($new, $property->getValue($old));
            }
        }
        $this->adopt($game);
        $game->gamestate->start(StateId::EFFECT_CHOICE);
        $game->gamestate->activePlayers = $active;
    }

    // ---- (g) 違反 ----

    public function testRuleViolationsAreRejectedAndLeaveTheRequestInPlace(): void
    {
        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $flag = $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $crew = $this->mk(CardKey::Crew, Zone::Deck, self::A, 1);
        $other = $this->mk(CardKey::TornMap, Zone::Deck, self::A, 2); // [地球] でない
        $this->runner()->enqueueEffect(self::A, $a105, Trigger::Draw, 0);
        $this->begin();
        self::assertSame([self::A], $this->game->gamestate->activePlayers);

        // 候補にないカード・存在しない ID・重複
        foreach ([[$other->id], [999999], [$flag->id, $flag->id]] as $ids) {
            $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => $ids]));
        }
        // 枚数の違反（強制の 1 枚）
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => []]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => null]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => [$flag->id, $crew->id]]));
        // 要求の種類と合わない回答
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectConfirm', ['yes' => true]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectOrder', ['order' => [$flag->id]]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectAssign', ['cardIds' => [$flag->id], 'destIndexes' => [0]]));
        // アクティブでない人（人・AI）は呼べない。型の合わない引数・余分な引数も通らない
        $this->expectLogicFailure(fn() => $this->act(self::B, 'actEffectPick', ['cardIds' => [$flag->id]]));
        $this->expectLogicFailure(fn() => $this->act(AiSeat::ID, 'actEffectPick', ['cardIds' => [$flag->id]]));
        $this->expectLogicFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => $flag->id]));
        $this->expectLogicFailure(fn() => $this->act(self::A, 'actEffectConfirm', ['yes' => 1]));
        $this->expectLogicFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => [$flag->id], 'extra' => 1]));

        // どれも何も動かしていない
        self::assertSame([self::A], array_keys($this->globals->effectRequests()));
        self::assertSame(Zone::Deck, $this->zoneOf($flag));
        self::assertSame('EffectChoice', $this->stateName());
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$flag->id]]);
        self::assertSame(Zone::Dock, $this->zoneOf($flag));
    }

    public function testAssignRejectsAnEmptyAnswerAnAbsentDestinationAnAbsentCardAndADuplicate(): void
    {
        $this->newGame();
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        $this->mk(CardKey::Crew, Zone::Deck, self::A, 0);
        $top = $this->mk(CardKey::Flag, Zone::Deck, self::A, 1);
        $this->runner()->enqueueEffect(self::A, $a104, Trigger::Draw, 0);
        $this->begin();
        $request = $this->args()['_private'][self::A];
        $dock = (int) array_search('dock', $request['dests'], true);

        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectAssign', ['cardIds' => [], 'destIndexes' => []]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectAssign', ['cardIds' => [$top->id], 'destIndexes' => []]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectAssign', ['cardIds' => [$top->id], 'destIndexes' => [9]]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectAssign', ['cardIds' => [999999], 'destIndexes' => [$dock]]));
        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectAssign', ['cardIds' => [$top->id, $top->id], 'destIndexes' => [$dock, $dock]]));
        self::assertSame(Zone::Deck, $this->zoneOf($top));

        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$top->id], 'destIndexes' => [$dock]]);
        self::assertSame(Zone::Dock, $this->zoneOf($top));
    }

    // ---- (h) AI は状態 27 に入らない ----

    public function testAnAiOwnerResolvesInPlaceAndNeverEntersStateTwentySeven(): void
    {
        $this->newGame();
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, AiSeat::ID);
        $this->mk(CardKey::Crew, Zone::Deck, AiSeat::ID, 0);
        $top = $this->mk(CardKey::Flag, Zone::Deck, AiSeat::ID, 1);
        $this->runner()->enqueueEffect(AiSeat::ID, $a104, Trigger::Draw, 0);

        $this->begin();

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame($top->id, $this->cards->peekTop(Zone::Deck, AiSeat::ID, 1)[0]->id, 'AI は上に戻す（020 §6-3）');
        self::assertSame([], $this->globals->effectQueue());
    }

    // ---- 公開してよい情報だけ ----

    public function testGetArgsGivesCandidatesOnlyToTheChoosingPlayer(): void
    {
        $this->newGame();
        $this->setUpTwoRequests();
        $this->begin(StateId::EFFECT_CHOICE);

        $args = $this->args();

        self::assertSame(['pending', '_private'], array_keys($args));
        foreach ($args['pending'] as $entry) {
            self::assertSame(['playerId', 'sourceCardId', 'sourceCardNo'], array_keys($entry), '誰が・どのカードの効果で、だけ');
        }
        self::assertEqualsCanonicalizing([self::A, self::B], array_column($args['pending'], 'playerId'));
        $aIds = self::idsOf($args['_private'][self::A]['candidates']);
        $bIds = self::idsOf($args['_private'][self::B]['candidates']);
        self::assertNotSame([], $aIds);
        self::assertNotSame([], $bIds);
        self::assertSame([], array_intersect($aIds, $bIds), '人ごとの _private は、その人の候補だけ');
        $public = $args;
        unset($public['_private']);
        $json = json_encode($public, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('candidates', $json);
        self::assertStringNotContainsString('prompt', $json);
        // 内部の項目（ゾンビの行き先など）は _private にも出さない
        self::assertSame(
            ['type', 'source', 'candidates', 'min', 'max', 'dests', 'items', 'optional', 'prompt'],
            array_keys($args['_private'][self::A]),
        );
    }

    public function testTheRandomHumansPolicyCanAnswerAPickRequest(): void
    {
        // 通しのテストが使う運転役が、状態 27 の要求から許される回答を作って、本物のアクションを呼べる
        $this->newGame();
        $this->setUpTwoRequests();
        $this->begin(StateId::EFFECT_CHOICE);
        $humans = new RandomHumans($this->game->gamestate, new SeededRandom(3), [self::A, self::B], static fn(): int => 0);
        try {
            $humans->move();
            $humans->move();
        } catch (QueueEnded) {
        }

        self::assertSame(['actEffectPick' => 2], $humans->actionCounts);
        self::assertSame([], $this->globals->effectRequests());
    }

    // ---- 補助 ----

    private function expectUserFailure(\Closure $call): void
    {
        try {
            $call();
        } catch (UserException) {
            return;
        }
        self::fail('the action should have been rejected with a user error');
    }

    private function expectLogicFailure(\Closure $call): void
    {
        try {
            $call();
        } catch (\LogicException) {
            return;
        }
        self::fail('the state machine should have rejected the call');
    }
}
