<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\GameFramework\UserException;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Flow\EffectRunner;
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
 * ドロー時の整備中の効果（A117・A123・A129・A152）と、同じ優先度の自分の効果を解決する順（R3。021 §6-2・§6-2c。I-44a2）。
 * 本物の `Game` と状態クラス（30 → 27・35 → 30）を、代用品の状態機械の上で動かす。準備のあとにカードをすべて消して必要なカードだけを置き、
 * グローバル値 abyss を true にして、状態 30 から始める。期待値は 021 §6-2・§9、裁定（Q 番号をテスト名に付けたもの）から導く。席順は人 3 人 [A, B, C]。
 */
final class AbyssDrawDockEffectsTest extends DatabaseTestCase
{
    private const A = 2442001;
    private const B = 2442002;
    private const C = 2442003;

    private Game $game;
    /** @var list<int> */
    private array $humans = [];
    /** @var list<int> 入ったら止める状態 */
    private array $stopAt = [];

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    // ---- 組み立て ----

    /**
     * @param list<int> $ids
     * @param list<int> $stopAt 入ったら止める状態の ID
     */
    private function newGame(array $ids = [self::A, self::B, self::C], array $stopAt = [StateId::EXPLORE_START, StateId::PREP_STEP_START]): void
    {
        $this->humans = $ids;
        $this->stopAt = $stopAt;
        // 拡張 = ABYSS、コスト 10 なし（setupNewGame が abyss・統計を準備する。I-46b）
        $options = [100 => 1, 101 => 1, 102 => 1, 103 => 2, 104 => 1];
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(7);
        Environment::reset($this->db, $options, $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'P' . $id];
        }
        $game->frameworkSetup($players, $options);
        $this->db->execute('DELETE FROM `card`');
        $game->globalValues->setRoundNo(2);
        $game->globalValues->setPhase(GlobalValues::PHASE_PREP);
        $this->adopt($game);
    }

    private function adopt(Game $game): void
    {
        $this->game = $game;
        $this->cards = $game->cards;
        $this->globals = $game->globalValues;
        $this->players = $game->playerValues;
        // 静的な関数にする（テストケースを握ると、Game と DB 接続が解放されず、次のテストのスキーマの作り直しが待たされる）
        $stopAt = &$this->stopAt;
        $game->gamestate->beforeEnter = static function ($state) use (&$stopAt): void {
            if (in_array($state->frameworkId(), $stopAt, true)) {
                throw new QueueEnded();
            }
        };
    }

    private function mk(CardKey $key, Zone $zone, int $arg, int $order = 0): Card
    {
        return $this->cards->create($key->typeId(), 0, $zone, $arg, $order);
    }

    /**
     * 山札を作る（先頭が一番上）。
     *
     * @param list<CardKey> $keys
     * @return list<Card> 上から順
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
     * @param list<int> $ids
     */
    private function fill(array $ids = [self::A, self::B, self::C]): void
    {
        foreach ($ids as $id) {
            $this->deck($id, [CardKey::Flag, CardKey::Crew, CardKey::Flag, CardKey::Crew, CardKey::Flag]);
        }
    }

    private function begin(int $stateId): void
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

    private function choose(int $playerId, string $choice): void
    {
        $this->act($playerId, 'actSelectPrep', ['choice' => $choice]);
    }

    /**
     * @return list<string>
     */
    private function names(int $from = 0): array
    {
        return array_column(array_slice($this->game->bga->notify->log, $from), 'name');
    }

    private function logCount(): int
    {
        return count($this->game->bga->notify->log);
    }

    private function zoneOf(Card $card): Zone
    {
        return $this->cards->get($card->id)->zone;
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

    /**
     * DB とグローバル値だけを残して、Game と状態機械を作り直す（再読み込み）。指定の状態から始め、アクティブな人を戻す。
     *
     * @param list<int> $active
     */
    private function reload(int $stateId, array $active): void
    {
        $store = new \ReflectionProperty($this->game->bga->globals, 'store');
        $values = $store->getValue($this->game->bga->globals);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $this->humans;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $store->setValue($game->bga->globals, $values);
        // 統計も引き継ぐ（作り直した Game の統計は未初期化）
        foreach ([[$this->game->bga->playerStats, $game->bga->playerStats], [$this->game->bga->tableStats, $game->bga->tableStats]] as [$old, $new]) {
            foreach ((new \ReflectionObject($old))->getProperties() as $property) {
                $property->setValue($new, $property->getValue($old));
            }
        }
        $this->adopt($game);
        $this->stopAt = [];
        $game->gamestate->start($stateId);
        $game->gamestate->activePlayers = $active;
    }

    /**
     * 準備の最初から、全員の選択を終えて 22 のあと（後選びがいれば 23）まで進める。
     *
     * @param array<int, string> $choices 人 → draw|stop（後選び以外）
     */
    private function startPrep(array $choices): void
    {
        $this->begin(StateId::PREP_STEP_START);
        foreach ($choices as $playerId => $choice) {
            $this->choose($playerId, $choice);
        }
    }

    // ---- 解決の組み立て ----

    /**
     * ドローしたカードを準備場に置いて、ドロー時の解決（30）から始める。
     *
     * @param array<int, Card> $drawn
     */
    private function resolve(array $drawn): void
    {
        $this->newStop();
        $this->game->drawResolver->enqueue($drawn);
        $this->begin(StateId::DRAW_RESOLVE);
    }

    private function newStop(): void
    {
        $this->stopAt = [StateId::PREP_STEP_START];
    }

    /**
     * @return array<string, mixed>
     */
    private function request(int $playerId): array
    {
        return $this->game->gamestate->args()['_private'][$playerId];
    }

    private function runner(): EffectRunner
    {
        return $this->game->explorePhase->acquirePhase()->effectRunner();
    }

    private function ready(): void
    {
        $this->newGame([self::A, self::B, self::C], [StateId::PREP_STEP_START]);
    }

    // ================= A117 パラレルサモンの書 =================

    public function testA117MakesTheDrawnCardsOnDrawTriggerTwiceQ361(): void
    {
        $this->ready();
        $this->docked(CardKey::TomeOfTwinSummoning, self::A, 1);
        $part = $this->mk(CardKey::MysteryPart, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::Flag]);

        $this->resolve([self::A => $part, self::B => $b]);

        // 何かの部品の効果（優先度 5）のあと、優先度 2 の A117 を聞かれる
        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame(1, count($this->cards->attachedTo($this->cards->get($part->id))));
        $request = $this->request(self::A);
        self::assertSame('confirm', $request['type']);
        self::assertSame(CardKey::TomeOfTwinSummoning->typeId(), $request['source']['cardNo']);
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        self::assertSame(2, count($this->cards->attachedTo($this->cards->get($part->id))), '2 回発動: もう 1 枚引いて横に置く');
        self::assertSame(1, $this->cards->count(Zone::Deck, self::A));
    }

    public function testA117CanBeDeclinedAndIsNotAskedWhenTheDrawnCardHasNoOnDrawQ483(): void
    {
        $this->ready();
        $this->docked(CardKey::TomeOfTwinSummoning, self::A, 1);
        $part = $this->mk(CardKey::MysteryPart, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::Flag]);
        $this->resolve([self::A => $part, self::B => $b]);
        $this->act(self::A, 'actEffectConfirm', ['yes' => false]);
        self::assertSame(1, count($this->cards->attachedTo($this->cards->get($part->id))));

        $this->ready();
        $this->docked(CardKey::TomeOfTwinSummoning, self::A, 1);
        $flag = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->resolve([self::A => $flag, self::B => $b]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, '引いたカードにドロー時がなければ聞かない');
    }

    public function testA117IsNotUsedByAnotherPlayerOrWhenOnlyOnePlayerDrawsQ082(): void
    {
        $this->ready();
        $this->docked(CardKey::TomeOfTwinSummoning, self::A, 1);
        $part = $this->mk(CardKey::MysteryPart, Zone::Prep, self::B);
        $c = $this->mk(CardKey::Flag, Zone::Prep, self::C);
        $this->deck(self::B, [CardKey::Flag, CardKey::Crew]);
        $this->resolve([self::B => $part, self::C => $c]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts, '持ち主がドローしていなければ働かない');
        self::assertSame(1, count($this->cards->attachedTo($this->cards->get($part->id))));
    }

    public function testAnAiDoesNotUseA117(): void
    {
        $this->newGame([self::A, self::B], [StateId::PREP_STEP_START]);
        $this->docked(CardKey::TomeOfTwinSummoning, AiSeat::ID, 1);
        $part = $this->mk(CardKey::MysteryPart, Zone::Prep, AiSeat::ID);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(AiSeat::ID, [CardKey::Flag, CardKey::Crew, CardKey::Flag]);
        $this->resolve([AiSeat::ID => $part, self::B => $b]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
        self::assertSame(1, count($this->cards->attachedTo($this->cards->get($part->id))));
    }

    // ================= A129 異常検知センサー・R3（Q084・Q403） =================

    public function testA129PutsTheDrawnCardAndItselfOnTheBottomAndRefillsTheCardSearchedFirstQ403(): void
    {
        $this->ready();
        $a129 = $this->docked(CardKey::AnomalySensor, self::A, 1);
        $manual = $this->mk(CardKey::CosmicSurveyManual, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        [, , $target] = $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $this->resolve([self::A => $manual, self::B => $b]);

        // 同じ優先度 2 の自分の効果が 2 つ: 順を選ぶ（R3）
        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame('order', $request['type']);
        self::assertEqualsCanonicalizing([$manual->id, $a129->id], $request['items']);
        $this->act(self::A, 'actEffectOrder', ['order' => [$manual->id, $a129->id]]);

        // 先に探索して、山札の上に置く
        self::assertSame('SimultaneousEffects', $this->stateName());
        $this->act(self::A, 'actPickFromDeck', ['cardId' => $target->id]);
        // 次に A129 を使うか聞かれる
        self::assertSame('EffectChoice', $this->stateName());
        self::assertSame('confirm', $this->request(self::A)['type']);
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        $prep = $this->ids(Zone::Prep, self::A);
        self::assertCount(1, $prep);
        self::assertSame($target->cardNo, $this->cards->get($prep[0])->cardNo, '補充 1 で、探索して上に置いたカードを準備する');
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A));
        self::assertSame(4, $this->cards->count(Zone::Deck, self::A), '山札 3 枚 + 引いたカードと A129 - 補充 1');
    }

    public function testA129FirstMakesTheDrawnCardsOwnEffectNotTriggerQ403Q393(): void
    {
        $this->ready();
        $a129 = $this->docked(CardKey::AnomalySensor, self::A, 1);
        $manual = $this->mk(CardKey::CosmicSurveyManual, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $this->resolve([self::A => $manual, self::B => $b]);
        $this->act(self::A, 'actEffectOrder', ['order' => [$a129->id, $manual->id]]);
        self::assertSame('confirm', $this->request(self::A)['type']);
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        self::assertArrayNotHasKey('SimultaneousEffects', $this->game->gamestate->entryCounts, '山札の下に置いたカードの効果は発動しない（準備場を離れた）');
        self::assertSame('PrepStepStart', $this->stateName());
        self::assertSame(1, $this->cards->count(Zone::Prep, self::A), '補充 1');
    }

    public function testA129CanBeDeclinedAndItsOwnerNeverAsksTheAiOrAnotherPlayerQ483(): void
    {
        $this->ready();
        $a129 = $this->docked(CardKey::AnomalySensor, self::A, 1);
        $flag = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Crew, CardKey::Flag]);
        $this->resolve([self::A => $flag, self::B => $b]);
        self::assertSame('confirm', $this->request(self::A)['type'], '1 つの効果だけなら順は聞かない');
        $this->act(self::A, 'actEffectConfirm', ['yes' => false]);
        self::assertSame(Zone::Dock, $this->zoneOf($a129));
        self::assertSame(Zone::Prep, $this->zoneOf($flag));
    }

    public function testNoOrderIsAskedForOneSourceOrForTwoPlayersEachWithOneEffect(): void
    {
        $this->ready();
        $this->docked(CardKey::AnomalySensor, self::A, 1);
        $this->docked(CardKey::AnomalySensor, self::B, 1);
        $a = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Crew, CardKey::Flag]);
        $this->deck(self::B, [CardKey::Crew, CardKey::Flag]);
        $this->resolve([self::A => $a, self::B => $b]);
        self::assertSame([self::A, self::B], $this->game->gamestate->activePlayers, '2 人が同時に聞かれる');
        self::assertSame('confirm', $this->request(self::A)['type']);
        self::assertSame('confirm', $this->request(self::B)['type']);
    }

    public function testReloadingInTheMiddleOfTheOrderChoice(): void
    {
        $this->ready();
        $a129 = $this->docked(CardKey::AnomalySensor, self::A, 1);
        $manual = $this->mk(CardKey::CosmicSurveyManual, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::TornMap]);
        $this->resolve([self::A => $manual, self::B => $b]);
        $before = $this->game->gamestate->args();
        $this->reload(StateId::EFFECT_CHOICE, [self::A]);
        self::assertSame($before, $this->game->gamestate->args());
        $this->stopAt = [StateId::PREP_STEP_START];
        $this->zombie(self::A); // 既定の順（行の並び: 引いたカード → 整備場）
        self::assertSame('SimultaneousEffects', $this->stateName(), '既定の順で、探索が先');
        self::assertSame(Zone::Dock, $this->zoneOf($a129));
    }

    // ================= A123 スワッピングボルト =================

    public function testA123OnDrawDocksItselfAndPrepsADockCardAtTheEndWithoutItsOnDrawE17Q375(): void
    {
        $this->ready();
        $bolt = $this->mk(CardKey::SwappingBolt, Zone::Prep, self::A);
        $part = $this->docked(CardKey::MysteryPart, self::A, 1); // 準備したら効果が出るカード（出ないことを見る）
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew, CardKey::Flag]);

        $this->resolve([self::A => $bolt, self::B => $b]);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame('pick', $request['type']);
        self::assertSame([$part->id, $bolt->id], array_map(static fn(array $v): int => $v['id'], $request['candidates']), '候補は整備場のカードと A123 自身（No.25）');
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$part->id]]);

        self::assertSame(Zone::Dock, $this->zoneOf($bolt));
        self::assertSame(Zone::Prep, $this->zoneOf($part));
        self::assertSame(0, count($this->cards->attachedTo($this->cards->get($part->id))), '準備したカードのドロー時は出ない');
        self::assertContains('dockMoved', array_column($this->game->bga->notify->log, 'name'));
    }

    public function testA123InTheDockDocksTheDrawnCardAndPrepsItselfQ419(): void
    {
        $this->ready();
        $bolt = $this->docked(CardKey::SwappingBolt, self::A, 1);
        $flag = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->resolve([self::A => $flag, self::B => $b]);

        self::assertSame('confirm', $this->request(self::A)['type']);
        $this->act(self::A, 'actEffectConfirm', ['yes' => true]);

        self::assertSame(Zone::Dock, $this->zoneOf($flag));
        self::assertSame(Zone::Prep, $this->zoneOf($bolt));
        $prep = $this->cards->list(Zone::Prep, self::A);
        self::assertSame($bolt->id, $prep[count($prep) - 1]->id, '準備場の最後に並ぶ');
    }

    public function testA123WithAnEmptyDockStillAsksAndOffersItselfNo25(): void
    {
        $this->ready();
        $bolt = $this->mk(CardKey::SwappingBolt, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->resolve([self::A => $bolt, self::B => $b]);

        self::assertSame('EffectChoice', $this->stateName());
        $request = $this->request(self::A);
        self::assertSame('pick', $request['type']);
        self::assertSame([$bolt->id], array_map(static fn(array $v): int => $v['id'], $request['candidates']), '整備場が空でも、自分を候補にして聞く');
        self::assertSame('prep', $request['candidates'][0]['zone']);
        self::assertSame(0, $request['min']);
        self::assertSame(1, $request['max']);
    }

    public function testA123ChoosingItselfDocksItAndPutsItBackLastInTheRigWithoutItsOnDrawNo25E17(): void
    {
        $this->ready();
        $first = $this->mk(CardKey::Flag, Zone::Prep, self::A, 1);
        $bolt = $this->mk(CardKey::SwappingBolt, Zone::Prep, self::A, 2);
        $last = $this->mk(CardKey::Crew, Zone::Prep, self::A, 3);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->resolve([self::A => $bolt, self::B => $b]);
        self::assertSame('EffectChoice', $this->stateName());

        $this->act(self::A, 'actEffectPick', ['cardIds' => [$bolt->id]]);

        self::assertSame(Zone::Prep, $this->zoneOf($bolt));
        self::assertSame(self::A, $this->cards->get($bolt->id)->locationArg);
        self::assertSame([$first->id, $last->id, $bolt->id], array_map(static fn(Card $c): int => $c->id, $this->cards->list(Zone::Prep, self::A)), '準備場の最後に並ぶ（Q375）');
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A));
        $log = array_column($this->game->bga->notify->log, 'name');
        self::assertContains('cardDocked', $log, '整備を通る');
        self::assertContains('dockMoved', $log);
    }

    public function testA123SkippingChangesNothingEvenWithItselfAsACandidateNo25(): void
    {
        $this->ready();
        $bolt = $this->mk(CardKey::SwappingBolt, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->resolve([self::A => $bolt, self::B => $b]);

        $this->act(self::A, 'actEffectPick', ['cardIds' => []]);

        self::assertSame(Zone::Prep, $this->zoneOf($bolt));
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A));
    }

    public function testA123ChoosingItselfSurvivesAReloadNo25(): void
    {
        $this->ready();
        $bolt = $this->mk(CardKey::SwappingBolt, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->resolve([self::A => $bolt, self::B => $b]);
        $before = $this->game->gamestate->args();
        $this->reload(StateId::EFFECT_CHOICE, [self::A]);
        self::assertSame($before, $this->game->gamestate->args());
        $this->stopAt = [StateId::PREP_STEP_START];
        $this->act(self::A, 'actEffectPick', ['cardIds' => [$bolt->id]]);

        self::assertSame(Zone::Prep, $this->zoneOf($bolt));
    }

    public function testA123ZombieDoesNotUseItNo25(): void
    {
        $this->ready();
        $bolt = $this->mk(CardKey::SwappingBolt, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->resolve([self::A => $bolt, self::B => $b]);

        $this->zombie(self::A);

        self::assertSame(Zone::Prep, $this->zoneOf($bolt));
        self::assertSame(0, $this->cards->count(Zone::Dock, self::A));
    }

    // ================= A152 惰眠香（優先度 5。他の人のドロー時を止める） =================

    public function testA152StopsOthersOnDrawEvenIfItsOwnerDoesNotDrawAndNotItsOwnersQ471Q407(): void
    {
        $this->ready();
        $this->docked(CardKey::SlumberIncense, self::A, 1);
        $armB = $this->mk(CardKey::RobotArm, Zone::Prep, self::B);
        $armC = $this->mk(CardKey::RobotArm, Zone::Prep, self::C);
        $this->deck(self::B, [CardKey::Flag, CardKey::Crew]);
        $this->deck(self::C, [CardKey::Flag, CardKey::Crew]);

        $from = $this->logCount();
        $this->resolve([self::B => $armB, self::C => $armC]); // A はドローしない

        self::assertArrayNotHasKey('SimultaneousEffects', $this->game->gamestate->entryCounts, '他の人のドロー時は発動しない');
        self::assertSame(2, count(array_filter($this->names($from), static fn(string $n): bool => $n === 'effectSuppressed')));

        // 自分のドロー時は止めない
        $this->ready();
        $this->docked(CardKey::SlumberIncense, self::A, 1);
        $armA = $this->mk(CardKey::RobotArm, Zone::Prep, self::A);
        $b = $this->mk(CardKey::Flag, Zone::Prep, self::B);
        $this->deck(self::A, [CardKey::Flag, CardKey::Crew]);
        $this->resolve([self::A => $armA, self::B => $b]);
        self::assertSame('SimultaneousEffects', $this->stateName());
    }

    public function testA152AlsoStopsOthersDockedOnDrawEffectsQ075(): void
    {
        $this->ready();
        $this->docked(CardKey::SlumberIncense, self::A, 1);
        $this->docked(CardKey::TomeOfTwinSummoning, self::B, 1);
        $part = $this->mk(CardKey::MysteryPart, Zone::Prep, self::B);
        $c = $this->mk(CardKey::Flag, Zone::Prep, self::C);
        $this->deck(self::B, [CardKey::Flag, CardKey::Crew]);
        $this->resolve([self::B => $part, self::C => $c]);
        self::assertArrayNotHasKey('EffectChoice', $this->game->gamestate->entryCounts);
        self::assertSame(0, count($this->cards->attachedTo($this->cards->get($part->id))), '何かの部品も A117 も止まる');
    }

    public function testA152And140AtTheSamePriorityTheEarlierInTheSeatOrderStopsTheLaterQ141E13(): void
    {
        // お守りがなければ席順（A → B）。A152（A）が先: B の 140 を止める
        $this->ready();
        $this->docked(CardKey::SlumberIncense, self::A, 1);
        $a = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $jammer = $this->mk(CardKey::SignalJammer, Zone::Prep, self::B);
        $this->resolve([self::A => $a, self::B => $jammer]);
        self::assertSame(1, count(array_filter(array_column($this->game->bga->notify->log, 'name'), static fn(string $n): bool => $n === 'effectSuppressed')));
        self::assertSame(CardKey::SignalJammer->typeId(), $this->suppressedCardNo(), '140 が A152 に止められた');

        // お守りが B にあれば B が先: 140 が A152 の行を止める（A152 は［ラニアケア］でも［おとめ座］でもない）
        $this->ready();
        $this->docked(CardKey::SlumberIncense, self::A, 1);
        $this->mk(CardKey::WardCharm, Zone::Amulet, self::B);
        $a = $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $jammer = $this->mk(CardKey::SignalJammer, Zone::Prep, self::B);
        $this->resolve([self::A => $a, self::B => $jammer]);
        self::assertSame(CardKey::SlumberIncense->typeId(), $this->suppressedCardNo(), 'A152 が 140 に止められた');
    }

    private function suppressedCardNo(): ?int
    {
        foreach ($this->game->bga->notify->log as $n) {
            if ($n['name'] === 'effectSuppressed') {
                return $n['args']['card_name'] === null ? null : $this->noOf((string) $n['args']['card_name']);
            }
        }
        return null;
    }

    private function noOf(string $nameEn): ?int
    {
        foreach (CardKey::cases() as $key) {
            if (\Bga\Games\MinimumJourney\Flow\DrawEffects::nameOf($key->typeId()) === $nameEn) {
                return $key->typeId();
            }
        }
        return null;
    }
}
