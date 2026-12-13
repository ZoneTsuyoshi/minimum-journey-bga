<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\Symbol;

/**
 * 探査中の効果による探査コストの補正と探査禁止（008 §4.2・§4.3、018 §8-2）の純粋な部分。
 * 補正は全て加算し、下限は 0。シンボル条件は、列のカードと 056 には自身のシンボルで、
 * 探査山札の上には山札に対応するシンボル（効果なしのカードとして）で判定する（008 N-2）。
 * 禁止は、129 が列のカード全て（山札の上と 056 は対象外。016 No.20）、130 が「実効コスト N 以下」の探査場のカード全て
 * （列・探査山札の上・056。補正を反映した後のコストで見る。Q070・Q135・Q136）。
 *
 * @phpstan-type Mod array{amount: int, symbols: list<Symbol>|null}
 * @phpstan-type Ban array{scope: string, max_cost: int|null}
 */
final class CostContext
{
    /**
     * @param list<Mod> $mods 補正（symbols が null なら全てに作用、あればそのいずれかを持つカードだけ）
     * @param list<Ban> $bans 探査禁止（scope は 'ROW'（列のカード全て）か 'EXPLORE_FIELD'（max_cost 以下の探査場のカード））
     */
    public function __construct(
        private readonly array $mods = [],
        private readonly array $bans = [],
    ) {
    }

    /**
     * 探査山札のコストに対応するシンボル（001 §2）。
     */
    public static function pileSymbol(int $cost): Symbol
    {
        return match ($cost) {
            2 => Symbol::SolarSystem,
            4 => Symbol::MilkyWay,
            6 => Symbol::VirgoCluster,
            10 => Symbol::Abyss, // コスト 10 の山札の上は、[深淵] の効果なしのカードとして扱う（016 §4-5）
            default => Symbol::Laniakea,
        };
    }

    /**
     * @param list<Symbol> $symbols 対象のシンボル
     */
    public function effective(int $printedCost, array $symbols): int
    {
        $total = $printedCost;
        foreach ($this->mods as $mod) {
            if ($mod['symbols'] === null || self::overlaps($mod['symbols'], $symbols)) {
                $total += $mod['amount'];
            }
        }
        return max(0, $total);
    }

    /**
     * 探査禁止か。$source は 'row'（列のカード）・'deck'（探査山札の上）・'unknown'（未確認帯域）、
     * $effectiveCost は補正を反映した後のコスト。
     */
    public function banned(string $source, int $effectiveCost): bool
    {
        foreach ($this->bans as $ban) {
            if ($ban['scope'] === 'ROW') {
                if ($source === 'row') {
                    return true;
                }
            } elseif ($ban['max_cost'] !== null && $effectiveCost <= $ban['max_cost']) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<Symbol> $a
     * @param list<Symbol> $b
     */
    private static function overlaps(array $a, array $b): bool
    {
        foreach ($a as $symbol) {
            if (in_array($symbol, $b, true)) {
                return true;
            }
        }
        return false;
    }
}
