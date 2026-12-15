<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 効果の実行の入口（021 §6-6）。獲得・除外・整備の 3 つの出来事（と、直接動かす効果）を 1 つの列（グローバル値 `effect_queue`。EffectQueue）で、
 * 入れ子で解決する。5A の `acquire_queue`（獲得時の効果の列）を一般化したもの。BGA の状態クラスより下の層で、状態の遷移・アクションは持たない。
 *
 * - drain(): 列の先頭から 1 つずつ解決する。解決中に起きた新しい出来事は先頭に積まれる（深さ優先。「すぐ解決」＝ R10）。
 *   選択が要る効果に当たったら、要求（グローバル値 `effect_request`。人ごと）を保存して「選択待ち」（遷移名 'effect'）を返す。
 *   解決する効果は、解決を始める前に列から外す（`step` を進める）ので、要求を保存した時点で列に残っているのは、まだ始めていない効果だけ。
 *   したがって状態は列と要求だけで決まり、再読み込み・リプレイで復元できる。
 * - beginSimultaneous(): 列を通さずに、複数の人の効果をいっぺんに始める（ドロー時の優先度 2 の同時の解決。人ごとの要求を同時に持てる。021 §6-2・§13-1）。
 *   drain() は 1 人の要求で止まる（列は 1 つずつ解決する。優先度 3 以下の効果・整備時・除外時・獲得時）。複数の人の要求を持つのは、ここで始めたときだけ。
 * - answer(): 選択を受けて適用する（候補にないカード・枚数・行き先の違反は EffectRuleViolation）。要求が残っていなければ 'resume'
 *   （呼び出し元の状態へ戻って drain() を続ける）、残っていれば 'wait'。
 * - zombie(): 選択待ちの人がゾンビのときの動き（何も選ばない・動かさない・しない）。
 * - 獲得の出来事のうち STANDARD の効果（107・136・143・155・158。DisposeEffects::supports でないもの）は、AcquirePhase が渡す関数が解決する
 *   （5A の状態 44〜47 の動きのまま。選択が要れば 'exclude'・'freeAcquire'・'blackHole'）。AI の選択は、人の選択の状態に入らず、その場で解決して続ける。
 *
 * @phpstan-import-type EffectEntry from GlobalValues
 */
final class EffectRunner
{
    /** drain() が選択待ちのときの遷移名（状態 27 EffectChoice へ。I-43b） */
    public const WAIT = 'effect';
    /** drain() が尽きたときの遷移名 */
    public const FINISHED = 'finished';
    /** answer()・zombie() が、すべての要求を解決したときの遷移名（呼び出し元の状態へ戻る） */
    public const RESUME = 'resume';

    /** @var callable(EffectEntry, EffectDefinition): ExploreStepResult */
    private $standardGain;

    /**
     * @param callable(EffectEntry, EffectDefinition): ExploreStepResult $standardGain 獲得の出来事の STANDARD の効果を 1 つ解決する
     *     （AcquirePhase。遷移名が null なら続ける、あれば選択待ちとして返す。通知は結果に載せる）
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
        private readonly EffectQueue $queue,
        private readonly DisposeEffects $actions,
        callable $standardGain,
    ) {
        $this->standardGain = $standardGain;
    }

    // ---- 列 ----

    /**
     * 直接動かす効果（ドロー時など、出来事ではない発動条件の効果）を列に積む。$front なら先頭（入れ子）。
     * $ctx は EffectQueue::effect の $extra（effect_no・anchor_id。借りた効果・付加カードのとき）。
     *
     * @param array<string, mixed> $ctx
     */
    public function enqueueEffect(int $playerId, Card $source, Trigger $trigger, int $index, bool $front = false, array $ctx = []): void
    {
        $entry = EffectQueue::effect($playerId, $source, $trigger, $index, $ctx);
        if ($front) {
            $this->queue->pushFront([$entry]);
        } else {
            $this->queue->pushBack([$entry]);
        }
    }

    /**
     * 列の先頭から、選択が要る効果に当たるまで解決する。
     * 'effect'（選択待ち。要求は requestFor()）・STANDARD の選択（'exclude'・'freeAcquire'・'blackHole'。結果の playerId が選ぶ人）・'finished'（尽きた）を返す。
     * 選択待ちの要求が残っているときは、何も進めず 'effect' を返す。
     */
    public function drain(): ExploreStepResult
    {
        $notifications = [];
        if ($this->globals->effectRequests() !== []) {
            return $this->waiting($notifications);
        }
        while (($entry = $this->queue->head()) !== null) {
            $card = $this->cards->get($entry['card_id']);
            [$trigger, $index] = self::locate($entry);
            $effects = CardDefinitions::get(sprintf('%03d', self::definitionNo($entry, $card)))?->effectsFor($trigger) ?? [];
            $effect = $effects[$index] ?? null;
            if ($effect === null) {
                $this->queue->pop();
                continue;
            }
            if (!DisposeEffects::supports($effect)) {
                if ($entry['kind'] !== EffectQueue::GAIN) {
                    throw new \LogicException("effect not supported: {$effect->kind->value} ({$entry['kind']})");
                }
                $result = ($this->standardGain)($entry, $effect);
                array_push($notifications, ...$result->notifications);
                if ($result->transition !== null) {
                    return new ExploreStepResult($result->transition, $notifications, $result->playerId);
                }
                continue;
            }
            // 解決する効果は、始める前に列から外す。効果が積む新しい出来事は、残りの効果の前（先頭）に並ぶ
            if ($entry['kind'] === EffectQueue::EFFECT || $index + 1 >= count($effects)) {
                $this->queue->pop();
            } else {
                $this->queue->advanceStep();
            }
            $step = $this->actions->begin($entry['player_id'], $card, $effect, $trigger, $index, $entry['ctx']);
            array_push($notifications, ...$step->notifications);
            if ($step->request !== null) {
                $this->storeRequest($step->request);
                return $this->waiting($notifications);
            }
        }
        return new ExploreStepResult(self::FINISHED, $notifications);
    }

