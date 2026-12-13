<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 状態 ID（仕様書 006 §2）。transitions の行き先に使う。
 * 1 と 99 は BGA の予約（初期状態・ゲーム終了）なので使わない。本番稼働後は値を変えない。
 * BGA は States/ の中の全クラスを状態として読むので、この定数クラスは States/ に置かない。
 */
final class StateId
{
    public const ROUND_START = 10;

    public const PREP_STEP_START = 20;
    public const PREP_CHOICE = 21;
    public const PREP_LOCK = 22;
    public const PREP_CHOICE_LATE = 23;
    public const PREP_REVEAL = 24;

    /** ストップ→ドロー（A136。準備選択の開示の後。多重アクティブ。021 §6-1・§13-1。I-44a2） */
    public const PREP_SWITCH_CHOICE = 25;
    /** ストップ→ドロー（A120。ドロー時の解決の優先度 3。多重アクティブ。I-44a2） */
    public const DRAW_SWITCH_CHOICE = 26;
    /** 後選びが 2 人以上のときの同時の後選び（多重アクティブ。23 は 1 人のときの 5A の形のまま。I-44a2） */
    public const PREP_CHOICE_LATE_MULTI = 28;

    /** 汎用の効果の選択（多重アクティブ。ABYSS の効果の選択。021 §6-6・§13-1。I-43b） */
    public const EFFECT_CHOICE = 27;

    public const DRAW_RESOLVE = 30;
    public const RETURN_POD_DECISION = 31;
    public const COPY_SOURCE_CHOICE = 32;
    public const WORMHOLE_CHOICE = 33;
    public const LASER_SIGHT_CHOICE = 34;
    public const SIMULTANEOUS_EFFECTS = 35;

    public const EXPLORE_START = 40;
    public const EXPLORE_TURN_START = 41;
    public const EXPLORE_ON_EXPLORE_CHOICE = 42;
    public const EXPLORE_CHOOSE = 43;
    public const ACQUIRE_DISPATCH = 44;
    public const ACQUIRE_EXCLUDE_CHOICE = 45;
    public const FREE_ACQUIRE_CHOICE = 46;
    public const DECK_EXCLUDE_CHOICE = 47;
    public const EXPLORE_TURN_END = 48;

    public const RETURN_AMULET = 50;
    public const AMULET_EXCLUDE_CHOICE = 51;
    public const RETURN_SHUFFLE = 52;
    public const RETURN_REFILL = 53;
    /** 帰還フェイズの帰還時・帰還整備（GAME。ABYSS のゲームだけ。48 の次、50 の前。021 §6-7。I-45a） */
    public const RETURN_START = 54;
    /** 帰還フェイズの優先度 1 の帰還時（A111。GAME。ABYSS のゲームだけ。お守りの移動の後、52 の前。021 §6-7c。I-45b） */
    public const RETURN_LATE = 55;

    public const FINAL_SCORING = 60;

    /** 2 人用の AI の探査手番（GAME 状態。70〜79 は 2 人用 AI の予約。018 §11-4） */
    public const EXPLORE_AI_TURN = 70;

    /** ゲーム終了（BGA の予約。int で返す。U5） */
    public const GAME_END = 99;

    private function __construct()
    {
    }
}
