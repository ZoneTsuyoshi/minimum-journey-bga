<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Ai\AiEffectPolicy;
use Bga\Games\MinimumJourney\Ai\LiteralAiEffectPolicy;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\DrawEffects;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\Trigger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * AI の効果の動き（仕様書 020 §4-3。裁定 Q636）。期待値は §4-3 の表と Q636 の文面から導く:
 * 山札は上から・準備場は最後に準備したカード・探査列はいちばん右（スロット番号が最小）・枚数を選ぶ強制の効果は 0 枚・任意の効果は使わない。
 * 段の決め方（No.6）と山札の並べ方（No.7）は、仕様書の暫定案（AI の探査 Q635 と同じ決め方・見た順のまま）。
 */
final class AiEffectPolicyTest extends TestCase
{
    private AiEffectPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new LiteralAiEffectPolicy();
    }

    private static function card(int $id, Zone $zone, int $arg, int $order, int $cardNo = 3): Card
    {
        return new Card($id, $zone, $arg, $order, $cardNo, 0, false);
    }

    private static function drawEffect(CardKey $key): \Bga\Games\MinimumJourney\Material\EffectDefinition
    {
        return CardDefinitions::get($key->cardNo())?->effectsFor(Trigger::Draw)[0] ?? throw new \LogicException();
    }

    private static function gainEffect(CardKey $key): \Bga\Games\MinimumJourney\Material\EffectDefinition
    {
        return CardDefinitions::get($key->cardNo())?->effectsFor(Trigger::Gain)[0] ?? throw new \LogicException();
    }

    // ---- 任意の効果は使わない（Q636。§4-3 の任意の 16 枚） ----

    /**
     * @return array<string, array{CardKey}>
     */
    public static function optionalDrawCards(): array
    {
        return [
            '109 気まぐれなドリル' => [CardKey::FickleDrill],
            '111 観測衛星' => [CardKey::ObservationSatellite],
            '112 リサイクル装置' => [CardKey::Recycler],
            '120 太陽系探査マニュアル' => [CardKey::SolarSurveyManual],
            '137 天の川探査マニュアル' => [CardKey::MilkyWaySurveyManual],
            '138 簡易ワームホール' => [CardKey::PocketWormhole],
            '149 宇宙探査マニュアル' => [CardKey::CosmicSurveyManual],
            '145 暴走転送ポッド（効果の定義上は任意）' => [CardKey::RunawayTeleportPod],
        ];
    }

    #[DataProvider('optionalDrawCards')]
    public function testQ636AiDoesNotUseAnOptionalOnDrawEffect(CardKey $key): void
    {
        self::assertTrue($this->policy->skipsOptional(self::drawEffect($key)));
    }

    /**
     * @return array<string, array{CardKey, Trigger}>
     */
    public static function optionalOtherCards(): array
    {
        return [
            '113 広範囲レーダー（探査中）' => [CardKey::WideAreaRadar, Trigger::Exploring],
            '114 牽引可能コンテナ（探査中）' => [CardKey::TowableContainer, Trigger::Exploring],
            '115 局所的な地図（探査中）' => [CardKey::LocalMap, Trigger::Exploring],
            '158 厄除けのお守り（獲得時）' => [CardKey::WardCharm, Trigger::Gain],
        ];
    }

    #[DataProvider('optionalOtherCards')]
    public function testQ636AiDoesNotUseOtherOptionalEffects(CardKey $key, Trigger $trigger): void
    {
        $effect = CardDefinitions::get($key->cardNo())?->effectsFor($trigger)[0] ?? throw new \LogicException();
        self::assertTrue($this->policy->skipsOptional($effect));
    }

    /**
     * @return array<string, array{CardKey, Trigger}>
     */
    public static function mandatoryCards(): array
    {
        return [
            '105 ロボットアーム' => [CardKey::RobotArm, Trigger::Draw],
            '108 レーザー照準器' => [CardKey::LaserSight, Trigger::Draw],
            '110 効率的な開発マニュアル' => [CardKey::LeanDevManual, Trigger::Draw],
            '152 運命の天秤' => [CardKey::ScalesOfFate, Trigger::Draw],
            '107 コロニーキャンプ' => [CardKey::ColonyCamp, Trigger::Gain],
            '136 粉塵バキューマ' => [CardKey::DustVacuum, Trigger::Gain],
            '154 ビッグバンの種' => [CardKey::BigBangSeed, Trigger::Draw],
            '146 何かの部品' => [CardKey::MysteryPart, Trigger::Draw],
        ];
    }

    #[DataProvider('mandatoryCards')]
    public function testQ636AForcedEffectIsNotSkippedAsOptional(CardKey $key, Trigger $trigger): void
    {
        $effect = CardDefinitions::get($key->cardNo())?->effectsFor($trigger)[0] ?? throw new \LogicException();
        self::assertFalse($this->policy->skipsOptional($effect));
    }

    // ---- 105・110・152: 山札は上から（No.7） ----

    public function testCard105KeepsTheTwoSeenCardsInTheSeenOrder(): void
    {
        $seen = [self::card(11, Zone::Deck, -1, 5), self::card(12, Zone::Deck, -1, 4)];
        $plan = ['type' => DrawEffects::TYPE_ARRANGE_TOP, 'seen' => $seen, 'candidates' => [], 'prev' => null];

        self::assertSame(['actArrangeTop', [11, 12]], $this->policy->peekAction($plan));
    }

    public function testCard110PutsTheSeenCardOnTop(): void
    {
        $plan = ['type' => DrawEffects::TYPE_TOP_OR_BOTTOM, 'seen' => [self::card(11, Zone::Deck, -1, 5)], 'candidates' => [], 'prev' => null];

        self::assertSame(['actTopOrBottom', 'top'], $this->policy->peekAction($plan));
    }

    public function testCard152KeepsTheFirstSeenCardOnTopAndPutsTheSecondOnTheBottom(): void
    {
        $seen = [self::card(11, Zone::Deck, -1, 5), self::card(12, Zone::Deck, -1, 4)];
        $plan = ['type' => DrawEffects::TYPE_PICK_ONE, 'seen' => $seen, 'candidates' => [], 'prev' => null];

        self::assertSame(['actPickOne', 11], $this->policy->peekAction($plan));
    }

    // ---- 108: AI-LOCK ----

    public function testCard108ReservesTheRightmostCardOfTheHighestRow(): void
    {
        $row = [
            self::card(1, Zone::Row, 2, 0),
            self::card(2, Zone::Row, 6, 3),
            self::card(3, Zone::Row, 6, 1),
            self::card(4, Zone::Row, 4, 0),
            self::card(5, Zone::Row, 8, 5),
            self::card(6, Zone::Row, 8, 2),
        ];

        self::assertSame(6, $this->policy->lockTarget($row), 'いちばん高い段 8 の、スロット番号が最小（2）');
        self::assertSame(3, $this->policy->lockTarget([$row[0], $row[1], $row[2], $row[3]]), '段 8 がなければ段 6 のスロット 1');
    }

    public function testCard108DoesNothingWithAnEmptyRow(): void
    {
        self::assertNull($this->policy->lockTarget([]));
    }

    // ---- 107: AI-RIG ----

    public function testCard107ExcludesTheLastPreparedCardEvenIfItIsSideways(): void
    {
        $prep = [
            self::card(1, Zone::Prep, -1, 0),
            new Card(2, Zone::Prep, -1, 2, 3, 0, true),
            self::card(3, Zone::Prep, -1, 1),
        ];

        self::assertSame(2, $this->policy->rigTarget($prep), 'card_order が最大のカード（横向きも対象）');
    }

    public function testCard107DoesNothingWithAnEmptyRigE12(): void
    {
        self::assertNull($this->policy->rigTarget([]));
    }

    // ---- 136: AI-FREE ----

    public function testCard136GainsTheRightmostCardOfTheHighestRowAmongTheCandidates(): void
    {
        $candidates = [
            'rows' => [self::card(1, Zone::Row, 2, 0), self::card(2, Zone::Row, 4, 3), self::card(3, Zone::Row, 4, 1)],
            'decks' => [2, 4],
        ];

        self::assertSame(['type' => 'row', 'ref' => 3], $this->policy->freeAcquireTarget($candidates), '最も高い段 4 の列の、スロット番号が最小（1）');
    }

    public function testCard136TakesTheTopOfTheHighestPileWhenNoRowCardIsInThatTier(): void
    {
        $candidates = ['rows' => [self::card(1, Zone::Row, 2, 0)], 'decks' => [2, 4]];

        self::assertSame(['type' => 'deck', 'ref' => 4], $this->policy->freeAcquireTarget($candidates), '最も高い段 4 は列にカードがないので、その段の探査山札の上（No.6）');
    }

    public function testQ559TheAiTakesUnknownWhenItIsACandidate(): void
    {
        $candidates = [
            'rows' => [self::card(2, Zone::Row, 6, 3)],
            'decks' => [4],
            'unknown' => self::card(9, Zone::Unknown, 0, 0),
        ];

        self::assertSame(['type' => 'unknown', 'ref' => 9], $this->policy->freeAcquireTarget($candidates), 'AI-FREE: Unknown が候補なら Unknown（AI-EXPLORE の 1 と同じ）');
        self::assertSame(['type' => 'unknown', 'ref' => 9], $this->policy->freeAcquireTarget(['rows' => [], 'decks' => [], 'unknown' => $candidates['unknown']]), 'Unknown だけでも取る');
        self::assertSame(['type' => 'row', 'ref' => 2], $this->policy->freeAcquireTarget(['rows' => $candidates['rows'], 'decks' => [], 'unknown' => null]));
    }

    public function testCard136DoesNothingWithoutCandidatesE13(): void
    {
        self::assertNull($this->policy->freeAcquireTarget(['rows' => [], 'decks' => []]));
    }

    // ---- 155: 0 枚 ----

    public function testCard155ExcludesNoCardsByThe015No18Answer(): void
    {
        $deck = [self::card(1, Zone::Deck, -1, 0), self::card(2, Zone::Prep, -1, 0)];

        self::assertSame([], $this->policy->deckExclusion($deck));
    }

    // ---- ABYSS（021 §11-1・I-43a） ----

    public function testA104AndA115TheAiReturnsEveryViewedCardToTheTopNo6(): void
    {
        $viewed = [self::card(1, Zone::Deck, -1, 5, 1), self::card(2, Zone::Deck, -1, 4, 2)];

        self::assertSame([1 => 'deckTop', 2 => 'deckTop'], $this->policy->topAssignment($viewed, ['dock', 'deckTop']));
        self::assertSame([1 => 'deckTop', 2 => 'deckTop'], $this->policy->topAssignment($viewed, ['banish', 'deckTop']));
        self::assertSame([], $this->policy->topAssignment([], ['dock', 'deckTop']));
    }

    public function testA105AndA122TheAiPicksTheFirstCandidateFromTheTopNo6(): void
    {
        $fromTheTop = [self::card(9, Zone::Deck, -1, 7, 2), self::card(4, Zone::Deck, -1, 3, 1)];

        self::assertSame(9, $this->policy->deckPick($fromTheTop)?->id);
        self::assertNull($this->policy->deckPick([]), '候補がなければ何もしない');
    }

    public function testTheAiChoosesZeroCardsForAForcedEffectWithAChosenCount021S17(): void
    {
        self::assertSame(0, $this->policy->disposeCount(['type' => 'pick', 'min' => 0, 'max' => 5]));
    }

    public function testTheAiTakesTheLeftmostCardOfTheDock(): void
    {
        $dock = [self::card(5, Zone::Dock, -1, 3), self::card(6, Zone::Dock, -1, 1), self::card(7, Zone::Dock, -1, 2)];

        self::assertSame(6, $this->policy->dockTarget($dock)?->id, '整備した順（card_order）が最小 = いちばん左');
        self::assertNull($this->policy->dockTarget([]));
    }
}
