<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength
// 生成物。手で編集しない。`node scripts/import-revised-cards.mjs --source <revision のチェックアウト>` で作る（018 §3-4）。
// 入力の SHA-256:
//   cd3d381f7f112b773391042419989b3cd8a4b215834701cd27ad01a8c4e0db43  data/cards_v2.csv
//   d862fecfc6f81178fe0ed0dc5ed929272008a2a226bf5aae58be97a263af5a62  data/card_renumber.csv
//   c662e9d162db69531775a85ad826c811a1790b2f4f563d49c691e8de0315feec  data/en/cards.csv
//   fd51198992e3f798a820b376f8fa2387e17ab3f243530262fe95a2756d878032  data/en/flavor.csv
//   a5a6e2b0ff92e37a01df66d3b9c24d65e5c7b98e91991788a6615d40ffca34c1  data/icon_tokens.csv
//   9e3abd6e9b23e759cfc7b403245d88dc41f4788b159ae94d2468b79caf77fecc  card-effects.json

namespace Bga\Games\MinimumJourney\Material;

/**
 * 改訂版 STANDARD 58 種のカードの静的な定義（017 §4、018 §4）。typeId（K-1）の昇順。
 */
final class CardDefinitions
{
    /** @var array<string, CardDefinition>|null カード番号（typeId を 3 桁にした文字列）=> 定義 */
    private static ?array $cache = null;

    /**
     * カード番号（'001'〜'058'。typeId を 3 桁にした文字列）で定義を引く。存在しなければ null。
     */
    public static function get(string $cardNo): ?CardDefinition
    {
        return self::all()[$cardNo] ?? null;
    }

    /**
     * 英語識別子（CardKey の値）で定義を引く。存在しなければ null。
     */
    public static function getById(string $id): ?CardDefinition
    {
        foreach (self::all() as $card) {
            if ($card->id === $id) {
                return $card;
            }
        }
        return null;
    }

    /**
     * 全カード（typeId の昇順、カード番号がキー）。
     *
     * @return array<string, CardDefinition>
     */
    public static function all(): array
    {
        return self::$cache ??= self::build();
    }

    /**
     * 探査コスト別のカード。お守りは $cost = null で引く。
     *
     * @return list<CardDefinition>
     */
    public static function byCost(?int $cost): array
    {
        return array_values(array_filter(
            self::all(),
            static fn(CardDefinition $c): bool => $c->cost === $cost,
        ));
    }

    /**
     * 指定のシンボルを（複数のうち 1 つでも）持つカード。
     *
     * @return list<CardDefinition>
     */
    public static function bySymbol(Symbol $symbol): array
    {
        return array_values(array_filter(
            self::all(),
            static fn(CardDefinition $c): bool => $c->hasSymbol($symbol),
        ));
    }

    /**
     * 指定の区分のカード。
     *
     * @return list<CardDefinition>
     */
    public static function byCategory(CardCategory $category): array
    {
        return array_values(array_filter(
            self::all(),
            static fn(CardDefinition $c): bool => $c->category === $category,
        ));
    }

    /**
     * 指定の発動条件の効果を持つカード。
     *
     * @return list<CardDefinition>
     */
    public static function byTrigger(Trigger $trigger): array
    {
        return array_values(array_filter(
            self::all(),
            static fn(CardDefinition $c): bool => in_array($trigger, $c->triggers(), true),
        ));
    }

    /**
     * 物理的な総枚数（78 枚になる）。157 と 158 は両面 1 枚なので、お守りは合わせて 1 枚と数える。
     */
    public static function totalCount(): int
    {
        $total = 1; // お守り（157/158）
        foreach (self::all() as $c) {
            if ($c->category !== CardCategory::CharmCard) {
                $total += $c->count;
            }
        }
        return $total;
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
                new EffectDefinition(Trigger::Gain, 2, EffectKind::MarkTopAfterShuffle),
                new EffectDefinition(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, ['rule' => 'IS_FIRST_PREPARED', 'amount' => 1]),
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
            ]),
            self::card(CardKey::WardCharm, '158', 'Ward Charm', '厄除けのお守り', [Symbol::Amulet], null, 0, 1, [
                new EffectDefinition(Trigger::Gain, 2, EffectKind::AcquireExcludePrep, ['min' => 0, 'max' => 1], optional: true, choice: ['state' => 51, 'action' => 'actExcludePrepCard']),
            ]),
        ];

        $map = [];
        foreach ($cards as $card) {
            $map[$card->cardNo] = $card;
        }
        return $map;
    }
}
