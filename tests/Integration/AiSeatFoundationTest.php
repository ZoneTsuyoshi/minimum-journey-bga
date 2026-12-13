<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\AiRepository;
use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\ResolveEntryRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\SeededRandom;

/**
 * 2 人用ルールの AI の席の土台（仕様書 020 I-30）: playerextra・PlayerValues の切り替え・2 人の準備・盤面・隣。
 */
final class AiSeatFoundationTest extends DatabaseTestCase
{
    private const HUMANS = [2310001, 2310002];
    private const AI = AiSeat::ID;

    private AiRepository $ai;

    protected function setUp(): void
    {
        parent::setUp();
        // AI が有効（人がちょうど 2 人）のテーブルとして組み立てる。3〜4 人は DatabaseTestCase の既定（無効）
        $this->ai = new AiRepository($this->db, static fn(): bool => true);
        $this->players = new PlayerValues($this->db);
    }

    /**
     * @return list<int> 席順（人 2 人 + AI）
     */
    private function setupTwoPlayers(int $seed = 3): array
    {
        $this->addPlayers(self::HUMANS);
        $this->ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);
        $seats = [...self::HUMANS, self::AI];
        $rand = new SeededRandom($seed);
        $this->cards = new CardRepository($this->db, $rand);
        (new GameSetup($this->cards, $this->globals, $rand))->run($seats);
        return $seats;
    }

    public function testNoAiRowMeansNoAiSeat(): void
    {
        self::assertNull($this->ai->view(), '行がなければ null');
        $disabled = new AiRepository($this->db);
        self::assertFalse($disabled->enabled());
        $this->addPlayers([1, 2, 3]);
        // 3 人のときの PlayerValues は player だけを見る
        self::assertSame([1 => false, 2 => false, 3 => false], (new PlayerValues($this->db))->prepFinishedMap());
    }

    public function testAiRowCarriesNameColorAndScore(): void
    {
        $this->ai->create("A'I", '0000ff');
        $this->players->createSeats([AiSeat::ID]);
        self::assertTrue($this->ai->enabled());
        self::assertSame("A'I", $this->ai->name());
        self::assertSame(['id' => self::AI, 'score' => 0, 'color' => '0000ff', 'name' => "A'I"], $this->ai->view());
        $this->ai->setScore(12, 3);
        self::assertSame(12, $this->ai->view()['score'] ?? null);
        self::assertSame(3, (int) $this->db->value('SELECT `player_score_aux` FROM `playerextra`'));
        self::assertSame(AiSeat::SEAT_NO, (int) $this->db->value('SELECT `player_no` FROM `playerextra`'));
    }

    public function testPlayerValuesReadAndWriteTheAiRowInSeatValues(): void
    {
        $this->addPlayers(self::HUMANS);
        $this->ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);

        self::assertFalse($this->players->prepFinished(self::AI));
        self::assertNull($this->players->prepChoice(self::AI));
        self::assertFalse($this->players->isHalved(self::AI));
        self::assertNull($this->players->exploreOutput(self::AI));

        $this->players->setPrepFinished(self::AI, true);
        $this->players->setPrepChoice(self::AI, PrepChoice::Draw);
        $this->players->setHalved(self::AI, true);
        $this->players->setExploreOutput(self::AI, 7);

        self::assertTrue($this->players->prepFinished(self::AI));
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::AI));
        self::assertTrue($this->players->isHalved(self::AI));
        self::assertSame(7, $this->players->exploreOutput(self::AI));
        // 人の行は変わらない
        foreach (self::HUMANS as $id) {
            self::assertFalse($this->players->prepFinished($id));
            self::assertNull($this->players->prepChoice($id));
        }
        self::assertSame(7, (int) $this->db->value('SELECT `explore_output` FROM `seat_values` WHERE `player_id` = ' . self::AI));

        $map = $this->players->prepFinishedMap();
        self::assertSame([self::HUMANS[0] => false, self::HUMANS[1] => false, self::AI => true], $map);
        $chosen = $this->players->prepChosenMap();
        self::assertTrue($chosen[self::AI]);
        self::assertFalse($chosen[self::HUMANS[0]]);

        $this->players->clearPrepChoices();
        self::assertNull($this->players->prepChoice(self::AI));
        $this->players->resetRoundValues();
        self::assertFalse($this->players->prepFinished(self::AI));
        self::assertFalse($this->players->isHalved(self::AI));
        self::assertNull($this->players->exploreOutput(self::AI));
    }

    public function testResolveEntryAcceptsTheNegativeAiId(): void
    {
        $this->addPlayers(self::HUMANS);
        $repo = new ResolveEntryRepository($this->db);
        $id = $repo->insert(self::AI, null, 105, 'draw', null, 1, 1, 'pending');
        $entry = $repo->all()[0];
        self::assertSame($id, $entry->id);
        self::assertSame(self::AI, $entry->player);
    }

    public function testTwoPlayerSetupUsesThreePlayerRowsAndGivesTheAiAStarterDeck(): void
    {
        $seats = $this->setupTwoPlayers();

        foreach (GameSetup::EXPLORE_COSTS as $cost) {
            self::assertSame(GameSetup::ROW_SIZES[3][$cost], $this->cards->count(Zone::Row, $cost));
            self::assertSame(
                GameSetup::QUOTAS[3][$cost],
                $this->cards->count(Zone::Row, $cost) + $this->cards->count(Zone::ExploreDeck, $cost),
            );
        }
        self::assertSame(1, $this->cards->count(Zone::Unknown));
        self::assertSame(4 * 3 + (13 + 13 + 10 + 8) + 1 + 1, $this->countAll());

        $ks = [];
        foreach ($seats as $id) {
            $deck = $this->cards->list(Zone::Deck, $id);
            $nos = array_map(static fn($c): int => $c->cardNo, $deck);
            sort($nos);
            self::assertSame([1, 2, 2, 3], $nos, "seat $id");
            foreach ($deck as $card) {
                if ($card->cardNo === 1) {
                    $ks[] = $card->art;
                }
            }
        }
        self::assertCount(3, array_unique($ks), 'AI の絵柄の組は人 2 人と重ならない');
        self::assertSame(0, $this->cards->count(Zone::Prep, self::AI));
    }

    public function testCharmStartsWithAHumanNeverTheAi(): void
    {
        $holders = [];
        for ($seed = 1; $seed <= 40; $seed++) {
            $this->setUp();
            $this->setupTwoPlayers($seed);
            $holder = $this->cards->list(Zone::Amulet)[0]->locationArg;
            self::assertContains($holder, self::HUMANS);
            $holders[$holder] = true;
        }
        self::assertCount(2, $holders, '人の 2 人とも初期の持ち主になりうる');
    }

    public function testBoardViewIncludesTheAiSeat(): void
    {
        $seats = $this->setupTwoPlayers();

        $board = (new BoardView($this->cards, $this->globals, $this->players))->build($seats);

        self::assertSame($seats, $board['playerOrder']);
        self::assertSame(self::AI, $board['playerOrder'][2]);
        self::assertSame([...self::HUMANS, self::AI], array_keys($board['players']));
        self::assertSame(4, $board['players'][self::AI]['deckCount']);
        self::assertSame(0, $board['players'][self::AI]['prepCount']);
        self::assertFalse($board['players'][self::AI]['prepFinished']);
        self::assertNull($board['players'][self::AI]['output']);
        self::assertSame([], $board['players'][self::AI]['prep']);
        // 山札の中身は出ない（人と同じ）
        $json = json_encode($board, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('prep_choice', $json);
        self::assertContains($board['charm']['holder'] ?? null, self::HUMANS);
    }

    public function testBoardViewCarriesAiAsAmuletHolderAndVoidActor(): void
    {
        $seats = $this->setupTwoPlayers();
        $charm = $this->cards->list(Zone::Amulet)[0];
        $this->cards->move($charm, Zone::Amulet, self::AI);
        $board = (new BoardView($this->cards, $this->globals, $this->players))->build($seats);
        self::assertSame(self::AI, $board['charm']['holder']);
    }

    public function testMicrosatelliteLeftNeighborSkipsTheAiForHumans(): void
    {
        $seats = $this->setupTwoPlayers();
        [$a, $b] = self::HUMANS;
        $this->globals->setRoundNo(2);
        // B の準備場: 小型衛星（125）を含む 3 枚。探査力 1+1+? の差だけ見る
        foreach ([CardKey::Crew, CardKey::StarterShip, CardKey::Microsatellite] as $i => $key) {
            $this->cards->create($key->typeId(), 0, Zone::Prep, $b, $i);
        }
        $calculator = new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $seats);

        // A の準備場が 2 枚: 左隣（AI を飛ばして A）は 2 枚なので 3 <= 2 は偽
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, $a, 0);
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, $a, 1);
        $without = $calculator->total($b);
        // A が 3 枚になれば 3 <= 3 で +1。AI の準備場（0 枚）を見ていたら増えない
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, $a, 2);
        self::assertSame($without + 1, $calculator->total($b));
    }
}
