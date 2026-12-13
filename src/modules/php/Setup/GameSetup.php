<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Setup;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\DeckMath;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardCategory;
use Bga\Games\MinimumJourney\Material\CardDefinition;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\CardSet;

/**
 * ゲームの準備（仕様書 001 §3、007 §5.3）。BGA の Table に依存しない部分を切り出したクラス。
 * Game::setupNewGame が席順のプレイヤー ID とオプション値を渡して run() を呼ぶ。
 * テストでは CardRepository と GlobalValues を差し替えて直接呼ぶ。
 */
final class GameSetup
{
    /** ゲームオプション 100: お守りの面（007 §13.1） */
    public const OPTION_CHARM_SIDE = 100;
    /** ゲームオプション 101: 名声合計の表示（007 §13.1）。セットアップでは使わない */
    public const OPTION_SHOW_FAME = 101;
    /** ゲームオプション 102: 自分の山札一覧の表示（007 §13.1）。1＝Off、2＝On（既定）。セットアップでは使わない */
    public const OPTION_VIEW_DRAW_PILE = 102;

    /** ゲームオプション 103: 拡張（1 = STANDARD のみ、2 = STANDARD + ABYSS。021 §12-1）。値の意味は `GameVariant` */
    public const OPTION_EXPANSION = 103;
    /** ゲームオプション 104: コスト 10 の探査山札（1 = No、2 = Yes。ABYSS を入れるときだけ有効） */
    public const OPTION_COST10 = 104;
    /** ゲームオプション 105: 探査カードの選び方（1 = 全部から、2 = ABYSS を優先） */
    public const OPTION_CARD_SELECTION = 105;
    /** ゲームオプション 106: （強）のお守りの面（1 = 門出のお守り A155、2 = 招福のお守り A156。5〜6 人のゲームだけ） */
    public const OPTION_STRONG_CHARM = 106;

    /**
     * ゲームオプション 103〜105（ABYSS）を読むか。gameoptions.jsonc にまだ定義していない間は読まない（STANDARD だけ。
     * 定義していない番号を本物のフレームワークで読んだときの挙動が確かめられていないため。021 未確定 No.43）。
     * テストは true にして、注入した値を読む。オプションを卓に出すタスクで、gameoptions.jsonc の定義と同時に既定を true にする。
     */
    public static bool $abyssOptionsDefined = false;

    public const CHARM_SAFE_PASSAGE = 1;
    public const CHARM_MISFORTUNE_WARDING = 2;

    /**
     * 探査山札のコスト（小さい順）の 5A の既定。コスト 10 は 5C。ゲームの値は `GlobalValues::exploreCosts()` で読む
     * （`setupNewGame` がこの既定を書く。古いテーブルは値がなく、この既定を返す。021 §7-1）。
     */
    public const EXPLORE_COSTS = [2, 4, 6, 8];

    /** コスト 10（深淵。ABYSS のコスト 10 の探査山札。021 §7-1） */
    public const COST_ABYSS = 10;

    /**
     * 探査山札の規定枚数（人数 => コスト => 枚数。016 §3-9 の表。018 §2-3 S-7）。
     * 2 人用ルール（AI）は席が 3 つ（人 2 人 + AI）になるので、run() は 3 を受け取り、3 人の列を使う（020 §3-1）。
     * 2 人の列は 3 人と同じ値だが使わない。コスト 10 は ABYSS（5C）の枚数で、5A・5B は使わない（既定のコストにない）。
     * run() が受けるのは 3〜6 席（5〜6 席は ABYSS・コスト 10 を入れる）。
     */
    public const QUOTAS = [
        2 => [2 => 13, 4 => 13, 6 => 10, 8 => 8, 10 => 6],
        3 => [2 => 13, 4 => 13, 6 => 10, 8 => 8, 10 => 6],
        4 => [2 => 15, 4 => 15, 6 => 12, 8 => 10, 10 => 8],
        5 => [2 => 18, 4 => 18, 6 => 15, 8 => 12, 10 => 10],
        6 => [2 => 21, 4 => 21, 6 => 18, 8 => 14, 10 => 12],
    ];

