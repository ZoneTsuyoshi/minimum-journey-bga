<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiExplorePolicy;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\ExploringStage;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 探査フェイズ（状態 40〜48。仕様書 006 §6、001 §6）の DB を使う部分。
 * BGA の Table には依存せず、送る通知は戻り値で返す（状態クラスが送る）。結合テストで直接動かす。
 * 探査中の効果（手番の初めの行動 113・115、常時の補正と禁止、012 の追加探査）もここで扱う。獲得時の効果は AcquirePhase。
 *
 * @phpstan-import-type Targets from ExploreRules
 */
final class ExplorePhase
{
    public const SOURCE_ROW = 'row';
    public const SOURCE_UNKNOWN = 'unknown';
    public const SOURCE_DECK = 'deck';

    /** @var callable(int): string */
    private $playerName;
    private readonly AcquirePhase $acquire;
    private readonly CardRemoval $removal;
    private readonly EffectSources $sources;

    /**
     * @param callable(int): string $playerName プレイヤー名の取得
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly PlayerValues $players,
        private readonly GlobalValues $globals,
        private readonly ExploreOutputCalculator $calculator,
        callable $playerName,
    ) {
        $this->playerName = $playerName;
        $this->sources = new EffectSources($cards);
        // 136 の候補がいまのコストの増減を見るために、AcquirePhase へ costContext を渡す
        $this->acquire = new AcquirePhase($cards, $globals, $playerName, $calculator, $this->costContext(...));
        $this->removal = new CardRemoval($cards, $playerName, new EffectQueue($globals));
    }

    public function acquirePhase(): AcquirePhase
    {
        return $this->acquire;
    }

    /**
     * 状態 40。探査出力（半減あり）を全員分確定して以後固定し、探査手番を決める。
     *
     * @param list<int> $seatOrder
     */
    public function start(array $seatOrder): ExploreStepResult
    {
        $outputs = [];
        $prepCounts = [];
        foreach ($seatOrder as $playerId) {
            $halved = $this->players->isHalved($playerId);
            $outputs[$playerId] = $this->calculator->decided($playerId, $halved);
            $prepCounts[$playerId] = $this->cards->count(Zone::Prep, $playerId);
            $this->players->setExploreOutput($playerId, $outputs[$playerId]);
        }

        // 探査出力の確定の後・探査手番の決定の前（018 §2-3 S-3。021 §6-4）。STANDARD には探査開始時の効果がなく、結果は空
        $outcome = $this->resolveExploreStart($seatOrder);
        $this->globals->setExploreSuppressed($outcome->suppressed);

        $order = ExploreOrder::decide($seatOrder, $prepCounts, $outputs, $this->cards->orderHolder(), $outcome->firsts);

        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->globals->setExploreOrder($order);
        $this->globals->setExploreIndex(0);
        $this->globals->setExploreState(null);

        $notifications = [new Notification(null, 'exploreStarted', clienttranslate('The Explore phase begins'), [])];
        foreach ($seatOrder as $playerId) {
            $notifications[] = new Notification(
                null,
                'exploreOutputDecided',
                clienttranslate('${player_name} has an Output of ${output}'),
                [
                    'player_id' => $playerId,
                    'player_name' => ($this->playerName)($playerId),
                    'output' => $outputs[$playerId],
                    'halved' => $this->players->isHalved($playerId),
                ],
            );
        }
        foreach ($outcome->events as $event) {
            $notifications[] = $this->startEffectNotification($event);
        }
        $notifications[] = new Notification(null, 'exploreOrderDecided', clienttranslate('Turn order: ${order_names}'), [
            'order' => $order,
            'order_names' => implode(', ', array_map($this->playerName, $order)),
        ]);

        return new ExploreStepResult('start', $notifications);
    }

    /**
     * 探査開始時の効果の源を集めて解決する（021 §6-4）。探査中を止める整備中の効果（A152）の源も、ここで集めて前処理で確定する。
     *
     * @param list<int> $seatOrder
     */
    private function resolveExploreStart(array $seatOrder): ExploreStartOutcome
    {
        $startSources = [];
        $stoppers = [];
        foreach ($seatOrder as $playerId) {
            $found = $this->sources->forPlayer($playerId, Trigger::ExploreStart, null, true);
            if ($found !== []) {
                $startSources[$playerId] = $found;
            }
            foreach ($this->sources->forPlayer($playerId, Trigger::Exploring, null, true) as $source) {
                if ($source->effect->kind === EffectKind::SuppressOthers && in_array('exploring', $source->effect->targets ?? [], true)) {
                    $stoppers[$playerId] ??= $source;
                }
            }
        }

        return ExploreStartEffects::resolve($seatOrder, $this->cards->orderHolder(), $startSources, $stoppers);
    }

