<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiEffectPolicy;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Ai\LiteralAiEffectPolicy;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\ResolveCursor;
use Bga\Games\MinimumJourney\Data\ResolveEntry;
use Bga\Games\MinimumJourney\Data\ResolveEntryRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * ドロー時効果の解決エンジン（状態 30。018 §5、006 §5.2）の DB を使う部分。
 * BGA の Table には依存せず、送る通知は戻り値（DrawStep）で返す。結合テストで直接動かす。
 *
 * resolve_cursor（優先度 6→1 のカーソルと、選択の待ち）と resolve_entry（解決キュー）で進める。
 * 同じ優先度の中は、お守りの持ち主から時計回り（PriorityOrder。R2）に 1 つずつ解決する。
 * advance() は自動で解決できる行を状態を出ずに進め、プレイヤーの選択が要るところで割り込み先
 * （'pod' 31／'copy' 32／'wormhole' 33／'laser' 34／'simul' 35）を返す。
 * 割り込み状態のアクションは、このクラスの対応するメソッドを呼んで状態 30 に戻る。
 *
 * ABYSS の、カードを動かす効果（DisposeEffects::supports。021 §6-2・§9）は、EffectRunner（状態 27・44 の実行系）に渡して解決する。
 * 優先度 2（自分だけに作用する効果）は STANDARD と同じ同時の組に入り、人ごとの要求を同時に出す（状態 27。遷移 effect）。優先度 3（A132・A134。探査場にかかわる）は
 * 1 つずつ列に積み、状態 44（遷移 acquire）で解決する。整備時・除外時・獲得時の効果は、列の中で入れ子に解決してから、ここに戻る。
 * 同じ組に STANDARD の同時の効果を持つ人がいるときは、STANDARD の同時の解決（状態 35）を先に済ませてから ABYSS を始める（自分だけの効果なので、結果は変わらない）。
 *
 * 借りた効果（R8。146 の付加カード・111 のコピー元）は、行を足す。借りた効果の優先度が、いま解決している優先度以上なら
 * その場で（次に）解決し、小さければカーソルがそこに来たときに解決する。止める効果（R5。140・153）は、解決した時点で
 * まだ解決していない行だけを止める。あとから足された行にも、解決済みの止める効果（draw_filters）を照らす。
 *
 * AI（AiSeat::ID。2 人用の席。020）が持ち主の行は、AI をアクティブにせず（できない）、AiEffectPolicy の動きでその場で解決して続ける:
 * 任意の効果は使わない（138・111・109・112・120・137・149）、強制の効果（108・105・110・152）は AiEffectPolicy で決めた選択を、
 * 人・ゾンビと同じ適用の経路（chooseLockedCard・DrawEffects::apply）に通す。145 の「他の人」からは AI を外す（D-4）。
 *
 * @phpstan-import-type Plan from DrawEffects
 */
final class DrawResolver
{
    /** @var callable(int): string */
    private $playerName;
    /** @var callable(): list<int> */
    private $seatOrder;
    private readonly DrawEffects $effects;
    private readonly AiEffectPolicy $ai;

    /**
     * @param callable(int): string $playerName
     * @param callable(): list<int> $seatOrder 席順（時計回り。D10）のプレイヤー ID
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly PlayerValues $players,
        private readonly GlobalValues $globals,
        private readonly ResolveEntryRepository $entries,
        private readonly ExploreOutputCalculator $calculator,
        callable $playerName,
        callable $seatOrder,
        ?AiEffectPolicy $ai = null,
        private readonly ?EffectRunner $runner = null,
    ) {
        $this->playerName = $playerName;
        $this->seatOrder = $seatOrder;
        $this->effects = new DrawEffects($cards, $playerName);
        $this->ai = $ai ?? new LiteralAiEffectPolicy();
    }

    // ---- 入口 ----

    /**
     * 018 §5-2 enqueue。このドローで引かれたカードは、効果を持たないものも含めて全て行にする（145 の対象判定に使う）。
     * 行の順は PriorityOrder の順（同じ人の中は引いた順）。効果を持たない行は、はじめから done。
     *
     * @param array<int, Card> $drawn プレイヤー ID => 引いたカード
     */
    public function enqueue(array $drawn): void
    {
        $this->entries->clear();
        $this->globals->setDrawFilters([]);
        $this->globals->setNextChoiceRecords(GlobalValues::emptyNextChoiceRecords());
        foreach ($this->order() as $playerId) {
            $card = $drawn[$playerId] ?? null;
            if ($card === null) {
                continue;
            }
            $this->insertRow($playerId, $card->id, $card->cardNo, ResolveEntry::ORIGIN_DRAWN, null, null);
        }
        $this->globals->setResolveCursor(new ResolveCursor(DrawPriorities::ORDER[0]));
    }

    /**
     * 状態 30 の onEnteringState。優先度 6 → 1 の順に、選択が要る行まで進める。
     */
    public function advance(): DrawStep
    {
        $notifications = [];
        while (true) {
            $cursor = $this->globals->resolveCursor();
            if ($cursor->p === 0) {
                $cursor = $cursor->withP(DrawPriorities::ORDER[0]);
                $this->globals->setResolveCursor($cursor);
            }
            if ($this->runner !== null && $cursor->wait === ResolveCursor::WAIT_EFFECT) {
                $back = $this->takeBack();
                if ($back !== null) {
                    return $this->finish($back->transition, $notifications);
                }
                continue;
            }
            $row = $this->pendingRows($cursor->p)[0] ?? null;
            if ($row === null) {
                if ($cursor->p <= 1) {
                    return $this->complete($notifications);
                }
                $this->globals->setResolveCursor($cursor->withP($cursor->p - 1));
                continue;
            }
            $step = $this->resolveRow($row, $cursor, $notifications);
            if ($step !== null) {
                return $this->finish($step->transition, [...$notifications, ...$step->notifications], $step->activePlayer);
            }
        }
    }

    /**
     * @param list<Notification> $notifications
     */
    private function finish(?string $transition, array $notifications, ?int $activePlayer = null): DrawStep
    {
        $notifications[] = $this->counters();
        return new DrawStep($transition, $notifications, $activePlayer);
    }

