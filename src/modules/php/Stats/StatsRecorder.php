<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Stats;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\UnknownBand;

/**
 * 統計の更新規則（007 §12）。BGA に依存しない。通知の内容から更新を導き、StatStore に書く。
 * 統計は通知を送る側の処理から導くので、各フェイズのクラスは統計を意識しない。
 */
final class StatsRecorder
{
    public const END_REASON_UNKNOWN = 1;
    public const END_REASON_FARTHEST_PILE = 2;
    /** コスト 10 の探査山札が尽きた（021 §13-4） */
    public const END_REASON_PILE10 = 3;

    private const TABLE_INT = [
        'rounds_played', 'prep_steps', 'solo_draw_rounds', 'all_stop_rounds', 'end_reason',
    ];

    private const PLAYER_INT = [
        'cards_acquired', 'draw_count', 'stop_count', 'forced_choice_count', 'solo_draw_count', 'cards_removed',
        'max_output', 'pass_count', 'first_turn_count', 'charm_rounds', 'deck_size_final',
        'deck_earth', 'deck_solar_system', 'deck_milky_way', 'deck_virgo', 'deck_laniakea',
    ];

    public function __construct(private readonly StatStore $store)
    {
    }

    /** 2 人用ルールの AI のテーブル統計（人が 2 人のときだけ。020 §6-7）。bool は false、int は 0 で始める */
    private const AI_TABLE_INT = ['ai_fame', 'ai_cards_acquired', 'ai_charm_rounds'];
    private const AI_TABLE_BOOL = ['humans_lost_to_ai', 'ai_unknown_acquired'];

    /**
     * 全ての統計を初期化する（setupNewGame）。AI の統計は、人が 2 人のとき（AI の席があるとき）だけ初期化する。
     * `cards_docked` は ABYSS、`deck_abyss` はコスト 10 を使うとき、`strong_amulet_rounds` は（強）のお守りがあるゲーム（5〜6 人）だけ初期化する。
     */
    public function init(bool $withAi = false, bool $abyss = false, bool $cost10 = false, bool $strongAmulet = false): void
    {
        foreach (self::TABLE_INT as $name) {
            $this->store->tableInit($name, 0);
        }
        foreach (self::PLAYER_INT as $name) {
            $this->store->playerInit($name, 0);
        }
        $this->store->playerInit('average_output', 0.0);
        $this->store->playerInit('unknown_acquired', false);
        // 変種でだけ使う統計は、その変種のときだけ初期化する（021 §13-4）
        if ($abyss) {
            $this->store->playerInit('cards_docked', 0);
        }
        if ($cost10) {
            $this->store->playerInit('deck_abyss', 0);
        }
        if ($strongAmulet) {
            $this->store->playerInit('strong_amulet_rounds', 0);
        }
        if ($withAi) {
            foreach (self::AI_TABLE_INT as $name) {
                $this->store->tableInit($name, 0);
            }
            foreach (self::AI_TABLE_BOOL as $name) {
                $this->store->tableInit($name, false);
            }
        }
    }

