<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 選択の確定（006 §2.2）。後選び（049・A150）がいれば、他の全員の選択を公開して 23 へ（1 人。5A のまま）か、28 へ（2 人以上。同時に選ぶ）。いなければ開示（24）へ。
 */
class PrepLock extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::PREP_LOCK,
            type: StateType::GAME,
            transitions: [
                'lateChoice' => StateId::PREP_CHOICE_LATE,
                'lateChoiceMulti' => StateId::PREP_CHOICE_LATE_MULTI,
                'reveal' => StateId::PREP_REVEAL,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->prepPhase->lock($this->game->mjSeatOrder());
        $this->game->mjSendNotifications($result->notifications);

        $late = $this->game->globalValues->prepLatePlayer();
        if ($result->transition === 'lateChoice' && $late !== null) {
            $this->game->mjChangeActivePlayer($late);
        }
        return (string) $result->transition;
    }
}
