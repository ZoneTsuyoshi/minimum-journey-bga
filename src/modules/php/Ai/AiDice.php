<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Ai;

/**
 * 2 人用ルールの AI の準備のダイス（仕様書 020 §3-2・§6-3、裁定 Q634）。BGA に依存しない純粋な関数だけを置く。
 */
final class AiDice
{
    /** ダイスの面の数 */
    public const SIDES = 6;

    private function __construct()
    {
    }

    /**
     * 出目が AI の準備枚数より大きければドロー、そうでなければストップ（Q634）。
     * 準備枚数 0 なら必ずドロー、6 枚以上なら必ずストップ。
     */
    public static function wantsDraw(int $die, int $prepCount): bool
    {
        return $die > $prepCount;
    }

    /**
     * 6 面ダイスを 1 回振る（1〜6）。乱数は注入する（本番は bga_rand。両端を含む）。
     *
     * @param callable(int, int): int $rand
     */
    public static function roll(callable $rand): int
    {
        return $rand(1, self::SIDES);
    }
}
