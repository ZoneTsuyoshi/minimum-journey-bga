<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 「左隣」「右隣」の決め方（仕様書 020 §3-6。Q775）。純粋な関数。
 * 人の効果の隣は AI を飛ばした、もう 1 人の人。AI の効果の隣は席順どおり（AI の左隣は人 1、右隣は人 2）。
 * 席順に AI がいない 3〜4 人のテーブルでは、席順で次（左）・前（右）の席そのもの。
 * 左隣は席順で次の席（最後の席の次は最初）、右隣は前の席（016 §2-3・No.16）。
 */
final class Neighbors
{
    /**
     * @param list<int> $seatOrder AI を含む席順
     * @param int $aiId AI のプレイヤー ID
     * @return int|null 席が 2 つ未満、または席順にいないときは null
     */
    public static function left(array $seatOrder, int $aiId, int $playerId): ?int
    {
        return self::step($seatOrder, $aiId, $playerId, 1);
    }

    /**
     * @param list<int> $seatOrder AI を含む席順
     * @return int|null
     */
    public static function right(array $seatOrder, int $aiId, int $playerId): ?int
    {
        return self::step($seatOrder, $aiId, $playerId, -1);
    }

    /**
     * 両隣（左隣と右隣。2 人用の人は同じ 1 人を 2 回数える。Q775〜Q779。STANDARD に両隣を見るカードはない）。
     *
     * @param list<int> $seatOrder
     * @return list<int>
     */
    public static function both(array $seatOrder, int $aiId, int $playerId): array
    {
        $left = self::left($seatOrder, $aiId, $playerId);
        $right = self::right($seatOrder, $aiId, $playerId);
        return $left === null || $right === null ? [] : [$left, $right];
    }

    /**
     * @param list<int> $seatOrder
     */
    private static function step(array $seatOrder, int $aiId, int $playerId, int $direction): ?int
    {
        // 人は AI を飛ばす（自分は残す）。AI は全員の席順で数える
        $seats = $playerId === $aiId
            ? array_values($seatOrder)
            : array_values(array_filter($seatOrder, static fn(int $id): bool => $id !== $aiId));
        $index = array_search($playerId, $seats, true);
        $count = count($seats);
        if ($index === false || $count < 2) {
            return null;
        }
        return $seats[($index + $direction + $count) % $count];
    }
}
