<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength
// 生成物。手で編集しない。`node scripts/import-revised-cards.mjs --source <revision のチェックアウト>` で作る（018 §3-4）。
// 入力の SHA-256:
//   bbe7825deae34f16386574056122c977f441e4ddcf17bd11154a5cb00f0d6fcc  data/cards_v2.csv
//   002de65b0ed6df9cef51535ee758e5a63651aa91becb0785500d3ee9b7ad04dd  data/card_renumber.csv
//   10f84c7ab187669a664ad9a33e50662900b0229ab73ad24d9f590a1c5b0aae9f  data/en/cards.csv
//   0d8f11787ab6a48c852bbffb9924c4dbc6857d8c557d742d129ae96b570c581b  data/en/flavor.csv
//   a5a6e2b0ff92e37a01df66d3b9c24d65e5c7b98e91991788a6615d40ffca34c1  data/icon_tokens.csv
//   bc0564670c1c42b06ca07e01019ccd13f0716ed876bdda416afee585df789ee8  data/amulets.csv
//   d9f1ab438b7de00a74923d4d0f592d179dec5817bda2beb25b6bf6d2dbad3ca4  card-effects.json

namespace Bga\Games\MinimumJourney\Material;

/**
 * 改訂版 STANDARD 58 種と ABYSS 56 種のカードの静的な定義（017 §4・§6、018 §4、021 §3）。typeId（K-1）の昇順。
 *
 * 一覧を返す関数（`all`・`byCost`・`bySymbol`・`byCategory`・`byTrigger`・`totalCount`）は、既定で STANDARD だけを返す。
 * ABYSS のカードがゲームのどこからも使われない（ゲームオプションで選べるのは 5C の最後。021 §15-2）ようにするため。
 * ABYSS を引くときは `CardSet::Abyss` を、全セットを引くときは null を渡す。`get`・`getById` は、セットによらず引ける。
 */
final class CardDefinitions
{
    /** @var array<string, CardDefinition>|null 全セットのカード。カード番号（typeId を 3 桁以上にした文字列）=> 定義 */
    private static ?array $cache = null;

    /**
     * カード番号（STANDARD は '001'〜'058'、ABYSS は '1001'〜'1056'。typeId を 3 桁に 0 埋めした文字列）で定義を引く。
     * セットによらず引ける。存在しなければ null。
     */
    public static function get(string $cardNo): ?CardDefinition
    {
        return self::everything()[$cardNo] ?? null;
    }

    /**
     * 英語識別子（CardKey の値）で定義を引く。セットによらず引ける。存在しなければ null。
     */
    public static function getById(string $id): ?CardDefinition
    {
        foreach (self::everything() as $card) {
            if ($card->id === $id) {
                return $card;
            }
        }
        return null;
    }

    /**
     * 指定のセットの全カード（typeId の昇順、カード番号がキー）。既定は STANDARD だけ。null なら全セット。
     *
     * @return array<string, CardDefinition>
     */
    public static function all(?CardSet $set = CardSet::Standard): array
    {
        $everything = self::everything();
        if ($set === null) {
            return $everything;
        }
        return array_filter($everything, static fn(CardDefinition $c): bool => $c->set === $set);
    }

    /**
     * 探査コスト別のカード。お守りは $cost = null で引く。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function byCost(?int $cost, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => $c->cost === $cost,
        ));
    }

    /**
     * 指定のシンボルを（複数のうち 1 つでも）持つカード。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function bySymbol(Symbol $symbol, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => $c->hasSymbol($symbol),
        ));
    }

    /**
     * 指定の区分のカード。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function byCategory(CardCategory $category, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => $c->category === $category,
        ));
    }

    /**
     * 指定の発動条件の効果を持つカード。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function byTrigger(Trigger $trigger, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => in_array($trigger, $c->triggers(), true),
        ));
    }

    /**
     * 物理的な総枚数（STANDARD は 78 枚になる）。お守りは表と裏が両面 1 枚なので、組を 1 枚と数える。既定は STANDARD だけ。
     */
    public static function totalCount(?CardSet $set = CardSet::Standard): int
    {
        $total = 0;
        $charms = 0;
        foreach (self::all($set) as $c) {
            if ($c->category === CardCategory::CharmCard) {
                $charms++;
            } else {
                $total += $c->count;
            }
        }
        return $total + intdiv($charms, 2);
    }

    /**
     * 全セットのカード（キャッシュ）。
     *
     * @return array<string, CardDefinition>
     */
    private static function everything(): array
    {
        return self::$cache ??= self::build();
    }

    /**
     * @param list<Symbol> $symbols
     * @param list<EffectDefinition> $effects
     */
    private static function card(
        CardKey $key,
        string $printedId,
        string $nameEn,
        string $nameJa,
        array $symbols,
        ?int $cost,
        int $power,
        int $fame,
        array $effects = [],
        int $count = 1,
        ?string $subtype = null,
        CardSet $set = CardSet::Standard,
        bool $returnDock = false,
        ?AmuletStrength $amuletStrength = null,
        ?CardKey $amuletBack = null,
    ): CardDefinition {
        // 区分は番号の範囲でなく、種別（初期カード）とシンボル（未確認帯域・お守り）で決める（018 §3-5）
        $category = match (true) {
            $subtype !== null => CardCategory::Starter,
            $symbols === [Symbol::Unknown] => CardCategory::UnknownBand,
            $symbols === [Symbol::Amulet] => CardCategory::CharmCard,
            default => CardCategory::Drift,
        };
        // 絵柄の数は枚数と同じ（初期カードは絵柄違い。他は 1）
        return new CardDefinition(
            $key->cardNo(),
            $key->value,
            $printedId,
            $nameEn,
            $nameJa,
            $category,
            $symbols,
            $cost,
            $power,
            $fame,
            $count,
            $count,
            $effects,
            $subtype,
            $set,
            $returnDock,
            $amuletStrength,
            $amuletBack,
        );
    }

