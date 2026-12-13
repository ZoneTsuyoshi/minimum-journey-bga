<?php

declare(strict_types=1);

namespace Bga\GameFramework\Actions;

/**
 * テスト用の BGA 代用品。false にすると、アクティブなプレイヤーかどうかの検査を外す。
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class CheckAction
{
    public function __construct(public readonly bool $enabled = true)
    {
    }
}
