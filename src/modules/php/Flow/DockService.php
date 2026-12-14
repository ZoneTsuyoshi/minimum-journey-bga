<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 整備場（Zone::Dock。ABYSS）の唯一の操作口（021 §5・§6-5・§13-3）。カードを整備場へ置く（整備）・向きを変える・整備場から動かす。
 * 整備場は全員に公開なので、通知はカードの券面（id・cardNo・art）を全員に出す。
 *
 * 整備した順（card_order。先が小さい = 左）は、動かす・向きを変えるときに変えない。整備場から出て戻ったカードは最後尾（021 §5-1）。
 * 置き場所の変更と通知の組み立てのほか、`dock()` は、整備したカードに**整備時**の効果（A114 など）があれば、整備の出来事を効果の列
 * （`EffectQueue`。021 §6-6）の先頭に積む（コンストラクターに列を渡したときだけ。5A のゲームに整備時を持つカードはないので何も積まれない）。
 * 呼び出し側は、列の中の解決待ちを先に進めてから整備し、整備の後に列を解決する（EffectRunner::drain）。
 * 帰還フェイズの縦にする処理（I-45）は `turn(..., reason: 'return')` を呼ぶ。
 */
final class DockService
{
    /** 整備の元の場所（cardDocked の from。021 §13-3）のうち、呼び出し側が明示するもの（元のカードの置き場所からは決まらない） */
    public const FROM_DECK_TOP = 'deckTop';
    public const FROM_SELF = 'self';

    /** dockMoved の to */
    public const TO_DECK_TOP = 'deckTop';
    /** 山札の下へ置く（A129 の整備場のカード。021 §13-3 の to に足す） */
    public const TO_DECK_BOTTOM = 'deckBottom';
    public const TO_RIG = 'rig';
    public const TO_ROW_SWAP = 'rowSwap';

    /** dockTurned の reason */
    public const REASON_EFFECT = 'effect';
    public const REASON_RETURN = 'return';

    /** @var callable(int): string */
    private $playerName;

    /**
     * @param callable(int): string $playerName
     * @param EffectQueue|null $queue 整備時の効果を積む列（なければ積まない）
     */
    public function __construct(
        private readonly CardRepository $cards,
        callable $playerName,
        private readonly ?EffectQueue $queue = null,
    ) {
        $this->playerName = $playerName;
    }

    /**
     * カードを、持ち主の整備場の最後尾へ横向きで置く（整備。cardDocked）。除外場（Void）から整備するときは cardLeftVoid も返す。
     * 元の場所は準備場（from = rig）・山札（deck。山札の上から取るときは $from に FROM_DECK_TOP）・獲得したカード（gained）・
     * 除外場（void）・整備場（dock。最後尾へ動く）。元の場所が違うカードは、元の場所ごとに別の cardDocked にする。
     * 046 を渡すと付加カードも一緒に置く（007 §3.4）。整備場では別々の 1 枚になる（Q362・Q479。通知の cards にも別々に載る）。
     *
     * @param list<Card> $cards 整備するカード（持ち主の準備場・山札・獲得したカード・整備場、または除外場にある）
     * @param string|null $from null なら各カードの置き場所から決める。FROM_DECK_TOP・FROM_SELF は明示する
     * @param Card|null $source 効果から起きたときの、発動元のカード（source・source_card_id を載せる）
     * @return list<Notification>
     * @throws \InvalidArgumentException 整備できない場所のカード・他の人のカード
     */
    public function dock(int $playerId, array $cards, ?string $from = null, ?Card $source = null): array
    {
        /** @var array<string, list<array{card: Card, order: int}>> $groups */
        $groups = [];
        $leftVoid = [];
        $events = [];
        foreach ($cards as $card) {
            $cardFrom = $from ?? self::fromOf($card, $playerId);
            if ($card->zone === Zone::Void) {
                $leftVoid[] = $card->id;
            }
            $attached = $this->cards->attachedTo($card); // 動かす前に読む（動かすと付け先との関係が解ける）
            $order = $this->cards->moveToDock($card, $playerId, true);
            $groups[$cardFrom][] = ['card' => $card, 'order' => $order];
            // 046 の付加カードは、整備場では別々の 1 枚（Q362・Q479。021 §6-7b）。通知にも別のカードとして載せる。整備時の効果は一体の 1 枚として、宿主の次に付加カードも出す（未確定 No.15。021 §6-5e）
            foreach ($attached as $part) {
                $groups[$cardFrom][] = ['card' => $part, 'order' => $this->cards->get($part->id)->order];
            }
            // 整備場の中で最後尾へ動くだけ（元が整備場）のカードは、整備ではないので出来事にしない
            if ($cardFrom !== 'dock' && (CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor(Trigger::Dock) ?? []) !== []) {
                $events[] = EffectQueue::event(EffectQueue::DOCK, $playerId, $card, $cardFrom);
            }
            // 付加カードは宿主と一体の 1 枚として整備される（No.15）。整備時の効果（A114）は宿主の出来事の次に出す
            if ($cardFrom !== 'dock') {
                foreach ($attached as $part) {
                    if ((CardDefinitions::get(sprintf('%03d', $part->cardNo))?->effectsFor(Trigger::Dock) ?? []) !== []) {
                        $events[] = EffectQueue::event(EffectQueue::DOCK, $playerId, $part, $cardFrom);
                    }
                }
            }
        }
        $this->queue?->pushFront($events);

        $notifications = [];
        if ($leftVoid !== []) {
            $notifications[] = new Notification(
                null,
                'cardLeftVoid',
                '',
                ['card_ids' => $leftVoid, 'to' => Zone::Dock->value] + self::sourceArgs($source),
            );
        }
        foreach ($groups as $groupFrom => $entries) {
            $names = array_map(static fn(array $e): string => DrawEffects::nameOf($e['card']->cardNo), $entries);
            $args = [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'cards' => array_map(static fn(array $e): array => DrawEffects::cardView($e['card']), $entries),
                'card_name' => implode(', ', $names),
                'from' => $groupFrom,
                'sideways' => true,
                'orders' => array_map(static fn(array $e): int => $e['order'], $entries),
            ] + self::sourceArgs($source);
            $args['i18n'] = $source === null ? ['card_name'] : ['card_name', 'source'];
            $notifications[] = new Notification(
                null,
                'cardDocked',
                $source === null
                    ? clienttranslate('${player_name} docks ${card_name}')
                    : clienttranslate('${player_name} docks ${card_name} (${source})'),
                $args,
            );
        }
        return $notifications;
    }

