<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Data;

use Bga\Games\MinimumJourney\Material\AmuletStrength;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;

/**
 * card テーブルの読み書きを 1 か所に閉じ込めるクラス（仕様書 007 §3.5）。
 * 他のコードは card テーブルを直接読まず、このクラスだけを使う。
 *
 * 山（deck、explore_deck、facedown）の一覧を返す list() は、公開してはならない順序と中身を含む。
 * 呼び出し箇所をレビューの検査項目にする（007 §3.5）。
 * 自前 DAO で実装している理由は、docs/specs/007-data-model.md の「確認済み（I-02）」を参照。
 */
final class CardRepository
{
    private const COLUMNS = '`card_id`, `card_location`, `card_location_arg`, `card_order`, `card_no`, `card_art`, `card_sideways`';

    /** @var callable(int, int): int */
    private $rand;

    /**
     * @param callable(int, int): int|null $rand 乱数（両端を含む）。null なら bga_rand
     */
    public function __construct(private readonly Database $db, ?callable $rand = null)
    {
        $this->rand = $rand ?? static fn(int $min, int $max): int => bga_rand($min, $max);
    }

    // ---- 作成 ----

    /**
     * カードを 1 枚作る（setupNewGame 用）。
     */
    public function create(int $cardNo, int $art, Zone $zone, int $arg = 0, int $order = 0): Card
    {
        $this->db->execute(sprintf(
            "INSERT INTO `card` (`card_location`, `card_location_arg`, `card_order`, `card_no`, `card_art`) "
            . "VALUES ('%s', %d, %d, %d, %d)",
            $zone->value,
            $arg,
            $order,
            $cardNo,
            $art,
        ));
        return $this->get($this->db->lastInsertId());
    }

    // ---- 読み取り ----

    public function get(int $id): Card
    {
        $rows = $this->db->rows('SELECT ' . self::COLUMNS . ' FROM `card` WHERE `card_id` = ' . $id);
        if ($rows === []) {
            throw new \InvalidArgumentException("card not found: $id");
        }
        return Card::fromRow($rows[0]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, Card> ID をキーにした連想配列
     */
    public function getMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        return $this->fetch('WHERE `card_id` IN (' . implode(',', array_map('intval', $ids)) . ')');
    }

    /**
     * カード番号で探す（同じ番号は卓内に 1 枚。絵柄違いの初期カードは複数）。
     *
     * @return list<Card>
     */
    public function findByCardNo(int $cardNo): array
    {
        return array_values($this->fetch('WHERE `card_no` = ' . $cardNo));
    }

    public function count(Zone $zone, ?int $arg = null): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM `card` WHERE ' . DeckMath::where($zone, $arg));
    }

    /**
     * 置き場所のカード一覧（order の昇順。同順位は ID の昇順）。山の一覧は公開しないこと。
     *
     * @return list<Card>
     */
    public function list(Zone $zone, ?int $arg = null): array
    {
        return array_values($this->fetch(
            'WHERE ' . DeckMath::where($zone, $arg) . ' ORDER BY `card_order` ASC, `card_id` ASC',
        ));
    }

    /**
     * 山の上から n 枚（動かさない）。先頭が一番上。
     *
     * @return list<Card>
     */
    public function peekTop(Zone $zone, ?int $arg, int $n): array
    {
        return array_values($this->fetch(
            'WHERE ' . DeckMath::where($zone, $arg) . ' ORDER BY `card_order` DESC, `card_id` DESC LIMIT ' . max(0, $n),
        ));
    }

    /**
     * 055 の解決中だけ本人に見せる、山札・準備場・獲得カード・facedown・整備場の一覧（デッキに数える場所すべて）。
     * 山の順序を出さないよう card_no の昇順で返す（007 §3.5、§7.5）。付加カードも含む。
     *
     * @return list<Card>
     */
    public function deckViewForOwner(int $playerId): array
    {
        $cards = [];
        foreach (Zone::deckZones() as $zone) {
            foreach ($this->list($zone, $playerId) as $card) {
                $cards[] = $card;
                foreach ($this->attachedTo($card) as $attached) {
                    $cards[] = $attached;
                }
            }
        }
        usort($cards, static fn(Card $a, Card $b): int => [$a->cardNo, $a->art] <=> [$b->cardNo, $b->art]);
        return $cards;
    }

    /**
     * 除外場のカード（除外した順。同じ順は ID の昇順。046 と付加カードは同じ順。location_arg が除外した人）。
     *
     * @return list<Card>
     */
    public function voidCards(): array
    {
        return $this->list(Zone::Void);
    }

