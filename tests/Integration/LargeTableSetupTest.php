<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardCategory;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use Bga\Games\MinimumJourney\Setup\GameVariant;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\FakeOptions;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Schema;
use MinimumJourneyTests\Support\SeededRandom;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 5〜6 人のゲームの準備（021 §8。I-47）。規定枚数・Unknown III・（強）と（弱）のお守りと持ち主（左隣）・オプション 106。
 */
final class LargeTableSetupTest extends DatabaseTestCase
{
    private const IDS = [2480001, 2480002, 2480003, 2480004, 2480005, 2480006];

    /** 016 §3-9 の表を自分で写した値（人数 => コスト => [規定枚数, 列の枚数]） */
    private const TABLE = [
        5 => [2 => [18, 4], 4 => [18, 4], 6 => [15, 3], 8 => [12, 2], 10 => [10, 2]],
        6 => [2 => [21, 5], 4 => [21, 4], 6 => [18, 3], 8 => [14, 2], 10 => [12, 2]],
    ];

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        GameSetup::$abyssOptionsDefined = true;
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function cases(): iterable
    {
        foreach ([5, 6] as $seats) {
            foreach ([GameVariant::SELECTION_ALL, GameVariant::SELECTION_PREFER_ABYSS] as $selection) {
                foreach ([GameVariant::STRONG_SEND_OFF, GameVariant::STRONG_FORTUNE] as $strong) {
                    foreach ([1, 2, 3] as $seed) {
                        yield "$seats seats, selection $selection, strong $strong, seed $seed" => [$seats, $selection, $strong, $seed];
                    }
                }
            }
        }
    }

    /**
     * @return list<int>
     */
    private function runSetup(int $seats, int $selection, int $strong, int $seed, ?int $charmOption = null): array
    {
        $ids = array_slice(self::IDS, 0, $seats);
        $this->addPlayers($ids);
        $rand = new SeededRandom($seed);
        $repo = new CardRepository($this->db, $rand);
        (new GameSetup($repo, $this->globals, $rand))->run($ids, $charmOption, new GameVariant(true, true, $selection, $strong));
        $this->cards = $repo;
        return $ids;
    }

    #[DataProvider('cases')]
    public function testSetupIsConsistent(int $seats, int $selection, int $strong, int $seed): void
    {
        $ids = $this->runSetup($seats, $selection, $strong, $seed);

        self::assertTrue($this->globals->isAbyss());
        self::assertTrue($this->globals->isCost10());
        self::assertSame([2, 4, 6, 8, 10], $this->globals->exploreCosts());
        self::assertSame(10, $this->globals->farthestCost());

        // 枚数: 探査山札 + 列 = 規定枚数、列 = 表のかっこの中
        $seen = [];
        $pilesTotal = 0;
        foreach (self::TABLE[$seats] as $cost => [$quota, $rowSize]) {
            $pile = $this->cards->count(Zone::ExploreDeck, $cost);
            self::assertSame($rowSize, $this->cards->count(Zone::Row, $cost), "row $cost");
            self::assertSame($quota - $rowSize, $pile, "pile $cost");
            self::assertSame(range(0, $rowSize - 1), array_map(static fn(Card $c): int => $c->order, $this->cards->list(Zone::Row, $cost)));
            $pilesTotal += $pile;
            foreach ([...$this->cards->list(Zone::ExploreDeck, $cost), ...$this->cards->list(Zone::Row, $cost)] as $card) {
                $definition = CardDefinitions::get(sprintf('%03d', $card->cardNo));
                self::assertSame($cost, $definition?->cost);
                self::assertSame(CardCategory::Drift, $definition->category);
                $seen[] = $card->cardNo;
            }
        }
        self::assertSame(array_values(array_unique($seen)), $seen, '重複なし');
        self::assertSame($pilesTotal, $this->globals->pilesInitialTotal());
        self::assertSame(self::TABLE[$seats][10][0] - self::TABLE[$seats][10][1], $this->globals->farthestPileInitial());
        $total = array_sum(array_map(static fn(array $q): int => $q[0], self::TABLE[$seats]));
        self::assertSame(4 * $seats + $total + 1 + 2, $this->countAll(), '初期 4 枚 × 人数 + 探査カード + Unknown + お守り 2 枚');

        // 初期デッキ: 4 枚ずつ。絵柄の組は重ならない
        $arts = [];
        foreach ($ids as $id) {
            self::assertSame(4, $this->cards->count(Zone::Deck, $id));
            foreach ($this->cards->list(Zone::Deck, $id) as $card) {
                $arts[] = $card->cardNo . ':' . $card->art;
            }
        }
        self::assertSame(array_values(array_unique($arts)), $arts);

        // Unknown は III（A154）
        $unknown = $this->cards->list(Zone::Unknown);
        self::assertCount(1, $unknown);
        self::assertSame(CardKey::UnknownIii->typeId(), $unknown[0]->cardNo);
        self::assertSame(13, CardDefinitions::get(sprintf('%03d', $unknown[0]->cardNo))?->cost);
    }

