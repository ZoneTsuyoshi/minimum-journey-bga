<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

/**
 * 解決の列が尽きて、次の段の状態（30・48）に入るところで、テストが状態機械を止めるための合図。
 */
final class QueueEnded extends \RuntimeException
{
}
