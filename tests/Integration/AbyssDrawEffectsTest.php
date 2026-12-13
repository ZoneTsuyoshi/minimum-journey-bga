<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\GameFramework\UserException;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Schema;

/**
 * ドロー時の ABYSS の効果（021 §6-2・§9・§13-1。I-44a1）を、本物の `Game` と状態クラス（30 → 27 / 44 → 30）で、代用品の状態機械の上で動かす。
 * ABYSS のカードは本物のゲームに出ない（I-46 まで）ので、準備のあとに DB のカードをすべて消して必要なカードだけを置き、グローバル値 abyss を true にして、
 * 状態 30（DrawResolve）から始める。ドロー時の解決が終わって状態 20（PrepStepStart）に入ろうとしたところで止める。
 * 期待値は 021 §9 の表・§6-2・§6-6、裁定（Q 番号をテスト名に付けたもの）と 016 から導く（実装に合わせない）。
 * 山札は「山札の上から数えた順（先頭が一番上）」で作る。席順は [A, B]（と、人が 2 人のときは AI）。
 */
final class AbyssDrawEffectsTest extends DatabaseTestCase
{
    private const A = 2441001;
    private const B = 2441002;
    private const C = 2441003;

    private Game $game;
    /** @var list<int> */
    private array $humans = [];

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    // ---- 組み立て ----

