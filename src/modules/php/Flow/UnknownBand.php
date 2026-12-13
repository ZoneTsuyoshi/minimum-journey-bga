<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\CardCategory;
use Bga\Games\MinimumJourney\Material\CardDefinitions;

/**
 * 未確認帯域（Unknown）のカードの判定（021 §7-3）。カード番号（156）の決め打ちでなく、カードの区分
 * （`CardCategory::UnknownBand`）で判定する。156（無印）・A153（Unknown II）・A154（Unknown III）が同じ区分で、
 * 探査コストは使う Unknown のカードの定義から取る（156 は 10、A153 は 12、A154 は 13）。
 */
final class UnknownBand
{
    private function __construct()
    {
    }

    /**
     * この typeId のカードが Unknown 区分か。定義のない番号は false。
     */
    public static function is(int $typeId): bool
    {
        return CardDefinitions::get(sprintf('%03d', $typeId))?->category === CardCategory::UnknownBand;
    }

    /**
     * この Unknown のカードの探査コスト（定義の値。Unknown 区分でなければ、156 の既定 `ExploreRules::UNKNOWN_COST`）。
     */
    public static function cost(int $typeId): int
    {
        $definition = CardDefinitions::get(sprintf('%03d', $typeId));
        return $definition !== null && $definition->category === CardCategory::UnknownBand
            ? ($definition->cost ?? ExploreRules::UNKNOWN_COST)
            : ExploreRules::UNKNOWN_COST;
    }
}
