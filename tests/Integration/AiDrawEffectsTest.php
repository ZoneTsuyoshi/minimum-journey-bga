<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\AiRepository;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\ResolveEntryRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\DrawResolver;
use Bga\Games\MinimumJourney\Flow\DrawStep;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 2 人用の AI が、ドロー時の効果で選択を求められる場面（仕様書 020 §4-3・§4-4・§3-5、エッジケース E-7・E-14〜E-16。
 * 裁定 Q636・Q637・Q830）を、実 DB の DrawResolver で動かす。席順は [人 A, 人 B, AI]。
 *
 * 期待値は §4-3 の表と Q636 の文面から導く（実装に合わせない）。AI はアクティブにならず、割り込みの遷移にも入らない。
 * カード名の横の番号は改訂版のカード番号（CardKey の typeId とは別）。
 */
final class AiDrawEffectsTest extends DatabaseTestCase
{
    private const A = 2310001;
    private const B = 2310002;
    private const AI = AiSeat::ID;

    /** @var list<int> */
    private array $seats = [];
    private DrawResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $ai = new AiRepository($this->db, static fn(): bool => true);
        $this->players = new PlayerValues($this->db);
        $this->addPlayers([self::A, self::B]);
        $ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);
        $this->globals->setRoundNo(2);
        $this->table([self::A, self::B, self::AI], self::A);
    }

    /**
     * @param list<int> $seats
     */
    private function table(array $seats, int $amulet): void
    {
        $this->seats = $seats;
        foreach ($this->cards->list(Zone::Amulet) as $card) {
            $this->cards->move($card, Zone::Void, 0);
        }
        $this->cards->create(CardKey::SafeVoyageCharm->typeId(), 0, Zone::Amulet, $amulet);
        $this->resolver = new DrawResolver(
            $this->cards,
            $this->players,
            $this->globals,
            new ResolveEntryRepository($this->db),
            new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $this->seats),
            static fn(int $id): string => $id === AiSeat::ID ? 'AI' : 'P' . $id,
            fn(): array => $this->seats,
        );
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * 山札を作る（先頭が一番上）。足りない分は国旗で埋める。
     *
     * @param list<CardKey> $top
     * @return list<Card> 上から順
     */
    private function deck(int $playerId, array $top = [], int $total = 6): array
    {
        $keys = array_pad($top, max($total, count($top)), CardKey::Flag);
        $cards = [];
        foreach ($keys as $i => $key) {
            $cards[] = $this->mk($key, Zone::Deck, $playerId, count($keys) - $i);
        }
        return $cards;
    }

    /**
     * @return list<int> 山札の上から順のカード ID
     */
    private function deckIds(int $playerId): array
    {
        return array_map(static fn(Card $c): int => $c->id, $this->cards->peekTop(Zone::Deck, $playerId, 100));
    }

    private function drawn(int $playerId, CardKey $key, int $order = 5): Card
    {
        return $this->mk($key, Zone::Prep, $playerId, $order);
    }

    private function row(CardKey $key, int $cost, int $slot): Card
    {
        return $this->mk($key, Zone::Row, $cost, $slot);
    }

    /**
     * 解決を最後まで進める。AI がアクティブになる・AI の割り込みに入る場合は失敗にする。
     * 割り込みには無難な既定（人は戻さない・使わない・入れ替えない・予約しない）で答える。
     *
     * @param array<int, Card> $drawn
     * @return array{transitions: list<string|null>, notes: list<Notification>, steps: list<DrawStep>}
     */
    private function resolve(array $drawn): array
    {
        $this->resolver->enqueue($drawn);
        $transitions = [];
        $notes = [];
        $steps = [];
        for ($i = 0; $i < 30; $i++) {
            $step = $this->resolver->advance();
            $steps[] = $step;
            array_push($notes, ...$step->notifications);
            $transitions[] = $step->transition;
            self::assertNotSame(self::AI, $step->activePlayer, 'AI はアクティブにならない');
            switch ($step->transition) {
                case 'done':
                    return ['transitions' => $transitions, 'notes' => $notes, 'steps' => $steps];
                case 'pod':
                    self::assertNotContains(self::AI, $this->resolver->podTargetPlayers(), 'AI は 145 の「他の人」から外れる');
                    foreach ($this->resolver->podTargetPlayers() as $playerId) {
                        array_push($notes, ...$this->resolver->decideReturn($playerId, false)->notifications);
                    }
                    break;
                case 'wormhole':
                    $owner = $this->resolver->wormholeOwner();
                    self::assertNotNull($owner);
                    self::assertNotSame(self::AI, $owner, 'AI は 138 の割り込みに入らない');
                    array_push($notes, ...$this->resolver->wormhole($owner, null)->notifications);
                    break;
                case 'laser':
                    $owner = $this->resolver->laserOwner();
                    self::assertNotSame(self::AI, $owner, 'AI は 108 の割り込みに入らない');
                    self::assertNotNull($owner);
                    array_push($notes, ...$this->resolver->zombieLaser($owner)->notifications);
                    break;
                case 'copy':
                    $owner = $this->resolver->copyOwner();
                    self::assertNotNull($owner);
                    self::assertNotSame(self::AI, $owner, 'AI は 111 の割り込みに入らない');
                    array_push($notes, ...$this->resolver->skipCopy($owner)->notifications);
                    break;
                case 'simul':
                    $requests = $this->resolver->simulRequests();
                    self::assertArrayNotHasKey(self::AI, $requests, 'AI は同時選択（35）を待たない');
                    foreach (array_keys($requests) as $playerId) {
                        array_push($notes, ...$this->resolver->simulZombie($playerId)->notifications);
                    }
                    break;
                default:
                    self::fail('unexpected transition: ' . var_export($step->transition, true));
            }
        }
        self::fail('resolver did not finish');
    }

    /**
     * @param list<Notification> $notes
     * @return list<Notification>
     */
    private static function named(array $notes, string $name): array
    {
        return array_values(array_filter($notes, static fn(Notification $n): bool => $n->name === $name));
    }

    // ---- 強制の効果（§4-3）: 105・110・152 ----

    public function testCard105TheAiKeepsTheTwoSeenCardsInTheSeenOrderNoQuestionNo7(): void
    {
        $deck = $this->deck(self::AI, [CardKey::Crew, CardKey::StarterShip]);
        $before = $this->deckIds(self::AI);
        $arm = $this->drawn(self::AI, CardKey::RobotArm);

        $result = $this->resolve([self::AI => $arm]);

        self::assertSame($before, $this->deckIds(self::AI), '見た順のまま戻す（並べ替えない）');
        self::assertSame([$deck[0]->id, $deck[1]->id], array_slice($this->deckIds(self::AI), 0, 2));
        self::assertNotContains('simul', $result['transitions'], 'AI のぶんは待たずに解決する');
        $looked = self::named($result['notes'], 'deckLooked');
        self::assertCount(1, $looked, '人と同じ経路（DrawEffects::apply）の通知');
        self::assertSame(self::AI, $looked[0]->args['player_id']);
        self::assertSame(2, $looked[0]->args['count']);
    }

    public function testCard110TheAiPutsTheSeenCardOnTopNoQuestionNo7(): void
    {
        $this->deck(self::AI, [CardKey::Crew, CardKey::StarterShip]);
        $before = $this->deckIds(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::LeanDevManual)]);

        self::assertSame($before, $this->deckIds(self::AI), '上に置く（動かさない）');
        self::assertNotContains('simul', $result['transitions']);
    }

    public function testCard152TheAiKeepsTheFirstSeenCardOnTopAndPutsTheSecondOnTheBottomNoQuestionNo7(): void
    {
        $deck = $this->deck(self::AI, [CardKey::Crew, CardKey::StarterShip]);
        $first = $deck[0]->id;
        $second = $deck[1]->id;

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::ScalesOfFate)]);

        $ids = $this->deckIds(self::AI);
        self::assertSame($first, $ids[0], '1 枚目は上のまま');
        self::assertSame($second, $ids[count($ids) - 1], '2 枚目は山札の下');
        self::assertNotContains('simul', $result['transitions']);
    }

    public function testCard105WithOneCardLeftChangesNothing(): void
    {
        $this->deck(self::AI, [CardKey::Crew], 1);
        $before = $this->deckIds(self::AI);

        $this->resolve([self::AI => $this->drawn(self::AI, CardKey::RobotArm)]);

        self::assertSame($before, $this->deckIds(self::AI), '1 枚以下は並びの選択の余地がない');
    }

    public function testCard105ForTheAiResolvesWhileAHumanStillWaitsInTheSimultaneousState(): void
    {
        // 人 A が 105 の同時選択を待つ間も、AI のぶん（110）はもう解決されている
        $deckA = $this->deck(self::A, [CardKey::Crew, CardKey::StarterShip]);
        $deckAi = $this->deck(self::AI, [CardKey::Crew, CardKey::StarterShip]);
        $this->resolver->enqueue([self::A => $this->drawn(self::A, CardKey::RobotArm), self::AI => $this->drawn(self::AI, CardKey::ScalesOfFate)]);

        $step = $this->resolver->advance();

        self::assertSame('simul', $step->transition);
        self::assertSame([self::A], array_keys($this->resolver->simulRequests()), '待つのは人だけ');
        $ids = $this->deckIds(self::AI);
        self::assertSame($deckAi[1]->id, $ids[count($ids) - 1], 'AI の 152 は待たずに解決済み');
        self::assertSame($deckA[0]->id, $this->deckIds(self::A)[0]);
    }

    // ---- 108: AI-LOCK（No.6） ----

    public function testCard108TheAiReservesTheRightmostCardOfTheHighestRowAndNeverWaitsNoQuestionNo6(): void
    {
        $this->row(CardKey::Crew, 2, 0);
        $this->row(CardKey::Crew, 6, 3);
        $low = $this->row(CardKey::Crew, 8, 4);
        $target = $this->row(CardKey::Crew, 8, 1);
        $this->row(CardKey::Crew, 4, 0);
        $this->deck(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::LaserSight)]);

        self::assertSame(['player_id' => self::AI, 'card_id' => $target->id], $this->globals->lockedCard());
        self::assertNotSame($low->id, $this->globals->lockedCard()['card_id'] ?? 0);
        self::assertNotContains('laser', $result['transitions']);
        $locked = self::named($result['notes'], 'laserSightLocked');
        self::assertCount(1, $locked, '人と同じ経路（chooseLockedCard）の通知');
        self::assertSame(self::AI, $locked[0]->args['player_id']);
        self::assertSame($target->id, $locked[0]->args['card']['id']);
    }

    public function testCard108TheAiDoesNothingWithAnEmptyRow(): void
    {
        $this->deck(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::LaserSight)]);

        self::assertNull($this->globals->lockedCard());
        self::assertSame([], self::named($result['notes'], 'laserSightLocked'));
        self::assertSame('done', end($result['transitions']));
    }

    public function testCard108TheAiDoesNotChooseUnknownOrAPileTop(): void
    {
        $this->mk(CardKey::Unknown, Zone::Row, 10, 0); // 未確認帯域（列の候補に入らない）
        $this->mk(CardKey::Crew, Zone::ExploreDeck, 8, 0);
        $only = $this->row(CardKey::Crew, 2, 0);
        $this->deck(self::AI);

        $this->resolve([self::AI => $this->drawn(self::AI, CardKey::LaserSight)]);

        self::assertSame($only->id, $this->globals->lockedCard()['card_id'] ?? null);
    }

    // ---- 任意の効果は使わない（Q636・No.8・E-14） ----

    public function testCard109TheAiDoesNotReturnThePreviousCard(): void
    {
        $this->deck(self::AI);
        $this->drawn(self::AI, CardKey::Crew, 1); // 直前のカード
        $prepBefore = $this->cards->count(Zone::Prep, self::AI);
        $deckBefore = $this->deckIds(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::FickleDrill, 2)]);

        self::assertSame($prepBefore + 1, $this->cards->count(Zone::Prep, self::AI), '直前のカードも、引いた 109 も準備場に残る');
        self::assertSame($deckBefore, $this->deckIds(self::AI));
        self::assertSame([], self::named($result['notes'], 'cardReturned'));
        self::assertSame([], self::named($result['notes'], 'deckShuffled'));
        self::assertNotContains('simul', $result['transitions']);
    }

    public function testCard112TheAiDoesNotRedrawEarthCards(): void
    {
        $this->deck(self::AI);
        $this->drawn(self::AI, CardKey::Flag, 1); // 地球のカード
        $deckBefore = $this->deckIds(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::Recycler, 2)]);

        self::assertSame($deckBefore, $this->deckIds(self::AI));
        self::assertSame([], self::named($result['notes'], 'cardReturned'));
        self::assertNotContains('simul', $result['transitions']);
    }

    public function testCard111TheAiDoesNotChooseACopySource(): void
    {
        $this->row(CardKey::LaserSight, 4, 0); // 太陽系・天の川のカードで、ドロー時の効果を持つ（コピー元の候補）
        $this->row(CardKey::FuelOverflow, 6, 0);
        $this->deck(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::ObservationSatellite)]);

        self::assertNotContains('copy', $result['transitions']);
        self::assertSame([], self::named($result['notes'], 'copySourceChosen'));
        self::assertNull($this->globals->lockedCard(), 'コピーして 108 を借りることもない');
    }

    /**
     * @return array<string, array{CardKey}>
     */
    public static function searchManuals(): array
    {
        return [
            '120 太陽系探査マニュアル' => [CardKey::SolarSurveyManual],
            '137 天の川探査マニュアル' => [CardKey::MilkyWaySurveyManual],
            '149 宇宙探査マニュアル' => [CardKey::CosmicSurveyManual],
        ];
    }

    #[DataProvider('searchManuals')]
    public function testExplorationManualsTheAiDoesNotSearchOrShuffleItsDeckNo8(CardKey $manual): void
    {
        $this->deck(self::AI, [CardKey::Crew, CardKey::StarterShip, CardKey::Flag, CardKey::Microsatellite]);
        $before = $this->deckIds(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, $manual)]);

        self::assertSame($before, $this->deckIds(self::AI), '山札を見ないのでシャッフルもしない');
        self::assertSame([], self::named($result['notes'], 'deckShuffled'));
        self::assertSame([], self::named($result['notes'], 'deckLooked'));
        self::assertNotContains('simul', $result['transitions']);
    }

    #[DataProvider('searchManuals')]
    public function testExplorationManualsTheAiDoesNotShuffleEvenWithoutCandidates(CardKey $manual): void
    {
        // 候補が 0 枚でも、人ならシャッフルだけ行う（001 Q-28）。AI は任意の効果の全体を使わないので、それもしない
        $this->deck(self::AI, [CardKey::Flag, CardKey::Flag]);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, $manual)]);

        self::assertSame([], self::named($result['notes'], 'deckShuffled'));
    }

    public function testCard138TheAiDoesNotRevealTheTopOfItsDeckOrSwapE14(): void
    {
        $deck = $this->deck(self::AI, [CardKey::Microsatellite]); // コスト 4 らしいカードを山の上に
        $this->row(CardKey::Microsatellite, 4, 0);
        $rowIdsBefore = $this->ids(Zone::Row, 4);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::PocketWormhole)]);

        self::assertNotContains('wormhole', $result['transitions']);
        self::assertSame([], self::named($result['notes'], 'wormholeRevealed'), '山札の上も公開しない');
        self::assertSame([], self::named($result['notes'], 'wormholeSwapped'));
        self::assertSame($rowIdsBefore, $this->ids(Zone::Row, 4));
        self::assertSame($deck[0]->id, $this->deckIds(self::AI)[0]);
    }

    // ---- 145（§4-3・§4-4。D-4・E-15・E-16） ----

    public function testCard145WhenAHumanHoldsItTheAiIsNotAnOtherPlayerAndDoesNotRedrawE15(): void
    {
        $this->deck(self::A);
        $this->deck(self::B);
        $this->deck(self::AI);
        $pod = $this->drawn(self::A, CardKey::RunawayTeleportPod);
        $b = $this->drawn(self::B, CardKey::Crew);
        $ai = $this->drawn(self::AI, CardKey::Crew);

        $this->resolver->enqueue([self::A => $pod, self::B => $b, self::AI => $ai]);
        $step = $this->resolver->advance();

        self::assertSame('pod', $step->transition);
        self::assertSame([self::B], $this->resolver->podTargetPlayers(), '決める「他の人」は人 1 人だけ');
        self::assertSame(self::A, $this->resolver->podOwner());
        foreach ([self::B] as $playerId) {
            $this->resolver->decideReturn($playerId, true);
        }
        $done = $this->resolver->advance();
        self::assertSame('done', $done->transition);
        self::assertSame([], array_filter($done->notifications, static fn(Notification $n): bool => ($n->args['player_id'] ?? null) === self::AI && $n->name !== 'countersUpdate'), 'AI のぶんの通知はない');
        self::assertSame(Zone::Prep, $this->cards->get($ai->id)->zone, 'AI が引いたカードは準備場に残る');
    }

    public function testCard145WhenOnlyTheAiDrewAnotherCardNobodyIsAskedE15(): void
    {
        $this->table([self::A, self::AI], self::A);
        $this->deck(self::A);
        $this->deck(self::AI);

        $result = $this->resolve([self::A => $this->drawn(self::A, CardKey::RunawayTeleportPod), self::AI => $this->drawn(self::AI, CardKey::Crew)]);

        self::assertNotContains('pod', $result['transitions'], '対象の人がいなければ割り込みに入らない');
    }

    public function testCard145WhenTheAiHoldsItBothHumansDecideNormallyE16(): void
    {
        $this->table([self::A, self::B, self::AI], self::AI);
        $this->deck(self::A);
        $this->deck(self::B);
        $this->deck(self::AI);
        $a = $this->drawn(self::A, CardKey::Crew);
        $b = $this->drawn(self::B, CardKey::StarterShip);
        $pod = $this->drawn(self::AI, CardKey::RunawayTeleportPod);

        $this->resolver->enqueue([self::A => $a, self::B => $b, self::AI => $pod]);
        $step = $this->resolver->advance();

        self::assertSame('pod', $step->transition);
        self::assertNull($step->activePlayer, '待つ状態では人だけをアクティブにする（AI はアクティブにしない）');
        self::assertSame([self::A, self::B], $this->resolver->podTargetPlayers());
        self::assertSame(self::AI, $this->resolver->podOwner());
        $this->resolver->decideReturn(self::A, true);
        $this->resolver->decideReturn(self::B, false);
        $done = $this->resolver->advance();

        self::assertSame('done', $done->transition);
        self::assertSame(Zone::Prep, $this->cards->get($b->id)->zone, '戻さなかった人のカードは準備場に残る');
        self::assertNotSame($a->id, $this->cards->list(Zone::Prep, self::A)[0]->id ?? 0, '戻した人は引き直した');
        self::assertSame(Zone::Prep, $this->cards->get($pod->id)->zone, 'AI の 145 自身は準備場のまま');
    }

    // ---- 人の効果が AI に作用する場面（§4-4） ----

    public function testCard140And153AiHoldingAJammerStopsTheHumansEffectsLikeAnyPlayerR5(): void
    {
        // 140 は乙女座銀河団以外の他の人の効果を止める。持ち主が AI でも人と同じ（5A の解決の行に AI を含めるだけ）
        $this->table([self::A, self::B, self::AI], self::AI);
        $this->deck(self::A);
        $this->deck(self::B);
        $this->deck(self::AI);
        $this->row(CardKey::Crew, 4, 0);
        $result = $this->resolve([
            self::AI => $this->drawn(self::AI, CardKey::SignalJammer),
            self::A => $this->drawn(self::A, CardKey::LaserSight),
        ]);

        $suppressed = self::named($result['notes'], 'effectSuppressed');
        self::assertCount(1, $suppressed);
        self::assertSame(self::A, $suppressed[0]->args['player_id']);
        self::assertNull($this->globals->lockedCard(), '止められた 108 は予約しない');
    }

    public function testCard154TheAiHoldingTheBigBangSeedRecordsForceDrawForEveryone(): void
    {
        $this->deck(self::AI);

        $this->resolve([self::AI => $this->drawn(self::AI, CardKey::BigBangSeed)]);

        self::assertTrue($this->globals->nextChoiceRecords()['forceDraw'], '強制が先（No.4。AI も次の準備選択で強制される）');
    }

    public function testCard127ThePreparedFinishedAiRefillsOneCardToo(): void
    {
        $this->deck(self::A);
        $this->deck(self::AI);
        $this->players->setPrepFinished(self::AI, true);
        $before = $this->cards->count(Zone::Prep, self::AI);

        $result = $this->resolve([self::A => $this->drawn(self::A, CardKey::FuelOverflow)]);

        self::assertSame($before + 1, $this->cards->count(Zone::Prep, self::AI), '準備終了している AI も 1 枚補充');
        $fuel = array_values(array_filter(self::named($result['notes'], 'cardDrawn'), static fn(Notification $n): bool => $n->args['player_id'] === self::AI));
        self::assertCount(1, $fuel);
    }

    // ---- 146 何かの部品: 借りた効果も AI の動きで解決する ----

    public function testCard146TheEffectBorrowedByTheAiIsResolvedByTheAiBehavior(): void
    {
        // 山札の上の 108 を横に置く → 108 の効果を借りる（R8）。AI は AI-LOCK で予約する
        $row = $this->row(CardKey::Crew, 6, 2);
        $this->deck(self::AI, [CardKey::LaserSight]);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::MysteryPart)]);

        self::assertSame(['player_id' => self::AI, 'card_id' => $row->id], $this->globals->lockedCard());
        self::assertNotContains('laser', $result['transitions']);
    }

    public function testCard146ABorrowedOptionalEffectIsNotUsedByTheAi(): void
    {
        $this->row(CardKey::Microsatellite, 4, 0);
        $this->deck(self::AI, [CardKey::PocketWormhole, CardKey::Microsatellite]);
        $before = $this->deckIds(self::AI);

        $result = $this->resolve([self::AI => $this->drawn(self::AI, CardKey::MysteryPart)]);

        self::assertNotContains('wormhole', $result['transitions']);
        self::assertSame([], self::named($result['notes'], 'wormholeRevealed'));
        self::assertCount(1, self::named($result['notes'], 'attachedCardDrawn'), '付加カード自体は通常どおり横に置く');
        self::assertCount(count($before) - 1, $this->cards->list(Zone::Deck, self::AI), '山札の上 1 枚は付加カードになった');
    }

    // ---- 解決の順（§3-5・E-7。Q637・Q830 の STANDARD 版） ----

    public function testE7Q830TheAiHoldingTheAmuletResolvesFirstWhen108And138ShareThePriority(): void
    {
        // 108（AI）と 138（人 A）は同じ優先度 3。AI が持ち主なら AI → 人 A → 人 B の順で、AI の 108 が先に解決する
        $this->table([self::A, self::B, self::AI], self::AI);
        $this->deck(self::A, [CardKey::Microsatellite]);
        $this->deck(self::AI);
        $this->row(CardKey::Microsatellite, 4, 0);
        $this->row(CardKey::Crew, 2, 1);
        $this->resolver->enqueue([
            self::A => $this->drawn(self::A, CardKey::PocketWormhole),
            self::AI => $this->drawn(self::AI, CardKey::LaserSight),
        ]);

        $step = $this->resolver->advance();

        self::assertSame('wormhole', $step->transition, '人 A の 138 が待ち');
        self::assertCount(1, self::named($step->notifications, 'laserSightLocked'), 'その前に AI の 108 が解決済み');
    }

    public function testE7Q830WithAHumanHoldingTheAmuletTheHumanHolderResolvesFirst(): void
    {
        $this->table([self::A, self::B, self::AI], self::A);
        $this->deck(self::A, [CardKey::Microsatellite]);
        $this->deck(self::AI);
        $this->row(CardKey::Microsatellite, 4, 0);
        $this->row(CardKey::Crew, 2, 1);
        $this->resolver->enqueue([
            self::A => $this->drawn(self::A, CardKey::PocketWormhole),
            self::AI => $this->drawn(self::AI, CardKey::LaserSight),
        ]);

        $step = $this->resolver->advance();

        self::assertSame('wormhole', $step->transition);
        self::assertSame([], self::named($step->notifications, 'laserSightLocked'), '人 A（持ち主）の 138 が先で、AI の 108 は後');
        $this->resolver->wormhole(self::A, null);
        $next = $this->resolver->advance();
        self::assertCount(1, self::named($next->notifications, 'laserSightLocked'));
    }
}
