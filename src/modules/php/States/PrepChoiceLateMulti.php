<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\PrepRuleViolation;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 後選びが 2 人以上のときの、同時の後選び（021 §6-1・§6-2c。時間停止装置 150 と A150 カイロスグラス、または A150 が複数。Q350）。
 * 他プレイヤーの選択の開示後に、後選びの人が同時・非公開にドロー／ストップを選ぶ。押した時点で確定する。ABYSS のゲームだけに入る。
 * 後選びが 1 人のときは、5A のまま状態 23（PrepChoiceLate）を使う。
 */
class PrepChoiceLateMulti extends GameState
{
    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::PREP_CHOICE_LATE_MULTI,
            type: StateType::MULTIPLE_ACTIVE_PLAYER,
            description: clienttranslate('Some players must choose: Draw or Stop'),
            descriptionMyTurn: clienttranslate('${you} must choose: Draw or Stop'),
            transitions: [
                'chosen' => StateId::PREP_REVEAL,
            ],
        );
    }

    public function onEnteringState(): void
    {
        $this->game->gamestate->setPlayersMultiactive($this->game->mjHumansOnly($this->game->globalValues->prepLatePlayers()), 'chosen', true);
    }

    /**
     * 公開部分は、すでに公開済みの、後選び以外の人の選択（後選びの人の選択は開示まで公開しない）と、まだ選んでいない人。
     * 本人の項目（ドローできるか）は _private。
     *
     * @return array<string, mixed>
     */
    public function getArgs(): array
    {
        $lates = $this->game->globalValues->prepLatePlayers();
        $revealed = [];
        foreach ($this->game->mjSeatOrder() as $playerId) {
            $choice = $this->game->playerValues->prepChoice($playerId);
            if (!in_array($playerId, $lates, true) && $choice !== null) {
                $revealed[$playerId] = $choice->value;
            }
        }
        $private = [];
        foreach ($lates as $playerId) {
            $private[$playerId] = ['canDraw' => $this->game->cards->count(Zone::Deck, $playerId) > 0];
        }
        return [
            'revealedChoices' => $revealed,
            'waiting' => $this->game->prepPhase->lateWaiting(),
            '_private' => $private,
        ];
    }

    #[PossibleAction]
    public function actSelectPrepLate(#[StringParam(enum: ['draw', 'stop'])] string $choice): void
    {
        $playerId = (int) $this->game->getCurrentPlayerId();
        $this->game->giveExtraTime($playerId);
        $this->mjChoose($playerId, PrepChoice::from($choice));
    }

    /**
     * 離脱したプレイヤーはストップ（006 §7）。
     */
    public function zombie(int $playerId): void
    {
        if ($this->game->playerValues->prepChoice($playerId) === null) {
            $this->mjChoose($playerId, PrepChoice::Stop);
            return;
        }
        $this->game->gamestate->setPlayerNonMultiactive($playerId, 'chosen');
    }

    private function mjChoose(int $playerId, PrepChoice $choice): void
    {
        try {
            $result = $this->game->prepPhase->selectLate($playerId, $choice);
        } catch (PrepRuleViolation $violation) {
            throw $this->game->mjPrepError($violation);
        }
        $this->game->mjSendNotifications($result->notifications);
        $this->game->gamestate->setPlayerNonMultiactive($playerId, 'chosen');
    }
}
