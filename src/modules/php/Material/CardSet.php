<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * カードのセット（021 §3-2）。生成物（CardDefinitions）が持つ全カードのうち、どのセットのカードか。
 * ゲームのどこからも使われない ABYSS のカードが、STANDARD のゲームに混ざらないよう、
 * `CardDefinitions::all()` などの一覧は既定で STANDARD だけを返す。
 */
enum CardSet: string
{
    case Standard = 'standard';
    case Abyss = 'abyss';
}