    /**
     * 全ての行を解決し終えた。キューを空にして 'done' を返す（記録は解決した時点で next_choice_records に書いてある）。
     *
     * @param list<Notification> $notifications
     */
    private function complete(array $notifications): DrawStep
    {
        $this->entries->clear();
        $this->globals->setDrawFilters([]);
        $this->globals->setResolveCursor(ResolveCursor::idle());
        return $this->finish('done', $notifications);
    }

    /**
     * 1 行を解決する。選択の待ちが要るなら割り込み先（DrawStep）を返し、自動で終われば null（次の行へ）。
     *
     * @param list<Notification> $notifications
     */
    private function resolveRow(ResolveEntry $row, ResolveCursor $cursor, array &$notifications): ?DrawStep
    {
        $effect = DrawEffects::effectOf($row);
        $handler = DrawPriorities::handlerFor((int) $row->effPriority, $effect->kind);
        switch ($handler) {
            case DrawPriorities::HANDLER_RECORD:
                $notifications[] = $this->record($row, $effect);
                $this->settle($row);
                return null;
            case DrawPriorities::HANDLER_SUPPRESS:
                array_push($notifications, ...$this->suppress($row, $effect));
                return null;
            case DrawPriorities::HANDLER_ATTACH:
                array_push($notifications, ...$this->attach($row));
                return null;
            case DrawPriorities::HANDLER_POD:
                return $this->stepPod($row, $cursor, $notifications);
            case DrawPriorities::HANDLER_EXTRA_PREPARE:
                array_push($notifications, ...$this->extraPrepare($row));
                return null;
            case DrawPriorities::HANDLER_WORMHOLE:
                return $this->stepWormhole($row, $cursor, $notifications);
            case DrawPriorities::HANDLER_LASER:
                return $this->stepLaser($row, $cursor, $notifications);
            case DrawPriorities::HANDLER_SIMUL:
                return $this->stepSimul($notifications);
            case DrawPriorities::HANDLER_COPY:
                return $this->stepCopy($row, $cursor);
            case DrawPriorities::HANDLER_EFFECT:
                return $this->stepEffect($row);
            default:
                $this->settle($row); // 表にない組み合わせは何もしない（S-2）
                return null;
        }
    }

    // ---- 並び・キュー ----

    /**
     * 同じ優先度の中の順（持ち主から時計回り。R2）。このときのお守りの持ち主で数える（R11）。
     *
     * @return list<int>
     */
    private function order(): array
    {
        return PriorityOrder::players(($this->seatOrder)(), $this->cards->orderHolder());
    }

    /**
     * 解決していない行のうち、実効優先度が p 以上のもの（先に解決する順。優先度の大きい順 → order の順 → seq の順）。
     * p より大きい行は、借りた効果としてその場で解決する行（R8）。
     *
     * @return list<ResolveEntry>
     */
    private function pendingRows(int $p): array
    {
        $index = array_flip($this->order());
        $rows = array_values(array_filter(
            $this->entries->all(),
            static fn(ResolveEntry $e): bool => $e->isPending() && $e->effPriority !== null && $e->effPriority >= $p,
        ));
        usort($rows, static fn(ResolveEntry $a, ResolveEntry $b): int => [
            -(int) $a->effPriority,
            $index[$a->player] ?? PHP_INT_MAX,
            $a->seq,
        ] <=> [
            -(int) $b->effPriority,
            $index[$b->player] ?? PHP_INT_MAX,
            $b->seq,
        ]);
        return $rows;
    }

    /**
     * いま選択を待っている行（カーソルの待ちが指定の種類のときの、先頭の未解決の行）。
     */
    private function waitingRow(string $wait): ?ResolveEntry
    {
        $cursor = $this->globals->resolveCursor();
        if ($cursor->wait !== $wait) {
            return null;
        }
        return $this->pendingRows($cursor->p)[0] ?? null;
    }

    private function settle(ResolveEntry $row): void
    {
        $this->entries->setStatus($row->id, ResolveEntry::STATUS_DONE);
    }

    private function setWait(?string $wait): void
    {
        $this->globals->setResolveCursor($this->globals->resolveCursor()->withWait($wait));
    }

    /**
     * 行を足す。借りた効果・付加カードは、実効優先度（借りた効果の優先度）で解決される（R8）。効果を持たない行は done。
     */
    private function insertRow(int $player, ?int $cardId, int $typeId, string $origin, ?int $host, ?int $borrowedTypeId): int
    {
        $own = self::priorityOf($typeId);
        $effective = $borrowedTypeId === null ? $own : self::priorityOf($borrowedTypeId);
        return $this->entries->insert(
            $player,
            $cardId,
            $typeId,
            $origin,
            $host,
            $own,
            $effective,
            $effective === null ? ResolveEntry::STATUS_DONE : ResolveEntry::STATUS_PENDING,
            $borrowedTypeId,
        );
    }

    /**
     * カードのドロー時の効果の優先度（1〜6）。ドロー時の効果を持たないカードは null。
     */
    private static function priorityOf(int $typeId): ?int
    {
        return DrawEffects::definitionOf($typeId)?->effectsFor(Trigger::Draw)[0]->priority ?? null;
    }

    /**
     * 行の根（引いたカードの行）。付加カード・借りた効果の行は、付け先・借りた側をたどる。
     */
    private function rootOf(ResolveEntry $entry): ResolveEntry
    {
        while ($entry->origin !== ResolveEntry::ORIGIN_DRAWN && $entry->host !== null) {
            $entry = $this->entries->get($entry->host);
        }
        return $entry;
    }

    /**
     * 効果の位置の基準になるカード。付加カード・借りた効果は、引いたカード（付け先の 146・借りた側の 111）の位置で数える。
     */
    private function anchorOf(ResolveEntry $entry): Card
    {
        return $this->cards->get((int) $this->rootOf($entry)->cardId);
    }

    // ---- 優先度 6・1: 次の準備選択への記録 ----