    /**
     * 整備場のカードの向きを変える（縦 ⇔ 横。整備ではないので整備時の効果は出ない。Q342・Q389）。整備した順は変えない。
     * すでにその向きのカードは通知に含めない。変わるカードがなければ null。
     *
     * @param list<Card> $cards 持ち主の整備場のカード
     * @param bool $sideways 変えたあとの向き（true = 横向き）
     * @param string $reason REASON_EFFECT・REASON_RETURN（帰還の縦にする処理。ログは出さない）
     * @throws \InvalidArgumentException 持ち主の整備場にないカード
     */
    public function turn(int $playerId, array $cards, bool $sideways, string $reason = self::REASON_EFFECT, ?Card $source = null): ?Notification
    {
        $changed = [];
        foreach ($cards as $card) {
            $current = $this->cards->get($card->id);
            $this->assertInDock($current, $playerId);
            if ($current->sideways === $sideways) {
                continue;
            }
            $this->cards->setSideways($current, $sideways);
            $changed[] = $current;
        }
        if ($changed === []) {
            return null;
        }
        $args = [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
            'cards' => array_map(static fn(Card $c): array => ['id' => $c->id, 'sideways' => $sideways], $changed),
            'card_name' => implode(', ', array_map(static fn(Card $c): string => DrawEffects::nameOf($c->cardNo), $changed)),
            'reason' => $reason,
        ] + self::sourceArgs($source);
        $args['i18n'] = ['card_name'];
        if ($reason === self::REASON_RETURN) {
            $message = '';
        } else {
            $message = $sideways
                ? clienttranslate('${player_name} turns ${card_name} sideways in their dock')
                : clienttranslate('${player_name} turns ${card_name} upright in their dock');
        }
        return new Notification(null, 'dockTurned', $message, $args);
    }

