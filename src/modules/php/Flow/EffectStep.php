<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 効果の解決の 1 区切りの結果（021 §6-6）。送る通知と、選択が要るならその要求（なければ null。AI は要求を持たず、その場で解決する）。
 */
final class EffectStep
{
    /**
     * @param list<Notification> $notifications
     * @param array<string, mixed>|null $request `EffectRequests::build` の要求
     */
    public function __construct(
        public readonly array $notifications = [],
        public readonly ?array $request = null,
    ) {
    }
}
