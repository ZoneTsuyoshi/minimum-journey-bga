<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 帰還フェイズ①のお守りの新所有者（001 §7-1）の純粋な判定。
 * 探査出力が最小のプレイヤー。同点は探査手番が遅い方。
 */
final class CharmTransfer
{
    private function __construct()
    {
    }

    /**
     * @param array<int, int> $outputs プレイヤー ID => 探査手番決定に使った最終の探査出力（Q-20）
     * @param list<int> $exploreOrder 探査手番の順（先頭が最初）。探査出力を持つ全員を含む
     * @return int|null 新しい所有者。プレイヤーがいなければ null
     */
    public static function newHolder(array $outputs, array $exploreOrder): ?int
    {
        return self::newHolders($outputs, $exploreOrder, 1)[0] ?? null;
    }

    /**
     * 探査出力が小さい順に、$count 人の新しい所有者（021 §8-3）。先頭が最小の人（（強）のお守りを受け取る）、
     * 次が 2 番目に小さい人（（弱）を受け取る）。同点は探査手番が遅い方が先。同じ人は 2 度現れない。
     *
     * @param array<int, int> $outputs プレイヤー ID => 探査手番決定に使った最終の探査出力（Q-20）
     * @param list<int> $exploreOrder 探査手番の順（先頭が最初）。探査出力を持つ全員を含む
     * @param int $count 受け取る人数（お守りの枚数）
     * @return list<int> 順位順のプレイヤー ID（人数が足りなければ短くなる）
     */
    public static function newHolders(array $outputs, array $exploreOrder, int $count): array
    {
        $ranked = [];
        foreach ($exploreOrder as $index => $playerId) {
            $ranked[] = ['player' => $playerId, 'output' => $outputs[$playerId] ?? 0, 'index' => $index];
        }
        // 出力が小さい方、同点なら手番が遅い方（添字が大きい方）が先
        usort($ranked, static fn(array $a, array $b): int => [$a['output'], $b['index']] <=> [$b['output'], $a['index']]);

        return array_slice(array_map(static fn(array $r): int => $r['player'], $ranked), 0, max(0, $count));
    }
}
