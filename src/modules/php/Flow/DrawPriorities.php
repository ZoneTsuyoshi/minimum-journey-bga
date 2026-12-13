<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;

/**
 * ドロー時の優先度の表（優先度 → その優先度で解決する処理。018 §5-1・§5-3、S-2）。純粋な定数の表。
 * 5A の STANDARD にない組み合わせは表に載せず、handlerFor() が「何もしない」処理（HANDLER_NOOP）を返す。
 * 5C で足すカードは、この表に行を足す。
 */
final class DrawPriorities
{
    /** 解決する優先度（大きい方が先。R1） */
    public const ORDER = [6, 5, 4, 3, 2, 1];

    /** 何もしない（表にない組み合わせ。S-2） */
    public const HANDLER_NOOP = 'noop';
    /** 次の準備選択への記録（154・128・132・150） */
    public const HANDLER_RECORD = 'record';
    /** 他の人の効果を止める（140・153。R5） */
    public const HANDLER_SUPPRESS = 'suppress';
    /** 山札の上を横に置く（146） */
    public const HANDLER_ATTACH = 'attach';
    /** 引いたカードを戻させる（145。状態 31） */
    public const HANDLER_POD = 'pod';
    /** 準備終了している人が 1 枚補充（127） */
    public const HANDLER_EXTRA_PREPARE = 'extraPrepare';
    /** 山札の上と列のカードを入れ替える（138。状態 33） */
    public const HANDLER_WORMHOLE = 'wormhole';
    /** 列のカードを予約する（108。状態 34） */
    public const HANDLER_LASER = 'laser';
    /** 他の人に影響しない山札の操作（105・109・110・112・120・137・149・152。状態 35。全員同時） */
    public const HANDLER_SIMUL = 'simul';
    /** コピー元を選んで借りる（111。状態 32） */
    public const HANDLER_COPY = 'copy';
    /** ABYSS の、カードを動かす効果を 1 つずつ解決する（A132・A134。EffectRunner。状態 44 → 27。021 §6-2） */
    public const HANDLER_EFFECT = 'effect';
    /** ストップした人がドローに変える（A120。状態 26） */
    public const HANDLER_SWITCH = 'switch';

    private function __construct()
    {
    }

    /**
     * 優先度 → [EffectKind の値 → 処理]。
     *
     * @return array<int, array<string, string>>
     */
    public static function table(): array
    {
        return [
            6 => [EffectKind::NextChoiceRestriction->value => self::HANDLER_RECORD],
            5 => [
                EffectKind::DrawSuppression->value => self::HANDLER_SUPPRESS,
                EffectKind::AttachCard->value => self::HANDLER_ATTACH,
                EffectKind::SuppressOthers->value => self::HANDLER_SUPPRESS, // A152（整備中(ドロー時)。他の人のドロー時を止める）
            ],
            4 => [EffectKind::ReturnDrawnCard->value => self::HANDLER_POD],
            3 => [
                EffectKind::ExtraPrepareFinished->value => self::HANDLER_EXTRA_PREPARE,
                EffectKind::SwapRowWithDeckTop->value => self::HANDLER_WORMHOLE,
                EffectKind::LockRowCard->value => self::HANDLER_LASER,
                // ABYSS（探査場にかかわる優先度 3。A132・A134）。STANDARD に優先度 3 の山札を見る効果・整備場を動かす効果はない
                EffectKind::DeckTopPeek->value => self::HANDLER_EFFECT,
                EffectKind::DockMove->value => self::HANDLER_EFFECT,
                EffectKind::PrepStopToDraw->value => self::HANDLER_SWITCH, // A120
            ],
            2 => [
                EffectKind::DeckTopPeek->value => self::HANDLER_SIMUL,
                EffectKind::ReturnAndRedraw->value => self::HANDLER_SIMUL,
                EffectKind::DeckSearchToTop->value => self::HANDLER_SIMUL,
                EffectKind::CopyDrawEffect->value => self::HANDLER_COPY,
                // ABYSS（自分だけに作用する優先度 2。STANDARD と同じ同時の組に入り、実行は EffectRunner。DrawResolver::runsOnRunner が分ける）
                EffectKind::CardDispose->value => self::HANDLER_SIMUL,
                EffectKind::DockTurn->value => self::HANDLER_SIMUL,
                EffectKind::DockMove->value => self::HANDLER_SIMUL,
                // A117・A123・A129（整備中(ドロー時)。実行は EffectRunner）
                EffectKind::DrawTwice->value => self::HANDLER_SIMUL,
                EffectKind::DockSwapPrep->value => self::HANDLER_SIMUL,
                EffectKind::DeckBottomRefill->value => self::HANDLER_SIMUL,
            ],
            1 => [EffectKind::NextChoiceRestriction->value => self::HANDLER_RECORD],
        ];
    }

    public static function handlerFor(int $priority, EffectKind $kind): string
    {
        return self::table()[$priority][$kind->value] ?? self::HANDLER_NOOP;
    }

    /**
     * 優先度 2 の「同時に解決する組」に入る行か（5-4）。
     */
    public static function isSimultaneous(int $priority, EffectDefinition $effect): bool
    {
        return self::handlerFor($priority, $effect->kind) === self::HANDLER_SIMUL;
    }
}
