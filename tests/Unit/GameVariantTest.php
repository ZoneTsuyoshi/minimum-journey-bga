<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Setup\GameVariant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ゲームオプション 103〜105 と人数から、ABYSS・コスト 10・探査カードの選び方を決める判定（021 §12-1）。
 */
final class GameVariantTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int|null, int|null, int|null, bool, bool, int}>
     */
    public static function cases(): iterable
    {
        // 人数, 103, 104, 105 => abyss, cost10, cardSelection
        yield 'no option values (old table)' => [3, null, null, null, false, false, 1];
        yield 'standard only' => [3, 1, 2, 2, false, false, 2];
        yield 'standard only ignores cost 10 option' => [4, 1, 2, 1, false, false, 1];
        yield 'abyss with cost 10' => [3, 2, 2, 1, true, true, 1];
        yield 'abyss without cost 10' => [4, 2, 1, 1, true, false, 1];
        yield 'abyss prefer abyss' => [4, 2, 2, 2, true, true, 2];
        yield 'abyss without 104 uses the default (yes)' => [3, 2, null, null, true, true, 1];
        yield 'two humans (AI) is the same as 3-4' => [2, 2, 1, 2, true, false, 2];
        yield 'two humans standard' => [2, 1, null, null, false, false, 1];
        yield 'five players always abyss and cost 10' => [5, 1, 1, 1, true, true, 1];
        yield 'five players with no option values' => [5, null, null, null, true, true, 1];
        yield 'six players ignore hidden options' => [6, 1, 1, 2, true, true, 2];
        yield 'unknown option values fall back' => [3, 7, 7, 7, false, false, 1];
    }

    #[DataProvider('cases')]
    public function testFromOptions(int $players, ?int $expansion, ?int $cost10Option, ?int $selection, bool $abyss, bool $cost10, int $cardSelection): void
    {
        $variant = GameVariant::fromOptions($players, $expansion, $cost10Option, $selection);
        self::assertSame($abyss, $variant->abyss);
        self::assertSame($cost10, $variant->cost10);
        self::assertSame($cardSelection, $variant->cardSelection);
    }

    public function testStrongCharmOptionDefaultsToSendOff(): void
    {
        self::assertSame(GameVariant::STRONG_SEND_OFF, GameVariant::fromOptions(5, null, null, null)->strongCharm);
        self::assertSame(GameVariant::STRONG_SEND_OFF, GameVariant::fromOptions(5, null, null, null, 1)->strongCharm);
        self::assertSame(GameVariant::STRONG_FORTUNE, GameVariant::fromOptions(6, null, null, null, 2)->strongCharm);
        self::assertSame(GameVariant::STRONG_SEND_OFF, GameVariant::fromOptions(6, null, null, null, 9)->strongCharm);
        self::assertSame(GameVariant::STRONG_SEND_OFF, GameVariant::standard()->strongCharm);
    }

    public function testStandardIsTheDefault(): void
    {
        $variant = GameVariant::standard();
        self::assertFalse($variant->abyss);
        self::assertFalse($variant->cost10);
        self::assertSame(GameVariant::SELECTION_ALL, $variant->cardSelection);
    }
}
