<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Flow\UnknownBand;
use Bga\Games\MinimumJourney\Game;
use MinimumJourneyTests\Support\PdoDatabase;

/**
 * 1 ゲームの通しのプレイを見張る検査役。状態に入る直前（StateMachine::beforeEnter）ごとに呼ばれ、
 * 前の状態の結果（AI のダイス・AI の探査）と、いつでも成り立つ不変条件（カードの総数・置き場所）を確かめる。
 * 規則の期待値は、ゲームのコードを呼び直さず、ここで独立に書いている（入力にする盤面だけは ExplorePhase::targets の結果を読む）。
 */
final class PlaythroughChecker
{
    /** AI が選択を求められる強制の効果のカード（改訂版の番号 => 種類の番号 typeId）。020 §4-3 */
    public const FORCED_CARDS = [105 => 5, 107 => 4, 108 => 7, 110 => 10, 136 => 34, 152 => 52, 155 => 55];

    /** 強制の効果のうち、ドロー時（解決待ちの行を持つ）カードの typeId。107・136・155 は獲得時（獲得の通知で数える） */
    private const DRAW_TIME_TYPE_IDS = [5, 7, 10, 52];

    /** 145 暴走転送ポッド */
    private const POD_TYPE_ID = 43;

    /** @var array<string, int> 集計（ゲームをまたいで足し合わせる） */
    public array $counters = [];

    private int $cardTotal = 0;
    /** 準備が置いたお守りの枚数（3〜4 人・2 人は 1 枚、5〜6 人は（強）と（弱）の 2 枚。021 §8-2）。ゲーム中は変わらない */
    private int $amuletTotal = 0;
    private ?string $previous = null;
    private int $logIndex = 0;

    /** @var array{choice: string|null, finished: bool, deck: int, prep: int}|null */
    private ?array $diceSnapshot = null;

    /** @var array<string, mixed>|null */
    private ?array $exploreSnapshot = null;

    /** @var array<int, int> 解決済みの AI の解決待ちの行（entry_id => 実際に解決された効果の typeId） */
    private array $aiRows = [];

    private int $dataChecks = 0;
    private int $entered = 0;

    /**
     * @param list<int> $humans
     */
    public function __construct(
        private readonly Game $game,
        private readonly StateMachine $machine,
        private readonly PdoDatabase $db,
        private readonly array $humans,
        private readonly bool $withAi,
    ) {
    }

    public function start(): void
    {
        $this->cardTotal = (int) $this->db->value('SELECT COUNT(*) FROM `card`');
        if ($this->cardTotal === 0) {
            throw new \LogicException('no cards after setup');
        }
        $this->amuletTotal = (int) $this->db->value("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'amulet'");
        if ($this->amuletTotal !== (count($this->humans) >= 5 ? 2 : 1)) {
            throw new \LogicException("unexpected number of amulets after setup: {$this->amuletTotal}");
        }
        if ($this->withAi) {
            Environment::$beforeWrite = function (string $sql): void {
                if (str_starts_with($sql, 'DELETE FROM `resolve_entry`')) {
                    $this->collectAiRows();
                }
            };
        }
    }

    public function onEnter(GameState $state): void
    {
        $name = (new \ReflectionClass($state))->getShortName();
        $this->afterPrevious();
        // 置き場所の細かい検査は重いので、ラウンドの区切りと 6 回に 1 回だけ。カードの総数は毎回
        $this->entered++;
        $this->invariants($name === 'RoundStart' || $name === 'ReturnAmulet' || $this->entered % 6 === 0);
        if ($this->machine->activePlayerId === AiSeat::ID) {
            throw new \LogicException('the AI became the active player');
        }
        if ($name === 'PrepReveal' && $this->withAi) {
            $this->snapshotDice();
        }
        if ($name === 'ExploreAiTurn') {
            $this->snapshotExplore();
        }
        $this->previous = $name;
        $this->logIndex = count($this->game->bga->notify->log);
        // 画面に返す値も、ときどき本物の getAllDatas で組み立てる（人 1・人 2・観戦者）
        if (++$this->dataChecks % 50 === 0) {
            $this->checkAllDatas([$this->humans[intdiv($this->dataChecks, 50) % count($this->humans)], 0]);
        }
    }

    /**
     * ゲームが終わったあとの検査。
     */
    public function finish(): void
    {
        $this->afterPrevious();
        $this->previous = null;
        $this->invariants(true);
        $this->checkFinal();
        $this->checkAllDatas([...$this->humans, 0]);
        Environment::$beforeWrite = null;
    }

    // ---- 前の状態の結果 ----

