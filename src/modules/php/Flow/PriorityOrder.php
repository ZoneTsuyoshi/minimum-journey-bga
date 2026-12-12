<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 優先度の同じ効果を解決する順（018 §5-1、016 R2）の純粋な部分。BGA にも DB にも依存しない。
 * お守りの持ち主を先頭に、席順（時計回り）で並べる。探査手番の第 3 条件（001 §6-2）も同じ向きなので、距離の計算を共用する。
 */
final class PriorityOrder
{
    private function __construct()
    {
    }

    /**
     * 同じ優先度を解決する順（R2。お守りの持ち主から時計回り）。持ち主がいなければ席順のまま。
     *
     * @param list<int> $seatOrder 席順（時計回り）のプレイヤー ID
     * @return list<int>
     */
    public static function players(array $seatOrder, ?int $amuletHolder): array
    {
        $result = [];
        foreach ($seatOrder as $index => $playerId) {
            $result[] = [self::distance($seatOrder, $amuletHolder, $index), $index, $playerId];
        }
        usort($result, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        return array_map(static fn(array $row): int => $row[2], $result);
    }

    /**
     * 探査手番の第 3 条件（お守りの持ち主から時計回りに近い順）。プレイヤー ID => 距離（持ち主 0、次の席 1、...）。
     * 持ち主がいなければ席順の添字。向きは players() と同じ。
     *
     * @param list<int> $seatOrder 席順（時計回り）のプレイヤー ID
     * @return array<int, int>
     */
    public static function explore(array $seatOrder, ?int $amuletHolder): array
    {
        $result = [];
        foreach ($seatOrder as $index => $playerId) {
            $result[$playerId] = self::distance($seatOrder, $amuletHolder, $index);
        }
        return $result;
    }

    /**
     * お守りの持ち主からの時計回りの距離（持ち主 0、次の席 1、...）。持ち主がいなければ席順の添字。
     *
     * @param list<int> $seatOrder 席順（時計回り）のプレイヤー ID
     * @param int $index 席順の添字
     */
    public static function distance(array $seatOrder, ?int $amuletHolder, int $index): int
    {
        $holderIndex = $amuletHolder === null ? false : array_search($amuletHolder, $seatOrder, true);
        if ($holderIndex === false) {
            return $index;
        }
        $count = count($seatOrder);
        return ($index - $holderIndex + $count) % $count;
    }
}
