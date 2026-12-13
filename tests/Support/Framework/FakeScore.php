<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

/**
 * テスト用の BGA 代用品の得点（$this->bga->playerScore / playerScoreAux）。player テーブルの列に書く。
 * player テーブルにいない ID（AI）への書き込みは失敗にする。
 */
final class FakeScore
{
    public function __construct(private readonly string $column)
    {
    }

    public function set(int $playerId, int $value, ?string $message = null): void
    {
        $known = Environment::db()->value('SELECT COUNT(*) FROM `player` WHERE `player_id` = ' . $playerId);
        if ((int) $known !== 1) {
            throw new \LogicException("a score was set for a non-player: $playerId");
        }
        Environment::db()->execute("UPDATE `player` SET `{$this->column}` = $value WHERE `player_id` = $playerId");
    }
}
