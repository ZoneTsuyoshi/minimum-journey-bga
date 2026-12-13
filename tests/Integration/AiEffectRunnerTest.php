<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\AiRepository;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\AcquirePhase;
use Bga\Games\MinimumJourney\Flow\CardRemoval;
use Bga\Games\MinimumJourney\Flow\DockService;
use Bga\Games\MinimumJourney\Flow\EffectQueue;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\ExploreStepResult;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\Trigger;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 2 人用の AI が、ABYSS の 6 枚（A104・A105・A109・A114・A115・A122）の効果で選択を求められる場面（021 §11-1・未確定 No.6）。
 * AI は選択の状態（27）に入らず、要求も持たず、その場で解決して続ける。席順は [人 A, 人 B, AI]。
 * 期待値は 021 §11-1 の表（A104・A115 は上に戻す、A105 は山札の上から最初の[地球]、A122 は山札の一番上、A109・A114 は AI-FREE）から導く。
 */
final class AiEffectRunnerTest extends DatabaseTestCase
{
    private const A = 2430101;
    private const B = 2430102;
    private const AI = AiSeat::ID;

    private AcquirePhase $acquire;
    private EffectRunner $runner;
    private DockService $dock;
    private CardRemoval $removal;

    protected function setUp(): void
    {
        parent::setUp();
        $ai = new AiRepository($this->db, static fn(): bool => true);
        $this->players = new PlayerValues($this->db);
        $this->addPlayers([self::A, self::B]);
        $ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);
        $this->globals->setAbyss(true);
        $this->globals->setRoundNo(2);
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $seats = [self::A, self::B, self::AI];
        $name = static fn(int $id): string => $id === AiSeat::ID ? 'AI' : 'P' . $id;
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

