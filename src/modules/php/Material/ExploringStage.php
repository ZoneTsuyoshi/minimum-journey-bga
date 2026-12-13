<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * 探査中の効果の区分（018 §4-2）。初版の探査時（行動）と探査中（常時）の区別を引き継ぐ。
 */
enum ExploringStage: string
{
    /** 自分の探査手番の初めに 1 回の行動 */
    case StartAction = 'START_ACTION';
    /** 手番の間ずっと働く */
    case Ongoing = 'ONGOING';
    /** 「〜したら」。獲得したときなど、起きたときに働く（ABYSS の A107。021 §4-1） */
    case Reaction = 'REACTION';
}