    private function afterPrevious(): void
    {
        $slice = array_slice($this->game->bga->notify->log, $this->logIndex);
        if ($this->previous === 'PrepReveal' && $this->diceSnapshot !== null) {
            $this->checkDice($slice, $this->diceSnapshot);
            $this->diceSnapshot = null;
        }
        if ($this->previous === 'ExploreAiTurn' && $this->exploreSnapshot !== null) {
            $this->checkAiExplore($slice, $this->exploreSnapshot);
            $this->exploreSnapshot = null;
        }
        foreach ($slice as $n) {
            if (!$this->withAi && ($n['args']['player_id'] ?? null) === AiSeat::ID) {
                throw new \LogicException('3-4 players: a notification names the AI: ' . $n['name']);
            }
            if ($n['name'] === 'cardAcquired' && ($n['args']['player_id'] ?? null) === AiSeat::ID) {
                $no = $n['args']['card_no'];
                $this->count('ai_acquired_total');
                if (in_array($no, self::FORCED_CARDS, true)) {
                    $this->count('ai_acquired_' . array_search($no, self::FORCED_CARDS, true));
                }
                if ($n['args']['free'] === true) {
                    $this->count('ai_free_acquire');
                }
            }
            if ($n['name'] === 'cardsRemoved' && ($n['args']['player_id'] ?? null) === AiSeat::ID) {
                $this->count('ai_cards_removed');
                $this->count('ai_removed_by_' . ($n['args']['source_name'] ?? '?'));
            }
        }
    }

    private function snapshotDice(): void
    {
        $ai = AiSeat::ID;
        $row = $this->db->rows('SELECT `prep_choice`, `prep_finished` FROM `seat_values` WHERE `player_id` = ' . $ai)[0];
        $this->diceSnapshot = [
            'choice' => $row['prep_choice'] === null ? null : (string) $row['prep_choice'],
            'finished' => (int) $row['prep_finished'] === 1,
            'deck' => $this->cardCount('deck', $ai),
            'prep' => $this->cardCount('prep', $ai),
        ];
    }

    /**
     * 開示（24）のあとの AI のダイス。出目 > 準備枚数ならドロー。強制・準備終了・山札 0 枚では振らない（020 §3-2）。
     *
     * @param list<array{to: int|null, name: string, message: string, args: array<string, mixed>}> $slice
     * @param array{choice: string|null, finished: bool, deck: int, prep: int} $before
     */
    private function checkDice(array $slice, array $before): void
    {
        $rolls = array_values(array_filter($slice, static fn(array $n): bool => $n['name'] === 'aiDiceRolled'));
        $shouldRoll = $before['choice'] === null && !$before['finished'] && $before['deck'] > 0;
        if (count($rolls) !== ($shouldRoll ? 1 : 0)) {
            throw new \LogicException(sprintf(
                'AI dice: %d rolls, expected %d (choice=%s finished=%s deck=%d)',
                count($rolls),
                $shouldRoll ? 1 : 0,
                var_export($before['choice'], true),
                var_export($before['finished'], true),
                $before['deck'],
            ));
        }
        if (!$shouldRoll) {
            $this->count($before['finished'] ? 'ai_no_roll_finished' : ($before['deck'] === 0 ? 'ai_no_roll_empty_deck' : 'ai_no_roll_forced'));
            return;
        }
        $args = $rolls[0]['args'];
        $die = $args['die'];
        if (!is_int($die) || $die < 1 || $die > 6) {
            throw new \LogicException('AI die out of range');
        }
        if ($args['prep_count'] !== $before['prep']) {
            throw new \LogicException("AI dice: prep_count {$args['prep_count']} but the rig had {$before['prep']}");
        }
        $expected = $die > $before['prep'] ? 'draw' : 'stop';
        if ($args['choice'] !== $expected) {
            throw new \LogicException("AI dice: rolled $die with {$before['prep']} in the rig, chose {$args['choice']}, expected $expected");
        }
        $revealed = array_values(array_filter(
            $slice,
            static fn(array $n): bool => $n['name'] === 'choiceRevealed' && ($n['args']['player_id'] ?? null) === AiSeat::ID,
        ));
        if (count($revealed) !== 1 || $revealed[0]['args']['choice'] !== $expected) {
            throw new \LogicException('AI dice: the revealed choice does not match the die');
        }
        if ($expected === 'draw' && $this->cardCount('prep', AiSeat::ID) !== $before['prep'] + 1) {
            throw new \LogicException('AI dice: the AI drew but the rig did not grow by one');
        }
        $this->count('ai_rolls');
        $this->count($expected === 'draw' ? 'ai_roll_draw' : 'ai_roll_stop');
        if ($before['prep'] === 0) {
            $this->count('ai_roll_empty_rig');
        }
        if ($before['prep'] >= 6) {
            $this->count('ai_roll_six_or_more');
        }
    }

