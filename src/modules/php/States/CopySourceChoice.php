<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Flow\DrawRuleViolation;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 111 観測衛星のコピー元の選択（優先度 2 の位置。018 §5-5）。任意で、使わなくてもよい（Q329）。
 * 選んだカードの効果は、借りた効果の優先度で解決する（R8）。
 */
class CopySourceChoice extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::COPY_SOURCE_CHOICE,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} may choose a card to copy'),
            descriptionMyTurn: clienttranslate('${you} may choose a card to copy'),
            transitions: [
                'chosen' => StateId::DRAW_RESOLVE,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getArgs(): array
    {
        $resolver = $this->game->drawResolver;
        return [
            'candidates' => array_map(BoardView::cardView(...), $resolver->copyCandidates()),
            'copyCardId' => $resolver->copyCardId(),
        ];
    }

    #[PossibleAction]
    public function actChooseCopySource(int $cardId, int $activePlayerId): string
    {
        $this->game->giveExtraTime($activePlayerId);
        try {
            $step = $this->game->drawResolver->chooseCopy($activePlayerId, $cardId);
        } catch (DrawRuleViolation $violation) {
            throw $this->game->mjDrawError($violation);
        }
        $this->game->mjSendNotifications($step->notifications);

        return 'chosen';
    }

    /**
     * 使わない（コピーしない）。通知は送らない。
     */
    #[PossibleAction]
    public function actSkipCopy(int $activePlayerId): string
    {
        $this->game->giveExtraTime($activePlayerId);
        try {
            $step = $this->game->drawResolver->skipCopy($activePlayerId);
        } catch (DrawRuleViolation $violation) {
            throw $this->game->mjDrawError($violation);
        }
        $this->game->mjSendNotifications($step->notifications);

        return 'chosen';
    }

    /**
     * 離脱したプレイヤーは使わない（006 §7。018 §5-5）。
     */
    public function zombie(int $playerId): string
    {
        $this->game->mjSendNotifications($this->game->drawResolver->zombieCopy($playerId)->notifications);

        return 'chosen';
    }
}