    /**
     * 整備場のカードを動かす（整備ではない。dockMoved）。整備した順は、動いた先で意味を持たないので持ち越さない。ただし rowSwap は別。
     *   - deckTop: 山札の上へ置く（縦向き。山札の中の位置は通知に載せない）
     *   - deckBottom: 山札の下へ置く（A129）
     *   - rig: 準備場の最後尾へ置く（縦向き。準備したのではないのでドロー時などは出ない）
     *   - rowSwap: 探査列のカード $rowCard と入れ替える。探査列のカードは整備場のカードの順と向きをそのまま受け継ぐ（A134。Q389）
     * 動いた後の枚数は counters() で知らせる。
     *
     * @param string $to TO_DECK_TOP・TO_RIG・TO_ROW_SWAP
     * @param Card|null $rowCard rowSwap のときの探査列のカード（Zone::Row）
     * @throws \InvalidArgumentException 整備場にないカード・行き先が不正・rowSwap で探査列のカードがない
     */
    public function moveOut(int $playerId, Card $card, string $to, ?Card $source = null, ?Card $rowCard = null): Notification
    {
        $current = $this->cards->get($card->id);
        $this->assertInDock($current, $playerId);

        $swapped = null;
        switch ($to) {
            case self::TO_DECK_TOP:
                $this->cards->putOnTop($current, Zone::Deck, $playerId);
                break;
            case self::TO_DECK_BOTTOM:
                $this->cards->putOnBottom($current, Zone::Deck, $playerId);
                break;
            case self::TO_RIG:
                $this->cards->move($current, Zone::Prep, $playerId);
                break;
            case self::TO_ROW_SWAP:
                if ($rowCard === null) {
                    throw new \InvalidArgumentException('rowSwap needs a row card');
                }
                $row = $this->cards->get($rowCard->id);
                if ($row->zone !== Zone::Row) {
                    throw new \InvalidArgumentException("not a row card: {$row->id}");
                }
                $this->cards->swapDockWithRow($current, $row);
                $swapped = ['card' => DrawEffects::cardView($row), 'slot' => $row->order];
                break;
            default:
                throw new \InvalidArgumentException("unknown destination: $to");
        }

        $args = [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
            'card' => DrawEffects::cardView($current),
            'card_name' => DrawEffects::nameOf($current->cardNo),
            'to' => $to,
            'swapped' => $swapped,
        ] + self::sourceArgs($source);
        $args['i18n'] = $source === null ? ['card_name'] : ['card_name', 'source'];
        $message = match ($to) {
            self::TO_DECK_TOP => clienttranslate('${player_name} puts ${card_name} from their dock on top of their deck'),
            self::TO_DECK_BOTTOM => clienttranslate('${player_name} puts ${card_name} from their dock on the bottom of their deck'),
            self::TO_RIG => clienttranslate('${player_name} moves ${card_name} from their dock to their rig'),
            default => clienttranslate('${player_name} swaps ${card_name} in their dock with a card in the row'),
        };
        return new Notification(null, 'dockMoved', $message, $args);
    }

    /**
     * 整備場・ほかの置き場所の枚数を知らせる countersUpdate（全員宛て）。整備・動かす・除外のあとに呼び出し側が積む。
     * dockCount は ABYSS を入れたゲームの画面が使う（このクラスは ABYSS のゲームでしか呼ばれない）。
     *
     * @param list<int> $playerIds
     */
    public function counters(array $playerIds): Notification
    {
        $players = [];
        foreach ($playerIds as $playerId) {
            $players[$playerId] = [
                'dockCount' => $this->cards->count(Zone::Dock, $playerId),
                'deckCount' => $this->cards->count(Zone::Deck, $playerId),
                'facedownCount' => $this->cards->count(Zone::Facedown, $playerId),
                'prepCount' => $this->cards->count(Zone::Prep, $playerId),
                'acquiredCount' => $this->cards->count(Zone::Acquired, $playerId),
            ];
        }
        return new Notification(null, 'countersUpdate', '', ['players' => $players]);
    }

    // ---- 内部 ----

    /**
     * 元の置き場所から決まる cardDocked の from。
     */
    private static function fromOf(Card $card, int $playerId): string
    {
        $from = match ($card->zone) {
            Zone::Prep, Zone::Attached => 'rig',
            Zone::Deck, Zone::Facedown => 'deck',
            Zone::Acquired => 'gained',
            Zone::Void => 'void',
            Zone::Dock => 'dock',
            default => throw new \InvalidArgumentException("cannot dock a card from {$card->zone->value}"),
        };
        // 除外場の location_arg は除外した人の記録だけ（持ち主ではない）。それ以外は持ち主のカードだけ整備できる
        if ($card->zone !== Zone::Void && $card->zone !== Zone::Attached && $card->locationArg !== $playerId) {
            throw new \InvalidArgumentException("card {$card->id} belongs to another player");
        }
        return $from;
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function assertInDock(Card $card, int $playerId): void
    {
        if ($card->zone !== Zone::Dock || $card->locationArg !== $playerId) {
            throw new \InvalidArgumentException("card {$card->id} is not in the dock of player $playerId");
        }
    }

    /**
     * 効果から起きた通知に載せる、発動元（021 §13-3）。効果でなければ null を 2 つ。
     *
     * @return array{source: string|null, source_card_id: int|null}
     */
    private static function sourceArgs(?Card $source): array
    {
        return [
            'source' => $source === null ? null : DrawEffects::nameOf($source->cardNo),
            'source_card_id' => $source?->id,
        ];
    }
}
