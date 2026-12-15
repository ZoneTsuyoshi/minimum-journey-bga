<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\FameTotals;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Schema;

/**
 * 帰還フェイズの順 1（状態 54 ReturnStart）と順 4 の整備場の処理（021 §6-7・§6-7b。I-45a）を、本物の `Game` と状態クラスで動かす。
 * 探査手番が全員終わった状態（41 の allDone）から始め、お守りの移動（50）に入る直前で止める。席順は [A, B, AI]。
 * 期待値は 021 §6-7・§9 と裁定（Q 番号をテスト名に付けたもの）から導く。
 * 対象: 帰還整備（Q081・Q343・Q362・Q464・Q479）、A101・A108・A125、順の選択と R9（Q374・Q436）、A149（Q452）、
 * 山札の作り直しの整備場の処理（ABYSS-3）、整備時の入れ子（A114。Q453・Q550）、記録、AI・ゾンビ・再読み込み、最終ラウンド（Q312）。
 */
final class AbyssReturnTest extends DatabaseTestCase
{
    private const A = 2445001;
    private const B = 2445002;
    private const AI = AiSeat::ID;

    private Game $game;
    private bool $returnNextAsked = false;
    /** @var list<int> */
    private array $humans = [];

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
        // 拡張 = ABYSS か STANDARD（setupNewGame が abyss・統計を準備する。I-46b）、コスト 10 なし
        $options = [100 => 1, 101 => 1, 102 => 1, 103 => $abyss ? 2 : 1, 104 => 1];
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
    }

    private function adopt(Game $game): void
    {
        $this->game = $game;
        $this->cards = $game->cards;
        $this->globals = $game->globalValues;
        // お守りの移動（50）に入る直前で止める。ABYSS 以外のゲームは 50 の次の 52 でも止める
        $game->gamestate->beforeEnter = static function ($state): void {
            if (in_array($state->frameworkId(), [StateId::RETURN_AMULET, StateId::RETURN_SHUFFLE], true)) {
                throw new QueueEnded();
            }
        };
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * 準備場に、準備した順に置く。
     */
    private function prep(int $playerId, CardKey $key, int $order, bool $sideways = false): Card
    {
        $card = $this->mk($key, Zone::Prep, $playerId, $order);
        if ($sideways) {
            $this->cards->setSideways($card, true);
        }
        return $this->cards->get($card->id);
    }

    private function docked(CardKey $key, int $playerId, int $order, bool $sideways = false): Card
    {
        $card = $this->mk($key, Zone::Dock, $playerId, $order);
        $this->cards->setSideways($card, $sideways);
        return $this->cards->get($card->id);
    }

    /**
     * 帰還フェイズの初め（探査手番が全員終わった）から始める。
     */
    private function start(): void
    {
        $this->globals->setPhase(GlobalValues::PHASE_EXPLORE);
        $this->globals->setExploreOrder([self::A, self::B]);
        $this->globals->setExploreIndex(2);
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

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
    }

    /**
     * 帰還整備・帰還時が終わって、お守りの移動（50）に入ったか。
     */
    private function reachedAmulet(): bool
    {
        return ($this->game->gamestate->entryCounts['ReturnAmulet'] ?? 0) > 0;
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
    private function notificationNames(): array
    {
        return array_column($this->game->bga->notify->log, 'name');
    }

    // ================= 遷移 =================

    public function testGameWithoutAbyssNeverEntersReturnStartAndGoesStraightToTheAmulet(): void
    {
        $this->newGame(false);
        $this->prep(self::A, CardKey::EverWatchingSkylight, 1);
        $this->start();

        self::assertTrue($this->reachedAmulet());
        self::assertArrayNotHasKey('ReturnStart', $this->game->gamestate->entryCounts);
        self::assertSame(Zone::Prep, $this->cards->list(Zone::Prep, self::A)[0]->zone, '帰還整備は何も起きない（STANDARD は ABYSS のカードを持たない）');
    }

    // ================= 帰還整備 =================

    public function testReturnDockPutsOnlyFaceUpBadgeCardsSidewaysIntoTheDockAndSkipsPrepFailureQ081(): void
    {
        $this->newGame();
        $ok = $this->prep(self::A, CardKey::EverWatchingSkylight, 1);
        $failed = $this->prep(self::A, CardKey::FallenStone, 2, true); // 準備失敗で横向き（Q081）
        $plain = $this->prep(self::A, CardKey::Crew, 3);
        $this->start();

        self::assertTrue($this->reachedAmulet());
        $dock = $this->cards->get($ok->id);
        self::assertSame(Zone::Dock, $dock->zone);
        self::assertTrue($dock->sideways, '横向きで整備場へ（ABYSS-3）');
        self::assertSame(Zone::Prep, $this->zoneOf($failed), '横向きのカードの帰還整備は発動しない');
        self::assertSame(Zone::Prep, $this->zoneOf($plain), '印のないカードは整備しない');
        self::assertContains('cardDocked', $this->notificationNames());
        self::assertSame([], $this->globals->returnCursor()['rows']);
        self::assertFalse($this->globals->returnCursor()['started']);
    }

    public function testAiAlsoDocksItsBadgeCardsAndNothingIsAskedOfIt(): void
    {
        $this->newGame();
        $ai = $this->prep(self::AI, CardKey::EverWatchingSkylight, 1);
        $this->prep(self::AI, CardKey::FundaCrane, 2);
        $this->prep(self::AI, CardKey::EagerConveyor, 3);
        $this->start();

        self::assertTrue($this->reachedAmulet(), 'AI は選択の状態に入らない');
        self::assertSame(Zone::Dock, $this->zoneOf($ai));
        self::assertSame(2, $this->cards->count(Zone::Prep, self::AI), 'AI は任意の効果（A101・A125）を使わない（0 枚）');
    }

    public function testAHolderOfA128CanDeclineEachReturnDockCardQ343(): void
    {
        $this->newGame();
        $this->docked(CardKey::PocketZeroGSphere, self::A, 1);
        $first = $this->prep(self::A, CardKey::EverWatchingSkylight, 1);
        $second = $this->prep(self::A, CardKey::FallenStone, 2);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        self::assertArrayNotHasKey('candidates', $this->game->gamestate->args()['pending'][0], '公開部分に要求の中身は載らない');
        // 帰還整備だけなので順は聞かず、準備した順に 1 つずつ「する／しない」を聞かれる（024 §5）
        self::assertSame('confirm', $this->request(self::A)['type']);
        self::assertSame($first->id, (int) $this->request(self::A)['source']['id']);
        $this->answerReturnDocks([$first->id => false, $second->id => true]);

        self::assertFalse($this->returnNextAsked);
        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Prep, $this->zoneOf($first));
        self::assertSame(Zone::Dock, $this->zoneOf($second));
    }

    /**
     * A の要求に、カード ID ごとに答える（次に解決する行の選択は、候補の先頭を選ぶ）。
     *
     * @param array<int, bool> $docks
     */
    private function answerReturnDocks(array $docks): void
    {
        $guard = 0;
        while (!$this->reachedAmulet() && $this->waiting(self::A) && $guard++ < 10) {
            $request = $this->request(self::A);
            if ($request['prompt'] === 'returnNext') {
                $this->returnNextAsked = true;
                $this->act(self::A, 'actEffectPick', ['cardIds' => [(int) $request['candidates'][0]['id']]]);
            } else {
                self::assertSame('confirm', $request['type']);
                self::assertTrue($request['optional']);
                $this->act(self::A, 'actEffectConfirm', ['yes' => $docks[(int) $request['source']['id']] ?? false]);
            }
        }
    }

    public function testOnlyReturnDocksLeftAreDockedAtOnceInPrepOrderWithoutAskingTheOrder(): void
    {
        $this->newGame();
        $this->docked(CardKey::Crew, self::A, 1);
        $first = $this->prep(self::A, CardKey::EverWatchingSkylight, 1);
        $second = $this->prep(self::A, CardKey::FallenStone, 2);
        $this->start();

        self::assertTrue($this->reachedAmulet(), '順は聞かない');
        self::assertSame(Zone::Dock, $this->zoneOf($first));
        self::assertSame(Zone::Dock, $this->zoneOf($second));
        self::assertLessThan($this->cards->get($second->id)->order, $this->cards->get($first->id)->order, '準備した順');
        $docked = array_values(array_filter($this->game->bga->notify->log, static fn($n): bool => $n['name'] === 'cardDocked'));
        self::assertCount(1, $docked, '1 回の通知にまとめる');
        self::assertCount(2, $docked[0]['args']['cards']);
    }

    public function testReturnDocksWithAnAttachedHostAreAllDockedAtOnce(): void
    {
        $this->newGame();
        $host = $this->prep(self::A, CardKey::MysteryPart, 1);
        $part = $this->mk(CardKey::EverWatchingSkylight, Zone::Prep, self::A, 9);
        $this->cards->attach($host, $part);
        $other = $this->prep(self::A, CardKey::FallenStone, 2);
        $this->start();

        self::assertTrue($this->reachedAmulet());
        foreach ([$host, $part, $other] as $card) {
            self::assertSame(Zone::Dock, $this->zoneOf($card));
        }
    }

    public function testReturnDocksMixedWithAReturnEffectStillAskTheOrderAndTheRestIsDockedAtOnce(): void
    {
        $this->newGame();
        $a101 = $this->prep(self::A, CardKey::FundaCrane, 1);
        $first = $this->prep(self::A, CardKey::EverWatchingSkylight, 2);
        $second = $this->prep(self::A, CardKey::FallenStone, 3);
        $this->start();

        self::assertSame('returnNext', $this->request(self::A)['prompt']);
        $this->pick(self::A, $a101);
        // A101 の候補（準備場の[地球]）が無いので、要求なしで済む
        self::assertTrue($this->reachedAmulet(), '残りが帰還整備だけなので、もう順は聞かない');
        self::assertSame(Zone::Dock, $this->zoneOf($first));
        self::assertSame(Zone::Dock, $this->zoneOf($second));
    }

    public function testAnAiWithA128DoesNotReturnDockAndZombieOwnerDoesNotEitherE2E21(): void
    {
        $this->newGame();
        $this->docked(CardKey::PocketZeroGSphere, self::AI, 1);
        $ai = $this->prep(self::AI, CardKey::EverWatchingSkylight, 1);
        $this->docked(CardKey::PocketZeroGSphere, self::A, 1);
        $human = $this->prep(self::A, CardKey::FallenStone, 1);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $this->zombie(self::A);

        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Prep, $this->zoneOf($ai), 'AI は任意の帰還整備を使わない（未確定 No.7）');
        self::assertSame(Zone::Prep, $this->zoneOf($human), 'ゾンビは「しない」');
    }

    public function testABadgeCardIsDockedWithoutAskingWhenThereIsNoA128E21(): void
    {
        $this->newGame();
        $card = $this->prep(self::A, CardKey::EverWatchingSkylight, 1);
        $this->start();

        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Dock, $this->zoneOf($card), '強制の帰還整備は、ゾンビでも通常どおり');
    }

    public function testAttachedCardsAreDockedAsSeparateCardsWithTheirOwnOrderQ362Q479(): void
    {
        $this->newGame();
        $this->docked(CardKey::Flag, self::A, 1);
        $host = $this->prep(self::A, CardKey::MysteryPart, 1);
        $part = $this->mk(CardKey::EverWatchingSkylight, Zone::Prep, self::A, 9); // 付加カードが帰還整備を持つ
        $this->cards->attach($host, $part);
        $this->start();

        $h = $this->cards->get($host->id);
        $p = $this->cards->get($part->id);
        self::assertSame(Zone::Dock, $h->zone, '横に置いたカードの帰還整備で、2 枚とも整備する（Q362）');
        self::assertSame(Zone::Dock, $p->zone);
        self::assertNotSame($h->order, $p->order, '整備場ではそれぞれ 1 枚（Q479）');
        self::assertSame(3, $this->cards->count(Zone::Dock, self::A));
        self::assertSame([], $this->cards->attachedTo($h), '付加の関係は解く');
    }

    // ================= A101・A108・A125 =================

    public function testA101DocksAnyNumberOfEarthCardsAndOffersOnlyEarthCards(): void
    {
        $this->newGame();
        $a101 = $this->prep(self::A, CardKey::FundaCrane, 1);
        $crew = $this->prep(self::A, CardKey::Crew, 2);
        $flag = $this->prep(self::A, CardKey::Flag, 3);
        $map = $this->prep(self::A, CardKey::LocalMap, 4);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        $request = $this->request(self::A);
        self::assertSame(0, $request['min']);
        self::assertEqualsCanonicalizing([$crew->id, $flag->id], self::idsOf($request['candidates']), '[地球]だけ');
        $this->pick(self::A, $crew, $flag);

        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Dock, $this->zoneOf($crew));
        self::assertSame(Zone::Dock, $this->zoneOf($flag));
        self::assertSame(Zone::Prep, $this->zoneOf($a101));
        self::assertSame(Zone::Prep, $this->zoneOf($map));
    }

    public function testA101CanDockNothing(): void
    {
        $this->newGame();
        $this->prep(self::A, CardKey::FundaCrane, 1);
        $crew = $this->prep(self::A, CardKey::Crew, 2);
        $this->start();
        $this->pick(self::A);

        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Prep, $this->zoneOf($crew));
    }

    public function testA108IsForcedToDockOneFaceUpCardIncludingASidewaysOneQ888(): void
    {
        $this->newGame();
        $a108 = $this->prep(self::A, CardKey::ShuffleBanana, 1);
        $failed = $this->prep(self::A, CardKey::Crew, 2, true);
        $this->start();

        $request = $this->request(self::A);
        self::assertSame(1, $request['min']);
        self::assertSame(1, $request['max']);
        self::assertEqualsCanonicalizing([$a108->id, $failed->id], self::idsOf($request['candidates']), '横向きのカードも「表向き」に入る');
        $this->pick(self::A, $failed);

        self::assertSame(Zone::Dock, $this->zoneOf($failed));
        self::assertTrue($this->reachedAmulet());
    }

    public function testA108OfAnAiDocksTheCardPreparedLast(): void
    {
        $this->newGame();
        $this->prep(self::AI, CardKey::ShuffleBanana, 1);
        $last = $this->prep(self::AI, CardKey::Crew, 5, true);
        $this->start();

        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Dock, $this->zoneOf($last), '準備場の最後に準備したカード（横向き含む）');
    }

    public function testA108OfAnA128HolderMayDockNothing(): void
    {
        $this->newGame();
        $this->docked(CardKey::PocketZeroGSphere, self::A, 1);
        $this->prep(self::A, CardKey::ShuffleBanana, 1);
        $this->start();

        self::assertSame(0, $this->request(self::A)['min'], '準備場の効果はすべて任意（強制の A108 も）');
        $this->pick(self::A);
        self::assertTrue($this->reachedAmulet());
    }

    public function testA125DocksAnyCardsOfTheRig(): void
    {
        $this->newGame();
        $a125 = $this->prep(self::A, CardKey::EagerConveyor, 1);
        $map = $this->prep(self::A, CardKey::LocalMap, 2);
        $crew = $this->prep(self::A, CardKey::Crew, 3);
        $this->start();

        self::assertEqualsCanonicalizing([$a125->id, $map->id, $crew->id], self::idsOf($this->request(self::A)['candidates']));
        $this->pick(self::A, $map, $a125);

        self::assertSame(Zone::Dock, $this->zoneOf($map));
        self::assertSame(Zone::Dock, $this->zoneOf($a125));
        self::assertSame(Zone::Prep, $this->zoneOf($crew));
    }

    public function testTwoPlayersResolveTheirOwnReturnEffectsAtTheSameTime(): void
    {
        $this->newGame();
        $this->prep(self::A, CardKey::FundaCrane, 1);
        $a = $this->prep(self::A, CardKey::Crew, 2);
        $this->prep(self::B, CardKey::EagerConveyor, 1);
        $this->start();

        self::assertTrue($this->waiting(self::A));
        self::assertTrue($this->waiting(self::B));
        $this->pick(self::B);
        self::assertSame('EffectChoice', $this->stateName());
        $this->pick(self::A, $a);
        self::assertTrue($this->reachedAmulet());
    }

    // ================= 順と R9 =================

    public function testOrderMattersSoThePlayerChoosesAndACardLeftBeforeItsTurnDoesNothingQ374Q436(): void
    {
        $this->newGame();
        $a125 = $this->prep(self::A, CardKey::EagerConveyor, 1);
        $a101 = $this->prep(self::A, CardKey::FundaCrane, 2);
        $crew = $this->prep(self::A, CardKey::Crew, 3);
        $a111 = $this->prep(self::A, CardKey::MissionarysLastLetter, 4);
        $this->start();

        $request = $this->request(self::A);
        self::assertSame('returnNext', $request['prompt'], '動かす行が 2 つ残るので、次に解決する行を選ぶ');
        self::assertEqualsCanonicalizing([$a125->id, $a101->id], self::idsOf($request['candidates']));
        $this->pick(self::A, $a125);
        // A125 が準備場を全部整備する（A111 も）。A101 は準備場を離れたので出ない（Q374）
        $this->pick(self::A, $a125, $a101, $crew, $a111);

        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Dock, $this->zoneOf($a101));
        self::assertSame(0, $this->cards->count(Zone::Prep, self::A));
        self::assertSame([], $this->globals->returnRecords()['late'], '整備した A111 は記録されず発動しない（Q436）');
    }

    public function testAnEffectResolvedFirstCanStillBeUsedAndTheOtherPlayerKeepsWaitingNothingQ374(): void
    {
        $this->newGame();
        $a125 = $this->prep(self::A, CardKey::EagerConveyor, 1);
        $a101 = $this->prep(self::A, CardKey::FundaCrane, 2);
        $crew = $this->prep(self::A, CardKey::Crew, 3);
        $this->start();

        $this->pick(self::A, $a101); // A101 を先に解決する
        self::assertTrue($this->waiting(self::A));
        $this->pick(self::A, $crew);
        self::assertSame(Zone::Dock, $this->zoneOf($crew));
        $this->pick(self::A, $a101); // A125 は準備場の A101 も整備できる
        self::assertSame(Zone::Dock, $this->zoneOf($a101));
        self::assertSame(Zone::Prep, $this->zoneOf($a125), 'A125 自身は準備場に残る');
    }

    public function testPriorityOneReturnEffectsLeftInTheRigAreRecordedWithoutBeingResolvedQ436(): void
    {
        $this->newGame();
        $a111 = $this->prep(self::A, CardKey::MissionarysLastLetter, 1);
        $a148 = $this->prep(self::B, CardKey::VoidArmillary, 1);
        $failed = $this->prep(self::B, CardKey::MissionarysLastLetter, 2, true);
        $this->start();

        self::assertTrue($this->reachedAmulet());
        $late = $this->globals->returnRecords()['late'];
        self::assertEqualsCanonicalizing(
            [[self::A, $a111->id], [self::B, $a148->id]],
            array_map(static fn(array $r): array => [$r['player_id'], $r['card_id']], $late),
            '準備場に残った A111・A148 だけ（横向きの準備失敗は発動しない）',
        );
        self::assertNotContains($failed->id, array_column($late, 'card_id'));
        self::assertSame(Zone::Prep, $this->zoneOf($a111), '記録するだけで解決しない');
    }

    // ================= A149 =================

    public function testA149KeepsUpToThreeDockCardsIncludingThoseDockedThisReturnAndTheShuffleLeavesThemQ452(): void
    {
        $this->newGame();
        $a149 = $this->prep(self::A, CardKey::TombstoneOfFate, 1);
        $badge = $this->prep(self::A, CardKey::EverWatchingSkylight, 2);
        $oldUpright = $this->docked(CardKey::Crew, self::A, 1);
        $oldSideways = $this->docked(CardKey::Flag, self::A, 2, true);
        $mixedUpright = $this->docked(CardKey::StarterShip, self::A, 3);
        $this->start();

        $request = $this->request(self::A);
        self::assertSame('returnNext', $request['prompt'], 'A149 の候補は、帰還整備が先に済んでいるかで変わる');
        $this->pick(self::A, $badge); // 帰還整備を先に
        $request = $this->request(self::A);
        self::assertSame('dockKeep', $request['prompt']);
        self::assertSame(3, $request['max']);
        self::assertSame(0, $request['min']);
        self::assertContains($badge->id, self::idsOf($request['candidates']), 'この帰還フェイズに整備したカードも選べる');
        $this->pick(self::A, $oldUpright, $oldSideways, $badge);

        self::assertTrue($this->reachedAmulet());
        self::assertSame([self::A => [$oldUpright->id, $oldSideways->id, $badge->id]], $this->globals->returnRecords()['keep']);
        self::assertSame(Zone::Dock, $this->zoneOf($oldUpright), '選んだだけでは動かさない');

        $notes = $this->game->returnPhase->shuffle([self::A, self::B, self::AI]);
        self::assertSame(Zone::Dock, $this->zoneOf($oldUpright), '縦のまま混ぜない');
        self::assertFalse($this->cards->get($oldUpright->id)->sideways);
        self::assertTrue($this->cards->get($oldSideways->id)->sideways, '横は縦にならない');
        self::assertTrue($this->cards->get($badge->id)->sideways);
        self::assertSame(Zone::Deck, $this->cards->findByCardNo(CardKey::StarterShip->typeId())[0]->zone, '選ばれなかった縦は山札へ（ID は付け替わる）');
        self::assertSame(Zone::Deck, $this->cards->findByCardNo(CardKey::TombstoneOfFate->typeId())[0]->zone);
        self::assertSame([], $this->globals->returnRecords()['keep']);
        self::assertNotEmpty($notes);
    }

    public function testA149OfAnAiKeepsNothing(): void
    {
        $this->newGame();
        $this->prep(self::AI, CardKey::TombstoneOfFate, 1);
        $this->docked(CardKey::Crew, self::AI, 1);
        $this->start();

        self::assertTrue($this->reachedAmulet());
        self::assertSame([], $this->globals->returnRecords()['keep'][self::AI] ?? []);
    }

    // ================= 山札の作り直し（順 4） =================

    public function testShuffleMixesUprightDockCardsThenStandsSidewaysOnesUpAndReportsFromDock(): void
    {
        $this->newGame();
        $upright = $this->docked(CardKey::Crew, self::A, 1);
        $sideways = $this->docked(CardKey::Flag, self::A, 2, true);
        $prep = $this->prep(self::A, CardKey::LocalMap, 1);
        $otherUpright = $this->docked(CardKey::StarterShip, self::B, 1);
        $this->globals->setAbyss(true);

        $notes = $this->game->returnPhase->shuffle([self::A, self::B]);

        self::assertSame(Zone::Dock, $this->zoneOf($sideways));
        self::assertSame(Zone::Deck, $this->cards->findByCardNo(CardKey::Crew->typeId())[0]->zone);
        self::assertFalse($this->cards->get($sideways->id)->sideways, '混ぜた後、横が縦になる');
        self::assertSame(2, $this->cards->count(Zone::Deck, self::A), '縦の整備場のカードと準備場のカードが山札へ');
        self::assertSame(1, $this->cards->count(Zone::Dock, self::A));
        self::assertSame(Zone::Deck, $this->cards->findByCardNo(CardKey::StarterShip->typeId())[0]->zone);
        $gathered = array_values(array_filter($notes, static fn($n): bool => $n->name === 'cardsGatheredToDecks'))[0];
        self::assertSame([self::A => [$upright->id], self::B => [$otherUpright->id]], $gathered->args['fromDock']);
        self::assertSame([self::A => [$prep->id], self::B => []], $gathered->args['gathered']);
        $turned = array_values(array_filter($notes, static fn($n): bool => $n->name === 'dockTurned'));
        self::assertCount(1, $turned);
        self::assertSame('return', $turned[0]->args['reason']);
        self::assertSame([['id' => $sideways->id, 'sideways' => false]], $turned[0]->args['cards']);
        self::assertContains('countersUpdate', array_map(static fn($n): string => $n->name, $notes));
    }

    public function testShuffleOfAGameWithoutAbyssHasNoFromDockArgument(): void
    {
        $this->newGame(false);
        $this->prep(self::A, CardKey::Crew, 1);
        $notes = $this->game->returnPhase->shuffle([self::A, self::B]);

        self::assertSame(['gathered', 'counts'], array_keys($notes[0]->args));
        self::assertCount(1, array_filter($notes, static fn($n): bool => $n->name === 'cardsGatheredToDecks'));
        self::assertNotContains('dockTurned', array_map(static fn($n): string => $n->name, $notes));
    }

    public function testDockCardsCountAsTheDeckInTheFinalRoundFameQ312(): void
    {
        $this->newGame();
        $dock = $this->docked(CardKey::Crew, self::A, 1, true);
        $this->mk(CardKey::Flag, Zone::Deck, self::A, 1);

        $nos = (new FameTotals($this->cards, $this->globals))->deckCardNos(self::A);
        self::assertContains($dock->cardNo, $nos);
        self::assertCount(2, $nos);
    }

    // ================= 整備時の入れ子・再読み込み =================

    public function testDockTimeEffectRunsRightAfterTheReturnDockAndThenTheReturnContinues(): void
    {
        $this->newGame();
        $a125 = $this->prep(self::A, CardKey::EagerConveyor, 1);
        $a114 = $this->prep(self::A, CardKey::WeaversTear, 2, true); // 横向きでも整備時は発動する（Q453）
        $row = $this->mk(CardKey::LocalMap, Zone::Row, 2, 0); // コスト 2 の列のカード
        $this->start();

        $this->pick(self::A, $a114);
        // A114 の整備時（コスト 4 以下を 1 枚獲得して山札の上に置く）の選択
        self::assertTrue($this->waiting(self::A));
        $request = $this->request(self::A);
        self::assertContains($row->id, self::idsOf($request['candidates']));
        $this->pick(self::A, $row);

        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Deck, $this->zoneOf($row), '獲得して山札の上へ');
        self::assertSame(Zone::Dock, $this->zoneOf($a114));
        self::assertSame(Zone::Prep, $this->zoneOf($a125));
    }

    public function testReloadingWhileWaitingKeepsTheRequestAndTheRows(): void
    {
        $this->newGame();
        $this->prep(self::A, CardKey::FundaCrane, 1);
        $crew = $this->prep(self::A, CardKey::Crew, 2);
        $this->prep(self::A, CardKey::EverWatchingSkylight, 3);
        $this->start();
        self::assertSame('returnNext', $this->request(self::A)['prompt']);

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
        $active = $this->game->gamestate->activePlayers;
        $this->adopt($game);
        $game->gamestate->start(StateId::EFFECT_CHOICE);
        $game->gamestate->activePlayers = $active;

        self::assertSame('returnNext', $this->request(self::A)['prompt']);
        $this->zombie(self::A); // 既定の順（先頭から）で A101 の要求が出る
        self::assertTrue($this->waiting(self::A));
        self::assertSame('rigDock', $this->request(self::A)['prompt']);
        $this->zombie(self::A); // 0 枚。残りの帰還整備は強制なので行う
        self::assertTrue($this->reachedAmulet());
        self::assertSame(Zone::Prep, $this->zoneOf($crew));
    }
}
