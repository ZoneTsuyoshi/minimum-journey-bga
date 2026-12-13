<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査手番の決定（001 §6-2）の純粋な部分。
 * 準備枚数（表向き＋横向き。裏向きとお守りは数えない）が少ない順 → 探査出力が小さい順 → お守り所持者から時計回りで近い順
 * （第 3 条件の距離は PriorityOrder と共用。018 §5-1）。
 * 探査開始時の効果（A124。021 §6-4）で「準備枚数が同じ人の中で最初」になる人は、同じ準備枚数の中だけで先に並べる
 * （準備枚数が違う人との順は変えない。Q836・Q870）。複数いれば、その人たちの間は通常の決め方（第 2・第 3 条件）。
 */
final class ExploreOrder
{
    private function __construct()
    {
    }

    /**
     * @param list<int> $seatOrder 席順（時計回り）のプレイヤー ID
     * @param array<int, int> $prepCounts プレイヤー ID => 準備枚数
     * @param array<int, int> $outputs プレイヤー ID => 探査出力（お守り加算・半減後）
     * @param int|null $charmHolder お守りの所持者
     * @param list<int> $firsts 準備枚数が同じ人の中で最初にする人（A124 が働いた人。ExploreStartOutcome::$firsts）
     * @return list<int> 探査手番の順（先頭が最初）
     */
    public static function decide(array $seatOrder, array $prepCounts, array $outputs, ?int $charmHolder, array $firsts = []): array
    {
        $rows = [];
        foreach ($seatOrder as $index => $playerId) {
            $rows[] = [
                $prepCounts[$playerId] ?? 0,
                in_array($playerId, $firsts, true) ? 0 : 1,
                $outputs[$playerId] ?? 0,
                PriorityOrder::distance($seatOrder, $charmHolder, $index),
                $playerId,
            ];
        }
        usort($rows, static fn(array $a, array $b): int => [$a[0], $a[1], $a[2], $a[3]] <=> [$b[0], $b[1], $b[2], $b[3]]);
        return array_map(static fn(array $row): int => $row[4], $rows);
    }
}
