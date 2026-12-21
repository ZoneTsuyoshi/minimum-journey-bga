<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

/**
 * テスト用の BGA 代用品の得点（$this->bga->playerScore / playerScoreAux）。player テーブルの列に書く。
 * player テーブルにいない ID（AI）への書き込みは失敗にする。
 * 公式の形に合わせ、第 3 引数を省くと「ログに文を出さず、画面の得点だけ更新する（通知あり）」、null を渡すと「通知を送らない（画面は変わらない）」として記録する。
 */
final class FakeScore
{
    /** @var list<array{player: int, value: int, notified: bool, message: string|null}> 書き込みの記録。notified は画面に通知が行く書き方かどうか */
    public array $log = [];

    public function __construct(private readonly string $column)
    {
    }

    public function set(int $playerId, int $value, ?string $message = null): void
    {
        $known = Environment::db()->value('SELECT COUNT(*) FROM `player` WHERE `player_id` = ' . $playerId);
        if ((int) $known !== 1) {
            throw new \LogicException("a score was set for a non-player: $playerId");
        }
        $this->log[] = ['player' => $playerId, 'value' => $value, 'notified' => func_num_args() < 3, 'message' => $message];
        Environment::db()->execute("UPDATE `player` SET `{$this->column}` = $value WHERE `player_id` = $playerId");
    }
}
