<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

use Bga\GameFramework\Db\Globals;
use Bga\GameFramework\PlayerStats;
use Bga\GameFramework\TableStats;
use MinimumJourneyTests\Support\ArrayGlobals;

/**
 * テスト用の BGA 代用品の `$this->bga`。ゲームと状態クラスが実際に使っている口だけを持つ。
 */
final class FakeBga
{
    public Globals $globals;
    public FakeNotify $notify;
    public FakeOptions $tableOptions;
    public TableStats $tableStats;
    public PlayerStats $playerStats;
    public FakeScore $playerScore;
    public FakeScore $playerScoreAux;

    public function __construct()
    {
        $this->globals = new ArrayGlobals();
        $this->notify = new FakeNotify();
        $this->tableOptions = new FakeOptions();
        $this->tableStats = new TableStats();
        $this->playerStats = new PlayerStats();
        $this->playerScore = new FakeScore('player_score');
        $this->playerScoreAux = new FakeScore('player_score_aux');
    }
}
