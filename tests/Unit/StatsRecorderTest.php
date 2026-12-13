<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Stats\StatsRecorder;
use MinimumJourneyTests\Support\ArrayStatStore;
use PHPUnit\Framework\TestCase;

/**
 * 統計の更新規則（007 §12）。
 */
final class StatsRecorderTest extends TestCase
{
    private ArrayStatStore $store;
    private StatsRecorder $recorder;

    protected function setUp(): void
    {
        $this->store = new ArrayStatStore();
        $this->recorder = new StatsRecorder($this->store);
        $this->recorder->init();
    }

    /**
     * @param array<string, mixed> $args
     */
    private static function n(string $name, array $args): Notification
    {
        return new Notification(null, $name, '', $args);
    }

    public function testChoicesAreCountedAndForcedStopsByEmptyDeckAreNotStops(): void
    {
        $this->recorder->recordNotifications([
            self::n('choiceRevealed', ['player_id' => 1, 'choice' => 'draw', 'reason' => null]),
            self::n('choiceRevealed', ['player_id' => 2, 'choice' => 'stop', 'reason' => null]),
            self::n('choiceRevealed', ['player_id' => 3, 'choice' => 'stop', 'reason' => 'emptyDeck']),
            self::n('choiceRevealed', ['player_id' => 1, 'choice' => 'draw', 'reason' => 'bigBang']),
        ], 1);

        self::assertSame(2, $this->store->player['draw_count'][1]);
        self::assertSame(1, $this->store->player['stop_count'][2]);
        self::assertArrayNotHasKey(3, $this->store->player['stop_count']);
        self::assertSame(1, $this->store->player['forced_choice_count'][3]);
        self::assertSame(1, $this->store->player['forced_choice_count'][1]);
    }

    public function testPrepRevealCountsStepsAndBranches(): void
    {
        $withChoice = [self::n('choiceRevealed', ['player_id' => 1, 'choice' => 'stop'])];
        $this->recorder->recordPrepReveal('soloDraw', $withChoice);
        $this->recorder->recordPrepReveal('allStop', $withChoice);
        $this->recorder->recordPrepReveal('resolve', $withChoice);
        $this->recorder->recordPrepReveal('resolve', []);

        self::assertSame(3, $this->store->table['prep_steps']);
        self::assertSame(1, $this->store->table['solo_draw_rounds']);
        self::assertSame(1, $this->store->table['all_stop_rounds']);
    }

    public function testSoloDrawAcquireRemovePassAndFirstTurn(): void
    {
        $this->recorder->recordNotifications([
            self::n('cardSideways', ['player_id' => 2]),
            self::n('cardAcquired', ['player_id' => 1, 'card_no' => 10]),
            self::n('cardAcquired', ['player_id' => 1, 'card_no' => 56]),
            self::n('cardsRemoved', ['player_id' => 1, 'attached_card' => null]),
            self::n('cardsRemoved', ['player_id' => 1, 'attached_card' => ['id' => 5]]),
            self::n('explorePassed', ['player_id' => 3, 'auto' => true]),
            self::n('exploreOrderDecided', ['order' => [3, 1, 2]]),
            self::n('finalScore', ['player_id' => 1, 'deck_size' => 14]),
        ], 4);

        self::assertSame(1, $this->store->player['solo_draw_count'][2]);
        self::assertSame(2, $this->store->player['cards_acquired'][1]);
        self::assertTrue($this->store->player['unknown_acquired'][1]);
        self::assertSame(3, $this->store->player['cards_removed'][1]);
        self::assertSame(1, $this->store->player['pass_count'][3]);
        self::assertSame(1, $this->store->player['first_turn_count'][3]);
        self::assertSame(14, $this->store->player['deck_size_final'][1]);
    }

    public function testFinalScoreWritesTieBreakCounts(): void
    {
        $this->recorder->init();
        $this->recorder->recordNotifications([
            self::n('finalScore', [
                'player_id' => 1,
                'deck_size' => 14,
                'unknown_acquired' => true,
                'earth' => 6,
                'symbols' => ['laniakea' => 1, 'virgo' => 2, 'milkyWay' => 3, 'solar' => 4],
            ]),
        ], 8);

        self::assertTrue($this->store->player['unknown_acquired'][1]);
        self::assertSame(6, $this->store->player['deck_earth'][1]);
        self::assertSame(4, $this->store->player['deck_solar_system'][1]);
        self::assertSame(3, $this->store->player['deck_milky_way'][1]);
        self::assertSame(2, $this->store->player['deck_virgo'][1]);
        self::assertSame(1, $this->store->player['deck_laniakea'][1]);
    }

