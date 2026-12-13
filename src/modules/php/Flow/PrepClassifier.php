<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PrepChoice;

/**
 * 準備フェイズの純粋な判定（BGA にも DB にも依存しない。仕様書 006 §4、001 §5）。
 *
 * @phpstan-import-type NextChoiceRecords from \Bga\Games\MinimumJourney\Data\GlobalValues
 */
final class PrepClassifier
{
    private function __construct()
    {
    }

    /**
     * 状態 20 の分類（006 §4.6、018 §8-1）。
     * - 優先度 6 の記録（forceDraw。ビッグバンの種）があれば、準備終了していた人は山札があればその回だけドロー確定
     *   （準備終了のまま。山札 0 枚なら何もしない）。準備終了していなかった人は、山札があればドロー確定、なければストップ確定。
     *   128・132・150 の記録は無視する（優先度 6 が先。Q338）。
     * - forceDraw がなければ、準備終了していない人が選択者。128 → ドロー確定、132 → ストップ確定、山札 0 枚 → ストップ確定、
     *   150（山札あり）→ 後選び、それ以外は要選択。山札 0 枚の人は 128 でもドローできずストップ。
     * - 後選びの人（150 の記録の人と、整備場に A150 を持つ人。複数いれば同時に最後に選ぶ。Q350）は 21 では選ばず、開示の前に後選び（23）で選ぶ。
     * - AI の席（AiSeat::ID。020 §3-2）は人の選択者（need・late）に入れない。強制・準備終了・山札 0 枚のどれでもなければ、
     *   開示（24）でダイスを振って自分で選ぶ（aiRoll）。強制が先（未確定 No.4）。150 は AI には効かない（AI の選択はもともと人の後）。
     * - forceDraw がなく、準備終了している人に 128 の記録があれば、山札があればその回だけドロー確定（Q048。準備終了のまま）。
     *   132 は意味がなく、150 は適用しないので、どちらも無視する。
     *
     * @param list<int> $seatOrder 席順のプレイヤー ID
     * @param array<int, bool> $finished プレイヤー ID => 準備終了
     * @param array<int, int> $deckCounts プレイヤー ID => 山札の枚数
     * @param NextChoiceRecords $records
     * @param list<int> $lateAlways 整備場に A150（整備中(準備中)。準備選択は他の人の後に選ぶ）を持つ人。150 の記録と同じ後選び（Q350。021 §6-1）
     */
    public static function plan(array $seatOrder, array $finished, array $deckCounts, array $records, array $lateAlways = []): PrepPlan
    {
        $fixed = [];
        $reasons = [];
        $need = [];
        $lates = [];
        $aiRoll = false;

        foreach ($seatOrder as $playerId) {
            $isFinished = $finished[$playerId] ?? false;
            $hasDeck = ($deckCounts[$playerId] ?? 0) > 0;

            if ($records['forceDraw']) {
                if ($hasDeck) {
                    $fixed[$playerId] = PrepChoice::Draw;
                    $reasons[$playerId] = PrepPlan::REASON_BIG_BANG;
                } elseif (!$isFinished) {
                    $fixed[$playerId] = PrepChoice::Stop;
                    $reasons[$playerId] = PrepPlan::REASON_EMPTY_DECK;
                }
                continue;
            }

            if ($isFinished) {
                if ($hasDeck && self::restrictionOf($records, $playerId) === GlobalValues::RESTRICT_DRAW_ONLY) {
                    $fixed[$playerId] = PrepChoice::Draw;
                    $reasons[$playerId] = PrepPlan::REASON_MEMORY_ALBUM;
                }
                continue;
            }
            if (!$hasDeck) {
                $fixed[$playerId] = PrepChoice::Stop;
                $reasons[$playerId] = PrepPlan::REASON_EMPTY_DECK;
            } elseif (self::restrictionOf($records, $playerId) === GlobalValues::RESTRICT_DRAW_ONLY) {
                $fixed[$playerId] = PrepChoice::Draw;
                $reasons[$playerId] = PrepPlan::REASON_MEMORY_ALBUM;
            } elseif (self::restrictionOf($records, $playerId) === GlobalValues::RESTRICT_STOP_ONLY) {
                $fixed[$playerId] = PrepChoice::Stop;
                $reasons[$playerId] = PrepPlan::REASON_SAFETY_DEVICE;
            } elseif (AiSeat::isAi($playerId)) {
                $aiRoll = true;
            } elseif ($records['late'] === $playerId || in_array($playerId, $lateAlways, true)) {
                $lates[] = $playerId;
            } else {
                $need[] = $playerId;
            }
        }

        return new PrepPlan($fixed, $reasons, $need, $lates[0] ?? null, $aiRoll, $lates);
    }

    /**
     * 同じ人に 128（ドローだけ）・132（ストップだけ）の記録が複数あるときの勝ち方（018 §8-1）。
     * 優先度が大きい方（先に解決した方）が勝ち、同じ優先度は後の記録（seq が大きい方）が勝つ（Q338）。
     *
     * @param NextChoiceRecords $records
     * @return string|null GlobalValues::RESTRICT_*。記録がなければ null
     */
    private static function restrictionOf(array $records, int $playerId): ?string
    {
        $winner = null;
        foreach ($records['restrictions'] as $restriction) {
            if ($restriction['player'] !== $playerId) {
                continue;
            }
            if ($winner === null || [$restriction['priority'], $restriction['seq']] >= [$winner['priority'], $winner['seq']]) {
                $winner = $restriction;
            }
        }
        return $winner['mode'] ?? null;
    }

    /**
     * 開示後の計画（006 §4.7）。山札 0 枚でドローできない人はストップ扱い（実際に引けた人数で数える。D12）。
     * ストップした人が裏向きで引くのは、ドローが 1 人以上の回だけ（全員ストップの回は誰も引かない）。
     *
     * @param list<int> $seatOrder 席順のプレイヤー ID
     * @param array<int, PrepChoice|null> $choices プレイヤー ID => 選択（選択者だけ）
     * @param array<int, int> $deckCounts プレイヤー ID => 山札の枚数
     */
    public static function reveal(array $seatOrder, array $choices, array $deckCounts): RevealPlan
    {
        $drawers = [];
        $stoppers = [];
        foreach ($seatOrder as $playerId) {
            $choice = $choices[$playerId] ?? null;
            if ($choice === null) {
                continue;
            }
            if ($choice === PrepChoice::Draw && ($deckCounts[$playerId] ?? 0) > 0) {
                $drawers[] = $playerId;
            } else {
                $stoppers[] = $playerId;
            }
        }

        $effective = [];
        foreach ($drawers as $playerId) {
            $effective[$playerId] = PrepChoice::Draw;
        }
        foreach ($stoppers as $playerId) {
            $effective[$playerId] = PrepChoice::Stop;
        }

        return new RevealPlan($drawers, $stoppers, $drawers !== [], RoundFlow::revealTransition($effective));
    }
}
