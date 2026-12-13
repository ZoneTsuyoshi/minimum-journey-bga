<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Game;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\PlaythroughChecker;
use MinimumJourneyTests\Support\Framework\RandomHumans;
use MinimumJourneyTests\Support\Schema;
use MinimumJourneyTests\Support\SeededRandom;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * ABYSS のゲームが、ゲームオプション 103〜105 の値から準備され、数ラウンド回ること（021 §14。I-46b）。
 * ABYSS の全ゲームの通しのテスト（最終得点まで）は次のタスク。ここでは「始められて、数ラウンド回り、見張りが通る」ことだけを確かめる。
 * 本物の `Game`・状態クラスを、`TwoPlayerPlaythroughTest` と同じ代用品の上で動かす。
 */
final class AbyssSetupPlaythroughTest extends DatabaseTestCase
{
    private const FIRST_PLAYER_ID = 2470001;
    private const ROUNDS = 3;

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function games(): iterable
    {
        // 人数, 104（コスト 10）, 105（選び方）, 種
        foreach ([2, 3, 4] as $humans) {
            foreach ([[2, 1], [1, 2], [2, 2]] as [$cost10, $selection]) {
                foreach ([1, 2] as $seed) {
                    yield "$humans humans, cost10 option $cost10, selection $selection, seed $seed" => [$humans, $cost10, $selection, $seed];
                }
            }
        }
    }

    #[DataProvider('games')]
    public function testAbyssGameStartsAndRunsSeveralRounds(int $humanCount, int $cost10Option, int $selection, int $seed): void
    {
        $ids = range(self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + $humanCount - 1);
        $rng = new SeededRandom($seed * 11 + $humanCount);
        $options = [100 => $rng(1, 2), 101 => 1, 102 => 1, 103 => 2, 104 => $cost10Option, 105 => $selection];

        Schema::reset($this->db);
        if ($humanCount !== 2) {
            $this->db->execute('DROP TABLE `playerextra`');
        }
        $this->db->execute('START TRANSACTION');
        GameRandom::seed($seed);
        Environment::reset($this->db, $options, $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $machine = $game->gamestate;

        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'P' . $id];
        }
        $previous = set_error_handler(static function (int $no, string $message, string $file, int $line): bool {
            throw new \ErrorException($message, 0, $no, $file, $line);
        });
        try {
            $checker = new PlaythroughChecker($game, $machine, $this->db, $ids, $humanCount === 2);
            $humans = new RandomHumans(
                $machine,
                $rng,
                $ids,
                fn(int $playerId): int => (int) $this->db->value("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'prep' AND `card_location_arg` = $playerId"),
            );
            $initial = $game->frameworkSetup($players, $options);
            self::assertTrue($game->globalValues->isAbyss());
            self::assertSame($cost10Option === 2, $game->globalValues->isCost10());
            $checker->start();
            $machine->beforeEnter = $checker->onEnter(...);
            $machine->start($initial);
            $moves = 0;
            while (!$machine->hasEnded() && ($machine->entryCounts['RoundStart'] ?? 0) <= self::ROUNDS) {
                if (++$moves > 20000) {
                    throw new \LogicException('too many human moves');
                }
                $humans->move();
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException(sprintf(
                "[seed %d, %d humans, cost10 option %d, selection %d] %s\nrecent states: %s",
                $seed,
                $humanCount,
                $cost10Option,
                $selection,
                $e->getMessage(),
                implode(' > ', $machine->recent),
            ), 0, $e);
        } finally {
            restore_error_handler();
            unset($previous);
        }

        self::assertGreaterThan(self::ROUNDS - 1, $machine->entryCounts['RoundStart'] ?? 0);
        $progress = $game->getGameProgression();
        self::assertGreaterThanOrEqual(0, $progress);
        self::assertLessThanOrEqual(100, $progress);
    }
}
