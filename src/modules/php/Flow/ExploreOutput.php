<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査出力の計算（011 §6、001 §6-1）の純粋な部分。合計 → お守り → 半減 → 下限 0 の順。
 */
final class ExploreOutput
{
    private function __construct()
    {
    }

    /**
     * お守りの探査力。印字の探査力（改訂版は 0）に、探査力変動の「$fromRound ラウンド以降なら +$bonus」を足す（157。018 §4-3）。
     */
    public static function charmPower(int $printedPower, int $round, ?int $fromRound = null, int $bonus = 0): int
    {
        return $printedPower + ($fromRound !== null && $round >= $fromRound ? $bonus : 0);
    }

    /**
     * 準備中の現在の探査出力: 合計 + お守り。半減は含めない（009 §8.3、No.18）。下限 0。
     */
    public static function now(int $total, int $charmPower): int
    {
        return max(0, $total + $charmPower);
    }

    /**
     * 確定する探査出力: 合計 + お守りを、半減する人は半分（端数切り捨て）にする。下限 0。
     */
    public static function decided(int $total, int $charmPower, bool $halved): int
    {
        $sum = $total + $charmPower;
        return max(0, $halved ? intdiv($sum, 2) : $sum);
    }
}
