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
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Trigger;
use Bga\Games\MinimumJourney\Setup\GameSetup;

/**
 * 帰還フェイズ（状態 50・52・53）と最終得点（状態 60）の DB を使う部分（仕様書 006 §6.4、001 §7・§9）。
 * BGA の Table には依存せず、送る通知は戻り値で返す（状態クラスが送る）。結合テストで直接動かす。
 * 058 の獲得時効果と 040 の山札の上への配置もここで扱う（008 §5）。
 */
final class ReturnPhase
{
    /** @var callable(int): string */
    private $playerName;
    private readonly AiEffectPolicy $ai;

    /**
     * @param callable(int): string $playerName プレイヤー名の取得
     * @param AiEffectPolicy|null $ai AI の効果の選び方（020 §6-3。なければ説明書の文面どおり）
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly PlayerValues $players,
        private readonly GlobalValues $globals,
        callable $playerName,
        ?AiEffectPolicy $ai = null,
    ) {
        $this->playerName = $playerName;
        $this->ai = $ai ?? new LiteralAiEffectPolicy();
    }

    /**
     * 状態 50。お守りを、探査出力が最小のプレイヤー（同点は探査手番が遅い方）へ移す。
     * 出力は探査手番決定に使った最終値（Q-20）。所有者が変わらなければ通知は出さない。
     *
     * @param list<int> $seatOrder
     * @return list<Notification>
     */
    public function moveCharm(array $seatOrder): array
    {
        return $this->moveCharmStep($seatOrder)->notifications;
    }

    /**
     * 状態 50。moveCharm に、058 の獲得時効果の遷移を加えたもの。
     * お守りの面が 058 なら、新所有者（所有者が変わらなくても）の準備場に表向きのカードがあるとき exclude（状態 51）、なければ next。
     *
     * @param list<int> $seatOrder
     */
    public function moveCharmStep(array $seatOrder): ExploreStepResult
    {
        $this->globals->setPhase(GlobalValues::PHASE_RETURN);

        // お守りは 1〜2 枚（強が先頭。021 §8-1）。5A は（弱）1 枚だけ
        $charms = $this->cards->amuletCards();
        if ($charms === []) {
            return new ExploreStepResult('next', []);
        }
        $outputs = [];
        foreach ($seatOrder as $playerId) {
            $outputs[$playerId] = $this->players->exploreOutput($playerId) ?? 0;
        }
        $order = $this->globals->exploreOrder();
        // 探査出力が小さい順の新しい所有者。i 番目に強いお守りが i 番目の人へ（強が最小、弱が 2 番目。021 §8-3）
        $newHolders = CharmTransfer::newHolders($outputs, $order === [] ? $seatOrder : $order, count($charms));

        $notifications = [];
        $excludeHolder = null;
        foreach ($charms as $rank => $charm) {
            $newHolder = $newHolders[$rank] ?? null;
            if ($newHolder !== null && $newHolder !== $charm->locationArg) {
                $this->cards->move($charm, Zone::Amulet, $newHolder, 0);
                $notifications[] = new Notification(
                    null,
                    'amuletMoved',
                    clienttranslate('${card_name} moves to ${player_name}'),
                    [
                        'player_id' => $newHolder,
                        'player_name' => ($this->playerName)($newHolder),
                        'from_player_id' => $charm->locationArg,
                        'card' => self::cardView($charm),
                        'card_name' => self::cardName($charm),
                        'i18n' => ['card_name'],
                    ],
                );
            }
            // 058 の獲得時効果（準備場の 1 枚を任意で除外。状態 51）: 新所有者が最大 1 枚を除外する（所有者が変わらなくても発動。001 §11 No.10）
            $holder = $newHolder ?? $charm->locationArg;
            $ward = self::prepExcludeEffect($charm);
            // 新所有者が AI なら、任意の獲得時は使わず先へ進む（020 §6-1。Q636。状態 51 に入らず、AI をアクティブにもしない）
            $aiSkips = AiSeat::isAi($holder) && $ward !== null && $this->ai->skipsOptional($ward);
            if ($ward !== null && !$aiSkips && $excludeHolder === null && $this->cards->count(Zone::Prep, $holder) > 0) {
                $excludeHolder = $holder;
            }
        }
        if ($excludeHolder !== null) {
            return new ExploreStepResult('exclude', $notifications, $excludeHolder);
        }
        return new ExploreStepResult('next', $notifications);
    }

