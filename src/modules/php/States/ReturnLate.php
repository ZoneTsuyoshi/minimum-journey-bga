<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 帰還フェイズ 順 3：優先度 1 の帰還時（021 §6-7・§6-7c。ABYSS のゲームだけ。お守りの移動の後、山札の作り直し（52）の前）。
 * A111（お守りを獲得したら、そのお守りを裏返してよい）を、順 1 の終わりに記録した `return_records.late` から解決する。選択は状態 27（遷移 effect。戻りは 55）。
 * 裏返した面の獲得時（A156 の整備／除外）の出来事は状態 44（遷移 acquire。戻りは 55）、158 の除外は状態 51（遷移 exclude。戻りは 55）で解決する。
 */
class ReturnLate extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::RETURN_LATE,
            type: StateType::GAME,
            transitions: [
                'effect' => StateId::EFFECT_CHOICE,
                'acquire' => StateId::ACQUIRE_DISPATCH,
                'exclude' => StateId::AMULET_EXCLUDE_CHOICE,
                'next' => StateId::RETURN_SHUFFLE,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->returnAmuletPhase->advanceLate($this->game->mjSeatOrder());
        $this->game->mjSendNotifications($result->notifications);
        if ($result->transition === EffectRunner::WAIT) {
            $this->game->explorePhase->acquirePhase()->effectRunner()->setResumeState(StateId::RETURN_LATE);
        }
        if ($result->transition === 'exclude') {
            $this->game->mjChangeActivePlayer((int) $result->playerId);
        }

        return (string) $result->transition;
    }
}
