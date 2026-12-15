<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 帰還フェイズの順 1（状態 54 ReturnStart。ABYSS のゲームだけ。021 §6-7・§6-7b。I-45a）: 優先度 2 の帰還時の効果（A101・A108・A125・A149）と帰還整備。
 *
 * 自分だけに作用するので、全員が同時に解決する（R4）。人ごとに「まだ解決していない行」を持ち（グローバル値 `return_cursor`）、
 * 1 回の組で、人ごとに行を 1 つずつ始める（`EffectRunner::beginReturnStarts`。選択が要る人は状態 27 へ。整備時の効果が積んだ出来事は状態 44 へ）。
 * 行は、帰還時の行（準備場の横向きでない付加カードを含むカード。準備した順）→ 帰還整備の行（準備場の宿主。準備した順）の並び。
 * 解決する前に準備場を離れた（整備・除外された）カードの効果は発動しない（R9。Q374・Q436）ので、組のたびに残りの行を確かめ直す。
 * 順で結果が変わりうるとき（残りが 2 つ以上で、動かす行が 1 つ以上ある。帰還整備だけのときを除く）は、人（AI を除く）に次に解決する行を選ばせる（未確定 No.1 の暫定案）。
 * 帰還整備だけが残るときは順を聞かない。A128 が無ければ残りを 1 回でまとめて整備し（'dockAll'）、あれば準備した順に 1 枚ずつ確認する（024 §5）。
 *
 * 終わったら、準備場に残っている優先度 1 の帰還時の効果（A111・A148）を `return_records` の `late` に記録する（記録するだけ。A111 は状態 55、A148 は状態 52 が解決する。I-45b）。
 */
final class ReturnStartPhase
{
    /** 帰還時の効果の行 */
    private const KIND_EFFECT = 'effect';
    /** 帰還整備の行 */
    private const KIND_DOCK = 'dock';

