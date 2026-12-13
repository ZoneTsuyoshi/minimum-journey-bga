<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 帰還フェイズ②：シャッフル（006 §2.5、001 §7-2）。
 */
class ReturnShuffle extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::RETURN_SHUFFLE,
            type: StateType::GAME,
            transitions: [
                'next' => StateId::RETURN_REFILL,
                'effect' => StateId::EFFECT_CHOICE,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->returnPhase->shuffleStep($this->game->mjSeatOrder());
        $this->game->mjSendNotifications($result->notifications);
        if ($result->transition === EffectRunner::WAIT) {
            // ABYSS のゲームで、同じ人が山札の上に置くカードが 2 枚以上あるとき、置く順を選ばせる（状態 27。戻りは 52。021 §6-7c）
            $this->game->explorePhase->acquirePhase()->effectRunner()->setResumeState(StateId::RETURN_SHUFFLE);
        }

        return (string) $result->transition;
    }
}
