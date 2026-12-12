<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\Symbol;

/**
 * 探査力変動の計算中の、準備場のカード 1 枚（付加カードがあれば合成した 1 つ）の作業用の状態（018 §6-2・§6-4）。
 * PowerMod の内部でだけ使う。
 *
 * @internal
 */
final class PowerModNode
{
    /**
     * @param list<string> $cardNos 自身と付加カードの 3 桁のカード番号
     * @param list<Symbol> $symbols 自身と付加カードのシンボル
     * @param list<string> $subtypes 本体（付加カードではない）の種別（'flag'・'crew'・'ship'。初期カードでなければ空。008 N-4 (a)）
     * @param int $fame 自身と付加カードの名声の合計
     * @param bool $hasPowerChange 自身または付加カードが、探査力変動の効果を（印刷で）持つか。発動の有無（active）とは関係ない
     * @param bool $hasFameChange 自身または付加カードが、名声変動の効果を持つか
     * @param int $power 現在の探査力
     * @param bool $active この node の探査力変動が発動するか
     */
    public function __construct(
        public readonly PrepCardInput $input,
        public readonly array $cardNos,
        public readonly array $symbols,
        public readonly array $subtypes,
        public readonly int $fame,
        public readonly bool $hasPowerChange,
        public readonly bool $hasFameChange,
        public int $power,
        public bool $active,
    ) {
    }

    public function hasSymbol(Symbol $symbol): bool
    {
        return in_array($symbol, $this->symbols, true);
    }
}
