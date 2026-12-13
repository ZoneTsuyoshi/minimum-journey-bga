<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Flow\ExploreRuleViolation;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 058 厄除けのお守り：新所有者が準備場の表向きのカード（横向きを含む）を最大 1 枚除外する（0 枚可）。
 * 帰還フェイズ②（シャッフル）の前に行う。
 * ABYSS のゲームだけ（021 §6-7c）: 除外時の効果の出来事が列に積まれたら状態 44 で解決し（遷移 acquire）、終わったら呼び出し元（お守りの移動の 50 か、A111 の 55）へ戻る
 * （遷移 toReturnAmulet・toReturnLate）。ABYSS を入れないゲームは今までどおり 52 へ（done）。
 */
class AmuletExcludeChoice extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::AMULET_EXCLUDE_CHOICE,
            type: StateType::ACTIVE_PLAYER,
            description: clienttranslate('${actplayer} may banish a card from their rig'),
            descriptionMyTurn: clienttranslate('${you} may banish a card from your rig'),
            transitions: [
                'done' => StateId::RETURN_SHUFFLE,
                'acquire' => StateId::ACQUIRE_DISPATCH,
                'toReturnAmulet' => StateId::RETURN_AMULET,
                'toReturnLate' => StateId::RETURN_LATE,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getArgs(int $activePlayerId): array
    {
        return [
            'candidates' => array_map(BoardView::cardView(...), $this->game->explorePhase->acquirePhase()->prepCandidates($activePlayerId)),
        ];
    }

    /**
     * cardId が 0 なら除外しない。
     */
    #[PossibleAction]
    public function actExcludePrepCard(int $cardId, int $activePlayerId): string
    {
        try {
            $result = $this->game->explorePhase->acquirePhase()->excludePrepOptional($activePlayerId, $cardId > 0 ? $cardId : null);
        } catch (ExploreRuleViolation $violation) {
            throw $this->game->mjExploreError($violation);
        }
        $this->game->giveExtraTime($activePlayerId);
        $this->game->mjSendNotifications($result->notifications);

        return $this->mjNext((string) $result->transition);
    }

    /**
     * ABYSS のゲームでは、終わったら呼び出し元へ戻る（除外時の出来事があれば先に状態 44 へ）。それ以外は渡された遷移のまま。
     */
    private function mjNext(string $transition): string
    {
        return $this->game->globalValues->isAbyss() ? $this->game->returnAmuletPhase->afterWard() : $transition;
    }

    /**
     * 離脱したプレイヤーは除外しない（006 §7）。
     */
    public function zombie(int $playerId): string
    {
        return $this->mjNext('done');
    }
}
