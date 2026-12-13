<?php

declare(strict_types=1);

// プレビュー用の card-info.json を標準出力に出す（scripts/preview/build-card-info.mjs が Docker の PHP で呼ぶ。019 §10.1）。
// CardInfoView::build と同じ内容（英語のまま。face・words を含む）。Composer も BGA のフレームワークも要らない。
// 引数 `abyss` を付けると、ABYSS を使うゲームの cardInfo（ABYSS の 56 種と ABYSS 用の項目を含む。022 I-62）を出す。

// BGA が用意するグローバル関数（翻訳の印。そのまま返す）
function clienttranslate(string $text): string
{
    return $text;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'Bga\\Games\\MinimumJourney\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 2) . '/src/modules/php/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

echo json_encode(
    Bga\Games\MinimumJourney\Data\CardInfoView::build(static fn(string $s): string => $s, in_array('abyss', $argv, true)),
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
);
