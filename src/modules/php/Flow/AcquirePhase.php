<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiEffectPolicy;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Ai\LiteralAiEffectPolicy;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 獲得時の効果（状態 44〜47。仕様書 008 §5、006 §6）の DB を使う部分。
 * BGA の Table には依存せず、送る通知は戻り値で返す。結合テストで直接動かす。
 *
 * 獲得したカードを解決待ちの列（globals の effect_queue。5A の acquire_queue を獲得の出来事として読み替えたもの。021 §6-6）に積み、
 * 状態 44 が EffectRunner::drain() で先頭から 1 つずつ解決する。
 * 選択が要る効果（107・136・155）は先頭を残したまま状態 45・46・47 へ出て、アクションで先頭を取り除く。
 * 136 の無料獲得は、新しい獲得を先頭に挿入する（入れ子。136 の処理の中で即時に解決する）。
 * ABYSS の効果（除外時・整備時など）は同じ列で解決し、選択が要るときは状態 27（I-43b）へ出る。その動きは EffectRunner・DisposeEffects。
 */
final class AcquirePhase
{
    /** @var callable(int): string */
    private $playerName;
    /** @var (callable(int): CostContext)|null */
    private $costContext;
    private readonly CardRemoval $removal;
    private readonly AiEffectPolicy $ai;
    private readonly EffectQueue $queue;
    private readonly EffectRunner $runner;
    private readonly GainEvents $gainEvents;

    /**
     * @param callable(int): string $playerName
     * @param (callable(int): CostContext)|null $costContext そのプレイヤーの、いま効いているコストの増減（136 の「コスト 4 以下」の判定用。なければ印字のコスト）
     * @param AiEffectPolicy|null $ai AI の効果の選び方（020 §6-3。なければ説明書の文面どおり）
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
        callable $playerName,
        private readonly ExploreOutputCalculator $calculator,
        ?callable $costContext = null,
        ?AiEffectPolicy $ai = null,
    ) {
        $this->playerName = $playerName;
        $this->costContext = $costContext;
        $this->ai = $ai ?? new LiteralAiEffectPolicy();
        $this->queue = new EffectQueue($globals);
        $this->gainEvents = new GainEvents($cards, $globals);
        $this->removal = new CardRemoval($cards, $playerName, $this->queue);
        $this->runner = new EffectRunner(
            $cards,
            $globals,
            $this->queue,
            new DisposeEffects(
                $cards,
                $playerName,
                new DockService($cards, $playerName, $this->queue),
                $this->removal,
                $this->queue,
                $this->ai,
                $this->freeCandidates(...),
                $globals,
                $this->gainEvents,
                $this->effectiveCost(...),
            ),
            $this->resolveStandardGain(...),
        );
    }

    /**
     * 効果の実行の入口（ABYSS の効果の列・選択の要求と回答。状態 27 が使う。021 §6-6）。
     */
    public function effectRunner(): EffectRunner
    {
        return $this->runner;
    }

    // ---- 列 ----

    /**
     * 獲得したカードの獲得時効果を解決待ち（獲得の出来事）に積む。$front なら先頭（入れ子）。
     * ABYSS のゲームでは、獲得に反応する効果（探査中の反応 A107・整備中(獲得時) A145）の続きも、その直後に積む（GainEvents）。
     *
     * @param int|null $cost 獲得したときの（増減を反映した）コスト（A145 が比べる。ABYSS のときだけ使う）
     */
    public function enqueue(int $cardId, int $playerId, bool $front = false, ?int $cost = null): void
    {
        $entries = $this->gainEvents->entries($playerId, $this->cards->get($cardId), '', $cost);
        if ($front) {
            $this->queue->pushFront($entries);
        } else {
            $this->queue->pushBack($entries);
        }
    }