    /**
     * お守りの獲得時効果のうち、準備場の 1 枚を任意で除外するもの（158。状態 51）。なければ null。
     */
    private static function prepExcludeEffect(Card $charm): ?EffectDefinition
    {
        foreach (CardDefinitions::get(sprintf('%03d', $charm->cardNo))?->effectsFor(Trigger::Gain) ?? [] as $effect) {
            if ($effect->kind === EffectKind::AcquireExcludePrep) {
                return $effect;
            }
        }
        return null;
    }

    /**
     * 状態 52。各プレイヤーの準備場（付加カードも）・獲得カード・裏向きの別置き場を山札へ戻して山札をシャッフルする。
     * 表向きだったカードは ID を付け替え、通知には古い ID だけを載せる（007 §7.4）。
     * 裏向きのカードの ID は通知に載せない。ラウンド単位の値もここで初期化する。
     *
     * @param list<int> $seatOrder
     * @return list<Notification>
     */
    public function shuffle(array $seatOrder): array
    {
        $abyss = $this->globals->isAbyss();
        $keep = $this->globals->returnRecords()['keep'];
        $gathered = [];
        $fromDock = [];
        $hide = [];
        foreach ($seatOrder as $playerId) {
            $gathered[$playerId] = [];
            $fromDock[$playerId] = [];
            // 表向きだったカード。046 を動かすと付加カードも一緒に山札へ移る
            $faceUp = [...$this->cards->list(Zone::Prep, $playerId), ...$this->cards->list(Zone::Acquired, $playerId)];
            foreach ($faceUp as $card) {
                foreach ([$card, ...$this->cards->attachedTo($card)] as $each) {
                    $gathered[$playerId][] = $each->id;
                    $hide[] = $each->id;
                }
            }
            foreach ($faceUp as $card) {
                $this->cards->move($card, Zone::Deck, $playerId);
            }
            if ($abyss) {
                // 整備場の縦向きのカードも山札に混ぜる（A149 で「状態を変えない」を選んだカードを除く。021 §6-7 順 4・Q452）
                foreach ($this->cards->list(Zone::Dock, $playerId) as $card) {
                    if (!$card->sideways && !in_array($card->id, $keep[$playerId] ?? [], true)) {
                        $fromDock[$playerId][] = $card->id;
                        $hide[] = $card->id;
                        $this->cards->move($card, Zone::Deck, $playerId);
                    }
                }
            }
            foreach ($this->cards->list(Zone::Facedown, $playerId) as $card) {
                $this->cards->move($card, Zone::Deck, $playerId);
            }
        }

        $this->cards->hideIds(array_values($this->cards->getMany($hide)));
        $counts = [];
        foreach ($seatOrder as $playerId) {
            $this->cards->shuffleDeck($playerId);
            $counts[$playerId] = $this->cards->count(Zone::Deck, $playerId);
        }
        $beacons = $this->placeBeacons($seatOrder);

        // ラウンド単位の値を初期化する（次のラウンドの 10 でも初期化するが、帰還の後に残さない）
        $this->players->resetRoundValues();
        $this->globals->setExploreOrder([]);
        $this->globals->setExploreIndex(0);
        $this->globals->setExploreState(null);
        $this->globals->setLockedCard(null);

        $args = ['gathered' => $gathered, 'counts' => $counts];
        $abyssNotifications = [];
        if ($abyss) {
            $args['fromDock'] = $fromDock;
            // 混ぜた後、整備場の横向きを縦向きにする（このラウンドに帰還整備したものも。A149 で選んだカードは変えない。ABYSS-3）
            $dock = new DockService($this->cards, $this->playerName);
            foreach ($seatOrder as $playerId) {
                $sideways = array_values(array_filter(
                    $this->cards->list(Zone::Dock, $playerId),
                    static fn(Card $c): bool => $c->sideways && !in_array($c->id, $keep[$playerId] ?? [], true),
                ));
                $turned = $sideways === [] ? null : $dock->turn($playerId, $sideways, false, DockService::REASON_RETURN);
                if ($turned !== null) {
                    $abyssNotifications[] = $turned;
                }
            }
            $abyssNotifications[] = $dock->counters($seatOrder);
            // 記録した「状態を変えない」カードは、このラウンドだけ（優先度 1 の記録は後半が使う）
            $records = $this->globals->returnRecords();
            $records['keep'] = [];
            $this->globals->setReturnRecords($records);
        }

        return [
            new Notification(
                null,
                'cardsGatheredToDecks',
                clienttranslate('All players shuffle their cards into their decks'),
                $args,
            ),
            ...$abyssNotifications,
            ...$beacons,
        ];
    }

