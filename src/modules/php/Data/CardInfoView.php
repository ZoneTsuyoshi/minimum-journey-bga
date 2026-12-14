<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

use Bga\Games\MinimumJourney\Material\CardDefinition;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardSet;
use Bga\Games\MinimumJourney\Material\CardTexts;
use Bga\Games\MinimumJourney\Material\FaceCells;
use Bga\Games\MinimumJourney\Material\Symbol;

/**
 * ツールチップ用のカード情報（009 §6）。静的な内容で、非公開情報を含まない。既定は STANDARD の 58 種。
 * ABYSS を使うゲーム（`$abyss = true`）のときだけ、ABYSS の 56 種も含め、全カードに ABYSS 用の項目（`set`・`returnDock`・`amuletStrength`・`amuletBack`・`effects[].dockedInner`・`effects[].optional`。021 §16）を足す。
 * 既定では、STANDARD のゲームの `cardInfo` を 1 字も変えないため、これらの項目は付けない（022 §3）。
 * 英語の名前・効果テキスト・フレーバーは、渡された翻訳関数（Game の _()）で翻訳して返す。
 * 初期カードのフレーバーは絵柄ごとの配列（art − 1 の添字）、それ以外は文字列。
 * `face` はスプライトのセルの番号（絵柄 1。絵柄違いは `face + (art − 1)`）、`words` は印刷の面の画像に重ねる語（019 §3.3・§4.9）、
 * `boardWords` は盤面の面（幅 400 × 高さ 480 の単位）の効果の面に重ねる語（023 §5。座標はその単位。x・y は字の中心、size は字の大きさ）。
 */
final class CardInfoView
{
    /**
     * @param callable(string): string $translate
     * @param bool $abyss ABYSS を使うゲームか（true なら ABYSS の 56 種を含め、ABYSS 用の項目を付ける）
     * @return array<int, array{
     *     cardNo: int, printedId: string, name: string, nameEn: string, nameJa: string, cost: int|null, power: int, fame: int,
     *     symbols: list<string>, effects: list<array{trigger: string, priority: int, text: string, dockedInner?: string|null, optional?: bool}>, flavor: string|list<string>|null,
     *     face: int, words: list<array{text: string, row: int, x: float, y: float, size: float}>,
     *     boardWords: list<array{text: string, row: int, x: float, y: float, size: float}>,
     *     set?: string, returnDock?: bool, amuletStrength?: string|null, amuletBack?: int|null
     * }> カード番号 => 内容
     */
    public static function build(callable $translate, bool $abyss = false): array
    {
        $result = [];
        foreach (CardDefinitions::all($abyss ? null : CardSet::Standard) as $cardNo => $definition) {
            $result[(int) $cardNo] = self::one($definition, $translate, $abyss);
        }
        return $result;
    }

    /**
     * @param callable(string): string $translate
     * @return array{
     *     cardNo: int, printedId: string, name: string, nameEn: string, nameJa: string, cost: int|null, power: int, fame: int,
     *     symbols: list<string>, effects: list<array{trigger: string, priority: int, text: string, dockedInner?: string|null, optional?: bool}>, flavor: string|list<string>|null,
     *     face: int, words: list<array{text: string, row: int, x: float, y: float, size: float}>,
     *     boardWords: list<array{text: string, row: int, x: float, y: float, size: float}>,
     *     set?: string, returnDock?: bool, amuletStrength?: string|null, amuletBack?: int|null
     * }
     */
    private static function one(CardDefinition $definition, callable $translate, bool $abyss): array
    {
        $texts = CardTexts::get($definition->cardNo) ?? ['name' => $definition->nameEn, 'effects' => []];
        $effects = [];
        foreach ($definition->effects as $i => $effect) {
            $row = [
                'trigger' => $effect->trigger->value,
                'priority' => $effect->priority,
                'text' => $translate($texts['effects'][$i]['text'] ?? ''),
            ];
            if ($abyss) {
                // 整備中の効果の「中の発動条件」（無ければ null。ずっと働く）と、任意の効果か
                $row['dockedInner'] = $effect->dockedInner?->value;
                $row['optional'] = $effect->optional;
            }
            $effects[] = $row;
        }
        $flavor = isset($texts['flavors'])
            ? array_map($translate, $texts['flavors'])
            : (isset($texts['flavor']) ? $translate($texts['flavor']) : null);

        $card = [
            'cardNo' => (int) $definition->cardNo,
            'printedId' => $definition->printedId,
            'name' => $translate($texts['name']),
            'nameEn' => $definition->nameEn,
            'nameJa' => $definition->nameJa,
            'cost' => $definition->cost,
            'power' => $definition->power,
            'fame' => $definition->fame,
            'symbols' => array_map(static fn(Symbol $s): string => $s->value, $definition->symbols),
            'effects' => $effects,
            'flavor' => $flavor,
            'face' => FaceCells::face((int) $definition->cardNo) ?? FaceCells::BACK,
            'words' => FaceCells::words((int) $definition->cardNo),
            'boardWords' => FaceCells::boardWords((int) $definition->cardNo),
        ];
        if ($abyss) {
            $card['set'] = $definition->set->value;
            $card['returnDock'] = $definition->returnDock;
            $card['amuletStrength'] = $definition->amuletStrength?->value;
            $card['amuletBack'] = $definition->amuletBack?->typeId();
        }
        return $card;
    }
}
