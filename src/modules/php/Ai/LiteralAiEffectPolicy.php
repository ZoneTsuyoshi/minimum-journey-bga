<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Ai;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Flow\DrawEffects;
use Bga\Games\MinimumJourney\Material\EffectDefinition;

/**
 * AI の効果の動きの、説明書の文面どおりの実装（020 §4-1〜§4-3。未確定 No.1 の暫定案 (a)、No.6・No.7・No.8）。
 *
 * - 任意の効果は使わない（Q636）。
 * - 山札は上から: 105 は見た順のまま、110 は上に置く、152 は 1 枚目を上・2 枚目を下（No.7）。
 * - 準備場は最後に準備したカード（107。AI-RIG。card_order が最大）。
 * - 探査列はいちばん右（スロット番号が最小）。段は、候補のある最も高い段（No.6）。108 は AI-LOCK、136 は AI-FREE（AI-EXPLORE と同じ決め方）。
 * - 枚数を選ぶ強制の効果は 0 枚（155。015 No.18）。
 * - ABYSS（021 §11・5C）: 山札の上を見て選ぶ効果は上に戻す、山札から選ぶ効果は山札の上から数えて最初の候補、整備場は整備した順の先頭。
 */
final class LiteralAiEffectPolicy implements AiEffectPolicy
{
    public function skipsOptional(EffectDefinition $effect): bool
    {
        return $effect->optional;
    }

    public function peekAction(array $plan): array
    {
        $firstId = $plan['seen'][0]->id ?? 0;
        return match ($plan['type']) {
            DrawEffects::TYPE_ARRANGE_TOP => ['actArrangeTop', array_map(static fn(Card $c): int => $c->id, $plan['seen'])],
            DrawEffects::TYPE_TOP_OR_BOTTOM => ['actTopOrBottom', 'top'],
            default => ['actPickOne', $firstId],
        };
    }

    public function lockTarget(array $rowCards): ?int
    {
        $best = null;
        foreach ($rowCards as $card) {
            if ($best === null || [-$card->locationArg, $card->order] < [-$best->locationArg, $best->order]) {
                $best = $card;
            }
        }
        return $best?->id;
    }

    public function rigTarget(array $prepCards): ?int
    {
        $last = null;
        foreach ($prepCards as $card) {
            if ($last === null || $card->order > $last->order) {
                $last = $card;
            }
        }
        return $last?->id;
    }

    public function freeAcquireTarget(array $candidates): ?array
    {
        // Unknown が候補にあれば Unknown（AI-EXPLORE の 1 と同じ。印刷のコストが最も高い段でもある。020 §4-2・021 §11）
        $unknown = $candidates['unknown'] ?? null;
        if ($unknown !== null) {
            return ['type' => 'unknown', 'ref' => $unknown->id];
        }
        $rowTargets = [];
        foreach ($candidates['rows'] as $card) {
            $rowTargets[] = ['cardId' => $card->id, 'slot' => $card->order, 'cost' => $card->locationArg, 'effectiveCost' => 0];
        }
        $deckTargets = [];
        foreach ($candidates['decks'] as $cost) {
            $deckTargets[] = ['cost' => $cost, 'effectiveCost' => 0, 'count' => 1];
        }
        $choice = AiExplorePolicy::choose(['rowTargets' => $rowTargets, 'unknownTarget' => null, 'deckTargets' => $deckTargets]);
        if ($choice === null) {
            return null;
        }
        return $choice['source'] === 'row'
            ? ['type' => 'row', 'ref' => $choice['cardId']]
            : ['type' => 'deck', 'ref' => $choice['cost']];
    }

    public function deckExclusion(array $deckCards): array
    {
        return [];
    }

    public function topAssignment(array $cards, array $dests): array
    {
        $assignment = [];
        foreach ($cards as $card) {
            $assignment[$card->id] = in_array('deckTop', $dests, true) ? 'deckTop' : (string) ($dests[0] ?? 'deckTop');
        }
        return $assignment;
    }

    public function deckPick(array $candidates): ?Card
    {
        return $candidates[0] ?? null;
    }

    public function disposeCount(array $request): int
    {
        return 0;
    }

    public function dockTarget(array $dockCards): ?Card
    {
        $first = null;
        foreach ($dockCards as $card) {
            if ($first === null || $card->order < $first->order) {
                $first = $card;
            }
        }
        return $first;
    }
}
