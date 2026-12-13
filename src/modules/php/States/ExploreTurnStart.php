<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 次の探査手番のプレイヤーを決める（006 §6.1）。全員終わっていれば帰還フェイズへ。
 * 手番の初めの行動（113・115）が使えるなら 42 を経由する。
 * 次の手番が AI（2 人用）なら、アクティブなプレイヤーを変えずに 70（ExploreAiTurn）へ。AI は 42 に入らない（020 §6-1）。
 */
class ExploreTurnStart extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::EXPLORE_TURN_START,
            type: StateType::GAME,
            transitions: [
                'onExplore' => StateId::EXPLORE_ON_EXPLORE_CHOICE,
                'choose' => StateId::EXPLORE_CHOOSE,
                'aiTurn' => StateId::EXPLORE_AI_TURN,
                'allDone' => StateId::RETURN_AMULET,
                'returnStart' => StateId::RETURN_START,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->explorePhase->beginTurn();
        if ($result->playerId !== null && $result->transition !== 'aiTurn') {
            $this->game->mjChangeActivePlayer($result->playerId);
        }
        $this->game->mjSendNotifications($result->notifications);

        // ABYSS のゲームは、帰還フェイズの初めに帰還時・帰還整備の状態 54 を経る（021 §6-7）。それ以外は 5A のまま 50 へ
        if ($result->transition === 'allDone' && $this->game->globalValues->isAbyss()) {
            return 'returnStart';
        }

        return (string) $result->transition;
    }
}
