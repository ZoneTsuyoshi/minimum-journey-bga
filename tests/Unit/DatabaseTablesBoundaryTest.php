<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * BGA の内部のテーブル（player など）のスキーマを変えず、テーブル名を直接書いた SQL を決めた場所に閉じ込める（021 I-41b。
 * BGA 公式 Game database model: 内部のテーブルのスキーマは変えない。テーブルごとに 1 つのクラスだけが SQL を実行する）。
 */
final class DatabaseTablesBoundaryTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../src';

    public function testDbmodelDoesNotAlterAnyTable(): void
    {
        $sql = (string) file_get_contents(self::ROOT . '/dbmodel.sql');
        $code = implode("\n", array_filter(explode("\n", $sql), static fn(string $l): bool => !str_starts_with(ltrim($l), '--')));
        self::assertDoesNotMatchRegularExpression('/\bALTER\s+TABLE\b/i', $code);
        self::assertDoesNotMatchRegularExpression('/\b(CREATE|DROP)\s+TABLE\b[^;(]*`?\b(player|global|stats|gamelog)\b`?\s*\(/i', $code);
    }

    public function testSeatValuesIsItsOwnTable(): void
    {
        $sql = (string) file_get_contents(self::ROOT . '/dbmodel.sql');
        self::assertMatchesRegularExpression('/CREATE TABLE IF NOT EXISTS `seat_values`[^;]*`prep_finished`[^;]*`explore_output`/s', $sql);
        // playerextra は AI の名前・色・席・得点だけ
        preg_match('/CREATE TABLE IF NOT EXISTS `playerextra`(.*?);/s', $sql, $m);
        foreach (['prep_finished', 'prep_choice', 'is_halved', 'explore_output'] as $column) {
            self::assertStringNotContainsString($column, $m[1] ?? '');
        }
    }

    public function testTableNamesAreOnlyQueriedInTheirOwnClasses(): void
    {
        // テーブル名 => それを SQL に書いてよいファイル（src/modules/php からの相対パス）
        $allowed = [
            'seat_values' => ['Data/PlayerValues.php'],
            'playerextra' => ['Data/AiRepository.php'],
            // BGA が生成したひな形のまま残す 2 か所（setupNewGame の登録と getAllDatas の players）。いずれも Game.php
            'player' => ['Game.php'],
        ];
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/modules/php', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $path = substr($file->getPathname(), strlen(self::ROOT . '/modules/php/'));
            $code = (string) file_get_contents($file->getPathname());
            // コメントの中の言及は数えない
            $code = (string) preg_replace('#/\*.*?\*/#s', '', $code);
            $code = (string) preg_replace('#^\s*(//|\*).*$#m', '', $code);
            foreach (array_keys($allowed) as $table) {
                if (preg_match('/`' . $table . '`|\b(FROM|INTO|UPDATE|JOIN)\s+' . $table . '\b/i', $code) === 1) {
                    $found[$table][] = $path;
                }
            }
        }
        foreach ($found as $table => $paths) {
            sort($paths);
            self::assertSame($allowed[$table], $paths, "`$table` を直接問い合わせてよいのは決めた場所だけ");
        }
        self::assertArrayHasKey('seat_values', $found);
        self::assertArrayHasKey('playerextra', $found);
        self::assertArrayHasKey('player', $found);
    }
}
