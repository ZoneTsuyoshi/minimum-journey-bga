<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Flow\PowerMod;
use Bga\Games\MinimumJourney\Flow\PrepCardInput;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use PHPUnit\Framework\TestCase;

/**
 * 改訂版の Q&A の裁定から起こす探査力変動のテスト（018 §13-4、対応表は docs/development/revised-rulings-coverage.md）。
 * 既存の `PowerModTest` が押さえていない裁定だけを、ここに足す。期待値は裁定の答えから導く。
 *
 * 各カードの探査力/名声（改訂版）: 国旗 0/3・乗組員 1/2・愛国ロボット 2/1・中継カメラ 2/2・ギャンブルチャージャー 0/1・
 * 鉱石ミキサー 2/4・核熱ブースター 4/3・割れない鏡 1/3・ナレッジデータベース 0/3・何かの部品 2/3。
 */
final class RevisedRulingsPowerTest extends TestCase
{
    private static function c(CardKey $key): PrepCardInput
    {
        return PrepCardInput::of($key->typeId());
    }

    private static function attach(CardKey $attached): PrepCardInput
    {
        return PrepCardInput::of(CardKey::MysteryPart->typeId(), false, $attached->typeId());
    }

    /**
     * @param list<PrepCardInput> $cards
     * @return list<int>
     */
    private static function powers(array $cards, int $round = 2, ?CardKey $charm = null): array
    {
        return PowerMod::apply($cards, $round, $charm?->typeId(), null)->powers;
    }

    /** Q018: 愛国ロボットは、国旗が準備場のどこにあっても（後に準備しても）+3 */
    public function testQ018PatriotRobotCountsAFlagPreparedAfterIt(): void
    {
        self::assertSame([5, 0], self::powers([self::c(CardKey::PatriotRobot), self::c(CardKey::Flag)]));
        self::assertSame([0, 5], self::powers([self::c(CardKey::Flag), self::c(CardKey::PatriotRobot)]));
        self::assertSame([2], self::powers([self::c(CardKey::PatriotRobot)]), '国旗が無ければ +3 は付かない');
    }

    /** Q019: 中継カメラは、乗組員がカメラより前に準備されているときだけ +2（後に準備した乗組員は数えない） */
    public function testQ019RelayCameraNeedsTheCrewPreparedBeforeIt(): void
    {
        self::assertSame([2, 1], self::powers([self::c(CardKey::RelayCamera), self::c(CardKey::Crew)]), '乗組員が後なら増えない');
        self::assertSame([1, 4], self::powers([self::c(CardKey::Crew), self::c(CardKey::RelayCamera)]), '乗組員が前なら +2');
    }

    /** Q327: 鉱石ミキサーの直後が愛国ロボット（名声変動を持たない）なら、+3 は発動せず名声 1 が探査力になる */
    public function testQ327OreMixerStopsThePatriotRobotBonus(): void
    {
        self::assertSame([0, 2, 1], self::powers([self::c(CardKey::Flag), self::c(CardKey::OreMixer), self::c(CardKey::PatriotRobot)]));
    }

    /** Q411: 何かの部品の横が国旗なら、準備場に国旗がある。愛国ロボットは +3（枚数は 1 枚） */
    public function testQ411AttachedFlagCountsAsAFlagInThePrepArea(): void
    {
        // 愛国ロボット 2 + 3 = 5、何かの部品 2 + 国旗 0 = 2
        self::assertSame([5, 2], self::powers([self::c(CardKey::PatriotRobot), self::attach(CardKey::Flag)]));
        // 付加カードの種別は本体の種別と別に数える（国旗は何かの部品の後ろでも前でも、準備場の国旗）
        self::assertSame([2, 3], self::powers([self::c(CardKey::PatriotRobot), self::attach(CardKey::Crew)]), '横が乗組員なら国旗ではない');
        // 横向きの何かの部品は数えない（横に国旗があっても）
        self::assertSame([2, 0], self::powers([self::c(CardKey::PatriotRobot), PrepCardInput::of(CardKey::MysteryPart->typeId(), true, CardKey::Flag->typeId())]));
    }

    /** Q411・Q430: 中継カメラの「前に乗組員」は、何かの部品の位置で数える。横が乗組員なら、部品が前にあれば +2、後なら +0 */
    public function testQ411AttachedCrewCountsForTheRelayCameraByTheMysteryPartPosition(): void
    {
        // 何かの部品（横が乗組員）2+1=3、中継カメラ 2+2=4
        self::assertSame([3, 4], self::powers([self::attach(CardKey::Crew), self::c(CardKey::RelayCamera)]));
        // 中継カメラが先なら +0
        self::assertSame([2, 3], self::powers([self::c(CardKey::RelayCamera), self::attach(CardKey::Crew)]));
    }

    /** Q147: お守りは準備枚数にも「準備場の〜」にも数えない。ナレッジデータベースの N は準備場のカード数だけ */
    public function testQ147TheCharmIsNotCountedAsAPreparedCard(): void
    {
        self::assertSame([1, 2], self::powers([self::c(CardKey::Crew), self::c(CardKey::KnowledgeDatabase)], 2, CardKey::SafeVoyageCharm));
        self::assertSame([1, 2], self::powers([self::c(CardKey::Crew), self::c(CardKey::KnowledgeDatabase)], 2, CardKey::WardCharm));
    }

    /** Q346: 探査力が効果で上がるカードの印刷の探査力（探査力変動が発動しないときに残る値）。ギャンブルチャージャー 0・ナレッジデータベース 0・割れない鏡 1 */
    public function testQ346PrintedPowerOfTheCardsThatGainPowerByEffect(): void
    {
        self::assertSame(0, CardDefinitions::get(CardKey::GambleCharger->cardNo())?->power);
        self::assertSame(0, CardDefinitions::get(CardKey::KnowledgeDatabase->cardNo())?->power);
        self::assertSame(1, CardDefinitions::get(CardKey::UnbreakableMirror->cardNo())?->power);
        // 核熱ブースターに 0 にされると、印刷値も効果の加算もなく 0（鏡は直前の探査力を足さない）
        self::assertSame([0, 4], self::powers([self::c(CardKey::GambleCharger), self::c(CardKey::NuclearBooster)]));
    }

    /** Q058: 準備場の途中のカードが離れたら、次のカードの「直前」は今の並びの 1 つ前（離れたカードの前のカード） */
    public function testQ058PreviousCardIsTheOneBeforeInTheCurrentRig(): void
    {
        // 乗組員 → 国旗 → 核熱ブースター: 直前は国旗（国旗が 0 になる）。乗組員はそのまま
        self::assertSame([1, 0, 4], self::powers([self::c(CardKey::Crew), self::c(CardKey::Flag), self::c(CardKey::NuclearBooster)]));
        // 国旗が離れた後の並び: 直前は乗組員になる
        self::assertSame([0, 4], self::powers([self::c(CardKey::Crew), self::c(CardKey::NuclearBooster)]));
    }
}
