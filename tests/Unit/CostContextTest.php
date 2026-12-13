<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\CostContext;
use Bga\Games\MinimumJourney\Flow\ExploreRules;
use Bga\Games\MinimumJourney\Material\Symbol;
use PHPUnit\Framework\TestCase;

/**
 * 探査中の効果による実効コストと探査禁止（008 §4）。TC-X-1〜TC-X-3、025・026 の禁止、012 の合計。
 */
final class CostContextTest extends TestCase
{
    private const ALL = [Symbol::Earth, Symbol::SolarSystem, Symbol::MilkyWay, Symbol::VirgoCluster, Symbol::Laniakea];

    /**
     * 006（天の川・ラニアケア -1）、021（乙女座 -1）、038（最初 -1 = 全て）。
     */
    private static function stacked(): CostContext
    {
        return new CostContext([
            ['amount' => -1, 'symbols' => [Symbol::MilkyWay, Symbol::Laniakea]],
            ['amount' => -1, 'symbols' => [Symbol::VirgoCluster]],
            ['amount' => -1, 'symbols' => null],
        ]);
    }

    public function testTcX1StackedModifiers(): void
    {
        $c = self::stacked();
        self::assertSame(4, $c->effective(6, [Symbol::VirgoCluster]), '036');
        self::assertSame(6, $c->effective(8, [Symbol::Laniakea]), '046');
        self::assertSame(2, $c->effective(4, [Symbol::MilkyWay]), '019');
        self::assertSame(5, $c->effective(8, self::ALL), '051 は 006 と 021 を 1 回ずつ');
        self::assertSame(1, $c->effective(2, [Symbol::SolarSystem]), '004');
        self::assertSame(9, $c->effective(10, [Symbol::Unknown]), '056');
    }

    public function testTcX1PileTopsAreJudgedByThePileSymbol(): void
    {
        $t = ExploreRules::targets(99, [], null, [2 => 3, 4 => 3, 6 => 3, 8 => 3], self::stacked());
        self::assertSame([1, 2, 4, 6], array_column($t['deckTargets'], 'effectiveCost'), '8 の山は [ラニアケア超銀河団] として判定し 021 は作用しない');
    }

    public function testTcX2FloorIsZero(): void
    {
        $c = new CostContext([
            ['amount' => -2, 'symbols' => null],
            ['amount' => -1, 'symbols' => null],
        ]);
        self::assertSame(0, $c->effective(2, [Symbol::SolarSystem]));
        $t = ExploreRules::targets(0, [['cardId' => 4, 'slot' => 0, 'cost' => 2]], null, [], $c);
        self::assertSame([4], array_column($t['rowTargets'], 'cardId'), '探査出力 0 でも探査できる');
    }

    public function testTcX3PlusAndMinusCancel(): void
    {
        $c = new CostContext([['amount' => 1, 'symbols' => null], ['amount' => -1, 'symbols' => null]]);
        self::assertSame(4, $c->effective(4, [Symbol::MilkyWay]));
    }

    public function testUnknownBandWith047AndFirstInOrder(): void
    {
        $c = new CostContext([['amount' => -2, 'symbols' => [Symbol::Unknown]], ['amount' => -1, 'symbols' => null]]);
        self::assertSame(7, $c->effective(10, [Symbol::Unknown]));
    }

    private const ENGINE = [['scope' => 'EXPLORE_FIELD', 'max_cost' => 4]];

    public function testOversizedEngineBansCostFourOrLessEverywhereInTheExploreField(): void
    {
        // 130（018 §8-2）: 実効コスト 4 以下の探査場のカード（列・探査山札の上・未確認帯域）は探査できない
        $c = new CostContext([], self::ENGINE);
        $row = [
            ['cardId' => 5, 'slot' => 0, 'cost' => 2, 'symbols' => [Symbol::SolarSystem]],
            ['cardId' => 19, 'slot' => 0, 'cost' => 4, 'symbols' => [Symbol::MilkyWay]],
            ['cardId' => 36, 'slot' => 0, 'cost' => 6, 'symbols' => [Symbol::VirgoCluster]],
            ['cardId' => 51, 'slot' => 0, 'cost' => 8, 'symbols' => self::ALL],
        ];
        $t = ExploreRules::targets(10, $row, 56, [2 => 1, 4 => 1, 6 => 1, 8 => 1], $c);
        self::assertSame([36, 51], array_column($t['rowTargets'], 'cardId'), 'コスト 2・4 は探査できず、6・8 は探査できる。151（コスト 8）も探査できる（Q136）');
        self::assertSame([6, 8], array_column($t['deckTargets'], 'cost'), 'コスト 2・4 の探査山札の上は探査できない（Q135）');
        self::assertNotNull($t['unknownTarget'], '未確認帯域はコスト 10');
    }