    /**
     * 解決した時点で next_choice_records に記録する（取り消さない。145 で戻されても残る。016 No.4）。
     */
    private function record(ResolveEntry $row, EffectDefinition $effect): Notification
    {
        $records = $this->globals->nextChoiceRecords();
        $mode = (string) ($effect->params['mode'] ?? '');
        switch ($mode) {
            case 'DRAW_ONLY':
            case 'STOP_ONLY':
                $records['restrictions'][] = [
                    'player' => $row->player,
                    'mode' => $mode === 'DRAW_ONLY' ? GlobalValues::RESTRICT_DRAW_ONLY : GlobalValues::RESTRICT_STOP_ONLY,
                    'priority' => (int) $row->effPriority,
                    'seq' => $row->seq,
                ];
                $kind = $mode === 'DRAW_ONLY' ? 'drawOnly' : 'stopOnly';
                break;
            case 'LATE_CHOICE':
                $records['late'] = $row->player;
                $kind = 'late';
                break;
            default:
                $records['forceDraw'] = true;
                $kind = 'forceDraw';
        }
        $this->globals->setNextChoiceRecords($records);
        return $this->recorded($kind, $row);
    }

    private function recorded(string $kind, ResolveEntry $entry): Notification
    {
        $message = match ($kind) {
            'forceDraw' => clienttranslate('${player_name}\'s ${card_name} forces everyone to choose Draw next'),
            'drawOnly' => clienttranslate('${player_name} must choose Draw next (${card_name})'),
            'stopOnly' => clienttranslate('${player_name} must choose Stop next (${card_name})'),
            default => clienttranslate('${player_name} will choose after the others next (${card_name})'),
        };
        return new Notification(null, 'nextChoiceRecorded', $message, [
            'kind' => $kind,
            'player_id' => $entry->player,
            'player_name' => ($this->playerName)($entry->player),
            'card_name' => DrawEffects::nameOf($entry->effectNo()),
            'i18n' => ['card_name'],
        ]);
    }

    // ---- 優先度 5: 止める効果（140・153）・何かの部品（146） ----

    /**
     * 止める効果（R5）。まだ解決していない行（優先度 6 を除く）を、止める条件で判定し、通らなければ止める。
     * 先に解決した方が後を止める（Q141）。止めたあと、あとから足される行のために draw_filters に記録する。
     *
     * @return list<Notification>
     */
    private function suppress(ResolveEntry $row, EffectDefinition $effect): array
    {
        $this->settle($row);
        $rule = (string) $effect->suppressRule;
        $notifications = [];
        foreach ($this->inOrder(array_filter($this->entries->all(), static fn(ResolveEntry $e): bool => $e->isPending())) as $entry) {
            if (DrawEffects::effectOf($entry)->isImmuneToSuppression()) {
                continue; // 優先度 6 は止められない（R5）
            }
            $symbols = DrawEffects::definitionOf($this->rootOf($entry)->typeId)->symbols ?? [];
            if (!DrawRules::passes($rule, $symbols, $entry->player, $row->player)) {
                $notifications[] = $this->stop($entry, $row);
            }
        }
        $this->globals->setDrawFilters([...$this->globals->drawFilters(), $row->id]);
        return $notifications;
    }

    /**
     * あとから足された行（付加カード・借りた効果）を、解決済みの止める効果に照らす（R5。Q140）。
     * 付加カード・借りた効果は、引いたカード（付け先・借りた側）の引いた時点のシンボルで判定する（016 No.7）。
     *
     * @return list<Notification>
     */
    private function applyRecordedFilters(int $entryId): array
    {
        $entry = $this->entries->get($entryId);
        if (!$entry->isPending() || DrawEffects::effectOf($entry)->isImmuneToSuppression()) {
            return [];
        }
        $symbols = DrawEffects::definitionOf($this->rootOf($entry)->typeId)->symbols ?? [];
        foreach ($this->globals->drawFilters() as $filterId) {
            $filter = $this->entries->get($filterId);
            $rule = (string) DrawEffects::effectOf($filter)->suppressRule;
            if (!DrawRules::passes($rule, $symbols, $entry->player, $filter->player)) {
                return [$this->stop($entry, $filter)];
            }
        }
        return [];
    }

    private function stop(ResolveEntry $entry, ResolveEntry $blocker): Notification
    {
        $this->entries->setStatus($entry->id, ResolveEntry::STATUS_STOPPED);
        return new Notification(
            null,
            'effectSuppressed',
            clienttranslate('The On Draw effect of ${card_name} (${player_name}) is cancelled by ${source_name}'),
            [
                'player_id' => $entry->player,
                'player_name' => ($this->playerName)($entry->player),
                'card_id' => $entry->cardId,
                'card_name' => DrawEffects::nameOf($entry->typeId),
                'source_card_id' => $blocker->cardId,
                'source_name' => DrawEffects::nameOf($blocker->effectNo()),
                'i18n' => ['card_name', 'source_name'],
            ],
        );
    }

    /**
     * 146: 山札の上 1 枚を横に置く。付加カードは借りた効果（R8）で、そのカードの優先度で解決する。山札 0 枚なら何もしない。
     *
     * @return list<Notification>
     */
    private function attach(ResolveEntry $row): array
    {
        $this->settle($row);
        $host = $row->cardId === null ? null : $this->cards->get($row->cardId);
        $top = $this->cards->peekTop(Zone::Deck, $row->player, 1)[0] ?? null;
        if ($host === null || $top === null) {
            return []; // 山札 0 枚なら何もしない（002 No.50 (f)）
        }
        $this->cards->attach($host, $top);
        $attached = $this->cards->get($top->id);
        $notifications = [new Notification(
            null,
            'attachedCardDrawn',
            clienttranslate('${player_name} places ${card_name} beside ${host_name}'),
            [
                'player_id' => $row->player,
                'player_name' => ($this->playerName)($row->player),
                'host_card_id' => $host->id,
                'host_name' => DrawEffects::nameOf($host->cardNo),
                'card' => DrawEffects::cardView($attached),
                'card_name' => DrawEffects::nameOf($attached->cardNo),
                'i18n' => ['host_name', 'card_name'],
            ],
        )];
        $newId = $this->insertRow($row->player, $attached->id, $attached->cardNo, ResolveEntry::ORIGIN_ATTACHED, $row->id, null);
        array_push($notifications, ...$this->applyRecordedFilters($newId));
        return $notifications;
    }

    // ---- 優先度 4: 145 ----

