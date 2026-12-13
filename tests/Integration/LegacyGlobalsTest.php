<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\ReturnPhase;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use MinimumJourneyTests\Support\ArrayGlobals;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 古い形のグローバル値（5C の前に作られた進行中のテーブルは explore_costs などの新しい値を持たない）でも、
 * 新しいコードが既定値で読み、5A と同じように動くこと（021 §13-2、E-20）。
 */
final class LegacyGlobalsTest extends DatabaseTestCase
{
    private const IDS = [2330001, 2330002, 2330003];

    public function testExploreCostsDefaultToTheStandardFourWhenTheValueIsMissing(): void
    {
        $legacy = new GlobalValues(new ArrayGlobals());
        self::assertSame([2, 4, 6, 8], $legacy->exploreCosts());
        self::assertSame(8, $legacy->farthestCost());

        // 書かれていれば、その値（コスト 10 を足したゲームは 5C）
        $legacy->setExploreCosts([2, 4, 6, 8, 10]);
        self::assertSame([2, 4, 6, 8, 10], $legacy->exploreCosts());
        self::assertSame(10, $legacy->farthestCost());
    }

    public function testSetupWritesTheStandardCosts(): void
    {
        $this->addPlayers(self::IDS);
        (new GameSetup($this->cards, $this->globals, $this->rand))->run(self::IDS, null);

        self::assertSame([2, 4, 6, 8], $this->rawGlobals->get('explore_costs'));
        self::assertSame(8, $this->globals->farthestCost());
    }

    public function testATableWithoutTheNewGlobalsKeepsRunningLikeFiveA(): void
    {
        $this->addPlayers(self::IDS);
        (new GameSetup($this->cards, $this->globals, $this->rand))->run(self::IDS, null);
        $fresh = (new BoardView($this->cards, $this->globals, $this->players))->build(self::IDS);

        // 古いテーブル: explore_costs を持たないグローバル値（そのほかの値は同じ）
        $legacyRaw = new ArrayGlobals();
        $legacy = new GlobalValues($legacyRaw);
        $legacy->initialize();
        $legacy->setFarthestPileInitial($this->globals->farthestPileInitial());
        $legacy->setPilesInitialTotal($this->globals->pilesInitialTotal());
        self::assertFalse($legacyRaw->has('explore_costs'));

        self::assertSame($fresh, (new BoardView($this->cards, $legacy, $this->players))->build(self::IDS));

        $name = static fn(int $id): string => 'P' . $id;
        $legacy->setRoundNo(1);
        $calculator = new ExploreOutputCalculator($this->cards, $legacy, fn(): array => self::IDS);
        $explore = new ExplorePhase($this->cards, $this->players, $legacy, $calculator, $name);
        $return = new ReturnPhase($this->cards, $this->players, $legacy, $name);

        $explore->start(self::IDS);
        $turn = $explore->beginTurn();
        self::assertNotNull($turn->playerId);
        $targets = $explore->targets($turn->playerId);
        self::assertSame([], $targets['deckTargets'], '準備場が空なら山札の上も探査できない');
        $explore->pass($turn->playerId);

        // 列は 5A の段（2・4・6・8）だけを詰めて補充する。コスト 10 の山札・列は作らない
        $return->moveCharmStep(self::IDS);
        $return->shuffle(self::IDS);
        $return->refill(self::IDS);
        foreach ([2, 4, 6, 8] as $cost) {
            self::assertGreaterThan(0, $this->cards->count(Zone::Row, $cost));
        }
        self::assertSame(0, $this->cards->count(Zone::Row, 10));
        self::assertFalse($legacy->gameEndTriggered());
    }
}
