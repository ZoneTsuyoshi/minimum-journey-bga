<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\ResolveEntryRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\DrawResolver;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 改訂版の Q&A の裁定から起こす、ドロー時の解決のテスト（018 §13-4、対応表は docs/development/revised-rulings-coverage.md）。
 * 既存の `DrawResolverTest` が押さえていない裁定だけを、ここに足す。期待値は裁定の答えから導く。
 */
final class RevisedRulingsDrawTest extends DatabaseTestCase
{
    private const A = 2340001;
    private const B = 2340002;
    private const C = 2340003;
    private const D = 2340004;

    /** @var list<int> */
    private array $ids = [];
    private DrawResolver $resolver;

    private function table(int $count): void
    {
        $this->ids = array_slice([self::A, self::B, self::C, self::D], 0, $count);
        $this->addPlayers($this->ids);
        $this->globals->setRoundNo(2);
        $this->cards->create(CardKey::SafeVoyageCharm->typeId(), 0, Zone::Amulet, self::A);
        $this->resolver = new DrawResolver(
            $this->cards,
            $this->players,
            $this->globals,
            new ResolveEntryRepository($this->db),
            new ExploreOutputCalculator($this->cards, $this->globals),
            static fn(int $id): string => 'P' . $id,
            fn(): array => $this->ids,
        );
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), $key->typeId() <= 3 ? 1 : 0, $zone, $arg, $order);
    }

    /**
     * 山札を作る（先頭が一番上）。足りない分は国旗で埋める。
     *
     * @param list<CardKey> $top
     * @return list<Card>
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

    private function drawn(int $playerId, CardKey $key, int $order = 5): Card
    {
        return $this->mk($key, Zone::Prep, $playerId, $order);
    }

    /**
     * @param array<int, Card> $drawn
     * @param array<string, mixed> $answers copy: カード ID（無ければ使わない）、simul: [playerId => [action, payload]]
     * @return array{transitions: list<string|null>, notes: list<Notification>}
     */
    private function resolve(array $drawn, array $answers = []): array
    {
        $this->resolver->enqueue($drawn);
        $transitions = [];
        $notes = [];
        for ($i = 0; $i < 30; $i++) {
            $step = $this->resolver->advance();
            array_push($notes, ...$step->notifications);
            $transitions[] = $step->transition;
            switch ($step->transition) {
                case 'done':
                    return ['transitions' => $transitions, 'notes' => $notes];
                case 'copy':
                    $owner = $this->resolver->copyOwner();
                    self::assertNotNull($owner);
                    $source = $answers['copy'] ?? null;
                    $result = $source === null ? $this->resolver->skipCopy($owner) : $this->resolver->chooseCopy($owner, $source);
                    array_push($notes, ...$result->notifications);
                    break;
                case 'simul':
                    foreach (array_keys($this->resolver->simulRequests()) as $playerId) {
                        $answer = $answers['simul'][$playerId] ?? null;
                        $result = $answer === null
                            ? $this->resolver->simulZombie($playerId)
                            : $this->resolver->simulAction($playerId, $answer[0], $answer[1]);
                        array_push($notes, ...$result->notifications);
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

    /**
     * @param list<Notification> $notes
     * @return list<int>
     */
    private static function suppressedPlayers(array $notes): array
    {
        return array_map(
            static fn(Notification $n): int => (int) $n->args['player_id'],
            self::named($notes, 'effectSuppressed'),
        );
    }

    /** Q127: 気まぐれなドリルで引き直したとき、補充したカードはドリルより後に準備したカード（準備場の最後）になる */
    public function testQ127DrillReplacementIsPreparedAfterTheDrill(): void
    {
        $this->table(2);
        $this->deck(self::A);
        $this->deck(self::B);
        $crew = $this->mk(CardKey::Crew, Zone::Prep, self::A, 1);
        $drill = $this->drawn(self::A, CardKey::FickleDrill, 2);

        $this->resolve(
            [self::A => $drill, self::B => $this->drawn(self::B, CardKey::Flag)],
            ['simul' => [self::A => ['actYesNo', true]]],
        );

        $prep = $this->cards->list(Zone::Prep, self::A);
        self::assertCount(2, $prep);
        self::assertSame($drill->id, $prep[0]->id, '直前のカード（乗組員）が戻り、ドリルが先頭になる');
        self::assertNotSame($crew->id, $prep[1]->id, '補充したカードが、ドリルより後ろに並ぶ');
        self::assertGreaterThan($prep[0]->order, $prep[1]->order);
    }

    /** Q429: 観測衛星が探査列のドリルを借りたとき、引き直せるのは観測衛星の直前のカード（列のドリルではない） */
    public function testQ429SatelliteBorrowingTheDrillReturnsTheCardBeforeTheSatellite(): void
    {
        $this->table(2);
        $this->deck(self::A);
        $this->deck(self::B);
        $crew = $this->mk(CardKey::Crew, Zone::Prep, self::A, 1);
        $satellite = $this->drawn(self::A, CardKey::ObservationSatellite, 2);
        $rowDrill = $this->mk(CardKey::FickleDrill, Zone::Row, 4, 0);

        $result = $this->resolve(
            [self::A => $satellite, self::B => $this->drawn(self::B, CardKey::Flag)],
            ['copy' => $rowDrill->id, 'simul' => [self::A => ['actYesNo', true]]],
        );

        $returned = self::named($result['notes'], 'cardReturned');
        self::assertCount(1, $returned, '引き直しは 1 枚だけ');
        self::assertSame($crew->id, $returned[0]->args['card_id'] ?? null, '観測衛星の直前の乗組員が戻る');
        self::assertSame(Zone::Row, $this->cards->get($rowDrill->id)->zone, '列のドリルは動かない');
    }

    /** Q326: 妨害電波発信機は、他の人の思い出のアルバム・安全装置の【ドロー時】を止める。優先度 6 のビッグバンの種は止まらない */
    public function testQ326JammerStopsAlbumAndSafetyButNotTheBigBangSeed(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }

        $result = $this->resolve([
            self::A => $this->drawn(self::A, CardKey::SignalJammer),
            self::B => $this->drawn(self::B, CardKey::MemoryAlbum),
            self::C => $this->drawn(self::C, CardKey::BigBangSeed),
            self::D => $this->drawn(self::D, CardKey::SafetyLock),
        ]);

        self::assertSame([self::B, self::D], self::suppressedPlayers($result['notes']), '止まるのはアルバムと安全装置');
        $records = $this->globals->nextChoiceRecords();
        self::assertTrue($records['forceDraw'], 'ビッグバンの種の記録は残る');
        self::assertSame([], $records['restrictions'], 'アルバム・安全装置の記録は作られない');
    }

    /** Q023: 太陽系探査マニュアルは、太陽系・天の川を持つゼウスマテリアルも選べる */
    public function testQ023SolarSurveyManualMayPickZeusMaterial(): void
    {
        $this->table(2);
        $a = $this->deck(self::A, [CardKey::Flag, CardKey::Flag, CardKey::ZeusMaterial, CardKey::Flag, CardKey::Flag, CardKey::Flag]);
        $this->deck(self::B);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, CardKey::SolarSurveyManual), self::B => $this->drawn(self::B, CardKey::Flag)],
            ['simul' => [self::A => ['actPickFromDeck', $a[2]->id]]],
        );

        self::assertContains('simul', $result['transitions']);
        self::assertSame(CardKey::ZeusMaterial->typeId(), $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->cardNo, '選んだゼウスマテリアルが山札の上');
    }
}
