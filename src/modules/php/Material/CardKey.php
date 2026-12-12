<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Material;

/**
 * カードを参照するキー（018 §3-5）。値は英語の識別子（slug）で、`scripts/card-registry.json` の `key` と一致する。
 * コードはカードを数字で直接参照せず、このキーで参照する。
 *
 * `typeId()` は DB の `card_no`・通知の `cardNo` と同じ整数（初版の番号。K-1）で、印刷の ID でも順序でもない。
 * 一覧は登録簿と手で合わせている（I-22b で登録簿から生成する）。食い違いは `npm run check:cards` が検出する。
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
     * `CardDefinitions` の引き用の 3 桁の文字列（'001'〜'058'）。I-22b で `CardDefinitions` がキーで引けるようになるまでの橋渡し。
     */
    public function cardNo(): string
    {
        return sprintf('%03d', $this->typeId());
    }
}
