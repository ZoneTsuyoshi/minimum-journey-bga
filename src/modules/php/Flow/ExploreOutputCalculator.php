<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;

/**
 * 探査出力の計算（018 §6、001 §6-1）のうち DB を読む部分。
 * 準備場の表向きのカード（横向きを含む。裏向きは別置き場にあるので含まれない）→ 探査力変動（PowerMod。整備場・お守りの探査力変動を含む）→
 * 合計 → 半減 → 下限 0。
 */
final class ExploreOutputCalculator
{
    private readonly EffectSources $sources;

    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
        /** @var (\Closure(): list<int>)|null 席順（player_no の昇順）のプレイヤー ID。022 の左隣の判定に使う */
        private readonly ?\Closure $seatOrder = null,
    ) {
        $this->sources = new EffectSources($cards);
    }

    /**
     * 準備場の探査力の合計（探査力変動とお守りの探査力変動を反映。半減の前）。
     */
    public function total(int $playerId): int
    {
        return $this->powerMod($playerId)[1]->total();
    }

    /**
     * 準備場のカードごとの現在の探査力と名声（N33 countersUpdate と getAllDatas の rigCards。018 §11-3）。
     * power は探査力変動（上限・書き換え）の適用後の値（横向きは 0）、fame は印字の名声＋付加カードの印字の名声。
     * 準備場の並び（card_order の昇順）。
     *
     * @return list<array{id: int, power: int, fame: int}>
     */
    public function rigCards(int $playerId): array
    {
        [$prep, $result] = $this->powerMod($playerId);
        $views = [];
        foreach ($prep as $i => $card) {
            $fame = (CardDefinitions::get(sprintf('%03d', $card->cardNo))->fame ?? 0);
            foreach ($this->cards->attachedTo($card) as $attached) {
                $fame += CardDefinitions::get(sprintf('%03d', $attached->cardNo))->fame ?? 0;
            }
            $views[] = ['id' => $card->id, 'power' => $result->powers[$i], 'fame' => $fame];
        }
        return $views;
    }

    /**
     * 準備場のカード（並び順）と、探査力変動の計算結果（powers は同じ並び）。
     *
     * @return array{0: list<\Bga\Games\MinimumJourney\Data\Card>, 1: PowerModResult}
     */
    private function powerMod(int $playerId): array
    {
        $prep = $this->cards->list(Zone::Prep, $playerId);
        $inputs = [];
        foreach ($prep as $card) {
            $definition = CardDefinitions::get(sprintf('%03d', $card->cardNo));
            $attached = $this->cards->attachedTo($card)[0] ?? null;
            $inputs[] = new PrepCardInput($card->cardNo, $definition->power ?? 0, $card->sideways, $attached?->cardNo);
        }
        $result = PowerMod::apply(
            $inputs,
            $this->globals->roundNo(),
            $this->heldCharmCardNo($playerId),
            $this->leftNeighborPrepCount($playerId),
            array_map(static fn(Card $c): int => $c->cardNo, $this->sources->dockCards($playerId)),
            $this->sources->risesSuppressedFor($playerId),
        );
        return [$prep, $result];
    }

    /**
     * 保持しているお守りのカード番号（面で変わる。保持していなければ null。144・157 が使う）。
     */
    private function heldCharmCardNo(int $playerId): ?int
    {
        return $this->sources->heldAmulet($playerId)?->cardNo;
    }

    /**
     * 左隣のプレイヤー（Neighbors::left。人は AI を飛ばし、AI は席順で次の席。最後の席の次は最初）の準備場の枚数。
     * 横向きを数え、付加カード・裏向きは数えない。席順が渡されていなければ null。
     */
    private function leftNeighborPrepCount(int $playerId): ?int
    {
        if ($this->seatOrder === null) {
            return null;
        }
        $left = Neighbors::left(($this->seatOrder)(), AiSeat::ID, $playerId);
        if ($left === null) {
            return null;
        }
        return count($this->cards->list(Zone::Prep, $left));
    }

    /**
     * 準備中の現在の探査出力（お守りの探査力変動を含み、半減は含めない。009 §8.3）。
     */
    public function outputNow(int $playerId): int
    {
        return ExploreOutput::now($this->total($playerId));
    }

    /**
     * 探査フェイズで確定する探査出力（半減あり。準備フェイズ③-3 の 1 人だけのドロー者は半分にする）。
     */
    public function decided(int $playerId, bool $halved): int
    {
        return ExploreOutput::decided($this->total($playerId), $halved);
    }
}
