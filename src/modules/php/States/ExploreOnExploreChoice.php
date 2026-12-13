<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\MinimumJourney\Flow\ExploreRuleViolation;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 探査中の手番の初めの行動（113・115）の使用（006 §2.4、018 §8-2）。手番の開始時に、優先度の大きい順に 1 つずつ、使うか使わないかを選ぶ（任意）。
 */
class ExploreOnExploreChoice extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::EXPLORE_ON_EXPLORE_CHOICE,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} may use Exploring effects'),
            descriptionMyTurn: clienttranslate('${you} may use Exploring effects'),
            transitions: [
                'again' => StateId::EXPLORE_ON_EXPLORE_CHOICE,
                'done' => StateId::EXPLORE_CHOOSE,
                'drain' => StateId::ACQUIRE_DISPATCH,
            ],
        );
    }

    /**
     * 使える効果がなければそのまま探査へ進む。
     */
    public function onEnteringState(int $activePlayerId): ?string
    {
        return $this->game->explorePhase->hasUsableOnExplore($activePlayerId) ? null : 'done';
    }

    /**
     * いま出ている行動のカード ID と、113 の選べる山札のコスト（公開情報）。
     *
     * @return array<string, mixed>
     */
    public function getArgs(int $activePlayerId): array
    {
        return ['usable' => $this->game->explorePhase->usableOnExplore($activePlayerId)];
    }

    /**
     * 113 は deckCost = 加える山札のコスト（2/4/6/8）、115 は 0。
     */
    #[PossibleAction]
    public function actUseOnExplore(int $cardId, int $deckCost, int $activePlayerId): string
    {
        try {
            $result = $this->game->explorePhase->useOnExplore($activePlayerId, $cardId, $deckCost > 0 ? $deckCost : null);
        } catch (ExploreRuleViolation $violation) {
            throw $this->game->mjExploreError($violation);
        }
        $this->game->giveExtraTime($activePlayerId);
        $this->game->mjSendNotifications($result->notifications);

        return (string) $result->transition;
    }

    #[PossibleAction]
    public function actSkipOnExplore(int $activePlayerId): string
    {
        $result = $this->game->explorePhase->skipOnExplore($activePlayerId);
        $this->game->giveExtraTime($activePlayerId);

        return (string) $result->transition;
    }

    /**
     * 離脱したプレイヤーは何も使わない（006 §7）。
     */
    public function zombie(int $playerId): string
    {
        return 'done';
    }
}
