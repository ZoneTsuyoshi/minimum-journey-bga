<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

use Bga\GameFramework\Db\Globals;
use Bga\Games\MinimumJourney\Setup\GameSetup;

/**
 * ゲーム全体の値（$this->bga->globals。仕様書 007 §4.2）のアクセサ。
 * キー名と初期値は 007 §4.2 の表に合わせる。値が未設定のときは初期値を返す。
 *
 * @phpstan-type Restriction array{player: int, mode: string, priority: int, seq: int}
 * @phpstan-type NextChoiceRecords array{forceDraw: bool, restrictions: list<Restriction>, late: int|null}
 * @phpstan-type ExploreState array{player_id: int, sum_cost: int, explored: int, used_on_explore: list<int>,
 *     additional_done: bool, cost_mod: int}
 * @phpstan-type LockedCard array{player_id: int, card_id: int}
 * @phpstan-type EffectEntry array{kind: string, player_id: int, card_id: int, card_no: int, origin: string, step: int,
 *     ctx: array<string, mixed>}
 * @phpstan-type EffectRequest array<string, mixed>
 */
final class GlobalValues
{
    public const PHASE_PREP = 'prep';
    public const PHASE_EXPLORE = 'explore';
    public const PHASE_RETURN = 'return';

    public const END_UNKNOWN = 'unknown';
    /** 終了理由: 最も遠い探査山札（5A はコスト 8）が尽きた。値の文字列は統計・通知の reason に出るので 'pile8' のまま（018 §10-3） */
    public const END_FARTHEST_PILE = 'pile8';
    /** 終了理由: コスト 10 を使うゲームで、コスト 10 の探査山札が尽きた（021 §6-8。コスト 8 が尽きても終わらない） */
    public const END_FARTHEST_PILE_10 = 'pile10';

    /** next_choice_records の restrictions[].mode（NEXT_CHOICE_RESTRICTION の params['mode'] と同じ値） */
    public const RESTRICT_DRAW_ONLY = 'DRAW_ONLY';
    public const RESTRICT_STOP_ONLY = 'STOP_ONLY';

    public function __construct(private readonly Globals $globals)
    {
    }

    /**
     * 007 §4.2 の初期値を書く（setupNewGame 用）。farthest_pile_initial などの開始時の基準値は別に set する。
     */
    public function initialize(): void
    {
        $this->setRoundNo(0);
        $this->setPhase(self::PHASE_PREP);
        $this->setPrepSelectors([]);
        $this->setPrepLatePlayer(null);
        $this->setPrepReasons([]);
        $this->setNextChoiceRecords(self::emptyNextChoiceRecords());
        $this->setResolveCursor(ResolveCursor::idle());
        $this->setDrawFilters([]);
        $this->setExploreOrder([]);
        $this->setExploreIndex(0);
        $this->setExploreState(null);
        $this->setLockedCard(null);
        $this->setGameEndTriggered(false);
        $this->setEndReason(null);
        $this->setUnknownAcquirer(null);
        $this->setAbyss(false);
    }

    /**
     * 次の準備選択への記録（018 §8-1）。forceDraw は 154、restrictions は 128・132 など（解決した順）、late は 150。
     *
     * @return NextChoiceRecords
     */
    public static function emptyNextChoiceRecords(): array
    {
        return ['forceDraw' => false, 'restrictions' => [], 'late' => null];
    }

    /**
     * このゲームの探査山札のコスト（小さい順。021 §7-1。グローバル値 `explore_costs`）。
     * 値がない古いテーブル（このキーを持たない進行中のゲーム）は、5A の既定 [2, 4, 6, 8] を返す。
     *
     * @return list<int>
     */
    public function exploreCosts(): array
    {
        $costs = $this->intList('explore_costs');
        return $costs === [] ? GameSetup::EXPLORE_COSTS : $costs;
    }

