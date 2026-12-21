<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * ラウンドの開始（006 §2.1）。ラウンド番号を進め、ラウンド単位のデータを初期化する。
 */
class RoundStart extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::ROUND_START,
            type: StateType::GAME,
            updateGameProgression: true,
            transitions: [
                'toPrep' => StateId::PREP_STEP_START,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $globals = $this->game->globalValues;
        $round = $globals->incRoundNo();
        $globals->setPhase(GlobalValues::PHASE_PREP);
        $globals->setPrepSelectors([]);
        $globals->setPrepLatePlayer(null);
        $globals->setPrepReasons([]);
        $globals->setNextChoiceRecords(GlobalValues::emptyNextChoiceRecords());
        $globals->setExploreOrder([]);
        $globals->setExploreIndex(0);
        $globals->setExploreState(null);
        $globals->setLockedCard(null);
        if ($globals->gainOnceUsed() !== []) {
            $globals->setGainOnceUsed([]); // 「1 ラウンドに 1 回」（A145）の記録を空にする（ABYSS のときだけ値がある）
        }
        $this->game->playerValues->resetRoundValues();

        $this->bga->notify->all('roundStarted', clienttranslate('Round ${round} begins'), [
            'round' => $round,
        ]);
        // 帰還の cardsGatheredToDecks で画面の探査出力は 0 に戻るので、お守りなどの分（ラウンド番号を進めた後の値）を送り直す（007 N33）
        $this->game->mjSendNotifications([$this->game->playerCounters->notification($this->game->mjSeatOrder())]);

        return 'toPrep';
    }
}