    /**
     * 状態 52: 040 先駆者の道標を探査フェイズで獲得していたら、シャッフル後に山札の上へ置く（008 §5.3）。
     * 帰還フェイズ②の前に除外されていれば（055 など）何もしない。記録は消す。
     *
     * @param list<int> $seatOrder
     * @return list<Notification>
     */
    private function placeBeacons(array $seatOrder): array
    {
        $notifications = [];
        foreach ($this->globals->topAfterShuffle() as $record) {
            $card = $this->cards->findByCardNo($record['card_no'])[0] ?? null;
            $inDeck = $card !== null && $card->zone === Zone::Deck && $card->locationArg === $record['player_id'];
            if ($card === null || !$inDeck || !in_array($record['player_id'], $seatOrder, true)) {
                continue;
            }
            $this->cards->putOnTop($card, Zone::Deck, $record['player_id']);
            $notifications[] = new Notification(
                null,
                'beaconPlaced',
                clienttranslate('${player_name} puts ${card_name} on top of their deck'),
                [
                    'player_id' => $record['player_id'],
                    'player_name' => ($this->playerName)($record['player_id']),
                    'card_name' => self::cardName($card),
                    'i18n' => ['card_name'],
                ],
            );
        }
        $this->globals->setTopAfterShuffle([]);

        return $notifications;
    }

    /**
     * 状態 53。列を 0 の側（探査山札から遠い端。画面では右）に詰めてから（rowCompacted）、列を規定枚数まで探査山札から表向きで補充する（足りなければあるだけ）。
     * 補充後にコスト 8 の探査山札が空なら終了フラグを立てる。遷移は終了フラグがあれば end、なければ nextRound。
     *
     * @param list<int> $seatOrder
     */
    public function refill(array $seatOrder): ExploreStepResult
    {
        $sizes = GameSetup::ROW_SIZES[count($seatOrder)] ?? throw new \InvalidArgumentException('unsupported number of players');

        $notifications = [];
        $piles = [];
        // 補充の前に、各列を 0 の側に詰める（作者の指示 2026-11-18）。探査フェイズ中は穴を残す
        foreach ($this->globals->exploreCosts() as $cost) {
            $slots = [];
            foreach ($this->cards->list(Zone::Row, $cost) as $card) {
                $slots[$card->id] = $card->order;
            }
            $moves = RowCompact::moves($slots);
            if ($moves === []) {
                continue;
            }
            $cards = [];
            foreach ($moves as $id => $slot) {
                $this->cards->move($this->cards->get($id), Zone::Row, $cost, $slot);
                $cards[] = ['id' => $id, 'slot' => $slot];
            }
            $notifications[] = new Notification(null, 'rowCompacted', '', ['cost' => $cost, 'cards' => $cards]);
        }
        foreach ($this->globals->exploreCosts() as $cost) {
            $need = RowRefill::count(
                $sizes[$cost],
                $this->cards->count(Zone::Row, $cost),
                $this->cards->count(Zone::ExploreDeck, $cost),
            );
            if ($need === 0) {
                continue;
            }
            $slots = $this->cards->rowFillSlots($cost, $need);
            $added = [];
            foreach ($this->cards->peekTop(Zone::ExploreDeck, $cost, $need) as $i => $card) {
                $this->cards->move($card, Zone::Row, $cost, $slots[$i]);
                $added[] = ['slot' => $slots[$i], 'card' => self::cardView($card)];
            }
            $piles[$cost] = $this->cards->count(Zone::ExploreDeck, $cost);
            $notifications[] = new Notification(
                null,
                'rowRefilled',
                clienttranslate('${count} card(s) from the Cost ${cost} supply pile are added to the row'),
                ['cost' => $cost, 'count' => count($added), 'cards' => $added],
            );
        }
        if ($piles !== []) {
            $notifications[] = new Notification(null, 'countersUpdate', '', ['piles' => $piles]);
        }

        // 補充中に尽きた場合も終了条件を満たす（Q-19、E11）。次のラウンドは行わない
        if ($this->cards->count(Zone::ExploreDeck, $this->globals->farthestCost()) === 0) {
            array_push($notifications, ...GameEndTrigger::trigger($this->globals, $this->playerName, GlobalValues::END_FARTHEST_PILE, 0));
        }

        return new ExploreStepResult(RoundFlow::afterRefill($this->globals->gameEndTriggered()), $notifications);
    }

