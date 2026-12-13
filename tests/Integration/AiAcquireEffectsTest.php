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
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\ReturnPhase;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 2 人用の AI が、獲得時の効果で選択を求められる場面（仕様書 020 §4-3・§6-1・エッジケース E-12・E-13。裁定 Q636）を、実 DB で動かす。
 * 席順は [人 A, 人 B, AI]。AI は人の選択の状態（45〜47・51）に入らず、アクティブにもならない（結果の playerId は null）。
 * 期待値は §4-3 の表と Q636 の文面から導く（実装に合わせない）。カード名の横の番号は改訂版のカード番号。
 */
final class AiAcquireEffectsTest extends DatabaseTestCase
{
    private const A = 2330001;
    private const B = 2330002;
    private const AI = AiSeat::ID;

    private AcquirePhase $acquire;
    private ReturnPhase $return;

    protected function setUp(): void
    {
        parent::setUp();
        $ai = new AiRepository($this->db, static fn(): bool => true);
        $this->players = new PlayerValues($this->db);
        $this->addPlayers([self::A, self::B]);
        $ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);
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
        $this->return = new ReturnPhase($this->cards, $this->players, $this->globals, $name);
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * 獲得したカードの獲得時効果を、解決待ちに積む（探査で獲得した直後の状態）。
     */
    private function gained(CardKey $key, int $playerId): Card
    {
        $card = $this->mk($key, Zone::Acquired, $playerId);
        $this->acquire->enqueue($card->id, $playerId);
        return $card;
    }

