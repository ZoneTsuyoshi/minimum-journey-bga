<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\EffectDefinition;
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
 *
 * ABYSS（021 §6-3）: 効果の源に整備場のカード（整備中(探査力変動)。縦・横とも）を加え、優先度 5 の A151 を「他の人の探査力変動による上昇を止める」
 * （効果ごとに、結果が元より大きければ元の値に戻す。下がる・書き換えて下がるのは通す。Q347）として扱う。
 * 「N 枚まで +k」（A137〜A139・A141）は、該当が上限より多いとき、探査出力が最大になる組を自動で選ぶ【暫定。021 未確定 No.5】。
 */
final class PowerMod
{
    /** 探査力変動を適用する優先度（大きい方が先。5 は 5A では何もしない） */
    private const PRIORITIES = [5, 4, 3, 2, 1];

    /** 所属の種類数（KIND_COUNT）が数える 6 種（お守り・未確認帯域は数えない。Q805。深淵はコスト 10 を入れないゲームでは 0 枚） */
    private const KINDS = [
        Symbol::Earth,
        Symbol::SolarSystem,
        Symbol::MilkyWay,
        Symbol::VirgoCluster,
        Symbol::Laniakea,
        Symbol::Abyss,
    ];

    /** 「N 枚まで +k」の組（C(n, k)）を試す数の上限（EffectOrder の 720 通りと同じ） */
    private const MAX_COMBINATIONS = 720;

    private function __construct()
    {
    }

    /**
     * 準備場のカードごとの探査力と、お守りの探査力変動（探査力変動を反映した値。半減の前）。
     *
     * @param list<PrepCardInput> $cards 準備した順（横向きは末尾。裏向きは含めない）
     * @param int $round ラウンド数（157 の「2 ラウンド目以降」）
     * @param int|null $charmCardNo 自分が保持しているお守りのカード番号（typeId。保持していなければ null。144 と 157・A155 が使う）
     * @param int|null $leftNeighborCount 左隣のプレイヤーの準備場の枚数（125。不明なら null で 125 は加算しない）
     * @param list<int> $dockCardNos 自分の整備場のカード番号（整備した順。縦・横とも。整備中(探査力変動) の効果と A118 の枚数に使う）
     * @param bool $risesSuppressed 他の人の整備場に、探査力変動による上昇を止める効果（A151）があるか
     */
    public static function apply(
        array $cards,
        int $round,
        ?int $charmCardNo = null,
        ?int $leftNeighborCount = null,
        array $dockCardNos = [],
        bool $risesSuppressed = false,
    ): PowerModResult {
        $context = new PowerModContext($round, $charmCardNo, $leftNeighborCount, count($dockCardNos), $risesSuppressed);
        $nodes = self::nodes($cards);
        $live = self::live($nodes);
        [$plain, $sensitive] = self::collect($nodes, $live, $charmCardNo, $dockCardNos);

        $exceeded = false;
        $orders = self::decideOrders($cards, $context, $plain, $sensitive, $exceeded);
        $choices = self::decideBoosts($cards, $nodes, $live, $context, $plain, $sensitive, $orders, $exceeded);
        if ($choices !== []) {
            // 「N 枚まで」の選び方が変わると、書き換え・参照の順の最善も変わりうるので、選び直す
            $context = $context->withBoostChoices($choices);
            $orders = self::decideOrders($cards, $context, $plain, $sensitive, $exceeded);
        }

        $result = self::run($cards, $context, $plain, $sensitive, $orders);
        return $exceeded ? new PowerModResult($result->powers, $result->extra, true) : $result;
    }

    /**
     * 順に依存しうる効果が 2 つ以上ある組を、高い方から貪欲に決める（後の組は辞書順の既定で評価する。018 §6-3）。
     *
     * @param list<PrepCardInput> $cards
     * @param array<int, list<PowerModEffect>> $plain
     * @param array<int, list<PowerModEffect>> $sensitive
     * @return array<int, list<PowerModEffect>>
     */
    private static function decideOrders(array $cards, PowerModContext $context, array $plain, array $sensitive, bool &$exceeded): array
    {
        $orders = [];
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
        return $orders;
    }

