<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\Symbol;

/**
 * ドロー時効果の止める条件に関する純粋な規則（010 §5・§6.2、008 §1.5）。解決順は PriorityOrder。BGA にも DB にも依存しない。
 */
final class DrawRules
{
    private function __construct()
    {
    }

    /**
     * 抑止カード 1 枚の条件を満たすか（008 §1.5 の passes）。
     * 039 は ALLOW_SYMBOL:VIRGO_CLUSTER（引いた時点のシンボルに含むものだけ通す。J4）、
     * 053 は ALLOW_SAME_OWNER（持ち主が抑止カードの持ち主と同じものだけ通す）。
     *
     * @param list<Symbol> $symbols 引いた時点のカードのシンボル（付加カードのシンボルを足す前）
     */
    public static function passes(string $rule, array $symbols, int $owner, int $filterOwner): bool
    {
        if ($rule === 'ALLOW_SAME_OWNER') {
            return $owner === $filterOwner;
        }
        if (str_starts_with($rule, 'ALLOW_SYMBOL:')) {
            $symbol = Symbol::tryFrom(substr($rule, strlen('ALLOW_SYMBOL:')));
            return $symbol !== null && in_array($symbol, $symbols, true);
        }
        throw new \InvalidArgumentException("unknown suppress rule: $rule");
    }
}