    /**
     * @param list<int> $costs 探査山札のコスト（小さい順）
     */
    public function setExploreCosts(array $costs): void
    {
        $this->globals->set('explore_costs', $costs);
    }

    /**
     * ABYSS（深淵の拡張）を入れたゲームか（021 §13-2。グローバル値 `abyss`）。
     * 値がない古いテーブル（このキーを持たない進行中のゲーム）は false。`GameSetup::run` が ABYSS のゲームでは true を書く（I-46b）。
     * 既存の通知に足す ABYSS 用の args（`dockCount` など）は、true のときだけ付ける（STANDARD の通知を変えない）。
     */
    public function isAbyss(): bool
    {
        return (bool) $this->globals->get('abyss', false);
    }

    public function setAbyss(bool $value): void
    {
        $this->globals->set('abyss', $value);
    }

    /**
     * コスト 10 の探査山札を使うゲームか（021 §13-2。グローバル値 `cost10`）。値がない古いテーブルは false。
     */
    public function isCost10(): bool
    {
        return (bool) $this->globals->get('cost10', false);
    }

    public function setCost10(bool $value): void
    {
        $this->globals->set('cost10', $value);
    }

    /**
     * ABYSS の探査カードの選び方（021 §7-2。グローバル値 `card_selection`。`GameVariant::SELECTION_*`。ゲームオプション 105）。
     * 値がない古いテーブルは「全部から」（1）。
     */
    public function cardSelection(): int
    {
        return (int) $this->globals->get('card_selection', 1);
    }

    public function setCardSelection(int $value): void
    {
        $this->globals->set('card_selection', $value);
    }

    /**
     * 最も遠い探査山札のコスト（終了条件の判定に使う。018 §2-3 S-5）。`max(exploreCosts())`。
     */
    public function farthestCost(): int
    {
        return max($this->exploreCosts());
    }

    /**
     * 最も遠い探査山札が尽きたときの終了理由（コスト 10 を使うゲームは `pile10`、使わないゲームは `pile8`。021 §6-8）。
     */
    public function farthestPileReason(): string
    {
        return $this->farthestCost() >= 10 ? self::END_FARTHEST_PILE_10 : self::END_FARTHEST_PILE;
    }

    public function roundNo(): int
    {
        return (int) $this->globals->get('round_no', 0);
    }

    public function setRoundNo(int $value): void
    {
        $this->globals->set('round_no', $value);
    }

    public function incRoundNo(): int
    {
        return $this->globals->inc('round_no', 1);
    }

    public function phase(): string
    {
        return (string) $this->globals->get('phase', self::PHASE_PREP);
    }

    public function setPhase(string $phase): void
    {
        if (!in_array($phase, [self::PHASE_PREP, self::PHASE_EXPLORE, self::PHASE_RETURN], true)) {
            throw new \InvalidArgumentException("invalid phase: $phase");
        }
        $this->globals->set('phase', $phase);
    }

    /**
     * @return list<int>
     */
    public function prepSelectors(): array
    {
        return $this->intList('prep_selectors');
    }

    /**
     * @param list<int> $value
     */
    public function setPrepSelectors(array $value): void
    {
        $this->globals->set('prep_selectors', $value);
    }

    /**
     * AI の直前のダイス（再読み込みで復元する。getAllDatas の ai.lastRoll。020 §6-7）。振っていなければ null。
     * 次に振るまで残す（ラウンドの初期化では消さない）。
     *
     * @return array{die: int, prep_count: int, choice: string}|null
     */
    public function aiLastRoll(): ?array
    {
        $v = $this->globals->get('ai_last_roll');
        if (!is_array($v)) {
            return null;
        }
        return [
            'die' => (int) ($v['die'] ?? 0),
            'prep_count' => (int) ($v['prep_count'] ?? 0),
            'choice' => (string) ($v['choice'] ?? ''),
        ];
    }

