<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

/**
 * 探査力変動の計算に渡す、準備場の外の条件（ラウンド数・お守り・左隣の準備枚数・整備場の枚数・上昇の抑止・「N 枚まで」の選び方）。
 * PowerMod の内部でだけ使う。
 *
 * @internal
 */
final class PowerModContext
{
    public function __construct(
        public readonly int $round,
        public readonly ?int $charmCardNo,
        public readonly ?int $leftNeighborCount,
        /** 整備場のカードの枚数（縦・横とも。A118 の DOCK_COUNT。021 §6-3） */
        public readonly int $dockCount = 0,
        /** 他の人の整備場に「探査力変動による上昇を止める」効果（A151）があるか。あれば、この人の探査力変動の上昇は元の値に戻る（Q347） */
        public readonly bool $risesSuppressed = false,
        /** @var array<string, list<int>> 「N 枚まで +k」の効果（uid）ごとの、選んだ対象の live の位置（無ければ先頭から N 枚） */
        public readonly array $boostChoices = [],
    ) {
    }

    /**
     * 「N 枚まで +k」の選び方だけを差し替えた新しい context。
     *
     * @param array<string, list<int>> $boostChoices
     */
    public function withBoostChoices(array $boostChoices): self
    {
        return new self($this->round, $this->charmCardNo, $this->leftNeighborCount, $this->dockCount, $this->risesSuppressed, $boostChoices);
    }
}
