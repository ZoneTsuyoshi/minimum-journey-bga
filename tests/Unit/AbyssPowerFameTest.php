<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\ExploreOutput;
use Bga\Games\MinimumJourney\Flow\FameModifiers;
use Bga\Games\MinimumJourney\Flow\FinalScorer;
use Bga\Games\MinimumJourney\Flow\PowerMod;
use Bga\Games\MinimumJourney\Flow\PowerModResult;
use Bga\Games\MinimumJourney\Flow\PrepCardInput;
use Bga\Games\MinimumJourney\Material\CardKey;
use PHPUnit\Framework\TestCase;

/**
 * ABYSS の探査力変動・名声変動（021 §6-3・§9・§10。I-44c）。期待値は裁定（Q 番号）とカードの印字から導いている。
 *
 * 印字の探査力/名声: 国旗 0/3・乗組員 1/2・初期探査船 2/1・コロニーキャンプ 2/0（太陽系）・鉱石ミキサー 2/4・割れない鏡 1/3・
 * 人力発電機 2/1・太陽光発電設備 2/1・アップグレードパーツ 1/1・核熱ブースター 4/3・重力反転装置 3/3・何かの部品 2/3・ゼウスマテリアル 4/3（5 所属）・
 * 巨大シーソー（A118）2/2・英雄像（A144）4/4（深淵）。
 */
final class AbyssPowerFameTest extends TestCase
{
    private static function c(CardKey $key): PrepCardInput
    {
        return PrepCardInput::of($key->typeId());
    }

    private static function side(CardKey $key): PrepCardInput
    {
        return PrepCardInput::of($key->typeId(), true);
    }

    /**
     * @param list<PrepCardInput> $cards
     * @param list<CardKey> $dock 整備場のカード（縦・横の区別なし）
     */
    private static function apply(array $cards, array $dock = [], bool $suppressed = false, int $round = 2, ?CardKey $charm = null): PowerModResult
    {
        return PowerMod::apply(
            $cards,
            $round,
            $charm?->typeId(),
            null,
            array_map(static fn(CardKey $k): int => $k->typeId(), $dock),
            $suppressed,
        );
    }

    // ---- A118 巨大シーソー（Q346・Q479）

    public function testA118CountsDockCardsUpToThree(): void
    {
        $seesaw = [self::c(CardKey::GiantSeesaw)];
        self::assertSame([2], self::apply($seesaw)->powers, '整備場が空なら印字の 2');
        self::assertSame([5], self::apply($seesaw, [CardKey::Flag, CardKey::Crew, CardKey::StarterShip])->powers, '3 枚で +3');
        self::assertSame([5], self::apply($seesaw, [CardKey::Flag, CardKey::Crew, CardKey::StarterShip, CardKey::ColonyCamp])->powers, '最大 3');
        self::assertSame([0], self::apply([self::side(CardKey::GiantSeesaw)], [CardKey::Flag])->powers, '横向きは効果を無視する');
    }

    public function testQ479A118CountsTheMysteryPartAndItsAttachedCardAsTwoInTheDock(): void
    {
        // 整備場ではそれぞれ 1 枚（準備場の一体の扱いは整備場にない）
        self::assertSame([4], self::apply([self::c(CardKey::GiantSeesaw)], [CardKey::MysteryPart, CardKey::Crew])->powers);
    }

    public function testQ346A118IsRewrittenByOreMixerLikeAnyPowerChange(): void
    {
        // 鉱石ミキサー（121）が直後の A118 の名声（2）を探査力にし、A118 の探査力変動は発動しない
        self::assertSame([2, 2], self::apply([self::c(CardKey::OreMixer), self::c(CardKey::GiantSeesaw)], [CardKey::Flag, CardKey::Crew, CardKey::StarterShip])->powers);
    }

    // ---- A112 アストロ破魔矢（Q408・Q887）

    public function testA112AddsOneToTheAmuletOnlyWhileHoldingIt(): void
    {
        $rig = [self::c(CardKey::Flag), self::c(CardKey::Crew), self::c(CardKey::StarterShip)];
        self::assertSame(0, self::apply($rig, [CardKey::AstroHamaya])->extra, 'お守りがなければ +1 する先がない');
        // 航路安全のお守り（2 ラウンド目以降 +1）と合わせて +2
        self::assertSame(2, self::apply($rig, [CardKey::AstroHamaya], false, 2, CardKey::SafeVoyageCharm)->extra);
        self::assertSame(1, self::apply($rig, [], false, 2, CardKey::SafeVoyageCharm)->extra);
    }

