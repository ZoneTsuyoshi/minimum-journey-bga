<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiEffectPolicy;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * ABYSS の、カードを動かす効果の実行（021 §4-2。I-43a で A104・A105・A109・A114・A115・A122、I-44a1 でドロー時の 14 枚を足した）。
 * 選択が要る効果は要求（EffectRequests）を作り、AI はその場で AiEffectPolicy の動きを適用して続ける（要求を持たない。020 §4）。
 * 選択を受けたら apply() で適用する。新しい出来事（整備・除外・獲得）は、DockService・CardRemoval・この中が EffectQueue の先頭に積む。
 *
 * 効果は variant()（種類 + params から決まる実装の名前）で分ける。実装する効果:
 *   - peek（DECK_TOP_PEEK の DOCK_OR_RETURN・BANISH_OR_RETURN）: A104・A115。山札の上 1 枚を見て、整備／除外か上に戻すかを選ぶ（assign）。山札が空なら何もしない
 *   - peekEach（EACH_DEST）: A147。山札の上 3 枚（なければあるだけ）を見て、各カードの行き先（整備・除外・上・下）を選ぶ（assign）。
 *     上に置くカードが 2 枚以上なら、その順を選ぶ（order。先頭が一番上）。下に置くカードが 2 枚以上なら、その順を選ぶ（order。先頭が山札の中に近い側）
 *   - banishGain（BANISH_THEN_GAIN_TO_TOP）: A132。山札の上 1 枚を見て、除外するか決める（assign。任意）。除外したら、除外時の効果を先に解決してから、
 *     そのカードのコスト +2 以下を 1 枚獲得して山札の上に置く（続きの効果。stage = gain）
 *   - pile（CARD_DISPOSE の pile）: A105・A122。山札から count 枚を選んで整備する（pick）。filter の symbol で絞る。then の shuffleDeck でシャッフルする。
 *     山札が空なら何もしない。絞った候補が 0 枚でも山札を見たのでシャッフルする（021 未確定 No.8 の暫定案）
 *   - prev（CARD_DISPOSE の prev）: A103。直前のカードを整備してよい（confirm。任意）。整備したら、整備時の効果を先に解決してから補充 1（stage = refill）
 *   - topN（CARD_DISPOSE の deckTop）: A131。山札の上 N 枚を整備する（選択なし）。整備時の効果を先に解決してから、整備場の 1 枚を山札の上に置いてよい（pick。stage = putBack）
 *   - deckUpTo（CARD_DISPOSE の deck、整備場を含まない）: A146。デッキ（山札・準備場・獲得したカード・裏向き）の count 枚まで（0 枚可）を整備して、山札をシャッフルする（pick）
 *   - dockTurn（DOCK_TURN）: A102・A127。整備場の縦のカードを横にする（pick。A102 は 1 枚まで任意、A127 は好きな枚数）
 *   - dockToTop（DOCK_MOVE の dock → deckTop）: A106。整備場の 1 枚を山札の上に置いてよい（pick。任意）
 *   - dockSwapRow（DOCK_MOVE の SWAP_WITH_ROW）: A134。整備場の 1 枚を、同じコストの探査列の 1 枚と入れ替えてよい（pick を 2 回。任意）
 *   - search（DECK_SEARCH_TO_TOP の count 付き）: A143。探索してよい（confirm。任意）。する場合、山札から count 枚を選んで山札の上に置き、シャッフルする（pick。選んだ順が上から）
 *   - deckBanishDock（CARD_DISPOSE の deck・dest banish）: A133。デッキ（整備場を含む）の 5 枚までを除外し（pick。0 枚可）、除外時の効果を先に解決してから、
 *     同じ数を除外場から整備する（pick。いま除外したカードも選べる。Q384。stage = fromVoid。除外場がそれより少なければあるだけ）。整備は獲得ではない（Q364）
 *   - deckBanishAny（EXCLUDE_FROM_DECK の count any）: A142。デッキ（整備場を含む）の好きな枚数（0 枚可）を除外する（pick）
 *   - deckDock（CARD_DISPOSE の deck・dest dock・整備場を含む宣言）: A149 の獲得時。デッキの 5 枚まで（0 枚可）を整備する（pick）。整備場のカードは選べない（Q521）
 *   - deckDockBanish（CARD_DISPOSE の deck・dest [dock, banish]）: A156（お守り（強）の獲得時）。デッキの 2 枚まで（0 枚可）を選び（pick）、1 枚ずつ整備か除外を選ぶ（assign。stage = assignDest）。
 *     整備場のカードは除外だけ選べる（Q521）
 *   - gainedDock（CARD_DISPOSE の gained）: A107（探査中の反応）。獲得したカードを整備してよい（confirm。任意）。獲得時の効果をすべて解決した後（Q472）
 *   - additionalGain（ADDITIONAL_GAIN_ON_GAIN）: A145（整備中(獲得時)）。獲得したカードより 2 以上低いコストをもう 1 枚獲得する（pick。強制。候補がなければ何もしない）。
 *     1 ラウンドに 1 回（獲得したときに使い切る。Q353）。獲得したカードの獲得時の効果も解決する
 *   - gainToTop: A109・A114。探査列・探査山札の上の、コスト max_cost 以下の 1 枚を獲得して山札の上に置く（pick。強制）。候補がなければ何もしない。
 *     置いたカードの獲得の出来事を積む（獲得時の効果は、山札の上に置いた後に解決する。Q370）
 *
 * 効果の続き（整備時の効果を先に解決してから行う動き）は、効果の列の先頭に、同じ効果を stage つきで積む（EffectQueue::effect の ctx。R10）。
 * 観測衛星が借りた効果・付加カードの効果は、ctx の effect_no（効果の定義を持つカード）と anchor_id（「直前」の基準のカード）で動く。
 *
 * @phpstan-import-type EffectEntry from GlobalValues
 */
final class DisposeEffects
{
    public const PROMPT_PEEK_DOCK = 'peekDockOrReturn';
    public const PROMPT_PEEK_BANISH = 'peekBanishOrReturn';
    public const PROMPT_PILE_DOCK = 'pileDock';
    public const PROMPT_GAIN_TO_TOP = 'gainToTop';
    public const PROMPT_PEEK_BANISH_GAIN = 'peekBanishThenGain';
    public const PROMPT_PEEK_EACH = 'peekEach';
    public const PROMPT_ORDER_TOP = 'orderOnTop';
    public const PROMPT_ORDER_BOTTOM = 'orderOnBottom';
    public const PROMPT_DOCK_PREVIOUS = 'dockPrevious';
    public const PROMPT_DOCK_TO_TOP = 'dockToDeckTop';
    public const PROMPT_DECK_DOCK = 'deckDock';
    public const PROMPT_DOCK_TURN = 'dockTurn';
    public const PROMPT_SWAP_DOCK_CARD = 'swapDockCard';
    public const PROMPT_SWAP_ROW_CARD = 'swapRowCard';
    public const PROMPT_SEARCH_CONFIRM = 'searchConfirm';
    public const PROMPT_SEARCH_PICK = 'searchToTop';
    public const PROMPT_DECK_BANISH = 'deckBanish';
    public const PROMPT_VOID_DOCK = 'voidDock';
    public const PROMPT_DECK_DOCK_BANISH = 'deckDockOrBanish';
    public const PROMPT_ASSIGN_DOCK_BANISH = 'assignDockOrBanish';
    public const PROMPT_DOCK_GAINED = 'dockGained';
    public const PROMPT_ADDITIONAL_GAIN = 'additionalGain';
    public const PROMPT_GAIN_ORDER = 'gainOrder';
    public const PROMPT_DRAW_TWICE = 'drawTwice';
    public const PROMPT_SWAP_SELF = 'swapBoltDock';
    public const PROMPT_SWAP_DRAWN = 'swapBoltDrawn';
    public const PROMPT_BOTTOM_REFILL = 'anomalyBottomRefill';
    public const PROMPT_DRAW_ORDER = 'drawOrder';
    public const PROMPT_RIG_DOCK = 'rigDock';
    public const PROMPT_DOCK_KEEP = 'dockKeep';
    public const PROMPT_RETURN_NEXT = 'returnNext';
    public const PROMPT_RETURN_DOCK = 'returnDock';
    /** A111。獲得したお守りを裏返してよい（confirm。任意） */
    public const PROMPT_FLIP_AMULET = 'flipAmulet';
    /** 帰還のシャッフルの後に山札の上に置くカード（143・A148）が同じ人に 2 枚以上あるとき、置く順を選ぶ（order） */
    public const PROMPT_TOP_ORDER = 'returnTopOrder';

    /** assign・pick の行き先の値（021 §4-2 の dest） */
    public const DEST_DOCK = 'dock';
    public const DEST_BANISH = 'banish';
    public const DEST_DECK_TOP = 'deckTop';
    public const DEST_DECK_BOTTOM = 'deckBottom';
    public const DEST_SIDEWAYS = 'sideways';
    public const DEST_ROW = 'row';

    /** 効果の続き（ctx の stage） */
    public const STAGE_GAIN = 'gain';
    public const STAGE_REFILL = 'refill';
    public const STAGE_PUT_BACK = 'putBack';
    public const STAGE_SWAP_ROW = 'swapRow';
    public const STAGE_SEARCH_PICK = 'searchPick';
    public const STAGE_ORDER_TOP = 'orderTop';
    public const STAGE_ORDER_BOTTOM = 'orderBottom';
    public const STAGE_FROM_VOID = 'fromVoid';
    public const STAGE_ASSIGN_DEST = 'assignDest';
    /** 同じ優先度の自分の効果を解決する順の選択（R3。DrawResolver が要求を作り、答えは draw_order に書く） */
    public const STAGE_DRAW_ORDER = 'drawOrder';
    /** 帰還フェイズで、次に解決する行を選ぶ（要求は効果の定義を持たない。021 §6-7b） */
    public const STAGE_RETURN_NEXT = 'returnNext';
    /** A128 の持ち主が、帰還整備をするかを選ぶ（要求は効果の定義を持たない） */
    public const STAGE_RETURN_DOCK = 'returnDock';
    /** 山札の上に置く順の選択（要求は効果の定義を持たない。ReturnPhase::shuffleStep が作る） */
    public const STAGE_TOP_ORDER = 'returnTopOrder';

    private const V_PEEK = 'peek';
    private const V_PEEK_EACH = 'peekEach';
    private const V_BANISH_GAIN = 'banishGain';
    private const V_PILE = 'pile';
    private const V_PREV = 'prev';
    private const V_TOP_N = 'topN';
    private const V_DECK_UP_TO = 'deckUpTo';
    private const V_DOCK_TURN = 'dockTurn';
    private const V_DOCK_TO_TOP = 'dockToTop';
    private const V_DOCK_SWAP_ROW = 'dockSwapRow';
    private const V_SEARCH = 'search';
    private const V_GAIN_TO_TOP = 'gainToTop';
    private const V_DECK_BANISH_DOCK = 'deckBanishDock';
    private const V_DECK_BANISH_ANY = 'deckBanishAny';
    private const V_DECK_DOCK = 'deckDock';
    private const V_DECK_DOCK_BANISH = 'deckDockBanish';
    private const V_GAINED_DOCK = 'gainedDock';
    private const V_ADDITIONAL_GAIN = 'additionalGain';
    private const V_DRAW_TWICE = 'drawTwice';
    private const V_SWAP_SELF = 'swapSelf';
    private const V_SWAP_DRAWN = 'swapDrawn';
    private const V_BOTTOM_REFILL = 'bottomRefill';
    private const V_RIG_DOCK = 'rigDock';
    private const V_KEEP_STATE = 'keepState';
    private const V_SELF_DOCK = 'selfDock';
    private const V_AMULET_FLIP = 'amuletFlip';

