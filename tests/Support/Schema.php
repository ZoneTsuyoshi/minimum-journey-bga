<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support;

/**
 * テスト用のテーブルを作り直す。src/dbmodel.sql をそのまま流し、BGA が先に作る player テーブルは最小限で代用する。
 */
final class Schema
{
    public static function reset(PdoDatabase $db): void
    {
        foreach (['resolve_entry', 'card', 'seat_values', 'playerextra', 'player'] as $table) {
            $db->execute("DROP TABLE IF EXISTS `$table`");
        }
        // BGA が作る player テーブルの、データ層が使う列だけ
        $db->execute(
            'CREATE TABLE `player` ('
            . '`player_id` INT UNSIGNED NOT NULL, `player_no` INT NOT NULL DEFAULT 0, '
            . '`player_name` VARCHAR(100) NOT NULL DEFAULT \'\', `player_color` VARCHAR(6) NOT NULL DEFAULT \'\', '
            . '`player_score` INT NOT NULL DEFAULT 0, `player_score_aux` INT NOT NULL DEFAULT 0, PRIMARY KEY (`player_id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        );
        foreach (self::statements(dirname(__DIR__, 2) . '/src/dbmodel.sql') as $sql) {
            $db->execute($sql);
        }
    }

    /**
     * @return list<string>
     */
    private static function statements(string $path): array
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new \RuntimeException("cannot read $path");
        }
        // BGA は `--` を含む行を丸ごと捨てる（行頭だけでなく、行の途中のコメントがある行も。2026-12-14 に Studio で実測:
        // 列の定義の行末のコメントのせいでその列が消え、致命的エラーになった）。手元でも同じ読み方にして、同じ誤りで落とす。
        $lines = array_filter(
            explode("\n", $sql),
            static fn(string $line): bool => !str_contains($line, '--'),
        );
        $statements = array_map('trim', explode(';', implode("\n", $lines)));
        return array_values(array_filter($statements, static fn(string $s): bool => $s !== ''));
    }
}
