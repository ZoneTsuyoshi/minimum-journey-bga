<?php

declare(strict_types=1);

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
 * カードを参照するキー（018 §3-5）。値は英語の識別子（slug）で、`scripts/card-registry.json` の `key` と一致する。
 * コードはカードを数字で直接参照せず、このキーで参照する。
 *
 * `typeId()` は DB の `card_no`・通知の `cardNo` と同じ整数（初版の番号。K-1）で、印刷の ID でも順序でもない。
 * 一覧は登録簿から生成する。STANDARD の typeId は 1〜58、ABYSS は 1001〜1056（1000 + 初版の番号。021 §3-3）。
 */
enum CardKey: string
{
    case Flag = 'flag';
    case Crew = 'crew';
    case StarterShip = 'starter_ship';
    case ColonyCamp = 'colony_camp';
    case RobotArm = 'robot_arm';
    case TornMap = 'torn_map';
    case LaserSight = 'laser_sight';
    case ObservationSatellite = 'observation_satellite';
    case FickleDrill = 'fickle_drill';
    case LeanDevManual = 'lean_dev_manual';
    case WideAreaRadar = 'wide_area_radar';
    case TowableContainer = 'towable_container';
    case LocalMap = 'local_map';
    case Recycler = 'recycler';
    case RoverProbe = 'rover_probe';
    case PatriotRobot = 'patriot_robot';
    case RelayCamera = 'relay_camera';
    case GambleCharger = 'gamble_charger';
    case OreMixer = 'ore_mixer';
    case SolarSurveyManual = 'solar_survey_manual';
    case VirgoClusterMap = 'virgo_cluster_map';
    case Microsatellite = 'microsatellite';
    case TrustyJoystick = 'trusty_joystick';
    case FuelOverflow = 'fuel_overflow';
    case CloudedTelescope = 'clouded_telescope';
    case BruteEngine = 'brute_engine';
    case ExpiringSpaceFood = 'expiring_space_food';
    case MemoryAlbum = 'memory_album';
    case SafetyLock = 'safety_lock';
    case NuclearBooster = 'nuclear_booster';
    case UnbreakableMirror = 'unbreakable_mirror';
    case PedalGenerator = 'pedal_generator';
    case SolarArray = 'solar_array';
    case DustVacuum = 'dust_vacuum';
    case MilkyWaySurveyManual = 'milky_way_survey_manual';
    case PocketWormhole = 'pocket_wormhole';
    case FluffyBed = 'fluffy_bed';
    case RoughMap = 'rough_map';
    case SignalJammer = 'signal_jammer';
    case PioneersBeacon = 'pioneers_beacon';
    case PurificationWand = 'purification_wand';
    case UpgradePatch = 'upgrade_patch';
    case RunawayTeleportPod = 'runaway_teleport_pod';
    case KnowledgeDatabase = 'knowledge_database';
    case UpgradeParts = 'upgrade_parts';
    case MysteryPart = 'mystery_part';
    case MapToGlory = 'map_to_glory';
    case GravityInverter = 'gravity_inverter';
    case TimeStopper = 'time_stopper';
    case CosmicSurveyManual = 'cosmic_survey_manual';
    case ZeusMaterial = 'zeus_material';
    case ScalesOfFate = 'scales_of_fate';
    case SuperflareTrigger = 'superflare_trigger';
    case BigBangSeed = 'big_bang_seed';
    case BlackHoleGenerator = 'black_hole_generator';
    case Unknown = 'unknown';
    case SafeVoyageCharm = 'safe_voyage_charm';
    case WardCharm = 'ward_charm';
    case FundaCrane = 'funda_crane';
    case NaughtyScrewdriver = 'naughty_screwdriver';
    case TeleportationEye = 'teleportation_eye';
    case DrowsySecondHand = 'drowsy_second_hand';
    case MagicHand = 'magic_hand';
    case EmergencyButton = 'emergency_button';
    case ShortFuseWrench = 'short_fuse_wrench';
    case ShuffleBanana = 'shuffle_banana';
    case EverWatchingSkylight = 'ever_watching_skylight';
    case SparrowBox = 'sparrow_box';
    case MissionarysLastLetter = 'missionarys_last_letter';
    case AstroHamaya = 'astro_hamaya';
    case OperatorComms = 'operator_comms';
    case WeaversTear = 'weavers_tear';
    case MicroGrayHoleMaker = 'micro_gray_hole_maker';
    case VeteransToolkit = 'veterans_toolkit';
    case GiantSeesaw = 'giant_seesaw';
    case MegaMegaphone = 'mega_megaphone';
    case TomeOfTwinSummoning = 'tome_of_twin_summoning';
    case FailingGps = 'failing_gps';
    case BlueFlameGuideMap = 'blue_flame_guide_map';
    case AutoMaintenanceBot = 'auto_maintenance_bot';
    case SwappingBolt = 'swapping_bolt';
    case LaunchSiteStock = 'launch_site_stock';
    case EagerConveyor = 'eager_conveyor';
    case AnomalySensor = 'anomaly_sensor';
    case RemoteScope = 'remote_scope';
    case OtherworldCodex = 'otherworld_codex';
    case PocketZeroGSphere = 'pocket_zero_g_sphere';
    case PitchBlackMap = 'pitch_black_map';
    case MicroWormholeMaker = 'micro_wormhole_maker';
    case TrinitySmelter = 'trinity_smelter';
    case BlackHoleExtractor = 'black_hole_extractor';
    case MassSyncGate = 'mass_sync_gate';
    case DarkMatters = 'dark_matters';
    case PerceptionRewriter = 'perception_rewriter';
    case WhiteHoleGenerator = 'white_hole_generator';
    case AuroraCurtain = 'aurora_curtain';
    case GoddesssBreath = 'goddesss_breath';
    case AthenaCor = 'athena_cor';
    case AngelsBlueFeather = 'angels_blue_feather';
    case AngelsRedFeather = 'angels_red_feather';
    case KairosGlass = 'kairos_glass';
    case CelestialGift = 'celestial_gift';
    case HeroStatue = 'hero_statue';
    case ViaLucis = 'via_lucis';
    case BookOfProvidence = 'book_of_providence';
    case TombstoneOfFate = 'tombstone_of_fate';
    case FallenStone = 'fallen_stone';
    case SubspaceStorage = 'subspace_storage';
    case VoidArmillary = 'void_armillary';
    case SlumberIncense = 'slumber_incense';
    case UnknownIi = 'unknown_ii';
    case UnknownIii = 'unknown_iii';
    case SendOffCharm = 'send_off_charm';
    case FortuneCharm = 'fortune_charm';

