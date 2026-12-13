<?php

declare(strict_types=1);

namespace Bga\GameFramework\States;

/**
 * テスト用の BGA 代用品。クライアントから呼べるアクション（この属性が無いメソッドは呼べない）。
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class PossibleAction
{
}