    /**
     * N `exploreStartEffect`（全員。021 §13-3）。A135・A152 が止めた（kind = suppress）・A124 が手番を先にした（kind = turnOrder）。
     *
     * @param array{kind: string, player: int, source: EffectSource, targets: list<int>} $event
     */
    private function startEffectNotification(array $event): Notification
    {
        $playerId = $event['player'];
        $source = $event['source'];
        $args = [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
            'card_name' => DrawEffects::nameOf($source->card->cardNo),
            'source_card_id' => $source->card->id,
            'kind' => $event['kind'],
            'targets' => $event['targets'],
            'i18n' => ['card_name'],
        ];
        if ($event['kind'] === ExploreStartOutcome::KIND_TURN_ORDER) {
            return new Notification(
                null,
                'exploreStartEffect',
                clienttranslate('${player_name} (${card_name}) goes first among players with the same rig size'),
                $args,
            );
        }
        $args['target_names'] = implode(', ', array_map($this->playerName, $event['targets']));
        $stopsStart = in_array('explore-start', $source->effect->targets ?? [], true);

        return new Notification(
            null,
            'exploreStartEffect',
            $stopsStart
                ? clienttranslate('${player_name} (${card_name}) stops the Explore Start and Exploring effects of ${target_names}')
                : clienttranslate('${player_name} (${card_name}) stops the Exploring effects of ${target_names}'),
            $args,
        );
    }

    /**
     * 探査中の効果を止められているか（A135・A152。021 §6-4。止められた人の探査中の効果は読まない）。
     */
    public function isSuppressed(int $playerId): bool
    {
        return isset($this->globals->exploreSuppressed()[$playerId]);
    }

    /**
     * 状態 41。次の手番のプレイヤーを決めて手番の一時データを初期化する。全員終わっていれば allDone。
     */
    public function beginTurn(): ExploreStepResult
    {
        $index = $this->globals->exploreIndex();
        $playerId = RoundFlow::currentExplorer($this->globals->exploreOrder(), $index);
        if ($playerId === null) {
            return new ExploreStepResult('allDone', []);
        }

        $this->globals->setExploreState([
            'player_id' => $playerId,
            'sum_cost' => 0,
            'explored' => 0,
            'used_on_explore' => [],
            'additional_done' => false,
            'cost_mod' => 0,
        ]);

        // AI（2 人用）は手番の初めの行動（42。113・115 は任意）に入らず、状態 70 で動く（020 §6-1、Q636）
        $transition = AiSeat::isAi($playerId) ? 'aiTurn' : ($this->hasUsableOnExplore($playerId) ? 'onExplore' : 'choose');

        return new ExploreStepResult($transition, [
            new Notification(null, 'exploreTurnStarted', clienttranslate('${player_name} starts the explore turn'), [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'index' => $index,
            ]),
        ], $playerId);
    }

    /**
     * 探査できる対象（006 §6.1 の ExploreRules.targets）。判定はサーバーだけが行う。
     * 山札の上は、枚数とコストだけを返し、カードの ID や券面は返さない（001 §6-3-1）。
     * 追加探査（012）では、探査済みの実効コストの合計を加えて判定する（008 §4.4）。
     *
     * @return Targets
     */
    public function targets(int $playerId): array
    {
        $rowCards = [];
        $deckCounts = [];
        $locked = $this->globals->lockedCard();
        foreach ($this->globals->exploreCosts() as $cost) {
            foreach ($this->cards->list(Zone::Row, $cost) as $card) {
                if ($locked !== null && $locked['card_id'] === $card->id && $locked['player_id'] !== $playerId) {
                    continue; // 007 が保持した列のカードは、持ち主以外は探査できない（R27）。山札の上の探査は制限しない
                }
                $rowCards[] = [
                    'cardId' => $card->id,
                    'slot' => $card->order,
                    'cost' => $cost,
                    'symbols' => CardDefinitions::get(sprintf('%03d', $card->cardNo))->symbols ?? [],
                ];
            }
            $deckCounts[$cost] = $this->cards->count(Zone::ExploreDeck, $cost);
        }
        $unknown = $this->cards->list(Zone::Unknown)[0] ?? null;
        $state = $this->globals->exploreState();

        return ExploreRules::targets(
            $this->players->exploreOutput($playerId) ?? 0,
            $rowCards,
            $unknown?->id,
            $deckCounts,
            $this->costContext($playerId),
            $state['sum_cost'] ?? 0,
            $unknown === null ? ExploreRules::UNKNOWN_COST : UnknownBand::cost($unknown->cardNo),
        );
    }