    /**
     * 直接動かす効果を、列を通さずに全部いっぺんに始める（ドロー時の優先度 2 の、自分だけに作用する効果の同時の解決。021 §6-2・§13-1）。
     * 渡した順（R2 の順）に始め、選択が要る人の要求を保存する（人ごとに 1 つ。drain() と違い、複数の人が同時に要求を持てる）。
     * 始めた効果が積んだ新しい出来事は列に残る（要求がすべて解決した後に、呼び出し元が drain() で解決する）。
     * 要求があれば 'effect'（状態 27 へ。選ぶ人は waitingPlayers()）、なければ 'finished'。
     *
     * @param list<array{player_id: int, card: Card, trigger: Trigger, index: int, ctx: array<string, mixed>}> $starts
     */
    public function beginSimultaneous(array $starts): ExploreStepResult
    {
        $notifications = [];
        foreach ($starts as $start) {
            $card = $start['card'];
            $defNo = (int) ($start['ctx']['effect_no'] ?? $card->cardNo);
            $effect = CardDefinitions::get(sprintf('%03d', $defNo))?->effectsFor($start['trigger'])[$start['index']] ?? null;
            if ($effect === null || !DisposeEffects::supports($effect)) {
                throw new \LogicException('effect not supported: ' . $card->cardNo);
            }
            $step = $this->actions->begin($start['player_id'], $card, $effect, $start['trigger'], $start['index'], $start['ctx']);
            array_push($notifications, ...$step->notifications);
            if ($step->request !== null) {
                $this->storeRequest($step->request);
            }
        }
        return $this->hasRequests() ? $this->waiting($notifications) : new ExploreStepResult(self::FINISHED, $notifications);
    }

    /**
     * 帰還フェイズの状態 54（ReturnStart。021 §6-7）の、人ごとの 1 行を、いっぺんに始める。beginSimultaneous と同じく、選択が要る人の要求を人ごとに保存する。
     * 行の種類: `effect`（帰還時の効果。card の Trigger::Return の index 番目）・`dock`（帰還整備。card は準備場のカード）・
     * `dockAll`（帰還整備だけが残る人の、まとめての整備。cards は準備場の宿主の並び）・`next`（次に解決する行の選択。rows は {card, kind} の並び）。要求があれば 'effect'、なければ 'finished'。
     *
     * @param list<array{player_id: int, kind: string, card: Card, index: int, rows?: list<array{card: Card, kind: string}>, cards?: list<Card>}> $starts
     */
    public function beginReturnStarts(array $starts): ExploreStepResult
    {
        $notifications = [];
        foreach ($starts as $start) {
            if ($start['kind'] === 'dock') {
                $step = $this->actions->beginReturnDock($start['player_id'], $start['card']);
            } elseif ($start['kind'] === 'dockAll') {
                $step = $this->actions->dockAllOnReturn($start['player_id'], $start['cards'] ?? []);
            } elseif ($start['kind'] === 'next') {
                $step = $this->actions->askReturnNext($start['player_id'], $start['rows'] ?? []);
            } else {
                $effect = CardDefinitions::get(sprintf('%03d', $start['card']->cardNo))?->effectsFor(Trigger::Return)[$start['index']] ?? null;
                if ($effect === null || !DisposeEffects::supports($effect)) {
                    throw new \LogicException('effect not supported: ' . $start['card']->cardNo);
                }
                $step = $this->actions->begin($start['player_id'], $start['card'], $effect, Trigger::Return, $start['index'], []);
            }
            array_push($notifications, ...$step->notifications);
            if ($step->request !== null) {
                $this->storeRequest($step->request);
            }
        }
        return $this->hasRequests() ? $this->waiting($notifications) : new ExploreStepResult(self::FINISHED, $notifications);
    }

    /**
     * 作った要求をそのまま出す（列を通さない選択。ドロー時の同じ優先度の自分の効果を解決する順の選択。021 §6-2c）。
     * 選ぶ人は waitingPlayers() に入る。
     *
     * @param array<string, mixed> $request EffectRequests::build の要求
     */
    public function askDirect(array $request): void
    {
        $this->storeRequest($request);
    }