    /**
     * @param list<Notification> $notifications
     */
    private function stepPod(ResolveEntry $pod, ResolveCursor $cursor, array &$notifications): ?DrawStep
    {
        if ($cursor->wait === ResolveCursor::WAIT_POD) {
            array_push($notifications, ...$this->applyPod($pod));
            $this->settle($pod);
            $this->setWait(null);
            return null;
        }
        if ($this->podTargets($pod) === []) {
            $this->settle($pod);
            return null;
        }
        $this->setWait(ResolveCursor::WAIT_POD);
        return new DrawStep('pod', []);
    }

    /**
     * 145 の対象になる行（持ち主以外の人で、この回にカードを引いて、まだ戻していない者。AI は含めない）。
     *
     * @return list<ResolveEntry>
     */
    private function podTargets(ResolveEntry $pod): array
    {
        return array_values(array_filter(
            $this->entries->all(),
            static fn(ResolveEntry $e): bool => $e->origin === ResolveEntry::ORIGIN_DRAWN
                && $e->status !== ResolveEntry::STATUS_RETURNED
                && $e->cardId !== null
                && $e->player !== $pod->player
                && !AiSeat::isAi($e->player), // AI は「他の人」だが引き直さない（D-4・E-15）
        ));
    }

    /**
     * 31 に入るべき 145 の行（いま決定を待っているもの）。
     */
    private function pendingPod(): ?ResolveEntry
    {
        $row = $this->waitingRow(ResolveCursor::WAIT_POD);
        return $row !== null && $row->isEffect(CardKey::RunawayTeleportPod) ? $row : null;
    }

    /**
     * 31 で決める人（持ち主から時計回り）。
     *
     * @return list<int>
     */
    public function podTargetPlayers(): array
    {
        $pod = $this->pendingPod();
        if ($pod === null) {
            return [];
        }
        return array_map(static fn(ResolveEntry $e): int => $e->player, $this->inOrder($this->podTargets($pod)));
    }

    public function podOwner(): ?int
    {
        return $this->pendingPod()?->player;
    }

    /**
     * 決定済みの人（内容は含まない）。
     *
     * @return list<int>
     */
    public function podDecidedPlayers(): array
    {
        $pod = $this->pendingPod();
        if ($pod === null) {
            return [];
        }
        $decided = [];
        foreach ($this->inOrder($this->podTargets($pod)) as $entry) {
            if ($entry->decision !== null) {
                $decided[] = $entry->player;
            }
        }
        return $decided;
    }

    /**
     * 本人の決定（null＝未決定）。本人以外には返さないこと（H8）。
     */
    public function podDecisionOf(int $playerId): ?bool
    {
        foreach ($this->entries->all() as $entry) {
            if ($entry->origin === ResolveEntry::ORIGIN_DRAWN && $entry->player === $playerId && $entry->decision !== null) {
                return $entry->decision === 1;
            }
        }
        return null;
    }

    /**
     * 本人がこの回に引いたカード（公開情報）。
     */
    public function drawnCardOf(int $playerId): ?Card
    {
        foreach ($this->entries->all() as $entry) {
            if ($entry->origin === ResolveEntry::ORIGIN_DRAWN && $entry->player === $playerId && $entry->cardId !== null) {
                return $this->cards->get($entry->cardId);
            }
        }
        return null;
    }

    /**
     * 31 の actDecideReturn。押した時点で確定する。決定の内容は載せない（H8）。
     *
     * @throws DrawRuleViolation
     */
    public function decideReturn(int $playerId, bool $return): DrawStep
    {
        $pod = $this->pendingPod();
        $target = null;
        if ($pod !== null) {
            foreach ($this->podTargets($pod) as $entry) {
                if ($entry->player === $playerId) {
                    $target = $entry;
                }
            }
        }
        if ($target === null) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        if ($target->decision !== null) {
            throw new DrawRuleViolation(DrawRuleViolation::ALREADY_DECIDED);
        }
        $this->entries->setDecision($target->id, $return ? 1 : 0);
        return new DrawStep(null, [new Notification(null, 'podDecided', '', [
            'player_id' => $playerId,
            'player_name' => ($this->playerName)($playerId),
        ])]);
    }

    /**
     * 全員の決定が出そろった後の適用: 戻した人のカードを山札へ → シャッフル → 1 枚準備する（効果は発動しない。D7）。
     * すでに解決した効果（154 など）は取り消さない（Q393）。
     *
     * @return list<Notification>
     */
    private function applyPod(ResolveEntry $pod): array
    {
        $byPlayer = [];
        foreach ($this->podTargets($pod) as $entry) {
            $byPlayer[$entry->player] = $entry;
        }
        $notifications = [];
        foreach ($this->order() as $playerId) {
            $entry = $byPlayer[$playerId] ?? null;
            if ($entry === null || $entry->cardId === null) {
                continue;
            }
            if ($entry->decision === 1) {
                array_push($notifications, ...$this->returnDrawnCard($entry));
            } else {
                $notifications[] = new Notification(null, 'podKept', clienttranslate('${player_name} keeps the drawn card'), [
                    'player_id' => $playerId,
                    'player_name' => ($this->playerName)($playerId),
                ]);
            }
        }
        $this->entries->clearDecisions();
        return $notifications;
    }

    /**
     * 引いたカード（横のカードも一緒。Q400）を山札へ戻してシャッフルし、1 枚補充する。
     *
     * @return list<Notification>
     */
    private function returnDrawnCard(ResolveEntry $entry): array
    {
        $card = $this->cards->get((int) $entry->cardId);
        $attached = $this->cards->attachedTo($card)[0] ?? null;
        $notifications = [$this->effects->returned($entry->player, $card, $attached?->id, 'pod')];
        $this->cards->returnToDeck([$card], $entry->player, true);
        $this->release($entry);
        $notifications[] = $this->effects->shuffled($entry->player);
        $drawn = $this->cards->drawTopToPrep($entry->player);
        if ($drawn !== null) {
            $notifications[] = $this->effects->cardDrawn($entry->player, $drawn, 'pod', '');
        }
        return $notifications;
    }

