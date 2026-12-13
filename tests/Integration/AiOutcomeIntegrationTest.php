<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\AiRepository;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\AiOutcome;
use Bga\Games\MinimumJourney\Flow\FameTotals;
use Bga\Games\MinimumJourney\Flow\FinalScoringResult;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\ReturnPhase;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use Bga\Games\MinimumJourney\Stats\StatsRecorder;
use MinimumJourneyTests\Support\ArrayStatStore;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * 2 人用ルールの終了と結果（仕様書 020 I-34。Q633: 2 人とも AI より名声が少なければ 2 人とも負け。AI と同点は負けではない）。
 * 期待値は裁定と仕様書（§3-7・§7-3）から導く。各席の初期デッキは国旗 3 + 乗組員 2 + 2 + 初期探査船 1 = 名声 8、
 * お守りの持ち主は +1（STANDARD のお守りの名声）、未確認帯域の獲得は +10。
 */
final class AiOutcomeIntegrationTest extends DatabaseTestCase
{
    private const A = 2340001;
    private const B = 2340002;
    private const AI = AiSeat::ID;

    private AiRepository $ai;
    private ReturnPhase $phase;

    /** @var list<int> */
    private array $seats = [self::A, self::B, self::AI];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ai = new AiRepository($this->db, static fn(): bool => true);
        $this->players = new PlayerValues($this->db);
        $this->addPlayers([self::A, self::B]);
        $this->ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);
        (new GameSetup($this->cards, $this->globals, $this->rand))->run($this->seats);
        $this->phase = new ReturnPhase(
            $this->cards,
            $this->players,
            $this->globals,
            static fn(int $id): string => $id === self::AI ? 'AI' : 'P' . $id,
        );
        $this->globals->setRoundNo(1);
        // 初期のお守りは人が持つ。テストごとに持ち主を決め直す
    }

    private function giveCharm(int $holder): void
    {
        $this->cards->move($this->cards->list(Zone::Amulet)[0], Zone::Amulet, $holder, 0);
    }

    private function giveUnknown(int $playerId): void
    {
        $this->cards->moveToAcquired($this->cards->list(Zone::Unknown)[0], $playerId);
        $this->globals->setUnknownAcquirer($playerId);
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
     * 状態 60（FinalScoring）が保存する値を、BGA の player と playerextra の代わりに配列で返す。
     *
     * @return array<int, array{int, int}>
     */
    private function persist(FinalScoringResult $result): array
    {
        $stored = $result->storedScores();
        foreach ($stored as $playerId => [$score, $aux]) {
            if (AiSeat::isAi($playerId)) {
                $this->ai->setScore($score, $aux);
            }
        }
        return $stored;
    }

    public function testBothLoseWhenBothHumansScoreLessThanTheAiQ633(): void
    {
        $this->giveCharm(self::A);
        $this->giveUnknown(self::AI); // AI 18、A 9、B 8

        $result = $this->phase->finalScoring($this->seats);

        self::assertSame(18, $result->scores[self::AI]->fame());
        self::assertSame(9, $result->scores[self::A]->fame());
        self::assertSame(8, $result->scores[self::B]->fame());
        self::assertTrue($result->bothLost);
        $stored = $this->persist($result);
        self::assertSame([0, 0], $stored[self::A], 'R-A: 同順位にする');
        self::assertSame([0, 0], $stored[self::B]);
        self::assertSame([18, $result->scores[self::AI]->aux], $stored[self::AI], 'AI は実際の値');
        self::assertSame(18, $this->ai->view()['score'] ?? null);
        self::assertSame($result->scores[self::AI]->aux, (int) $this->db->value('SELECT `player_score_aux` FROM `playerextra`'));
    }

    public function testTieWithTheAiIsNotALossQ633(): void
    {
        $this->giveCharm(self::B);
        $this->giveUnknown(self::A); // A 18、AI 8、B 9 … AI を A と同点にする: AI にも +10
        $this->cards->create(CardKey::Unknown->typeId(), 0, Zone::Acquired, self::AI); // AI 18（A と同点）

        $result = $this->phase->finalScoring($this->seats);

        self::assertSame(18, $result->scores[self::A]->fame());
        self::assertSame(18, $result->scores[self::AI]->fame());
        self::assertSame(9, $result->scores[self::B]->fame());
        self::assertFalse($result->bothLost, '片方が AI と同点なら負けではない');
        $stored = $this->persist($result);
        self::assertSame([18, $result->scores[self::A]->aux], $stored[self::A], '通常の値');
        self::assertSame([9, $result->scores[self::B]->aux], $stored[self::B]);
    }

    public function testOneHumanBeatsTheAiAndTheOtherLoses(): void
    {
        $this->giveUnknown(self::A); // A 18 または 19（お守りの持ち主は初期のまま）、AI 8
        $result = $this->phase->finalScoring($this->seats);

        self::assertFalse($result->bothLost);
        self::assertGreaterThan($result->scores[self::AI]->fame(), $result->scores[self::A]->fame());
        $stored = $this->persist($result);
        self::assertSame($result->scores[self::A]->fame(), $stored[self::A][0]);
        self::assertSame($result->scores[self::B]->fame(), $stored[self::B][0]);
        self::assertGreaterThan($stored[self::B][1], $stored[self::A][1], '人どうしは同点処理で上位が付く');
    }

    public function testBothHumansBeatTheAi(): void
    {
        $this->giveCharm(self::A);
        $this->cards->create(CardKey::Unknown->typeId(), 0, Zone::Acquired, self::A);
        $this->cards->create(CardKey::Unknown->typeId(), 0, Zone::Acquired, self::B);

        $result = $this->phase->finalScoring($this->seats);

        self::assertFalse($result->bothLost);
        self::assertSame(19, $result->scores[self::A]->fame());
        self::assertSame(18, $result->scores[self::B]->fame());
        self::assertSame(8, $result->scores[self::AI]->fame());
        $stored = $this->persist($result);
        self::assertSame(19, $stored[self::A][0]);
        self::assertSame(18, $stored[self::B][0]);
    }

    public function testAiAmuletFameCountsLikeAHumansD1(): void
    {
        // AI がお守りを持つと名声 +1。人 2 人が 8 のとき、お守りがなければ AI も 8 で同点（負けではない）、あれば AI 9 で 2 人とも負け
        $this->giveCharm(self::AI);
        $result = $this->phase->finalScoring($this->seats);

        self::assertSame(1, $result->scores[self::AI]->amuletFame);
        self::assertSame(9, $result->scores[self::AI]->fame());
        self::assertSame(8, $result->scores[self::A]->fame());
        self::assertSame(8, $result->scores[self::B]->fame());
        self::assertTrue($result->bothLost);

        $this->giveCharm(self::A);
        $without = $this->phase->finalScoring($this->seats);
        self::assertSame(8, $without->scores[self::AI]->fame());
        self::assertFalse($without->bothLost, 'AI と同点の人がいる');
    }

    public function testTheAisUnknownIsNotUsedInTheTieBreakBetweenHumansNo14(): void
    {
        // AI だけが Unknown を獲得。人 2 人は同じ名声・同じシンボル枚数なので、同点処理の値も同じ（AI の獲得が混ざらない）
        $this->giveUnknown(self::AI);
        $this->giveCharm(self::A);
        $this->cards->create(CardKey::Unknown->typeId(), 0, Zone::Acquired, self::B); // B にも 10 点。ただし未確認帯域の獲得者は AI

        $result = $this->phase->finalScoring($this->seats);

        self::assertTrue($result->scores[self::AI]->unknownAcquired);
        self::assertFalse($result->scores[self::A]->unknownAcquired);
        self::assertFalse($result->scores[self::B]->unknownAcquired);
        self::assertGreaterThan($result->scores[self::A]->aux, $result->scores[self::AI]->aux, 'AI 自身の値には入る');
        // A と B は名声が 1 違うだけで、同点処理の値（獲得者の旗とシンボル枚数）は同じ
        self::assertSame($result->scores[self::A]->aux, $result->scores[self::B]->aux);
        $notes = self::named($result->notifications, 'finalScore');
        self::assertSame([self::A, self::B, self::AI], array_map(static fn(Notification $n): int => $n->args['player_id'], $notes));
    }

    public function testAiOutcomeNotificationN42(): void
    {
        $this->giveCharm(self::A);
        $this->giveUnknown(self::AI);
        $lost = $this->phase->finalScoring($this->seats);

        $notes = self::named($lost->notifications, 'aiOutcome');
        self::assertCount(1, $notes);
        self::assertNull($notes[0]->to, '全員');
        self::assertSame(
            ['ai_fame' => 18, 'humans' => [['player_id' => self::A, 'fame' => 9], ['player_id' => self::B, 'fame' => 8]], 'both_lost' => true],
            $notes[0]->args,
        );
        $names = array_map(static fn(Notification $n): string => $n->name, $lost->notifications);
        self::assertSame('aiOutcome', $names[array_key_last($names)], 'finalScore の後');
        self::assertStringContainsString('Both players scored less than the AI', $notes[0]->message);

        $this->cards->create(CardKey::Unknown->typeId(), 0, Zone::Acquired, self::B);
        $won = $this->phase->finalScoring($this->seats);
        $args = self::named($won->notifications, 'aiOutcome')[0]->args;
        self::assertFalse($args['both_lost']);
        self::assertSame(18, $args['ai_fame']);
        self::assertSame(
            [['player_id' => self::A, 'fame' => 9], ['player_id' => self::B, 'fame' => 18]],
            $args['humans'],
        );
    }

    public function testFinalScoreNotificationsIncludeTheAiWithItsWholeDeck(): void
    {
        $result = $this->phase->finalScoring($this->seats);
        $notes = self::named($result->notifications, 'finalScore');
        self::assertCount(3, $notes);
        self::assertSame(self::AI, $notes[2]->args['player_id']);
        self::assertSame('AI', $notes[2]->args['player_name']);
        self::assertSame(8, $notes[2]->args['fame']);
        self::assertCount(4, $notes[2]->args['deck_cards']);
    }

    public function testReloadRestoresTheOutcomeAndTheRealFames(): void
    {
        // getAllDatas（Game）が使う部品: finalSummaries（FameTotals）と AiOutcome::summary は、N42 と同じ結果になる
        $this->giveCharm(self::A);
        $this->giveUnknown(self::AI);
        $result = $this->phase->finalScoring($this->seats);
        $this->persist($result);

        $summaries = (new FameTotals($this->cards, $this->globals))->tieBreakSummaries($this->seats);
        $restored = AiOutcome::summary(array_map(static fn(array $s): int => $s['fame'], $summaries));

        self::assertSame(self::named($result->notifications, 'aiOutcome')[0]->args, $restored);
        self::assertTrue($restored['both_lost']);
        self::assertSame(18, $summaries[self::AI]['fame']);
        self::assertTrue($summaries[self::AI]['unknown']);
        $decks = [];
        foreach ($this->seats as $id) {
            $decks[$id] = (new FameTotals($this->cards, $this->globals))->deckCards($id);
        }
        self::assertCount(5, $decks[self::AI], 'AI のデッキ（初期 4 枚 + Unknown）も復元できる');
        // 画面の players[-1].score は playerextra の実際の値
        self::assertSame(18, $this->ai->view()['score'] ?? null);
    }

    public function testStatsFor2PlayersAreRecordedFromTheNotifications(): void
    {
        $store = new ArrayStatStore();
        $stats = new StatsRecorder($store);
        $stats->init(true);
        $this->giveCharm(self::A);
        $this->giveUnknown(self::AI);
        $result = $this->phase->finalScoring($this->seats);

        $stats->recordNotifications($result->notifications, 5);
        $stats->recordCharmHolder(self::AI);

        self::assertSame(18, $store->table['ai_fame']);
        self::assertTrue($store->table['humans_lost_to_ai']);
        self::assertTrue($store->table['ai_unknown_acquired']);
        self::assertSame(1, $store->table['ai_charm_rounds']);
        self::assertArrayNotHasKey(self::AI, $store->player['deck_size_final'], 'AI にプレイヤー統計は付けない');
        self::assertSame(4, $store->player['deck_size_final'][self::A], '人のプレイヤー統計は通常どおり');
    }

    public function testThreePlayersHaveNoAiOutcome(): void
    {
        // 3〜4 人: seatOrder に AI がなければ、N42 も both_lost もなく、人の保存値は通常どおり
        $ids = [self::A, self::B, 2340003];
        $this->addPlayers([2340003]);
        $result = $this->phase->finalScoring($ids);
        self::assertNull($result->bothLost);
        self::assertSame([], self::named($result->notifications, 'aiOutcome'));
        foreach ($result->storedScores() as $id => [$score, $aux]) {
            self::assertSame([$result->scores[$id]->fame(), $result->scores[$id]->aux], [$score, $aux]);
        }
    }
}
