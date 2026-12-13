<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査開始時の効果の入口（018 §2-3 S-3）。
 * 状態 40 で、探査出力の確定の後・探査手番の決定の前に呼ぶ。5A の中身は空で、
 * 5C が探査出力・手番の順を書き換える効果（ABYSS のカード）をここに足す。
 */
final class ExploreStartEffects
{
    private function __construct()
    {
    }

    public static function resolve(): void
    {
        // 5A には探査開始時の効果を持つカードがない
    }
}
