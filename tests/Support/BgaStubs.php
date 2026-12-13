<?php

declare(strict_types=1);

// BGA のフレームワーク本体が無い環境で、データ層が型として使うクラスだけを最小限に用意する。
// 本物は BGA Studio 上でだけ読み込まれる。ここでの定義は tests/ の中だけで使う。

namespace Bga\GameFramework\Db {
    if (!class_exists(Globals::class, false)) {
        abstract class Globals
        {
            abstract public function get(string $name, mixed $defaultValue = null, ?string $class = null): mixed;

            abstract public function set(string $name, mixed $value): void;

            abstract public function inc(string $name, int $step): int;
        }
    }
}

namespace {
    // BGA の翻訳マーク用の関数。本物は何もせず文字列を返す
    if (!function_exists('clienttranslate')) {
        function clienttranslate(string $text): string
        {
            return $text;
        }
    }

    // BGA の乱数。本物は暗号論的な乱数。テストでは GameRandom の種つきの乱数に差し替える（既定は種 1）
    if (!function_exists('bga_rand')) {
        function bga_rand(int $min, int $max): int
        {
            return \MinimumJourneyTests\Support\Framework\GameRandom::next($min, $max);
        }
    }
}
