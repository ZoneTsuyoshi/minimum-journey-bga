<?php

declare(strict_types=1);

namespace Bga\GameFramework\Actions\Types;

/**
 * テスト用の BGA 代用品。文字列の引数（enum があれば、その中の値だけを受ける）。
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class StringParam
{
    /**
     * @param list<string>|null $enum
     */
    public function __construct(public readonly ?array $enum = null)
    {
    }
}
