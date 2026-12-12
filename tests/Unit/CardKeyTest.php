<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\ResolveEntry;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\CardCategory;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use PHPUnit\Framework\TestCase;

/**
 * CardKey（018 §3-5）と登録簿（scripts/card-registry.json。018 §3-3）の整合。
 * 期待値の数字は、初版の番号（K-1 の typeId）を直接書いて固定している。
 */
final class CardKeyTest extends TestCase
{
    /**
     * @return list<array{typeId: int, key: string, v1: string, lastId: string}>
     */
    private static function registry(): array
    {
        $json = file_get_contents(__DIR__ . '/../../scripts/card-registry.json');
        self::assertIsString($json);
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(1, $data['version']);
        /** @var list<array{typeId: int, key: string, v1: string, lastId: string}> $cards */
        $cards = $data['cards'];
        return $cards;
    }

    public function testRegistryAndEnumAgree(): void
    {
        $registry = self::registry();
        self::assertCount(58, $registry);
        self::assertCount(58, CardKey::cases());
        foreach ($registry as $entry) {
            $key = CardKey::from($entry['key']);
            self::assertSame($entry['typeId'], $key->typeId(), $entry['key']);
            self::assertSame($key, CardKey::fromTypeId($entry['typeId']), $entry['key']);
            self::assertSame($entry['v1'], $key->cardNo(), $entry['key']);
            self::assertSame($entry['typeId'], (int) $entry['v1'], 'STANDARD の typeId は v1 の数値');
        }
    }

    public function testTypeIdsAreUniqueAndCoverTheStandardSet(): void
    {
        $ids = array_map(static fn(CardKey $k): int => $k->typeId(), CardKey::cases());
        sort($ids);
        self::assertSame(range(1, 58), $ids);
    }

    public function testLookups(): void
    {
        self::assertSame(43, CardKey::RunawayTeleportPod->typeId());
        self::assertSame(8, CardKey::ObservationSatellite->typeId());
        self::assertSame(54, CardKey::BigBangSeed->typeId());
        self::assertSame(46, CardKey::MysteryPart->typeId());
        self::assertSame(56, CardKey::Unknown->typeId());
        self::assertSame(CardKey::OreMixer, CardKey::fromTypeId(19));
        self::assertNull(CardKey::tryFromTypeId(0));
        self::assertNull(CardKey::tryFromTypeId(59));
        self::assertTrue(CardKey::GravityInverter->matches(48));
        self::assertFalse(CardKey::GravityInverter->matches(47));
        self::assertSame('043', CardKey::RunawayTeleportPod->cardNo());
    }

    public function testFromTypeIdThrowsForUnknown(): void
    {
        $this->expectException(\ValueError::class);
        CardKey::fromTypeId(1001);
    }

    public function testEveryDefinitionHasAKey(): void
    {
        self::assertCount(58, CardDefinitions::all());
        foreach (CardKey::cases() as $key) {
            $definition = CardDefinitions::get($key->cardNo());
            self::assertNotNull($definition, $key->value);
            self::assertSame($key, $definition->key());
            self::assertTrue($definition->is($key));
        }
        self::assertFalse(CardDefinitions::get('043')?->is(CardKey::BigBangSeed));
    }

    public function testCategoryAndSubtypeComeFromData(): void
    {
        foreach (CardDefinitions::all() as $definition) {
            $n = $definition->key()->typeId();
            $expected = match (true) {
                $n <= 3 => CardCategory::Starter,
                $n <= 55 => CardCategory::Drift,
                $n === 56 => CardCategory::UnknownBand,
                default => CardCategory::CharmCard,
            };
            self::assertSame($expected, $definition->category, $definition->id);
            self::assertSame($n <= 3, $definition->subtype !== null, $definition->id);
        }
        self::assertSame('flag', CardDefinitions::get('001')?->subtype);
        self::assertSame('crew', CardDefinitions::get('002')?->subtype);
        self::assertSame('ship', CardDefinitions::get('003')?->subtype);
    }

    public function testResolveEntryIsCardAndIsEffect(): void
    {
        $entry = new ResolveEntry(1, 1, 10, 5, 8, ResolveEntry::ORIGIN_DRAWN, null, null, null, ResolveEntry::STATUS_VALID, 43, null);
        self::assertTrue($entry->isCard(CardKey::ObservationSatellite));
        self::assertFalse($entry->isCard(CardKey::RunawayTeleportPod));
        self::assertTrue($entry->isEffect(CardKey::RunawayTeleportPod), 'コピー元の効果が働く');
        self::assertFalse($entry->isEffect(CardKey::ObservationSatellite));
    }

    public function testCardIs(): void
    {
        $card = new Card(1, Zone::Deck, 7, 0, 43, 0, false);
        self::assertTrue($card->is(CardKey::RunawayTeleportPod));
        self::assertFalse($card->is(CardKey::MysteryPart));
    }
}