    /**
     * そのプレイヤーにいま効いているコストの増減を反映した、探査列のコスト段のカードのコスト（ABYSS の獲得の出来事に残す。A145 が比べる。Q481）。
     *
     * @param int $cost 探査列・探査山札のコスト段
     * @param list<\Bga\Games\MinimumJourney\Material\Symbol> $symbols カードの所属（探査山札の上は CostContext::pileSymbol）
     */
    public function effectiveCost(int $playerId, int $cost, array $symbols): int
    {
        $context = $this->costContext === null ? new CostContext() : ($this->costContext)($playerId);
        return $context->effective($cost, $symbols);
    }

    public function hasPending(): bool
    {
        return !$this->queue->isEmpty();
    }

    /**
     * 先頭の解決待ち（獲得の出来事。なければ null）。
     *
     * @return array{card_id: int, player_id: int}|null
     */
    public function current(): ?array
    {
        $head = $this->queue->head();
        if ($head === null || $head['kind'] !== EffectQueue::GAIN) {
            return null;
        }
        return ['card_id' => $head['card_id'], 'player_id' => $head['player_id']];
    }

    private function dropCurrent(): void
    {
        $this->queue->pop();
    }

    // ---- 状態 44 ----

    /**
     * 解決待ちの先頭から、選択が要る効果に当たるまで自動で進める（EffectRunner::drain）。
     * 選択が要るなら遷移（exclude／freeAcquire／blackHole。ABYSS の効果は effect）と手番のプレイヤーを返し、尽きたら finished。
     * 獲得者が AI なら、選択は AiEffectPolicy の動きでその場で解決して続ける（AI は人の選択の状態に入らない。020 §4）。
     * そのとき出た通知は、結果の通知に積んで返す。
     */
    public function next(): ExploreStepResult
    {
        return $this->runner->drain();
    }

    /**
     * 獲得の出来事の、STANDARD の効果 1 つの解決（EffectRunner が呼ぶ。5A の状態 44 の動き）。
     * 選択が要る人に向かう遷移（exclude／freeAcquire／blackHole）と手番のプレイヤーを返す。続けるなら遷移名は null。
     *
     * @param array{kind: string, player_id: int, card_id: int, card_no: int, origin: string, step: int, ctx: array<string, mixed>} $entry
     */
    private function resolveStandardGain(array $entry, EffectDefinition $effect): ExploreStepResult
    {
        $card = $this->cards->get($entry['card_id']);
        $player = $entry['player_id'];
        $notifications = [];
        switch ($effect->kind) {
            case EffectKind::MarkTopAfterShuffle:
                // 143: 獲得したら記録する（017 U-08 の (a)。`only_phase` は外した）。138 の入れ替えは獲得ではないので、準備フェイズでは記録が起きない
                $records = $this->globals->topAfterShuffle();
                $records[] = ['player_id' => $player, 'card_no' => $card->cardNo];
                $this->globals->setTopAfterShuffle($records);
                $this->dropCurrent();
                break;
            case EffectKind::AcquireExcludePrep:
                if ($this->prepCandidates($player) === []) {
                    $this->dropCurrent();
                    break;
                }
                if (AiSeat::isAi($player)) {
                    array_push($notifications, ...$this->resolveAiChoice('exclude', $player));
                    break;
                }
                return new ExploreStepResult('exclude', $notifications, $player);
            case EffectKind::FreeAcquire:
                $candidates = $this->freeCandidates($player);
                if ($candidates['rows'] === [] && $candidates['decks'] === [] && $candidates['unknown'] === null) {
                    $this->dropCurrent();
                    break;
                }
                if (AiSeat::isAi($player)) {
                    array_push($notifications, ...$this->resolveAiChoice('freeAcquire', $player));
                    break;
                }
                return new ExploreStepResult('freeAcquire', $notifications, $player);
            case EffectKind::ExcludeFromDeck:
                if ($this->deckCandidates($player) === []) {
                    $this->dropCurrent();
                    break;
                }
                if (AiSeat::isAi($player)) {
                    array_push($notifications, ...$this->resolveAiChoice('blackHole', $player));
                    break;
                }
                return new ExploreStepResult('blackHole', $notifications, $player);
            default:
                $this->dropCurrent();
        }
        return new ExploreStepResult(null, $notifications);
    }

