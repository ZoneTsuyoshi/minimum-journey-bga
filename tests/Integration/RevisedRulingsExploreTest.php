<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 改訂版の Q&A の裁定から起こす、探査フェイズ・探査出力のテスト（018 §13-4、対応表は docs/development/revised-rulings-coverage.md）。
 * 既存の `ExploreEffectsTest`・`ExplorePhaseTest` が押さえていない裁定だけを、ここに足す。期待値は裁定の答えから導く。
 */
final class RevisedRulingsExploreTest extends DatabaseTestCase
{
    private const A = 2350001;
    private const B = 2350002;

    private ExplorePhase $phase;
    private ExploreOutputCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $ids = [self::A, self::B];
        $this->addPlayers($ids);
        $this->globals->setRoundNo(2);
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->calculator = new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $ids);
        $this->phase = new ExplorePhase(
            $this->cards,
            $this->players,
            $this->globals,
            $this->calculator,
            static fn(int $id): string => 'P' . $id,
        );
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), $key->typeId() <= 3 ? 1 : 0, $zone, $arg, $order);
    }

    private function prep(int $player, CardKey ...$keys): void
    {
        foreach ($keys as $i => $key) {
            $this->mk($key, Zone::Prep, $player, $i);
        }
    }

    /**
     * @param list<int> $order
     * @param array<int, int> $outputs
     */
    private function begin(array $order, array $outputs): void
    {
        $this->globals->setExploreOrder($order);
        $this->globals->setExploreIndex(0);
        foreach ($outputs as $id => $output) {
            $this->players->setExploreOutput($id, $output);
        }
        $this->phase->beginTurn();
    }

    /** Q029: 曇った宇宙望遠鏡の人は、探査山札が尽きたコストのカードを探査できない（列は探査できず、尽きた山札には上のカードがない） */
    public function testQ029CloudedTelescopeCannotExploreAnExhaustedPile(): void
    {
        $this->prep(self::A, CardKey::CloudedTelescope);
        $this->mk(CardKey::ZeusMaterial, Zone::Row, 8);
        $this->mk(CardKey::RobotArm, Zone::Row, 2);
        foreach ([2, 4, 8] as $cost) {
            $this->mk(CardKey::RobotArm, Zone::ExploreDeck, $cost);
        }
        $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $this->begin([self::A], [self::A => 12]);

        $targets = $this->phase->targets(self::A);
        self::assertSame([], $targets['rowTargets'], '列のカードは探査できない');
        self::assertSame([2, 4, 8], array_column($targets['deckTargets'], 'cost'), 'コスト 6 の山札は尽きていて探査できない');
    }

    /** Q108・Q470: 未確認帯域を獲得しても、そのラウンドの探査は続く。牽引可能コンテナは、合計コストが探査出力以下なら 2 枚目を探査できる */
    public function testQ108AndQ470TheRoundContinuesAfterTheUnknownBandIsAcquired(): void
    {
        $this->prep(self::A, CardKey::TowableContainer);
        $this->prep(self::B, CardKey::Crew);
        $unknown = $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $row = $this->mk(CardKey::ColonyCamp, Zone::Row, 2);
        $this->begin([self::A, self::B], [self::A => 12, self::B => 12]);

        $this->phase->explore(self::A, ExplorePhase::SOURCE_UNKNOWN, $unknown->id, 10);
        self::assertTrue($this->globals->gameEndTriggered());
        self::assertSame(GlobalValues::END_UNKNOWN, $this->globals->endReason());
        self::assertSame('finished', $this->phase->acquirePhase()->next()->transition);
        self::assertSame('additional', $this->phase->afterAcquisitions(self::A), 'Q470: 合計コスト 10 + 2 = 12 は探査出力 12 以下');
        self::assertSame([$row->id], array_column($this->phase->targets(self::A)['rowTargets'], 'cardId'));

        // Q108: まだ手番が来ていない B は、そのラウンドの最後まで探査できる
        $this->globals->setExploreIndex(1);
        $this->globals->setExploreState(null);
        $this->phase->beginTurn();
        self::assertSame([$row->id], array_column($this->phase->targets(self::B)['rowTargets'], 'cardId'));
    }

    /** Q368: 牽引可能コンテナの 2 枚目に Unknown を選べる（合計コストが探査出力以下なら）。探査出力は 1 枚目を引いた残りにならない */
    public function testQ368TowableContainerMayTakeTheUnknownBandAsTheSecondCard(): void
    {
        foreach ([12 => true, 11 => false] as $output => $expected) {
            $this->setUp();
            $this->prep(self::A, CardKey::TowableContainer);
            $first = $this->mk(CardKey::RobotArm, Zone::Row, 2);
            $this->mk(CardKey::Unknown, Zone::Unknown, 0);
            $this->begin([self::A], [self::A => $output]);

            $this->phase->explore(self::A, ExplorePhase::SOURCE_ROW, $first->id, 2);
            self::assertSame('finished', $this->phase->acquirePhase()->next()->transition);
            $this->phase->afterAcquisitions(self::A);
            self::assertSame($expected, $this->phase->targets(self::A)['unknownTarget'] !== null, 'output=' . $output);
            self::assertSame($output, $this->players->exploreOutput(self::A), '探査出力そのものは変わらない');
        }
    }

    /** Q504: 探査出力で届くカードがあっても、何も獲得せずにパスしてよい */
    public function testQ504MayPassEvenWhenSomethingIsAffordable(): void
    {
        $this->prep(self::A, CardKey::Crew);
        $this->mk(CardKey::ColonyCamp, Zone::Row, 2);
        $this->begin([self::A], [self::A => 5]);

        self::assertNotSame([], $this->phase->targets(self::A)['rowTargets']);
        $result = $this->phase->pass(self::A);

        self::assertSame('passed', $result->transition);
        self::assertSame(0, $this->cards->count(Zone::Acquired, self::A));
    }

    /** Q058: 準備場の途中のカードが除外で離れたら、次のカードの「直前」は今の並びの 1 つ前（離れたカードの 1 つ前）になる */
    public function testQ058PreviousCardIsRecomputedAfterACardLeavesTheRig(): void
    {
        $this->prep(self::A, CardKey::Crew, CardKey::Flag, CardKey::NuclearBooster);
        // 直前の国旗が 0 になる。乗組員は 1 のまま
        self::assertSame([1, 0, 4], array_column($this->calculator->rigCards(self::A), 'power'));

        $flag = $this->cards->list(Zone::Prep, self::A)[1];
        $this->cards->removeFromGame([$flag]);

        // 国旗が離れた後の並びでは、核熱ブースターの直前は乗組員で、乗組員が 0 になる
        self::assertSame([0, 4], array_column($this->calculator->rigCards(self::A), 'power'));
    }

    /** Q003: 探査山札の上から探査して獲得したカードの【獲得時】も発動する（コロニーキャンプ: 準備場のカードを 1 枚除外） */
    public function testQ003AcquireEffectTriggersForACardExploredFromAPileTop(): void
    {
        $this->prep(self::A, CardKey::Crew);
        $this->mk(CardKey::ColonyCamp, Zone::ExploreDeck, 2);
        $this->begin([self::A], [self::A => 4]);

        $this->phase->explore(self::A, ExplorePhase::SOURCE_DECK, 0, 2);
        $next = $this->phase->acquirePhase()->next();

        self::assertSame('exclude', $next->transition);
        self::assertSame(self::A, $next->playerId);
    }
}
