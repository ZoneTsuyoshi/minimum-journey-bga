<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 帰還フェイズ①：お守りの移動（006 §2.5、001 §7-1）。
 * 面が 058 なら、新所有者の獲得時効果（遷移 exclude → 51）。
 */
class ReturnAmulet extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::RETURN_AMULET,
            type: StateType::GAME,
            transitions: [
                'exclude' => StateId::AMULET_EXCLUDE_CHOICE,
                'next' => StateId::RETURN_SHUFFLE,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->returnPhase->moveCharmStep($this->game->mjSeatOrder());
        $this->game->mjSendNotifications($result->notifications);
        // 統計「お守りを持っていたラウンド」は（弱）のお守りの持ち主に数える（5A は 1 枚だけ。（強）の統計は 5C で足す。021 §13-4）
        foreach ($this->game->cards->amuletCards() as $charm) {
            if (!CardRepository::isStrongAmulet($charm)) {
                $this->game->stats->recordCharmHolder($charm->locationArg);
            }
        }
        if ($result->transition === 'exclude') {
            $this->game->mjChangeActivePlayer((int) $result->playerId);
        }

        return (string) $result->transition;
    }
}
