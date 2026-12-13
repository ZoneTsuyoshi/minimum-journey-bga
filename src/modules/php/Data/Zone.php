<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

/**
 * カードの置き場所の種類（仕様書 007 §3.2・018 §11-2 の card_location）。
 * card_location_arg の意味は種類ごとに異なる（プレイヤー ID、探査コスト、付け先のカード ID、0）。
 */
enum Zone: string
{
    case Deck = 'deck';
    case Prep = 'prep';
    case Attached = 'attached';
    case Facedown = 'facedown';
    case Acquired = 'acquired';
    case ExploreDeck = 'explore_deck';
    case Row = 'row';
    case Unknown = 'unknown';
    /** 除外場（the void）。location_arg に除外した人の ID（0 = なし）、order に除外した順（018 §8-3） */
    case Void = 'void';
    case Amulet = 'amulet';

    /**
     * デッキに数える置き場所（山札・準備場・獲得したカード・裏向きのカード。location_arg はプレイヤー ID）。
     * 名声・最終得点・除外の候補はここから引く。5C で整備場を足すときはここに足す（018 §2-3 S-4）。
     *
     * @return list<self>
     */
    public static function deckZones(): array
    {
        return [self::Deck, self::Prep, self::Acquired, self::Facedown];
    }

    /**
     * 山として扱う置き場所（順序と中身を公開しない。007 §3.4）。
     */
    public function isPile(): bool
    {
        return match ($this) {
            self::Deck, self::ExploreDeck, self::Facedown => true,
            default => false,
        };
    }
}