    /**
     * 列の空きスロット番号を小さい順に $count 個返す（帰還フェイズ③の補充用）。
     * スロット番号は、探査山札からいちばん遠い端が 0 で、探査山札に近づくほど大きい（018 §8-3）。
     * 空きの小さい番号から埋まるので、残ったカードの隣から探査山札の側へ補充される。
     *
     * @return list<int>
     */
    public function rowFillSlots(int $cost, int $count): array
    {
        $occupied = array_map(
            static fn(Card $c): int => $c->order,
            $this->list(Zone::Row, $cost),
        );
        return DeckMath::freeSlots($occupied, $count);
    }

    /**
     * 列にカードを足すときのスロット番号。最大のスロット番号 + 1（探査山札の隣。穴には入れない）。列が空なら 0
     * （113 広範囲レーダー。018 §8-3）。
     */
    public function rowAppendSlot(int $cost): int
    {
        $orders = array_map(
            static fn(Card $c): int => $c->order,
            $this->list(Zone::Row, $cost),
        );
        return $orders === [] ? 0 : max($orders) + 1;
    }

    /**
     * 付け先のカードに付いている付加カード。
     *
     * @return list<Card>
     */
    public function attachedTo(Card $host): array
    {
        if (!$host->is(CardKey::MysteryPart)) {
            return [];
        }
        return $this->list(Zone::Attached, $host->id);
    }

    // ---- 移動 ----

    /**
     * 任意の置き場所へ動かす。order を省略すると、山は上に、それ以外は末尾（最大 + 1）に置く。
     * 046 を動かすと、付加カードも同じ置き場所へ一緒に動く（007 §3.4）。
     */
    public function move(Card $card, Zone $zone, int $arg = 0, ?int $order = null): void
    {
        $attached = $this->attachedTo($card);
        $order ??= $this->nextTopOrder($zone, $arg);
        $this->place($card->id, $zone, $arg, $order);
        foreach ($attached as $a) {
            // 付加カードは 046 と同じ order に置く（同順位は ID の昇順で並ぶ）
            $this->place($a->id, $zone, $arg, $order);
        }
    }

    /**
     * カードを整備場（Zone::Dock）の最後尾に置く（021 §5-1）。order は持ち主の整備場の最大 + 1（先が小さい = 左）。
     * 整備場から出て戻ったカードも最後尾。046 は付加カードも一緒に整備場へ置くが、**整備場では別々の 1 枚**（Q362・Q479。021 §6-7b）なので、
     * 付加カードは 046 の次から 1 枚ずつ順を持つ（付け先との関係は解く）。向きは同じ。戻り値は 046（付加カードがなければそのカード）の order。
     */
    public function moveToDock(Card $card, int $playerId, bool $sideways = true): int
    {
        $attached = $this->attachedTo($card);
        $order = DeckMath::topOrder($this->extreme('MAX', Zone::Dock, $playerId, $card->id));
        $this->place($card->id, Zone::Dock, $playerId, $order);
        $this->setSideways($card, $sideways);
        foreach ($attached as $i => $a) {
            $this->place($a->id, Zone::Dock, $playerId, $order + 1 + $i);
            $this->setSideways($a, $sideways);
        }
        return $order;
    }

    /**
     * 整備場のカードと探査列のカードを入れ替える（A134。整備でも獲得でもない。021 §9）。
     * 列のカードは整備場のカードの order と向きをそのまま受け継ぎ、整備場のカードは列のカードのスロットに入る。
     */
    public function swapDockWithRow(Card $dockCard, Card $rowCard): void
    {
        $this->move($dockCard, Zone::Row, $rowCard->locationArg, $rowCard->order);
        $this->move($rowCard, Zone::Dock, $dockCard->locationArg, $dockCard->order);
        $this->setSideways($rowCard, $dockCard->sideways);
    }

    /**
     * 山札の上から 1 枚を準備場の末尾へ（表向き）。山札が空なら null。
     */
    public function drawTopToPrep(int $playerId): ?Card
    {
        $top = $this->peekTop(Zone::Deck, $playerId, 1)[0] ?? null;
        if ($top === null) {
            return null;
        }
        $this->move($top, Zone::Prep, $playerId);
        return $this->get($top->id);
    }

    /**
     * 山札の上から 1 枚を facedown へ。山札が空なら null。戻り値の券面を通知に入れないこと。
     */
    public function drawTopToFacedown(int $playerId): ?Card
    {
        $top = $this->peekTop(Zone::Deck, $playerId, 1)[0] ?? null;
        if ($top === null) {
            return null;
        }
        $this->move($top, Zone::Facedown, $playerId);
        return $this->get($top->id);
    }

