<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\ResolveCursor;
use Bga\Games\MinimumJourney\Data\ResolveEntry;
use Bga\Games\MinimumJourney\Data\ResolveEntryRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\DrawResolver;
use Bga\Games\MinimumJourney\Flow\DrawRuleViolation;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\PrepPhase;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\Trigger;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * ドロー時効果の解決エンジン（状態 30 と割り込み 31〜35。DrawResolver）を、実 DB で 010 §7 の検証例どおりに動かす。
 * 例 7・9・12 は同名カードの重なりで、各カードが 1 枚しかないため起こりえない（010 D8）。
 */
final class DrawResolverTest extends DatabaseTestCase
{
    private const A = 2310001;
    private const B = 2310002;
    private const C = 2310003;
    private const D = 2310004;

    // カード番号
    private const ROBOT_ARM = 5;
    private const LASER = 7;
    private const SATELLITE = 8;
    private const DRILL = 9;
    private const MANUAL_010 = 10;
    private const RECYCLER = 14;
    private const SOLAR_MANUAL = 20;
    private const FUEL = 24;
    private const ALBUM = 28;
    private const SAFETY = 29;
    private const MILKY_MANUAL = 35;
    private const WORMHOLE = 36;
    private const JAMMER = 39;
    private const POD = 43;
    private const PART = 46;
    private const TIME_STOPPER = 49;
    private const SPACE_MANUAL = 50;
    private const SCALES = 52;
    private const SUPERFLARE = 53;
    private const BIG_BANG = 54;

    /** コスト 2〜8 のカード（入れ替え・列用）。コスト 2: 004、4: 019・022、6: 037、8: 047 */
    private const COST2 = 4;
    private const COST4 = 19;
    private const COST4B = 22;

    /** @var list<int> */
    private array $ids = [];
    private DrawResolver $resolver;
    private int $amulet = self::A;

    private function table(int $count, int $amulet = self::A): void
    {
        $this->ids = array_slice([self::A, self::B, self::C, self::D], 0, $count);
        $this->addPlayers($this->ids);
        $this->globals->setRoundNo(2);
        $this->amulet = $amulet;
        $this->cards->create(57, 0, Zone::Charm, $amulet);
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

    private function mk(int $no, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($no, $no <= 3 ? 1 : 0, $zone, $arg, $order);
    }

    /**
     * 山札を作る（先頭が一番上）。足りない分は国旗（001）で埋める。
     *
     * @param list<int> $top
     * @return list<Card>
     */
    private function deck(int $playerId, array $top = [], int $total = 6): array
    {
        $nos = array_pad($top, max($total, count($top)), 1);
        $cards = [];
        foreach ($nos as $i => $no) {
            $cards[] = $this->mk($no, Zone::Deck, $playerId, count($nos) - $i);
        }
        return $cards;
    }

    private function drawn(int $playerId, int $no, int $order = 5): Card
    {
        return $this->mk($no, Zone::Prep, $playerId, $order);
    }

    private function row(int $no, int $cost, int $slot = 0): Card
    {
        return $this->mk($no, Zone::Row, $cost, $slot);
    }

    /**
     * 解決を最後まで進める。割り込みには $answers で答える（無ければ無難な既定）。
     *
     * @param array<int, Card> $drawn
     * @param array<string, mixed> $answers pod: [playerId => bool]、copy: カード ID（無ければ使わない）、wormhole: ?列のカード ID、
     *     laser: カード ID、simul: [playerId => [action, payload]]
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
                case 'pod':
                    foreach ($this->resolver->podTargetPlayers() as $playerId) {
                        $result = $this->resolver->decideReturn($playerId, $answers['pod'][$playerId] ?? false);
                        array_push($notes, ...$result->notifications);
                    }
                    break;
                case 'copy':
                    $owner = $this->resolver->copyOwner();
                    self::assertNotNull($owner);
                    $source = $answers['copy'] ?? null; // 使わないときは null（Q329）
                    $result = $source === null ? $this->resolver->skipCopy($owner) : $this->resolver->chooseCopy($owner, $source);
                    array_push($notes, ...$result->notifications);
                    break;
                case 'wormhole':
                    $owner = $this->resolver->wormholeOwner();
                    self::assertNotNull($owner);
                    array_push($notes, ...$this->resolver->wormhole($owner, $answers['wormhole'] ?? null)->notifications);
                    break;
                case 'laser':
                    $owner = $this->resolver->laserOwner();
                    self::assertNotNull($owner);
                    array_push($notes, ...$this->resolver->chooseLockedCard($owner, $answers['laser'])->notifications);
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
     * @return list<string>
     */
    private static function names(array $notes): array
    {
        return array_map(static fn(Notification $n): string => $n->name, $notes);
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

    private function prepCount(int $playerId): int
    {
        return $this->cards->count(Zone::Prep, $playerId);
    }

    /**
     * 次の準備選択への記録を、読みやすい形にまとめる（restrictions は解決した順のまま mode で分ける）。
     *
     * @return array{force_draw: bool, draw_only: list<int>, stop_only: list<int>, late: int|null}
     */
    private function records(): array
    {
        $records = $this->globals->nextChoiceRecords();
        $only = static fn(string $mode): array => array_values(array_map(
            static fn(array $r): int => $r['player'],
            array_filter($records['restrictions'], static fn(array $r): bool => $r['mode'] === $mode),
        ));
        return [
            'force_draw' => $records['forceDraw'],
            'draw_only' => $only(GlobalValues::RESTRICT_DRAW_ONLY),
            'stop_only' => $only(GlobalValues::RESTRICT_STOP_ONLY),
            'late' => $records['late'],
        ];
    }

    // ---- 010 §7 の検証例 ----

    /** 例 1: 039 + 043（F2・D6・D7） */
    public function testExample1JammerAndPod(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $a = $this->drawn(self::A, self::JAMMER);
        $b = $this->drawn(self::B, self::POD);
        $c = $this->drawn(self::C, self::ROBOT_ARM);
        $deckA = $this->cards->count(Zone::Deck, self::A);

        $result = $this->resolve(
            [self::A => $a, self::B => $b, self::C => $c],
            ['pod' => [self::A => true, self::C => true]],
        );

        // 005（太陽系）は 039 に止められ、043 が有効（乙女座銀河団）。A と C が同時に決める
        self::assertSame(['pod', 'done'], $result['transitions']);
        self::assertSame([self::C], self::suppressedPlayers($result['notes']));
        $suppressed = self::named($result['notes'], 'effectSuppressed')[0];
        self::assertSame('Signal Jammer', $suppressed->args['source_name']);
        // 決定の通知に内容は載らない（H8）
        foreach (self::named($result['notes'], 'podDecided') as $n) {
            self::assertSame(['player_id', 'player_name'], array_keys($n->args));
        }
        // A が 039 を戻しても、039 の抑止作用は残り、C の 005 は止められたまま（D6）。戻した後に準備したカードの効果は発動しない（D7）
        self::assertCount(2, self::named($result['notes'], 'cardReturned'));
        self::assertCount(2, self::named($result['notes'], 'cardDrawn'));
        self::assertSame(1, $this->prepCount(self::A));
        self::assertSame($deckA, $this->cards->count(Zone::Deck, self::A));
        self::assertNotContains('deckLooked', self::names($result['notes']));
        self::assertSame(1, $this->prepCount(self::B));
    }

    /**
     * 例 2（D-3・Q141）: 140 + 153 + 145。旧は互いに無効だったが、新しい形は先に解決した方が後を止める。
     * 持ち主 A が先に並ぶので 140 が先に解決し、153 を止める。止められた 153 は何も止めず、145（乙女座）は有効
     */
    public function testExample2JammerSuperflareAndPod(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::JAMMER),
            self::B => $this->drawn(self::B, self::SUPERFLARE),
            self::C => $this->drawn(self::C, self::POD),
        ]);

