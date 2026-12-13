<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\DockService;
use Bga\Games\MinimumJourney\Flow\EffectSource;
use Bga\Games\MinimumJourney\Flow\EffectSources;
use Bga\Games\MinimumJourney\Flow\FameTotals;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\ExploringStage;
use Bga\Games\MinimumJourney\Material\Trigger;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 整備場（Zone::Dock。021 §5・§13-3）: 整備・向き・動かす・デッキに数えること・getAllDatas の形・通知。
 * 本物のゲームでは整備場にカードは入らない（I-43 以降）ので、ここでは整備場にカードを置いて確かめる。
 */
final class DockTest extends DatabaseTestCase
{
    private const A = 2350001;
    private const B = 2350002;

    private DockService $dock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addPlayers([self::A, self::B]);
        $this->dock = new DockService($this->cards, static fn(int $id): string => "P$id");
    }

    private function make(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * @return list<array{id: int, sideways: bool}>
     */
    private function dockState(int $playerId): array
    {
        return array_map(
            static fn(Card $c): array => ['id' => $c->id, 'sideways' => $c->sideways],
            $this->cards->list(Zone::Dock, $playerId),
        );
    }

    public function testDockIsADeckZoneAndAmuletIsNot(): void
    {
        self::assertContains(Zone::Dock, Zone::deckZones());
        self::assertNotContains(Zone::Amulet, Zone::deckZones());
        self::assertFalse(Zone::Dock->isPile());
    }

    public function testDockFromEachPlaceKeepsTheOrderAndTurnsSideways(): void
    {
        $rig = $this->make(CardKey::WeaversTear, Zone::Prep, self::A);
        $deck = $this->make(CardKey::EverWatchingSkylight, Zone::Deck, self::A);
        $gained = $this->make(CardKey::Flag, Zone::Acquired, self::A);

        $n1 = $this->dock->dock(self::A, [$rig]);
        $n2 = $this->dock->dock(self::A, [$deck, $gained]);

        self::assertSame([$rig->id, $deck->id, $gained->id], $this->ids(Zone::Dock, self::A));
        self::assertSame(
            [true, true, true],
            array_map(static fn(Card $c): bool => $c->sideways, $this->cards->list(Zone::Dock, self::A)),
        );
        $orders = array_map(static fn(Card $c): int => $c->order, $this->cards->list(Zone::Dock, self::A));
        $sorted = $orders;
        sort($sorted);
        self::assertSame($sorted, $orders);
        self::assertCount(3, array_unique($orders));

        self::assertCount(1, $n1);
        self::assertSame('cardDocked', $n1[0]->name);
        self::assertSame('rig', $n1[0]->args['from']);
        self::assertTrue($n1[0]->args['sideways']);
        self::assertSame([$orders[0]], $n1[0]->args['orders']);
        self::assertSame(
            [['id' => $rig->id, 'cardNo' => $rig->cardNo, 'art' => $rig->art]],
            $n1[0]->args['cards'],
        );
        self::assertNull($n1[0]->args['source']);
        self::assertNull($n1[0]->args['source_card_id']);
        // 元の場所が違うカードは別の通知
        self::assertSame(['deck', 'gained'], array_map(static fn(Notification $n): string => $n->args['from'], $n2));
        self::assertSame([$orders[1]], $n2[0]->args['orders']);
    }

    public function testDockFromDeckTopAndSelfAreExplicit(): void
    {
        $deck = $this->make(CardKey::WeaversTear, Zone::Deck, self::A);
        $self = $this->make(CardKey::Flag, Zone::Prep, self::A);
        $a = $this->dock->dock(self::A, [$deck], DockService::FROM_DECK_TOP);
        $b = $this->dock->dock(self::A, [$self], DockService::FROM_SELF);
        self::assertSame('deckTop', $a[0]->args['from']);
        self::assertSame('self', $b[0]->args['from']);
    }

    public function testEffectDockCarriesTheSource(): void
    {
        $source = $this->make(CardKey::WeaversTear, Zone::Prep, self::A);
        $card = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $n = $this->dock->dock(self::A, [$card], null, $source);
        self::assertSame($source->id, $n[0]->args['source_card_id']);
        self::assertSame('Weaver\'s Tear', $n[0]->args['source']);
    }

    public function testDockFromTheVoidAlsoSendsCardLeftVoidAndCountsTowardFame(): void
    {
        $fame = new FameTotals($this->cards, $this->globals);
        $card = $this->make(CardKey::Flag, Zone::Prep, self::A);
        $this->cards->removeFromGame([$card], self::A);
        $voided = $this->cards->get($card->id);
        $before = $fame->totals([self::A])[self::A];
        self::assertSame([$card->id], array_map(static fn(Card $c): int => $c->id, $this->cards->voidCards()));

        $source = $this->make(CardKey::WeaversTear, Zone::Prep, self::A);
        $n = $this->dock->dock(self::A, [$voided], null, $source);

        self::assertSame(['cardLeftVoid', 'cardDocked'], array_map(static fn(Notification $x): string => $x->name, $n));
        self::assertSame([$card->id], $n[0]->args['card_ids']);
        self::assertSame('dock', $n[0]->args['to']);
        self::assertSame($source->id, $n[0]->args['source_card_id']);
        self::assertSame('void', $n[1]->args['from']);
        self::assertSame([], $this->cards->voidCards());
        self::assertGreaterThan($before, $fame->totals([self::A])[self::A], '除外場から戻ったカードは名声に数える');
        self::assertTrue(FameTotals::affectedBy([$n[0]]));
    }

    public function testTurnChangesOnlyTheDirectionAndKeepsTheOrder(): void
    {
        $a = $this->make(CardKey::WeaversTear, Zone::Deck, self::A);
        $b = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $c = $this->make(CardKey::Crew, Zone::Deck, self::A);
        $this->dock->dock(self::A, [$a, $b, $c]);

        $n = $this->dock->turn(self::A, [$b], false);
        self::assertNotNull($n);
        self::assertSame('dockTurned', $n->name);
        self::assertSame([['id' => $b->id, 'sideways' => false]], $n->args['cards']);
        self::assertSame('effect', $n->args['reason']);
        self::assertSame(
            [[$a->id, true], [$b->id, false], [$c->id, true]],
            array_map(static fn(array $s): array => [$s['id'], $s['sideways']], $this->dockState(self::A)),
        );
        // 横→縦→横: 順は変わらない。すでにその向きなら通知なし
        self::assertNull($this->dock->turn(self::A, [$b], false));
        $back = $this->dock->turn(self::A, [$a, $b, $c], true, DockService::REASON_RETURN);
        self::assertNotNull($back);
        self::assertSame([$b->id], array_column($back->args['cards'], 'id'));
        self::assertSame('return', $back->args['reason']);
        self::assertSame([$a->id, $b->id, $c->id], $this->ids(Zone::Dock, self::A));
    }

    public function testTurnRejectsACardOutsideTheOwnersDock(): void
    {
        $a = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $this->dock->dock(self::A, [$a]);
        $this->expectException(\InvalidArgumentException::class);
        $this->dock->turn(self::B, [$a], false);
    }

    public function testMoveOutToDeckTopAndRigThenReDockGoesLast(): void
    {
        $a = $this->make(CardKey::WeaversTear, Zone::Deck, self::A);
        $b = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $c = $this->make(CardKey::Crew, Zone::Deck, self::A);
        $this->dock->dock(self::A, [$a, $b, $c]);

        $n = $this->dock->moveOut(self::A, $a, DockService::TO_DECK_TOP);
        self::assertSame('dockMoved', $n->name);
        self::assertSame('deckTop', $n->args['to']);
        self::assertNull($n->args['swapped']);
        self::assertSame($a->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertFalse($this->cards->get($a->id)->sideways);

        $n = $this->dock->moveOut(self::A, $b, DockService::TO_RIG);
        self::assertSame('rig', $n->args['to']);
        self::assertSame([$b->id], $this->ids(Zone::Prep, self::A));
        self::assertFalse($this->cards->get($b->id)->sideways);
        self::assertSame([$c->id], $this->ids(Zone::Dock, self::A));

        // 整備場から出て戻ったカードは最後尾
        $this->dock->dock(self::A, [$this->cards->get($a->id)]);
        self::assertSame([$c->id, $a->id], $this->ids(Zone::Dock, self::A));
    }

    public function testRowSwapInheritsOrderAndDirection(): void
    {
        $x = $this->make(CardKey::WeaversTear, Zone::Deck, self::A);
        $y = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $this->dock->dock(self::A, [$x, $y]);
        $this->dock->turn(self::A, [$x], false);
        $row = $this->make(CardKey::Crew, Zone::Row, 2, 5);
        $dockX = $this->cards->get($x->id);

        $n = $this->dock->moveOut(self::A, $dockX, DockService::TO_ROW_SWAP, null, $row);

        self::assertSame('rowSwap', $n->args['to']);
        self::assertSame(['card' => ['id' => $row->id, 'cardNo' => $row->cardNo, 'art' => $row->art], 'slot' => 5], $n->args['swapped']);
        self::assertSame([$row->id, $y->id], $this->ids(Zone::Dock, self::A));
        self::assertFalse($this->cards->get($row->id)->sideways, '出したカードと同じ向き（縦）');
        $inRow = $this->cards->get($x->id);
        self::assertSame(Zone::Row, $inRow->zone);
        self::assertSame(2, $inRow->locationArg);
        self::assertSame(5, $inRow->order);
    }

    public function testDockCardsCountAsTheDeckButVoidedOnesDoNot(): void
    {
        $fame = new FameTotals($this->cards, $this->globals);
        $a = $this->make(CardKey::WeaversTear, Zone::Deck, self::A);
        $b = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $before = $fame->deckCardNos(self::A);
        $totalBefore = $fame->totals([self::A])[self::A];
        $this->dock->dock(self::A, [$a, $b]);

        self::assertEqualsCanonicalizing($before, $fame->deckCardNos(self::A));
        self::assertSame($totalBefore, $fame->totals([self::A])[self::A]);

        // 整備場のカードを除外すると数えない
        $this->cards->removeFromGame([$this->cards->get($b->id)], self::A);
        self::assertCount(count($before) - 1, $fame->deckCardNos(self::A));
        self::assertLessThan($totalBefore, $fame->totals([self::A])[self::A], '除外したカードは数えない');
    }

    public function testFinalDecksMarkDockCardsOnly(): void
    {
        $fame = new FameTotals($this->cards, $this->globals);
        $a = $this->make(CardKey::WeaversTear, Zone::Deck, self::A);
        $b = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $this->dock->dock(self::A, [$a]);

        $cards = $fame->deckCards(self::A);
        $byId = array_column($cards, null, 'id');
        self::assertSame('dock', $byId[$a->id]['zone']);
        self::assertSame(['id', 'cardNo', 'art'], array_keys($byId[$b->id]));
    }

    public function testBoardViewShowsTheDockForEverySeatIncludingTheAi(): void
    {
        $this->players->createSeats([AiSeat::ID]);
        $seats = [self::A, self::B, AiSeat::ID];
        $empty = (new BoardView($this->cards, $this->globals, $this->players))->build($seats);
        foreach ($seats as $id) {
            self::assertSame([], $empty['players'][$id]['dock']);
            self::assertSame(0, $empty['players'][$id]['dockCount']);
        }

        $a = $this->make(CardKey::WeaversTear, Zone::Deck, AiSeat::ID);
        $b = $this->make(CardKey::Flag, Zone::Prep, AiSeat::ID);
        $this->dock->dock(AiSeat::ID, [$a]);
        $this->dock->dock(AiSeat::ID, [$b]);
        $this->dock->turn(AiSeat::ID, [$a], false);

        $view = (new BoardView($this->cards, $this->globals, $this->players))->build($seats)['players'][AiSeat::ID];
        self::assertSame(2, $view['dockCount']);
        self::assertSame([$a->id, $b->id], array_map(static fn(array $e): int => $e['card']['id'], $view['dock']));
        self::assertSame([false, true], array_map(static fn(array $e): bool => $e['sideways'], $view['dock']));
        self::assertLessThan($view['dock'][1]['order'], $view['dock'][0]['order']);
        self::assertSame(['card', 'sideways', 'order'], array_keys($view['dock'][0]));
    }

    public function testEffectSourcesReturnDockEffectsOnlyWhenAskedInOrder(): void
    {
        $sources = new EffectSources($this->cards);
        $skylight = $this->make(CardKey::EverWatchingSkylight, Zone::Deck, self::A);
        $gps = $this->make(CardKey::FailingGps, Zone::Deck, self::A);
        $map = $this->make(CardKey::BlueFlameGuideMap, Zone::Deck, self::A);
        $this->dock->dock(self::A, [$gps, $map, $skylight]);
        $this->dock->turn(self::A, [$map], false); // 縦も働く

        // 既定は、整備場が空のときと同じ（いまの呼び出し側の結果が変わらない）
        self::assertSame([], $sources->forPlayer(self::A, Trigger::Exploring, ExploringStage::Ongoing));

        $found = $sources->forPlayer(self::A, Trigger::Exploring, ExploringStage::Ongoing, true);
        self::assertSame([EffectSource::DOCK, EffectSource::DOCK], array_map(static fn(EffectSource $s): string => $s->kind, $found));
        self::assertSame([$gps->id, $map->id], array_map(static fn(EffectSource $s): int => $s->card->id, $found));
        self::assertSame($gps->id, $found[0]->host->id);
        // 別の発動条件・他の人には出ない
        self::assertSame([], $sources->forPlayer(self::A, Trigger::Draw, null, true));
        self::assertSame([], $sources->forPlayer(self::B, Trigger::Exploring, ExploringStage::Ongoing, true));
        self::assertSame([$gps->id, $map->id, $skylight->id], array_map(static fn(Card $c): int => $c->id, $sources->dockCards(self::A)));
    }

    public function testGlobalAbyssDefaultsToFalseAndSetupWritesFalse(): void
    {
        self::assertFalse($this->globals->isAbyss());
        $ids = [self::A, self::B, 2350003];
        $this->addPlayers([2350003]);
        (new GameSetup($this->cards, $this->globals, $this->rand))->run($ids, null);
        self::assertFalse($this->rawGlobals->get('abyss'));
        $this->globals->setAbyss(true);
        self::assertTrue($this->globals->isAbyss());
    }

    public function testCountersHelperReportsTheDockCount(): void
    {
        $card = $this->make(CardKey::Flag, Zone::Deck, self::A);
        $this->dock->dock(self::A, [$card]);
        $counters = $this->dock->counters([self::A, self::B]);
        self::assertSame('countersUpdate', $counters->name);
        self::assertSame(1, $counters->args['players'][self::A]['dockCount']);
        self::assertSame(0, $counters->args['players'][self::B]['dockCount']);
    }
}