    /**
     * カードが準備場を離れた行（と、その付加カード・借りた効果の行）。まだ解決していない効果は発動しない（R9）。
     * すでに解決した効果は取り消さない。
     */
    private function release(ResolveEntry $entry): void
    {
        $this->entries->setCardId($entry->id, null);
        $ids = [$entry->id];
        do {
            $added = false;
            foreach ($this->entries->all() as $e) {
                if ($e->host !== null && in_array($e->host, $ids, true) && !in_array($e->id, $ids, true)) {
                    $ids[] = $e->id;
                    $added = true;
                }
            }
        } while ($added);
        foreach ($this->entries->all() as $e) {
            if (in_array($e->id, $ids, true) && $e->isPending()) {
                $this->entries->setStatus($e->id, ResolveEntry::STATUS_RETURNED);
            }
        }
    }

    /**
     * 戻して引き直す効果（009・014）で、まだ解決していない引いたカードが準備場を離れたら、その行を returned にする（R9）。
     */
    private function syncReturned(): void
    {
        foreach ($this->entries->all() as $entry) {
            if ($entry->origin !== ResolveEntry::ORIGIN_DRAWN || !$entry->isPending() || $entry->cardId === null) {
                continue;
            }
            $card = $this->cards->getMany([$entry->cardId])[$entry->cardId] ?? null;
            if ($card === null || $card->zone !== Zone::Prep) {
                $this->release($entry);
            }
        }
    }

    // ---- 優先度 3: 127・138・108 ----

    /**
     * 127: 準備終了している人全員が 1 枚補充する（ドロー時は働かない。山札が 0 枚の人は補充しない）。
     *
     * @return list<Notification>
     */
    private function extraPrepare(ResolveEntry $row): array
    {
        $sourceName = DrawEffects::nameOf($row->effectNo());
        $notifications = [];
        foreach ($this->order() as $playerId) {
            if (!$this->players->prepFinished($playerId)) {
                continue;
            }
            $drawn = $this->cards->drawTopToPrep($playerId);
            if ($drawn !== null) {
                $notifications[] = $this->effects->cardDrawn($playerId, $drawn, 'fuel', $sourceName);
            }
        }
        $this->settle($row);
        return $notifications;
    }

    // 138

    /**
     * @param list<Notification> $notifications
     */
    private function stepWormhole(ResolveEntry $row, ResolveCursor $cursor, array &$notifications): ?DrawStep
    {
        if ($cursor->wait === ResolveCursor::WAIT_WORMHOLE) {
            return new DrawStep('wormhole', [], $row->player);
        }
        if (AiSeat::isAi($row->player) && $this->ai->skipsOptional(DrawEffects::effectOf($row))) {
            $this->settle($row); // AI は任意の効果を使わない。山札の上も公開しない（Q636・No.8・E-14）
            return null;
        }
        $top = $this->cards->peekTop(Zone::Deck, $row->player, 1)[0] ?? null;
        if ($top === null) {
            $this->settle($row);
            return null;
        }
        $notifications[] = new Notification(
            null,
            'wormholeRevealed',
            clienttranslate('${player_name} reveals ${card_name} from the top of their deck'),
            [
                'player_id' => $row->player,
                'player_name' => ($this->playerName)($row->player),
                'card' => DrawEffects::cardView($top),
                'card_name' => DrawEffects::nameOf($top->cardNo),
                'i18n' => ['card_name'],
            ],
        );
        if ($this->wormholeCandidates($top) === []) {
            $notifications[] = $this->wormholeKept($row, $top);
            $this->settle($row);
            return null;
        }
        $this->setWait(ResolveCursor::WAIT_WORMHOLE);
        return new DrawStep('wormhole', [], $row->player);
    }

    /**
     * 138 の入れ替え候補: 列にある、表にしたカードと印字の探査コストが同じカード（002 No.42 (a)）。
     * 108 が予約した列のカードも入れ替えられる（016 No.8。交換は獲得ではない）。
     *
     * @return list<Card>
     */
    public function wormholeCandidates(Card $revealed): array
    {
        $cost = DrawEffects::definitionOf($revealed->cardNo)->cost ?? 0;
        if ($cost <= 0) {
            return [];
        }
        return $this->cards->list(Zone::Row, $cost);
    }

    public function wormholeOwner(): ?int
    {
        return $this->waitingRow(ResolveCursor::WAIT_WORMHOLE)?->player;
    }

    /**
     * 表にした山札の上のカード（公開情報）。
     */
    public function wormholeRevealed(): ?Card
    {
        $owner = $this->wormholeOwner();
        return $owner === null ? null : ($this->cards->peekTop(Zone::Deck, $owner, 1)[0] ?? null);
    }

    /**
     * 33 の actWormhole。null は入れ替えない（表にしたカードは山札の上に戻す）。入れ替えても山札をシャッフルしない。
     * 入れ替えは獲得ではない（獲得時の効果は発動せず、1 ラウンドの獲得にも数えない。D-16）。
     *
     * @throws DrawRuleViolation
     */
    public function wormhole(int $playerId, ?int $rowCardId): DrawStep
    {
        $entry = $this->waitingRow(ResolveCursor::WAIT_WORMHOLE);
        $top = $this->wormholeRevealed();
        if ($entry === null || $entry->player !== $playerId || $top === null) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        if ($rowCardId === null) {
            $notifications = [$this->wormholeKept($entry, $top)];
            $this->settle($entry);
            $this->setWait(null);
            return new DrawStep(null, $notifications);
        }
        $row = null;
        foreach ($this->wormholeCandidates($top) as $card) {
            if ($card->id === $rowCardId) {
                $row = $card;
            }
        }
        if ($row === null) {
            throw new DrawRuleViolation(DrawRuleViolation::INVALID_TARGET);
        }
        $notifications = [new Notification(
            null,
            'wormholeSwapped',
            clienttranslate('${player_name} swaps ${card_name} with ${row_card_name} of Cost ${cost} in the row'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card' => DrawEffects::cardView($top),
                'card_name' => DrawEffects::nameOf($top->cardNo),
                'cost' => $row->locationArg,
                'slot' => $row->order,
                'row_card_id' => $row->id,
                'row_card_name' => DrawEffects::nameOf($row->cardNo),
                'i18n' => ['card_name', 'row_card_name'],
            ],
        )];
        $this->cards->move($top, Zone::Row, $row->locationArg, $row->order);
        $this->cards->returnToDeck([$row], $playerId, false); // 山札の上に残す（シャッフルしない）
        $locked = $this->globals->lockedCard();
        if ($locked !== null && $locked['card_id'] === $row->id) {
            $this->globals->setLockedCard(null); // 予約した列のカードが列を離れたので、予約も終わる
        }
        $this->settle($entry);
        $this->setWait(null);
        return new DrawStep(null, $notifications);
    }

