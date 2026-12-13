<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Ai;

/**
 * 2 人用ルールの AI の席（仕様書 020 §5-2）。AI は BGA のプレイヤーではない「仮想のプレイヤー」で、
 * 実在のプレイヤー ID と重ならない負の ID を持つ。player テーブルには行がなく、色・名前・得点などは playerextra に持つ。
 * BGA に依存しない純粋な関数だけを置く。
 */
final class AiSeat
{
    /** AI のプレイヤー ID。0 は「なし」の意味で既に使っているので避け、負の値にする（card_location_arg は符号あり） */
    public const ID = -1;

    /** AI の席番号（人 2 人の次） */
    public const SEAT_NO = 3;

    /** AI の名前。翻訳しない（日本語も「AI」。020 §5-2。i18n には入れない） */
    public const NAME = 'AI';

    /** AI の色に使う候補の数（gameinfos の player_colors の先頭から。白・黒・灰を避けるため先頭 5 色に限る） */
    public const COLOR_CANDIDATES = 5;

    public static function isAi(int $playerId): bool
    {
        return $playerId === self::ID;
    }

    /**
     * AI が席に入るか。人がちょうど 2 人のときだけ（3 人以上は AI なし）。
     */
    public static function enabled(int $humanCount): bool
    {
        return $humanCount === 2;
    }

    /**
     * 席順から AI を除いた、人だけの席順。
     *
     * @param list<int> $seatOrder
     * @return list<int>
     */
    public static function humans(array $seatOrder): array
    {
        return array_values(array_filter($seatOrder, static fn(int $id): bool => !self::isAi($id)));
    }

    /**
     * AI の色。候補（player_colors の先頭 5 色）のうち、人が使っていない最初の色。
     *
     * @param list<string> $palette gameinfos の player_colors
     * @param list<string> $takenColors 人の色（16 進 6 桁。大文字小文字は区別しない）
     */
    public static function pickColor(array $palette, array $takenColors): string
    {
        $taken = array_map('strtolower', $takenColors);
        $candidates = array_slice($palette, 0, self::COLOR_CANDIDATES);
        foreach ($candidates as $color) {
            if (!in_array(strtolower($color), $taken, true)) {
                return $color;
            }
        }
        throw new \LogicException('no free color for the AI seat');
    }
}
