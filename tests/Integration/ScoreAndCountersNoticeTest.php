<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Studio で見つかった 2 件（I-78）の回帰テスト。
 * A. 状態 60 は、人の全員に「通知ありの得点の更新」（playerScore->set の第 3 引数を省く）を 1 回ずつ行い、AI には行わない。同点処理の値（aux）は通知しない。
 * B. 状態 10（ラウンド開始）は、roundStarted の後に全席の countersUpdate（outputNow を含む）を送り、読み込み直したときの値（getAllDatas）と一致する。
 */
final class ScoreAndCountersNoticeTest extends DatabaseTestCase
{
    private const FIRST_PLAYER_ID = 2780001;

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    /**
     * @param array<int, int> $options
     * @return array{Game, list<int>}
     */
    private function newGame(int $humans, array $options, int $seed = 3): array
    {
        $ids = range(self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + $humans - 1);
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed($seed);
        Environment::reset($this->db, $options, $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'P' . $id];
        }
        $game->frameworkSetup($players, $options);
        $this->cards = $game->cards;
        return [$game, $ids];
    }

    // ---- A. 最終得点の通知 ----

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function finalCases(): iterable
    {
        yield '3 players' => [3, 'none'];
        yield '4 players' => [4, 'none'];
        yield '2 players + AI, a human wins' => [2, 'human'];
        yield '2 players + AI, both lose to the AI' => [2, 'ai'];
    }

    #[DataProvider('finalCases')]
    public function testEveryHumanGetsOneNotifiedScoreAndTheAiNone(int $humans, string $unknownTo): void
    {
        [$game, $ids] = $this->newGame($humans, [100 => 1, 101 => 1, 102 => 1]);
        if ($unknownTo !== 'none') {
            $holder = $unknownTo === 'ai' ? AiSeat::ID : $ids[0];
            $game->cards->moveToAcquired($game->cards->list(Zone::Unknown)[0], $holder);
            $game->globalValues->setUnknownAcquirer($holder);
        }

        $game->gamestate->start(StateId::FINAL_SCORING);

        self::assertTrue($game->gamestate->hasEnded());
        $scores = $game->bga->playerScore->log;
        self::assertSame($ids, array_column($scores, 'player'), '人の全員に 1 回ずつ（AI には行わない）');
        foreach ($scores as $entry) {
            self::assertTrue($entry['notified'], '得点は第 3 引数を省いて通知ありにする（null だと画面が 0 のまま）');
        }
        $aux = $game->bga->playerScoreAux->log;
        self::assertSame($ids, array_column($aux, 'player'));
        foreach ($aux as $entry) {
            self::assertFalse($entry['notified'], '同点処理の値は画面に出さない');
        }
        if ($unknownTo === 'ai') {
            self::assertSame([0, 0], array_column($scores, 'value'), '2 人とも AI に負けたら 0・0（R-A）');
        }
        if ($unknownTo === 'human') {
            self::assertGreaterThan(0, max(array_column($scores, 'value')));
        }
    }

    // ---- B. ラウンド開始の countersUpdate ----

    /**
     * @return iterable<string, array{int, array<int, int>, bool}>
     */
    public static function roundStartCases(): iterable
    {
        yield 'STANDARD 4 players' => [4, [100 => 1, 101 => 1, 102 => 1], true];
        yield 'STANDARD 3 players, other charm side' => [3, [100 => 2, 101 => 1, 102 => 1], false];
        yield '2 players + AI' => [2, [100 => 1, 101 => 1, 102 => 1], true];
        yield '2 players + AI, ABYSS' => [2, [100 => 1, 101 => 1, 102 => 1, 103 => 2, 104 => 1], true];
        yield 'ABYSS 5 players, weak strong amulet' => [5, [100 => 1, 101 => 1, 102 => 1, 106 => 1], true];
        yield 'ABYSS 6 players, strong amulet' => [6, [100 => 1, 101 => 1, 102 => 1, 106 => 2], true];
    }

    /**
     * @param array<int, int> $options
     */
    #[DataProvider('roundStartCases')]
    public function testRoundStartSendsTheCurrentOutputOfEverySeat(int $humans, array $options, bool $expectOutput): void
    {
        [$game, $ids] = $this->newGame($humans, $options);
        $game->gamestate->beforeEnter = static function ($state): void {
            if ($state->frameworkId() === StateId::PREP_STEP_START) {
                throw new QueueEnded();
            }
        };
        $seats = $game->mjSeatOrder();
        $sawOutput = false;
        // ラウンド 1・2・3 の開始。2 と 3 は、お守りを動かさない（同じ人が続けて持つ）ので値が引き継がれる
        for ($round = 1; $round <= 3; $round++) {
            $before = count($game->bga->notify->log);
            try {
                $game->gamestate->start(StateId::ROUND_START);
            } catch (QueueEnded) {
            }
            $new = array_slice($game->bga->notify->log, $before);
            $names = array_column($new, 'name');
            self::assertSame(['roundStarted', 'countersUpdate'], array_slice($names, 0, 2), "round $round");
            $counters = $new[1];
            self::assertNull($counters['to']);
            self::assertSame('', $counters['message'], 'ログの文は出さない');
            self::assertSame($seats, array_map('intval', array_keys($counters['args']['players'])), "round $round: 全席（AI を含む）");

            $datas = $game->frameworkGetAllDatas($ids[0]);
            foreach ($seats as $playerId) {
                $sent = $counters['args']['players'][$playerId];
                self::assertSame($datas['players'][$playerId]['outputNow'], $sent['outputNow'], "round $round, player $playerId");
                if ($sent['outputNow'] > 0) {
                    $sawOutput = true;
                }
            }
        }
        if ($expectOutput) {
            self::assertTrue($sawOutput, 'お守りの分の探査出力を持つ人がいる（このテストが意味を持つ）');
        }
    }
}
