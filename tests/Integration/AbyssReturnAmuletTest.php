<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Schema;

/**
 * 帰還フェイズの順 2〜4 の後半（021 §6-7・§6-7c。I-45b）を、本物の `Game` と状態クラスで動かす。
 * 探査手番が全員終わった状態（41 の allDone）から始め、54 → 50（お守りの移動）→ 44・27・51 → 55（A111）→ 52（山札の作り直し）と進める。
 * 席順は [A, B, AI]（AI の探査出力は 0）。お守りが 2 枚のゲーム（5〜6 人）はセットアップがまだないので、お守りを直接置く。
 * 期待値は 021 §6-7・§8・§9 と裁定（Q 番号をテスト名に付けたもの）から導く。
 * 対象: 強弱 2 枚の移動と `amuletMoved` の `strong`・A156（Q432・Q463・Q467・Q592）・158 の除外と除外時（A109）・A111（Q355・Q432・Q515・Q436）・A148（Q341・Q359・Q436）・AI・ゾンビ・再読み込み。
 */
final class AbyssReturnAmuletTest extends DatabaseTestCase
{
    private const A = 2446001;
    private const B = 2446002;
    private const AI = AiSeat::ID;

    private Game $game;
    /** @var list<int> */
    private array $humans = [];
    /** @var list<int> */
    private array $stopAt = [StateId::RETURN_SHUFFLE];

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    // ---- 組み立て ----

    private function newGame(bool $abyss = true): void
    {
        $this->humans = [self::A, self::B];
        $options = [100 => 1, 101 => 1, 102 => 1];
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(7);
        Environment::reset($this->db, $options, $this->humans);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $this->humans;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $game->frameworkSetup([self::A => ['player_name' => 'A'], self::B => ['player_name' => 'B']], $options);
        $this->db->execute('DELETE FROM `card`');
        $game->globalValues->setAbyss($abyss);
        // setupNewGame は abyss が false のまま（I-46b まで）。ABYSS の統計と、（強）のお守りの統計（5〜6 人のゲームだけ。I-47）をここで初期化する
        $game->stats->init(false, $abyss, false, $abyss);
        $game->globalValues->setRoundNo(2);
        $this->adopt($game);
    }

