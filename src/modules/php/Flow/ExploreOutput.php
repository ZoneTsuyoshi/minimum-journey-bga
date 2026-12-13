<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査出力の計算（018 §6-4、001 §6-1）の純粋な部分。探査力の合計（お守りの探査力変動を含む）→ 半減 → 下限 0 の順。
 * お守りの探査力変動（157）は優先度 2 の効果として合計に足すので、半減の前に入る（016 No.13・Q408）。
 */
final class ExploreOutput
{
    private function __construct()
    {
    }

    /**
     * 準備中の現在の探査出力: 合計。半減は含めない（009 §8.3、No.18）。下限 0。
     */
    public static function now(int $total): int
    {
        return max(0, $total);
    }

    /**
     * 確定する探査出力: 合計を、半減する人は半分（端数切り捨て）にする。下限 0。
     */
    public static function decided(int $total, bool $halved): int
    {
        return max(0, $halved ? intdiv($total, 2) : $total);
    }
}
