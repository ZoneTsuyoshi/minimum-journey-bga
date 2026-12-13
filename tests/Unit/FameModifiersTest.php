<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\FameModifiers;
use Bga\Games\MinimumJourney\Flow\FinalScorer;
use PHPUnit\Framework\TestCase;

/**
 * 名声変動（018 §4-4。123・124・135・142・144。カードの定義を読む）。TC-F-1〜TC-F-5。
 */
final class FameModifiersTest extends TestCase
{
    private const DECK = [1, 2, 2, 3, 4, 19, 32, 33, 42, 45, 47, 51, 56];

    public function testTcF1TotalOfThirteenCards(): void
    {
        self::assertSame(33, FinalScorer::baseFame(self::DECK));
        // 123（032）: [地球] 5 枚 / 2 = 2、124（033）: [太陽系] 2 枚 / 2 = 1、142（042）: min(2, 4) = 2、
        // 135（045）: 5 種 / 2 = 2、148（047）: 名声変動なし（Unknown があっても 0。Q068 の改訂）
        self::assertSame(2 + 1 + 2 + 2 + 0, FameModifiers::total(self::DECK, false));
        self::assertSame(40, FinalScorer::score(self::DECK, false, false)->fame());
        self::assertSame(41, FinalScorer::score(self::DECK, true, false)->fame(), 'お守りの所持者は、お守りの印字の名声 1');
    }

    public function testTcF2ExcludedCardsAreNotCounted(): void
    {
        $deck = array_values(array_diff(self::DECK, [32]));
        // 123 の +2 が消える。[天の川銀河] は 019・033・051 の 3 枚だが、ペア数は min(2, 3) = 2
        self::assertSame(32, FinalScorer::baseFame($deck));
        self::assertSame(1 + 2 + 2, FameModifiers::total($deck, false));
        self::assertSame(37, FinalScorer::score($deck, false, false)->fame());
    }

    public function testTcF3AttachedCardIsCountedOnceAsASeparateCard(): void
    {
        self::assertSame(4, FinalScorer::baseFame([46, 18]));
        self::assertSame(0, FameModifiers::total([46, 18], false));
    }

    public function testTcF4OnlyTheCharmHolderGetsTheBoxBonus(): void
    {
        $deck = [41, 1];
        self::assertSame(1, FameModifiers::total($deck, true));
        self::assertSame(0, FameModifiers::total($deck, false));
        self::assertSame(3 + 3 + 1 + 1, FinalScorer::score($deck, true, false)->fame(), '印字 6 + 041 の +1 + お守りの +1');
        self::assertSame(6, FinalScorer::score($deck, false, false)->fame());
    }

    public function testTcF5ExcludedCardPrintedFameIsNotCounted(): void
    {
        self::assertSame(3, FinalScorer::baseFame([1]));
        self::assertSame(3 + 2, FinalScorer::baseFame([1, 13]));
    }

    public function testModifiersOnlyApplyWhenTheCardIsInTheDeck(): void
    {
        self::assertSame(0, FameModifiers::total([1, 2, 3, 51, 56], true));
        self::assertSame(0, FameModifiers::total([1, 2, 3, 51], false), '123 が無ければ [地球] が何枚あっても加算しない');
    }

    public function testMapToGloryHasNoFameChangeAnymore(): void
    {
        // 148 の「Unknown を持っていれば +3」は削除された（018 §7-2。名声は印字の 3 だけ）
        self::assertSame(0, FameModifiers::total([47], false));
        self::assertSame(0, FameModifiers::total([47, 56], false));
        self::assertSame(3 + 10, FinalScorer::score([47, 56], false, true)->fame());
    }

    public function testEarthCountOf123IsHalvedAndRoundedDown(): void
    {
        // 123 自身は [天の川銀河]。[地球] を持つのは 001〜003 と 051
        self::assertSame(0, FameModifiers::total([32, 1], false));
        self::assertSame(1, FameModifiers::total([32, 1, 2], false), '2 枚で +1');
        self::assertSame(1, FameModifiers::total([32, 1, 2, 3], false), '3 枚は端数を切り捨てて +1');
        self::assertSame(2, FameModifiers::total([32, 1, 2, 3, 51], false), '4 枚で +2');
    }

    public function testSolarCountOf124IsHalvedAndRoundedDown(): void
    {
        self::assertSame(0, FameModifiers::total([33, 4], false));
        self::assertSame(1, FameModifiers::total([33, 4, 5], false), '[太陽系] 2 枚で +1');
        self::assertSame(1, FameModifiers::total([33, 4, 5, 6], false), '3 枚は切り捨てて +1');
    }

    public function testKindCountOf135IsHalvedAndIgnoresTheCharmAndUnknownBand(): void
    {
        // 所属の種類数 / 2（切り捨て。Q146）。135 自身は [乙女座銀河団]。お守り・[未確認帯域] は種類に入らない（Q805）
        self::assertSame(0, FameModifiers::total([45, 57], false), '種類は 135 自身の 1 種だけ');
        self::assertSame(0, FameModifiers::total([45, 56], false));
        self::assertSame(1, FameModifiers::total([45, 1], false), '2 種類で +1');
        self::assertSame(1, FameModifiers::total([45, 1, 4], false), '3 種類は切り捨てて +1');
        self::assertSame(2, FameModifiers::total([45, 1, 4, 19], false), '4 種類で +2');
        self::assertSame(2, FameModifiers::total([45, 51], false), '151 は 5 シンボルを持つので 5 種類で +2');
    }

    public function testPairCountOf042UsesTheSmallerSide(): void
    {
        // 042 自身は [乙女座銀河団]。[太陽系] 3 枚、[天の川銀河] 1 枚 → 1 ペア
        self::assertSame(1, FameModifiers::total([42, 4, 5, 6, 19], false));
        self::assertSame(0, FameModifiers::total([42, 4, 5], false));
        // Q142: 両方を持つカード（151）だけでも 1 組。Q064: アイコンの数で組む（両方を持つ 1 枚と [太陽系] だけの 1 枚は 1 組）
        self::assertSame(1, FameModifiers::total([42, 51], false));
        self::assertSame(1, FameModifiers::total([42, 51, 4], false));
    }

    public function testPurificationWandNeedsTheCharm(): void
    {
        // 144: お守りを保持していれば +1（Q449 の名称変更のみ）
        self::assertSame(1, FameModifiers::total([41], true));
        self::assertSame(0, FameModifiers::total([41], false));
    }
}
