<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\EffectSource;
use Bga\Games\MinimumJourney\Flow\ExploreOrder;
use Bga\Games\MinimumJourney\Flow\ExploreStartEffects;
use Bga\Games\MinimumJourney\Flow\ExploreStartOutcome;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Trigger;
use PHPUnit\Framework\TestCase;

/**
 * 探査開始時の効果（021 §6-4。A124・A135）と、探査中の抑止（A152 の整備中(探査中)）の純粋な部分。
 * 裁定: Q074（手番の前後によらず止める）・Q141（先に解決した止める効果が後を止める）・Q351（A135 は探査開始時も止める。A152 は止めない）・
 * Q433・Q671・Q836・Q837・Q853・Q867〜Q870（A124）。境界ケース E-14。
 */
final class ExploreStartTest extends TestCase
{
    private const A = 1;
    private const B = 2;
    private const C = 3;
    private const D = 4;
    private const SEATS = [self::A, self::B, self::C, self::D];

    private static int $nextId = 1;

    /**
     * 探査開始時の効果の源（カードの最初の ExploreStart の効果）。
     */
    private static function startSource(CardKey $key): EffectSource
    {
        $card = new Card(self::$nextId++, Zone::Prep, 0, 0, $key->typeId(), 0, false);
        $effect = CardDefinitions::get(sprintf('%03d', $key->typeId()))?->effectsFor(Trigger::ExploreStart)[0];
        self::assertNotNull($effect);

        return new EffectSource(EffectSource::PREP, $card, $card, $effect, 0);
    }

    /**
     * A152 の整備中(探査中) の効果の源。
     */
    private static function incense(): EffectSource
    {
        $card = new Card(self::$nextId++, Zone::Dock, 0, 0, CardKey::SlumberIncense->typeId(), 0, true);
        foreach (CardDefinitions::get(sprintf('%03d', $card->cardNo))?->effectsFor(Trigger::Docked) ?? [] as $index => $effect) {
            if ($effect->dockedInner === Trigger::Exploring) {
                return new EffectSource(EffectSource::DOCK, $card, $card, $effect, $index);
            }
        }
        self::fail('A152 に整備中(探査中) の効果がない');
    }

    /**
     * @return list<string> 起きたことの記録（「種類:人」）
     */
    private static function kinds(ExploreStartOutcome $outcome): array
    {
        return array_map(static fn(array $e): string => $e['kind'] . ':' . $e['player'], $outcome->events);
    }

