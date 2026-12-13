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
 * 5 人・6 人のゲーム（ABYSS・コスト 10・（強）と（弱）のお守り）を、準備（setupNewGame）から最終得点（状態 60）まで、
 * 本物の `Game` と状態クラスで流す通しのテスト（021 §14。I-47）。道具は `TwoPlayerPlaythroughTest` と同じ
 * （`RandomHumans` が操作し、`PlaythroughChecker` が見張る。お守りは 2 枚・1 人 1 枚・（強）は 1 枚の検査を含む）。
 */
final class LargeTablePlaythroughTest extends DatabaseTestCase
{
    private const FIRST_PLAYER_ID = 2490001;

    protected function tearDown(): void
    {
        // 失敗したゲームのトランザクションを開いたままにしない（次のテストの DROP TABLE がメタデータのロックで待ち続ける）
        try {
            $this->db->execute('ROLLBACK');
        } catch (\Throwable) {
        }
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function games(): iterable
    {
        foreach ([5, 6] as $humans) {
            foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $seed) {
                yield "$humans players, seed $seed" => [$humans, $seed];
            }
        }
    }

    #[DataProvider('games')]
    public function testGameRunsFromSetupToTheFinalScoring(int $humanCount, int $seed): void
    {
        $ids = range(self::FIRST_PLAYER_ID, self::FIRST_PLAYER_ID + $humanCount - 1);
        $rng = new SeededRandom($seed * 13 + $humanCount);
        // 103〜105 は 5〜6 人では隠れているので入れない。106（（強）の面）は種で変える
        $options = [100 => $rng(1, 2), 101 => $rng(1, 2), 102 => $rng(1, 2), 106 => $seed % 2 === 0 ? 2 : 1];

        Schema::reset($this->db);
        $this->db->execute('DROP TABLE `playerextra`');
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
            $checker = new PlaythroughChecker($game, $machine, $this->db, $ids, false);
            $humans = new RandomHumans(
                $machine,
                $rng,
                $ids,
                fn(int $playerId): int => (int) $this->db->value("SELECT COUNT(*) FROM `card` WHERE `card_location` = 'prep' AND `card_location_arg` = $playerId"),
            );
            $initial = $game->frameworkSetup($players, $options);
            self::assertTrue($game->globalValues->isAbyss());
            self::assertTrue($game->globalValues->isCost10());
            $checker->start();
            $machine->beforeEnter = $checker->onEnter(...);
            $machine->start($initial);
            $moves = 0;
            while (!$machine->hasEnded()) {
                if (++$moves > 40000) {
                    throw new \LogicException('too many human moves: the game does not end');
                }
                $humans->move();
            }
            $checker->finish();
            foreach (Environment::$sqlLog as $sql) {
                if (str_contains($sql, 'playerextra')) {
                    throw new \LogicException("$humanCount players: SQL touched playerextra: $sql");
                }
            }
            if (($machine->entryCounts['FinalScoring'] ?? 0) !== 1) {
                throw new \LogicException('FinalScoring was not entered exactly once');
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException(sprintf(
                "[seed %d, %d players] %s\nrecent states: %s",
                $seed,
                $humanCount,
                $e->getMessage(),
                implode(' > ', $machine->recent),
            ), 0, $e);
        } finally {
            restore_error_handler();
            unset($previous);
        }

        self::assertTrue($machine->hasEnded());
        self::assertGreaterThan(1, $machine->entryCounts['RoundStart'] ?? 0, 'the game should go through several rounds');
        // 統計 40 は（強）のお守りのゲームで記録されている（最終は 0 以上の人がいる）
        self::assertArrayHasKey('strong_amulet_rounds', $game->bga->playerStats->values);
        $strongRounds = array_sum(array_map('intval', $game->bga->playerStats->values['strong_amulet_rounds']));
        self::assertSame($machine->entryCounts['RoundStart'] ?? 0, $strongRounds, '（強）の持ち主は毎ラウンドちょうど 1 人');
        if (getenv('MJ_PLAYTHROUGH_REPORT') !== false) {
            fwrite(STDERR, sprintf("[large] %d players seed %d: %d rounds\n", $humanCount, $seed, $machine->entryCounts['RoundStart'] ?? 0));
        }
    }
}