    /**
     * AI の強制の効果の選択を、AiEffectPolicy の動きで解決する（020 §4-3。107・136・155。Q636）。
     * 解決の適用と通知は、人・ゾンビと同じ経路（excludePrepRequired・freeAcquire・excludeDeck）を通す。
     * 選べる対象がなければ何もせず、先頭の解決待ちを外す（E-12・E-13）。
     *
     * @param string $transition 人なら向かう遷移（exclude／freeAcquire／blackHole）
     * @return list<Notification>
     */
    private function resolveAiChoice(string $transition, int $playerId): array
    {
        switch ($transition) {
            case 'exclude':
                $cardId = $this->ai->rigTarget($this->prepCandidates($playerId));
                if ($cardId === null) {
                    $this->dropCurrent();
                    return [];
                }
                return $this->excludePrepRequired($playerId, $cardId)->notifications;
            case 'freeAcquire':
                $target = $this->ai->freeAcquireTarget($this->freeCandidates($playerId));
                if ($target === null) {
                    $this->dropCurrent();
                    return [];
                }
                return $this->freeAcquire($playerId, $target['type'], $target['ref'])->notifications;
            default:
                return $this->excludeDeck($playerId, $this->ai->deckExclusion($this->deckCandidates($playerId)))->notifications;
        }
    }

    // ---- 107・158（状態 45・51） ----

    /**
     * 準備場の表向きのカード（横向きを含む。裏向きの別置き場は除く）。046 は付加カードごと 1 つの候補。
     *
     * @return list<Card>
     */
    public function prepCandidates(int $playerId): array
    {
        return $this->cards->list(Zone::Prep, $playerId);
    }

    /**
     * 除外の履歴に出すカード名（英語）。文字を直書きすると改名で古くなるので、カードの定義から引く（I-82）。
     */
    public static function cardNameEn(CardKey $key): string
    {
        return CardDefinitions::getById($key->value)?->nameEn ?? $key->value;
    }

    /**
     * 004（状態 45）。必ず 1 枚を除外する。
     *
     * @throws ExploreRuleViolation
     */
    public function excludePrepRequired(int $playerId, int $cardId): ExploreStepResult
    {
        $this->assertCurrent($playerId, CardKey::ColonyCamp);
        $card = $this->pickPrep($playerId, $cardId);
        $this->dropCurrent(); // 除外が積む除外時の出来事（ABYSS）が、この解決待ちの前（先頭）に並ぶように、先に外す
        $notifications = [$this->removal->remove($playerId, $card, self::cardNameEn(CardKey::ColonyCamp)), $this->prepCount($playerId)];

        return new ExploreStepResult('done', $notifications);
    }

    /**
     * 058（状態 51）。最大 1 枚（null は除外しない）。お守りの所有権の移動直後（帰還フェイズ①）なので列は使わない。
     *
     * @throws ExploreRuleViolation
     */
    public function excludePrepOptional(int $playerId, ?int $cardId): ExploreStepResult
    {
        if ($this->cards->heldAmulet($playerId) === null) {
            throw new ExploreRuleViolation(ExploreRuleViolation::NOT_YOUR_TURN);
        }
        $notifications = [];
        if ($cardId !== null && $cardId > 0) {
            $card = $this->pickPrep($playerId, $cardId);
            $notifications = [$this->removal->remove($playerId, $card, self::cardNameEn(CardKey::WardCharm)), $this->prepCount($playerId)];
        }
        return new ExploreStepResult('done', $notifications);
    }

    /**
     * zombie の 004: 名声が最小のカード（同点は探査力が最小、さらに同点はカード ID 最小。006 §7）。
     */
    public function zombieExcludeRequired(int $playerId): ExploreStepResult
    {
        $best = null;
        foreach ($this->prepCandidates($playerId) as $card) {
            $def = CardDefinitions::get(sprintf('%03d', $card->cardNo));
            $key = [$def->fame ?? 0, $def->power ?? 0, $card->id];
            if ($best === null || $key < $best[0]) {
                $best = [$key, $card];
            }
        }
        if ($best === null) {
            $this->dropCurrent();
            return new ExploreStepResult('done', []);
        }
        return $this->excludePrepRequired($playerId, $best[1]->id);
    }

