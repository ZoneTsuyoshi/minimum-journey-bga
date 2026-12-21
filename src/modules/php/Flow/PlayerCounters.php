<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;

/**
 * N33 countersUpdate（山札・裏向き・準備場の枚数と、現在の探査出力 outputNow・rigCards。007 §17.3）を作る。
 * ドロー解決・準備フェイズ・ラウンド開始が同じ中身を送るので、ここに 1 か所にまとめる。
 */
final class PlayerCounters
{
    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
        private readonly ExploreOutputCalculator $calculator,
    ) {
    }

    /**
     * @param list<int> $playerIds 載せる人（AI を含めてよい）
     */
    public function notification(array $playerIds): Notification
    {
        $players = [];
        foreach ($playerIds as $playerId) {
            $players[$playerId] = [
                'deckCount' => $this->cards->count(Zone::Deck, $playerId),
                'facedownCount' => $this->cards->count(Zone::Facedown, $playerId),
                'prepCount' => $this->cards->count(Zone::Prep, $playerId),
                'outputNow' => $this->calculator->outputNow($playerId),
                'rigCards' => $this->calculator->rigCards($playerId),
            ];
            if ($this->globals->isAbyss()) {
                $players[$playerId]['dockCount'] = $this->cards->count(Zone::Dock, $playerId);
            }
        }
        return new Notification(null, 'countersUpdate', '', ['players' => $players]);
    }
}