    /**
     * 列にも要求にも、解決待ちが残っていないか。
     */
    public function isIdle(): bool
    {
        return $this->queue->isEmpty() && !$this->hasRequests();
    }

    // ---- 選択の要求と回答 ----

    /**
     * 選択待ちの要求があるか。
     */
    public function hasRequests(): bool
    {
        return $this->globals->effectRequests() !== [];
    }

    /**
     * 選択待ちの人（状態 27 の多重アクティブの対象）。
     *
     * @return list<int>
     */
    public function waitingPlayers(): array
    {
        return array_keys($this->globals->effectRequests());
    }

    /**
     * その人の要求を、画面（状態 27 の getArgs の `_private`）に渡す形で返す。選択待ちでなければ null。
     *
     * @return array{type: string, source: array{id: int, cardNo: int}, candidates: list<array<string, mixed>>, min: int, max: int,
     *     dests: list<string>, items: list<int>|null, optional: bool, prompt: string}|null
     */
    public function requestFor(int $playerId): ?array
    {
        $request = $this->globals->effectRequests()[$playerId] ?? null;
        return $request === null ? null : EffectRequests::view($request);
    }

    /**
     * 回答を受けて、検査し、適用する。回答の形は要求の種類による（EffectRequests）。
     * 'resume'（すべての要求を解決した。呼び出し元の状態へ戻って drain() を続ける）か 'wait'（ほかの人の要求が残っている）を返す。
     *
     * @throws EffectRuleViolation
     */
    public function answer(int $playerId, mixed $payload): ExploreStepResult
    {
        $request = $this->globals->effectRequests()[$playerId] ?? throw new EffectRuleViolation(EffectRuleViolation::NOT_YOUR_TURN);
        return $this->complete($playerId, $request, EffectRequests::validate($request, $payload));
    }

    /**
     * 選択待ちの人がゾンビのときの動き（021 §13-1・E-21。何も選ばない・動かさない・しない。山札を見る効果のシャッフルは行う）。
     * 要求がなければ何もしない。
     */
    public function zombie(int $playerId): ExploreStepResult
    {
        $request = $this->globals->effectRequests()[$playerId] ?? null;
        if ($request === null) {
            return new ExploreStepResult($this->hasRequests() ? 'wait' : self::RESUME, []);
        }
        return $this->complete($playerId, $request, EffectRequests::emptyAnswer($request));
    }

    // ---- 戻り先 ----

    /**
     * 選択の状態（27）が終わったときに戻る状態の ID（呼び出し元が、状態 27 へ出る前に書く）。
     */
    public function resumeState(): ?int
    {
        return $this->globals->effectResume();
    }

    public function setResumeState(?int $stateId): void
    {
        $this->globals->setEffectResume($stateId);
    }

    // ---- 内部 ----

    /**
     * @param array<string, mixed> $request
     */
    private function complete(int $playerId, array $request, mixed $answer): ExploreStepResult
    {
        $requests = $this->globals->effectRequests();
        unset($requests[$playerId]);
        $this->globals->setEffectRequests($requests);

        $step = $this->actions->apply($request, $answer);
        if ($step->request !== null) {
            $this->storeRequest($step->request);
        }
        return new ExploreStepResult($this->hasRequests() ? 'wait' : self::RESUME, $step->notifications);
    }

    /**
     * @param array<string, mixed> $request
     */
    private function storeRequest(array $request): void
    {
        $requests = $this->globals->effectRequests();
        $requests[(int) $request['player_id']] = $request;
        $this->globals->setEffectRequests($requests);
    }

    /**
     * @param list<Notification> $notifications
     */
    private function waiting(array $notifications): ExploreStepResult
    {
        return new ExploreStepResult(self::WAIT, $notifications, $this->waitingPlayers()[0] ?? null);
    }

    /**
     * 効果の定義を持つカードの番号（観測衛星が借りた効果は、card_id のカードではなく、借りた元のカード。ctx の effect_no）。
     *
     * @param EffectEntry $entry
     */
    private static function definitionNo(array $entry, Card $card): int
    {
        return (int) ($entry['ctx']['effect_no'] ?? $card->cardNo);
    }

    /**
     * 出来事・効果の要素から、解決する効果の発動条件と、その発動条件の効果の中での位置。
     *
     * @param EffectEntry $entry
     * @return array{0: Trigger, 1: int}
     */
    private static function locate(array $entry): array
    {
        return match ($entry['kind']) {
            EffectQueue::EFFECT => [Trigger::from((string) ($entry['ctx']['trigger'] ?? '')), (int) ($entry['ctx']['index'] ?? 0)],
            EffectQueue::BANISH => [Trigger::Banish, $entry['step']],
            EffectQueue::DOCK => [Trigger::Dock, $entry['step']],
            default => [Trigger::Gain, $entry['step']],
        };
    }
}