    /**
     * 探査場の列の規定枚数（人数 => コスト => 枚数。016 §3-9 の表のかっこの中）。QUOTAS と同じ形。
     */
    public const ROW_SIZES = [
        2 => [2 => 3, 4 => 3, 6 => 2, 8 => 2, 10 => 2],
        3 => [2 => 3, 4 => 3, 6 => 2, 8 => 2, 10 => 2],
        4 => [2 => 4, 4 => 3, 6 => 2, 8 => 2, 10 => 2],
        5 => [2 => 4, 4 => 4, 6 => 3, 8 => 2, 10 => 2],
        6 => [2 => 5, 4 => 4, 6 => 3, 8 => 2, 10 => 2],
    ];

    /** 初期カードの絵柄の組の数（国旗 6・乗組員 12・初期探査船 6 種。018 §8-3） */
    public const STARTER_ART_SETS = 6;

    /** run() が受ける席の数（人だけの 3〜6 人、または人 2 人 + AI の 3 席。020 §3-1） */
    public const SUPPORTED_PLAYER_COUNTS = [3, 4, 5, 6];

    // 5C 用のゲームオプション番号（一度使った番号は使い回さない。018 §10-2）。103〜106 の値の読み取りは実装した（I-46b・I-47）が、
    // gameoptions.jsonc にはまだ出さない（卓の設定画面に出すのは、画面と通しのテストがそろった後の別のタスク）:
    //   103 = 拡張（STANDARD のみ / + ABYSS）、104 = コスト 10 の段、105 = 漂流カードの選び方、106 = 強いお守りの面（I-47）

    /**
     * 最も遠い探査山札のコストの 5A の既定（8）。ゲームの値は `GlobalValues::farthestCost()` で読む（018 §2-3 S-5）。
     */
    public static function farthestCost(): int
    {
        return max(self::EXPLORE_COSTS);
    }

    /** @var callable(int, int): int */
    private $rand;

    /**
     * @param callable(int, int): int|null $rand 乱数（両端を含む）。null なら bga_rand
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly GlobalValues $globals,
        ?callable $rand = null,
    ) {
        $this->rand = $rand ?? static fn(int $min, int $max): int => bga_rand($min, $max);
    }

    /**
     * ゲームオプション 100 の値（null なら既定）からお守りのカード番号を返す。
     */
    public static function charmCardNo(?int $optionValue): int
    {
        return $optionValue === self::CHARM_MISFORTUNE_WARDING
            ? CardKey::WardCharm->typeId()
            : CardKey::SafeVoyageCharm->typeId();
    }

    /**
     * （強）のお守りのカード番号（`GameVariant::$strongCharm`。1 = 門出のお守り A155、2 = 招福のお守り A156）。
     */
    public static function strongCharmCardNo(int $strongCharm): int
    {
        return $strongCharm === GameVariant::STRONG_FORTUNE
            ? CardKey::FortuneCharm->typeId()
            : CardKey::SendOffCharm->typeId();
    }

