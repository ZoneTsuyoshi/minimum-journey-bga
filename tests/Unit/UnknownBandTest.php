<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Ai\AiExplorePolicy;
use Bga\Games\MinimumJourney\Flow\ExploreRules;
use Bga\Games\MinimumJourney\Flow\UnknownBand;
use Bga\Games\MinimumJourney\Material\CardKey;
use PHPUnit\Framework\TestCase;

/**
 * Unknown の判定は、カード番号 156 の決め打ちでなく、カードの区分（UnknownBand）で行う（021 §7-3）。
 */
final class UnknownBandTest extends TestCase
{
    public function testAllThreeUnknownCardsAreRecognisedByCategory(): void
    {
        foreach ([CardKey::Unknown, CardKey::UnknownIi, CardKey::UnknownIii] as $key) {
            self::assertTrue(UnknownBand::is($key->typeId()), $key->value);
        }
        self::assertSame([10, 12, 13], [
            UnknownBand::cost(CardKey::Unknown->typeId()),
            UnknownBand::cost(CardKey::UnknownIi->typeId()),
            UnknownBand::cost(CardKey::UnknownIii->typeId()),
        ]);
    }

    public function testOtherCardsAreNotUnknown(): void
    {
        foreach ([CardKey::Flag, CardKey::ColonyCamp, CardKey::WardCharm, CardKey::SendOffCharm] as $key) {
            self::assertFalse(UnknownBand::is($key->typeId()), $key->value);
        }
        self::assertFalse(UnknownBand::is(0));
        self::assertFalse(UnknownBand::is(99999));
        // Unknown でないカードのコストは 156 の既定
        self::assertSame(ExploreRules::UNKNOWN_COST, UnknownBand::cost(CardKey::Flag->typeId()));
    }

    public function testTheUnknownTargetUsesTheCostOfTheUnknownCardInPlay(): void
    {
        // 出力 11: 156（10）は探査できるが、A153（12）は探査できない
        $rule = static fn(int $unknownCost): array => ExploreRules::targets(11, [], 77, [], null, 0, $unknownCost);
        self::assertSame(['cardId' => 77, 'effectiveCost' => 10], $rule(10)['unknownTarget']);
        self::assertNull($rule(12)['unknownTarget']);
        self::assertSame(['cardId' => 77, 'effectiveCost' => 12], ExploreRules::targets(12, [], 77, [], null, 0, 12)['unknownTarget']);
        // 既定は 156 の 10
        self::assertSame(['cardId' => 77, 'effectiveCost' => 10], ExploreRules::targets(10, [], 77, [])['unknownTarget']);
    }

    public function testTheAiReportsTheCostOfTheUnknownCardInPlay(): void
    {
        $targets = ['rowTargets' => [], 'unknownTarget' => ['cardId' => 5, 'effectiveCost' => 12], 'deckTargets' => []];
        self::assertSame(10, AiExplorePolicy::choose($targets)['cost'] ?? null);
        self::assertSame(12, AiExplorePolicy::choose($targets, 12)['cost'] ?? null);
    }
}
