<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * カードをゲームから除外して通知（N20 cardsRemoved。to = 'void'）を作る。除外場（Zone::Void）の location_arg に除外した人を記録する（018 §8-3）（004・013・055・058）。
 * 046 を除外すると付加カードも一緒に除外する（同一カードとして扱う。007 No.5）。
 *
 * 除外したカードに**除外時**の効果があれば、除外の出来事を効果の列の先頭に積む（021 §6-5・§6-6）。積むのは、デッキのカード（山札・準備場・
 * 獲得したカード・裏向き・整備場）を除外したときだけ（Q344: 探査列のカードの除外では出ない。除外時を使うのは持ち主）。持ち主は除外前の置き場所の
 * location_arg が指す人で、横向きのカードでも積む（Q453）。付加カードの除外時は積まない（裁定がない。報告の未確定事項）。
 * 積んだ出来事は、呼び出し側が列を解決する（EffectRunner::drain）。列の中の効果の解決待ちを先に進めてから除外すること（積んだ出来事が先頭に来る）。
 * STANDARD のカードに除外時はないので、5A のゲームでは何も積まれない。
 *
 * @phpstan-import-type EffectEntry from GlobalValues
 */
final class CardRemoval
{
    /** @var callable(int): string */
    private $playerName;

    /**
     * @param callable(int): string $playerName
     * @param EffectQueue|null $queue 除外時の効果を積む列（なければ積まない）
     */
    public function __construct(
        private readonly CardRepository $cards,
        callable $playerName,
        private readonly ?EffectQueue $queue = null,
    ) {
        $this->playerName = $playerName;
    }

    /**
     * @param Card $card 除外するカード。付加カードではなく 046 本体（または通常のカード）を渡す
     * @param string $sourceName 除外した効果のカード名（英語）
     * @param Card|null $source ABYSS の効果から起きたときの、発動元のカード（通知の args に source_card_id を足す。5A の呼び出しは渡さない）
     */
    public function remove(int $playerId, Card $card, string $sourceName, ?Card $source = null): Notification
    {
        $notification = $this->removeOne($playerId, $card, $sourceName, $source);
        $this->queue?->pushFront($this->banishEvents([$card]));

        return $notification;
    }

    /**
     * 何枚かをまとめて除外する。除外時の出来事は、全部除外した後に、除外した順で先頭に積む（途中で 1 枚ずつ積むと順が逆になる）。
     *
     * @param list<Card> $cards
     * @return list<Notification> 除外した順
     */
    public function removeAll(int $playerId, array $cards, string $sourceName, ?Card $source = null): array
    {
        $notifications = [];
        foreach ($cards as $card) {
            $notifications[] = $this->removeOne($playerId, $card, $sourceName, $source);
        }
        $this->queue?->pushFront($this->banishEvents($cards));

        return $notifications;
    }

    private function removeOne(int $playerId, Card $card, string $sourceName, ?Card $source): Notification
    {
        $attached = $this->cards->attachedTo($card)[0] ?? null;
        $this->cards->removeFromGame([$card], $playerId);

        $args = [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
            'card' => DrawEffects::cardView($card),
            'card_name' => DrawEffects::nameOf($card->cardNo),
            'attached_card' => $attached === null ? null : DrawEffects::cardView($attached),
            'from' => $card->zone->value,
            'to' => Zone::Void->value,
            'source_name' => $sourceName,
            'i18n' => ['card_name', 'source_name'],
        ];
        if ($source !== null) {
            $args['source_card_id'] = $source->id;
        }

        return new Notification(
            null,
            'cardsRemoved',
            clienttranslate('${player_name} banishes ${card_name} (${source_name})'),
            $args,
        );
    }

    /**
     * 除外時の効果を持つ、デッキのカードの除外の出来事（除外前の置き場所から持ち主を決める）。
     *
     * @param list<Card> $cards 除外前のカード
     * @return list<EffectEntry>
     */
    private function banishEvents(array $cards): array
    {
        $events = [];
        foreach ($cards as $card) {
            if (!in_array($card->zone, Zone::deckZones(), true)) {
                continue;
            }
            $definition = CardDefinitions::get(sprintf('%03d', $card->cardNo));
            if ($definition === null || $definition->effectsFor(Trigger::Banish) === []) {
                continue;
            }
            $events[] = EffectQueue::event(EffectQueue::BANISH, $card->locationArg, $card, $card->zone->value);
        }
        return $events;
    }
}