    /**
     * @return array<string, CardDefinition>
     */
    private static function build(): array
    {
        $cards = [
            self::card(CardKey::Flag, '101', 'Flag', '国旗', [Symbol::Earth], 0, 0, 3, [], 6, 'flag'),
            self::card(CardKey::Crew, '102', 'Crew', '乗組員', [Symbol::Earth], 0, 1, 2, [], 12, 'crew'),
            self::card(CardKey::StarterShip, '103', 'Starter Ship', '初期探査船', [Symbol::Earth], 0, 2, 1, [], 6, 'ship'),
            self::card(CardKey::ColonyCamp, '107', 'Colony Camp', 'コロニーキャンプ', [Symbol::SolarSystem], 2, 2, 0, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::AcquireExcludePrep, ['min' => 1, 'max' => 1], choice: ['state' => 45, 'action' => 'actExcludePrepCard']),
            ]),
            self::card(CardKey::RobotArm, '105', 'Robot Arm', 'ロボットアーム', [Symbol::SolarSystem], 2, 2, 0, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckTopPeek, ['n' => 2, 'mode' => 'REORDER'], choice: ['state' => 35, 'action' => 'actArrangeTop']),
            ]),
            self::card(CardKey::TornMap, '106', 'Torn Map', '破れた地図', [Symbol::SolarSystem], 2, 2, 0, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -1, 'scope' => 'EXPLORE_FIELD', 'symbol_filter' => ['MILKY_WAY', 'LANIAKEA']], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::LaserSight, '108', 'Laser Sight', 'レーザー照準器', [Symbol::SolarSystem], 2, 2, 1, [
                new EffectDefinition(Trigger::Draw, 3, EffectKind::LockRowCard, choice: ['state' => 34, 'action' => 'actChooseLockedCard']),
            ]),
            self::card(CardKey::ObservationSatellite, '111', 'Observation Satellite', '観測衛星', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::CopyDrawEffect, optional: true, choice: ['state' => 32, 'action' => 'actChooseCopySource']),
            ]),
            self::card(CardKey::FickleDrill, '109', 'Fickle Drill', '気まぐれなドリル', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::ReturnAndRedraw, ['selector' => 'PREV_CARD'], optional: true, choice: ['state' => 35, 'action' => 'actYesNo']),
            ]),
            self::card(CardKey::LeanDevManual, '110', 'Lean Dev Manual', '効率的な開発マニュアル', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckTopPeek, ['n' => 1, 'mode' => 'TOP_OR_BOTTOM'], choice: ['state' => 35, 'action' => 'actTopOrBottom']),
            ]),
            self::card(CardKey::WideAreaRadar, '113', 'Wide-Area Radar', '広範囲レーダー', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Exploring, 3, EffectKind::AddPileTopToRow, optional: true, exploringStage: ExploringStage::StartAction, choice: ['state' => 42, 'action' => 'actUseOnExplore']),
            ]),
            self::card(CardKey::TowableContainer, '114', 'Towable Container', '牽引可能コンテナ', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::AdditionalExplore, optional: true, exploringStage: ExploringStage::Ongoing, choice: ['state' => 43, 'action' => 'actExplore']),
            ]),
            self::card(CardKey::LocalMap, '115', 'Local Map', '局所的な地図', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -2, 'scope' => 'EXPLORE_FIELD', 'this_turn_only' => true], optional: true, exploringStage: ExploringStage::StartAction, choice: ['state' => 42, 'action' => 'actUseOnExplore']),
            ]),
            self::card(CardKey::Recycler, '112', 'Recycler', 'リサイクル装置', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::ReturnAndRedraw, ['selector' => 'SYMBOL_CARDS', 'symbol' => 'EARTH'], optional: true, choice: ['state' => 35, 'action' => 'actYesNo']),
            ]),
            self::card(CardKey::RoverProbe, '116', 'Rover Probe', 'ローバー探査機', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -2, 'scope' => 'EXPLORE_FIELD', 'condition' => 'MIN_OUTPUT'], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::PatriotRobot, '117', 'Patriot Robot', '愛国ロボット', [Symbol::SolarSystem], 2, 2, 1, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'HAS_CARD_IN_PREP', 'subtype' => 'flag', 'amount' => 3]),
            ]),
            self::card(CardKey::RelayCamera, '118', 'Relay Camera', '中継カメラ', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'HAS_CARD_BEFORE', 'subtype' => 'crew', 'amount' => 2]),
            ]),
            self::card(CardKey::GambleCharger, '104', 'Gamble Charger', 'ギャンブルチャージャー', [Symbol::SolarSystem], 2, 0, 1, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'INDEX_IN_PREP', 'max' => 5]),
            ]),
            self::card(CardKey::OreMixer, '121', 'Ore Mixer', '鉱石ミキサー', [Symbol::MilkyWay], 4, 2, 4, [
                new EffectDefinition(Trigger::PowerChange, 4, EffectKind::PowerRewrite, ['target' => 'next'], fameChangeExempt: true),
            ]),
            self::card(CardKey::SolarSurveyManual, '120', 'Solar Survey Manual', '太陽系探査マニュアル', [Symbol::MilkyWay], 4, 2, 3, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckSearchToTop, ['symbol' => 'SOLAR_SYSTEM'], optional: true, choice: ['state' => 35, 'action' => 'actPickFromDeck']),
            ]),
            self::card(CardKey::VirgoClusterMap, '122', 'Virgo Cluster Map', '乙女座銀河団の地図', [Symbol::MilkyWay], 4, 2, 4, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -1, 'scope' => 'EXPLORE_FIELD', 'symbol_filter' => ['VIRGO_CLUSTER']], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::Microsatellite, '125', 'Microsatellite', '小型衛星', [Symbol::MilkyWay], 4, 2, 2, [
                new EffectDefinition(Trigger::PowerChange, 1, EffectKind::PowerSelfBonus, ['rule' => 'PREP_COUNT_LE_LEFT_NEIGHBOR', 'amount' => 1]),
            ]),
            self::card(CardKey::TrustyJoystick, '126', 'Trusty Joystick', 'こだわりの操縦桿', [Symbol::MilkyWay], 4, 2, 2, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'PREV_LACKS_SYMBOL', 'symbol' => 'SOLAR_SYSTEM', 'amount' => 1]),
            ]),
            self::card(CardKey::FuelOverflow, '127', 'Fuel Overflow', '溢れ出る燃料', [Symbol::MilkyWay], 4, 3, 2, [
                new EffectDefinition(Trigger::Draw, 3, EffectKind::ExtraPrepareFinished),
            ]),
            self::card(CardKey::CloudedTelescope, '129', 'Clouded Telescope', '曇った宇宙望遠鏡', [Symbol::MilkyWay], 4, 3, 3, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::ExploreBan, ['scope' => 'ROW', 'except' => 'UNKNOWN'], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::BruteEngine, '130', 'Brute Engine', '大振りエンジン', [Symbol::MilkyWay], 4, 3, 3, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::ExploreBan, ['scope' => 'EXPLORE_FIELD', 'max_cost' => 4], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::ExpiringSpaceFood, '131', 'Expiring Space Food', '賞味期限が近い宇宙食', [Symbol::MilkyWay], 4, 3, 4, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => 1, 'scope' => 'EXPLORE_FIELD', 'condition' => 'LAST_IN_ORDER'], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::MemoryAlbum, '128', 'Memory Album', '思い出のアルバム', [Symbol::MilkyWay], 4, 3, 3, [
                new EffectDefinition(Trigger::Draw, 1, EffectKind::NextChoiceRestriction, ['mode' => 'DRAW_ONLY']),
            ]),
            self::card(CardKey::SafetyLock, '132', 'Safety Lock', '安全装置', [Symbol::MilkyWay], 4, 4, 2, [
                new EffectDefinition(Trigger::Draw, 1, EffectKind::NextChoiceRestriction, ['mode' => 'STOP_ONLY']),
            ]),
            self::card(CardKey::NuclearBooster, '133', 'Nuclear Booster', '核熱ブースター', [Symbol::MilkyWay], 4, 4, 3, [
                new EffectDefinition(Trigger::PowerChange, 3, EffectKind::PowerNegate, ['target' => 'prev']),
            ]),
            self::card(CardKey::UnbreakableMirror, '119', 'Unbreakable Mirror', '割れない鏡', [Symbol::MilkyWay], 4, 1, 3, [
                new EffectDefinition(Trigger::PowerChange, 1, EffectKind::PowerReference, ['target' => 'prev', 'max' => 4]),
            ]),
            self::card(CardKey::PedalGenerator, '123', 'Pedal Generator', '人力発電機', [Symbol::MilkyWay], 4, 2, 1, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'COUNT_SYMBOL', 'symbol' => 'EARTH', 'max' => 3]),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'COUNT_SYMBOL', 'symbol' => 'EARTH', 'per' => 2], readsDeck: true),
            ]),
            self::card(CardKey::SolarArray, '124', 'Solar Array', '太陽光発電設備', [Symbol::MilkyWay], 4, 2, 1, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'COUNT_SYMBOL', 'symbol' => 'SOLAR_SYSTEM', 'max' => 2]),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'COUNT_SYMBOL', 'symbol' => 'SOLAR_SYSTEM', 'per' => 2], readsDeck: true),
            ]),
            self::card(CardKey::DustVacuum, '136', 'Dust Vacuum', '粉塵バキューマ', [Symbol::VirgoCluster], 6, 3, 2, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::FreeAcquire, ['max_cost' => 4], choice: ['state' => 46, 'action' => 'actFreeAcquire']),
            ]),
            self::card(CardKey::MilkyWaySurveyManual, '137', 'Milky Way Survey Manual', '天の川探査マニュアル', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckSearchToTop, ['symbol' => 'MILKY_WAY'], optional: true, choice: ['state' => 35, 'action' => 'actPickFromDeck']),
            ]),
            self::card(CardKey::PocketWormhole, '138', 'Pocket Wormhole', '簡易ワームホール', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::Draw, 3, EffectKind::SwapRowWithDeckTop, optional: true, choice: ['state' => 33, 'action' => 'actWormhole']),
            ]),
            self::card(CardKey::FluffyBed, '139', 'Fluffy Bed', 'ふかふかのベッド', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -1, 'scope' => 'EXPLORE_FIELD', 'condition' => 'IS_LAST_PREPARED'], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::RoughMap, '141', 'Rough Map', '大まかな地図', [Symbol::VirgoCluster], 6, 3, 4, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -1, 'scope' => 'EXPLORE_FIELD', 'condition' => 'FIRST_IN_ORDER'], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::SignalJammer, '140', 'Signal Jammer', '妨害電波発信機', [Symbol::VirgoCluster], 6, 3, 4, [
                new EffectDefinition(Trigger::Draw, 5, EffectKind::DrawSuppression, suppressRule: 'ALLOW_SYMBOL:VIRGO_CLUSTER'),
            ]),
            self::card(CardKey::PioneersBeacon, '143', 'Pioneer\'s Beacon', '先駆者の道標', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'IS_FIRST_PREPARED', 'amount' => 1]),
                new EffectDefinition(Trigger::Gain, 2, EffectKind::MarkTopAfterShuffle),
            ]),
            self::card(CardKey::PurificationWand, '144', 'Purification Wand', '祓串', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'HOLDS_CHARM', 'amount' => 1]),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'HOLDS_CHARM', 'amount' => 1]),
            ]),
            self::card(CardKey::UpgradePatch, '142', 'Upgrade Patch', 'アップグレードパッチ', [Symbol::VirgoCluster], 6, 3, 2, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'PREV_HAS_SYMBOL', 'symbols' => ['SOLAR_SYSTEM', 'MILKY_WAY'], 'amount' => 1]),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'PAIR_SYMBOLS', 'symbols' => ['SOLAR_SYSTEM', 'MILKY_WAY']], readsDeck: true),
            ]),
            self::card(CardKey::RunawayTeleportPod, '145', 'Runaway Teleport Pod', '暴走転送ポッド', [Symbol::VirgoCluster], 6, 4, 4, [
                new EffectDefinition(Trigger::Draw, 4, EffectKind::ReturnDrawnCard, optional: true, choice: ['state' => 31, 'action' => 'actDecideReturn']),
            ]),
            self::card(CardKey::KnowledgeDatabase, '134', 'Knowledge Database', 'ナレッジデータベース', [Symbol::VirgoCluster], 6, 0, 3, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'PREP_COUNT', 'amount' => 1, 'max' => 5]),
            ]),
            self::card(CardKey::UpgradeParts, '135', 'Upgrade Parts', 'アップグレードパーツ', [Symbol::VirgoCluster], 6, 1, 1, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'KIND_COUNT', 'amount' => 1, 'max' => 3]),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'KIND_COUNT', 'per' => 2], readsDeck: true),
            ]),
            self::card(CardKey::MysteryPart, '146', 'Mystery Part', '何かの部品', [Symbol::Laniakea], 8, 2, 3, [
                new EffectDefinition(Trigger::Draw, 5, EffectKind::AttachCard),
            ]),
            self::card(CardKey::MapToGlory, '148', 'Map to Glory', '栄光への地図', [Symbol::Laniakea], 8, 3, 3, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -2, 'scope' => 'EXPLORE_FIELD', 'symbol_filter' => ['UNKNOWN']], exploringStage: ExploringStage::Ongoing),
            ]),
            self::card(CardKey::GravityInverter, '147', 'Gravity Inverter', '重力反転装置', [Symbol::Laniakea], 8, 3, 3, [
                new EffectDefinition(Trigger::PowerChange, 4, EffectKind::PowerRewrite, ['target' => 'all', 'lacksPowerChange' => true], supersetOf: [CardKey::OreMixer], fameChangeExempt: true),
            ]),
            self::card(CardKey::TimeStopper, '150', 'Time Stopper', '時間停止装置', [Symbol::Laniakea], 8, 3, 4, [
                new EffectDefinition(Trigger::Draw, 1, EffectKind::NextChoiceRestriction, ['mode' => 'LATE_CHOICE'], choice: ['state' => 23, 'action' => 'actSelectPrepLate']),
            ]),
            self::card(CardKey::CosmicSurveyManual, '149', 'Cosmic Survey Manual', '宇宙探査マニュアル', [Symbol::Laniakea], 8, 3, 4, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckSearchToTop, ['symbol' => null], optional: true, choice: ['state' => 35, 'action' => 'actPickFromDeck']),
            ]),
            self::card(CardKey::ZeusMaterial, '151', 'Zeus Material', 'ゼウスマテリアル', [Symbol::Earth, Symbol::SolarSystem, Symbol::MilkyWay, Symbol::VirgoCluster, Symbol::Laniakea], 8, 4, 3, []),
            self::card(CardKey::ScalesOfFate, '152', 'Scales of Fate', '運命の天秤', [Symbol::Laniakea], 8, 4, 4, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckTopPeek, ['n' => 2, 'mode' => 'PICK_TOP_REST_BOTTOM'], choice: ['state' => 35, 'action' => 'actPickOne']),
            ]),
            self::card(CardKey::SuperflareTrigger, '153', 'Superflare Trigger', 'スーパーフレア誘発装置', [Symbol::Laniakea], 8, 4, 5, [
                new EffectDefinition(Trigger::Draw, 5, EffectKind::DrawSuppression, suppressRule: 'ALLOW_SAME_OWNER'),
            ]),
            self::card(CardKey::BigBangSeed, '154', 'Big Bang Seed', 'ビッグバンの種', [Symbol::Laniakea], 8, 4, 5, [
                new EffectDefinition(Trigger::Draw, 6, EffectKind::NextChoiceRestriction, ['mode' => 'FORCE_DRAW_ALL']),
            ]),
            self::card(CardKey::BlackHoleGenerator, '155', 'Black Hole Generator', 'ブラックホール発生機', [Symbol::Laniakea], 8, 4, 6, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::ExcludeFromDeck, ['max' => 2], optional: true, choice: ['state' => 47, 'action' => 'actExcludeDeckCards'], readsDeck: true),
            ]),
            self::card(CardKey::Unknown, '156', 'Unknown', 'Unknown', [Symbol::Unknown], 10, 10, 10, []),
            self::card(CardKey::SafeVoyageCharm, '157', 'Safe Voyage Charm', '航路安全のお守り', [Symbol::Amulet], null, 0, 1, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'ROUND_AT_LEAST', 'round' => 2, 'amount' => 1]),
            ], amuletStrength: AmuletStrength::Weak, amuletBack: CardKey::WardCharm),
            self::card(CardKey::WardCharm, '158', 'Ward Charm', '厄除けのお守り', [Symbol::Amulet], null, 0, 1, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::AcquireExcludePrep, ['min' => 0, 'max' => 1], optional: true, choice: ['state' => 51, 'action' => 'actExcludePrepCard']),
            ], amuletStrength: AmuletStrength::Weak, amuletBack: CardKey::SafeVoyageCharm),
            self::card(CardKey::FundaCrane, 'A101', 'Funda Crane', 'ファンダクレーン', [Symbol::SolarSystem], 2, 2, 1, [
                new EffectDefinition(Trigger::Return, 2, EffectKind::CardDispose, ['source' => 'rig', 'filter' => ['symbol' => 'EARTH'], 'count' => 'any', 'dest' => 'dock']),
            ], set: CardSet::Abyss),
            self::card(CardKey::NaughtyScrewdriver, 'A102', 'Naughty Screwdriver', 'やんちゃなドライバー', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DockTurn, ['from' => 'upright', 'to' => 'sideways', 'count' => ['upTo' => 1]], optional: true, choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::TeleportationEye, 'A103', 'Teleportation Eye', 'テレポーション・アイ', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::CardDispose, ['source' => 'prev', 'count' => 'optional', 'dest' => 'dock', 'then' => ['refill' => 1]], optional: true, choice: ['state' => 27, 'action' => 'actEffectConfirm']),
            ], set: CardSet::Abyss),
            self::card(CardKey::DrowsySecondHand, 'A104', 'Drowsy Second Hand', 'まどろみの秒針', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckTopPeek, ['n' => 1, 'mode' => 'DOCK_OR_RETURN'], choice: ['state' => 27, 'action' => 'actEffectAssign']),
            ], set: CardSet::Abyss),
            self::card(CardKey::MagicHand, 'A105', 'Magic Hand', 'マジックハンド', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::CardDispose, ['source' => 'pile', 'filter' => ['symbol' => 'EARTH'], 'count' => ['exact' => 1], 'dest' => 'dock', 'then' => ['shuffleDeck' => true]], choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::EmergencyButton, 'A106', 'Emergency Button', 'エマージェンシーボタン', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DockMove, ['from' => 'dock', 'to' => 'deckTop', 'count' => ['upTo' => 1]], optional: true, choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::ShortFuseWrench, 'A107', 'Interstellar Express', '星間直行便', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CardDispose, ['source' => 'gained', 'count' => 'optional', 'dest' => 'dock'], optional: true, exploringStage: ExploringStage::Reaction),
            ], set: CardSet::Abyss),
            self::card(CardKey::ShuffleBanana, 'A108', 'Shuffle Banana', 'シャッフルバナナ', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Return, 2, EffectKind::CardDispose, ['source' => 'rig', 'filter' => ['faceUp' => true], 'count' => ['exact' => 1], 'dest' => 'dock']),
            ], set: CardSet::Abyss),
            self::card(CardKey::EverWatchingSkylight, 'A110', 'Ever-Watching Skylight', '常視の天体窓', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::LookTopAnytime),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::SparrowBox, 'A109', 'Sparrow Box', 'スパローボックス', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Banish, 2, EffectKind::GainToTop, ['max_cost' => 6, 'count' => 1, 'from' => 'row_or_pile_top'], choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::MissionarysLastLetter, 'A111', 'Missionary\'s Last Letter', '宣教師の遺筆', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Return, 1, EffectKind::AmuletFlip, ['when' => 'gained'], optional: true),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'HOLDS_CHARM', 'amount' => 1]),
            ], set: CardSet::Abyss),
            self::card(CardKey::AstroHamaya, 'A112', 'Astro Hamaya', 'アストロ破魔矢', [Symbol::SolarSystem], 2, 2, 2, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::AmuletPower, ['amount' => 1], dockedInner: Trigger::PowerChange),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'HOLDS_CHARM', 'amount' => 1]),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::OperatorComms, 'A113', 'Operator Comms', 'オペレーター通信装置', [Symbol::SolarSystem], 2, 3, 1, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => 1, 'scope' => 'EXPLORE_FIELD'], exploringStage: ExploringStage::Ongoing, condition: ['dock' => 'empty']),
            ], set: CardSet::Abyss),
            self::card(CardKey::WeaversTear, 'A114', 'Weaver\'s Tear', '織姫の涙', [Symbol::MilkyWay], 4, 2, 1, [
                new EffectDefinition(Trigger::Dock, 2, EffectKind::GainToTop, ['max_cost' => 4, 'count' => 1, 'from' => 'row_or_pile_top'], choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::MicroGrayHoleMaker, 'A115', 'Micro Gray Hole Maker', '極小グレーホール生成器', [Symbol::MilkyWay], 4, 2, 2, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckTopPeek, ['n' => 1, 'mode' => 'BANISH_OR_RETURN'], choice: ['state' => 27, 'action' => 'actEffectAssign']),
            ], set: CardSet::Abyss),
            self::card(CardKey::VeteransToolkit, 'A116', 'Veteran\'s Toolkit', '熟練の工具キット', [Symbol::MilkyWay], 4, 2, 2, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -1, 'scope' => 'EXPLORE_FIELD'], exploringStage: ExploringStage::Ongoing, condition: ['dock' => 'most']),
            ], set: CardSet::Abyss),
            self::card(CardKey::GiantSeesaw, 'A118', 'Giant Seesaw', '巨大シーソー', [Symbol::MilkyWay], 4, 2, 2, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'DOCK_COUNT', 'amount' => 1, 'max' => 3]),
            ], set: CardSet::Abyss),
            self::card(CardKey::MegaMegaphone, 'A120', 'Mega Megaphone', '特大拡声器', [Symbol::MilkyWay], 4, 3, 3, [
                new EffectDefinition(Trigger::Docked, 3, EffectKind::PrepStopToDraw, ['mode' => 'ON_OWN_DRAW'], optional: true, dockedInner: Trigger::Draw),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::TomeOfTwinSummoning, 'A117', 'Tome of Twin Summoning', 'パラレルサモンの書', [Symbol::MilkyWay], 4, 2, 3, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::DrawTwice, optional: true, dockedInner: Trigger::Draw),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::FailingGps, 'A119', 'Failing GPS', '壊れかけのGPS', [Symbol::MilkyWay], 4, 3, 3, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::ExploreBan, ['scope' => 'ROW', 'except' => 'UNKNOWN'], dockedInner: Trigger::Exploring),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::BlueFlameGuideMap, 'A121', 'Blue Flame Guide Map', '蒼炎のガイドマップ', [Symbol::MilkyWay], 4, 3, 4, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::CostModifier, ['amount' => 1, 'scope' => 'EXPLORE_FIELD'], dockedInner: Trigger::Exploring),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::AutoMaintenanceBot, 'A122', 'Auto-Maintenance Bot', 'オートメンテナンスロボ', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::CardDispose, ['source' => 'pile', 'count' => ['exact' => 1], 'dest' => 'dock', 'then' => ['shuffleDeck' => true]], choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::SwappingBolt, 'A123', 'Swapping Bolt', 'スワッピングボルト', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DockSwapPrep, ['mode' => 'SELF_TO_DOCK'], optional: true),
                new EffectDefinition(Trigger::Docked, 2, EffectKind::DockSwapPrep, ['mode' => 'DRAWN_TO_DOCK'], optional: true, dockedInner: Trigger::Draw),
            ], set: CardSet::Abyss),
            self::card(CardKey::LaunchSiteStock, 'A124', 'Launch Site Stock', '発射施設の株券', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::ExploreStart, 3, EffectKind::TurnOrderAmongEqual, ['by' => 'PREP_COUNT']),
            ], set: CardSet::Abyss),
            self::card(CardKey::EagerConveyor, 'A125', 'Eager Conveyor', '張り切りコンベアー', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::Return, 2, EffectKind::CardDispose, ['source' => 'rig', 'count' => 'any', 'dest' => 'dock']),
            ], set: CardSet::Abyss),
            self::card(CardKey::AnomalySensor, 'A129', 'Anomaly Sensor', '異常検知センサー', [Symbol::VirgoCluster], 6, 3, 4, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::DeckBottomRefill, ['refill' => 1], optional: true, dockedInner: Trigger::Draw),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::RemoteScope, 'A126', 'Remote Scope', 'リモートスコープ', [Symbol::VirgoCluster], 6, 3, 3, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::CostModifier, ['amount' => -1, 'scope' => 'EXPLORE_FIELD'], dockedInner: Trigger::Exploring),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::OtherworldCodex, 'A127', 'Otherworld Codex', '異世界の古文書', [Symbol::VirgoCluster], 6, 3, 4, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DockTurn, ['from' => 'upright', 'to' => 'sideways', 'count' => 'any'], choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::PocketZeroGSphere, 'A128', 'Pocket Zero-G Sphere', '簡易無重力スフィア', [Symbol::VirgoCluster], 6, 3, 4, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::AllOptional, ['scope' => 'RIG_EFFECTS', 'includes_return_dock' => true]),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::PitchBlackMap, 'A130', 'Pitch-Black Map', '真っ黒な地図', [Symbol::Laniakea], 8, 3, 0, [
                new EffectDefinition(Trigger::Exploring, 2, EffectKind::CostModifier, ['amount' => -2, 'scope' => 'EXPLORE_FIELD', 'symbol_filter' => ['LANIAKEA', 'ABYSS']], exploringStage: ExploringStage::Ongoing),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'COUNT_SYMBOL', 'symbols' => ['LANIAKEA', 'ABYSS'], 'per' => 1], readsDeck: true),
            ], set: CardSet::Abyss),
            self::card(CardKey::MicroWormholeMaker, 'A132', 'Micro Wormhole Maker', '極小ワームホール生成器', [Symbol::Laniakea], 8, 4, 4, [
                new EffectDefinition(Trigger::Draw, 3, EffectKind::DeckTopPeek, ['n' => 1, 'mode' => 'BANISH_THEN_GAIN_TO_TOP', 'cost_plus' => 2], optional: true, choice: ['state' => 27, 'action' => 'actEffectAssign']),
            ], set: CardSet::Abyss),
            self::card(CardKey::TrinitySmelter, 'A131', 'Trinity Smelter', 'トリニティ精錬炉', [Symbol::Laniakea], 8, 4, 4, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::CardDispose, ['source' => 'deckTop', 'n' => 3, 'count' => ['exact' => 3], 'dest' => 'dock', 'then' => ['dockMore' => ['to' => 'deckTop', 'count' => ['upTo' => 1]]]], choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::BlackHoleExtractor, 'A133', 'Black Hole Extractor', 'ブラックホール抽出器', [Symbol::Laniakea], 8, 4, 4, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::CardDispose, ['source' => 'deck', 'include_dock' => true, 'count' => ['upTo' => 5], 'dest' => 'banish', 'then' => ['fromVoid' => ['count' => 'same', 'dest' => 'dock']]], readsDeck: true),
            ], set: CardSet::Abyss),
            self::card(CardKey::MassSyncGate, 'A134', 'Mass Sync Gate', '質量同調化の門', [Symbol::Laniakea], 8, 4, 5, [
                new EffectDefinition(Trigger::Draw, 3, EffectKind::DockMove, ['mode' => 'SWAP_WITH_ROW', 'same_cost' => true], optional: true, choice: ['state' => 27, 'action' => 'actEffectPick']),
            ], set: CardSet::Abyss),
            self::card(CardKey::DarkMatters, 'A135', 'Dark Matters', 'ダーク・マターズ', [Symbol::Laniakea], 8, 4, 5, [
                new EffectDefinition(Trigger::ExploreStart, 5, EffectKind::SuppressOthers, targets: ['explore-start', 'exploring']),
            ], set: CardSet::Abyss),
            self::card(CardKey::PerceptionRewriter, 'A136', 'Perception Rewriter', '認識書き換え装置', [Symbol::Laniakea], 8, 4, 5, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::PrepStopToDraw, ['mode' => 'ON_OWN_STOP', 'min_drawers' => 2], optional: true, dockedInner: Trigger::Prepping),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::WhiteHoleGenerator, 'A142', 'White Hole Generator', 'ホワイトホール発生機', [Symbol::Abyss], 10, 4, 3, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::ExcludeFromDeck, ['count' => 'any'], readsDeck: true),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'VOID_COUNT', 'per' => 2, 'max' => 4]),
            ], set: CardSet::Abyss),
            self::card(CardKey::AuroraCurtain, 'A141', 'Aurora Curtain', 'オーロラのカーテン', [Symbol::Abyss], 10, 4, 2, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::PowerBoostFilter, ['filter' => ['trigger' => 'power-change'], 'amount' => 1, 'max' => 3], dockedInner: Trigger::PowerChange),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'COUNT_TRIGGER', 'trigger' => 'power-change', 'per' => 2], readsDeck: true),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::GoddesssBreath, 'A140', 'Goddess\'s Breath', '女神の息吹', [Symbol::Abyss], 10, 4, 1, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::PowerSelfBonus, ['rule' => 'KIND_COUNT', 'amount' => 1, 'max' => 'PREP_COUNT'], dockedInner: Trigger::PowerChange),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'KIND_COUNT', 'per' => 2], readsDeck: true),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::AthenaCor, 'A137', 'Athena Cor', 'アテネ・コル', [Symbol::Abyss], 10, 4, 1, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::PowerBoostFilter, ['filter' => ['trigger' => 'fame-change'], 'amount' => 2, 'max' => 2], dockedInner: Trigger::PowerChange),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'COUNT_TRIGGER', 'trigger' => 'fame-change', 'per' => 1], readsDeck: true),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::AngelsBlueFeather, 'A138', 'Angel\'s Blue Feather', '天使の蒼き羽', [Symbol::Abyss], 10, 4, 1, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::PowerBoostFilter, ['filter' => ['symbol' => 'EARTH'], 'amount' => 2, 'max' => 2], dockedInner: Trigger::PowerChange),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'COUNT_SYMBOL', 'symbol' => 'EARTH', 'per' => 1], readsDeck: true),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::AngelsRedFeather, 'A139', 'Angel\'s Red Feather', '天使の紅き羽', [Symbol::Abyss], 10, 4, 1, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::PowerBoostFilter, ['filter' => ['symbol' => 'SOLAR_SYSTEM'], 'amount' => 2, 'max' => 2], dockedInner: Trigger::PowerChange),
                new EffectDefinition(Trigger::FameChange, 2, EffectKind::FameBonus, ['rule' => 'COUNT_SYMBOL', 'symbol' => 'SOLAR_SYSTEM', 'per' => 1], readsDeck: true),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::KairosGlass, 'A150', 'Kairos Glass', 'カイロスグラス', [Symbol::Abyss], 10, 4, 5, [
                new EffectDefinition(Trigger::Docked, 1, EffectKind::PrepLateAlways, dockedInner: Trigger::Prepping),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::CelestialGift, 'A145', 'Celestial Gift', 'サレスチャルギフト', [Symbol::Abyss], 10, 4, 4, [
                new EffectDefinition(Trigger::Docked, 2, EffectKind::AdditionalGainOnGain, ['cost_diff_at_least' => 2, 'once_per_round' => true], dockedInner: Trigger::Gain),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::HeroStatue, 'A144', 'Hero Statue', '英雄像', [Symbol::Abyss], 10, 4, 4, [
                new EffectDefinition(Trigger::PowerChange, 4, EffectKind::PowerRewrite, ['target' => 'all', 'mode' => 'higher_of', 'basis' => 'FAME'], fameChangeExempt: true),
            ], set: CardSet::Abyss),
            self::card(CardKey::ViaLucis, 'A146', 'Via Lucis', 'ヴィア・ルキス', [Symbol::Abyss], 10, 4, 5, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::CardDispose, ['source' => 'deck', 'include_dock' => false, 'count' => ['upTo' => 4], 'dest' => 'dock', 'then' => ['shuffleDeck' => true]], choice: ['state' => 27, 'action' => 'actEffectPick'], readsDeck: true),
            ], set: CardSet::Abyss),
            self::card(CardKey::BookOfProvidence, 'A147', 'Book of Providence', '理の予言書', [Symbol::Abyss], 10, 4, 5, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckTopPeek, ['n' => 3, 'mode' => 'EACH_DEST', 'dest' => ['dock', 'banish', 'deckTop', 'deckBottom']], choice: ['state' => 27, 'action' => 'actEffectAssign']),
            ], set: CardSet::Abyss),
            self::card(CardKey::TombstoneOfFate, 'A149', 'Tombstone of Fate', '運命の墓標', [Symbol::Abyss], 10, 4, 5, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::CardDispose, ['source' => 'deck', 'include_dock' => true, 'count' => ['upTo' => 5], 'dest' => 'dock'], readsDeck: true),
                new EffectDefinition(Trigger::Return, 2, EffectKind::DockTurn, ['mode' => 'KEEP_STATE', 'count' => ['upTo' => 3]]),
            ], set: CardSet::Abyss),
            self::card(CardKey::FallenStone, 'A151', 'Fallen Stone', '堕落の石', [Symbol::Abyss], 10, 4, 5, [
                new EffectDefinition(Trigger::Docked, 5, EffectKind::SuppressOthers, dockedInner: Trigger::PowerChange, targets: ['power-rise']),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::SubspaceStorage, 'A143', 'Subspace Storage', '亜空間収納', [Symbol::Abyss], 10, 4, 4, [
                new EffectDefinition(Trigger::Draw, 2, EffectKind::DeckSearchToTop, ['symbol' => null, 'count' => 2], optional: true, choice: ['state' => 27, 'action' => 'actEffectConfirm']),
            ], set: CardSet::Abyss),
            self::card(CardKey::VoidArmillary, 'A148', 'Void Armillary', '虚空の天球儀', [Symbol::Abyss], 10, 4, 5, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::CardDispose, ['source' => 'self', 'count' => ['exact' => 1], 'dest' => 'dock']),
                new EffectDefinition(Trigger::Return, 1, EffectKind::MarkTopAfterShuffle, ['source' => 'rig']),
            ], set: CardSet::Abyss),
            self::card(CardKey::SlumberIncense, 'A152', 'Slumber Incense', '惰眠香', [Symbol::Abyss], 10, 4, 5, [
                new EffectDefinition(Trigger::Docked, 5, EffectKind::SuppressOthers, dockedInner: Trigger::Draw, targets: ['draw']),
                new EffectDefinition(Trigger::Docked, 5, EffectKind::SuppressOthers, dockedInner: Trigger::Exploring, targets: ['exploring']),
            ], set: CardSet::Abyss, returnDock: true),
            self::card(CardKey::UnknownIi, 'A153', 'Unknown II', 'Unknown II', [Symbol::Unknown], 12, 12, 12, [], set: CardSet::Abyss),
            self::card(CardKey::UnknownIii, 'A154', 'Unknown III', 'Unknown III', [Symbol::Unknown], 13, 13, 13, [], set: CardSet::Abyss),
            self::card(CardKey::SendOffCharm, 'A155', 'Send-off Charm', '門出のお守り', [Symbol::Amulet], null, 0, 2, [
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'ROUND_AT_LEAST', 'round' => 2, 'amount' => 1]),
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'SYMBOL_AT_MOST', 'symbol' => 'EARTH', 'max' => 1, 'amount' => 1]),
            ], set: CardSet::Abyss, amuletStrength: AmuletStrength::Strong, amuletBack: CardKey::FortuneCharm),
            self::card(CardKey::FortuneCharm, 'A156', 'Fortune Charm', '招福のお守り', [Symbol::Amulet], null, 0, 2, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::CardDispose, ['source' => 'deck', 'include_dock' => true, 'count' => ['upTo' => 2], 'dest' => ['dock', 'banish']], readsDeck: true),
            ], set: CardSet::Abyss, amuletStrength: AmuletStrength::Strong, amuletBack: CardKey::SendOffCharm),
        ];

        $map = [];
        foreach ($cards as $card) {
            $map[$card->cardNo] = $card;
        }
        return $map;
    }
}
