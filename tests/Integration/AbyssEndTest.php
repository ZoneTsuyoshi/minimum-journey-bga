<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\FameTotals;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\ReturnPhase;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * ABYSS・コスト 10 の終了条件と同点処理（021 §6-8。I-46a）。グローバル値（`abyss`・`explore_costs`）とカードを直接置いて確かめる
 * （ゲームオプションとセットアップは I-46b）。裁定: 016 §3-8、Q105・Q312。
 */
final class AbyssEndTest extends DatabaseTestCase
{
    private const A = 2460001;
    private const B = 2460002;
    private const C = 2460003;

    /** @var list<int> */
    private array $ids = [self::A, self::B, self::C];
    private ExplorePhase $explore;
    private ReturnPhase $return;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addPlayers($this->ids);
        (new GameSetup($this->cards, $this->globals, $this->rand))->run($this->ids, null);
        $name = static fn(int $id): string => 'P' . $id;
        $this->explore = new ExplorePhase(
            $this->cards,
            $this->players,
            $this->globals,
            new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $this->ids),
            $name,
        );
        $this->return = new ReturnPhase($this->cards, $this->players, $this->globals, $name);
        $this->globals->setRoundNo(2);
    }

    /** コスト 10 を使うゲームにする（探査山札・探査列のコスト 10 のカードを 1 枚ずつ。山札は 1 枚だけ） */
    private function withCost10(): void
    {
        $this->globals->setAbyss(true);
        $this->globals->setExploreCosts([2, 4, 6, 8, 10]);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::ExploreDeck, 10, 0);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::Row, 10, 0);
    }

    private function emptyPile(int $cost, int $keep): void
    {
        $this->cards->removeFromGame(array_slice($this->cards->peekTop(Zone::ExploreDeck, $cost, 100), $keep));
    }

    private function startExplore(): void
    {
        $this->explore->start($this->ids);
        foreach ($this->ids as $id) {
            $this->players->setExploreOutput($id, 99);
        }
        $this->explore->beginTurn();
    }

    /**
     * @param list<Notification> $notes
     * @return list<Notification>
     */
    private static function named(array $notes, string $name): array
    {
        return array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === $name));
    }

    // ---- 終了条件 ----

    public function testWithCost10EmptyingThePile8DoesNotEndTheGameButEmptyingThePile10DoesWithReasonPile10(): void
    {
        $this->withCost10();
        $this->emptyPile(8, 1);
        $this->startExplore();
        [$first, $second] = $this->globals->exploreOrder();

        $result = $this->explore->explore($first, ExplorePhase::SOURCE_DECK, 0, 8);
        self::assertSame(0, $this->cards->count(Zone::ExploreDeck, 8));
        self::assertFalse($this->globals->gameEndTriggered(), 'コスト 10 を使うゲームは、コスト 8 が尽きても終わらない');
        self::assertSame([], self::named($result->notifications, 'gameEndTriggered'));

        $this->globals->setExploreIndex(1);
        $this->globals->setExploreState(null);
        $this->explore->beginTurn();
        $result = $this->explore->explore($second, ExplorePhase::SOURCE_DECK, 0, 10);
        self::assertTrue($this->globals->gameEndTriggered());
        self::assertSame(GlobalValues::END_FARTHEST_PILE_10, $this->globals->endReason());
        $ended = self::named($result->notifications, 'gameEndTriggered');
        self::assertCount(1, $ended);
        self::assertSame('pile10', $ended[0]->args['reason']);
        self::assertSame('the Cost 10 supply pile is empty', $ended[0]->args['reason_label']);
    }

    public function testWithoutCost10ThePile8StillEndsWithReasonPile8(): void
    {
        $this->globals->setAbyss(true); // ABYSS を入れてコスト 10 を入れない（021 §7-4）
        $this->emptyPile(8, 1);
        $this->startExplore();
        $first = $this->globals->exploreOrder()[0];

        $result = $this->explore->explore($first, ExplorePhase::SOURCE_DECK, 0, 8);
        self::assertSame(GlobalValues::END_FARTHEST_PILE, $this->globals->endReason());
        self::assertSame('pile8', self::named($result->notifications, 'gameEndTriggered')[0]->args['reason']);
    }

    public function testUnknownEndsTheGameEvenWithCost10(): void
    {
        $this->withCost10();
        $this->cards->removeFromGame($this->cards->list(Zone::Unknown));
        $this->cards->create(CardKey::UnknownIi->typeId(), 0, Zone::Unknown, 0);
        $this->startExplore();
        $first = $this->globals->exploreOrder()[0];
        $unknown = $this->cards->list(Zone::Unknown)[0];

        $result = $this->explore->explore($first, ExplorePhase::SOURCE_UNKNOWN, $unknown->id, 0);
        self::assertSame(GlobalValues::END_UNKNOWN, $this->globals->endReason());
        self::assertSame('unknown', self::named($result->notifications, 'gameEndTriggered')[0]->args['reason']);
        self::assertSame($first, $this->globals->unknownAcquirer());
    }

    public function testRefillThatEmptiesThePile10EndsWithPile10(): void
    {
        $this->withCost10();
        $this->cards->removeFromGame($this->cards->list(Zone::Row, 10));

        $result = $this->return->refill($this->ids);

        self::assertSame(0, $this->cards->count(Zone::ExploreDeck, 10));
        self::assertSame('end', $result->transition);
        self::assertSame(GlobalValues::END_FARTHEST_PILE_10, $this->globals->endReason());
        self::assertSame('pile10', self::named($result->notifications, 'gameEndTriggered')[0]->args['reason']);
    }

    public function testRefillWithOnlyThePile8EmptyDoesNotEndTheGameWithCost10(): void
    {
        $this->withCost10();
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::ExploreDeck, 10, 1);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::ExploreDeck, 10, 2);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::ExploreDeck, 10, 3);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::ExploreDeck, 10, 4);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::ExploreDeck, 10, 5);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::ExploreDeck, 10, 6);
        $this->emptyPile(8, 0);
        $this->cards->removeFromGame($this->cards->list(Zone::Row, 8));

        $result = $this->return->refill($this->ids);

        self::assertSame(0, $this->cards->count(Zone::ExploreDeck, 8));
        self::assertGreaterThan(0, $this->cards->count(Zone::ExploreDeck, 10));
        self::assertSame('nextRound', $result->transition);
        self::assertFalse($this->globals->gameEndTriggered());
    }

    // ---- 同点処理 ----

    /**
     * 持ち主のデッキ（山札）にカードを足す。
     *
     * @param list<CardKey|int> $cards
     */
    private function give(int $playerId, array $cards): void
    {
        foreach ($cards as $i => $card) {
            $this->cards->create($card instanceof CardKey ? $card->typeId() : $card, 0, Zone::Deck, $playerId, 100 + $i);
        }
    }

    public function testFewerAbyssCardsRanksHigherOnTieAndAbyssIsCountedInTheSummary(): void
    {
        $this->globals->setAbyss(true);
        $this->globals->setExploreCosts([2, 4, 6, 8, 10]);
        // A は深淵 2 枚、B は深淵 1 枚、C は深淵 0 枚（A130 は深淵に数えない）
        $this->give(self::A, [CardKey::AngelsBlueFeather, CardKey::AngelsBlueFeather]);
        $this->give(self::B, [CardKey::AngelsBlueFeather]);
        $this->give(self::C, [CardKey::PitchBlackMap]);
        // 同じ名声にそろえる（深淵のカードは名声が異なりうるので aux だけを比べる）
        $result = $this->return->finalScoring($this->ids);

        $aux = static fn(int $id): int => $result->scores[$id]->aux;
        self::assertSame(2, $result->scores[self::A]->symbols['abyss']);
        self::assertSame(1, $result->scores[self::B]->symbols['abyss']);
        self::assertSame(0, $result->scores[self::C]->symbols['abyss']);
        // A130 は所属がラニアケア。深淵 0 の C は、ラニアケアが 1 枚あっても深淵が少ないので上位
        self::assertGreaterThan($aux(self::B), $aux(self::C));
        self::assertGreaterThan($aux(self::A), $aux(self::B));
        $notes = self::named($result->notifications, 'finalScore');
        self::assertSame(2, $notes[0]->args['symbols']['abyss']);
        self::assertSame(0, $notes[2]->args['symbols']['abyss']);

        $summaries = (new FameTotals($this->cards, $this->globals))->tieBreakSummaries($this->ids);
        self::assertSame(2, $summaries[self::A]['abyss']);
        self::assertSame(1, $summaries[self::B]['abyss']);
        self::assertSame(0, $summaries[self::C]['abyss']);
        self::assertSame(1, $summaries[self::C]['laniakea']);
    }

    public function testDockedAbyssCardsAreCounted(): void
    {
        $this->globals->setAbyss(true);
        $this->cards->create(CardKey::AngelsBlueFeather->typeId(), 0, Zone::Dock, self::A, 0);
        $summaries = (new FameTotals($this->cards, $this->globals))->tieBreakSummaries($this->ids);
        self::assertSame(1, $summaries[self::A]['abyss'], '整備場のカードもデッキに数える');
    }

    public function testSummariesDoNotHaveAbyssForAStandardGame(): void
    {
        $summaries = (new FameTotals($this->cards, $this->globals))->tieBreakSummaries($this->ids);
        self::assertSame(
            ['fame', 'unknown', 'laniakea', 'virgo', 'milkyWay', 'solar', 'earth'],
            array_keys($summaries[self::A]),
            'STANDARD のゲームの形は 5A のまま',
        );
    }

    public function testProgressionUsesTheCost10PileWhenCost10IsInPlay(): void
    {
        // getGameProgression（Game）は farthestCost() と exploreCosts() で数える。コスト 10 の山札が最も遠い山札になる
        $this->withCost10();
        self::assertSame(10, $this->globals->farthestCost());
        $this->globals->setFarthestPileInitial(8);
        $this->globals->setPilesInitialTotal(40);
        // コスト 10 の山札 6 枚を消費 → 8 枚中 2 枚残り = 75%。全山札は 40 中 34 残り（80% × 15% = 12%）
        self::assertSame(
            75,
            \Bga\Games\MinimumJourney\Flow\RoundFlow::progression($this->globals->farthestPileInitial(), 2, $this->globals->pilesInitialTotal(), 34),
        );
    }
}
