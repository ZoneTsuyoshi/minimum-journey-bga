<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\EffectRequests;
use Bga\Games\MinimumJourney\Flow\EffectRuleViolation;
use Bga\Games\MinimumJourney\Material\Trigger;
use PHPUnit\Framework\TestCase;

/**
 * 効果の選択の要求（021 §6-6・§16）の組み立て・回答の検査・ゾンビの回答・画面に渡す形。
 */
final class EffectRequestsTest extends TestCase
{
    private static function source(): Card
    {
        return new Card(90, Zone::Prep, 1, 0, 1004, 0, false);
    }

    /**
     * @param list<int> $candidateIds
     * @return array<string, mixed>
     */
    private static function request(string $type, array $candidateIds, int $min, int $max, array $dests = ['dock', 'deckTop'], ?array $items = null): array
    {
        return EffectRequests::build(
            1,
            $type,
            self::source(),
            Trigger::Draw,
            0,
            array_map(static fn(int $id): array => ['id' => $id, 'cardNo' => 1, 'art' => 0, 'zone' => 'deck'], $candidateIds),
            $min,
            $max,
            $dests,
            false,
            'prompt',
            $items,
            'deckTop',
        );
    }

    /**
     * @param array<string, mixed> $request
     * @return string|null 違反の理由（通れば null）
     */
    private static function reasonOf(array $request, mixed $payload): ?string
    {
        try {
            EffectRequests::validate($request, $payload);
            return null;
        } catch (EffectRuleViolation $e) {
            return $e->reason;
        }
    }

    public function testAnOptionalPickCanChooseZeroCardsEvenWhenItsMinimumIsOne(): void
    {
        // 任意の効果（「してよい」）は、使わない（0 枚）を選べる（021 §6-6c (a)）。選ぶなら最小〜最大の枚数
        $optional = EffectRequests::build(
            1,
            EffectRequests::PICK,
            self::source(),
            Trigger::Draw,
            0,
            [['id' => 10, 'cardNo' => 1, 'art' => 0, 'zone' => 'deck'], ['id' => 11, 'cardNo' => 1, 'art' => 0, 'zone' => 'deck']],
            2,
            2,
            ['deckTop'],
            true,
            'prompt',
        );
        self::assertSame([], EffectRequests::validate($optional, []));
        self::assertSame([10, 11], EffectRequests::validate($optional, [10, 11]));
        self::assertSame(EffectRuleViolation::BAD_COUNT, self::reasonOf($optional, [10]), '選ぶなら 2 枚');
        // 任意でなければ、0 枚は最小の枚数の違反
        self::assertSame(EffectRuleViolation::BAD_COUNT, self::reasonOf(self::request('pick', [10, 11], 2, 2), []));
    }

    public function testPickAcceptsAnyUniqueSubsetOfTheCandidatesWithinTheCounts(): void
    {
        $request = self::request('pick', [10, 11, 12], 1, 2);

        self::assertSame([11], EffectRequests::validate($request, [11]));
        self::assertSame([12, 10], EffectRequests::validate($request, [12, 10]));
        self::assertSame([11], EffectRequests::validate($request, ['11']), '数字の文字列も整数にする');
        self::assertSame(EffectRuleViolation::BAD_COUNT, self::reasonOf($request, []));
        self::assertSame(EffectRuleViolation::BAD_COUNT, self::reasonOf($request, [10, 11, 12]));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, [99]));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, [10, 10]));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, 'x'));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, [1.5]));
    }

    public function testPickWithZeroAsMinimumAcceptsAnEmptyAnswer(): void
    {
        $request = self::request('pick', [10], 0, 1);

        self::assertSame([], EffectRequests::validate($request, []));
    }

    public function testAssignNeedsAllCandidatesAndAllowedDestinations(): void
    {
        $request = self::request('assign', [10, 11], 2, 2);

        self::assertSame([10 => 'dock', 11 => 'deckTop'], EffectRequests::validate($request, [10 => 'dock', 11 => 'deckTop']));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, [10 => 'dock']), '全部のカードに行き先が要る');
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, [10 => 'dock', 11 => 'dock', 12 => 'dock']));
        self::assertSame(EffectRuleViolation::BAD_DEST, self::reasonOf($request, [10 => 'dock', 11 => 'banish']));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, 'dock'));
    }

    public function testOrderNeedsAPermutationOfTheItems(): void
    {
        $request = self::request('order', [], 0, 0, [], [5, 6, 7]);

        self::assertSame([7, 5, 6], EffectRequests::validate($request, [7, 5, 6]));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, [5, 6]));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, [5, 6, 8]));
    }

    public function testConfirmNeedsABoolean(): void
    {
        $request = self::request('confirm', [], 0, 0, []);

        self::assertTrue(EffectRequests::validate($request, true));
        self::assertFalse(EffectRequests::validate($request, false));
        self::assertSame(EffectRuleViolation::NOT_A_TARGET, self::reasonOf($request, 'yes'));
    }

    public function testTheZombieAnswerChoosesNothingMovesNothingAndSaysNo(): void
    {
        self::assertSame([], EffectRequests::emptyAnswer(self::request('pick', [10], 1, 1)), '最小の枚数でも 0 枚');
        self::assertSame([10 => 'deckTop', 11 => 'deckTop'], EffectRequests::emptyAnswer(self::request('assign', [10, 11], 2, 2)));
        self::assertSame([5, 6], EffectRequests::emptyAnswer(self::request('order', [], 0, 0, [], [5, 6])));
        self::assertFalse(EffectRequests::emptyAnswer(self::request('confirm', [], 0, 0, [])));
    }

    public function testTheViewHasOnlyTheScreenFields(): void
    {
        $view = EffectRequests::view(self::request('pick', [10], 1, 1, ['dock']));

        self::assertSame(['type', 'source', 'candidates', 'min', 'max', 'dests', 'items', 'optional', 'prompt'], array_keys($view));
        self::assertSame(['id' => 90, 'cardNo' => 1004], $view['source']);
        self::assertSame([['id' => 10, 'cardNo' => 1, 'art' => 0, 'zone' => 'deck']], $view['candidates']);
        self::assertSame(['dock'], $view['dests']);
        self::assertSame('prompt', $view['prompt']);
    }
}
