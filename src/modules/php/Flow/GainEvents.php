<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\ExploringStage;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 獲得の出来事の列の要素を作る（021 §6-5・§6-5c）。獲得したカード自身の獲得時の効果（`gain` の出来事）のほかに、
 * 獲得に**反応する**効果の続き（`effect` の要素）を、その出来事の直後に並べる:
 *   (2) 探査中の反応（`ExploringStage::Reaction`。A107。獲得した人の探査手番の間、準備場の横向きでないカード）
 *   (3) 整備中(獲得時)（A145。獲得した人の整備場のカード。縦・横とも）
 * 獲得時の効果が起こした入れ子の出来事（除外・整備・獲得）は、列の先頭に積まれるので、反応の前に全部解決する（Q472: 獲得時はすぐ解決する）。
 * 獲得したカード自身の獲得時の効果・A107・A145 のうち働くものが 2 つ以上あるとき（人だけ）は、本人が順を選ぶ（要求の種類 `order`）1 つの要素にする（§6-5d・§6-5f）。
 *
 * 反応の続きは、列に積む時点の持ち物から作る。実際に動かすとき（DisposeEffects::begin）に、効果のカードがまだ働ける場所にあるか・止められていないかを確かめ直す
 * （獲得時の効果が、A107 を除外するなど）。ABYSS を入れていないゲームでは、獲得の出来事の 1 要素だけを返す（5A と同じ。ctx も空）。
 *
 * @phpstan-import-type EffectEntry from GlobalValues
 */
final class GainEvents
{
    /** 反応する効果が 2 つあるとき、順を選ばせる要素の ctx の stage */
    public const STAGE_ORDER = 'followOrder';

    private readonly EffectSources $sources;

    public function __construct(
        private readonly CardRepository $cards,
        private readonly ?GlobalValues $globals = null,
    ) {
        $this->sources = new EffectSources($cards);
    }

    /**
     * 獲得の出来事と、反応する効果の続きの要素（この順に、列の先頭に積む）。
     *
     * @param int|null $cost 獲得したときの（増減を反映した）コスト（A145 が比べる。Q481。ABYSS のときだけ列の要素に残す）
     * @return list<EffectEntry>
     */
    public function entries(int $playerId, Card $card, string $origin = '', ?int $cost = null): array
    {
        $event = EffectQueue::event(EffectQueue::GAIN, $playerId, $card, $origin);
        if ($this->globals === null || !$this->globals->isAbyss()) {
            return [$event];
        }
        if ($cost !== null) {
            $event['ctx'] = ['cost' => $cost];
        }
        $gainedCost = $cost ?? CardDefinitions::get(sprintf('%03d', $card->cardNo))?->cost;
        $follow = $this->followSources($playerId, $card, $gainedCost !== null);
        $info = ['gained_id' => $card->id] + ($gainedCost === null ? [] : ['gained_cost' => $gainedCost]);
        // 働く自分の効果（獲得したカード自身の獲得時・A107・A145）が 2 つ以上あるとき、人は解決する順を選ぶ（021 §6-5d・§6-5f。Q084）。
        // 獲得時・A107・A145 はすべて優先度 2。優先度の違う獲得時が入る拡張では「優先度の大きい順 → 同じ優先度は本人が選ぶ」にする（Q327。No.59）
        $gainCounts = $follow !== [] && self::gainEffectCounts($card);
        if ($follow !== [] && count($follow) + ($gainCounts ? 1 : 0) >= 2 && !AiSeat::isAi($playerId)) {
            $items = [];
            if ($gainCounts) {
                $items[] = ['card_id' => $card->id, 'trigger' => Trigger::Gain->value, 'index' => 0, 'gain' => true];
            }
            foreach ($follow as $f) {
                $items[] = ['card_id' => $f['card']->id, 'trigger' => $f['trigger']->value, 'index' => $f['index']];
            }
            // 順を選ぶ要求は、反応する効果（動かせる効果。獲得したカード自身の獲得時は STANDARD のものもあるので運び手にできない）の先頭が運ぶ
            $carrier = $follow[0];
            // 数えない獲得時の効果（なし・記録するだけ）は、順を選ばず先に解決する（獲得の出来事を先頭に置く）
            return [...($gainCounts ? [] : [$event]), EffectQueue::effect($playerId, $carrier['card'], $carrier['trigger'], $carrier['index'], $info + [
                'stage' => self::STAGE_ORDER,
                'follow' => $items,
                'gain_origin' => $origin,
            ] + ($cost === null ? [] : ['gain_cost' => $cost]))];
        }
        $entries = [$event];
        foreach ($follow as $f) {
            $entries[] = EffectQueue::effect($playerId, $f['card'], $f['trigger'], $f['index'], $info);
        }
        return $entries;
    }