    /**
     * @throws ExploreRuleViolation
     */
    private function pickPrep(int $playerId, int $cardId): Card
    {
        foreach ($this->prepCandidates($playerId) as $card) {
            if ($card->id === $cardId) {
                return $card;
            }
        }
        throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
    }

    // ---- 136（状態 46） ----

    /**
     * 136 の候補: 実効コスト 4 以下（`max_cost`）の探査場のカード。列のカード（他のプレイヤーが 108 で予約したものは除く。Q125）と、
     * 探査山札の上と、未確認帯域のカード（Unknown。そのゲームの 1 枚。まだ探査場にあるときだけ）。コストは、いま効いているコストの増減を反映した後の値で見る（Q319）。
     * Unknown の実効コストは探査のときと同じ計算（印字のコスト 10・12・13 に [未確認帯域] への増減を足す）。STANDARD では 8 までしか下がらないので 136 には届かない（Q559。021 §6-5d）。
     * 129・130 の探査禁止は、効果による獲得を止めない（Q134・Q437）ので見ない。
     * ABYSS の A109・A114（獲得して山札の上へ）・A145 は、同じ候補をコスト上限（max_cost）だけ変えて使う。
     *
     * @param int|null $maxCost コスト上限（null なら 136 の上限）
     * @return array{rows: list<Card>, decks: list<int>, unknown: Card|null}
     */
    public function freeCandidates(int $playerId, ?int $maxCost = null): array
    {
        $locked = $this->globals->lockedCard();
        $context = $this->costContext === null ? new CostContext() : ($this->costContext)($playerId);
        $maxCost ??= (int) (CardDefinitions::get(CardKey::DustVacuum->cardNo())?->effectsFor(Trigger::Gain)[0]->params['max_cost'] ?? 0);
        $rows = [];
        $decks = [];
        foreach ($this->globals->exploreCosts() as $cost) {
            foreach ($this->cards->list(Zone::Row, $cost) as $card) {
                if ($locked !== null && $locked['card_id'] === $card->id && $locked['player_id'] !== $playerId) {
                    continue;
                }
                $symbols = CardDefinitions::get(sprintf('%03d', $card->cardNo))->symbols ?? [];
                if ($context->effective($cost, $symbols) <= $maxCost) {
                    $rows[] = $card;
                }
            }
            if ($this->cards->count(Zone::ExploreDeck, $cost) > 0 && $context->effective($cost, [CostContext::pileSymbol($cost)]) <= $maxCost) {
                $decks[] = $cost;
            }
        }
        $unknown = $this->cards->list(Zone::Unknown)[0] ?? null;
        if ($unknown !== null && $context->effective(UnknownBand::cost($unknown->cardNo), [Symbol::Unknown]) > $maxCost) {
            $unknown = null;
        }
        return ['rows' => $rows, 'decks' => $decks, 'unknown' => $unknown];
    }

