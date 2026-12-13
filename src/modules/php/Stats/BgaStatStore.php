<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Stats;

use Bga\GameFramework\PlayerStats;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\GameFramework\TableStats;

/**
 * BGA の統計 API への薄い橋渡し。
 */
final class BgaStatStore implements StatStore
{
    public function __construct(
        private readonly TableStats $table,
        private readonly PlayerStats $player,
    ) {
    }

    public function tableInit(string $name, int|float|bool $value): void
    {
        $this->table->init($name, $value);
    }

    public function tableSet(string $name, int|float|bool $value): void
    {
        $this->table->set($name, $value);
    }

    public function tableInc(string $name, int $delta): void
    {
        $this->table->inc($name, $delta);
    }

    public function playerInit(string $name, int|float|bool $value): void
    {
        $this->player->init($name, $value);
    }

    // AI は BGA のプレイヤーではないので、プレイヤー統計は付けられない（AI のぶんはテーブル統計。020 §6-7。I-34）
    public function playerSet(string $name, int $playerId, int|float|bool $value): void
    {
        if (AiSeat::isAi($playerId)) {
            return;
        }
        $this->player->set($name, $value, $playerId);
    }

    public function playerInc(string $name, int $playerId, int $delta): void
    {
        if (AiSeat::isAi($playerId)) {
            return;
        }
        $this->player->inc($name, $delta, $playerId);
    }

    public function playerGet(string $name, int $playerId): int|float|bool
    {
        if (AiSeat::isAi($playerId)) {
            return 0;
        }
        return $this->player->get($name, $playerId);
    }
}
