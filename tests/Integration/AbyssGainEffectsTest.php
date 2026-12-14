<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\GameFramework\UserException;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\EffectQueue;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
use Bga\Games\MinimumJourney\Flow\GainEvents;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\Trigger;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Schema;

/**
 * 獲得したときに働く ABYSS の効果（021 §6-5・§6-5c・§9。I-44b2）を、本物の `Game` と状態クラス（44 → 27 → 44）で、代用品の状態機械の上で動かす。
 * ABYSS のカードは本物のゲームに出ない（I-46 まで）ので、準備のあとに DB のカードをすべて消して必要なカードだけを置き、グローバル値 abyss を true にして、
 * 探査フェイズの A の手番（探査済み）で、獲得の出来事を積んで状態 44（AcquireDispatch）から始める。列が尽きて 48（ExploreTurnEnd）に入ろうとしたところで止める。
 * 期待値は 021 §9・§6-5c と裁定（Q 番号をテスト名に付けたもの）から導く（実装に合わせない）。
 * 対象: A133・A142・A149・A156（獲得時）、A107（探査中の反応）、A145（整備中(獲得時)）、自分の効果どうしの順（R3）、除外・整備・獲得の入れ子、115 の除外のあとの解決。
 */
final class AbyssGainEffectsTest extends DatabaseTestCase
{
    private const A = 2443001;
    private const B = 2443002;

    private Game $game;
    /** @var list<int> */
    private array $humans = [];

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    // ---- 組み立て ----

    private function newGame(): void
    {
        $this->humans = [self::A, self::B];
        // 拡張 = ABYSS、コスト 10 なし（setupNewGame が abyss・統計を準備する。I-46b）
        $options = [100 => 1, 101 => 1, 102 => 1, 103 => 2, 104 => 1];
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(7);
        Environment::reset($this->db, $options, $this->humans);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $this->humans;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $game->frameworkSetup([self::A => ['player_name' => 'A'], self::B => ['player_name' => 'B']], $options);
        $this->db->execute('DELETE FROM `card`');
        $game->globalValues->setRoundNo(2);
        $this->adopt($game);
        $this->exploreTurn(self::A);
    }

    private function adopt(Game $game): void
    {
        $this->game = $game;
        $this->cards = $game->cards;
        $this->globals = $game->globalValues;
        // 列が尽きて 44 が次の段へ進むところ（48・探査の選択 43・準備の次の段 20）に入る直前で止める
        $game->gamestate->beforeEnter = static function ($state): void {
            if (in_array($state->frameworkId(), [StateId::EXPLORE_TURN_END, StateId::EXPLORE_CHOOSE, StateId::DRAW_RESOLVE, StateId::PREP_STEP_START], true)) {
                throw new QueueEnded();
            }
        };
    }

    /**
     * 探査フェイズの $playerId の手番（探査済み）にする。
     */
    private function exploreTurn(int $playerId, int $explored = 1): void
    {
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->globals->setExploreOrder([self::A, self::B]);
        $this->globals->setExploreIndex(0);
        $this->globals->setExploreState([
            'player_id' => $playerId,
            'sum_cost' => 0,
            'explored' => $explored,
            'used_on_explore' => [],
            'additional_done' => false,
            'cost_mod' => 0,
        ]);
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * 山札を作る（先頭が一番上）。
     *
     * @param list<CardKey> $keys
     * @return list<Card>
     */
    private function deck(int $playerId, array $keys): array
    {
        $cards = [];
        $n = count($keys);
        foreach ($keys as $i => $key) {
            $cards[] = $this->mk($key, Zone::Deck, $playerId, $n - $i);
        }
        return $cards;
    }

    private function docked(CardKey $key, int $playerId, int $order, bool $sideways = false): Card
    {
        $card = $this->mk($key, Zone::Dock, $playerId, $order);
        $this->cards->setSideways($card, $sideways);
        return $this->cards->get($card->id);
    }

    /**
     * 獲得の出来事（と反応する効果の続き）を列に積んで、状態 44 から始める。
     */
    private function gain(Card $card, int $playerId, ?int $cost = null): void
    {
        $this->game->explorePhase->acquirePhase()->enqueue($card->id, $playerId, false, $cost);
        $this->begin();
    }

    private function begin(int $stateId = StateId::ACQUIRE_DISPATCH): void
    {
        try {
            $this->game->gamestate->start($stateId);
        } catch (QueueEnded) {
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    private function act(int $playerId, string $method, array $args = []): void
    {
        try {
            $this->game->gamestate->act($playerId, $method, $args);
        } catch (QueueEnded) {
        }
    }

    private function zombie(int $playerId): void
    {
        try {
            $this->game->gamestate->zombie($playerId);
        } catch (QueueEnded) {
        }
    }

    private function stateName(): string
    {
        return (new \ReflectionClass($this->game->gamestate->current()))->getShortName();
    }

    /**
     * @return array<string, mixed>
     */
    private function request(int $playerId): array
    {
        return $this->game->gamestate->args()['_private'][$playerId];
    }

    private function waiting(int $playerId): bool
    {
        return $this->stateName() === 'EffectChoice' && isset($this->game->gamestate->args()['_private'][$playerId]);
    }

    private function runner(): EffectRunner
    {
        return $this->game->explorePhase->acquirePhase()->effectRunner();
    }

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
    }

    /**
     * @param list<array<string, mixed>> $views
     * @return list<int>
     */
    private static function idsOf(array $views): array
    {
        return array_map(static fn(array $v): int => (int) $v['id'], $views);
    }

    /**
     * @return list<string>
     */
    private function notificationNames(int $from = 0): array
    {
        return array_column(array_slice($this->game->bga->notify->log, $from), 'name');
    }

    private function logCount(): int
    {
        return count($this->game->bga->notify->log);
    }

    private function pick(int $playerId, Card ...$cards): void
    {
        $this->act($playerId, 'actEffectPick', ['cardIds' => array_map(static fn(Card $c): int => $c->id, $cards)]);
    }

    /**
     * assign の回答（カード ID → 行き先の名前）。
     *
     * @param array<int, string> $dests
     */
    private function assign(int $playerId, array $dests): void
    {
        $request = $this->request($playerId);
        $this->act($playerId, 'actEffectAssign', [
            'cardIds' => array_keys($dests),
            'destIndexes' => array_map(static fn(string $d): int => (int) array_search($d, $request['dests'], true), array_values($dests)),
        ]);
    }

    private function expectUserFailure(\Closure $call): void
    {
        try {
            $call();
        } catch (UserException) {
            return;
        }
        self::fail('the action should have been rejected with a user error');
    }

    // ================= A133 ブラックホール抽出器 =================

    public function testA133BanishesUpToFiveFromTheDeckIncludingTheDockThenDocksTheSameNumberFromTheVoidIncludingTheJustBanishedQ384Q364(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        [$top] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $prep = $this->mk(CardKey::Crew, Zone::Prep, self::A);
        $dockCard = $this->docked(CardKey::LocalMap, self::A, 1);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Void, self::A, 1); // 除外場にある 6 コストの獲得時を持つカード
        $foreign = $this->mk(CardKey::StarterShip, Zone::Void, self::B, 2); // 他の人の初期カード（Q364）

        $this->gain($a133, self::A, 8);

        self::assertSame('EffectChoice', $this->stateName());
        $first = $this->request(self::A);
        self::assertSame('pick', $first['type']);
        self::assertSame(0, $first['min']);
        self::assertSame(5, $first['max'], '5 枚まで');
        $ids = self::idsOf($first['candidates']);
        self::assertEqualsCanonicalizing(
            [...array_map(static fn(Card $c): int => $c->id, $this->cards->list(Zone::Deck, self::A)), $prep->id, $a133->id, $dockCard->id],
            $ids,
            'デッキ = 山札・準備場・獲得したカード・整備場',
        );
        self::assertNotContains($beacon->id, $ids, '除外場は候補にならない');
        $this->pick(self::A, $dockCard, $top);

        self::assertSame(Zone::Void, $this->zoneOf($dockCard), '整備場のカードも除外できる');
        self::assertSame(Zone::Void, $this->zoneOf($top));
        $second = $this->request(self::A);
        self::assertSame('pick', $second['type']);
        self::assertSame(2, $second['min']);
        self::assertSame(2, $second['max'], '除外した数と同じ枚数');
        self::assertEqualsCanonicalizing([$beacon->id, $foreign->id, $dockCard->id, $top->id], self::idsOf($second['candidates']), 'いま除外したカードも選べる（Q384）');
        $this->pick(self::A, $dockCard, $beacon);

        self::assertSame(Zone::Dock, $this->zoneOf($dockCard), '除外場から整備し直せる（Q384）');
        self::assertSame(Zone::Dock, $this->zoneOf($beacon));
        self::assertSame(self::A, $this->cards->get($beacon->id)->locationArg);
        self::assertSame([], $this->globals->topAfterShuffle(), '整備は獲得ではない。獲得時は出ない（Q364）');
        self::assertSame(Zone::Void, $this->zoneOf($top));
        self::assertSame([], $this->globals->effectQueue());
        self::assertContains('cardLeftVoid', $this->notificationNames());
        self::assertSame(self::B, $this->cards->get($foreign->id)->locationArg, '選ばなかった除外場のカードは動かない');
        self::assertSame(2, $this->cards->count(Zone::Deck, self::A), '選ばなかった山札のカードは山札のまま（本人のクライアントが覚えている ID は付け替わる）');
    }

    public function testA133CanDockAnotherPlayersStarterCardFromTheVoidQ364(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        [$top] = $this->deck(self::A, [CardKey::Flag]);
        $foreign = $this->mk(CardKey::StarterShip, Zone::Void, self::B, 1);

        $this->gain($a133, self::A, 8);
        $this->pick(self::A, $top);
        $this->pick(self::A, $foreign);

        self::assertSame(Zone::Dock, $this->zoneOf($foreign));
        self::assertSame(self::A, $this->cards->get($foreign->id)->locationArg, '除外場のカードは誰のものでもない。整備で自分のカードになる');
        self::assertSame(Zone::Void, $this->zoneOf($top));
    }

    public function testA133BanishingNothingEndsThereWithoutAVoidStep(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->mk(CardKey::Flag, Zone::Void, self::B, 1);

        $this->gain($a133, self::A, 8);
        $from = $this->logCount();
        $this->pick(self::A);

        self::assertSame(1, $this->game->gamestate->entryCounts['EffectChoice'], '0 枚なら続きの要求は出ない');
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame([], array_values(array_intersect(['cardsRemoved', 'cardDocked'], $this->notificationNames($from))));
        self::assertSame(2, $this->cards->count(Zone::Deck, self::A));
    }

    public function testA133HasNothingToAskWhenTheDeckIsEmptyExceptItself(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);

        $this->gain($a133, self::A, 8);

        self::assertSame('EffectChoice', $this->stateName(), '獲得したカード自身もデッキ。除外できる');
        self::assertSame([$a133->id], self::idsOf($this->request(self::A)['candidates']));
        $this->pick(self::A, $a133);
        self::assertSame(Zone::Void, $this->zoneOf($a133));
        $second = $this->request(self::A);
        self::assertSame([$a133->id], self::idsOf($second['candidates']));
        $this->pick(self::A, $a133);
        self::assertSame(Zone::Dock, $this->zoneOf($a133));
    }