    #[DataProvider('cases')]
    public function testAmuletsAreStrongPlusWeakAndWeakHolderIsTheLeftNeighbour(int $seats, int $selection, int $strong, int $seed): void
    {
        $ids = $this->runSetup($seats, $selection, $strong, $seed, 2);
        $amulets = $this->cards->amuletCards();
        self::assertCount(2, $amulets);

        // （強）が先頭。面はオプション 106（1 = A155、2 = A156）。（弱）は 100 の面（2 = 厄除け）
        self::assertTrue(CardRepository::isStrongAmulet($amulets[0]));
        self::assertFalse(CardRepository::isStrongAmulet($amulets[1]));
        self::assertSame($strong === 2 ? CardKey::FortuneCharm->typeId() : CardKey::SendOffCharm->typeId(), $amulets[0]->cardNo);
        self::assertSame(CardKey::WardCharm->typeId(), $amulets[1]->cardNo);

        // （弱）の持ち主は（強）の持ち主の左隣（席順で次。末尾の次は先頭）
        $strongSeat = array_search($amulets[0]->locationArg, $ids, true);
        self::assertNotFalse($strongSeat);
        self::assertSame($ids[($strongSeat + 1) % $seats], $amulets[1]->locationArg);
        self::assertSame($amulets[0]->locationArg, $this->cards->orderHolder());
        self::assertSame($amulets[1]->id, $this->cards->heldAmulet($amulets[1]->locationArg)?->id);
    }

    public function testStrongHolderIsRandomAndEverySeatAppearsIncludingTheLastWrapping(): void
    {
        foreach ([5, 6] as $seats) {
            $strongSeats = [];
            for ($seed = 1; $seed <= 60; $seed++) {
                $this->setUp();
                $ids = $this->runSetup($seats, GameVariant::SELECTION_ALL, 1, $seed);
                $strongSeats[(int) array_search($this->cards->orderHolder(), $ids, true)] = true;
            }
            self::assertCount($seats, $strongSeats, "$seats seats: every seat should hold the strong amulet for some seed");
        }
    }

    public function testStarterCardsAreNotAffectedByTheSeatCount(): void
    {
        $ids = $this->runSetup(6, GameVariant::SELECTION_ALL, 1, 9);
        $ks = [];
        foreach ($ids as $id) {
            $flag = array_values(array_filter($this->cards->list(Zone::Deck, $id), static fn(Card $c): bool => $c->cardNo === CardKey::Flag->typeId()));
            $ks[] = $flag[0]->art;
        }
        sort($ks);
        self::assertSame([1, 2, 3, 4, 5, 6], $ks, '6 人は 6 組の絵柄を使い切る');
    }

    // ---- Game::setupNewGame（人数・オプション 106 から） ----

