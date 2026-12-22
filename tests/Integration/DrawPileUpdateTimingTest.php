<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Game;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Schema;

/**
 * デッキの一覧の更新（N36 drawPileUpdate）を送る位置の回帰テスト（I-85）。
 * 人ごとに 1 回、その人の山札の枚数を変える最後の通知の直後に送る（そういう通知が無ければまとまりの最後。I-86 で、関わる通知を山札の通知に限った）。
 */
final class DrawPileUpdateTimingTest extends DatabaseTestCase
{
    private const FIRST_PLAYER_ID = 2790001;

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
    private function newGame(int $humans, array $options): array
    {
        $ids = range(self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + $humans - 1);
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(3);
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

    /**
     * @param int|string|null $playerId null なら player_id なし
     */
    private static function note(string $name, int|string|null $playerId, ?int $to = null): Notification
    {
        return new Notification($to, $name, '', $playerId === null ? [] : ['player_id' => $playerId]);
    }

    /**
     * 送られた通知を「名前」または「drawPileUpdate:宛先」の列にする。
     *
     * @return list<string>
     */
    private static function sequence(Game $game): array
    {
        $out = [];
        foreach ($game->bga->notify->log as $entry) {
            $out[] = $entry['name'] === 'drawPileUpdate' ? 'drawPileUpdate:' . $entry['to'] : $entry['name'];
        }
        return $out;
    }

    public function testEachPlayerGetsTheUpdateRightAfterTheirOwnDeckNotification(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('cardDrawn', $p1),
            self::note('cardDrawn', (string) $p2),
            self::note('cardDrawn', $p3),
        ]);
        self::assertSame(
            ['cardDrawn', "drawPileUpdate:$p1", 'cardDrawn', "drawPileUpdate:$p2", 'cardDrawn', "drawPileUpdate:$p3"],
            self::sequence($game),
        );
    }

    public function testNonDeckNotificationsWithoutPlayerIdDoNotDelayTheUpdate(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('cardDrawn', $p1),
            self::note('cardDrawn', $p2),
            self::note('cardDrawn', $p3),
            self::note('rowRefilled', null),
            self::note('roundStarted', null),
            self::note('countersUpdate', null),
        ]);
        self::assertSame(
            [
                'cardDrawn', "drawPileUpdate:$p1", 'cardDrawn', "drawPileUpdate:$p2", 'cardDrawn', "drawPileUpdate:$p3",
                'rowRefilled', 'roundStarted', 'countersUpdate',
            ],
            self::sequence($game),
        );
    }

    public function testDeckNotificationWithoutPlayerIdConcernsEveryone(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('cardDrawn', $p1),
            self::note('cardsGatheredToDecks', null),
            self::note('dockTurned', $p1),
            self::note('rowRefilled', null),
            self::note('roundStarted', null),
        ]);
        $seq = self::sequence($game);
        self::assertSame(['cardDrawn', 'cardsGatheredToDecks'], array_slice($seq, 0, 2));
        self::assertEqualsCanonicalizing(["drawPileUpdate:$p1", "drawPileUpdate:$p2", "drawPileUpdate:$p3"], array_slice($seq, 2, 3));
        self::assertSame(['dockTurned', 'rowRefilled', 'roundStarted'], array_slice($seq, 5));
    }

    public function testPlayerWithOnlyNonDeckNotificationsGetsItAtTheEndExactlyOnce(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('cardDrawn', $p1),
            self::note('dockTurned', $p2),
            self::note('rowRefilled', null),
        ]);
        $seq = self::sequence($game);
        self::assertSame(['cardDrawn', "drawPileUpdate:$p1", 'dockTurned', 'rowRefilled'], array_slice($seq, 0, 4));
        self::assertEqualsCanonicalizing(["drawPileUpdate:$p2", "drawPileUpdate:$p3"], array_slice($seq, 4));
        self::assertCount(3, array_filter($seq, static fn(string $s): bool => str_starts_with($s, 'drawPileUpdate')));
    }

    public function testPrivateDeckNotificationToAPlayerCountsForThatPlayerOnly(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('cardDrawn', $p1),
            self::note('cardDrawn', $p2),
            self::note('cardDrawn', $p3),
            self::note('cardReturned', $p2, $p2),
        ]);
        self::assertSame(
            ['cardDrawn', "drawPileUpdate:$p1", 'cardDrawn', 'cardDrawn', "drawPileUpdate:$p3", 'cardReturned', "drawPileUpdate:$p2"],
            self::sequence($game),
        );
    }

    public function testRealReturnPhaseSendsEachUpdateRightAfterTheGather(): void
    {
        [$game, $ids] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->globalValues->setRoundNo(1);
        $order = $game->mjSeatOrder();
        $notifications = [
            ...$game->returnPhase->shuffle($order),
            ...$game->returnPhase->refill($order)->notifications,
            self::note('roundStarted', null),
        ];
        $game->bga->notify->log = [];
        $game->mjSendNotifications($notifications);

        $seq = self::sequence($game);
        $gatherAt = array_search('cardsGatheredToDecks', $seq, true);
        $roundAt = array_search('roundStarted', $seq, true);
        self::assertIsInt($gatherAt);
        self::assertIsInt($roundAt);
        foreach ($ids as $playerId) {
            $at = array_search("drawPileUpdate:$playerId", $seq, true);
            self::assertIsInt($at);
            self::assertGreaterThan($gatherAt, $at);
            self::assertLessThan($roundAt, $at, 'before roundStarted');
        }
        self::assertCount(3, array_filter($seq, static fn(string $s): bool => str_starts_with($s, 'drawPileUpdate')));
    }

    public function testNothingIsSentWhenTheOptionIsOffOrThereAreNoNotifications(): void
    {
        [$game, [$p1]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 1]);
        $game->mjSendNotifications([self::note('a1', $p1)]);
        self::assertSame(['a1'], self::sequence($game));

        [$game] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([]);
        self::assertSame([], self::sequence($game));
    }

    public function testRealRevealPutsEachUpdateBetweenOneDrawAndTheNext(): void
    {
        [$game, $ids] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->globalValues->setRoundNo(1);
        $order = $game->mjSeatOrder();
        $game->prepPhase->begin($order);
        foreach ($game->globalValues->prepSelectors() as $playerId) {
            $game->prepPhase->select($playerId, PrepChoice::Draw);
        }
        $game->prepPhase->lock($order);
        $reveal = $game->prepPhase->reveal($order);
        self::assertSame('resolve', $reveal->transition);

        $game->bga->notify->log = [];
        $game->mjSendNotifications($reveal->notifications);

        $log = $game->bga->notify->log;
        $drawnAt = [];
        $updateAt = [];
        foreach ($log as $position => $entry) {
            if ($entry['name'] === 'cardDrawn') {
                $drawnAt[(int) $entry['args']['player_id']] = $position;
            } elseif ($entry['name'] === 'drawPileUpdate') {
                $updateAt[(int) $entry['to']] = $position;
            }
        }
        self::assertCount(3, $drawnAt);
        self::assertCount(3, $updateAt, 'one update per human');
        $positions = array_values($drawnAt);
        foreach ($ids as $playerId) {
            self::assertGreaterThan($drawnAt[$playerId], $updateAt[$playerId], 'after the player\'s own reveal');
            $next = array_values(array_filter($positions, static fn(int $x): bool => $x > $drawnAt[$playerId]));
            if ($next !== []) {
                self::assertLessThan(min($next), $updateAt[$playerId], 'before the next player\'s reveal');
            }
        }
    }
}
