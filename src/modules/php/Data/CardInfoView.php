<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

use Bga\Games\MinimumJourney\Material\CardDefinition;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardTexts;
use Bga\Games\MinimumJourney\Material\FaceCells;
use Bga\Games\MinimumJourney\Material\Symbol;

/**
 * ツールチップ用のカード情報（009 §6）。全 58 種の静的な内容で、非公開情報を含まない。
 * 英語の名前・効果テキスト・フレーバーは、渡された翻訳関数（Game の _()）で翻訳して返す。
 * 初期カードのフレーバーは絵柄ごとの配列（art − 1 の添字）、それ以外は文字列。
 * `face` はスプライトのセルの番号（絵柄 1。絵柄違いは `face + (art − 1)`）、`words` は画像に重ねる語（019 §3.3・§4.9）。
 */
final class CardInfoView
{
    /**
     * @param callable(string): string $translate
     * @return array<int, array{
     *     cardNo: int, printedId: string, name: string, nameEn: string, nameJa: string, cost: int|null, power: int, fame: int,
     *     symbols: list<string>, effects: list<array{trigger: string, priority: int, text: string}>, flavor: string|list<string>|null,
     *     face: int, words: list<array{text: string, row: int, x: float, y: float, size: float}>
     * }> カード番号 => 内容
     */
    public static function build(callable $translate): array
    {
        $result = [];
        foreach (CardDefinitions::all() as $cardNo => $definition) {
            $result[(int) $cardNo] = self::one($definition, $translate);
        }
        return $result;
    }

    /**
     * @param callable(string): string $translate
     * @return array{
     *     cardNo: int, printedId: string, name: string, nameEn: string, nameJa: string, cost: int|null, power: int, fame: int,
     *     symbols: list<string>, effects: list<array{trigger: string, priority: int, text: string}>, flavor: string|list<string>|null,
     *     face: int, words: list<array{text: string, row: int, x: float, y: float, size: float}>
     * }
     */
    private static function one(CardDefinition $definition, callable $translate): array
    {
        $texts = CardTexts::get($definition->cardNo) ?? ['name' => $definition->nameEn, 'effects' => []];
        $effects = [];
        foreach ($definition->effects as $i => $effect) {
            $effects[] = [
                'trigger' => $effect->trigger->value,
                'priority' => $effect->priority,
                'text' => $translate($texts['effects'][$i]['text'] ?? ''),
            ];
        }
        $flavor = isset($texts['flavors'])
            ? array_map($translate, $texts['flavors'])
            : (isset($texts['flavor']) ? $translate($texts['flavor']) : null);

        return [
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
        ];
    }
}
