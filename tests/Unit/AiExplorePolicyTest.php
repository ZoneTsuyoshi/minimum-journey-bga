<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Ai\AiExplorePolicy;
use Bga\Games\MinimumJourney\Flow\CostContext;
use Bga\Games\MinimumJourney\Flow\ExploreRules;
use PHPUnit\Framework\TestCase;

/**
 * AI の探査の選び方 AI-EXPLORE（仕様書 020 §4-2、裁定 Q635）。
 * 期待値は Q635 の文面から導く: Unknown が獲得できれば Unknown。そうでなければ獲得できるいちばん高い探査コストの帯で、
 * 探査列のいちばん右（スロット番号が最小）。その帯の列に獲得できるカードがなければ、その帯の探査山札の上。なければパス。
 */
final class AiExplorePolicyTest extends TestCase
{
    private const ROW = [
        ['cardId' => 11, 'slot' => 0, 'cost' => 2],
        ['cardId' => 12, 'slot' => 2, 'cost' => 2],
        ['cardId' => 21, 'slot' => 1, 'cost' => 4],
        ['cardId' => 31, 'slot' => 0, 'cost' => 6],
        ['cardId' => 32, 'slot' => 3, 'cost' => 6],
        ['cardId' => 33, 'slot' => 1, 'cost' => 6],
        ['cardId' => 41, 'slot' => 2, 'cost' => 8],
        ['cardId' => 42, 'slot' => 5, 'cost' => 8],
    ];
    private const DECKS = [2 => 5, 4 => 5, 6 => 5, 8 => 5];

    /**
     * @param list<array{cardId: int, slot: int, cost: int}> $row
     * @param array<int, int> $decks
     */
    private static function choose(int $output, array $row = self::ROW, ?int $unknown = 99, array $decks = self::DECKS, ?CostContext $context = null): ?array
    {
        return AiExplorePolicy::choose(ExploreRules::targets($output, $row, $unknown, $decks, $context));
    }

    public function testQ635UnknownIsChosenWhenItCanBeAcquiredEvenIfOtherCardsAreAvailable(): void
    {
        self::assertSame(
            ['reason' => 'unknown', 'source' => 'unknown', 'cardId' => 99, 'cost' => 10],
            self::choose(10),
        );
        self::assertSame('unknown', self::choose(30)['reason'] ?? null);
    }

    public function testQ635WithoutUnknownTheHighestAffordableTierIsUsed(): void
    {
        // 出力 9 では Unknown（10）に届かない。獲得できる最も高い帯は 8
        $choice = self::choose(9);
        self::assertSame('row', $choice['reason'] ?? null);
        self::assertSame(8, $choice['cost'] ?? null);

        self::assertSame(6, self::choose(7)['cost'] ?? null);
        self::assertSame(4, self::choose(5)['cost'] ?? null);
        self::assertSame(2, self::choose(3)['cost'] ?? null);
    }

    public function testQ635UnknownAlreadyAcquiredIsNotATarget(): void
    {
        self::assertSame('row', self::choose(12, self::ROW, null)['reason'] ?? null);
    }

    public function testQ635RowCardWithTheSmallestSlotNumberIsTheRightmost(): void
    {
        // 6 の帯: スロット 0（31）・3（32）・1（33）のうち、スロット番号が最小の 31
        self::assertSame(
            ['reason' => 'row', 'source' => 'row', 'cardId' => 31, 'cost' => 6],
            self::choose(7),
        );
        // 8 の帯: スロット 2（41）・5（42）→ 41（配列の順ではなくスロットで決める）
        self::assertSame(41, self::choose(9)['cardId'] ?? null);
        $reversed = array_reverse(self::ROW);
        self::assertSame(41, self::choose(9, $reversed)['cardId'] ?? null);
    }

    public function testQ635DeckTopOfTheTierIsUsedWhenTheRowHasNoAffordableCardInThatTier(): void
    {
        // 8 の帯の列が空。8 の探査山札の上が、6 の帯の列のカードより優先される（帯の高さが先）
        $row = array_values(array_filter(self::ROW, static fn(array $c): bool => $c['cost'] !== 8));
        self::assertSame(
            ['reason' => 'deckTop', 'source' => 'deck', 'cardId' => 0, 'cost' => 8],
            self::choose(9, $row),
        );
    }

