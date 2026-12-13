<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\EffectSources;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\FameTotals;
use Bga\Games\MinimumJourney\Material\CardKey;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * ABYSS の探査力変動・名声変動を DB の盤面から読む部分（021 §6-3・§10。I-44c）。
 * 整備場（縦・横）・お守り（強）・他の人の A151・名声変動の「デッキ」に整備場を含み除外場を含まないこと。
 * ABYSS のカードはゲームオプション（I-46）ができるまで本物のゲームには出ないので、盤面を直接作って確かめる。
 */
final class AbyssPowerFameTest extends DatabaseTestCase
{
    private const A = 2360001;
    private const B = 2360002;
    private const C = 2360003;

    private ExploreOutputCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addPlayers([self::A, self::B, self::C]);
        $this->globals->setRoundNo(2);
        $this->calculator = new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => [self::A, self::B, self::C]);
    }

    private function mk(CardKey $key, Zone $zone, int $arg, bool $sideways = false): Card
    {
        $card = $this->cards->create($key->typeId(), 0, $zone, $arg);
        if ($sideways) {
            $this->cards->setSideways($card, true);
        }
        return $card;
    }

    public function testDockCardsPowerChangeWorksUprightAndSideways(): void
    {
        $this->mk(CardKey::GiantSeesaw, Zone::Prep, self::A);
        self::assertSame(2, $this->calculator->total(self::A));
        $this->mk(CardKey::Flag, Zone::Dock, self::A);                // 縦
        $this->mk(CardKey::Crew, Zone::Dock, self::A, true);          // 横
        self::assertSame(4, $this->calculator->total(self::A), '整備場は縦・横とも数える（A118）');
        // 他の人の整備場は数えない
        $this->mk(CardKey::StarterShip, Zone::Dock, self::B);
        self::assertSame(4, $this->calculator->total(self::A));
    }

    public function testDockedEffectWorksWhenTheDockCardIsSideways(): void
    {
        $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $this->mk(CardKey::AngelsBlueFeather, Zone::Dock, self::A, true);
        self::assertSame(2, $this->calculator->total(self::A), '横向きの整備場のカードの整備中(探査力変動) も働く（016 No.12）');
        self::assertSame([['id' => $this->cards->list(Zone::Prep, self::A)[0]->id, 'power' => 2, 'fame' => 3]], $this->calculator->rigCards(self::A));
    }

    public function testAstroHamayaAndTheStrongAmulet(): void
    {
        $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $this->mk(CardKey::AstroHamaya, Zone::Dock, self::A);
        self::assertSame(0, $this->calculator->total(self::A), 'お守りを持っていなければ A112 は働かない');
        $this->mk(CardKey::SendOffCharm, Zone::Amulet, self::A);
        // 門出のお守り: 2 ラウンド目以降 +1、[地球] 1 枚以下 +1。A112 の +1
        self::assertSame(0 + 1 + 1 + 1, $this->calculator->total(self::A));
        // お守りを持たない人には働かない
        $this->mk(CardKey::Crew, Zone::Prep, self::B);
        self::assertSame(1, $this->calculator->total(self::B));
    }

    public function testTheStrongAmuletFlippedToItsBackHasNoPowerChange(): void
    {
        $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $this->mk(CardKey::FortuneCharm, Zone::Amulet, self::A);
        self::assertSame(0, $this->calculator->total(self::A));
    }

    public function testFallenStoneStopsOnlyOtherPlayers(): void
    {
        $this->mk(CardKey::OreMixer, Zone::Prep, self::A);
        $this->mk(CardKey::Flag, Zone::Prep, self::A);
        $this->mk(CardKey::OreMixer, Zone::Prep, self::C);
        $this->mk(CardKey::Flag, Zone::Prep, self::C);
        self::assertSame(2 + 3, $this->calculator->total(self::A));

        $this->mk(CardKey::FallenStone, Zone::Dock, self::C, true);
        $sources = new EffectSources($this->cards);
        self::assertTrue($sources->risesSuppressedFor(self::A));
        self::assertTrue($sources->risesSuppressedFor(self::B));
        self::assertFalse($sources->risesSuppressedFor(self::C), '持ち主自身は止められない');
        self::assertSame(2 + 0, $this->calculator->total(self::A), '横向きの堕落の石も働く。国旗の 0 → 3 は止まる');
        self::assertSame(2 + 3, $this->calculator->total(self::C));
    }

    public function testNoDockMeansNoSuppression(): void
    {
        $sources = new EffectSources($this->cards);
        self::assertFalse($sources->risesSuppressedFor(self::A));
        $this->mk(CardKey::AngelsBlueFeather, Zone::Dock, self::B);
        self::assertFalse($sources->risesSuppressedFor(self::A), '堕落の石以外の整備場のカードは止めない');
    }

    public function testFameChangeCountsTheDockButNotTheVoid(): void
    {
        $fame = new FameTotals($this->cards, $this->globals);
        // ホワイトホール発生機（名声 3）: 除外場 2 枚につき +1（最大 4）
        $this->mk(CardKey::WhiteHoleGenerator, Zone::Prep, self::A);
        self::assertSame(3, $fame->totals([self::A])[self::A]);
        $this->cards->removeFromGame([$this->mk(CardKey::Crew, Zone::Prep, self::A), $this->mk(CardKey::Flag, Zone::Prep, self::B)], self::B);
        self::assertSame(2, $fame->voidCount());
        self::assertSame(3 + 1, $fame->totals([self::A])[self::A], '除外場は共通。誰が除外したかによらない（Q364）。除外したカードの名声は数えない');

        // 天使の蒼き羽（整備場。名声 1）: デッキの [地球] 1 枚につき +1。整備場の [地球] も数える
        $this->mk(CardKey::AngelsBlueFeather, Zone::Dock, self::B);
        $this->mk(CardKey::Crew, Zone::Dock, self::B, true);
        $this->mk(CardKey::StarterShip, Zone::Deck, self::B);
        self::assertSame(1 + 2 + 1 + 2, $fame->totals([self::B])[self::B], '蒼き羽 1 + 乗組員 2 + 初期探査船 1 + [地球] 2 枚');
        self::assertSame([CardKey::Crew->typeId(), CardKey::StarterShip->typeId(), CardKey::AngelsBlueFeather->typeId()], $this->sorted($fame->deckCardNos(self::B)), '整備場のカードもデッキに数える');
    }

    public function testAmuletHoldersGetMissionaryAndHamayaFame(): void
    {
        $fame = new FameTotals($this->cards, $this->globals);
        $this->mk(CardKey::MissionarysLastLetter, Zone::Dock, self::A);
        $this->mk(CardKey::SendOffCharm, Zone::Amulet, self::A);
        // A111 の名声 2 + 名声変動 +1（お守りを保持）+ お守り（強）の名声 2
        self::assertSame(2 + 1 + 2, $fame->totals([self::A])[self::A]);
        self::assertSame(0, $fame->totals([self::B])[self::B], 'お守りを持たない人は +1 を受けない（デッキは空）');
    }

    /**
     * @param list<int> $nos
     * @return list<int>
     */
    private function sorted(array $nos): array
    {
        $copy = $nos;
        sort($copy);
        return $copy;
    }
}