    /**
     * 準備を行う。card テーブルとグローバル値が空であることを前提にする。
     *
     * 人が 2 人のときは、席順の末尾に AI（AiSeat::ID）を足した 3 席を渡す（020 §3-1）。席が 3 つの 3 人用の準備になり、
     * お守りの初期の持ち主は人の 2 人から無作為に選ぶ（AI は初期の持ち主にならない。016 No.14）。
     *
     * @param list<int> $playerIds 席順（player_no の昇順。AI がいれば末尾）のプレイヤー ID
     * @param int|null $charmOption ゲームオプション 100 の値。null なら既定（航路安全）
     * @param GameVariant|null $variant ABYSS・コスト 10・探査カードの選び方（null なら STANDARD だけ。021 §12-1・§7）
     */
    public function run(array $playerIds, ?int $charmOption = null, ?GameVariant $variant = null): void
    {
        $variant ??= GameVariant::standard();
        $count = count($playerIds);
        if (!in_array($count, self::SUPPORTED_PLAYER_COUNTS, true)) {
            throw new \InvalidArgumentException("unsupported number of players: $count");
        }
        if ($count >= GameVariant::ALWAYS_ABYSS_FROM && !($variant->abyss && $variant->cost10)) {
            // 5〜6 席は ABYSS とコスト 10 が必須（016 §3-9）。呼び出し側（Game::mjGameOptions）が人数で決める
            throw new \InvalidArgumentException("$count players need ABYSS and cost 10");
        }

        $this->globals->initialize();
        $this->globals->setExploreCosts($variant->cost10 ? [...self::EXPLORE_COSTS, self::COST_ABYSS] : self::EXPLORE_COSTS);
        $this->globals->setAbyss($variant->abyss);
        $this->globals->setCost10($variant->cost10);
        $this->globals->setCardSelection($variant->cardSelection);
        $this->createStarterDecks($playerIds);
        $this->createExploreDecks($count, $variant);
        $this->createUnknownBandAndCharm($playerIds, self::charmCardNo($charmOption), self::unknownKey($count, $variant), $variant);

        // 作成順と ID の相関を消す（山の中身を ID から推測させない。007 §7.4）
        $all = [];
        foreach (Zone::cases() as $zone) {
            array_push($all, ...$this->cards->list($zone));
        }
        $this->cards->hideIds($all);
    }

    /**
     * 初期デッキ（国旗 1・乗組員 2・初期探査船 1）を配り、絵柄を割り当て、山札をシャッフルする。
     * 人数分の番号 k を 1〜6 から重ならないよう無作為に選んで席に配り、国旗は k、乗組員は 2k-1 と 2k、初期探査船は k
     * （018 §8-3、017 U-11、019 §3.9）。
     *
     * @param list<int> $playerIds
     */
    private function createStarterDecks(array $playerIds): void
    {
        $ks = DeckMath::shuffleList(range(1, self::STARTER_ART_SETS), $this->rand);

        foreach ($playerIds as $seat => $playerId) {
            $k = $ks[$seat];
            $this->cards->create(CardKey::Flag->typeId(), $k, Zone::Deck, $playerId);
            $this->cards->create(CardKey::Crew->typeId(), 2 * $k - 1, Zone::Deck, $playerId);
            $this->cards->create(CardKey::Crew->typeId(), 2 * $k, Zone::Deck, $playerId);
            $this->cards->create(CardKey::StarterShip->typeId(), $k, Zone::Deck, $playerId);
            $this->cards->shuffleDeck($playerId);
        }
    }

    /**
     * 使う Unknown（未確認帯域）のカード（021 §7-3、QA Q105）。コスト 10 なしは無印（156）、3〜4 席でコスト 10 ありは II（A153）、
     * 5〜6 席は III（A154）。
     */
    private static function unknownKey(int $seats, GameVariant $variant): CardKey
    {
        return match (true) {
            $seats >= GameVariant::ALWAYS_ABYSS_FROM => CardKey::UnknownIii,
            $variant->cost10 => CardKey::UnknownIi,
            default => CardKey::Unknown,
        };
    }

