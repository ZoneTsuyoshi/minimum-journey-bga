<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiDice;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 準備フェイズ（状態 20〜24。仕様書 006 §2.2・§4、001 §5）の DB を使う部分。
 * BGA の Table には依存せず、送る通知は戻り値で返す（状態クラスが送る）。結合テストで直接動かす。
 */
final class PrepPhase
{
    /** @var callable(int): string */
    private $playerName;
    private readonly ExploreOutputCalculator $calculator;
    private readonly EffectSources $sources;
    /** @var callable(int, int): int */
    private $rand;

    /**
     * @param callable(int): string $playerName プレイヤー名の取得
     * @param callable(int, int): int|null $rand AI のダイスの乱数（両端を含む）。null なら bga_rand。席順に AI がいないとき（3〜4 人）は呼ばない
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly PlayerValues $players,
        private readonly GlobalValues $globals,
        callable $playerName,
        ?ExploreOutputCalculator $calculator = null,
        ?callable $rand = null,
    ) {
        $this->playerName = $playerName;
        $this->rand = $rand ?? static fn(int $min, int $max): int => bga_rand($min, $max);
        $this->calculator = $calculator ?? new ExploreOutputCalculator($cards, $globals);
        $this->sources = new EffectSources($cards);
    }

    /**
     * 状態 20。記録（ビッグバンの種・128・132・150）を読んで分類し、確定済みの選択を書き、記録を消費する。
     *
     * @param list<int> $seatOrder
     */
    public function begin(array $seatOrder): PrepStepResult
    {
        $plan = PrepClassifier::plan(
            $seatOrder,
            $this->players->prepFinishedMap(),
            $this->deckCounts($seatOrder),
            $this->globals->nextChoiceRecords(),
            $this->lateAlwaysOwners($seatOrder),
        );

        $this->players->clearPrepChoices();
        foreach ($plan->fixed as $playerId => $choice) {
            $this->players->setPrepChoice($playerId, $choice);
        }
        // 選択者は人だけ（AI は多重アクティブにできない。AI の選択は開示（24）でダイスを振って決める。020 §3-2・§5-2・§6-1）
        $this->globals->setPrepSelectors(AiSeat::humans($plan->needChoice));
        $this->globals->setPrepLatePlayers($plan->lates);
        $this->globals->setPrepReasons($plan->reasons);
        $this->globals->setNextChoiceRecords(GlobalValues::emptyNextChoiceRecords());

        $notifications = [];
        array_push($notifications, ...$this->forcedNotifications($seatOrder, $plan));

        return new PrepStepResult($plan->transition(), $notifications);
    }

    /**
     * 整備場に A150（整備中(準備中)。準備選択は他の人の後に選ぶ。021 §6-1）を持つ人（席順）。ABYSS を入れていないゲームは常に空。
     * AI は入れない（AI の選択はもともと人の後。020 §3-2）。
     *
     * @param list<int> $seatOrder
     * @return list<int>
     */
    private function lateAlwaysOwners(array $seatOrder): array
    {
        if (!$this->globals->isAbyss()) {
            return [];
        }
        return array_values(array_filter(
            AiSeat::humans($seatOrder),
            fn(int $playerId): bool => $this->sources->dockedCardOfKind($playerId, Trigger::Prepping, EffectKind::PrepLateAlways) !== null,
        ));
    }

