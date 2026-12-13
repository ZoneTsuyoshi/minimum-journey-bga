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
     * @param array<string, mixed>|null $condition 効果が働く条件（例: ['dock' => 'empty']。021 §4-3。COST_MODIFIER・POWER_SELF_BONUS が読む）
     * @param list<string>|null $targets SUPPRESS_OTHERS の止める対象（draw・explore-start・exploring・power-rise。021 §4-3）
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
        public ?array $condition = null,
        public ?array $targets = null,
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
     * 同じ優先度の自分の効果どうしで、順によって結果が変わりうるか（018 §6-3。探査力の書き換え・無効化・参照）。
     * 足し引きだけの効果（POWER_SELF_BONUS）は順に依存しない（Q086）。
     */
    public function orderSensitive(): bool
    {
        return in_array($this->kind, [EffectKind::PowerRewrite, EffectKind::PowerNegate, EffectKind::PowerReference], true);
    }

    /**
     * 対象の探査力変動を止める書き換えか（121。優先度 4）。同じ優先度のほかの自分の効果より先に解決する（Q513・Q410。revision の priority.md）。
     * 147 は探査力変動を持たないカードだけが対象なので、止める効果ではない。A144（higher_of）は書き換えだが止めない。
     */
    public function stopsPowerChange(): bool
    {
        return $this->kind === EffectKind::PowerRewrite
            && ($this->params['lacksPowerChange'] ?? false) !== true
            && ($this->params['mode'] ?? null) !== 'higher_of';
    }

    /**
     * 止める効果に止められないか。優先度 6 のドロー時効果は止められない（R5。ビッグバンの種）。
     */
    public function isImmuneToSuppression(): bool
    {
        return $this->trigger === Trigger::Draw && $this->priority === 6;
    }
}
