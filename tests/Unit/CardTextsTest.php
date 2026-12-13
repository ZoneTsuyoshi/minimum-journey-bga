<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Data\CardInfoView;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\CardTexts;
use Bga\Games\MinimumJourney\Material\Trigger;
use PHPUnit\Framework\TestCase;

/**
 * 英語の名前・効果文・フレーバー（019 §5.3）が、カード定義と食い違っていないこと。
 */
final class CardTextsTest extends TestCase
{
    /** 効果文に使えるトークン（revision の icon_tokens.csv の英語の列。019 §5.4） */
    private const TOKENS = [
        'Power', 'Cost', 'Fame', 'Earth', 'Solar', 'MilkyWay', 'Virgo', 'Laniakea', 'Abyss', 'Unknown', 'Amulet', 'Flag', 'Crew', 'Ship',
        'OnDraw', 'OnGain', 'OnBanish', 'OnDock', 'ExploreStart', 'Exploring', 'OnReturn', 'ReturnDock', 'Docked', 'PowerChange', 'FameChange',
    ];

    public function testEveryCardHasTextsMatchingItsDefinition(): void
    {
        self::assertCount(114, CardTexts::all(), 'STANDARD 58 + ABYSS 56');
        self::assertCount(114, CardDefinitions::all(null));
        foreach (CardDefinitions::all(null) as $cardNo => $definition) {
            $texts = CardTexts::get((string) $cardNo);
            self::assertNotNull($texts, (string) $cardNo);
            self::assertSame($definition->nameEn, $texts['name'], "{$cardNo} の英語名（ログに出る名前）と一致");
            self::assertSame($definition->id, $definition->key()->value);

            self::assertSame(
                array_map(static fn(Trigger $t): string => $t->value, $definition->triggers()),
                array_map(static fn(array $e): string => $e['trigger']->value, $texts['effects']),
                "{$cardNo} の発動条件",
            );
            foreach ($texts['effects'] as $effect) {
                self::assertNotSame('', trim($effect['text']), (string) $cardNo);
            }
            if ($definition->subtype !== null) {
                self::assertCount($definition->artCount, $texts['flavors'] ?? [], "{$cardNo}: 絵柄ごとのフレーバー");
            } else {
                self::assertNotSame('', $texts['flavor'] ?? '', "{$cardNo}: フレーバー");
            }
        }
    }

    public function testTextsOnlyUseKnownBracketTokens(): void
    {
        foreach (CardTexts::all() as $key => $texts) {
            foreach ($texts['effects'] as $effect) {
                preg_match_all('/\[(\w+)\]/', $effect['text'], $m);
                foreach ($m[1] as $token) {
                    self::assertContains($token, self::TOKENS, "{$key}: [{$token}]");
                }
                self::assertDoesNotMatchRegularExpression('/\{\w+\}/', $effect['text'], "{$key}: 波括弧の表記が残っている");
            }
        }
    }

    public function testInfoViewCarriesTranslatedTextAndStats(): void
    {
        $info = CardInfoView::build(static fn(string $text): string => strtoupper($text));
        $key = static fn(CardKey $k): int => $k->typeId();

        self::assertCount(58, $info, 'ABYSS のカードは画面の cardInfo に出ない（まだ使わない）');
        self::assertArrayNotHasKey(CardKey::FundaCrane->typeId(), $info);
        $arm = $info[$key(CardKey::RobotArm)];
        self::assertSame('ROBOT ARM', $arm['name']);
        self::assertSame('Robot Arm', $arm['nameEn']);
        self::assertSame('ロボットアーム', $arm['nameJa']);
        self::assertSame('105', $arm['printedId']);
        self::assertSame(2, $arm['cost']);
        self::assertSame(['SOLAR_SYSTEM'], $arm['symbols']);
        self::assertSame('draw', $arm['effects'][0]['trigger']);
        self::assertSame(2, $arm['effects'][0]['priority']);
        self::assertSame('LOOK AT YOUR TOP 2 CARDS AND PUT THEM BACK IN ANY ORDER.', $arm['effects'][0]['text']);
        self::assertIsString($arm['flavor']);

        $pedal = $info[$key(CardKey::PedalGenerator)];
        self::assertSame(['power-change', 'fame-change'], array_column($pedal['effects'], 'trigger'));
        self::assertSame('+1 [POWER] PER [EARTH] IN YOUR RIG (MAX 3 [POWER]).', $pedal['effects'][0]['text']);

        $charm = $info[$key(CardKey::SafeVoyageCharm)];
        self::assertNull($charm['cost'], 'お守りにコストは無い');
        self::assertSame(['AMULET'], $charm['symbols']);
        self::assertSame('157', $charm['printedId']);
        self::assertSame([], $info[$key(CardKey::Flag)]['effects']);
        self::assertCount(6, $info[$key(CardKey::Flag)]['flavor'], '初期カードのフレーバーは絵柄ごと');
        self::assertSame('draw', $info[$key(CardKey::LaserSight)]['effects'][0]['trigger']);
        self::assertSame(3, $info[$key(CardKey::LaserSight)]['effects'][0]['priority']);
    }
}
