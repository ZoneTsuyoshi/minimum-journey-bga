<?php

declare(strict_types=1);

namespace Bga\GameFramework;

/**
 * テスト用の BGA 代用品。プレイヤー統計（配列に持つ）。人のプレイヤーだけを対象にし、AI の ID が来たら失敗にする
 * （本物は player テーブルにいない ID の統計を書けない）。
 */
class PlayerStats
{
    /** @var array<string, int|float|bool> */
    private array $defaults = [];

    /** @var array<string, array<int, int|float|bool>> */
    public array $values = [];

    /** @var list<int> 統計を持てるプレイヤー ID */
    public array $knownPlayers = [];

    public function init(string $name, int|float|bool $value): void
    {
        $this->defaults[$name] = $value;
        $this->values[$name] = [];
    }

    public function set(string $name, int|float|bool $value, int $playerId): void
    {
        $this->check($name, $playerId);
        $this->values[$name][$playerId] = $value;
    }

    public function inc(string $name, int $delta, int $playerId): void
    {
        $this->check($name, $playerId);
        $this->values[$name][$playerId] = $this->get($name, $playerId) + $delta;
    }

    public function get(string $name, int $playerId): int|float|bool
    {
        $this->check($name, $playerId);
        return $this->values[$name][$playerId] ?? $this->defaults[$name];
    }

    private function check(string $name, int $playerId): void
    {
        if (!array_key_exists($name, $this->defaults)) {
            throw new \LogicException("player stat not initialized: $name");
        }
        if (!in_array($playerId, $this->knownPlayers, true)) {
            throw new \LogicException("player stat for an unknown player: $playerId");
        }
    }
}
