<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\DrawLevel;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\PowerModStage;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 新しい形のカード定義（発動条件と優先度。018 §4）を、いまのエンジン（010・011 の段階）が使う段に写す薄い層。
 * 対応は 018 §4-5 の表。優先度エンジン（I-23）が入ったら、この層ごと不要になる。
 */
final class LegacyStages
{
    private function __construct()
    {
    }

    /**
     * ドロー時効果の解決段（010 §4.1）。ドロー時でなければ null。
     */
    public static function drawLevel(EffectDefinition $effect): ?DrawLevel
    {
        if ($effect->trigger !== Trigger::Draw) {
            return null;
        }
        return match ($effect->priority) {
            6 => DrawLevel::P0,
            5 => $effect->kind === EffectKind::AttachCard ? DrawLevel::P2A : DrawLevel::P1,
            4 => DrawLevel::P2,
            3 => match ($effect->kind) {
                EffectKind::SwapRowWithDeckTop => DrawLevel::P4,
                EffectKind::LockRowCard => DrawLevel::P5Seq,
                default => DrawLevel::P3,
            },
            2 => $effect->kind === EffectKind::CopyDrawEffect ? DrawLevel::Copy : DrawLevel::P5Sim,
            default => DrawLevel::P6,
        };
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
