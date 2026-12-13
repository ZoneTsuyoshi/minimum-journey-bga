<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\ExploringStage;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * プレイヤーの効果の源の統一した読み口（021 §6-0）。いまは準備場の横向きでないカード（と付加カード）とお守りだけを返す。
 * ABYSS（5C）の整備場は I-42 がここに足すので、源を読む所はこのクラスを通す（4 か所に同じ分岐を足さない）。
 *
 * 出所の順は Q086: 準備場のカード（準備場の並び順。付加カードは宿主の直後）→（整備場）→ お守り。
 */
final class EffectSources
{
    public function __construct(private readonly CardRepository $cards)
    {
    }

    /**
     * 探査中などの効果が有効なカード: 準備場の表向き（横向きでない）のカードと、その付加カード（宿主の直後）。
     *
     * @return list<array{card: Card, host: Card}>
     */
    public function activePrepCards(int $playerId): array
    {
        $result = [];
        foreach ($this->cards->list(Zone::Prep, $playerId) as $host) {
            if ($host->sideways) {
                continue;
            }
            $result[] = ['card' => $host, 'host' => $host];
            foreach ($this->cards->attachedTo($host) as $attached) {
                $result[] = ['card' => $attached, 'host' => $host];
            }
        }
        return $result;
    }

    /**
     * そのプレイヤーが持っているお守りのカード（持っていなければ null）。
     */
    public function heldAmulet(int $playerId): ?Card
    {
        return $this->cards->heldAmulet($playerId);
    }

    /**
     * そのプレイヤーの、指定の発動条件（と段階）の効果を、出所の種類つきで返す。
     *
     * @return list<EffectSource>
     */
    public function forPlayer(int $playerId, Trigger $trigger, ?ExploringStage $stage = null): array
    {
        $result = [];
        foreach ($this->activePrepCards($playerId) as $entry) {
            foreach (self::effectsOf($entry['card'], $trigger, $stage) as $index => $effect) {
                $result[] = new EffectSource(EffectSource::PREP, $entry['card'], $entry['host'], $effect, $index);
            }
        }
        $charm = $this->heldAmulet($playerId);
        if ($charm !== null) {
            foreach (self::effectsOf($charm, $trigger, $stage) as $index => $effect) {
                $result[] = new EffectSource(EffectSource::CHARM, $charm, $charm, $effect, $index);
            }
        }
        return $result;
    }

    /**
     * @return list<\Bga\Games\MinimumJourney\Material\EffectDefinition>
     */
    private static function effectsOf(Card $card, Trigger $trigger, ?ExploringStage $stage): array
    {
        return CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor($trigger, $stage) ?? [];
    }
}
