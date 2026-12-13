<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 探査開始時の効果（A124・A135）・探査中の抑止（A135・A152）・整備場の探査中の効果とコストの条件（A113・A116・A119・A121・A126・A130）を、
 * 実 DB で動かす（021 §6-4・§6-5。I-44b1）。ABYSS のカードはゲームオプション（I-46）ができるまで本物のゲームには出ないので、盤面を直接作る。
 * 裁定: Q074・Q141・Q351・Q380・Q433・Q437・Q468・Q479・Q671・Q826・Q836・Q837・Q853・Q867〜Q870。境界ケース E-14。
 */
final class AbyssExploreEffectsTest extends DatabaseTestCase
{
    private const A = 2440001;
    private const B = 2440002;
    private const C = 2440003;

    private ExplorePhase $phase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addPlayers([self::A, self::B, self::C]);
        $this->globals->setRoundNo(2);
        $this->globals->setAbyss(true);
        $this->phase = $this->newPhase($this->globals);
    }

    private function newPhase(GlobalValues $globals): ExplorePhase
    {
        $seats = [self::A, self::B, self::C];
        return new ExplorePhase(
            $this->cards,
            $this->players,
            $globals,
            new ExploreOutputCalculator($this->cards, $globals, fn(): array => $seats),
            static fn(int $id): string => $id === AiSeat::ID ? 'AI' : 'P' . $id,
        );
    }

    private function mk(CardKey|int $card, Zone $zone, int $arg, int $order = 0, bool $sideways = false): Card
    {
        $created = $this->cards->create($card instanceof CardKey ? $card->typeId() : $card, 0, $zone, $arg, $order);
        if ($sideways) {
            $this->cards->setSideways($created, true);
        }
        return $created;
    }

    /**
     * 探査手番の順と探査出力を固定して、先頭の手番を始める。
     *
     * @param list<int> $order
     */
    private function begin(array $order, int $output = 99): void
    {
        $this->globals->setExploreOrder($order);
        $this->globals->setExploreIndex(0);
        foreach ($order as $id) {
            $this->players->setExploreOutput($id, $output);
        }
        $this->phase->beginTurn();
    }

    private function turn(int $index): void
    {
        $this->globals->setExploreIndex($index);
        $this->globals->setExploreState(null);
        $this->phase->beginTurn();
    }

    /**
     * 探査列のカードの実効コスト（カード ID => コスト）。
     *
     * @return array<int, int>
     */
    private function rowCosts(int $player): array
    {
        $costs = [];
        foreach ($this->phase->targets($player)['rowTargets'] as $t) {
            $costs[$t['cardId']] = $t['effectiveCost'];
        }
        ksort($costs);
        return $costs;
    }

    /**
     * @param array<int, int> $costs
     * @return array<int, int>
     */
    private function sorted(array $costs): array
    {
        ksort($costs);
        return $costs;
    }

    /**
     * @param list<Notification> $notes
     * @return list<Notification>
     */
    private static function named(array $notes, string $name): array
    {
        return array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === $name));
    }

    // ---- 探査開始時（A124・A135）と ExplorePhase::start ----

    public function testLaunchSiteStockPutsTheOwnerFirstAmongTheSamePrepCount(): void
    {
        // A（国旗 2 枚）・B（A124 + 国旗）・C（国旗 1 枚）。準備枚数が少ない C が先。A と B は同じ 2 枚で、A124 の B が先（出力が大きくても）
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $this->mk(CardKey::LaunchSiteStock, Zone::Prep, self::B, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::B, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::C, 0);

        $result = $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::C, self::B, self::A], $this->globals->exploreOrder(), 'B は出力が A より大きいが、A124 で同じ準備枚数の中の最初');
        $note = self::named($result->notifications, 'exploreStartEffect');
        self::assertCount(1, $note);
        self::assertSame('turnOrder', $note[0]->args['kind']);
        self::assertSame(self::B, $note[0]->args['player_id']);
        self::assertSame('Launch Site Stock', $note[0]->args['card_name']);
        self::assertSame($this->cards->findByCardNo(CardKey::LaunchSiteStock->typeId())[0]->id, $note[0]->args['source_card_id']);
        $names = array_map(static fn(Notification $n): string => $n->name, $result->notifications);
        self::assertSame('exploreStartEffect', $names[count($names) - 2], '手番の通知の直前に出る');
        self::assertSame('exploreOrderDecided', $names[count($names) - 1]);
        self::assertSame([], $this->globals->exploreSuppressed());
    }

    public function testWithoutLaunchSiteStockTheOrderIsTheNormalOne(): void
    {
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $this->mk(CardKey::Crew, Zone::Prep, self::B, 0);
        $this->mk(CardKey::Crew, Zone::Prep, self::B, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::C, 0);

        $result = $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::C, self::A, self::B], $this->globals->exploreOrder(), '出力が小さい A が先');
        self::assertSame([], self::named($result->notifications, 'exploreStartEffect'));
    }

    public function testLaunchSiteStockWithADifferentPrepCountKeepsTheNormalOrder(): void
    {
        // Q836: 準備枚数が違う人との順は変えない。B（A124 + 1 枚 = 2 枚）は、1 枚の C より後
        $this->mk(CardKey::LaunchSiteStock, Zone::Prep, self::B, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::B, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::C, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 2);

        $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::C, self::B, self::A], $this->globals->exploreOrder());
    }

    public function testTwoLaunchSiteStocksAreOrderedByTheNormalRule(): void
    {
        // Q836・Q870: A124 を準備した人どうしは、探査出力が小さい方が先。A（A124 + 国旗）と C（A124 + 乗組員）は 2 枚、B は 2 枚で A124 なし
        $this->mk(CardKey::LaunchSiteStock, Zone::Prep, self::A, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $this->mk(CardKey::LaunchSiteStock, Zone::Prep, self::C, 0);
        $this->mk(CardKey::Crew, Zone::Prep, self::C, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::B, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::B, 1);

        $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::A, self::C, self::B], $this->globals->exploreOrder());
    }

    public function testDarkMattersStopsTheOthersAndTheirLaunchSiteStockAndIsRecorded(): void
    {
        $this->mk(CardKey::DarkMatters, Zone::Prep, self::B, 0);
        $this->mk(CardKey::LaunchSiteStock, Zone::Prep, self::C, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::C, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);

        $result = $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::A => self::B, self::C => self::B], $this->globals->exploreSuppressed());
        self::assertSame([self::B, self::A, self::C], $this->globals->exploreOrder(), 'C の A124 は止められる（Q351）。通常の順');
        $notes = self::named($result->notifications, 'exploreStartEffect');
        self::assertCount(1, $notes);
        self::assertSame('suppress', $notes[0]->args['kind']);
        self::assertSame([self::A, self::C], $notes[0]->args['targets']);
        self::assertSame('P' . self::A . ', P' . self::C, $notes[0]->args['target_names']);
        self::assertStringContainsString('Explore Start and Exploring', $notes[0]->message);
    }

    public function testDarkMattersInTheSidewaysPrepCardDoesNothing(): void
    {
        // 準備失敗で横向きのカードの効果は働かない
        $this->mk(CardKey::DarkMatters, Zone::Prep, self::B, 0, true);
        $this->phase->start([self::A, self::B, self::C]);
        self::assertSame([], $this->globals->exploreSuppressed());
    }

    public function testStartClearsTheRecordOfThePreviousRound(): void
    {
        $this->globals->setExploreSuppressed([self::A => self::B]);
        $this->phase->start([self::A, self::B, self::C]);
        self::assertSame([], $this->globals->exploreSuppressed());
    }

    public function testIncenseInTheDockStopsOthersExploringButNotTheirExploreStart(): void
    {
        // A152 は縦・横とも働く。探査開始時は止めない（Q351）ので、C の A124 は働く
        $this->mk(CardKey::SlumberIncense, Zone::Dock, self::A, 0, true);
        $this->mk(CardKey::LaunchSiteStock, Zone::Prep, self::C, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::C, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::B, 0);
        $this->mk(CardKey::Flag, Zone::Prep, self::B, 1);

        $result = $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::B => self::A, self::C => self::A], $this->globals->exploreSuppressed());
        self::assertSame([self::A, self::C, self::B], $this->globals->exploreOrder(), 'A は準備 0 枚。C の A124 は働く');
        $notes = self::named($result->notifications, 'exploreStartEffect');
        $kinds = array_map(static fn(Notification $n): string => $n->args['kind'] . ':' . $n->args['player_id'], $notes);
        self::assertSame(['turnOrder:' . self::C, 'suppress:' . self::A], $kinds, '探査中の抑止は探査開始時の処理の最後');
        self::assertStringNotContainsString('Explore Start', $notes[1]->message);
    }

    public function testE14DarkMattersAndIncenseOnDifferentPlayers(): void
    {
        // E-14: A135（B）が先に止める。止められた A の A152 の探査中の半分は働かない（C は A に止められない）
        $this->mk(CardKey::SlumberIncense, Zone::Dock, self::A, 0);
        $this->mk(CardKey::DarkMatters, Zone::Prep, self::B, 0);

        $result = $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::A => self::B, self::C => self::B], $this->globals->exploreSuppressed());
        self::assertCount(1, self::named($result->notifications, 'exploreStartEffect'));
        $this->begin([self::B, self::A, self::C]);
        self::assertFalse($this->phase->isSuppressed(self::B));
        self::assertTrue($this->phase->isSuppressed(self::C), 'C の探査中は止まる（B の A135 による）');
    }

    public function testTwoIncensesTheEarlierInTheResolutionOrderStopsTheLater(): void
    {
        // お守り（弱）を持つ C が R2 の先頭: C → A → B。C の A152 が先、A の A152 は止められ、C は止まらない
        $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::C);
        $this->mk(CardKey::SlumberIncense, Zone::Dock, self::A, 0);
        $this->mk(CardKey::SlumberIncense, Zone::Dock, self::C, 0);

        $result = $this->phase->start([self::A, self::B, self::C]);

        self::assertSame([self::A => self::C, self::B => self::C], $this->globals->exploreSuppressed());
        self::assertCount(1, self::named($result->notifications, 'exploreStartEffect'));
    }

    // ---- 止められた人の探査中の効果は読まない ----

    public function testASuppressedPlayerDoesNotReadTheirOwnExploringEffects(): void
    {
        // A の準備場の 106（[天の川]/[ラニアケア] -1）と 115（手番の初めの行動）、整備場の A126 は、B の A135 に止められて働かない
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 0);
        $this->mk(CardKey::LocalMap, Zone::Prep, self::A, 1);
        $this->mk(CardKey::RemoteScope, Zone::Dock, self::A, 0);
        $this->mk(CardKey::DarkMatters, Zone::Prep, self::B, 0);
        $row = $this->mk(19, Zone::Row, 4);
        $this->phase->start([self::A, self::B, self::C]);

        $this->begin([self::A, self::B, self::C]);
        self::assertSame([$row->id => 4], $this->rowCosts(self::A), '印字のコストのまま');
        self::assertFalse($this->phase->hasUsableOnExplore(self::A), '手番の初めの行動（115）も出ない');

        // 止めた B は影響を受けない。B が 106 を持っていれば -1
        $this->mk(CardKey::TornMap, Zone::Prep, self::B, 5);
        $this->turn(1);
        self::assertSame([$row->id => 3], $this->rowCosts(self::B));
    }

    public function testWithoutSuppressionTheSameCardsWork(): void
    {
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 0);
        $this->mk(CardKey::LocalMap, Zone::Prep, self::A, 1);
        $this->mk(CardKey::RemoteScope, Zone::Dock, self::A, 0);
        $row = $this->mk(19, Zone::Row, 4);
        $this->phase->start([self::A, self::B, self::C]);
        $this->begin([self::A, self::B, self::C]);
        self::assertSame([$row->id => 2], $this->rowCosts(self::A), '106 の -1 と A126 の -1');
        self::assertTrue($this->phase->hasUsableOnExplore(self::A));
    }

    private function exploreOnceWithTowableContainer(bool $darkMatters): string
    {
        $this->mk(CardKey::TowableContainer, Zone::Prep, self::A, 0); // 114: 追加探査
        if ($darkMatters) {
            $this->mk(CardKey::DarkMatters, Zone::Prep, self::B, 0);
        }
        $first = $this->mk(19, Zone::Row, 4);
        $this->mk(19, Zone::Row, 4, 1);
        $this->phase->start([self::A, self::B, self::C]);
        $this->begin([self::A, self::B, self::C]);
        $this->phase->explore(self::A, ExplorePhase::SOURCE_ROW, $first->id, 4);

        return $this->phase->afterAcquisitions(self::A);
    }

    public function testAnUnsuppressedPlayerCanUseTheAdditionalExplore(): void
    {
        self::assertSame('additional', $this->exploreOnceWithTowableContainer(false), '対照: 止められていなければ追加探査できる');
    }

    public function testASuppressedPlayerLosesTheAdditionalExplore(): void
    {
        self::assertSame('done', $this->exploreOnceWithTowableContainer(true), '追加探査（114）は止められている');
    }

    public function testTheSuppressionIsRestoredFromTheStoredGlobalsAfterAReload(): void
    {
        $this->mk(CardKey::DarkMatters, Zone::Prep, self::B, 0);
        $this->phase->start([self::A, self::B, self::C]);

        // 再読み込み: 同じ保存値から新しい GlobalValues・ExplorePhase・BoardView を作る
        $reloaded = new GlobalValues($this->rawGlobals);
        self::assertTrue($this->newPhase($reloaded)->isSuppressed(self::A));
        self::assertFalse($this->newPhase($reloaded)->isSuppressed(self::B));
        $board = (new BoardView($this->cards, $reloaded, $this->players))->build([self::A, self::B, self::C]);
        self::assertSame([['player' => self::A, 'by' => self::B], ['player' => self::C, 'by' => self::B]], $board['exploreSuppressed']);
    }

    public function testGetAllDatasShowsExploreSuppressedOnlyForAbyssAndOnlyInTheExplorePhase(): void
    {
        $this->globals->setExploreSuppressed([self::A => self::B]);
        $view = new BoardView($this->cards, $this->globals, $this->players);

        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        self::assertSame([['player' => self::A, 'by' => self::B]], $view->build([self::A, self::B, self::C])['exploreSuppressed']);

        $this->globals->setPhase(GlobalValues::PHASE_RETURN);
        self::assertSame([], $view->build([self::A, self::B, self::C])['exploreSuppressed'], '探査フェイズの間だけ');

        $this->globals->setAbyss(false);
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        self::assertArrayNotHasKey('exploreSuppressed', $view->build([self::A, self::B, self::C]), 'STANDARD のゲームには出さない');
    }

    // ---- 整備場の探査中の効果（A119・A121・A126）とコストの条件（A113・A116）・A130 ----

    public function testOperatorCommsCostsOneMoreOnlyWhileTheDockIsEmptyAndFollowsTheDockDuringTheTurn(): void
    {
        $this->mk(CardKey::OperatorComms, Zone::Prep, self::A, 0);
        $row = $this->mk(19, Zone::Row, 4);
        $this->begin([self::A, self::B, self::C]);
        self::assertSame([$row->id => 5], $this->rowCosts(self::A), '整備場が 0 枚なら +1');

        // 手番の間に整備場に 1 枚（横向き）。横向きも数える。コストを読むたびに計算する
        $docked = $this->mk(CardKey::Flag, Zone::Dock, self::A, 0, true);
        self::assertSame([$row->id => 4], $this->rowCosts(self::A));
        $this->cards->move($docked, Zone::Void, 0);
        self::assertSame([$row->id => 5], $this->rowCosts(self::A), '整備場が空に戻ればまた +1');
        // 他の人の整備場は関係ない
        $this->mk(CardKey::Flag, Zone::Dock, self::B, 0);
        self::assertSame([$row->id => 5], $this->rowCosts(self::A));
    }

    public function testVeteransToolkitNeedsTheMostDockCardsAndTiesCount(): void
    {
        // Q380: 同数でも最多。Q479: 整備場の枚数は 1 枚ずつ数える
        $this->mk(CardKey::VeteransToolkit, Zone::Prep, self::A, 0);
        $row = $this->mk(19, Zone::Row, 4);
        $this->begin([self::A, self::B, self::C]);
        self::assertSame([$row->id => 3], $this->rowCosts(self::A), '全員 0 枚は同数で最多');

        $this->mk(CardKey::Flag, Zone::Dock, self::B, 0);
        self::assertSame([$row->id => 4], $this->rowCosts(self::A), 'B が 1 枚で A は 0 枚: 最多ではない');
        $this->mk(CardKey::Flag, Zone::Dock, self::A, 0);
        self::assertSame([$row->id => 3], $this->rowCosts(self::A), '1 枚ずつの同数は最多');
        $this->mk(CardKey::Crew, Zone::Dock, self::B, 1, true);
        self::assertSame([$row->id => 4], $this->rowCosts(self::A), 'B が 2 枚（横向きも数える）');
        $this->mk(CardKey::Crew, Zone::Dock, self::A, 1);
        $this->mk(CardKey::Crew, Zone::Dock, self::A, 2);
        self::assertSame([$row->id => 3], $this->rowCosts(self::A), 'A が 3 枚で単独の最多');
    }

    public function testFailingGpsBansTheRowButNotTheUnknownBandOrThePileTops(): void
    {
        $this->mk(CardKey::FailingGps, Zone::Dock, self::A, 0, true);
        $this->mk(19, Zone::Row, 4);
        $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $this->mk(5, Zone::ExploreDeck, 4);
        $this->begin([self::A, self::B, self::C], 10);

        $targets = $this->phase->targets(self::A);
        self::assertSame([], $targets['rowTargets'], '探査列のカードは探査できない');
        self::assertSame(10, $targets['unknownTarget']['effectiveCost'] ?? null, 'Unknown は探査できる（Q437）');
        self::assertSame([4], array_column($targets['deckTargets'], 'cost'), '探査山札の上は探査できる');
        // 他の人には禁止は及ばない
        self::assertCount(1, $this->phase->targets(self::B)['rowTargets']);
    }

    public function testBlueFlameGuideMapAndRemoteScopeStackWithStandardEffects(): void
    {
        // A121 の +1（自分の探査）・A126 の -1・106 の [天の川]/[ラニアケア] -1・115 の手番の間 -2 が重なる
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 0);
        $this->mk(CardKey::BlueFlameGuideMap, Zone::Dock, self::A, 0);
        $row = $this->mk(19, Zone::Row, 4);
        $this->begin([self::A, self::B, self::C]);
        self::assertSame([$row->id => 4], $this->rowCosts(self::A), '4 - 1 + 1');
        self::assertSame([$row->id => 4], $this->rowCosts(self::B), '他の人には効かない（B は 106 も A121 もない）');

        $this->mk(CardKey::RemoteScope, Zone::Dock, self::A, 1, true);
        self::assertSame([$row->id => 3], $this->rowCosts(self::A), 'A126 の -1（横向きも働く）');
        $this->mk(CardKey::LocalMap, Zone::Prep, self::A, 1);
        $this->phase->useOnExplore(self::A, $this->cards->findByCardNo(CardKey::LocalMap->typeId())[0]->id, null);
        self::assertSame([$row->id => 1], $this->rowCosts(self::A), '115 の -2');
    }

    public function testPitchBlackMapLowersLaniakeaAndAbyssIncludingTheCostTenPileTop(): void
    {
        $this->globals->setExploreCosts([2, 4, 6, 8, 10]);
        $this->mk(CardKey::PitchBlackMap, Zone::Prep, self::A, 0);
        $laniakea = $this->mk(51, Zone::Row, 8);
        $abyss = $this->mk(CardKey::AngelsBlueFeather, Zone::Row, 10);
        $virgo = $this->mk(36, Zone::Row, 6);
        $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $this->mk(5, Zone::ExploreDeck, 8);
        $this->mk(5, Zone::ExploreDeck, 10);
        $this->begin([self::A, self::B, self::C], 10);

        $targets = $this->phase->targets(self::A);
        self::assertSame($this->sorted([$laniakea->id => 6, $abyss->id => 8, $virgo->id => 6]), $this->rowCosts(self::A));
        self::assertSame([8 => 6, 10 => 8], array_column($targets['deckTargets'], 'effectiveCost', 'cost'), 'コスト 10 の山札の上は [深淵] として -2（016 §4-5）');
        self::assertSame(10, $targets['unknownTarget']['effectiveCost'] ?? null, 'Unknown は [深淵] ではない');

        // 横向き（準備失敗）の A130 は働かない
        $this->cards->setSideways($this->cards->list(Zone::Prep, self::A)[0], true);
        self::assertSame($this->sorted([$laniakea->id => 8, $abyss->id => 10, $virgo->id => 6]), $this->rowCosts(self::A));
        self::assertSame([8 => 8, 10 => 10], array_column($this->phase->targets(self::A)['deckTargets'], 'effectiveCost', 'cost'));
    }

    public function testPitchBlackMapStacksWithStandardModifiers(): void
    {
        // A130 の -2 と 106 の -1（[ラニアケア]）
        $this->mk(CardKey::PitchBlackMap, Zone::Prep, self::A, 0);
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 1);
        $laniakea = $this->mk(51, Zone::Row, 8);
        $this->begin([self::A, self::B, self::C]);
        self::assertSame([$laniakea->id => 5], $this->rowCosts(self::A));
    }

    // ---- AI（席 -1）にも同じに働く ----

    /**
     * @return list<int> 席（人 2 人 + AI）
     */
    private function withAi(): array
    {
        $this->players->createSeats([AiSeat::ID]);
        return [self::A, self::B, AiSeat::ID];
    }

    public function testTheAiIsStoppedByDarkMattersAndItsCostEffectsAreNotRead(): void
    {
        $seats = $this->withAi();
        $this->mk(CardKey::DarkMatters, Zone::Prep, self::A, 0);
        $this->mk(CardKey::FailingGps, Zone::Dock, AiSeat::ID, 0);
        $row = $this->mk(19, Zone::Row, 4);
        $this->phase->start($seats);
        self::assertSame([self::B => self::A, AiSeat::ID => self::A], $this->globals->exploreSuppressed());

        $this->begin([AiSeat::ID, self::A, self::B]);
        self::assertSame([$row->id => 4], $this->rowCosts(AiSeat::ID), 'AI の A119 は止められている');
    }

    public function testTheAiFollowsTheBanAndTheCostEffectsOfItsDock(): void
    {
        $seats = $this->withAi();
        $this->mk(CardKey::FailingGps, Zone::Dock, AiSeat::ID, 0);
        $this->mk(19, Zone::Row, 4);
        $this->mk(5, Zone::ExploreDeck, 2);
        $this->phase->start($seats);
        self::assertSame([], $this->globals->exploreSuppressed());

        $this->players->setExploreOutput(AiSeat::ID, 6);
        $this->globals->setExploreOrder([AiSeat::ID, self::A, self::B]);
        $this->globals->setExploreIndex(0);
        self::assertSame('aiTurn', $this->phase->beginTurn()->transition);
        $result = $this->phase->aiTurn(AiSeat::ID);

        self::assertSame('acquired', $result->transition);
        $acquired = $this->cards->list(Zone::Acquired, AiSeat::ID);
        self::assertCount(1, $acquired);
        $aiNote = self::named($result->notifications, 'aiTargetChosen')[0];
        self::assertSame('deckTop', $aiNote->args['reason'], '探査列は禁止なので探査山札の上（AI の決まりは変えない）');
    }

    public function testTheAiCountsInThePlayersToCompareForVeteransToolkit(): void
    {
        $this->withAi();
        $this->mk(CardKey::VeteransToolkit, Zone::Prep, self::A, 0);
        $row = $this->mk(19, Zone::Row, 4);
        $this->mk(CardKey::Flag, Zone::Dock, AiSeat::ID, 0);
        $this->globals->setExploreOrder([self::A, self::B, AiSeat::ID]);
        $this->globals->setExploreIndex(0);
        $this->players->setExploreOutput(self::A, 9);
        $this->phase->beginTurn();
        self::assertSame([$row->id => 4], $this->rowCosts(self::A), 'AI の整備場が 1 枚で A は 0 枚');
    }
}
