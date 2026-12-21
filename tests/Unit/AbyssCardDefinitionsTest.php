<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Material\AmuletStrength;
use Bga\Games\MinimumJourney\Material\CardCategory;
use Bga\Games\MinimumJourney\Material\CardDefinition;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\CardSet;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\ExploringStage;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;
use PHPUnit\Framework\TestCase;

/**
 * 取り込んだ ABYSS 56 種の定義（017 §6、021 §3・§4・§8-1）と、「ABYSS は既定の一覧に出ない」こと。
 * ABYSS のカードは、ゲームオプションが入るまでどこからも使われない（021 §15-2 の I-40）。
 */
final class AbyssCardDefinitionsTest extends TestCase
{
    /**
     * 状態 27 に出るカード。I-43b の 6 枚（A104・A115 は assign、ほかは pick）と、I-44a1 のドロー時の 10 枚
     * （A102・A106・A127・A131・A134・A146 は pick、A103・A143 は confirm、A132・A147 は assign）。キーはカードの識別子（CardDefinition::id）
     */
    private const EFFECT_CHOICE_ACTIONS = [
        'drowsy_second_hand' => 'actEffectAssign',
        'magic_hand' => 'actEffectPick',
        'sparrow_box' => 'actEffectPick',
        'weavers_tear' => 'actEffectPick',
        'micro_gray_hole_maker' => 'actEffectAssign',
        'auto_maintenance_bot' => 'actEffectPick',
        'naughty_screwdriver' => 'actEffectPick',
        'teleportation_eye' => 'actEffectConfirm',
        'emergency_button' => 'actEffectPick',
        'otherworld_codex' => 'actEffectPick',
        'trinity_smelter' => 'actEffectPick',
        'micro_wormhole_maker' => 'actEffectAssign',
        'mass_sync_gate' => 'actEffectPick',
        'subspace_storage' => 'actEffectConfirm',
        'via_lucis' => 'actEffectPick',
        'book_of_providence' => 'actEffectAssign',
    ];

    /** 帰還整備のバッジを持つ 19 枚（017 §3.6） */
    private const RETURN_DOCK_IDS = [
        'A110', 'A112', 'A117', 'A119', 'A120', 'A121', 'A126', 'A128', 'A129', 'A136', 'A137', 'A138', 'A139', 'A140', 'A141',
        'A145', 'A150', 'A151', 'A152',
    ];

    private static function of(CardKey $key): CardDefinition
    {
        $definition = CardDefinitions::get($key->cardNo());
        self::assertNotNull($definition, $key->value);
        return $definition;
    }

    /**
     * @return list<CardDefinition>
     */
    private static function abyss(): array
    {
        return array_values(CardDefinitions::all(CardSet::Abyss));
    }

    public function testFiftySixCardsWithTypeIdsFrom1001To1056(): void
    {
        $abyss = CardDefinitions::all(CardSet::Abyss);
        self::assertCount(56, $abyss);
        self::assertSame(array_map('strval', range(1001, 1056)), array_map('strval', array_keys($abyss)));
        $printed = [];
        foreach ($abyss as $cardNo => $definition) {
            self::assertSame(CardSet::Abyss, $definition->set, $definition->id);
            self::assertSame((string) $cardNo, $definition->cardNo);
            self::assertSame($definition->key()->cardNo(), (string) $cardNo);
            self::assertMatchesRegularExpression('/^A1[0-5]\d$/', $definition->printedId);
            self::assertSame(1, $definition->count, $definition->id);
            $printed[] = $definition->printedId;
        }
        sort($printed);
        self::assertSame(array_map(static fn(int $n): string => 'A' . $n, range(101, 156)), $printed, '印刷の ID は A101〜A156（typeId の順とは A109・A110 などで入れ替わる）');
        self::assertSame('A110', self::of(CardKey::EverWatchingSkylight)->printedId);
        self::assertSame(1009, CardKey::EverWatchingSkylight->typeId(), 'A110 の初版の ID は A009（v1）');
        self::assertSame(1010, CardKey::SparrowBox->typeId(), 'A109 の初版の ID は A010（v1）');
    }