    private function wormholeKept(ResolveEntry $entry, Card $top): Notification
    {
        return new Notification(
            null,
            'wormholeKept',
            clienttranslate('${player_name} puts ${card_name} back on the top of their deck'),
            [
                'player_id' => $entry->player,
                'player_name' => ($this->playerName)($entry->player),
                'card_name' => DrawEffects::nameOf($top->cardNo),
                'i18n' => ['card_name'],
            ],
        );
    }

    /**
     * zombie は入れ替えない（006 §7）。
     *
     * @throws DrawRuleViolation
     */
    public function zombieWormhole(int $playerId): DrawStep
    {
        return $this->wormhole($playerId, null);
    }

    // 108

    /**
     * @param list<Notification> $notifications
     */
    private function stepLaser(ResolveEntry $row, ResolveCursor $cursor, array &$notifications): ?DrawStep
    {
        if (AiSeat::isAi($row->player)) {
            // AI-LOCK（020 §4-2）。選べるカードがなければ何もしない。選んだ予約は人と同じ経路（chooseLockedCard）で適用する
            $cardId = $this->ai->lockTarget($this->laserCandidates());
            if ($cardId === null) {
                $this->settle($row);
                return null;
            }
            $this->setWait(ResolveCursor::WAIT_LASER);
            array_push($notifications, ...$this->chooseLockedCard($row->player, $cardId)->notifications);
            return null;
        }
        if ($cursor->wait !== ResolveCursor::WAIT_LASER && $this->laserCandidates() === []) {
            $this->settle($row);
            return null;
        }
        $this->setWait(ResolveCursor::WAIT_LASER);
        return new DrawStep('laser', [], $row->player);
    }

    /**
     * 108 の候補: 探査場の列のカード（未確認帯域は含まない）。
     *
     * @return list<Card>
     */
    public function laserCandidates(): array
    {
        $result = [];
        foreach ($this->globals->exploreCosts() as $cost) {
            array_push($result, ...$this->cards->list(Zone::Row, $cost));
        }
        return $result;
    }

    public function laserOwner(): ?int
    {
        return $this->waitingRow(ResolveCursor::WAIT_LASER)?->player;
    }

    /**
     * 34 の actChooseLockedCard。選んだカードを持ち主つきで記録する（ラウンドの間有効）。
     *
     * @throws DrawRuleViolation
     */
    public function chooseLockedCard(int $playerId, int $cardId): DrawStep
    {
        $entry = $this->waitingRow(ResolveCursor::WAIT_LASER);
        if ($entry === null || $entry->player !== $playerId) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        $picked = null;
        foreach ($this->laserCandidates() as $card) {
            if ($card->id === $cardId) {
                $picked = $card;
            }
        }
        if ($picked === null) {
            throw new DrawRuleViolation(DrawRuleViolation::INVALID_TARGET);
        }
        $this->globals->setLockedCard(['player_id' => $playerId, 'card_id' => $picked->id]);
        $this->settle($entry);
        $this->setWait(null);
        return new DrawStep(null, [new Notification(
            null,
            'laserSightLocked',
            clienttranslate('${player_name} reserves ${card_name} for this round'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card' => DrawEffects::cardView($picked),
                'card_name' => DrawEffects::nameOf($picked->cardNo),
                'i18n' => ['card_name'],
            ],
        )]);
    }

    /**
     * zombie が 108 を持つ場合は対象を選ばない（ロックしない。006 §7）。
     *
     * @throws DrawRuleViolation
     */
    public function zombieLaser(int $playerId): DrawStep
    {
        $entry = $this->waitingRow(ResolveCursor::WAIT_LASER);
        if ($entry === null || $entry->player !== $playerId) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        $this->settle($entry);
        $this->setWait(null);
        return new DrawStep(null, []);
    }

    // ---- 優先度 2: 同時の組（105・109・110・112・120・137・149・152） ----

    /**
     * 優先度 2 の同時の組（5-4）。先頭から、区切りになる行（観測衛星）の手前までの、山札の操作の行。
     *
     * @return list<ResolveEntry>
     */
    private function simulGroup(): array
    {
        $group = [];
        foreach ($this->pendingRows($this->globals->resolveCursor()->p) as $entry) {
            $effect = DrawEffects::effectOf($entry);
            if (!DrawPriorities::isSimultaneous((int) $entry->effPriority, $effect) || $effect->interferes()) {
                break;
            }
            $group[] = $entry;
        }
        return $group;
    }

    /**
     * @param list<Notification> $notifications
     */
    private function stepSimul(array &$notifications): ?DrawStep
    {
        $waiting = false;
        $abyss = [];
        foreach ($this->simulGroup() as $entry) {
            if (DisposeEffects::supports(DrawEffects::effectOf($entry))) {
                $abyss[] = $entry; // ABYSS の効果は、STANDARD の同時の解決を済ませてから始める（EffectRunner）
                continue;
            }
            if (AiSeat::isAi($entry->player)) {
                array_push($notifications, ...$this->resolveAiSimul($entry)); // AI のぶんは待たずに解決する
                continue;
            }
            if ($this->effects->plan($entry, $this->anchorOf($entry)) === null) {
                array_push($notifications, ...$this->effects->auto($entry));
                $this->settle($entry);
            } else {
                $waiting = true;
            }
        }
        if ($waiting) {
            // 1 人が複数の効果を持つとき、35 を出入りして 1 つずつ解決する
            $this->setWait(ResolveCursor::WAIT_SIMUL);
            return new DrawStep('simul', []);
        }
        return $abyss === [] ? null : $this->startAbyssGroup($abyss, $notifications);
    }