        self::assertSame(['pod', 'done'], $result['transitions']);
        self::assertSame([self::B], self::suppressedPlayers($result['notes']));
        self::assertSame('Signal Jammer', self::named($result['notes'], 'effectSuppressed')[0]->args['source_name']);
        self::assertNotContains('cardReturned', self::names($result['notes']), '誰も戻さない（既定）');
    }

    /**
     * Q141（E-1・E-2）: 140 と 153 が同じドローで重なるとき、お守りの持ち主から時計回りで先の方が、後を止める。
     * 3 人・4 人で、持ち主が各席のとき。残りの席は ROBOT_ARM（太陽系。どちらにも止められる）
     */
    public function testQ141TheEarlierOfJammerAndSuperflareStopsTheOther(): void
    {
        foreach ([3, 4] as $count) {
            foreach (range(0, $count - 1) as $holderIndex) {
                $this->setUp();
                $this->table($count, [self::A, self::B, self::C, self::D][$holderIndex]);
                foreach ($this->ids as $id) {
                    $this->deck($id);
                }
                // 140 は A、153 は B、残りは ROBOT_ARM。解決の順は持ち主から時計回り
                $drawn = [self::A => $this->drawn(self::A, self::JAMMER), self::B => $this->drawn(self::B, self::SUPERFLARE)];
                foreach (array_slice($this->ids, 2) as $id) {
                    $drawn[$id] = $this->drawn($id, self::ROBOT_ARM);
                }
                $order = array_merge(array_slice($this->ids, $holderIndex), array_slice($this->ids, 0, $holderIndex));
                $jammerFirst = array_search(self::A, $order, true) < array_search(self::B, $order, true);

                $result = $this->resolve($drawn);

                $label = "count=$count holder=$holderIndex";
                $others = array_slice($this->ids, 2);
                // 140 が先: 153（と ROBOT_ARM）を止める。153 が先: 自分以外の効果（140 と ROBOT_ARM）を止める
                $expected = array_merge([$jammerFirst ? self::B : self::A], $others);
                $suppressed = self::suppressedPlayers($result['notes']);
                sort($expected);
                sort($suppressed);
                self::assertSame($expected, $suppressed, $label);
                self::assertSame(['done'], $result['transitions'], $label);
            }
        }
    }

    /** 例 3: 053 + 043 */
    public function testExample3SuperflareStopsPod(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::SUPERFLARE),
            self::B => $this->drawn(self::B, self::POD),
            self::C => $this->drawn(self::C, self::ROBOT_ARM),
        ]);

        self::assertSame(['done'], $result['transitions']);
        self::assertSame([self::B, self::C], self::suppressedPlayers($result['notes']));
    }

    /** 例 4: 039 + 乙女座銀河団の他カード */
    public function testExample4JammerAllowsVirgoCards(): void
    {
        $this->table(4);
        $this->deck(self::A);
        $b = $this->deck(self::B, [19, 1, 1, 1, 1, 1]);
        $this->deck(self::C, [self::COST2, 1, 1, 1, 1, 1]);
        $this->deck(self::D);
        $this->row(6, 2, 0);
        $deckD = $this->ids(Zone::Deck, self::D);

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::JAMMER),
                self::B => $this->drawn(self::B, self::MILKY_MANUAL),
                self::C => $this->drawn(self::C, self::WORMHOLE),
                self::D => $this->drawn(self::D, self::ROBOT_ARM),
            ],
            ['wormhole' => null, 'simul' => [self::B => ['actPickFromDeck', $b[0]->id]]],
        );

        // 036（P4）→ 035（P5-同時）。005 は止められて発動しない
        self::assertSame(['wormhole', 'simul', 'done'], $result['transitions']);
        self::assertSame([self::D], self::suppressedPlayers($result['notes']));
        self::assertSame($deckD, $this->ids(Zone::Deck, self::D));
        self::assertSame($b[0]->id, $this->cards->peekTop(Zone::Deck, self::B, 1)[0]->id);
    }

    /** 例 4（039 に 008 を重ねた場合）: 008 は太陽系なので止められ、コピー元を選ばない */
    public function testExample4SatelliteIsStoppedByJammer(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->row(self::ROBOT_ARM, 2);

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::JAMMER),
            self::B => $this->drawn(self::B, self::SATELLITE),
        ]);

        self::assertSame(['done'], $result['transitions']);
        self::assertSame([self::B], self::suppressedPlayers($result['notes']));
    }

    /** 例 5: 024 と準備終了済みのプレイヤー */
    public function testExample5FuelPreparesForFinishedPlayers(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->players->setPrepFinished(self::C, true);
        $this->players->setPrepFinished(self::D, true);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::FUEL), self::B => $this->drawn(self::B, self::ROBOT_ARM)],
        );

        self::assertSame(['simul', 'done'], $result['transitions']);
        self::assertSame(1, $this->prepCount(self::C));
        self::assertSame(1, $this->prepCount(self::D));
        self::assertSame(1, $this->prepCount(self::A));
        $fuel = array_values(array_filter(
            self::named($result['notes'], 'cardDrawn'),
            static fn(Notification $n): bool => $n->args['reason'] === 'fuel',
        ));
        self::assertCount(2, $fuel);
        self::assertSame('Fuel Overflow', $fuel[0]->args['source_name']);
    }

    /** 例 5 派生 a: 053 に止められた 024 は誰にも作用しない */
    public function testExample5aFuelStoppedBySuperflare(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->players->setPrepFinished(self::C, true);
        $this->players->setPrepFinished(self::D, true);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::FUEL), self::B => $this->drawn(self::B, self::SUPERFLARE)]);

        self::assertSame(['done'], $result['transitions']);
        self::assertSame(0, $this->prepCount(self::C));
        self::assertSame(0, $this->prepCount(self::D));
    }

    /** 例 5 派生 b: 043 で 024 を戻せば、C・D は準備しない。戻さなければ準備する */
    public function testExample5bFuelReturnedByPod(): void
    {
        foreach ([true, false] as $returned) {
            $this->setUp();
            $this->table(4);
            foreach ($this->ids as $id) {
                $this->deck($id);
            }
            $this->players->setPrepFinished(self::C, true);
            $this->players->setPrepFinished(self::D, true);

            $result = $this->resolve(
                [self::A => $this->drawn(self::A, self::FUEL), self::B => $this->drawn(self::B, self::POD)],
                ['pod' => [self::A => $returned]],
            );

            self::assertSame(['pod', 'done'], $result['transitions']);
            self::assertSame($returned ? 0 : 1, $this->prepCount(self::C), 'returned=' . var_export($returned, true));
            self::assertSame($returned ? 0 : 1, $this->prepCount(self::D));
        }
    }

    /** 例 5 派生 c（N38）: 054 の強制ドローで準備終了が打ち消された回は、024 は誰にも作用しない */
    public function testExample5cFuelWithoutFinishedPlayers(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        // 準備終了が打ち消された後（20 で打ち消し済み）: C・D は準備終了していない
        $result = $this->resolve([self::A => $this->drawn(self::A, self::FUEL), self::B => $this->drawn(self::B, self::ROBOT_ARM)]);

        self::assertSame(['simul', 'done'], $result['transitions']);
        self::assertSame(0, $this->prepCount(self::C));
        self::assertSame(0, $this->prepCount(self::D));
    }

    /** 例 6: 次の準備選択を縛るカード同士（028・029・054）と、20 での読み取り */
    public function testExample6NextChoiceRecordsAndPrepStep(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::ALBUM),
            self::B => $this->drawn(self::B, self::SAFETY),
            self::C => $this->drawn(self::C, self::BIG_BANG),
        ]);

        self::assertSame(['done'], $result['transitions']);
        self::assertSame(
            ['force_draw' => true, 'draw_only' => [self::A], 'stop_only' => [self::B], 'late' => null],
            $this->records(),
        );
        self::assertSame(['forceDraw', 'drawOnly', 'stopOnly'], array_map(
            static fn(Notification $n): string => (string) $n->args['kind'],
            self::named($result['notes'], 'nextChoiceRecorded'),
        ));

        // 20 は 054 を優先し、029 の「ストップしか選べない」は無視する（D2）。全員ドロー確定で選択者はいない
        $prep = new PrepPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id);
        $prep->begin($this->ids);
        foreach ($this->ids as $id) {
            self::assertSame(PrepChoice::Draw, $this->players->prepChoice($id));
        }
        self::assertSame([], $this->globals->prepSelectors());
    }

    /** 例 6 派生: 054 でなく 049 の場合。A はドロー、B はストップ、C は後選び */
    public function testExample6VariantWithTimeStopper(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->resolve([
            self::A => $this->drawn(self::A, self::ALBUM),
            self::B => $this->drawn(self::B, self::SAFETY),
            self::C => $this->drawn(self::C, self::TIME_STOPPER),
        ]);

        self::assertSame(
            ['force_draw' => false, 'draw_only' => [self::A], 'stop_only' => [self::B], 'late' => self::C],
            $this->records(),
        );
        $prep = new PrepPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id);
        $prep->begin($this->ids);
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::A));
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::B));
        self::assertSame(self::C, $this->globals->prepLatePlayer());
        self::assertSame([], $this->globals->prepSelectors());
    }

    /** 例 6 派生 2（H3）: 054 があれば 049 の持ち主もドロー固定。準備終了していた人は、その回だけドロー確定で準備終了のまま（018 §8-1） */
    public function testExample6Variant2BigBangFixesTimeStopper(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->players->setPrepFinished(self::A, true);
        $this->resolve([
            self::B => $this->drawn(self::B, self::SAFETY),
            self::C => $this->drawn(self::C, self::BIG_BANG),
            self::D => $this->drawn(self::D, self::TIME_STOPPER),
        ]);

        $prep = new PrepPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id);
        $result = $prep->begin($this->ids);
        self::assertNull($this->globals->prepLatePlayer());
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::D));
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::A));
        self::assertTrue($this->players->prepFinished(self::A), '準備終了のまま');
        self::assertSame([], self::named($result->notifications, 'prepFinishedCleared'));
        self::assertSame([], $this->globals->prepSelectors());
    }

    /** N-4（018 §8-1）: ビッグバンの種で強制ドローした人は準備終了のままなので、127 の補充の対象になる */
    public function testFuelRefillsAPlayerWhoWasForcedToDrawByBigBangWhileFinished(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id, [self::ROBOT_ARM]);
        }
        $this->players->setPrepFinished(self::C, true);
        $records = GlobalValues::emptyNextChoiceRecords();
        $records['forceDraw'] = true;
        $this->globals->setNextChoiceRecords($records);
        $prep = new PrepPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id);
        $prep->begin($this->ids);
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::C));
        self::assertTrue($this->players->prepFinished(self::C));

        // 強制ドローの回: C の準備場に 1 枚、A・B は 127 などを引いた
        $this->resolve([
            self::A => $this->drawn(self::A, self::FUEL),
            self::B => $this->drawn(self::B, self::ROBOT_ARM),
            self::C => $this->drawn(self::C, self::ROBOT_ARM),
        ]);

        self::assertSame(2, $this->prepCount(self::C), '準備終了のままなので 127 の補充を受ける');
    }

    /** 例 8（D-8）: 138 + 108。持ち主 A の席順で 138 が先に解決し、108 は入れ替え後の列から選ぶ。108 が先の席順は別のテスト */
    public function testExample8WormholeBeforeLaser(): void
    {
        $this->table(4);
        $a = $this->deck(self::A, [self::COST4, 1, 1, 1, 1, 1]);
        foreach ([self::B, self::C, self::D] as $id) {
            $this->deck($id);
        }
        $x = $this->row(self::COST4B, 4);
        $this->row(self::COST2, 2);

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::WORMHOLE),
                self::B => $this->drawn(self::B, self::LASER),
                self::C => $this->drawn(self::C, self::ALBUM),
                self::D => $this->drawn(self::D, self::ROBOT_ARM),
            ],
            ['wormhole' => $x->id, 'laser' => $a[0]->id],
        );

        self::assertSame(['wormhole', 'laser', 'simul', 'done'], $result['transitions']);
        // 007 の候補は入れ替え後の列（A の山札にあったカードが入り、X は列から消える）。その 1 枚を選べた
        self::assertSame(['player_id' => self::B, 'card_id' => $a[0]->id], $this->globals->lockedCard());
        self::assertSame($a[0]->id, $this->cards->get($a[0]->id)->id);
        self::assertSame(Zone::Row, $this->cards->get($a[0]->id)->zone);
        self::assertSame(Zone::Deck, $this->cards->findByCardNo(self::COST4B)[0]->zone);
        self::assertSame([self::C], $this->records()['draw_only']);
    }

    /** 例 10: 054 + 039（054 は抑止されない） */
    public function testExample10BigBangIsNotSuppressed(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::BIG_BANG),
            self::B => $this->drawn(self::B, self::JAMMER),
            self::C => $this->drawn(self::C, self::ALBUM),
        ]);

        self::assertSame([self::C], self::suppressedPlayers($result['notes']));
        self::assertSame(
            ['force_draw' => true, 'draw_only' => [], 'stop_only' => [], 'late' => null],
            $this->records(),
        );
    }

    /** 例 11: 008 のコピー（024 を P3 で解決） */
    public function testExample11SatelliteCopiesFuel(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id, [self::ROBOT_ARM]);
        }
        $fuel = $this->row(self::FUEL, 4);
        $this->players->setPrepFinished(self::C, true);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::SATELLITE), self::B => $this->drawn(self::B, self::SOLAR_MANUAL)],
            ['copy' => $fuel->id],
        );

        self::assertSame(['copy', 'simul', 'done'], $result['transitions']);
        self::assertSame(1, $this->prepCount(self::C));
        self::assertSame('Fuel Overflow', self::named($result['notes'], 'copySourceChosen')[0]->args['source_name']);
        // 008 の解決レベルはコピー元のレベル（P3）なので、020 の選択（P5）より前に C が準備している
        $names = self::names($result['notes']);
        self::assertLessThan(array_search('deckShuffled', $names, true) ?: PHP_INT_MAX, array_search('cardDrawn', $names, true));
    }

    /**
     * 例 11 派生（D-7・016 No.6）: 138（優先度 3）が 111（優先度 2）より先に解決する。コピー元は 111 の位置（優先度 2）で、
     * 138 の入れ替え後の列から選ぶ。入れ替えなければ列は変わらず、燃料（127）を借りてその場で解決する
     */
    public function testExample11VariantCopyIsChosenAfterWormhole(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $d = $this->deck(self::D, [self::COST4, 1, 1, 1, 1, 1]);
        $fuel = $this->row(self::FUEL, 4);
        $this->players->setPrepFinished(self::C, true);

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::SATELLITE),
                self::D => $this->drawn(self::D, self::WORMHOLE),
            ],
            ['wormhole' => null, 'copy' => $fuel->id],
        );

        self::assertSame(['wormhole', 'copy', 'done'], $result['transitions']);
        $names = self::names($result['notes']);
        self::assertLessThan(array_search('cardDrawn', $names, true), array_search('wormholeKept', $names, true));
        self::assertSame(1, $this->prepCount(self::C));
        self::assertSame(Zone::Deck, $this->cards->get($d[0]->id)->zone, '入れ替えなければ山札の上のまま');
    }

    /** 138 が先に燃料を山札へ入れ替えると、111 の候補から外れる（コピー元は優先度 2 の位置で選ぶ） */
    public function testExample11VariantSwappedOutCardIsNoLongerACopySource(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->deck(self::D, [self::COST4, 1, 1, 1, 1, 1]);
        $fuel = $this->row(self::FUEL, 4);
        $this->players->setPrepFinished(self::C, true);

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::SATELLITE),
                self::D => $this->drawn(self::D, self::WORMHOLE),
            ],
            ['wormhole' => $fuel->id],
        );

        self::assertSame(['wormhole', 'done'], $result['transitions'], '111 の候補がなく、選択は起きない');
        self::assertSame(0, $this->prepCount(self::C));
        self::assertNotContains('copySourceChosen', self::names($result['notes']));
    }

    /** 例 11 派生 2: 046 の付加カードが 008 なら、同じ時点でコピー元を選べる */
    public function testExample11Variant2AttachedSatellite(): void
    {
        $this->table(3);
        $this->deck(self::A, [self::SATELLITE, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $this->deck(self::C);
        $fuel = $this->row(self::FUEL, 4);
        $this->players->setPrepFinished(self::C, true);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::PART), self::B => $this->drawn(self::B, self::ROBOT_ARM)],
            ['copy' => $fuel->id],
        );

        self::assertSame(['copy', 'simul', 'done'], $result['transitions']);
        self::assertSame(1, $this->prepCount(self::C));
        self::assertCount(1, self::named($result['notes'], 'attachedCardDrawn'));
    }

    /** 例 13: 054 + 053 + 043（053 は 054 を止めない） */
    public function testExample13BigBangSurvivesSuperflare(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::BIG_BANG),
            self::B => $this->drawn(self::B, self::SUPERFLARE),
            self::C => $this->drawn(self::C, self::POD),
            self::D => $this->drawn(self::D, self::ROBOT_ARM),
        ]);

        self::assertSame(['done'], $result['transitions']);
        self::assertSame([self::C, self::D], self::suppressedPlayers($result['notes']));
        self::assertTrue($this->records()['force_draw']);
    }

    /**
     * 例 13 派生 a（D-4・Q393）: 154（優先度 6）は 145（優先度 4）より先に解決するので、A が 154 を戻しても強制ドローは残る。
     * 戻しても戻さなくても記録は同じで、128（B）の記録も残る
     */
    public function testExample13aBigBangReturnedByPod(): void
    {
        foreach ([true, false] as $returned) {
            $this->setUp();
            $this->table(4);
            foreach ($this->ids as $id) {
                $this->deck($id);
            }

            $result = $this->resolve(
                [
                    self::A => $this->drawn(self::A, self::BIG_BANG),
                    self::B => $this->drawn(self::B, self::ALBUM),
                    self::C => $this->drawn(self::C, self::POD),
                    self::D => $this->drawn(self::D, self::ROBOT_ARM),
                ],
                ['pod' => [self::A => $returned]],
            );

            self::assertSame(['pod', 'simul', 'done'], $result['transitions']);
            self::assertTrue($this->records()['force_draw'], 'returned=' . var_export($returned, true));
            self::assertSame([self::B], $this->records()['draw_only']);
            self::assertSame(
                ['forceDraw', 'drawOnly'],
                array_map(static fn(Notification $n): string => (string) $n->args['kind'], self::named($result['notes'], 'nextChoiceRecorded')),
            );
        }
    }

    /** 例 13 派生 b（D-4）: 140 を戻しても止めた作用は残る。154 を戻しても強制ドローは残る（先に解決済み） */
    public function testExample13bJammerReturnedKeepsEffect(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::BIG_BANG),
                self::B => $this->drawn(self::B, self::JAMMER),
                self::C => $this->drawn(self::C, self::POD),
                self::D => $this->drawn(self::D, self::ROBOT_ARM),
            ],
            ['pod' => [self::A => true, self::B => true]],
        );

        self::assertSame(['pod', 'done'], $result['transitions']);
        self::assertSame([self::D], self::suppressedPlayers($result['notes']));
        self::assertTrue($this->records()['force_draw']);
    }

    /** 例 14: 046 の付加カードが 039。まだ解決していない他プレイヤーの効果を止める（H6・J2・J4） */
    public function testExample14AttachedJammer(): void
    {
        $this->table(4);
        $this->deck(self::A, [self::JAMMER, 1, 1, 1, 1, 1]);
        foreach ([self::B, self::D] as $id) {
            $this->deck($id);
        }
        $this->deck(self::C, [self::COST2, 1, 1, 1, 1, 1]);

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::PART),
            self::B => $this->drawn(self::B, self::ROBOT_ARM),
            self::C => $this->drawn(self::C, self::WORMHOLE),
            self::D => $this->drawn(self::D, self::ALBUM),
        ]);

        self::assertSame(['done'], $result['transitions']);
        self::assertSame([self::B, self::D], self::suppressedPlayers($result['notes']));
        // 036（乙女座銀河団）は有効で P4 で解決された（列が空なので表にして山札へ戻しシャッフル）
        self::assertCount(1, self::named($result['notes'], 'wormholeRevealed'));
        self::assertSame([], $this->records()['draw_only']);
        self::assertSame(1, $this->cards->count(Zone::Attached, $this->cards->findByCardNo(self::PART)[0]->id));
    }

    /** 例 14 派生（J1）: 付加カードが 024 なら本来のレベル（P3）で解決する */
    public function testExample14VariantAttachedFuel(): void
    {
        $this->table(3);
        $this->deck(self::A, [self::FUEL, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $this->deck(self::C);
        $this->players->setPrepFinished(self::C, true);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::PART), self::B => $this->drawn(self::B, self::ROBOT_ARM)]);

        self::assertSame(['simul', 'done'], $result['transitions']);
        self::assertSame(1, $this->prepCount(self::C));
    }

    // ---- 008 のカード別テストケース ----

    /** TC-053-3: 付加カードの 053 は、まだ解決していない他プレイヤーの効果だけを止める */
    public function testAttachedSuperflareStopsUnresolvedEffects(): void
    {
        $this->table(3);
        $this->deck(self::A, [self::SUPERFLARE, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $this->deck(self::C);

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::PART),
            self::B => $this->drawn(self::B, self::ROBOT_ARM),
            self::C => $this->drawn(self::C, self::ALBUM),
        ]);

        self::assertSame([self::B, self::C], self::suppressedPlayers($result['notes']));
        self::assertSame(['done'], $result['transitions']);
    }

    /** TC-046-4: 山札 0 枚なら付加カードはない */
    public function testPartWithEmptyDeckAttachesNothing(): void
    {
        $this->table(2);
        $this->deck(self::B);
        $result = $this->resolve([self::A => $this->drawn(self::A, self::PART), self::B => $this->drawn(self::B, self::ROBOT_ARM)]);

        self::assertNotContains('attachedCardDrawn', self::names($result['notes']));
    }

    /** 046 が付加カードとして 043 を引くと、他プレイヤーが戻すかを決める（P2 相当。H6） */
    public function testAttachedPodLetsOthersReturn(): void
    {
        $this->table(3);
        $this->deck(self::A, [self::POD, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $this->deck(self::C);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::PART), self::B => $this->drawn(self::B, self::ALBUM)],
            ['pod' => [self::B => true]],
        );

        self::assertSame(['pod', 'done'], $result['transitions']);
        self::assertSame([], $this->records()['draw_only']);
        self::assertCount(1, self::named($result['notes'], 'cardReturned'));
    }

    /** TC-005-1・TC-052-1・TC-010-1・TC-020-1・TC-050-1・TC-035-1: 山札の操作（35 の各アクション） */
    public function testSimultaneousDeckEffects(): void
    {
        $this->table(4);
        $a = $this->deck(self::A, [2, 3, 1, 1, 1, 1]);
        $b = $this->deck(self::B, [2, 3, 1, 1, 1, 1]);
        $c = $this->deck(self::C, [2, 3, 1, 1, 1, 1]);
        $d = $this->deck(self::D, [2, 3, 1, 1, 1, 1]);

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::ROBOT_ARM),
                self::B => $this->drawn(self::B, self::SCALES),
                self::C => $this->drawn(self::C, self::MANUAL_010),
                self::D => $this->drawn(self::D, self::SPACE_MANUAL),
            ],
            ['simul' => [
                self::A => ['actArrangeTop', [$a[1]->id, $a[0]->id]],
                self::B => ['actPickOne', $b[1]->id],
                self::C => ['actTopOrBottom', 'bottom'],
                self::D => ['actPickFromDeck', $d[3]->id],
            ]],
        );

        self::assertSame(['simul', 'done'], $result['transitions']);
        // 005: 上の 2 枚を逆順に。052: 選んだ B[1] が上、残りの B[0] は山札の下。010: 見たカードを下へ。050: 選んだカードが一番上
        self::assertSame([$a[1]->id, $a[0]->id], array_map(static fn(Card $x): int => $x->id, $this->cards->peekTop(Zone::Deck, self::A, 2)));
        self::assertSame($b[1]->id, $this->cards->peekTop(Zone::Deck, self::B, 1)[0]->id);
        self::assertSame($b[0]->id, $this->cards->list(Zone::Deck, self::B)[0]->id);
        self::assertSame($c[1]->id, $this->cards->peekTop(Zone::Deck, self::C, 1)[0]->id);
        self::assertSame($c[0]->id, $this->cards->list(Zone::Deck, self::C)[0]->id);
        self::assertSame($d[3]->id, $this->cards->peekTop(Zone::Deck, self::D, 1)[0]->id);
        // 見たカード・選んだカードは公開通知に載らない（N19）
        foreach (self::named($result['notes'], 'deckLooked') as $n) {
            self::assertArrayNotHasKey('card', $n->args);
            self::assertArrayNotHasKey('position', $n->args);
        }
        self::assertCount(4, self::named($result['notes'], 'deckLooked'));
    }

    /** 1 人が同時解決の効果を 2 つ持つとき（052 と 050）、35 を出入りして 1 つずつ解決し、どちらも失われない */
    public function testPlayerWithTwoSimultaneousEffectsResolvesOneAtATime(): void
    {
        $this->table(2);
        $a = $this->deck(self::A, [2, 3, 1, 1, 1, 1]);
        $this->deck(self::B);
        $scales = $this->drawn(self::A, self::SCALES, 5);
        $manual = $this->drawn(self::A, self::SPACE_MANUAL, 6);
        $this->resolver->enqueue([self::A => $scales]);
        // 同じプレイヤーの 2 つ目の同時解決の行（実際は 146 の付加カードや 111 のコピーで起こる）
        (new ResolveEntryRepository($this->db))->insert(
            self::A,
            $manual->id,
            self::SPACE_MANUAL,
            ResolveEntry::ORIGIN_DRAWN,
            null,
            2,
            2,
            ResolveEntry::STATUS_PENDING,
        );

        $step = $this->resolver->advance();
        self::assertSame('simul', $step->transition);
        $first = $this->resolver->simulRequests();
        self::assertCount(1, $first);
        self::assertArrayHasKey(self::A, $first);
        $firstType = $first[self::A]['plan']['type'];

        $answer = $firstType === 'pickOne'
            ? ['actPickOne', $a[1]->id]
            : ['actPickFromDeck', null];
        $this->resolver->simulAction(self::A, $answer[0], $answer[1]);

        // 2 つ目の効果のために、もう一度 35 へ
        $step = $this->resolver->advance();
        self::assertSame('simul', $step->transition);
        $second = $this->resolver->simulRequests();
        self::assertCount(1, $second);
        self::assertNotSame($firstType, $second[self::A]['plan']['type']);
        $answer = $second[self::A]['plan']['type'] === 'pickOne'
            ? ['actPickOne', $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id]
            : ['actPickFromDeck', null];
        $this->resolver->simulAction(self::A, $answer[0], $answer[1]);

        $step = $this->resolver->advance();
        self::assertSame('done', $step->transition);
        self::assertSame([], $this->resolver->simulRequests());
        foreach ((new ResolveEntryRepository($this->db))->all() as $entry) {
            self::assertSame(ResolveEntry::STATUS_DONE, $entry->status);
        }
    }

    /** 候補が 0 枚の 020 は、選ばせずにシャッフルだけを自動で行う（001 Q-28） */
    public function testSearchManualWithoutCandidatesShufflesOnly(): void
    {
        $this->table(2);
        $this->deck(self::A);
        $this->deck(self::B);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::SOLAR_MANUAL), self::B => $this->drawn(self::B, self::ROBOT_ARM)]);

        self::assertSame(['simul', 'done'], $result['transitions']); // 005 は山札 6 枚で選択が要る
        self::assertCount(1, self::named($result['notes'], 'deckShuffled'));
    }

    /** TC-009-1・TC-014-1: 戻して引き直す。新しく引いたカードの効果は発動しない */
    public function testDrillAndRecycler(): void
    {
        $this->table(2);
        $this->deck(self::A, [self::ALBUM, 1, 1, 1, 1, 1]);
        $this->deck(self::B, [self::ALBUM, 1, 1, 1, 1, 1]);
        $this->mk(3, Zone::Prep, self::A, 1);
        $this->mk(1, Zone::Prep, self::B, 1);
        $this->mk(2, Zone::Prep, self::B, 2);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::DRILL, 2), self::B => $this->drawn(self::B, self::RECYCLER, 3)],
            ['simul' => [self::A => ['actYesNo', true], self::B => ['actYesNo', true]]],
        );

        self::assertSame(['simul', 'done'], $result['transitions']);
        // A: 003 を戻して 1 枚準備 → 準備場は 2 枚。B: 001・002 を戻して 2 枚準備 → 準備場は 3 枚
        self::assertSame(2, $this->prepCount(self::A));
        self::assertSame(3, $this->prepCount(self::B));
        // 新しく引いたカード（028 が出ても）は効果が発動しない: 記録は作られない
        self::assertSame([], $this->records()['draw_only']);
        $reasons = array_map(static fn(Notification $n): string => (string) $n->args['reason'], self::named($result['notes'], 'cardDrawn'));
        self::assertSame(['drill', 'recycler', 'recycler'], $reasons);
    }

    /** TC-009-2: 009 が 1 枚目なら対象なしで、状態に入らずシャッフルもしない */
    public function testDrillWithoutPreviousCardDoesNothing(): void
    {
        $this->table(2);
        $this->deck(self::A);
        $this->deck(self::B);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::DRILL, 1), self::B => $this->drawn(self::B, self::ALBUM, 1)]);

        self::assertSame(['done'], $result['transitions']);
        self::assertNotContains('deckShuffled', self::names($result['notes']));
        self::assertSame([self::B], $this->records()['draw_only']);
    }

    /** TC-036-1: 入れ替える（D-16・018 §5-3）。シャッフルしない。入れ替えたカードは山札の上に残り、獲得ではない */
    public function testWormholeSwapAndKeep(): void
    {
        $this->table(2);
        $a = $this->deck(self::A, [self::COST4, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $row = $this->row(self::COST4B, 4, 1);

        $swap = $this->resolve(
            [self::A => $this->drawn(self::A, self::WORMHOLE), self::B => $this->drawn(self::B, self::ALBUM)],
            ['wormhole' => $row->id],
        );

        self::assertSame(['wormhole', 'done'], $swap['transitions']);
        $swapped = self::named($swap['notes'], 'wormholeSwapped')[0];
        self::assertSame($row->id, $swapped->args['row_card_id']);
        self::assertSame(4, $swapped->args['cost']);
        self::assertSame(1, $swapped->args['slot']);
        self::assertSame(Zone::Row, $this->cards->get($a[0]->id)->zone);
        self::assertSame(1, $this->cards->get($a[0]->id)->order);
        self::assertSame(6, $this->cards->count(Zone::Deck, self::A)); // 山札の上の 1 枚が列へ、列のカードが山札へ
        self::assertNotContains($row->id, $this->ids(Zone::Deck, self::A)); // 山札に入ったカードの ID は付け替わる（007 §7.4）
        // シャッフルしない: 列から来たカードが山札の上にある
        self::assertSame(self::COST4B, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->cardNo);
        self::assertNotContains('deckShuffled', self::names($swap['notes']));
        self::assertNotContains('wormholeKept', self::names($swap['notes']));
    }

    /** 108 が予約した列のカード（他プレイヤーが持つ）も、138 は交換できる（016 No.8・Q125）。予約はそのカードが列を離れて終わる */
    public function testWormholeCanSwapTheCardLockedByAnotherPlayer(): void
    {
        $this->table(2);
        $a = $this->deck(self::A, [self::COST4, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $locked = $this->row(self::COST4B, 4, 1);
        $this->globals->setLockedCard(['player_id' => self::B, 'card_id' => $locked->id]);

        $revealed = $this->cards->get($a[0]->id);
        self::assertSame([$locked->id], array_map(static fn(Card $c): int => $c->id, $this->resolver->wormholeCandidates($revealed)));

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::WORMHOLE), self::B => $this->drawn(self::B, self::ALBUM)],
            ['wormhole' => $locked->id],
        );

        self::assertSame(['wormhole', 'done'], $result['transitions']);
        self::assertSame(Zone::Row, $this->cards->get($a[0]->id)->zone);
        self::assertNull($this->globals->lockedCard());
    }

    /** 入れ替えなければ山札の上に戻す（シャッフルしない。N17 wormholeKept）。表にした通知は先に出る（Q476） */
    public function testWormholeKeepReturnsRevealedCardWithoutShuffling(): void
    {
        $this->table(2);
        $a = $this->deck(self::A, [self::COST4, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $row = $this->row(self::COST4B, 4, 1);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::WORMHOLE), self::B => $this->drawn(self::B, self::ALBUM)],
            ['wormhole' => null],
        );

        self::assertSame(['wormhole', 'done'], $result['transitions']);
        self::assertSame(Zone::Row, $this->cards->get($row->id)->zone);
        self::assertSame(6, $this->cards->count(Zone::Deck, self::A));
        self::assertSame($a[0]->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id, '山札の上のまま');
        self::assertContains('wormholeRevealed', self::names($result['notes']));
        self::assertContains('wormholeKept', self::names($result['notes']));
        self::assertNotContains('deckShuffled', self::names($result['notes']));
        self::assertNotContains('cardReturned', self::names($result['notes']));
        $kept = self::named($result['notes'], 'wormholeKept')[0];
        self::assertSame(['player_id', 'player_name', 'card_name', 'i18n'], array_keys($kept->args));
    }

    /** 候補（同じコストの列のカード）が無いときは選ばせず、山札の上に戻す */
    public function testWormholeWithoutCandidatesKeepsWithoutAsking(): void
    {
        $this->table(2);
        $this->deck(self::A, [self::COST4, 1, 1, 1, 1, 1]);
        $this->deck(self::B);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::WORMHOLE), self::B => $this->drawn(self::B, self::ALBUM)]);

        self::assertSame(['done'], $result['transitions']);
        self::assertSame(['wormholeRevealed', 'wormholeKept'], array_values(array_filter(
            self::names($result['notes']),
            static fn(string $n): bool => str_starts_with($n, 'wormhole'),
        )));
    }

    /** TC-007-1: 007 が保持した列のカードは、持ち主以外は探査できない */
    public function testLaserSightLocksRowCardForOthers(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $x = $this->row(self::COST2, 2, 0);
        $y = $this->row(6, 2, 1);

        $this->resolve(
            [self::A => $this->drawn(self::A, self::LASER), self::B => $this->drawn(self::B, self::ALBUM)],
            ['laser' => $x->id],
        );

        self::assertSame(['player_id' => self::A, 'card_id' => $x->id], $this->globals->lockedCard());
        $explore = new ExplorePhase(
            $this->cards,
            $this->players,
            $this->globals,
            new ExploreOutputCalculator($this->cards, $this->globals),
            static fn(int $id): string => 'P' . $id,
        );
        foreach ([self::A, self::B] as $id) {
            $this->players->setExploreOutput($id, 4);
        }
        $idsFor = static fn(array $targets): array => array_map(static fn(array $t): int => $t['cardId'], $targets['rowTargets']);
        self::assertSame([$x->id, $y->id], $idsFor($explore->targets(self::A)));
        self::assertSame([$y->id], $idsFor($explore->targets(self::B)));
    }

    /** お守りの所持者が違っても、現行カードでは 007 は 1 人だけ。席順の最後でもロックできる */
    public function testLaserSightWithLastSeatHolder(): void
    {
        $this->table(3, self::C);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $x = $this->row(self::COST2, 2, 0);

        $result = $this->resolve(
            [self::B => $this->drawn(self::B, self::LASER), self::A => $this->drawn(self::A, self::ALBUM)],
            ['laser' => $x->id],
        );

        self::assertSame(['laser', 'done'], $result['transitions']);
        self::assertSame(self::B, $this->globals->lockedCard()['player_id'] ?? null);
    }

    /** 007 の候補が列に無いときは状態に入らず、何も記録しない（TC-007-3） */
    public function testLaserSightWithEmptyRow(): void
    {
        $this->table(2);
        $this->deck(self::A);
        $this->deck(self::B);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::LASER), self::B => $this->drawn(self::B, self::ALBUM)]);

        self::assertSame(['done'], $result['transitions']);
        self::assertNull($this->globals->lockedCard());
    }

    /**
     * 108 が先（持ち主から時計回りで 108 の持ち主が先）のとき、138 は 108 が予約した列のカードを交換できる（D-8・016 No.8）。
     * 優先度 3 は 138・108 のカード種別でなく席順で並ぶ
     */
    public function testLaserSightFirstThenWormholeSwapsTheReservedCard(): void
    {
        $this->table(3, self::B);
        $a = $this->deck(self::A, [self::COST4, 1, 1, 1, 1, 1]);
        foreach ([self::B, self::C] as $id) {
            $this->deck($id);
        }
        $x = $this->row(self::COST4B, 4, 0);
        $this->row(self::COST2, 2);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::WORMHOLE), self::B => $this->drawn(self::B, self::LASER)],
            ['laser' => $x->id, 'wormhole' => $x->id],
        );

        self::assertSame(['laser', 'wormhole', 'done'], $result['transitions']);
        self::assertNull($this->globals->lockedCard(), '予約したカードが列を離れたので予約は終わる');
        self::assertSame(Zone::Row, $this->cards->get($a[0]->id)->zone);
        self::assertSame(self::COST4B, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->cardNo);
    }

    /** 同じ 138・108 でも、持ち主 A が先なら 138 が先（Example 8 の逆）。108 は入れ替え後の列から選ぶ */
    public function testWormholeFirstThenLaserSightChoosesFromTheSwappedRow(): void
    {
        $this->table(3, self::A);
        $a = $this->deck(self::A, [self::COST4, 1, 1, 1, 1, 1]);
        foreach ([self::B, self::C] as $id) {
            $this->deck($id);
        }
        $x = $this->row(self::COST4B, 4, 0);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::WORMHOLE), self::B => $this->drawn(self::B, self::LASER)],
            ['wormhole' => $x->id, 'laser' => $a[0]->id],
        );

        self::assertSame(['wormhole', 'laser', 'done'], $result['transitions']);
        self::assertSame(['player_id' => self::B, 'card_id' => $a[0]->id], $this->globals->lockedCard());
    }

    /** Q329: 111 は任意。使わなければ何も借りず、通知も出ない */
    public function testSatelliteMayBeSkipped(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $fuel = $this->row(self::FUEL, 4);
        $this->players->setPrepFinished(self::C, true);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::SATELLITE)]);

        self::assertSame(['copy', 'done'], $result['transitions']);
        self::assertNotContains('copySourceChosen', self::names($result['notes']));
        self::assertSame(0, $this->prepCount(self::C), '127 を借りていない');
        self::assertSame(Zone::Row, $this->cards->get($fuel->id)->zone);
        $this->expectException(DrawRuleViolation::class);
        $this->resolver->skipCopy(self::A); // 解決は終わっている
    }

    /** 候補が列に無ければ、111 は選択を求めない */
    public function testSatelliteWithoutCandidatesIsDoneWithoutAsking(): void
    {
        $this->table(2);
        $this->deck(self::A);
        $this->deck(self::B);
        $this->row(self::TIME_STOPPER, 8); // 時間停止装置は [ラニアケア] なので候補ではない

        $result = $this->resolve([self::A => $this->drawn(self::A, self::SATELLITE)]);

        self::assertSame(['done'], $result['transitions']);
    }

    /**
     * E-5・R8: 111 が思い出のアルバム（128。優先度 1）を借りたとき、優先度 1 まで待つ。借りた行は 111 の持ち主の席順で並び、
     * 132（B）の記録と同じ優先度 1 の中で席順になる
     */
    public function testSatelliteCopiesAnPriorityOneEffectAndWaitsForPriorityOne(): void
    {
        foreach ([[self::A, ['drawOnly', 'stopOnly']], [self::B, ['stopOnly', 'drawOnly']]] as [$holder, $kinds]) {
            $this->setUp();
            $this->table(3, $holder);
            foreach ($this->ids as $id) {
                $this->deck($id);
            }
            $album = $this->row(self::ALBUM, 4);

            $result = $this->resolve(
                [self::A => $this->drawn(self::A, self::SATELLITE), self::B => $this->drawn(self::B, self::SAFETY)],
                ['copy' => $album->id],
            );

            self::assertSame(['copy', 'done'], $result['transitions']);
            self::assertSame([self::A], $this->records()['draw_only'], 'holder=' . $holder);
            self::assertSame([self::B], $this->records()['stop_only']);
            self::assertSame($kinds, array_map(
                static fn(Notification $n): string => (string) $n->args['kind'],
                self::named($result['notes'], 'nextChoiceRecorded'),
            ));
            // 借りた記録の card_name は借りたカード（思い出のアルバム）
            self::assertSame('Memory Album', self::named($result['notes'], 'nextChoiceRecorded')[$kinds[0] === 'drawOnly' ? 0 : 1]->args['card_name']);
        }
    }

    /** 108（優先度 3）を借りると、優先度 2 の位置でその場で解決する（R8）。自分の予約になる */
    public function testSatelliteCopiesLaserSightAndResolvesItInPlace(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $laser = $this->row(self::LASER, 2, 0);
        $x = $this->row(self::COST4B, 4, 0);

        $result = $this->resolve([self::A => $this->drawn(self::A, self::SATELLITE)], ['copy' => $laser->id, 'laser' => $x->id]);

        self::assertSame(['copy', 'laser', 'done'], $result['transitions']);
        self::assertSame(['player_id' => self::A, 'card_id' => $x->id], $this->globals->lockedCard());
    }

    /**
     * 5-4: 111 は優先度 2 の同時の組の区切りになる。持ち主から時計回りで 111 より前の席の同時の効果は先に、後の席は後に解決する
     */
    public function testSatelliteDividesTheSimultaneousGroup(): void
    {
        $expected = [
            self::A => ['copy', 'simul', 'done'],
            self::B => ['simul', 'copy', 'done'],
            self::C => ['simul', 'copy', 'simul', 'done'],
            self::D => ['copy', 'simul', 'done'],
        ];
        foreach ($expected as $holder => $transitions) {
            $this->setUp();
            $this->table(4, $holder);
            foreach ($this->ids as $id) {
                $this->deck($id);
            }
            $fuel = $this->row(self::FUEL, 4);
            $this->players->setPrepFinished(self::D, true);

            $result = $this->resolve(
                [
                    self::A => $this->drawn(self::A, self::SATELLITE),
                    self::B => $this->drawn(self::B, self::MANUAL_010),
                    self::C => $this->drawn(self::C, self::ROBOT_ARM),
                ],
                ['copy' => $fuel->id],
            );

            self::assertSame($transitions, $result['transitions'], 'holder=' . $holder);
            self::assertSame(1, $this->prepCount(self::D), '借りた 127 がその場で解決される');
        }
    }

    /**
     * R8・R5・Q339: 111 が借りた止める効果（優先度 5）は、その場で解決し、まだ解決していない行だけを止める。
     * 5A の STANDARD は 153 が [ラニアケア] で 111 のコピー元の候補にならないので、借りた行を直接足して確かめる
     */
    public function testBorrowedSuperflareStopsOnlyUnresolvedRows(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->row(self::FUEL, 4);
        $this->players->setPrepFinished(self::D, true);
        $satellite = $this->drawn(self::A, self::SATELLITE);
        $this->resolver->enqueue([
            self::A => $satellite,
            self::B => $this->drawn(self::B, self::ROBOT_ARM), // 優先度 2: まだ解決していない
            self::C => $this->drawn(self::C, self::FUEL),      // 優先度 3: 先に解決済み（D に補充させる）
        ]);
        self::assertSame('copy', $this->resolver->advance()->transition);
        self::assertSame(1, $this->prepCount(self::D));

        $this->borrow($satellite, self::SUPERFLARE);
        $step = $this->resolver->advance();

        self::assertSame('done', $step->transition, 'B の 105 が止められたので、同時の組はない');
        self::assertSame([self::B], self::suppressedPlayers($step->notifications));
        self::assertSame(1, $this->prepCount(self::D), '解決済みの 127 は取り消さない');
    }

    /** E-4・R8: 111 が借りたビッグバンの種（優先度 6）は、その場で記録が確定する。153 など止める効果を借りても止められない */
    public function testBorrowedBigBangRecordsInPlace(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->row(self::FUEL, 4);
        $satellite = $this->drawn(self::A, self::SATELLITE);
        $this->resolver->enqueue([self::A => $satellite, self::B => $this->drawn(self::B, self::SAFETY)]);
        self::assertSame('copy', $this->resolver->advance()->transition);

        $this->borrow($satellite, self::BIG_BANG);
        $step = $this->resolver->advance();

        self::assertSame('done', $step->transition);
        self::assertTrue($this->records()['force_draw']);
        self::assertSame([self::B], $this->records()['stop_only'], '優先度 1 の記録は 154 があっても残る（読む側が 154 を優先する）');
        self::assertSame(['forceDraw', 'stopOnly'], array_map(
            static fn(Notification $n): string => (string) $n->args['kind'],
            self::named($step->notifications, 'nextChoiceRecorded'),
        ));
    }

    /** 借りる側が 111 の行を終え、借りた行（コピー元のカードの効果）を足す。5A の STANDARD で候補にならないコピー元を直接足す */
    private function borrow(Card $satellite, int $sourceNo): void
    {
        $repo = new ResolveEntryRepository($this->db);
        $lender = null;
        foreach ($repo->all() as $entry) {
            if ($entry->cardId === $satellite->id && $entry->origin === ResolveEntry::ORIGIN_DRAWN) {
                $lender = $entry;
            }
        }
        self::assertNotNull($lender);
        $priority = CardDefinitions::get(sprintf('%03d', $sourceNo))?->effectsFor(Trigger::Draw)[0]->priority;
        self::assertNotNull($priority);
        $repo->setStatus($lender->id, ResolveEntry::STATUS_DONE);
        $repo->insert(
            $lender->player,
            $lender->cardId,
            $lender->typeId,
            ResolveEntry::ORIGIN_BORROWED,
            $lender->id,
            $lender->priority,
            $priority,
            ResolveEntry::STATUS_PENDING,
            $sourceNo,
        );
        $this->globals->setResolveCursor($this->globals->resolveCursor()->withWait(null));
    }

    /**
     * Q393・R9: 145 が引いたカードを戻すと、まだ解決していない効果（132。優先度 1）は発動しない。
     * すでに解決した 154（優先度 6）の記録は残る
     */
    public function testPodReturnsPendingEffectsButNotTheBigBangRecord(): void
    {
        $this->table(4);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::POD),
                self::B => $this->drawn(self::B, self::SAFETY),
                self::C => $this->drawn(self::C, self::BIG_BANG),
                self::D => $this->drawn(self::D, self::ALBUM),
            ],
            ['pod' => [self::B => true, self::C => true]],
        );

        self::assertSame(['pod', 'done'], $result['transitions']);
        self::assertTrue($this->records()['force_draw']);
        self::assertSame([], $this->records()['stop_only'], '戻した 132 は発動しない');
        self::assertSame([self::D], $this->records()['draw_only']);
    }

    /** Q144: 145 の引き直しで引いたカードは、ドロー時の効果が発動しない（新しい行は作らない） */
    public function testCardsDrawnAfterReturningDoNotTriggerTheirEffects(): void
    {
        $this->table(3);
        $this->deck(self::A);
        $this->deck(self::B, array_fill(0, 6, self::SUPERFLARE));
        $this->deck(self::C);

        $result = $this->resolve(
            [
                self::A => $this->drawn(self::A, self::POD),
                self::B => $this->drawn(self::B, self::ALBUM),
                self::C => $this->drawn(self::C, self::ROBOT_ARM),
            ],
            ['pod' => [self::B => true]],
        );

        self::assertSame(['pod', 'simul', 'done'], $result['transitions'], 'C の 105 は止められない');
        self::assertSame([], self::suppressedPlayers($result['notes']));
        self::assertSame([], $this->records()['draw_only'], '戻した 128 は発動しない');
        self::assertSame(1, $this->prepCount(self::B));
    }

    /** E-7・Q400: 145 が 146（付加カード付き）を戻すと、2 枚一緒に山札へ戻り、補充は 1 枚。付加カードの効果は発動しない */
    public function testPodReturnsTheHostAndTheAttachedCardTogether(): void
    {
        $this->table(3);
        $this->deck(self::A);
        $this->deck(self::B, [self::ALBUM, 1, 1, 1, 1, 1]);
        $this->deck(self::C);

        $result = $this->resolve(
            [self::A => $this->drawn(self::A, self::POD), self::B => $this->drawn(self::B, self::PART)],
            ['pod' => [self::B => true]],
        );

        self::assertSame(['pod', 'done'], $result['transitions']);
        $returned = self::named($result['notes'], 'cardReturned');
        self::assertCount(1, $returned);
        self::assertNotNull($returned[0]->args['attached_id']);
        self::assertSame(1, $this->prepCount(self::B), '補充は 1 枚');
        self::assertSame([], $this->records()['draw_only'], '付加カードの 128 は発動しない');
        self::assertSame(0, $this->cards->count(Zone::Attached, $this->cards->findByCardNo(self::PART)[0]->id));
    }

    /** R5・016 No.7: 146 が付加カードで引いた 111 は、あとから解決する 153 に止められる（借りた効果の行も、止める効果の対象） */
    public function testAttachedSatelliteIsStoppedByALaterSuperflare(): void
    {
        $this->table(3);
        $this->deck(self::A, [self::SATELLITE, 1, 1, 1, 1, 1]);
        $this->deck(self::B);
        $this->deck(self::C);
        $this->row(self::FUEL, 4);

        $result = $this->resolve([
            self::A => $this->drawn(self::A, self::PART),
            self::B => $this->drawn(self::B, self::SUPERFLARE),
            self::C => $this->drawn(self::C, self::ROBOT_ARM),
        ]);

        self::assertSame(['done'], $result['transitions'], '付加カードの 111 も C の 105 も止められる');
        self::assertSame([self::A, self::C], self::suppressedPlayers($result['notes']));
    }

    /** カーソル（018 §5-2）: 解決中は優先度と待ちを持ち、終わると開始前に戻る */
    public function testCursorFollowsThePriorityAndTheWait(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->resolver->enqueue([
            self::A => $this->drawn(self::A, self::BIG_BANG),
            self::B => $this->drawn(self::B, self::POD),
            self::C => $this->drawn(self::C, self::ALBUM),
        ]);
        self::assertEquals(new ResolveCursor(6, null), $this->globals->resolveCursor());

        self::assertSame('pod', $this->resolver->advance()->transition);
        self::assertEquals(new ResolveCursor(4, ResolveCursor::WAIT_POD), $this->globals->resolveCursor());

        foreach ($this->resolver->podTargetPlayers() as $playerId) {
            $this->resolver->decideReturn($playerId, false);
        }
        self::assertSame('done', $this->resolver->advance()->transition);
        self::assertEquals(ResolveCursor::idle(), $this->globals->resolveCursor());
        self::assertSame([], (new ResolveEntryRepository($this->db))->all());
        self::assertSame([], $this->globals->drawFilters());
    }

    /** 次の準備選択への記録の形（018 §8-1）: restrictions は優先度と解決した順（seq）を持つ */
    public function testNextChoiceRecordsKeepPriorityAndOrder(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $this->resolve([
            self::A => $this->drawn(self::A, self::SAFETY),
            self::B => $this->drawn(self::B, self::ALBUM),
            self::C => $this->drawn(self::C, self::TIME_STOPPER),
        ]);

        $records = $this->globals->nextChoiceRecords();
        self::assertFalse($records['forceDraw']);
        self::assertSame(self::C, $records['late']);
        self::assertSame(
            [[self::A, GlobalValues::RESTRICT_STOP_ONLY, 1], [self::B, GlobalValues::RESTRICT_DRAW_ONLY, 1]],
            array_map(static fn(array $r): array => [$r['player'], $r['mode'], $r['priority']], $records['restrictions']),
        );
        self::assertLessThan($records['restrictions'][1]['seq'], $records['restrictions'][0]['seq']);
    }

    // ---- zombie（006 §7） ----

    public function testZombieChoices(): void
    {
        $this->table(3);
        $this->deck(self::A);
        $this->deck(self::B, [self::COST4, 1, 1, 1, 1, 1]);
        $this->deck(self::C);
        $this->players->setPrepFinished(self::C, true);
        $fuel = $this->row(self::FUEL, 4, 0);
        $album = $this->row(self::ALBUM, 4, 1);
        $this->row(self::COST4B, 4, 2);

        $this->resolver->enqueue([
            self::A => $this->drawn(self::A, self::SATELLITE),
            self::B => $this->drawn(self::B, self::WORMHOLE),
        ]);
        // 138（優先度 3）が先: 入れ替えない
        self::assertSame('wormhole', $this->resolver->advance()->transition);
        $this->resolver->zombieWormhole(self::B);
        // 111（優先度 2）: 離脱したプレイヤーは使わない（018 §5-5）。候補（127・128）があっても何も借りない
        self::assertSame('copy', $this->resolver->advance()->transition);
        $notes = $this->resolver->zombieCopy(self::A)->notifications;
        self::assertSame([], $notes);
        self::assertSame('done', $this->resolver->advance()->transition);
        self::assertSame(0, $this->prepCount(self::C), '127 を借りていないので C は準備しない');
        self::assertSame(Zone::Row, $this->cards->get($fuel->id)->zone);
        self::assertSame(Zone::Row, $this->cards->get($album->id)->zone);
    }

    public function testZombieDoesNotReturnOrLock(): void
    {
        $this->table(3);
        foreach ($this->ids as $id) {
            $this->deck($id);
        }
        $x = $this->row(self::COST2, 2);

        $this->resolver->enqueue([
            self::A => $this->drawn(self::A, self::POD),
            self::B => $this->drawn(self::B, self::ALBUM),
            self::C => $this->drawn(self::C, self::LASER),
        ]);
        self::assertSame('pod', $this->resolver->advance()->transition);
        foreach ($this->resolver->podTargetPlayers() as $id) {
            $this->resolver->decideReturn($id, false);
        }
        self::assertSame('laser', $this->resolver->advance()->transition);
        $this->resolver->zombieLaser(self::C);
        self::assertSame('done', $this->resolver->advance()->transition);
        self::assertNull($this->globals->lockedCard());
        self::assertSame(0, $this->cards->count(Zone::Removed));
        self::assertSame(Zone::Row, $this->cards->get($x->id)->zone);
    }

    public function testZombieSimultaneousEffectsKeepDeckAndPrep(): void
    {
        $this->table(3);
        $a = $this->deck(self::A, [2, 3, 1, 1, 1, 1]);
        $b = $this->deck(self::B, [2, 3, 1, 1, 1, 1]);
        $c = $this->deck(self::C, [2, 3, 1, 1, 1, 1]);
        $this->resolver->enqueue([
            self::A => $this->drawn(self::A, self::ROBOT_ARM),
            self::B => $this->drawn(self::B, self::SCALES),
            self::C => $this->drawn(self::C, self::MANUAL_010),
        ]);
        self::assertSame('simul', $this->resolver->advance()->transition);
        foreach ([self::A, self::B, self::C] as $id) {
            $this->resolver->simulZombie($id);
        }
        self::assertSame('done', $this->resolver->advance()->transition);
        // 005・052・010 は見た順のまま・上のまま
        self::assertSame([$a[0]->id, $a[1]->id], array_map(static fn(Card $x): int => $x->id, $this->cards->peekTop(Zone::Deck, self::A, 2)));
        self::assertSame($b[0]->id, $this->cards->peekTop(Zone::Deck, self::B, 1)[0]->id);
        self::assertSame($c[0]->id, $this->cards->peekTop(Zone::Deck, self::C, 1)[0]->id);
    }

    // ---- 20 の読み取り側へのつなぎ ----

    /** 開示（24）から解決までつなぐ: 2 人がドロー、1 人がストップ */
    public function testRevealToResolveFlow(): void
    {
        $this->table(3);
        $this->deck(self::A, [self::ALBUM, 1, 1, 1, 1, 1]);
        $this->deck(self::B, [self::SAFETY, 1, 1, 1, 1, 1]);
        $this->deck(self::C);
        $prep = new PrepPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id);

        $prep->begin($this->ids);
        $prep->select(self::A, PrepChoice::Draw);
        $prep->select(self::B, PrepChoice::Draw);
        $prep->select(self::C, PrepChoice::Stop);
        $prep->lock($this->ids);
        $reveal = $prep->reveal($this->ids);
        self::assertSame('resolve', $reveal->transition);
        self::assertSame([self::A, self::B], array_keys($reveal->drawn));

        $this->resolver->enqueue($reveal->drawn);
        $step = $this->resolver->advance();
        self::assertSame('done', $step->transition);
        self::assertSame(
            ['force_draw' => false, 'draw_only' => [self::A], 'stop_only' => [self::B], 'late' => null],
            $this->records(),
        );

        // 次の 20 で記録を読む。A はドロー確定、B はストップ確定、C は準備終了済みで選択者にならない
        $prep->begin($this->ids);
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::A));
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::B));
        self::assertSame([], $this->globals->prepSelectors());
        self::assertSame($this->resolver->advance()->transition, 'done');
    }
}
