<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\States;

use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\MinimumJourney\Flow\EffectRequests;
use Bga\Games\MinimumJourney\Flow\EffectRuleViolation;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;

/**
 * 汎用の効果の選択（021 §6-6・§13-1。ABYSS の効果。I-43b）。多重アクティブで、選択待ちの人（EffectRunner::waitingPlayers。AI は含まない）が
 * 同時に、自分の要求（pick・assign・order・confirm）に答える。全員が答えたら、呼び出し元の状態（グローバル値 effect_resume）へ戻る。
 * 呼び出し元は 44 AcquireDispatch（列の解決）と 30 DrawResolve（ドロー時の優先度 2 の ABYSS の効果の同時の解決。人ごとの要求を同時に出す。I-44a1）。
 * STANDARD のゲームは、この状態に入らない。
 *
 * 戻り先は RESUME_TRANSITIONS の表（状態 ID → 遷移名）。呼び出し元を足すときは、この表に 1 行足すだけ
 * （遷移の宣言は表から作る。呼び出し元は、この状態に出る前に EffectRunner::setResumeState で自分の状態 ID を書く）。
 */
class EffectChoice extends GameState
{
    /** @var array<int, string> 戻り先の状態 ID => 遷移名 */
    private const RESUME_TRANSITIONS = [
        StateId::ACQUIRE_DISPATCH => 'toAcquireDispatch',
        StateId::DRAW_RESOLVE => 'toDrawResolve',
        StateId::RETURN_START => 'toReturnStart',
        StateId::RETURN_LATE => 'toReturnLate',
        StateId::RETURN_SHUFFLE => 'toReturnShuffle',
    ];

    public function __construct(
        protected Game $game,
    ) {
        parent::__construct(
            $game,
            id: StateId::EFFECT_CHOICE,
            type: StateType::MULTIPLE_ACTIVE_PLAYER,
            description: clienttranslate('Some players must resolve a card effect'),
            descriptionMyTurn: clienttranslate('${you} must resolve a card effect'),
            transitions: array_flip(self::RESUME_TRANSITIONS),
        );
    }

    public function onEnteringState(): void
    {
        $runner = $this->game->explorePhase->acquirePhase()->effectRunner();
        $this->game->gamestate->setPlayersMultiactive(
            $this->game->mjHumansOnly($runner->waitingPlayers()),
            $this->mjResumeTransition($runner),
            true,
        );
    }

    /**
     * 公開部分は、誰がどのカードの効果で選んでいるかだけ（発動元のカードは公開情報）。要求の中身（候補・山札の中身）は本人の _private だけ。
     * DB は書かない（006 B5）。
     *
     * @return array<string, mixed>
     */
    public function getArgs(): array
    {
        $runner = $this->game->explorePhase->acquirePhase()->effectRunner();
        $private = [];
        foreach ($runner->waitingPlayers() as $playerId) {
            $request = $runner->requestFor($playerId);
            if ($request !== null) {
                $private[$playerId] = $request;
            }
        }

        return ['pending' => $this->mjPending($runner), '_private' => $private];
    }

    /**
     * 選択待ちの人と、その発動元のカード（公開情報）。getArgs の pending と、通知 effectPending で同じ形。
     *
     * @return list<array{playerId: int, sourceCardId: int, sourceCardNo: int}>
     */
    private function mjPending(EffectRunner $runner): array
    {
        $pending = [];
        foreach ($runner->waitingPlayers() as $playerId) {
            $request = $runner->requestFor($playerId);
            if ($request === null) {
                continue;
            }
            $pending[] = [
                'playerId' => $playerId,
                'sourceCardId' => $request['source']['id'],
                'sourceCardNo' => $request['source']['cardNo'],
            ];
        }

        return $pending;
    }