    /**
     * 送る通知から統計を更新する。
     *
     * @param list<Notification> $notifications
     * @param int $roundNo 現在のラウンド番号（探査出力の平均の計算に使う）
     * @param bool $abyss ABYSS のゲームか（`cards_docked` を初期化したゲームだけ記録する）
     * @param bool $cost10 コスト 10 を使うゲームか（`deck_abyss` を初期化したゲームだけ記録する）
     */
    public function recordNotifications(array $notifications, int $roundNo, bool $abyss = false, bool $cost10 = false): void
    {
        foreach ($notifications as $n) {
            $playerId = isset($n->args['player_id']) ? (int) $n->args['player_id'] : 0;
            // gameEndTriggered は AI の獲得が引き金でもテーブル統計（end_reason）を記録するので、AI でも通常の経路に通す
            if (AiSeat::isAi($playerId) && $n->name !== 'gameEndTriggered') {
                // AI のぶんはテーブル統計だけ（プレイヤー統計は人のぶんだけ。020 §6-7）
                $this->recordAiNotification($n);
                continue;
            }
            switch ($n->name) {
                case 'choiceRevealed':
                    $this->recordChoice($playerId, (string) ($n->args['choice'] ?? ''), $n->args['reason'] ?? null);
                    break;
                case 'cardSideways':
                    $this->store->playerInc('solo_draw_count', $playerId, 1);
                    break;
                case 'cardAcquired':
                    $this->store->playerInc('cards_acquired', $playerId, 1);
                    if (UnknownBand::is((int) ($n->args['card_no'] ?? 0))) {
                        $this->store->playerSet('unknown_acquired', $playerId, true);
                    }
                    break;
                case 'cardDocked':
                    // 整備したカードの数（帰還整備を含む）。整備場の中で最後尾へ動くだけ（from = dock）のものは整備ではない
                    if ($abyss && ($n->args['from'] ?? null) !== 'dock' && is_array($n->args['cards'] ?? null)) {
                        $this->store->playerInc('cards_docked', $playerId, count($n->args['cards']));
                    }
                    break;
                case 'cardsRemoved':
                    $this->store->playerInc('cards_removed', $playerId, ($n->args['attached_card'] ?? null) === null ? 1 : 2);
                    break;
                case 'exploreOutputDecided':
                    $this->recordOutput($playerId, (int) ($n->args['output'] ?? 0), $roundNo);
                    break;
                case 'exploreOrderDecided':
                    $order = $n->args['order'] ?? [];
                    // 手番の最初は人のぶんだけ数える（AI が最初のときは数えない。020 §6-7）
                    if (is_array($order) && $order !== [] && !AiSeat::isAi((int) reset($order))) {
                        $this->store->playerInc('first_turn_count', (int) reset($order), 1);
                    }
                    break;
                case 'explorePassed':
                    $this->store->playerInc('pass_count', $playerId, 1);
                    break;
                case 'gameEndTriggered':
                    $this->store->tableSet('end_reason', match ($n->args['reason'] ?? null) {
                        GlobalValues::END_UNKNOWN => self::END_REASON_UNKNOWN,
                        GlobalValues::END_FARTHEST_PILE_10 => self::END_REASON_PILE10,
                        default => self::END_REASON_FARTHEST_PILE,
                    });
                    break;
                case 'finalScore':
                    $this->store->playerSet('deck_size_final', $playerId, (int) ($n->args['deck_size'] ?? 0));
                    $this->recordTieBreakCounts($playerId, $n->args, $cost10);
                    break;
                case 'aiOutcome':
                    $this->store->tableSet('ai_fame', (int) ($n->args['ai_fame'] ?? 0));
                    $this->store->tableSet('humans_lost_to_ai', ($n->args['both_lost'] ?? false) === true);
                    break;
                default:
                    break;
            }
        }
    }

    /**
     * player_id が AI の通知から、AI のテーブル統計を更新する。AI の席がないテーブルでは AI の通知が来ないので、触らない。
     */
    private function recordAiNotification(Notification $n): void
    {
        switch ($n->name) {
            case 'cardAcquired':
                $this->store->tableInc('ai_cards_acquired', 1);
                if (UnknownBand::is((int) ($n->args['card_no'] ?? 0))) {
                    $this->store->tableSet('ai_unknown_acquired', true);
                }
                break;
            case 'finalScore':
                $this->store->tableSet('ai_fame', (int) ($n->args['fame'] ?? 0));
                if (($n->args['unknown_acquired'] ?? false) === true) {
                    $this->store->tableSet('ai_unknown_acquired', true);
                }
                break;
            default:
                break;
        }
    }

