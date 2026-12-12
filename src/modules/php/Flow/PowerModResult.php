<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査力変動の計算結果（018 §6-2）。
 */
final class PowerModResult
{
    /**
     * @param list<int> $powers 準備場のカードごとの探査力（入力と同じ並び。横向きは 0）
     * @param int $extra 準備場の外から足す値（お守りの探査力変動。157）
     * @param bool $orderLimitExceeded 同じ優先度の順に依存する効果が多すぎて、自動の最大化をしなかった（EffectOrder の上限。呼び出し側が警告を出す）
     */
    public function __construct(
        public readonly array $powers,
        public readonly int $extra = 0,
        public readonly bool $orderLimitExceeded = false,
    ) {
    }

    /**
     * 探査力の合計（お守りの探査力変動を含む。半減の前）。
     */
    public function total(): int
    {
        return array_sum($this->powers) + $this->extra;
    }
}