    /**
     * AI の同時の組の 1 行。任意の効果は全体を使わない（見る・シャッフルもしない。No.8）。強制の効果（105・110・152）は
     * AiEffectPolicy の選択を、人と同じ DrawEffects::apply で適用する。
     *
     * @return list<Notification>
     */
    private function resolveAiSimul(ResolveEntry $entry): array
    {
        if ($this->ai->skipsOptional(DrawEffects::effectOf($entry))) {
            $this->settle($entry);
            return [];
        }
        $anchor = $this->anchorOf($entry);
        $plan = $this->effects->plan($entry, $anchor);
        if ($plan === null) {
            $notifications = $this->effects->auto($entry);
        } else {
            [$action, $payload] = $this->ai->peekAction($plan);
            $notifications = $this->effects->apply($entry, $anchor, $plan, $action, $payload);
        }
        $this->settle($entry);
        $this->syncReturned();
        return $notifications;
    }

    /**
     * 35 で選ぶ人と、その計画（持ち主から時計回り）。
     *
     * @return array<int, array{entry: ResolveEntry, anchor: Card, plan: Plan}>
     */
    public function simulRequests(): array
    {
        if ($this->globals->resolveCursor()->wait !== ResolveCursor::WAIT_SIMUL) {
            return [];
        }
        $result = [];
        foreach ($this->simulGroup() as $entry) {
            if (DisposeEffects::supports(DrawEffects::effectOf($entry))) {
                continue; // ABYSS の効果は状態 27（EffectRunner）で解決する
            }
            $anchor = $this->anchorOf($entry);
            $plan = $this->effects->plan($entry, $anchor);
            if ($plan !== null && !isset($result[$entry->player])) {
                $result[$entry->player] = ['entry' => $entry, 'anchor' => $anchor, 'plan' => $plan];
            }
        }
        return $result;
    }

    /**
     * 35 のアクション（actArrangeTop／actYesNo／actTopOrBottom／actPickFromDeck／actPickOne）。
     *
     * @throws DrawRuleViolation
     */
    public function simulAction(int $playerId, string $action, mixed $payload): DrawStep
    {
        $request = $this->simulRequests()[$playerId] ?? null;
        if ($request === null) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        $notifications = $this->effects->apply($request['entry'], $request['anchor'], $request['plan'], $action, $payload);
        $this->settle($request['entry']);
        $this->syncReturned();
        return $this->finish(null, $notifications);
    }

    /**
     * zombie の既定行動（006 §7）。
     *
     * @throws DrawRuleViolation
     */
    public function simulZombie(int $playerId): DrawStep
    {
        $request = $this->simulRequests()[$playerId] ?? null;
        if ($request === null) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        [$action, $payload] = $this->effects->zombieAction($request['plan']);
        return $this->simulAction($playerId, $action, $payload);
    }

    // ---- ABYSS: カードを動かす効果（EffectRunner。021 §6-2） ----

    /**
     * 優先度 2 の同時の組にいる ABYSS の効果を、まとめて始める。人ごとの要求を同時に出す（遷移 effect → 状態 27。選ぶ人は 27 が決める）。
     * 要求がなく、整備時・除外時・獲得時の列が残ったときは、列の解決を状態 44（遷移 acquire）に渡す。どちらもなければ続ける。
     * 組は R2 の順（お守りの持ち主から時計回り）。AI の任意の効果は始めない（見る・シャッフルもしない。No.8）。
     * 行は始める前に解決済みにする（効果は、始めたら列と要求だけで進み、この行には戻らない）。
     *
     * @param list<ResolveEntry> $entries
     * @param list<Notification> $notifications
     */
    private function startAbyssGroup(array $entries, array &$notifications): ?DrawStep
    {
        $starts = [];
        $started = [];
        foreach ($entries as $entry) {
            if (isset($started[$entry->player])) {
                continue; // 同じ人の 2 つ目以降は、1 つ目が終わった後の組で解決する（人ごとの要求は 1 つ。35 と同じ）
            }
            $started[$entry->player] = true;
            $effect = DrawEffects::effectOf($entry);
            $this->settle($entry);
            if ($this->runner === null || (AiSeat::isAi($entry->player) && $this->ai->skipsOptional($effect))) {
                continue;
            }
            $starts[] = [
                'player_id' => $entry->player,
                'card' => $this->cards->get((int) $entry->cardId),
                'trigger' => Trigger::Draw,
                'index' => 0,
                'ctx' => $this->effectCtx($entry),
            ];
        }
        if ($starts === [] || $this->runner === null) {
            return null;
        }
        $result = $this->runner->beginSimultaneous($starts);
        array_push($notifications, ...$result->notifications);
        $this->setWait(ResolveCursor::WAIT_EFFECT);
        if ($result->transition === EffectRunner::WAIT) {
            $this->runner->setResumeState(StateId::DRAW_RESOLVE);
            return new DrawStep('effect', []);
        }
        return $this->runner->isIdle() ? null : new DrawStep('acquire', []);
    }

    /**
     * 優先度 3 の ABYSS の効果（A132・A134）を 1 つ、列に積んで、列の解決を状態 44（遷移 acquire）に渡す。AI の任意の効果は始めない。
     */
    private function stepEffect(ResolveEntry $row): ?DrawStep
    {
        $effect = DrawEffects::effectOf($row);
        $this->settle($row);
        if ($this->runner === null || (AiSeat::isAi($row->player) && $this->ai->skipsOptional($effect))) {
            return null;
        }
        $this->runner->enqueueEffect($row->player, $this->cards->get((int) $row->cardId), Trigger::Draw, 0, false, $this->effectCtx($row));
        $this->setWait(ResolveCursor::WAIT_EFFECT);
        return new DrawStep('acquire', []);
    }

    /**
     * 状態 44・27 から戻ってきたとき（待ち = effect）。列に残りがあれば、また渡す。なければ待ちを終えて、解決前に準備場を離れた行を外す（R9）。
     * 渡すときは DrawStep（遷移 effect か acquire）、続けてよいときは null。
     */
    private function takeBack(): ?DrawStep
    {
        if ($this->runner === null) {
            return null;
        }
        if ($this->runner->hasRequests()) {
            $this->runner->setResumeState(StateId::DRAW_RESOLVE);
            return new DrawStep('effect', []);
        }
        if (!$this->runner->isIdle()) {
            return new DrawStep('acquire', []);
        }
        $this->setWait(null);
        $this->syncReturned();
        return null;
    }