    private function draw(Card $source, int $playerId): ExploreStepResult
    {
        $this->runner->enqueueEffect($playerId, $source, Trigger::Draw, 0);
        return $this->runner->drain();
    }

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
    }

    // ---- A104・A115: 上に戻す ----

    public function testA104TheAiReturnsTheCardToTheTop(): void
    {
        $a104 = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::AI);
        [$top] = $this->deck(self::AI, [CardKey::Flag, CardKey::Crew]);

        $result = $this->draw($a104, self::AI);

        self::assertSame('finished', $result->transition, '選択の状態には入らない');
        self::assertNull($result->playerId);
        self::assertFalse($this->runner->hasRequests());
        self::assertSame($top->id, $this->cards->peekTop(Zone::Deck, self::AI, 1)[0]->id);
        self::assertSame(0, $this->cards->count(Zone::Dock, self::AI));
        self::assertCount(1, self::named($result->notifications, 'deckLooked'));
    }

    public function testA115TheAiDoesNotBanishTheCard(): void
    {
        $a115 = $this->mk(CardKey::MicroGrayHoleMaker, Zone::Prep, self::AI);
        [$top] = $this->deck(self::AI, [CardKey::Flag, CardKey::Crew]);

        $result = $this->draw($a115, self::AI);

        self::assertSame('finished', $result->transition);
        self::assertSame(Zone::Deck, $this->zoneOf($top));
        self::assertSame([], self::named($result->notifications, 'cardsRemoved'));
    }

    // ---- A105・A122: 山札から 1 枚 ----

    public function testA105TheAiDocksTheFirstEarthCardCountingFromTheTopAndShuffles(): void
    {
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::AI);
        [$solar, $crew, $flag] = $this->deck(self::AI, [CardKey::TornMap, CardKey::Crew, CardKey::Flag]);

        $result = $this->draw($a105, self::AI);

        self::assertSame('finished', $result->transition);
        self::assertSame(Zone::Dock, $this->zoneOf($crew), '山札の上から数えて最初の[地球]');
        self::assertSame(Zone::Deck, $this->zoneOf($flag));
        self::assertSame(Zone::Deck, $this->zoneOf($solar));
        self::assertCount(1, self::named($result->notifications, 'deckShuffled'));
        self::assertCount(1, self::named($result->notifications, 'cardDocked'));
    }

    public function testA105TheAiStillShufflesWithoutAnEarthCardNo8(): void
    {
        $a105 = $this->mk(CardKey::MagicHand, Zone::Prep, self::AI);
        $this->deck(self::AI, [CardKey::TornMap]);

        $result = $this->draw($a105, self::AI);

        self::assertSame('finished', $result->transition);
        self::assertCount(1, self::named($result->notifications, 'deckShuffled'));
        self::assertSame(0, $this->cards->count(Zone::Dock, self::AI));
    }

    public function testA122TheAiDocksTheTopCardAndShuffles(): void
    {
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::AI);
        [$top, $second] = $this->deck(self::AI, [CardKey::Crew, CardKey::Flag]);

        $result = $this->draw($a122, self::AI);

        self::assertSame('finished', $result->transition);
        self::assertSame(Zone::Dock, $this->zoneOf($top), '山札の一番上');
        self::assertSame(Zone::Deck, $this->zoneOf($second));
        self::assertCount(1, self::named($result->notifications, 'deckShuffled'));
    }

    // ---- A109・A114: AI-FREE ----

    public function testA109TheAiGainsTheRightmostCardOfTheHighestRowOfCostSixOrLessToTheDeckTop(): void
    {
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::AI);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->mk(CardKey::TornMap, Zone::Row, 6, 5);
        $target = $this->mk(CardKey::TornMap, Zone::Row, 6, 2);
        $this->mk(CardKey::TornMap, Zone::Row, 8, 0); // コスト 6 を超える
        $this->deck(self::AI, [CardKey::Flag]);

        $this->removal->remove(self::AI, $a109, 'Test');
        $result = $this->runner->drain();

        self::assertSame('finished', $result->transition);
        self::assertNull($result->playerId);
        self::assertSame($target->id, $this->cards->peekTop(Zone::Deck, self::AI, 1)[0]->id);
        $gained = self::named($result->notifications, 'cardAcquired');
        self::assertCount(1, $gained);
        self::assertSame(2, $gained[0]->args['slot']);
        self::assertSame('deckTop', $gained[0]->args['to']);
        self::assertSame(Zone::Void, $this->zoneOf($a109));
    }

    public function testA109TheAiTakesTheTopOfTheHighestSupplyPileWhenItsTierHasNoRowCard(): void
    {
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Prep, self::AI);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->mk(CardKey::Crew, Zone::ExploreDeck, 4, 0);
        $top = $this->mk(CardKey::StarterShip, Zone::ExploreDeck, 4, 1);

        $this->removal->remove(self::AI, $a109, 'Test');
        $result = $this->runner->drain();

        self::assertSame('finished', $result->transition);
        self::assertSame($top->id, $this->cards->peekTop(Zone::Deck, self::AI, 1)[0]->id);
        self::assertSame('deck', self::named($result->notifications, 'cardAcquired')[0]->args['from']);
    }

    public function testA114TheAiGainsOnlyUpToCostFourAndItsOnGainRunsToo(): void
    {
        // 整備 → 整備時（コスト 4 以下の最も高い段）→ 獲得時（107 の AI-RIG: 準備場の最後のカードを除外）。AI は選択の状態に入らない
        $a114 = $this->mk(CardKey::WeaversTear, Zone::Prep, self::AI, 0);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Row, 2, 0);
        $this->mk(CardKey::TornMap, Zone::Row, 6, 0); // 候補外
        $this->mk(CardKey::Crew, Zone::Prep, self::AI, 1);
        $last = $this->mk(CardKey::StarterShip, Zone::Prep, self::AI, 2);

        $notifications = $this->dock->dock(self::AI, [$a114]);
        $result = $this->runner->drain();

        self::assertSame('finished', $result->transition);
        self::assertSame(Zone::Deck, $this->zoneOf($camp));
        self::assertSame(Zone::Void, $this->zoneOf($last), '獲得したコロニーキャンプの獲得時で、最後に準備したカードを除外');
        self::assertCount(1, self::named($notifications, 'cardDocked'));
        self::assertFalse($this->acquire->hasPending());
    }

    public function testA114WithNothingToGainDoesNothing(): void
    {
        $a114 = $this->mk(CardKey::WeaversTear, Zone::Prep, self::AI);
        $this->mk(CardKey::TornMap, Zone::Row, 6, 0);

        $this->dock->dock(self::AI, [$a114]);
        $result = $this->runner->drain();

        self::assertSame('finished', $result->transition);
        self::assertSame([], $result->notifications);
    }

    // ---- 入れ子・人との並び ----

    public function testA122DockingAnA114NestsItsOnDockForTheAi(): void
    {
        // A122（山札の一番上を整備）が A114 を整備 → 整備時で獲得して山札の上（山札のシャッフルより後）
        $a122 = $this->mk(CardKey::AutoMaintenanceBot, Zone::Prep, self::AI);
        $this->deck(self::AI, [CardKey::WeaversTear, CardKey::Flag]);
        $row = $this->mk(CardKey::TornMap, Zone::Row, 4, 0);

        $result = $this->draw($a122, self::AI);

        self::assertSame('finished', $result->transition);
        self::assertSame(Zone::Deck, $this->zoneOf($row), '整備時の獲得');
        self::assertSame($row->id, $this->cards->peekTop(Zone::Deck, self::AI, 1)[0]->id);
        self::assertSame(1, $this->cards->count(Zone::Dock, self::AI));
    }

    public function testAHumanWaitingBehindTheAiStillGetsItsOwnRequest(): void
    {
        $aiCard = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::AI);
        $humanCard = $this->mk(CardKey::DrowsySecondHand, Zone::Prep, self::A);
        $this->deck(self::AI, [CardKey::Flag]);
        $this->deck(self::A, [CardKey::Crew]);
        $this->runner->enqueueEffect(self::AI, $aiCard, Trigger::Draw, 0);
        $this->runner->enqueueEffect(self::A, $humanCard, Trigger::Draw, 0);

        $result = $this->runner->drain();

        self::assertSame('effect', $result->transition);
        self::assertSame(self::A, $result->playerId);
        self::assertSame([self::A], $this->runner->waitingPlayers());
        self::assertCount(1, self::named($result->notifications, 'deckLooked'), 'AI のぶんは、その場で解決した');
    }
}
