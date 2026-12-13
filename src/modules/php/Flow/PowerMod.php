<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\PowerModTarget;
use Bga\Games\MinimumJourney\Material\Symbol;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * 探査力変動の計算（018 §6。011 の段階エンジンの置き換え）。BGA・DB に依存しない純粋な関数。
 *
 * 優先度 5・4・3・2・1 の順に、準備場の表向きのカードの探査力変動の効果を適用する。
 * 4: 書き換え（121・147）、3: 無効化（133）、2: 足し引き（お守り 157 を含む）、1: 参照・準備枚数の比較（119・125）。
 * 付加カード（146）の探査力・名声・所属・効果は、付いているカードに加える（Q128・Q410）。
 * 横向きのカードは枚数に数え、探査力・所属・効果を無視する（F）。
 * 同じ優先度の順に依存しうる効果は、止める効果（121）の組を先に、それ以外の組を後に解決する（Q513・Q410）。
 * それぞれの組の中で複数あるときは、探査出力が最大になる順を自動で選ぶ（EffectOrder。016 No.11）。
 */
final class PowerMod
{
    /** 探査力変動を適用する優先度（大きい方が先。5 は 5A では何もしない） */
    private const PRIORITIES = [5, 4, 3, 2, 1];

    /** 所属の種類数（KIND_COUNT）が数える 5 種（お守り・未確認帯域は数えない。Q805） */
    private const KINDS = [
        Symbol::Earth,
        Symbol::SolarSystem,
        Symbol::MilkyWay,
        Symbol::VirgoCluster,
        Symbol::Laniakea,
    ];

    private function __construct()
    {
    }

    /**
     * 準備場のカードごとの探査力と、お守りの探査力変動（探査力変動を反映した値。半減の前）。
     *
     * @param list<PrepCardInput> $cards 準備した順（横向きは末尾。裏向きは含めない）
     * @param int $round ラウンド数（157 の「2 ラウンド目以降」）
     * @param int|null $charmCardNo 自分が保持しているお守りのカード番号（typeId。保持していなければ null。144 と 157 が使う）
     * @param int|null $leftNeighborCount 左隣のプレイヤーの準備場の枚数（125。不明なら null で 125 は加算しない）
     */
    public static function apply(array $cards, int $round, ?int $charmCardNo = null, ?int $leftNeighborCount = null): PowerModResult
    {
        $context = new PowerModContext($round, $charmCardNo, $leftNeighborCount);
        $nodes = self::nodes($cards);
        $live = self::live($nodes);
        [$plain, $sensitive] = self::collect($nodes, $live, $charmCardNo);

        // 順に依存しうる効果が 2 つ以上ある優先度を、高い方から貪欲に決める（後の優先度は辞書順の既定で評価する。018 §6-3）
        $orders = [];
        $exceeded = false;
        foreach (self::groupIds() as $group) {
            if (count($sensitive[$group] ?? []) < 2) {
                continue;
            }
            $best = EffectOrder::autoBest(
                $sensitive[$group],
                static function (array $order) use ($cards, $context, $plain, $sensitive, $orders, $group): int {
                    $orders[$group] = $order;
                    return self::run($cards, $context, $plain, $sensitive, $orders)->total();
                },
            );
            $orders[$group] = $best['order'];
            $exceeded = $exceeded || $best['overLimit'];
        }

        $result = self::run($cards, $context, $plain, $sensitive, $orders);
        return $exceeded ? new PowerModResult($result->powers, $result->extra, true) : $result;
    }