    private function snapshotExplore(): void
    {
        $targets = $this->game->explorePhase->targets(AiSeat::ID);
        $output = $this->db->value('SELECT `explore_output` FROM `seat_values` WHERE `player_id` = ' . AiSeat::ID);
        $this->exploreSnapshot = [
            'targets' => $targets,
            'output' => $output === null ? null : (int) $output,
            'acquired' => $this->cardCount('acquired', AiSeat::ID),
        ];
    }

    /**
     * AI の探査: Unknown → 獲得できる最も高い段の探査列のいちばん右（スロット最小）→ その段の探査山札の上 → パス（Q635）。
     *
     * @param list<array{to: int|null, name: string, message: string, args: array<string, mixed>}> $slice
     * @param array<string, mixed> $before
     */
    private function checkAiExplore(array $slice, array $before): void
    {
        /** @var array{rowTargets: list<array{cardId: int, slot: int, cost: int, effectiveCost: int}>, unknownTarget: array{cardId: int, effectiveCost: int}|null, deckTargets: list<array{cost: int, effectiveCost: int, count: int}>} $targets */
        $targets = $before['targets'];
        $output = (int) $before['output'];
        foreach ([...$targets['rowTargets'], ...$targets['deckTargets'], ...($targets['unknownTarget'] === null ? [] : [$targets['unknownTarget']])] as $t) {
            if ($t['effectiveCost'] > $output) {
                throw new \LogicException('AI explore: a target costs more than the AI explore output');
            }
        }
        $chosen = array_values(array_filter($slice, static fn(array $n): bool => $n['name'] === 'aiTargetChosen'));
        $acquired = array_values(array_filter(
            $slice,
            static fn(array $n): bool => $n['name'] === 'cardAcquired' && ($n['args']['player_id'] ?? null) === AiSeat::ID && $n['args']['free'] === false,
        ));
        if (count($chosen) !== 1) {
            throw new \LogicException('AI explore: expected exactly one aiTargetChosen, got ' . count($chosen));
        }
        $args = $chosen[0]['args'];

        // 独立に書いた期待値
        $tiers = array_merge(array_column($targets['rowTargets'], 'cost'), array_column($targets['deckTargets'], 'cost'));
        if ($targets['unknownTarget'] !== null) {
            // Unknown の探査コストは使う Unknown による（156 は 10、A153 は 12、A154 は 13。021 §7-3）
            $unknownNo = (int) $this->db->value('SELECT `card_no` FROM `card` WHERE `card_id` = ' . (int) $targets['unknownTarget']['cardId']);
            $expected = ['reason' => 'unknown', 'cardId' => $targets['unknownTarget']['cardId'], 'cost' => UnknownBand::cost($unknownNo)];
        } elseif ($tiers === []) {
            $expected = null;
        } else {
            $top = max($tiers);
            $rightmost = null;
            foreach ($targets['rowTargets'] as $t) {
                if ($t['cost'] === $top && ($rightmost === null || $t['slot'] < $rightmost['slot'])) {
                    $rightmost = $t;
                }
            }
            $expected = $rightmost !== null
                ? ['reason' => 'row', 'cardId' => $rightmost['cardId'], 'cost' => $top]
                : ['reason' => 'deckTop', 'cardId' => 0, 'cost' => $top];
        }

        if ($expected === null) {
            if ($args['reason'] !== 'none' || $acquired !== []) {
                throw new \LogicException('AI explore: nothing was affordable, but the AI did not pass');
            }
            if (count(array_filter($slice, static fn(array $n): bool => $n['name'] === 'explorePassed')) < 1) {
                throw new \LogicException('AI explore: no pass notification');
            }
            $this->count('ai_explore_none');
            return;
        }
        if ($args['reason'] !== $expected['reason'] || $args['cost'] !== $expected['cost'] || count($acquired) !== 1) {
            throw new \LogicException('AI explore: expected ' . json_encode($expected) . ' but got ' . json_encode($args));
        }
        $from = $acquired[0]['args']['from'];
        if ($from !== ($expected['reason'] === 'deckTop' ? 'deck' : $expected['reason'])) {
            throw new \LogicException("AI explore: acquired from $from, expected {$expected['reason']}");
        }
        if ($expected['reason'] !== 'deckTop' && $acquired[0]['args']['card']['id'] !== $expected['cardId']) {
            throw new \LogicException('AI explore: acquired a card other than the expected one');
        }
        if ($this->cardCount('acquired', AiSeat::ID) < $before['acquired'] + 1) {
            throw new \LogicException('AI explore: the acquired card is not in the AI acquired zone');
        }
        $this->count('ai_explore_' . $expected['reason']);
    }

