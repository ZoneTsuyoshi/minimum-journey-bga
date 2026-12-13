<?php

declare(strict_types=1);

namespace Bga\GameFramework;

/**
 * テスト用の BGA 代用品。状態の種類。
 */
enum StateType: string
{
    case ACTIVE_PLAYER = 'activeplayer';
    case MULTIPLE_ACTIVE_PLAYER = 'multipleactiveplayer';
    case GAME = 'game';
}
