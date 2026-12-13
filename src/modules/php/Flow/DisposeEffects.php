<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiEffectPolicy;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * ABYSS の、カードを動かす効果の実行（021 §4-2。I-43a で入れるのは A104・A105・A109・A114・A115・A122 の 6 枚）。
 * 選択が要る効果は要求（EffectRequests）を作り、AI はその場で AiEffectPolicy の動きを適用して続ける（要求を持たない。020 §4）。
 * 選択を受けたら apply() で適用する。新しい出来事（整備・除外・獲得）は、DockService・CardRemoval・この中が EffectQueue の先頭に積む。
 *
 * 実行する効果:
 *   - DECK_TOP_PEEK（mode が DOCK_OR_RETURN・BANISH_OR_RETURN）: A104・A115。山札の上 1 枚を見て、整備／除外か上に戻すかを選ぶ（assign）。山札が空なら何もしない
 *   - CARD_DISPOSE（source が pile）: A105・A122。山札から count 枚を選んで整備する（pick）。filter の symbol で絞る。then の shuffleDeck でシャッフルする。
 *     山札が空なら何もしない。絞った候補が 0 枚でも山札を見たのでシャッフルする（021 未確定 No.8 の暫定案）
 *   - GAIN_TO_TOP: A109・A114。探査列・探査山札の上の、コスト max_cost 以下の 1 枚を獲得して山札の上に置く（pick。強制）。候補がなければ何もしない。
 *     置いたカードの獲得の出来事を積む（獲得時の効果は、山札の上に置いた後に解決する。Q370）
 */
final class DisposeEffects
{
    public const PROMPT_PEEK_DOCK = 'peekDockOrReturn';
    public const PROMPT_PEEK_BANISH = 'peekBanishOrReturn';
    public const PROMPT_PILE_DOCK = 'pileDock';
    public const PROMPT_GAIN_TO_TOP = 'gainToTop';

    /** assign・pick の行き先の値（021 §4-2 の dest） */
    public const DEST_DOCK = 'dock';
    public const DEST_BANISH = 'banish';
    public const DEST_DECK_TOP = 'deckTop';

    /** @var callable(int): string */
    private $playerName;
    /** @var callable(int, int): array{rows: list<Card>, decks: list<int>} */
    private $freeCandidates;

    /**
     * @param callable(int): string $playerName
     * @param callable(int, int): array{rows: list<Card>, decks: list<int>} $freeCandidates 探査場の、コスト上限以下の獲得できるカード
     *     （人・コスト上限。AcquirePhase::freeCandidates）
     */
    public function __construct(
        private readonly CardRepository $cards,
        callable $playerName,
        private readonly DockService $dock,
        private readonly CardRemoval $removal,
        private readonly EffectQueue $queue,
        private readonly AiEffectPolicy $ai,
        callable $freeCandidates,
    ) {
        $this->playerName = $playerName;
        $this->freeCandidates = $freeCandidates;
    }

    /**
     * この効果を実行できるか（I-43a で実装した動き）。
     */
    public static function supports(EffectDefinition $effect): bool
    {
        return match ($effect->kind) {
            EffectKind::GainToTop => true,
            EffectKind::DeckTopPeek => in_array($effect->params['mode'] ?? '', ['DOCK_OR_RETURN', 'BANISH_OR_RETURN'], true),
            EffectKind::CardDispose => ($effect->params['source'] ?? '') === 'pile',
            default => false,
        };
    }

    /**
     * 効果の実行を始める。選択が要る人には要求を返す（AI は要求を作らず、その場で適用する）。
     */
    public function begin(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index): EffectStep
    {
        return match ($effect->kind) {
            EffectKind::DeckTopPeek => $this->beginPeek($playerId, $source, $effect, $trigger, $index),
            EffectKind::CardDispose => $this->beginPile($playerId, $source, $effect, $trigger, $index),
            EffectKind::GainToTop => $this->beginGainToTop($playerId, $source, $effect, $trigger, $index),
            default => throw new \LogicException('effect not supported: ' . $effect->kind->value),
        };
    }