    /**
     * 1 通りの順で全ての優先度を適用する。
     *
     * @param list<PrepCardInput> $cards
     * @param array<int, list<PowerModEffect>> $plain 優先度ごとの、順に依存しない効果（辞書順）
     * @param array<int, list<PowerModEffect>> $sensitive 組（groupId）ごとの、順に依存しうる効果（辞書順）
     * @param array<int, list<PowerModEffect>> $orders 組ごとに選んだ、順に依存しうる効果の順（無ければ辞書順）
     */
    private static function run(array $cards, PowerModContext $context, array $plain, array $sensitive, array $orders): PowerModResult
    {
        $nodes = self::nodes($cards);
        $live = self::live($nodes);
        $extra = 0;
        foreach (self::PRIORITIES as $priority) {
            // 足し引きなど順に依存しない効果を先に適用する。参照（119）は、足し引き（125）の後の値を読む（読む値は増える方向にしか変わらない）
            // 順に依存しうる効果は、止める効果の組を先に、それ以外の組を後に適用する（Q513・Q410）
            $effects = [...($plain[$priority] ?? [])];
            foreach ([self::groupId($priority, true), self::groupId($priority, false)] as $group) {
                $effects = [...$effects, ...($orders[$group] ?? $sensitive[$group] ?? [])];
            }
            foreach ($effects as $effect) {
                self::applyEffect($effect, $nodes, $live, $context, $extra);
            }
        }

        $powers = array_map(static fn(PowerModNode $n): int => $n->input->sideways ? 0 : $n->power, $nodes);
        return new PowerModResult($powers, $extra);
    }

    /**
     * 順に依存しうる効果の組の ID（優先度 × 2 + 0: 止める効果の組、+ 1: それ以外の組）。
     */
    private static function groupId(int $priority, bool $stops): int
    {
        return $priority * 2 + ($stops ? 0 : 1);
    }

    /**
     * 順を決める組の ID。優先度の高い方から、止める効果の組 → それ以外の組。
     *
     * @return list<int>
     */
    private static function groupIds(): array
    {
        $ids = [];
        foreach (self::PRIORITIES as $priority) {
            $ids[] = self::groupId($priority, true);
            $ids[] = self::groupId($priority, false);
        }
        return $ids;
    }

    /**
     * @param list<PrepCardInput> $cards
     * @return list<PowerModNode>
     */
    private static function nodes(array $cards): array
    {
        return array_map(self::node(...), $cards);
    }

    /**
     * 横向きでない node の添字の並び。
     *
     * @param list<PowerModNode> $nodes
     * @return list<int>
     */
    private static function live(array $nodes): array
    {
        $live = [];
        foreach ($nodes as $i => $node) {
            if (!$node->input->sideways) {
                $live[] = $i;
            }
        }
        return $live;
    }

    /**
     * 付加カードがあれば、探査力・名声・所属・種別・効果の有無を合成して 1 つの node にする（Q128・Q410・Q411）。
     */
    private static function node(PrepCardInput $input): PowerModNode
    {
        $cardNos = [sprintf('%03d', $input->cardNo)];
        if ($input->attachedCardNo !== null) {
            $cardNos[] = sprintf('%03d', $input->attachedCardNo);
        }
        $symbols = [];
        $subtypes = [];
        $fame = 0;
        $power = $input->basePower();
        $hasPowerChange = false;
        $hasFameChange = false;
        foreach ($cardNos as $k => $cardNo) {
            $definition = CardDefinitions::get($cardNo);
            if ($definition === null) {
                continue;
            }
            $symbols = [...$symbols, ...$definition->symbols];
            $fame += $definition->fame;
            if ($definition->subtype !== null) {
                $subtypes[] = $definition->subtype;
            }
            if ($k > 0 && !$input->sideways) {
                $power += $definition->power;
            }
            foreach ($definition->effects as $effect) {
                $hasPowerChange = $hasPowerChange || $effect->trigger === Trigger::PowerChange;
                $hasFameChange = $hasFameChange || $effect->trigger === Trigger::FameChange;
            }
        }
        return new PowerModNode($input, $cardNos, $symbols, $subtypes, $fame, $hasPowerChange, $hasFameChange, $power, !$input->sideways);
    }

