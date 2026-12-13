<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

/**
 * テスト用の BGA 代用品のゲームオプション（$this->bga->tableOptions）。
 */
final class FakeOptions
{
    public function get(int $id): ?int
    {
        return Environment::$options[$id] ?? null;
    }
}
