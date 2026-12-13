<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Ai;

use Bga\Games\MinimumJourney\Flow\ExploreRules;

/**
 * AI の探査の選び方 AI-EXPLORE（仕様書 020 §4-2、裁定 Q635）。BGA に依存しない純粋な関数。
 *
 *  1. 獲得できる Unknown があれば Unknown。
 *  2. 獲得できるカードがある最も高い段（印刷の探査コスト）を決める。
 *  3. その段の探査列に獲得できるカードがあれば、スロット番号が最小（いちばん右）のもの。
 *     なければ、その段の探査山札の上（伏せたまま）。
 *  4. どれもなければパス（null）。
 *
 * 「獲得できるか」は ExplorePhase::targets の結果（実効コスト・探査禁止・ほかの人の予約を反映済み）をそのまま使い、
 * ここでは判定を作り直さない。
 *
 * @phpstan-import-type Targets from ExploreRules
 * @phpstan-type AiExploreChoice array{reason: string, source: string, cardId: int, cost: int}
 */
final class AiExplorePolicy
{
    public const REASON_UNKNOWN = 'unknown';
    public const REASON_ROW = 'row';
    public const REASON_DECK_TOP = 'deckTop';
    /** 選べるものがない（パス）。choose() は null を返すので、通知の reason にだけ使う */
    public const REASON_NONE = 'none';

    private function __construct()
    {
    }

    /**
     * @param Targets $targets ExplorePhase::targets の結果
     * @param int $unknownCost 探査場の Unknown のカードの印字のコスト（通知の cost に使う。156 は 10）
     * @return AiExploreChoice|null 選んだ対象（source は ExplorePhase の SOURCE_*、cost は row・deck は段の印刷コスト・Unknown は 10）。パスなら null
     */
    public static function choose(array $targets, int $unknownCost = ExploreRules::UNKNOWN_COST): ?array
    {
        if ($targets['unknownTarget'] !== null) {
            return [
                'reason' => self::REASON_UNKNOWN,
                'source' => 'unknown',
                'cardId' => $targets['unknownTarget']['cardId'],
                'cost' => $unknownCost,
            ];
        }

        $tiers = [];
        foreach ($targets['rowTargets'] as $target) {
            $tiers[] = $target['cost'];
        }
        foreach ($targets['deckTargets'] as $target) {
            $tiers[] = $target['cost'];
        }
        if ($tiers === []) {
            return null;
        }
        $top = max($tiers);

        $best = null;
        foreach ($targets['rowTargets'] as $target) {
            if ($target['cost'] === $top && ($best === null || $target['slot'] < $best['slot'])) {
                $best = $target;
            }
        }
        if ($best !== null) {
            return ['reason' => self::REASON_ROW, 'source' => 'row', 'cardId' => $best['cardId'], 'cost' => $top];
        }

        return ['reason' => self::REASON_DECK_TOP, 'source' => 'deck', 'cardId' => 0, 'cost' => $top];
    }
}
