<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

use Bga\Games\MinimumJourney\Ai\AiSeat;

/**
 * playerextra テーブル（AI の席の色・名前・得点・ラウンドごとの値。仕様書 020 §5-2、BGA 公式の bot のページの形）の読み書き。
 * 行は人が 2 人のときだけ 1 行。AI が有効か（enabled。人がちょうど 2 人か）は 1 か所で決まり、
 * 3〜4 人のテーブルでは playerextra への SQL を 1 本も発行しない（進行中の古いテーブルに playerextra が無くても壊れない）。
 */
final class AiRepository
{
    private const ID = AiSeat::ID;

    /**
     * @param (\Closure(): bool)|null $enabled AI が有効か（人がちょうど 2 人か）を返す関数。null なら常に無効（3〜4 人）。
     *   呼び出し側（Game）が人の数から決める。ここでは DB に聞かない。
     */
    public function __construct(private readonly Database $db, private readonly ?\Closure $enabled = null)
    {
    }

    /**
     * AI の席があるか。人の数だけで決まり、playerextra は読まない。これが false のときは、このクラスは SQL を発行しない。
     */
    public function enabled(): bool
    {
        return $this->enabled !== null && ($this->enabled)();
    }

    /**
     * AI の席を作る（setupNewGame。人が 2 人のときだけ）。
     */
    public function create(string $name, string $color, int $seatNo = AiSeat::SEAT_NO): void
    {
        $name = str_replace(['\\', "'"], ['\\\\', "\\'"], $name);
        $color = preg_replace('/[^0-9a-fA-F]/', '', $color) ?? '';
        $this->db->execute(
            'INSERT INTO `playerextra` (`player_id`, `player_name`, `player_color`, `player_no`) VALUES ('
            . self::ID . ", '$name', '$color', $seatNo)",
        );
    }

    public function name(): string
    {
        return (string) ($this->db->value('SELECT `player_name` FROM `playerextra` WHERE `player_id` = ' . self::ID) ?? AiSeat::NAME);
    }

    /**
     * getAllDatas の players に足す席の情報（公式: id・score・color・name）。AI がいなければ null。
     *
     * @return array{id: int, score: int, color: string, name: string}|null
     */
    public function view(): ?array
    {
        if (!$this->enabled()) {
            return null;
        }
        $row = $this->db->rows(
            'SELECT `player_name`, `player_color`, `player_score` FROM `playerextra` WHERE `player_id` = ' . self::ID,
        )[0] ?? null;
        if ($row === null) {
            return null;
        }
        return [
            'id' => self::ID,
            'score' => (int) $row['player_score'],
            'color' => (string) $row['player_color'],
            'name' => (string) $row['player_name'],
        ];
    }

    /**
     * 最終得点と同点処理の値（状態 60 が呼ぶ）。
     */
    public function setScore(int $score, int $aux): void
    {
        $this->db->execute(
            "UPDATE `playerextra` SET `player_score` = $score, `player_score_aux` = $aux WHERE `player_id` = " . self::ID,
        );
    }

    /**
     * PlayerValues が AI のラウンドごとの値を読む口（列名は PlayerValues が固定の値だけを渡す）。
     */
    public function column(string $column): mixed
    {
        return $this->db->value("SELECT `$column` FROM `playerextra` WHERE `player_id` = " . self::ID);
    }

    public function update(string $assignment): void
    {
        $this->db->execute("UPDATE `playerextra` SET $assignment WHERE `player_id` = " . self::ID);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(string $columns): array
    {
        return $this->db->rows("SELECT `player_id`, $columns FROM `playerextra`");
    }
}
