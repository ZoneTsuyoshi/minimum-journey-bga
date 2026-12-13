<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 選択の開示と分岐（006 §2.2、001 §5 ②③）。
 * ドローした人は山札の上から準備場へ、ストップした人は準備終了（ドローがあった回は裏向きで別置き場へ 1 枚）。
 * 全員ストップ・1 人だけドロー（横向き・半減）は探査へ、2 人以上ドローは解決（30）へ（ABYSS で A136 を持つストップした人がいれば、先にドローに変える選択（25）へ）。
 */
class PrepReveal extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::PREP_REVEAL,
            type: StateType::GAME,
            transitions: [
                'allStop' => StateId::EXPLORE_START,
                'soloDraw' => StateId::EXPLORE_START,
                'resolve' => StateId::DRAW_RESOLVE,
                'switch' => StateId::PREP_SWITCH_CHOICE,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->prepPhase->reveal($this->game->mjSeatOrder());
        $this->game->mjSendNotifications($result->notifications);
        $this->game->stats->recordPrepReveal((string) $result->transition, $result->notifications);
        if ($result->transition === 'resolve') {
            // 2 人以上のドロー: 引かれたカードを解決キューに入れる（010 §6.1 手順 3）
            $this->game->drawResolver->enqueue($result->drawn);
            // A136（整備中(準備中)）を持つストップした人が、ドローに変えるかを決める（021 §6-1。ABYSS のゲームだけ）
            if ($this->game->globalValues->isAbyss() && $this->game->drawResolver->beginPrepSwitch()) {
                return 'switch';
            }
        }

        return (string) $result->transition;
    }
}
