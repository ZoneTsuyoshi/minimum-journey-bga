<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\PriorityOrder;
use PHPUnit\Framework\TestCase;

/**
 * 同じ優先度の効果を解決する順（018 §5-1、016 R2。お守りの持ち主から時計回り）の純粋な部分。
 */
final class PriorityOrderTest extends TestCase
{
    public function testHolderComesFirstThenClockwise(): void
    {
        // 席順 1,2,3,4（時計回り）。持ち主 2 → 2,3,4,1
        self::assertSame([2, 3, 4, 1], PriorityOrder::players([1, 2, 3, 4], 2));
        self::assertSame([1, 2, 3, 4], PriorityOrder::players([1, 2, 3, 4], 1));
    }

    public function testHolderInTheLastSeat(): void
    {
        // 持ち主が最後の席（3 人）→ 3,1,2。初版の「持ち主が最後（遠い人から）」の 2,1,3 とは逆の向き
        self::assertSame([3, 1, 2], PriorityOrder::players([1, 2, 3], 3));
        self::assertSame([4, 1, 2, 3], PriorityOrder::players([1, 2, 3, 4], 4));
    }

    public function testE7TheAiHoldingTheAmuletResolvesFirstThenClockwiseQ637(): void
    {
        // 2 人用: 席順は [人 1, 人 2, AI（-1）]。AI が持ち主なら AI → 人 1 → 人 2（020 §3-5・E-7。Q637・Q830 の STANDARD 版）
        self::assertSame([-1, 11, 12], PriorityOrder::players([11, 12, -1], -1));
        // 人 2 が持ち主なら 人 2 → AI → 人 1（AI の左隣は人 1 なので、時計回りに AI の次が人 1）
        self::assertSame([12, -1, 11], PriorityOrder::players([11, 12, -1], 12));
        self::assertSame([11, 12, -1], PriorityOrder::players([11, 12, -1], 11));
    }

    public function testWithoutHolderKeepsSeatOrder(): void
    {
        self::assertSame([1, 2, 3], PriorityOrder::players([1, 2, 3], null));
        self::assertSame([1, 2, 3], PriorityOrder::players([1, 2, 3], 99));
        self::assertSame([], PriorityOrder::players([], 1));
    }

    public function testSeatOrderIsNotPlayerIdOrder(): void
    {
        self::assertSame([30, 10, 20], PriorityOrder::players([10, 20, 30], 30));
    }

    public function testExploreDistanceHasTheSameDirectionAsPlayers(): void
    {
        $seats = [1, 2, 3, 4];
        self::assertSame([1 => 3, 2 => 0, 3 => 1, 4 => 2], PriorityOrder::explore($seats, 2));
        // players() は距離の昇順
        $distances = PriorityOrder::explore($seats, 2);
        $byDistance = $seats;
        usort($byDistance, static fn(int $a, int $b): int => $distances[$a] <=> $distances[$b]);
        self::assertSame($byDistance, PriorityOrder::players($seats, 2));
    }

    public function testExploreWithoutHolderUsesSeatIndex(): void
    {
        self::assertSame([5 => 0, 6 => 1, 7 => 2], PriorityOrder::explore([5, 6, 7], null));
    }
}
