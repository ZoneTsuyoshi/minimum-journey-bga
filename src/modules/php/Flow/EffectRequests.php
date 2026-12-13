<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 効果の選択の要求（グローバル値 `effect_request` の 1 人ぶん。021 §6-6・§16 の状態 27 の引数の形）の組み立て・回答の検査・画面に渡す形。
 *
 * 要求の種類:
 *   - pick: 候補からカードを min〜max 枚選ぶ。回答は list<int>（カード ID）
 *   - assign: 候補の各カードに行き先（dests のどれか）を選ぶ。回答は array<int, string>（カード ID → 行き先。全部のカードに必要）
 *   - order: items の順を選ぶ。回答は items の並べ替え（list<int>）
 *   - confirm: する・しない。回答は bool
 * 探査山札の上の候補（カードの券面を伏せる）は、id が -コスト、zone が 'pile'（カードの ID を漏らさない。5A の 46 が山札を「コスト」で指すのと同じ）。
 *
 * 要求の配列は、画面に渡す項目（type・source・candidates・min・max・dests・items・optional・prompt）のほか、解決に使う内部の項目を持つ:
 * player_id（選ぶ人）・card_id（発動元のカード ID）・trigger・index（発動元の効果）・fallback（ゾンビが選ぶ行き先。assign のとき）・
 * ctx（効果の続き・借りた効果の情報。EffectQueue::effect の ctx と同じ形: effect_no・anchor_id・stage など）。
 *
 * optional が true の要求は、枚数の下限にかかわらず 0 枚（使わない）を選べる（021 §6-6c (a)）。
 */
final class EffectRequests
{
    public const PICK = 'pick';
    public const ASSIGN = 'assign';
    public const ORDER = 'order';
    public const CONFIRM = 'confirm';

    /**
     * @param list<array<string, mixed>> $candidates カードの券面（id・cardNo・art・zone。探査山札の上は id が -コスト）
     * @param list<string> $dests assign・pick の行き先
     * @param list<int>|null $items order の並べ替える対象
     * @param string|null $fallback ゾンビが assign で選ぶ行き先
     * @param array<string, mixed> $ctx 効果の続き・借りた効果の情報（画面には渡さない）
     * @return array<string, mixed>
     */
    public static function build(
        int $playerId,
        string $type,
        Card $source,
        Trigger $trigger,
        int $index,
        array $candidates,
        int $min,
        int $max,
        array $dests,
        bool $optional,
        string $prompt,
        ?array $items = null,
        ?string $fallback = null,
        array $ctx = [],
    ): array {
        return [
            'player_id' => $playerId,
            'type' => $type,
            'card_id' => $source->id,
            'trigger' => $trigger->value,
            'index' => $index,
            'source' => ['id' => $source->id, 'cardNo' => $source->cardNo],
            'candidates' => $candidates,
            'min' => $min,
            'max' => $max,
            'dests' => $dests,
            'items' => $items,
            'optional' => $optional,
            'prompt' => $prompt,
            'fallback' => $fallback,
            'ctx' => $ctx,
        ];
    }

    /**
     * 画面（状態 27 の `getArgs` の `_private`）に渡す形。内部の項目は含めない。
     *
     * @param array<string, mixed> $request
     * @return array{type: string, source: array{id: int, cardNo: int}, candidates: list<array<string, mixed>>, min: int, max: int,
     *     dests: list<string>, items: list<int>|null, optional: bool, prompt: string}
     */
    public static function view(array $request): array
    {
        /** @var array{id: int, cardNo: int} $source */
        $source = $request['source'];
        /** @var list<array<string, mixed>> $candidates */
        $candidates = $request['candidates'];
        /** @var list<string> $dests */
        $dests = $request['dests'];
        /** @var list<int>|null $items */
        $items = $request['items'];
        return [
            'type' => (string) $request['type'],
            'source' => $source,
            'candidates' => $candidates,
            'min' => (int) $request['min'],
            'max' => (int) $request['max'],
            'dests' => $dests,
            'items' => $items,
            'optional' => (bool) $request['optional'],
            'prompt' => (string) $request['prompt'],
        ];
    }