    public function testQ408TheAmuletBonusesAreHalvedAfterTheyAreAdded(): void
    {
        $rig = [self::c(CardKey::Flag), self::c(CardKey::Crew), self::c(CardKey::StarterShip)];
        $total = self::apply($rig, [CardKey::AstroHamaya], false, 2, CardKey::SafeVoyageCharm)->total();
        self::assertSame(0 + 1 + 2 + 1 + 1, $total);
        self::assertSame(2, ExploreOutput::decided($total, true), '5 を半分にして切り捨て');
    }

    public function testQ887A112AddsOnlyOnceEvenWithTheStrongAmulet(): void
    {
        // 門出のお守り（強）: 1 ラウンド目でも [地球] 1 枚以下で +1（Q383）。A112 の +1 は 1 回
        self::assertSame(1 + 1, self::apply([self::c(CardKey::Flag)], [CardKey::AstroHamaya], false, 1, CardKey::SendOffCharm)->extra);
    }

    // ---- A155 門出のお守り（Q383）

    public function testQ383TheTwoSentencesOfA155AreSeparateConditions(): void
    {
        $extra = static fn(array $rig, int $round): int => self::apply($rig, [], false, $round, CardKey::SendOffCharm)->extra;
        $flag = self::c(CardKey::Flag);
        $crew = self::c(CardKey::Crew);
        self::assertSame(1, $extra([$flag], 1), '1 ラウンド目でも [地球] 1 枚以下なら +1');
        self::assertSame(0, $extra([$flag, $crew], 1), '1 ラウンド目で [地球] 2 枚なら 0');
        self::assertSame(2, $extra([$flag], 2), '2 ラウンド目以降は +1 と [地球] 1 枚以下の +1');
        self::assertSame(1, $extra([$flag, $crew], 2), '2 ラウンド目以降でも [地球] 2 枚なら 2 つ目は満たさない');
        self::assertSame(1, $extra([$flag, self::side(CardKey::Crew)], 1), '横向きは所属を数えない');
        self::assertSame(1, $extra([self::c(CardKey::ColonyCamp)], 1), '[地球] が 0 枚でも +1');
        self::assertSame(1, $extra([], 1));
    }

    // ---- A151 堕落の石（Q078・Q347・Q421）

    public function testQ347TheStoneStopsRisesButNotFalls(): void
    {
        $oreMixerThenFlag = [self::c(CardKey::OreMixer), self::c(CardKey::Flag)];
        self::assertSame([2, 3], self::apply($oreMixerThenFlag)->powers);
        self::assertSame([2, 0], self::apply($oreMixerThenFlag, [], true)->powers, '書き換えで上がる分は止まる（元の探査力のまま）');
        // 下がる（名声の方が低い）ときは下がる
        self::assertSame([2, 1], self::apply([self::c(CardKey::OreMixer), self::c(CardKey::StarterShip)], [], true)->powers);
    }

    public function testQ347GravityInverterUnderTheStone(): void
    {
        $rig = [self::c(CardKey::GravityInverter), self::c(CardKey::Flag), self::c(CardKey::StarterShip), self::c(CardKey::Crew)];
        self::assertSame([3, 3, 1, 2], self::apply($rig)->powers);
        // 国旗 0→3 と乗組員 1→2 は上がるので止まる。初期探査船 2→1 は下がるので通す
        self::assertSame([3, 0, 1, 1], self::apply($rig, [], true)->powers);
    }

    public function testQ347HeroStatueUnderTheStone(): void
    {
        $rig = [self::c(CardKey::HeroStatue), self::c(CardKey::Flag), self::c(CardKey::Crew), self::c(CardKey::StarterShip)];
        self::assertSame([4, 3, 2, 2], self::apply($rig)->powers);
        self::assertSame([4, 0, 1, 2], self::apply($rig, [], true)->powers, '高い方にする（上がる）のは止まる');
    }