    /**
     * 状態 24 の開示後。選択者がいた回と、分岐の種類を数える。
     *
     * @param list<Notification> $notifications
     */
    public function recordPrepReveal(string $transition, array $notifications): void
    {
        $hasChoice = false;
        foreach ($notifications as $n) {
            if ($n->name === 'choiceRevealed') {
                $hasChoice = true;
                break;
            }
        }
        if ($hasChoice) {
            $this->store->tableInc('prep_steps', 1);
        }
        if ($transition === 'soloDraw') {
            $this->store->tableInc('solo_draw_rounds', 1);
        } elseif ($transition === 'allStop') {
            $this->store->tableInc('all_stop_rounds', 1);
        }
    }

    /**
     * 状態 53。ラウンドが 1 つ終わった。
     */
    public function recordRoundFinished(): void
    {
        $this->store->tableInc('rounds_played', 1);
    }

    /**
     * 状態 50。お守りの移動後の所持者に 1 ラウンドぶん加える。
     */
    public function recordCharmHolder(int $playerId): void
    {
        if (AiSeat::isAi($playerId)) {
            $this->store->tableInc('ai_charm_rounds', 1);
            return;
        }
        $this->store->playerInc('charm_rounds', $playerId, 1);
    }

    /**
     * 状態 50。（強）のお守りの持ち主に 1 ラウンドぶん加える（5〜6 人。AI の席は数えない）。
     */
    public function recordStrongAmuletHolder(int $playerId): void
    {
        $this->store->playerInc('strong_amulet_rounds', $playerId, 1);
    }

    /**
     * 累積平均の更新。$previousRounds はこれまでに数えたラウンド数。
     */
    public static function runningAverage(float $previous, int $previousRounds, int $value): float
    {
        return ($previous * $previousRounds + $value) / ($previousRounds + 1);
    }

    /**
     * 同点処理に使うデッキのシンボル枚数と未確認帯域の獲得を、ゲーム終了時の finalScore から書く（001 §9-3）。
     *
     * @param array<string, mixed> $args
     * @param bool $cost10 コスト 10 を使うゲームか
     */
    private function recordTieBreakCounts(int $playerId, array $args, bool $cost10): void
    {
        $symbols = is_array($args['symbols'] ?? null) ? $args['symbols'] : [];
        if (($args['unknown_acquired'] ?? false) === true) {
            $this->store->playerSet('unknown_acquired', $playerId, true);
        }
        $this->store->playerSet('deck_earth', $playerId, (int) ($args['earth'] ?? 0));
        $this->store->playerSet('deck_solar_system', $playerId, (int) ($symbols['solar'] ?? 0));
        $this->store->playerSet('deck_milky_way', $playerId, (int) ($symbols['milkyWay'] ?? 0));
        $this->store->playerSet('deck_virgo', $playerId, (int) ($symbols['virgo'] ?? 0));
        $this->store->playerSet('deck_laniakea', $playerId, (int) ($symbols['laniakea'] ?? 0));
        // 深淵のカード数は、コスト 10 を使うゲームでだけ初期化した統計
        if ($cost10) {
            $this->store->playerSet('deck_abyss', $playerId, (int) $symbols['abyss']);
        }
    }

    private function recordChoice(int $playerId, string $choice, mixed $reason): void
    {
        if ($choice === 'draw') {
            $this->store->playerInc('draw_count', $playerId, 1);
        } elseif ($reason !== 'emptyDeck') {
            // 山札 0 枚による強制ストップは数えない
            $this->store->playerInc('stop_count', $playerId, 1);
        }
        if ($reason !== null) {
            $this->store->playerInc('forced_choice_count', $playerId, 1);
        }
    }

    private function recordOutput(int $playerId, int $output, int $roundNo): void
    {
        if ($output > (int) $this->store->playerGet('max_output', $playerId)) {
            $this->store->playerSet('max_output', $playerId, $output);
        }
        $average = self::runningAverage((float) $this->store->playerGet('average_output', $playerId), max(0, $roundNo - 1), $output);
        $this->store->playerSet('average_output', $playerId, $average);
    }
}