    /**
     * DB の `card_no`・通知の `cardNo` と同じ整数。
     */
    public function typeId(): int
    {
        return match ($this) {
            self::Flag => 1,
            self::Crew => 2,
            self::StarterShip => 3,
            self::ColonyCamp => 4,
            self::RobotArm => 5,
            self::TornMap => 6,
            self::LaserSight => 7,
            self::ObservationSatellite => 8,
            self::FickleDrill => 9,
            self::LeanDevManual => 10,
            self::WideAreaRadar => 11,
            self::TowableContainer => 12,
            self::LocalMap => 13,
            self::Recycler => 14,
            self::RoverProbe => 15,
            self::PatriotRobot => 16,
            self::RelayCamera => 17,
            self::GambleCharger => 18,
            self::OreMixer => 19,
            self::SolarSurveyManual => 20,
            self::VirgoClusterMap => 21,
            self::Microsatellite => 22,
            self::TrustyJoystick => 23,
            self::FuelOverflow => 24,
            self::CloudedTelescope => 25,
            self::BruteEngine => 26,
            self::ExpiringSpaceFood => 27,
            self::MemoryAlbum => 28,
            self::SafetyLock => 29,
            self::NuclearBooster => 30,
            self::UnbreakableMirror => 31,
            self::PedalGenerator => 32,
            self::SolarArray => 33,
            self::DustVacuum => 34,
            self::MilkyWaySurveyManual => 35,
            self::PocketWormhole => 36,
            self::FluffyBed => 37,
            self::RoughMap => 38,
            self::SignalJammer => 39,
            self::PioneersBeacon => 40,
            self::PurificationWand => 41,
            self::UpgradePatch => 42,
            self::RunawayTeleportPod => 43,
            self::KnowledgeDatabase => 44,
            self::UpgradeParts => 45,
            self::MysteryPart => 46,
            self::MapToGlory => 47,
            self::GravityInverter => 48,
            self::TimeStopper => 49,
            self::CosmicSurveyManual => 50,
            self::ZeusMaterial => 51,
            self::ScalesOfFate => 52,
            self::SuperflareTrigger => 53,
            self::BigBangSeed => 54,
            self::BlackHoleGenerator => 55,
            self::Unknown => 56,
            self::SafeVoyageCharm => 57,
            self::WardCharm => 58,
            self::FundaCrane => 1001,
            self::NaughtyScrewdriver => 1002,
            self::TeleportationEye => 1003,
            self::DrowsySecondHand => 1004,
            self::MagicHand => 1005,
            self::EmergencyButton => 1006,
            self::ShortFuseWrench => 1007,
            self::ShuffleBanana => 1008,
            self::EverWatchingSkylight => 1009,
            self::SparrowBox => 1010,
            self::MissionarysLastLetter => 1011,
            self::AstroHamaya => 1012,
            self::OperatorComms => 1013,
            self::WeaversTear => 1014,
            self::MicroGrayHoleMaker => 1015,
            self::VeteransToolkit => 1016,
            self::GiantSeesaw => 1017,
            self::MegaMegaphone => 1018,
            self::TomeOfTwinSummoning => 1019,
            self::FailingGps => 1020,
            self::BlueFlameGuideMap => 1021,
            self::AutoMaintenanceBot => 1022,
            self::SwappingBolt => 1023,
            self::LaunchSiteStock => 1024,
            self::EagerConveyor => 1025,
            self::AnomalySensor => 1026,
            self::RemoteScope => 1027,
            self::OtherworldCodex => 1028,
            self::PocketZeroGSphere => 1029,
            self::PitchBlackMap => 1030,
            self::MicroWormholeMaker => 1031,
            self::TrinitySmelter => 1032,
            self::BlackHoleExtractor => 1033,
            self::MassSyncGate => 1034,
            self::DarkMatters => 1035,
            self::PerceptionRewriter => 1036,
            self::WhiteHoleGenerator => 1037,
            self::AuroraCurtain => 1038,
            self::GoddesssBreath => 1039,
            self::AthenaCor => 1040,
            self::AngelsBlueFeather => 1041,
            self::AngelsRedFeather => 1042,
            self::KairosGlass => 1043,
            self::CelestialGift => 1044,
            self::HeroStatue => 1045,
            self::ViaLucis => 1046,
            self::BookOfProvidence => 1047,
            self::TombstoneOfFate => 1048,
            self::FallenStone => 1049,
            self::SubspaceStorage => 1050,
            self::VoidArmillary => 1051,
            self::SlumberIncense => 1052,
            self::UnknownIi => 1053,
            self::UnknownIii => 1054,
            self::SendOffCharm => 1055,
            self::FortuneCharm => 1056,
        };
    }

    /**
     * `typeId` からキーを引く。存在しなければ null。
     */
    public static function tryFromTypeId(int $typeId): ?self
    {
        foreach (self::cases() as $key) {
            if ($key->typeId() === $typeId) {
                return $key;
            }
        }
        return null;
    }

    /**
     * `typeId` からキーを引く。存在しなければ例外。
     */
    public static function fromTypeId(int $typeId): self
    {
        return self::tryFromTypeId($typeId) ?? throw new \ValueError('unknown card typeId: ' . $typeId);
    }

    /**
     * この `typeId` のカードか。カードの種類の判定は、数字を直接書かずこのメソッドか `Card::is()` などから行う。
     */
    public function matches(int $typeId): bool
    {
        return $this->typeId() === $typeId;
    }

    /**
     * `CardDefinitions` の引き用の文字列（typeId を 3 桁に 0 埋めしたもの。STANDARD は '001'〜'058'、ABYSS は '1001'〜'1056'）。
     */
    public function cardNo(): string
    {
        return sprintf('%03d', $this->typeId());
    }
}
