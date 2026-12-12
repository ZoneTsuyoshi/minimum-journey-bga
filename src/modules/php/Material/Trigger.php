<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * 効果の発動条件（018 §4-1。017 §3.4 のキー）。値は英語の用語。
 * 5A の STANDARD が使わない値（ExploreStart 以降）も、5C で足せるように先に定義している（018 S-1）。
 */
enum Trigger: string
{
    case Draw = 'draw';
    case PowerChange = 'power-change';
    case FameChange = 'fame-change';
    case Gain = 'gain';
    case Exploring = 'exploring';
    case ExploreStart = 'explore-start';
    case Return = 'return';
    case Banish = 'banish';
    case Dock = 'dock';
    /** 整備中。中の発動条件は EffectDefinition::$dockedInner */
    case Docked = 'maintaining';
    /** 準備中（整備中(準備中) の中の発動条件） */
    case Prepping = 'preparing';
}