    // ---- 不変条件 ----

    private function invariants(bool $full): void
    {
        $total = (int) $this->db->value('SELECT COUNT(*) FROM `card`');
        if ($total !== $this->cardTotal) {
            throw new \LogicException("the number of cards changed: {$this->cardTotal} -> $total");
        }
        if (!$full) {
            return;
        }
        $seats = $this->humans;
        if ($this->withAi) {
            $seats[] = AiSeat::ID;
        }
        $perPlayer = ['deck', 'prep', 'facedown', 'acquired', 'amulet', 'dock'];
        foreach ($this->db->rows('SELECT `card_location` AS l, `card_location_arg` AS a, COUNT(*) AS n FROM `card` GROUP BY `card_location`, `card_location_arg`') as $row) {
            $location = (string) $row['l'];
            $arg = (int) $row['a'];
            $ok = match (true) {
                in_array($location, $perPlayer, true) => in_array($arg, $seats, true),
                $location === 'row' || $location === 'explore_deck' => in_array($arg, $this->game->globalValues->exploreCosts(), true),
                $location === 'unknown' => $arg === 0,
                $location === 'void' => $arg === 0 || in_array($arg, $seats, true),
                $location === 'attached' => true,
                default => false,
            };
            if (!$ok) {
                throw new \LogicException("a card is in an invalid place: $location / $arg");
            }
        }
        // お守り: 枚数は変わらず、持ち主は席にいて重ならない（1 人 1 枚。021 §8-3）。2 枚のときは（強）と（弱）が 1 枚ずつ
        $amulets = $this->db->rows("SELECT `card_no`, `card_location_arg` AS a FROM `card` WHERE `card_location` = 'amulet'");
        $holders = array_map(static fn(array $r): int => (int) $r['a'], $amulets);
        if (count($amulets) !== $this->amuletTotal || count(array_unique($holders)) !== count($holders) || array_diff($holders, $seats) !== []) {
            throw new \LogicException('amulets: the count changed, a seat holds two, or the holder is not a seat');
        }
        if ($this->amuletTotal === 2) {
            $strong = array_filter($amulets, static fn(array $r): bool => in_array((int) $r['card_no'], [1055, 1056], true));
            if (count($strong) !== 1) {
                throw new \LogicException('amulets: there must be exactly one strong amulet');
            }
        }
        // 整備場（ABYSS）は、ABYSS を入れていないゲームでは空のまま。順（card_order）は持ち主ごとに重ならない
        if (!$this->game->globalValues->isAbyss() && (int) $this->db->value("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'dock'") !== 0) {
            throw new \LogicException('a card is in the dock of a game without ABYSS');
        }
        $dockDuplicates = (int) $this->db->value(
            "SELECT COUNT(*) FROM (SELECT 1 FROM `card` WHERE `card_location` = 'dock' "
            . 'GROUP BY `card_location_arg`, `card_order` HAVING COUNT(*) > 1) d',
        );
        if ($dockDuplicates !== 0) {
            throw new \LogicException('two cards share a dock order');
        }
        $orphans = (int) $this->db->value(
            "SELECT COUNT(*) FROM `card` a LEFT JOIN `card` h ON h.`card_id` = a.`card_location_arg` "
            . "WHERE a.`card_location` = 'attached' AND (h.`card_id` IS NULL OR h.`card_location` <> 'prep')",
        );
        if ($orphans !== 0) {
            throw new \LogicException('an attached card has no host in a rig');
        }
        $duplicates = (int) $this->db->value(
            "SELECT COUNT(*) FROM (SELECT 1 FROM `card` WHERE `card_location` = 'row' "
            . 'GROUP BY `card_location_arg`, `card_order` HAVING COUNT(*) > 1) d',
        );
        if ($duplicates !== 0) {
            throw new \LogicException('two cards share a row slot');
        }
        if ($this->withAi && (int) $this->db->value('SELECT COUNT(*) FROM `playerextra` WHERE `player_id` = ' . AiSeat::ID) !== 1) {
            throw new \LogicException('the AI row is missing');
        }
    }

