<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 獲得時効果の振り分け（006 §2.4、008 §5.3）。
 * 獲得そのもの（獲得エリアへの移動と終了フラグ）は ExplorePhase::explore が済ませ、解決待ちの列に積んである。
 * 先頭から 1 枚ずつ解決し、選択が要る効果（004・034・055）は 45・46・47 へ出て、終わったらここへ戻る。
 * ABYSS の効果（除外時・整備時など。021 §6-6）の選択は 27 EffectChoice（遷移 effect）へ出て、終わったらここへ戻る（戻り先は effect_resume に保存する）。
 * 手番の初めの行動（42。115 の除外が積んだ除外時などの出来事）から来たときは、解決し終えたら 42 へ戻る（遷移 onExplore。グローバル値 acquire_return）。
 * 帰還フェイズの帰還時・帰還整備（54。ABYSS）から来たときは、解決し終えたら 54 へ戻る（遷移 toReturnStart）。
 * お守りの移動（50。獲得時・158 の除外時）・優先度 1 の帰還時（55。A111）から来たときは、グローバル値 acquire_return の状態へ戻る（遷移 toReturnAmulet・toReturnLate）。
 * 全て解決し終えたら、探査フェイズでは追加探査（012）の判定を経て 48 へ。準備フェイズ（036 の入れ替え）では 30 へ戻る。
 */
class AcquireDispatch extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::ACQUIRE_DISPATCH,
            type: StateType::GAME,
            transitions: [
                'exclude' => StateId::ACQUIRE_EXCLUDE_CHOICE,
                'freeAcquire' => StateId::FREE_ACQUIRE_CHOICE,
                'blackHole' => StateId::DECK_EXCLUDE_CHOICE,
                'effect' => StateId::EFFECT_CHOICE,
                'additional' => StateId::EXPLORE_CHOOSE,
                'onExplore' => StateId::EXPLORE_ON_EXPLORE_CHOICE,
                'done' => StateId::EXPLORE_TURN_END,
                'resume' => StateId::DRAW_RESOLVE,
                'toReturnStart' => StateId::RETURN_START,
                'toReturnAmulet' => StateId::RETURN_AMULET,
                'toReturnLate' => StateId::RETURN_LATE,
            ],
        );
    }

    public function onEnteringState(): string
    {
        $result = $this->game->explorePhase->acquirePhase()->next();
        $this->game->mjSendNotifications($result->notifications);
        if ($result->transition === EffectRunner::WAIT) {
            // 状態 27 は多重アクティブ（選ぶ人は 27 が決める。AI は人の選択の状態に入らない）。戻り先はここ
            $this->game->explorePhase->acquirePhase()->effectRunner()->setResumeState(StateId::ACQUIRE_DISPATCH);
            return EffectRunner::WAIT;
        }
        if ($result->transition !== 'finished') {
            $this->game->mjChangeActivePlayer((int) $result->playerId);
            return (string) $result->transition;
        }
        if ($this->game->globalValues->phase() === GlobalValues::PHASE_RETURN) {
            // お守りの移動（50。獲得時・158 の除外時）か優先度 1 の帰還時（55。A111 で裏返した面の獲得時）から来たときは、そこへ戻る（グローバル値 acquire_return）
            $back = $this->game->globalValues->acquireReturn();
            if ($back === StateId::RETURN_AMULET || $back === StateId::RETURN_LATE) {
                $this->game->globalValues->setAcquireReturn(null);
                return $back === StateId::RETURN_AMULET ? 'toReturnAmulet' : 'toReturnLate';
            }
            return 'toReturnStart'; // 帰還フェイズの帰還時・帰還整備（54）が積んだ出来事の解決だった
        }
        if ($this->game->globalValues->phase() !== GlobalValues::PHASE_EXPLORE) {
            return 'resume';
        }
        if ($this->game->globalValues->acquireReturn() === StateId::EXPLORE_ON_EXPLORE_CHOICE) {
            // 手番の初めの行動（42。115 の除外）が積んだ出来事の解決だった。42 へ戻る（残りの行動がなければ 42 が探査の選択へ進める）
            $this->game->globalValues->setAcquireReturn(null);
            return 'onExplore';
        }
        $state = $this->game->globalValues->exploreState();
        return $state === null ? 'done' : $this->game->explorePhase->afterAcquisitions($state['player_id']);
    }
}