    /**
     * @param string $type 'row'（ref = カード ID）・'deck'（ref = 山札のコスト）・'unknown'（ref = Unknown のカード ID）
     * @throws ExploreRuleViolation
     */
    public function freeAcquire(int $playerId, string $type, int $ref): ExploreStepResult
    {
        $this->assertCurrent($playerId, CardKey::DustVacuum);
        $candidates = $this->freeCandidates($playerId);
        $slot = null;
        $cost = 0;
        if ($type === 'row') {
            $card = null;
            foreach ($candidates['rows'] as $each) {
                if ($each->id === $ref) {
                    $card = $each;
                }
            }
            if ($card === null) {
                throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
            }
            $slot = $card->order;
            $cost = $card->locationArg;
        } elseif ($type === 'deck') {
            if (!in_array($ref, $candidates['decks'], true)) {
                throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
            }
            $card = $this->cards->peekTop(Zone::ExploreDeck, $ref, 1)[0];
            $cost = $ref;
        } elseif ($type === 'unknown') {
            $card = $candidates['unknown'];
            if ($card === null || $card->id !== $ref) {
                throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
            }
            $cost = $this->effectiveCost($playerId, UnknownBand::cost($card->cardNo), [Symbol::Unknown]);
        } else {
            throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
        }

        $this->cards->moveToAcquired($card, $playerId);
        $this->dropCurrent();
        $symbols = $type === 'deck' ? [CostContext::pileSymbol($cost)] : (CardDefinitions::get(sprintf('%03d', $card->cardNo))->symbols ?? []);
        // 獲得した 1 枚の獲得時効果を、その場で連鎖して解決する（コストは A145 のために ABYSS のゲームの列に残す。Unknown の $cost は実効コスト済み）
        $this->enqueue($card->id, $playerId, true, $this->globals->isAbyss() ? ($type === 'unknown' ? $cost : $this->effectiveCost($playerId, $cost, $symbols)) : null);

        $notifications = [new Notification(
            null,
            'cardAcquired',
            clienttranslate('${player_name} gains ${card_name} for free'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card' => DrawEffects::cardView($card),
                'card_name' => DrawEffects::nameOf($card->cardNo),
                'card_no' => $card->cardNo,
                'from' => $type,
                'cost' => $cost,
                'slot' => $slot,
                'free' => true,
                'additional' => false,
                'i18n' => ['card_name'],
            ],
        )];
        if ($type === 'unknown') {
            // 探査で獲得したときと同じ（ExplorePhase::explore）。そのラウンドの終わりにゲームが終わる（Q559）
            $this->globals->setUnknownAcquirer($playerId);
            array_push($notifications, ...GameEndTrigger::trigger($this->globals, $this->playerName, GlobalValues::END_UNKNOWN, $playerId));
        }
        $counters = ['players' => [$playerId => ['acquiredCount' => $this->cards->count(Zone::Acquired, $playerId)]]];
        if ($type === 'deck') {
            $counters['piles'] = [$cost => $this->cards->count(Zone::ExploreDeck, $cost)];
        }
        $notifications[] = new Notification(null, 'countersUpdate', '', $counters);

        return new ExploreStepResult('acquired', $notifications);
    }

    /**
     * zombie の 136: 列の候補のうち名声が最大のカード（同点はカード ID 最小）。なければ山札（コスト 2、なければ 4）の上。
     * 候補が Unknown だけのときは Unknown（強制の効果。ゲームが終わる）。
     */
    public function zombieFreeAcquire(int $playerId): ExploreStepResult
    {
        $candidates = $this->freeCandidates($playerId);
        if ($candidates['rows'] === [] && $candidates['decks'] === [] && $candidates['unknown'] !== null) {
            return $this->freeAcquire($playerId, 'unknown', $candidates['unknown']->id); // ほかに候補がないときだけ（強制の効果）
        }
        $best = null;
        foreach ($candidates['rows'] as $card) {
            $fame = CardDefinitions::get(sprintf('%03d', $card->cardNo))->fame ?? 0;
            if ($best === null || $fame > $best[0] || ($fame === $best[0] && $card->id < $best[1]->id)) {
                $best = [$fame, $card];
            }
        }
        if ($best !== null) {
            return $this->freeAcquire($playerId, 'row', $best[1]->id);
        }
        return $this->freeAcquire($playerId, 'deck', $candidates['decks'][0] ?? 0);
    }

    // ---- 155（状態 47） ----

    /**
     * 055 の候補: 自分のデッキ全体（山札・準備場・獲得・別置き場の裏向き。お守りを除く）。046 は付加カードごと 1 つの候補。
     * 山の順序を漏らさないよう card_no の昇順（同じなら絵柄）で返す。
     *
     * @return list<Card>
     */
    public function deckCandidates(int $playerId): array
    {
        $cards = [];
        foreach (Zone::deckZones() as $zone) {
            foreach ($this->cards->list($zone, $playerId) as $card) {
                $cards[] = $card;
            }
        }
        usort($cards, static fn(Card $a, Card $b): int => [$a->cardNo, $a->art] <=> [$b->cardNo, $b->art]);
        return $cards;
    }