    /**
     * 「N 枚まで +k」の効果で、該当が上限より多いものの対象を、探査出力が最大になる組に決める（辞書順の最初の最大。021 未確定 No.5 の暫定案）。
     * 効果は辞書順に 1 つずつ決め、後の効果は先頭から N 枚で評価する。
     *
     * @param list<PrepCardInput> $cards
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     * @param array<int, list<PowerModEffect>> $plain
     * @param array<int, list<PowerModEffect>> $sensitive
     * @param array<int, list<PowerModEffect>> $orders
     * @return array<string, list<int>> 効果の uid => 対象の live の位置
     */
    private static function decideBoosts(array $cards, array $nodes, array $live, PowerModContext $context, array $plain, array $sensitive, array $orders, bool &$exceeded): array
    {
        $choices = [];
        foreach (self::PRIORITIES as $priority) {
            foreach ($plain[$priority] ?? [] as $effect) {
                if ($effect->definition->kind !== EffectKind::PowerBoostFilter) {
                    continue;
                }
                $candidates = self::boostCandidates($effect->definition, $nodes, $live);
                $limit = self::boostLimit($effect->definition, count($candidates));
                if (count($candidates) <= $limit) {
                    continue;
                }
                if (self::binomial(count($candidates), $limit) > self::MAX_COMBINATIONS) {
                    $exceeded = true;
                    continue;
                }
                $bestCombo = null;
                $bestTotal = null;
                foreach (self::combinations($candidates, $limit) as $combo) {
                    $trial = [...$choices, $effect->uid() => $combo];
                    $total = self::run($cards, $context->withBoostChoices($trial), $plain, $sensitive, $orders)->total();
                    if ($bestTotal === null || $total > $bestTotal) {
                        $bestTotal = $total;
                        $bestCombo = $combo;
                    }
                }
                if ($bestCombo !== null) {
                    $choices[$effect->uid()] = $bestCombo;
                }
            }
        }
        return $choices;
    }

    private static function binomial(int $n, int $k): int
    {
        $k = min($k, $n - $k);
        $result = 1;
        for ($i = 1; $i <= $k; $i++) {
            $result = intdiv($result * ($n - $k + $i), $i);
        }
        return $result;
    }

