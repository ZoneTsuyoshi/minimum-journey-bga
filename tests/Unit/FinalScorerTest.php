<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\FinalScorer;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\CardSet;
use Bga\Games\MinimumJourney\Material\Symbol;
use PHPUnit\Framework\TestCase;

/**
 * 名声の計算と同点処理の符号化（001 §9、008 §3.2、007 §11.2）。
 */
final class FinalScorerTest extends TestCase
{
    private static function fame(int $cardNo): int
    {
        return CardDefinitions::get(sprintf('%03d', $cardNo))->fame ?? 0;
    }

    public function testBaseFameSumsPrintedFame(): void
    {
        // 国旗 3 + 乗組員 2 + 乗組員 2 + 初期探査船 1 = 8
        self::assertSame(8, FinalScorer::baseFame([1, 2, 2, 3]));
        self::assertSame(self::fame(55) + self::fame(56), FinalScorer::baseFame([55, 56]));
        self::assertSame(0, FinalScorer::baseFame([]));
    }

    public function testCharmCardPrintedFameIsNotAdded(): void
    {
        self::assertSame(3, FinalScorer::baseFame([1, 57]));
        self::assertSame(3, FinalScorer::baseFame([1, 58]));
    }

    public function testCharmHolderGetsThePrintedFameOfTheAmuletOnce(): void
    {
        // 018 §8-4: お守りの所持者は、お守りのカードの印字の名声（157・158 は 1）を 1 回だけ足す
        $holder = FinalScorer::score([1, 2], true, false, 0);
        $other = FinalScorer::score([1, 2], false, false, 0);
        self::assertSame(5, $holder->base);
        self::assertSame(1, $holder->amuletFame);
        self::assertSame(6, $holder->fame());
        self::assertSame(0, $other->amuletFame);
        self::assertSame(5, $other->fame());
        self::assertSame(1, FinalScorer::score([1, 2], true, false, 0, 58)->amuletFame, '厄除けのお守り（158）の面でも 1');
        self::assertSame(1, FinalScorer::amuletFame(57));
        self::assertSame(1, FinalScorer::amuletFame(58));
    }

    public function testAmuletInTheDeckListIsNotCountedTwice(): void
    {
        // お守りのカードがデッキの一覧に混ざっていても、デッキの名声には入らず、お守りの名声として 1 回だけ
        self::assertSame(3 + 1, FinalScorer::score([1, 57], true, false, 0)->fame());
        self::assertSame(3, FinalScorer::score([1, 57], false, false, 0)->fame());
    }

    public function testModifierIsAddedAndDefaultsToZeroUntilCardEffects(): void
    {
        self::assertSame(7, FinalScorer::score([1, 2], false, false, 2)->fame());
        self::assertSame(0, FinalScorer::score([1, 2], false, false)->modifier);
    }

    public function testSymbolCountsCountEachSymbolOncePerCard(): void
    {
        // 051 は 5 シンボル（地球・天の川・ラニアケア・乙女座・太陽系）を持つ
        $counts = FinalScorer::symbolCounts([51, 1, 1]);
        self::assertSame(['laniakea' => 1, 'virgo' => 1, 'milkyWay' => 1, 'solar' => 1, 'abyss' => 0], $counts, '地球は同点処理に使わない');

        $only = FinalScorer::symbolCounts([4, 4, 56]);
        self::assertSame(['laniakea' => 0, 'virgo' => 0, 'milkyWay' => 0, 'solar' => 2, 'abyss' => 0], $only);
    }

    public function testCharmCardDoesNotAffectSymbolCounts(): void
    {
        self::assertSame(FinalScorer::symbolCounts([4]), FinalScorer::symbolCounts([4, 57, 58]));
        self::assertTrue(CardDefinitions::get('057')?->hasSymbol(Symbol::Amulet));
    }