    /**
     * N37 prepForced（強制されたプレイヤーごと 1 件。席順）。作者指示（2026-10-19）。
     * 山札 0 枚のストップは、準備終了になるまでの 1 回（その回で必ず準備終了になるため、以後は分類に現れない）。
     * 054 などのドロー・ストップ強制は、その選択に適用される回ごとに 1 回。
     *
     * @param list<int> $seatOrder
     * @return list<Notification>
     */
    private function forcedNotifications(array $seatOrder, PrepPlan $plan): array
    {
        $result = [];
        foreach ($seatOrder as $playerId) {
            $reason = $plan->reasons[$playerId] ?? null;
            if ($reason === null) {
                continue;
            }
            $cardNo = match ($reason) {
                PrepPlan::REASON_MEMORY_ALBUM => CardKey::MemoryAlbum->typeId(),
                PrepPlan::REASON_SAFETY_DEVICE => CardKey::SafetyLock->typeId(),
                PrepPlan::REASON_BIG_BANG => CardKey::BigBangSeed->typeId(),
                default => null,
            };
            $message = match ($reason) {
                PrepPlan::REASON_MEMORY_ALBUM => clienttranslate('${player_name} must Draw (${card_name})'),
                PrepPlan::REASON_SAFETY_DEVICE => clienttranslate('${player_name} must Stop (${card_name})'),
                PrepPlan::REASON_BIG_BANG => clienttranslate('${player_name} must Draw (${card_name})'),
                default => clienttranslate('${player_name} has no cards left in their deck and must Stop'),
            };
            $args = [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'choice' => $plan->fixed[$playerId]->value,
                'reason' => $reason,
            ];
            if ($cardNo !== null) {
                $args['card_name'] = DrawEffects::nameOf($cardNo);
                $args['i18n'] = ['card_name'];
            }
            $result[] = new Notification(null, 'prepForced', $message, $args);
        }
        return $result;
    }

    /**
     * 状態 21 の選択（初回と変更）。確定の判定は永続データで行うので、ここでは記録だけする（006 §4.4）。
     *
     * @throws PrepRuleViolation
     */
    public function select(int $playerId, PrepChoice $choice): PrepStepResult
    {
        if (!in_array($playerId, $this->globals->prepSelectors(), true)) {
            throw new PrepRuleViolation(PrepRuleViolation::NOT_SELECTOR);
        }
        if ($choice === PrepChoice::Draw && $this->cards->count(Zone::Deck, $playerId) === 0) {
            throw new PrepRuleViolation(PrepRuleViolation::EMPTY_DECK);
        }

        $first = $this->players->prepChoice($playerId) === null;
        $this->players->setPrepChoice($playerId, $choice);

        // 内容は本人にだけ送る。公開通知は、選び終えた事実だけを最初の 1 回送る（007 N3・N4）
        $notifications = [new Notification($playerId, 'prepChoiceRecorded', '', ['choice' => $choice->value])];
        if ($first) {
            $notifications[] = new Notification(null, 'prepMarked', '', ['player_id' => $playerId]);
        }
        return new PrepStepResult(null, $notifications, $first);
    }

    /**
     * 状態 22。後選び（049・A150）がいなければ 24 へ。いれば後選び以外の全員の選択を公開して 23 へ（006 §4.5、D9）。
     *
     * @param list<int> $seatOrder
     */
    public function lock(array $seatOrder): PrepStepResult
    {
        if ($this->globals->prepLatePlayers() === []) {
            return new PrepStepResult('reveal', []);
        }
        // 後選びが 1 人のときは 5A の状態 23、2 人以上（ABYSS。Q350）は同時に選ぶ状態 28
        $transition = count($this->globals->prepLatePlayers()) >= 2 ? 'lateChoiceMulti' : 'lateChoice';
        return new PrepStepResult($transition, $this->choiceNotifications($this->participants($seatOrder)));
    }

    /**
     * 状態 23 の後選び。押した時点で確定する。後選びが複数いるときは同時に選び（Q350）、全員が選び終えたときだけ遷移名 'chosen' を返す（それまでは null）。
     *
     * @throws PrepRuleViolation
     */
    public function selectLate(int $playerId, PrepChoice $choice): PrepStepResult
    {
        $lates = $this->globals->prepLatePlayers();
        if (!in_array($playerId, $lates, true) || $this->players->prepChoice($playerId) !== null) {
            throw new PrepRuleViolation(PrepRuleViolation::NOT_LATE_PLAYER);
        }
        if ($choice === PrepChoice::Draw && $this->cards->count(Zone::Deck, $playerId) === 0) {
            throw new PrepRuleViolation(PrepRuleViolation::EMPTY_DECK);
        }
        $this->players->setPrepChoice($playerId, $choice);
        foreach ($lates as $late) {
            if ($this->players->prepChoice($late) === null) {
                return new PrepStepResult(null, []);
            }
        }
        return new PrepStepResult('chosen', []);
    }

    /**
     * 後選びのうち、まだ選んでいない人（状態 23 の多重アクティブの対象と、画面に渡す待ちの人）。席順。
     *
     * @return list<int>
     */
    public function lateWaiting(): array
    {
        return array_values(array_filter(
            $this->globals->prepLatePlayers(),
            fn(int $playerId): bool => $this->players->prepChoice($playerId) === null,
        ));
    }

