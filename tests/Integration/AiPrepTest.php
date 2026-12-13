<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiDice;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\AiRepository;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\PrepPhase;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use Bga\Games\MinimumJourney\Stats\StatsRecorder;
use MinimumJourneyTests\Support\ArrayStatStore;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\SeededRandom;

/**
 * 2 人用ルールの AI の準備（仕様書 020 I-31）。人 2 人と AI の席で、準備フェイズ（状態 20〜24）を実 DB で動かす。
 * 期待値は裁定 Q634（ダイス・「1 人だけドロー」は AI も数える）と仕様書 020 §3-2 から導く。
 */
final class AiPrepTest extends DatabaseTestCase
{
    private const A = 2310001;
    private const B = 2310002;
    private const AI = AiSeat::ID;

    /** @var list<int> */
    private array $seats = [];
    private PrepPhase $phase;
    /** @var list<int> 次に出るダイスの目 */
    private array $dice = [];
    private int $rolls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $ai = new AiRepository($this->db, static fn(): bool => true);
        $this->players = new PlayerValues($this->db);
        $this->addPlayers([self::A, self::B]);
        $ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);
        $this->seats = [self::A, self::B, self::AI];
        $rand = new SeededRandom(3);
        $this->cards = new CardRepository($this->db, $rand);
        (new GameSetup($this->cards, $this->globals, $rand))->run($this->seats);
        $this->globals->setRoundNo(1);
        $this->phase = $this->phase(function (int $min, int $max): int {
            $this->rolls++;
            self::assertSame([1, 6], [$min, $max]);
            $die = array_shift($this->dice);
            self::assertNotNull($die, 'ダイスを振る回ではないのに乱数が呼ばれた');
            return $die;
        });
    }

    private function phase(callable $rand): PrepPhase
    {
        return new PrepPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id, null, $rand);
    }

    /** AI の準備場を $n 枚にする（山札の上から。山札は 4 枚） */
    private function aiRig(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->cards->drawTopToPrep(self::AI);
        }
    }

    /**
     * 20 → 21 → 22（→ 23）→ 24 を回す。$choices に無い人の選択者は 'stop'。
     *
     * @param array<int, string> $choices
     * @return array{transition: string, notifications: list<Notification>, lockTransition: string}
     */
    private function runStep(array $choices = [], string $late = 'stop'): array
    {
        $all = [];
        $begin = $this->phase->begin($this->seats);
        array_push($all, ...$begin->notifications);
        foreach ($this->globals->prepSelectors() as $playerId) {
            $this->phase->select($playerId, PrepChoice::from($choices[$playerId] ?? 'stop'));
        }
        $lock = $this->phase->lock($this->seats);
        array_push($all, ...$lock->notifications);
        if ($lock->transition === 'lateChoice') {
            $latePlayer = $this->globals->prepLatePlayer();
            self::assertNotNull($latePlayer);
            $this->phase->selectLate($latePlayer, PrepChoice::from($late));
        }
        $reveal = $this->phase->reveal($this->seats);
        array_push($all, ...$reveal->notifications);
        return ['transition' => (string) $reveal->transition, 'notifications' => $all, 'lockTransition' => (string) $lock->transition];
    }

    /**
     * @param list<Notification> $notifications
     * @return list<Notification>
     */
    private static function named(array $notifications, string $name): array
    {
        return array_values(array_filter($notifications, static fn(Notification $n): bool => $n->name === $name));
    }

    /**
     * @param list<Notification> $notifications
     * @return list<int> 公開された選択のプレイヤー ID（通知の順）
     */
    private static function revealedOrder(array $notifications): array
    {
        return array_map(static fn(Notification $n): int => (int) $n->args['player_id'], self::named($notifications, 'choiceRevealed'));
    }

    public function testAiIsNeverASelectorAndDoesNotNeedAHumanChoice(): void
    {
        $this->phase->begin($this->seats);
        self::assertSame([self::A, self::B], $this->globals->prepSelectors());
        self::assertNull($this->players->prepChoice(self::AI), '開示までは AI の選択は決まらない');
    }

    public function testQ634AiDrawsWhenTheDieIsGreaterThanItsRigSize(): void
    {
        // AI の準備場 0 枚 → 出目が何でもドロー。人 2 人はストップ → AI だけがドロー（Q634: AI の準備失敗）
        $this->dice = [1];
        $step = $this->runStep();

        self::assertSame(1, $this->rolls);
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::AI));
        self::assertSame('soloDraw', $step['transition']);
        self::assertTrue($this->players->isHalved(self::AI), 'Q634: 人 2 人がストップして AI だけがドローしたら AI の準備は失敗');
        self::assertSame(1, $this->cards->count(Zone::Prep, self::AI));
        $card = $this->cards->list(Zone::Prep, self::AI)[0];
        self::assertTrue($card->sideways);
        self::assertFalse($this->players->isHalved(self::A));
        self::assertFalse($this->players->isHalved(self::B));
        self::assertSame(1, $this->cards->count(Zone::Prep, self::AI), '準備枚数には数える');
    }

    public function testQ634AiStopsWhenTheDieIsNotGreaterThanItsRigSize(): void
    {
        $this->aiRig(2);
        $this->dice = [2];
        $step = $this->runStep();

        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::AI));
        self::assertSame('allStop', $step['transition']);
        self::assertTrue($this->players->prepFinished(self::AI));
        self::assertFalse($this->players->isHalved(self::AI));
    }

    public function testQ634AiDrawsWhenTheDieIsOneMoreThanItsRigSize(): void
    {
        $this->aiRig(2);
        $this->dice = [3];
        $step = $this->runStep();

        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::AI));
        self::assertSame('soloDraw', $step['transition']);
    }

    public function testQ634AiAlwaysStopsWithSixOrMoreCards(): void
    {
        $this->aiRig(4);
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, self::AI, 10);
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, self::AI, 11);
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Deck, self::AI, 0);
        $this->dice = [6];
        $step = $this->runStep();

        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::AI), '6 枚以上は必ずストップ');
        self::assertSame('allStop', $step['transition']);
    }

    public function testQ634LoneHumanDrawerBustsWhenTheAiStops(): void
    {
        // AI がストップ（出目 2 ≦ 準備枚数 2）して人 1 人（A）だけがドロー → その人の準備失敗
        $this->aiRig(2);
        $this->dice = [2];
        $step = $this->runStep([self::A => 'draw']);

        self::assertSame('soloDraw', $step['transition']);
        self::assertTrue($this->players->isHalved(self::A));
        self::assertFalse($this->players->isHalved(self::AI));
        self::assertFalse($this->players->isHalved(self::B));
        $cards = $this->cards->list(Zone::Prep, self::A);
        self::assertCount(1, $cards);
        self::assertTrue($cards[0]->sideways);
    }

    public function testQ634AiAndOneHumanDrawingIsNotSolo(): void
    {
        $this->aiRig(1);
        $this->dice = [5];
        $step = $this->runStep([self::B => 'draw']);

        self::assertSame('resolve', $step['transition'], 'AI と人 1 人の 2 人がドローなら通常の解決');
        self::assertFalse($this->players->isHalved(self::AI));
        self::assertFalse($this->players->isHalved(self::B));
        // ストップした A は裏向きで 1 枚引く（ドローが 1 人以上の回）
        self::assertSame(1, $this->cards->count(Zone::Facedown, self::A));
    }

    public function testRollUsesTheInjectedSeededRandom(): void
    {
        $this->phase = $this->phase(new SeededRandom(7));
        $expected = AiDice::roll(new SeededRandom(7));
        $step = $this->runStep();

        $roll = self::named($step['notifications'], 'aiDiceRolled')[0];
        self::assertSame($expected, $roll->args['die']);
        self::assertSame($expected, $this->globals->aiLastRoll()['die'] ?? null);
    }

    public function testNoRollWhenAiIsForcedToDrawByTheMemoryAlbum(): void
    {
        // 128 思い出のアルバム: 強制が先。AI の準備場が 6 枚でも（ダイスなら必ずストップ）ドロー
        $this->aiRig(4);
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, self::AI, 10);
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, self::AI, 11);
        $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Deck, self::AI, 0);
        $this->globals->setNextChoiceRecords([
            'forceDraw' => false,
            'restrictions' => [['player' => self::AI, 'mode' => GlobalValues::RESTRICT_DRAW_ONLY, 'priority' => 3, 'seq' => 1]],
            'late' => null,
        ]);
        $step = $this->runStep();

        self::assertSame(0, $this->rolls);
        self::assertSame([], self::named($step['notifications'], 'aiDiceRolled'));
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::AI));
        self::assertSame(
            ['memoryAlbum'],
            array_map(static fn(Notification $n): mixed => $n->args['reason'], self::named($step['notifications'], 'prepForced')),
        );
        self::assertNull($this->globals->aiLastRoll());
    }

    public function testNoRollWhenAiIsForcedToStopBySafetyDevice(): void
    {
        $this->globals->setNextChoiceRecords([
            'forceDraw' => false,
            'restrictions' => [['player' => self::AI, 'mode' => GlobalValues::RESTRICT_STOP_ONLY, 'priority' => 3, 'seq' => 1]],
            'late' => null,
        ]);
        $step = $this->runStep([self::A => 'draw']);

        self::assertSame(0, $this->rolls, '準備場 0 枚ならダイスはドローだが、強制のストップが先');
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::AI));
        self::assertSame('soloDraw', $step['transition']);
        self::assertTrue($this->players->isHalved(self::A));
    }

    public function testNoRollWhenTheBigBangSeedForcesEveryoneToDraw(): void
    {
        $this->aiRig(3);
        $this->globals->setNextChoiceRecords(['forceDraw' => true, 'restrictions' => [], 'late' => null]);
        $step = $this->runStep();

        self::assertSame(0, $this->rolls);
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::AI));
        self::assertSame('resolve', $step['transition']);
        self::assertSame([self::A, self::B, self::AI], self::revealedOrder($step['notifications']));
    }

    public function testNoRollWhenAiHasAlreadyStopped(): void
    {
        $this->players->setPrepFinished(self::AI, true);
        $this->aiRig(1);
        $this->dice = [6];
        $step = $this->runStep([self::A => 'draw']);

        self::assertSame(0, $this->rolls);
        self::assertNull($this->players->prepChoice(self::AI));
        self::assertTrue($this->players->prepFinished(self::AI), '準備終了のまま');
        self::assertSame([self::A, self::B], self::revealedOrder($step['notifications']));
        self::assertSame('soloDraw', $step['transition'], '準備終了の AI は「1 人だけドロー」の数に入らない（ドローしない）');
    }

    public function testNoRollWhenAiDeckIsEmpty(): void
    {
        $this->aiRig(4);
        $this->dice = [6];
        $step = $this->runStep();

        self::assertSame(0, $this->rolls);
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::AI));
        self::assertSame(['emptyDeck'], array_map(static fn(Notification $n): mixed => $n->args['reason'], self::named($step['notifications'], 'prepForced')));
        self::assertSame([], self::named($step['notifications'], 'aiDiceRolled'));
    }

    public function testTimeStopperHumanChoosesBeforeTheAiRolls(): void
    {
        // 150 時間停止装置: 後選びの人（B）が選んだ後に AI のダイス（未確定 No.5 (a)）
        $this->globals->setNextChoiceRecords(['forceDraw' => false, 'restrictions' => [], 'late' => self::B]);
        $this->dice = [4];

        $begin = $this->phase->begin($this->seats);
        self::assertSame('needChoice', $begin->transition);
        self::assertSame([self::A], $this->globals->prepSelectors(), '選択者は人だけ（後選びの B と AI は入らない）');
        $this->phase->select(self::A, PrepChoice::Stop);
        $lock = $this->phase->lock($this->seats);
        self::assertSame('lateChoice', $lock->transition);
        self::assertSame(0, $this->rolls, '後選びの人が選ぶ前には振らない');
        self::assertSame([self::A], self::revealedOrder($lock->notifications));

        $this->phase->selectLate(self::B, PrepChoice::Stop);
        self::assertSame(0, $this->rolls, '後選びの人が選んでも、振るのは開示（24）の中');
        $reveal = $this->phase->reveal($this->seats);

        self::assertSame(1, $this->rolls);
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::AI));
        self::assertSame([self::B, self::AI], self::revealedOrder($reveal->notifications), 'B と AI の分をこの開示で送る');
        $names = array_map(static fn(Notification $n): string => $n->name, $reveal->notifications);
        self::assertLessThan(array_search('choiceRevealed', $names, true), array_search('aiDiceRolled', $names, true));
    }

    public function testTimeStopperRecordOnTheAiIsIgnored(): void
    {
        // 150 は AI には効かない（AI の選択はもともと人の後）。AI は後選びにならず、通常どおり開示でダイス
        $this->globals->setNextChoiceRecords(['forceDraw' => false, 'restrictions' => [], 'late' => self::AI]);
        $this->dice = [2];
        $step = $this->runStep();

        self::assertSame('reveal', $step['lockTransition']);
        self::assertNull($this->globals->prepLatePlayer());
        self::assertSame(1, $this->rolls);
        self::assertSame(PrepChoice::Draw, $this->players->prepChoice(self::AI));
    }

    public function testAiDiceNotification(): void
    {
        $this->aiRig(2);
        $this->dice = [5];
        $step = $this->runStep();

        $rolls = self::named($step['notifications'], 'aiDiceRolled');
        self::assertCount(1, $rolls);
        $n = $rolls[0];
        self::assertNull($n->to, '全員に送る');
        self::assertSame('${player_name} rolls ${die} (${prep_count} cards in rig): ${choice_label}', $n->message);
        self::assertSame(self::AI, $n->args['player_id']);
        self::assertSame('P' . self::AI, $n->args['player_name']);
        self::assertSame(5, $n->args['die']);
        self::assertSame(2, $n->args['prep_count']);
        self::assertSame('draw', $n->args['choice']);
        self::assertSame('Draw', $n->args['choice_label']);
        self::assertSame(['choice_label'], $n->args['i18n']);
        // AI の選択も、人と同じ choiceRevealed で全員に公開される
        $revealed = array_values(array_filter(
            self::named($step['notifications'], 'choiceRevealed'),
            static fn(Notification $m): bool => $m->args['player_id'] === self::AI,
        ));
        self::assertCount(1, $revealed);
        self::assertSame('draw', $revealed[0]->args['choice']);
        self::assertNull($revealed[0]->args['reason']);
        // AI に個人あての通知（prepMarked・prepChoiceRecorded）は作らない
        foreach ($step['notifications'] as $m) {
            self::assertNotSame(self::AI, $m->to);
        }
        self::assertSame([], array_filter(
            self::named($step['notifications'], 'prepMarked'),
            static fn(Notification $m): bool => $m->args['player_id'] === self::AI,
        ));
    }

    public function testLastRollIsKeptAcrossStepsAndRestoredFromGlobals(): void
    {
        self::assertNull($this->globals->aiLastRoll());
        $this->aiRig(2);
        $this->dice = [2];
        $this->runStep();
        self::assertSame(['die' => 2, 'prep_count' => 2, 'choice' => 'stop'], $this->globals->aiLastRoll());

        // 再読み込み: 同じ保存場所から別のインスタンスで読める
        $reloaded = new GlobalValues($this->rawGlobals);
        self::assertSame(['die' => 2, 'prep_count' => 2, 'choice' => 'stop'], $reloaded->aiLastRoll());

        // 次の準備選択で AI が準備終了済みなら、直前の出目がそのまま残る
        $this->dice = [6];
        $this->runStep();
        self::assertSame(2, $this->globals->aiLastRoll()['die'] ?? null);
        self::assertSame(1, $this->rolls);
    }

    public function testSoloDrawRoundsCountsAnAiSoloDraw(): void
    {
        $store = new ArrayStatStore();
        $recorder = new StatsRecorder($store);
        $recorder->init();
        $this->dice = [1];
        $step = $this->runStep();
        $recorder->recordPrepReveal($step['transition'], $step['notifications']);
        $recorder->recordNotifications($step['notifications'], 1);

        self::assertSame(1, $store->table['solo_draw_rounds']);
        self::assertSame(1, $store->table['prep_steps']);
    }

    public function testThreePlayersNeverTouchTheDice(): void
    {
        $this->db->execute('DELETE FROM `player`');
        $this->db->execute('DELETE FROM `seat_values`');
        $this->db->execute('DELETE FROM `card`');
        $ids = [self::A, self::B, 2310003];
        $this->addPlayers($ids);
        $this->players = new PlayerValues($this->db);
        (new GameSetup($this->cards, $this->globals, $this->rand))->run($ids, null);
        $this->phase = $this->phase(static function (int $min, int $max): int {
            throw new \LogicException('3 人のゲームでダイスの乱数を使った');
        });
        $this->seats = $ids;

        $step = $this->runStep([self::A => 'draw', self::B => 'draw']);

        self::assertSame('resolve', $step['transition']);
        self::assertSame([], self::named($step['notifications'], 'aiDiceRolled'));
        self::assertNull($this->globals->aiLastRoll());
    }
}
