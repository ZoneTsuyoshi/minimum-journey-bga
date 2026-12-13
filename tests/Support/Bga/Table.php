<?php

declare(strict_types=1);

namespace Bga\GameFramework;

use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\FakeBga;
use MinimumJourneyTests\Support\Framework\StateMachine;

/**
 * テスト用の BGA 代用品。ゲームの親クラス（Table）。ゲームが実際に使っているメソッドだけを持つ。
 * DB は Environment の PDO につなぐ。本物と同じく、行の値はすべて文字列（NULL を除く）で返す。
 */
abstract class Table
{
    public FakeBga $bga;
    public StateMachine $gamestate;

    public function __construct()
    {
        $this->bga = new FakeBga();
        $this->gamestate = new StateMachine($this);
    }

    abstract protected function setupNewGame($players, $options = []);

    abstract protected function getAllDatas(int $currentPlayerId): array;

    abstract public function getGameProgression();

    abstract public function upgradeTableDb($from_version);

    // ---- フレームワークがゲームを呼ぶ口（本物は内部で呼ぶ。protected なので親から呼び直す） ----

    /**
     * @param array<int, array<string, mixed>> $players
     * @param array<int, int|null> $options
     */
    public function frameworkSetup(array $players, array $options): mixed
    {
        return $this->setupNewGame($players, $options);
    }

    /**
     * @return array<string, mixed>
     */
    public function frameworkGetAllDatas(int $currentPlayerId): array
    {
        return $this->getAllDatas($currentPlayerId);
    }

    // ---- DB ----

    // BGA の本物の名前（camelCase ではない）に合わせる
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public static function DbQuery(string $sql): void
    {
        self::log($sql);
        if (Environment::$beforeWrite !== null) {
            (Environment::$beforeWrite)($sql);
        }
        Environment::db()->execute($sql);
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public static function DbGetLastId(): int
    {
        return Environment::db()->lastInsertId();
    }

    /**
     * @return list<array<string, mixed>>|list<mixed>
     */
    public static function getObjectListFromDB(string $sql, bool $bUniqueValue = false): array
    {
        self::log($sql);
        $rows = array_map(self::stringify(...), Environment::db()->rows($sql));
        if ($bUniqueValue) {
            return array_map(static fn(array $row): mixed => array_values($row)[0], $rows);
        }
        return $rows;
    }

    public static function getUniqueValueFromDB(string $sql): mixed
    {
        self::log($sql);
        $value = Environment::db()->value($sql);
        return $value === null ? null : (string) $value;
    }

    /**
     * 最初の列をキーにした連想配列（値は行全体）。
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function getCollectionFromDb(string $sql): array
    {
        self::log($sql);
        $result = [];
        foreach (Environment::db()->rows($sql) as $row) {
            $row = self::stringify($row);
            $result[array_values($row)[0]] = $row;
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function stringify(array $row): array
    {
        return array_map(static fn(mixed $v): mixed => $v === null ? null : (string) $v, $row);
    }

    private static function log(string $sql): void
    {
        Environment::$sqlLog[] = $sql;
    }

    // ---- プレイヤー・その他 ----

    public function getPlayerNameById(int $playerId): string
    {
        self::log('SELECT player_name FROM player');
        $name = Environment::db()->value('SELECT `player_name` FROM `player` WHERE `player_id` = ' . $playerId);
        if ($name === null) {
            throw new \RuntimeException("Unknown player: $playerId");
        }
        return (string) $name;
    }

    /**
     * 公式: player_id をキーにした配列。各要素に player_name・player_color・player_no を含む（型は保証されない。ここでは本物と同じく文字列で返す）。
     *
     * @return array<int, array<string, string>>
     */
    public function loadPlayersBasicInfos(): array
    {
        self::log('SELECT player_id, player_no, player_name, player_color FROM player');
        $infos = [];
        $rows = Environment::db()->rows('SELECT `player_id`, `player_no`, `player_name`, `player_color` FROM `player` ORDER BY `player_id`');
        foreach ($rows as $row) {
            $infos[(int) $row['player_id']] = array_map(static fn(mixed $v): string => (string) $v, $row);
        }
        return $infos;
    }

    public function getCurrentPlayerId(): int
    {
        return Environment::$currentPlayerId;
    }

    public function giveExtraTime(int $playerId): void
    {
        Environment::$extraTime[] = $playerId;
    }

    public function _(string $text): string
    {
        return $text;
    }

    /**
     * @return array<string, mixed>
     */
    public function getGameinfos(): array
    {
        $path = dirname(__DIR__, 3) . '/src/gameinfos.jsonc';
        $text = (string) file_get_contents($path);
        $text = (string) preg_replace('#/\*.*?\*/#s', '', $text);
        $lines = array_filter(explode("\n", $text), static fn(string $line): bool => !str_starts_with(ltrim($line), '//'));
        return json_decode(implode("\n", $lines), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<int, array<string, mixed>> $players
     * @param list<string> $colors
     */
    public function reattributeColorsBasedOnPreferences(array $players, array $colors): void
    {
    }

    /** 本物は player_no を席順に振る。ここでは Environment の席順で振る */
    public function reloadPlayersBasicInfos(): void
    {
        foreach (Environment::$seatOrder as $no => $playerId) {
            Environment::db()->execute('UPDATE `player` SET `player_no` = ' . ($no + 1) . ' WHERE `player_id` = ' . $playerId);
        }
    }
}
