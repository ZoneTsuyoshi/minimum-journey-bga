<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * src/dbmodel.sql の書き方の検査。
 * 2026-12-14 に Studio で致命的エラーになった（`card_no` の行末に ` -- typeId` を書いたら、BGA が `--` を含む行を丸ごと捨てて
 * 列が消え、「Key column 'card_no' doesn't exist in table」でゲームを作れなかった）。手元の MariaDB は行の途中のコメントを
 * 通すので、BGA と同じ読み方（`--` を含む行を捨てる）で検査する。
 */
final class DbmodelSyntaxTest extends TestCase
{
    private const PATH = __DIR__ . '/../../src/dbmodel.sql';

    /**
     * @return list<string>
     */
    private static function lines(): array
    {
        $sql = file_get_contents(self::PATH);
        self::assertIsString($sql);
        return explode("\n", $sql);
    }

    public function testDoubleDashOnlyAtLineStart(): void
    {
        $bad = [];
        foreach (self::lines() as $i => $line) {
            if (str_contains($line, '--') && !str_starts_with(ltrim($line), '--')) {
                $bad[] = sprintf('%d: %s', $i + 1, $line);
            }
        }
        self::assertSame([], $bad, "BGA は `--` を含む行を丸ごと捨てる。コメントは行頭から書く:\n" . implode("\n", $bad));
    }

    public function testNoOtherCommentForms(): void
    {
        $code = implode("\n", array_filter(self::lines(), static fn(string $l): bool => !str_contains($l, '--')));
        self::assertStringNotContainsString('/*', $code);
        self::assertStringNotContainsString('*/', $code);
        self::assertDoesNotMatchRegularExpression('/^\s*#/m', $code);
        self::assertStringNotContainsString(' #', $code);
    }

    public function testKeyColumnsAreDefinedInTheSameTable(): void
    {
        $code = implode("\n", array_filter(self::lines(), static fn(string $l): bool => !str_contains($l, '--')));
        $count = preg_match_all('/CREATE TABLE[^`]*`(\w+)`\s*\((.*?)\)\s*ENGINE/s', $code, $tables, PREG_SET_ORDER);
        self::assertGreaterThan(0, $count);
        foreach ($tables as [, $name, $body]) {
            $defined = [];
            $keyed = [];
            foreach (explode("\n", $body) as $line) {
                $line = trim($line);
                if (preg_match('/^`(\w+)`\s/', $line, $m) === 1) {
                    $defined[] = $m[1];
                } elseif (preg_match('/^(?:PRIMARY KEY|(?:UNIQUE )?KEY\b[^(]*)\s*\((.*)\)/', $line, $m) === 1) {
                    preg_match_all('/`(\w+)`/', $m[1], $cols);
                    array_push($keyed, ...$cols[1]);
                }
            }
            self::assertNotSame([], $defined, "$name: 列が 1 つもない");
            self::assertSame([], array_values(array_diff($keyed, $defined)), "$name: キーの列が定義されていない");
        }
    }
}
