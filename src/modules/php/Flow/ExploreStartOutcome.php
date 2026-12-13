<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査開始時の処理の結果（021 §6-4）。不変。
 *
 * @phpstan-type StartEvent array{kind: string, player: int, source: EffectSource, targets: list<int>}
 */
final class ExploreStartOutcome
{
    /** 通知の kind: 他の人の探査開始時・探査中を止めた（A135・A152） */
    public const KIND_SUPPRESS = 'suppress';
    /** 通知の kind: 準備枚数が同じ人の中で手番を先にした（A124） */
    public const KIND_TURN_ORDER = 'turnOrder';

    /**
     * @param array<int, int> $suppressed 止められた人 => 止めた人（探査フェイズの間、止められた人の探査中の効果は読まない）
     * @param list<int> $firsts 「準備枚数が同じ人の中で最初」になる効果が働いた人（解決した順）
     * @param list<StartEvent> $events 起きたことの記録（解決した順。通知に使う）
     */
    public function __construct(
        public readonly array $suppressed = [],
        public readonly array $firsts = [],
        public readonly array $events = [],
    ) {
    }
}