    public function testQ078TheStoneStopsEveryPowerChangeRise(): void
    {
        // お守り（157）・整備場の効果・A118・割れない鏡（参照）の上昇も止める
        self::assertSame(1, self::apply([], [], false, 2, CardKey::SafeVoyageCharm)->extra);
        self::assertSame(0, self::apply([], [], true, 2, CardKey::SafeVoyageCharm)->extra);
        self::assertSame(0, self::apply([], [CardKey::AstroHamaya], true, 2, CardKey::SafeVoyageCharm)->extra);
        self::assertSame([0], self::apply([self::c(CardKey::Flag)], [CardKey::AngelsBlueFeather], true)->powers);
        self::assertSame([2], self::apply([self::c(CardKey::GiantSeesaw)], [CardKey::Flag, CardKey::Crew], true)->powers);
        self::assertSame([1, 2], self::apply([self::c(CardKey::Crew), self::c(CardKey::UnbreakableMirror)])->powers);
        self::assertSame([1, 1], self::apply([self::c(CardKey::Crew), self::c(CardKey::UnbreakableMirror)], [], true)->powers);
    }

    public function testTheStoneInYourOwnDockDoesNotStopYou(): void
    {
        // 他の人の整備場にあるかは呼び出し側（EffectSources::risesSuppressedFor）が決める。自分の整備場の A151 は何もしない
        self::assertSame([2, 3], self::apply([self::c(CardKey::OreMixer), self::c(CardKey::Flag)], [CardKey::FallenStone])->powers);
    }

    // ---- A144 英雄像（Q513・Q514・Q410・Q482）

    public function testA144UsesTheHigherOfPowerAndFame(): void
    {
        $rig = [self::c(CardKey::HeroStatue), self::c(CardKey::Flag), self::c(CardKey::Crew), self::c(CardKey::StarterShip)];
        self::assertSame([4, 3, 2, 2], self::apply($rig)->powers);
        self::assertSame([4, 0], self::apply([self::c(CardKey::HeroStatue), self::side(CardKey::Flag)])->powers, '横向きは対象にならない');
    }

    public function testA144LeavesFameChangeCardsAlone(): void
    {
        // 何かの部品（2/3）に アップグレードパーツ（1/1。名声変動を持つ）を付ける: 一体の 1 枚は名声変動を持つので、A144 は書き換えない（Q410）
        $part = new PrepCardInput(CardKey::MysteryPart->typeId(), 2, false, CardKey::UpgradeParts->typeId());
        // 2 + 1 = 3（名声は 3 + 1 = 4 だが対象外）+ アップグレードパーツの [所属の種類] 3（深淵・乙女座・ラニアケア）
        self::assertSame([4, 6], self::apply([self::c(CardKey::HeroStatue), $part])->powers);
    }

    public function testQ513HeroStatueIsASupersetOfOreMixer(): void
    {
        // 鉱石ミキサーの直後の英雄像は止まらず発動する（Q513）。鉱石ミキサー自身も 2 → 4、国旗も 0 → 3
        self::assertSame([4, 4, 3], self::apply([self::c(CardKey::OreMixer), self::c(CardKey::HeroStatue), self::c(CardKey::Flag)])->powers);
    }

    public function testQ514HeroStatueAndGravityInverterShareTheSamePriority(): void
    {
        // 重力反転装置は名声に揃える（初期探査船 2 → 1）。英雄像は上げるだけで、どの順でも初期探査船は 1
        $result = self::apply([self::c(CardKey::HeroStatue), self::c(CardKey::GravityInverter), self::c(CardKey::StarterShip)]);
        self::assertSame([4, 3, 1], $result->powers);
        self::assertFalse($result->orderLimitExceeded);
    }

