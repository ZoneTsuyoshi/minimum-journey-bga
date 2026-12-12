<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\RowCompact;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 列の詰め直し（作者の指示 2026-11-18）。スロット番号は探査山札からいちばん遠い端が 0 で、探査山札に近づくほど大きい（018 §8-3）。
 * 0 の側に寄せる（画面では「右に詰める」）。
 */
final class RowCompactTest extends TestCase
{
    /**
     * @return iterable<string, array{array<int, int>, array<int, int>}>
     */
    public static function cases(): iterable
    {
        yield 'empty row' => [[], []];
        yield 'no hole' => [[10 => 0, 11 => 1, 12 => 2], []];
        yield 'hole on the far side (slot 0 is empty)' => [[11 => 1, 12 => 2], [11 => 0, 12 => 1]];
        yield 'hole in the middle' => [[10 => 0, 12 => 2], [12 => 1]];
        yield 'only the card nearest the explore pile is left' => [[12 => 2], [12 => 0]];
        yield 'row extended by 113, slot 0 taken' => [[11 => 1, 12 => 2], [11 => 0, 12 => 1]];
        yield 'holes on both sides of the cards' => [[10 => 1, 11 => 3, 12 => 4], [10 => 0, 11 => 1, 12 => 2]];
        yield 'row longer than the regular size keeps its cards and only closes the hole' => [[10 => 0, 11 => 1, 12 => 2, 13 => 3, 14 => 5], [14 => 4]];
        yield 'several holes' => [[10 => 2, 11 => 5, 12 => 9], [10 => 0, 11 => 1, 12 => 2]];
        yield 'unsorted input keeps the order of slots' => [[12 => 4, 10 => 1, 11 => 3], [10 => 0, 11 => 1, 12 => 2]];
    }

    /**
     * @param array<int, int> $slots
     * @param array<int, int> $expected
     */
    #[DataProvider('cases')]
    public function testMoves(array $slots, array $expected): void
    {
        self::assertSame($expected, RowCompact::moves($slots));
    }
}