    /**
     * @param array{die: int, prep_count: int, choice: string}|null $value
     */
    public function setAiLastRoll(?array $value): void
    {
        $this->globals->set('ai_last_roll', $value);
    }

    /**
     * 後選びのプレイヤー（準備選択で他の人の後に選ぶ人。150・A150。021 §6-1・§13-2。グローバル値 `prep_late_players`）。席順。
     * 5A の古い値（`prep_late_player`。1 人）しかないテーブルは、その人を配列にして読む。
     *
     * @return list<int>
     */
    public function prepLatePlayers(): array
    {
        if ($this->globals->get('prep_late_players') === null) {
            $legacy = $this->nullableInt('prep_late_player');
            return $legacy === null ? [] : [$legacy];
        }
        return $this->intList('prep_late_players');
    }

    /**
     * @param list<int> $playerIds
     */
    public function setPrepLatePlayers(array $playerIds): void
    {
        $this->globals->set('prep_late_players', $playerIds);
        $this->globals->set('prep_late_player', null); // 古い形の値は、書き直した後は使わない
    }

    /**
     * 後選びの先頭の 1 人（5A の形。後選びが 1 人のときの読み口）。いなければ null。
     */
    public function prepLatePlayer(): ?int
    {
        return $this->prepLatePlayers()[0] ?? null;
    }

    public function setPrepLatePlayer(?int $playerId): void
    {
        $this->setPrepLatePlayers($playerId === null ? [] : [$playerId]);
    }

    /**
     * ストップ→ドローの待ち（A136・A120。021 §6-1・§13-2。グローバル値 `switch_wait`）。
     *   - stoppers: この準備選択でストップした人（席順。ストップしか選べない縛り・山札 0 枚の人・AI を除く）。裏向きに引いたカードは、使うときに別置き場から探す
     *     （解決の途中のシャッフルでカードの ID が付け替わるので、ID は持たない）
     *   - kind: 決める人たちを待っている種類（'prep' = 状態 25・A136、'draw' = 状態 26・A120）。待っていなければ null
     *   - players: 決める人（席順）
     *   - decisions: 決めた人 → 変える（true）／変えない（false）。全員が決めるまで本人以外に送らない
     * 変えた人は stoppers から外す。ドロー時の解決（状態 30）が終わったら消す。
     *
     * @return array{stoppers: list<int>, kind: string|null, players: list<int>, decisions: array<int, bool>}
     */
    public function switchWait(): array
    {
        $v = $this->globals->get('switch_wait');
        $v = is_array($v) ? $v : [];
        $decisions = [];
        foreach ((array) ($v['decisions'] ?? []) as $playerId => $decision) {
            $decisions[(int) $playerId] = (bool) $decision;
        }
        $kind = $v['kind'] ?? null;
        return [
            'stoppers' => array_map('intval', array_values((array) ($v['stoppers'] ?? []))),
            'kind' => is_string($kind) ? $kind : null,
            'players' => array_map('intval', array_values((array) ($v['players'] ?? []))),
            'decisions' => $decisions,
        ];
    }

    /**
     * @param array{stoppers: list<int>, kind: string|null, players: list<int>, decisions: array<int, bool>}|null $value
     */
    public function setSwitchWait(?array $value): void
    {
        $this->globals->set('switch_wait', $value);
    }

    /**
     * A117 で「ドロー時を 2 回にする」と決めた人（グローバル値 `draw_repeat`。状態 27 の回答が書き、DrawResolver が読んで消す。021 §6-2c）。
     *
     * @return list<int>
     */
    public function drawRepeats(): array
    {
        return $this->intList('draw_repeat');
    }

    /**
     * @param list<int> $playerIds
     */
    public function setDrawRepeats(array $playerIds): void
    {
        $this->globals->set('draw_repeat', $playerIds);
    }

