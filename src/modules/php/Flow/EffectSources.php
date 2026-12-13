<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\ExploringStage;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * プレイヤーの効果の源の統一した読み口（021 §6-0）。準備場の横向きでないカード（と付加カード）・整備場のカード（縦・横）・お守りを返す。
 * 源を読む所はこのクラスを通す（4 か所に同じ分岐を足さない）。
 *
 * 整備場の効果は `$withDock = true` のときだけ返す（既定は false。I-44 が、整備中の効果を読む所で true にする）。
 * 出所の順は Q086: 準備場のカード（準備場の並び順。付加カードは宿主の直後）→ 整備場（整備した順）→ お守り。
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
     * 他の人の整備場に、探査力変動による上昇を止める効果（A151。SUPPRESS_OTHERS の `power-rise`）があるか（Q078・Q347）。
     * 整備場のカードは縦・横とも働く。持ち主自身は止められない。整備場が空なら（STANDARD では）常に false。
     */
    public function risesSuppressedFor(int $playerId): bool
    {
        foreach ($this->cards->list(Zone::Dock) as $card) {
            if ($card->locationArg === $playerId) {
                continue;
            }
            $effects = CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor(Trigger::Docked) ?? [];
            foreach ($effects as $effect) {
                $stopsRises = $effect->kind === EffectKind::SuppressOthers && in_array('power-rise', $effect->targets ?? [], true);
                if ($stopsRises && $effect->dockedInner === Trigger::PowerChange) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * そのプレイヤーが持っているお守りのカード（持っていなければ null）。
     */
    public function heldAmulet(int $playerId): ?Card
    {
        return $this->cards->heldAmulet($playerId);
    }

    /**
     * 整備場のカード（縦・横とも。整備した順 = 左から）。
     *
     * @return list<Card>
     */
    public function dockCards(int $playerId): array
    {
        return $this->cards->list(Zone::Dock, $playerId);
    }

    /**
     * そのプレイヤーの、指定の発動条件（と段階）の効果を、出所の種類つきで返す。
     *
     * `$withDock` が true なら、整備場のカードの `Trigger::Docked` で中の発動条件（`dockedInner`）が `$trigger` に合う効果も返す
     * （準備場の後・お守りの前）。段階（`$stage`）は、整備中の効果が段階を持たないとき `Ongoing`（常時）として扱う【暫定。I-44b で確定】。
     * 準備場の横向き（準備失敗）のカードと違い、整備場のカードは縦・横とも働く（016 No.12）。
     *
     * @return list<EffectSource>
     */
    public function forPlayer(int $playerId, Trigger $trigger, ?ExploringStage $stage = null, bool $withDock = false): array
    {
        $result = [];
        foreach ($this->activePrepCards($playerId) as $entry) {
            foreach (self::effectsOf($entry['card'], $trigger, $stage) as $index => $effect) {
                $result[] = new EffectSource(EffectSource::PREP, $entry['card'], $entry['host'], $effect, $index);
            }
        }
        if ($withDock) {
            foreach ($this->dockCards($playerId) as $card) {
                foreach (self::dockedEffectsOf($card, $trigger, $stage) as $index => $effect) {
                    $result[] = new EffectSource(EffectSource::DOCK, $card, $card, $effect, $index);
                }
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
     * 整備場に、中の発動条件が $inner で種類が $kind の整備中の効果を持つカード（縦・横とも働く。整備した順の先頭）。なければ null（A136・A150 など。021 §6-1）。
     * 整備場が空なら（STANDARD では）常に null。
     */
    public function dockedCardOfKind(int $playerId, Trigger $inner, EffectKind $kind): ?Card
    {
        foreach ($this->dockCards($playerId) as $card) {
            foreach (self::dockedEffectsOf($card, $inner, null) as $effect) {
                if ($effect->kind === $kind) {
                    return $card;
                }
            }
        }
        return null;
    }

    /**
     * 準備場の効果をすべて任意にする効果（A128。`ALL_OPTIONAL`）が、整備場（縦・横とも）にあるか。帰還整備も任意になる（Q343。021 §9・§6-7b）。
     */
    public function hasAllOptional(int $playerId): bool
    {
        foreach ($this->dockCards($playerId) as $card) {
            foreach (CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor(Trigger::Docked) ?? [] as $effect) {
                if ($effect->kind === EffectKind::AllOptional) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @return list<\Bga\Games\MinimumJourney\Material\EffectDefinition>
     */
    private static function effectsOf(Card $card, Trigger $trigger, ?ExploringStage $stage): array
    {
        return CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor($trigger, $stage) ?? [];
    }

    /**
     * 整備場のカードの、整備中（Docked）の効果のうち、中の発動条件が $inner に合うもの。
     *
     * @return list<\Bga\Games\MinimumJourney\Material\EffectDefinition>
     */
    private static function dockedEffectsOf(Card $card, Trigger $inner, ?ExploringStage $stage): array
    {
        $effects = CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor(Trigger::Docked) ?? [];
        return array_values(array_filter(
            $effects,
            static fn($e): bool => $e->dockedInner === $inner
                && ($stage === null || ($e->exploringStage ?? ExploringStage::Ongoing) === $stage),
        ));
    }
}
