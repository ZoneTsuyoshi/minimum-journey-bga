<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength
// 生成物。手で編集しない。`node scripts/import-revised-faces.mjs --source <revision のチェックアウト>` で作る（019 §3.3）。
// 取り込んだ revision のコミット: 11466b1a7cb821a89fafd324d7a4cd39bfd211ca（scripts/data/revised-source.json に面ごとの SHA-256 がある）

namespace Bga\Games\MinimumJourney\Material;

/**
 * カードの絵（スプライトのセル。face index）と、画像に重ねる語の値（019 §3.3・§4.9）。
 * セルの番号は 019 §3.2 の固定の並びで、追記だけにする。印刷の ID が付け替わっても動かない。
 */
final class FaceCells
{
    /** 裏面の face index */
    public const BACK = 27;

    /** @var array<int, int> typeId => 絵柄 1 の face index（国旗・乗組員・初期探査船は絵柄の数だけ連続したセル） */
    private const FACES = [
        1 => 0,
        2 => 6,
        3 => 18,
        56 => 24,
        57 => 25,
        58 => 26,
        4 => 28,
        5 => 29,
        6 => 30,
        7 => 31,
        8 => 32,
        9 => 33,
        10 => 34,
        11 => 35,
        12 => 36,
        13 => 37,
        14 => 38,
        15 => 39,
        16 => 40,
        17 => 41,
        18 => 42,
        19 => 43,
        20 => 44,
        21 => 45,
        22 => 46,
        23 => 47,
        24 => 48,
        25 => 49,
        26 => 50,
        27 => 51,
        28 => 52,
        29 => 53,
        30 => 54,
        31 => 55,
        32 => 56,
        33 => 57,
        34 => 58,
        35 => 59,
        36 => 60,
        37 => 61,
        38 => 62,
        39 => 63,
        40 => 64,
        41 => 65,
        42 => 66,
        43 => 67,
        44 => 68,
        45 => 69,
        46 => 70,
        47 => 71,
        48 => 72,
        49 => 73,
        50 => 74,
        51 => 75,
        52 => 76,
        53 => 77,
        54 => 78,
        55 => 79,
    ];

    /** @var array<int, list<array{text: string, row: int, x: float, y: float, size: float}>> typeId => 語（効果アイコンの式の中の字。中心 x・y と大きさは設計寸法 756×1056 の px） */
    private const WORDS = [
        8 => [['text' => 'COPY', 'row' => 1, 'x' => 224.6, 'y' => 752.2, 'size' => 31.81]],
        15 => [['text' => 'MIN', 'row' => 1, 'x' => 278.2, 'y' => 693.5, 'size' => 31.81]],
        27 => [['text' => 'LAST', 'row' => 1, 'x' => 278.2, 'y' => 693.5, 'size' => 31.81]],
        28 => [['text' => 'MUST', 'row' => 1, 'x' => 237.5, 'y' => 752.2, 'size' => 30.29]],
        29 => [['text' => 'MUST', 'row' => 1, 'x' => 237.5, 'y' => 752.2, 'size' => 30.29]],
        37 => [['text' => 'LAST', 'row' => 1, 'x' => 278.2, 'y' => 693.5, 'size' => 31.81]],
        38 => [['text' => 'FIRST', 'row' => 1, 'x' => 277.9, 'y' => 693.5, 'size' => 31.51]],
        39 => [['text' => 'ONLY', 'row' => 1, 'x' => 222.0, 'y' => 752.2, 'size' => 22.57]],
        40 => [['text' => 'FIRST', 'row' => 2, 'x' => 277.9, 'y' => 863.6, 'size' => 31.51]],
        49 => [['text' => 'WAIT', 'row' => 1, 'x' => 288.4, 'y' => 722.9, 'size' => 30.29]],
        54 => [['text' => 'MUST', 'row' => 1, 'x' => 237.5, 'y' => 752.2, 'size' => 30.29]],
        57 => [['text' => 'R≧2', 'row' => 1, 'x' => 251.4, 'y' => 693.5, 'size' => 31.81]],
    ];

    /**
     * typeId の絵柄 1 の face index。絵柄違いは `face + (art - 1)`。未知の typeId は null。
     */
    public static function face(int $typeId): ?int
    {
        return self::FACES[$typeId] ?? null;
    }

    /**
     * @return list<array{text: string, row: int, x: float, y: float, size: float}> 語（無いカードは空）
     */
    public static function words(int $typeId): array
    {
        return self::WORDS[$typeId] ?? [];
    }
}
