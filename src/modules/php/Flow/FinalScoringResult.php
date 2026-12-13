<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiSeat;

/**
 * 最終得点の計算結果（状態 60）。送る通知と、プレイヤーごとの内訳（playerScore と playerScoreAux に書く値の元）。
 */
final class FinalScoringResult
{
    /**
     * @param list<Notification> $notifications
     * @param array<int, FinalScore> $scores プレイヤー ID => 内訳（AI がいれば AI も）
     * @param bool|null $bothLost AI の席があるときだけ、2 人とも AI に負けか。AI がなければ null
     */
    public function __construct(
        public readonly array $notifications,
        public readonly array $scores,
        public readonly ?bool $bothLost = null,
    ) {
    }

    /**
     * 保存する値（プレイヤー ID => [得点, 同点処理の値]）。
     * 人は BGA の順位に載る値（2 人とも AI に負けなら 0・0 の同順位。R-A）、AI は実際の値（playerextra に保存する）。
     *
     * @return array<int, array{int, int}>
     */
    public function storedScores(): array
    {
        $stored = [];
        foreach ($this->scores as $playerId => $score) {
            $stored[$playerId] = AiSeat::isAi($playerId)
                ? [$score->fame(), $score->aux]
                : AiOutcome::storedScore($score, $this->bothLost === true);
        }
        return $stored;
    }
}