    public function testEveryPriority4Combination(): void
    {
        // 優先度 4 の探査力変動を持つカードは 121・147・A144 の 3 枚だけ（021 §17）。3! = 6 通りの並びを全部試す
        $keys = [CardKey::OreMixer, CardKey::GravityInverter, CardKey::HeroStatue];
        $expected = [
            CardKey::OreMixer->value => 4,
            CardKey::GravityInverter->value => 3,
            CardKey::HeroStatue->value => 4,
        ];
        $perms = 0;
        foreach (self::permutations($keys) as $order) {
            $rig = [...array_map(self::c(...), $order), self::c(CardKey::StarterShip), self::c(CardKey::Flag), self::c(CardKey::Crew)];
            $result = self::apply($rig);
            self::assertFalse($result->orderLimitExceeded);
            foreach ($order as $i => $key) {
                self::assertSame($expected[$key->value], $result->powers[$i], implode(',', array_map(static fn(CardKey $k): string => $k->value, $order)) . ' の ' . $key->value);
            }
            // 重力反転装置が初期探査船を名声（1）に揃えるので、英雄像があっても 1。国旗は名声 3、乗組員は名声 2
            self::assertSame([1, 3, 2], array_slice($result->powers, 3), implode(',', array_map(static fn(CardKey $k): string => $k->value, $order)));
            $perms++;
        }
        self::assertSame(6, $perms);
    }

    // ---- A137〜A141 「N 枚まで +k」（Q409・Q079）

    public function testQ409TheBlueFeatherAddsAfterTheNuclearBoosterZeroesTheFlag(): void
    {
        // 核熱ブースターは優先度 3 で国旗を 0 にし、優先度 2 の整備場の +2 は後から足す
        self::assertSame([2, 4], self::apply([self::c(CardKey::Flag), self::c(CardKey::NuclearBooster)], [CardKey::AngelsBlueFeather])->powers);
    }

    public function testFeathersBoostUpToTwoCardsAndSkipSidewaysCards(): void
    {
        self::assertSame([2, 0], self::apply([self::c(CardKey::Flag), self::side(CardKey::Crew)], [CardKey::AngelsBlueFeather])->powers);
        self::assertSame([4], self::apply([self::c(CardKey::ColonyCamp)], [CardKey::AngelsRedFeather])->powers, '[太陽系] +2');
        self::assertSame([0], self::apply([self::c(CardKey::Flag)], [CardKey::AngelsRedFeather])->powers, '[地球] には効かない');
        // 該当が 3 枚で上限 2 枚。同じ探査出力なら、準備場の先頭から 2 枚（辞書順で最初の最大）
        self::assertSame([2, 3, 2], self::apply([self::c(CardKey::Flag), self::c(CardKey::Crew), self::c(CardKey::StarterShip)], [CardKey::AngelsBlueFeather])->powers);
    }

    public function testBoostTargetsAreChosenToMaximizeTheOutput(): void
    {
        // 割れない鏡は直前（国旗）の探査力を足すので、国旗に +2 すると鏡でも +2（合計 +4）。国旗は 3 枚目なので、先頭から 2 枚（乗組員・初期探査船）では最大にならない
        $rig = [self::c(CardKey::Crew), self::c(CardKey::StarterShip), self::c(CardKey::Flag), self::c(CardKey::UnbreakableMirror)];
        $result = self::apply($rig, [CardKey::AngelsBlueFeather]);
        self::assertSame(10, $result->total());
        self::assertSame([3, 2, 2, 3], $result->powers, '同じ最大なら辞書順で最初の組（乗組員・国旗）');
        self::assertFalse($result->orderLimitExceeded);
    }

    public function testAthenaCorBoostsFameChangeCards(): void
    {
        // 人力発電機・太陽光発電設備・アップグレードパーツが名声変動を持つ（3 枚）。+2 は 2 枚まで（同じ値なので先頭の 2 枚）
        $rig = [self::c(CardKey::PedalGenerator), self::c(CardKey::SolarArray), self::c(CardKey::UpgradeParts), self::c(CardKey::Flag)];
        // 人力発電機 2+1（[地球] は国旗の 1 枚）、太陽光発電設備 2、アップグレードパーツ 1+3（地球・天の川・乙女座）
        self::assertSame([3, 2, 4, 0], self::apply($rig)->powers);
        self::assertSame([5, 4, 4, 0], self::apply($rig, [CardKey::AthenaCor])->powers);
    }