    public function testOutputKeepsMaxAndRunningAverage(): void
    {
        foreach ([[1, 4], [2, 8], [3, 3]] as [$round, $output]) {
            $this->recorder->recordNotifications([self::n('exploreOutputDecided', ['player_id' => 1, 'output' => $output])], $round);
        }

        self::assertSame(8, $this->store->player['max_output'][1]);
        self::assertEqualsWithDelta(5.0, $this->store->player['average_output'][1], 0.0001);
    }

    public function testEndReasonRoundsAndCharm(): void
    {
        $this->recorder->recordNotifications([self::n('gameEndTriggered', ['reason' => 'pile8'])], 3);
        self::assertSame(StatsRecorder::END_REASON_FARTHEST_PILE, $this->store->table['end_reason']);
        $this->recorder->recordNotifications([self::n('gameEndTriggered', ['reason' => 'unknown'])], 3);
        self::assertSame(StatsRecorder::END_REASON_UNKNOWN, $this->store->table['end_reason']);

        $this->recorder->recordRoundFinished();
        $this->recorder->recordRoundFinished();
        $this->recorder->recordCharmHolder(2);
        self::assertSame(2, $this->store->table['rounds_played']);
        self::assertSame(1, $this->store->player['charm_rounds'][2]);
    }

    // ---- 2 人用ルールの AI のテーブル統計 15〜19（020 §6-7）----

    public function testAiStatsAreOnlyInitializedForTwoHumans(): void
    {
        foreach (['ai_fame', 'humans_lost_to_ai', 'ai_cards_acquired', 'ai_charm_rounds', 'ai_unknown_acquired'] as $name) {
            self::assertArrayNotHasKey($name, $this->store->table, '3〜4 人では初期化しない');
        }
        $store = new ArrayStatStore();
        (new StatsRecorder($store))->init(true);
        self::assertSame(0, $store->table['ai_fame']);
        self::assertFalse($store->table['humans_lost_to_ai']);
        self::assertSame(0, $store->table['ai_cards_acquired']);
        self::assertSame(0, $store->table['ai_charm_rounds']);
        self::assertFalse($store->table['ai_unknown_acquired']);
    }

    public function testAiAcquisitionsGoToTheTableStatsNotThePlayerStats(): void
    {
        $this->recorder->recordNotifications([
            self::n('cardAcquired', ['player_id' => -1, 'card_no' => 20]),
            self::n('cardAcquired', ['player_id' => -1, 'card_no' => 21]),
            self::n('cardAcquired', ['player_id' => 1, 'card_no' => 22]),
        ], 1);
        self::assertSame(2, $this->store->table['ai_cards_acquired']);
        self::assertArrayNotHasKey(-1, $this->store->player['cards_acquired']);
        self::assertSame(1, $this->store->player['cards_acquired'][1]);
        self::assertArrayNotHasKey('ai_unknown_acquired', $this->store->table);

        $this->recorder->recordNotifications([self::n('cardAcquired', ['player_id' => -1, 'card_no' => 56])], 1);
        self::assertTrue($this->store->table['ai_unknown_acquired']);
        self::assertArrayNotHasKey(-1, $this->store->player['unknown_acquired']);
    }

    public function testAiCharmRoundsAreATableStatAndHumansStayPlayerStats(): void
    {
        $this->recorder->recordCharmHolder(-1);
        $this->recorder->recordCharmHolder(-1);
        $this->recorder->recordCharmHolder(2);
        self::assertSame(2, $this->store->table['ai_charm_rounds']);
        self::assertSame(1, $this->store->player['charm_rounds'][2]);
        self::assertArrayNotHasKey(-1, $this->store->player['charm_rounds']);
    }

    public function testFirstTurnCountIsOnlyForHumans(): void
    {
        $this->recorder->recordNotifications([self::n('exploreOrderDecided', ['order' => [-1, 1, 2]])], 1);
        self::assertSame([], $this->store->player['first_turn_count']);
        $this->recorder->recordNotifications([self::n('exploreOrderDecided', ['order' => [1, 2, -1]])], 2);
        self::assertSame([1 => 1], $this->store->player['first_turn_count']);
    }

    public function testAiOutcomeRecordsTheAiFameAndWhetherBothLost(): void
    {
        $this->recorder->recordNotifications([
            self::n('aiOutcome', ['ai_fame' => 18, 'humans' => [['player_id' => 1, 'fame' => 8], ['player_id' => 2, 'fame' => 8]], 'both_lost' => true]),
        ], 5);
        self::assertSame(18, $this->store->table['ai_fame']);
        self::assertTrue($this->store->table['humans_lost_to_ai']);
        $this->recorder->recordNotifications([self::n('aiOutcome', ['ai_fame' => 9, 'humans' => [], 'both_lost' => false])], 5);
        self::assertFalse($this->store->table['humans_lost_to_ai']);
    }