    /**
     * 優先度ごとに、live の node とお守りの探査力変動の効果を、辞書順（出所 → 準備場の位置 → 効果の添字。018 §6-3）に集める。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     * @return array{array<int, list<PowerModEffect>>, array<int, list<PowerModEffect>>} [順に依存しない効果, 順に依存しうる効果]
     */
    private static function collect(array $nodes, array $live, ?int $charmCardNo): array
    {
        $all = [];
        foreach ($live as $pos => $i) {
            $index = 0;
            foreach ($nodes[$i]->cardNos as $cardNo) {
                $definition = CardDefinitions::get($cardNo);
                $key = CardKey::tryFromTypeId((int) $cardNo);
                foreach ($definition->effects ?? [] as $effect) {
                    if ($effect->trigger === Trigger::PowerChange && $key !== null) {
                        $all[] = new PowerModEffect($effect, $key, $pos, PowerModEffect::SOURCE_PREP, $index);
                    }
                    $index++;
                }
            }
        }
        if ($charmCardNo !== null) {
            $definition = CardDefinitions::get(sprintf('%03d', $charmCardNo));
            $key = CardKey::tryFromTypeId($charmCardNo);
            foreach ($definition->effects ?? [] as $index => $effect) {
                if ($effect->trigger === Trigger::PowerChange && $key !== null) {
                    $all[] = new PowerModEffect($effect, $key, null, PowerModEffect::SOURCE_CHARM, $index);
                }
            }
        }
        usort($all, PowerModEffect::compare(...));

        $plain = [];
        $sensitive = [];
        foreach ($all as $effect) {
            if ($effect->definition->orderSensitive()) {
                $sensitive[self::groupId($effect->definition->priority, $effect->definition->stopsPowerChange())][] = $effect;
            } else {
                $plain[$effect->definition->priority][] = $effect;
            }
        }
        return [$plain, $sensitive];
    }

    /**
     * 効果を 1 つ適用する。持ち主の node の探査力変動が発動していない（active でない）ときは働かない。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function applyEffect(PowerModEffect $effect, array $nodes, array $live, PowerModContext $context, int &$extra): void
    {
        $definition = $effect->definition;
        $pos = $effect->livePos;
        $owner = $pos === null ? null : $nodes[$live[$pos]];
        if ($owner !== null && !$owner->active) {
            return;
        }
        $prev = $pos !== null && $pos > 0 ? $nodes[$live[$pos - 1]] : null;

        switch ($definition->kind) {
            case EffectKind::PowerRewrite:
                if ($pos === null) {
                    return;
                }
                foreach (self::rewriteTargets($effect, $nodes, $live, $pos) as [$target, $immune]) {
                    $target->power = $target->fame;
                    // 上位互換の効果を持つ対象（147）は、名声が探査力になるが、探査力変動は発動したまま（Q394）
                    $target->active = $immune;
                }
                return;
            case EffectKind::PowerNegate:
                if ($prev === null || ($definition->fameChangeExempt && $prev->hasFameChange)) {
                    return;
                }
                $prev->power = 0;
                $prev->active = false;
                return;
            case EffectKind::PowerSelfBonus:
                $bonus = self::bonus($definition->params, $nodes, $live, $pos, $prev, $context);
                if ($owner === null) {
                    $extra += $bonus;
                } else {
                    $owner->power += $bonus;
                }
                return;
            case EffectKind::PowerReference:
                if ($owner !== null && $prev !== null) {
                    $owner->power += min((int) ($definition->params['max'] ?? PHP_INT_MAX), $prev->power);
                }
                return;
            default:
                return;
        }
    }

    /**
     * 書き換えの対象（next: 直後の live の node／all: 全 live の node）のうち、実際に書き換えるもの。
     * - fameChangeExempt の効果は、名声変動を持つ node を書き換えない。
     * - lacksPowerChange の効果（147）は、探査力変動を持たない node だけを書き換える（付加カードを合わせて見る。Q482）。
     * - 対象のカード自身の効果が、この効果の上位互換（supersetOf。R6）なら、対象は止められない（Q394）。付加カードの効果は見ない（Q410 の note）。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     * @return list<array{PowerModNode, bool}> [対象, 上位互換で止められないか]
     */
    private static function rewriteTargets(PowerModEffect $effect, array $nodes, array $live, int $pos): array
    {
        $definition = $effect->definition;
        $range = match ($definition->target()) {
            PowerModTarget::All => array_keys($live),
            PowerModTarget::Next => isset($live[$pos + 1]) ? [$pos + 1] : [],
            default => [],
        };
        $targets = [];
        foreach ($range as $targetPos) {
            $target = $nodes[$live[$targetPos]];
            if ($definition->fameChangeExempt && $target->hasFameChange) {
                continue;
            }
            if (($definition->params['lacksPowerChange'] ?? false) === true && $target->hasPowerChange) {
                continue;
            }
            $targets[] = [$target, self::isSupersetOf($target, $effect->key)];
        }
        return $targets;
    }