    /**
     * 状態 24。選択を開示し、ドローしたカードを準備場へ、ストップした人を準備終了にし、分岐する。
     * ドロー 1 人以上の回はストップした人が山札の上から裏向きで 1 枚を別置き場へ引く。1 人だけのドローは横向き・半減。
     *
     * @param list<int> $seatOrder
     */
    public function reveal(array $seatOrder): PrepStepResult
    {
        // 人の選択がすべて確定した後（150 の後選びも済んだ後。未確定 No.5 (a)）に、AI のダイスを振って選択を決める（020 §3-2）
        $rolled = $this->aiNeedsRoll($seatOrder) ? $this->rollAi() : null;

        $choices = $this->choices($seatOrder);
        $plan = PrepClassifier::reveal($seatOrder, $choices, $this->deckCounts($seatOrder));

        // 049 の後選びがいたときは、他の人の分を 22 で公開済み。その人の分（と、いまダイスで決めた AI の分）だけ送る
        $lates = $this->globals->prepLatePlayers();
        $toReveal = $lates === []
            ? $this->participants($seatOrder)
            : array_values(array_filter(
                $seatOrder,
                static fn(int $id): bool => in_array($id, $lates, true) || ($rolled !== null && AiSeat::isAi($id)),
            ));
        $notifications = $rolled === null ? [] : [$rolled];
        array_push($notifications, ...$this->choiceNotifications($toReveal));
        $this->globals->setPrepLatePlayers([]);

        $drawn = [];
        foreach ($plan->drawers as $playerId) {
            $card = $this->cards->drawTopToPrep($playerId);
            if ($card === null) {
                continue; // 山札があることは plan で確認済み
            }
            $drawn[$playerId] = $card;
            $notifications[] = new Notification(null, 'cardDrawn', clienttranslate('${player_name} draws ${card_name}'), [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card' => self::cardView($card),
                'card_name' => self::cardName($card),
                'card_no' => $card->cardNo,
                'order' => $card->order,
                'reason' => 'draw',
                'source_name' => '',
                'i18n' => ['card_name'],
            ]);
        }

        $switchable = [];
        $reasons = $this->globals->prepReasons();
        foreach ($plan->stoppers as $playerId) {
            $this->players->setPrepFinished($playerId, true);
            if ($plan->stoppersDrawFacedown && $this->cards->drawTopToFacedown($playerId) !== null) {
                if (!AiSeat::isAi($playerId) && ($reasons[$playerId] ?? null) !== PrepPlan::REASON_SAFETY_DEVICE) {
                    $switchable[] = $playerId; // ストップしかできない縛り（132）の人は、ドローに変えられない（Q404）。AI は変えない
                }
                // 引いたカードの情報は誰にも送らない（007 N7）
                $notifications[] = new Notification(null, 'faceDownSet', clienttranslate('${player_name} sets aside a face-down card'), [
                    'player_id' => $playerId,
                    'player_name' => ($this->playerName)($playerId),
                ]);
            }
        }

        if ($plan->transition === 'soloDraw' && count($drawn) === 1) {
            $playerId = (int) array_key_first($drawn);
            $card = $drawn[$playerId];
            $this->cards->setSideways($card, true);
            $this->players->setHalved($playerId, true);
            $notifications[] = new Notification(null, 'cardSideways', clienttranslate('${player_name} busts: the Power and effects of ${card_name} are ignored'), [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'card_id' => $card->id,
                'card_name' => self::cardName($card),
                'card_no' => $card->cardNo,
                'i18n' => ['card_name'],
            ]);
        }

        $notifications[] = $this->counters($plan->drawers, $plan->stoppers);

        if ($this->globals->isAbyss()) {
            // ストップ→ドロー（A136・A120。021 §6-1）の対象。ドローが 2 人以上のときだけ（1 人だけのドローは解決しない。Q082・Q399）
            $this->globals->setSwitchWait($plan->transition === 'resolve' && $switchable !== []
                ? ['stoppers' => $switchable, 'kind' => null, 'players' => [], 'decisions' => []]
                : null);
        }

        return new PrepStepResult($plan->transition, $notifications, false, $drawn);
    }

