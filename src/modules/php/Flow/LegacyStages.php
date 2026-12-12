<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\PowerModStage;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 新しい形のカード定義（発動条件と優先度。018 §4）を、いまの探査力変動のエンジン（011 の段階）が使う段に写す薄い層。
 * 対応は 018 §4-5 の表。ドロー時の段は I-23b で優先度エンジン（DrawResolver・DrawPriorities）に置き換わった。
 * 探査力変動の優先度エンジン（I-23c）が入ったら、この層ごと不要になる。
 */
final class LegacyStages
{
    private function __construct()
    {
    }

    /**
     * 探査力変動の処理段階（011 §4）。探査力変動でなければ null。
     */
    public static function powerModStage(EffectDefinition $effect): ?PowerModStage
    {
        if ($effect->trigger !== Trigger::PowerChange) {
            return null;
        }
        return match ($effect->kind) {
            EffectKind::PowerRewrite => PowerModStage::Rewrite,
            EffectKind::PowerNegate => PowerModStage::Negate,
            EffectKind::PowerSelfBonus => PowerModStage::Own,
            EffectKind::PowerReference => PowerModStage::Reference,
            default => null,
        };
    }
}
