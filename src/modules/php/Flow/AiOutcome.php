<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiSeat;

/**
 * 2 人用ルールの勝敗（仕様書 020 §3-7・§7-3。Q633）。純粋な関数。
 * 人 2 人のどちらの名声も AI より少なければ、2 人とも負け。同点は負けではない。
 */
final class AiOutcome
{
    private function __construct()
    {
    }

    /**
     * すべての人の名声が AI の名声より小さいか（同点は false）。人が 0 人のときは false。
     */
    public static function bothLost(int $aiFame, int ...$humanFames): bool
    {
        if ($humanFames === []) {
            return false;
        }
        foreach ($humanFames as $fame) {
            if ($fame >= $aiFame) {
                return false;
            }
        }
        return true;
    }

    /**
     * N42 `aiOutcome` の args と、再読み込みで返す `aiOutcome` の中身（同じ形）。
     *
     * @param array<int, int> $fames 席（AI を含む）のプレイヤー ID => 名声
     * @return array{ai_fame: int, humans: list<array{player_id: int, fame: int}>, both_lost: bool}
     */
    public static function summary(array $fames): array
    {
        $aiFame = $fames[AiSeat::ID];
        $humans = [];
        foreach ($fames as $playerId => $fame) {
            if (!AiSeat::isAi($playerId)) {
                $humans[] = ['player_id' => $playerId, 'fame' => $fame];
            }
        }
        return [
            'ai_fame' => $aiFame,
            'humans' => $humans,
            'both_lost' => self::bothLost($aiFame, ...array_column($humans, 'fame')),
        ];
    }

    /**
     * BGA の playerScore・playerScoreAux に保存する値（R-A。020 §7-2、未確定 No.2 の作者の回答）。
     * 2 人とも負けのときは、2 人とも (0, 0) にして同順位にする。そうでなければ名声と同点処理の値のまま。
     * AI の席には使わない（AI は実際の値を playerextra に保存する）。
     *
     * @return array{int, int} [得点, 同点処理の値]
     */
    public static function storedScore(FinalScore $score, bool $bothLost): array
    {
        return $bothLost ? [0, 0] : [$score->fame(), $score->aux];
    }
}
