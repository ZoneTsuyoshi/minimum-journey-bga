<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\EffectSource;
use Bga\Games\MinimumJourney\Flow\EffectSources;
use Bga\Games\MinimumJourney\Flow\FameTotals;
use Bga\Games\MinimumJourney\Flow\ReturnPhase;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\Trigger;
use MinimumJourneyTests\Support\DatabaseTestCase;

/**
 * お守りは 1〜2 枚（弱 1 枚が 5A、強＋弱が 5〜6 人の 5C。021 §8）。持ち主・順の基準・帰還の移動・盤面・名声を、
 * 強い方を先頭にした形で扱う。5A（弱 1 枚）の挙動は ReturnPhaseTest・BoardViewTest・FameTotalsTest が確かめる。
 */
final class AmuletsTest extends DatabaseTestCase
{
    private const IDS = [2340001, 2340002, 2340003, 2340004, 2340005];

    private function weak(int $holder, CardKey $face = CardKey::SafeVoyageCharm): Card
    {
        return $this->cards->create($face->typeId(), 0, Zone::Amulet, $holder);
    }

    private function strong(int $holder, CardKey $face = CardKey::SendOffCharm): Card
    {
        return $this->cards->create($face->typeId(), 0, Zone::Amulet, $holder);
    }

    public function testNoAmulet(): void
    {
        self::assertSame([], $this->cards->amuletCards());
        self::assertSame([], $this->cards->amuletHolders());
        self::assertNull($this->cards->orderHolder());
        self::assertNull($this->cards->heldAmulet(self::IDS[0]));
    }

    public function testOneWeakAmuletIsTheOrderHolder(): void
    {
        $this->weak(self::IDS[2]);

        self::assertSame([self::IDS[2]], $this->cards->amuletHolders());
        self::assertSame(self::IDS[2], $this->cards->orderHolder());
        self::assertSame(CardKey::SafeVoyageCharm->typeId(), $this->cards->heldAmulet(self::IDS[2])?->cardNo);
        self::assertNull($this->cards->heldAmulet(self::IDS[0]));
    }

    public function testTheStrongAmuletComesFirstAndHoldsTheOrder(): void
    {
        // 弱を先に作っても、強が先頭（解決の順・探査手番の基準は（強）の持ち主。021 §8-1）
        $this->weak(self::IDS[1]);
        $this->strong(self::IDS[3]);

        self::assertSame([self::IDS[3], self::IDS[1]], $this->cards->amuletHolders());
        self::assertSame(self::IDS[3], $this->cards->orderHolder());
        self::assertTrue(\Bga\Games\MinimumJourney\Data\CardRepository::isStrongAmulet($this->cards->amuletCards()[0]));
        self::assertSame(CardKey::SendOffCharm->typeId(), $this->cards->heldAmulet(self::IDS[3])?->cardNo);
        self::assertSame(CardKey::SafeVoyageCharm->typeId(), $this->cards->heldAmulet(self::IDS[1])?->cardNo);
        // 裏面の強（A156）も強
        self::assertTrue(\Bga\Games\MinimumJourney\Data\CardRepository::isStrongAmulet($this->strong(self::IDS[4], CardKey::FortuneCharm)));
    }

    public function testBoardViewShowsTheWeakAsCharmAndTheStrongSeparately(): void
    {
        $this->addPlayers(self::IDS);
        $view = static fn(BoardView $v): array => $v->build(self::IDS);

        $board = $view(new BoardView($this->cards, $this->globals, $this->players));
        self::assertNull($board['charm']);
        self::assertNull($board['charmStrong']);

        $weak = $this->weak(self::IDS[0]);
        $board = $view(new BoardView($this->cards, $this->globals, $this->players));
        self::assertSame($weak->id, $board['charm']['card']['id']);
        self::assertSame(self::IDS[0], $board['charm']['holder']);
        self::assertNull($board['charmStrong'], '（強）がなければ null');

        $strong = $this->strong(self::IDS[2]);
        $board = $view(new BoardView($this->cards, $this->globals, $this->players));
        self::assertSame($weak->id, $board['charm']['card']['id']);
        self::assertSame($strong->id, $board['charmStrong']['card']['id']);
        self::assertSame(self::IDS[2], $board['charmStrong']['holder']);
    }