    /**
     * 順を選んだあとの、獲得の出来事と反応する効果の要素（列の先頭に積む）。
     *
     * @param array<string, mixed> $ctx 順を選ばせる要素の ctx（follow・gained_id・gained_cost・gain_origin・gain_cost）
     * @param list<int> $order 項目のカードの ID を、解決する順に（獲得したカード自身の ID は、その獲得時の効果）
     * @return list<EffectEntry>
     */
    public static function orderedEntries(int $playerId, array $ctx, array $order, CardRepository $cards): array
    {
        $info = array_intersect_key($ctx, ['gained_id' => 1, 'gained_cost' => 1]);
        $byCard = [];
        foreach ((array) ($ctx['follow'] ?? []) as $f) {
            $f = (array) $f;
            $byCard[(int) $f['card_id']] = $f;
        }
        $entries = [];
        foreach ($order as $cardId) {
            $f = $byCard[$cardId] ?? null;
            if ($f === null) {
                continue;
            }
            if (!empty($f['gain'])) {
                $event = EffectQueue::event(EffectQueue::GAIN, $playerId, $cards->get($cardId), (string) ($ctx['gain_origin'] ?? ''));
                if (isset($ctx['gain_cost'])) {
                    $event['ctx'] = ['cost' => (int) $ctx['gain_cost']];
                }
                $entries[] = $event;
                continue;
            }
            $entries[] = EffectQueue::effect($playerId, $cards->get($cardId), Trigger::from((string) $f['trigger']), (int) $f['index'], $info);
        }
        return $entries;
    }

    /**
     * 獲得したカード自身の獲得時の効果が、順を数えるものか。獲得時の効果がないカード、「記録するだけ」の効果（143 の MARK_TOP_AFTER_SHUFFLE。
     * 順で結果が変わらない。Q450）だけのカードは数えない（暫定案 No.55）。
     */
    private static function gainEffectCounts(Card $card): bool
    {
        foreach (CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor(Trigger::Gain) ?? [] as $effect) {
            if ($effect->kind !== EffectKind::MarkTopAfterShuffle) {
                return true;
            }
        }
        return false;
    }

    /**
     * 反応する効果（A107 → A145 の順。021 §6-5 の (2)(3)）。
     *
     * @return list<array{card: Card, trigger: Trigger, index: int}>
     */
    private function followSources(int $playerId, Card $card, bool $hasCost): array
    {
        if ($card->zone === Zone::Amulet) {
            return []; // お守りにコストはなく、整備もできない（Q354）
        }
        $result = [];
        if ($this->reactionIsLive($playerId)) {
            foreach ($this->sources->forPlayer($playerId, Trigger::Exploring, ExploringStage::Reaction) as $source) {
                if ($source->kind === EffectSource::PREP && $source->effect->kind === EffectKind::CardDispose) {
                    $result[] = ['card' => $source->card, 'trigger' => Trigger::Exploring, 'index' => self::indexOf($source->card, Trigger::Exploring, $source->effect)];
                }
            }
        }
        if ($hasCost) {
            foreach ($this->sources->forPlayer($playerId, Trigger::Gain, null, true) as $source) {
                // 「1 ラウンドに 1 回」を使い切ったカードは、もう反応しない（Q353。A145 で獲得したカードの出来事に、順を選ぶ要求を出さない）
                $used = $this->globals !== null && in_array($source->card->id, $this->globals->gainOnceUsed(), true);
                if ($source->kind === EffectSource::DOCK && $source->effect->kind === EffectKind::AdditionalGainOnGain && !$used) {
                    $result[] = ['card' => $source->card, 'trigger' => Trigger::Docked, 'index' => self::indexOf($source->card, Trigger::Docked, $source->effect)];
                }
            }
        }
        return $result;
    }

    /**
     * 探査中の反応が働く場面か: 探査フェイズで、獲得した人の探査手番の間（探査中を止められていない）。
     */
    private function reactionIsLive(int $playerId): bool
    {
        $globals = $this->globals;
        if ($globals === null || $globals->phase() !== GlobalValues::PHASE_EXPLORE) {
            return false;
        }
        $state = $globals->exploreState();
        return $state !== null && $state['player_id'] === $playerId && !isset($globals->exploreSuppressed()[$playerId]);
    }

    /**
     * その発動条件の効果（段階で絞らない）の中での位置。列の要素の ctx の index は、絞らない並びの位置（EffectRunner::locate が読む）。
     */
    private static function indexOf(Card $card, Trigger $trigger, EffectDefinition $effect): int
    {
        $index = array_search($effect, CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor($trigger) ?? [], true);
        return is_int($index) ? $index : 0;
    }
}