    /** @var callable(int): string */
    private $playerName;
    /** @var callable(int, int): array{rows: list<Card>, decks: list<int>, unknown?: Card|null} */
    private $freeCandidates;
    /** @var (callable(int, int, list<Symbol>): int)|null */
    private $effectiveCost;
    private readonly DrawEffects $drawEffects;
    private readonly EffectSources $sources;

    /**
     * @param callable(int): string $playerName
     * @param callable(int, int): array{rows: list<Card>, decks: list<int>, unknown?: Card|null} $freeCandidates 探査場の、コスト上限以下の獲得できるカード
     *     （人・コスト上限。AcquirePhase::freeCandidates）
     * @param GlobalValues|null $globals 探査列のカードを入れ替えるとき（A134）、108 の予約を外すのに使う。A145 の「1 ラウンドに 1 回」・A107 の探査中の条件も読む
     * @param GainEvents|null $gainEvents 獲得した（効果で獲得して山札の上へ置いた・A145 で獲得した）カードの獲得の出来事を作る（なければ獲得の出来事だけ）
     * @param (callable(int, int, list<Symbol>): int)|null $effectiveCost 人・コスト段・所属から、増減を反映したコスト（AcquirePhase::effectiveCost。なければ印刷のコスト）
     */
    public function __construct(
        private readonly CardRepository $cards,
        callable $playerName,
        private readonly DockService $dock,
        private readonly CardRemoval $removal,
        private readonly EffectQueue $queue,
        private readonly AiEffectPolicy $ai,
        callable $freeCandidates,
        private readonly ?GlobalValues $globals = null,
        private readonly ?GainEvents $gainEvents = null,
        ?callable $effectiveCost = null,
    ) {
        $this->playerName = $playerName;
        $this->freeCandidates = $freeCandidates;
        $this->effectiveCost = $effectiveCost;
        $this->drawEffects = new DrawEffects($cards, $playerName);
        $this->sources = new EffectSources($cards);
    }

    /**
     * この効果を実行できるか。
     */
    public static function supports(EffectDefinition $effect): bool
    {
        return self::variant($effect) !== null;
    }

    /**
     * 効果の実装の名前（種類と params から決まる）。実行できない効果は null。
     */
    public static function variant(EffectDefinition $effect): ?string
    {
        $params = $effect->params;
        return match ($effect->kind) {
            EffectKind::GainToTop => self::V_GAIN_TO_TOP,
            EffectKind::DeckTopPeek => match ($params['mode'] ?? '') {
                'DOCK_OR_RETURN', 'BANISH_OR_RETURN' => self::V_PEEK,
                'EACH_DEST' => self::V_PEEK_EACH,
                'BANISH_THEN_GAIN_TO_TOP' => self::V_BANISH_GAIN,
                default => null,
            },
            EffectKind::CardDispose => match ($params['source'] ?? '') {
                'pile' => self::V_PILE,
                'prev' => self::V_PREV,
                'deckTop' => self::V_TOP_N,
                'gained' => self::V_GAINED_DOCK,
                'rig' => ($params['dest'] ?? '') === 'dock' ? self::V_RIG_DOCK : null,
                'self' => ($params['dest'] ?? '') === 'dock' ? self::V_SELF_DOCK : null,
                'deck' => match (true) {
                    ($params['include_dock'] ?? true) === false => self::V_DECK_UP_TO,
                    is_array($params['dest'] ?? null) => self::V_DECK_DOCK_BANISH,
                    ($params['dest'] ?? '') === 'banish' => self::V_DECK_BANISH_DOCK,
                    ($params['dest'] ?? '') === 'dock' => self::V_DECK_DOCK,
                    default => null,
                },
                default => null,
            },
            EffectKind::ExcludeFromDeck => ($params['count'] ?? null) === 'any' ? self::V_DECK_BANISH_ANY : null,
            EffectKind::AdditionalGainOnGain => self::V_ADDITIONAL_GAIN,
            EffectKind::AmuletFlip => self::V_AMULET_FLIP,
            EffectKind::DockTurn => match (true) {
                ($params['from'] ?? '') === 'upright' && ($params['to'] ?? '') === 'sideways' => self::V_DOCK_TURN,
                ($params['mode'] ?? '') === 'KEEP_STATE' => self::V_KEEP_STATE,
                default => null,
            },
            EffectKind::DockMove => ($params['from'] ?? '') === 'dock' && ($params['to'] ?? '') === 'deckTop'
                ? self::V_DOCK_TO_TOP
                : (($params['mode'] ?? '') === 'SWAP_WITH_ROW' ? self::V_DOCK_SWAP_ROW : null),
            EffectKind::DeckSearchToTop => isset($params['count']) ? self::V_SEARCH : null,
            EffectKind::DrawTwice => self::V_DRAW_TWICE,
            EffectKind::DockSwapPrep => match ($params['mode'] ?? '') {
                'SELF_TO_DOCK' => self::V_SWAP_SELF,
                'DRAWN_TO_DOCK' => self::V_SWAP_DRAWN,
                default => null,
            },
            EffectKind::DeckBottomRefill => self::V_BOTTOM_REFILL,
            default => null,
        };
    }

