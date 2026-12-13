<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Ai\AiDice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * AI の準備のダイス（仕様書 020 §3-2、裁定 Q634）。
 * Q634: 出目が AI の準備枚数より大きければドロー、そうでなければストップ（0 枚なら必ずドロー、6 枚以上なら必ずストップ）。
 */
final class AiDiceTest extends TestCase
{
    /**
     * 出目 1〜6 × 準備枚数 0〜7 の全表（Q634 の文面から手で導いた期待値。行が準備枚数、列が出目 1〜6）。
     *
     * @return iterable<string, array{int, int, bool}>
     */
    public static function table(): iterable
    {
        $draws = [
            0 => [true, true, true, true, true, true],        // 0 枚は必ずドロー
            1 => [false, true, true, true, true, true],       // 出目 1 は 1 枚より大きくない
            2 => [false, false, true, true, true, true],
            3 => [false, false, false, true, true, true],
            4 => [false, false, false, false, true, true],
            5 => [false, false, false, false, false, true],
            6 => [false, false, false, false, false, false],  // 6 枚以上は必ずストップ
            7 => [false, false, false, false, false, false],
        ];
        foreach ($draws as $prepCount => $row) {
            foreach ($row as $i => $expected) {
                $die = $i + 1;
                yield "Q634 die $die, rig $prepCount" => [$die, $prepCount, $expected];
            }
        }
    }

    #[DataProvider('table')]
    public function testWantsDrawFollowsTheQ634Table(int $die, int $prepCount, bool $expected): void
    {
        self::assertSame($expected, AiDice::wantsDraw($die, $prepCount));
    }

    public function testRollUsesTheInjectedRandomOverOneToSix(): void
    {
        $calls = [];
        $die = AiDice::roll(static function (int $min, int $max) use (&$calls): int {
            $calls[] = [$min, $max];
            return 4;
        });
        self::assertSame(4, $die);
        self::assertSame([[1, 6]], $calls);
    }
}
