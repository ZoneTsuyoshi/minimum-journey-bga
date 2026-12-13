<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\AiRepository;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\ExploreStepResult;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\SeededRandom;

/**
 * 2 人用の AI の探査と獲得（仕様書 020 I-32。裁定 Q635・Q636・Q637）を、実 DB で動かす。
 * AI は状態 70 の中で ExplorePhase::aiTurn が動かす。ここでは状態クラスを介さず、その結果（遷移と通知）を確かめる。
 */
final class AiExplorePhaseTest extends DatabaseTestCase
{
    private const HUMANS = [2310001, 2310002];
    private const AI = AiSeat::ID;

    /** @var list<int> */
    private array $seats = [];
    private ExplorePhase $phase;

    protected function setUp(): void
    {
        parent::setUp();
        $ai = new AiRepository($this->db, static fn(): bool => true);
        $this->players = new PlayerValues($this->db);
        $this->addPlayers(self::HUMANS);
        $ai->create(AiSeat::NAME, '0000ff');
        $this->players->createSeats([AiSeat::ID]);
        $this->seats = [...self::HUMANS, self::AI];
        $rand = new SeededRandom(5);
        $this->cards = new CardRepository($this->db, $rand);
        (new GameSetup($this->cards, $this->globals, $rand))->run($this->seats);
        $this->globals->setRoundNo(2);
        $calculator = new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $this->seats);
        $this->phase = new ExplorePhase(
            $this->cards,
            $this->players,
            $this->globals,
            $calculator,
            static fn(int $id): string => $id === AiSeat::ID ? 'AI' : 'P' . $id,
        );
    }

    /**
     * 探査列を、効果のないカード（初期探査船）で作り直す。$slots は 段（探査コスト）=> スロット番号の一覧。
     *
     * @param array<int, list<int>> $slots
     * @return array<int, array<int, Card>> 段 => スロット番号 => カード
     */
    private function setRow(array $slots): array
    {
        foreach ($this->cards->list(Zone::Row) as $card) {
            $this->cards->move($card, Zone::Void, 0);
        }
        $made = [];
        foreach ($slots as $cost => $list) {
            foreach ($list as $slot) {
                $made[$cost][$slot] = $this->cards->create(CardKey::StarterShip->typeId(), 0, Zone::Row, $cost, $slot);
            }
        }
        return $made;
    }

    /**
     * 探査手番を AI の番にして、探査出力を固定する。
     */
    private function beginAiTurn(int $output): ExploreStepResult
    {
        $this->players->setExploreOutput(self::AI, $output);
        $this->globals->setExploreOrder([self::AI, ...self::HUMANS]);
        $this->globals->setExploreIndex(0);
        return $this->phase->beginTurn();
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
     * @return list<string>
     */
    private static function names(array $notifications): array
    {
        return array_map(static fn(Notification $n): string => $n->name, $notifications);
    }

    public function testQ637TheAiTakesAPlaceInTheExploreOrderByPrepCountAndNeverEntersTheStartActionState(): void
    {
        [$a, $b] = self::HUMANS;
        foreach ([[$a, 3], [$b, 2]] as [$id, $n]) {
            for ($i = 0; $i < $n; $i++) {
                $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, $id, $i);
            }
        }
        // AI の準備場は 1 枚だけ。手番の初めの行動を持つ広範囲レーダー（113）で、人なら状態 42 に入る場面
        $this->cards->create(CardKey::WideAreaRadar->typeId(), 0, Zone::Prep, self::AI, 0);

        $this->phase->start($this->seats);
        // 探査手番は準備枚数の少ない順で、AI も入る（Q637）: AI（1 枚）→ b（2 枚）→ a（3 枚）
        self::assertSame([self::AI, $b, $a], $this->globals->exploreOrder());

        $this->globals->setExploreIndex(0);
        $result = $this->phase->beginTurn();

        self::assertSame('aiTurn', $result->transition, 'AI は手番の初めの行動（42）に入らず、状態 70 へ');
        self::assertSame(self::AI, $result->playerId);
        self::assertTrue($this->phase->hasUsableOnExplore(self::AI), '人なら 42 に入る手番だった');
        $started = self::named($result->notifications, 'exploreTurnStarted');
        self::assertSame(self::AI, $started[0]->args['player_id'] ?? null);

        // 次の手番は人。通常どおり
        $this->globals->setExploreIndex(1);
        $next = $this->phase->beginTurn();
        self::assertSame('choose', $next->transition);
        self::assertSame($b, $next->playerId);
    }

    public function testQ635TheAiGainsTheRightmostCardOfTheHighestAffordableRowAndNamesItInN41First(): void
    {
        $row = $this->setRow([2 => [0, 3], 4 => [1], 6 => [4, 2, 7], 8 => [6, 5]]);
        // Unknown に届かない出力 9 → 獲得できる最も高い帯は 8。そのスロット番号が最小のカード（5）
        self::assertSame('aiTurn', $this->beginAiTurn(9)->transition);

        $result = $this->phase->aiTurn(self::AI);

        self::assertSame('acquired', $result->transition);
        $target = $row[8][5];
        self::assertSame(self::AI, $this->cards->get($target->id)->locationArg);
        self::assertSame(Zone::Acquired, $this->cards->get($target->id)->zone);

        $names = self::names($result->notifications);
        self::assertSame('aiTargetChosen', $names[0], 'N41 は cardAcquired の前');
        self::assertLessThan(array_search('cardAcquired', $names, true), array_search('aiTargetChosen', $names, true));
        $n41 = $result->notifications[0];
        self::assertNull($n41->to, '全員に送る');
        self::assertSame(self::AI, $n41->args['player_id']);
        self::assertSame('AI', $n41->args['player_name']);
        self::assertSame('row', $n41->args['reason']);
        self::assertSame(8, $n41->args['cost']);
        self::assertSame($target->id, $n41->args['card']['id']);

        $acquired = self::named($result->notifications, 'cardAcquired')[0];
        self::assertSame(self::AI, $acquired->args['player_id']);
        self::assertSame('row', $acquired->args['from']);
        self::assertSame(5, $acquired->args['slot']);
        self::assertSame(self::AI, $this->globals->exploreState()['player_id'] ?? null);
        self::assertSame(8, $this->globals->exploreState()['sum_cost'] ?? null);
        self::assertSame(1, $this->globals->exploreState()['explored'] ?? null);
    }

    public function testQ635TheAiPrefersUnknownAndTheGameEndsAtTheEndOfTheRoundG10(): void
    {
        $this->setRow([2 => [0], 8 => [0]]);
        self::assertFalse($this->globals->gameEndTriggered());
        $this->beginAiTurn(10);

        $result = $this->phase->aiTurn(self::AI);

        $unknown = $this->cards->get(self::named($result->notifications, 'cardAcquired')[0]->args['card']['id']);
        self::assertTrue($unknown->is(CardKey::Unknown));
        self::assertSame('unknown', $result->notifications[0]->args['reason']);
        self::assertSame(10, $result->notifications[0]->args['cost']);
        self::assertArrayNotHasKey('card', $result->notifications[0]->args, 'card は探査列のカードのときだけ');
        self::assertSame('acquired', $result->transition);
        // G-10: 人と同じ。AI の獲得でも終了の条件を満たし、そのラウンドは最後まで行う（その場では終了しない）
        self::assertTrue($this->globals->gameEndTriggered());
        self::assertSame(GlobalValues::END_UNKNOWN, $this->globals->endReason());
        $ended = self::named($result->notifications, 'gameEndTriggered');
        self::assertCount(1, $ended);
        self::assertSame(self::AI, $ended[0]->args['player_id']);
    }

    public function testQ635TheAiTakesTheTopOfTheSupplyPileWhenTheTierHasNoRowCardAndDoesNotRevealItInN41(): void
    {
        $this->setRow([2 => [0], 6 => [1]]);
        $top = $this->cards->create(CardKey::StarterShip->typeId(), 0, Zone::ExploreDeck, 8, 1000);
        $this->beginAiTurn(8);

        $result = $this->phase->aiTurn(self::AI);

        self::assertSame('acquired', $result->transition);
        $n41 = $result->notifications[0];
        self::assertSame('aiTargetChosen', $n41->name);
        self::assertSame('deckTop', $n41->args['reason']);
        self::assertSame(8, $n41->args['cost']);
        self::assertArrayNotHasKey('card', $n41->args, '公開前のカードは載せない');
        self::assertStringNotContainsString((string) $top->id, json_encode($n41->args, JSON_THROW_ON_ERROR));
        self::assertSame(Zone::Acquired, $this->cards->get($top->id)->zone);
        $acquired = self::named($result->notifications, 'cardAcquired')[0];
        self::assertSame('deck', $acquired->args['from']);
        self::assertSame($top->id, $acquired->args['card']['id'], '公開は cardAcquired で行う');
    }

    public function testQ635TheAiPassesAutomaticallyWhenNothingIsAffordable(): void
    {
        $this->setRow([2 => [0], 4 => [1]]);
        $this->beginAiTurn(1);

        $result = $this->phase->aiTurn(self::AI);

        self::assertSame('passed', $result->transition);
        self::assertSame(['aiTargetChosen', 'explorePassed'], self::names($result->notifications));
        self::assertSame('none', $result->notifications[0]->args['reason']);
        self::assertNull($result->notifications[0]->args['cost']);
        self::assertTrue($result->notifications[1]->args['auto']);
        self::assertSame(self::AI, $result->notifications[1]->args['player_id']);
        self::assertSame(0, $this->cards->count(Zone::Acquired, self::AI));
    }

    public function testQ635ACardAnotherPlayerHasReservedIsSkipped(): void
    {
        $row = $this->setRow([8 => [2, 4, 6]]);
        // 人 A がレーザー照準器で、スロット 2 のカードを予約している（AI は獲得できない）
        $this->globals->setLockedCard(['card_id' => $row[8][2]->id, 'player_id' => self::HUMANS[0]]);
        $this->beginAiTurn(8);

        $result = $this->phase->aiTurn(self::AI);

        self::assertSame(Zone::Acquired, $this->cards->get($row[8][4]->id)->zone);
        self::assertSame(Zone::Row, $this->cards->get($row[8][2]->id)->zone);
        self::assertSame($row[8][4]->id, $result->notifications[0]->args['card']['id']);
    }

    public function testQ635TheAiOwnReservationDoesNotBlockIt(): void
    {
        $row = $this->setRow([8 => [2, 4]]);
        $this->globals->setLockedCard(['card_id' => $row[8][2]->id, 'player_id' => self::AI]);
        $this->beginAiTurn(8);

        $this->phase->aiTurn(self::AI);

        self::assertSame(Zone::Acquired, $this->cards->get($row[8][2]->id)->zone);
    }

    public function testQ635ExploreBansInTheAiPrepAreRespectedE8(): void
    {
        // 曇った宇宙望遠鏡（129）: 列のカードを探査できない。山札の上と Unknown は探査できる
        $this->cards->create(CardKey::CloudedTelescope->typeId(), 0, Zone::Prep, self::AI, 0);
        $this->setRow([2 => [0], 4 => [0]]);
        $top = $this->cards->create(CardKey::StarterShip->typeId(), 0, Zone::ExploreDeck, 4, 1000);
        $this->beginAiTurn(4);

        $result = $this->phase->aiTurn(self::AI);

        self::assertSame('deckTop', $result->notifications[0]->args['reason']);
        self::assertSame(4, $result->notifications[0]->args['cost']);
        self::assertSame(Zone::Acquired, $this->cards->get($top->id)->zone);
    }

    public function testQ635LowCostExploreBanMakesTheAiPassE8(): void
    {
        // 大振りエンジン（130）: 実効コスト 4 以下の探査場のカードを探査できない
        $this->cards->create(CardKey::BruteEngine->typeId(), 0, Zone::Prep, self::AI, 0);
        $this->setRow([2 => [0], 4 => [0]]);
        $this->beginAiTurn(4);

        self::assertSame('passed', $this->phase->aiTurn(self::AI)->transition);
    }

    public function testG10EmptyingTheFarthestPileEndsTheGameAtTheEndOfTheRoundEvenWhenTheAiDoesIt(): void
    {
        $this->setRow([2 => [0]]);
        foreach ($this->cards->list(Zone::ExploreDeck, 8) as $card) {
            $this->cards->move($card, Zone::Void, 0);
        }
        $this->cards->create(CardKey::StarterShip->typeId(), 0, Zone::ExploreDeck, 8, 1);
        $this->beginAiTurn(8);

        $result = $this->phase->aiTurn(self::AI);

        self::assertTrue($this->globals->gameEndTriggered());
        self::assertSame(GlobalValues::END_FARTHEST_PILE, $this->globals->endReason());
        self::assertCount(1, self::named($result->notifications, 'gameEndTriggered'));
    }

    public function testQ636TheAiDoesNotUseTheAdditionalExploreOfTheTowableContainerButAHumanMay(): void
    {
        $this->setRow([2 => [0, 1]]);
        $this->cards->create(CardKey::TowableContainer->typeId(), 0, Zone::Prep, self::AI, 0);
        $this->cards->create(CardKey::TowableContainer->typeId(), 0, Zone::Prep, self::HUMANS[0], 0);
        $this->players->setExploreOutput(self::HUMANS[0], 8);
        $this->globals->setExploreOrder([self::AI, self::HUMANS[0]]);
        $this->globals->setExploreIndex(0);
        $this->players->setExploreOutput(self::AI, 8);
        $this->phase->beginTurn();
        self::assertSame('acquired', $this->phase->aiTurn(self::AI)->transition);

        self::assertSame('done', $this->phase->afterAcquisitions(self::AI), 'AI は「もう 1 枚探査してよい」を使わない');

        // 同じ状況の人は、追加探査へ
        $this->globals->setExploreIndex(1);
        $this->phase->beginTurn();
        $this->phase->explore(self::HUMANS[0], ExplorePhase::SOURCE_ROW, $this->cards->list(Zone::Row, 2)[0]->id, 0);
        self::assertSame('additional', $this->phase->afterAcquisitions(self::HUMANS[0]));
    }

    public function testAcquiredCardWithoutAChoiceResolvesWithoutAnyHumanStateE12(): void
    {
        $this->setRow([]);
        // 先駆者の道標（143）: 選択のない獲得時の効果。AI でもそのまま働く
        $beacon = $this->cards->create(CardKey::PioneersBeacon->typeId(), 0, Zone::Row, 8, 0);
        $this->beginAiTurn(8);
        $this->phase->aiTurn(self::AI);
        self::assertSame($beacon->id, $this->phase->acquirePhase()->current()['card_id'] ?? null);

        $result = $this->phase->acquirePhase()->next();

        self::assertSame('finished', $result->transition);
        self::assertSame(self::AI, $this->globals->topAfterShuffle()[0]['player_id'] ?? null);
    }

    public function testColonyCampWithAnEmptyRigDoesNothingForTheAiE12(): void
    {
        $this->setRow([]);
        $this->cards->create(CardKey::ColonyCamp->typeId(), 0, Zone::Row, 8, 0);
        $this->beginAiTurn(8);
        $this->phase->aiTurn(self::AI);

        self::assertSame('finished', $this->phase->acquirePhase()->next()->transition);
    }

    public function testCard107AForcedChoiceForTheAiIsResolvedInPlaceWithoutAHumanStateQ636(): void
    {
        $this->setRow([]);
        $this->cards->create(CardKey::ColonyCamp->typeId(), 0, Zone::Row, 8, 0);
        $only = $this->cards->create(CardKey::Crew->typeId(), 0, Zone::Prep, self::AI, 0);
        $this->beginAiTurn(8);
        $this->phase->aiTurn(self::AI);

        $result = $this->phase->acquirePhase()->next();

        self::assertSame('finished', $result->transition, 'AI は 45 に入らず、その場で解決して続ける');
        self::assertNull($result->playerId, 'AI はアクティブにならない');
        self::assertSame(Zone::Void, $this->cards->get($only->id)->zone, '準備場の最後に準備したカードを除外場へ');
        self::assertSame('cardsRemoved', self::names($result->notifications)[0]);
    }
}