    public function testAuxEncoding(): void
    {
        $zero = ['laniakea' => 0, 'virgo' => 0, 'milkyWay' => 0, 'solar' => 0, 'abyss' => 0];
        // 2 進の 6 ビットずつ（各数は 63 から引く）。上から 未確認帯域（1 ビット）・深淵・ラニアケア・乙女座・天の川・太陽系
        self::assertSame((1 << 30) - 1, FinalScorer::aux(false, $zero));
        self::assertSame(2147483647, FinalScorer::aux(true, $zero));
        self::assertSame(
            (1 << 30) + (62 << 24) + (60 << 18) + (61 << 12) + (62 << 6) + 63,
            FinalScorer::aux(true, ['laniakea' => 3, 'virgo' => 2, 'milkyWay' => 1, 'solar' => 0, 'abyss' => 1]),
        );
    }

    public function testAuxOrdersTheTieBreakersInPriority(): void
    {
        $few = static fn(int $a, int $l, int $v, int $m, int $s): array
            => ['laniakea' => $l, 'virgo' => $v, 'milkyWay' => $m, 'solar' => $s, 'abyss' => $a];

        // 1. 未確認帯域の獲得が、シンボルの少なさより優先
        self::assertGreaterThan(FinalScorer::aux(false, $few(0, 0, 0, 0, 0)), FinalScorer::aux(true, $few(9, 9, 9, 9, 9)));
        // 2. 深淵が少ない方が、ラニアケア・乙女座・天の川・太陽系より優先
        self::assertGreaterThan(FinalScorer::aux(false, $few(2, 0, 0, 0, 0)), FinalScorer::aux(false, $few(1, 9, 9, 9, 9)));
        // 3. ラニアケア → 4. 乙女座 → 5. 天の川 → 6. 太陽系
        self::assertGreaterThan(FinalScorer::aux(false, $few(0, 2, 0, 0, 0)), FinalScorer::aux(false, $few(0, 1, 9, 9, 9)));
        self::assertGreaterThan(FinalScorer::aux(false, $few(0, 0, 2, 0, 0)), FinalScorer::aux(false, $few(0, 0, 1, 9, 9)));
        self::assertGreaterThan(FinalScorer::aux(false, $few(0, 0, 0, 2, 0)), FinalScorer::aux(false, $few(0, 0, 0, 1, 9)));
        self::assertGreaterThan(FinalScorer::aux(false, $few(0, 0, 0, 0, 2)), FinalScorer::aux(false, $few(0, 0, 0, 0, 1)));
        // 全て同じなら同じ値（勝利を分かち合う）
        self::assertSame(FinalScorer::aux(false, $few(0, 1, 2, 3, 4)), FinalScorer::aux(false, $few(0, 1, 2, 3, 4)));
    }

    public function testAuxFitsInSigned32BitAndCapsCounts(): void
    {
        $huge = ['laniakea' => 500, 'virgo' => 500, 'milkyWay' => 500, 'solar' => 500, 'abyss' => 500];
        self::assertSame(0, FinalScorer::aux(false, $huge));
        self::assertSame(1 << 30, FinalScorer::aux(true, $huge));
        $at63 = ['laniakea' => 63, 'virgo' => 63, 'milkyWay' => 63, 'solar' => 63, 'abyss' => 63];
        self::assertSame(0, FinalScorer::aux(false, $at63), '63 枚で打ち切り。64 枚以上も同じ');
        $zero = ['laniakea' => 0, 'virgo' => 0, 'milkyWay' => 0, 'solar' => 0, 'abyss' => 0];
        self::assertLessThanOrEqual(2147483647, FinalScorer::aux(true, $zero));
        self::assertGreaterThanOrEqual(0, FinalScorer::aux(false, $huge));
    }

    /**
     * 5A の符号化（10 進の 2 桁ずつ。上限 99）。新しい符号化が、深淵 0 枚のとき同じ順位を出すことの参照用。
     *
     * @param array{laniakea: int, virgo: int, milkyWay: int, solar: int} $symbols
     */
    private static function oldAux(bool $unknownAcquired, array $symbols): int
    {
        $cap = static fn(int $n): int => 99 - min($n, 99);
        return ($unknownAcquired ? 100000000 : 0)
            + $cap($symbols['laniakea']) * 1000000
            + $cap($symbols['virgo']) * 10000
            + $cap($symbols['milkyWay']) * 100
            + $cap($symbols['solar']);
    }