    /**
     * 探査中の効果（補正と禁止）と、その手番だけの補正（013）を集める（008 §4.2）。
     * 補正の源は準備場にある間だけ有効なので、除外されれば自然に消える（008 N-9 (a)）。
     */
    public function costContext(int $playerId): CostContext
    {
        if ($this->isSuppressed($playerId)) {
            return new CostContext(); // 止められた人の探査中の効果（コストの補正・禁止）は読まない（A135・A152）
        }
        $mods = [];
        $bans = [];
        $prep = $this->cards->list(Zone::Prep, $playerId);
        // 整備場の探査中の効果（A119・A121・A126。縦・横とも）も読む（021 §6-5）
        foreach ($this->sources->forPlayer($playerId, Trigger::Exploring, ExploringStage::Ongoing, true) as $source) {
            $effect = $source->effect;
            $params = $effect->params;
            if ($effect->kind === EffectKind::CostModifier) {
                $holds = $this->conditionHolds((string) ($params['condition'] ?? ''), $playerId, $source->host, $prep)
                    && $this->dockConditionHolds($effect->condition, $playerId);
                if (!$holds) {
                    continue;
                }
                $filter = $params['symbol_filter'] ?? null;
                $mods[] = [
                    'amount' => (int) $params['amount'],
                    'symbols' => is_array($filter) ? array_map(static fn(string $s): Symbol => Symbol::from($s), $filter) : null,
                ];
            } elseif ($effect->kind === EffectKind::ExploreBan) {
                $bans[] = [
                    'scope' => (string) $params['scope'],
                    'max_cost' => isset($params['max_cost']) ? (int) $params['max_cost'] : null,
                ];
            }
        }
        $turnMod = $this->globals->exploreState()['cost_mod'] ?? 0;
        if ($turnMod !== 0) {
            $mods[] = ['amount' => $turnMod, 'symbols' => null];
        }

        return new CostContext($mods, $bans);
    }

