<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\MinimumJourney\Flow\DrawEffects;
use Bga\Games\MinimumJourney\Flow\DrawRuleViolation;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * A136 認識書き換え装置（整備中(準備中)。021 §6-1・§13-1）: この準備選択でストップして、ドローが 2 人以上のとき、A136 を持つ人が
 * ストップをドローに変えるかを、同時・非公開に決める。押した時点で確定する。全員が決めたら、変える人が裏向きのカードを表向きにして準備し
 * （準備終了ではなくなる。Q405）、同じドローとして解決（30）へ進む。ABYSS のゲームだけに入る。
 */
class PrepSwitchChoice extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::PREP_SWITCH_CHOICE,
            type: StateType::MULTIPLE_ACTIVE_PLAYER,
            description: clienttranslate('Some players must decide whether to switch from Stop to Draw'),
            descriptionMyTurn: clienttranslate('${you} must decide whether to switch from Stop to Draw'),
            transitions: [
                'allDecided' => StateId::DRAW_RESOLVE,
            ],
        );
    }

    public function onEnteringState(): void
    {
        $this->game->gamestate->setPlayersMultiactive($this->game->mjHumansOnly($this->game->drawResolver->switchUndecided()), 'allDecided', true);
    }

    /**
     * 公開部分は、決める人と決めた人だけで、内容は含めない。本人の決定・発動元は _private。裏向きのカードは見せない（見ずに決める）。
     *
     * @return array<string, mixed>
     */
    public function getArgs(): array
    {
        $resolver = $this->game->drawResolver;
        $state = $resolver->switchState();
        $private = [];
        foreach ($state['players'] as $playerId) {
            $source = $resolver->switchSourceOf($playerId);
            $private[$playerId] = [
                'canSwitch' => $resolver->canSwitch($playerId),
                'source' => $source === null ? null : DrawEffects::cardView($source),
                'myDecision' => $resolver->switchDecisionOf($playerId),
            ];
        }
        return ['targets' => $state['players'], 'decided' => $state['decided'], '_private' => $private];
    }

    /**
     * ドローに変える（true）／変えない（false）。
     */
    #[PossibleAction]
    public function actDecideSwitch(bool $doSwitch): void
    {
        $this->mjDecide((int) $this->game->getCurrentPlayerId(), $doSwitch);
    }

    /**
     * 離脱したプレイヤーは変えない（021 §13-1）。
     */
    public function zombie(int $playerId): void
    {
        if ($this->game->drawResolver->switchDecisionOf($playerId) === null) {
            $this->mjDecide($playerId, false);
            return;
        }
        $this->game->gamestate->setPlayerNonMultiactive($playerId, 'allDecided');
    }

    private function mjDecide(int $playerId, bool $doSwitch): void
    {
        try {
            $step = $this->game->drawResolver->decideSwitch($playerId, $doSwitch);
        } catch (DrawRuleViolation $violation) {
            throw $this->game->mjDrawError($violation);
        }
        $this->game->mjSendNotifications($step->notifications);
        $this->game->gamestate->setPlayerNonMultiactive($playerId, 'allDecided');
    }
}
