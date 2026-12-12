<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\DrawPriorities;
use Bga\Games\MinimumJourney\Flow\LegacyStages;
use Bga\Games\MinimumJourney\Material\CardCategory;
use Bga\Games\MinimumJourney\Material\CardDefinition;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\ExploringStage;
use Bga\Games\MinimumJourney\Material\PowerModStage;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;
use PHPUnit\Framework\TestCase;

/**
 * 生成されたカード定義（改訂版 STANDARD 58 種。017 §4、018 §4・§13-1）。
 */
final class CardDefinitionsTest extends TestCase
{
    private static function of(CardKey $key): CardDefinition
    {
        $definition = CardDefinitions::get($key->cardNo());
        self::assertNotNull($definition, $key->value);
        return $definition;
    }

    public function testKeysTypeIdsAndPrintedIdsAreUnique(): void
    {
        $all = CardDefinitions::all();
        self::assertCount(58, $all);
        self::assertCount(58, array_unique(array_map(static fn(CardDefinition $d): string => $d->id, $all)));
        self::assertCount(58, array_unique(array_map(static fn(CardDefinition $d): string => $d->printedId, $all)));
        foreach ($all as $cardNo => $definition) {
            self::assertSame($definition->key()->cardNo(), $cardNo);
            self::assertSame($definition->key()->value, $definition->id);
            self::assertMatchesRegularExpression('/^1[0-5]\d$/', $definition->printedId);
        }
        self::assertSame('104', self::of(CardKey::GambleCharger)->printedId);
        self::assertSame('158', self::of(CardKey::WardCharm)->printedId);
    }

    public function testCountsFollowTheRevisedSet(): void
    {
        self::assertSame(78, CardDefinitions::totalCount());
        $costs = [];
        foreach ([2, 4, 6, 8] as $cost) {
            $costs[] = count(CardDefinitions::byCost($cost));
        }
        self::assertSame([15, 15, 12, 10], $costs);
        self::assertSame([6, 12, 6], [
            self::of(CardKey::Flag)->count,
            self::of(CardKey::Crew)->count,
            self::of(CardKey::StarterShip)->count,
        ]);
        self::assertSame(6, self::of(CardKey::Flag)->artCount);
        self::assertCount(3, CardDefinitions::byCategory(CardCategory::Starter));
        self::assertCount(2, CardDefinitions::byCategory(CardCategory::CharmCard));
        self::assertCount(1, CardDefinitions::byCategory(CardCategory::UnknownBand));
        self::assertSame(59, array_sum(array_map(static fn(CardDefinition $d): int => count($d->effects), CardDefinitions::all())));
    }

    public function testRevisedValues(): void
    {
        // 017 §5 の数値の変更
        self::assertSame(1, self::of(CardKey::PatriotRobot)->fame);
        self::assertSame(3, self::of(CardKey::MemoryAlbum)->fame);
        self::assertSame(3, self::of(CardKey::MilkyWaySurveyManual)->fame);
        self::assertSame(2, self::of(CardKey::UpgradePatch)->fame);
        self::assertSame(5, self::of(CardKey::BigBangSeed)->fame);
        self::assertSame(4, self::of(CardKey::OreMixer)->fame);
        self::assertSame(0, self::of(CardKey::SafeVoyageCharm)->power, '航路安全の印字の探査力は 0');
        self::assertSame('Purification Wand', self::of(CardKey::PurificationWand)->nameEn);
        self::assertSame('Milky Way Survey Manual', self::of(CardKey::MilkyWaySurveyManual)->nameEn);
    }

    public function testPrintMarksAreNotPartOfTheValues(): void
    {
        // 104 は '0+'、126 は '2*'、135 は '1+'、A130 の X など。定義に入るのは先頭の整数だけ
        self::assertSame(0, self::of(CardKey::GambleCharger)->power);
        self::assertSame(2, self::of(CardKey::TrustyJoystick)->power);
        self::assertSame(1, self::of(CardKey::UpgradeParts)->power);
        self::assertSame(1, self::of(CardKey::PedalGenerator)->fame, '1+ → 1');
    }

    public function testSymbolsAndSubtypes(): void
    {
        self::assertCount(5, self::of(CardKey::ZeusMaterial)->symbols);
        self::assertSame([Symbol::Amulet], self::of(CardKey::WardCharm)->symbols);
        self::assertSame('AMULET', Symbol::Amulet->value);
        self::assertSame(['flag', 'crew', 'ship'], [
            self::of(CardKey::Flag)->subtype,
            self::of(CardKey::Crew)->subtype,
            self::of(CardKey::StarterShip)->subtype,
        ]);
        self::assertNull(self::of(CardKey::RobotArm)->subtype);
        self::assertNull(self::of(CardKey::SafeVoyageCharm)->cost);
        self::assertSame(10, self::of(CardKey::Unknown)->cost);
    }

