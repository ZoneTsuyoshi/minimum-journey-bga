<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\AcquirePhase;
use Bga\Games\MinimumJourney\Flow\DockService;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\Notification;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 既存の countersUpdate に足す dockCount は、ABYSS を入れたゲーム（グローバル値 abyss が true）のときだけ付く（021 §13-3）。
 * 155 の候補は整備場のカードも含み、除外した整備場のカードは cardsRemoved の from が dock になる。
 */
final class DockCountersTest extends DatabaseTestCase
{
    private const A = 2360001;
    private const B = 2360002;
    private const C = 2360003;

    private ExplorePhase $explore;
    private AcquirePhase $acquire;

    protected function setUp(): void
    {
        parent::setUp();
        $ids = [self::A, self::B, self::C];
        $this->addPlayers($ids);
        $this->globals->setRoundNo(2);
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->explore = new ExplorePhase(
            $this->cards,
            $this->players,
            $this->globals,
            new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $ids),
            static fn(int $id): string => 'P' . $id,
        );
        $this->acquire = $this->explore->acquirePhase();
    }

    /**
     * 155 を探査で獲得し、本人の山札・整備場にカードを置いて、2 枚除外する。
     *
     * @return list<Notification>
     */
    private function banishTwoWithBlackHole(): array
    {
        $deck = $this->cards->create(5, 0, Zone::Deck, self::A, 0);
        $docked = $this->cards->create(6, 0, Zone::Deck, self::A, 1);
        (new DockService($this->cards, static fn(int $id): string => 'P' . $id))->dock(self::A, [$docked]);
        $hole = $this->cards->create(55, 0, Zone::Row, 8);
        $this->globals->setExploreOrder([self::A]);
        $this->globals->setExploreIndex(0);
        $this->players->setExploreOutput(self::A, 8);
        $this->explore->beginTurn();
        $this->explore->explore(self::A, ExplorePhase::SOURCE_ROW, $hole->id, 0);
        self::assertSame('blackHole', $this->acquire->next()->transition);

        $candidates = array_map(static fn(Card $c): int => $c->id, $this->acquire->deckCandidates(self::A));
        self::assertContains($docked->id, $candidates, '整備場のカードも候補');
        return $this->acquire->excludeDeck(self::A, [$deck->id, $docked->id])->notifications;
    }

    public function testNoDockCountInAGameWithoutAbyss(): void
    {
        $notes = $this->banishTwoWithBlackHole();
        $counters = array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === 'countersUpdate'));
        self::assertCount(1, $counters);
        self::assertArrayNotHasKey('dockCount', $counters[0]->args['players'][self::A]);
        $removed = array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === 'cardsRemoved'));
        self::assertSame(['deck', 'dock'], array_map(static fn(Notification $n): string => $n->args['from'], $removed));
    }

    public function testDockCountIsAddedInAnAbyssGame(): void
    {
        $this->globals->setAbyss(true);
        $notes = $this->banishTwoWithBlackHole();
        $counters = array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === 'countersUpdate'));
        self::assertSame(0, $counters[0]->args['players'][self::A]['dockCount']);
    }
}