    public function testAuroraCurtainBoostsPowerChangeCardsUpToThree(): void
    {
        // 該当が 3 枚（上限以下）なら全部 +1
        $three = [self::c(CardKey::PedalGenerator), self::c(CardKey::SolarArray), self::c(CardKey::UpgradeParts), self::c(CardKey::Crew)];
        self::assertSame([4, 3, 5, 1], self::apply($three, [CardKey::AuroraCurtain])->powers);
        // 該当が 4 枚（割れない鏡も探査力変動を持つ）。3 枚に絞る。鏡は直前（アップグレードパーツ）を足すので、鏡は外すのが最大（15）。同じ 15 なら辞書順で最初
        $four = [self::c(CardKey::UpgradeParts), self::c(CardKey::UnbreakableMirror), self::c(CardKey::PedalGenerator), self::c(CardKey::SolarArray)];
        $result = self::apply($four, [CardKey::AuroraCurtain]);
        self::assertSame(15, $result->total());
        self::assertSame([4, 6, 3, 2], $result->powers);
    }

    public function testBoostsStackAcrossSeveralDockCards(): void
    {
        // 蒼き羽（[地球] +2）と オーロラのカーテン（探査力変動 +1）。国旗は探査力変動を持たない
        self::assertSame([2], self::apply([self::c(CardKey::Flag)], [CardKey::AngelsBlueFeather, CardKey::AuroraCurtain])->powers);
        // 人力発電機（探査力変動を持つ。[地球] 0 枚）は +1。蒼き羽は [地球] に効くが人力発電機は [地球] でない
        self::assertSame([3], self::apply([self::c(CardKey::PedalGenerator)], [CardKey::AngelsBlueFeather, CardKey::AuroraCurtain])->powers);
    }

    // ---- A140 女神の息吹（Q805）

    public function testA140AddsOnePerKindUpToTheRigSize(): void
    {
        $extra = static fn(array $rig): int => self::apply($rig, [CardKey::GoddesssBreath])->extra;
        self::assertSame(2, $extra([self::c(CardKey::Flag), self::c(CardKey::ColonyCamp), self::c(CardKey::Crew)]), '地球・太陽系の 2 種類');
        self::assertSame(1, $extra([self::c(CardKey::ZeusMaterial)]), '5 種類を持つが、準備枚数（1）まで');
        self::assertSame(2, $extra([self::c(CardKey::ZeusMaterial), self::c(CardKey::Flag)]), '5 種類だが、準備枚数（2）まで');
        self::assertSame(1, $extra([self::c(CardKey::Flag), self::side(CardKey::ColonyCamp)]), '横向きの所属は数えないが、準備枚数には数える');
        self::assertSame(0, $extra([]));
    }

    public function testNonPowerChangeDockEffectsAreIgnored(): void
    {
        self::assertSame([2, 3], self::apply([self::c(CardKey::OreMixer), self::c(CardKey::Flag)], [CardKey::FallenStone, CardKey::KairosGlass])->powers);
    }

    public function testStandardOnlyInputIsUnchangedByTheNewInputs(): void
    {
        $rig = [self::c(CardKey::OreMixer), self::c(CardKey::Flag), self::c(CardKey::Crew), self::c(CardKey::UpgradeParts)];
        $before = PowerMod::apply($rig, 2, CardKey::SafeVoyageCharm->typeId(), null);
        $after = PowerMod::apply($rig, 2, CardKey::SafeVoyageCharm->typeId(), null, [], false);
        self::assertSame($before->powers, $after->powers);
        self::assertSame($before->extra, $after->extra);
    }

    // ---- 名声変動

    public function testMissionaryAndAstroHamayaGiveOneFameWhileHoldingTheAmulet(): void
    {
        self::assertSame(1, FameModifiers::total([1011], true));
        self::assertSame(0, FameModifiers::total([1011], false));
        self::assertSame(1, FameModifiers::total([1012], true));
        self::assertSame(2, FameModifiers::total([1011, 1012], true));
    }

    public function testPitchBlackMapCountsLaniakeaAndAbyss(): void
    {
        // 真っ黒な地図自身がラニアケア。深淵（英雄像 1045）も 1 枚。地球は数えない
        self::assertSame(1, FameModifiers::total([1030], false));
        self::assertSame(2, FameModifiers::total([1030, 1045], false));
        self::assertSame(3, FameModifiers::total([1030, 1045, 47, 1], false), 'ラニアケア（047）も数える');
        self::assertSame(2, FameModifiers::total([1030, 51], false), 'ゼウスマテリアル（5 所属）は 1 枚と数える（真っ黒な地図自身 + ゼウスマテリアル）');
    }

