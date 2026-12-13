<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardCategory;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\CardSet;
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
 * ABYSS・コスト 10 のゲームの準備（021 §7・§12-1。I-46b）。`GameSetup`（変種を直接渡す）と、
 * `Game::setupNewGame`（ゲームオプション 103〜105 の値を渡す）の両方を確かめる。
 */
final class AbyssSetupTest extends DatabaseTestCase
{
    private const IDS = [2460001, 2460002, 2460003, 2460004];

    /** ABYSS の探査カードの枚数（コスト別。017） */
    private const ABYSS_COUNTS = [2 => 13, 4 => 8, 6 => 8, 8 => 7, 10 => 16];

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{int, bool, bool, int, int}>
     */
    public static function variants(): iterable
    {
        foreach ([3, 4] as $seats) {
            foreach ([[false, false], [true, false], [true, true]] as [$abyss, $cost10]) {
                foreach ([GameVariant::SELECTION_ALL, GameVariant::SELECTION_PREFER_ABYSS] as $selection) {
                    foreach ([1, 2, 42] as $seed) {
                        $name = sprintf('%d seats, abyss %d, cost10 %d, selection %d, seed %d', $seats, $abyss, $cost10, $selection, $seed);
                        yield $name => [$seats, $abyss, $cost10, $selection, $seed];
                    }
                }
            }
        }
    }

    /**
     * @return list<int>
     */
    private function runSetup(int $seats, GameVariant $variant, int $seed): array
    {
        $ids = array_slice(self::IDS, 0, $seats);
        $this->addPlayers($ids);
        $rand = new SeededRandom($seed);
        $repo = new \Bga\Games\MinimumJourney\Data\CardRepository($this->db, $rand);
        (new GameSetup($repo, $this->globals, $rand))->run($ids, null, $variant);
        $this->cards = $repo;
        return $ids;
    }

    #[DataProvider('variants')]
    public function testSetupIsConsistent(int $seats, bool $abyss, bool $cost10, int $selection, int $seed): void
    {
        $this->runSetup($seats, new GameVariant($abyss, $cost10 && $abyss, $selection), $seed);
        $costs = $cost10 && $abyss ? [2, 4, 6, 8, 10] : [2, 4, 6, 8];

        // グローバル値
        self::assertSame($abyss, $this->globals->isAbyss());
        self::assertSame($cost10 && $abyss, $this->globals->isCost10());
        self::assertSame($costs, $this->globals->exploreCosts());
        self::assertSame(max($costs), $this->globals->farthestCost());
        self::assertSame($selection, $this->globals->cardSelection());

        // カードの総数
        $quotaTotal = array_sum(array_map(static fn(int $c): int => GameSetup::QUOTAS[$seats][$c], $costs));
        self::assertSame(4 * $seats + $quotaTotal + 2, $this->countAll());
        self::assertSame(0, $this->cards->count(Zone::Void));

        // コストごとの山札・列の枚数と、カードのコスト・重複なし
        $seen = [];
        $pilesTotal = 0;
        foreach ($costs as $cost) {
            $row = GameSetup::ROW_SIZES[$seats][$cost];
            $pile = $this->cards->count(Zone::ExploreDeck, $cost);
            self::assertSame($row, $this->cards->count(Zone::Row, $cost), "row $cost");
            self::assertSame(GameSetup::QUOTAS[$seats][$cost], $row + $pile, "quota $cost");
            self::assertSame(
                range(0, $row - 1),
                array_map(static fn(Card $c): int => $c->order, $this->cards->list(Zone::Row, $cost)),
            );
            $pilesTotal += $pile;
            foreach ([...$this->cards->list(Zone::ExploreDeck, $cost), ...$this->cards->list(Zone::Row, $cost)] as $card) {
                $definition = CardDefinitions::get(sprintf('%03d', $card->cardNo));
                self::assertNotNull($definition);
                self::assertSame($cost, $definition->cost, "card {$card->cardNo}");
                self::assertSame(CardCategory::Drift, $definition->category);
                self::assertSame($cost, $card->locationArg);
                self::assertSame(0, $card->art);
                $seen[] = $card->cardNo;
            }
        }
        self::assertSame(array_values(array_unique($seen)), $seen, '重複なし');
        self::assertCount($quotaTotal, $seen);
        self::assertSame(GameSetup::QUOTAS[$seats][max($costs)] - GameSetup::ROW_SIZES[$seats][max($costs)], $this->globals->farthestPileInitial());
        self::assertSame($pilesTotal, $this->globals->pilesInitialTotal());

        // STANDARD と ABYSS の内訳
        $abyssCount = count(array_filter($seen, static fn(int $no): bool => $no >= 1000));
        if (!$abyss) {
            self::assertSame(0, $abyssCount, 'ABYSS を入れないゲームに ABYSS のカードはない');
        }
        if ($cost10 && $abyss) {
            foreach ($this->cards->list(Zone::ExploreDeck, 10) as $card) {
                self::assertSame(CardSet::Abyss, CardDefinitions::get(sprintf('%03d', $card->cardNo))?->set);
            }
        }
        if ($abyss && $selection === GameVariant::SELECTION_PREFER_ABYSS) {
            // ABYSS を優先: ABYSS のカードは、そのコストの全部（規定枚数を超えるコスト 10 は規定枚数）が入る
            foreach ($costs as $cost) {
                $inCost = array_filter($seen, static fn(int $no): bool => $no >= 1000 && CardDefinitions::get(sprintf('%03d', $no))?->cost === $cost);
                self::assertCount(
                    min(self::ABYSS_COUNTS[$cost], GameSetup::QUOTAS[$seats][$cost]),
                    $inCost,
                    "prefer abyss: cost $cost",
                );
            }
        }

        // Unknown と初期カード・お守り
        $unknown = $this->cards->list(Zone::Unknown);
        self::assertCount(1, $unknown);
        $expected = !($cost10 && $abyss) ? CardKey::Unknown : CardKey::UnknownIi;
        self::assertSame($expected->typeId(), $unknown[0]->cardNo);
        self::assertSame(1, $this->cards->count(Zone::Amulet));
        $ids = array_map('intval', array_column($this->db->rows('SELECT `card_id` FROM `card`'), 'card_id'));
        self::assertCount($this->countAll(), array_unique($ids));
    }