    /**
     * @param list<Notification> $notes
     * @return list<Notification>
     */
    private static function named(array $notes, string $name): array
    {
        return array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === $name));
    }

    // ---- 107 コロニーキャンプ: AI-RIG ----

    public function testCard107TheAiExcludesTheLastPreparedCardQ636(): void
    {
        $first = $this->mk(CardKey::Crew, Zone::Prep, self::AI, 0);
        $last = $this->mk(CardKey::StarterShip, Zone::Prep, self::AI, 2);
        $middle = $this->mk(CardKey::Flag, Zone::Prep, self::AI, 1);
        $this->gained(CardKey::ColonyCamp, self::AI);

        $result = $this->acquire->next();

        self::assertSame('finished', $result->transition, '45 には出ず、その場で解決して続ける');
        self::assertNull($result->playerId);
        self::assertSame(Zone::Void, $this->cards->get($last->id)->zone, '最後に準備したカード（card_order が最大）を除外');
        self::assertSame(Zone::Prep, $this->cards->get($first->id)->zone);
        self::assertSame(Zone::Prep, $this->cards->get($middle->id)->zone);
        $removed = self::named($result->notifications, 'cardsRemoved');
        self::assertCount(1, $removed, '人と同じ経路（excludePrepRequired）の通知');
        self::assertSame(self::AI, $removed[0]->args['player_id']);
        self::assertFalse($this->acquire->hasPending());
    }

    public function testCard107TheAiExcludesASidewaysLastPreparedCardToo(): void
    {
        $this->mk(CardKey::Crew, Zone::Prep, self::AI, 0);
        $last = $this->mk(CardKey::StarterShip, Zone::Prep, self::AI, 1);
        $this->cards->setSideways($last, true);
        $this->gained(CardKey::ColonyCamp, self::AI);

        $this->acquire->next();

        self::assertSame(Zone::Void, $this->cards->get($last->id)->zone);
    }

    public function testCard107WithAnEmptyRigTheAiDoesNothingE12(): void
    {
        $this->gained(CardKey::ColonyCamp, self::AI);

        $result = $this->acquire->next();

        self::assertSame('finished', $result->transition);
        self::assertSame([], $result->notifications);
        self::assertFalse($this->acquire->hasPending());
    }

    // ---- 136 粉塵バキューマ: AI-FREE ----

    public function testCard136TheAiGainsTheRightmostCardOfTheHighestAffordableRowForFreeNo6(): void
    {
        $this->mk(CardKey::Crew, Zone::Row, 2, 0);
        $this->mk(CardKey::Crew, Zone::Row, 4, 5);
        $target = $this->mk(CardKey::StarterShip, Zone::Row, 4, 2);
        $this->mk(CardKey::Crew, Zone::Row, 8, 0); // コスト 4 を超える（候補に入らない）
        $this->gained(CardKey::DustVacuum, self::AI);

        $result = $this->acquire->next();

        self::assertSame('finished', $result->transition);
        self::assertNull($result->playerId);
        self::assertSame(Zone::Acquired, $this->cards->get($target->id)->zone);
        self::assertSame(self::AI, $this->cards->get($target->id)->locationArg);
        $gained = self::named($result->notifications, 'cardAcquired');
        self::assertCount(1, $gained);
        self::assertTrue($gained[0]->args['free']);
        self::assertSame(2, $gained[0]->args['slot']);
        self::assertSame(self::AI, $gained[0]->args['player_id']);
        self::assertNull($this->globals->exploreState(), 'AI の探査の 1 枚には数えない');
    }

    public function testCard136TheAiTakesTheTopOfTheHighestSupplyPileWhenItsTierHasNoRowCardNo6(): void
    {
        $this->mk(CardKey::Crew, Zone::Row, 2, 0);
        $this->mk(CardKey::Crew, Zone::ExploreDeck, 2, 1);
        $top = $this->mk(CardKey::StarterShip, Zone::ExploreDeck, 4, 1);
        $this->gained(CardKey::DustVacuum, self::AI);

        $result = $this->acquire->next();

        self::assertSame('finished', $result->transition);
        self::assertSame(Zone::Acquired, $this->cards->get($top->id)->zone);
        self::assertSame('deck', self::named($result->notifications, 'cardAcquired')[0]->args['from']);
    }

    public function testCard136TheAiResolvesTheOnGainEffectOfTheFreeCardToo(): void
    {
        // Q004: 獲得したカードの獲得時も解決する。コスト 4 のコロニーキャンプを無料で得ると、その 107 で準備場の最後のカードを除外
        $this->mk(CardKey::Crew, Zone::Prep, self::AI, 0);
        $last = $this->mk(CardKey::StarterShip, Zone::Prep, self::AI, 1);
        $this->mk(CardKey::ColonyCamp, Zone::Row, 4, 0);
        $this->gained(CardKey::DustVacuum, self::AI);

        $result = $this->acquire->next();

        self::assertSame('finished', $result->transition);
        self::assertSame(Zone::Void, $this->cards->get($last->id)->zone);
        self::assertCount(1, self::named($result->notifications, 'cardAcquired'));
        self::assertCount(1, self::named($result->notifications, 'cardsRemoved'));
        self::assertFalse($this->acquire->hasPending());
    }

    public function testCard136TheAiDoesNothingWithoutCandidatesE13(): void
    {
        $this->mk(CardKey::Crew, Zone::Row, 8, 0); // コスト 4 を超える
        $this->gained(CardKey::DustVacuum, self::AI);

        $result = $this->acquire->next();

        self::assertSame('finished', $result->transition);
        self::assertSame([], $result->notifications);
        self::assertFalse($this->acquire->hasPending());
    }

    // ---- 155 ブラックホール発生機: 0 枚 ----

    public function testCard155TheAiExcludesZeroCardsFromItsDeckNo18(): void
    {
        $this->mk(CardKey::Crew, Zone::Deck, self::AI, 1);
        $this->mk(CardKey::Flag, Zone::Prep, self::AI, 0);
        $this->gained(CardKey::BlackHoleGenerator, self::AI);
        $before = $this->cards->count(Zone::Deck, self::AI) + $this->cards->count(Zone::Prep, self::AI);

        $result = $this->acquire->next();

        self::assertSame('finished', $result->transition, '47 には出ない');
        self::assertNull($result->playerId);
        self::assertSame([], self::named($result->notifications, 'cardsRemoved'));
        self::assertSame($before, $this->cards->count(Zone::Deck, self::AI) + $this->cards->count(Zone::Prep, self::AI));
        self::assertFalse($this->acquire->hasPending());
    }

    // ---- 人との並び ----

    public function testAHumanWaitingBehindTheAiStillGetsItsOwnChoiceState(): void
    {
        $this->mk(CardKey::Crew, Zone::Prep, self::AI, 0);
        $this->mk(CardKey::Crew, Zone::Prep, self::A, 0);
        $this->gained(CardKey::ColonyCamp, self::AI);
        $humanCamp = $this->gained(CardKey::ColonyCamp, self::A);

        $result = $this->acquire->next();

        self::assertSame('exclude', $result->transition, '人の 107 は 45 へ');
        self::assertSame(self::A, $result->playerId);
        self::assertCount(1, self::named($result->notifications, 'cardsRemoved'), 'その前に AI のぶんが解決されている');
        self::assertSame($humanCamp->id, $this->acquire->current()['card_id'] ?? null);
    }

    // ---- 158 厄除けのお守り（状態 50） ----

    private function amulet(CardKey $face, int $holder): void
    {
        $this->mk($face, Zone::Amulet, $holder);
    }

    /**
     * @param array<int, int> $outputs
     */
    private function outputs(array $outputs): void
    {
        $this->globals->setExploreOrder(array_keys($outputs));
        foreach ($outputs as $id => $output) {
            $this->players->setExploreOutput($id, $output);
        }
    }

    public function testCard158TheAiReceivingTheWardCharmDoesNotUseTheOptionalExcludeQ636(): void
    {
        $this->amulet(CardKey::WardCharm, self::A);
        $this->mk(CardKey::Crew, Zone::Prep, self::AI, 0);
        $this->outputs([self::A => 5, self::B => 6, self::AI => 2]);

        $step = $this->return->moveCharmStep([self::A, self::B, self::AI]);

        self::assertSame('next', $step->transition, '51 に入らず先へ進む');
        self::assertNull($step->playerId);
        self::assertSame(self::AI, $this->cards->amuletHolders()[0] ?? null, 'お守りは AI が受け取る');
        self::assertSame(1, $this->cards->count(Zone::Prep, self::AI), '何も除外しない');
        self::assertCount(1, self::named($step->notifications, 'amuletMoved'));
    }

    public function testCard158AHumanReceivingTheWardCharmStillGetsTheExcludeState(): void
    {
        $this->amulet(CardKey::WardCharm, self::AI);
        $this->mk(CardKey::Crew, Zone::Prep, self::A, 0);
        $this->outputs([self::AI => 5, self::B => 6, self::A => 2]);

        $step = $this->return->moveCharmStep([self::A, self::B, self::AI]);

        self::assertSame('exclude', $step->transition);
        self::assertSame(self::A, $step->playerId);
    }

    public function testCard158TheAiKeepingTheWardCharmDoesNotUseItEither(): void
    {
        $this->amulet(CardKey::WardCharm, self::AI);
        $this->mk(CardKey::Crew, Zone::Prep, self::AI, 0);
        $this->outputs([self::A => 5, self::B => 6, self::AI => 2]);

        $step = $this->return->moveCharmStep([self::A, self::B, self::AI]);

        self::assertSame('next', $step->transition, '持ち主が変わらなくても（001 §11 No.10）AI は使わない');
    }

    public function testTheSafeVoyageCharmHasNoChoiceForTheAi(): void
    {
        $this->amulet(CardKey::SafeVoyageCharm, self::A);
        $this->outputs([self::A => 5, self::B => 6, self::AI => 2]);

        self::assertSame('next', $this->return->moveCharmStep([self::A, self::B, self::AI])->transition);
    }
}
