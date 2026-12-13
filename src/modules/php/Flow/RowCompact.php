<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 帰還フェイズ③の補充の前に行う、探査場の列の詰め直し（作者の指示 2026-11-18）の純粋な計算。
 * スロット番号は、探査山札からいちばん遠い端が 0 で、探査山札に近づくほど大きい（018 §8-3）。
 * カードの並び順を保ったまま、スロット番号を 0 から振り直す（0 の側に寄せる。画面では「右に詰める」）。
 */
final class RowCompact
{
    private function __construct()
    {
    }

    /**
     * 動くカードだけを返す（すでに正しい位置のカードは含めない）。
     *
     * @param array<int, int> $slots カード ID => 現在のスロット番号
     * @return array<int, int> カード ID => 新しいスロット番号（スロットの昇順）
     */
    public static function moves(array $slots): array
    {
        $ids = array_keys($slots);
        usort($ids, static fn(int $a, int $b): int => [$slots[$a], $a] <=> [$slots[$b], $b]);
        $moves = [];
        foreach ($ids as $new => $id) {
            if ($slots[$id] !== $new) {
                $moves[$id] = $new;
            }
        }
        return $moves;
    }
}
