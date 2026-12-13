<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 効果の選択（要求への回答）の規則違反（候補にないカード・枚数の違反・行き先の違反など）。状態クラスがユーザー向けの翻訳つきエラーにする。
 */
final class EffectRuleViolation extends \RuntimeException
{
    /** 回答を求められていない人 */
    public const NOT_YOUR_TURN = 'notYourTurn';
    /** 候補にないカード・形の違う回答 */
    public const NOT_A_TARGET = 'notATarget';
    /** 最小〜最大の枚数に合わない */
    public const BAD_COUNT = 'badCount';
    /** 行き先の違反 */
    public const BAD_DEST = 'badDest';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
