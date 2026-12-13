<?php

declare(strict_types=1);

namespace Bga\GameFramework\Actions\Types;

/**
 * テスト用の BGA 代用品。整数の配列の引数（max は件数の上限）。
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class IntArrayParam
{
    public function __construct(public readonly ?int $max = null)
    {
    }
}