    public function testTriggersAndPriorities(): void
    {
        $effect = static fn(CardKey $k, int $i = 0) => self::of($k)->effects[$i];
        self::assertSame([Trigger::PowerChange, Trigger::FameChange], self::of(CardKey::PedalGenerator)->triggers());
        self::assertSame(6, $effect(CardKey::BigBangSeed)->priority);
        self::assertSame(5, $effect(CardKey::SignalJammer)->priority);
        self::assertSame(5, $effect(CardKey::MysteryPart)->priority);
        self::assertSame(3, $effect(CardKey::LaserSight)->priority);
        self::assertCount(1, self::of(CardKey::LaserSight)->effects, '探査中の記述子は削除（1 つだけ）');
        self::assertSame(1, $effect(CardKey::Microsatellite)->priority);
        self::assertSame(4, $effect(CardKey::OreMixer)->priority);
        self::assertSame([Trigger::Gain, Trigger::PowerChange], self::of(CardKey::PioneersBeacon)->triggers());
        self::assertTrue($effect(CardKey::BigBangSeed)->isImmuneToSuppression());
        self::assertFalse($effect(CardKey::SignalJammer)->isImmuneToSuppression());
    }

    public function testExploringEffectsCarryTheirStage(): void
    {
        foreach ([CardKey::WideAreaRadar, CardKey::LocalMap] as $key) {
            self::assertSame(ExploringStage::StartAction, self::of($key)->effects[0]->exploringStage, $key->value);
        }
        self::assertSame(ExploringStage::Ongoing, self::of(CardKey::TornMap)->effects[0]->exploringStage);
        self::assertSame(-2, self::of(CardKey::LocalMap)->effects[0]->params['amount']);
        foreach (CardDefinitions::all() as $definition) {
            foreach ($definition->effects as $e) {
                self::assertSame($e->trigger === Trigger::Exploring, $e->exploringStage !== null, $definition->id);
            }
        }
    }

    public function testNewParametersAreData(): void
    {
        self::assertSame(5, self::of(CardKey::GambleCharger)->effects[0]->params['max']);
        self::assertSame(4, self::of(CardKey::UnbreakableMirror)->effects[0]->params['max']);
        self::assertSame(2, self::of(CardKey::PedalGenerator)->effects[1]->params['per']);
        self::assertSame(4, self::of(CardKey::BruteEngine)->effects[0]->params['max_cost']);
        self::assertSame(4, self::of(CardKey::DustVacuum)->effects[0]->params['max_cost']);
        self::assertTrue(self::of(CardKey::ObservationSatellite)->effects[0]->optional);
        self::assertSame([CardKey::OreMixer], self::of(CardKey::GravityInverter)->effects[0]->supersetOf);
        self::assertTrue(self::of(CardKey::GravityInverter)->effects[0]->fameChangeExempt);
        $amulet = self::of(CardKey::SafeVoyageCharm)->effects[0];
        self::assertSame(EffectKind::PowerSelfBonus, $amulet->kind);
        self::assertSame('ROUND_AT_LEAST', $amulet->params['rule']);
        self::assertSame([2, 1], [$amulet->params['round'], $amulet->params['amount']]);
        self::assertSame(['UNKNOWN'], self::of(CardKey::MapToGlory)->effects[0]->params['symbol_filter']);
        self::assertCount(1, self::of(CardKey::MapToGlory)->effects, '名声変動の記述子は削除');
    }

    public function testDrawPrioritiesTableMapsEveryCardToItsHandler(): void
    {
        // 018 §5-3 の表（優先度 → 処理）
        $expected = [
            CardKey::BigBangSeed->value => [6, DrawPriorities::HANDLER_RECORD],
            CardKey::SignalJammer->value => [5, DrawPriorities::HANDLER_SUPPRESS],
            CardKey::SuperflareTrigger->value => [5, DrawPriorities::HANDLER_SUPPRESS],
            CardKey::MysteryPart->value => [5, DrawPriorities::HANDLER_ATTACH],
            CardKey::RunawayTeleportPod->value => [4, DrawPriorities::HANDLER_POD],
            CardKey::FuelOverflow->value => [3, DrawPriorities::HANDLER_EXTRA_PREPARE],
            CardKey::PocketWormhole->value => [3, DrawPriorities::HANDLER_WORMHOLE],
            CardKey::LaserSight->value => [3, DrawPriorities::HANDLER_LASER],
            CardKey::RobotArm->value => [2, DrawPriorities::HANDLER_SIMUL],
            CardKey::FickleDrill->value => [2, DrawPriorities::HANDLER_SIMUL],
            CardKey::CosmicSurveyManual->value => [2, DrawPriorities::HANDLER_SIMUL],
            CardKey::ObservationSatellite->value => [2, DrawPriorities::HANDLER_COPY],
            CardKey::MemoryAlbum->value => [1, DrawPriorities::HANDLER_RECORD],
            CardKey::SafetyLock->value => [1, DrawPriorities::HANDLER_RECORD],
            CardKey::TimeStopper->value => [1, DrawPriorities::HANDLER_RECORD],
        ];
        foreach ($expected as $id => [$priority, $handler]) {
            $definition = CardDefinitions::getById($id);
            self::assertNotNull($definition);
            $effect = $definition->effects[0];
            self::assertSame(Trigger::Draw, $effect->trigger, $id);
            self::assertSame($priority, $effect->priority, $id);
            self::assertSame($handler, DrawPriorities::handlerFor($priority, $effect->kind), $id);
        }
        // 表にない組み合わせは何もしない（S-2）
        self::assertSame(DrawPriorities::HANDLER_NOOP, DrawPriorities::handlerFor(5, EffectKind::PowerSelfBonus));
        self::assertSame(DrawPriorities::HANDLER_NOOP, DrawPriorities::handlerFor(2, EffectKind::ReturnDrawnCard));
    }