    public function testTheCharmsMoveToTheLowestAndSecondLowestOutputs(): void
    {
        $this->addPlayers(self::IDS);
        $ids = self::IDS;
        $weak = $this->weak($ids[0]);
        $strong = $this->strong($ids[1]);
        // 出力: 0 番 9、1 番 7、2 番 3、3 番 5、4 番 5（同点は探査手番が遅い方が先 = 手番 [0,1,2,3,4] なら 4 番）
        foreach ([9, 7, 3, 5, 5] as $i => $output) {
            $this->players->setExploreOutput($ids[$i], $output);
        }
        $this->globals->setExploreOrder($ids);
        $phase = new ReturnPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id);

        $result = $phase->moveCharmStep($ids);

        // 最小（2 番）が（強）、2 番目（同点の 4 番と 3 番では手番が遅い 4 番）が（弱）
        self::assertSame($ids[2], $this->cards->get($strong->id)->locationArg);
        self::assertSame($ids[4], $this->cards->get($weak->id)->locationArg);
        self::assertSame([$ids[2], $ids[4]], array_map(static fn($n) => $n->args['player_id'], $result->notifications));
        self::assertSame('next', $result->transition);
        // 1 人 1 枚
        self::assertNotSame($this->cards->get($strong->id)->locationArg, $this->cards->get($weak->id)->locationArg);
    }

    public function testWardCharmOnTheWeakFaceStillAsksForTheExclusion(): void
    {
        $this->addPlayers(self::IDS);
        $ids = self::IDS;
        $this->weak($ids[0], CardKey::WardCharm);
        $this->strong($ids[1]);
        foreach ([9, 7, 3, 5, 6] as $i => $output) {
            $this->players->setExploreOutput($ids[$i], $output);
        }
        $this->globals->setExploreOrder($ids);
        // 厄除けの新しい持ち主（2 番目に小さい 3 番）の準備場に表向きのカードがある
        $this->cards->create(CardKey::ColonyCamp->typeId(), 0, Zone::Prep, $ids[3], 1);
        $phase = new ReturnPhase($this->cards, $this->players, $this->globals, static fn(int $id): string => 'P' . $id);

        $result = $phase->moveCharmStep($ids);

        self::assertSame('exclude', $result->transition);
        self::assertSame($ids[3], $result->playerId);
    }

    public function testFameCountsTheAmuletTheOwnerHolds(): void
    {
        $this->addPlayers(self::IDS);
        $this->weak(self::IDS[0], CardKey::WardCharm);
        $this->strong(self::IDS[1]);
        $fame = new FameTotals($this->cards, $this->globals);

        self::assertSame(CardKey::WardCharm->typeId(), $fame->heldAmuletCardNo(self::IDS[0]));
        self::assertSame(CardKey::SendOffCharm->typeId(), $fame->heldAmuletCardNo(self::IDS[1]));
        self::assertNull($fame->heldAmuletCardNo(self::IDS[2]));
    }

    public function testEffectSourcesReturnThePrepCardsThenTheAmulet(): void
    {
        $this->addPlayers(self::IDS);
        $player = self::IDS[0];
        $sources = new EffectSources($this->cards);
        // 探査力変動の効果を持つのは、お守り 157（2 ラウンド目以降 +1）と、準備場の 144 など
        $charm = $this->weak($player);
        $this->cards->create(CardKey::Flag->typeId(), 1, Zone::Prep, $player, 1);

        $found = $sources->forPlayer($player, Trigger::PowerChange);
        self::assertSame([EffectSource::CHARM], array_map(static fn(EffectSource $s): string => $s->kind, $found), '準備場の国旗は探査力変動を持たない');
        self::assertSame($charm->id, $found[0]->card->id);
        self::assertSame(0, $found[0]->index);
        self::assertSame($charm->id, $sources->heldAmulet($player)?->id);
        self::assertSame([], $sources->forPlayer(self::IDS[1], Trigger::PowerChange), '持たない人は何も返さない');
    }

    public function testSidewaysPrepCardsAreNotSources(): void
    {
        $this->addPlayers(self::IDS);
        $player = self::IDS[0];
        $sources = new EffectSources($this->cards);
        $up = $this->cards->create(CardKey::Flag->typeId(), 1, Zone::Prep, $player, 1);
        $side = $this->cards->create(CardKey::ColonyCamp->typeId(), 0, Zone::Prep, $player, 2);
        $this->db->execute('UPDATE `card` SET `card_sideways` = 1 WHERE `card_id` = ' . $side->id);

        self::assertSame([$up->id], array_map(static fn(array $e): int => $e['card']->id, $sources->activePrepCards($player)));
    }
}