    public function testOversizedEngineJudgesTheCostAfterModifiers(): void
    {
        // Q070: コスト 6 のカードが -2 で 4 になれば探査できない。Q468: コスト 4 が +2 で 6 になれば探査できる
        $row = [
            ['cardId' => 36, 'slot' => 0, 'cost' => 6, 'symbols' => [Symbol::VirgoCluster]],
            ['cardId' => 19, 'slot' => 0, 'cost' => 4, 'symbols' => [Symbol::MilkyWay]],
        ];
        $lowered = new CostContext([['amount' => -2, 'symbols' => null]], self::ENGINE);
        $t = ExploreRules::targets(10, $row, null, [6 => 1, 8 => 1], $lowered);
        self::assertSame([], array_column($t['rowTargets'], 'cardId'), '6 - 2 = 4 は探査できず、4 - 2 = 2 も探査できない');
        self::assertSame([8], array_column($t['deckTargets'], 'cost'), '山札の上のコスト 6 も -2 で 4 になれば探査できない');

        $raised = new CostContext([['amount' => 2, 'symbols' => null]], self::ENGINE);
        $t = ExploreRules::targets(10, $row, null, [], $raised);
        self::assertSame([36, 19], array_column($t['rowTargets'], 'cardId'), '4 + 2 = 6 は探査できる（Q468）');
    }

    public function testOversizedEngineAlsoBansTheUnknownBandWhenItsEffectiveCostIsLowEnough(): void
    {
        $c = new CostContext([['amount' => -6, 'symbols' => [Symbol::Unknown]]], self::ENGINE);
        self::assertNull(ExploreRules::targets(10, [], 56, [], $c)['unknownTarget']);
    }

    public function testCloudedTelescopeBansTheRowButNotTheUnknownBandOrPiles(): void
    {
        // 129（016 No.20）: 列のカードだけ。探査山札の上と未確認帯域は対象外
        $c = new CostContext([], [['scope' => 'ROW', 'max_cost' => null]]);
        $row = [['cardId' => 5, 'slot' => 0, 'cost' => 2, 'symbols' => [Symbol::SolarSystem]]];
        $t = ExploreRules::targets(10, $row, 56, [2 => 1], $c);
        self::assertSame([], $t['rowTargets']);
        self::assertNotNull($t['unknownTarget']);
        self::assertSame([2], array_column($t['deckTargets'], 'cost'));
    }

    public function testAdditionalExploreUsesTheSumOfRecordedCosts(): void
    {
        // TC-012-1: 出力 6、1 枚目のコスト 2（sumCost 2）。コスト 4 は可（2 + 4 = 6）、コスト 6 は不可（8）
        $row = [
            ['cardId' => 21, 'slot' => 0, 'cost' => 4],
            ['cardId' => 31, 'slot' => 0, 'cost' => 6],
        ];
        $t = ExploreRules::targets(6, $row, null, [], null, 2);
        self::assertSame([21], array_column($t['rowTargets'], 'cardId'));
    }

    // ---- ABYSS（021 §6-5。I-44b1） ----

    public function testTheCostTenPileTopIsAnAbyssCardWithoutEffects(): void
    {
        // 016 §4-5: コスト 10 の探査山札の上は、所属が深淵の効果のないカードとして扱う
        self::assertSame(Symbol::Abyss, CostContext::pileSymbol(10));
        self::assertSame(Symbol::Laniakea, CostContext::pileSymbol(8));
    }

    public function testPitchBlackMapLowersLaniakeaAndAbyssButNotTheUnknownBand(): void
    {
        // A130: [ラニアケア]/[深淵] のコスト -2。コスト 10 の探査山札の上は [深淵]、コスト 8 の山札の上は [ラニアケア]
        $c = new CostContext([['amount' => -2, 'symbols' => [Symbol::Laniakea, Symbol::Abyss]]]);
        $t = ExploreRules::targets(99, [
            ['cardId' => 51, 'slot' => 0, 'cost' => 8, 'symbols' => [Symbol::Laniakea]],
            ['cardId' => 1042, 'slot' => 0, 'cost' => 10, 'symbols' => [Symbol::Abyss]],
            ['cardId' => 36, 'slot' => 0, 'cost' => 6, 'symbols' => [Symbol::VirgoCluster]],
        ], 56, [8 => 1, 10 => 1], $c);
        self::assertSame([6, 8, 6], array_column($t['rowTargets'], 'effectiveCost'));
        self::assertSame([6, 8], array_column($t['deckTargets'], 'effectiveCost'), 'コスト 8・10 の山札の上');
        self::assertSame(10, $t['unknownTarget']['effectiveCost'] ?? null, 'Unknown は [深淵] ではない');
    }

    public function testFailingGpsBansTheRowButNotTheUnknownBandOrTheTopOfAPile(): void
    {
        // A119（Q437）: 探査列のカードを探査できない（Unknown を除く）。探査山札の上は探査できる
        $c = new CostContext([], [['scope' => 'ROW', 'max_cost' => null]]);
        $t = ExploreRules::targets(12, [['cardId' => 5, 'slot' => 0, 'cost' => 2, 'symbols' => [Symbol::SolarSystem]]], 56, [2 => 1, 10 => 1], $c);
        self::assertSame([], $t['rowTargets']);
        self::assertSame(10, $t['unknownTarget']['effectiveCost'] ?? null);
        self::assertSame([2, 10], array_column($t['deckTargets'], 'cost'));
    }

    public function testBlueFlameGuideMapAndRemoteScopeCancelOut(): void
    {
        $c = new CostContext([['amount' => 1, 'symbols' => null], ['amount' => -1, 'symbols' => null]]);
        self::assertSame(8, $c->effective(8, [Symbol::Laniakea]));
        $plus = new CostContext([['amount' => 1, 'symbols' => null]]);
        self::assertSame(11, $plus->effective(10, [Symbol::Abyss]));
        self::assertSame(11, $plus->effective(10, [Symbol::Unknown]), 'A121 は全部に +1（Unknown も）');
    }
}