    /**
     * 本人が選んだ、同じ優先度（2）の自分の効果を解決する順（R3。グローバル値 `draw_order`）。プレイヤー ID → 解決待ちの行 ID（先に解決する順）。
     * ドロー時の解決（状態 30）が終わったら消す。選んでいない人（AI を含む）は行の並びのまま。
     *
     * @return array<int, list<int>>
     */
    public function drawOrder(): array
    {
        $v = $this->globals->get('draw_order', []);
        $result = [];
        foreach (is_array($v) ? $v : [] as $playerId => $rowIds) {
            $result[(int) $playerId] = array_map('intval', array_values((array) $rowIds));
        }
        return $result;
    }

    /**
     * @param array<int, list<int>> $value
     */
    public function setDrawOrder(array $value): void
    {
        $this->globals->set('draw_order', $value);
    }

    /**
     * この回に選択が確定したプレイヤーの理由（memoryAlbum／safetyDevice／bigBang／emptyDeck）。
     * 007 §4.2 に無い内部値。N2 `choiceRevealed` の reason と、21 の args `forced` を作るために 20 が書く。
     *
     * @return array<int, string> プレイヤー ID => 理由
     */
    public function prepReasons(): array
    {
        $v = $this->globals->get('prep_reasons', []);
        $result = [];
        foreach (is_array($v) ? $v : [] as $playerId => $reason) {
            $result[(int) $playerId] = (string) $reason;
        }
        return $result;
    }

    /**
     * @param array<int, string> $value
     */
    public function setPrepReasons(array $value): void
    {
        $this->globals->set('prep_reasons', $value);
    }

    /**
     * @return NextChoiceRecords
     */
    public function nextChoiceRecords(): array
    {
        $v = $this->globals->get('next_choice_records');
        if (!is_array($v)) {
            return self::emptyNextChoiceRecords();
        }
        $restrictions = [];
        foreach ((array) ($v['restrictions'] ?? []) as $row) {
            if (is_array($row)) {
                $restrictions[] = [
                    'player' => (int) ($row['player'] ?? 0),
                    'mode' => (string) ($row['mode'] ?? ''),
                    'priority' => (int) ($row['priority'] ?? 0),
                    'seq' => (int) ($row['seq'] ?? 0),
                ];
            }
        }
        return [
            'forceDraw' => (bool) ($v['forceDraw'] ?? false),
            'restrictions' => $restrictions,
            'late' => isset($v['late']) ? (int) $v['late'] : null,
        ];
    }

    /**
     * @param NextChoiceRecords $value
     */
    public function setNextChoiceRecords(array $value): void
    {
        $this->globals->set('next_choice_records', $value);
    }

    public function resolveCursor(): ResolveCursor
    {
        return ResolveCursor::fromValue($this->globals->get('resolve_cursor'));
    }

    public function setResolveCursor(ResolveCursor $cursor): void
    {
        $this->globals->set('resolve_cursor', $cursor->toArray());
    }

    /**
     * 有効な止める効果（140・153）の行 ID。あとから足された行にも照らす（018 §5-2 R5）。
     *
     * @return list<int>
     */
    public function drawFilters(): array
    {
        return $this->intList('draw_filters');
    }

    /**
     * @param list<int> $value
     */
    public function setDrawFilters(array $value): void
    {
        $this->globals->set('draw_filters', $value);
    }

    /**
     * @return list<int>
     */
    public function exploreOrder(): array
    {
        return $this->intList('explore_order');
    }

    /**
     * @param list<int> $value
     */
    public function setExploreOrder(array $value): void
    {
        $this->globals->set('explore_order', $value);
    }

    public function exploreIndex(): int
    {
        return (int) $this->globals->get('explore_index', 0);
    }

    public function setExploreIndex(int $value): void
    {
        $this->globals->set('explore_index', $value);
    }

