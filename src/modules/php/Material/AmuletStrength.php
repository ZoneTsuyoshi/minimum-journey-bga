<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * お守りの強弱（021 §8-1。revision の data/amulets.csv の strength）。強は 5〜6 人用（ABYSS）、弱は STANDARD と共通。
 * 強弱は絵の右下のバッジで、所属ではない（017 §3.7）。
 */
enum AmuletStrength: string
{
    case Strong = 'strong';
    case Weak = 'weak';
}
