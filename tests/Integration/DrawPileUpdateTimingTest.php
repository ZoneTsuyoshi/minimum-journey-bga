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
 * 人ごとに 1 回、その人に関わる最後の通知の直後に送る（関わる通知が無ければまとまりの最後）。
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

    public function testEachPlayerGetsTheUpdateRightAfterTheirOwnNotification(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('a1', $p1),
            self::note('a2', (string) $p2),
            self::note('a3', $p3),
        ]);
        self::assertSame(
            ['a1', "drawPileUpdate:$p1", 'a2', "drawPileUpdate:$p2", 'a3', "drawPileUpdate:$p3"],
            self::sequence($game),
        );
    }

    public function testNotificationWithoutPlayerIdConcernsEveryone(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('a1', $p1),
            self::note('common', null),
        ]);
        $seq = self::sequence($game);
        self::assertSame(['a1', 'common'], array_slice($seq, 0, 2));
        self::assertEqualsCanonicalizing(["drawPileUpdate:$p1", "drawPileUpdate:$p2", "drawPileUpdate:$p3"], array_slice($seq, 2));
    }

    public function testCountersUpdateWithoutPlayerIdIsNotCountedAsRelated(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('a1', $p1),
            self::note('a2', $p2),
            self::note('a3', $p3),
            self::note('countersUpdate', null),
        ]);
        self::assertSame(
            ['a1', "drawPileUpdate:$p1", 'a2', "drawPileUpdate:$p2", 'a3', "drawPileUpdate:$p3", 'countersUpdate'],
            self::sequence($game),
        );
    }

    public function testPrivateNotificationToAPlayerCountsForThatPlayerOnly(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('a1', $p1),
            self::note('a2', $p2),
            self::note('a3', $p3),
            self::note('secret', $p2, $p2),
        ]);
        self::assertSame(
            ['a1', "drawPileUpdate:$p1", 'a2', 'a3', "drawPileUpdate:$p3", 'secret', "drawPileUpdate:$p2"],
            self::sequence($game),
        );
    }

    public function testPlayerWithNoRelatedNotificationGetsItAtTheEndExactlyOnce(): void
    {
        [$game, [$p1, $p2, $p3]] = $this->newGame(3, [100 => 1, 101 => 1, 102 => 2]);
        $game->mjSendNotifications([
            self::note('a1', $p1),
            self::note('secret', $p2, $p3),
        ]);
        self::assertSame(
            ['a1', "drawPileUpdate:$p1", 'secret', "drawPileUpdate:$p3", "drawPileUpdate:$p2"],
            self::sequence($game),
        );
        $updates = array_filter(self::sequence($game), static fn(string $s): bool => str_starts_with($s, 'drawPileUpdate'));
        self::assertCount(3, $updates);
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