    public function testUnknownCardCostsFollowTheVariant(): void
    {
        foreach ([[false, false, 56, 10], [true, false, 56, 10], [true, true, 1053, 12]] as [$abyss, $cost10, $typeId, $cost]) {
            $this->setUp();
            $this->runSetup(3, new GameVariant($abyss, $cost10), 5);
            $unknown = $this->cards->list(Zone::Unknown)[0];
            self::assertSame($typeId, $unknown->cardNo);
            self::assertSame($cost, CardDefinitions::get(sprintf('%03d', $unknown->cardNo))?->cost);
            self::assertSame(CardCategory::UnknownBand, CardDefinitions::get(sprintf('%03d', $unknown->cardNo))?->category);
        }
    }

    public function testQuotasTableCountsForCost10AreTheRulebookNumbers(): void
    {
        self::assertSame([6, 6, 8, 10, 12], array_map(static fn(array $q): int => $q[10], array_values(GameSetup::QUOTAS)));
    }

    public function testAllCardsSelectionMixesStandardAndAbyssCards(): void
    {
        $withAbyss = 0;
        $withStandard = 0;
        for ($seed = 1; $seed <= 12; $seed++) {
            $this->setUp();
            $this->runSetup(4, new GameVariant(true, true, GameVariant::SELECTION_ALL), $seed);
            foreach ($this->cards->list(Zone::ExploreDeck, 2) as $card) {
                $card->cardNo >= 1000 ? $withAbyss++ : $withStandard++;
            }
        }
        self::assertGreaterThan(0, $withAbyss);
        self::assertGreaterThan(0, $withStandard);
    }

    public function testPreferAbyssTakesTheShortfallFromStandard(): void
    {
        // 4 席・コスト 2: 規定 15 に対し ABYSS は 13 枚。残り 2 枚が STANDARD
        $this->runSetup(4, new GameVariant(true, true, GameVariant::SELECTION_PREFER_ABYSS), 3);
        $cards = [...$this->cards->list(Zone::ExploreDeck, 2), ...$this->cards->list(Zone::Row, 2)];
        $standard = array_filter($cards, static fn(Card $c): bool => $c->cardNo < 1000);
        self::assertCount(15, $cards);
        self::assertCount(2, $standard);
    }

    // ---- Game::setupNewGame（オプションの値から） ----

