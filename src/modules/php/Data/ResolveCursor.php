<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

/**
 * ドロー時の解決エンジンのカーソル（グローバル値 resolve_cursor。018 §5-2）。不変。
 * p は解決中の優先度（6〜1。0 は開始前）、wait は選択の待ちの種類（null は待ちなし）。
 */
final class ResolveCursor
{
    public const WAIT_POD = 'pod';
    public const WAIT_COPY = 'copy';
    public const WAIT_WORMHOLE = 'wormhole';
    public const WAIT_LASER = 'laser';
    public const WAIT_SIMUL = 'simul';
    /** ABYSS の効果を EffectRunner に渡して、戻ってくるのを待っている（状態 44・27 から戻ったら、列は空。021 §6-2） */
    public const WAIT_EFFECT = 'effect';

    /** A120: ストップした人がドローに変えるかを決めるのを待っている（状態 26。021 §6-1） */
    public const WAIT_SWITCH = 'switch';

    private const WAITS = [
        self::WAIT_POD, self::WAIT_COPY, self::WAIT_WORMHOLE, self::WAIT_LASER, self::WAIT_SIMUL, self::WAIT_EFFECT, self::WAIT_SWITCH,
    ];

    public function __construct(
        public readonly int $p,
        public readonly ?string $wait = null,
    ) {
        if ($wait !== null && !in_array($wait, self::WAITS, true)) {
            throw new \InvalidArgumentException("invalid resolve wait: $wait");
        }
    }

    /**
     * 開始前（解決していない状態）。
     */
    public static function idle(): self
    {
        return new self(0, null);
    }

    public function withP(int $p): self
    {
        return new self($p, null);
    }

    public function withWait(?string $wait): self
    {
        return new self($this->p, $wait);
    }

    /**
     * @return array{p: int, wait: string|null}
     */
    public function toArray(): array
    {
        return ['p' => $this->p, 'wait' => $this->wait];
    }

    public static function fromValue(mixed $value): self
    {
        if (!is_array($value)) {
            return self::idle();
        }
        $wait = $value['wait'] ?? null;
        return new self((int) ($value['p'] ?? 0), is_string($wait) ? $wait : null);
    }
}