    private function adopt(Game $game): void
    {
        $this->game = $game;
        $this->cards = $game->cards;
        $this->globals = $game->globalValues;
        // $this を捕まえない（捕まえると、テストが終わっても Game と DB 接続が残り、次のテストの DROP TABLE がロックで止まる）
        $stop = &$this->stopAt;
        $game->gamestate->beforeEnter = static function ($state) use (&$stop): void {
            if (in_array($state->frameworkId(), $stop, true)) {
                throw new QueueEnded();
            }
        };
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    private function prep(int $playerId, CardKey $key, int $order): Card
    {
        return $this->mk($key, Zone::Prep, $playerId, $order);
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

    /**
     * @param array<int, int> $outputs 人 → 探査出力（AI は 0）
     */
    private function outputs(array $outputs): void
    {
        foreach ($outputs as $playerId => $output) {
            $this->game->playerValues->setExploreOutput($playerId, $output);
        }
    }

    /**
     * 探査手番が全員終わった状態（41 の allDone）から始める。
     *
     * @param list<int> $order
     */
    private function start(array $order = [self::A, self::B]): void
    {
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->globals->setExploreOrder($order);
        $this->globals->setExploreIndex(count($order));
        try {
            $this->game->gamestate->start(StateId::EXPLORE_TURN_START);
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

    private function pick(int $playerId, Card ...$cards): void
    {
        $this->act($playerId, 'actEffectPick', ['cardIds' => array_map(static fn(Card $c): int => $c->id, $cards)]);
    }

    /**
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

    private function confirm(int $playerId, bool $yes): void
    {
        $this->act($playerId, 'actEffectConfirm', ['yes' => $yes]);
    }

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
    }

    private function entered(string $state): int
    {
        return $this->game->gamestate->entryCounts[$state] ?? 0;
    }

    /**
     * 山札の作り直し（52）に入る直前で止まったか。
     */
    private function reachedShuffle(): bool
    {
        return $this->entered('ReturnShuffle') > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function notes(string $name): array
    {
        return array_values(array_filter($this->game->bga->notify->log, static fn(array $n): bool => $n['name'] === $name));
    }

    /**
     * @param list<array<string, mixed>> $views
     * @return list<int>
     */
    private static function idsOf(array $views): array
    {
        return array_map(static fn(array $v): int => (int) $v['id'], $views);
    }

    private function holderOf(Card $amulet): int
    {
        return $this->cards->get($amulet->id)->locationArg;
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

    // ================= STANDARD（ABYSS を入れない）は今のまま =================

    public function testAGameWithoutAbyssNeverEntersReturnLateAndAmuletMovedHasNoStrongKey(): void
    {
        $this->newGame(false);
        $amulet = $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 1]);
        $this->start();

        self::assertTrue($this->reachedShuffle());
        self::assertSame(self::B, $this->holderOf($amulet));
        self::assertSame(0, $this->entered('ReturnLate'));
        self::assertSame(0, $this->entered('ReturnStart'));
        self::assertSame(1, $this->entered('ReturnAmulet'));
        $moved = $this->notes('amuletMoved');
        self::assertCount(1, $moved);
        self::assertArrayNotHasKey('strong', $moved[0]['args']);
    }

    public function testAGameWithoutAbyssStillAsksTheWardCharmExclusionInState51AndGoesToTheShuffle(): void
    {
        $this->newGame(false);
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $card = $this->prep(self::A, CardKey::Flag, 1);
        $this->start();

        self::assertSame('AmuletExcludeChoice', $this->stateName());
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $card->id]);
        self::assertTrue($this->reachedShuffle());
        self::assertSame(Zone::Void, $this->zoneOf($card));
        self::assertSame(0, $this->entered('ReturnLate'));
    }

    // ================= お守り 2 枚の移動と amuletMoved の strong =================

    public function testTwoAmuletsMoveToTheTwoLowestOutputsStrongFirstAndEachHolderGetsOneQ589(): void
    {
        $this->newGame();
        $strong = $this->mk(CardKey::SendOffCharm, Zone::Amulet, self::A);
        $weak = $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::B);
        $this->outputs([self::A => 5, self::B => 2]);
        $this->start();

        self::assertTrue($this->reachedShuffle());
        self::assertSame(self::B, $this->holderOf($strong), '最小の人が（強）');
        self::assertSame(self::A, $this->holderOf($weak), '2 番目の人が（弱）');
        $moved = $this->notes('amuletMoved');
        self::assertCount(2, $moved);
        self::assertSame([true, false], array_map(static fn(array $n): bool => $n['args']['strong'], $moved));
        self::assertSame([self::B, self::A], array_map(static fn(array $n): int => $n['args']['player_id'], $moved));
        self::assertSame(1, $this->entered('ReturnLate'), '55 に入る（ABYSS のゲームだけ）');
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testASingleAmuletInAnAbyssGameAlsoCarriesTheStrongFlagAndStillGoesThrough55(): void
    {
        $this->newGame();
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 1]);
        $this->start();

        self::assertTrue($this->reachedShuffle());
        self::assertFalse($this->notes('amuletMoved')[0]['args']['strong']);
        self::assertSame(1, $this->entered('ReturnLate'));
    }

    // ================= A156 招福のお守り（獲得時） =================

    public function testAStrongA156MovedToTheLowestOutputPlayerResolvesItsGainThenReturnsToTheAmuletNotToReturnStartQ432Q463Q467(): void
    {
        $this->newGame();
        $strong = $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::B);
        $this->outputs([self::A => 5, self::B => 1]);
        [$top, $second] = $this->deck(self::B, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $this->start();

        self::assertTrue($this->waiting(self::B));
        $request = $this->request(self::B);
        self::assertSame($strong->cardNo, $request['source']['cardNo']);
        self::assertSame(2, $request['max']);
        $this->pick(self::B, $top, $second);
        self::assertSame('assign', $this->request(self::B)['type']);
        $this->assign(self::B, [$top->id => 'dock', $second->id => 'banish']);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(Zone::Dock, $this->zoneOf($top));
        self::assertSame(Zone::Void, $this->zoneOf($second));
        self::assertSame(1, $this->entered('ReturnStart'), '50 から 44・27 へ出ても 54 には戻らない');
        self::assertSame(2, $this->entered('ReturnAmulet'), '44 から 50 へ戻る');
        self::assertSame(1, $this->entered('ReturnLate'));
        self::assertNull($this->globals->acquireReturn());
        self::assertCount(2, $this->notes('amuletMoved'), '（強）は A から B へ、（弱）は B から A へ');
    }