    public function testDefaultListsReturnOnlyStandard(): void
    {
        self::assertCount(58, CardDefinitions::all());
        self::assertCount(58, CardDefinitions::all(CardSet::Standard));
        self::assertCount(114, CardDefinitions::all(null));
        foreach (CardDefinitions::all() as $definition) {
            self::assertSame(CardSet::Standard, $definition->set, $definition->id);
        }
        // 既定の一覧は、ABYSS のカードを 1 枚も見せない（GameSetup・名声変動・統計など、いまの呼び出し側が ABYSS を見ない）
        self::assertSame(15, count(CardDefinitions::byCost(2)), 'ABYSS のコスト 2（13 枚）は入らない');
        self::assertSame([15, 15, 12, 10], array_map(static fn(int $c): int => count(CardDefinitions::byCost($c)), [2, 4, 6, 8]));
        self::assertSame(['unknown'], array_map(static fn(CardDefinition $d): string => $d->id, CardDefinitions::byCost(10)), 'STANDARD のコスト 10 は Unknown（156）だけ。ABYSS の深淵は入らない');
        self::assertSame([], CardDefinitions::byCost(12));
        self::assertSame([], CardDefinitions::byCost(13));
        self::assertSame([], CardDefinitions::bySymbol(Symbol::Abyss));
        self::assertCount(1, CardDefinitions::byCategory(CardCategory::UnknownBand));
        self::assertCount(2, CardDefinitions::byCategory(CardCategory::CharmCard));
        self::assertSame([], CardDefinitions::byTrigger(Trigger::Docked));
        self::assertSame([], CardDefinitions::byTrigger(Trigger::Return));
        self::assertSame(78, CardDefinitions::totalCount());
        foreach (CardDefinitions::byTrigger(Trigger::Gain) as $definition) {
            self::assertSame(CardSet::Standard, $definition->set);
        }
    }

    public function testAbyssListsAreSelectableBySet(): void
    {
        $costs = array_map(static fn(int $c): int => count(CardDefinitions::byCost($c, CardSet::Abyss)), [2, 4, 6, 8, 10]);
        self::assertSame([13, 8, 8, 7, 16], $costs, '017 §6.1。探査カードは 52 枚');
        self::assertCount(1, CardDefinitions::byCost(12, CardSet::Abyss));
        self::assertCount(1, CardDefinitions::byCost(13, CardSet::Abyss));
        self::assertCount(2, CardDefinitions::byCost(null, CardSet::Abyss), 'お守り（強）の両面');
        self::assertCount(2, CardDefinitions::byCategory(CardCategory::UnknownBand, CardSet::Abyss));
        self::assertCount(2, CardDefinitions::byCategory(CardCategory::CharmCard, CardSet::Abyss));
        self::assertCount(52, CardDefinitions::byCategory(CardCategory::Drift, CardSet::Abyss));
        self::assertCount(0, CardDefinitions::byCategory(CardCategory::Starter, CardSet::Abyss));
        self::assertSame(55, CardDefinitions::totalCount(CardSet::Abyss), '探査 52 + Unknown 2 + お守り 1（両面）');
        self::assertSame(133, CardDefinitions::totalCount(null));
        // 全セットを足した探査カードは、全人数の規定枚数に足りる（016 §3-9。コスト 2 は 28、10 は 16）
        self::assertSame(28, count(CardDefinitions::byCost(2, null)));
        self::assertSame(16, count(array_filter(CardDefinitions::byCost(10, null), static fn(CardDefinition $d): bool => $d->category === CardCategory::Drift)));
    }

    public function testSymbolsFollowTheCostBand(): void
    {
        $abyssCards = array_filter(self::abyss(), static fn(CardDefinition $d): bool => $d->cost === 10);
        self::assertCount(16, $abyssCards);
        foreach ($abyssCards as $definition) {
            self::assertSame([Symbol::Abyss], $definition->symbols, $definition->id);
        }
        self::assertCount(16, CardDefinitions::bySymbol(Symbol::Abyss, CardSet::Abyss));
        self::assertSame([Symbol::Laniakea], self::of(CardKey::PitchBlackMap)->symbols, 'A130 の所属はラニアケア（[深淵]は効果で参照するだけ）');
        self::assertSame([Symbol::Amulet], self::of(CardKey::SendOffCharm)->symbols);
        self::assertSame([Symbol::Unknown], self::of(CardKey::UnknownIi)->symbols);
        self::assertSame(CardCategory::UnknownBand, self::of(CardKey::UnknownIii)->category);
        self::assertSame(CardCategory::CharmCard, self::of(CardKey::FortuneCharm)->category);
        self::assertSame([12, 12, 12], [self::of(CardKey::UnknownIi)->cost, self::of(CardKey::UnknownIi)->power, self::of(CardKey::UnknownIi)->fame]);
        self::assertSame([13, 13, 13], [self::of(CardKey::UnknownIii)->cost, self::of(CardKey::UnknownIii)->power, self::of(CardKey::UnknownIii)->fame]);
        self::assertSame([], self::of(CardKey::UnknownIi)->effects);
    }