    /**
     * @param list<int> $ids
     * @param array<int, int|null> $options
     */
    private function newGame(array $ids, array $options, bool $abyssOptionsDefined): Game
    {
        Schema::reset($this->db);
        $this->db->execute('DROP TABLE `playerextra`');
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(5);
        Environment::reset($this->db, $options, $ids);
        GameSetup::$abyssOptionsDefined = $abyssOptionsDefined;
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'P' . $id];
        }
        $game->gamestate->start($game->frameworkSetup($players, $options));
        return $game;
    }

    /**
     * @return iterable<string, array{int, int|null, int}>
     */
    public static function strongOptions(): iterable
    {
        yield '5 players, 106 = 1' => [5, 1, 1055];
        yield '5 players, 106 = 2' => [5, 2, 1056];
        yield '6 players, 106 = 2' => [6, 2, 1056];
        yield '6 players, no 106 value' => [6, null, 1055];
    }

    #[DataProvider('strongOptions')]
    public function testSetupNewGameReadsOption106(int $humans, ?int $option, int $strongCardNo): void
    {
        $ids = array_slice(self::IDS, 0, $humans);
        // 103・104 に STANDARD のみ・コスト 10 なしを入れても、5〜6 人は ABYSS とコスト 10（隠したオプションの値は無視）
        $game = $this->newGame($ids, [100 => 1, 101 => 1, 102 => 1, 103 => 1, 104 => 1, 106 => $option], true);
        self::assertTrue($game->globalValues->isAbyss());
        self::assertTrue($game->globalValues->isCost10());
        self::assertSame($strongCardNo, $game->cards->amuletCards()[0]->cardNo);
        self::assertSame(CardKey::UnknownIii->typeId(), $game->cards->list(Zone::Unknown)[0]->cardNo);

        // 統計 40 は（強）のお守りがあるゲームだけ初期化される
        self::assertArrayHasKey('strong_amulet_rounds', $game->bga->playerStats->values);

        $datas = $game->frameworkGetAllDatas($ids[0]);
        self::assertSame($humans, count($datas['playerOrder']));
        self::assertSame($ids, array_map('intval', $datas['playerOrder']));
        self::assertNotNull($datas['charmStrong']);
        self::assertNotNull($datas['charm']);
        self::assertSame($humans, count($datas['players']));
        self::assertSame([2, 4, 6, 8, 10], array_map('intval', array_keys($datas['rows'])));
        $quota = array_map(static fn(int $c): int => (int) GameSetup::ROW_SIZES[$humans][$c], [2, 4, 6, 8, 10]);
        self::assertSame($quota, array_map(static fn(array $row): int => count($row), array_values($datas['rows'])));
        self::assertSame(0, $game->getGameProgression());
        $colors = array_column(Environment::db()->rows('SELECT `player_color` FROM `player`'), 'player_color');
        self::assertCount($humans, array_unique($colors), '色は重ならない');
    }

    public function testFiveAndSixPlayersBecomeAbyssEvenWhileTheOptionsAreNotDefined(): void
    {
        // 切り替え（GameSetup::$abyssOptionsDefined）が false の間は、103〜106 を 1 回も読まない。5〜6 人は人数で ABYSS・コスト 10
        foreach ([5, 6] as $humans) {
            $ids = array_slice(self::IDS, 0, $humans);
            $game = $this->newGame($ids, [100 => 1, 101 => 1, 102 => 1, 106 => 2], false);
            self::assertTrue($game->globalValues->isAbyss());
            self::assertTrue($game->globalValues->isCost10());
            self::assertSame(1055, $game->cards->amuletCards()[0]->cardNo, '106 は読まず、既定の門出');
            foreach ([103, 104, 105, 106] as $id) {
                self::assertNotContains($id, FakeOptions::$requested, "option $id must not be read");
            }
        }
        // 3〜4 人は STANDARD のまま、お守りは 1 枚で統計 40 もない
        $game = $this->newGame(array_slice(self::IDS, 0, 4), [100 => 1, 101 => 1, 102 => 1], false);
        self::assertFalse($game->globalValues->isAbyss());
        self::assertCount(1, $game->cards->amuletCards());
        self::assertArrayNotHasKey('strong_amulet_rounds', $game->bga->playerStats->values);
        $datas = $game->frameworkGetAllDatas(self::IDS[0]);
        self::assertNull($datas['charmStrong']);
    }
}
