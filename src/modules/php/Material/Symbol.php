<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * シンボル（002 §3.1）。値は仕様書の英語識別子。
 */
enum Symbol: string
{
    case Earth = 'EARTH';
    case SolarSystem = 'SOLAR_SYSTEM';
    case MilkyWay = 'MILKY_WAY';
    case VirgoCluster = 'VIRGO_CLUSTER';
    case Laniakea = 'LANIAKEA';
    case Unknown = 'UNKNOWN';
    // 値は JS（Game.js の SYMBOL_KEYS）と card-info の fixture が使う文字列なので据え置く（018 §3-5 の 'AMULET' への改名は I-27 で JS と同時に行う）
    case Amulet = 'CHARM';
}