    public function testAthenaCorCountsFameChangeCardsInTheDeck(): void
    {
        // 1+X: デッキの [名声変動] 1 枚につき +1。自身も数える。人力発電機（032）は自分の名声変動もある
        self::assertSame(1, FameModifiers::total([1040], false));
        self::assertSame(2, FameModifiers::total([1040, 32], false));
        self::assertSame(1, FameModifiers::total([1040, 1], false), '名声変動のない国旗は数えない');
    }

    public function testFeathersCountTheirSymbol(): void
    {
        self::assertSame(2, FameModifiers::total([1041, 1, 2], false), '[地球] 2 枚');
        self::assertSame(0, FameModifiers::total([1041, 4], false));
        self::assertSame(1, FameModifiers::total([1042, 4], false), '[太陽系] 1 枚');
    }

    public function testGoddessBreathCountsSixKindsIncludingTheAbyss(): void
    {
        self::assertSame(0, FameModifiers::total([1039], false), '深淵 1 種類だけ');
        self::assertSame(1, FameModifiers::total([1039, 1], false), '深淵と地球の 2 種類で +1');
        self::assertSame(3, FameModifiers::total([1039, 1, 4, 19, 34, 47], false), '6 種類で +3');
    }

    public function testUpgradePartsCountsTheAbyssAsTheSixthKind(): void
    {
        self::assertSame(2, FameModifiers::total([45, 1, 4, 19, 47], false), '深淵がなければ 5 種類で +2');
        self::assertSame(3, FameModifiers::total([45, 1, 4, 19, 47, 1045], false), '深淵を足すと 6 種類で +3');
        self::assertSame(1, FameModifiers::total([45, 1045], false), '乙女座と深淵の 2 種類で +1');
        self::assertSame(0, FameModifiers::total([45, 57, 56], false), 'お守り・Unknown は数えない');
    }

    public function testAuroraCurtainCountsPowerChangeCardsIncludingItself(): void
    {
        self::assertSame(0, FameModifiers::total([1038], false), '自分自身（整備中(探査力変動)）の 1 枚だけでは 0');
        self::assertSame(1, FameModifiers::total([1038, 19], false), '鉱石ミキサーを足して 2 枚で +1');
        self::assertSame(1, FameModifiers::total([1038, 19, 31], false), '3 枚は切り捨て');
        self::assertSame(2, FameModifiers::total([1038, 19, 31, 30], false), '4 枚で +2');
        self::assertSame(0, FameModifiers::total([1038, 1, 2, 3], false), '探査力変動のないカードは数えない');
    }

    public function testWhiteHoleGeneratorCountsTheVoidUpToFour(): void
    {
        $fame = static fn(int $void): int => FameModifiers::total([1037], false, $void);
        self::assertSame(0, $fame(0));
        self::assertSame(0, $fame(1));
        self::assertSame(1, $fame(2));
        self::assertSame(3, $fame(7));
        self::assertSame(4, $fame(8));
        self::assertSame(4, $fame(20), '最大 4');
        // 除外場は共通で、デッキにないホワイトホール発生機は何も足さない
        self::assertSame(0, FameModifiers::total([1], false, 20));
    }

    public function testFinalScorerPassesTheVoidCount(): void
    {
        $score = FinalScorer::score([1037], false, false, null, null, 6);
        self::assertSame(3, $score->modifier);
        self::assertSame(3 + 3, $score->fame(), '印字 3 + 名声変動 3');
        self::assertSame(0, FinalScorer::score([1037], false, false)->modifier, '除外場の枚数を渡さなければ 0（STANDARD と同じ）');
    }

    /**
     * @template T
     * @param list<T> $items
     * @return list<list<T>>
     */
    private static function permutations(array $items): array
    {
        if (count($items) <= 1) {
            return [$items];
        }
        $result = [];
        foreach ($items as $i => $head) {
            $rest = $items;
            unset($rest[$i]);
            foreach (self::permutations(array_values($rest)) as $tail) {
                $result[] = [$head, ...$tail];
            }
        }
        return $result;
    }
}