    public function testReturnDockBadgeIsOnTheNineteenCardsOnly(): void
    {
        $withBadge = array_values(array_map(
            static fn(CardDefinition $d): string => $d->printedId,
            array_filter(self::abyss(), static fn(CardDefinition $d): bool => $d->returnDock),
        ));
        sort($withBadge);
        self::assertSame(self::RETURN_DOCK_IDS, $withBadge);
        foreach (CardDefinitions::all() as $definition) {
            self::assertFalse($definition->returnDock, 'STANDARD のカードに帰還整備はない: ' . $definition->id);
        }
        // 例外: A123 スワッピングボルトは整備中(ドロー時)を持つがバッジはない（ドロー時に自分を整備する）
        self::assertFalse(self::of(CardKey::SwappingBolt)->returnDock);
        // 整備中の効果を持つカードは、A123 を除いてバッジがある（整備時の効果を持つカードにはない）
        foreach (self::abyss() as $definition) {
            $hasDocked = array_filter($definition->effects, static fn($e): bool => $e->trigger === Trigger::Docked) !== [];
            if ($hasDocked && $definition->id !== CardKey::SwappingBolt->value && $definition->id !== CardKey::EverWatchingSkylight->value) {
                self::assertTrue($definition->returnDock, $definition->id);
            }
            if (array_filter($definition->effects, static fn($e): bool => $e->trigger === Trigger::Dock) !== []) {
                self::assertFalse($definition->returnDock, $definition->id);
            }
        }
    }

    public function testA155HasTwoPowerChangeStages(): void
    {
        // 2026-12-21 の版: 「2 ラウンド目以降」と「[地球] 1 枚以下」が別々の段（どちらも探査力変動・優先度 2。結果は同じ。Q383）
        $effects = self::of(CardKey::SendOffCharm)->effects;
        self::assertCount(2, $effects);
        self::assertSame([Trigger::PowerChange, Trigger::PowerChange], array_map(static fn(EffectDefinition $e): Trigger => $e->trigger, $effects));
        self::assertSame([2, 2], array_map(static fn(EffectDefinition $e): int => $e->priority, $effects));
        self::assertSame(['ROUND_AT_LEAST', 'SYMBOL_AT_MOST'], array_map(static fn(EffectDefinition $e): string => (string) $e->params['rule'], $effects));
    }

    public function testAmuletStrengthAndBack(): void
    {
        $weak157 = self::of(CardKey::SafeVoyageCharm);
        $weak158 = self::of(CardKey::WardCharm);
        $strong155 = self::of(CardKey::SendOffCharm);
        $strong156 = self::of(CardKey::FortuneCharm);
        self::assertSame(AmuletStrength::Weak, $weak157->amuletStrength);
        self::assertSame(AmuletStrength::Weak, $weak158->amuletStrength);
        self::assertSame(AmuletStrength::Strong, $strong155->amuletStrength);
        self::assertSame(AmuletStrength::Strong, $strong156->amuletStrength);
        self::assertSame(CardKey::WardCharm, $weak157->amuletBack);
        self::assertSame(CardKey::SafeVoyageCharm, $weak158->amuletBack);
        self::assertSame(CardKey::FortuneCharm, $strong155->amuletBack);
        self::assertSame(CardKey::SendOffCharm, $strong156->amuletBack);
        self::assertSame([CardSet::Standard, CardSet::Standard, CardSet::Abyss, CardSet::Abyss], [$weak157->set, $weak158->set, $strong155->set, $strong156->set]);
        self::assertSame([2, 2, 1, 1], [$strong155->fame, $strong156->fame, $weak157->fame, $weak158->fame]);
        // お守りの表裏は、同じ強さの組で、お互いを指す
        foreach (CardDefinitions::all(null) as $definition) {
            if ($definition->category !== CardCategory::CharmCard) {
                self::assertNull($definition->amuletStrength, $definition->id);
                self::assertNull($definition->amuletBack, $definition->id);
                continue;
            }
            self::assertNotNull($definition->amuletStrength, $definition->id);
            self::assertNotNull($definition->amuletBack, $definition->id);
            $back = self::of($definition->amuletBack);
            self::assertSame($definition->key(), $back->amuletBack, $definition->id);
            self::assertSame($definition->amuletStrength, $back->amuletStrength, $definition->id);
            self::assertSame($definition->set, $back->set, $definition->id);
        }
    }

