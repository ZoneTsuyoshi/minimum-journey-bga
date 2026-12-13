<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Flow\Neighbors;
use PHPUnit\Framework\TestCase;

/**
 * 「左隣」「右隣」の決め方（仕様書 020 §3-6。Q775）。
 */
final class NeighborsTest extends TestCase
{
    private const AI = AiSeat::ID;

    public function testWithoutAiLeftIsNextSeatAndWrapsAround(): void
    {
        foreach ([[1, 2, 3], [1, 2, 3, 4]] as $seats) {
            $count = count($seats);
            foreach ($seats as $i => $id) {
                self::assertSame($seats[($i + 1) % $count], Neighbors::left($seats, self::AI, $id));
                self::assertSame($seats[($i + $count - 1) % $count], Neighbors::right($seats, self::AI, $id));
            }
        }
    }

    public function testHumansSkipTheAi(): void
    {
        $seats = [10, 20, self::AI];
        // 人 2 の左隣は AI ではなく人 1。人 1 の右隣も人 2（AI を飛ばす）
        self::assertSame(20, Neighbors::left($seats, self::AI, 10));
        self::assertSame(10, Neighbors::left($seats, self::AI, 20));
        self::assertSame(20, Neighbors::right($seats, self::AI, 10));
        self::assertSame(10, Neighbors::right($seats, self::AI, 20));
    }

    public function testAiHasOrdinaryNeighbors(): void
    {
        $seats = [10, 20, self::AI];
        // AI の左隣は人 1、右隣は人 2（016 No.16）
        self::assertSame(10, Neighbors::left($seats, self::AI, self::AI));
        self::assertSame(20, Neighbors::right($seats, self::AI, self::AI));
    }

    public function testBothCountsTheSameHumanTwiceForHumans(): void
    {
        $seats = [10, 20, self::AI];
        self::assertSame([20, 20], Neighbors::both($seats, self::AI, 10));
        self::assertSame([10, 20], Neighbors::both($seats, self::AI, self::AI));
        // AI のいない席順では、左隣と右隣が別の人
        self::assertSame([2, 3], Neighbors::both([1, 2, 3], self::AI, 1));
        self::assertSame([3, 2], Neighbors::both([3, 2, 1], self::AI, 1));
    }

    public function testNullWhenNotSeatedOrAlone(): void
    {
        self::assertNull(Neighbors::left([1, 2, 3], self::AI, 99));
        self::assertNull(Neighbors::left([1], self::AI, 1));
        self::assertNull(Neighbors::right([], self::AI, 1));
        self::assertSame([], Neighbors::both([1], self::AI, 1));
        // 人 1 人と AI だけの席では、人の隣はいない（AI を飛ばすと自分だけ）
        self::assertNull(Neighbors::left([1, self::AI], self::AI, 1));
    }
}
