<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * カード効果の記述子（008 §1.2、018 §4-2）。1 つの発動条件の効果が 1 つの記述子に対応する。
 */
final readonly class EffectDefinition
{
    /**
     * @param int $priority 優先度 1〜6（大きい方が先に解決する。CSV の p。017 §3.5）
     * @param array<string, mixed> $params kind ごとのパラメーター（008 §1.6。上限 max・割る数 per・作用先 target など）
     * @param list<CardKey> $supersetOf この効果が上位互換になる、同じ優先度の別のカードの効果（R6）
     * @param array{state: int, action: string}|null $choice 選択が要る効果の状態 ID とアクション名（006）
     */
    public function __construct(
        public Trigger $trigger,
        public int $priority,
        public EffectKind $kind,
        public array $params = [],
        public bool $optional = false,
        public ?Trigger $dockedInner = null,
        public ?ExploringStage $exploringStage = null,
        public array $supersetOf = [],
        public bool $fameChangeExempt = false,
        public ?string $suppressRule = null,
        public ?array $choice = null,
        public bool $readsDeck = false,
    ) {
    }

    /**
     * 探査力変動の作用先（params['target']。無ければ自分）。
     */
    public function target(): PowerModTarget
    {
        $target = $this->params['target'] ?? 'self';
        return match ($target) {
            'next' => PowerModTarget::Next,
            'prev' => PowerModTarget::Prev,
            'all' => PowerModTarget::All,
            default => PowerModTarget::Own,
        };
    }

    /**
     * 借りた効果が他の人に作用しうるか（018 §5-4。優先度 2 の同時の組の区切りになる）。5A は観測衛星だけ。
     */
    public function interferes(): bool
    {
        return $this->kind === EffectKind::CopyDrawEffect;
    }

    /**
     * 止める効果に止められないか。優先度 6 のドロー時効果は止められない（R5。ビッグバンの種）。
     */
    public function isImmuneToSuppression(): bool
    {
        return $this->trigger === Trigger::Draw && $this->priority === 6;
    }
}
