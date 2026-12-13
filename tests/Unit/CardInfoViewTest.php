<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Data\CardInfoView;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use PHPUnit\Framework\TestCase;

/**
 * 画面に渡すカード情報（cardInfo）の ABYSS 対応（022 I-62。021 §16）。
 * 既定（STANDARD のゲーム）の中身は変えない。ABYSS のゲームのときだけ、ABYSS の 56 種と ABYSS 用の項目が付く。
 */
final class CardInfoViewTest extends TestCase
{
    private static function same(string $text): string
    {
        return $text;
    }

    public function testDefaultIsStandardOnlyWithoutAbyssFields(): void
    {
        $info = CardInfoView::build(self::same(...));
        self::assertCount(58, $info);
        foreach ($info as $cardNo => $card) {
            self::assertLessThan(1000, $cardNo);
            foreach (['set', 'returnDock', 'amuletStrength', 'amuletBack'] as $key) {
                self::assertArrayNotHasKey($key, $card, "{$cardNo} に {$key} を付けない");
            }
            foreach ($card['effects'] as $effect) {
                self::assertSame(['trigger', 'priority', 'text'], array_keys($effect), "{$cardNo} の効果の項目は 5A のまま");
            }
        }
        self::assertSame($info, CardInfoView::build(self::same(...), false));
    }

    public function testAbyssIncludesAllCardsWithExtraFields(): void
    {
        $info = CardInfoView::build(self::same(...), true);
        self::assertCount(114, $info);
        self::assertSame(array_map('intval', array_keys(CardDefinitions::all(null))), array_keys($info), '全セットの typeId の昇順');
        $standard = CardInfoView::build(self::same(...));
        foreach ($standard as $cardNo => $card) {
            // STANDARD のカードの 5A の項目は同じ。ABYSS 用の項目が足されるだけ
            $abyssCard = $info[$cardNo];
            foreach ($card as $key => $value) {
                if ($key === 'effects') {
                    continue;
                }
                self::assertSame($value, $abyssCard[$key], "{$cardNo} の {$key}");
            }
            self::assertSame('standard', $abyssCard['set']);
            foreach ($card['effects'] as $i => $effect) {
                foreach ($effect as $key => $value) {
                    self::assertSame($value, $abyssCard['effects'][$i][$key]);
                }
            }
        }
        $abyssCount = 0;
        foreach ($info as $cardNo => $card) {
            self::assertSame($cardNo, $card['cardNo']);
            if ($cardNo >= 1000) {
                $abyssCount++;
                self::assertSame('abyss', $card['set']);
                self::assertGreaterThanOrEqual(80, $card['face'], "{$cardNo} の face");
                self::assertLessThanOrEqual(135, $card['face']);
                self::assertNotSame('', $card['name']);
                foreach ($card['effects'] as $effect) {
                    self::assertNotSame('', $effect['text'], "{$cardNo} の効果文");
                }
            }
            self::assertIsBool($card['returnDock']);
            foreach ($card['effects'] as $effect) {
                self::assertArrayHasKey('dockedInner', $effect);
                self::assertIsBool($effect['optional']);
            }
        }
        self::assertSame(56, $abyssCount);
    }

    public function testAbyssFieldsContent(): void
    {
        $info = CardInfoView::build(self::same(...), true);
        $key = static fn(CardKey $k): int => $k->typeId();

        // 帰還整備の印は 19 枚（revision の return_maintain）
        self::assertCount(19, array_filter($info, static fn(array $c): bool => $c['returnDock']));

        // 整備中の効果: 中の発動条件。ずっと働くものは null
        $skylight = $info[$key(CardKey::EverWatchingSkylight)];
        self::assertTrue($skylight['returnDock']);
        self::assertSame('maintaining', $skylight['effects'][0]['trigger']);
        self::assertNull($skylight['effects'][0]['dockedInner']);
        $hamaya = $info[$key(CardKey::AstroHamaya)];
        self::assertSame(['maintaining', 'fame-change'], array_column($hamaya['effects'], 'trigger'));
        self::assertSame(['power-change', null], array_column($hamaya['effects'], 'dockedInner'));
        $swapping = $info[$key(CardKey::SwappingBolt)];
        self::assertSame(['draw', 'maintaining'], array_column($swapping['effects'], 'trigger'));
        self::assertSame([null, 'draw'], array_column($swapping['effects'], 'dockedInner'));
        self::assertSame([true, true], array_column($swapping['effects'], 'optional'));
        $kairos = $info[$key(CardKey::KairosGlass)];
        self::assertSame('preparing', $kairos['effects'][0]['dockedInner']);

        // お守り: 強弱と表裏の相手の typeId
        $strong = $info[$key(CardKey::SendOffCharm)];
        self::assertSame('strong', $strong['amuletStrength']);
        self::assertSame($key(CardKey::FortuneCharm), $strong['amuletBack']);
        self::assertSame(['AMULET'], $strong['symbols']);
        $weak = $info[$key(CardKey::SafeVoyageCharm)];
        self::assertSame('weak', $weak['amuletStrength']);
        self::assertSame($key(CardKey::WardCharm), $weak['amuletBack']);
        self::assertNull($info[$key(CardKey::RobotArm)]['amuletStrength']);
        self::assertNull($info[$key(CardKey::RobotArm)]['amuletBack']);

        // 語（ABYSS の 8 枚）
        $withWords = array_filter($info, static fn(array $c, int $no): bool => $no >= 1000 && $c['words'] !== [], ARRAY_FILTER_USE_BOTH);
        self::assertCount(8, $withWords);
    }
}