    /**
     * 整備場の枚数の条件（A113: 整備場が 0 枚、A116: 整備場の枚数が最多）。コストを読むたびに、そのときの枚数で見る
     * （手番の間に変わりうる。021 §6-5）。横向きも数える。最多は、同数でも最多（Q380）で、全員（AI を含む）の整備場と比べる。
     *
     * @param array<string, mixed>|null $condition EffectDefinition::$condition
     */
    private function dockConditionHolds(?array $condition, int $playerId): bool
    {
        $rule = $condition['dock'] ?? null;
        if ($rule === null) {
            return true;
        }
        $mine = $this->cards->count(Zone::Dock, $playerId);
        if ($rule === 'empty') {
            return $mine === 0;
        }
        if ($rule === 'most') {
            foreach ($this->globals->exploreOrder() as $other) {
                if ($other !== $playerId && $this->cards->count(Zone::Dock, $other) > $mine) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    /**
     * 補正の条件（008 §4.3）。
     *
     * @param list<Card> $prep 自分の準備場（横向きを含む。order の昇順）
     */
    private function conditionHolds(string $condition, int $playerId, Card $host, array $prep): bool
    {
        $order = $this->globals->exploreOrder();
        switch ($condition) {
            case '':
                return true;
            case 'MIN_OUTPUT': // 015: 全プレイヤーの中で自分の探査出力が最小（同値も最小）
                $mine = $this->players->exploreOutput($playerId) ?? 0;
                foreach ($order as $other) {
                    if (($this->players->exploreOutput($other) ?? 0) < $mine) {
                        return false;
                    }
                }
                return true;
            case 'LAST_IN_ORDER': // 027
                return $order !== [] && $order[count($order) - 1] === $playerId;
            case 'FIRST_IN_ORDER': // 038
                return $order !== [] && $order[0] === $playerId;
            case 'IS_LAST_PREPARED': // 037: 後ろに横向きのカードがあっても最後ではない（008 N-6）
                return $prep !== [] && $prep[count($prep) - 1]->id === $host->id;
            default:
                return false;
        }
    }

    // ---- 状態 42: 探査中の手番の初めの行動（113・115。018 §8-2） ----

    /**
     * 手番の初めに、いま使うか選べる行動（準備場の表向き・横向きでないカード。001 Q-25）。
     * 探査中の `START_ACTION` の効果を、優先度の大きい順に 1 つずつ出す（113 の 3、115 の 2。順は固定）。
     * 同じ優先度が複数あれば、その全部を返して本人が選ぶ（5A では起きない）。使った・使わないと決めたものは出さない。
     * 113 は 1 手番に 1 回、枚数が 1 枚以上の探査山札があるときだけ。
     *
     * @return list<array{cardId: int, cardNo: int, kind: string, priority: int, deckCosts: list<int>}>
     */
    public function usableOnExplore(int $playerId): array
    {
        $state = $this->globals->exploreState();
        if ($state === null || $state['player_id'] !== $playerId || $this->isSuppressed($playerId)) {
            return []; // 止められた人の探査中の効果は読まない（A135・A152）
        }
        $deckCosts = [];
        foreach ($this->globals->exploreCosts() as $cost) {
            if ($this->cards->count(Zone::ExploreDeck, $cost) > 0) {
                $deckCosts[] = $cost;
            }
        }
        $candidates = [];
        foreach ($this->sources->forPlayer($playerId, Trigger::Exploring, ExploringStage::StartAction) as $source) {
            // 1 枚のカードにつき最初の 1 つだけ（113・115 は 1 つ）
            $card = $source->card;
            $effect = $source->effect;
            if ($source->index !== 0 || in_array($card->id, $state['used_on_explore'], true)) {
                continue;
            }
            if ($effect->kind === EffectKind::AddPileTopToRow && $deckCosts !== []) {
                $candidates[] = ['cardId' => $card->id, 'cardNo' => $card->cardNo, 'kind' => 'radar', 'priority' => $effect->priority, 'deckCosts' => $deckCosts];
            } elseif ($effect->kind === EffectKind::CostModifier) {
                $candidates[] = ['cardId' => $card->id, 'cardNo' => $card->cardNo, 'kind' => 'map', 'priority' => $effect->priority, 'deckCosts' => []];
            }
        }
        if ($candidates === []) {
            return [];
        }
        $top = max(array_column($candidates, 'priority'));

        return array_values(array_filter($candidates, static fn(array $c): bool => $c['priority'] === $top));
    }

    public function hasUsableOnExplore(int $playerId): bool
    {
        return $this->usableOnExplore($playerId) !== [];
    }

    /**
     * 手番の初めの行動を 1 つ使う（actUseOnExplore）。113 は deckCost の山札の上を列へ、115 は 115 を除外して手番の間 -2。
     * 続けて出す行動が残っていれば again、なければ done。
     *
     * @throws ExploreRuleViolation
     */
    public function useOnExplore(int $playerId, int $cardId, ?int $deckCost): ExploreStepResult
    {
        $found = null;
        foreach ($this->usableOnExplore($playerId) as $usable) {
            if ($usable['cardId'] === $cardId) {
                $found = $usable;
            }
        }
        if ($found === null) {
            throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
        }
        $state = $this->globals->exploreState() ?? throw new ExploreRuleViolation(ExploreRuleViolation::NOT_YOUR_TURN);
        $source = $this->cards->get($cardId);
        $notifications = [];

        if ($found['kind'] === 'radar') {
            if ($deckCost === null || !in_array($deckCost, $found['deckCosts'], true)) {
                throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
            }
            $top = $this->cards->peekTop(Zone::ExploreDeck, $deckCost, 1)[0];
            $slot = $this->cards->rowAppendSlot($deckCost);
            $this->cards->move($top, Zone::Row, $deckCost, $slot);
            $notifications[] = new Notification(
                null,
                'rowCardAdded',
                clienttranslate('${player_name} adds ${card_name} from the Cost ${cost} supply pile to the row (${source_name})'),
                [
                    'player_id' => $playerId,
                    'player_name' => ($this->playerName)($playerId),
                    'cost' => $deckCost,
                    'slot' => $slot,
                    'card' => DrawEffects::cardView($top),
                    'card_name' => DrawEffects::nameOf($top->cardNo),
                    'source_name' => DrawEffects::nameOf($source->cardNo),
                    'i18n' => ['card_name', 'source_name'],
                ],
            );
            $notifications[] = new Notification(null, 'countersUpdate', '', ['piles' => [$deckCost => $this->cards->count(Zone::ExploreDeck, $deckCost)]]);
            // 山札を尽きさせた場合も終了条件（006 未確定事項 No.8）。ラウンドは最後まで行う
            if ($deckCost === $this->globals->farthestCost() && $this->cards->count(Zone::ExploreDeck, $deckCost) === 0) {
                array_push($notifications, ...$this->triggerEnd($this->globals->farthestPileReason(), 0));
            }
            $state['used_on_explore'][] = $cardId;
        } else {
            // 115: 115 を除外する。除外しても探査出力は再計算しない（002 No.33、Q317）。046 の付加カードなら 046 ごと除外する
            $host = $this->hostOf($source);
            $notifications[] = $this->removal->remove($playerId, $host, DrawEffects::nameOf($source->cardNo));
            $notifications[] = new Notification(null, 'countersUpdate', '', ['players' => [$playerId => [
                'prepCount' => $this->cards->count(Zone::Prep, $playerId),
                'rigCards' => $this->calculator->rigCards($playerId),
            ]]]);
            // 手番の間だけ効くコストの補正（115 は -2。0 未満にはならない。CostContext::effective、Q110）
            $effect = CardDefinitions::get(sprintf('%03d', $source->cardNo))?->effectsFor(Trigger::Exploring, ExploringStage::StartAction)[0] ?? null;
            $state['cost_mod'] += (int) ($effect->params['amount'] ?? 0);
            $state['used_on_explore'][] = $cardId;
        }
        $this->globals->setExploreState($state);

        if ($this->acquire->hasPending()) {
            // 除外が積んだ除外時などの出来事は、状態 44 で解決する（021 §6-6b）。解決し終えたら 42 へ戻る（グローバル値 acquire_return）。STANDARD では起きない
            $this->globals->setAcquireReturn(StateId::EXPLORE_ON_EXPLORE_CHOICE);
            return new ExploreStepResult('drain', $notifications);
        }
        return new ExploreStepResult($this->hasUsableOnExplore($playerId) ? 'again' : 'done', $notifications);
    }

    /**
     * いま出ている手番の初めの行動を使わない（actSkipOnExplore）。使わないと決めたものは、この手番では出さない。
     * 次の優先度の行動が残っていれば again、なければ done。
     */
    public function skipOnExplore(int $playerId): ExploreStepResult
    {
        $state = $this->globals->exploreState() ?? throw new ExploreRuleViolation(ExploreRuleViolation::NOT_YOUR_TURN);
        foreach ($this->usableOnExplore($playerId) as $usable) {
            $state['used_on_explore'][] = $usable['cardId']; // 使った・使わないと決めたカードの ID
        }
        $this->globals->setExploreState($state);

        return new ExploreStepResult($this->hasUsableOnExplore($playerId) ? 'again' : 'done', []);
    }

    private function hostOf(Card $card): Card
    {
        if ($card->zone === Zone::Attached) {
            return $this->cards->get($card->locationArg);
        }
        return $card;
    }

    // ---- 012: 追加探査 ----

    /**
     * 状態 44 の末尾。012 が有効で、追加で探査できる対象があれば additional（43 を再入場）、なければ done（48 へ）。
     * 追加探査は 1 回だけ（012 は 1 枚）。判定は 44 の時点の準備場で再評価する（008 N-9）。
     */
    public function afterAcquisitions(int $playerId): string
    {
        $state = $this->globals->exploreState();
        if ($state === null || $state['player_id'] !== $playerId || $state['explored'] < 1 || $state['additional_done']) {
            return 'done';
        }
        if (AiSeat::isAi($playerId) || $this->isSuppressed($playerId)) {
            return 'done'; // AI は任意の効果（012 の追加探査）を使わない（Q636）。止められた人の探査中の効果は読まない
        }
        $has012 = false;
        foreach ($this->sources->forPlayer($playerId, Trigger::Exploring, ExploringStage::Ongoing) as $source) {
            if ($source->effect->kind === EffectKind::AdditionalExplore) {
                $has012 = true;
            }
        }
        if (!$has012 || ExploreRules::isEmpty($this->targets($playerId))) {
            return 'done';
        }
        $state['additional_done'] = true;
        $this->globals->setExploreState($state);

        return 'additional';
    }

    /**
     * 状態 43 への入場。探査できる対象がなければ自動パスする（transition = passed。ログに出す）。
     */
    public function enterChoose(int $playerId): ExploreStepResult
    {
        if (ExploreRules::isEmpty($this->targets($playerId))) {
            return new ExploreStepResult('passed', [$this->passNotification($playerId, true)]);
        }
        return new ExploreStepResult(null, []);
    }

    /**
     * 探査する（actExplore の確定）。山札の上は、この時点でカードを公開して獲得し、取り消せない。
     * 獲得時効果は解決待ちに積むだけ（状態 44 が解決する）。未確認帯域の獲得とコスト 8 の山札の枯渇では終了フラグを立てる。
     *
     * @throws ExploreRuleViolation
     */
    public function explore(int $playerId, string $source, int $cardId, int $cost): ExploreStepResult
    {
        $state = $this->globals->exploreState();
        if ($state === null || $state['player_id'] !== $playerId) {
            throw new ExploreRuleViolation(ExploreRuleViolation::NOT_YOUR_TURN);
        }
        // 追加探査（012）は 44 が additional_done を立てて再入場したときだけ、あと 1 枚
        $limit = $state['additional_done'] ? 2 : 1;
        if ($state['explored'] >= $limit) {
            throw new ExploreRuleViolation(ExploreRuleViolation::ALREADY_EXPLORED);
        }
        $additional = $state['additional_done'];

        $targets = $this->targets($playerId);
        $slot = null;
        $effectiveCost = 0;
        $pileCost = null;
        switch ($source) {
            case self::SOURCE_ROW:
                $found = array_values(array_filter($targets['rowTargets'], static fn(array $t): bool => $t['cardId'] === $cardId));
                if ($found === []) {
                    throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
                }
                $card = $this->cards->get($cardId);
                $slot = $found[0]['slot'];
                $effectiveCost = $found[0]['effectiveCost'];
                break;
            case self::SOURCE_UNKNOWN:
                $unknown = $targets['unknownTarget'];
                if ($unknown === null || $unknown['cardId'] !== $cardId) {
                    throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
                }
                $card = $this->cards->get($cardId);
                $effectiveCost = $unknown['effectiveCost'];
                break;
            case self::SOURCE_DECK:
                $found = array_values(array_filter($targets['deckTargets'], static fn(array $t): bool => $t['cost'] === $cost));
                if ($found === []) {
                    throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
                }
                $card = $this->cards->peekTop(Zone::ExploreDeck, $cost, 1)[0];
                $effectiveCost = $found[0]['effectiveCost'];
                $pileCost = $cost;
                break;
            default:
                throw new ExploreRuleViolation(ExploreRuleViolation::NOT_A_TARGET);
        }

        $this->cards->moveToAcquired($card, $playerId);
        $state['explored']++;
        $state['sum_cost'] += $effectiveCost;
        $this->globals->setExploreState($state);

        $name = self::cardName($card);
        $notifications = [
            new Notification(null, 'cardAcquired', clienttranslate('${player_name} explores ${card_name}'), [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card' => self::cardView($card),
                'card_name' => $name,
                'card_no' => $card->cardNo,
                'from' => $source,
                'cost' => $pileCost ?? $effectiveCost,
                'slot' => $slot,
                'free' => false,
                'additional' => $additional,
                'i18n' => ['card_name'],
            ]),
        ];

        // 終了フラグだけ立てる。その場では終了せず、残りの探査手番と帰還フェイズを行う（001 Q-18、006 §6.4）
        if ($source === self::SOURCE_UNKNOWN) {
            $this->globals->setUnknownAcquirer($playerId);
            array_push($notifications, ...$this->triggerEnd(GlobalValues::END_UNKNOWN, $playerId));
        }
        if ($pileCost === $this->globals->farthestCost() && $this->cards->count(Zone::ExploreDeck, $pileCost) === 0) {
            array_push($notifications, ...$this->triggerEnd($this->globals->farthestPileReason(), 0));
        }

        $counters = ['players' => [$playerId => ['acquiredCount' => $this->cards->count(Zone::Acquired, $playerId)]]];
        if ($pileCost !== null) {
            $counters['piles'] = [$pileCost => $this->cards->count(Zone::ExploreDeck, $pileCost)];
        }
        $notifications[] = new Notification(null, 'countersUpdate', '', $counters);

        // 獲得時効果は状態 44 が解決する（払ったコストは、A145 が比べるために ABYSS のゲームの列に残す。Q481）
        $this->acquire->enqueue($card->id, $playerId, false, $effectiveCost);

        return new ExploreStepResult('acquired', $notifications);
    }

    /**
     * 状態 70。AI の探査手番（020 §4-2、Q635）。AiExplorePolicy で 1 枚決め、人と同じ explore() の経路で獲得する。
     * 決めた理由を N41 aiTargetChosen で先に全員に送る（獲得の通知 cardAcquired の前）。
     * 探査山札の上を取るときは、N41 にカードを載せない（公開は cardAcquired）。選べるものがなければパス（自動パスの通知）。
     */
    public function aiTurn(int $playerId): ExploreStepResult
    {
        $unknown = $this->cards->list(Zone::Unknown)[0] ?? null;
        $choice = AiExplorePolicy::choose(
            $this->targets($playerId),
            $unknown === null ? ExploreRules::UNKNOWN_COST : UnknownBand::cost($unknown->cardNo),
        );
        if ($choice === null) {
            return new ExploreStepResult('passed', [
                $this->aiTargetNotification($playerId, AiExplorePolicy::REASON_NONE, null, null),
                $this->passNotification($playerId, true),
            ]);
        }

        $card = $choice['reason'] === AiExplorePolicy::REASON_ROW ? $this->cards->get($choice['cardId']) : null;
        $result = $this->explore($playerId, $choice['source'], $choice['cardId'], $choice['cost']);

        return new ExploreStepResult($result->transition, [
            $this->aiTargetNotification($playerId, $choice['reason'], $choice['cost'], $card),
            ...$result->notifications,
        ]);
    }

    /**
     * N41 aiTargetChosen（全員）。card は探査列のカードのときだけ載せる（探査山札の上は公開前）。
     */
    private function aiTargetNotification(int $playerId, string $reason, ?int $cost, ?Card $card): Notification
    {
        $message = match ($reason) {
            AiExplorePolicy::REASON_UNKNOWN => clienttranslate('${player_name} explores Unknown'),
            AiExplorePolicy::REASON_ROW => clienttranslate('${player_name} explores the rightmost card in the Cost ${cost} row'),
            AiExplorePolicy::REASON_DECK_TOP => clienttranslate('${player_name} explores the top of the Cost ${cost} supply pile'),
            default => '', // none: 続く自動パスの通知がログに出る
        };
        $args = [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
            'reason' => $reason,
            'cost' => $cost,
        ];
        if ($card !== null) {
            $args['card'] = self::cardView($card);
        }

        return new Notification(null, 'aiTargetChosen', $message, $args);
    }

    /**
     * パスする（actPass と zombie）。
     */
    public function pass(int $playerId): ExploreStepResult
    {
        return new ExploreStepResult('passed', [$this->passNotification($playerId, false)]);
    }

    /**
     * @return list<Notification>
     */
    private function triggerEnd(string $reason, int $playerId): array
    {
        return GameEndTrigger::trigger($this->globals, $this->playerName, $reason, $playerId);
    }

    private function passNotification(int $playerId, bool $auto): Notification
    {
        return new Notification(
            null,
            'explorePassed',
            $auto
                ? clienttranslate('${player_name} has nothing to explore and passes automatically')
                : clienttranslate('${player_name} passes'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'auto' => $auto,
            ],
        );
    }

    /**
     * @return array{id: int, cardNo: int, art: int}
     */
    private static function cardView(Card $card): array
    {
        return ['id' => $card->id, 'cardNo' => $card->cardNo, 'art' => $card->art];
    }

    private static function cardName(Card $card): string
    {
        return CardDefinitions::get(sprintf('%03d', $card->cardNo))->nameEn ?? '';
    }
}
