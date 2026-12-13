<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 名声変動の効果（018 §4-4。123・124・135・142・144）の合計。
 * カードの定義（`Trigger::FameChange` の `FAME_BONUS`）を読んで、デッキにあるカードごとに独立に加算する。評価に順序の依存は無い。
 * お守りはデッキではなく、シンボルは [お守り] だけなので、数えるシンボルには該当しない（002 No.19）。
 *
 * rule（params）:
 * - `COUNT_SYMBOL`: デッキの `symbol`（`symbols` なら、そのどれか 1 つでも）を持つカードの枚数を `per` で割った商（切り捨て。`per` 省略は 1）。A130 は `symbols`
 * - `COUNT_TRIGGER`: デッキの、発動条件 `trigger`（power-change／fame-change。整備中(…) の中の発動条件も含む）を持つカードの枚数を `per` で割った商（A137・A141）
 * - `VOID_COUNT`: 除外場（共通）のカードの枚数を `per` で割った商。`max` があれば上限（A142）
 * - `KIND_COUNT`: デッキの所属の種類数を `per` で割った商（所属は 6 種。お守りと [未確認帯域] は数えない。Q805）
 * - `PAIR_SYMBOLS`: `symbols`（2 種）のアイコンの組の数 ＝ それぞれを持つカードの枚数の小さい方（Q064・Q142）
 * - `HOLDS_CHARM`: お守りを保持していれば `amount`
 */
final class FameModifiers
{
    /**
     * 所属の種類（6 種。[深淵] はコスト 10 を入れないゲームでは 0 枚なので、5A と結果が変わらない。Q805）。
     * お守りと [未確認帯域] は含まない。
     */
    private const KINDS = [Symbol::Earth, Symbol::SolarSystem, Symbol::MilkyWay, Symbol::VirgoCluster, Symbol::Laniakea, Symbol::Abyss];

    private function __construct()
    {
    }

    /**
     * @param list<int> $deckCardNos デッキ（山札・準備場・獲得・裏向き。除外を除く）のカード番号。重複あり
     * @param bool $isCharmHolder 帰還フェイズ①の移動後のお守りの所持者か（144 が使う）
     * @param int $voidCount 除外場（共通）のカードの枚数（A142 が使う）
     */
    public static function total(array $deckCardNos, bool $isCharmHolder, int $voidCount = 0): int
    {
        $total = 0;
        foreach ($deckCardNos as $cardNo) {
            $definition = CardDefinitions::get(sprintf('%03d', $cardNo));
            foreach ($definition?->effectsFor(Trigger::FameChange) ?? [] as $effect) {
                if ($effect->kind === EffectKind::FameBonus) {
                    $total += self::bonus($effect, $deckCardNos, $isCharmHolder, $voidCount);
                }
            }
        }

        return $total;
    }

    /**
     * @param list<int> $deckCardNos
     */
    private static function bonus(EffectDefinition $effect, array $deckCardNos, bool $isCharmHolder, int $voidCount): int
    {
        $params = $effect->params;
        $per = max(1, (int) ($params['per'] ?? 1));

        return match ($params['rule'] ?? null) {
            'COUNT_SYMBOL' => intdiv(self::countWithAny($deckCardNos, self::symbolsOf($params)), $per),
            'COUNT_TRIGGER' => intdiv(self::countTrigger($deckCardNos, Trigger::from((string) $params['trigger'])), $per),
            'VOID_COUNT' => min(isset($params['max']) ? (int) $params['max'] : PHP_INT_MAX, intdiv($voidCount, $per)),
            'KIND_COUNT' => intdiv(self::kindCount($deckCardNos), $per),
            'PAIR_SYMBOLS' => self::pairCount($deckCardNos, array_map(static fn(string $s): Symbol => Symbol::from($s), (array) $params['symbols'])),
            'HOLDS_CHARM' => $isCharmHolder ? (int) ($params['amount'] ?? 1) : 0,
            default => throw new \LogicException('unknown fame-change rule: ' . (string) ($params['rule'] ?? '')),
        };
    }

    /**
     * 効果の params の `symbols`（複数）か `symbol`（1 つ）。
     *
     * @param array<string, mixed> $params
     * @return list<Symbol>
     */
    private static function symbolsOf(array $params): array
    {
        $symbols = [];
        foreach (isset($params['symbols']) ? (array) $params['symbols'] : [$params['symbol'] ?? ''] as $name) {
            $symbols[] = Symbol::from((string) $name);
        }
        return $symbols;
    }

    /**
     * 指定のシンボルのどれか 1 つでも持つカードの枚数（複数持っていても 1 枚。A130 の [ラニアケア]／[深淵]）。
     *
     * @param list<int> $cardNos
     * @param list<Symbol> $symbols
     */
    private static function countWithAny(array $cardNos, array $symbols): int
    {
        $count = 0;
        foreach ($cardNos as $cardNo) {
            $definition = CardDefinitions::get(sprintf('%03d', $cardNo));
            foreach ($symbols as $symbol) {
                if ($definition !== null && $definition->hasSymbol($symbol)) {
                    $count++;
                    break;
                }
            }
        }
        return $count;
    }

    /**
     * 発動条件 $trigger を持つカードの枚数。整備中(…) は、中の発動条件で数える（A141 自身も [探査力変動] を持つ）。
     *
     * @param list<int> $cardNos
     */
    private static function countTrigger(array $cardNos, Trigger $trigger): int
    {
        $count = 0;
        foreach ($cardNos as $cardNo) {
            foreach (CardDefinitions::get(sprintf('%03d', $cardNo))?->effects ?? [] as $effect) {
                if ($effect->trigger === $trigger || ($effect->trigger === Trigger::Docked && $effect->dockedInner === $trigger)) {
                    $count++;
                    break;
                }
            }
        }
        return $count;
    }

    /**
     * @param list<int> $cardNos
     */
    private static function kindCount(array $cardNos): int
    {
        $kinds = 0;
        foreach (self::KINDS as $symbol) {
            if (self::countWith($cardNos, $symbol) > 0) {
                $kinds++;
            }
        }
        return $kinds;
    }

    /**
     * @param list<int> $cardNos
     * @param list<Symbol> $symbols
     */
    private static function pairCount(array $cardNos, array $symbols): int
    {
        $counts = array_map(static fn(Symbol $symbol): int => self::countWith($cardNos, $symbol), $symbols);
        return $counts === [] ? 0 : min($counts);
    }

    /**
     * 指定のシンボルを（複数のうち 1 つでも）持つカードの枚数。
     *
     * @param list<int> $cardNos
     */
    private static function countWith(array $cardNos, Symbol $symbol): int
    {
        $count = 0;
        foreach ($cardNos as $cardNo) {
            $definition = CardDefinitions::get(sprintf('%03d', $cardNo));
            if ($definition !== null && $definition->hasSymbol($symbol)) {
                $count++;
            }
        }
        return $count;
    }
}