    /**
     * 準備を済ませたゲーム（人 2 人なら AI つき、3 人以上は人だけ）の、カードをすべて消して ABYSS を有効にする。
     *
     * @param list<int> $ids
     */
    private function newGame(array $ids = [self::A, self::B]): void
    {
        $this->humans = $ids;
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
        // ドロー時の解決が終わって、準備の次の段（20）に入る直前で止める
        $game->gamestate->beforeEnter = static function ($state): void {
            if ($state->frameworkId() === StateId::PREP_STEP_START) {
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

    /**
     * 整備場に置く（先に作ったものが左）。
     */
    private function docked(CardKey $key, int $playerId, int $order, bool $sideways = false): Card
    {
        $card = $this->mk($key, Zone::Dock, $playerId, $order);
        $this->cards->setSideways($card, $sideways);
        return $this->cards->get($card->id);
    }

    /**
     * ドローしたカード（準備場の最後）を置いて、ドロー時の解決の行にする。
     *
     * @param array<int, Card> $drawn プレイヤー ID => 引いたカード
     */
    private function resolve(array $drawn): void
    {
        $this->game->drawResolver->enqueue($drawn);
        $this->begin();
    }

    private function begin(int $stateId = StateId::DRAW_RESOLVE): void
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
    private function request(int $playerId): array
    {
        return $this->game->gamestate->args()['_private'][$playerId];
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

    /**
     * @return list<string> 送った通知の名前（begin 以降）
     */
    private function notificationNames(int $from = 0): array
    {
        return array_column(array_slice($this->game->bga->notify->log, $from), 'name');
    }

    private function logCount(): int
    {
        return count($this->game->bga->notify->log);
    }

    /**
     * 山札を上から数えた ID の列。
     *
     * @return list<int>
     */
    private function deckIds(int $playerId): array
    {
        return array_map(static fn(Card $c): int => $c->id, $this->cards->peekTop(Zone::Deck, $playerId, $this->cards->count(Zone::Deck, $playerId)));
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

    // ================= 接続（ドロー時の解決 → 27 → 30） =================

    public function testAnAbyssDrawEffectGoesFromStateThirtyToTwentySevenAndBackToThirtyThenOn(): void
    {
        $this->newGame();
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        $top = $this->deck(self::A, [CardKey::Flag, CardKey::Crew])[0];

        $this->resolve([self::A => $a104]);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame([self::A], $this->game->gamestate->activePlayers);
        self::assertSame(StateId::DRAW_RESOLVE, $this->runner()->resumeState(), '戻り先は 30');
        $request = $this->request(self::A);
        self::assertSame('assign', $request['type']);
        self::assertSame([$top->id], self::idsOf($request['candidates']));
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$top->id], 'destIndexes' => [(int) array_search('dock', $request['dests'], true)]]);

        self::assertSame(Zone::Dock, $this->zoneOf($top));
        self::assertNull($this->runner()->resumeState());
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(2, $this->game->gamestate->entryCounts['DrawResolve'], '27 から 30 へ戻った');
    }

    public function testAnAbyssCardWithNothingToChooseNeverLeavesStateThirty(): void
    {
        $this->newGame();
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A); // 山札が空なら何もしない

        $this->resolve([self::A => $a104]);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
        self::assertArrayNotHasKey('AcquireDispatch', $this->game->gamestate->entryCounts);
        self::assertSame(1, $this->game->gamestate->entryCounts['DrawResolve']);
    }

    public function testDrawResolverIsHandedTheSameRunnerAsTheAcquirePhase(): void
    {
        $this->newGame();
        $property = new \ReflectionProperty($this->game->drawResolver, 'runner');
        self::assertSame($this->runner(), $property->getValue($this->game->drawResolver));
    }

    // ================= カードごと =================

    // ---- A102 やんちゃなドライバー・A127 異世界の古文書（縦 → 横。整備ではない。Q342） ----

    public function testA102TurnsOneUprightDockCardSidewaysAndItsOnDockDoesNotTriggerQ342(): void
    {
        $this->newGame();
        $a102 = $this->mk(CardKey::NaughtyScrewdriver, Zone::Prep, self::A);
        $a114 = $this->docked(CardKey::WeaversTear, self::A, 1);
        $upright = $this->docked(CardKey::Flag, self::A, 2);
        $sideways = $this->docked(CardKey::Crew, self::A, 3, true);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0); // A114 が働けば、獲得の選択が出る

        $this->resolve([self::A => $a102]);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame('pick', $request['type']);
        self::assertEqualsCanonicalizing([$a114->id, $upright->id], self::idsOf($request['candidates']), '縦のカードだけ');
        self::assertSame(0, $request['min']);
        self::assertSame(1, $request['max']);
        self::assertTrue($request['optional']);
        $from = $this->logCount();
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$a114->id]]);

        self::assertTrue($this->cards->get($a114->id)->sideways);
        self::assertFalse($this->cards->get($upright->id)->sideways);
        self::assertSame(Zone::Dock, $this->zoneOf($a114), '整備場の中で向きを変えるだけ');
        self::assertSame(1, $this->cards->get($a114->id)->order, '整備した順は変わらない');
        self::assertContains('dockTurned', $this->notificationNames($from));
        self::assertArrayNotHasKey('AcquireDispatch', $this->game->gamestate->entryCounts, '整備時（A114）は出ない（Q342）');
        self::assertSame([], $this->globals->effectRequests());
        self::assertNotNull($sideways);
    }

    public function testA102CanBeDeclinedWithZeroCardsAndWithoutAnyUprightCardItDoesNothing(): void
    {
        $this->newGame();
        $a102 = $this->mk(CardKey::NaughtyScrewdriver, Zone::Prep, self::A);
        $upright = $this->docked(CardKey::Flag, self::A, 1);
        $this->resolve([self::A => $a102]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => []]);
        self::assertFalse($this->cards->get($upright->id)->sideways, '使わない');
        self::assertSame([], $this->globals->effectRequests());

        $this->newGame();
        $a102 = $this->mk(CardKey::NaughtyScrewdriver, Zone::Prep, self::A);
        $this->docked(CardKey::Flag, self::A, 1, true);
        $this->resolve([self::A => $a102]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, '縦のカードがなければ何も出ない');
    }

    public function testA102RejectsTwoCardsAndASidewaysCard(): void
    {
        $this->newGame();
        $a102 = $this->mk(CardKey::NaughtyScrewdriver, Zone::Prep, self::A);
        $one = $this->docked(CardKey::Flag, self::A, 1);
        $two = $this->docked(CardKey::Crew, self::A, 2);
        $this->resolve([self::A => $a102]);

        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => [$one->id, $two->id]]));
        self::assertFalse($this->cards->get($one->id)->sideways);
    }

    public function testA127TurnsAnyNumberOfUprightDockCardsSideways(): void
    {
        $this->newGame();
        $a127 = $this->mk(CardKey::OtherworldCodex, Zone::Prep, self::A);
        $x = $this->docked(CardKey::Flag, self::A, 1);
        $y = $this->docked(CardKey::Crew, self::A, 2);
        $z = $this->docked(CardKey::TornMap, self::A, 3);
        $this->resolve([self::A => $a127]);

        $request = $this->request(self::A);
        self::assertSame(3, $request['max'], '縦の好きな枚数');
        self::assertFalse($request['optional'], '「してよい」ではない（0 枚も選べるだけ）');
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$x->id, $z->id]]);

        self::assertTrue($this->cards->get($x->id)->sideways);
        self::assertFalse($this->cards->get($y->id)->sideways);
        self::assertTrue($this->cards->get($z->id)->sideways);
        self::assertSame([], $this->globals->effectRequests());
    }

    // ---- A103 テレポーション・アイ ----

    public function testA103DocksThePreviousCardAndRefillsOneQ058Q057(): void
    {
        $this->newGame();
        $prev = $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $a103 = $this->mk(CardKey::TeleportationEye, Zone::Prep, self::A, 1);
        [$next] = $this->deck(self::A, [CardKey::DrowsySecondHand, CardKey::Crew]); // 補充したカードのドロー時は出ない（Q057）

        $this->resolve([self::A => $a103]);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame('confirm', $request['type']);
        self::assertSame([$prev->id], self::idsOf($request['candidates']));
        self::assertTrue($request['optional']);
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        self::assertSame(Zone::Dock, $this->zoneOf($prev));
        self::assertTrue($this->cards->get($prev->id)->sideways, '整備は横向き');
        self::assertSame(Zone::Prep, $this->zoneOf($next), '補充 1');
        self::assertSame(1, $this->game->gamestate->entryCounts['EffectChoice'], '補充したカードの A104 は働かない（Q057）');
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testA103DoesNothingWhenDeclinedOrWithoutAFaceUpPreviousCardQ058(): void
    {
        $this->newGame();
        $prev = $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $a103 = $this->mk(CardKey::TeleportationEye, Zone::Prep, self::A, 1);
        [$top] = $this->deck(self::A, [CardKey::Crew]);
        $this->resolve([self::A => $a103]);
        $this->act(self::A, 'actEffectConfirm', ['yes' => false]);
        self::assertSame(Zone::Prep, $this->zoneOf($prev));
        self::assertSame(Zone::Deck, $this->zoneOf($top), '補充もしない');

        $this->newGame(); // 直前のカードがない（先頭）
        $a103 = $this->mk(CardKey::TeleportationEye, Zone::Prep, self::A, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $this->resolve([self::A => $a103]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);

        $this->newGame(); // 直前のカードが横向き（準備失敗）
        $sidewaysPrev = $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $this->cards->setSideways($sidewaysPrev, true);
        $a103 = $this->mk(CardKey::TeleportationEye, Zone::Prep, self::A, 1);
        $this->resolve([self::A => $a103]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
    }

    public function testA103ResolvesTheDockedCardsOnDockBeforeTheRefillR10(): void
    {
        $this->newGame();
        $a114 = $this->mk(CardKey::WeaversTear, Zone::Prep, self::A, 0);
        $a103 = $this->mk(CardKey::TeleportationEye, Zone::Prep, self::A, 1);
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->deck(self::A, [CardKey::Flag]);

        $this->resolve([self::A => $a103]);
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        // 整備時（A114）の獲得の選択が先。補充はそのあと
        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame($a114->cardNo, $this->request(self::A)['source']['cardNo']);
        self::assertSame(1, $this->cards->count(Zone::Prep, self::A), '補充はまだ');
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$map->id]]);

        self::assertSame(Zone::Prep, $this->zoneOf($map), '補充するのは、整備時で山札の上に獲得したカード');
        self::assertSame(2, $this->cards->count(Zone::Prep, self::A));
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testA103ForAnAttachedCardUsesTheCardBeforeTheHostQ058(): void
    {
        $this->newGame();
        $before = $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $host = $this->mk(CardKey::MysteryPart, Zone::Prep, self::A, 1);
        $this->deck(self::A, [CardKey::TeleportationEye, CardKey::Crew]); // 146 の付加カードは山札の上

        $this->resolve([self::A => $host]);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame(CardKey::TeleportationEye->typeId(), $request['source']['cardNo']);
        self::assertSame([$before->id], self::idsOf($request['candidates']), '付加カードの「直前」は、付け先の直前');
    }

    // ---- A104・A115・A105・A122 を、ドロー時の解決から ----

    public function testA115BanishingAnA109RunsItsOnBanishThroughStateFortyFourAndComesBackToThirtyQ344(): void
    {
        $this->newGame();
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::SparrowBox, CardKey::Flag]);
        $a109 = $this->cards->peekTop(Zone::Deck, self::A, 1)[0];
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->resolve([self::A => $a115]);
        $request = $this->request(self::A);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$a109->id], 'destIndexes' => [(int) array_search('banish', $request['dests'], true)]]);

        self::assertSame(Zone::Void, $this->zoneOf($a109));
        self::assertSame('EffectChoice', $this->stateName(), '除外時（A109）の選択');
        self::assertSame(StateId::ACQUIRE_DISPATCH, $this->runner()->resumeState(), '列の解決は 44 から');
        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$map->id]]);

        self::assertSame($map->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertSame(2, $this->game->gamestate->entryCounts['EffectChoice']);
        self::assertSame(3, $this->game->gamestate->entryCounts['DrawResolve'], '最初・27（同時の要求）の後・44（除外時の列）の後');
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testNestedOnBanishGainAndTheGainedCardsStandardOnGainAreResolvedBeforeReturningToTheDrawResolution(): void
    {
        $this->newGame();
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::SparrowBox, CardKey::Flag]);
        $a109 = $this->cards->peekTop(Zone::Deck, self::A, 1)[0];
        $vacuum = $this->mk(CardKey::DustVacuum, Zone::Row, 4, 0); // 獲得時: コスト 4 以下を無料で獲得（STANDARD の 136）
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->resolve([self::A => $a115]);
        $request = $this->request(self::A);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$a109->id], 'destIndexes' => [(int) array_search('banish', $request['dests'], true)]]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$vacuum->id]]);

        self::assertSame('FreeAcquireChoice', $this->stateName(), '獲得した 136 の獲得時の効果が、30 に戻る前に解決される');
        $this->act(self::A, 'actFreeAcquire', ['type' => 'row', 'ref' => $map->id]);

        self::assertSame(Zone::Acquired, $this->zoneOf($map));
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(3, $this->game->gamestate->entryCounts['DrawResolve'], '30 に戻るのは、27 の後と 44 の後');
    }

    public function testA105AndA122WorkFromTheDrawResolution(): void
    {
        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        [$flag, $crew] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->resolve([self::A => $a105]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$flag->id]]);
        self::assertSame(Zone::Dock, $this->zoneOf($flag));
        self::assertSame(Zone::Deck, $this->zoneOf($crew));
        self::assertSame([], $this->globals->effectRequests());

        $this->newGame();
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::A);
        [$first] = $this->deck(self::A, [CardKey::Crew, CardKey::Flag]);
        $this->resolve([self::A => $a122]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$first->id]]);
        self::assertSame(Zone::Dock, $this->zoneOf($first));
        self::assertContains('deckShuffled', $this->notificationNames());
    }

    // ---- A106 エマージェンシーボタン ----

    public function testA106PutsOneDockCardOnTopOfTheDeckAndItCanBeDeclinedQ331(): void
    {
        $this->newGame();
        $a106 = $this->mk(CardKey::EmergencyButton, Zone::Prep, self::A);
        $left = $this->docked(CardKey::Flag, self::A, 1, true);
        $right = $this->docked(CardKey::Crew, self::A, 2);
        [$old] = $this->deck(self::A, [CardKey::TornMap]);
        $this->resolve([self::A => $a106]);

        $request = $this->request(self::A);
        self::assertEqualsCanonicalizing([$left->id, $right->id], self::idsOf($request['candidates']), '縦・横のどちらも');
        self::assertTrue($request['optional']);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$left->id]]);

        self::assertSame($left->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertFalse($this->cards->get($left->id)->sideways, '山札の上は縦向き');
        self::assertSame(Zone::Deck, $this->zoneOf($old));
        self::assertSame(Zone::Dock, $this->zoneOf($right));
        self::assertContains('dockMoved', $this->notificationNames());

        $this->newGame();
        $a106 = $this->mk(CardKey::EmergencyButton, Zone::Prep, self::A);
        $kept = $this->docked(CardKey::Flag, self::A, 1);
        $this->resolve([self::A => $a106]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => []]);
        self::assertSame(Zone::Dock, $this->zoneOf($kept), '使わない');
    }

    // ---- A131 トリニティ精錬炉 ----

    public function testA131DocksTheTopThreeThenMayPutOneDockCardOnTopQ475Q331(): void
    {
        $this->newGame();
        $a131 = $this->mk(CardKey::TrinitySmelter, Zone::Prep, self::A);
        $old = $this->docked(CardKey::Flag, self::A, 1);
        [$c1, $c2, $c3, $c4] = $this->deck(self::A, [CardKey::Crew, CardKey::TornMap, CardKey::StarterShip, CardKey::LaserSight]);

        $this->resolve([self::A => $a131]);

        self::assertSame([Zone::Dock, Zone::Dock, Zone::Dock, Zone::Deck], [$this->zoneOf($c1), $this->zoneOf($c2), $this->zoneOf($c3), $this->zoneOf($c4)], '山札の上から 3 枚（Q475）');
        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertEqualsCanonicalizing([$old->id, $c1->id, $c2->id, $c3->id], self::idsOf($request['candidates']), '整備場のすべてのカード（いま整備した 3 枚も）');
        self::assertSame(0, $request['min']);
        self::assertSame(1, $request['max']);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$c2->id]]);

        self::assertSame($c2->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testA131WithFewerThanThreeCardsDocksWhatThereIsAndTheLastStepCanBeSkipped(): void
    {
        $this->newGame();
        $a131 = $this->mk(CardKey::TrinitySmelter, Zone::Prep, self::A);
        [$only] = $this->deck(self::A, [CardKey::Crew]);

        $this->resolve([self::A => $a131]);

        self::assertSame(Zone::Dock, $this->zoneOf($only));
        $this->act(self::A, 'actEffectPick', ['cardIds' => []]);
        self::assertSame(Zone::Dock, $this->zoneOf($only), '戻さない');
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testA131ResolvesTheOnDockOfTheThreeBeforeTheOptionalPutBackR10(): void
    {
        $this->newGame();
        $a131 = $this->mk(CardKey::TrinitySmelter, Zone::Prep, self::A);
        [$a114] = $this->deck(self::A, [CardKey::WeaversTear, CardKey::Crew, CardKey::Flag]);
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->resolve([self::A => $a131]);

        self::assertSame($a114->cardNo, $this->request(self::A)['source']['cardNo'], 'まず整備時（A114）');
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$map->id]]);
        self::assertSame($a131->cardNo, $this->request(self::A)['source']['cardNo'], 'そのあとに「整備場の 1 枚を山札の上に置く」');
        self::assertSame($map->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
    }

    // ---- A132 極小ワームホール生成器（優先度 3） ----

    public function testA132BanishesTheTopCardThenGainsUpToItsCostPlusTwoOnTopOfTheDeckQ474(): void
    {
        $this->newGame();
        $a132 = $this->mk(CardKey::MicroWormholeMaker, Zone::Prep, self::A);
        [$top] = $this->deck(self::A, [CardKey::WeaversTear, CardKey::Flag]); // コスト 4 → 6 以下
        $cost6 = $this->mk(CardKey::FluffyBed, Zone::Row, 6, 0);
        $cost8 = $this->mk(CardKey::AuroraCurtain, Zone::Row, 10, 0);
        $cost4 = $this->mk(CardKey::DustVacuum, Zone::Row, 4, 0);

        $this->resolve([self::A => $a132]);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame(StateId::ACQUIRE_DISPATCH, $this->runner()->resumeState(), '優先度 3 は列に積んで 44 から');
        $first = $this->request(self::A);
        self::assertSame('assign', $first['type']);
        self::assertSame([$top->id], self::idsOf($first['candidates']), '見てから決める（Q474）');
        self::assertTrue($first['optional']);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$top->id], 'destIndexes' => [(int) array_search('banish', $first['dests'], true)]]);

        self::assertSame(Zone::Void, $this->zoneOf($top));
        $second = $this->request(self::A);
        self::assertSame('pick', $second['type']);
        $ids = self::idsOf($second['candidates']);
        self::assertEqualsCanonicalizing([$cost6->id, $cost4->id], array_values(array_filter($ids, static fn(int $id): bool => $id > 0)), 'コスト 4 + 2 以下');
        self::assertNotContains($cost8->id, $ids);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$cost6->id]]);

        self::assertSame($cost6->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id, '山札の一番上に獲得');
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testA132KeepingTheTopCardDoesNothingElseAndAnEmptyDeckDoesNothing(): void
    {
        $this->newGame();
        $a132 = $this->mk(CardKey::MicroWormholeMaker, Zone::Prep, self::A);
        [$top] = $this->deck(self::A, [CardKey::Flag]);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->resolve([self::A => $a132]);
        $request = $this->request(self::A);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$top->id], 'destIndexes' => [(int) array_search('deckTop', $request['dests'], true)]]);
        self::assertSame($top->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertSame([], $this->globals->effectRequests());

        $this->newGame();
        $a132 = $this->mk(CardKey::MicroWormholeMaker, Zone::Prep, self::A);
        $this->resolve([self::A => $a132]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
    }

    public function testA132ResolvesTheBanishedCardsOnBanishBeforeItsOwnGainR10(): void
    {
        $this->newGame();
        $a132 = $this->mk(CardKey::MicroWormholeMaker, Zone::Prep, self::A);
        [$a109] = $this->deck(self::A, [CardKey::SparrowBox, CardKey::Flag]); // コスト 2 → 4 以下
        $cost6 = $this->mk(CardKey::FluffyBed, Zone::Row, 6, 0);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $cost4 = $this->mk(CardKey::DustVacuum, Zone::Row, 4, 0);

        $this->resolve([self::A => $a132]);
        $first = $this->request(self::A);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$a109->id], 'destIndexes' => [(int) array_search('banish', $first['dests'], true)]]);

        // 除外時（A109。コスト 6 以下）が先
        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$cost6->id]]);
        // A132 の獲得（コスト 2 + 2 以下）
        self::assertSame($a132->cardNo, $this->request(self::A)['source']['cardNo']);
        $ids = self::idsOf($this->request(self::A)['candidates']);
        self::assertEqualsCanonicalizing([$cost2->id, $cost4->id], array_values(array_filter($ids, static fn(int $id): bool => $id > 0)));
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$cost2->id]]);

        self::assertSame([$cost2->id, $cost6->id], array_slice($this->deckIds(self::A), 0, 2), '後に獲得した A132 のカードが一番上');
    }

    // ---- A134 質量同調化の門（優先度 3） ----

    public function testA134SwapsADockCardWithARowCardOfTheSameCostAndTheOnDockDoesNotTriggerQ389(): void
    {
        $this->newGame();
        $a134 = $this->mk(CardKey::MassSyncGate, Zone::Prep, self::A);
        $docked = $this->docked(CardKey::VeteransToolkit, self::A, 1, true); // コスト 4
        $other = $this->docked(CardKey::Flag, self::A, 2);
        $a114 = $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0); // コスト 4。整備場に来ても整備時は出ない
        $cost6 = $this->mk(CardKey::FluffyBed, Zone::Row, 6, 0);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->resolve([self::A => $a134]);

        $first = $this->request(self::A);
        self::assertSame([$docked->id], self::idsOf($first['candidates']), '同じコストが探査列にある整備場のカードだけ');
        self::assertTrue($first['optional']);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$docked->id]]);
        $second = $this->request(self::A);
        self::assertSame([$a114->id], self::idsOf($second['candidates']), '同じコストの探査列のカード');
        self::assertNotContains($cost6->id, self::idsOf($second['candidates']));
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$a114->id]]);

        $nowDocked = $this->cards->get($a114->id);
        self::assertSame(Zone::Dock, $nowDocked->zone);
        self::assertTrue($nowDocked->sideways, '出したカードと同じ向き（Q389）');
        self::assertSame(1, $nowDocked->order, '出したカードの順');
        self::assertSame(Zone::Row, $this->zoneOf($docked));
        self::assertSame(Zone::Dock, $this->zoneOf($other));
        self::assertSame(1, $this->game->gamestate->entryCounts['EffectChoice'], '整備時（A114）の選択は出ない。27 は 1 回（続きの要求は同じ状態の中）');
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testA134EndsTheReservationOfASwappedRowCardAndCanBeDeclinedOrHaveNothingToSwap(): void
    {
        $this->newGame();
        $a134 = $this->mk(CardKey::MassSyncGate, Zone::Prep, self::A);
        $docked = $this->docked(CardKey::VeteransToolkit, self::A, 1);
        $row = $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0);
        $this->globals->setLockedCard(['player_id' => self::B, 'card_id' => $row->id]);
        $this->resolve([self::A => $a134]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$docked->id]]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$row->id]]);
        self::assertNull($this->globals->lockedCard(), '予約した列のカードが列を離れたので、予約も終わる（138 と同じ）');

        $this->newGame();
        $a134 = $this->mk(CardKey::MassSyncGate, Zone::Prep, self::A);
        $docked = $this->docked(CardKey::VeteransToolkit, self::A, 1);
        $row = $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0);
        $this->resolve([self::A => $a134]);
        $this->act(self::A, 'actEffectPick', ['cardIds' => []]);
        self::assertSame(Zone::Dock, $this->zoneOf($docked));
        self::assertSame(Zone::Row, $this->zoneOf($row));
        self::assertSame([], $this->globals->effectRequests());

        $this->newGame();
        $a134 = $this->mk(CardKey::MassSyncGate, Zone::Prep, self::A);
        $this->docked(CardKey::Flag, self::A, 1); // コストなし
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->resolve([self::A => $a134]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
    }

    // ---- A143 亜空間収納 ----

    public function testA143SearchesTwoCardsAndPutsThemOnTopInTheChosenOrderAndShufflesTheRest(): void
    {
        $this->newGame();
        $a143 = $this->mk(CardKey::SubspaceStorage, Zone::Prep, self::A);
        [$c1, $c2, $c3, $c4] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::StarterShip]);
        $this->resolve([self::A => $a143]);

        $confirm = $this->request(self::A);
        self::assertSame('confirm', $confirm['type']);
        self::assertSame([], $confirm['candidates'], 'するかどうかを決める前に、山札の中身は出さない');
        $from = $this->logCount();
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        $pick = $this->request(self::A);
        self::assertSame('pick', $pick['type']);
        self::assertSame(2, $pick['min']);
        self::assertSame(2, $pick['max']);
        self::assertCount(4, $pick['candidates']);
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$c3->id, $c1->id]]);

        // ID は付け替わるので、カード番号で確かめる
        $top = $this->cards->peekTop(Zone::Deck, self::A, 2);
        self::assertSame([$c3->cardNo, $c1->cardNo], [$top[0]->cardNo, $top[1]->cardNo], '先に選んだカードが一番上（Q403 の本人の順）');
        self::assertSame(4, $this->cards->count(Zone::Deck, self::A));
        self::assertContains('deckShuffled', $this->notificationNames($from));
        self::assertNotNull($c2);
        self::assertNotNull($c4);
    }

    public function testA143DeclinedOrWithAnEmptyDeckDoesNotLookOrShuffle(): void
    {
        $this->newGame();
        $a143 = $this->mk(CardKey::SubspaceStorage, Zone::Prep, self::A);
        $before = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $order = $this->deckIds(self::A);
        $this->resolve([self::A => $a143]);
        $from = $this->logCount();
        $this->act(self::A, 'actEffectConfirm', ['yes' => false]);
        self::assertSame($order, $this->deckIds(self::A));
        self::assertNotContains('deckShuffled', $this->notificationNames($from));
        self::assertNotContains('deckLooked', $this->notificationNames($from));
        self::assertCount(3, $before);

        $this->newGame();
        $a143 = $this->mk(CardKey::SubspaceStorage, Zone::Prep, self::A);
        $this->resolve([self::A => $a143]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
    }

    public function testA143WithOneCardLeftSearchesForThatCardOnly(): void
    {
        $this->newGame();
        $a143 = $this->mk(CardKey::SubspaceStorage, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::Flag]);
        $this->resolve([self::A => $a143]);
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);
        $pick = $this->request(self::A);
        self::assertSame(1, $pick['min']);
        self::assertSame(1, $pick['max']);
    }

    // ---- A146 ヴィア・ルキス ----

    public function testA146DocksUpToFourOfTheDeckAndAlwaysShufflesQ521(): void
    {
        $this->newGame();
        $a146 = $this->mk(CardKey::ViaLucis, Zone::Prep, self::A, 0);
        $prep = $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $acquired = $this->mk(CardKey::Crew, Zone::Acquired, self::A);
        $docked = $this->docked(CardKey::TornMap, self::A, 1);
        [$d1, $d2] = $this->deck(self::A, [CardKey::StarterShip, CardKey::LaserSight]);

        $this->resolve([self::A => $a146]);

        $request = $this->request(self::A);
        self::assertEqualsCanonicalizing([$a146->id, $prep->id, $acquired->id, $d1->id, $d2->id], self::idsOf($request['candidates']), '山札・準備場・獲得したカード。整備場のカードは選べない（Q521）');
        self::assertNotContains($docked->id, self::idsOf($request['candidates']));
        self::assertSame(0, $request['min']);
        self::assertSame(4, $request['max']);
        $from = $this->logCount();
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$prep->id, $acquired->id, $d1->id]]);

        self::assertSame([Zone::Dock, Zone::Dock, Zone::Dock], [$this->zoneOf($prep), $this->zoneOf($acquired), $this->zoneOf($d1)]);
        self::assertContains('deckShuffled', $this->notificationNames($from));
        self::assertSame(Zone::Prep, $this->zoneOf($a146));
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testA146WithZeroCardsStillShufflesTheDeckAndCannotTakeFiveQ365(): void
    {
        $this->newGame();
        $a146 = $this->mk(CardKey::ViaLucis, Zone::Prep, self::A);
        $cards = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::StarterShip, CardKey::LaserSight]);
        $this->resolve([self::A => $a146]);

        $this->expectUserFailure(fn() => $this->act(self::A, 'actEffectPick', ['cardIds' => array_map(static fn(Card $c): int => $c->id, $cards)]));
        $from = $this->logCount();
        $this->act(self::A, 'actEffectPick', ['cardIds' => []]);

        self::assertContains('deckShuffled', $this->notificationNames($from), '0 枚でもシャッフルする');
        self::assertSame(5, $this->cards->count(Zone::Deck, self::A));
        self::assertSame([], $this->globals->effectRequests());
    }

    // ---- A147 理の予言書 ----

    public function testA147AssignsEachOfTheTopThreeAndOrdersTheOnesPutOnTop(): void
    {
        $this->newGame();
        $a147 = $this->mk(CardKey::BookOfProvidence, Zone::Prep, self::A);
        [$c1, $c2, $c3, $c4] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::StarterShip]);
        $this->resolve([self::A => $a147]);

        $request = $this->request(self::A);
        self::assertSame('assign', $request['type']);
        self::assertSame([$c1->id, $c2->id, $c3->id], self::idsOf($request['candidates']), '上から 3 枚');
        self::assertEqualsCanonicalizing(['dock', 'banish', 'deckTop', 'deckBottom'], $request['dests']);
        $dest = static fn(string $d): int => (int) array_search($d, $request['dests'], true);
        // c1 → 整備、c2・c3 → 上
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$c1->id, $c2->id, $c3->id], 'destIndexes' => [$dest('dock'), $dest('deckTop'), $dest('deckTop')]]);

        self::assertSame(Zone::Dock, $this->zoneOf($c1));
        $order = $this->request(self::A);
        self::assertSame('order', $order['type'], '上に置くカードが 2 枚なので順を選ぶ');
        self::assertEqualsCanonicalizing([$c2->id, $c3->id], $order['items']);
        $this->act(self::A, 'actEffectOrder', ['order' => [$c3->id, $c2->id]]);

        self::assertSame([$c3->id, $c2->id, $c4->id], $this->deckIds(self::A), '先頭が一番上');
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testA147BanishesAndPutsOnTheBottomInTheChosenOrder(): void
    {
        $this->newGame();
        $a147 = $this->mk(CardKey::BookOfProvidence, Zone::Prep, self::A);
        [$c1, $c2, $c3, $c4] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::StarterShip]);
        $this->resolve([self::A => $a147]);
        $request = $this->request(self::A);
        $dest = static fn(string $d): int => (int) array_search($d, $request['dests'], true);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$c1->id, $c2->id, $c3->id], 'destIndexes' => [$dest('banish'), $dest('deckBottom'), $dest('deckBottom')]]);

        self::assertSame(Zone::Void, $this->zoneOf($c1));
        $order = $this->request(self::A);
        self::assertSame('order', $order['type']);
        $this->act(self::A, 'actEffectOrder', ['order' => [$c3->id, $c2->id]]);

        self::assertSame([$c4->id, $c3->id, $c2->id], $this->deckIds(self::A), '先頭が山札に近く、最後が一番下');
    }

    public function testA147WithTwoCardsLeftAndAllPutBackOnTopStillLetsTheOwnerReorder(): void
    {
        $this->newGame();
        $a147 = $this->mk(CardKey::BookOfProvidence, Zone::Prep, self::A);
        [$c1, $c2] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->resolve([self::A => $a147]);
        $request = $this->request(self::A);
        $top = (int) array_search('deckTop', $request['dests'], true);
        self::assertCount(2, $request['candidates'], '山札が 3 枚に満たなければあるだけ');
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$c1->id, $c2->id], 'destIndexes' => [$top, $top]]);
        $this->act(self::A, 'actEffectOrder', ['order' => [$c2->id, $c1->id]]);

        self::assertSame([$c2->id, $c1->id], $this->deckIds(self::A));
    }

    // ================= 優先度・同時の解決・人ごとの待ち =================

    public function testTwoPlayersWithAbyssPriorityTwoEffectsAreAskedAtTheSameTimeAndTheLastOneMovesOnR4(): void
    {
        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $a102 = $this->mk(CardKey::NaughtyScrewdriver, Zone::Prep, self::B);
        [$aFlag] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $bUpright = $this->docked(CardKey::Flag, self::B, 1);

        $this->resolve([self::A => $a105, self::B => $a102]);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertEqualsCanonicalizing([self::A, self::B], $this->game->gamestate->activePlayers, '同時');
        self::assertEqualsCanonicalizing([self::A, self::B], array_column($this->game->gamestate->args()['pending'], 'playerId'));
        self::assertNotSame($this->request(self::A)['candidates'], $this->request(self::B)['candidates']);

        $this->act(self::B, 'actEffectPick', ['cardIds' => [$bUpright->id]]);
        self::assertSame('EffectChoice', $this->stateName(), 'もう一方を待つ');
        self::assertSame([self::A], $this->game->gamestate->activePlayers);
        self::assertTrue($this->cards->get($bUpright->id)->sideways);
        self::assertSame(StateId::DRAW_RESOLVE, $this->runner()->resumeState());

        $this->act(self::A, 'actEffectPick', ['cardIds' => [$aFlag->id]]);
        self::assertSame(Zone::Dock, $this->zoneOf($aFlag));
        self::assertNull($this->runner()->resumeState());
        self::assertSame(2, $this->game->gamestate->entryCounts['DrawResolve']);
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testAnAbyssEffectAndAStandardSimultaneousEffectOfAnotherPlayerAreBothResolvedAndTheStandardOneFirst(): void
    {
        $this->newGame();
        $robot = $this->mk(CardKey::RobotArm, Zone::Prep, self::A); // 005: 山札の上 2 枚の並べ替え（状態 35）
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::B);
        [$a1, $a2] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        [$bFlag] = $this->deck(self::B, [CardKey::Flag, CardKey::Crew]);

        $this->resolve([self::A => $robot, self::B => $a105]);

        self::assertSame('SimultaneousEffects', $this->stateName(), 'STANDARD の同時の解決（35）が先');
        self::assertSame([self::A], $this->game->gamestate->activePlayers);
        $this->act(self::A, 'actArrangeTop', ['firstId' => $a2->id, 'secondId' => $a1->id]);

        self::assertSame('EffectChoice', $this->stateName(), '続いて ABYSS（27）');
        self::assertSame([self::B], $this->game->gamestate->activePlayers);
        $this->act(self::B, 'actEffectPick', ['cardIds' => [$bFlag->id]]);
        self::assertSame(Zone::Dock, $this->zoneOf($bFlag));
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testPriorityThreeAbyssEffectsResolveBeforePriorityTwoOnesAndInSeatOrderQ829(): void
    {
        $this->newGame([self::A, self::B, self::C]);
        $a132 = $this->mk(CardKey::MicroWormholeMaker, Zone::Prep, self::A);
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::B);
        $a134 = $this->mk(CardKey::MassSyncGate, Zone::Prep, self::C);
        $this->deck(self::A, [CardKey::Flag]);
        [$bFlag] = $this->deck(self::B, [CardKey::Flag]);
        $docked = $this->docked(CardKey::VeteransToolkit, self::C, 1);
        $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->resolve([self::A => $a132, self::B => $a105, self::C => $a134]);

        // 優先度 3（探査場にかかわる）が先。同じ優先度は席順（A → C）に 1 人ずつ（R2）
        self::assertSame([self::A], $this->game->gamestate->activePlayers);
        self::assertSame($a132->cardNo, $this->request(self::A)['source']['cardNo']);
        $request = $this->request(self::A);
        $this->act(self::A, 'actEffectAssign', ['cardIds' => [$request['candidates'][0]['id']], 'destIndexes' => [(int) array_search('deckTop', $request['dests'], true)]]);
        self::assertSame([self::C], $this->game->gamestate->activePlayers);
        self::assertSame($a134->cardNo, $this->request(self::C)['source']['cardNo']);
        $this->act(self::C, 'actEffectPick', ['cardIds' => []]);
        // そのあとに優先度 2
        self::assertSame([self::B], $this->game->gamestate->activePlayers);
        $this->act(self::B, 'actEffectPick', ['cardIds' => [$bFlag->id]]);
        self::assertSame(Zone::Dock, $this->zoneOf($bFlag));
        self::assertSame(Zone::Dock, $this->zoneOf($docked));
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testAnEffectStoppedByASuppressingCardDoesNotFireEvenIfItIsAnAbyssEffectQ141(): void
    {
        $this->newGame();
        $superflare = $this->mk(CardKey::SuperflareTrigger, Zone::Prep, self::A); // 優先度 5。自分以外のドロー時を止める（A のカードは通る）
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::B);
        $this->deck(self::B, [CardKey::Flag]);

        $this->resolve([self::A => $superflare, self::B => $a105]);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, '止められた行は、ABYSS の効果でも発動しない');
        self::assertSame(1, $this->cards->count(Zone::Deck, self::B));
        self::assertSame(0, $this->cards->count(Zone::Dock, self::B));
    }

    public function testAnObservationSatelliteCanBorrowAnAbyssDrawEffectAndTheCardBeforeIsTheSatellitesQ429(): void
    {
        $this->newGame();
        $before = $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $satellite = $this->mk(CardKey::ObservationSatellite, Zone::Prep, self::A, 1);
        $a103 = $this->mk(CardKey::TeleportationEye, Zone::Row, 2, 0); // [太陽系]
        $this->deck(self::A, [CardKey::Crew]);

        $this->resolve([self::A => $satellite]);

        self::assertSame('CopySourceChoice', $this->stateName());
        $this->act(self::A, 'actChooseCopySource', ['cardId' => $a103->id]);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame($satellite->id, $request['source']['id'], '借りたカード（観測衛星）が持っている効果として解決する');
        self::assertSame([$before->id], self::idsOf($request['candidates']), '観測衛星の直前（Q429）');
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        self::assertSame(Zone::Dock, $this->zoneOf($before));
        self::assertSame(Zone::Row, $this->zoneOf($a103), '探査列のカードは動かない');
        self::assertSame([], $this->globals->effectQueue());
    }

    // ================= AI =================

    public function testAnAiResolvesItsMandatoryAbyssEffectsInPlaceAndNeverEntersStateTwentySeven(): void
    {
        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, AiSeat::ID);
        [$first, $second] = $this->deck(AiSeat::ID, [CardKey::TornMap, CardKey::Flag]); // 山札の上から数えて最初の[地球]

        $this->resolve([AiSeat::ID => $a105]);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
        self::assertSame(Zone::Dock, $this->zoneOf($second), '山札の上から数えて最初の[地球]を整備');
        self::assertSame(Zone::Deck, $this->zoneOf($first));
        self::assertContains('deckShuffled', $this->notificationNames(), 'シャッフルはする');
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testAnAiDoesNotUseOptionalAbyssEffectsAndDoesNotEvenLookOrShuffle(): void
    {
        $optional = [
            [CardKey::NaughtyScrewdriver, 'dock'], [CardKey::TeleportationEye, 'prev'], [CardKey::EmergencyButton, 'dock'],
            [CardKey::MicroWormholeMaker, 'deck'], [CardKey::MassSyncGate, 'dock'], [CardKey::SubspaceStorage, 'deck'],
        ];
        foreach ($optional as [$key, $needs]) {
            $this->newGame();
            $mine = $this->mk($key, Zone::Prep, AiSeat::ID, 1);
            $this->mk(CardKey::Flag, Zone::Prep, AiSeat::ID, 0);
            $this->deck(AiSeat::ID, [CardKey::Flag, CardKey::Crew]);
            $this->docked(CardKey::VeteransToolkit, AiSeat::ID, 1);
            $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0);
            $deckBefore = $this->deckIds(AiSeat::ID);
            $this->resolve([AiSeat::ID => $mine]);

            self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, $key->name . '（' . $needs . '）');
            self::assertSame($deckBefore, $this->deckIds(AiSeat::ID), $key->name);
            self::assertSame([], array_values(array_intersect(['deckLooked', 'deckShuffled', 'cardDocked'], $this->notificationNames())), $key->name);
        }
    }

    public function testAnAiTakesZeroCardsForAnyNumberEffectsAndKeepsTheSeenCardsOnTop(): void
    {
        $this->newGame();
        $a127 = $this->mk(CardKey::OtherworldCodex, Zone::Prep, AiSeat::ID);
        $upright = $this->docked(CardKey::Flag, AiSeat::ID, 1);
        $this->resolve([AiSeat::ID => $a127]);
        self::assertFalse($this->cards->get($upright->id)->sideways, '0 枚');

        $this->newGame();
        $a147 = $this->mk(CardKey::BookOfProvidence, Zone::Prep, AiSeat::ID);
        $this->deck(AiSeat::ID, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::StarterShip]);
        $order = $this->deckIds(AiSeat::ID);
        $this->resolve([AiSeat::ID => $a147]);
        self::assertSame($order, $this->deckIds(AiSeat::ID), '見た順のまま全部上に戻す（動かさない）');
        self::assertSame(0, $this->cards->count(Zone::Dock, AiSeat::ID));
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);

        $this->newGame();
        $a146 = $this->mk(CardKey::ViaLucis, Zone::Prep, AiSeat::ID);
        $this->deck(AiSeat::ID, [CardKey::Flag, CardKey::Crew]);
        $this->resolve([AiSeat::ID => $a146]);
        self::assertSame(0, $this->cards->count(Zone::Dock, AiSeat::ID), '0 枚');
        self::assertContains('deckShuffled', $this->notificationNames(), 'シャッフルはする');

        $this->newGame();
        $a131 = $this->mk(CardKey::TrinitySmelter, Zone::Prep, AiSeat::ID);
        $this->deck(AiSeat::ID, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::StarterShip]);
        $this->resolve([AiSeat::ID => $a131]);
        self::assertSame(3, $this->cards->count(Zone::Dock, AiSeat::ID), '前半は強制で実行、後半は使わない');
        self::assertSame(1, $this->cards->count(Zone::Deck, AiSeat::ID));
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
    }

    public function testAnAiAndAHumanInTheSameGroupAreBothResolvedTheAiWithoutWaiting(): void
    {
        $this->newGame();
        $aiCard = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, AiSeat::ID);
        [$aiTop] = $this->deck(AiSeat::ID, [CardKey::Flag, CardKey::Crew]);
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        [$aFlag] = $this->deck(self::A, [CardKey::Flag]);

        $this->resolve([self::A => $a105, AiSeat::ID => $aiCard]);

        self::assertSame([self::A], $this->game->gamestate->activePlayers, '人だけを待つ');
        self::assertSame(Zone::Dock, $this->zoneOf($aiTop), 'AI は山札の一番上を整備');
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$aFlag->id]]);
        self::assertSame([], $this->globals->effectRequests());
    }

    // ================= ゾンビ =================

    public function testAZombieChoosesNothingMovesNothingAndDoesNothing(): void
    {
        $this->newGame();
        $a147 = $this->mk(CardKey::BookOfProvidence, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $order = $this->deckIds(self::A);
        $this->resolve([self::A => $a147]);
        $this->zombie(self::A);
        self::assertSame($order, $this->deckIds(self::A), '動かさない（上に戻す。順もそのまま）');
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A));

        $this->newGame();
        $a143 = $this->mk(CardKey::SubspaceStorage, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $from = $this->logCount();
        $this->resolve([self::A => $a143]);
        $this->zombie(self::A);
        self::assertNotContains('deckShuffled', $this->notificationNames($from), 'しない');

        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $flag = $this->deck(self::A, [CardKey::Flag])[0];
        $this->resolve([self::A => $a105]);
        $this->zombie(self::A);
        self::assertSame(Zone::Deck, $this->zoneOf($flag), '整備しない');
        self::assertContains('deckShuffled', $this->notificationNames(), '山札を見た効果のシャッフルは行う');
    }

    public function testAZombieOfTheTwoPlayersLetsTheOtherOneFinish(): void
    {
        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag]);
        [$bTop] = $this->deck(self::B, [CardKey::Crew, CardKey::Flag]);
        $this->resolve([self::A => $a105, self::B => $a122]);

        $this->zombie(self::A);
        self::assertSame([self::B], $this->game->gamestate->activePlayers);
        $this->act(self::B, 'actEffectPick', ['cardIds' => [$bTop->id]]);

        self::assertSame(Zone::Dock, $this->zoneOf($bTop));
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(2, $this->game->gamestate->entryCounts['DrawResolve']);
    }

    // ================= 再読み込み =================

    public function testReloadingWhileTwoPlayersAreAskedGivesTheSameRequestsAndTheChoicesCanBeFinished(): void
    {
        $this->newGame();
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $a102 = $this->mk(CardKey::NaughtyScrewdriver, Zone::Prep, self::B);
        [$aFlag] = $this->deck(self::A, [CardKey::Flag]);
        $bUpright = $this->docked(CardKey::Flag, self::B, 1);
        $this->resolve([self::A => $a105, self::B => $a102]);
        $before = $this->game->gamestate->args();
        $active = $this->game->gamestate->activePlayers;

        $this->reload($active);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame($before, $this->game->gamestate->args());
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$aFlag->id]]);
        $this->act(self::B, 'actEffectPick', ['cardIds' => [$bUpright->id]]);
        self::assertSame(Zone::Dock, $this->zoneOf($aFlag));
        self::assertTrue($this->cards->get($bUpright->id)->sideways);
        self::assertSame(1, $this->game->gamestate->entryCounts['DrawResolve'], '再読み込みのあとも 30 へ戻れた');
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testReloadingInTheMiddleOfAContinuationKeepsTheQueueAndTheRest(): void
    {
        $this->newGame();
        $a131 = $this->mk(CardKey::TrinitySmelter, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::WeaversTear, CardKey::Crew, CardKey::Flag]);
        $map = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->resolve([self::A => $a131]);
        // 整備時（A114）の選択の途中。続き（整備場の 1 枚を山札の上に）が列に残っている
        self::assertCount(1, $this->globals->effectQueue());
        $this->reload($this->game->gamestate->activePlayers);

        $this->act(self::A, 'actEffectPick', ['cardIds' => [$map->id]]);

        self::assertSame($a131->cardNo, $this->request(self::A)['source']['cardNo'], '続きが復元された');
        $this->act(self::A, 'actEffectPick', ['cardIds' => []]);
        self::assertSame([], $this->globals->effectQueue());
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
        $game->bga->playerStats->knownPlayers = $this->humans;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $store->setValue($game->bga->globals, $values);
        foreach ([[$this->game->bga->playerStats, $game->bga->playerStats], [$this->game->bga->tableStats, $game->bga->tableStats]] as [$old, $new]) {
            foreach ((new \ReflectionObject($old))->getProperties() as $property) {
                $property->setValue($new, $property->getValue($old));
            }
        }
        $this->adopt($game);
        $game->gamestate->start(StateId::EFFECT_CHOICE);
        $game->gamestate->activePlayers = $active;
    }
}