    /**
     * この node の本体のカードの探査力変動の効果に、$key のカードの効果の上位互換（supersetOf）があるか。付加カードの効果は見ない。
     */
    private static function isSupersetOf(PowerModNode $node, CardKey $key): bool
    {
        foreach (CardDefinitions::get($node->cardNos[0])->effects ?? [] as $effect) {
            if ($effect->trigger === Trigger::PowerChange && in_array($key, $effect->supersetOf, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * POWER_SELF_BONUS の加算量（018 §4-4）。上限 max は規則の結果に掛ける。
     * 枚数（PREP_COUNT・INDEX_IN_PREP・PREP_COUNT_LE_LEFT_NEIGHBOR）は横向きを数え、所属・種別を見る規則は横向きを数えない。
     * お守りの効果（$pos が null）は、位置に依存する規則を使わない。
     *
     * @param array<string, mixed> $params
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function bonus(array $params, array $nodes, array $live, ?int $pos, ?PowerModNode $prev, PowerModContext $context): int
    {
        $amount = (int) ($params['amount'] ?? 1);
        $rule = (string) ($params['rule'] ?? '');
        $value = match ($rule) {
            'HAS_CARD_IN_PREP' => self::anyLive($nodes, $live, (string) $params['subtype']) ? $amount : 0,
            'HAS_CARD_BEFORE' => $pos !== null && self::anyBefore($nodes, $live, $pos, (string) $params['subtype']) ? $amount : 0,
            'INDEX_IN_PREP' => $pos === null ? 0 : $live[$pos] + 1,
            'PREP_COUNT_LE_LEFT_NEIGHBOR' => $context->leftNeighborCount !== null && count($nodes) <= $context->leftNeighborCount ? $amount : 0,
            'PREV_LACKS_SYMBOL' => $prev === null || !$prev->hasSymbol(Symbol::from((string) $params['symbol'])) ? $amount : 0,
            'PREV_HAS_SYMBOL' => self::prevHasAny($prev, (array) $params['symbols']) ? $amount : 0,
            'COUNT_SYMBOL' => $amount * self::countSymbol($nodes, $live, Symbol::from((string) $params['symbol'])),
            'IS_FIRST_PREPARED' => $pos === 0 ? $amount : 0,
            'HOLDS_CHARM' => $context->charmCardNo !== null ? $amount : 0,
            'PREP_COUNT' => $amount * count($nodes),
            'KIND_COUNT' => $amount * self::kindCount($nodes, $live),
            'ROUND_AT_LEAST' => $context->round >= (int) $params['round'] ? $amount : 0,
            default => 0,
        };
        return isset($params['max']) ? min((int) $params['max'], $value) : $value;
    }

    /**
     * 横向きでない node のうち、種別が $subtype のものがあるか。付加カードの種別も node の種別に入る（Q411。初版の 008 N-4 (a) は改訂版で廃止）。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function anyLive(array $nodes, array $live, string $subtype): bool
    {
        foreach ($live as $i) {
            if (in_array($subtype, $nodes[$i]->subtypes, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function anyBefore(array $nodes, array $live, int $pos, string $subtype): bool
    {
        for ($k = 0; $k < $pos; $k++) {
            if (in_array($subtype, $nodes[$live[$k]]->subtypes, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<mixed> $symbols
     */
    private static function prevHasAny(?PowerModNode $prev, array $symbols): bool
    {
        foreach ($symbols as $symbol) {
            if ($prev !== null && $prev->hasSymbol(Symbol::from((string) $symbol))) {
                return true;
            }
        }
        return false;
    }

    /**
     * 指定のシンボルを持つ（横向きでない）カードの枚数。付加カードのシンボルは付いているカードのシンボルとして数える。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function countSymbol(array $nodes, array $live, Symbol $symbol): int
    {
        return count(array_filter($live, static fn(int $i): bool => $nodes[$i]->hasSymbol($symbol)));
    }

    /**
     * 所属の種類数（横向きでないカード。お守り・未確認帯域は数えない）。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function kindCount(array $nodes, array $live): int
    {
        $kinds = 0;
        foreach (self::KINDS as $symbol) {
            if (self::countSymbol($nodes, $live, $symbol) > 0) {
                $kinds++;
            }
        }
        return $kinds;
    }
}