    public function testA133ResolvesTheBanishedSparrowBoxOnBanishBeforeTheVoidStepAndTheNestedGainResolvesE4(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        [$a109] = $this->deck(self::A, [CardKey::SparrowBox, CardKey::Flag]);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Row, 6, 0); // 獲得時（帰還のシャッフル後に山札の上）を持つコスト 6

        $this->gain($a133, self::A, 8);
        $this->pick(self::A, $a109);

        // 除外時（A109。コスト 6 以下を獲得して山札の上）が先（E-4）
        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A, $beacon);
        self::assertSame($beacon->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertCount(1, $this->globals->topAfterShuffle(), '獲得した 1 枚の獲得時がすぐ解決された（A133 → A109 → 獲得時）');
        // そのあとに A133 の整備（いま除外した A109 も選べる）
        self::assertSame($a133->cardNo, $this->request(self::A)['source']['cardNo']);
        self::assertContains($a109->id, self::idsOf($this->request(self::A)['candidates']));
        $this->pick(self::A, $a109);

        self::assertSame(Zone::Dock, $this->zoneOf($a109));
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testA133DocksOnlyAsManyAsTheVoidHoldsWhenTheVoidIsShort(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        $only = $this->mk(CardKey::Flag, Zone::Void, self::B, 1);
        // 除外した 3 枚の続き（除外場に 1 枚しかない）
        $this->runner()->enqueueEffect(self::A, $a133, Trigger::Gain, 0, false, ['stage' => 'fromVoid', 'count' => 3]);

        $this->begin();

        $request = $this->request(self::A);
        self::assertSame(1, $request['min']);
        self::assertSame(1, $request['max']);
        self::assertSame([$only->id], self::idsOf($request['candidates']));
        $this->pick(self::A, $only);
        self::assertSame(Zone::Dock, $this->zoneOf($only));

        // 除外場が空なら何もしない
        $this->runner()->enqueueEffect(self::A, $a133, Trigger::Gain, 0, false, ['stage' => 'fromVoid', 'count' => 2]);
        $before = $this->game->gamestate->entryCounts['EffectChoice'];
        $this->begin();
        self::assertSame($before, $this->game->gamestate->entryCounts['EffectChoice']);
    }

    public function testA133RejectsAnswersOutsideTheCandidatesAndMoreThanFive(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        $this->deck(self::A, [CardKey::Flag, CardKey::Flag, CardKey::Flag, CardKey::Flag, CardKey::Flag, CardKey::Flag]);
        $other = $this->mk(CardKey::Crew, Zone::Deck, self::B, 1);
        $this->gain($a133, self::A, 8);

        $this->expectUserFailure(fn() => $this->pick(self::A, $other));
        $six = $this->cards->list(Zone::Deck, self::A);
        $this->expectUserFailure(fn() => $this->pick(self::A, ...array_slice($six, 0, 6)));
        $this->pick(self::A, ...array_slice($six, 0, 5));
        self::assertSame(5, $this->cards->count(Zone::Void));
    }

    // ================= A142 ホワイトホール発生機 =================

    public function testA142BanishesAnyNumberIncludingTheDockAndItselfAndZeroIsAllowedQ435Q463(): void
    {
        $this->newGame();
        $a142 = $this->mk(CardKey::WhiteHoleGenerator, Zone::Acquired, self::A);
        $deck = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::Flag]);
        $dockCard = $this->docked(CardKey::LocalMap, self::A, 1, true);

        $this->gain($a142, self::A, 10);

        $request = $this->request(self::A);
        self::assertSame(0, $request['min']);
        self::assertSame(9, $request['max'], '好きな枚数（デッキと整備場の全部）');
        self::assertContains($dockCard->id, self::idsOf($request['candidates']));
        self::assertContains($a142->id, self::idsOf($request['candidates']));
        $banished = [$deck[0], $deck[1], $deck[2], $deck[3], $deck[4], $deck[5], $dockCard];
        $this->pick(self::A, ...$banished);

        foreach ($banished as $card) {
            self::assertSame(Zone::Void, $this->zoneOf($card));
        }
        self::assertSame(1, $this->cards->count(Zone::Deck, self::A));
        self::assertSame(7, $this->cards->count(Zone::Void), '7 枚除外した（5 枚を超えても選べる）');
        self::assertSame([], $this->globals->effectQueue());

        // 0 枚も選べる
        $this->newGame();
        $a142 = $this->mk(CardKey::WhiteHoleGenerator, Zone::Acquired, self::A);
        $this->deck(self::A, [CardKey::Flag]);
        $this->gain($a142, self::A, 10);
        $this->pick(self::A);
        self::assertSame(0, $this->cards->count(Zone::Void));
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testA142ResolvesTheBanishedCardsBanishEffectsAfterTheBanish(): void
    {
        $this->newGame();
        $a142 = $this->mk(CardKey::WhiteHoleGenerator, Zone::Acquired, self::A);
        [$a109] = $this->deck(self::A, [CardKey::SparrowBox]);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->gain($a142, self::A, 10);
        $this->pick(self::A, $a109);

        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A, $cost2);
        self::assertSame($cost2->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
    }

    // ================= A149 運命の墓標（獲得時） =================

    public function testA149DocksUpToFiveFromTheDeckAndNeverOffersTheDockQ521Q435(): void
    {
        $this->newGame();
        $a149 = $this->mk(CardKey::TombstoneOfFate, Zone::Acquired, self::A);
        $deck = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap, CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $dockCard = $this->docked(CardKey::LocalMap, self::A, 1);

        $this->gain($a149, self::A, 10);

        $request = $this->request(self::A);
        self::assertSame(0, $request['min']);
        self::assertSame(5, $request['max']);
        self::assertNotContains($dockCard->id, self::idsOf($request['candidates']), '整備場のカードは整備の候補にならない（Q521）');
        self::assertContains($a149->id, self::idsOf($request['candidates']), '獲得した自分自身は候補');
        $this->expectUserFailure(fn() => $this->pick(self::A, $dockCard));
        $this->pick(self::A, $deck[0], $a149, $deck[2]);

        foreach ([$deck[0], $a149, $deck[2]] as $card) {
            $now = $this->cards->get($card->id);
            self::assertSame(Zone::Dock, $now->zone);
            self::assertTrue($now->sideways, '整備は横向きで置く');
        }
        self::assertSame(4, $this->cards->count(Zone::Deck, self::A), '選ばなかった山札のカードは山札のまま');
        self::assertSame(1, $this->cards->get($dockCard->id)->order, '整備場の順は変わらない');
    }

    public function testA149DockedCardsOnDockEffectsResolveAfterTheDockingInOrderQ435(): void
    {
        $this->newGame();
        $a149 = $this->mk(CardKey::TombstoneOfFate, Zone::Acquired, self::A);
        [$a114] = $this->deck(self::A, [CardKey::WeaversTear, CardKey::Flag]);
        $cost4 = $this->mk(CardKey::DustVacuum, Zone::Row, 4, 0);
        $this->mk(CardKey::FluffyBed, Zone::Row, 6, 0);

        $this->gain($a149, self::A, 10);
        $this->pick(self::A, $a114);

        self::assertSame($a114->cardNo, $this->request(self::A)['source']['cardNo'], '整備時（A114。コスト 4 以下を獲得して山札の上）');
        self::assertSame([$cost4->id], array_values(array_filter(self::idsOf($this->request(self::A)['candidates']), static fn(int $id): bool => $id > 0)));
        $this->pick(self::A, $cost4);
        self::assertSame($cost4->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
    }

    // ================= A156 招福のお守り（獲得時） =================

    public function testA156PicksUpToTwoThenAssignsEachToTheDockOrTheVoidQ432Q463Q467(): void
    {
        $this->newGame();
        $charm = $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        [$top, $second] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $dockCard = $this->docked(CardKey::LocalMap, self::A, 1);

        $this->gain($charm, self::A);

        $first = $this->request(self::A);
        self::assertSame('pick', $first['type']);
        self::assertSame(2, $first['max'], '2 枚まで');
        self::assertContains($dockCard->id, self::idsOf($first['candidates']), '除外なら整備場のカードも選べる');
        $this->expectUserFailure(fn() => $this->pick(self::A, $top, $second, $dockCard));
        $this->pick(self::A, $top, $dockCard);

        $assign = $this->request(self::A);
        self::assertSame('assign', $assign['type'], '1 枚ずつ整備か除外を選ぶ');
        self::assertSame(['dock', 'banish'], $assign['dests']);
        self::assertEqualsCanonicalizing([$top->id, $dockCard->id], self::idsOf($assign['candidates']));
        $this->expectUserFailure(fn() => $this->assign(self::A, [$top->id => 'dock', $dockCard->id => 'dock'])); // 整備場のカードは整備できない（Q521）
        $this->assign(self::A, [$top->id => 'dock', $dockCard->id => 'banish']);

        self::assertSame(Zone::Dock, $this->zoneOf($top));
        self::assertSame(Zone::Void, $this->zoneOf($dockCard));
        self::assertSame(2, $this->cards->count(Zone::Deck, self::A));
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testA156ChoosingNoCardsDoesNothingAndBanishedSparrowBoxResolves(): void
    {
        $this->newGame();
        $charm = $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        $this->deck(self::A, [CardKey::Flag]);
        $this->gain($charm, self::A);
        $this->pick(self::A);
        self::assertSame(0, $this->cards->count(Zone::Void));
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A));

        $this->newGame();
        $charm = $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        [$a109] = $this->deck(self::A, [CardKey::SparrowBox]);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->gain($charm, self::A);
        $this->pick(self::A, $a109);
        $this->assign(self::A, [$a109->id => 'banish']);
        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A, $cost2);
        self::assertSame(Zone::Void, $this->zoneOf($a109));
    }

    public function testACharmGainNeitherTriggersA145NorA107Q354(): void
    {
        $this->newGame();
        $charm = $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->gain($charm, self::A);

        // A156 自身の獲得時の要求だけ。A107・A145 の反応（獲得したカードの整備・もう 1 枚の獲得）は出ない
        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame($charm->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A);
        self::assertSame(1, $this->game->gamestate->entryCounts['EffectChoice'], 'お守りにコストはなく、整備もできない（Q354）');
        self::assertSame([], $this->globals->gainOnceUsed());
        self::assertSame([], $this->globals->effectRequests());
    }

    // ================= AI・ゾンビ・再読み込み =================

    public function testAnAiTakesZeroCardsForEveryDeckChoosingGainEffectAndNeverEntersStateTwentySeven(): void
    {
        foreach ([[CardKey::BlackHoleExtractor, Zone::Acquired], [CardKey::WhiteHoleGenerator, Zone::Acquired], [CardKey::TombstoneOfFate, Zone::Acquired], [CardKey::FortuneCharm, Zone::Amulet]] as [$key, $zone]) {
            $this->newGame();
            $mine = $this->mk($key, $zone, AiSeat::ID);
            $this->deck(AiSeat::ID, [CardKey::Flag, CardKey::Crew]);
            $this->docked(CardKey::LocalMap, AiSeat::ID, 1);
            $before = [$this->cards->count(Zone::Deck, AiSeat::ID), $this->cards->count(Zone::Dock, AiSeat::ID), $this->cards->count(Zone::Void)];
            $this->exploreTurn(AiSeat::ID);

            $this->gain($mine, AiSeat::ID, 8);

            self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, $key->name);
            self::assertSame($before, [$this->cards->count(Zone::Deck, AiSeat::ID), $this->cards->count(Zone::Dock, AiSeat::ID), $this->cards->count(Zone::Void)], $key->name . '（0 枚）');
            self::assertSame([], $this->globals->effectQueue());
        }
    }

    public function testAZombieChoosesNothingForTheGainEffects(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->gain($a133, self::A, 8);
        self::assertSame('EffectChoice', $this->stateName());

        $this->zombie(self::A);

        self::assertSame(0, $this->cards->count(Zone::Void));
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testReloadingInTheMiddleOfA133KeepsTheRequestAndTheQueueAndTheChoicesCanBeFinished(): void
    {
        $this->newGame();
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        [$top] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->gain($a133, self::A, 8);
        $before = $this->game->gamestate->args();

        $this->reload($this->game->gamestate->activePlayers);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame($before, $this->game->gamestate->args());
        $this->pick(self::A, $top);
        // 後半（除外場から整備）の要求が、列から復元できる
        self::assertSame(StateId::ACQUIRE_DISPATCH, $this->runner()->resumeState());
        self::assertSame([$top->id], self::idsOf($this->request(self::A)['candidates']));
        $this->reload($this->game->gamestate->activePlayers);
        $this->pick(self::A, $top);
        self::assertSame(Zone::Dock, $this->zoneOf($top));
        self::assertSame([], $this->globals->effectRequests());
    }

    /**
     * DB とグローバル値だけを残して、Game と状態機械を作り直す（再読み込み）。作り直した状態機械は、状態 27 から始め、アクティブな人を戻す。
     *
     * @param list<int> $active
     */
    private function reload(array $active): void
    {
        $store = new \ReflectionProperty($this->game->bga->globals, 'store');
        $values = $store->getValue($this->game->bga->globals);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $this->humans;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $store->setValue($game->bga->globals, $values);
        foreach ([[$this->game->bga->playerStats, $game->bga->playerStats], [$this->game->bga->tableStats, $game->bga->tableStats]] as [$old, $new]) {
            foreach ((new \ReflectionObject($old))->getProperties() as $property) {
                $property->setValue($new, $property->getValue($old));
            }
        }
        $this->adopt($game);
        $game->gamestate->start(StateId::EFFECT_CHOICE);
        $game->gamestate->activePlayers = $active;
    }

    // ================= A107 短気なスパナ（探査中の反応） =================

    public function testA107OffersToDockTheGainedCardOnlyAfterItsOwnGainEffectsHaveResolvedQ472Q450(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Acquired, self::A); // 獲得時: 帰還のシャッフル後に山札の上に置く記録

        $this->gain($beacon, self::A, 6);

        self::assertSame('EffectChoice', $this->stateName());
        self::assertCount(1, $this->globals->topAfterShuffle(), '獲得時の効果が先に解決されている（Q472）');
        $request = $this->request(self::A);
        self::assertSame('confirm', $request['type']);
        self::assertTrue($request['optional']);
        self::assertSame($a107->cardNo, $request['source']['cardNo']);
        self::assertSame([$beacon->id], self::idsOf($request['candidates']));
        $from = $this->logCount();
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        $now = $this->cards->get($beacon->id);
        self::assertSame(Zone::Dock, $now->zone);
        self::assertTrue($now->sideways);
        self::assertCount(1, $this->globals->topAfterShuffle(), '整備しても記録は残る。帰還のシャッフルの後に、整備場から山札の上に置く（Q450）');
        $docked = array_values(array_filter(array_slice($this->game->bga->notify->log, $from), static fn(array $n): bool => $n['name'] === 'cardDocked'));
        self::assertCount(1, $docked);
        self::assertSame('gained', $docked[0]['args']['from']);
        self::assertSame($a107->id, $docked[0]['args']['source_card_id']);
    }

    public function testA107CanBeDeclinedAndTheGainedCardStaysWithTheGainedCards(): void
    {
        $this->newGame();
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $card = $this->mk(CardKey::TornMap, Zone::Acquired, self::A);

        $this->gain($card, self::A, 2);
        $this->act(self::A, 'actEffectConfirm', ['yes' => false]);

        self::assertSame(Zone::Acquired, $this->zoneOf($card));
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testA107DoesNotReactOutsideTheHoldersOwnExploreTurnOrWhenSuppressedOrSidewaysOrDockedOrHeldByAnAi(): void
    {
        // 他の人の探査手番
        $this->newGame();
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $card = $this->mk(CardKey::TornMap, Zone::Acquired, self::A);
        $this->exploreTurn(self::B);
        $this->gain($card, self::A, 2);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, '自分の探査手番ではない');

        // 探査中を止められた（A135・A152。Q074）
        $this->newGame();
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $card = $this->mk(CardKey::TornMap, Zone::Acquired, self::A);
        $this->globals->setExploreSuppressed([self::A => self::B]);
        $this->gain($card, self::A, 2);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, '止められた人の探査中の効果は働かない');

        // 準備失敗の横向き（Q081）
        $this->newGame();
        $wrench = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $this->cards->setSideways($wrench, true);
        $card = $this->mk(CardKey::TornMap, Zone::Acquired, self::A);
        $this->gain($card, self::A, 2);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);

        // 整備場にある（探査中の効果は準備場のカードのもの）
        $this->newGame();
        $this->docked(CardKey::ShortFuseWrench, self::A, 1);
        $card = $this->mk(CardKey::TornMap, Zone::Acquired, self::A);
        $this->gain($card, self::A, 2);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);

        // 探査フェイズでない
        $this->newGame();
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $card = $this->mk(CardKey::TornMap, Zone::Acquired, self::A);
        $this->globals->setPhase(GlobalValues::PHASE_PREP);
        $this->gain($card, self::A, 2);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);

        // AI は任意の効果を使わない
        $this->newGame();
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, AiSeat::ID, 0);
        $card = $this->mk(CardKey::TornMap, Zone::Acquired, AiSeat::ID);
        $this->exploreTurn(AiSeat::ID);
        $this->gain($card, AiSeat::ID, 2);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
        self::assertSame(Zone::Acquired, $this->zoneOf($card));
    }

    public function testA107StillReactsToTheGainsAfterTheHoldersGainTimeEffectsEvenIfNotSuppressedElsewhereAndGainTimeIsNotStoppedBySuppression(): void
    {
        // 獲得時の効果は探査中ではないので、止められた人でも働く
        $this->newGame();
        $a142 = $this->mk(CardKey::WhiteHoleGenerator, Zone::Acquired, self::A);
        $this->deck(self::A, [CardKey::Flag]);
        $this->globals->setExploreSuppressed([self::A => self::B]);

        $this->gain($a142, self::A, 10);

        self::assertSame('EffectChoice', $this->stateName(), '獲得時は止まらない');
        self::assertSame($a142->cardNo, $this->request(self::A)['source']['cardNo']);
    }

    public function testA107DoesNothingWhenTheGainTimeEffectBanishedA107ItselfR9(): void
    {
        $this->newGame();
        $wrench = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $a133 = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);

        $this->gain($a133, self::A, 8);
        $this->act(self::A, 'actEffectOrder', ['order' => [$a133->id, $wrench->id]]); // 獲得時を先に解決する（順は本人が選ぶ。I-51）
        $this->pick(self::A, $wrench);
        $this->pick(self::A, $wrench); // 除外したカードも整備できる（Q384）。整備場の A107 は探査中の反応を持たない

        self::assertSame(Zone::Dock, $this->zoneOf($wrench));
        self::assertSame(Zone::Acquired, $this->zoneOf($a133));
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame([], $this->globals->effectQueue(), '解決前に準備場を離れた A107 は働かない');
    }

    public function testA107AlsoReactsToACardGainedByAnEffectAndPutOnTopOfTheDeckQ472(): void
    {
        $this->newGame();
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Void, self::A, 1);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->globals->setEffectQueue([EffectQueue::event(EffectQueue::BANISH, self::A, $a109, 'deck')]);

        $this->begin();
        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A, $cost2);

        // 山札の上に置かれた獲得したカードを、整備してよい
        $request = $this->request(self::A);
        self::assertSame('confirm', $request['type']);
        self::assertSame([$cost2->id], self::idsOf($request['candidates']));
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);
        self::assertSame(Zone::Dock, $this->zoneOf($cost2));
        self::assertSame(0, $this->cards->count(Zone::Deck, self::A));
    }

    // ================= 効果による獲得の候補に Unknown（Q559。I-52） =================

    /**
     * 探査の手番だけの補正（013）を直接入れる（Unknown の実効コストを条件に届かせる）。
     */
    private function turnCostMod(int $amount): void
    {
        $state = $this->globals->exploreState();
        $state['cost_mod'] = $amount;
        $this->globals->setExploreState($state);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function notificationsNamed(string $name, int $from = 0): array
    {
        return array_values(array_filter(array_slice($this->game->bga->notify->log, $from), static fn(array $n): bool => $n['name'] === $name));
    }

    public function testQ559A109CanGainUnknownWhenItsCostAfterTheModifiersIsSixAndItEndsTheGameThisRound(): void
    {
        $this->newGame();
        // 156: 10 - 2（148 準備場）- 1（A126 整備場）- 1（A116 準備場。整備場のカードが最も多いとき）= 6
        $this->mk(CardKey::MapToGlory, Zone::Prep, self::A, 0);
        $this->mk(CardKey::VeteransToolkit, Zone::Prep, self::A, 1);
        $this->docked(CardKey::RemoteScope, self::A, 1);
        $unknown = $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Void, self::A, 1);
        $this->deck(self::A, [CardKey::TornMap]);
        $this->globals->setEffectQueue([EffectQueue::event(EffectQueue::BANISH, self::A, $a109, 'deck')]);

        $this->begin();

        $request = $this->request(self::A);
        $candidate = array_values(array_filter($request['candidates'], static fn(array $c): bool => $c['zone'] === 'unknown'));
        self::assertCount(1, $candidate, 'コスト 6 以下を満たす Unknown が候補に入る');
        self::assertSame($unknown->id, (int) $candidate[0]['id']);
        $from = $this->logCount();
        $this->pick(self::A, $unknown);

        $top = $this->cards->peekTop(Zone::Deck, self::A, 1)[0];
        self::assertSame($unknown->id, $top->id, 'A109 は獲得して山札の上に置く');
        $acquired = $this->notificationsNamed('cardAcquired', $from);
        self::assertCount(1, $acquired);
        self::assertSame('unknown', $acquired[0]['args']['from']);
        self::assertSame('deckTop', $acquired[0]['args']['to']);
        self::assertSame(6, $acquired[0]['args']['cost'], '増減を反映した後のコスト');
        self::assertTrue($this->globals->gameEndTriggered(), 'そのラウンドでゲームが終わる');
        self::assertSame(GlobalValues::END_UNKNOWN, $this->globals->endReason());
        self::assertSame(self::A, $this->globals->unknownAcquirer());
        self::assertContains('gameEndTriggered', $this->notificationNames($from));
    }

    public function testQ559A109DoesNotOfferUnknownWhenItsCostIsStillTooHighOrItWasAlreadyGained(): void
    {
        $this->newGame();
        $unknown = $this->mk(CardKey::Unknown, Zone::Unknown, 0); // 10 のまま
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Void, self::A, 1);
        $this->globals->setEffectQueue([EffectQueue::event(EffectQueue::BANISH, self::A, $a109, 'deck')]);

        $this->begin();

        self::assertSame([$cost2->id], self::idsOf($this->request(self::A)['candidates']), 'コスト 10 は 6 以下ではない');
        $this->pick(self::A, $cost2);
        self::assertFalse($this->globals->gameEndTriggered());
        self::assertSame(Zone::Unknown, $this->zoneOf($unknown));

        // すでに誰かが獲得していれば、実効コストが届いても候補にない
        $this->newGame();
        $unknown = $this->mk(CardKey::Unknown, Zone::Acquired, self::B);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Void, self::A, 1);
        $this->turnCostMod(-6);
        $this->globals->setEffectQueue([EffectQueue::event(EffectQueue::BANISH, self::A, $a109, 'deck')]);
        $this->begin();
        self::assertSame([$cost2->id], self::idsOf($this->request(self::A)['candidates']));
    }

    public function testQ559A145OffersUnknownWhenItIsAtLeastTwoCheaperThanTheGainedCardAndGainingItEndsTheGame(): void
    {
        $this->newGame();
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $gained = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $unknown = $this->mk(CardKey::Unknown, Zone::Unknown, 0);

        // いまのカードの組では届かない条件を、払ったコスト 12（Unknown 10 が 2 低い）で作る
        $this->gain($gained, self::A, 12);

        $request = $this->request(self::A);
        self::assertSame([$unknown->id], self::idsOf($request['candidates']));
        self::assertSame('unknown', $request['candidates'][0]['zone']);
        $this->pick(self::A, $unknown);

        self::assertSame(Zone::Acquired, $this->zoneOf($unknown));
        self::assertSame([$a145->id], $this->globals->gainOnceUsed());
        self::assertTrue($this->globals->gameEndTriggered());
        self::assertSame(self::A, $this->globals->unknownAcquirer());
        $acquired = $this->notificationsNamed('cardAcquired');
        self::assertSame('unknown', end($acquired)['args']['from']);
    }

    public function testQ559A145DoesNotOfferUnknownWhenItIsOnlyOneCheaperThanTheGainedCard(): void
    {
        $this->newGame();
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $gained = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $this->mk(CardKey::Unknown, Zone::Unknown, 0);

        $this->gain($gained, self::A, 11);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, '10 > 11 - 2');
        self::assertSame([], $this->globals->gainOnceUsed());
    }

    public function testQ559DustVacuumStateAcceptsUnknownOnlyWhileItsCostIsWithinFour(): void
    {
        $this->newGame();
        $dust = $this->mk(CardKey::DustVacuum, Zone::Acquired, self::A);
        $unknown = $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->turnCostMod(-6); // 156 は 4、コスト 2 のカードは 0

        $this->gain($dust, self::A);

        self::assertSame('FreeAcquireChoice', $this->stateName());
        $args = $this->game->gamestate->args();
        self::assertSame($unknown->id, (int) ($args['unknownCandidate']['id'] ?? 0));
        self::assertSame([$cost2->id], self::idsOf($args['rowCandidates']));
        $from = $this->logCount();
        $this->act(self::A, 'actFreeAcquire', ['type' => 'unknown', 'ref' => $unknown->id]);

        self::assertSame(Zone::Acquired, $this->zoneOf($unknown));
        $acquired = $this->notificationsNamed('cardAcquired', $from);
        self::assertSame('unknown', $acquired[0]['args']['from']);
        self::assertTrue($acquired[0]['args']['free']);
        self::assertSame(4, $acquired[0]['args']['cost']);
        self::assertTrue($this->globals->gameEndTriggered());
        self::assertSame(self::A, $this->globals->unknownAcquirer());
        self::assertContains('gameEndTriggered', $this->notificationNames($from));
    }

    public function testQ559DustVacuumStateRejectsUnknownWhoseCostIsTooHigh(): void
    {
        $this->newGame();
        $dust = $this->mk(CardKey::DustVacuum, Zone::Acquired, self::A);
        $unknown = $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->gain($dust, self::A);

        self::assertSame('FreeAcquireChoice', $this->stateName());
        self::assertNull($this->game->gamestate->args()['unknownCandidate']);
        $this->expectUserFailure(fn() => $this->act(self::A, 'actFreeAcquire', ['type' => 'unknown', 'ref' => $unknown->id]));
        self::assertSame(Zone::Unknown, $this->zoneOf($unknown));
        self::assertFalse($this->globals->gameEndTriggered());
        $this->act(self::A, 'actFreeAcquire', ['type' => 'row', 'ref' => $cost2->id]);
        self::assertSame(Zone::Acquired, $this->zoneOf($cost2));
    }

    public function testQ559AnAiHoldingA145TakesUnknownWhenItIsACandidate(): void
    {
        $this->newGame();
        $a145 = $this->docked(CardKey::CelestialGift, AiSeat::ID, 1);
        $gained = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, AiSeat::ID);
        $unknown = $this->mk(CardKey::Unknown, Zone::Unknown, 0);
        $cost8 = $this->mk(CardKey::MapToGlory, Zone::Row, 8, 0);
        $this->exploreTurn(AiSeat::ID);

        $this->gain($gained, AiSeat::ID, 12);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, 'AI は選択の状態に入らない');
        self::assertSame(Zone::Acquired, $this->zoneOf($unknown), 'AI-FREE: Unknown が候補なら Unknown（AI-EXPLORE の 1 と同じ）');
        self::assertSame(Zone::Row, $this->zoneOf($cost8));
        self::assertSame([$a145->id], $this->globals->gainOnceUsed());
        self::assertTrue($this->globals->gameEndTriggered());
        self::assertSame(AiSeat::ID, $this->globals->unknownAcquirer());
    }

    // ================= A145 サレスチャルギフト =================

    public function testA145GainsAnotherCardAtLeastTwoCheaperThanTheGainedCardsCostAfterTheModifiersOncePerRoundQ353Q481(): void
    {
        $this->newGame();
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1, true); // 横向きでも働く
        $gained = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A); // 印刷のコスト 6。探査では 4 を払った
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $cost4 = $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0);
        $pileTop = $this->mk(CardKey::LocalMap, Zone::ExploreDeck, 2, 1);

        $this->gain($gained, self::A, 4);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame('pick', $request['type']);
        self::assertSame(1, $request['min']);
        self::assertFalse($request['optional']);
        self::assertSame($a145->cardNo, $request['source']['cardNo']);
        $ids = self::idsOf($request['candidates']);
        self::assertEqualsCanonicalizing([$cost2->id, -2], $ids, '払ったコスト 4 より 2 以上低い（Q481）。コスト 4 は候補にならない');
        self::assertNotContains($cost4->id, $ids);
        $from = $this->logCount();
        $this->pick(self::A, $cost2);

        self::assertSame(Zone::Acquired, $this->zoneOf($cost2));
        self::assertSame([$a145->id], $this->globals->gainOnceUsed());
        $acquired = array_values(array_filter(array_slice($this->game->bga->notify->log, $from), static fn(array $n): bool => $n['name'] === 'cardAcquired'));
        self::assertCount(1, $acquired);
        self::assertSame($a145->id, $acquired[0]['args']['source_card_id']);
        self::assertSame(Zone::ExploreDeck, $this->zoneOf($pileTop));

        // 同じラウンドにはもう出ない（Q353）
        $again = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $before = $this->game->gamestate->entryCounts['EffectChoice'];
        $this->gain($again, self::A, 6);
        self::assertSame($before, $this->game->gamestate->entryCounts['EffectChoice']);
    }

    public function testA145IsResetAtTheStartOfTheNextRound(): void
    {
        $this->newGame();
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $this->globals->setGainOnceUsed([$a145->id]);

        $this->begin(StateId::ROUND_START);

        self::assertSame([], $this->globals->gainOnceUsed());
    }

    public function testA145AlsoTriggersOnUnknownQ353AndTheSecondCardCostsAtMostEight(): void
    {
        $this->newGame();
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $unknown = $this->mk(CardKey::Unknown, Zone::Acquired, self::A);
        $cost8 = $this->mk(CardKey::MapToGlory, Zone::Row, 8, 0);
        $cost10 = $this->mk(CardKey::AuroraCurtain, Zone::Row, 10, 0);

        $this->gain($unknown, self::A, 10);

        $ids = self::idsOf($this->request(self::A)['candidates']);
        self::assertSame([$cost8->id], $ids, 'Unknown（コスト 10）より 2 以上低いコスト 8 以下');
        self::assertNotContains($cost10->id, $ids);
    }

    public function testA145WithNoCandidatesDoesNothingAndIsNotUsedUp(): void
    {
        $this->newGame();
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $gained = $this->mk(CardKey::TornMap, Zone::Acquired, self::A);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0); // コスト 2 のカードを獲得しても、コスト 0 以下はない

        $this->gain($gained, self::A, 2);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
        self::assertSame([], $this->globals->gainOnceUsed(), '候補がなければ使い切らない');

        // あとの獲得で候補があれば使える
        $big = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $this->gain($big, self::A, 6);
        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame($a145->cardNo, $this->request(self::A)['source']['cardNo']);
    }

    public function testACardGainedByA145ResolvesItsOwnGainEffectButDoesNotTriggerA145AgainQ353(): void
    {
        $this->newGame();
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $gained = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, self::A);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Row, 6, 0); // 獲得時あり
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0); // 6 - 2 = 4 以下の候補は、1 回しか使えないので出ない

        $this->gain($gained, self::A, 8);
        // 獲得時と A145 の順は本人が選ぶ（I-51）。A133 自身の獲得時が先（0 枚）。続けて A145
        $this->act(self::A, 'actEffectOrder', ['order' => [$gained->id, $a145->id]]);
        $this->pick(self::A);
        $request = $this->request(self::A);
        self::assertSame($a145->cardNo, $request['source']['cardNo']);
        $this->pick(self::A, $beacon);

        self::assertSame(Zone::Acquired, $this->zoneOf($beacon));
        self::assertCount(1, $this->globals->topAfterShuffle(), '獲得したカードの獲得時の効果も解決する');
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame(3, $this->game->gamestate->entryCounts['EffectChoice'], '順の選択・A133 の獲得時・A145 の 3 回。A145 をもう一度は聞かれない');
    }

    public function testA145IsResolvedForACardGainedByAnEffectToo(): void
    {
        $this->newGame();
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Void, self::A, 1);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Row, 6, 0);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->globals->setEffectQueue([EffectQueue::event(EffectQueue::BANISH, self::A, $a109, 'deck')]);

        $this->begin();
        $this->pick(self::A, $beacon); // A109: コスト 6 を獲得して山札の上に置く（Q366: 効果による獲得でも整備中(獲得時)は働く）

        $request = $this->request(self::A);
        self::assertSame($a145->cardNo, $request['source']['cardNo']);
        self::assertSame([$cost2->id], self::idsOf($request['candidates']), 'コスト 6 より 2 以上低い（4 以下）');
        $this->pick(self::A, $cost2);
        self::assertSame(Zone::Acquired, $this->zoneOf($cost2));
    }

    public function testAnAiHoldingA145GainsAnAiFreeCardAndAZombieGainsNothingWithoutUsingItUp(): void
    {
        $this->newGame();
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $a145 = $this->docked(CardKey::CelestialGift, AiSeat::ID, 1);
        $gained = $this->mk(CardKey::BlackHoleExtractor, Zone::Acquired, AiSeat::ID);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $cost6 = $this->mk(CardKey::FluffyBed, Zone::Row, 6, 0);
        $cost4 = $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0);
        $this->exploreTurn(AiSeat::ID);

        $this->gain($gained, AiSeat::ID, 8);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, 'AI は選択の状態に入らない');
        self::assertSame(Zone::Acquired, $this->zoneOf($cost6), 'AI-FREE: 条件に合う最も高いコスト（6 以下）');
        self::assertSame(Zone::Row, $this->zoneOf($cost2));
        self::assertSame(Zone::Row, $this->zoneOf($cost4));
        self::assertSame([$a145->id], $this->globals->gainOnceUsed());

        // ゾンビ
        $this->newGame();
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $gained = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->gain($gained, self::A, 6);
        self::assertSame('EffectChoice', $this->stateName());
        $this->zombie(self::A);
        self::assertSame(Zone::Row, $this->zoneOf($cost2));
        self::assertSame([], $this->globals->gainOnceUsed());
    }

    public function testExploringLeavesTheCostPaidInTheQueueSoA145ComparesTheModifiedCostQ481(): void
    {
        $this->newGame();
        $this->exploreTurn(self::A, 0);
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $this->docked(CardKey::RemoteScope, self::A, 2); // 整備中(探査中) コスト -1
        $this->game->playerValues->setExploreOutput(self::A, 99);
        $target = $this->mk(CardKey::FluffyBed, Zone::Row, 6, 0); // 印刷 6、探査では 5
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0); // 1
        $cost4 = $this->mk(CardKey::WeaversTear, Zone::Row, 4, 0); // 3
        $other6 = $this->mk(CardKey::DustVacuum, Zone::Row, 6, 1); // 5

        $this->game->explorePhase->explore(self::A, 'row', $target->id, 6);
        self::assertSame(5, $this->globals->effectQueue()[0]['ctx']['cost'], '払った（増減を反映した）コスト');
        $this->begin();

        $ids = self::idsOf($this->request(self::A)['candidates']);
        self::assertEqualsCanonicalizing([$cost2->id, $cost4->id], $ids, '5 より 2 以上低い（3 以下）。もう 1 枚の方も増減を反映した後のコストで見る（Q481）');
        self::assertNotContains($other6->id, $ids);
    }

    public function testAnotherPlayersA145DoesNotReact(): void
    {
        $this->newGame();
        $this->docked(CardKey::CelestialGift, self::B, 1);
        $gained = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->gain($gained, self::A, 6);

        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
    }

    // ================= 自分の効果どうしの順（R3） =================

    public function testWhenA107AndA145BothReactTheOwnerChoosesTheOrderR3(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $gained = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $cost2 = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);

        $this->gain($gained, self::A, 6);

        $order = $this->request(self::A);
        self::assertSame('order', $order['type']);
        self::assertSame([$a107->id, $a145->id], $order['items'], '既定の順は A107 → A145（§6-5 の (2)(3)）');
        $this->act(self::A, 'actEffectOrder', ['order' => [$a145->id, $a107->id]]);

        self::assertSame($a145->cardNo, $this->request(self::A)['source']['cardNo'], '選んだ順に解決する');
        $this->pick(self::A, $cost2);
        // A145 で獲得したカードにも A107 が反応する（獲得のたびに）。A145 は使い切ったので順は聞かれない
        $nested = $this->request(self::A);
        self::assertSame('confirm', $nested['type']);
        self::assertSame([$cost2->id], self::idsOf($nested['candidates']));
        $this->act(self::A, 'actEffectConfirm', ['yes' => false]);
        $outer = $this->request(self::A);
        self::assertSame($a107->cardNo, $outer['source']['cardNo']);
        self::assertSame([$gained->id], self::idsOf($outer['candidates']));
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);
        self::assertSame(Zone::Dock, $this->zoneOf($gained));
        self::assertSame(Zone::Acquired, $this->zoneOf($cost2));
    }

    public function testAZombieKeepsTheDefaultOrderOfTheReactions(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $gained = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);
        $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->gain($gained, self::A, 6);

        $sources = [];
        $guard = 0;
        while ($this->waiting(self::A) && ++$guard < 10) {
            $sources[] = [$this->request(self::A)['type'], $this->request(self::A)['source']['cardNo']];
            $this->zombie(self::A);
        }

        // 順は既定のまま（A107 → A145）。ゾンビは「しない」・何も選ばない。ゲームは止まらず進む
        self::assertSame([['order', $a107->cardNo], ['confirm', $a107->cardNo], ['pick', $a145->cardNo]], $sources, '順の要求のあと、A107 が先、次に A145');
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame(Zone::Acquired, $this->zoneOf($gained));
        self::assertSame(Zone::Prep, $this->zoneOf($a107));
    }

    // ================= 獲得したカード自身の獲得時の効果との順（I-51。§6-5d・Q084・Q472） =================

    public function testTheOwnerChoosesBetweenTheGainedCardsOwnGainEffectAndA107AndExcludingA107FirstStopsItReactingQ084Q472(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 1);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A); // 獲得時: 準備場の 1 枚を除外する

        $this->gain($camp, self::A, 2);

        $order = $this->request(self::A);
        self::assertSame('order', $order['type']);
        self::assertSame([$camp->id, $a107->id], $order['items'], '項目は獲得したカード自身と A107。既定の順は 獲得時 → A107');
        self::assertSame([$camp->id, $a107->id], self::idsOf($order['candidates']));
        $this->act(self::A, 'actEffectOrder', ['order' => [$camp->id, $a107->id]]);

        // 獲得時が先: 準備場の A107 を除外すると、A107 は反応しない
        self::assertSame('AcquireExcludeChoice', $this->stateName());
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $a107->id]);
        self::assertSame(Zone::Void, $this->zoneOf($a107));
        self::assertSame(Zone::Acquired, $this->zoneOf($camp), 'A107 は動かない');
        self::assertSame([], $this->globals->effectRequests());
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testChoosingA107FirstDocksTheGainedCardBeforeItsOwnGainEffectIsResolved(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $victim = $this->mk(CardKey::TornMap, Zone::Prep, self::A, 1);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);

        $this->gain($camp, self::A, 2);
        $this->act(self::A, 'actEffectOrder', ['order' => [$a107->id, $camp->id]]);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame('confirm', $request['type']);
        self::assertSame($a107->cardNo, $request['source']['cardNo']);
        self::assertSame([$camp->id], self::idsOf($request['candidates']));
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        self::assertSame(Zone::Dock, $this->zoneOf($camp), '獲得したカードを先に整備する');
        self::assertSame('AcquireExcludeChoice', $this->stateName(), 'そのあとで獲得時の効果を解決する');
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $victim->id]);
        self::assertSame(Zone::Void, $this->zoneOf($victim));
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame([], $this->globals->effectRequests());
    }

    public function testTheGainedCardsGainEffectA107AndA145AreThreeItemsInTheOrderGainA107A145(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 1);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);
        $cost2 = $this->mk(CardKey::WeaversTear, Zone::Row, 2, 0);

        $this->gain($camp, self::A, 6);

        $order = $this->request(self::A);
        self::assertSame('order', $order['type']);
        self::assertSame([$camp->id, $a107->id, $a145->id], $order['items']);
        $this->act(self::A, 'actEffectOrder', ['order' => [$a145->id, $camp->id, $a107->id]]);
        self::assertSame($a145->cardNo, $this->request(self::A)['source']['cardNo'], '選んだ順の先頭（A145）から解決する');
        self::assertSame([$cost2->id], self::idsOf($this->request(self::A)['candidates']));
    }

    public function testTheOrderIsNotAskedWhenTheGainedCardsGainEffectOnlyRecordsQ450(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $a145 = $this->docked(CardKey::CelestialGift, self::A, 1);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Acquired, self::A); // 記録するだけ
        $entries = new GainEvents($this->cards, $this->globals);

        // 143 + A107 + A145: 143 は数えないので、順を聞くのは A107 と A145 の 2 項目だけ（獲得時の出来事は先に積まれる）
        $list = $entries->entries(self::A, $beacon, '', 6);
        self::assertSame([EffectQueue::GAIN, EffectQueue::EFFECT], array_column($list, 'kind'));
        self::assertSame([$a107->id, $a145->id], array_map(static fn(array $f): int => (int) ((array) $f)['card_id'], $list[1]['ctx']['follow']));

        // 143 + A107（A145 は使い切った）: 順は聞かない。獲得時 → A107
        $this->globals->setGainOnceUsed([$a145->id]);
        $list = $entries->entries(self::A, $beacon, '', 6);
        self::assertSame([EffectQueue::GAIN, EffectQueue::EFFECT], array_column($list, 'kind'));
        self::assertArrayNotHasKey('stage', $list[1]['ctx']);

        $this->globals->setGainOnceUsed([]);
        $this->gain($beacon, self::A, 2);
        self::assertSame('order', $this->request(self::A)['type']);
        self::assertSame([$a107->id, $a145->id], $this->request(self::A)['items']);
        self::assertCount(1, $this->globals->topAfterShuffle(), '143 の記録は先に済んでいる');
    }

    public function testNoOrderIsAskedForACardWithoutAGainEffectAndA107Only(): void
    {
        $this->newGame();
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $plain = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);

        $this->gain($plain, self::A, 6);

        self::assertSame('confirm', $this->request(self::A)['type'], '獲得時のないカードと A107 だけなら、順は聞かない');
    }

    public function testANoReactionGameWithAGainEffectCardIsUnchanged(): void
    {
        $this->newGame();
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 0);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);

        $entries = (new GainEvents($this->cards, $this->globals))->entries(self::A, $camp, '', 2);

        self::assertSame([EffectQueue::GAIN], array_column($entries, 'kind'), '反応する効果がなければ、獲得の出来事だけ');
    }

    public function testAnAiAndAZombieKeepTheDefaultOrderGainA107A145(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $victim = $this->mk(CardKey::TornMap, Zone::Prep, self::A, 1);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);

        // AI には順を聞かない（獲得の出来事が先、A107 が後）
        $a107Ai = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, AiSeat::ID, 0);
        $campAi = $this->mk(CardKey::ColonyCamp, Zone::Acquired, AiSeat::ID);
        $this->exploreTurn(AiSeat::ID);
        $aiEntries = (new GainEvents($this->cards, $this->globals))->entries(AiSeat::ID, $campAi, '', 2);
        self::assertSame([EffectQueue::GAIN, EffectQueue::EFFECT], array_column($aiEntries, 'kind'));
        self::assertSame($campAi->id, $aiEntries[0]['card_id']);
        self::assertSame($a107Ai->id, $aiEntries[1]['card_id']);
        $this->exploreTurn(self::A);

        // ゾンビ: 順は既定（獲得時が先）。獲得時のあとに A107 が反応する
        $this->gain($camp, self::A, 2);
        self::assertSame('order', $this->request(self::A)['type']);
        $this->zombie(self::A);
        self::assertSame('AcquireExcludeChoice', $this->stateName(), '獲得時が先');
        $this->zombie(self::A);
        $guard = 0;
        while ($this->waiting(self::A) && ++$guard < 5) {
            self::assertSame($a107->cardNo, $this->request(self::A)['source']['cardNo']);
            $this->zombie(self::A);
        }
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testReloadingWhileTheOrderIsAskedRestoresTheRequestAndTheChosenOrderIsFollowed(): void
    {
        $this->newGame();
        $a107 = $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $this->mk(CardKey::TornMap, Zone::Prep, self::A, 1);
        $camp = $this->mk(CardKey::ColonyCamp, Zone::Acquired, self::A);
        $this->gain($camp, self::A, 2);
        $before = $this->game->gamestate->args();

        $this->reload([self::A]);

        self::assertSame($before, $this->game->gamestate->args());
        $this->act(self::A, 'actEffectOrder', ['order' => [$a107->id, $camp->id]]);
        self::assertSame('confirm', $this->request(self::A)['type']);
        self::assertSame($a107->cardNo, $this->request(self::A)['source']['cardNo']);
    }

    // ================= 状態 44 の外で起きた出来事の解決（115 の除外） =================

    public function testAnEventLeftInTheQueueAfterTheLocalMapRemovalIsResolvedInStateFortyFourAndTheGameReturnsToStateFortyTwo(): void
    {
        $this->newGame();
        $this->exploreTurn(self::A, 0);
        // 115（局所的な地図）の除外が積む出来事は、5C のカードの組ではふつう起きない（除外時を持つカードは付加カードの付け先 046 になれない）。
        // 道だけを確かめるため、除外時を持つ A109 の除外の出来事を、115 を使う前に列へ置いておく
        $map115 = $this->mk(CardKey::LocalMap, Zone::Prep, self::A, 0);
        $a109 = $this->mk(CardKey::SparrowBox, Zone::Void, self::A, 1);
        $cost6 = $this->mk(CardKey::FluffyBed, Zone::Row, 6, 0);
        $this->globals->setEffectQueue([EffectQueue::event(EffectQueue::BANISH, self::A, $a109, 'deck')]);
        $this->game->gamestate->activePlayerId = self::A;

        $this->begin(StateId::EXPLORE_ON_EXPLORE_CHOICE);
        self::assertSame('ExploreOnExploreChoice', $this->stateName());
        $this->act(self::A, 'actUseOnExplore', ['cardId' => $map115->id, 'deckCost' => 0]);

        // 115 の除外のあと、列に残った除外時が、その場で（次の獲得を待たずに）解決される
        self::assertSame(Zone::Void, $this->zoneOf($map115));
        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame(StateId::ACQUIRE_DISPATCH, $this->runner()->resumeState());
        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A, $cost6);

        self::assertSame($cost6->id, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->id);
        self::assertSame(2, $this->game->gamestate->entryCounts['ExploreOnExploreChoice'], '解決し終えたら 42 へ戻る');
        self::assertSame('ExploreChoose', $this->stateName(), '42 に使える行動が残っていないので探査の選択へ進む');
        self::assertNull($this->globals->acquireReturn());
        self::assertSame([], $this->globals->effectQueue());
        self::assertSame(2, $this->game->gamestate->entryCounts['AcquireDispatch'], '42 から 44、27 のあと 44（続きを解決して 42 へ）');
    }

    public function testUsingTheLocalMapWithNothingQueuedDoesNotGoThroughStateFortyFour(): void
    {
        $this->newGame();
        $this->exploreTurn(self::A, 0);
        $map115 = $this->mk(CardKey::LocalMap, Zone::Prep, self::A, 0);
        $this->game->gamestate->activePlayerId = self::A;

        $this->begin(StateId::EXPLORE_ON_EXPLORE_CHOICE);
        $this->act(self::A, 'actUseOnExplore', ['cardId' => $map115->id, 'deckCost' => 0]);

        self::assertArrayNotHasKey('AcquireDispatch', $this->game->gamestate->entryCounts);
        self::assertSame('ExploreChoose', $this->stateName());
        self::assertNull($this->globals->acquireReturn());
    }

    // ================= 列の要素（GainEvents） =================

    public function testWithoutAbyssTheGainEventIsASingleEntryWithoutContext(): void
    {
        $this->newGame();
        $this->globals->setAbyss(false);
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $card = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);

        $entries = (new GainEvents($this->cards, $this->globals))->entries(self::A, $card, '', 6);

        self::assertCount(1, $entries);
        self::assertSame(EffectQueue::GAIN, $entries[0]['kind']);
        self::assertSame([], $entries[0]['ctx'], '5A の列の要素と同じ');
    }

    public function testTheReactionsAreQueuedRightAfterTheGainEventInTheOrderGainA107A145(): void
    {
        $this->newGame();
        $this->docked(CardKey::CelestialGift, self::A, 1);
        $this->mk(CardKey::ShortFuseWrench, Zone::Prep, self::A, 0);
        $card = $this->mk(CardKey::FluffyBed, Zone::Acquired, self::A);

        $ai = (new GainEvents($this->cards, $this->globals))->entries(AiSeat::ID, $card, '', 6);
        self::assertCount(1, $ai, '他の人の持ち物には反応しない');

        $entries = (new GainEvents($this->cards, $this->globals))->entries(self::A, $card, '', 6);
        self::assertSame([EffectQueue::GAIN, EffectQueue::EFFECT], array_column($entries, 'kind'), '2 つあるときは順を選ぶ 1 つの要素');
        self::assertSame(GainEvents::STAGE_ORDER, $entries[1]['ctx']['stage']);
        self::assertSame(6, $entries[0]['ctx']['cost']);
    }
}