    private readonly EffectSources $sources;
    private readonly EffectQueue $queue;

    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
        private readonly EffectRunner $runner,
    ) {
        $this->sources = new EffectSources($cards);
        $this->queue = new EffectQueue($globals);
    }

    /**
     * 状態 54 に入った（または戻った）ときの 1 回分。
     * 遷移: 'effect'（選択待ち。状態 27 へ。戻り先は 54）・'acquire'（整備時などの出来事が列に残った。状態 44 へ。終われば 54 へ戻る）・'next'（終わった。状態 50 へ）。
     *
     * @param list<int> $seatOrder
     */
    public function advance(array $seatOrder): ExploreStepResult
    {
        $this->globals->setPhase(GlobalValues::PHASE_RETURN);
        if (!$this->globals->returnCursor()['started']) {
            $this->begin($seatOrder);
        }

        $notifications = [];
        while (true) {
            if ($this->runner->hasRequests()) {
                return new ExploreStepResult(EffectRunner::WAIT, $notifications);
            }
            if (!$this->queue->isEmpty()) {
                return new ExploreStepResult('acquire', $notifications);
            }
            $starts = $this->nextStarts($seatOrder);
            if ($starts === []) {
                break;
            }
            array_push($notifications, ...$this->runner->beginReturnStarts($starts)->notifications);
        }

        $this->finish($seatOrder);
        return new ExploreStepResult('next', $notifications);
    }

    // ---- 行の作成 ----

    /**
     * 行を作り、記録を初期化する。
     *
     * @param list<int> $seatOrder
     */
    private function begin(array $seatOrder): void
    {
        $rows = [];
        foreach ($seatOrder as $playerId) {
            $rows[$playerId] = $this->buildRows($playerId);
        }
        $this->globals->setReturnCursor(['started' => true, 'rows' => $rows, 'next' => []]);
        $this->globals->setReturnRecords(['late' => [], 'keep' => []]);
        $this->globals->resetReturnProgress();
    }

    /**
     * 人の、優先度 2 の帰還時の行と帰還整備の行。
     *
     * @return list<array{card_id: int, kind: string, index: int}>
     */
    private function buildRows(int $playerId): array
    {
        $rows = [];
        foreach ($this->sources->forPlayer($playerId, Trigger::Return) as $source) {
            if ($source->kind === EffectSource::PREP && $source->effect->priority === 2) {
                $rows[] = ['card_id' => $source->card->id, 'kind' => self::KIND_EFFECT, 'index' => $source->index];
            }
        }
        foreach ($this->sources->activePrepCards($playerId) as $entry) {
            if ($entry['card']->id === $entry['host']->id && $this->hasReturnDock($entry['host'])) {
                $rows[] = ['card_id' => $entry['host']->id, 'kind' => self::KIND_DOCK, 'index' => 0];
            }
        }
        return $rows;
    }

    /**
     * 準備場の宿主（と付加カード）が、帰還整備の印を持つか。付加カードが持つとき、宿主と付加カードの 2 枚とも整備する（Q362）。
     */
    private function hasReturnDock(Card $host): bool
    {
        foreach ([$host, ...$this->cards->attachedTo($host)] as $card) {
            if (CardDefinitions::get(sprintf('%03d', $card->cardNo))?->returnDock === true) {
                return true;
            }
        }
        return false;
    }

    // ---- 次の組 ----

    /**
     * 人ごとに、次に始める行を決める。残りの行は、解決する前に準備場を離れたものを外す（R9）。残りがなければその人は終わり。
     *
     * @param list<int> $seatOrder
     * @return list<array{player_id: int, kind: string, card: Card, index: int, rows?: list<array{card: Card, kind: string}>, cards?: list<Card>}>
     */
    private function nextStarts(array $seatOrder): array
    {
        $cursor = $this->globals->returnCursor();
        $starts = [];
        foreach ($seatOrder as $playerId) {
            $rows = $this->liveRows($playerId, $cursor['rows'][$playerId] ?? []);
            $chosen = $cursor['next'][$playerId] ?? null;
            unset($cursor['next'][$playerId]);
            if ($rows === []) {
                $cursor['rows'][$playerId] = [];
                continue;
            }
            $pickAt = 0;
            if ($chosen !== null && $chosen !== 0) {
                foreach ($rows as $i => $row) {
                    if ($row['card_id'] === $chosen) {
                        $pickAt = $i;
                        break;
                    }
                }
            } elseif ($chosen === null && count($rows) >= 2 && $this->allDock($rows)) {
                // 帰還整備だけが残るとき、順は結果を変えない（024 §5）。A128 が無ければ、残りをまとめて整備する。A128 があれば、順は聞かず準備した順に 1 枚ずつ確認する
                if (!$this->sources->hasAllOptional($playerId)) {
                    $cursor['rows'][$playerId] = [];
                    $starts[] = [
                        'player_id' => $playerId,
                        'kind' => 'dockAll',
                        'card' => $this->cards->get($rows[0]['card_id']),
                        'index' => 0,
                        'cards' => array_map(fn(array $row): Card => $this->cards->get($row['card_id']), $rows),
                    ];
                    continue;
                }
            } elseif ($chosen === null && !AiSeat::isAi($playerId) && count($rows) >= 2 && $this->hasMover($rows)) {
                // 順で結果が変わるので、本人に次に解決する行を選ばせる
                $cursor['rows'][$playerId] = $rows;
                $starts[] = [
                    'player_id' => $playerId,
                    'kind' => 'next',
                    'card' => $this->cards->get($rows[0]['card_id']),
                    'index' => 0,
                    'rows' => array_map(fn(array $row): array => ['card' => $this->cards->get($row['card_id']), 'kind' => $row['kind']], $rows),
                ];
                continue;
            }
            $row = $rows[$pickAt];
            array_splice($rows, $pickAt, 1);
            $cursor['rows'][$playerId] = $rows;
            $starts[] = [
                'player_id' => $playerId,
                'kind' => $row['kind'],
                'card' => $this->cards->get($row['card_id']),
                'index' => $row['index'],
            ];
        }
        $this->globals->setReturnCursor($cursor);
        return $starts;
    }

    /**
     * 残りの行のうち、まだ解決できるもの（R9）。帰還時の効果は、効果のカードが準備場の横向きでないカード（付加カードを含む）として残っていること。
     * 帰還整備は、宿主が準備場に横向きでなく残っていること。
     *
     * @param list<array{card_id: int, kind: string, index: int}> $rows
     * @return list<array{card_id: int, kind: string, index: int}>
     */
    private function liveRows(int $playerId, array $rows): array
    {
        $effects = [];
        foreach ($this->sources->forPlayer($playerId, Trigger::Return) as $source) {
            if ($source->kind === EffectSource::PREP) {
                $effects[$source->card->id . ':' . $source->index] = true;
            }
        }
        $hosts = [];
        foreach ($this->sources->activePrepCards($playerId) as $entry) {
            if ($entry['card']->id === $entry['host']->id) {
                $hosts[$entry['host']->id] = true;
            }
        }
        return array_values(array_filter(
            $rows,
            static fn(array $row): bool => $row['kind'] === self::KIND_DOCK
                ? isset($hosts[$row['card_id']])
                : isset($effects[$row['card_id'] . ':' . $row['index']]),
        ));
    }

    /**
     * 残りの行が、全部帰還整備か。
     *
     * @param list<array{card_id: int, kind: string, index: int}> $rows
     */
    private function allDock(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['kind'] !== self::KIND_DOCK) {
                return false;
            }
        }
        return true;
    }

    /**
     * 残りの行に、カードを動かす行（帰還整備・整備する効果）があるか。ある（かつ 2 つ以上残る）とき、順で結果が変わる。
     * A149 の帰還時（整備場の 3 枚を選ぶ）は、帰還整備で整備場に置かれたカードを選べるかが順で変わるので、動かす行と一緒に残るときに順を聞く。
     *
     * @param list<array{card_id: int, kind: string, index: int}> $rows
     */
    private function hasMover(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['kind'] === self::KIND_DOCK) {
                return true;
            }
            $card = $this->cards->get($row['card_id']);
            $effect = CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor(Trigger::Return)[$row['index']] ?? null;
            if ($effect !== null && $effect->kind === EffectKind::CardDispose) {
                return true;
            }
        }
        return false;
    }

    // ---- 終わり ----

    /**
     * 順 1 が終わった時点で準備場に残っている、優先度 1 の帰還時の効果（A111・A148）を記録する（解決は後半。I-45b）。カーソルを閉じる。
     *
     * @param list<int> $seatOrder
     */
    private function finish(array $seatOrder): void
    {
        $late = [];
        foreach ($seatOrder as $playerId) {
            foreach ($this->sources->forPlayer($playerId, Trigger::Return) as $source) {
                if ($source->kind === EffectSource::PREP && $source->effect->priority === 1) {
                    $late[] = [
                        'player_id' => $playerId,
                        'card_id' => $source->card->id,
                        'card_no' => $source->card->cardNo,
                        'index' => $source->index,
                    ];
                }
            }
        }
        $records = $this->globals->returnRecords();
        $records['late'] = $late;
        $this->globals->setReturnRecords($records);
        $this->globals->setReturnCursor(['started' => false, 'rows' => [], 'next' => []]);
        $this->runner->setResumeState(null);
    }
}
