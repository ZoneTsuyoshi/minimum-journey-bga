<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\EffectOrder;
use PHPUnit\Framework\TestCase;

/**
 * 同じ優先度の自分の効果の順の自動選択（018 §5-1・§6-3、016 No.11）。
 */
final class EffectOrderTest extends TestCase
{
    public function testPicksTheOrderWithTheLargestScore(): void
    {
        // 'c' を先頭、続けて 'a'、'b' の順にすると最大になる得点
        $score = static function (array $order): int {
            $weights = ['c' => 100, 'a' => 10, 'b' => 1];
            $total = 0;
            foreach ($order as $i => $item) {
                $total += $weights[$item] * (3 - $i);
            }
            return $total;
        };
        $result = EffectOrder::autoBest(['a', 'b', 'c'], $score);
        self::assertSame(['c', 'a', 'b'], $result['order']);
        self::assertFalse($result['overLimit']);
    }

    public function testTieGoesToTheFirstOrderInLexicographicOrder(): void
    {
        // 全ての順で同じ得点: 与えた並び（辞書順の最初）をそのまま返す。何度呼んでも同じ
        $first = EffectOrder::autoBest(['x', 'y', 'z'], static fn(array $order): int => 7);
        $second = EffectOrder::autoBest(['x', 'y', 'z'], static fn(array $order): int => 7);
        self::assertSame(['x', 'y', 'z'], $first['order']);
        self::assertSame($first, $second);

        // 最大が複数あるとき、辞書順で先に評価されるものを選ぶ（最後の要素が 'x' のどれか → ['y', 'z', 'x'] が先）
        $lastIsX = EffectOrder::autoBest(['x', 'y', 'z'], static fn(array $order): int => $order[2] === 'x' ? 1 : 0);
        self::assertSame(['y', 'z', 'x'], $lastIsX['order']);
    }

    public function testTriesEveryPermutationInLexicographicOrder(): void
    {
        $seen = [];
        EffectOrder::autoBest([1, 2, 3], static function (array $order) use (&$seen): int {
            $seen[] = implode('', $order);
            return 0;
        });
        self::assertSame(['123', '132', '213', '231', '312', '321'], $seen);
    }

    public function testSixItemsAreTriedInFull(): void
    {
        $calls = 0;
        $result = EffectOrder::autoBest(range(1, 6), static function (array $order) use (&$calls): int {
            $calls++;
            return $order[0];
        });
        self::assertSame(EffectOrder::MAX_PERMUTATIONS, $calls);
        self::assertSame(6, $result['order'][0]);
        self::assertSame([6, 1, 2, 3, 4, 5], $result['order'], '同値のとき辞書順の最初');
        self::assertFalse($result['overLimit']);
    }

    public function testSevenOrMoreItemsUseTheFirstOrderAndWarn(): void
    {
        $calls = 0;
        $items = range(1, 7);
        $result = EffectOrder::autoBest($items, static function (array $order) use (&$calls): int {
            $calls++;
            return $order[0];
        });
        self::assertSame(0, $calls, '候補が 720 を超えるので評価しない');
        self::assertSame($items, $result['order']);
        self::assertTrue($result['overLimit']);
    }

    public function testZeroOrOneItemIsNotReordered(): void
    {
        $calls = 0;
        $score = static function (array $order) use (&$calls): int {
            $calls++;
            return 0;
        };
        self::assertSame(['order' => [], 'overLimit' => false], EffectOrder::autoBest([], $score));
        self::assertSame(['order' => ['a'], 'overLimit' => false], EffectOrder::autoBest(['a'], $score));
        self::assertSame(0, $calls);
    }
}