    /**
     * そのコストの探査カードの候補から、規定枚数を選ぶ（021 §7-2）。STANDARD だけのゲームは、従来どおり STANDARD のカードを
     * シャッフルして先頭から取る（乱数の呼び出しを変えない）。ABYSS を入れるゲームは、選び方（105）に従う。
     *
     * @return list<CardDefinition>
     */
    private function pickExploreCards(int $cost, int $quota, GameVariant $variant): array
    {
        if (!$variant->abyss) {
            $definitions = DeckMath::shuffleList(CardDefinitions::byCost($cost), $this->rand);
            if (count($definitions) < $quota) {
                throw new \LogicException("not enough cards for cost $cost: need $quota");
            }
            return array_slice($definitions, 0, $quota);
        }

        $isDrift = static fn(CardDefinition $c): bool => $c->category === CardCategory::Drift;
        $abyss = array_values(array_filter(CardDefinitions::byCost($cost, CardSet::Abyss), $isDrift));
        $standard = array_values(array_filter(CardDefinitions::byCost($cost, CardSet::Standard), $isDrift));
        if (count($abyss) + count($standard) < $quota) {
            throw new \LogicException("not enough cards for cost $cost: need $quota");
        }

        if ($variant->cardSelection === GameVariant::SELECTION_PREFER_ABYSS) {
            // ABYSS のカードを先に全部入れ、足りない分を STANDARD から無作為に足す。ABYSS が規定枚数を超えるなら ABYSS から無作為に選ぶ
            if (count($abyss) >= $quota) {
                return array_slice(DeckMath::shuffleList($abyss, $this->rand), 0, $quota);
            }
            $rest = $quota - count($abyss);
            return [...$abyss, ...array_slice(DeckMath::shuffleList($standard, $this->rand), 0, $rest)];
        }

        // 全部から: STANDARD と ABYSS をコストごとに合わせた全部から無作為に選ぶ（コスト 10 は ABYSS だけ）
        return array_slice(DeckMath::shuffleList([...$standard, ...$abyss], $this->rand), 0, $quota);
    }

    /**
     * 漂流カードをコスト別の探査山札にする（規定枚数を無作為に選ぶ。選ばれなかったカードは作らない）。
     * 各探査山札の上から列の枚数をめくって列を公開する。
     */
    private function createExploreDecks(int $playerCount, GameVariant $variant): void
    {
        $farthest = 0;
        $total = 0;
        foreach ($this->globals->exploreCosts() as $cost) {
            $quota = self::QUOTAS[$playerCount][$cost];
            foreach ($this->pickExploreCards($cost, $quota, $variant) as $definition) {
                $this->cards->create((int) $definition->cardNo, 0, Zone::ExploreDeck, $cost);
            }
            $this->cards->shuffleZone(Zone::ExploreDeck, $cost);

            // スロット 0 が探査山札からいちばん遠い端。遠い方から順にめくったカードを置く（018 §10-1）
            $rowSize = self::ROW_SIZES[$playerCount][$cost];
            foreach ($this->cards->peekTop(Zone::ExploreDeck, $cost, $rowSize) as $slot => $card) {
                $this->cards->move($card, Zone::Row, $cost, $slot);
            }

            $remaining = $this->cards->count(Zone::ExploreDeck, $cost);
            $total += $remaining;
            if ($cost === $this->globals->farthestCost()) {
                $farthest = $remaining;
            }
        }
        $this->globals->setFarthestPileInitial($farthest);
        $this->globals->setPilesInitialTotal($total);
    }

    /**
     * 未確認帯域（156・A153・A154 のどれか）を探査場に置き、選ばれた面のお守りを初期所持者（人からランダム）に渡す。
     * 5〜6 席は（強）のお守りを無作為な人に、（弱）のお守りをその左隣（席順で次の席。末尾の次は先頭。016 §2-3・Q589）に渡す。
     * 獲得時効果は発動しない（001 Q-4・Q101）。
     *
     * @param list<int> $playerIds
     */
    private function createUnknownBandAndCharm(array $playerIds, int $charmCardNo, CardKey $unknown, GameVariant $variant): void
    {
        $this->cards->create($unknown->typeId(), 0, Zone::Unknown);
        // 人だけから選ぶ（AI のいない 3〜4 人では全員。乱数の呼び出しは従来と同じ）
        $humans = AiSeat::humans($playerIds);
        $index = ($this->rand)(0, count($humans) - 1);
        if (count($playerIds) < GameVariant::ALWAYS_ABYSS_FROM) {
            $this->cards->create($charmCardNo, 0, Zone::Amulet, $humans[$index]);
            return;
        }
        // 5〜6 席は AI がいないので、$humans は席順そのもの
        $this->cards->create(self::strongCharmCardNo($variant->strongCharm), 0, Zone::Amulet, $humans[$index]);
        $this->cards->create($charmCardNo, 0, Zone::Amulet, $humans[($index + 1) % count($humans)]);
    }
}
