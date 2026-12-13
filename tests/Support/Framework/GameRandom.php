<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

use MinimumJourneyTests\Support\SeededRandom;

/**
 * グローバル関数 bga_rand（tests/Support/BgaStubs.php）の裏にある、種つきの乱数。1 ゲームごとに seed() で種を決める。
 */
final class GameRandom
{
    private static ?SeededRandom $random = null;

    private function __construct()
    {
    }

    public static function seed(int $seed): void
    {
        self::$random = new SeededRandom($seed);
    }

    public static function next(int $min, int $max): int
    {
        self::$random ??= new SeededRandom(1);
        return (self::$random)($min, $max);
    }
}