    /**
     * pick: 候補からカードを選ぶ（0 枚は空配列。送信で落ちて未指定になるため null も 0 枚として扱う）。
     * 探査山札の上の候補は、ID が -コスト（getArgs の candidates の id をそのまま返す）。
     *
     * @param list<int>|null $cardIds
     */
    #[PossibleAction]
    public function actEffectPick(#[IntArrayParam] ?array $cardIds): void
    {
        $this->mjAnswer(EffectRequests::PICK, array_map('intval', $cardIds ?? []));
    }

    /**
     * assign: 候補の各カードの行き先。$cardIds[i] の行き先が、その要求の dests の $destIndexes[i] 番目（0 始まり）。全部のカードに必要。
     * 文字列の配列の引数の型が公式に確かめられていないため、行き先は dests の番号で渡す。
     *
     * @param list<int> $cardIds
     * @param list<int> $destIndexes
     */
    #[PossibleAction]
    public function actEffectAssign(#[IntArrayParam] array $cardIds, #[IntArrayParam] array $destIndexes): void
    {
        $playerId = (int) $this->game->getCurrentPlayerId();
        $request = $this->game->explorePhase->acquirePhase()->effectRunner()->requestFor($playerId);
        $assigned = [];
        if ($request !== null && count($cardIds) === count($destIndexes) && count(array_unique($cardIds)) === count($cardIds)) {
            foreach (array_map('intval', $cardIds) as $i => $cardId) {
                $assigned[$cardId] = $request['dests'][(int) $destIndexes[$i]] ?? '';
            }
        } else {
            $assigned = null;
        }
        $this->mjAnswer(EffectRequests::ASSIGN, $assigned);
    }

    /**
     * order: items の並べ替え（先頭が最初）。
     *
     * @param list<int> $order
     */
    #[PossibleAction]
    public function actEffectOrder(#[IntArrayParam] array $order): void
    {
        $this->mjAnswer(EffectRequests::ORDER, array_map('intval', $order));
    }

    /**
     * confirm: する（true）／しない（false）。
     */
    #[PossibleAction]
    public function actEffectConfirm(bool $yes): void
    {
        $this->mjAnswer(EffectRequests::CONFIRM, $yes);
    }

    /**
     * 離脱したプレイヤーは何も選ばない・動かさない・しない（021 §13-1・E-21）。続きの選択があっても同じ。
     */
    public function zombie(int $playerId): void
    {
        $runner = $this->game->explorePhase->acquirePhase()->effectRunner();
        $guard = 0;
        while ($runner->requestFor($playerId) !== null) {
            if (++$guard > 20) {
                throw new \LogicException('the zombie answer does not end');
            }
            $this->game->mjSendNotifications($runner->zombie($playerId)->notifications);
        }
        $this->mjLeave($playerId);
    }

    /**
     * @param array<int, string>|list<int>|bool|null $payload 要求の種類に合う回答（EffectRequests::validate が検査する）。null は形の違反
     */
    private function mjAnswer(string $type, mixed $payload): void
    {
        $runner = $this->game->explorePhase->acquirePhase()->effectRunner();
        $playerId = (int) $this->game->getCurrentPlayerId();
        $request = $runner->requestFor($playerId);
        try {
            if ($request === null) {
                throw new EffectRuleViolation(EffectRuleViolation::NOT_YOUR_TURN);
            }
            if ($request['type'] !== $type || $payload === null) {
                throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
            }
            $result = $runner->answer($playerId, $payload);
        } catch (EffectRuleViolation $violation) {
            throw $this->game->mjEffectError($violation);
        }
        $this->game->giveExtraTime($playerId);
        $this->game->mjSendNotifications($result->notifications);
        $this->mjLeave($playerId);
    }

    /**
     * 答えた人を非アクティブにする。続きの選択（同じ人への次の要求）があるうちは、アクティブのまま（通知 effectRequest・effectPending で次の要求を届ける）。
     * 全員が終わったら、呼び出し元の状態へ戻る（戻り先は、この呼び出しで書き終える）。
     */
    private function mjLeave(int $playerId): void
    {
        $runner = $this->game->explorePhase->acquirePhase()->effectRunner();
        $next = $runner->requestFor($playerId);
        if ($next !== null) {
            // 同じ人への次の要求は、再読み込みなしで画面に届ける（本人だけに要求の中身、全員に待ちの一覧。ログの文は空。I-68）
            $this->game->mjSendNotifications([
                new Notification($playerId, 'effectRequest', '', ['request' => $next]),
                new Notification(null, 'effectPending', '', ['pending' => $this->mjPending($runner)]),
            ]);
            return;
        }
        $transition = $this->mjResumeTransition($runner);
        if (!$runner->hasRequests()) {
            $runner->setResumeState(null);
        }
        $this->game->gamestate->setPlayerNonMultiactive($playerId, $transition);
    }

    private function mjResumeTransition(EffectRunner $runner): string
    {
        $stateId = $runner->resumeState();
        return self::RESUME_TRANSITIONS[$stateId ?? -1]
            ?? throw new \LogicException('EffectChoice has no state to return to: ' . var_export($stateId, true));
    }
}