    /**
     * 状態 60。全員の最終得点（名声と同点処理の値）を計算する。ゲーム中は playerScore を更新せず、ここで初めて書く。
     *
     * @param list<int> $seatOrder
     */
    public function finalScoring(array $seatOrder): FinalScoringResult
    {
        $unknownAcquirer = $this->globals->unknownAcquirer();

        $scores = [];
        $notifications = [];
        $voidCount = (new FameTotals($this->cards, $this->globals))->voidCount();
        foreach ($seatOrder as $playerId) {
            $amuletCardNo = (new FameTotals($this->cards, $this->globals))->heldAmuletCardNo($playerId);
            $score = FinalScorer::score(
                $this->deckCardNos($playerId),
                $amuletCardNo !== null,
                $unknownAcquirer === $playerId,
                null,
                $amuletCardNo,
                $voidCount,
            );
            $scores[$playerId] = $score;
            $notifications[] = new Notification(
                null,
                'finalScore',
                clienttranslate('${player_name} scores ${fame} Fame'),
                [
                    'player_id' => $playerId,
                    'player_name' => ($this->playerName)($playerId),
                    'fame' => $score->fame(),
                    'base' => $score->base,
                    'modifier' => $score->modifier,
                    'amulet_fame' => $score->amuletFame,
                    'unknown_acquired' => $score->unknownAcquired,
                    'symbols' => $score->symbols + ['abyss' => 0], // 深淵は 5A では 0 枚（5C で数える）
                    'earth' => FinalScorer::earthCount($this->deckCardNos($playerId)),
                    'deck_size' => count($this->deckCardNos($playerId)),
                    // ゲーム終了時だけ、デッキ全体の券面を全員に公開する（007 §8.4、作者指示 2026-10-19）
                    'deck_cards' => (new FameTotals($this->cards, $this->globals))->deckCards($playerId),
                ],
            );
        }

        // 2 人用ルール: AI の席があるとき、2 人とも AI より名声が少なければ「2 人とも負け」（Q633。020 §7-3）
        $bothLost = null;
        if (in_array(AiSeat::ID, $seatOrder, true)) {
            $summary = AiOutcome::summary(array_map(static fn(FinalScore $score): int => $score->fame(), $scores));
            $bothLost = $summary['both_lost'];
            $notifications[] = new Notification(
                null,
                'aiOutcome',
                $bothLost
                    ? clienttranslate('Both players scored less than the AI (${ai_fame} Fame)')
                    : clienttranslate('The AI scored ${ai_fame} Fame'),
                $summary,
            );
        }

        return new FinalScoringResult($notifications, $scores, $bothLost);
    }

    /**
     * @return list<int>
     */
    private function deckCardNos(int $playerId): array
    {
        return (new FameTotals($this->cards, $this->globals))->deckCardNos($playerId);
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