    public function testTriggersAndPrioritiesOfRepresentativeCards(): void
    {
        $a111 = self::of(CardKey::MissionarysLastLetter);
        self::assertSame([Trigger::Return, Trigger::FameChange], $a111->triggers());
        self::assertSame([1, 2], array_map(static fn($e): int => $e->priority, $a111->effects));

        $a123 = self::of(CardKey::SwappingBolt);
        self::assertSame([Trigger::Draw, Trigger::Docked], $a123->triggers());
        self::assertNull($a123->effects[0]->dockedInner);
        self::assertSame(Trigger::Draw, $a123->effects[1]->dockedInner);

        // A152 惰眠香: 整備中(ドロー時) と 整備中(探査中)。どちらも優先度 5（コミット済みの版。017 U-21）
        $a152 = self::of(CardKey::SlumberIncense);
        self::assertSame([Trigger::Docked, Trigger::Docked], $a152->triggers());
        self::assertSame([Trigger::Draw, Trigger::Exploring], array_map(static fn($e): ?Trigger => $e->dockedInner, $a152->effects));
        self::assertSame([5, 5], array_map(static fn($e): int => $e->priority, $a152->effects));
        self::assertSame([['draw'], ['exploring']], array_map(static fn($e): ?array => $e->targets, $a152->effects));

        $a135 = self::of(CardKey::DarkMatters);
        self::assertSame(Trigger::ExploreStart, $a135->effects[0]->trigger);
        self::assertSame(5, $a135->effects[0]->priority);
        self::assertSame(['explore-start', 'exploring'], $a135->effects[0]->targets);

        $a128 = self::of(CardKey::PocketZeroGSphere);
        self::assertSame([Trigger::Docked], $a128->triggers());
        self::assertNull($a128->effects[0]->dockedInner, '整備中（ずっと）');

        self::assertSame(Trigger::Banish, self::of(CardKey::SparrowBox)->effects[0]->trigger);
        self::assertSame(Trigger::Dock, self::of(CardKey::WeaversTear)->effects[0]->trigger);
        self::assertSame(Trigger::Docked, self::of(CardKey::TomeOfTwinSummoning)->effects[0]->trigger);
        self::assertSame(Trigger::Draw, self::of(CardKey::TomeOfTwinSummoning)->effects[0]->dockedInner);
        self::assertSame(Trigger::Gain, self::of(CardKey::CelestialGift)->effects[0]->dockedInner);
        self::assertSame([], array_map(static fn($e): int => $e->priority, self::of(CardKey::UnknownIi)->effects));
        self::assertSame(4, self::of(CardKey::HeroStatue)->effects[0]->priority);
        self::assertSame(1, self::of(CardKey::KairosGlass)->effects[0]->priority);
        self::assertSame(Trigger::Prepping, self::of(CardKey::KairosGlass)->effects[0]->dockedInner);
        self::assertSame(3, self::of(CardKey::MegaMegaphone)->effects[0]->priority);
    }

