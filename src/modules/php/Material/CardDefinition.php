<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * 1 種類のカードの静的な定義（002 §2、008 §1.2）。
 */
final readonly class CardDefinition
{
    /**
     * @param string $cardNo カード番号（typeId を 3 桁にした文字列。'001'〜'058'）
     * @param string $id 英語識別子（CardKey の値。snake_case）
     * @param string $printedId カードに印刷された ID（表示用。'101'〜'158'）
     * @param list<Symbol> $symbols
     * @param int|null $cost 探査コスト。お守りは null
     * @param int $power 探査力の印刷値
     * @param int $fame 名声の印刷値
     * @param int $count そのカード種別の枚数
     * @param int $artCount 絵柄の数（card_art は 1〜artCount）
     * @param list<EffectDefinition> $effects
     * @param string|null $subtype 初期カードの種別（'flag'・'crew'・'ship'。017 §3.1）。それ以外は null
     * @param CardSet $set どのセットのカードか（STANDARD 58 種・ABYSS 56 種。021 §3-2）
     * @param bool $returnDock 帰還整備のバッジ（revision の return_maintain。017 §3.6。効果ではなくカードの属性）
     * @param AmuletStrength|null $amuletStrength お守りの強弱（revision の data/amulets.csv。お守り以外は null）
     * @param CardKey|null $amuletBack お守りの表裏の相手のキー（両面 1 枚。お守り以外は null）
     */
    public function __construct(
        public string $cardNo,
        public string $id,
        public string $printedId,
        public string $nameEn,
        public string $nameJa,
        public CardCategory $category,
        public array $symbols,
        public ?int $cost,
        public int $power,
        public int $fame,
        public int $count,
        public int $artCount,
        public array $effects = [],
        public ?string $subtype = null,
        public CardSet $set = CardSet::Standard,
        public bool $returnDock = false,
        public ?AmuletStrength $amuletStrength = null,
        public ?CardKey $amuletBack = null,
    ) {
    }

    /**
     * 発動条件（効果記述子の並び順）。
     *
     * @return list<Trigger>
     */
    public function triggers(): array
    {
        return array_map(static fn(EffectDefinition $e): Trigger => $e->trigger, $this->effects);
    }

    /**
     * このカードのキー（018 §3-5）。
     */
    public function key(): CardKey
    {
        return CardKey::fromTypeId((int) $this->cardNo);
    }

    /**
     * 指定のキーのカードか。カードの種類の判定はこのメソッド（と `Card::is()` など）に集める。
     */
    public function is(CardKey $key): bool
    {
        return $key->matches((int) $this->cardNo);
    }

    public function hasSymbol(Symbol $symbol): bool
    {
        return in_array($symbol, $this->symbols, true);
    }

    /**
     * 指定の発動条件（探査中なら区分も）の効果記述子を返す。
     *
     * @return list<EffectDefinition>
     */
    public function effectsFor(Trigger $trigger, ?ExploringStage $stage = null): array
    {
        return array_values(array_filter(
            $this->effects,
            static fn(EffectDefinition $e): bool => $e->trigger === $trigger && ($stage === null || $e->exploringStage === $stage),
        ));
    }
}