    public function testAiFinalScoreAndUnknownAreRecordedAsTableStatsWithoutPlayerStats(): void
    {
        $this->recorder->recordNotifications([self::n('finalScore', [
            'player_id' => -1, 'fame' => 18, 'deck_size' => 9, 'unknown_acquired' => true, 'earth' => 2,
            'symbols' => ['solar' => 1, 'milkyWay' => 0, 'virgo' => 0, 'laniakea' => 0],
        ])], 5);
        self::assertSame(18, $this->store->table['ai_fame']);
        self::assertTrue($this->store->table['ai_unknown_acquired']);
        self::assertArrayNotHasKey(-1, $this->store->player['deck_size_final']);
    }

    public function testGameEndTriggeredByTheAiIsStillRecorded(): void
    {
        $this->recorder->recordNotifications([self::n('gameEndTriggered', ['reason' => 'unknown', 'player_id' => -1])], 3);
        self::assertSame(StatsRecorder::END_REASON_UNKNOWN, $this->store->table['end_reason']);
    }

    public function testCost10EndReasonIsRecordedAsValue3(): void
    {
        $this->recorder->recordNotifications([self::n('gameEndTriggered', ['reason' => 'pile10'])], 3);
        self::assertSame(3, $this->store->table['end_reason']);
        self::assertSame(StatsRecorder::END_REASON_PILE10, $this->store->table['end_reason']);
    }

    public function testVariantStatsAreInitializedOnlyForTheirVariant(): void
    {
        $standard = new ArrayStatStore();
        (new StatsRecorder($standard))->init();
        foreach (['cards_docked', 'deck_abyss', 'strong_amulet_rounds'] as $name) {
            self::assertArrayNotHasKey($name, $standard->player, $name);
        }
        $abyss = new ArrayStatStore();
        (new StatsRecorder($abyss))->init(false, true);
        self::assertArrayHasKey('cards_docked', $abyss->player);
        self::assertArrayNotHasKey('deck_abyss', $abyss->player);
        self::assertArrayNotHasKey('strong_amulet_rounds', $abyss->player);
        $all = new ArrayStatStore();
        (new StatsRecorder($all))->init(false, true, true, true);
        foreach (['cards_docked', 'deck_abyss', 'strong_amulet_rounds'] as $name) {
            self::assertArrayHasKey($name, $all->player, $name);
        }
    }

    public function testDockedCardsAreCountedExceptMovesWithinTheDock(): void
    {
        $this->recorder->recordNotifications([
            self::n('cardDocked', ['player_id' => 1, 'from' => 'rig', 'cards' => [['id' => 1], ['id' => 2]]]),
            self::n('cardDocked', ['player_id' => 1, 'from' => 'deckTop', 'cards' => [['id' => 3]]]),
            self::n('cardDocked', ['player_id' => 1, 'from' => 'dock', 'cards' => [['id' => 4]]]),
        ], 3, true);
        self::assertSame(3, $this->store->player['cards_docked'][1]);
    }

    public function testDeckAbyssIsWrittenFromTheFinalScore(): void
    {
        $this->recorder->recordNotifications([self::n('finalScore', [
            'player_id' => 1, 'deck_size' => 20, 'earth' => 0,
            'symbols' => ['laniakea' => 0, 'virgo' => 0, 'milkyWay' => 0, 'solar' => 0, 'abyss' => 4],
        ])], 9, true, true);
        self::assertSame(4, $this->store->player['deck_abyss'][1]);
    }

    public function testVariantStatsAreNotRecordedOutsideTheirVariant(): void
    {
        $this->recorder->recordNotifications([
            self::n('cardDocked', ['player_id' => 1, 'from' => 'rig', 'cards' => [['id' => 1]]]),
            self::n('finalScore', ['player_id' => 1, 'deck_size' => 9, 'earth' => 0, 'symbols' => ['solar' => 1, 'abyss' => 2]]),
        ], 3);
        self::assertArrayNotHasKey('cards_docked', $this->store->player);
        self::assertArrayNotHasKey('deck_abyss', $this->store->player);
    }

    public function testStrongAmuletRounds(): void
    {
        $this->recorder->recordStrongAmuletHolder(2);
        $this->recorder->recordStrongAmuletHolder(2);
        self::assertSame(2, $this->store->player['strong_amulet_rounds'][2]);
    }
}