    /**
     * 回答を検査して、正規化した形（pick・order は list<int>、assign は array<int, string>、confirm は bool）で返す。
     *
     * @param array<string, mixed> $request
     * @throws EffectRuleViolation
     */
    public static function validate(array $request, mixed $payload): mixed
    {
        $ids = self::candidateIds($request);
        switch ($request['type']) {
            case self::PICK:
                $chosen = self::intList($payload);
                if (count(array_unique($chosen)) !== count($chosen) || array_diff($chosen, $ids) !== []) {
                    throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
                }
                if ($chosen === [] && (bool) $request['optional']) {
                    return $chosen; // 任意の効果は、使わない（0 枚）を選べる
                }
                if (count($chosen) < (int) $request['min'] || count($chosen) > (int) $request['max']) {
                    throw new EffectRuleViolation(EffectRuleViolation::BAD_COUNT);
                }
                return $chosen;
            case self::ASSIGN:
                if (!is_array($payload)) {
                    throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
                }
                $assigned = [];
                foreach ($payload as $id => $dest) {
                    $assigned[(int) $id] = (string) $dest;
                }
                $keys = array_keys($assigned);
                sort($keys);
                $expected = $ids;
                sort($expected);
                if ($keys !== $expected) {
                    throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
                }
                foreach ($assigned as $id => $dest) {
                    if (!in_array($dest, (array) $request['dests'], true) || in_array($dest, self::forbiddenDests($request, $id), true)) {
                        throw new EffectRuleViolation(EffectRuleViolation::BAD_DEST);
                    }
                }
                return $assigned;
            case self::ORDER:
                $order = self::intList($payload);
                $items = array_map('intval', (array) $request['items']);
                $sortedOrder = $order;
                $sortedItems = $items;
                sort($sortedOrder);
                sort($sortedItems);
                if ($sortedOrder !== $sortedItems) {
                    throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
                }
                return $order;
            case self::CONFIRM:
                if (!is_bool($payload)) {
                    throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
                }
                return $payload;
            default:
                throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
        }
    }

    /**
     * ゾンビの回答（何も選ばない・動かさない・しない。021 §13-1 の状態 27・E-21）。最小の枚数の検査は通さない。
     *
     * @param array<string, mixed> $request
     */
    public static function emptyAnswer(array $request): mixed
    {
        switch ($request['type']) {
            case self::ASSIGN:
                $answer = [];
                foreach (self::candidateIds($request) as $id) {
                    $answer[$id] = (string) ($request['fallback'] ?? ((array) $request['dests'])[0] ?? '');
                }
                return $answer;
            case self::ORDER:
                return array_map('intval', (array) $request['items']);
            case self::CONFIRM:
                return false;
            default:
                return [];
        }
    }

    /**
     * その候補だけに選べない行き先（候補の券面の `noDests`。A156 で整備場のカードを整備にできない、など）。
     *
     * @param array<string, mixed> $request
     * @return list<string>
     */
    private static function forbiddenDests(array $request, int $id): array
    {
        foreach ((array) $request['candidates'] as $candidate) {
            $candidate = (array) $candidate;
            if ((int) $candidate['id'] === $id) {
                return array_map('strval', (array) ($candidate['noDests'] ?? []));
            }
        }
        return [];
    }

    /**
     * @param array<string, mixed> $request
     * @return list<int>
     */
    private static function candidateIds(array $request): array
    {
        $ids = [];
        foreach ((array) $request['candidates'] as $candidate) {
            $ids[] = (int) ((array) $candidate)['id'];
        }
        return $ids;
    }

    /**
     * @return list<int>
     * @throws EffectRuleViolation
     */
    private static function intList(mixed $payload): array
    {
        if (!is_array($payload)) {
            throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
        }
        $result = [];
        foreach ($payload as $value) {
            if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) {
                throw new EffectRuleViolation(EffectRuleViolation::NOT_A_TARGET);
            }
            $result[] = (int) $value;
        }
        return $result;
    }
}
