<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\Symbol;

/**
 * 名声の計算と同点処理の符号化（001 §9、008 §3.2、007 §11.2）の純粋な部分。
 * 名声 ＝ デッキのカードの印字の名声の合計 ＋ 名声変動 ＋ 持っているお守りの印字の名声（018 §8-4、017 U-14）。
 * お守りはデッキに含まれないので、デッキの名声（baseFame）とは別に 1 回だけ足す。
 */
final class FinalScorer
{
    /** 同点処理の各シンボルの枚数の上限（6 ビットで表す。021 §6-8） */
    private const SYMBOL_CAP = 63;
    private const SYMBOL_BITS = 6;

    private function __construct()
    {
    }

    /**
     * @param list<int> $deckCardNos デッキのカード番号（山札・準備場・獲得・裏向き・付加カード。除外とお守りを含まない）
     * @param bool $isCharmHolder 帰還フェイズ①の移動後のお守りの所持者か
     * @param bool $unknownAcquired 未確認帯域の獲得者か
     * @param int|null $modifier 名声変動の合計。null なら FameModifiers から計算する
     * @param int|null $amuletCardNo 持っているお守りのカード番号（typeId）。null なら 157（表裏とも印字の名声は同じ）
     * @param int $voidCount 除外場（共通）のカードの枚数（A142 の名声変動）
     */
    public static function score(
        array $deckCardNos,
        bool $isCharmHolder,
        bool $unknownAcquired,
        ?int $modifier = null,
        ?int $amuletCardNo = null,
        int $voidCount = 0,
    ): FinalScore {
        $symbols = self::symbolCounts($deckCardNos);
        return new FinalScore(
            self::baseFame($deckCardNos),
            $modifier ?? FameModifiers::total($deckCardNos, $isCharmHolder, $voidCount),
            $isCharmHolder ? self::amuletFame($amuletCardNo ?? CardKey::SafeVoyageCharm->typeId()) : 0,
            $unknownAcquired,
            $symbols,
            self::aux($unknownAcquired, $symbols),
        );
    }

    /**
     * お守りのカードの印字の名声。
     */
    public static function amuletFame(int $cardNo): int
    {
        return CardDefinitions::get(sprintf('%03d', $cardNo))->fame ?? 0;
    }

    /**
     * デッキのカードの印字の名声の合計。お守りのカードが混ざっていても足さない（お守りの名声は amuletFame）。
     *
     * @param list<int> $cardNos
     */
    public static function baseFame(array $cardNos): int
    {
        $sum = 0;
        foreach ($cardNos as $cardNo) {
            $definition = CardDefinitions::get(sprintf('%03d', $cardNo));
            if ($definition !== null && !$definition->hasSymbol(Symbol::Amulet)) {
                $sum += $definition->fame;
            }
        }
        return $sum;
    }

    /**
     * 同点処理に使う 5 シンボル（ラニアケア・乙女座・天の川・太陽系・深淵）を持つカードの枚数。複数シンボルのカードは各シンボルで 1 枚と数える。
     * `abyss` は最後のキー（通知 `finalScore` の `symbols` のキーの順を 5A から変えない）。
     *
     * @param list<int> $cardNos
     * @return array{laniakea: int, virgo: int, milkyWay: int, solar: int, abyss: int}
     */
    public static function symbolCounts(array $cardNos): array
    {
        $counts = ['laniakea' => 0, 'virgo' => 0, 'milkyWay' => 0, 'solar' => 0, 'abyss' => 0];
        $keys = [
            'laniakea' => Symbol::Laniakea,
            'virgo' => Symbol::VirgoCluster,
            'milkyWay' => Symbol::MilkyWay,
            'solar' => Symbol::SolarSystem,
            'abyss' => Symbol::Abyss,
        ];
        foreach ($cardNos as $cardNo) {
            $definition = CardDefinitions::get(sprintf('%03d', $cardNo));
            if ($definition === null) {
                continue;
            }
            foreach ($keys as $key => $symbol) {
                if ($definition->hasSymbol($symbol)) {
                    $counts[$key]++;
                }
            }
        }
        return $counts;
    }

    /**
     * 地球シンボルを持つカードの枚数。同点処理には使わない（表示用。001 §9-3）。
     *
     * @param list<int> $cardNos
     */
    public static function earthCount(array $cardNos): int
    {
        $count = 0;
        foreach ($cardNos as $cardNo) {
            $definition = CardDefinitions::get(sprintf('%03d', $cardNo));
            if ($definition !== null && $definition->hasSymbol(Symbol::Earth)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * 同点処理の値（021 §6-8）。大きいほど上位。
     * 未確認帯域の獲得 → 深淵が少ない → ラニアケア少 → 乙女座少 → 天の川少 → 太陽系少。
     * 2 進で、上から 未確認帯域（1 ビット）・深淵・ラニアケア・乙女座・天の川・太陽系（各 6 ビット。枚数は 63 で打ち切り、63 から引く）。
     * 合計 31 ビットで、符号付き 32 ビットに収まる。
     *
     * @param array{laniakea: int, virgo: int, milkyWay: int, solar: int, abyss: int} $symbols
     */
    public static function aux(bool $unknownAcquired, array $symbols): int
    {
        $aux = $unknownAcquired ? 1 : 0;
        foreach (['abyss', 'laniakea', 'virgo', 'milkyWay', 'solar'] as $key) {
            $aux = ($aux << self::SYMBOL_BITS) | (self::SYMBOL_CAP - min($symbols[$key], self::SYMBOL_CAP));
        }
        return $aux;
    }
}