    public function putOnTop(Card $card, Zone $zone, int $arg = 0): void
    {
        $this->move($card, $zone, $arg, DeckMath::topOrder($this->extreme('MAX', $zone, $arg, $card->id)));
    }

    public function putOnBottom(Card $card, Zone $zone, int $arg = 0): void
    {
        $this->move($card, $zone, $arg, DeckMath::bottomOrder($this->extreme('MIN', $zone, $arg, $card->id)));
    }

    public function moveToAcquired(Card $card, int $playerId): void
    {
        $this->move($card, Zone::Acquired, $playerId);
    }

    /**
     * ゲームから除外する（除外場 Zone::Void へ。046 を渡すと付加カードも一緒に）。
     * location_arg に除外した人の ID（0 = なし）を記録だけのために持ち、order は除外した順（先の除外が小さい。018 §8-3）。
     *
     * @param list<Card> $cards
     */
    public function removeFromGame(array $cards, int $byPlayerId = 0): void
    {
        foreach ($cards as $card) {
            // 除外場の order は場全体で通し番号にする（location_arg ごとではない）
            $order = DeckMath::topOrder($this->extreme('MAX', Zone::Void, null, null));
            $this->move($card, Zone::Void, $byPlayerId, $order);
        }
    }

    /**
     * 場にあるお守りのカード（1〜2 枚。021 §8-1）。強い方が先頭（5A は弱 1 枚だけ。018 §2-3 S-6）。同じ強さは取得順のまま。
     *
     * @return list<Card>
     */
    public function amuletCards(): array
    {
        $cards = $this->list(Zone::Amulet);
        usort(
            $cards,
            static fn(Card $a, Card $b): int => self::amuletRank($a) <=> self::amuletRank($b),
        );
        return $cards;
    }

    /**
     * （強）のお守りの面か（021 §8-1。カードの定義の `amuletStrength`。表裏とも同じ強さ）。
     */
    public static function isStrongAmulet(Card $card): bool
    {
        return CardDefinitions::get(sprintf('%03d', $card->cardNo))?->amuletStrength === AmuletStrength::Strong;
    }

    private static function amuletRank(Card $card): int
    {
        return self::isStrongAmulet($card) ? 0 : 1;
    }

    /**
     * お守りの持ち主（プレイヤー ID）。強い方が先頭（5A は弱 1 枚だけなので 0〜1 人。018 §2-3 S-6）。
     * 解決の順・探査手番の基準になる持ち主は `orderHolder()`。
     *
     * @return list<int>
     */
    public function amuletHolders(): array
    {
        return array_map(static fn(Card $c): int => $c->locationArg, $this->amuletCards());
    }

    /**
     * 解決の順・探査手番の第 3 条件の基準になる持ち主（021 §8-1）。（強）があれば（強）の持ち主、なければ（弱）1 枚の持ち主。
     * お守りがなければ null。
     */
    public function orderHolder(): ?int
    {
        return $this->amuletHolders()[0] ?? null;
    }

    /**
     * そのプレイヤーが持っているお守りのカード（持っていなければ null。1 人が持てるのは 1 枚。021 §8-3）。
     */
    public function heldAmulet(int $playerId): ?Card
    {
        foreach ($this->amuletCards() as $card) {
            if ($card->locationArg === $playerId) {
                return $card;
            }
        }
        return null;
    }

    /**
     * 公開済みのカードを山札に戻す。046 は付加カードを一緒に戻し、戻した後に付加カードを含め全員の ID を付け替える。
     * 戻り値は古い ID から新しい ID への対応（通知には古い ID だけを載せる）。
     *
     * @param list<Card> $cards
     * @return array<int, int>
     */
    public function returnToDeck(array $cards, int $playerId, bool $shuffle): array
    {
        $ids = [];
        foreach ($cards as $card) {
            $attached = $this->attachedTo($card);
            $this->move($card, Zone::Deck, $playerId);
            $ids[] = $card->id;
            foreach ($attached as $a) {
                $ids[] = $a->id;
            }
        }
        $map = $this->hideIds($this->getMany($ids));
        if ($shuffle) {
            $this->shuffleZone(Zone::Deck, $playerId);
        }
        return $map;
    }

    /**
     * 付加カードを 046 に付ける。
     */
    public function attach(Card $host, Card $card): void
    {
        $this->place($card->id, Zone::Attached, $host->id, 1);
    }

    /**
     * 付加カードを 046 から外し、指定の置き場所へ動かす（帰還フェイズ②）。
     */
    public function detach(Card $card, Zone $zone, int $arg = 0): void
    {
        $this->place($card->id, $zone, $arg, $this->nextTopOrder($zone, $arg));
    }

