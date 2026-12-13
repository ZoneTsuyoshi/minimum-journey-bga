<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

/**
 * テスト用の BGA 代用品の通知（$this->bga->notify）。送られた通知を順に記録する。
 * 本物と同じく、args は JSON にできなければならない。個人あての通知は、player テーブルにいる人にしか送れない。
 */
final class FakeNotify
{
    /** @var list<array{to: int|null, name: string, message: string, args: array<string, mixed>}> */
    public array $log = [];

    /**
     * @param array<string, mixed> $args
     */
    public function all(string $name, string $message, array $args = []): void
    {
        $this->record(null, $name, $message, $args);
    }

    /**
     * @param array<string, mixed> $args
     */
    public function player(int $playerId, string $name, string $message, array $args = []): void
    {
        $known = Environment::db()->value('SELECT COUNT(*) FROM `player` WHERE `player_id` = ' . $playerId);
        if ((int) $known !== 1) {
            throw new \LogicException("a private notification was sent to a non-player: $playerId ($name)");
        }
        $this->record($playerId, $name, $message, $args);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function record(?int $to, string $name, string $message, array $args): void
    {
        json_encode($args, JSON_THROW_ON_ERROR);
        // 本物は ${key} を args で置き換える。置き換え先が無いと、画面に ${key} がそのまま出る
        if (preg_match_all('/\$\{(\w+)\}/', $message, $matches) > 0) {
            foreach ($matches[1] as $key) {
                if (!array_key_exists($key, $args) && !in_array($key, ['you', 'actplayer'], true)) {
                    throw new \LogicException("notification $name: the message uses \${{$key}} but args has no such key");
                }
            }
        }
        $this->log[] = ['to' => $to, 'name' => $name, 'message' => $message, 'args' => $args];
    }
}
