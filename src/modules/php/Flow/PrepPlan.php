<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\PrepChoice;

/**
 * 準備選択 1 回分の開始時の分類結果（006 §2.2 の状態 20、§4.6）。純粋な値。
 */
final class PrepPlan
{
    public const REASON_MEMORY_ALBUM = 'memoryAlbum';
    public const REASON_SAFETY_DEVICE = 'safetyDevice';
    public const REASON_BIG_BANG = 'bigBang';
    public const REASON_EMPTY_DECK = 'emptyDeck';

    /**
     * @param array<int, PrepChoice> $fixed 選択が確定したプレイヤー（強制・自動）
     * @param array<int, string> $reasons 確定の理由（$fixed と同じキー）
     * @param list<int> $needChoice 21 で選ぶプレイヤー（席順）
     * @param int|null $late 後選びのプレイヤーの先頭の 1 人（049 の後選び 1 人の形。後選びがいなければ null）
     * @param bool $aiRoll AI が自分で選ぶ（強制でも準備終了でも山札 0 枚でもない）か。開示（24）の中でダイスを振る（020 §3-2）
     * @param list<int> $lates 後選びのプレイヤー全員（席順。049 と A150 の人。021 §6-1）。同時に最後に選ぶ（Q350）
     */
    public function __construct(
        public readonly array $fixed,
        public readonly array $reasons,
        public readonly array $needChoice,
        public readonly ?int $late,
        public readonly bool $aiRoll = false,
        public readonly array $lates = [],
    ) {
    }

    /**
     * 20 の遷移名。要選択者がいれば 21、いなければ 22 へ（後選びだけでも 22）。
     */
    public function transition(): string
    {
        return $this->needChoice === [] ? 'skipToLock' : 'needChoice';
    }
}
