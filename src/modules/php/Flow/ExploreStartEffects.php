<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\EffectKind;

/**
 * 探査開始時の効果（018 §2-3 S-3、021 §6-4）の純粋な部分。BGA にも DB にも依存しない。
 * 状態 40 で、探査出力の確定の後・探査手番の決定の前に呼ぶ。5A の STANDARD には探査開始時の効果がなく、結果は常に空。
 *
 * 解決の順: 優先度の大きい順、同じ優先度は R2 の順（お守りの持ち主から時計回り。016 R2）。
 *  - SUPPRESS_OTHERS（A135。優先度 5）: 他の人の探査開始時・探査中を止める。先に解決した止める効果が、後の止める効果を止める
 *    （R5・Q141 の考え方）。手番の前後によらず探査フェイズ全体で止める（Q074）。
 *  - TURN_ORDER_AMONG_EQUAL（A124。優先度 3）: 準備枚数が同じ人の中で最初にする。止められた人の効果は働かない（Q351）。
 * 探査中の抑止（A152 の整備中(探査中)。優先度 5）は、探査開始時の処理の最後に前処理で確定する（021 §6-4【提案】。No.3 の (b)）。
 * A135 に止められた人の A152 は働かない（E-14）。先に解決した A152 が後の A152 を止める（先の人は止まらない）。
 * A152 は探査開始時を止めない（Q351）ので、A152 に止められた人の A124 は働く。
 */
final class ExploreStartEffects
{
    private function __construct()
    {
    }

    /**
     * @param list<int> $seatOrder 席順（時計回り）のプレイヤー ID
     * @param int|null $orderHolder お守りの持ち主（解決の順の基準。R2）
     * @param array<int, list<EffectSource>> $startSources プレイヤー ID => 探査開始時の効果の源（EffectSources::forPlayer の結果）
     * @param array<int, EffectSource> $exploringStoppers プレイヤー ID => 探査中を止める効果の源（A152 の整備中(探査中)）
     */
    public static function resolve(array $seatOrder, ?int $orderHolder, array $startSources, array $exploringStoppers = []): ExploreStartOutcome
    {
        $rank = array_flip(PriorityOrder::players($seatOrder, $orderHolder));

        $queue = [];
        foreach ($startSources as $playerId => $sources) {
            foreach ($sources as $index => $source) {
                $queue[] = [$source->effect->priority, $rank[$playerId] ?? PHP_INT_MAX, $index, $playerId, $source];
            }
        }
        usort($queue, static fn(array $a, array $b): int => [$b[0], $a[1], $a[2]] <=> [$a[0], $b[1], $b[2]]);

        $suppressed = [];
        $firsts = [];
        $events = [];
        foreach ($queue as [, , , $playerId, $source]) {
            if (isset($suppressed[$playerId])) {
                continue; // 止められた人の探査開始時の効果は働かない
            }
            if ($source->effect->kind === EffectKind::SuppressOthers) {
                $targets = self::stopOthers($seatOrder, $playerId, $suppressed);
                if ($targets !== []) {
                    $events[] = ['kind' => ExploreStartOutcome::KIND_SUPPRESS, 'player' => $playerId, 'source' => $source, 'targets' => $targets];
                }
            } elseif ($source->effect->kind === EffectKind::TurnOrderAmongEqual) {
                $firsts[] = $playerId;
                $events[] = ['kind' => ExploreStartOutcome::KIND_TURN_ORDER, 'player' => $playerId, 'source' => $source, 'targets' => []];
            }
        }

        // 探査中の抑止（A152）。止められていない人だけが止められる。R2 の順で、先の人が後の人を止める
        foreach (PriorityOrder::players($seatOrder, $orderHolder) as $playerId) {
            if (!isset($exploringStoppers[$playerId]) || isset($suppressed[$playerId])) {
                continue;
            }
            $targets = self::stopOthers($seatOrder, $playerId, $suppressed);
            if ($targets !== []) {
                $events[] = ['kind' => ExploreStartOutcome::KIND_SUPPRESS, 'player' => $playerId, 'source' => $exploringStoppers[$playerId], 'targets' => $targets];
            }
        }

        return new ExploreStartOutcome($suppressed, $firsts, $events);
    }

    /**
     * $playerId 以外で、まだ止められていない人を止める。
     *
     * @param list<int> $seatOrder
     * @param array<int, int> $suppressed
     * @return list<int> 新しく止めた人（席順）
     */
    private static function stopOthers(array $seatOrder, int $playerId, array &$suppressed): array
    {
        $targets = [];
        foreach ($seatOrder as $other) {
            if ($other !== $playerId && !isset($suppressed[$other])) {
                $suppressed[$other] = $playerId;
                $targets[] = $other;
            }
        }
        return $targets;
    }
}
