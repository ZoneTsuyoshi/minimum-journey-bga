<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

use Bga\Games\MinimumJourney\Setup\GameSetup;
use MinimumJourneyTests\Support\PdoDatabase;

/**
 * テスト用の BGA 代用品が共有する「いまのテーブル」。Table の DB 用の静的メソッドが使う。
 * 1 回のプレイ（1 ゲーム）ごとに reset() で作り直す。
 */
final class Environment
{
    public static ?PdoDatabase $db = null;

    /** @var array<int, int|null> ゲームオプション番号 => 値 */
    public static array $options = [];

    /** 「いまリクエストしているプレイヤー」の ID（getCurrentPlayerId） */
    public static int $currentPlayerId = 0;

    /** @var list<int> 席順（setupNewGame に渡すプレイヤー ID。reloadPlayersBasicInfos が player_no にする） */
    public static array $seatOrder = [];

    /** @var list<string> 実行した SQL（SELECT を含む。人 3〜4 人で playerextra に触れていないかの確認用） */
    public static array $sqlLog = [];

    /** @var list<int> giveExtraTime を呼ばれたプレイヤー */
    public static array $extraTime = [];

    /** @var (\Closure(string): void)|null DbQuery（書き込み）の直前に呼ぶ観測用の口（解決待ちの表が消える直前の中身を見るため） */
    public static ?\Closure $beforeWrite = null;

    private function __construct()
    {
    }

    /**
     * @param array<int, int|null> $options
     * @param list<int> $seatOrder
     */
    public static function reset(PdoDatabase $db, array $options, array $seatOrder): void
    {
        self::$db = $db;
        // テストでは ABYSS のオプション（103〜106）を読む（GameSetup::$abyssOptionsDefined。既定も true だが、他のテストが false にして戻し忘れても影響しないよう毎回 true にする）
        GameSetup::$abyssOptionsDefined = true;
        FakeOptions::$requested = [];
        self::$options = $options;
        self::$seatOrder = $seatOrder;
        self::$currentPlayerId = 0;
        self::$sqlLog = [];
        self::$extraTime = [];
        self::$beforeWrite = null;
    }

    public static function db(): PdoDatabase
    {
        return self::$db ?? throw new \LogicException('the test environment is not set up');
    }
}
