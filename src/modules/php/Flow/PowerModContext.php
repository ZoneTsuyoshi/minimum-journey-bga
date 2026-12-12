<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査力変動の計算に渡す、準備場の外の条件（ラウンド数・お守り・左隣の準備枚数）。PowerMod の内部でだけ使う。
 *
 * @internal
 */
final class PowerModContext
{
    public function __construct(
        public readonly int $round,
        public readonly ?int $charmCardNo,
        public readonly ?int $leftNeighborCount,
    ) {
    }
}
