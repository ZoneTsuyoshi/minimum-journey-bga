<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\AcquirePhase;
use Bga\Games\MinimumJourney\Flow\CardRemoval;
use Bga\Games\MinimumJourney\Flow\DockService;
use Bga\Games\MinimumJourney\Flow\EffectQueue;
use Bga\Games\MinimumJourney\Flow\EffectRuleViolation;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\Trigger;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 効果の実行の土台（021 §6-6。I-43a）: EffectRunner の列・入れ子・選択の要求と回答・ゾンビと、ABYSS の 6 枚（A104・A105・A109・A114・A115・A122）。
 * 本物のゲームには ABYSS のカードが出ない（I-46 まで）ので、ここで列にカードを積んで動かす。
 * 期待値は 021 §9 の表・裁定（Q344・Q370・Q453 など）・016 から導く（実装に合わせない）。
 * 「再読み込み」は、グローバル値（rawGlobals）と DB だけを残して、Runner を作り直すこと（状態がメモリ上の変数にないことの確認）。
 */
final class EffectRunnerTest extends DatabaseTestCase
{
    private const A = 2430001;
    private const B = 2430002;

    private AcquirePhase $acquire;
    private EffectRunner $runner;
    private DockService $dock;
    private CardRemoval $removal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addPlayers([self::A, self::B]);
        $this->globals->setAbyss(true);
        $this->globals->setRoundNo(2);
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->build();
    }

    /**
     * グローバル値と DB だけから、実行系を作り直す（再読み込み・リプレイ）。
     */
    private function build(): void
    {
        $this->globals = new GlobalValues($this->rawGlobals);
        $seats = [self::A, self::B];
        $name = static fn(int $id): string => 'P' . $id;
        $explore = new ExplorePhase(
            $this->cards,
            $this->players,
            $this->globals,
            new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $seats),
            $name,
        );
        $this->acquire = $explore->acquirePhase();
        $this->runner = $this->acquire->effectRunner();
        $queue = new EffectQueue($this->globals);
        $this->dock = new DockService($this->cards, $name, $queue);
        $this->removal = new CardRemoval($this->cards, $name, $queue);
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * 山札の上から数えた順（先頭が一番上）に作る。
     *
     * @param list<CardKey> $keys
     * @return list<Card>
     */
    private function deck(int $playerId, array $keys): array
    {
        $cards = [];
        foreach (array_reverse($keys) as $order => $key) {
            $cards[] = $this->mk($key, Zone::Deck, $playerId, $order);
        }
        return array_reverse($cards);
    }

    /**
     * @param list<Notification> $notes
     * @return list<Notification>
     */
    private static function named(array $notes, string $name): array
    {
        return array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === $name));
    }

    /**
     * ドロー時の効果を直接積んで動かす（本物はドローの解決が呼ぶ。I-44a）。
     */
    private function startDraw(Card $source, int $playerId): \Bga\Games\MinimumJourney\Flow\ExploreStepResult
    {
        $this->runner->enqueueEffect($playerId, $source, Trigger::Draw, 0);
        return $this->runner->drain();
    }

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
    }

    // ---- A104 まどろみの秒針（ドロー時 p2）: 山札の上 1 枚を見て、整備／上に戻す ----

    public function testA104DocksTheTopCardWhenChosen(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        [$top, $second] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);

        $result = $this->startDraw($a104, self::A);

        self::assertSame('effect', $result->transition, '選択待ち（状態 27 へ）');
        self::assertSame(self::A, $result->playerId);
        self::assertSame([self::A], $this->runner->waitingPlayers());
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);
        self::assertSame('assign', $view['type']);
        self::assertSame([$top->id], array_column($view['candidates'], 'id'), '山札の一番上の 1 枚だけを見る');
        self::assertSame(['dock', 'deckTop'], $view['dests']);
        self::assertSame([1, 1], [$view['min'], $view['max']], '必ずどちらかを選ぶ');
        self::assertSame(['id' => $a104->id, 'cardNo' => $a104->cardNo], $view['source']);
        self::assertNull($this->runner->requestFor(self::B));

        $answered = $this->runner->answer(self::A, [$top->id => 'dock']);

        self::assertSame('resume', $answered->transition);
        self::assertSame(Zone::Dock, $this->zoneOf($top));
        self::assertTrue($this->cards->get($top->id)->sideways, '整備場には横向きで置く');
        self::assertSame(Zone::Deck, $this->zoneOf($second));
        self::assertCount(1, self::named($answered->notifications, 'cardDocked'));
        self::assertCount(1, self::named($answered->notifications, 'deckLooked'));
        self::assertFalse($this->runner->hasRequests());
        self::assertSame('finished', $this->runner->drain()->transition);
    }

    public function testA104ReturningTheCardLeavesTheDeckAsItWas(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        [$top, $second] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);

        $this->startDraw($a104, self::A);
        $answered = $this->runner->answer(self::A, [$top->id => 'deckTop']);

        self::assertSame('resume', $answered->transition);
        self::assertSame([$top->id, $second->id], array_map(
            static fn(Card $c): int => $c->id,
            $this->cards->peekTop(Zone::Deck, self::A, 2),
        ));
        self::assertSame([], self::named($answered->notifications, 'cardDocked'));
    }

    public function testA104WithAnEmptyDeckDoesNothingE16(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);

        $result = $this->startDraw($a104, self::A);

        self::assertSame('finished', $result->transition);
        self::assertSame([], $result->notifications);
        self::assertFalse($this->runner->hasRequests());
    }

    public function testA104RejectsABadAnswer(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        [$top, $second] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->startDraw($a104, self::A);

        $reasons = [];
        foreach (
            [
                'someone else' => [self::B, [$top->id => 'dock']],
                'not the viewed card' => [self::A, [$second->id => 'dock']],
                'banish is not an option of A104' => [self::A, [$top->id => 'banish']],
                'no assignment' => [self::A, []],
                'not an array' => [self::A, 'dock'],
            ] as $label => [$who, $payload]
        ) {
            try {
                $this->runner->answer($who, $payload);
                self::fail($label);
            } catch (EffectRuleViolation $e) {
                $reasons[$label] = $e->reason;
            }
        }

        self::assertSame([
            'someone else' => EffectRuleViolation::NOT_YOUR_TURN,
            'not the viewed card' => EffectRuleViolation::NOT_A_TARGET,
            'banish is not an option of A104' => EffectRuleViolation::BAD_DEST,
            'no assignment' => EffectRuleViolation::NOT_A_TARGET,
            'not an array' => EffectRuleViolation::NOT_A_TARGET,
        ], $reasons);
        self::assertTrue($this->runner->hasRequests(), '違反では要求は消えない');
        self::assertSame(Zone::Deck, $this->zoneOf($top));
    }

    // ---- A115 極小グレーホール生成器（ドロー時 p2）: 山札の上 1 枚を見て、除外／上に戻す ----

    public function testA115BanishesTheTopCardWhenChosen(): void
    {
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        [$top] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);

        $this->startDraw($a115, self::A);
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);
        self::assertSame(['banish', 'deckTop'], $view['dests']);
        $answered = $this->runner->answer(self::A, [$top->id => 'banish']);

        self::assertSame('resume', $answered->transition);
        self::assertSame(Zone::Void, $this->zoneOf($top));
        $removed = self::named($answered->notifications, 'cardsRemoved');
        self::assertCount(1, $removed);
        self::assertSame('deck', $removed[0]->args['from']);
        self::assertSame($a115->id, $removed[0]->args['source_card_id']);
        self::assertFalse($this->runner->hasRequests());
    }

    public function testA115ReturningKeepsTheCardOnTop(): void
    {
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        [$top] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);

        $this->startDraw($a115, self::A);
        $this->runner->answer(self::A, [$top->id => 'deckTop']);

        self::assertSame(Zone::Deck, $this->zoneOf($top));
        self::assertSame($top->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
    }

    public function testA115BanishingAnA109FromTheDeckTriggersItsOnBanishQ365Q344(): void
    {
        // 除外したカードの除外時が出る（A109 など。021 §9）。A109 は自分のデッキのカードの除外のときだけ（Q344）
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Deck, self::A, 1);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $row = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->startDraw($a115, self::A);

        $this->runner->answer(self::A, [$a109->id => 'banish']);
        $next = $this->runner->drain();

        self::assertSame('effect', $next->transition, 'A109 の除外時の選択が、続けてすぐ出る');
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);
        self::assertSame('pick', $view['type']);
        self::assertSame($a109->cardNo, $view['source']['cardNo']);
        self::assertSame([$row->id], array_column($view['candidates'], 'id'));

        $this->runner->answer(self::A, [$row->id]);

        self::assertSame($row->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id, '獲得して山札の上に置く（Q370）');
        self::assertSame(Zone::Void, $this->zoneOf($a109));
        self::assertSame('finished', $this->runner->drain()->transition);
    }

    // ---- A105 マジックハンド（ドロー時 p2）: 山札から[地球] 1 枚を整備し、山札をシャッフルする ----

    public function testA105DocksAnEarthCardFromTheDeckAndShuffles(): void
    {
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $solar = $this->mk(CardKey::TornMap, Zone::Deck, self::A, 0);
        $flag = $this->mk(CardKey::Flag, Zone::Deck, self::A, 1);
        $crew = $this->mk(CardKey::Crew, Zone::Deck, self::A, 2);

        $result = $this->startDraw($a105, self::A);

        self::assertSame('effect', $result->transition);
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);
        self::assertSame('pick', $view['type']);
        self::assertEqualsCanonicalizing([$flag->id, $crew->id], array_column($view['candidates'], 'id'), '[地球]だけが候補');
        self::assertSame([1, 1], [$view['min'], $view['max']], '強制の 1 枚');

        $answered = $this->runner->answer(self::A, [$crew->id]);

        self::assertSame('resume', $answered->transition);
        self::assertSame(Zone::Dock, $this->zoneOf($crew));
        self::assertSame(2, $this->cards->count(Zone::Deck, self::A));
        self::assertCount(1, self::named($answered->notifications, 'deckShuffled'));
        self::assertCount(1, self::named($answered->notifications, 'cardDocked'));
        self::assertSame(Zone::Deck, $this->zoneOf($solar));
    }

    public function testA105WithNoEarthCardStillShufflesTheDeckNo8(): void
    {
        // 未確定 No.8 の暫定案: 山札を見たので、対象が 0 枚でもシャッフルする（016 §2-2）
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $this->mk(CardKey::TornMap, Zone::Deck, self::A, 0);

        $result = $this->startDraw($a105, self::A);

        self::assertSame('finished', $result->transition, '選ぶものがないので選択待ちにならない');
        self::assertCount(1, self::named($result->notifications, 'deckShuffled'));
        self::assertSame(1, $this->cards->count(Zone::Deck, self::A));
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A));
    }

    public function testA105WithAnEmptyDeckDoesNothing(): void
    {
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);

        $result = $this->startDraw($a105, self::A);

        self::assertSame('finished', $result->transition);
        self::assertSame([], $result->notifications, '山札がなければ見るものもなく、シャッフルもしない');
    }

    public function testA105RejectsAnAnswerThatIsNotExactlyOneEarthCardFromTheDeck(): void
    {
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $solar = $this->mk(CardKey::TornMap, Zone::Deck, self::A, 0);
        $flag = $this->mk(CardKey::Flag, Zone::Deck, self::A, 1);
        $crew = $this->mk(CardKey::Crew, Zone::Deck, self::A, 2);
        $this->startDraw($a105, self::A);

        $reasons = [];
        foreach (
            [
                'none' => [],
                'two' => [$flag->id, $crew->id],
                'not earth' => [$solar->id],
                'same twice' => [$flag->id, $flag->id],
                'not a card of the deck' => [$a105->id],
            ] as $label => $payload
        ) {
            try {
                $this->runner->answer(self::A, $payload);
                self::fail($label);
            } catch (EffectRuleViolation $e) {
                $reasons[$label] = $e->reason;
            }
        }

        self::assertSame([
            'none' => EffectRuleViolation::BAD_COUNT,
            'two' => EffectRuleViolation::BAD_COUNT,
            'not earth' => EffectRuleViolation::NOT_A_TARGET,
            'same twice' => EffectRuleViolation::NOT_A_TARGET,
            'not a card of the deck' => EffectRuleViolation::NOT_A_TARGET,
        ], $reasons);
        self::assertSame(3, $this->cards->count(Zone::Deck, self::A));
    }

    // ---- A122 オートメンテナンスロボ（ドロー時 p2）: 山札から 1 枚を整備し、山札をシャッフルする ----

    public function testA122DocksAnyOneCardFromTheDeckAndShuffles(): void
    {
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::A);
        [$top, $mid, $bottom] = $this->deck(self::A, [CardKey::Flag, CardKey::TornMap, CardKey::Crew]);

        $this->startDraw($a122, self::A);
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);
        self::assertEqualsCanonicalizing([$top->id, $mid->id, $bottom->id], array_column($view['candidates'], 'id'), '山札のどのカードでもよい');
        self::assertSame([1, 1], [$view['min'], $view['max']]);

        $answered = $this->runner->answer(self::A, [$mid->id]);

        self::assertSame('resume', $answered->transition);
        self::assertSame(Zone::Dock, $this->zoneOf($mid));
        self::assertSame(2, $this->cards->count(Zone::Deck, self::A));
        self::assertCount(1, self::named($answered->notifications, 'deckShuffled'));
        // 山札全体の券面を本人に見せたので、残りの山札の ID は付け替わる（007 §7.5。155 と同じ）
        self::assertSame([], array_intersect($this->ids(Zone::Deck, self::A), [$top->id, $bottom->id]));
    }

    public function testA105KeepsTheIdsOfTheDeckBecauseOnlyEarthCardsWereShown(): void
    {
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $solar = $this->mk(CardKey::TornMap, Zone::Deck, self::A, 0);
        $flag = $this->mk(CardKey::Flag, Zone::Deck, self::A, 1);
        $this->startDraw($a105, self::A);

        $this->runner->answer(self::A, [$flag->id]);

        self::assertSame([$solar->id], $this->ids(Zone::Deck, self::A));
    }

    public function testA122WithAnEmptyDeckDoesNothing(): void
    {
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::A);

        $result = $this->startDraw($a122, self::A);

        self::assertSame('finished', $result->transition);
        self::assertSame([], $result->notifications);
    }

    public function testA122OnlyTouchesTheOwnersDeckQ416(): void
    {
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::A);
        $mine = $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $theirs = $this->mk(CardKey::Flag, Zone::Deck, self::B, 0);

        $this->startDraw($a122, self::A);
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);

        self::assertSame([$mine->id], array_column($view['candidates'], 'id'));
        self::assertSame(Zone::Deck, $this->zoneOf($theirs));
    }

    // ---- A109 スパローボックス（除外時 p2）: コスト 6 以下を 1 枚獲得し、山札の上に置く ----

    public function testA109GainsAFreeCardOfCostSixOrLessOntoTheDeckTopAndResolvesItsOnGainQ370(): void
    {
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Row, 6, 1); // コスト 6。獲得時: 帰還のシャッフルの後に山札の上へ（143）
        $tooExpensive = $this->mk(CardKey::Crew, Zone::Row, 8, 0);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);

        $this->removal->remove(self::A, $a109, 'Test');
        $result = $this->runner->drain();

        self::assertSame('effect', $result->transition);
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);
        self::assertSame([$beacon->id], array_column($view['candidates'], 'id'), 'コスト 8 は候補に入らない');
        self::assertNotContains($tooExpensive->id, array_column($view['candidates'], 'id'));
        self::assertSame([1, 1], [$view['min'], $view['max']], '強制');

        $answered = $this->runner->answer(self::A, [$beacon->id]);

        self::assertSame('resume', $answered->transition);
        self::assertSame(Zone::Deck, $this->zoneOf($beacon));
        self::assertSame($beacon->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id, 'すぐ山札の上に置く（Q370）');
        $acquired = self::named($answered->notifications, 'cardAcquired');
        self::assertCount(1, $acquired);
        self::assertSame('deckTop', $acquired[0]->args['to']);
        self::assertSame('row', $acquired[0]->args['from']);
        self::assertSame($a109->id, $acquired[0]->args['source_card_id']);

        self::assertSame('finished', $this->runner->drain()->transition);
        self::assertSame([['player_id' => self::A, 'card_no' => $beacon->cardNo]], $this->globals->topAfterShuffle(), '獲得時（143）も解決する');
    }

    public function testA109CanTakeTheTopOfASupplyPileWithoutRevealingItsIdentityInTheRequest(): void
    {
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $this->mk(CardKey::Crew, Zone::ExploreDeck, 2, 0);
        $pileTop = $this->mk(CardKey::StarterShip, Zone::ExploreDeck, 2, 1);
        $this->mk(CardKey::Crew, Zone::ExploreDeck, 8, 0); // コスト 8 は候補外

        $this->removal->remove(self::A, $a109, 'Test');
        $this->runner->drain();
        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);

        self::assertSame([['id' => -2, 'cardNo' => 0, 'art' => 0, 'zone' => 'pile', 'cost' => 2]], $view['candidates']);

        $answered = $this->runner->answer(self::A, [-2]);

        self::assertSame($pileTop->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertSame(1, $this->cards->count(Zone::ExploreDeck, 2));
        $counters = self::named($answered->notifications, 'countersUpdate');
        self::assertSame(1, $counters[count($counters) - 1]->args['piles'][2]);
    }

    public function testA109DoesNothingWhenThereIsNothingToGain(): void
    {
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $this->mk(CardKey::Crew, Zone::Row, 8, 0);

        $this->removal->remove(self::A, $a109, 'Test');
        $result = $this->runner->drain();

        self::assertSame('finished', $result->transition);
        self::assertSame([], $result->notifications);
    }

    public function testA109ItsOnBanishDoesNotTriggerForARowCardQ344(): void
    {
        $inRow = $this->mk(CardKey::SparrowBox, Zone::Row, 2, 0);

        $this->removal->remove(self::A, $inRow, 'Local Map');

        self::assertSame([], $this->globals->effectQueue(), '探査列のカードの除外では積まない');
        self::assertFalse($this->rawGlobals->has('effect_queue'));
        self::assertSame(Zone::Void, $this->zoneOf($inRow));
    }

    public function testA109ItsOnBanishTriggersForASidewaysCardQ453(): void
    {
        $sideways = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $this->cards->setSideways($sideways, true);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->removal->remove(self::A, $this->cards->get($sideways->id), 'Test');

        $queue = $this->globals->effectQueue();
        self::assertCount(1, $queue);
        self::assertSame(['banish', self::A, $sideways->id, 'prep'], [$queue[0]['kind'], $queue[0]['player_id'], $queue[0]['card_id'], $queue[0]['origin']]);
        self::assertSame('effect', $this->runner->drain()->transition);
    }

    public function testBanishOnBanishGoesToTheOwnerOfTheCardNotTheOneWhoBanishedIt(): void
    {
        // 除外時を使うのは、除外されたカードの持ち主（Q344。「自分のデッキのカードを除外したとき」）
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::B);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->removal->remove(self::A, $a109, 'Test');
        $result = $this->runner->drain();

        self::assertSame('effect', $result->transition);
        self::assertSame(self::B, $result->playerId);
        self::assertSame([self::B], $this->runner->waitingPlayers());
    }

    public function testRemovingSeveralCardsQueuesTheirOnBanishInTheOrderRemoved(): void
    {
        $first = $this->mk(CardKey::SparrowBox, Zone::Deck, self::A, 0);
        $second = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Deck, self::A, 1); // 除外時なし
        $third = $this->mk(CardKey::SparrowBox, Zone::Deck, self::A, 2);

        $this->removal->removeAll(self::A, [$first, $second, $third], 'Black Hole Generator');

        self::assertSame(
            [$first->id, $third->id],
            array_map(static fn(array $e): int => $e['card_id'], $this->globals->effectQueue()),
        );
    }

    public function testStandardCardsPushNothingWhenBanished(): void
    {
        $flag = $this->mk(CardKey::Flag, Zone::Prep, self::A);

        $this->removal->remove(self::A, $flag, 'Colony Camp');

        self::assertFalse($this->rawGlobals->has('effect_queue'), '5A のゲームでは列に何も積まない');
    }

    // ---- A114 織姫の涙（整備時 p2）: コスト 4 以下を 1 枚獲得し、山札の上に置く ----

    public function testA114GainsACardOfCostFourOrLessWhenDockedAndItsOnGainRunsNested(): void
    {
        // 整備 → 整備時（A114 が獲得して山札の上）→ 獲得時（107 の除外）。選択が 2 回あり、途中で再読み込みしても続けられる
        $a114 = $this->mk(CardKey::WeaversTear, Zone::Prep, self::A);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Row, 2, 0);
        $this->mk(CardKey::DustVacuum, Zone::Row, 6, 0); // コスト 6 は候補外
        $victim = $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);

        $this->dock->dock(self::A, [$a114]);
        $first = $this->runner->drain();

        self::assertSame('effect', $first->transition);
        self::assertSame($camp->id, $this->runner->requestFor(self::A)['candidates'][0]['id'] ?? null);
        self::assertCount(1, $this->runner->requestFor(self::A)['candidates'], 'コスト 6 は候補外');

        $this->build(); // 再読み込み
        $this->runner->answer(self::A, [$camp->id]);
        self::assertSame(Zone::Deck, $this->zoneOf($camp));
        $second = $this->runner->drain();

        self::assertSame('exclude', $second->transition, '獲得時（107）の選択は 5A の状態 45 へ');
        self::assertSame(self::A, $second->playerId);

        $this->build(); // もう一度再読み込み
        $this->acquire->excludePrepRequired(self::A, $victim->id);

        self::assertSame(Zone::Void, $this->zoneOf($victim));
        self::assertSame('finished', $this->runner->drain()->transition);
        self::assertFalse($this->acquire->hasPending());
    }

    public function testA114TriggersEvenWhenDockedSidewaysQ453AndTurningInTheDockDoesNotQ342(): void
    {
        $a114 = $this->mk(CardKey::WeaversTear, Zone::Prep, self::A);
        $this->cards->setSideways($a114, true); // 準備失敗の横向き
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->dock->dock(self::A, [$this->cards->get($a114->id)]);
        self::assertSame('effect', $this->runner->drain()->transition);
        $this->runner->zombie(self::A);

        // 整備場の中で向きを変えても、整備ではない（Q342）。出来事は積まれない
        $this->dock->turn(self::A, [$this->cards->get($a114->id)], false);
        $this->dock->turn(self::A, [$this->cards->get($a114->id)], true);
        self::assertSame('finished', $this->runner->drain()->transition);
    }

    // ---- 付加カード（146 の横のカード）の整備時・除外時（021 §6-5e。未確定 No.15）----

    public function testAnAttachedA114TriggersItsOnDockWhenItsHostIsDockedAndThenTheyAreSeparateCardsNo15Q479(): void
    {
        $host = $this->mk(CardKey::MysteryPart, Zone::Prep, self::A, 1);
        $part = $this->mk(CardKey::WeaversTear, Zone::Prep, self::A, 2);
        $this->cards->attach($host, $part);
        $camp = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->dock->dock(self::A, [$this->cards->get($host->id)]);

        $queue = $this->globals->effectQueue();
        self::assertCount(1, $queue, '宿主（146）は整備時を持たない。付加カードの分だけ積む');
        self::assertSame(['dock', self::A, $part->id], [$queue[0]['kind'], $queue[0]['player_id'], $queue[0]['card_id']]);
        self::assertSame(2, $this->cards->count(Zone::Dock, self::A), '整備場では別々の 1 枚（Q479）');
        self::assertSame([], $this->cards->attachedTo($this->cards->get($host->id)));

        $result = $this->runner->drain();
        self::assertSame('effect', $result->transition);
        self::assertSame($camp->id, $this->runner->requestFor(self::A)['candidates'][0]['id'] ?? null);
        $this->build(); // 再読み込み
        $this->runner->answer(self::A, [$camp->id]);
        self::assertSame(Zone::Deck, $this->zoneOf($camp));
    }

    public function testAnAttachedA114StillTriggersWhenTheHostIsDockedSidewaysQ453No15(): void
    {
        $host = $this->mk(CardKey::MysteryPart, Zone::Prep, self::A, 1);
        $part = $this->mk(CardKey::WeaversTear, Zone::Prep, self::A, 2);
        $this->cards->attach($host, $part);
        $this->cards->setSideways($host, true);

        $this->dock->dock(self::A, [$this->cards->get($host->id)]);

        self::assertSame([$part->id], array_column($this->globals->effectQueue(), 'card_id'));
    }

    public function testAnAttachedA109TriggersItsOnBanishWhenItsHostIsBanishedAndTheOwnerIsTheHostsOwnerNo15(): void
    {
        $host = $this->mk(CardKey::MysteryPart, Zone::Prep, self::B, 1);
        $part = $this->mk(CardKey::SparrowBox, Zone::Prep, self::B, 2);
        $this->cards->attach($host, $part);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->removal->remove(self::A, $this->cards->get($host->id), 'Test');

        $queue = $this->globals->effectQueue();
        self::assertCount(1, $queue);
        self::assertSame(['banish', self::B, $part->id, 'prep'], [$queue[0]['kind'], $queue[0]['player_id'], $queue[0]['card_id'], $queue[0]['origin']]);
        self::assertSame(Zone::Void, $this->zoneOf($host));
        self::assertSame(Zone::Void, $this->zoneOf($part));
        $result = $this->runner->drain();
        self::assertSame('effect', $result->transition);
        self::assertSame(self::B, $result->playerId);
    }

    public function testBanishingSeveralCardsQueuesAHostThenItsAttachedCardInOrderNo15(): void
    {
        $host = $this->mk(CardKey::MysteryPart, Zone::Deck, self::A, 0);
        $part = $this->mk(CardKey::SparrowBox, Zone::Deck, self::A, 1);
        $this->cards->attach($host, $part);
        $plain = $this->mk(CardKey::WeaversTear, Zone::Deck, self::A, 2); // 除外時なし

        $this->removal->removeAll(self::A, [$this->cards->get($host->id), $plain], 'Black Hole Generator');

        self::assertSame([$part->id], array_column($this->globals->effectQueue(), 'card_id'));
    }

    public function testAnAttachedCardInTheRowIsNotQueuedWhenBanishedQ344No15(): void
    {
        $host = $this->mk(CardKey::MysteryPart, Zone::Row, 2, 0);
        $part = $this->mk(CardKey::SparrowBox, Zone::Row, 2, 1);
        $this->cards->attach($host, $part);

        $this->removal->remove(self::A, $this->cards->get($host->id), 'Test');

        self::assertSame([], $this->globals->effectQueue());
    }

    public function testDockingACardWithoutOnDockPushesNothing(): void
    {
        $card = $this->mk(CardKey::Flag, Zone::Prep, self::A);

        $this->dock->dock(self::A, [$card]);

        self::assertFalse($this->rawGlobals->has('effect_queue'));
    }

    // ---- 入れ子・再開（E-4） ----

    public function testBanishThenOnBanishThenGainThenOnGainResumesFromTheGlobalsAloneE4(): void
    {
        // A115 で山札の上の A109 を除外 → 除外時で 136（粉塵バキューマ）を獲得して山札の上 → 獲得時（136）で無料獲得 → 獲得時（107）…
        // 3 回の選択（A115・A109・136）をまたいで、再読み込みをはさみながら最後まで解決する
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Deck, self::A, 1);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 0);
        $vacuum = $this->mk(CardKey::DustVacuum, Zone::Row, 6, 0);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Row, 2, 0);
        $victim = $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $this->startDraw($a115, self::A);

        $this->build();
        $this->runner->answer(self::A, [$a109->id => 'banish']);
        self::assertSame('effect', $this->runner->drain()->transition);
        self::assertSame([], $this->globals->effectQueue(), '選択待ちの効果は、解決を始める前に列から外れている（要求に移っている）');
        self::assertSame([self::A], array_keys($this->globals->effectRequests()));

        $this->build();
        $this->runner->answer(self::A, [$vacuum->id]); // A109: 136 を獲得して山札の上
        $third = $this->runner->drain();
        self::assertSame('freeAcquire', $third->transition, '獲得した 136 の獲得時が、すぐ解決する');
        self::assertSame(self::A, $third->playerId);

        $this->build();
        $this->acquire->freeAcquire(self::A, 'row', $camp->id); // 136: 107 を無料獲得（入れ子の獲得時）
        $fourth = $this->acquire->next();
        self::assertSame('exclude', $fourth->transition);

        $this->build();
        $this->acquire->excludePrepRequired(self::A, $victim->id);

        self::assertSame('finished', $this->acquire->next()->transition);
        self::assertSame(Zone::Void, $this->zoneOf($victim));
        self::assertSame(Zone::Acquired, $this->zoneOf($camp));
        self::assertSame(Zone::Deck, $this->zoneOf($vacuum));
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame([], $this->rawGlobals->get('effect_request'));
    }

    public function testNewEventsGoInFrontOfTheRemainingOnesDepthFirst(): void
    {
        // 列: [A109 の除外時] の後ろに [獲得 X] がある。除外時の獲得（Y）の獲得時は、X より先に解決する（すぐ解決）
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $x = $this->mk(CardKey::Flag, Zone::Acquired, self::A);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Row, 6, 0);
        $this->acquire->enqueue($x->id, self::A); // 列: [gain X]
        $this->removal->remove(self::A, $a109, 'Test'); // 列: [banish A109, gain X]

        self::assertSame(
            [EffectQueue::BANISH, EffectQueue::GAIN],
            array_map(static fn(array $e): string => $e['kind'], $this->globals->effectQueue()),
        );
        self::assertSame('effect', $this->runner->drain()->transition);
        $this->runner->answer(self::A, [$beacon->id]);
        self::assertSame(
            [[EffectQueue::GAIN, $beacon->id], [EffectQueue::GAIN, $x->id]],
            array_map(static fn(array $e): array => [$e['kind'], $e['card_id']], $this->globals->effectQueue()),
            '獲得した Y の出来事が X の前に積まれる',
        );
        self::assertSame('finished', $this->runner->drain()->transition);
    }

    public function testASecondEffectOfTheSameStepKeepsWaitingForTheFirstRequest(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->runner->enqueueEffect(self::A, $a104, Trigger::Draw, 0);
        $this->runner->enqueueEffect(self::A, $a122, Trigger::Draw, 0);

        $first = $this->runner->drain();
        self::assertSame('effect', $first->transition);
        $again = $this->runner->drain();
        self::assertSame('effect', $again->transition, '要求が残っている間は何も進めない');
        self::assertSame([['effect', $a122->id]], array_map(
            static fn(array $e): array => [$e['kind'], $e['card_id']],
            $this->globals->effectQueue(),
        ));

        $view = $this->runner->requestFor(self::A);
        self::assertNotNull($view);
        $this->runner->answer(self::A, [$view['candidates'][0]['id'] => 'deckTop']);

        $second = $this->runner->drain();
        self::assertSame('effect', $second->transition, '次の効果（A122）の選択');
        self::assertSame($a122->cardNo, $this->runner->requestFor(self::A)['source']['cardNo'] ?? null);
    }

    // ---- ゾンビ（021 §13-1・E-21） ----

    public function testZombieChoosesNothingAndMovesNothing(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::A);
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::A);
        [$top] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);

        $this->startDraw($a104, self::A);
        self::assertSame('resume', $this->runner->zombie(self::A)->transition);
        self::assertSame(Zone::Deck, $this->zoneOf($top), 'A104: 動かさない');

        $this->startDraw($a115, self::A);
        self::assertSame('resume', $this->runner->zombie(self::A)->transition);
        self::assertSame(Zone::Deck, $this->zoneOf($top), 'A115: 除外しない');

        $this->startDraw($a105, self::A);
        $result = $this->runner->zombie(self::A);
        self::assertSame('resume', $result->transition);
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A), 'A105: 何も選ばない（整備しない）');
        self::assertCount(1, self::named($result->notifications, 'deckShuffled'), '山札は見たのでシャッフルする');
        self::assertFalse($this->runner->hasRequests());
    }

    public function testZombieGainsNothingForA109(): void
    {
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::A);
        $row = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->removal->remove(self::A, $a109, 'Test');
        $this->runner->drain();

        self::assertSame('resume', $this->runner->zombie(self::A)->transition);

        self::assertSame(Zone::Row, $this->zoneOf($row));
        self::assertSame('finished', $this->runner->drain()->transition);
    }

    public function testZombieWithoutARequestDoesNothing(): void
    {
        $result = $this->runner->zombie(self::A);

        self::assertSame('resume', $result->transition);
        self::assertSame([], $result->notifications);
    }

    // ---- 古い形のグローバル値（5A の acquire_queue。E-20） ----

    public function testALegacyAcquireQueueIsReadAsGainEventsAndKeepsRunningLikeFiveA(): void
    {
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);
        $victim = $this->mk(CardKey::Flag, Zone::Prep, self::A, 0);
        // 5C の前に作られたテーブル: effect_queue がなく、acquire_queue（{card_id, player_id}）だけを持つ
        $this->rawGlobals->set('acquire_queue', [['card_id' => $camp->id, 'player_id' => self::A]]);
        self::assertFalse($this->rawGlobals->has('effect_queue'));
        $this->build();

        self::assertTrue($this->acquire->hasPending());
        self::assertSame(['card_id' => $camp->id, 'player_id' => self::A], $this->acquire->current());
        $queue = $this->globals->effectQueue();
        self::assertCount(1, $queue);
        self::assertSame([EffectQueue::GAIN, self::A, $camp->id, 0], [$queue[0]['kind'], $queue[0]['player_id'], $queue[0]['card_id'], $queue[0]['step']]);

        $result = $this->acquire->next();
        self::assertSame('exclude', $result->transition, '5A と同じ遷移');
        self::assertSame(self::A, $result->playerId);

        $this->acquire->excludePrepRequired(self::A, $victim->id);
        self::assertFalse($this->acquire->hasPending());
        self::assertSame('finished', $this->acquire->next()->transition);
        self::assertSame([], $this->rawGlobals->get('acquire_queue'), '読み替えて書き直した後は、古い値は残らない');
        self::assertSame([], $this->rawGlobals->get('effect_queue'));
    }

    public function testNewEntriesAreAppendedBehindALegacyQueue(): void
    {
        $old = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);
        $new = $this->mk(CardKey::BlackHoleGenerator, Zone::Acquired, self::A);
        $this->rawGlobals->set('acquire_queue', [['card_id' => $old->id, 'player_id' => self::A]]);
        $this->build();

        $this->acquire->enqueue($new->id, self::A);

        self::assertSame(
            [$old->id, $new->id],
            array_map(static fn(array $e): int => $e['card_id'], $this->globals->effectQueue()),
        );
        self::assertSame([], $this->rawGlobals->get('acquire_queue'));
    }

    public function testAFiveATableWithNoQueueAtAllHasAnEmptyOne(): void
    {
        self::assertFalse($this->rawGlobals->has('effect_queue'));
        self::assertFalse($this->rawGlobals->has('acquire_queue'));
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame([], $this->globals->effectRequests());
        self::assertNull($this->globals->effectResume());
        self::assertFalse($this->acquire->hasPending());
        self::assertSame('finished', $this->acquire->next()->transition);
    }

    // ---- 要求の形・保存 ----

    public function testTheRequestViewHasOnlyTheFieldsTheScreenNeeds(): void
    {
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::A);
        $this->deck(self::A, [CardKey::Flag]);
        $this->startDraw($a122, self::A);

        $view = $this->runner->requestFor(self::A);

        self::assertNotNull($view);
        self::assertSame(
            ['type', 'source', 'candidates', 'min', 'max', 'dests', 'items', 'optional', 'prompt'],
            array_keys($view),
            '021 §16 の状態 27 の引数の形',
        );
        self::assertFalse($view['optional']);
        self::assertNull($view['items']);
    }

    public function testRequestsAreKeptPerPlayerInTheGlobalsAndSurviveAReload(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag]);
        $cardOfB = $this->deck(self::B, [CardKey::Crew])[0];
        $this->startDraw($a104, self::A);
        // もう 1 人ぶんの要求を、同じ形で足す（同時に複数の人の要求を持てる形）
        $this->runner->enqueueEffect(self::B, $a122, Trigger::Draw, 0, true);
        $this->globals->setEffectRequests($this->globals->effectRequests()); // 変更なしで書き直しても同じ

        $mine = $this->globals->effectRequests();
        self::assertSame([self::A], array_keys($mine));

        $this->build();
        self::assertSame([self::A], $this->runner->waitingPlayers());
        self::assertSame($mine, $this->globals->effectRequests());
        self::assertNull($this->runner->requestFor(self::B));
        self::assertNotNull($cardOfB);
    }

    public function testResumeStateIsKeptInTheGlobals(): void
    {
        self::assertNull($this->runner->resumeState());

        $this->runner->setResumeState(44);
        $this->build();

        self::assertSame(44, $this->runner->resumeState());
    }
}