    public function testEveryDrawEffectHasARegisteredHandler(): void
    {
        foreach (CardDefinitions::all() as $definition) {
            foreach ($definition->effectsFor(Trigger::Draw) as $e) {
                self::assertNotSame(
                    DrawPriorities::HANDLER_NOOP,
                    DrawPriorities::handlerFor($e->priority, $e->kind),
                    $definition->id,
                );
            }
            self::assertLessThanOrEqual(1, count($definition->effectsFor(Trigger::Draw)), $definition->id);
        }
    }

    /**
     * 018 §5-6: 1 回のドローで、同じ人の同じ優先度の未解決の行が 2 つになるのは、何かの部品（146）と
     * 同じ優先度の付加カード（140・153）だけ。観測衛星（111）は、自分の行を済ませてから借りた行を足すので、重ならない。
     * 5C で崩れたら、016 §7 の「順で結果が変わるときだけ順を選ばせる」を実装する。
     */
    public function testSamePlayerSamePriorityPairsAreOnlyTheHostAndAnAttachedCardOfTheSamePriority(): void
    {
        $pairs = [];
        foreach (CardDefinitions::all() as $host) {
            $hostEffect = $host->effectsFor(Trigger::Draw)[0] ?? null;
            if ($hostEffect === null || $hostEffect->kind !== EffectKind::AttachCard) {
                continue;
            }
            foreach (CardDefinitions::all() as $attached) {
                $attachedEffect = $attached->effectsFor(Trigger::Draw)[0] ?? null;
                if ($attachedEffect !== null && $attached->id !== $host->id && $attachedEffect->priority === $hostEffect->priority) {
                    $pairs[] = $host->id . '+' . $attached->id;
                }
            }
        }
        sort($pairs);
        self::assertSame([
            CardKey::MysteryPart->value . '+' . CardKey::SignalJammer->value,
            CardKey::MysteryPart->value . '+' . CardKey::SuperflareTrigger->value,
        ], $pairs);
        // 区切りになる（他の人に作用しうる）借りる効果は 111 だけ
        $interfering = array_filter(
            CardDefinitions::all(),
            static fn(CardDefinition $d): bool => array_filter($d->effects, static fn($e): bool => $e->interferes()) !== [],
        );
        self::assertSame([CardKey::ObservationSatellite->value], array_values(array_map(static fn(CardDefinition $d): string => $d->id, $interfering)));
    }

    public function testLegacyStagesMapPrioritiesToTheCurrentPowerModEngine(): void
    {
        // 018 §4-5 の対応表（探査力変動。I-23c で置き換わる）
        $stages = [
            CardKey::OreMixer->value => PowerModStage::Rewrite, CardKey::GravityInverter->value => PowerModStage::Rewrite,
            CardKey::NuclearBooster->value => PowerModStage::Negate, CardKey::GambleCharger->value => PowerModStage::Own,
            CardKey::Microsatellite->value => PowerModStage::Own, CardKey::UnbreakableMirror->value => PowerModStage::Reference,
        ];
        foreach ($stages as $id => $stage) {
            $definition = CardDefinitions::getById($id);
            self::assertNotNull($definition);
            self::assertSame($stage, LegacyStages::powerModStage($definition->effects[0]), $id);
        }
        self::assertNull(LegacyStages::powerModStage(self::of(CardKey::TornMap)->effects[0]));
    }

    public function testEveryPowerChangeHasAStage(): void
    {
        foreach (CardDefinitions::all() as $definition) {
            foreach ($definition->effects as $e) {
                if ($e->trigger === Trigger::PowerChange) {
                    self::assertNotNull(LegacyStages::powerModStage($e), $definition->id);
                }
            }
        }
    }
}