    /**
     * カードの面（カード番号）を書き換える。お守りの裏返し（A111。表と裏が組の両面 1 枚。021 §8-1）に使う。
     */
    public function setCardNo(Card $card, int $cardNo): void
    {
        $this->db->execute(sprintf(
            'UPDATE `card` SET `card_no` = %d WHERE `card_id` = %d',
            $cardNo,
            $card->id,
        ));
    }

    public function setSideways(Card $card, bool $sideways): void
    {
        $this->db->execute(sprintf(
            'UPDATE `card` SET `card_sideways` = %d WHERE `card_id` = %d',
            $sideways ? 1 : 0,
            $card->id,
        ));
    }

    // ---- シャッフル・ID ----

    public function shuffleDeck(int $playerId): void
    {
        $this->shuffleZone(Zone::Deck, $playerId);
    }

    /**
     * 置き場所の order を 0 から振り直して並べ替える。結果の順序は通知にもログにも出さない。
     */
    public function shuffleZone(Zone $zone, int $arg = 0): void
    {
        $ids = array_map(static fn(Card $c): int => $c->id, $this->list($zone, $arg));
        $this->setOrders(DeckMath::shuffleList($ids, $this->rand));
    }

    /**
     * 指定した ID の順に order を 0, 1, 2, ... にする（初期の探査山札などの作成後の並び替え用）。
     *
     * @param list<int> $ids
     */
    public function setOrders(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $cases = [];
        foreach ($ids as $order => $id) {
            $cases[] = sprintf('WHEN %d THEN %d', $id, $order);
        }
        $this->db->execute(
            'UPDATE `card` SET `card_order` = CASE `card_id` ' . implode(' ', $cases) . ' END '
            . 'WHERE `card_id` IN (' . implode(',', array_map('intval', $ids)) . ')',
        );
    }

    /**
     * ItemManager の changeIds() 相当（007 §7.4）。渡したカードの ID を乱数で並べ替えた順に新しい ID へ付け替える。
     * 新しい ID は現在の最大値の次から振る。付加カード（location_arg が付け先の ID）の参照も更新する。
     * 戻り値は古い ID から新しい ID への対応。通知に載せない。
     *
     * @param list<Card>|array<int, Card> $cards
     * @return array<int, int>
     */
    public function hideIds(array $cards): array
    {
        $oldIds = array_map(static fn(Card $c): int => $c->id, array_values($cards));
        $oldIds = DeckMath::shuffleList($oldIds, $this->rand);
        $next = (int) $this->db->value('SELECT COALESCE(MAX(`card_id`), 0) FROM `card`') + 1;
        $map = [];
        foreach ($oldIds as $old) {
            $map[$old] = $next++;
        }
        foreach ($map as $old => $new) {
            $this->db->execute("UPDATE `card` SET `card_location_arg` = $new "
                . "WHERE `card_location` = 'attached' AND `card_location_arg` = $old");
            $this->db->execute("UPDATE `card` SET `card_id` = $new WHERE `card_id` = $old");
        }
        return $map;
    }

    // ---- 内部 ----

    /**
     * @return array<int, Card>
     */
    private function fetch(string $tail): array
    {
        $result = [];
        foreach ($this->db->rows('SELECT ' . self::COLUMNS . ' FROM `card` ' . $tail) as $row) {
            $card = Card::fromRow($row);
            $result[$card->id] = $card;
        }
        return $result;
    }

    private function place(int $id, Zone $zone, int $arg, int $order): void
    {
        $this->db->execute(sprintf(
            "UPDATE `card` SET `card_location` = '%s', `card_location_arg` = %d, `card_order` = %d, "
            . '`card_sideways` = 0 WHERE `card_id` = %d',
            $zone->value,
            $arg,
            $order,
            $id,
        ));
    }

    private function nextTopOrder(Zone $zone, int $arg): int
    {
        return DeckMath::topOrder($this->extreme('MAX', $zone, $arg, null));
    }

    /**
     * 置き場所の order の最大または最小（空なら null）。$exceptId のカードは除く。
     */
    private function extreme(string $fn, Zone $zone, ?int $arg, ?int $exceptId): ?int
    {
        $sql = "SELECT $fn(`card_order`) FROM `card` WHERE " . DeckMath::where($zone, $arg);
        if ($exceptId !== null) {
            $sql .= ' AND `card_id` <> ' . $exceptId;
        }
        $v = $this->db->value($sql);
        return $v === null ? null : (int) $v;
    }
}
