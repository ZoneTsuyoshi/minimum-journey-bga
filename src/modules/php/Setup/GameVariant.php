<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Setup;

/**
 * ゲームの変種（ABYSS を入れるか・コスト 10 を入れるか・探査カードの選び方）。ゲームオプション 103〜105 の値と人数から決まる
 * （021 §12-1 の「サーバーの判定」）。BGA に依存しない純粋な値で、`Game::mjGameOptions()` が作り、`GameSetup::run` が使う。
 */
final class GameVariant
{
    /** 103 の値: STANDARD だけ */
    public const EXPANSION_STANDARD = 1;
    /** 103 の値: STANDARD + ABYSS */
    public const EXPANSION_ABYSS = 2;
    /** 104 の値: コスト 10 を入れない */
    public const COST10_NO = 1;
    /** 104 の値: コスト 10 を入れる（既定） */
    public const COST10_YES = 2;
    /** 105 の値: STANDARD と ABYSS の全部から選ぶ（既定） */
    public const SELECTION_ALL = 1;
    /** 105 の値: ABYSS を優先して選ぶ */
    public const SELECTION_PREFER_ABYSS = 2;

    /** 106 の値: （強）のお守りは門出のお守り（A155。既定） */
    public const STRONG_SEND_OFF = 1;
    /** 106 の値: （強）のお守りは招福のお守り（A156） */
    public const STRONG_FORTUNE = 2;

    /** この人数以上は、オプションの値によらず ABYSS とコスト 10 を入れる（016 §3-9。5〜6 人） */
    public const ALWAYS_ABYSS_FROM = 5;

    public function __construct(
        public readonly bool $abyss = false,
        public readonly bool $cost10 = false,
        public readonly int $cardSelection = self::SELECTION_ALL,
        public readonly int $strongCharm = self::STRONG_SEND_OFF,
    ) {
    }

    /**
     * STANDARD だけのゲーム（オプションの値がないときと同じ）。
     */
    public static function standard(): self
    {
        return new self();
    }

    /**
     * オプションの値と人数から決める。値が null（オプションがまだ定義されていない・古い卓）で 103 が STANDARD のままなら STANDARD だけ。
     * 5〜6 人は値によらず ABYSS とコスト 10（隠したオプションの値は読まない。021 §12-1）。
     * 103 が ABYSS で 104・105 が null のときは、それぞれの既定（コスト 10 あり・全部から）として扱う。
     *
     * 106（（強）のお守りの面）は 5〜6 人のゲームだけで使う。値が 2 以外（null を含む）なら既定の門出（A155）。
     *
     * @param int $playerCount 人の数（2 人用ルールの AI は数えない）
     */
    public static function fromOptions(
        int $playerCount,
        ?int $expansion,
        ?int $cost10Option,
        ?int $cardSelection,
        ?int $strongCharmOption = null,
    ): self {
        $large = $playerCount >= self::ALWAYS_ABYSS_FROM;
        $abyss = $large || $expansion === self::EXPANSION_ABYSS;
        $cost10 = $large || ($abyss && ($cost10Option ?? self::COST10_YES) === self::COST10_YES);
        $selection = $cardSelection === self::SELECTION_PREFER_ABYSS ? self::SELECTION_PREFER_ABYSS : self::SELECTION_ALL;
        $strong = $strongCharmOption === self::STRONG_FORTUNE ? self::STRONG_FORTUNE : self::STRONG_SEND_OFF;
        return new self($abyss, $cost10, $selection, $strong);
    }
}