    public function testNewAuxGivesTheSameRankingAsTheOldEncodingWhenThereIsNoAbyss(): void
    {
        mt_srand(46);
        $make = static function (): array {
            // 小さい数に偏らせて、同値・隣り合う値の組をたくさん作る
            $n = static fn(): int => mt_rand(0, 3) === 0 ? mt_rand(0, 40) : mt_rand(0, 3);
            return [mt_rand(0, 1) === 1, ['laniakea' => $n(), 'virgo' => $n(), 'milkyWay' => $n(), 'solar' => $n()]];
        };
        for ($i = 0; $i < 20000; $i++) {
            [$ua, $a] = $make();
            [$ub, $b] = $make();
            $oldA = self::oldAux($ua, $a);
            $oldB = self::oldAux($ub, $b);
            $newA = FinalScorer::aux($ua, $a + ['abyss' => 0]);
            $newB = FinalScorer::aux($ub, $b + ['abyss' => 0]);
            self::assertSame($oldA <=> $oldB, $newA <=> $newB, "pair $i");
        }
    }

    public function testScoreCombinesEverything(): void
    {
        // 国旗 3、乗組員 2、未確認帯域 10 + 太陽系の 004（名声 0）
        $score = FinalScorer::score([1, 2, 56, 4], true, true, 0);
        self::assertSame(15, $score->base);
        self::assertSame(16, $score->fame());
        self::assertTrue($score->unknownAcquired);
        self::assertSame(1, $score->symbols['solar']);
        self::assertSame(FinalScorer::aux(true, $score->symbols), $score->aux);
    }

    public function testEarthCountIsCountedSeparatelyAndNotUsedForTies(): void
    {
        // 051 は地球を含む 5 シンボル。地球の枚数が違っても aux は変わらない（001 §9-3）
        self::assertSame(1, FinalScorer::earthCount([51]));
        self::assertSame(0, FinalScorer::earthCount([]));
        $a = FinalScorer::score([4], false, false, 0);
        $b = FinalScorer::score([4, 1, 1], false, false, 0);
        self::assertSame($a->symbols, $b->symbols);
        self::assertSame($a->aux, $b->aux, '国旗・乗組員のシンボルが同点処理の 4 種に含まれなければ aux は同じ');
    }

    public function testMultiSymbolCardLosesToSingleSymbolCardOnTheSameTier(): void
    {
        // 051（4 種すべて）は 004（太陽系のみ）より同点処理で不利。全く同じデッキなら同値（共同勝利）
        $multi = FinalScorer::score([51], false, false, 0);
        $single = FinalScorer::score([4], false, false, 0);
        self::assertGreaterThan($multi->aux, $single->aux);
        self::assertSame(FinalScorer::score([4, 1], false, false, 0)->aux, FinalScorer::score([1, 4], false, false, 0)->aux);
    }

    public function testAbyssCardsAreCountedAndA130IsNot(): void
    {
        // 深淵のカード（コスト 10。所属が深淵）は数える。A130（所属はラニアケア。深淵は効果で参照するだけ）は数えない
        $abyssCards = CardDefinitions::bySymbol(Symbol::Abyss, CardSet::Abyss);
        self::assertNotEmpty($abyssCards);
        $one = (int) $abyssCards[0]->cardNo;
        self::assertSame(1, FinalScorer::symbolCounts([$one])['abyss']);
        self::assertSame(2, FinalScorer::symbolCounts([$one, $one, 1])['abyss']);
        $a130 = CardKey::PitchBlackMap->typeId();
        $counts = FinalScorer::symbolCounts([$a130]);
        self::assertSame(0, $counts['abyss']);
        self::assertSame(1, $counts['laniakea']);
        // 深淵が少ない人が同点で上位。未確認帯域の獲得は深淵より優先
        self::assertGreaterThan(FinalScorer::score([$one], false, false, 0)->aux, FinalScorer::score([4], false, false, 0)->aux);
        self::assertGreaterThan(FinalScorer::score([4], false, false, 0)->aux, FinalScorer::score([$one], false, true, 0)->aux);
    }
}