    private function collectAiRows(): void
    {
        foreach (
            $this->db->rows(
                "SELECT `entry_id`, `entry_type_id`, `entry_borrowed_type_id` FROM `resolve_entry` "
                . "WHERE `entry_player` = -1 AND `entry_status` = 'done'",
            ) as $row
        ) {
            $typeId = $row['entry_borrowed_type_id'] ?? $row['entry_type_id'];
            $this->aiRows[(int) $row['entry_id']] = (int) $typeId;
        }
    }

    /**
     * @param list<int> $viewers 閲覧者（0 は観戦者）
     */
    private function checkAllDatas(array $viewers): void
    {
        foreach ($viewers as $viewer) {
            $data = $this->game->frameworkGetAllDatas($viewer);
            json_encode($data, JSON_THROW_ON_ERROR);
            $hasAi = isset($data['players'][AiSeat::ID]);
            if ($hasAi !== $this->withAi) {
                throw new \LogicException('getAllDatas: the AI seat is ' . ($hasAi ? 'present' : 'missing'));
            }
        }
    }

    private function checkFinal(): void
    {
        $scoreNotes = array_values(array_filter(
            $this->game->bga->notify->log,
            static fn(array $n): bool => $n['name'] === 'finalScore',
        ));
        $fames = [];
        foreach ($scoreNotes as $n) {
            $fames[$n['args']['player_id']] = $n['args']['fame'];
        }
        $seats = $this->humans;
        if ($this->withAi) {
            $seats[] = AiSeat::ID;
        }
        $keys = array_keys($fames);
        sort($keys);
        $want = $seats;
        sort($want);
        if ($keys !== $want) {
            throw new \LogicException('finalScore: not exactly one notification per seat');
        }

        $stats = $this->game->bga->tableStats->values;
        if (!$this->withAi) {
            foreach ($this->humans as $h) {
                $row = $this->db->rows('SELECT `player_score` FROM `player` WHERE `player_id` = ' . $h)[0];
                if ((int) $row['player_score'] !== $fames[$h]) {
                    throw new \LogicException('3-4 players: the stored score is not the fame');
                }
            }
            if (array_key_exists('ai_fame', $stats)) {
                throw new \LogicException('3-4 players: AI table stats were initialized');
            }
            return;
        }
        $aiFame = $fames[AiSeat::ID];
        $bothLost = true;
        foreach ($this->humans as $h) {
            $bothLost = $bothLost && $fames[$h] < $aiFame;
        }
        $outcome = array_values(array_filter($this->game->bga->notify->log, static fn(array $n): bool => $n['name'] === 'aiOutcome'));
        if (count($outcome) !== 1 || $outcome[0]['args']['both_lost'] !== $bothLost || $outcome[0]['args']['ai_fame'] !== $aiFame) {
            throw new \LogicException('aiOutcome does not match the final scores');
        }
        foreach ($this->humans as $h) {
            $row = $this->db->rows('SELECT `player_score`, `player_score_aux` FROM `player` WHERE `player_id` = ' . $h)[0];
            if ($bothLost && ((int) $row['player_score'] !== 0 || (int) $row['player_score_aux'] !== 0)) {
                throw new \LogicException('both lost: the stored score of a human is not 0/0');
            }
            if (!$bothLost && (int) $row['player_score'] !== $fames[$h]) {
                throw new \LogicException('the stored score of a human is not the fame');
            }
        }
        $ai = $this->db->rows('SELECT `player_score` FROM `playerextra` WHERE `player_id` = ' . AiSeat::ID)[0];
        if ((int) $ai['player_score'] !== $aiFame) {
            throw new \LogicException('the AI stored score is not its fame');
        }
        if ($stats['ai_fame'] !== $aiFame || $stats['humans_lost_to_ai'] !== $bothLost) {
            throw new \LogicException('AI table stats do not match');
        }
        $this->count('games_with_ai');
        if ($bothLost) {
            $this->count('both_lost');
        }
        if (max(array_map(static fn(int $h): int => $fames[$h], $this->humans)) === $aiFame) {
            $this->count('human_tied_with_ai');
        }
        foreach ($this->aiRows as $typeId) {
            if (in_array($typeId, self::DRAW_TIME_TYPE_IDS, true)) {
                $this->count('ai_resolved_' . array_search($typeId, self::FORCED_CARDS, true));
            }
            if ($typeId === self::POD_TYPE_ID) {
                $this->count('ai_resolved_145');
            }
        }
    }

    private function cardCount(string $location, int $arg): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM `card` WHERE `card_location` = '$location' AND `card_location_arg` = $arg");
    }

    private function count(string $key): void
    {
        $this->counters[$key] = ($this->counters[$key] ?? 0) + 1;
    }
}
