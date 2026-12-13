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
 * 反応する効果が 2 つあるとき（A107 と A145。人だけ）は、本人が順を選ぶ（R3。要求の種類 `order`）1 つの要素にする。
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
        $entries = [$event];
        if (count($follow) >= 2 && !AiSeat::isAi($playerId)) {
            $first = $follow[0];
            $entries[] = EffectQueue::effect($playerId, $first['card'], $first['trigger'], $first['index'], $info + [
                'stage' => self::STAGE_ORDER,
                'follow' => array_map(static fn(array $f): array => [
                    'card_id' => $f['card']->id,
                    'trigger' => $f['trigger']->value,
                    'index' => $f['index'],
                ], $follow),
            ]);
            return $entries;
        }
        foreach ($follow as $f) {
            $entries[] = EffectQueue::effect($playerId, $f['card'], $f['trigger'], $f['index'], $info);
        }
        return $entries;
    }

    /**
     * 順を選んだあとの、反応する効果の要素（列の先頭に積む）。
     *
     * @param array<string, mixed> $ctx 順を選ばせる要素の ctx（follow・gained_id・gained_cost）
     * @param list<int> $order 反応する効果のカードの ID を、解決する順に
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
            $entries[] = EffectQueue::effect($playerId, $cards->get($cardId), Trigger::from((string) $f['trigger']), (int) $f['index'], $info);
        }
        return $entries;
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