    /**
     * @return ExploreState|null
     */
    public function exploreState(): ?array
    {
        $v = $this->globals->get('explore_state');
        if (!is_array($v)) {
            return null;
        }
        return [
            'player_id' => (int) ($v['player_id'] ?? 0),
            'sum_cost' => (int) ($v['sum_cost'] ?? 0),
            'explored' => (int) ($v['explored'] ?? 0),
            'used_on_explore' => array_map('intval', array_values((array) ($v['used_on_explore'] ?? []))),
            'additional_done' => (bool) ($v['additional_done'] ?? false),
            'cost_mod' => (int) ($v['cost_mod'] ?? 0),
        ];
    }

    /**
     * @param ExploreState|null $value
     */
    public function setExploreState(?array $value): void
    {
        $this->globals->set('explore_state', $value);
    }

    /**
     * 探査開始時・探査中を止められた人 → 止めた人（021 §6-4。A135・A152。グローバル値 `explore_suppressed`）。
     * 探査フェイズの初め（状態 40）に確定し、このラウンドの探査フェイズの間、止められた人の探査中の効果は読まない。
     * 値がない古いテーブルは空（誰も止められていない）。
     *
     * @return array<int, int> 止められたプレイヤー ID => 止めたプレイヤー ID
     */
    public function exploreSuppressed(): array
    {
        $v = $this->globals->get('explore_suppressed', []);
        $result = [];
        foreach (is_array($v) ? $v : [] as $playerId => $by) {
            $result[(int) $playerId] = (int) $by;
        }
        return $result;
    }

    /**
     * @param array<int, int> $value 止められたプレイヤー ID => 止めたプレイヤー ID
     */
    public function setExploreSuppressed(array $value): void
    {
        $this->globals->set('explore_suppressed', $value);
    }

    /**
     * @return LockedCard|null
     */
    public function lockedCard(): ?array
    {
        $v = $this->globals->get('locked_card');
        if (!is_array($v)) {
            return null;
        }
        return ['player_id' => (int) ($v['player_id'] ?? 0), 'card_id' => (int) ($v['card_id'] ?? 0)];
    }

    /**
     * @param LockedCard|null $value
     */
    public function setLockedCard(?array $value): void
    {
        $this->globals->set('locked_card', $value);
    }

    public function gameEndTriggered(): bool
    {
        return (bool) $this->globals->get('game_end_triggered', false);
    }

    public function setGameEndTriggered(bool $value): void
    {
        $this->globals->set('game_end_triggered', $value);
    }

    public function endReason(): ?string
    {
        $v = $this->globals->get('end_reason');
        return $v === null ? null : (string) $v;
    }

    public function setEndReason(?string $reason): void
    {
        if ($reason !== null && !in_array($reason, [self::END_UNKNOWN, self::END_FARTHEST_PILE, self::END_FARTHEST_PILE_10], true)) {
            throw new \InvalidArgumentException("invalid end_reason: $reason");
        }
        $this->globals->set('end_reason', $reason);
    }

    public function unknownAcquirer(): ?int
    {
        return $this->nullableInt('unknown_acquirer');
    }

    public function setUnknownAcquirer(?int $playerId): void
    {
        $this->globals->set('unknown_acquirer', $playerId);
    }

    /** 開始時の最も遠い探査山札（5A はコスト 8）の枚数 */
    public function farthestPileInitial(): int
    {
        return (int) $this->globals->get('farthest_pile_initial', 0);
    }

    public function setFarthestPileInitial(int $value): void
    {
        $this->globals->set('farthest_pile_initial', $value);
    }

    public function pilesInitialTotal(): int
    {
        return (int) $this->globals->get('piles_initial_total', 0);
    }

    public function setPilesInitialTotal(int $value): void
    {
        $this->globals->set('piles_initial_total', $value);
    }

