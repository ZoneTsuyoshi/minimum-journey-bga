<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectDefinition;

/**
 * 探査力変動の計算で適用する効果 1 つ（018 §6-2）。PowerMod の内部でだけ使う。
 *
 * @internal
 */
final class PowerModEffect
{
    /** 出所の並び（Q086）: 準備場のカード自身 */
    public const SOURCE_PREP = 0;
    /** 出所の並び（Q086）: お守り */
    public const SOURCE_CHARM = 3;

    /**
     * @param int|null $livePos 効果を持つ node の、live の並びでの位置。お守りの効果は null
     * @param int $source 出所の並び（SOURCE_*）
     * @param int $index カードの効果の添字
     */
    public function __construct(
        public readonly EffectDefinition $definition,
        public readonly CardKey $key,
        public readonly ?int $livePos,
        public readonly int $source,
        public readonly int $index,
    ) {
    }

    /**
     * 辞書順の比較（出所の並び → 準備場の位置 → 効果の添字。018 §6-3）。
     */
    public static function compare(self $a, self $b): int
    {
        return [$a->source, $a->livePos ?? -1, $a->index] <=> [$b->source, $b->livePos ?? -1, $b->index];
    }
}
