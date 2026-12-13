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
 * ABYSS のゲームだけ（021 §6-7c。I-45b）: 動かす獲得時（A156）の出来事・158 の除外時の出来事は状態 44 で解決し（遷移 acquire。終われば 50 へ戻る）、
 * 終わったら優先度 1 の帰還時の状態 55 へ（遷移 late）。ABYSS を入れないゲームは今までどおり（exclude → 51、next → 52）。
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
                'acquire' => StateId::ACQUIRE_DISPATCH,
                'late' => StateId::RETURN_LATE,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $abyss = $this->game->globalValues->isAbyss();
        // 状態 44 から戻ってきたときは、統計を数え直さない（ABYSS のゲームだけ。最初の入りだけ数える）
        $first = !$abyss || $this->game->returnAmuletPhase->isFirstEntry();
        $result = $abyss
            ? $this->game->returnAmuletPhase->advanceAmulet($this->game->mjSeatOrder())
            : $this->game->returnPhase->moveCharmStep($this->game->mjSeatOrder());
        $this->game->mjSendNotifications($result->notifications);
        // 統計「お守りを持っていたラウンド」は（弱）のお守りの持ち主に、「（強）のお守りを持っていたラウンド」は（強）の持ち主に数える（021 §13-4）
        if ($first) {
            foreach ($this->game->cards->amuletCards() as $charm) {
                if (CardRepository::isStrongAmulet($charm)) {
                    $this->game->stats->recordStrongAmuletHolder($charm->locationArg);
                } else {
                    $this->game->stats->recordCharmHolder($charm->locationArg);
                }
            }
        }
        if ($result->transition === 'exclude') {
            $this->game->mjChangeActivePlayer((int) $result->playerId);
        }

        return (string) $result->transition;
    }
}