    /**
     * AI がダイスで選ぶ回か。席順に AI がいて、選択が未確定（強制されていない）、準備終了しておらず、山札がある。
     * 強制（154・128・132）・準備終了・山札 0 枚のときは、状態 20 が選択を書いている（または準備終了）のでダイスを振らない（強制が先）。
     *
     * @param list<int> $seatOrder
     */
    private function aiNeedsRoll(array $seatOrder): bool
    {
        return in_array(AiSeat::ID, $seatOrder, true)
            && $this->players->prepChoice(AiSeat::ID) === null
            && !$this->players->prepFinished(AiSeat::ID)
            && $this->cards->count(Zone::Deck, AiSeat::ID) > 0;
    }

    /**
     * AI のダイスを振り（サーバーの乱数）、出目が準備枚数より大きければドロー、そうでなければストップ（Q634）。
     * 選択を書き、直前の出目を保存して、全員に送る N40 aiDiceRolled を返す。
     */
    private function rollAi(): Notification
    {
        $die = AiDice::roll($this->rand);
        $prepCount = $this->cards->count(Zone::Prep, AiSeat::ID);
        $choice = AiDice::wantsDraw($die, $prepCount) ? PrepChoice::Draw : PrepChoice::Stop;
        $this->players->setPrepChoice(AiSeat::ID, $choice);
        $this->globals->setAiLastRoll(['die' => $die, 'prep_count' => $prepCount, 'choice' => $choice->value]);

        return new Notification(
            null,
            'aiDiceRolled',
            clienttranslate('${player_name} rolls ${die} (${prep_count} cards in rig): ${choice_label}'),
            [
                'player_id' => AiSeat::ID,
                'player_name' => ($this->playerName)(AiSeat::ID),
                'die' => $die,
                'prep_count' => $prepCount,
                'choice' => $choice->value,
                'choice_label' => $choice === PrepChoice::Draw ? clienttranslate('Draw') : clienttranslate('Stop'),
                'i18n' => ['choice_label'],
            ],
        );
    }

    /**
     * 選択者（この回に選択が入ったプレイヤー）。席順。
     *
     * @param list<int> $seatOrder
     * @return list<int>
     */
    private function participants(array $seatOrder): array
    {
        return array_values(array_filter(
            $seatOrder,
            fn(int $playerId): bool => $this->players->prepChoice($playerId) !== null,
        ));
    }

    /**
     * @param list<int> $seatOrder
     * @return array<int, PrepChoice|null>
     */
    private function choices(array $seatOrder): array
    {
        $choices = [];
        foreach ($seatOrder as $playerId) {
            $choices[$playerId] = $this->players->prepChoice($playerId);
        }
        return $choices;
    }

    /**
     * @param list<int> $seatOrder
     * @return array<int, int>
     */
    private function deckCounts(array $seatOrder): array
    {
        $counts = [];
        foreach ($seatOrder as $playerId) {
            $counts[$playerId] = $this->cards->count(Zone::Deck, $playerId);
        }
        return $counts;
    }

    /**
     * N2 choiceRevealed（選択者ごと 1 件）。
     *
     * @param list<int> $playerIds
     * @return list<Notification>
     */
    private function choiceNotifications(array $playerIds): array
    {
        $reasons = $this->globals->prepReasons();
        $result = [];
        foreach ($playerIds as $playerId) {
            $choice = $this->players->prepChoice($playerId);
            if ($choice === null) {
                continue;
            }
            $result[] = new Notification(null, 'choiceRevealed', clienttranslate('${player_name} chooses ${choice_label}'), [
                'player_id' => $playerId,
                'player_name' => ($this->playerName)($playerId),
                'choice' => $choice->value,
                'choice_label' => $choice === PrepChoice::Draw ? clienttranslate('Draw') : clienttranslate('Stop'),
                'reason' => $reasons[$playerId] ?? null,
                'i18n' => ['choice_label'],
            ]);
        }
        return $result;
    }

    /**
     * N33 countersUpdate（変更があったプレイヤーの枚数と、現在の探査出力 outputNow。お守りを含み半減は含めない）。
     *
     * @param list<int> $drawers
     * @param list<int> $stoppers
     */
    private function counters(array $drawers, array $stoppers): Notification
    {
        $players = [];
        foreach ([...$drawers, ...$stoppers] as $playerId) {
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
