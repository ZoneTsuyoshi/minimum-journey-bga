<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;

/**
 * 現在の名声合計（最終得点と同じ計算。007 §11.3）。ゲームオプション 101 が有効なときの表示に使う。
 * 山札の中身は通知や args に載せず、合計の数値だけを返す。
 */
final class FameTotals
{
    /** 名声が変わりうる通知（獲得・除外・お守りの移動・036 の入れ替え・除外場から整備場へ戻ったカード） */
    private const CHANGING = ['cardAcquired', 'cardsRemoved', 'amuletMoved', 'wormholeSwapped', 'cardLeftVoid'];

    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
    ) {
    }

    /**
     * @param list<Notification> $notifications
     */
    public static function affectedBy(array $notifications): bool
    {
        foreach ($notifications as $n) {
            if (in_array($n->name, self::CHANGING, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<int> $seatOrder
     * @return array<int, int> プレイヤー ID => 名声合計
     */
    public function totals(array $seatOrder): array
    {
        $unknownAcquirer = $this->globals->unknownAcquirer();
        $voidCount = $this->voidCount();
        $result = [];
        foreach ($seatOrder as $playerId) {
            $amuletCardNo = $this->heldAmuletCardNo($playerId);
            $result[$playerId] = FinalScorer::score(
                $this->deckCardNos($playerId),
                $amuletCardNo !== null,
                $unknownAcquirer === $playerId,
                null,
                $amuletCardNo,
                $voidCount,
            )->fame();
        }
        return $result;
    }

    /**
     * ゲーム終了時に公開する、同点処理の内訳（001 §9-3、007 §8.4）。名声・未確認帯域・各シンボルの枚数（デッキ全体）。
     * ゲーム終了前に呼んではならない。
     *
     * @param list<int> $seatOrder
     * ABYSS のゲーム（グローバル `abyss` が true）のときだけ、深淵の枚数 `abyss` を足す（STANDARD の形を変えない。021 §6-8）。
     *
     * @return array<int, array{fame: int, unknown: bool, laniakea: int, virgo: int, milkyWay: int, solar: int, earth: int, abyss?: int}>
     */
    public function tieBreakSummaries(array $seatOrder): array
    {
        $unknownAcquirer = $this->globals->unknownAcquirer();
        $voidCount = $this->voidCount();
        $abyss = $this->globals->isAbyss();
        $result = [];
        foreach ($seatOrder as $playerId) {
            $nos = $this->deckCardNos($playerId);
            $amuletCardNo = $this->heldAmuletCardNo($playerId);
            $score = FinalScorer::score(
                $nos,
                $amuletCardNo !== null,
                $unknownAcquirer === $playerId,
                null,
                $amuletCardNo,
                $voidCount,
            );
            $symbols = $score->symbols;
            unset($symbols['abyss']);
            $result[$playerId] = ['fame' => $score->fame(), 'unknown' => $score->unknownAcquired]
                + $symbols + ['earth' => FinalScorer::earthCount($nos)]
                + ($abyss ? ['abyss' => $score->symbols['abyss']] : []);
        }
        return $result;
    }

    /**
     * 除外場（共通。誰が除外したかによらない）のカードの枚数。A142 の名声変動が数える（Q364）。
     */
    public function voidCount(): int
    {
        return $this->cards->count(Zone::Void);
    }

    /**
     * そのプレイヤーが持っているお守りのカード番号（持っていなければ null。021 §8-3）。
     */
    public function heldAmuletCardNo(int $playerId): ?int
    {
        return $this->cards->heldAmulet($playerId)?->cardNo;
    }

    /**
     * デッキ（山札・準備場・獲得・裏向き・整備場。付加カードも別の 1 枚として）のカード番号。除外されたカードとお守りは含まない。
     *
     * @return list<int>
     */
    public function deckCardNos(int $playerId): array
    {
        $nos = [];
        foreach (Zone::deckZones() as $zone) {
            foreach ($this->cards->list($zone, $playerId) as $card) {
                $nos[] = $card->cardNo;
                foreach ($this->cards->attachedTo($card) as $attached) {
                    $nos[] = $attached->cardNo;
                }
            }
        }
        return $nos;
    }

    /**
     * ゲーム終了時に公開する、デッキ全体のカード一覧（カード番号の昇順、同じ番号は ID の昇順。山札の順序は漏れない）。
     * デッキの範囲は deckCardNos と同じ（除外とお守りを含まず、付加カードも 1 枚として数える）。
     * ゲーム終了前に呼んではならない（007 §6、§8.4）。
     *
     * 整備場のカードには `zone: 'dock'` の印が付く（021 §16。ほかのカードのキーは変えない）。
     *
     * @return list<array{id: int, cardNo: int, art: int, zone?: string}>
     */
    public function deckCards(int $playerId): array
    {
        $views = [];
        foreach (Zone::deckZones() as $zone) {
            foreach ($this->cards->list($zone, $playerId) as $card) {
                foreach ([$card, ...$this->cards->attachedTo($card)] as $c) {
                    $view = ['id' => $c->id, 'cardNo' => $c->cardNo, 'art' => $c->art];
                    if ($zone === Zone::Dock) {
                        $view['zone'] = Zone::Dock->value;
                    }
                    $views[] = $view;
                }
            }
        }
        usort($views, static fn(array $a, array $b): int => [$a['cardNo'], $a['id']] <=> [$b['cardNo'], $b['id']]);
        return $views;
    }
}