    public function testExploringStagesAndConditions(): void
    {
        self::assertSame(ExploringStage::Reaction, self::of(CardKey::ShortFuseWrench)->effects[0]->exploringStage);
        self::assertSame(ExploringStage::Ongoing, self::of(CardKey::OperatorComms)->effects[0]->exploringStage);
        self::assertSame(['dock' => 'empty'], self::of(CardKey::OperatorComms)->effects[0]->condition);
        self::assertSame(['dock' => 'most'], self::of(CardKey::VeteransToolkit)->effects[0]->condition);
        self::assertSame(EffectKind::CostModifier, self::of(CardKey::BlueFlameGuideMap)->effects[0]->kind);
        self::assertSame(1, self::of(CardKey::BlueFlameGuideMap)->effects[0]->params['amount']);
        self::assertSame(-1, self::of(CardKey::RemoteScope)->effects[0]->params['amount']);
        // 探査中の段階は、発動条件が探査中の効果にだけ付く（整備中(探査中) には付かない）
        foreach (CardDefinitions::all(null) as $definition) {
            foreach ($definition->effects as $effect) {
                self::assertSame($effect->trigger === Trigger::Exploring, $effect->exploringStage !== null, $definition->id);
            }
        }
    }

    public function testEveryEffectIsWellFormed(): void
    {
        $innerAllowed = [Trigger::Draw, Trigger::PowerChange, Trigger::FameChange, Trigger::Gain, Trigger::Exploring, Trigger::Prepping];
        foreach (self::abyss() as $definition) {
            self::assertNotSame('', $definition->nameEn);
            foreach ($definition->effects as $effect) {
                self::assertGreaterThanOrEqual(1, $effect->priority, $definition->id);
                self::assertLessThanOrEqual(6, $effect->priority, $definition->id);
                if ($effect->trigger === Trigger::Docked) {
                    self::assertTrue($effect->dockedInner === null || in_array($effect->dockedInner, $innerAllowed, true), $definition->id);
                } else {
                    self::assertNull($effect->dockedInner, $definition->id);
                }
                // 状態 27 EffectChoice に出るカードだけが choice を持つ（I-43b の 6 枚・I-44a1 の 10 枚）。残りの ABYSS の選択の状態は後のタスクで割り当てる
                $expected = self::EFFECT_CHOICE_ACTIONS[$definition->id] ?? null;
                self::assertSame($expected === null ? null : ['state' => 27, 'action' => $expected], $effect->choice, $definition->id);
            }
        }
        // 効果のあるカードは 54 枚（A153・A154 は効果なし）、効果の段は 68（A155 は 2 段。Q383）
        $withEffects = array_filter(self::abyss(), static fn(CardDefinition $d): bool => $d->effects !== []);
        self::assertCount(54, $withEffects);
        self::assertSame(68, array_sum(array_map(static fn(CardDefinition $d): int => count($d->effects), self::abyss())));
    }

    public function testNewEffectKindsExistAndHeroStatueDoesNotStopPowerChange(): void
    {
        $names = [
            'CARD_DISPOSE', 'DOCK_TURN', 'DOCK_MOVE', 'REFILL', 'GAIN_TO_TOP', 'LOOK_TOP_ANYTIME', 'AMULET_FLIP', 'AMULET_POWER', 'DRAW_TWICE',
            'PREP_STOP_TO_DRAW', 'DOCK_SWAP_PREP', 'TURN_ORDER_AMONG_EQUAL', 'ALL_OPTIONAL', 'DECK_BOTTOM_REFILL', 'SUPPRESS_OTHERS',
            'POWER_BOOST_FILTER', 'ADDITIONAL_GAIN_ON_GAIN', 'PREP_LATE_ALWAYS',
        ];
        foreach ($names as $name) {
            self::assertNotNull(EffectKind::tryFrom($name), $name);
        }
        self::assertCount(24 + 18, EffectKind::cases());
        // A144 英雄像（POWER_REWRITE の higher_of）は、ほかの探査力変動を止める書き換え（121 など）ではない
        $hero = self::of(CardKey::HeroStatue)->effects[0];
        self::assertSame(EffectKind::PowerRewrite, $hero->kind);
        self::assertFalse($hero->stopsPowerChange());
        self::assertTrue($hero->fameChangeExempt);
        self::assertTrue(self::of(CardKey::OreMixer)->effects[0]->stopsPowerChange(), '121 は止める書き換えのまま');
    }

    public function testLookupsReachAbyssRegardlessOfSet(): void
    {
        self::assertSame(CardKey::FundaCrane->value, CardDefinitions::get('1001')?->id);
        self::assertSame('1056', CardDefinitions::getById('fortune_charm')?->cardNo);
        self::assertNull(CardDefinitions::get('1057'));
        self::assertSame(CardSet::Standard, CardDefinitions::get('001')?->set);
    }
}
