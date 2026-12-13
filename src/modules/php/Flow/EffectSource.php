<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Material\EffectDefinition;

/**
 * 効果の源のカードが持つ効果 1 つ（`EffectSources::forPlayer` の結果の 1 行。021 §6-0）。不変。
 */
final class EffectSource
{
    /** 準備場の横向きでないカード（付加カードを含む） */
    public const PREP = 'prep';
    /** お守り */
    public const CHARM = 'charm';
    /** 整備場のカード（縦・横。整備中の効果。021 §6-0） */
    public const DOCK = 'dock';

    /**
     * @param string $kind 出所の種類（PREP・DOCK・CHARM）
     * @param Card $card 効果を持つカード（付加カードならその付加カード）
     * @param Card $host 効果が有効な場所にあるカード（付加カードなら宿主の準備場のカード。そうでなければ $card と同じ。整備場のカードは自身）
     * @param EffectDefinition $effect 効果の定義
     * @param int $index 同じカードの、検索した発動条件（と段階）に合う効果の中での位置（0 から）
     */
    public function __construct(
        public readonly string $kind,
        public readonly Card $card,
        public readonly Card $host,
        public readonly EffectDefinition $effect,
        public readonly int $index,
    ) {
    }
}
