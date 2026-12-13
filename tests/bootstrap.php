<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/BgaStubs.php';

// BGA のフレームワークのクラス（Bga\GameFramework\...）のテスト用代用品。tests/Support/Bga/ に置き、使われたときだけ読み込む。
// Globals は BgaStubs.php で先に定義済み。
spl_autoload_register(static function (string $class): void {
    $prefix = 'Bga\\GameFramework\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/Support/Bga/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