    /**
     * 列に積む効果の ctx。借りた効果は効果の定義を持つカード（effect_no）、付加カード・借りた効果は「直前」の基準のカード（anchor_id）を持つ。
     *
     * @return array<string, mixed>
     */
    private function effectCtx(ResolveEntry $row): array
    {
        return ['effect_no' => $row->effectNo(), 'anchor_id' => $this->anchorOf($row)->id];
    }

    // ---- 111: 観測衛星 ----

    private function stepCopy(ResolveEntry $row, ResolveCursor $cursor): ?DrawStep
    {
        if (AiSeat::isAi($row->player) && $this->ai->skipsOptional(DrawEffects::effectOf($row))) {
            $this->settle($row); // AI は観測衛星（任意）を使わない（コピー元を選ばない。Q636）
            return null;
        }
        if ($cursor->wait !== ResolveCursor::WAIT_COPY && $this->copyCandidates() === []) {
            $this->settle($row);
            return null;
        }
        $this->setWait(ResolveCursor::WAIT_COPY);
        return new DrawStep('copy', [], $row->player);
    }

    /**
     * コピー元の候補: 探査場の列の、[太陽系]または[天の川銀河]を持ち【ドロー時】効果を持つカード（002 No.28 (d)）。
     *
     * @return list<Card>
     */
    public function copyCandidates(): array
    {
        $result = [];
        foreach ($this->globals->exploreCosts() as $cost) {
            foreach ($this->cards->list(Zone::Row, $cost) as $card) {
                $definition = DrawEffects::definitionOf($card->cardNo);
                $draw = $definition?->effectsFor(Trigger::Draw)[0] ?? null;
                if ($definition === null || $draw === null || $draw->interferes()) {
                    continue;
                }
                if ($definition->hasSymbol(Symbol::SolarSystem) || $definition->hasSymbol(Symbol::MilkyWay)) {
                    $result[] = $card;
                }
            }
        }
        return $result;
    }

    private function pendingCopy(): ?ResolveEntry
    {
        $row = $this->waitingRow(ResolveCursor::WAIT_COPY);
        return $row !== null && $row->isCard(CardKey::ObservationSatellite) ? $row : null;
    }

    public function copyOwner(): ?int
    {
        return $this->pendingCopy()?->player;
    }

    public function copyCardId(): ?int
    {
        return $this->pendingCopy()?->cardId;
    }

    /**
     * 32 の actChooseCopySource。選んだカードの効果を借りた行を足す（R8。借りた効果の優先度で解決する）。
     *
     * @throws DrawRuleViolation
     */
    public function chooseCopy(int $playerId, int $cardId): DrawStep
    {
        $entry = $this->pendingCopy();
        if ($entry === null || $entry->player !== $playerId) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        $source = null;
        foreach ($this->copyCandidates() as $card) {
            if ($card->id === $cardId) {
                $source = $card;
            }
        }
        if ($source === null) {
            throw new DrawRuleViolation(DrawRuleViolation::INVALID_TARGET);
        }
        $notifications = [new Notification(
            null,
            'copySourceChosen',
            clienttranslate('${player_name} copies ${source_name} with ${card_name}'),
            [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card_id' => $entry->cardId,
                'source' => DrawEffects::cardView($source),
                'card_name' => DrawEffects::nameOf(CardKey::ObservationSatellite->typeId()),
                'source_name' => DrawEffects::nameOf($source->cardNo),
                'i18n' => ['card_name', 'source_name'],
            ],
        )];
        $this->settle($entry);
        $borrowedId = $this->insertRow(
            $entry->player,
            $entry->cardId,
            $entry->typeId,
            ResolveEntry::ORIGIN_BORROWED,
            $entry->id,
            $source->cardNo,
        );
        array_push($notifications, ...$this->applyRecordedFilters($borrowedId));
        $this->setWait(null);
        return new DrawStep(null, $notifications);
    }

    /**
     * 32 の actSkipCopy。観測衛星は任意なので、使わなくてもよい（Q329）。通知は送らない。
     *
     * @throws DrawRuleViolation
     */
    public function skipCopy(int $playerId): DrawStep
    {
        $entry = $this->pendingCopy();
        if ($entry === null || $entry->player !== $playerId) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        $this->settle($entry);
        $this->setWait(null);
        return new DrawStep(null, []);
    }

    /**
     * zombie は使わない（018 §5-5）。
     *
     * @throws DrawRuleViolation
     */
    public function zombieCopy(int $playerId): DrawStep
    {
        return $this->skipCopy($playerId);
    }

    // ---- 共通 ----

    /**
     * 行を、同じ優先度の中の順（持ち主から時計回り → seq）に並べる。
     *
     * @param array<int, ResolveEntry> $entries
     * @return list<ResolveEntry>
     */
    private function inOrder(array $entries): array
    {
        $index = array_flip($this->order());
        $rows = array_values($entries);
        usort($rows, static fn(ResolveEntry $a, ResolveEntry $b): int => [$index[$a->player] ?? PHP_INT_MAX, $a->seq]
            <=> [$index[$b->player] ?? PHP_INT_MAX, $b->seq]);
        return $rows;
    }

    /**
     * N33 countersUpdate（全員分。山札・裏向き・準備場の枚数と、現在の探査出力）。
     */
    private function counters(): Notification
    {
        $players = [];
        foreach (($this->seatOrder)() as $playerId) {
            $players[$playerId] = [
                'deckCount' => $this->cards->count(Zone::Deck, $playerId),
                'facedownCount' => $this->cards->count(Zone::Facedown, $playerId),
                'prepCount' => $this->cards->count(Zone::Prep, $playerId),
                'outputNow' => $this->calculator->outputNow($playerId),
                'rigCards' => $this->calculator->rigCards($playerId),
            ];
            if ($this->globals->isAbyss()) {
                $players[$playerId]['dockCount'] = $this->cards->count(Zone::Dock, $playerId);
            }
        }
        return new Notification(null, 'countersUpdate', '', ['players' => $players]);
    }
}