    /**
     * 検査済みの回答（EffectRequests::validate の戻り値。ゾンビは EffectRequests::emptyAnswer）を適用する。
     * 続きの選択があれば要求を返す（AI の続きはその場で適用する）。
     *
     * @param array<string, mixed> $request
     */
    public function apply(array $request, mixed $answer): EffectStep
    {
        $source = $this->cards->get((int) $request['card_id']);
        $trigger = Trigger::from((string) $request['trigger']);
        $index = (int) $request['index'];
        $effect = CardDefinitions::get(sprintf('%03d', $source->cardNo))?->effectsFor($trigger)[$index]
            ?? throw new \LogicException('effect not found for request');
        $playerId = (int) $request['player_id'];

        return match ($effect->kind) {
            EffectKind::DeckTopPeek => $this->applyPeek($playerId, $source, $request, $answer),
            EffectKind::CardDispose => $this->applyPile($playerId, $source, $effect, $answer),
            EffectKind::GainToTop => $this->applyGainToTop($playerId, $source, $answer),
            default => throw new \LogicException('effect not supported: ' . $effect->kind->value),
        };
    }

    // ---- DECK_TOP_PEEK（A104・A115） ----

    private function beginPeek(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index): EffectStep
    {
        $top = $this->cards->peekTop(Zone::Deck, $playerId, 1)[0] ?? null;
        if ($top === null) {
            return new EffectStep();
        }
        $banish = ($effect->params['mode'] ?? '') === 'BANISH_OR_RETURN';
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::ASSIGN,
            $source,
            $trigger,
            $index,
            [DrawEffects::cardView($top) + ['zone' => Zone::Deck->value]],
            1,
            1,
            [$banish ? self::DEST_BANISH : self::DEST_DOCK, self::DEST_DECK_TOP],
            $effect->optional,
            $banish ? self::PROMPT_PEEK_BANISH : self::PROMPT_PEEK_DOCK,
            null,
            self::DEST_DECK_TOP,
        );
        return $this->decide($request);
    }

    /**
     * @param array<string, mixed> $request
     */
    private function applyPeek(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        /** @var array<int, string> $assignment */
        $assignment = is_array($answer) ? $answer : [];
        $card = $this->cards->get((int) ((array) ((array) $request['candidates'])[0])['id']);
        $dest = $assignment[$card->id] ?? self::DEST_DECK_TOP;
        $notifications = [$this->deckLooked($playerId, 'top', 1, $source)];
        if ($dest === self::DEST_DOCK) {
            array_push($notifications, ...$this->dock->dock($playerId, [$card], DockService::FROM_DECK_TOP, $source));
            $notifications[] = $this->dock->counters([$playerId]);
        } elseif ($dest === self::DEST_BANISH) {
            $notifications[] = $this->removal->remove($playerId, $card, DrawEffects::nameOf($source->cardNo), $source);
            $notifications[] = $this->dock->counters([$playerId]);
        }
        return new EffectStep($notifications);
    }

    // ---- CARD_DISPOSE・source = pile（A105・A122） ----

    private function beginPile(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index): EffectStep
    {
        if ($this->cards->count(Zone::Deck, $playerId) === 0) {
            return new EffectStep();
        }
        $symbol = self::filterSymbol($effect);
        $candidates = [];
        foreach ($this->cards->list(Zone::Deck, $playerId) as $card) {
            if ($symbol === null || (CardDefinitions::get(sprintf('%03d', $card->cardNo))?->hasSymbol($symbol) ?? false)) {
                $candidates[] = $card;
            }
        }
        if ($candidates === []) {
            // 対象がなくても、山札を見たのでシャッフルする（021 未確定 No.8 の暫定案）
            return $this->finishPile($playerId, $source, $effect, []);
        }
        // 山の順序を出さない（007 §3.5）。card_no の昇順
        usort($candidates, static fn(Card $a, Card $b): int => [$a->cardNo, $a->art] <=> [$b->cardNo, $b->art]);
        $exact = min(self::exactCount($effect), count($candidates));
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => DrawEffects::cardView($c) + ['zone' => Zone::Deck->value], $candidates),
            $exact,
            $exact,
            [self::DEST_DOCK],
            $effect->optional,
            self::PROMPT_PILE_DOCK,
        );
        return $this->decide($request);
    }

    private function applyPile(int $playerId, Card $source, EffectDefinition $effect, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        $picked = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
        return $this->finishPile($playerId, $source, $effect, $picked);
    }

    /**
     * 選んだカードを整備して、山札を見た通知を出し、シャッフルする。
     *
     * @param list<Card> $picked
     */
    private function finishPile(int $playerId, Card $source, EffectDefinition $effect, array $picked): EffectStep
    {
        $notifications = [$this->deckLooked($playerId, 'search', 0, $source)];
        foreach ($picked as $card) {
            array_push($notifications, ...$this->dock->dock($playerId, [$card], null, $source));
        }
        if (($effect->params['then']['shuffleDeck'] ?? false) === true) {
            $this->cards->shuffleDeck($playerId);
            $notifications[] = $this->shuffled($playerId);
        }
        if (self::filterSymbol($effect) === null && !AiSeat::isAi($playerId)) {
            // 山札全体の券面を本人に見せた（本人のクライアントが覚えている ID を使えなくする。007 §7.5・155 と同じ。AI は画面に見せない）
            $this->cards->hideIds([...$this->cards->list(Zone::Deck, $playerId), ...$this->cards->list(Zone::Facedown, $playerId)]);
        }
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    // ---- GAIN_TO_TOP（A109・A114） ----

    private function beginGainToTop(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index): EffectStep
    {
        $found = ($this->freeCandidates)($playerId, (int) ($effect->params['max_cost'] ?? 0));
        $candidates = [];
        foreach ($found['rows'] as $card) {
            $candidates[] = DrawEffects::cardView($card) + ['zone' => Zone::Row->value, 'cost' => $card->locationArg];
        }
        foreach ($found['decks'] as $cost) {
            $candidates[] = ['id' => -$cost, 'cardNo' => 0, 'art' => 0, 'zone' => 'pile', 'cost' => $cost];
        }
        if ($candidates === []) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            $candidates,
            1,
            1,
            [self::DEST_DECK_TOP],
            $effect->optional,
            self::PROMPT_GAIN_TO_TOP,
        );
        return $this->decide($request);
    }

    /**
     * 回答は 0 枚か 1 枚の list<int>（正の ID = 探査列のカード、負の値 = 探査山札のコスト）。
     */
    private function applyGainToTop(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ref = is_array($answer) ? (int) ($answer[0] ?? 0) : 0;
        if ($ref === 0) {
            return new EffectStep();
        }
        $slot = null;
        $pileCost = null;
        if ($ref > 0) {
            $card = $this->cards->get($ref);
            $slot = $card->order;
            $cost = $card->locationArg;
        } else {
            $pileCost = -$ref;
            $card = $this->cards->peekTop(Zone::ExploreDeck, $pileCost, 1)[0]
                ?? throw new \LogicException("explore pile $pileCost is empty");
            $cost = $pileCost;
        }
        $this->cards->putOnTop($card, Zone::Deck, $playerId);
        $placed = $this->cards->get($card->id);
        $sourceName = DrawEffects::nameOf($source->cardNo);

        $notifications = [new Notification(
            null,
            'cardAcquired',
            clienttranslate('${player_name} gains ${card_name} and puts it on top of their deck (${source})'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card' => DrawEffects::cardView($placed),
                'card_name' => DrawEffects::nameOf($placed->cardNo),
                'card_no' => $placed->cardNo,
                'from' => $pileCost === null ? 'row' : 'deck',
                'to' => self::DEST_DECK_TOP,
                'cost' => $cost,
                'slot' => $slot,
                'free' => true,
                'additional' => false,
                'source' => $sourceName,
                'source_card_id' => $source->id,
                'i18n' => ['card_name', 'source'],
            ],
        )];
        $counters = $this->dock->counters([$playerId]);
        if ($pileCost !== null) {
            $counters = new Notification(
                null,
                'countersUpdate',
                '',
                $counters->args + ['piles' => [$pileCost => $this->cards->count(Zone::ExploreDeck, $pileCost)]],
            );
        }
        $notifications[] = $counters;
        // 獲得時の効果は、山札の上に置いた後に、すぐ解決する（Q370）
        $this->queue->pushFront([EffectQueue::event(EffectQueue::GAIN, $playerId, $placed, $pileCost === null ? 'row' : 'deck')]);

        return new EffectStep($notifications);
    }

    // ---- 選択（人は要求を保存、AI はその場で適用） ----

    /**
     * 人なら要求を返し、AI なら AiEffectPolicy の動きをその場で適用する（続きの選択があれば続ける）。
     *
     * @param array<string, mixed> $request
     */
    private function decide(array $request): EffectStep
    {
        if (!AiSeat::isAi((int) $request['player_id'])) {
            return new EffectStep([], $request);
        }
        $notifications = [];
        while (true) {
            $step = $this->apply($request, $this->aiAnswer($request));
            array_push($notifications, ...$step->notifications);
            if ($step->request === null) {
                return new EffectStep($notifications);
            }
            $request = $step->request;
        }
    }

    /**
     * AI の回答（020 §4-3・021 §11-1）。
     *
     * @param array<string, mixed> $request
     */
    private function aiAnswer(array $request): mixed
    {
        $playerId = (int) $request['player_id'];
        $source = $this->cards->get((int) $request['card_id']);
        $effect = CardDefinitions::get(sprintf('%03d', $source->cardNo))?->effectsFor(Trigger::from((string) $request['trigger']))[(int) $request['index']]
            ?? throw new \LogicException('effect not found for request');
        switch ($effect->kind) {
            case EffectKind::DeckTopPeek:
                $cards = $this->cards->peekTop(Zone::Deck, $playerId, 1);
                /** @var list<string> $dests */
                $dests = $request['dests'];
                return $this->ai->topAssignment($cards, $dests);
            case EffectKind::CardDispose:
                $ids = [];
                foreach ((array) $request['candidates'] as $candidate) {
                    $ids[] = (int) ((array) $candidate)['id'];
                }
                // 山札の上から数えた順（AI は山の順序を見てよい）
                $ordered = array_values(array_filter(
                    $this->cards->peekTop(Zone::Deck, $playerId, $this->cards->count(Zone::Deck, $playerId)),
                    static fn(Card $c): bool => in_array($c->id, $ids, true),
                ));
                if ((int) $request['min'] < (int) $request['max']) {
                    return array_map(static fn(Card $c): int => $c->id, array_slice($ordered, 0, $this->ai->disposeCount($request)));
                }
                $picked = $this->ai->deckPick($ordered);
                return $picked === null ? [] : [$picked->id];
            default:
                $target = $this->ai->freeAcquireTarget(($this->freeCandidates)($playerId, (int) ($effect->params['max_cost'] ?? 0)));
                if ($target === null) {
                    return [];
                }
                return [$target['type'] === 'row' ? $target['ref'] : -$target['ref']];
        }
    }

    // ---- 通知・補助 ----

    /**
     * 山札を見た事実だけを公開する（見たカード・選んだカード・置き方は載せない。006 §5.4）。5A の N19 deckLooked と同じ形に source_card_id を足す。
     */
    private function deckLooked(int $playerId, string $kind, int $count, Card $source): Notification
    {
        $message = $kind === 'top'
            ? clienttranslate('${player_name} looks at the top ${count} card(s) of their deck (${source_name})')
            : clienttranslate('${player_name} searches their deck (${source_name})');
        return new Notification(null, 'deckLooked', $message, [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
            'kind' => $kind,
            'count' => $count,
            'source_name' => DrawEffects::nameOf($source->cardNo),
            'source_card_id' => $source->id,
            'i18n' => ['source_name'],
        ]);
    }

    private function shuffled(int $playerId): Notification
    {
        return new Notification(null, 'deckShuffled', clienttranslate('${player_name} shuffles their deck'), [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
        ]);
    }

    private static function filterSymbol(EffectDefinition $effect): ?Symbol
    {
        $filter = $effect->params['filter'] ?? null;
        $value = is_array($filter) ? ($filter['symbol'] ?? null) : null;
        return is_string($value) ? Symbol::tryFrom($value) : null;
    }

    /**
     * count: {exact: n} の n（なければ 1）。
     */
    private static function exactCount(EffectDefinition $effect): int
    {
        $count = $effect->params['count'] ?? null;
        return is_array($count) ? (int) ($count['exact'] ?? 1) : 1;
    }
}
