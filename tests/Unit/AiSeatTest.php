<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use PHPUnit\Framework\TestCase;

/**
 * AI の席の純粋な部分（仕様書 020 §5-2）。
 */
final class AiSeatTest extends TestCase
{
    public function testAiIdIsNegativeAndDoesNotCollideWithPlayersOrNone(): void
    {
        self::assertLessThan(0, AiSeat::ID);
        self::assertTrue(AiSeat::isAi(AiSeat::ID));
        self::assertFalse(AiSeat::isAi(0));
        self::assertFalse(AiSeat::isAi(2310001));
    }

    public function testAiAppearsOnlyWithExactlyTwoHumans(): void
    {
        self::assertFalse(AiSeat::enabled(1));
        self::assertTrue(AiSeat::enabled(2));
        self::assertFalse(AiSeat::enabled(3));
        self::assertFalse(AiSeat::enabled(4));
    }

    public function testHumansDropsTheAiSeatOnly(): void
    {
        self::assertSame([10, 20], AiSeat::humans([10, 20, AiSeat::ID]));
        self::assertSame([10, 20, 30], AiSeat::humans([10, 20, 30]));
        self::assertSame([], AiSeat::humans([]));
    }

    public function testColorIsTheFirstOfFirstFiveNotTakenByHumans(): void
    {
        $palette = ['ff0000', '008000', '0000ff', 'ffa500', 'e94190', '982fff', '7b7b7b', '000000', 'ffffff'];
        self::assertSame('0000ff', AiSeat::pickColor($palette, ['ff0000', '008000']));
        self::assertSame('ff0000', AiSeat::pickColor($palette, ['008000', '0000FF']));
        // 大文字小文字は区別しない
        self::assertSame('0000ff', AiSeat::pickColor($palette, ['FF0000', '008000']));
    }

    public function testColorNeverComesFromBeyondTheFirstFive(): void
    {
        $palette = ['ff0000', '008000', '0000ff', 'ffa500', 'e94190', '7b7b7b', '000000', 'ffffff'];
        $this->expectException(\LogicException::class);
        AiSeat::pickColor($palette, ['ff0000', '008000', '0000ff', 'ffa500', 'e94190']);
    }
}
