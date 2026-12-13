<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 効果の解決待ちの列（グローバル値 `effect_queue`。021 §6-6）の薄い口。状態は全部グローバル値にあり、この中にはない（再読み込み・リプレイで復元できる）。
 *
 * 要素は 4 種類。出来事 3 つ（gain 獲得・banish 除外・dock 整備。その出来事で働く効果を解決する）と、直接動かす効果 1 つ
 * （effect。ドロー時など、出来事ではない発動条件の効果。ctx に trigger と index）。
 * 解決中に起きた新しい出来事は**先頭に**積む（深さ優先。「すぐ解決」＝ R10）。同じ出来事の中で何番目の効果まで解決したかは `step`。
 *
 * @phpstan-import-type EffectEntry from GlobalValues
 */
final class EffectQueue
{
    public const GAIN = 'gain';
    public const BANISH = 'banish';
    public const DOCK = 'dock';
    public const EFFECT = 'effect';

    public function __construct(private readonly GlobalValues $globals)
    {
    }

    public function isEmpty(): bool
    {
        return $this->globals->effectQueue() === [];
    }

    /**
     * @return EffectEntry|null
     */
    public function head(): ?array
    {
        return $this->globals->effectQueue()[0] ?? null;
    }

    /**
     * 先頭にまとめて積む（渡した順のまま、いまの先頭の前に並ぶ）。
     *
     * @param list<EffectEntry> $entries
     */
    public function pushFront(array $entries): void
    {
        if ($entries === []) {
            return;
        }
        $this->globals->setEffectQueue([...$entries, ...$this->globals->effectQueue()]);
    }

    /**
     * @param list<EffectEntry> $entries
     */
    public function pushBack(array $entries): void
    {
        if ($entries === []) {
            return;
        }
        $this->globals->setEffectQueue([...$this->globals->effectQueue(), ...$entries]);
    }

    /**
     * 先頭の出来事の、解決した効果を 1 つ進める（残りの効果は先頭に残る）。
     */
    public function advanceStep(): void
    {
        $queue = $this->globals->effectQueue();
        if ($queue === []) {
            return;
        }
        $queue[0]['step']++;
        $this->globals->setEffectQueue($queue);
    }

    /**
     * 先頭の出来事を、残りの効果ごと外す。
     */
    public function pop(): void
    {
        $queue = $this->globals->effectQueue();
        array_shift($queue);
        $this->globals->setEffectQueue($queue);
    }

    /**
     * 出来事の要素。player_id はその出来事で効果を解決する人（獲得した人・除外されたカードの持ち主・整備した人）。
     *
     * @param string $origin 元の場所（獲得なら row・deck・...、除外なら除外前の置き場所、整備なら cardDocked の from）
     * @return EffectEntry
     */
    public static function event(string $kind, int $playerId, Card $card, string $origin = ''): array
    {
        return [
            'kind' => $kind,
            'player_id' => $playerId,
            'card_id' => $card->id,
            'card_no' => $card->cardNo,
            'origin' => $origin,
            'step' => 0,
            'ctx' => [],
        ];
    }

    /**
     * 直接動かす効果の要素（効果を持つカードの、その発動条件の index 番目の効果）。
     * $extra は ctx に足す項目: effect_no（効果の定義を持つカード番号。観測衛星が借りた効果など、card_id のカードと違うとき）・
     * anchor_id（「直前」などの基準になるカードの ID。付加カード・借りた効果は付け先・借りた側）・stage（効果の続き。DisposeEffects が使う）。
     *
     * @param array<string, mixed> $extra
     * @return EffectEntry
     */
    public static function effect(int $playerId, Card $card, Trigger $trigger, int $index, array $extra = []): array
    {
        $entry = self::event(self::EFFECT, $playerId, $card);
        $entry['ctx'] = [...$extra, 'trigger' => $trigger->value, 'index' => $index];
        return $entry;
    }
}
