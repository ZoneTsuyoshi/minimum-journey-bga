<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 帰還フェイズ 順 1：帰還時・帰還整備（021 §6-7。ABYSS のゲームだけ。48 の次、50 の前）。
 * 優先度 2 の帰還時の効果（A101・A108・A125・A149）と帰還整備を、全員が同時に解決する。選択は状態 27（遷移 effect。戻りは 54）、
 * 整備時の効果などの出来事は状態 44（遷移 acquire。戻りは 54）で解決する。終わったらお守りの移動（50）へ。
 */
class ReturnStart extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::RETURN_START,
            type: StateType::GAME,
            transitions: [
                'effect' => StateId::EFFECT_CHOICE,
                'acquire' => StateId::ACQUIRE_DISPATCH,
                'next' => StateId::RETURN_AMULET,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->returnStartPhase->advance($this->game->mjSeatOrder());
        $this->game->mjSendNotifications($result->notifications);
        if ($result->transition === EffectRunner::WAIT) {
            $this->game->explorePhase->acquirePhase()->effectRunner()->setResumeState(StateId::RETURN_START);
        }

        return (string) $result->transition;
    }
}