    /**
     * 効果の解決待ちの列（021 §6-6。グローバル値 `effect_queue`）。先頭から解決する。要素は出来事（gain・banish・dock）か、直接動かす効果（effect）。
     * 値がなく 5A の `acquire_queue`（獲得時の解決待ち）だけを持つ古いテーブルは、その要素を獲得の出来事として読み替える（E-20）。
     * `effect_queue` が書かれた後は、そちらだけを読む。
     *
     * @return list<EffectEntry>
     */
    public function effectQueue(): array
    {
        $v = $this->globals->get('effect_queue');
        if ($v === null) {
            $v = $this->globals->get('acquire_queue', []);
        }
        $result = [];
        foreach (is_array($v) ? $v : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $result[] = [
                'kind' => (string) ($row['kind'] ?? 'gain'),
                'player_id' => (int) ($row['player_id'] ?? 0),
                'card_id' => (int) ($row['card_id'] ?? 0),
                'card_no' => (int) ($row['card_no'] ?? 0),
                'origin' => (string) ($row['origin'] ?? ''),
                'step' => (int) ($row['step'] ?? 0),
                'ctx' => is_array($row['ctx'] ?? null) ? $row['ctx'] : [],
            ];
        }
        return $result;
    }

    /**
     * @param list<EffectEntry> $value
     */
    public function setEffectQueue(array $value): void
    {
        $this->globals->set('effect_queue', $value);
        $legacy = $this->globals->get('acquire_queue');
        if (is_array($legacy) && $legacy !== []) {
            $this->globals->set('acquire_queue', []); // 古い形の値は、読み替えて書き直した後は使わない
        }
    }

    /**
     * 選択待ちの要求（021 §6-6。グローバル値 `effect_request`）。選ぶ人のプレイヤー ID → 要求（人ごと。同時に複数の人が持てる）。
     * 要求の形は `Flow/EffectRequests`。
     *
     * @return array<int, EffectRequest>
     */
    public function effectRequests(): array
    {
        $v = $this->globals->get('effect_request', []);
        $result = [];
        foreach (is_array($v) ? $v : [] as $playerId => $request) {
            if (is_array($request)) {
                $result[(int) $playerId] = $request;
            }
        }
        return $result;
    }

    /**
     * @param array<int, EffectRequest> $value
     */
    public function setEffectRequests(array $value): void
    {
        $this->globals->set('effect_request', $value);
    }

    /**
     * 選択の状態（27）が終わったときに戻る状態の ID（021 §6-6。グローバル値 `effect_resume`）。なければ null。
     */
    public function effectResume(): ?int
    {
        return $this->nullableInt('effect_resume');
    }

    public function setEffectResume(?int $stateId): void
    {
        $this->globals->set('effect_resume', $stateId);
    }

    /**
     * 獲得時効果の解決待ち（008 §5.3）。5A の古い形の値（`effect_queue` に読み替える前のもの）。新しいコードは `effectQueue()` を使う。
     *
     * @return list<array{card_id: int, player_id: int}>
     */
    public function acquireQueue(): array
    {
        $v = $this->globals->get('acquire_queue', []);
        $result = [];
        foreach (is_array($v) ? $v : [] as $row) {
            if (is_array($row)) {
                $result[] = ['card_id' => (int) ($row['card_id'] ?? 0), 'player_id' => (int) ($row['player_id'] ?? 0)];
            }
        }
        return $result;
    }

    /**
     * @param list<array{card_id: int, player_id: int}> $value
     */
    public function setAcquireQueue(array $value): void
    {
        $this->globals->set('acquire_queue', $value);
    }

    /**
     * 040 を探査フェイズで獲得した記録（帰還フェイズ②のシャッフル後に山札の上へ置く。008 §5.3）。
     * 帰還フェイズで ID が付け替わるので、カード番号で持つ。
     *
     * @return list<array{player_id: int, card_no: int}>
     */
    public function topAfterShuffle(): array
    {
        $v = $this->globals->get('top_after_shuffle', []);
        $result = [];
        foreach (is_array($v) ? $v : [] as $row) {
            if (is_array($row)) {
                $result[] = ['player_id' => (int) ($row['player_id'] ?? 0), 'card_no' => (int) ($row['card_no'] ?? 0)];
            }
        }
        return $result;
    }