    /**
     * 効果の実行を始める。選択が要る人には要求を返す（AI は要求を作らず、その場で適用する）。
     * AI は任意の効果を使わない（見る・公開する・シャッフルするも行わない。020 §4・No.8）。
     *
     * @param array<string, mixed> $ctx 列の要素の ctx（effect_no・anchor_id・stage など）
     */
    public function begin(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx = []): EffectStep
    {
        $variant = self::variant($effect) ?? throw new \LogicException('effect not supported: ' . $effect->kind->value);
        $stage = self::stageOf($ctx);
        if ($stage === null && AiSeat::isAi($playerId) && $this->ai->skipsOptional($effect)) {
            return new EffectStep();
        }
        if ($stage === GainEvents::STAGE_ORDER) {
            return $this->beginFollowOrder($playerId, $source, $trigger, $index, $ctx);
        }
        return match ($variant) {
            self::V_DECK_BANISH_DOCK => $stage === self::STAGE_FROM_VOID
                ? $this->beginFromVoid($playerId, $source, $trigger, $index, $ctx)
                : $this->beginDeckPick($playerId, $source, $effect, $trigger, $index, $ctx, true, null, self::PROMPT_DECK_BANISH, [self::DEST_BANISH]),
            self::V_DECK_BANISH_ANY => $this->beginDeckPick($playerId, $source, $effect, $trigger, $index, $ctx, true, null, self::PROMPT_DECK_BANISH, [self::DEST_BANISH]),
            self::V_DECK_DOCK => $this->beginDeckPick($playerId, $source, $effect, $trigger, $index, $ctx, false, null, self::PROMPT_DECK_DOCK, [self::DEST_DOCK]),
            self::V_DECK_DOCK_BANISH => $this->beginDeckPick($playerId, $source, $effect, $trigger, $index, $ctx, true, 2, self::PROMPT_DECK_DOCK_BANISH, [self::DEST_DOCK, self::DEST_BANISH]),
            self::V_GAINED_DOCK => $this->beginGainedDock($playerId, $source, $trigger, $index, $ctx),
            self::V_ADDITIONAL_GAIN => $this->beginAdditionalGain($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_PEEK => $this->beginPeek($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_PEEK_EACH => $this->beginPeekEach($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_BANISH_GAIN => $stage === self::STAGE_GAIN
                ? $this->beginGainToTop($playerId, $source, (int) ($ctx['max_cost'] ?? 0), $trigger, $index, $ctx)
                : $this->beginBanishGain($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_PILE => $this->beginPile($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_PREV => $stage === self::STAGE_REFILL
                ? $this->refill($playerId, $source)
                : $this->beginPrev($playerId, $source, $trigger, $index, $ctx),
            self::V_TOP_N => $stage === self::STAGE_PUT_BACK
                ? $this->beginDockToTop($playerId, $source, $trigger, $index, $ctx)
                : $this->beginTopN($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_DECK_UP_TO => $this->beginDeckUpTo($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_DOCK_TURN => $this->beginDockTurn($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_RIG_DOCK => $this->beginRigDock($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_SELF_DOCK => $this->beginSelfDock($playerId, $source),
            self::V_AMULET_FLIP => $this->beginAmuletFlip($playerId, $source, $trigger, $index, $ctx),
            self::V_KEEP_STATE => $this->beginKeepState($playerId, $source, $effect, $trigger, $index, $ctx),
            self::V_DOCK_TO_TOP => $this->beginDockToTop($playerId, $source, $trigger, $index, $ctx),
            self::V_DRAW_TWICE => $this->beginDrawnConfirm($playerId, $source, $trigger, $index, $ctx, self::PROMPT_DRAW_TWICE, false),
            self::V_SWAP_SELF => $this->beginSwapSelf($playerId, $source, $trigger, $index, $ctx),
            self::V_SWAP_DRAWN => $this->beginDrawnConfirm($playerId, $source, $trigger, $index, $ctx, self::PROMPT_SWAP_DRAWN, true),
            self::V_BOTTOM_REFILL => $this->beginDrawnConfirm($playerId, $source, $trigger, $index, $ctx, self::PROMPT_BOTTOM_REFILL, true),
            self::V_DOCK_SWAP_ROW => $this->beginSwapDock($playerId, $source, $trigger, $index, $ctx),
            self::V_SEARCH => $stage === self::STAGE_SEARCH_PICK
                ? $this->beginSearchPick($playerId, $source, $effect, $trigger, $index, $ctx)
                : $this->beginSearchConfirm($playerId, $source, $trigger, $index, $ctx),
            default => $this->beginGainToTop($playerId, $source, (int) ($effect->params['max_cost'] ?? 0), $trigger, $index, $ctx),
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
        $earlyStage = self::stageOf(self::ctxOf($request));
        if ($earlyStage === self::STAGE_DRAW_ORDER) {
            return $this->applyDrawOrder($request, $answer);
        }
        if ($earlyStage === self::STAGE_RETURN_NEXT) {
            return $this->applyReturnNext($request, $answer);
        }
        if ($earlyStage === self::STAGE_RETURN_DOCK) {
            return $this->applyReturnDock($request, $answer);
        }
        if ($earlyStage === self::STAGE_TOP_ORDER) {
            return $this->applyTopOrder($request, $answer);
        }
        $source = $this->cards->get((int) $request['card_id']);
        $trigger = Trigger::from((string) $request['trigger']);
        $index = (int) $request['index'];
        $ctx = self::ctxOf($request);
        $effect = $this->effectOf($source, $trigger, $index, $ctx);
        $playerId = (int) $request['player_id'];
        $variant = self::variant($effect) ?? throw new \LogicException('effect not supported: ' . $effect->kind->value);
        $stage = self::stageOf($ctx);

        if ($stage === GainEvents::STAGE_ORDER) {
            $order = is_array($answer) ? array_map('intval', $answer) : [];
            $this->queue->pushFront(GainEvents::orderedEntries($playerId, $ctx, $order, $this->cards));
            return new EffectStep();
        }
        return match ($variant) {
            self::V_DECK_BANISH_DOCK => $stage === self::STAGE_FROM_VOID
                ? $this->applyFromVoid($playerId, $source, $answer)
                : $this->applyDeckBanish($playerId, $source, $request, $answer, true),
            self::V_DECK_BANISH_ANY => $this->applyDeckBanish($playerId, $source, $request, $answer, false),
            self::V_DECK_DOCK => $this->applyDeckDock($playerId, $source, $answer),
            self::V_DECK_DOCK_BANISH => $stage === self::STAGE_ASSIGN_DEST
                ? $this->applyAssignDockBanish($playerId, $source, $answer)
                : $this->applyPickDockBanish($playerId, $source, $request, $answer),
            self::V_GAINED_DOCK => $this->applyGainedDock($playerId, $source, $request, $answer),
            self::V_ADDITIONAL_GAIN => $this->applyAdditionalGain($playerId, $source, $answer),
            self::V_PEEK => $this->applyPeek($playerId, $source, $request, $answer),
            self::V_PEEK_EACH => $this->applyPeekEach($playerId, $source, $request, $answer, $stage),
            self::V_BANISH_GAIN => $stage === self::STAGE_GAIN
                ? $this->applyGainToTop($playerId, $source, $answer)
                : $this->applyBanishGain($playerId, $source, $request, $answer),
            self::V_PILE => $this->applyPile($playerId, $source, $effect, $answer),
            self::V_PREV => $this->applyPrev($playerId, $source, $request, $answer),
            self::V_TOP_N, self::V_DOCK_TO_TOP => $this->applyDockToTop($playerId, $source, $answer),
            self::V_DRAW_TWICE => $this->applyDrawTwice($playerId, $answer),
            self::V_SWAP_SELF => $this->applySwapSelf($playerId, $source, $answer),
            self::V_SWAP_DRAWN => $this->applySwapDrawn($playerId, $source, $request, $answer),
            self::V_BOTTOM_REFILL => $this->applyBottomRefill($playerId, $source, $request, $answer),
            self::V_DECK_UP_TO => $this->applyDeckUpTo($playerId, $source, $answer),
            self::V_DOCK_TURN => $this->applyDockTurn($playerId, $source, $answer),
            self::V_RIG_DOCK => $this->applyRigDock($playerId, $source, $answer),
            self::V_KEEP_STATE => $this->applyKeepState($playerId, $answer),
            self::V_AMULET_FLIP => $this->applyAmuletFlip($request, $answer),
            self::V_DOCK_SWAP_ROW => $stage === self::STAGE_SWAP_ROW
                ? $this->applySwapRow($playerId, $source, $request, $answer)
                : $this->applySwapDock($playerId, $source, $request, $answer),
            self::V_SEARCH => $stage === self::STAGE_SEARCH_PICK
                ? $this->applySearchPick($playerId, $source, $answer)
                : $this->applySearchConfirm($playerId, $source, $request, $answer),
            default => $this->applyGainToTop($playerId, $source, $answer),
        };
    }

    // ---- 帰還フェイズの後半（A148・A111。021 §6-7c。I-45b） ----

    /**
     * A148 の獲得時: このカード自身を整備する（強制。選択なし。獲得したカードの置き場か山札の上から）。すでに整備場にある・ほかの場所にあるときは何もしない（Q341）。
     */
    private function beginSelfDock(int $playerId, Card $source): EffectStep
    {
        $card = $this->cards->getMany([$source->id])[$source->id] ?? null;
        if ($card === null || $card->locationArg !== $playerId || !in_array($card->zone, [Zone::Acquired, Zone::Deck], true)) {
            return new EffectStep();
        }
        $notifications = $this->dock->dock($playerId, [$card], $card->zone === Zone::Deck ? DockService::FROM_DECK_TOP : null, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * A111（帰還時 優先度 1）: 獲得したお守りを裏返してよい（する・しない。任意。AI は使わない）。持っているお守りがなければ何もしない。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginAmuletFlip(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $amulet = $this->cards->heldAmulet($playerId);
        if ($amulet === null) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::CONFIRM,
            $source,
            $trigger,
            $index,
            [DrawEffects::cardView($amulet) + ['zone' => $amulet->zone->value]],
            0,
            1,
            [],
            true,
            self::PROMPT_FLIP_AMULET,
            null,
            null,
            $ctx + ['amulet_id' => $amulet->id],
        );
        return $this->decide($request);
    }

    /**
     * お守りを裏返して（面を相手の面に書き換える。通知 amuletFlipped）、裏返した面の獲得時を、まだ出していなければ出す（Q432。出していれば出さない。Q515）。
     * 獲得時が動かす効果（A156）なら獲得の出来事を積み、準備場の 1 枚を任意で除外する効果（158）なら、その人を `return_progress.ward` に記録する（状態 55 が状態 51 へ送る）。
     *
     * @param array<string, mixed> $request
     */
    private function applyAmuletFlip(array $request, mixed $answer): EffectStep
    {
        if ($answer !== true) {
            return new EffectStep();
        }
        $playerId = (int) $request['player_id'];
        $amuletId = (int) (self::ctxOf($request)['amulet_id'] ?? 0);
        $amulet = $this->cards->getMany([$amuletId])[$amuletId] ?? null;
        if ($amulet === null || $amulet->zone !== Zone::Amulet || $amulet->locationArg !== $playerId) {
            return new EffectStep();
        }
        $back = CardDefinitions::get(sprintf('%03d', $amulet->cardNo))?->amuletBack;
        if ($back === null) {
            return new EffectStep();
        }
        $fromNo = $amulet->cardNo;
        $toNo = $back->typeId();
        $this->cards->setCardNo($amulet, $toNo);
        $flipped = $this->cards->get($amulet->id);
        $notifications = [new Notification(
            null,
            'amuletFlipped',
            clienttranslate('${player_name} flips the Amulet to ${card_name}'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'from_card_no' => $fromNo,
                'to_card_no' => $toNo,
                'card' => DrawEffects::cardView($flipped),
                'card_name' => DrawEffects::nameOf($toNo),
                'i18n' => ['card_name'],
            ],
        )];

        if ($this->globals !== null) {
            $progress = $this->globals->returnProgress();
            $faces = $progress['resolved'][$flipped->id] ?? [];
            if (!in_array($toNo, $faces, true)) {
                $progress['resolved'][$flipped->id] = [...$faces, $toNo];
                $gain = CardDefinitions::get(sprintf('%03d', $toNo))?->effectsFor(Trigger::Gain) ?? [];
                foreach ($gain as $effect) {
                    if (self::supports($effect) && $this->gainEvents !== null) {
                        $this->queue->pushFront($this->gainEvents->entries($playerId, $flipped, 'amulet'));
                        break;
                    }
                    if ($effect->kind === EffectKind::AcquireExcludePrep) {
                        $progress['ward'] = $playerId;
                    }
                }
            }
            $this->globals->setReturnProgress($progress);
        }
        return new EffectStep($notifications);
    }

    /**
     * 同じ人が山札の上に置くカードが 2 枚以上あるとき、選んだ順（先頭が先。最後が一番上。Q359）で置く。山札にないカードは置かない。
     *
     * @param array<string, mixed> $request
     */
    private function applyTopOrder(array $request, mixed $answer): EffectStep
    {
        $playerId = (int) $request['player_id'];
        $notifications = [];
        foreach (is_array($answer) ? array_map('intval', $answer) : [] as $id) {
            $card = $this->cards->getMany([$id])[$id] ?? null;
            if ($card === null || $card->zone !== Zone::Deck || $card->locationArg !== $playerId) {
                continue;
            }
            $this->cards->putOnTop($card, Zone::Deck, $playerId);
            $notifications[] = new Notification(
                null,
                'beaconPlaced',
                clienttranslate('${player_name} puts ${card_name} on top of their deck'),
                [
                    'player_id' => $playerId,
                    'player_name' => ($this->playerName)($playerId),
                    'card_name' => DrawEffects::nameOf($card->cardNo),
                    'i18n' => ['card_name'],
                ],
            );
        }
        return new EffectStep($notifications);
    }

    // ---- DECK_TOP_PEEK（A104・A115） ----

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginPeek(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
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
            $ctx,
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

    // ---- DECK_TOP_PEEK・EACH_DEST（A147） ----

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginPeekEach(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $cards = $this->cards->peekTop(Zone::Deck, $playerId, (int) ($effect->params['n'] ?? 3));
        if ($cards === []) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::ASSIGN,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => DrawEffects::cardView($c) + ['zone' => Zone::Deck->value], $cards),
            count($cards),
            count($cards),
            [self::DEST_DOCK, self::DEST_BANISH, self::DEST_DECK_TOP, self::DEST_DECK_BOTTOM],
            $effect->optional,
            self::PROMPT_PEEK_EACH,
            null,
            self::DEST_DECK_TOP,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 最初の回答（各カードの行き先）、上に置く順（stage = orderTop）、下に置く順（stage = orderBottom）。
     * 整備・除外は最初の回答で行い、上・下に置くカードは、その順が決まったら（1 枚以下なら続けて）置く。
     *
     * @param array<string, mixed> $request
     */
    private function applyPeekEach(int $playerId, Card $source, array $request, mixed $answer, ?string $stage): EffectStep
    {
        $ctx = self::ctxOf($request);
        $trigger = Trigger::from((string) $request['trigger']);
        $index = (int) $request['index'];
        if ($stage === self::STAGE_ORDER_TOP) {
            $order = is_array($answer) ? array_map('intval', $answer) : [];
            $this->placeOnTop($playerId, $order);
            return $this->askBottomOrder($playerId, $source, $trigger, $index, $ctx, self::intList($ctx['bottom_ids'] ?? []), []);
        }
        if ($stage === self::STAGE_ORDER_BOTTOM) {
            $this->placeOnBottom($playerId, is_array($answer) ? array_map('intval', $answer) : []);
            return new EffectStep([$this->dock->counters([$playerId])]);
        }

        /** @var array<int, string> $assignment */
        $assignment = is_array($answer) ? $answer : [];
        $notifications = [$this->deckLooked($playerId, 'top', count((array) $request['candidates']), $source)];
        $dockCards = [];
        $banishCards = [];
        $topIds = [];
        $bottomIds = [];
        foreach ((array) $request['candidates'] as $candidate) {
            $id = (int) ((array) $candidate)['id'];
            switch ($assignment[$id] ?? self::DEST_DECK_TOP) {
                case self::DEST_DOCK:
                    $dockCards[] = $this->cards->get($id);
                    break;
                case self::DEST_BANISH:
                    $banishCards[] = $this->cards->get($id);
                    break;
                case self::DEST_DECK_BOTTOM:
                    $bottomIds[] = $id;
                    break;
                default:
                    $topIds[] = $id;
            }
        }
        if ($dockCards !== []) {
            array_push($notifications, ...$this->dock->dock($playerId, $dockCards, DockService::FROM_DECK_TOP, $source));
        }
        if ($banishCards !== []) {
            array_push($notifications, ...$this->removal->removeAll($playerId, $banishCards, DrawEffects::nameOf($source->cardNo), $source));
        }
        if (count($topIds) >= 2) {
            $step = new EffectStep($notifications, $this->orderRequest($playerId, $source, $trigger, $index, $ctx, self::STAGE_ORDER_TOP, $topIds, self::PROMPT_ORDER_TOP, ['bottom_ids' => $bottomIds]));
            return $this->decideStep($step);
        }
        $this->placeOnTop($playerId, $topIds);
        return $this->askBottomOrder($playerId, $source, $trigger, $index, $ctx, $bottomIds, $notifications);
    }

    /**
     * 下に置くカードが 2 枚以上なら順の要求、そうでなければそのまま置く。
     *
     * @param array<string, mixed> $ctx
     * @param list<int> $bottomIds
     * @param list<Notification> $notifications
     */
    private function askBottomOrder(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx, array $bottomIds, array $notifications): EffectStep
    {
        if (count($bottomIds) >= 2) {
            return $this->decideStep(new EffectStep(
                $notifications,
                $this->orderRequest($playerId, $source, $trigger, $index, $ctx, self::STAGE_ORDER_BOTTOM, $bottomIds, self::PROMPT_ORDER_BOTTOM, []),
            ));
        }
        $this->placeOnBottom($playerId, $bottomIds);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * @param array<string, mixed> $ctx
     * @param list<int> $ids
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private function orderRequest(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx, string $stage, array $ids, string $prompt, array $more): array
    {
        $views = array_map(fn(int $id): array => DrawEffects::cardView($this->cards->get($id)) + ['zone' => Zone::Deck->value], $ids);
        return EffectRequests::build(
            $playerId,
            EffectRequests::ORDER,
            $source,
            $trigger,
            $index,
            $views,
            count($ids),
            count($ids),
            [],
            false,
            $prompt,
            $ids,
            null,
            [...$ctx, ...$more, 'stage' => $stage],
        );
    }

    /**
     * 山札の上に置く（先頭が一番上になる）。
     *
     * @param array<int> $ids
     */
    private function placeOnTop(int $playerId, array $ids): void
    {
        foreach (array_reverse($ids) as $id) {
            $this->cards->putOnTop($this->cards->get($id), Zone::Deck, $playerId);
        }
    }

    /**
     * 山札の下に置く（先頭が山札の中に近い側で、最後が一番下になる）。
     *
     * @param array<int> $ids
     */
    private function placeOnBottom(int $playerId, array $ids): void
    {
        foreach ($ids as $id) {
            $this->cards->putOnBottom($this->cards->get($id), Zone::Deck, $playerId);
        }
    }

    // ---- DECK_TOP_PEEK・BANISH_THEN_GAIN_TO_TOP（A132） ----

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginBanishGain(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $top = $this->cards->peekTop(Zone::Deck, $playerId, 1)[0] ?? null;
        if ($top === null) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::ASSIGN,
            $source,
            $trigger,
            $index,
            [DrawEffects::cardView($top) + ['zone' => Zone::Deck->value]],
            1,
            1,
            [self::DEST_BANISH, self::DEST_DECK_TOP],
            $effect->optional,
            self::PROMPT_PEEK_BANISH_GAIN,
            null,
            self::DEST_DECK_TOP,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 除外するなら、除外時の効果を先に解決してから（続きの効果を除外の出来事の後ろに積む。R10）、そのコスト +2 以下を獲得する。
     *
     * @param array<string, mixed> $request
     */
    private function applyBanishGain(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        /** @var array<int, string> $assignment */
        $assignment = is_array($answer) ? $answer : [];
        $card = $this->cards->get((int) ((array) ((array) $request['candidates'])[0])['id']);
        $notifications = [$this->deckLooked($playerId, 'top', 1, $source)];
        if (($assignment[$card->id] ?? self::DEST_DECK_TOP) === self::DEST_BANISH) {
            $cost = CardDefinitions::get(sprintf('%03d', $card->cardNo))->cost ?? 0;
            $this->queue->pushFront([$this->continuation(
                $playerId,
                $source,
                $request,
                self::STAGE_GAIN,
                ['max_cost' => $cost + 2],
            )]);
            $notifications[] = $this->removal->remove($playerId, $card, DrawEffects::nameOf($source->cardNo), $source);
            $notifications[] = $this->dock->counters([$playerId]);
        }
        return new EffectStep($notifications);
    }

    // ---- CARD_DISPOSE・source = pile（A105・A122） ----

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginPile(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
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
            null,
            null,
            $ctx,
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
            $this->hideDeckIds($playerId, $source);
        }
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    // ---- CARD_DISPOSE・source = prev（A103） ----

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginPrev(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $anchor = $this->cards->get(self::anchorId($ctx, $source));
        $prev = $this->drawEffects->prevCard($anchor);
        if ($prev === null) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::CONFIRM,
            $source,
            $trigger,
            $index,
            [DrawEffects::cardView($prev) + ['zone' => Zone::Prep->value]],
            0,
            1,
            [self::DEST_DOCK],
            true,
            self::PROMPT_DOCK_PREVIOUS,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 整備するなら、整備時の効果を先に解決してから（補充を続きの効果にして、整備の出来事の後ろに積む。R10）、補充 1 をする。
     *
     * @param array<string, mixed> $request
     */
    private function applyPrev(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        if ($answer !== true) {
            return new EffectStep();
        }
        $prev = $this->cards->get((int) ((array) ((array) $request['candidates'])[0])['id']);
        $this->queue->pushFront([$this->continuation($playerId, $source, $request, self::STAGE_REFILL, [])]);
        $notifications = $this->dock->dock($playerId, [$prev], null, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * 補充 1（山札の上 1 枚を準備場へ。補充はドローではないので、ドロー時の効果は出ない。Q057）。山札が 0 枚なら何もしない。
     */
    private function refill(int $playerId, Card $source): EffectStep
    {
        $drawn = $this->cards->drawTopToPrep($playerId);
        if ($drawn === null) {
            return new EffectStep();
        }
        return new EffectStep([
            $this->drawEffects->cardDrawn($playerId, $drawn, 'refill', DrawEffects::nameOf($source->cardNo)),
            $this->dock->counters([$playerId]),
        ]);
    }

    // ---- CARD_DISPOSE・source = deckTop（A131）・DOCK_MOVE（A106） ----

    /**
     * 山札の上から n 枚を整備する（選択なし。山札が n 枚に満たなければあるだけ）。整備時の効果を先に解決してから、整備場の 1 枚を山札の上に置いてよい。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginTopN(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $cards = $this->cards->peekTop(Zone::Deck, $playerId, (int) ($effect->params['n'] ?? 3));
        $request = ['player_id' => $playerId, 'card_id' => $source->id, 'trigger' => $trigger->value, 'index' => $index, 'ctx' => $ctx];
        $this->queue->pushFront([$this->continuation($playerId, $source, $request, self::STAGE_PUT_BACK, [])]);
        $notifications = $cards === [] ? [] : $this->dock->dock($playerId, $cards, DockService::FROM_DECK_TOP, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * 整備場の 1 枚（縦・横のどちらも）を山札の上に置いてよい（0 枚も選べる）。整備場が空なら何もしない。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginDockToTop(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $dockCards = $this->cards->list(Zone::Dock, $playerId);
        if ($dockCards === []) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => self::dockView($c), $dockCards),
            0,
            1,
            [self::DEST_DECK_TOP],
            true,
            self::PROMPT_DOCK_TO_TOP,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    private function applyDockToTop(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        if ($ids === []) {
            return new EffectStep();
        }
        $notifications = [$this->dock->moveOut($playerId, $this->cards->get($ids[0]), DockService::TO_DECK_TOP, $source)];
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    // ---- DOCK_TURN（A102・A127） ----

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginDockTurn(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $upright = array_values(array_filter(
            $this->cards->list(Zone::Dock, $playerId),
            static fn(Card $c): bool => !$c->sideways,
        ));
        if ($upright === []) {
            return new EffectStep();
        }
        $count = $effect->params['count'] ?? null;
        $upTo = is_array($count) && isset($count['upTo']) ? (int) $count['upTo'] : count($upright);
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => self::dockView($c), $upright),
            0,
            min($upTo, count($upright)),
            [self::DEST_SIDEWAYS],
            $effect->optional,
            self::PROMPT_DOCK_TURN,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 整備ではないので、整備時の効果は出ない（Q342）。
     */
    private function applyDockTurn(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        if ($ids === []) {
            return new EffectStep();
        }
        $cards = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
        $turned = $this->dock->turn($playerId, $cards, true, DockService::REASON_EFFECT, $source);
        return new EffectStep($turned === null ? [] : [$turned]);
    }

    // ---- 帰還時（A101・A108・A125・A149。021 §6-7・§6-7b） ----

    /**
     * 準備場のカード（付加カードを除く。準備した順）の整備（A101: [地球]を好きな枚数、A108: 表向き 1 枚（横向きも）、A125: 好きな枚数）。
     * A128 が整備場にあれば任意になる（0 枚を選べる。AI は任意の効果を使わないので何もしない。未確定 No.7）。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginRigDock(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $allOptional = $this->sources->hasAllOptional($playerId);
        if ($allOptional && AiSeat::isAi($playerId)) {
            return new EffectStep();
        }
        $symbol = self::filterSymbol($effect);
        $candidates = array_values(array_filter(
            $this->cards->list(Zone::Prep, $playerId),
            static fn(Card $c): bool => $symbol === null
                || (CardDefinitions::get(sprintf('%03d', $c->cardNo))?->hasSymbol($symbol) ?? false),
        ));
        if ($candidates === []) {
            return new EffectStep();
        }
        $count = $effect->params['count'] ?? null;
        $exact = is_array($count) && isset($count['exact']) ? min((int) $count['exact'], count($candidates)) : null;
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => DrawEffects::cardView($c) + ['zone' => Zone::Prep->value, 'sideways' => $c->sideways], $candidates),
            $exact === null || $allOptional ? 0 : $exact,
            $exact ?? count($candidates),
            [self::DEST_DOCK],
            $effect->optional || $allOptional || $exact === null,
            self::PROMPT_RIG_DOCK,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 整備場に置く。準備場を離れたカード・他の人のカードは数えない（回答の検査は候補にあるカードだけを通すので、ここでは起きない）。
     */
    private function applyRigDock(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        if ($ids === []) {
            return new EffectStep();
        }
        $cards = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
        $notifications = $this->dock->dock($playerId, $cards, null, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * A149 の帰還時: 整備場（縦・横とも。この帰還フェイズに整備したものも）の 3 枚までを選ぶ（0 枚可）。選んだカードは、山札の作り直しで混ぜず、向きも変えない（Q452）。
     * 選んだ ID は return_records の keep に記録するだけで、動かさない。AI は 0 枚。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginKeepState(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $dock = $this->cards->list(Zone::Dock, $playerId);
        if ($dock === []) {
            return new EffectStep();
        }
        $count = $effect->params['count'] ?? null;
        $upTo = is_array($count) && isset($count['upTo']) ? (int) $count['upTo'] : count($dock);
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => self::dockView($c), $dock),
            0,
            min($upTo, count($dock)),
            [],
            true,
            self::PROMPT_DOCK_KEEP,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    private function applyKeepState(int $playerId, mixed $answer): EffectStep
    {
        if ($this->globals === null) {
            return new EffectStep();
        }
        $records = $this->globals->returnRecords();
        $records['keep'][$playerId] = is_array($answer) ? array_map('intval', array_values($answer)) : [];
        $this->globals->setReturnRecords($records);
        return new EffectStep();
    }

    // ---- 帰還整備と、次に解決する行の選択（効果の定義を持たない要求。021 §6-7b） ----

    /**
     * 帰還整備（帰還整備の印を持つカードがある準備場の 1 枚。付加カードがあれば一緒に整備する。Q362）。
     * 強制なので、その場で整備場に横向きで置く（整備時の効果は列に積む）。A128 の持ち主（人）は任意（する／しないを聞く。Q343）。AI は A128 があれば整備しない（未確定 No.7）。
     *
     * @param Card $host 準備場のカード
     */
    public function beginReturnDock(int $playerId, Card $host): EffectStep
    {
        $host = $this->cards->get($host->id);
        if ($host->zone !== Zone::Prep || $host->locationArg !== $playerId) {
            return new EffectStep();
        }
        if (!$this->sources->hasAllOptional($playerId)) {
            return $this->dockOnReturn($playerId, $host);
        }
        if (AiSeat::isAi($playerId)) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::CONFIRM,
            $host,
            Trigger::Return,
            0,
            [DrawEffects::cardView($host) + ['zone' => Zone::Prep->value, 'sideways' => $host->sideways]],
            0,
            1,
            [self::DEST_DOCK],
            true,
            self::PROMPT_RETURN_DOCK,
            null,
            null,
            ['stage' => self::STAGE_RETURN_DOCK],
        );
        return new EffectStep([], $request);
    }

    /**
     * @param array<string, mixed> $request
     */
    private function applyReturnDock(array $request, mixed $answer): EffectStep
    {
        if ($answer !== true) {
            return new EffectStep();
        }
        $playerId = (int) $request['player_id'];
        $host = $this->cards->get((int) $request['card_id']);
        if ($host->zone !== Zone::Prep || $host->locationArg !== $playerId) {
            return new EffectStep();
        }
        return $this->dockOnReturn($playerId, $host);
    }

    /**
     * 帰還整備だけが残る人（整備場に A128 が無い）の、残り全部を 1 回で整備する（準備した順。付加カードは宿主と一緒。024 §5）。
     *
     * @param list<Card> $hosts 準備場の宿主
     */
    public function dockAllOnReturn(int $playerId, array $hosts): EffectStep
    {
        $live = [];
        foreach ($hosts as $host) {
            $host = $this->cards->get($host->id);
            if ($host->zone === Zone::Prep && $host->locationArg === $playerId) {
                $live[] = $host;
            }
        }
        return $live === [] ? new EffectStep() : $this->dockOnReturn($playerId, ...$live);
    }

    private function dockOnReturn(int $playerId, Card ...$hosts): EffectStep
    {
        $notifications = $this->dock->dock($playerId, array_values($hosts));
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * 人が、自分の残りの行（帰還時の効果・帰還整備）のうち、次に解決するものを 1 つ選ぶ（結果が順で変わるとき。Q374・Q436）。
     * 候補は行のカード（準備場のカード。帰還整備の行は付加カードを含む 1 組の宿主）。
     *
     * @param list<array{card: Card, kind: string}> $rows
     */
    public function askReturnNext(int $playerId, array $rows): EffectStep
    {
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $rows[0]['card'],
            Trigger::Return,
            0,
            array_map(
                static fn(array $row): array => DrawEffects::cardView($row['card']) + [
                    'zone' => $row['card']->zone->value,
                    'sideways' => $row['card']->sideways,
                    'returnKind' => $row['kind'],
                ],
                $rows,
            ),
            1,
            1,
            [],
            false,
            self::PROMPT_RETURN_NEXT,
            null,
            null,
            ['stage' => self::STAGE_RETURN_NEXT],
        );
        return new EffectStep([], $request);
    }

    /**
     * 選んだ行のカードを、グローバル値 return_cursor の next に書く（状態 54 が、次にその行から解決する）。
     *
     * @param array<string, mixed> $request
     */
    private function applyReturnNext(array $request, mixed $answer): EffectStep
    {
        if ($this->globals !== null) {
            // 0 は「選ばなかった」（ゾンビ）。行の並びのまま、先頭から解決する
            $cursor = $this->globals->returnCursor();
            $cursor['next'][(int) $request['player_id']] = is_array($answer) && $answer !== [] ? (int) $answer[0] : 0;
            $this->globals->setReturnCursor($cursor);
        }
        return new EffectStep();
    }


    // ---- DOCK_MOVE・SWAP_WITH_ROW（A134） ----

    /**
     * 整備場の 1 枚を選ぶ。候補は、同じコストのカードが探査列にある整備場のカード。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginSwapDock(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $candidates = [];
        foreach ($this->cards->list(Zone::Dock, $playerId) as $card) {
            if ($this->rowCardsOfCost($card) !== []) {
                $candidates[] = $card;
            }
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
            array_map(static fn(Card $c): array => self::dockView($c), $candidates),
            0,
            1,
            [self::DEST_ROW],
            true,
            self::PROMPT_SWAP_DOCK_CARD,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 整備場の 1 枚を選んだら、続けて探査列の同じコストの 1 枚を選ぶ（同じ人への続きの要求）。
     *
     * @param array<string, mixed> $request
     */
    private function applySwapDock(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        if ($ids === []) {
            return new EffectStep();
        }
        $dockCard = $this->cards->get($ids[0]);
        $rows = $this->rowCardsOfCost($dockCard);
        if ($rows === []) {
            return new EffectStep();
        }
        $next = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            Trigger::from((string) $request['trigger']),
            (int) $request['index'],
            array_map(static fn(Card $c): array => DrawEffects::cardView($c) + ['zone' => Zone::Row->value, 'cost' => $c->locationArg], $rows),
            1,
            1,
            [self::DEST_ROW],
            false,
            self::PROMPT_SWAP_ROW_CARD,
            null,
            null,
            [...self::ctxOf($request), 'stage' => self::STAGE_SWAP_ROW, 'dock_card_id' => $dockCard->id],
        );
        return new EffectStep([], $next);
    }

    /**
     * 交換は整備でも獲得でもない（Q389）。整備場に来た探査列のカードは、出したカードと同じ向き・同じ順。
     * 108 が予約した探査列のカードも交換できる（138 と同じ。016 No.8）。予約したカードが列を離れたら、予約は終わる。
     *
     * @param array<string, mixed> $request
     */
    private function applySwapRow(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        $dockCardId = self::ctxOf($request)['dock_card_id'] ?? null;
        if ($ids === [] || !is_int($dockCardId)) {
            return new EffectStep();
        }
        $row = $this->cards->get($ids[0]);
        $notifications = [$this->dock->moveOut($playerId, $this->cards->get($dockCardId), DockService::TO_ROW_SWAP, $source, $row)];
        $globals = $this->globals;
        $locked = $globals?->lockedCard();
        if ($globals !== null && $locked !== null && $locked['card_id'] === $row->id) {
            $globals->setLockedCard(null);
        }
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * 同じコスト（印刷のコスト）の探査列のカード。
     *
     * @return list<Card>
     */
    private function rowCardsOfCost(Card $card): array
    {
        $cost = CardDefinitions::get(sprintf('%03d', $card->cardNo))->cost ?? 0;
        return $cost > 0 ? $this->cards->list(Zone::Row, $cost) : [];
    }

    // ---- DECK_SEARCH_TO_TOP・count 付き（A143） ----

    /**
     * 探索してよい（山札を見る前に、するかどうかを決める）。山札が 0 枚なら何もしない。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginSearchConfirm(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        if ($this->cards->count(Zone::Deck, $playerId) === 0) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::CONFIRM,
            $source,
            $trigger,
            $index,
            [],
            0,
            1,
            [self::DEST_DECK_TOP],
            true,
            self::PROMPT_SEARCH_CONFIRM,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * @param array<string, mixed> $request
     */
    private function applySearchConfirm(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        if ($answer !== true) {
            return new EffectStep();
        }
        $next = $this->searchPickRequest($playerId, $source, Trigger::from((string) $request['trigger']), (int) $request['index'], self::ctxOf($request));
        return $next === null ? new EffectStep() : new EffectStep([], $next);
    }

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginSearchPick(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $request = $this->searchPickRequest($playerId, $source, $trigger, $index, $ctx);
        return $request === null ? new EffectStep() : new EffectStep([], $request);
    }

    /**
     * 山札から count 枚（山札がそれより少なければあるだけ）を選ぶ要求。回答の順が、山札の上からの順。
     *
     * @param array<string, mixed> $ctx
     * @return array<string, mixed>|null
     */
    private function searchPickRequest(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): ?array
    {
        $deck = $this->cards->list(Zone::Deck, $playerId);
        if ($deck === []) {
            return null;
        }
        $effect = $this->effectOf($source, $trigger, $index, $ctx);
        $n = min((int) ($effect->params['count'] ?? 1), count($deck));
        usort($deck, static fn(Card $a, Card $b): int => [$a->cardNo, $a->art] <=> [$b->cardNo, $b->art]);
        return EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => DrawEffects::cardView($c) + ['zone' => Zone::Deck->value], $deck),
            $n,
            $n,
            [self::DEST_DECK_TOP],
            false,
            self::PROMPT_SEARCH_PICK,
            null,
            null,
            [...$ctx, 'stage' => self::STAGE_SEARCH_PICK],
        );
    }

    /**
     * 山札をシャッフルして、選んだカードを上に置く（先頭が一番上）。山札を見たので、ID を付け替える。
     */
    private function applySearchPick(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        $notifications = [$this->deckLooked($playerId, 'search', 0, $source)];
        $this->cards->shuffleDeck($playerId);
        $this->placeOnTop($playerId, $ids);
        $notifications[] = $this->shuffled($playerId);
        $this->hideDeckIds($playerId, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    // ---- CARD_DISPOSE・source = deck（A146） ----

    /**
     * デッキ（山札・準備場・獲得したカード・裏向き。整備場は含まない。Q521）の count 枚まで（0 枚可）を整備して、山札をシャッフルする。
     * 山札も準備場も獲得したカードもなければ何もしない。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginDeckUpTo(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $candidates = [];
        foreach ([Zone::Deck, Zone::Prep, Zone::Acquired, Zone::Facedown] as $zone) {
            array_push($candidates, ...$this->cards->list($zone, $playerId));
        }
        if ($candidates === []) {
            return new EffectStep();
        }
        usort($candidates, static fn(Card $a, Card $b): int => [$a->cardNo, $a->art] <=> [$b->cardNo, $b->art]);
        $count = $effect->params['count'] ?? null;
        $upTo = is_array($count) ? (int) ($count['upTo'] ?? 1) : 1;
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => DrawEffects::cardView($c) + ['zone' => $c->zone->value], $candidates),
            0,
            min($upTo, count($candidates)),
            [self::DEST_DOCK],
            $effect->optional,
            self::PROMPT_DECK_DOCK,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    private function applyDeckUpTo(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        $notifications = [];
        foreach ($ids as $id) {
            array_push($notifications, ...$this->dock->dock($playerId, [$this->cards->get($id)], null, $source));
        }
        $this->cards->shuffleDeck($playerId);
        $notifications[] = $this->shuffled($playerId);
        if (!AiSeat::isAi($playerId)) {
            // 山札全体の券面を本人に見せた（A105・A122 と同じ。007 §7.5）
            $this->hideDeckIds($playerId, $source);
        }
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    // ---- 獲得時: デッキを選んで除外・整備（A133・A142・A149・A156） ----

    /**
     * デッキ（山札・準備場・獲得したカード・裏向き。$includeDock なら整備場も）のカードの要求（0 枚から選べる）。山の順序を出さないよう card_no の昇順（007 §3.5）。
     * 整備場のカードは、整備する効果（A149）の候補にならない（Q521）。除外する効果（A133・A142・A156）は選べる。
     *
     * @param array<string, mixed> $ctx
     * @param int|null $limit 枚数の上限（null なら効果の count の upTo。count が any なら全部）
     * @param list<string> $dests
     */
    private function beginDeckPick(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx, bool $includeDock, ?int $limit, string $prompt, array $dests): EffectStep
    {
        $pool = $this->deckPool($playerId, $includeDock);
        if ($pool === []) {
            return new EffectStep();
        }
        $count = $effect->params['count'] ?? null;
        $upTo = $limit ?? (is_array($count) ? (int) ($count['upTo'] ?? 1) : count($pool));
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => self::poolView($c), $pool),
            0,
            min($upTo, count($pool)),
            $dests,
            $effect->optional,
            $prompt,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * @return list<Card>
     */
    private function deckPool(int $playerId, bool $includeDock): array
    {
        $zones = [Zone::Deck, Zone::Prep, Zone::Acquired, Zone::Facedown];
        if ($includeDock) {
            $zones[] = Zone::Dock;
        }
        $pool = [];
        foreach ($zones as $zone) {
            array_push($pool, ...$this->cards->list($zone, $playerId));
        }
        usort($pool, static fn(Card $a, Card $b): int => [$a->cardNo, $a->art] <=> [$b->cardNo, $b->art]);
        return $pool;
    }

    /**
     * @return array<string, mixed>
     */
    private static function poolView(Card $card): array
    {
        $view = DrawEffects::cardView($card) + ['zone' => $card->zone->value];
        if ($card->zone === Zone::Dock) {
            $view['sideways'] = $card->sideways;
        }
        return $view;
    }

    /**
     * 本人のクライアントが山札として覚えている ID を使えなくする（山札の券面を候補として見せたあと。007 §7.5・155 と同じ。AI は画面に見せない）。
     */
    private function hideDeckIds(int $playerId, Card $source): void
    {
        if (!AiSeat::isAi($playerId)) {
            // 効果の源のカードは付け替えない。準備フェイズに獲得したカード（山札の上や裏向きにある）が源のとき、続きの要求・列の
            // 出来事が古い ID を指して「card not found」になる（A133 の除外の後半。I-47 の通しのテストで見つかった）。源は公開されたカード
            $hide = array_filter(
                [...$this->cards->list(Zone::Deck, $playerId), ...$this->cards->list(Zone::Facedown, $playerId)],
                static fn(Card $c): bool => $c->id !== $source->id,
            );
            $this->cards->hideIds(array_values($hide));
        }
    }

    /**
     * 選んだカードを除外する。A133 は、除外時の効果を先に解決してから、同じ数を除外場から整備する（続きの効果を除外の出来事の後ろに積む。R10）。
     *
     * @param array<string, mixed> $request
     */
    private function applyDeckBanish(int $playerId, Card $source, array $request, mixed $answer, bool $thenDock): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        $notifications = [];
        if ($ids !== []) {
            $cards = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
            if ($thenDock) {
                $this->queue->pushFront([$this->continuation($playerId, $source, $request, self::STAGE_FROM_VOID, ['count' => count($cards)])]);
            }
            array_push($notifications, ...$this->removal->removeAll($playerId, $cards, DrawEffects::nameOf($source->cardNo), $source));
            $notifications[] = $this->dock->counters([$playerId]);
        }
        $this->hideDeckIds($playerId, $source);
        return new EffectStep($notifications);
    }

    /**
     * A133 の後半。除外場から、除外した数と同じ枚数（除外場がそれより少なければあるだけ）を整備する。いま除外したカードも選べる（Q384）。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginFromVoid(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $void = $this->cards->list(Zone::Void);
        $n = min((int) ($ctx['count'] ?? 0), count($void));
        if ($n <= 0) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            array_map(static fn(Card $c): array => DrawEffects::cardView($c) + ['zone' => Zone::Void->value], $void),
            $n,
            $n,
            [self::DEST_DOCK],
            false,
            self::PROMPT_VOID_DOCK,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 除外場から整備する（整備は獲得ではないので、獲得時の効果は出ない。Q364）。
     */
    private function applyFromVoid(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        if ($ids === []) {
            return new EffectStep();
        }
        $cards = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
        $notifications = $this->dock->dock($playerId, $cards, null, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * 選んだカードを整備する（A149）。
     */
    private function applyDeckDock(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        $notifications = [];
        if ($ids !== []) {
            $cards = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
            array_push($notifications, ...$this->dock->dock($playerId, $cards, null, $source));
            $notifications[] = $this->dock->counters([$playerId]);
        }
        $this->hideDeckIds($playerId, $source);
        return new EffectStep($notifications);
    }

    /**
     * A156 の前半。選んだカード（2 枚まで）に、1 枚ずつ整備か除外を選ばせる（同じ人への続きの要求）。選ばなければ何もしない。
     *
     * @param array<string, mixed> $request
     */
    private function applyPickDockBanish(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        if ($ids === []) {
            $this->hideDeckIds($playerId, $source);
            return new EffectStep();
        }
        $candidates = [];
        foreach ($ids as $id) {
            $card = $this->cards->get($id);
            $view = self::poolView($card);
            if ($card->zone === Zone::Dock) {
                $view['noDests'] = [self::DEST_DOCK]; // 整備場のカードは整備できない（Q521）
            }
            $candidates[] = $view;
        }
        $next = EffectRequests::build(
            $playerId,
            EffectRequests::ASSIGN,
            $source,
            Trigger::from((string) $request['trigger']),
            (int) $request['index'],
            $candidates,
            count($ids),
            count($ids),
            [self::DEST_DOCK, self::DEST_BANISH],
            false,
            self::PROMPT_ASSIGN_DOCK_BANISH,
            null,
            self::DEST_BANISH,
            [...self::ctxOf($request), 'stage' => self::STAGE_ASSIGN_DEST],
        );
        return new EffectStep([], $next);
    }

    /**
     * A156 の後半。除外するカードを先に除外し、整備するカードを整備する（整備時の出来事が先に解決される）。整備場のカードを整備にした回答は、何もしない（Q521）。
     */
    private function applyAssignDockBanish(int $playerId, Card $source, mixed $answer): EffectStep
    {
        /** @var array<int, string> $assignment */
        $assignment = is_array($answer) ? $answer : [];
        $toBanish = [];
        $toDock = [];
        foreach ($assignment as $id => $dest) {
            $card = $this->cards->get((int) $id);
            if ($dest === self::DEST_BANISH) {
                $toBanish[] = $card;
            } elseif ($dest === self::DEST_DOCK && $card->zone !== Zone::Dock) {
                $toDock[] = $card;
            }
        }
        $notifications = [];
        if ($toBanish !== []) {
            array_push($notifications, ...$this->removal->removeAll($playerId, $toBanish, DrawEffects::nameOf($source->cardNo), $source));
        }
        if ($toDock !== []) {
            array_push($notifications, ...$this->dock->dock($playerId, $toDock, null, $source));
        }
        $notifications[] = $this->dock->counters([$playerId]);
        $this->hideDeckIds($playerId, $source);
        return new EffectStep($notifications);
    }

    // ---- 獲得に反応する効果（A107・A145） ----

    /**
     * 反応する効果が 2 つあるとき、本人が解決する順を選ぶ（R3。要求の種類 order。先頭が先）。GainEvents が作った要素の、最初の効果として始まる。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginFollowOrder(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $ids = [];
        $views = [];
        foreach ((array) ($ctx['follow'] ?? []) as $f) {
            $card = $this->cards->get((int) ((array) $f)['card_id']);
            $ids[] = $card->id;
            $views[] = DrawEffects::cardView($card) + ['zone' => $card->zone->value];
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::ORDER,
            $source,
            $trigger,
            $index,
            $views,
            count($ids),
            count($ids),
            [],
            false,
            self::PROMPT_GAIN_ORDER,
            $ids,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 獲得したカード（獲得したカードの置き場所はいま、獲得したカードの置き場か山札の上）。なければ null。
     *
     * @param array<string, mixed> $ctx
     */
    private function gainedCard(int $playerId, array $ctx): ?Card
    {
        $id = $ctx['gained_id'] ?? null;
        $card = is_int($id) ? ($this->cards->getMany([$id])[$id] ?? null) : null;
        if ($card === null || !in_array($card->zone, [Zone::Acquired, Zone::Deck], true) || $card->locationArg !== $playerId) {
            return null;
        }
        return $card;
    }

    /**
     * A107。獲得したカードを整備してよい（する・しない）。効果のカードがまだ準備場の横向きでないカードで、探査手番の間（止められていない）のときだけ。
     * 獲得したカードが、獲得時の効果ですでに別の場所に移っていれば、何もしない。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginGainedDock(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $gained = $this->gainedCard($playerId, $ctx);
        if ($gained === null || !$this->reactionIsLive($playerId, $source)) {
            return new EffectStep();
        }
        $request = EffectRequests::build(
            $playerId,
            EffectRequests::CONFIRM,
            $source,
            $trigger,
            $index,
            [DrawEffects::cardView($gained) + ['zone' => $gained->zone->value]],
            0,
            1,
            [self::DEST_DOCK],
            true,
            self::PROMPT_DOCK_GAINED,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * @param array<string, mixed> $request
     */
    private function applyGainedDock(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        if ($answer !== true) {
            return new EffectStep();
        }
        $gained = $this->gainedCard($playerId, self::ctxOf($request));
        if ($gained === null) {
            return new EffectStep();
        }
        $notifications = $this->dock->dock($playerId, [$gained], $gained->zone === Zone::Deck ? DockService::FROM_DECK_TOP : null, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * 探査中の反応（A107）が働くか: 準備場の横向きでない（付加カードを含む）効果のカードで、獲得した人の探査手番の間（探査中を止められていない）。
     */
    private function reactionIsLive(int $playerId, Card $source): bool
    {
        $globals = $this->globals;
        if ($globals !== null) {
            $state = $globals->exploreState();
            if ($globals->phase() !== GlobalValues::PHASE_EXPLORE || $state === null || $state['player_id'] !== $playerId || isset($globals->exploreSuppressed()[$playerId])) {
                return false;
            }
        }
        foreach ($this->sources->activePrepCards($playerId) as $entry) {
            if ($entry['card']->id === $source->id) {
                return true;
            }
        }
        return false;
    }

    /**
     * A145。獲得したカードより 2 以上低いコストのカード（探査列・探査山札の上。増減を反映したコスト。Q481）をもう 1 枚獲得する。
     * 効果のカードが整備場にあり、このラウンドにまだ使っていないときだけ。候補がなければ何もしない（使い切らない）。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginAdditionalGain(int $playerId, Card $source, EffectDefinition $effect, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $gainedCost = $ctx['gained_cost'] ?? null;
        $current = $this->cards->getMany([$source->id])[$source->id] ?? null;
        if (!is_int($gainedCost) || $current === null || $current->zone !== Zone::Dock || $current->locationArg !== $playerId) {
            return new EffectStep();
        }
        if (in_array($source->id, $this->globals?->gainOnceUsed() ?? [], true)) {
            return new EffectStep();
        }
        $maxCost = $gainedCost - (int) ($effect->params['cost_diff_at_least'] ?? 2);
        $found = ($this->freeCandidates)($playerId, $maxCost);
        $candidates = self::freeCandidateViews($found);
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
            [],
            false,
            self::PROMPT_ADDITIONAL_GAIN,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 回答は 0 枚か 1 枚の list<int>（正の ID = 探査列のカードか Unknown、負の値 = 探査山札のコスト）。獲得したカードは獲得したカードの置き場へ（free の獲得）。
     * 1 ラウンドに 1 回を使い切り、獲得したカードの獲得の出来事を積む（この効果で獲得したカードでは、もう発動しない。Q353）。
     */
    private function applyAdditionalGain(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ref = is_array($answer) ? (int) ($answer[0] ?? 0) : 0;
        if ($ref === 0) {
            return new EffectStep();
        }
        $slot = null;
        $pileCost = null;
        $fromUnknown = false;
        if ($ref > 0) {
            $card = $this->cards->get($ref);
            $fromUnknown = $card->zone === Zone::Unknown;
            $slot = $fromUnknown ? null : $card->order;
            $cost = $fromUnknown ? UnknownBand::cost($card->cardNo) : $card->locationArg;
        } else {
            $pileCost = -$ref;
            $card = $this->cards->peekTop(Zone::ExploreDeck, $pileCost, 1)[0]
                ?? throw new \LogicException("explore pile $pileCost is empty");
            $cost = $pileCost;
        }
        $symbols = $fromUnknown ? [Symbol::Unknown] : ($pileCost === null ? (CardDefinitions::get(sprintf('%03d', $card->cardNo))->symbols ?? []) : [CostContext::pileSymbol($pileCost)]);
        $effective = $this->effectiveCost === null ? $cost : ($this->effectiveCost)($playerId, $cost, $symbols);
        $this->cards->moveToAcquired($card, $playerId);
        $placed = $this->cards->get($card->id);
        if ($this->globals !== null) {
            $this->globals->setGainOnceUsed([...$this->globals->gainOnceUsed(), $source->id]);
        }

        $notifications = [new Notification(
            null,
            'cardAcquired',
            clienttranslate('${player_name} gains ${card_name} (${source})'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card' => DrawEffects::cardView($placed),
                'card_name' => DrawEffects::nameOf($placed->cardNo),
                'card_no' => $placed->cardNo,
                'from' => $fromUnknown ? 'unknown' : ($pileCost === null ? 'row' : 'deck'),
                'cost' => $fromUnknown ? $effective : $cost,
                'slot' => $slot,
                'free' => true,
                'additional' => false,
                'source' => DrawEffects::nameOf($source->cardNo),
                'source_card_id' => $source->id,
                'i18n' => ['card_name', 'source'],
            ],
        )];
        if ($fromUnknown) {
            array_push($notifications, ...$this->unknownGained($playerId));
        }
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
        $this->queue->pushFront($this->gainEntries($playerId, $placed, $fromUnknown ? 'unknown' : ($pileCost === null ? 'row' : 'deck'), $effective));

        return new EffectStep($notifications);
    }

    /**
     * 効果による獲得の候補（要求の candidates）。探査列は正の ID・zone row、探査山札の上は負のコスト・zone pile、
     * Unknown（未確認帯域のカード）はカード ID・zone unknown（Q559。コストは印字のコスト）。
     *
     * @param array{rows: list<Card>, decks: list<int>, unknown?: Card|null} $found
     * @return list<array<string, mixed>>
     */
    private static function freeCandidateViews(array $found): array
    {
        $candidates = [];
        foreach ($found['rows'] as $card) {
            $candidates[] = DrawEffects::cardView($card) + ['zone' => Zone::Row->value, 'cost' => $card->locationArg];
        }
        foreach ($found['decks'] as $cost) {
            $candidates[] = ['id' => -$cost, 'cardNo' => 0, 'art' => 0, 'zone' => 'pile', 'cost' => $cost];
        }
        $unknown = $found['unknown'] ?? null;
        if ($unknown !== null) {
            $candidates[] = DrawEffects::cardView($unknown) + ['zone' => Zone::Unknown->value, 'cost' => UnknownBand::cost($unknown->cardNo)];
        }
        return $candidates;
    }

    /**
     * Unknown を効果で獲得したときの、探査で獲得したときと同じ後始末（ExplorePhase::explore）。獲得した人を記録し、そのラウンドの終わりにゲームが終わる終了フラグを立てる。
     *
     * @return list<Notification>
     */
    private function unknownGained(int $playerId): array
    {
        if ($this->globals === null) {
            return [];
        }
        $this->globals->setUnknownAcquirer($playerId);
        return GameEndTrigger::trigger($this->globals, $this->playerName, GlobalValues::END_UNKNOWN, $playerId);
    }

    /**
     * 獲得の出来事（と、反応する効果の続き）の列の要素。
     *
     * @return list<EffectEntry>
     */
    private function gainEntries(int $playerId, Card $card, string $origin, int $cost): array
    {
        return $this->gainEvents?->entries($playerId, $card, $origin, $cost)
            ?? [EffectQueue::event(EffectQueue::GAIN, $playerId, $card, $origin)];
    }

    // ---- GAIN_TO_TOP（A109・A114。A132 の続き） ----

    /**
     * @param array<string, mixed> $ctx
     */
    private function beginGainToTop(int $playerId, Card $source, int $maxCost, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $found = ($this->freeCandidates)($playerId, $maxCost);
        $candidates = self::freeCandidateViews($found);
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
            false,
            self::PROMPT_GAIN_TO_TOP,
            null,
            null,
            $ctx,
        );
        return $this->decide($request);
    }

    /**
     * 回答は 0 枚か 1 枚の list<int>（正の ID = 探査列のカードか Unknown、負の値 = 探査山札のコスト）。
     */
    private function applyGainToTop(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ref = is_array($answer) ? (int) ($answer[0] ?? 0) : 0;
        if ($ref === 0) {
            return new EffectStep();
        }
        $slot = null;
        $pileCost = null;
        $fromUnknown = false;
        if ($ref > 0) {
            $card = $this->cards->get($ref);
            $fromUnknown = $card->zone === Zone::Unknown;
            $slot = $fromUnknown ? null : $card->order;
            $cost = $fromUnknown ? UnknownBand::cost($card->cardNo) : $card->locationArg;
        } else {
            $pileCost = -$ref;
            $card = $this->cards->peekTop(Zone::ExploreDeck, $pileCost, 1)[0]
                ?? throw new \LogicException("explore pile $pileCost is empty");
            $cost = $pileCost;
        }
        $symbols = $fromUnknown ? [Symbol::Unknown] : ($pileCost === null ? (CardDefinitions::get(sprintf('%03d', $card->cardNo))->symbols ?? []) : [CostContext::pileSymbol($pileCost)]);
        $effective = $this->effectiveCost === null ? $cost : ($this->effectiveCost)($playerId, $cost, $symbols);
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
                'from' => $fromUnknown ? 'unknown' : ($pileCost === null ? 'row' : 'deck'),
                'to' => self::DEST_DECK_TOP,
                'cost' => $fromUnknown ? $effective : $cost,
                'slot' => $slot,
                'free' => true,
                'additional' => false,
                'source' => $sourceName,
                'source_card_id' => $source->id,
                'i18n' => ['card_name', 'source'],
            ],
        )];
        if ($fromUnknown) {
            array_push($notifications, ...$this->unknownGained($playerId));
        }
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
        $this->queue->pushFront($this->gainEntries($playerId, $placed, $fromUnknown ? 'unknown' : ($pileCost === null ? 'row' : 'deck'), $effective));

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
        return $this->decideStep(new EffectStep([], $request));
    }

    /**
     * 要求を持つ結果を、人ならそのまま、AI ならその場で適用して続ける（通知は引き継ぐ）。
     */
    private function decideStep(EffectStep $step): EffectStep
    {
        $request = $step->request;
        if ($request === null || !AiSeat::isAi((int) $request['player_id'])) {
            return $step;
        }
        $notifications = $step->notifications;
        while (true) {
            $next = $this->apply($request, $this->aiAnswer($request));
            array_push($notifications, ...$next->notifications);
            if ($next->request === null) {
                return new EffectStep($notifications);
            }
            $request = $next->request;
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
        $ctx = self::ctxOf($request);
        $effect = $this->effectOf($source, Trigger::from((string) $request['trigger']), (int) $request['index'], $ctx);
        $variant = self::variant($effect);
        $stage = self::stageOf($ctx);
        $ids = [];
        foreach ((array) $request['candidates'] as $candidate) {
            $ids[] = (int) ((array) $candidate)['id'];
        }
        switch ($request['type']) {
            case EffectRequests::ORDER:
                return array_map('intval', (array) $request['items']); // 見た順のまま
            case EffectRequests::CONFIRM:
                return false; // 任意の効果は使わない
            case EffectRequests::ASSIGN:
                $cards = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
                /** @var list<string> $dests */
                $dests = $request['dests'];
                return $this->ai->topAssignment($cards, $dests);
        }
        if ($stage === self::STAGE_FROM_VOID) {
            return array_slice($ids, 0, (int) $request['min']); // 除外場から整備する強制の効果（AI は除外しないので、起きない）。候補の先頭から
        }
        if ($variant === self::V_ADDITIONAL_GAIN) {
            $target = $this->ai->freeAcquireTarget(($this->freeCandidates)($playerId, (int) ($ctx['gained_cost'] ?? 0) - (int) ($effect->params['cost_diff_at_least'] ?? 2)));
            if ($target === null) {
                return [];
            }
            return [$target['type'] === 'deck' ? -$target['ref'] : $target['ref']]; // 探査列・Unknown はカード ID、探査山札の上は負のコスト
        }
        if ($variant === self::V_GAIN_TO_TOP || ($variant === self::V_BANISH_GAIN && $stage === self::STAGE_GAIN)) {
            $maxCost = $variant === self::V_GAIN_TO_TOP ? (int) ($effect->params['max_cost'] ?? 0) : (int) ($ctx['max_cost'] ?? 0);
            $target = $this->ai->freeAcquireTarget(($this->freeCandidates)($playerId, $maxCost));
            if ($target === null) {
                return [];
            }
            return [$target['type'] === 'deck' ? -$target['ref'] : $target['ref']]; // 探査列・Unknown はカード ID、探査山札の上は負のコスト
        }
        if ($variant === self::V_RIG_DOCK && (int) $request['min'] === (int) $request['max']) {
            // A108: 準備場の表向き 1 枚（横向き含む）を整備する強制の効果。AI は、いちばん最後に準備したカード（021 §9）
            $prep = array_map(fn(int $id): Card => $this->cards->get($id), $ids);
            $target = $this->ai->rigTarget($prep);
            return $target === null ? [] : [$target];
        }
        if ((int) $request['min'] < (int) $request['max']) {
            // 枚数を選ぶ強制の効果（AI は 0 枚。015 No.18）。候補の並びのまま先頭から
            return array_slice($ids, 0, $this->ai->disposeCount($request));
        }
        // 山札から 1 枚を選ぶ強制の効果。山札の上から数えた順（AI は山の順序を見てよい）
        $ordered = array_values(array_filter(
            $this->cards->peekTop(Zone::Deck, $playerId, $this->cards->count(Zone::Deck, $playerId)),
            static fn(Card $c): bool => in_array($c->id, $ids, true),
        ));
        $picked = $this->ai->deckPick($ordered);
        return $picked === null ? [] : [$picked->id];
    }


    // ---- ドロー時の整備中の効果（A117・A123・A129。021 §6-2c） ----

    /**
     * 引いたカード（ctx の drawn_id。ドローしたときの、持ち主の準備場のカード）。まだ準備場にあるときだけ返す。
     *
     * @param array<string, mixed> $ctx
     */
    private function drawnCard(int $playerId, array $ctx): ?Card
    {
        $id = $ctx['drawn_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        $card = $this->cards->getMany([$id])[$id] ?? null;
        return $card !== null && $card->zone === Zone::Prep && $card->locationArg === $playerId ? $card : null;
    }

    /**
     * 引いたカードを見せて、する・しないを決める（A117 の 2 回にする・A123 の整備中の入れ替え・A129 の山札の下。任意）。
     * 整備中の効果は、持ち主の整備場にあるときだけ働く。引いたカードが準備場を離れていたら何もしない（R9）。
     * $needsDock が false のとき（A117）は整備場のカードかを問わない（検査は呼び出し側）。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginDrawnConfirm(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx, string $prompt, bool $needsDock): EffectStep
    {
        $drawn = $this->drawnCard($playerId, $ctx);
        if ($drawn === null) {
            return new EffectStep();
        }
        if ($needsDock && !$this->inDockOf($source, $playerId)) {
            return new EffectStep();
        }
        return $this->decide(EffectRequests::build(
            $playerId,
            EffectRequests::CONFIRM,
            $source,
            $trigger,
            $index,
            [DrawEffects::cardView($drawn) + ['zone' => Zone::Prep->value]],
            0,
            1,
            [],
            true,
            $prompt,
            null,
            null,
            $ctx,
        ));
    }

    private function inDockOf(Card $card, int $playerId): bool
    {
        $current = $this->cards->get($card->id);
        return $current->zone === Zone::Dock && $current->locationArg === $playerId;
    }

    /**
     * A117: 「2 回にする」と決めたことを記録する。DrawResolver が、状態 27 から戻ったときに、引いたカードの行にもう 1 つ足す（借りた効果と同じ。R8）。
     */
    private function applyDrawTwice(int $playerId, mixed $answer): EffectStep
    {
        if ($answer === true) {
            $repeats = $this->globals?->drawRepeats() ?? [];
            if (!in_array($playerId, $repeats, true)) {
                $repeats[] = $playerId;
            }
            $this->globals?->setDrawRepeats($repeats);
        }
        return new EffectStep();
    }

    /**
     * A123 のドロー時: このカードを整備して、整備場の 1 枚を準備する（任意。0 枚を選べば使わない）。候補は整備場のカードと A123 自身
     * （整備場が空でも聞く。自分を選ぶと、整備して、すぐ準備場の最後に置き直す。作者の裁定。021 §6-5e・未確定 No.25）。
     * 整備場から準備したカードは準備場の最後に並ぶ（Q375）。準備したカードのドロー時は出ない（016 §3-2。E-17）。
     *
     * @param array<string, mixed> $ctx
     */
    private function beginSwapSelf(int $playerId, Card $source, Trigger $trigger, int $index, array $ctx): EffectStep
    {
        $current = $this->cards->get($source->id);
        if ($current->zone !== Zone::Prep || $current->locationArg !== $playerId) {
            return new EffectStep();
        }
        $candidates = array_map(static fn(Card $c): array => self::dockView($c), $this->cards->list(Zone::Dock, $playerId));
        $candidates[] = self::poolView($current);
        return $this->decide(EffectRequests::build(
            $playerId,
            EffectRequests::PICK,
            $source,
            $trigger,
            $index,
            $candidates,
            0,
            1,
            [DockService::TO_RIG],
            true,
            self::PROMPT_SWAP_SELF,
            null,
            null,
            $ctx,
        ));
    }

    private function applySwapSelf(int $playerId, Card $source, mixed $answer): EffectStep
    {
        $ids = is_array($answer) ? array_map('intval', $answer) : [];
        $current = $this->cards->get($source->id);
        if ($ids === [] || $current->zone !== Zone::Prep) {
            return new EffectStep();
        }
        $notifications = $this->dock->dock($playerId, [$current], null, $source);
        // 自分を選んだときは、整備した直後に準備場の最後へ戻す（moveOut は整備場のカードを動かす）
        $notifications[] = $this->dock->moveOut($playerId, $this->cards->get($ids[0]), DockService::TO_RIG, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * A123 の整備中(ドロー時): 引いたカードを整備して、このカード（整備場）を準備する。
     *
     * @param array<string, mixed> $request
     */
    private function applySwapDrawn(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        $drawn = $this->drawnCard($playerId, self::ctxOf($request));
        if ($answer !== true || $drawn === null || !$this->inDockOf($source, $playerId)) {
            return new EffectStep();
        }
        $notifications = $this->dock->dock($playerId, [$drawn], null, $source);
        $notifications[] = $this->dock->moveOut($playerId, $this->cards->get($source->id), DockService::TO_RIG, $source);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * A129: 引いたカード（何かの部品の付加カードも一緒。Q400）とこのカードを山札の下に置いて、補充 1。
     * 山札の下には、引いたカード、このカードの順に置く（このカードがいちばん下。置く順は裁定にない。未確定事項）。補充したカードのドロー時は出ない。
     *
     * @param array<string, mixed> $request
     */
    private function applyBottomRefill(int $playerId, Card $source, array $request, mixed $answer): EffectStep
    {
        $drawn = $this->drawnCard($playerId, self::ctxOf($request));
        if ($answer !== true || $drawn === null || !$this->inDockOf($source, $playerId)) {
            return new EffectStep();
        }
        $attached = array_map(static fn(Card $c): int => $c->id, $this->cards->attachedTo($drawn));
        $notifications = [$this->drawEffects->returned($playerId, $drawn, $attached[0] ?? null, 'sensor')];
        $this->cards->putOnBottom($drawn, Zone::Deck, $playerId);
        $notifications[] = $this->dock->moveOut($playerId, $this->cards->get($source->id), DockService::TO_DECK_BOTTOM, $source);
        $this->cards->hideIds($this->cards->getMany([$drawn->id, ...$attached, $source->id]));
        array_push($notifications, ...$this->refill($playerId, $source)->notifications);
        $notifications[] = $this->dock->counters([$playerId]);
        return new EffectStep($notifications);
    }

    /**
     * 同じ優先度の自分の効果を解決する順（R3）の回答。要求の ctx の order_rows（カード ID → その順で解決する行の ID）から、
     * 選んだ順の行の ID の列を作って、グローバル値 draw_order に書く。
     *
     * @param array<string, mixed> $request
     */
    private function applyDrawOrder(array $request, mixed $answer): EffectStep
    {
        $ctx = self::ctxOf($request);
        $rowsOf = is_array($ctx['order_rows'] ?? null) ? $ctx['order_rows'] : [];
        $rowIds = [];
        foreach (is_array($answer) ? $answer : [] as $cardId) {
            foreach (self::intList($rowsOf[(int) $cardId] ?? []) as $rowId) {
                $rowIds[] = $rowId;
            }
        }
        if ($this->globals !== null) {
            $order = $this->globals->drawOrder();
            $order[(int) $request['player_id']] = $rowIds;
            $this->globals->setDrawOrder($order);
        }
        return new EffectStep();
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

    /**
     * 整備場のカードの要求の券面（縦・横を添える）。
     *
     * @return array<string, mixed>
     */
    private static function dockView(Card $card): array
    {
        return DrawEffects::cardView($card) + ['zone' => Zone::Dock->value, 'sideways' => $card->sideways];
    }

    /**
     * 効果の続き（同じ効果を stage つきで、列の先頭に積む要素）。借りた効果の情報（effect_no・anchor_id）は引き継ぐ。
     *
     * @param array<string, mixed> $request 元の要求（または player_id・card_id・trigger・index・ctx を持つ配列）
     * @param array<string, mixed> $more ctx に足す項目
     * @return EffectEntry
     */
    private function continuation(int $playerId, Card $source, array $request, string $stage, array $more): array
    {
        $ctx = self::ctxOf($request);
        unset($ctx['trigger'], $ctx['index']);
        return EffectQueue::effect($playerId, $source, Trigger::from((string) $request['trigger']), (int) $request['index'], [...$ctx, ...$more, 'stage' => $stage]);
    }

    /**
     * 要求（または列の要素）の ctx。
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    private static function ctxOf(array $request): array
    {
        $ctx = $request['ctx'] ?? [];
        return is_array($ctx) ? $ctx : [];
    }

    /**
     * @param array<string, mixed> $ctx
     */
    private static function stageOf(array $ctx): ?string
    {
        $stage = $ctx['stage'] ?? null;
        return is_string($stage) ? $stage : null;
    }

    /**
     * 「直前」の基準のカードの ID（付加カード・借りた効果は付け先・借りた側。なければ効果のカード自身）。
     *
     * @param array<string, mixed> $ctx
     */
    private static function anchorId(array $ctx, Card $source): int
    {
        $anchor = $ctx['anchor_id'] ?? null;
        return is_int($anchor) ? $anchor : $source->id;
    }

    /**
     * 効果の定義（観測衛星が借りた効果は、借りた元のカードの定義）。
     *
     * @param array<string, mixed> $ctx
     */
    private function effectOf(Card $source, Trigger $trigger, int $index, array $ctx): EffectDefinition
    {
        $defNo = is_int($ctx['effect_no'] ?? null) ? $ctx['effect_no'] : $source->cardNo;
        return CardDefinitions::get(sprintf('%03d', $defNo))?->effectsFor($trigger)[$index]
            ?? throw new \LogicException('effect not found for request');
    }

    /**
     * @return list<int>
     */
    private static function intList(mixed $value): array
    {
        return is_array($value) ? array_map('intval', array_values($value)) : [];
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
