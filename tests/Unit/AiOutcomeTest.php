<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Flow\AiOutcome;
use Bga\Games\MinimumJourney\Flow\FinalScorer;
use PHPUnit\Framework\TestCase;

/**
 * 2 人用ルールの勝敗（仕様書 020 §3-7・§7。Q633: 2 人とも AI より名声が少なければ 2 人とも負け。AI と同点なら負けではない）。
 */
final class AiOutcomeTest extends TestCase
{
    public function testBothLostWhenBothHumansScoreLessThanTheAi(): void
    {
        self::assertTrue(AiOutcome::bothLost(20, 19, 5));
        self::assertTrue(AiOutcome::bothLost(1, 0, 0));
    }

    public function testTieWithTheAiIsNotALoss(): void
    {
        // Q633: AI と同点なら負けではない（片方でも同点なら 2 人とも負けにはならない）
        self::assertFalse(AiOutcome::bothLost(20, 20, 5));
        self::assertFalse(AiOutcome::bothLost(20, 5, 20));
        self::assertFalse(AiOutcome::bothLost(20, 20, 20));
    }

    public function testNotBothLostWhenOneOrBothHumansBeatTheAi(): void
    {
        self::assertFalse(AiOutcome::bothLost(20, 21, 5));
        self::assertFalse(AiOutcome::bothLost(20, 5, 30));
        self::assertFalse(AiOutcome::bothLost(20, 25, 30));
    }

    public function testNoHumansIsNeverBothLost(): void
    {
        self::assertFalse(AiOutcome::bothLost(20));
    }

    public function testSummaryHasTheShapeOfN42(): void
    {
        $humans = [7 => 12, 9 => 20];
        $summary = AiOutcome::summary($humans + [AiSeat::ID => 20]);
        self::assertSame(20, $summary['ai_fame']);
        self::assertSame([['player_id' => 7, 'fame' => 12], ['player_id' => 9, 'fame' => 20]], $summary['humans']);
        self::assertFalse($summary['both_lost'], 'AI と同点の人がいる');
        self::assertTrue(AiOutcome::summary([7 => 12, 9 => 19, AiSeat::ID => 20])['both_lost']);
    }

    public function testStoredScoreIsZeroZeroWhenBothLostAndTheRealValuesOtherwise(): void
    {
        $score = FinalScorer::score([1, 2, 2, 3], false, false, 0);
        self::assertSame([0, 0], AiOutcome::storedScore($score, true), 'R-A: 同順位にする');
        self::assertSame([$score->fame(), $score->aux], AiOutcome::storedScore($score, false));
        self::assertSame(8, $score->fame());
    }
}
