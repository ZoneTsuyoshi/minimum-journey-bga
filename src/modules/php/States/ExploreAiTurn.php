<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * AI（2 人用。仕様書 020 §6-1）の探査手番。AI は BGA のプレイヤーではなくアクティブにできないので、GAME 状態の中で動く。
 * AiExplorePolicy で 1 枚獲得するかパスを決め、状態 43 と同じ経路（ExplorePhase::explore）で処理する。遷移名も 43 と同じ。
 */
class ExploreAiTurn extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::EXPLORE_AI_TURN,
            type: StateType::GAME,
            description: clienttranslate('AI is exploring'),
            transitions: [
                'acquired' => StateId::ACQUIRE_DISPATCH,
                'passed' => StateId::EXPLORE_TURN_END,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->explorePhase->aiTurn(AiSeat::ID);
        $this->game->mjSendNotifications($result->notifications);

        return (string) $result->transition;
    }
}
