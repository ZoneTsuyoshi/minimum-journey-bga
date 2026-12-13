<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\ExploreOutput;
use Bga\Games\MinimumJourney\Flow\PowerMod;
use Bga\Games\MinimumJourney\Flow\PrepCardInput;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use PHPUnit\Framework\TestCase;

/**
 * 探査力変動の計算（018 §6）。優先度 5→1 の順、Q348・Q394・Q482・Q409 などの裁定、上限、お守り、横向き。
 *
 * 各カードの探査力・名声（改訂版）: 国旗 0/3・乗組員 1/2・初期探査船 2/1・ロボットアーム 2/0・コロニーキャンプ 2/0・愛国ロボット 2/1・
 * 中継カメラ 2/2・ギャンブルチャージャー 0/1・鉱石ミキサー 2/4・小型衛星 2/2・こだわりの操縦桿 2/2・核熱ブースター 4/3・
 * 割れない鏡 1/3・人力発電機 2/1・太陽光発電設備 2/1・先駆者の道標 3/3・祓串 3/3・アップグレードパッチ 3/2・
 * ナレッジデータベース 0/3・アップグレードパーツ 1/1・何かの部品 2/3・重力反転装置 3/3・ゼウスマテリアル 4/3・Unknown 10/10。
 */
final class PowerModTest extends TestCase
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
     * 何かの部品（146）に付加カード（横に置いたカード）を付ける。
     */
    private static function attach(CardKey $attached): PrepCardInput
    {
        return PrepCardInput::of(CardKey::MysteryPart->typeId(), false, $attached->typeId());
    }

    /**
     * @param list<PrepCardInput> $cards
     * @return list<int>
     */
    private static function powers(array $cards, int $round = 2, ?CardKey $charm = null, ?int $left = null): array
    {
        return PowerMod::apply($cards, $round, $charm?->typeId(), $left)->powers;
    }

    /**
     * @param list<PrepCardInput> $cards
     */
    private static function total(array $cards, int $round = 2, ?CardKey $charm = null, ?int $left = null): int
    {
        return PowerMod::apply($cards, $round, $charm?->typeId(), $left)->total();
    }

    // ---- 優先度 4: 書き換え（121・147）と優先度 3: 無効化（133）

    public function testQ348OreMixerStopsTheNextNuclearBooster(): void
    {
        // 鉱石ミキサー（4）が直後の核熱ブースター（3）の探査力変動を発動させない: 核熱ブースターは名声 3、鉱石ミキサーは 2 のまま
        self::assertSame([2, 3], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::NuclearBooster)]));
    }

    public function testNuclearBoosterZeroesThePreviousCardWhenNotStopped(): void
    {
        self::assertSame([0, 4], self::powers([self::c(CardKey::Crew), self::c(CardKey::NuclearBooster)]));
        // 先頭なら直前が無いので何も起きない
        self::assertSame([4], self::powers([self::c(CardKey::NuclearBooster)]));
    }

    public function testQ394OreMixerCannotStopTheGravityInverter(): void
    {
        // 重力反転装置は鉱石ミキサーの上位互換（R6）なので、同じ優先度でも止められない。探査力変動を持つカードは書き換えない
        self::assertSame([2, 3], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::GravityInverter)]));
        self::assertSame([3, 2], self::powers([self::c(CardKey::GravityInverter), self::c(CardKey::OreMixer)]));
    }

    public function testOreMixerStillStopsAnotherCardWhenTheGravityInverterIsElsewhere(): void
    {
        // 上位互換で守られるのは重力反転装置自身だけ。鉱石ミキサーの直後が別のカードなら、その探査力変動は止まる
        self::assertSame([2, 3, 3], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::NuclearBooster), self::c(CardKey::GravityInverter)]), '核熱ブースターは名声 3 に止められ、重力反転装置は探査力変動を持つカードに触れない');
    }

    public function testOreMixerRewritesTheNextCardToItsFameUnlessItHasFameChange(): void
    {
        self::assertSame([2, 3], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::Flag)]), '国旗は名声 3 になる');
        // Q129: 人力発電機は名声変動を持つので書き換えない（探査力変動も発動する）
        self::assertSame([2, 2], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::PedalGenerator)]));
    }

    public function testRewriteCanLowerThePower(): void
    {
        // Q347: 名声の方が低いときは下がる（初期探査船 2 → 名声 1）
        self::assertSame([2, 1], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::StarterShip)]));
    }

    public function testGravityInverterRewritesEveryCardWithoutPowerChangeOrFameChange(): void
    {
        // 探査力変動を持たない国旗・乗組員は名声に。探査力変動を持つカード（鉱石ミキサー・人力発電機）は書き換えない
        self::assertSame(
            [3, 3, 2, 2, 3],
            self::powers([
                self::c(CardKey::GravityInverter),
                self::c(CardKey::Flag),
                self::c(CardKey::Crew),
                self::c(CardKey::OreMixer),
                self::c(CardKey::NuclearBooster),
            ]),
            '国旗 3・乗組員 2、鉱石ミキサーは 2 のまま。核熱ブースターは探査力変動を持つので書き換えず 3 に止められる（鉱石ミキサーの直後）',
        );
    }

    public function testQ482AttachedCardWithPowerChangeIsNotRewrittenByTheGravityInverter(): void
    {
        // 何かの部品の横が人力発電機: 何かの部品は探査力変動を持つカードになるので、重力反転装置は効かない（Q482）
        // 何かの部品 2 + 人力発電機 2 + 地球 1 枚（乗組員）= 5
        self::assertSame([3, 2, 5], self::powers([self::c(CardKey::GravityInverter), self::c(CardKey::Crew), self::attach(CardKey::PedalGenerator)]));
        // 横のカードが効果を持たなければ、2 枚の名声（3 + 1）が探査力になる
        self::assertSame([3, 4], self::powers([self::c(CardKey::GravityInverter), self::attach(CardKey::StarterShip)]));
    }

    public function testQ410OreMixerRewritesTheMysteryPartWithItsAttachedFame(): void
    {
        // 何かの部品（名声 3）と横の初期探査船（名声 1）は一体のカードで、名声 3 + 1 = 4 が探査力になる
        self::assertSame([2, 4], self::powers([self::c(CardKey::OreMixer), self::attach(CardKey::StarterShip)]));
    }

    public function testQ410AttachedGravityInverterDoesNotFireWhenTheOreMixerStopsIt(): void
    {
        // 上位互換で守られるのは、直後のカード自身が重力反転装置のときだけ。横の重力反転装置は何かの部品に加わった効果なので止められ、
        // 何かの部品は 2 枚の名声の合計 3 + 3 = 6 になる。147 の効果は発動しないので、乗組員は書き換わらない
        self::assertSame([2, 6], self::powers([self::c(CardKey::OreMixer), self::attach(CardKey::GravityInverter)]));
        self::assertSame([2, 6, 1], self::powers([self::c(CardKey::OreMixer), self::attach(CardKey::GravityInverter), self::c(CardKey::Crew)]));
    }

    public function testQ394GravityInverterFiresAfterTheOreMixer(): void
    {
        self::assertSame([2, 3, 2], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::GravityInverter), self::c(CardKey::Crew)]));
        self::assertSame([3, 2, 2], self::powers([self::c(CardKey::GravityInverter), self::c(CardKey::OreMixer), self::c(CardKey::Crew)]), '147 が左でも同じ');
    }

    public function testOnlyTheOreMixerStopsPowerChange(): void
    {
        $stoppers = [];
        foreach (CardDefinitions::all() as $definition) {
            foreach ($definition->effects as $effect) {
                if ($effect->stopsPowerChange()) {
                    $stoppers[] = $definition->id;
                }
            }
        }
        self::assertSame([CardKey::OreMixer->value], $stoppers);
    }

    public function testQ430AttachedNuclearBoosterActsAtTheMysteryPartPosition(): void
    {
        // 横の核熱ブースターの効果は何かの部品の位置で働く: 直前の乗組員が 0 になる。何かの部品は 2 + 4
        self::assertSame([0, 6], self::powers([self::c(CardKey::Crew), self::attach(CardKey::NuclearBooster)]));
    }

    public function testQ425NegatedMirrorDoesNotAddThePreviousPower(): void
    {
        // 核熱ブースター（3）が直前の割れない鏡（1）を 0 にし、鏡の探査力変動は発動しない
        self::assertSame([0, 4], self::powers([self::c(CardKey::UnbreakableMirror), self::c(CardKey::NuclearBooster)]));
    }

    public function testQ409AdditionAfterTheNuclearBoosterStillCounts(): void
    {
        // 核熱ブースターが国旗を 0 にした後の、優先度 2 のお守り（157）の +1 は足す
        self::assertSame(5, self::total([self::c(CardKey::Flag), self::c(CardKey::NuclearBooster)], 2, CardKey::SafeVoyageCharm));
        self::assertSame(4, self::total([self::c(CardKey::Flag), self::c(CardKey::NuclearBooster)], 1, CardKey::SafeVoyageCharm));
    }

    public function testOwnBonusIsLostWhenTheCardIsStopped(): void
    {
        // 鉱石ミキサーに止められたギャンブルチャージャー（探査力 0・名声 1）は +N が付かない
        self::assertSame([2, 1], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::GambleCharger)]));
        // 核熱ブースターに 0 にされた愛国ロボットは +3 が付かない（国旗があっても）
        self::assertSame([0, 0, 4], self::powers([self::c(CardKey::Flag), self::c(CardKey::PatriotRobot), self::c(CardKey::NuclearBooster)]));
    }

    public function testSameCardsOfThePriorityAreOrderedToMaximizeTheOutput(): void
    {
        // 鉱石ミキサーが 2 枚と乗組員: 先の鉱石ミキサーを先に処理すると、後の鉱石ミキサーが止まって乗組員は 1 のまま（合計 7）。
        // 後の鉱石ミキサーを先に処理すると乗組員は名声の 2 になり、その後で先の鉱石ミキサーが後ろの鉱石ミキサーを名声 4 にする（合計 8）。
        // 探査出力が最大になる後の順が選ばれる（止める効果どうしの順は裁定がなく、暫定で最大になる順。016 No.11）
        self::assertSame([2, 4, 2], self::powers([self::c(CardKey::OreMixer), self::c(CardKey::OreMixer), self::c(CardKey::Crew)]));
    }

    // ---- 優先度 2: 足し引きと上限

    public function testGambleChargerIsCappedAtFive(): void
    {
        // N 枚目の N（横向きを含む並びの位置）。上限 5
        self::assertSame([1], self::powers([self::c(CardKey::GambleCharger)]));
        self::assertSame(5, self::powers(array_merge(array_fill(0, 4, self::c(CardKey::Flag)), [self::c(CardKey::GambleCharger)]))[4]);
        self::assertSame(5, self::powers(array_merge(array_fill(0, 6, self::c(CardKey::Flag)), [self::c(CardKey::GambleCharger)]))[6], '7 枚目でも 5 で止まる');
    }

    public function testQ128GambleChargerNextToTheMysteryPartCountsAtThePartPosition(): void
    {
        // 何かの部品（2 枚目）の横のギャンブルチャージャー: 何かの部品の位置で数えて +2。何かの部品の探査力 2 + 0 + 2
        self::assertSame([1, 4], self::powers([self::c(CardKey::Crew), self::attach(CardKey::GambleCharger)]));
    }

    public function testKnowledgeDatabaseCountsEveryPreparedCardUpToFive(): void
    {
        self::assertSame([1, 1, 3], self::powers([self::c(CardKey::Crew), self::c(CardKey::Crew), self::c(CardKey::KnowledgeDatabase)]));
        $six = array_merge(array_fill(0, 5, self::c(CardKey::Crew)), [self::c(CardKey::KnowledgeDatabase)]);
        self::assertSame(5, self::powers($six)[5], '6 枚でも 5 で止まる（探査力の印刷値は 0）');
        // 横向きも枚数に数える
        self::assertSame([1, 3, 0], self::powers([self::c(CardKey::Crew), self::c(CardKey::KnowledgeDatabase), self::side(CardKey::ZeusMaterial)]));
    }

    public function testPedalGeneratorCountsEarthCardsUpToThree(): void
    {
        $earth = [self::c(CardKey::Flag), self::c(CardKey::Crew), self::c(CardKey::StarterShip), self::c(CardKey::ZeusMaterial)];
        self::assertSame(5, self::powers([...$earth, self::c(CardKey::PedalGenerator)])[4], '地球 4 枚でも +3（2 + 3）');
        self::assertSame(3, self::powers([self::c(CardKey::Flag), self::c(CardKey::PedalGenerator)])[1], '地球 1 枚は +1（2 + 1）');
    }

    public function testSolarArrayCountsSolarSystemCardsUpToTwo(): void
    {
        $solar = [self::c(CardKey::RobotArm), self::c(CardKey::ColonyCamp), self::c(CardKey::ZeusMaterial)];
        self::assertSame(4, self::powers([...$solar, self::c(CardKey::SolarArray)])[3], '太陽系 3 枚でも +2（2 + 2）');
        self::assertSame(3, self::powers([self::c(CardKey::RobotArm), self::c(CardKey::SolarArray)])[1]);
    }

    public function testUpgradePartsCountKindsUpToThree(): void
    {
        // ゼウスマテリアルは 5 種を持つので、上限 3（探査力 1 + 3）
        self::assertSame([4, 4], self::powers([self::c(CardKey::ZeusMaterial), self::c(CardKey::UpgradeParts)]));
        // Q805: 未確認帯域は数えない。アップグレードパーツ自身の乙女座銀河団の 1 種だけ
        self::assertSame([10, 2], self::powers([self::c(CardKey::Unknown), self::c(CardKey::UpgradeParts)]));
    }

    public function testSidewaysCardsAreNotCountedForSymbolsAndKinds(): void
    {
        // 横向きの国旗は所属を数えない（人力発電機は +0）、愛国ロボットは国旗を見つけない
        self::assertSame([2, 0], self::powers([self::c(CardKey::PedalGenerator), self::side(CardKey::Flag)]));
        self::assertSame([2, 0], self::powers([self::c(CardKey::PatriotRobot), self::side(CardKey::Flag)]));
    }

    public function testSidewaysCardsHaveZeroPowerAndNoEffect(): void
    {
        self::assertSame([1, 0], self::powers([self::c(CardKey::Crew), self::side(CardKey::NuclearBooster)]), '横向きの核熱ブースターは直前を 0 にしない');
        self::assertSame(1, self::total([self::c(CardKey::Crew), self::side(CardKey::OreMixer)]));
    }

    public function testPatriotRobotAndRelayCamera(): void
    {
        self::assertSame([0, 5], self::powers([self::c(CardKey::Flag), self::c(CardKey::PatriotRobot)]));
        self::assertSame([5, 0], self::powers([self::c(CardKey::PatriotRobot), self::c(CardKey::Flag)]), '国旗が後でも準備場にあれば +3');
        self::assertSame([1, 4], self::powers([self::c(CardKey::Crew), self::c(CardKey::RelayCamera)]));
        self::assertSame([2], self::powers([self::c(CardKey::RelayCamera)]));
    }

    public function testFirstPreparedBonusUsesTheCurrentOrder(): void
    {
        // 143・126 の「1 枚目」は現在の並びの先頭（N-13）
        self::assertSame([4], self::powers([self::c(CardKey::PioneersBeacon)]));
        self::assertSame([1, 3], self::powers([self::c(CardKey::Crew), self::c(CardKey::PioneersBeacon)]));
        self::assertSame([3], self::powers([self::c(CardKey::TrustyJoystick)]), '直前が無いとき +1');
        self::assertSame([2, 2], self::powers([self::c(CardKey::RobotArm), self::c(CardKey::TrustyJoystick)]), '直前が太陽系なら加算しない');
    }

    public function testUpgradePatchLooksAtThePreviousCard(): void
    {
        self::assertSame([2, 4], self::powers([self::c(CardKey::RobotArm), self::c(CardKey::UpgradePatch)]));
        self::assertSame([0, 3], self::powers([self::c(CardKey::Flag), self::c(CardKey::UpgradePatch)]));
        self::assertSame([3], self::powers([self::c(CardKey::UpgradePatch)]));
    }

    public function testPurificationWandNeedsTheCharm(): void
    {
        self::assertSame([4], self::powers([self::c(CardKey::PurificationWand)], 1, CardKey::WardCharm));
        self::assertSame([4], self::powers([self::c(CardKey::PurificationWand)], 1, CardKey::SafeVoyageCharm));
        self::assertSame([3], self::powers([self::c(CardKey::PurificationWand)]));
    }

    public function testAttachedCardAddsItsPowerSymbolsAndEffects(): void
    {
        // 何かの部品（2）+ 中継カメラ（2）。乗組員が前にあるので中継カメラの +2: 6
        self::assertSame([1, 6], self::powers([self::c(CardKey::Crew), self::attach(CardKey::RelayCamera)]));
        // 付加カードの所属（コロニーキャンプの太陽系）を、直後のこだわりの操縦桿が見る
        self::assertSame([4, 2], self::powers([self::attach(CardKey::ColonyCamp), self::c(CardKey::TrustyJoystick)]));
    }

    // ---- 優先度 1: 参照（119）・準備枚数の比較（125）

    public function testUnbreakableMirrorHasNoFirstCardBonusAndIsCappedAtFour(): void
    {
        self::assertSame([1], self::powers([self::c(CardKey::UnbreakableMirror)]), '1 枚目は +0');
        self::assertSame([4, 5], self::powers([self::c(CardKey::ZeusMaterial), self::c(CardKey::UnbreakableMirror)]), '直前が 4 なら +4');
        self::assertSame([10, 5], self::powers([self::c(CardKey::Unknown), self::c(CardKey::UnbreakableMirror)]), '直前が 10 でも +4');
        self::assertSame([2, 3], self::powers([self::c(CardKey::RobotArm), self::c(CardKey::UnbreakableMirror)]));
    }

    public function testUnbreakableMirrorReadsThePreviousPowerAfterItsPowerChange(): void
    {
        // ギャンブルチャージャー（2 枚目で +2）の探査力変動を含む
        self::assertSame([1, 2, 3], self::powers([self::c(CardKey::Crew), self::c(CardKey::GambleCharger), self::c(CardKey::UnbreakableMirror)]));
        // 鏡どうし: 左の鏡の結果を右の鏡が見る
        self::assertSame([1, 2], self::powers([self::c(CardKey::UnbreakableMirror), self::c(CardKey::UnbreakableMirror)]));
    }

    public function testUnbreakableMirrorReadsTheMicrosatelliteBonus(): void
    {
        // 同じ優先度 1 の足し算（小型衛星 +1）を先に済ませてから、鏡が読む
        self::assertSame([3, 4], self::powers([self::c(CardKey::Microsatellite), self::c(CardKey::UnbreakableMirror)], 2, null, 5));
    }

    public function testMicrosatelliteComparesWithTheLeftNeighbor(): void
    {
        $cards = [self::c(CardKey::Crew), self::c(CardKey::StarterShip), self::c(CardKey::Microsatellite)];
        self::assertSame(5, self::total($cards, 2, null, 2), '3 <= 2 は偽');
        self::assertSame(6, self::total($cards, 2, null, 3), '3 <= 3');
        self::assertSame(5, self::total($cards, 2, null, null), '左隣が不明なら加算しない');
        // 横向きも枚数に数える: 3 枚（うち 1 枚が横向き）で左隣 2 枚なら偽
        $withSideways = [self::c(CardKey::Crew), self::c(CardKey::Microsatellite), self::side(CardKey::StarterShip)];
        self::assertSame(4, self::total($withSideways, 2, null, 3), '3 <= 3');
        self::assertSame(3, self::total($withSideways, 2, null, 2), '3 <= 2 は偽');
    }

    // ---- お守り（157）: 合計に足してから半減する

    public function testSafeVoyageCharmAddsOneFromTheSecondRound(): void
    {
        $cards = [self::c(CardKey::Crew), self::c(CardKey::StarterShip), self::c(CardKey::Crew)];
        self::assertSame(4, self::total($cards, 1, CardKey::SafeVoyageCharm), '1 ラウンド目は +0');
        self::assertSame(5, self::total($cards, 2, CardKey::SafeVoyageCharm), '2 ラウンド目は +1');
        self::assertSame(5, self::total($cards, 7, CardKey::SafeVoyageCharm));
        self::assertSame(4, self::total($cards, 2, CardKey::WardCharm), '厄除けのお守りは探査力変動を持たない');
        self::assertSame(4, self::total($cards, 2, null), '持ち主でなければ足さない');
        self::assertSame(1, self::total([], 2, CardKey::SafeVoyageCharm), '準備場が空でもお守りの +1 は残る');
        self::assertSame(1, PowerMod::apply([], 2, CardKey::SafeVoyageCharm->typeId())->extra);
    }

    public function testCharmIsAddedBeforeHalving(): void
    {
        // Q408: 合計 4 + お守り 1 = 5 を半減して 2（半減の後に足すと 3 になる）
        $cards = [self::c(CardKey::Crew), self::c(CardKey::StarterShip), self::c(CardKey::Crew)];
        self::assertSame(2, ExploreOutput::decided(self::total($cards, 2, CardKey::SafeVoyageCharm), true));
        self::assertSame(5, ExploreOutput::now(self::total($cards, 2, CardKey::SafeVoyageCharm)), '準備中は半減を含めない');
        self::assertSame(2, ExploreOutput::decided(self::total($cards, 1, CardKey::SafeVoyageCharm), true), '1 ラウンド目: 4 を半減');
    }

    public function testCharmDoesNotAddToAnyCard(): void
    {
        self::assertSame([1, 2, 1], self::powers([self::c(CardKey::Crew), self::c(CardKey::StarterShip), self::c(CardKey::Crew)], 2, CardKey::SafeVoyageCharm));
    }

    public function testRoundIsNotUsedByTheCardsThemselves(): void
    {
        self::assertSame(self::total([self::c(CardKey::TrustyJoystick), self::c(CardKey::Flag)], 1), self::total([self::c(CardKey::TrustyJoystick), self::c(CardKey::Flag)], 5));
    }

    public function testNothingToCompute(): void
    {
        $result = PowerMod::apply([], 1);
        self::assertSame([], $result->powers);
        self::assertSame(0, $result->total());
        self::assertFalse($result->orderLimitExceeded);
    }
}
