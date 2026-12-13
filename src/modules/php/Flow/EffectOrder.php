<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 同じ優先度の、順に依存しうる自分の効果の順を、探査出力が最大になるように自動で決める（018 §5-1・§6-3、016 No.11）。
 * BGA・DB に依存しない純粋な関数。
 */
final class EffectOrder
{
    /** 試す順列の数の上限（6 個の順列 = 720 通り）。個数が 7 以上ならこれを超える。 */
    public const MAX_PERMUTATIONS = 720;

    private function __construct()
    {
    }

    /**
     * $items を並べ替えた全ての順列（辞書順）を $score で評価し、最大の順を返す。
     * 同じ値のときは辞書順で最初のもの（毎回同じ結果になる）。
     * 個数が 7 以上のとき（順列が 720 通りを超えるとき）は、$score を呼ばず、$items の並びのまま（辞書順の最初の 1 通り）を返し、
     * `overLimit` を true にする（呼び出し側が警告を出す。N-6）。個数が 0〜1 のときは並べ替えない。
     *
     * @template T
     * @param list<T> $items 辞書順に並べた効果（試す順列の基準）
     * @param \Closure(list<T>): int $score 順列を渡すと、そのときの探査出力（最大にしたい値）を返す
     * @return array{order: list<T>, overLimit: bool}
     */
    public static function autoBest(array $items, \Closure $score): array
    {
        $count = count($items);
        if ($count < 2) {
            return ['order' => $items, 'overLimit' => false];
        }
        if (self::factorial($count) > self::MAX_PERMUTATIONS) {
            return ['order' => $items, 'overLimit' => true];
        }

        $best = $items;
        $bestScore = null;
        foreach (self::permutations(range(0, $count - 1)) as $indexes) {
            $order = array_map(static fn(int $i) => $items[$i], $indexes);
            $value = $score($order);
            if ($bestScore === null || $value > $bestScore) {
                $best = $order;
                $bestScore = $value;
            }
        }
        return ['order' => $best, 'overLimit' => false];
    }

    private static function factorial(int $n): int
    {
        $result = 1;
        for ($i = 2; $i <= $n; $i++) {
            $result *= $i;
        }
        return $result;
    }

    /**
     * 添字の全ての順列を辞書順に列挙する。
     *
     * @param list<int> $indexes 昇順の添字
     * @return \Generator<int, list<int>>
     */
    private static function permutations(array $indexes): \Generator
    {
        if (count($indexes) <= 1) {
            yield $indexes;
            return;
        }
        foreach ($indexes as $k => $head) {
            $rest = $indexes;
            unset($rest[$k]);
            foreach (self::permutations(array_values($rest)) as $tail) {
                yield [$head, ...$tail];
            }
        }
    }
}
