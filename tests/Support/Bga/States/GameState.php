<?php

declare(strict_types=1);

namespace Bga\GameFramework\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\Table;
use MinimumJourneyTests\Support\Framework\FakeBga;

/**
 * テスト用の BGA 代用品。状態クラスの親。宣言（id・type・transitions など）だけを持つ。
 * 本物と違い、サブクラスの昇格コンストラクタの `$game` と衝突しないよう、テーブルは private に持つ。
 */
abstract class GameState
{
    public FakeBga $bga;

    private int $mjStateId;
    private StateType $mjType;
    /** @var array<string, int> */
    private array $mjTransitions;
    private bool $mjUpdatesProgression;

    /**
     * @param array<string, int> $transitions
     */
    public function __construct(
        Table $game,
        int $id,
        StateType $type,
        string $description = '',
        string $descriptionMyTurn = '',
        array $transitions = [],
        bool $updateGameProgression = false,
    ) {
        $this->bga = $game->bga;
        $this->mjStateId = $id;
        $this->mjType = $type;
        $this->mjTransitions = $transitions;
        $this->mjUpdatesProgression = $updateGameProgression;
    }

    public function frameworkId(): int
    {
        return $this->mjStateId;
    }

    public function frameworkType(): StateType
    {
        return $this->mjType;
    }

    /**
     * @return array<string, int>
     */
    public function frameworkTransitions(): array
    {
        return $this->mjTransitions;
    }

    public function frameworkUpdatesProgression(): bool
    {
        return $this->mjUpdatesProgression;
    }
}