    public function testNothingHappensWithoutAnyEffect(): void
    {
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::A, []);
        self::assertSame([], $outcome->suppressed);
        self::assertSame([], $outcome->firsts);
        self::assertSame([], $outcome->events);
    }

    public function testDarkMattersStopsEveryoneElseAndOnlyTheOwnerWorks(): void
    {
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::A, [self::C => [self::startSource(CardKey::DarkMatters)]]);
        self::assertSame([self::A => self::C, self::B => self::C, self::D => self::C], $outcome->suppressed, '手番の前後によらず他の全員（Q074）');
        self::assertSame(['suppress:' . self::C], self::kinds($outcome));
        self::assertSame([self::A, self::B, self::D], $outcome->events[0]['targets']);
    }

    public function testTheFirstDarkMattersInTheResolutionOrderStopsTheOtherOne(): void
    {
        // R2: お守りの持ち主（B）から時計回り B → C → D → A。B の A135 が先に解決し、後の D の A135 を止める（Q141 の考え方）
        $sources = [self::D => [self::startSource(CardKey::DarkMatters)], self::B => [self::startSource(CardKey::DarkMatters)]];
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::B, $sources);
        self::assertSame([self::A => self::B, self::C => self::B, self::D => self::B], $outcome->suppressed);
        self::assertSame(['suppress:' . self::B], self::kinds($outcome), '止められた D の A135 は働かない');

        $outcome = ExploreStartEffects::resolve(self::SEATS, self::D, $sources);
        self::assertSame([self::A => self::D, self::B => self::D, self::C => self::D], $outcome->suppressed, 'お守りが D なら D が先');
    }

    public function testLaunchSiteStockPutsTheOwnerFirstOnlyForTheOwner(): void
    {
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::A, [self::B => [self::startSource(CardKey::LaunchSiteStock)]]);
        self::assertSame([self::B], $outcome->firsts);
        self::assertSame([], $outcome->suppressed);
        self::assertSame(['turnOrder:' . self::B], self::kinds($outcome));
    }

    public function testLaunchSiteStockOfAStoppedPlayerDoesNotWork(): void
    {
        // Q351: A135 は他の人の探査開始時も止める。A135 は優先度 5、A124 は優先度 3 なので、A135 が先に解決する
        $sources = [
            self::B => [self::startSource(CardKey::LaunchSiteStock)],
            self::C => [self::startSource(CardKey::DarkMatters)],
            self::D => [self::startSource(CardKey::LaunchSiteStock)],
        ];
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::A, $sources);
        self::assertSame([], $outcome->firsts, 'B・D の A124 は C の A135 に止められる');
        self::assertSame(['suppress:' . self::C], self::kinds($outcome));
    }

    public function testTheOwnerOfBothCardsKeepsTheirLaunchSiteStock(): void
    {
        $sources = [self::C => [self::startSource(CardKey::LaunchSiteStock), self::startSource(CardKey::DarkMatters)]];
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::A, $sources);
        self::assertSame([self::C], $outcome->firsts, '自分の A135 は自分を止めない');
        self::assertSame(['suppress:' . self::C, 'turnOrder:' . self::C], self::kinds($outcome), '優先度 5 の A135 が先、優先度 3 の A124 が後');
    }

    public function testSeveralLaunchSiteStocksAllWorkAndAreOrderedByTheResolutionOrder(): void
    {
        $sources = [self::D => [self::startSource(CardKey::LaunchSiteStock)], self::B => [self::startSource(CardKey::LaunchSiteStock)]];
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::C, $sources);
        self::assertSame([self::D, self::B], $outcome->firsts, 'R2: C → D → A → B。解決した順');
    }

    public function testIncenseStopsOthersExploringButNotTheirExploreStart(): void
    {
        // Q351: A152 は探査中だけを止める。A152 に止められた人の A124 は働く
        $outcome = ExploreStartEffects::resolve(
            self::SEATS,
            self::A,
            [self::B => [self::startSource(CardKey::LaunchSiteStock)]],
            [self::C => self::incense()],
        );
        self::assertSame([self::B], $outcome->firsts);
        self::assertSame([self::A => self::C, self::B => self::C, self::D => self::C], $outcome->suppressed);
    }

    public function testDarkMattersStopsTheIncenseExploringHalfOfAnotherPlayer(): void
    {
        // E-14: A135 が先に止める。A135 に止められた人の A152 の探査中の半分は働かない
        $outcome = ExploreStartEffects::resolve(
            self::SEATS,
            self::A, // R2: A が最初。A152 の持ち主 A が先でも、A135（探査開始時）が先に解決する
            [self::C => [self::startSource(CardKey::DarkMatters)]],
            [self::A => self::incense()],
        );
        self::assertSame([self::A => self::C, self::B => self::C, self::D => self::C], $outcome->suppressed);
        self::assertSame(['suppress:' . self::C], self::kinds($outcome), 'A の A152 は働かず、C を止めない');
    }

    public function testIncenseOfThePlayerWhoHasDarkMattersIsRedundantButHarmless(): void
    {
        $outcome = ExploreStartEffects::resolve(
            self::SEATS,
            self::A,
            [self::C => [self::startSource(CardKey::DarkMatters)]],
            [self::C => self::incense()],
        );
        self::assertSame([self::A => self::C, self::B => self::C, self::D => self::C], $outcome->suppressed);
        self::assertSame(['suppress:' . self::C], self::kinds($outcome), 'もう止める相手がいないので記録しない');
    }

    public function testTwoIncensesTheEarlierStopsTheLaterAndIsNotStopped(): void
    {
        // R2: お守りの持ち主 D から時計回り D → A → B → C。D の A152 が先に解決し、B の A152 の探査中の半分を止める
        $outcome = ExploreStartEffects::resolve(self::SEATS, self::D, [], [self::B => self::incense(), self::D => self::incense()]);
        self::assertSame([self::A => self::D, self::B => self::D, self::C => self::D], $outcome->suppressed);
        self::assertArrayNotHasKey(self::D, $outcome->suppressed, '先の人の探査中は止まらない');
        self::assertSame(['suppress:' . self::D], self::kinds($outcome), 'B の A152 は止められて働かない');
    }

    public function testIncenseOnlyStopsPlayersNotAlreadyStoppedByDarkMatters(): void
    {
        // B の A135 が A・C・D を止め、止められた D の A152 は働かない。B の記録は A135 の分だけ
        $outcome = ExploreStartEffects::resolve(
            self::SEATS,
            self::A,
            [self::B => [self::startSource(CardKey::DarkMatters)]],
            [self::D => self::incense(), self::B => self::incense()],
        );
        self::assertSame([self::A => self::B, self::C => self::B, self::D => self::B], $outcome->suppressed);
        self::assertSame(['suppress:' . self::B], self::kinds($outcome));
    }

    public function testThePhasePriorityIsTheOnlyThingThatDecidesWhoGoesFirstBetweenDarkMatters(): void
    {
        // 優先度は 5 と 3 だけ（ABYSS）。定義を確かめておく
        $darkMatters = self::startSource(CardKey::DarkMatters)->effect;
        self::assertSame(EffectKind::SuppressOthers, $darkMatters->kind);
        self::assertSame(5, $darkMatters->priority);
        $stock = self::startSource(CardKey::LaunchSiteStock)->effect;
        self::assertSame(EffectKind::TurnOrderAmongEqual, $stock->kind);
        self::assertSame(3, $stock->priority);
        self::assertSame(5, self::incense()->effect->priority, 'A152 の整備中(探査中) は 5（017 U-21。未確定 No.13）');
    }

    // ---- ExploreOrder::decide への反映（Q836・Q837・Q868・Q870） ----

    public function testTheFirstPlayerAmongEqualPrepCountsGoesFirstEvenWithAHigherOutput(): void
    {
        $prep = [self::A => 3, self::B => 3, self::C => 3, self::D => 2];
        $output = [self::A => 4, self::B => 9, self::C => 6, self::D => 5];
        self::assertSame([self::D, self::A, self::C, self::B], ExploreOrder::decide(self::SEATS, $prep, $output, self::A));
        self::assertSame([self::D, self::B, self::A, self::C], ExploreOrder::decide(self::SEATS, $prep, $output, self::A, [self::B]));
    }

    public function testThePrepCountComesBeforeTheLaunchSiteStock(): void
    {
        // 準備枚数が少ない人は A124 の持ち主より先のまま（Q836）
        $prep = [self::A => 1, self::B => 2, self::C => 2, self::D => 3];
        $output = [self::A => 9, self::B => 9, self::C => 1, self::D => 1];
        self::assertSame([self::A, self::B, self::C, self::D], ExploreOrder::decide(self::SEATS, $prep, $output, self::A, [self::B]));
        self::assertSame([self::A, self::C, self::B, self::D], ExploreOrder::decide(self::SEATS, $prep, $output, self::A), '効果がなければ出力が小さい C が先');
        self::assertSame([self::A, self::B, self::C, self::D], ExploreOrder::decide(self::SEATS, $prep, $output, self::A, [self::B, self::D]), 'D は準備枚数が違う人との順を変えない');
    }

    public function testSeveralOwnersAreOrderedAmongThemselvesByOutputThenDistance(): void
    {
        // Q836・Q870: A124 を準備した人どうしは、ふつうの決め方（探査出力が小さい方、同じならお守りから時計回りに近い方）
        $prep = [self::A => 2, self::B => 2, self::C => 2, self::D => 2];
        $output = [self::A => 5, self::B => 5, self::C => 5, self::D => 4];
        self::assertSame([self::D, self::B, self::C, self::A], ExploreOrder::decide(self::SEATS, $prep, $output, self::B, [self::B, self::D, self::C]));
        self::assertSame([self::C, self::D, self::A, self::B], ExploreOrder::decide(self::SEATS, $prep, [self::A => 5, self::B => 5, self::C => 4, self::D => 4], self::C, [self::C, self::D]));
    }
}