    public function testTheSameHolderKeepingTheStrongAmuletStillResolvesItsGainQ592(): void
    {
        $this->newGame();
        $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::B);
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 1]);
        $this->deck(self::B, [CardKey::Flag]);
        $this->start();

        self::assertSame([], $this->notes('amuletMoved'), '持ち主は変わらない');
        self::assertTrue($this->waiting(self::B), '所有権が自分から自分へ移っても獲得時は出る');
        $this->pick(self::B);
        self::assertTrue($this->reachedShuffle());
    }

    public function testNoOneReceivesTwoAmuletsEvenWhenTheOutputsTie(): void
    {
        $this->newGame();
        $strong = $this->mk(CardKey::SendOffCharm, Zone::Amulet, self::A);
        $weak = $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 1]);
        $this->start([self::A, self::B]);

        self::assertNotSame($this->holderOf($strong), $this->holderOf($weak));
    }

    public function testAnAiHoldingTheStrongA156ChoosesNothingAndNeverEntersTheChoiceState(): void
    {
        $this->newGame();
        $strong = $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::B);
        $this->outputs([self::A => 5, self::B => 6]);
        $this->deck(self::AI, [CardKey::Flag, CardKey::Crew]);
        $this->start([self::A, self::B, self::AI]);

        self::assertSame(self::AI, $this->holderOf($strong));
        self::assertTrue($this->reachedShuffle());
        self::assertSame(0, $this->entered('EffectChoice'));
        self::assertSame(2, $this->cards->count(Zone::Deck, self::AI), 'AI は 0 枚（020 §4）');
    }

    public function testAZombieWhoMustChooseForA156ChoosesNothing(): void
    {
        $this->newGame();
        $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::B);
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 1]);
        $this->deck(self::B, [CardKey::Flag, CardKey::Crew]);
        $this->start();

        self::assertTrue($this->waiting(self::B));
        $this->zombie(self::B);
        self::assertTrue($this->reachedShuffle());
        self::assertSame(2, $this->cards->count(Zone::Deck, self::B));
    }

    public function testReloadingWhileWaitingForA156KeepsTheRequestAndReturnsToTheAmulet(): void
    {
        $this->newGame();
        $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::B);
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 1]);
        $this->deck(self::B, [CardKey::Flag]);
        $this->start();
        self::assertTrue($this->waiting(self::B));

        $this->reload($this->game->gamestate->activePlayers);
        self::assertTrue($this->waiting(self::B));
        $this->pick(self::B);
        self::assertTrue($this->reachedShuffle());
        self::assertSame(1, $this->entered('ReturnLate'));
    }

    // ================= 158 厄除けのお守り（状態 51） =================

    public function testTheWardCharmExclusionRunsAfterA156StrongFirstThenWeakAndReachesTheShuffle(): void
    {
        $this->newGame();
        $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::B);
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 1]);
        $this->deck(self::B, [CardKey::Flag]);
        $target = $this->prep(self::A, CardKey::Crew, 1);
        $this->start();

        self::assertTrue($this->waiting(self::B));
        $this->pick(self::B);
        self::assertSame('AmuletExcludeChoice', $this->stateName(), '（強）の次に（弱）の獲得時');
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $target->id]);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(Zone::Void, $this->zoneOf($target));
        self::assertSame(1, $this->entered('ReturnStart'));
        self::assertSame(1, $this->entered('ReturnLate'));
    }

    public function testBanishingAnA109WithTheWardCharmResolvesItsBanishTimeEffectThenContinuesToTheAmuletNotReturnStart(): void
    {
        $this->newGame();
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $a109 = $this->prep(self::A, CardKey::SparrowBox, 1);
        $row = $this->mk(CardKey::TornMap, Zone::Row, 2, 0);
        $this->start();

        self::assertSame('AmuletExcludeChoice', $this->stateName());
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $a109->id]);
        self::assertTrue($this->waiting(self::A), '除外時の効果（A109）の選択。状態 44 → 27');
        self::assertSame($a109->cardNo, $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A, $row);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(Zone::Void, $this->zoneOf($a109));
        self::assertSame(Zone::Deck, $this->zoneOf($row), '獲得して山札の上へ');
        self::assertSame(1, $this->entered('ReturnStart'));
        self::assertSame(2, $this->entered('ReturnAmulet'));
        self::assertSame(1, $this->entered('ReturnLate'));
        self::assertNull($this->globals->acquireReturn());
    }

    public function testDecliningTheWardCharmExclusionJustContinues(): void
    {
        $this->newGame();
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $card = $this->prep(self::A, CardKey::Flag, 1);
        $this->start();

        $this->act(self::A, 'actExcludePrepCard', ['cardId' => 0]);
        self::assertTrue($this->reachedShuffle());
        self::assertSame(Zone::Prep, $this->zoneOf($card));
        self::assertSame(1, $this->entered('ReturnLate'));
    }

    public function testAZombieWardCharmHolderDeclinesAndAnAiHolderNeverEntersState51(): void
    {
        $this->newGame();
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $card = $this->prep(self::A, CardKey::Flag, 1);
        $this->start();
        $this->zombie(self::A);
        self::assertTrue($this->reachedShuffle());
        self::assertSame(Zone::Prep, $this->zoneOf($card));

        $this->newGame();
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 6]);
        $aiCard = $this->prep(self::AI, CardKey::Flag, 1);
        $this->start([self::A, self::B, self::AI]);
        self::assertTrue($this->reachedShuffle());
        self::assertSame(0, $this->entered('AmuletExcludeChoice'));
        self::assertSame(Zone::Prep, $this->zoneOf($aiCard), 'AI は任意の獲得時を使わない（Q636）');
    }

    // ================= A111 宣教師の遺筆（状態 55） =================

    public function testA111FlipsTheAmuletToTheWardCharmAndItsGainTriggersBecauseItWasNotResolvedYetQ355Q432(): void
    {
        $this->newGame();
        $amulet = $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $victim = $this->prep(self::A, CardKey::Flag, 2);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $request = $this->request(self::A);
        self::assertSame('confirm', $request['type']);
        self::assertTrue($request['optional']);
        self::assertSame('flipAmulet', $request['prompt']);
        self::assertSame([$amulet->id], self::idsOf($request['candidates']));
        $this->confirm(self::A, true);

        self::assertSame(CardKey::WardCharm->typeId(), $this->cards->get($amulet->id)->cardNo, '裏返すと相手の面に書き換わる');
        $flipped = $this->notes('amuletFlipped');
        self::assertCount(1, $flipped);
        self::assertSame(self::A, $flipped[0]['args']['player_id']);
        self::assertSame(CardKey::SafeVoyageCharm->typeId(), $flipped[0]['args']['from_card_no']);
        self::assertSame(CardKey::WardCharm->typeId(), $flipped[0]['args']['to_card_no']);
        self::assertSame($amulet->id, $flipped[0]['args']['card']['id']);
        self::assertSame(CardKey::WardCharm->typeId(), $flipped[0]['args']['card']['cardNo']);
        // 裏返した面（厄除け）の獲得時（準備場の 1 枚を任意除外）が出る。状態 55 → 51 → 55
        self::assertSame('AmuletExcludeChoice', $this->stateName());
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $victim->id]);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(Zone::Void, $this->zoneOf($victim));
        self::assertSame([], $this->globals->returnRecords()['late'], '解決した記録は空になる（A111 を使い終えた）');
        self::assertSame([CardKey::SafeVoyageCharm->typeId(), CardKey::WardCharm->typeId()], $this->globals->returnProgress()['resolved'][$amulet->id]);
        self::assertSame(3, $this->entered('ReturnLate'), '最初の入り・27（A111 の選択）から戻る・51 から戻る');
    }

    public function testA111CanDeclineAndNothingChanges(): void
    {
        $this->newGame();
        $amulet = $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $this->confirm(self::A, false);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(CardKey::SafeVoyageCharm->typeId(), $this->cards->get($amulet->id)->cardNo);
        self::assertSame([], $this->notes('amuletFlipped'));
        self::assertSame([], $this->globals->returnRecords()['late']);
    }

    public function testA111DoesNothingForAPlayerWhoDidNotGetAnAmulet(): void
    {
        $this->newGame();
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::B);
        $this->outputs([self::A => 5, self::B => 1]);
        $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $this->start();

        self::assertTrue($this->reachedShuffle());
        self::assertSame(0, $this->entered('EffectChoice'));
        self::assertSame([], $this->globals->returnRecords()['late'], '記録は解決して空にする');
    }

    public function testA111CardThatLeftTheRigBeforeItsTurnDoesNothingQ436(): void
    {
        $this->newGame();
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $a111 = $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $this->start();

        self::assertSame('AmuletExcludeChoice', $this->stateName());
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => $a111->id]); // 記録のあとに、158 の獲得時で準備場を離れる
        self::assertTrue($this->reachedShuffle());
        self::assertSame(0, $this->entered('EffectChoice'), '準備場を離れた A111 は発動しない');
        self::assertSame(Zone::Void, $this->zoneOf($a111));
    }

    public function testA111FlippingTheStrongAmuletToA156ResolvesA156sGainQ432(): void
    {
        $this->newGame();
        $amulet = $this->mk(CardKey::SendOffCharm, Zone::Amulet, self::A);
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::B);
        $this->outputs([self::A => 1, self::B => 5]);
        $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $this->deck(self::A, [CardKey::Flag]);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $this->confirm(self::A, true);
        self::assertSame(CardKey::FortuneCharm->typeId(), $this->cards->get($amulet->id)->cardNo);
        self::assertTrue($this->waiting(self::A), '裏返した A156 の獲得時（デッキの 2 枚まで）の選択');
        self::assertSame(CardKey::FortuneCharm->typeId(), $this->request(self::A)['source']['cardNo']);
        $this->pick(self::A);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(3, $this->entered('ReturnLate'), '最初の入り・27（A111 の選択）から戻る・44 から戻る');
        self::assertNull($this->globals->acquireReturn());
    }

    public function testFlippingBackToAFaceAlreadyResolvedDoesNotResolveItsGainAgainQ515(): void
    {
        $this->newGame();
        $amulet = $this->mk(CardKey::WardCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $other = $this->prep(self::A, CardKey::Flag, 2);
        $this->start();

        // まず 158 の獲得時（除外しない）、次に A111 で（弱）157 に裏返す
        $this->act(self::A, 'actExcludePrepCard', ['cardId' => 0]);
        self::assertTrue($this->waiting(self::A));
        $this->confirm(self::A, true);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(CardKey::SafeVoyageCharm->typeId(), $this->cards->get($amulet->id)->cardNo);
        self::assertSame(Zone::Prep, $this->zoneOf($other), '裏返した後に獲得時がもう一度発動することはない');
        self::assertSame(1, $this->entered('AmuletExcludeChoice'));
    }

    public function testAnAiNeverUsesA111(): void
    {
        $this->newGame();
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 5, self::B => 6]);
        $this->prep(self::AI, CardKey::MissionarysLastLetter, 1);
        $this->start([self::A, self::B, self::AI]);

        self::assertTrue($this->reachedShuffle());
        self::assertSame(0, $this->entered('EffectChoice'));
        self::assertSame([], $this->notes('amuletFlipped'));
    }

    public function testAZombieDoesNotFlipWithA111(): void
    {
        $this->newGame();
        $amulet = $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::A);
        $this->outputs([self::A => 1, self::B => 5]);
        $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $this->zombie(self::A);
        self::assertTrue($this->reachedShuffle());
        self::assertSame(CardKey::SafeVoyageCharm->typeId(), $this->cards->get($amulet->id)->cardNo);
    }

    // ================= A148 虚空の天球儀 =================

    /**
     * 獲得の出来事を積んで、状態 44 から始める（探査フェイズの A の手番）。
     */
    private function gain(Card $card, int $playerId, ?int $cost = null): void
    {
        $this->stopAt = [StateId::EXPLORE_TURN_END, StateId::EXPLORE_CHOOSE, StateId::DRAW_RESOLVE, StateId::PREP_STEP_START];
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->globals->setExploreOrder([self::A, self::B]);
        $this->globals->setExploreIndex(0);
        $this->globals->setExploreState([
            'player_id' => $playerId,
            'sum_cost' => 0,
            'explored' => 1,
            'used_on_explore' => [],
            'additional_done' => false,
            'cost_mod' => 0,
        ]);
        $this->game->explorePhase->acquirePhase()->enqueue($card->id, $playerId, false, $cost);
        try {
            $this->game->gamestate->start(StateId::ACQUIRE_DISPATCH);
        } catch (QueueEnded) {
        }
    }

    public function testA148GainedDocksItselfFromTheAcquiredCardsQ341(): void
    {
        $this->newGame();
        $a148 = $this->mk(CardKey::VoidArmillary, Zone::Acquired, self::A);

        $this->gain($a148, self::A, 10);

        self::assertSame(Zone::Dock, $this->zoneOf($a148));
        self::assertCount(1, $this->notes('cardDocked'));
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testA148AlreadyInTheDockWhenItsGainIsResolvedDoesNothingQ341(): void
    {
        $this->newGame();
        $a148 = $this->mk(CardKey::VoidArmillary, Zone::Dock, self::A, 1);

        $this->gain($a148, self::A, 10);

        self::assertSame(Zone::Dock, $this->zoneOf($a148));
        self::assertSame([], $this->notes('cardDocked'), '整備し直したことにはならない');
    }

    public function testA148InTheRigGoesOnTopOfTheDeckAfterTheShuffleAndTheRecordIsClearedQ436(): void
    {
        $this->newGame();
        $this->stopAt = [StateId::RETURN_REFILL];
        $a148 = $this->prep(self::A, CardKey::VoidArmillary, 1);
        $this->prep(self::A, CardKey::Flag, 2);
        $this->deck(self::A, [CardKey::Crew, CardKey::TornMap, CardKey::LocalMap]);
        $this->start();

        $top = $this->cards->peekTop(Zone::Deck, self::A, 1)[0];
        self::assertSame($a148->cardNo, $top->cardNo, 'シャッフルの後に山札の一番上');
        self::assertCount(1, $this->notes('beaconPlaced'));
        self::assertSame([], $this->globals->returnRecords()['late']);
        self::assertSame(['amulet' => '', 'back' => 0, 'resolved' => [], 'ward' => null, 'shuffled' => false], $this->globals->returnProgress());
    }

    public function testA148ThatWasDockedBeforeTheRecordIsNotPlacedOnTopQ436(): void
    {
        $this->newGame();
        $this->stopAt = [StateId::RETURN_REFILL];
        $this->mk(CardKey::VoidArmillary, Zone::Dock, self::A, 1);
        $this->prep(self::A, CardKey::Flag, 2);
        $this->start();

        self::assertSame([], $this->notes('beaconPlaced'));
    }

    public function testA148DockedByA156BeforeTheShuffleIsNotPlacedOnTopQ436(): void
    {
        $this->newGame();
        $this->stopAt = [StateId::RETURN_REFILL];
        $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        $this->mk(CardKey::SafeVoyageCharm, Zone::Amulet, self::B);
        $this->outputs([self::A => 1, self::B => 5]);
        $a148 = $this->prep(self::A, CardKey::VoidArmillary, 1);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $this->pick(self::A, $a148);
        $this->assign(self::A, [$a148->id => 'dock']);

        self::assertSame([], $this->notes('beaconPlaced'), '準備場を離れたので発動しない（記録は混ぜる前に確かめ直す）');
        self::assertSame(Zone::Dock, $this->zoneOf($a148));
    }

    public function testTwoCardsToPutOnTopOfTheSamePlayersDeckAskTheOrderAndTheLastPlacedIsOnTopQ359(): void
    {
        $this->newGame();
        $this->stopAt = [StateId::RETURN_REFILL];
        $a148 = $this->prep(self::A, CardKey::VoidArmillary, 1);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Acquired, self::A);
        $this->globals->setTopAfterShuffle([['player_id' => self::A, 'card_no' => $beacon->cardNo]]);
        $this->deck(self::A, [CardKey::Crew, CardKey::TornMap]);
        $this->start();

        self::assertTrue($this->waiting(self::A), '同じ人に 2 枚あるので置く順を聞く');
        $request = $this->request(self::A);
        self::assertSame('order', $request['type']);
        self::assertSame('returnTopOrder', $request['prompt']);
        self::assertCount(2, $request['items']);
        // 既定の順は 道標（143）→ A148。A148 を先に置いて、道標を一番上にする
        $byNo = [];
        foreach ($request['candidates'] as $candidate) {
            $byNo[$candidate['cardNo']] = (int) $candidate['id'];
        }
        $this->act(self::A, 'actEffectOrder', ['order' => [$byNo[$a148->cardNo], $byNo[$beacon->cardNo]]]);

        self::assertTrue($this->entered('ReturnRefill') > 0);
        self::assertSame($beacon->cardNo, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->cardNo, '最後に置いたカードが一番上');
        self::assertCount(2, $this->notes('beaconPlaced'));
        self::assertSame($a148->cardNo, $this->cards->peekTop(Zone::Deck, self::A, 2)[1]->cardNo);
        self::assertSame(['amulet' => '', 'back' => 0, 'resolved' => [], 'ward' => null, 'shuffled' => false], $this->globals->returnProgress());
        self::assertSame([], $this->globals->topAfterShuffle());
    }

    public function testAZombieKeepsTheDefaultPutOnTopOrderAndAnAiIsNeverAsked(): void
    {
        $this->newGame();
        $this->stopAt = [StateId::RETURN_REFILL];
        $a148 = $this->prep(self::A, CardKey::VoidArmillary, 1);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Acquired, self::A);
        $this->globals->setTopAfterShuffle([['player_id' => self::A, 'card_no' => $beacon->cardNo]]);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $this->zombie(self::A);
        self::assertSame($a148->cardNo, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->cardNo, '既定は 143 → A148（A148 が一番上）');

        $this->newGame();
        $this->stopAt = [StateId::RETURN_REFILL];
        $aiA148 = $this->prep(self::AI, CardKey::VoidArmillary, 1);
        $aiBeacon = $this->mk(CardKey::PioneersBeacon, Zone::Acquired, self::AI);
        $this->globals->setTopAfterShuffle([['player_id' => self::AI, 'card_no' => $aiBeacon->cardNo]]);
        $this->start([self::A, self::B, self::AI]);

        self::assertSame(0, $this->entered('EffectChoice'));
        self::assertSame($aiA148->cardNo, $this->cards->peekTop(Zone::Deck, self::AI, 1)[0]->cardNo);
    }

    public function testReloadingWhileTheTopOrderIsAskedKeepsTheRequest(): void
    {
        $this->newGame();
        $this->stopAt = [StateId::RETURN_REFILL];
        $a148 = $this->prep(self::A, CardKey::VoidArmillary, 1);
        $beacon = $this->mk(CardKey::PioneersBeacon, Zone::Acquired, self::A);
        $this->globals->setTopAfterShuffle([['player_id' => self::A, 'card_no' => $beacon->cardNo]]);
        $this->start();
        self::assertTrue($this->waiting(self::A));

        $this->reload($this->game->gamestate->activePlayers);
        self::assertTrue($this->waiting(self::A));
        self::assertSame('returnTopOrder', $this->request(self::A)['prompt']);
        $this->zombie(self::A);
        self::assertSame($a148->cardNo, $this->cards->peekTop(Zone::Deck, self::A, 1)[0]->cardNo);
        self::assertTrue($this->entered('ReturnRefill') > 0);
    }
}
