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
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 帰還フェイズの順 2・順 3（ABYSS のゲームだけ。021 §6-7・§6-7c。I-45b）。
 *
 * - 順 2（状態 50 ReturnAmulet・51 AmuletExcludeChoice）: お守りが移り（強が先）、獲得時を解決する。動かす獲得時の効果（A156）は獲得の出来事を列に積んで状態 44 で解決する
 *   （選択は状態 27）。準備場の 1 枚を任意で除外する獲得時（158）は、状態 51 で解決する（その除外が積んだ除外時の出来事は、また状態 44 で解決する）。
 *   強弱 2 枚の獲得時は、同時にではなく、強 → 弱の順に 1 つずつ解決する（互いに干渉しない獲得時なので結果は同じ。021 §6-7c・未確定 No.37）。
 * - 順 3（状態 55 ReturnLate）: 優先度 1 の帰還時 A111（獲得したお守りを裏返してよい）。順 1 の終わりに記録した `return_records.late` から解決する。
 *   裏返した面の獲得時は、まだ出していなければ出す（Q432・Q515）。
 *
 * 50・51・55 から状態 44 へ出るときは、グローバル値 `acquire_return`（戻り先の状態 ID）に自分を書く（44 は、帰還フェイズでは書いていなければ 54 へ戻る）。
 * 進み具合は `return_progress`（GlobalValues::returnProgress）に持つので、再読み込みしても続けられる。
 */
