<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * ドロー時効果の解決エンジン（018 §5、006 §5.2）。resolve_cursor と resolve_entry で、優先度 6 → 1 の順に、
 * 同じ優先度はお守りの持ち主から時計回りに進める。自動で解決できる行は状態を出ずに実行し、
 * プレイヤーの選択が要る行だけ割り込み状態（31〜35）へ出る。AI（アクティブにできない）の行は、DrawResolver が AiEffectPolicy でその場で解決するので、割り込み状態にもアクティブにも出ない（020 §4）。割り込み状態は終わるとここに戻る。
 */
class DrawResolve extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::DRAW_RESOLVE,
            type: StateType::GAME,
            transitions: [
                'pod' => StateId::RETURN_POD_DECISION,
                'copy' => StateId::COPY_SOURCE_CHOICE,
                'wormhole' => StateId::WORMHOLE_CHOICE,
                'laser' => StateId::LASER_SIGHT_CHOICE,
                'simul' => StateId::SIMULTANEOUS_EFFECTS,
                'done' => StateId::PREP_STEP_START,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $step = $this->game->drawResolver->advance();
        if ($step->activePlayer !== null) {
            $this->game->mjChangeActivePlayer($step->activePlayer);
        }
        $this->game->mjSendNotifications($step->notifications);

        return (string) $step->transition;
    }
}