    /**
     * 本人にだけ送るデッキ全体の券面（解決中の 055 のみ。007 §7.5）。付加カードは 046 の中に入れる。
     *
     * @return list<array{id: int, cardNo: int, art: int, zone: string, attached: array{id: int, cardNo: int, art: int}|null}>
     */
    public function deckViewFor(int $playerId): array
    {
        $current = $this->current();
        if ($current === null || $current['player_id'] !== $playerId || !$this->cards->get($current['card_id'])->is(CardKey::BlackHoleGenerator)) {
            return [];
        }
        $view = [];
        foreach ($this->deckCandidates($playerId) as $card) {
            $attached = $this->cards->attachedTo($card)[0] ?? null;
            $view[] = DrawEffects::cardView($card) + [
                'zone' => $card->zone->value,
                'sideways' => $card->sideways,
                'attached' => $attached === null ? null : DrawEffects::cardView($attached),
            ];
        }
        return $view;
    }

    /**
     * @param list<int> $cardIds 0〜2 枚（重複なし）
     * @throws ExploreRuleViolation
     */
    public function excludeDeck(int $playerId, array $cardIds): ExploreStepResult
    {
        $this->assertCurrent($playerId, CardKey::BlackHoleGenerator);
        $cardIds = array_values(array_unique($cardIds));
        if (count($cardIds) > 2) {
            throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
        }
        $candidates = [];
        foreach ($this->deckCandidates($playerId) as $card) {
            $candidates[$card->id] = $card;
        }
        $chosen = [];
        foreach ($cardIds as $id) {
            if (!isset($candidates[$id])) {
                throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
            }
            $chosen[] = $candidates[$id];
        }

        $this->dropCurrent(); // 除外が積む除外時の出来事（ABYSS）が、この解決待ちの前（先頭）に並ぶように、先に外す
        $notifications = $this->removal->removeAll($playerId, $chosen, self::cardNameEn(CardKey::BlackHoleGenerator));
        if ($chosen !== []) {
            // 解決後は本人のクライアントが覚えている山札・別置き場の ID を使えなくする（007 §7.5）
            $hidden = [...$this->cards->list(Zone::Deck, $playerId), ...$this->cards->list(Zone::Facedown, $playerId)];
            $this->cards->hideIds($hidden);
            $notifications[] = $this->prepCount($playerId);
        }

        return new ExploreStepResult('done', $notifications);
    }

    // ---- 内部 ----

    /**
     * 先頭の解決待ちが、そのプレイヤーの指定のカードの獲得時効果であること。
     *
     * @throws ExploreRuleViolation
     */
    private function assertCurrent(int $playerId, CardKey $key): void
    {
        $current = $this->current();
        if ($current === null || $current['player_id'] !== $playerId || !$this->cards->get($current['card_id'])->is($key)) {
            throw new ExploreRuleViolation(ExploreRuleViolation::NOT_YOUR_TURN);
        }
    }

    /**
     * 除外後の各置き場の枚数をクライアントへ（公開情報）。
     */
    private function prepCount(int $playerId): Notification
    {
        $counts = [
            'prepCount' => $this->cards->count(Zone::Prep, $playerId),
            'deckCount' => $this->cards->count(Zone::Deck, $playerId),
            'facedownCount' => $this->cards->count(Zone::Facedown, $playerId),
            'acquiredCount' => $this->cards->count(Zone::Acquired, $playerId),
            'rigCards' => $this->calculator->rigCards($playerId),
        ];
        if ($this->globals->isAbyss()) {
            $counts['dockCount'] = $this->cards->count(Zone::Dock, $playerId);
        }
        return new Notification(null, 'countersUpdate', '', ['players' => [$playerId => $counts]]);
    }
}