final class ReturnAmuletPhase
{
    private readonly EffectQueue $queue;
    private readonly GainEvents $gainEvents;
    private readonly EffectSources $sources;
    private readonly AiEffectPolicy $ai;

    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
        private readonly ReturnPhase $returnPhase,
        private readonly EffectRunner $runner,
        ?AiEffectPolicy $ai = null,
    ) {
        $this->queue = new EffectQueue($globals);
        $this->gainEvents = new GainEvents($cards, $globals);
        $this->sources = new EffectSources($cards);
        $this->ai = $ai ?? new LiteralAiEffectPolicy();
    }

    /**
     * まだお守りを移していない（状態 50 の最初の入り）か。
     */
    public function isFirstEntry(): bool
    {
        return $this->globals->returnProgress()['amulet'] === '';
    }

    // ---- 順 2（状態 50） ----

    /**
     * 状態 50 に入った（または戻った）ときの 1 回分。
     * 遷移: 'acquire'（獲得時・除外時の出来事が列にある。状態 44 へ。終われば 50 へ戻る）・'exclude'（158 の獲得時。結果の playerId が選ぶ人。状態 51 へ。終われば 50 へ戻る）・'late'（終わった。状態 55 へ）。
     *
     * @param list<int> $seatOrder
     */
    public function advanceAmulet(array $seatOrder): ExploreStepResult
    {
        $this->globals->setPhase(GlobalValues::PHASE_RETURN);
        $progress = $this->globals->returnProgress();
        $notifications = [];
        if ($progress['amulet'] === '') {
            $moved = $this->returnPhase->transferAmulets($seatOrder);
            $notifications = $moved['notifications'];
            foreach ($moved['holders'] as $entry) {
                $charm = $entry['charm'];
                $progress['resolved'][$charm->id] = [$charm->cardNo];
                if ($this->hasMovingGain($charm)) {
                    // 強い方が先（moved['holders'] は強が先頭）。獲得時は所有権が変わらなくても出す（Q592）
                    $this->queue->pushBack($this->gainEvents->entries($entry['holder'], $charm, 'amulet'));
                }
            }
            $progress['amulet'] = 'gain';
            $this->globals->setReturnProgress($progress);
        }

        if (!$this->queue->isEmpty()) {
            $this->globals->setAcquireReturn(StateId::RETURN_AMULET);
            return new ExploreStepResult('acquire', $notifications);
        }
        if ($progress['amulet'] === 'gain') {
            $progress['amulet'] = 'ward';
        }
        if ($progress['amulet'] === 'ward') {
            // 158 の獲得時（準備場の 1 枚を任意で除外）は、動かす獲得時（A156）を解決した後（強 → 弱）
            $progress['amulet'] = 'done';
            $progress['back'] = StateId::RETURN_AMULET;
            $this->globals->setReturnProgress($progress);
            $holder = $this->wardHolder();
            if ($holder !== null) {
                return new ExploreStepResult('exclude', $notifications, $holder);
            }
        }
        return new ExploreStepResult('late', $notifications);
    }

    /**
     * 状態 51（158 の除外）が終わったときの遷移（ABYSS のゲーム）。除外が積んだ除外時の出来事があれば状態 44 へ（終われば元の状態へ戻る）、なければ元の状態（50 か 55）へ戻る。
     */
    public function afterWard(): string
    {
        $back = $this->globals->returnProgress()['back'];
        if (!$this->queue->isEmpty()) {
            $this->globals->setAcquireReturn($back);
            return 'acquire';
        }
        return $back === StateId::RETURN_LATE ? 'toReturnLate' : 'toReturnAmulet';
    }

    /**
     * 獲得時に、動かす効果（A156 の整備／除外）を持つ面か。持たなければ獲得の出来事は積まない（158 は状態 51、A155・157 は効果なし）。
     */
    private function hasMovingGain(Card $charm): bool
    {
        foreach (CardDefinitions::get(sprintf('%03d', $charm->cardNo))?->effectsFor(Trigger::Gain) ?? [] as $effect) {
            if (DisposeEffects::supports($effect)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 158 の獲得時（準備場の 1 枚を任意で除外）を行う人。いなければ null（AI・準備場が空の人は行わない。020 §6-1）。
     */
    private function wardHolder(): ?int
    {
        foreach ($this->cards->amuletCards() as $charm) {
            $ward = ReturnPhase::prepExcludeEffect($charm);
            if ($ward === null) {
                continue;
            }
            $holder = $charm->locationArg;
            if (AiSeat::isAi($holder) && $this->ai->skipsOptional($ward)) {
                continue;
            }
            if ($this->cards->count(Zone::Prep, $holder) > 0) {
                return $holder;
            }
        }
        return null;
    }

    // ---- 順 3（状態 55） ----

    /**
     * 状態 55 に入った（または戻った）ときの 1 回分。
     * 遷移: 'effect'（A111 の選択待ち。状態 27 へ。戻りは 55）・'acquire'（裏返した面の獲得時などの出来事。状態 44 へ。終われば 55 へ戻る）・
     * 'exclude'（裏返して 158 になったお守りの獲得時。状態 51 へ。終われば 55 へ戻る）・'next'（終わった。状態 52 へ）。
     *
     * @param list<int> $seatOrder
     */
    public function advanceLate(array $seatOrder): ExploreStepResult
    {
        $this->globals->setPhase(GlobalValues::PHASE_RETURN);
        $notifications = [];
        while (true) {
            if ($this->runner->hasRequests()) {
                return new ExploreStepResult(EffectRunner::WAIT, $notifications);
            }
            if (!$this->queue->isEmpty()) {
                $this->globals->setAcquireReturn(StateId::RETURN_LATE);
                return new ExploreStepResult('acquire', $notifications);
            }
            $progress = $this->globals->returnProgress();
            if ($progress['ward'] !== null) {
                $holder = $progress['ward'];
                $progress['ward'] = null;
                $progress['back'] = StateId::RETURN_LATE;
                $this->globals->setReturnProgress($progress);
                $ward = $this->cards->heldAmulet($holder);
                if ($ward !== null && ReturnPhase::prepExcludeEffect($ward) !== null && $this->cards->count(Zone::Prep, $holder) > 0) {
                    return new ExploreStepResult('exclude', $notifications, $holder);
                }
                continue;
            }
            $start = $this->nextFlip();
            if ($start === null) {
                break;
            }
            array_push($notifications, ...$this->runner->beginSimultaneous([$start])->notifications);
        }
        return new ExploreStepResult('next', $notifications);
    }

    /**
     * 記録 `late` から、次に解決する A111 を取り出す（記録から外す）。解決する前に準備場を離れた（整備・除外された）カード・お守りを持っていない人・AI は使わない（R9・Q436。020 §6-1）。
     * 順は、（強）の持ち主が先（Q467）、同じなら記録の順。A148 の記録は残す（状態 52 が解決する）。
     *
     * @return array{player_id: int, card: Card, trigger: Trigger, index: int, ctx: array<string, mixed>}|null
     */
    private function nextFlip(): ?array
    {
        $records = $this->globals->returnRecords();
        $flips = array_values(array_filter($records['late'], static fn(array $r): bool => self::isFlip($r)));
        if ($flips === []) {
            return null;
        }
        usort($flips, function (array $a, array $b): int {
            return $this->amuletRank($a['player_id']) <=> $this->amuletRank($b['player_id']);
        });
        $record = $flips[0];
        $removed = false;
        $records['late'] = array_values(array_filter($records['late'], static function (array $r) use ($record, &$removed): bool {
            if (!$removed && $r === $record) {
                $removed = true;
                return false;
            }
            return true;
        }));
        $this->globals->setReturnRecords($records);

        $card = $this->cards->getMany([$record['card_id']])[$record['card_id']] ?? null;
        if ($card === null || AiSeat::isAi($record['player_id']) || $this->cards->heldAmulet($record['player_id']) === null || !$this->isLive($record)) {
            return $this->nextFlip();
        }
        return ['player_id' => $record['player_id'], 'card' => $card, 'trigger' => Trigger::Return, 'index' => $record['index'], 'ctx' => []];
    }

    /**
     * @param array{player_id: int, card_id: int, card_no: int, index: int} $record
     */
    private function isLive(array $record): bool
    {
        foreach ($this->sources->forPlayer($record['player_id'], Trigger::Return) as $source) {
            if ($source->kind === EffectSource::PREP && $source->card->id === $record['card_id'] && $source->index === $record['index']) {
                return true;
            }
        }
        return false;
    }

    private function amuletRank(int $playerId): int
    {
        $amulet = $this->cards->heldAmulet($playerId);
        return $amulet !== null && CardRepository::isStrongAmulet($amulet) ? 0 : 1;
    }

    /**
     * 帰還時の記録が、お守りを裏返す効果（A111）か。
     *
     * @param array{player_id: int, card_id: int, card_no: int, index: int} $record
     */
    private static function isFlip(array $record): bool
    {
        $effect = CardDefinitions::get(sprintf('%03d', $record['card_no']))?->effectsFor(Trigger::Return)[$record['index']] ?? null;
        return $effect !== null && $effect->kind === EffectKind::AmuletFlip;
    }
}