    /**
     * @param list<int> $ids
     * @param array<int, int|null> $options
     */
    private function newGame(array $ids, array $options, bool $abyssOptionsDefined = true): Game
    {
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(11);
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
     * @return iterable<string, array{int, array<int, int|null>, bool, bool, int}>
     */
    public static function optionCases(): iterable
    {
        $base = [100 => 1, 101 => 1, 102 => 1];
        yield '2 humans, no 103-105' => [2, $base, false, false, 1];
        yield '3 humans, 103 = 1' => [3, $base + [103 => 1, 104 => 2, 105 => 2], false, false, 1];
        yield '2 humans (AI), ABYSS with cost 10' => [2, $base + [103 => 2, 104 => 2, 105 => 1], true, true, 1];
        yield '3 humans, ABYSS without cost 10' => [3, $base + [103 => 2, 104 => 1, 105 => 1], true, false, 1];
        yield '4 humans, ABYSS prefer ABYSS' => [4, $base + [103 => 2, 104 => 2, 105 => 2], true, true, 2];
    }

    /**
     * @param array<int, int|null> $options
     */
    #[DataProvider('optionCases')]
    public function testSetupNewGameReadsTheOptions(int $humans, array $options, bool $abyss, bool $cost10, int $selection): void
    {
        $ids = array_slice(self::IDS, 0, $humans);
        $game = $this->newGame($ids, $options);

        self::assertSame($abyss, $game->globalValues->isAbyss());
        self::assertSame($cost10, $game->globalValues->isCost10());
        self::assertSame($cost10 ? [2, 4, 6, 8, 10] : [2, 4, 6, 8], $game->globalValues->exploreCosts());

        // 統計: ABYSS・コスト 10 の変種の統計だけが初期化されている
        $stats = $game->bga->playerStats->values;
        self::assertSame($abyss, array_key_exists('cards_docked', $stats));
        self::assertSame($cost10, array_key_exists('deck_abyss', $stats));
        self::assertFalse(array_key_exists('strong_amulet_rounds', $stats));

        // getAllDatas の options: STANDARD のゲームは既存の項目だけ
        $datas = $game->frameworkGetAllDatas($ids[0]);
        $expected = ['charmSide' => 1, 'showFame' => 1, 'viewDrawPile' => 1];
        if ($abyss) {
            $expected += ['abyss' => true, 'cost10' => $cost10, 'cardSelection' => $selection];
        }
        self::assertSame($expected, $datas['options']);
        self::assertSame($cost10 ? [2, 4, 6, 8, 10] : [2, 4, 6, 8], array_map('intval', array_keys($datas['piles'])));
        self::assertSame($cost10 ? [2, 4, 6, 8, 10] : [2, 4, 6, 8], array_map('intval', array_keys($datas['rows'])));

        // 進行度: 始まりは 0。最も遠い山札を空にしても 0〜100 に収まる
        self::assertSame(0, $game->getGameProgression());
        $farthest = $game->globalValues->farthestCost();
        foreach ($game->cards->list(Zone::ExploreDeck, $farthest) as $card) {
            $game->cards->move($card, Zone::Void);
        }
        $progress = $game->getGameProgression();
        self::assertGreaterThanOrEqual(0, $progress);
        self::assertLessThanOrEqual(100, $progress);
        self::assertGreaterThan(0, $progress);
    }

    public function testOptionsAreNotReadWhileTheyAreNotDefined(): void
    {
        // 本番の既定（gameoptions.jsonc に 103〜105 を定義するまで）: 103 = 2 を注入しても読まず、STANDARD のゲームになる
        $ids = array_slice(self::IDS, 0, 3);
        try {
            $game = $this->newGame($ids, [100 => 1, 101 => 1, 102 => 1, 103 => 2, 104 => 2, 105 => 2], false);
            self::assertFalse($game->globalValues->isAbyss());
            self::assertFalse($game->globalValues->isCost10());
            self::assertSame([2, 4, 6, 8], $game->globalValues->exploreCosts());
            foreach ([103, 104, 105] as $id) {
                self::assertNotContains($id, FakeOptions::$requested, "option $id must not be read");
            }
            self::assertContains(100, FakeOptions::$requested);
        } finally {
            GameSetup::$abyssOptionsDefined = true;
        }
    }
}
