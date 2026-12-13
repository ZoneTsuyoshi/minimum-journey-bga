<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

/**
 * テスト用の BGA 代用品のゲームオプション（$this->bga->tableOptions）。
 */
final class FakeOptions
{
    /** @var list<int> get() で読まれた番号（読まれてはいけない番号の検査用。Environment::reset で空にする） */
    public static array $requested = [];

    public function get(int $id): ?int
    {
        self::$requested[] = $id;
        return Environment::$options[$id] ?? null;
    }
}
