<?php

declare(strict_types=1);

namespace Bga\GameFramework;

/**
 * テスト用の BGA 代用品。テーブル統計（配列に持つ）。
 */
class TableStats
{
    /** @var array<string, int|float|bool> */
    public array $values = [];

    public function init(string $name, int|float|bool $value): void
    {
        $this->values[$name] = $value;
    }

    public function set(string $name, int|float|bool $value): void
    {
        if (!array_key_exists($name, $this->values)) {
            throw new \LogicException("table stat not initialized: $name");
        }
        $this->values[$name] = $value;
    }

    public function inc(string $name, int $delta): void
    {
        if (!array_key_exists($name, $this->values)) {
            throw new \LogicException("table stat not initialized: $name");
        }
        $this->values[$name] = $this->values[$name] + $delta;
    }
}
