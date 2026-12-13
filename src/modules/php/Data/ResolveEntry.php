<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

use Bga\Games\MinimumJourney\Material\CardKey;

/**
 * resolve_entry テーブルの 1 行（仕様書 007 §4.4、018 §5-2・§11-2）。ドロー時効果の解決キューの要素。不変。
 */
final class ResolveEntry
{
    /** まだ解決していない（止められうる） */
    public const STATUS_PENDING = 'pending';
    /** 解決した（効果を持たない行も、はじめから done） */
    public const STATUS_DONE = 'done';
    /** 止められた（発動しない） */
    public const STATUS_STOPPED = 'stopped';
    /** カードが準備場を離れた（暴走転送ポッドで戻された）。まだ解決していなかった効果は発動しない（R9） */
    public const STATUS_RETURNED = 'returned';

    public const ORIGIN_DRAWN = 'drawn';
    public const ORIGIN_ATTACHED = 'attached';
    /** 観測衛星が借りた効果（R8）。host は借りた側の行、borrowedTypeId はコピー元のカード */
    public const ORIGIN_BORROWED = 'borrowed';
    /** 整備場のカードの整備中(ドロー時) の効果（A117・A120・A123・A129・A152。021 §6-2）。cardId は整備場のカード */
    public const ORIGIN_DOCKED = 'docked';

    public function __construct(
        public readonly int $id,
        public readonly int $seq,
        public readonly int $player,
        public readonly ?int $cardId,
        public readonly int $typeId,
        public readonly string $origin,
        public readonly ?int $host,
        public readonly ?int $priority,
        public readonly ?int $effPriority,
        public readonly string $status,
        public readonly ?int $borrowedTypeId,
        public readonly ?int $decision,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $nullable = static fn(mixed $v): ?int => $v === null ? null : (int) $v;
        return new self(
            (int) $row['entry_id'],
            (int) $row['entry_seq'],
            (int) $row['entry_player'],
            $nullable($row['entry_card_id']),
            (int) $row['entry_type_id'],
            (string) $row['entry_origin'],
            $nullable($row['entry_host']),
            $nullable($row['entry_priority']),
            $nullable($row['entry_eff_priority']),
            (string) $row['entry_status'],
            $nullable($row['entry_borrowed_type_id']),
            $nullable($row['entry_decision']),
        );
    }

    /**
     * 実際に働く効果のカード番号（観測衛星が借りたときはコピー元）。
     */
    public function effectNo(): int
    {
        return $this->borrowedTypeId ?? $this->typeId;
    }

    /**
     * この行のカード（借りた効果ではなくカード自身）が指定のキーか。
     */
    public function isCard(CardKey $key): bool
    {
        return $key->matches($this->typeId);
    }

    /**
     * 実際に働く効果のカード（effectNo()）が指定のキーか。
     */
    public function isEffect(CardKey $key): bool
    {
        return $key->matches($this->effectNo());
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