    /**
     * @param list<array{player_id: int, card_no: int}> $value
     */
    public function setTopAfterShuffle(array $value): void
    {
        $this->globals->set('top_after_shuffle', $value);
    }

    /**
     * 帰還フェイズの状態 54（ReturnStart。ABYSS。021 §6-7・§6-7b）の進み具合（グローバル値 `return_cursor`）。
     * 優先度 2 の帰還時・帰還整備の「まだ解決していない行」を、人（AI の席を含む）ごとに持つ。行は解決する順（先頭から）。
     * `next` は、人が選んだ「次に解決する行のカード ID」（選んだ後、始めるまで）。`started` が false なら、まだ行を作っていない。
     * 行: kind が `effect`（帰還時の効果。card_id のカードの Trigger::Return の index 番目）か `dock`（帰還整備。card_id は準備場のカード）。
     *
     * @return array{started: bool, rows: array<int, list<array{card_id: int, kind: string, index: int}>>, next: array<int, int>}
     */
    public function returnCursor(): array
    {
        $v = $this->globals->get('return_cursor', []);
        $v = is_array($v) ? $v : [];
        $rows = [];
        foreach (is_array($v['rows'] ?? null) ? $v['rows'] : [] as $playerId => $list) {
            foreach (is_array($list) ? $list : [] as $row) {
                if (is_array($row)) {
                    $rows[(int) $playerId][] = [
                        'card_id' => (int) ($row['card_id'] ?? 0),
                        'kind' => (string) ($row['kind'] ?? 'effect'),
                        'index' => (int) ($row['index'] ?? 0),
                    ];
                }
            }
            $rows[(int) $playerId] ??= [];
        }
        $next = [];
        foreach (is_array($v['next'] ?? null) ? $v['next'] : [] as $playerId => $cardId) {
            $next[(int) $playerId] = (int) $cardId;
        }
        return ['started' => (bool) ($v['started'] ?? false), 'rows' => $rows, 'next' => $next];
    }

    /**
     * @param array{started: bool, rows: array<int, list<array{card_id: int, kind: string, index: int}>>, next: array<int, int>} $value
     */
    public function setReturnCursor(array $value): void
    {
        $this->globals->set('return_cursor', $value);
    }

    /**
     * 帰還フェイズの記録（グローバル値 `return_records`。021 §6-7・§6-7b）。
     * `late`: 順 1（優先度 2 までの帰還時・帰還整備）が終わった時点で準備場に残っていた、優先度 1 の帰還時（A111・A148）の効果。
     * 後半（状態 55・52）が解決する。`keep`: A149 の「整備場の 3 枚まで、整備状態を変えない」で選んだカード（人 → カード ID。山札の作り直しで混ぜず、向きも変えない）。
     *
     * @return array{late: list<array{player_id: int, card_id: int, card_no: int, index: int}>, keep: array<int, list<int>>}
     */
    public function returnRecords(): array
    {
        $v = $this->globals->get('return_records', []);
        $v = is_array($v) ? $v : [];
        $late = [];
        foreach (is_array($v['late'] ?? null) ? $v['late'] : [] as $row) {
            if (is_array($row)) {
                $late[] = [
                    'player_id' => (int) ($row['player_id'] ?? 0),
                    'card_id' => (int) ($row['card_id'] ?? 0),
                    'card_no' => (int) ($row['card_no'] ?? 0),
                    'index' => (int) ($row['index'] ?? 0),
                ];
            }
        }
        $keep = [];
        foreach (is_array($v['keep'] ?? null) ? $v['keep'] : [] as $playerId => $ids) {
            $keep[(int) $playerId] = array_map('intval', array_values(is_array($ids) ? $ids : []));
        }
        return ['late' => $late, 'keep' => $keep];
    }

