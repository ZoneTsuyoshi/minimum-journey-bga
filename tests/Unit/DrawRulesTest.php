<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\DrawRules;
use Bga\Games\MinimumJourney\Material\Symbol;
use PHPUnit\Framework\TestCase;

/**
 * ドロー時効果の止める条件の純粋な規則（010 §5・§6.2、008 §1.5）。解決順は PriorityOrderTest。
 */
final class DrawRulesTest extends TestCase
{
    public function testJammingAllowsOnlyVirgoCards(): void
    {
        $rule = 'ALLOW_SYMBOL:VIRGO_CLUSTER';
        self::assertTrue(DrawRules::passes($rule, [Symbol::VirgoCluster], 1, 2));
        self::assertFalse(DrawRules::passes($rule, [Symbol::SolarSystem], 1, 2));
        // 051 のように複数シンボルを持つカードは、乙女座銀河団を含むので通る
        self::assertTrue(DrawRules::passes($rule, [Symbol::Earth, Symbol::VirgoCluster], 1, 2));
    }

    public function testSuperflareAllowsOnlySameOwner(): void
    {
        self::assertTrue(DrawRules::passes('ALLOW_SAME_OWNER', [Symbol::Laniakea], 5, 5));
        self::assertFalse(DrawRules::passes('ALLOW_SAME_OWNER', [Symbol::Laniakea], 6, 5));
    }

    public function testUnknownRuleIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DrawRules::passes('NOPE', [], 1, 1);
    }
}