    /**
     * @param list<int> $items
     * @return \Generator<int, list<int>> 辞書順
     */
    private static function combinations(array $items, int $k): \Generator
    {
        if ($k <= 0) {
            yield [];
            return;
        }
        $count = count($items);
        for ($i = 0; $i <= $count - $k; $i++) {
            foreach (self::combinations(array_slice($items, $i + 1), $k - 1) as $tail) {
                yield [$items[$i], ...$tail];
            }
        }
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
                // 整備中(探査力変動) も [探査力変動] を持つ（カードの発動条件の印。A141 の「[探査力変動]を持つ」・Q079）【暫定】
                $hasPowerChange = $hasPowerChange
                    || $effect->trigger === Trigger::PowerChange
                    || ($effect->trigger === Trigger::Docked && $effect->dockedInner === Trigger::PowerChange);
                $hasFameChange = $hasFameChange || $effect->trigger === Trigger::FameChange;
            }
        }
        return new PowerModNode($input, $cardNos, $symbols, $subtypes, $fame, $hasPowerChange, $hasFameChange, $power, !$input->sideways);
    }

    /**
     * 優先度ごとに、live の node・整備場のカード・お守りの探査力変動の効果を、辞書順（出所 → 準備場の位置 → 効果の添字。018 §6-3）に集める。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     * @param list<int> $dockCardNos
     * @return array{array<int, list<PowerModEffect>>, array<int, list<PowerModEffect>>} [順に依存しない効果, 順に依存しうる効果]
     */
    private static function collect(array $nodes, array $live, ?int $charmCardNo, array $dockCardNos = []): array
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
        // 整備場のカード（縦・横とも働く。016 No.12）。整備中(探査力変動) の効果だけ
        foreach ($dockCardNos as $dockPos => $dockCardNo) {
            $definition = CardDefinitions::get(sprintf('%03d', $dockCardNo));
            $key = CardKey::tryFromTypeId($dockCardNo);
            foreach ($definition->effects ?? [] as $index => $effect) {
                if ($effect->trigger === Trigger::Docked && $effect->dockedInner === Trigger::PowerChange && $key !== null) {
                    $all[] = new PowerModEffect($effect, $key, null, PowerModEffect::SOURCE_DOCK, $dockPos * 100 + $index);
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
     * 効果を 1 つ適用する。他の人の整備場に A151 があるときは、この効果で探査力が上がった node（と準備場の外の加算）を元の値に戻す（Q347）。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function applyEffect(PowerModEffect $effect, array $nodes, array $live, PowerModContext $context, int &$extra): void
    {
        if (!$context->risesSuppressed) {
            self::applyEffectRaw($effect, $nodes, $live, $context, $extra);
            return;
        }
        $before = array_map(static fn(PowerModNode $n): int => $n->power, $nodes);
        $beforeExtra = $extra;
        self::applyEffectRaw($effect, $nodes, $live, $context, $extra);
        foreach ($nodes as $i => $node) {
            if ($node->power > $before[$i]) {
                $node->power = $before[$i];
            }
        }
        if ($extra > $beforeExtra) {
            $extra = $beforeExtra;
        }
    }

    /**
     * 効果を 1 つ適用する。持ち主の node の探査力変動が発動していない（active でない）ときは働かない。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     */
    private static function applyEffectRaw(PowerModEffect $effect, array $nodes, array $live, PowerModContext $context, int &$extra): void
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
                $higherOf = ($definition->params['mode'] ?? null) === 'higher_of';
                foreach (self::rewriteTargets($effect, $nodes, $live, $pos) as [$target, $immune]) {
                    if ($higherOf) {
                        // A144: 探査力と名声の高い方。対象の探査力変動は止めない（A144 の文に無い）
                        $target->power = max($target->power, $target->fame);
                        continue;
                    }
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
            case EffectKind::AmuletPower:
                // A112: お守りの探査力 +1。お守りは 1 人 1 枚なので、持っていれば 1 回だけ（Q887）。準備場の外の加算
                if ($context->charmCardNo !== null) {
                    $extra += (int) ($definition->params['amount'] ?? 1);
                }
                return;
            case EffectKind::PowerBoostFilter:
                $limit = self::boostLimit($definition, count($live));
                $candidates = self::boostCandidates($definition, $nodes, $live);
                $chosen = $context->boostChoices[$effect->uid()] ?? array_slice($candidates, 0, $limit);
                foreach ($chosen as $targetPos) {
                    $nodes[$live[$targetPos]]->power += (int) ($definition->params['amount'] ?? 1);
                }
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
            $targets[] = [$target, self::isSupersetOf($target, $effect)];
        }
        return $targets;
    }

    /**
     * この node の本体のカードの探査力変動の効果に、$source の効果の上位互換（supersetOf）があるか。付加カードの効果は見ない。
     * A144（higher_of。名声の方が高ければ名声にする）は、止める書き換え（121）の上位互換（Q513）。定義の supersetOf に頼らず、効果の形で判定する。
     */
    private static function isSupersetOf(PowerModNode $node, PowerModEffect $source): bool
    {
        foreach (CardDefinitions::get($node->cardNos[0])->effects ?? [] as $effect) {
            if ($effect->trigger !== Trigger::PowerChange) {
                continue;
            }
            if (in_array($source->key, $effect->supersetOf, true)) {
                return true;
            }
            $isHigherOf = $effect->kind === EffectKind::PowerRewrite && ($effect->params['mode'] ?? null) === 'higher_of';
            if ($isHigherOf && $source->definition->stopsPowerChange()) {
                return true;
            }
        }
        return false;
    }

    /**
     * 「N 枚まで +k」（POWER_BOOST_FILTER）の対象になりうる live の位置（準備場の並び。横向きは含まない）。
     * filter: `symbol`（所属）・`trigger`（power-change／fame-change を持つ）。一体の 1 枚（付加カード）は 1 枚（Q410）。
     *
     * @param list<PowerModNode> $nodes
     * @param list<int> $live
     * @return list<int>
     */
    private static function boostCandidates(EffectDefinition $definition, array $nodes, array $live): array
    {
        $filter = (array) ($definition->params['filter'] ?? []);
        $candidates = [];
        foreach ($live as $pos => $i) {
            $node = $nodes[$i];
            $match = true;
            if (isset($filter['symbol'])) {
                $match = $match && $node->hasSymbol(Symbol::from((string) $filter['symbol']));
            }
            if (isset($filter['trigger'])) {
                $match = $match && match ((string) $filter['trigger']) {
                    Trigger::PowerChange->value => $node->hasPowerChange,
                    Trigger::FameChange->value => $node->hasFameChange,
                    default => false,
                };
            }
            if ($match) {
                $candidates[] = $pos;
            }
        }
        return $candidates;
    }

    private static function boostLimit(EffectDefinition $definition, int $default): int
    {
        return isset($definition->params['max']) ? (int) $definition->params['max'] : $default;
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
            'DOCK_COUNT' => $amount * $context->dockCount,
            // A155: 準備場の（横向きでない）symbol が max 枚以下なら amount。max は上限でなく条件のしきい値（Q383）
            'SYMBOL_AT_MOST' => self::countSymbol($nodes, $live, Symbol::from((string) $params['symbol'])) <= (int) $params['max'] ? $amount : 0,
            // A155: 別々の条件の合計（Q383）
            'SUM_OF' => array_sum(array_map(
                static fn($part): int => self::bonus((array) $part, $nodes, $live, $pos, $prev, $context),
                (array) $params['parts'],
            )),
            default => 0,
        };
        if (!isset($params['max']) || $rule === 'SYMBOL_AT_MOST') {
            return $value;
        }
        // max は数か、準備枚数（A140。横向きを含む）
        $max = $params['max'] === 'PREP_COUNT' ? count($nodes) : (int) $params['max'];
        return min($max, $value);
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