    /**
     * @param array{late: list<array{player_id: int, card_id: int, card_no: int, index: int}>, keep: array<int, list<int>>} $value
     */
    public function setReturnRecords(array $value): void
    {
        $this->globals->set('return_records', $value);
    }

    /**
     * 帰還フェイズの順 2〜4 の進み具合（グローバル値 `return_progress`。ABYSS のゲームだけ。021 §6-7c。I-45b）。
     * `amulet`: お守りの移動（状態 50）の段（''＝まだ移していない・`gain`＝移した。獲得時の出来事を解決中・`ward`＝厄除けの除外の判断・`done`＝終わった）。
     * `back`: 厄除け（状態 51）が終わったときに戻る状態（50 か 55）。
     * `resolved`: お守りのカード ID → このフェイズに獲得時を解決した面（カード番号）。A111 で裏返した面の獲得時を、まだ出していなければ出すために持つ。
     * `ward`: A111 で厄除けに裏返したとき、その獲得時（準備場の 1 枚を任意除外）を求める人（なければ null）。
     * `shuffled`: 山札の作り直し（状態 52）を済ませて、山札の上に置く順の選択を待っているか。
     *
     * @return array{amulet: string, back: int, resolved: array<int, list<int>>, ward: int|null, shuffled: bool}
     */
    public function returnProgress(): array
    {
        $v = $this->globals->get('return_progress', []);
        $v = is_array($v) ? $v : [];
        $resolved = [];
        foreach (is_array($v['resolved'] ?? null) ? $v['resolved'] : [] as $cardId => $faces) {
            $resolved[(int) $cardId] = array_map('intval', array_values(is_array($faces) ? $faces : []));
        }
        return [
            'amulet' => (string) ($v['amulet'] ?? ''),
            'back' => (int) ($v['back'] ?? 0),
            'resolved' => $resolved,
            'ward' => isset($v['ward']) ? (int) $v['ward'] : null,
            'shuffled' => (bool) ($v['shuffled'] ?? false),
        ];
    }

    /**
     * @param array{amulet: string, back: int, resolved: array<int, list<int>>, ward: int|null, shuffled: bool} $value
     */
    public function setReturnProgress(array $value): void
    {
        $this->globals->set('return_progress', $value);
    }

    public function resetReturnProgress(): void
    {
        $this->setReturnProgress(['amulet' => '', 'back' => 0, 'resolved' => [], 'ward' => null, 'shuffled' => false]);
    }

    /**
     * このラウンドに、「1 ラウンドに 1 回」の効果（A145。021 §6-5c）を使ったカードの ID（グローバル値 `gain_once_used`）。
     * ラウンドの初め（状態 10 RoundStart）に空にする。値がない古いテーブルは空。
     *
     * @return list<int>
     */
    public function gainOnceUsed(): array
    {
        return $this->intList('gain_once_used');
    }

    /**
     * @param list<int> $value
     */
    public function setGainOnceUsed(array $value): void
    {
        $this->globals->set('gain_once_used', $value);
    }

    /**
     * 状態 44（列の解決）が終わったときに戻る状態の ID（グローバル値 `acquire_return`。021 §6-6b）。なければ null（探査フェイズなら追加探査の判定を経て 48 へ。準備フェイズなら 30 へ）。
     * 状態 44 の外で起きた出来事（探査中の 115 の除外が積んだ除外時など）を解決するために 44 へ出た呼び出し元が書き、44 が読んで消す。
     */
    public function acquireReturn(): ?int
    {
        return $this->nullableInt('acquire_return');
    }

    public function setAcquireReturn(?int $stateId): void
    {
        $this->globals->set('acquire_return', $stateId);
    }

    /**
     * @return list<int>
     */
    private function intList(string $name): array
    {
        $v = $this->globals->get($name, []);
        return is_array($v) ? array_map('intval', array_values($v)) : [];
    }

    private function nullableInt(string $name): ?int
    {
        $v = $this->globals->get($name);
        return $v === null ? null : (int) $v;
    }
}