    public function testQ635DeckTopOfAHigherTierBeatsRowCardsOfALowerTier(): void
    {
        // 列は 2 だけ。出力 4 では 4 の探査山札の上
        $row = [['cardId' => 11, 'slot' => 0, 'cost' => 2]];
        self::assertSame('deckTop', self::choose(4, $row)['reason'] ?? null);
        self::assertSame(4, self::choose(4, $row)['cost'] ?? null);
    }

    public function testQ635EmptyPileOfTheTierIsSkippedAndTheNextTierIsUsed(): void
    {
        // 8 の列が空で山札も 0 枚 → 6 の帯の列
        $row = array_values(array_filter(self::ROW, static fn(array $c): bool => $c['cost'] !== 8));
        $choice = self::choose(9, $row, 99, [2 => 5, 4 => 5, 6 => 5, 8 => 0]);
        self::assertSame(['reason' => 'row', 'source' => 'row', 'cardId' => 31, 'cost' => 6], $choice);
    }

    public function testQ635NothingAffordableMeansPass(): void
    {
        self::assertNull(self::choose(1));
        self::assertNull(self::choose(20, [], null, [2 => 0, 4 => 0, 6 => 0, 8 => 0]));
    }

    public function testQ635TheTierIsComparedByThePrintedCostNotTheEffectiveCost(): void
    {
        // 全体に -4: 印字 8 の実効コストは 4、印字 6 は 2。出力 4 でも、獲得できる最も高い「印字」の帯 8 を選ぶ
        $context = new CostContext([['amount' => -4, 'symbols' => null]]);
        $choice = self::choose(4, self::ROW, null, self::DECKS, $context);
        self::assertSame(8, $choice['cost'] ?? null);
        self::assertSame(41, $choice['cardId'] ?? null);
    }

    public function testCostReductionMakesAHigherTierAffordable(): void
    {
        // 出力 6: 補正なしなら 6 の帯。-2 の補正で 8 の帯（実効 6）に届く
        self::assertSame(6, self::choose(6, self::ROW, null)['cost'] ?? null);
        $context = new CostContext([['amount' => -2, 'symbols' => null]]);
        self::assertSame(8, self::choose(6, self::ROW, null, self::DECKS, $context)['cost'] ?? null);
    }

    public function testCostIncreaseMakesAHigherTierUnaffordable(): void
    {
        // 出力 8: 補正なしなら 8 の帯。+2 の補正で 8 の帯は実効 10 になり、6 の帯（実効 8）を選ぶ
        self::assertSame(8, self::choose(8, self::ROW, null)['cost'] ?? null);
        $context = new CostContext([['amount' => 2, 'symbols' => null]]);
        self::assertSame(6, self::choose(8, self::ROW, null, self::DECKS, $context)['cost'] ?? null);
    }

    public function testCostIncreaseCanPutUnknownOutOfReach(): void
    {
        $context = new CostContext([['amount' => 1, 'symbols' => null]]);
        self::assertSame('row', self::choose(10, self::ROW, 99, self::DECKS, $context)['reason'] ?? null);
    }

    public function testBanOnRowCardsLeavesUnknownAndTheDeckTops(): void
    {
        // 129 型の禁止（列のカード全て。山札の上と Unknown は対象外）
        $context = new CostContext([], [['scope' => 'ROW', 'max_cost' => null]]);
        self::assertSame(
            ['reason' => 'deckTop', 'source' => 'deck', 'cardId' => 0, 'cost' => 8],
            self::choose(9, self::ROW, 99, self::DECKS, $context),
        );
        self::assertSame('unknown', self::choose(10, self::ROW, 99, self::DECKS, $context)['reason'] ?? null);
    }

    public function testBanOnLowCostExploreFieldCardsRemovesTheLowTiers(): void
    {
        // 130 型の禁止（実効コスト 4 以下の探査場のカード全て）。出力 4 では何も獲得できない
        $context = new CostContext([], [['scope' => 'EXPLORE_FIELD', 'max_cost' => 4]]);
        self::assertNull(self::choose(4, self::ROW, null, self::DECKS, $context));
        self::assertSame(6, self::choose(6, self::ROW, null, self::DECKS, $context)['cost'] ?? null);
    }
}
