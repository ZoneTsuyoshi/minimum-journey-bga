<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\EffectQueue;
use Bga\Games\MinimumJourney\Material\Trigger;
use MinimumJourneyTests\Support\ArrayGlobals;
use PHPUnit\Framework\TestCase;

/**
 * 効果の列（effect_queue。021 §6-6）: 積む順・先頭に積む（深さ優先）・1 つの出来事の中の効果の進み・古い形（acquire_queue）の読み替え。
 */
final class EffectQueueTest extends TestCase
{
    private ArrayGlobals $raw;
    private GlobalValues $globals;
    private EffectQueue $queue;

    protected function setUp(): void
    {
        $this->raw = new ArrayGlobals();
        $this->globals = new GlobalValues($this->raw);
        $this->queue = new EffectQueue($this->globals);
    }

    private static function card(int $id, int $cardNo = 1010): Card
    {
        return new Card($id, Zone::Deck, 1, 0, $cardNo, 0, false);
    }

    /**
     * @return list<array{string, int}> 種類とカード ID
     */
    private function shape(): array
    {
        return array_map(static fn(array $e): array => [$e['kind'], $e['card_id']], $this->globals->effectQueue());
    }

    public function testAnEmptyQueueHasNoHead(): void
    {
        self::assertTrue($this->queue->isEmpty());
        self::assertNull($this->queue->head());
        $this->queue->advanceStep();
        $this->queue->pop();
        self::assertSame([], $this->globals->effectQueue());
    }

    public function testPushBackAppendsAndPushFrontPutsABlockInFrontKeepingItsOrder(): void
    {
        $this->queue->pushBack([EffectQueue::event(EffectQueue::GAIN, 1, self::card(1))]);
        $this->queue->pushBack([EffectQueue::event(EffectQueue::GAIN, 1, self::card(2))]);
        $this->queue->pushFront([
            EffectQueue::event(EffectQueue::BANISH, 1, self::card(3)),
            EffectQueue::event(EffectQueue::DOCK, 1, self::card(4)),
        ]);

        self::assertSame([['banish', 3], ['dock', 4], ['gain', 1], ['gain', 2]], $this->shape());
        self::assertSame(3, $this->queue->head()['card_id'] ?? null);
    }

    public function testPushingNothingDoesNotWriteTheQueue(): void
    {
        $this->queue->pushFront([]);
        $this->queue->pushBack([]);

        self::assertFalse($this->raw->has('effect_queue'));
    }

    public function testAdvanceStepKeepsTheEventAndPopRemovesIt(): void
    {
        $this->queue->pushBack([EffectQueue::event(EffectQueue::GAIN, 1, self::card(1)), EffectQueue::event(EffectQueue::GAIN, 1, self::card(2))]);

        $this->queue->advanceStep();
        self::assertSame(1, $this->globals->effectQueue()[0]['step']);
        self::assertSame(0, $this->globals->effectQueue()[1]['step']);

        $this->queue->pop();
        self::assertSame([['gain', 2]], $this->shape());
    }

    public function testAnEffectEntryCarriesTheTriggerAndTheIndex(): void
    {
        $entry = EffectQueue::effect(7, self::card(5, 1004), Trigger::Draw, 1);

        self::assertSame(EffectQueue::EFFECT, $entry['kind']);
        self::assertSame(['trigger' => 'draw', 'index' => 1], $entry['ctx']);
        self::assertSame([7, 5, 1004], [$entry['player_id'], $entry['card_id'], $entry['card_no']]);
    }

    public function testTheQueueSurvivesTheJsonRoundTrip(): void
    {
        $this->queue->pushBack([
            EffectQueue::event(EffectQueue::BANISH, -1, self::card(1), 'prep'),
            EffectQueue::effect(2, self::card(3, 1005), Trigger::Draw, 0),
        ]);

        $again = new GlobalValues($this->raw);

        self::assertSame($this->globals->effectQueue(), $again->effectQueue());
        self::assertSame(-1, $again->effectQueue()[0]['player_id']);
        self::assertSame('prep', $again->effectQueue()[0]['origin']);
    }

    public function testALegacyAcquireQueueIsReadAsGainEvents(): void
    {
        $this->raw->set('acquire_queue', [['card_id' => 12, 'player_id' => 3], ['card_id' => 13, 'player_id' => 4]]);

        $queue = $this->globals->effectQueue();

        self::assertCount(2, $queue);
        self::assertSame(['gain', 3, 12, 0, ''], [$queue[0]['kind'], $queue[0]['player_id'], $queue[0]['card_id'], $queue[0]['step'], $queue[0]['origin']]);
        self::assertSame(['gain', 4, 13], [$queue[1]['kind'], $queue[1]['player_id'], $queue[1]['card_id']]);
        self::assertSame([], $queue[0]['ctx']);
    }

    public function testOnceTheNewQueueIsWrittenTheLegacyValueIsClearedAndNotReadAgain(): void
    {
        $this->raw->set('acquire_queue', [['card_id' => 12, 'player_id' => 3]]);

        $this->queue->pop();

        self::assertSame([], $this->raw->get('acquire_queue'));
        self::assertSame([], $this->raw->get('effect_queue'));
        self::assertSame([], $this->globals->effectQueue(), '空になった新しい列があれば、古い値には戻らない');
    }

    public function testRequestsAreKeyedByPlayerAndASingleRequestSurvivesTheJsonRoundTrip(): void
    {
        $this->globals->setEffectRequests([5 => ['player_id' => 5, 'type' => 'pick'], -1 => ['player_id' => -1, 'type' => 'confirm']]);

        $again = new GlobalValues($this->raw);

        self::assertSame([5, -1], array_keys($again->effectRequests()));
        self::assertSame('confirm', $again->effectRequests()[-1]['type']);
    }

    public function testTheResumeStateIsNullUntilWritten(): void
    {
        self::assertNull($this->globals->effectResume());

        $this->globals->setEffectResume(44);
        self::assertSame(44, (new GlobalValues($this->raw))->effectResume());

        $this->globals->setEffectResume(null);
        self::assertNull($this->globals->effectResume());
    }
}
