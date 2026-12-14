<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

use Bga\GameFramework\StateType;
use MinimumJourneyTests\Support\SeededRandom;

/**
 * 人のプレイヤーの代わりに、「その時点で許される操作」から、種を固定した乱数で選んで、本物の act* を通す。
 * 許される操作は、状態クラスの getArgs（本物がクライアントに送る値）から作る。
 * 選び方に偏りを入れて、ゲームが適度な長さで終わるようにしている（探査は大半を行い、ドローは半々）。
 */
final class RandomHumans
{
    /** @var array<string, int> 呼んだアクションの回数 */
    public array $actionCounts = [];

    /**
     * @param list<int> $humans
     * @param \Closure(int): int $rigSize 準備場の枚数（ドローするかの判断に使う。現実のプレイに近づけて、ゲームが長引かないようにする）
     * @param int $frugalPercent 状態 27 の選択で、カードを動かす量を抑える確率（%）。0 なら抑えない（5B・5C の既存の通しの選び方のまま。乱数の呼び出しも増やさない）。
     *     ABYSS の通しのテスト（I-48）は、無作為に除外・整備すると山札が空になってゲームが終わらなくなるので、この値で「必要な枚数だけ選ぶ」「除外を避ける」ほうへ寄せる
     * @param (\Closure(): int)|null $drawBoost ドローする確率（%）に足す値（既定は null で足さない）。ABYSS の通しのテストは、ラウンドが進んだら大きくして
     *     探査出力が上がるようにする（安いカードを取り尽くしたあと、少ない枚数でストップし続けると、誰も買えずにゲームが終わらなくなる）
     */
    public function __construct(
        private readonly StateMachine $machine,
        private readonly SeededRandom $rng,
        private readonly array $humans,
        private readonly \Closure $rigSize,
        private readonly int $frugalPercent = 0,
        private readonly ?\Closure $drawBoost = null,
    ) {
    }

    /**
     * 1 回の操作を行う（誰かが何かをしないと進まない状態のとき）。
     */
    public function move(): void
    {
        $state = $this->machine->current();
        $name = (new \ReflectionClass($state))->getShortName();
        $args = $this->machine->args();
        if ($state->frameworkType() === StateType::ACTIVE_PLAYER) {
            $active = $this->machine->activePlayerId ?? throw new \LogicException('no active player');
            $this->activeMove($name, $active, $args);
            return;
        }
        $this->multipleMove($name, $args);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function activeMove(string $name, int $p, array $args): void
    {
        switch ($name) {
            case 'PrepChoiceLate':
                $draw = $args['canDraw'] === true && $this->chance($this->drawChance($p));
                $this->act($p, 'actSelectPrepLate', ['choice' => $draw ? 'draw' : 'stop']);
                return;
            case 'CopySourceChoice':
                $ids = $this->ids($args['candidates']);
                if ($ids !== [] && $this->chance(60)) {
                    $this->act($p, 'actChooseCopySource', ['cardId' => $this->pick($ids)]);
                } else {
                    $this->act($p, 'actSkipCopy');
                }
                return;
            case 'WormholeChoice':
                $ids = $this->ids($args['candidates']);
                $this->act($p, 'actWormhole', ['rowCardId' => $ids !== [] && $this->chance(60) ? $this->pick($ids) : 0]);
                return;
            case 'LaserSightChoice':
                $ids = $this->ids($args['candidates']);
                if ($ids === []) {
                    throw new \LogicException('LaserSightChoice was entered without a candidate');
                }
                $this->act($p, 'actChooseLockedCard', ['cardId' => $this->pick($ids)]);
                return;
            case 'ExploreOnExploreChoice':
                $usable = $args['usable'];
                $first = $usable[0];
                if ($this->chance(50)) {
                    $cost = $first['kind'] === 'radar' ? $this->pick($first['deckCosts']) : 0;
                    $this->act($p, 'actUseOnExplore', ['cardId' => $first['cardId'], 'deckCost' => $cost]);
                } else {
                    $this->act($p, 'actSkipOnExplore');
                }
                return;
            case 'ExploreChoose':
                $this->explore($p, $args);
                return;
            case 'AcquireExcludeChoice':
                $this->act($p, 'actExcludePrepCard', ['cardId' => $this->pick($this->ids($args['candidates']))]);
                return;
            case 'FreeAcquireChoice':
                $options = [];
                foreach ($this->ids($args['rowCandidates']) as $id) {
                    $options[] = ['row', $id];
                }
                foreach ($args['deckCandidates'] as $cost) {
                    $options[] = ['deck', $cost];
                }
                if (($args['unknownCandidate'] ?? null) !== null) {
                    $options[] = ['unknown', (int) $args['unknownCandidate']['id']]; // 届くときだけ（STANDARD では常に null）
                }
                [$type, $ref] = $this->pick($options);
                $this->act($p, 'actFreeAcquire', ['type' => $type, 'ref' => $ref]);
                return;
            case 'DeckExcludeChoice':
                $ids = $this->ids($args['_private'][$p]['deckCards']);
                $ids = $this->shuffled($ids);
                $count = $this->rng->__invoke(0, min(2, count($ids)));
                if ($this->frugalPercent > 0 && $this->chance($this->frugalPercent)) {
                    $count = 0;
                }
                $this->act($p, 'actExcludeDeckCards', ['cardIds' => $count === 0 && $this->chance(50) ? null : array_slice($ids, 0, $count)]);
                return;
            case 'AmuletExcludeChoice':
                $ids = $this->ids($args['candidates']);
                $skip = $this->frugalPercent > 0 && $this->chance($this->frugalPercent);
                $this->act($p, 'actExcludePrepCard', ['cardId' => !$skip && $ids !== [] && $this->chance(50) ? $this->pick($ids) : 0]);
                return;
            default:
                throw new \LogicException("no human policy for the active player state $name");
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    private function explore(int $p, array $args): void
    {
        $options = [];
        $costOf = [];
        foreach ($args['rowTargets'] as $target) {
            $options[] = ['row', $target['cardId'], 0];
            $costOf[$target['cardId']] = $target['cost'];
        }
        if ($args['unknownTarget'] !== null) {
            $options[] = ['unknown', $args['unknownTarget']['cardId'], 0];
            // 未確認帯域を取れるときは、ゲームが終わるように多めに取る
            if ($this->chance(40)) {
                $options = [end($options)];
            }
        }
        foreach ($args['deckTargets'] as $target) {
            $options[] = ['deck', 0, $target['cost']];
        }
        if ($options === [] || $this->chance(10)) {
            $this->act($p, 'actPass');
            return;
        }
        // 高いコストのカードを多めに選ぶ（獲得したカードが増え、ゲームが現実的な長さで終わる）
        $best = $options[0];
        foreach ($options as $option) {
            $c = $option[0] === 'deck' ? $option[2] : ($option[0] === 'unknown' ? 10 : ($costOf[$option[1]] ?? 0));
            $bc = $best[0] === 'deck' ? $best[2] : ($best[0] === 'unknown' ? 10 : ($costOf[$best[1]] ?? 0));
            if ($c > $bc) {
                $best = $option;
            }
        }
        [$source, $cardId, $cost] = $this->chance(60) ? $best : $this->pick($options);
        $this->act($p, 'actExplore', ['source' => $source, 'cardId' => $cardId, 'cost' => $cost]);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function multipleMove(string $name, array $args): void
    {
        $active = $this->machine->activePlayers;
        $p = $this->pick($active);
        switch ($name) {
            case 'PrepChoice':
                $canDraw = $args['_private'][$p]['canDraw'] === true;
                $draw = $canDraw && $this->chance($this->drawChance($p));
                $this->act($p, 'actSelectPrep', ['choice' => $draw ? 'draw' : 'stop']);
                // 全員が選び終えるまで、選択は変更できる（まだ選んでいない人が残っているときだけ試す）
                if (count($active) >= 2 && $this->chance(30)) {
                    $change = $canDraw && !$draw;
                    $this->act($p, 'actSelectPrep', ['choice' => $change ? 'draw' : 'stop']);
                }
                return;
            case 'PrepChoiceLateMulti':
                $draw = $args['_private'][$p]['canDraw'] === true && $this->chance($this->drawChance($p));
                $this->act($p, 'actSelectPrepLate', ['choice' => $draw ? 'draw' : 'stop']);
                return;
            case 'DrawSwitchChoice':
            case 'PrepSwitchChoice':
                $this->act($p, 'actDecideSwitch', ['doSwitch' => $args['_private'][$p]['canSwitch'] === true && $this->chance(50)]);
                return;
            case 'ReturnPodDecision':
                $this->act($p, 'actDecideReturn', ['doReturn' => $this->chance(50)]);
                return;
            case 'SimultaneousEffects':
                $this->simultaneous($p, $args['_private'][$p]);
                return;
            case 'EffectChoice':
                $this->effectChoice($p, $args['_private'][$p]);
                return;
            default:
                throw new \LogicException("no human policy for the multiple active player state $name");
        }
    }

    /**
     * 状態 27 の要求（getArgs の _private）から、許される回答を作って本物のアクションを呼ぶ（ABYSS。通しの STANDARD のゲームには出ない）。
     *
     * @param array<string, mixed> $request
     */
    private function effectChoice(int $p, array $request): void
    {
        $ids = $this->ids($request['candidates']);
        switch ($request['type']) {
            case 'pick':
                $count = $this->rng->__invoke($request['min'], min($request['max'], count($ids)));
                if ($this->frugalPercent > 0 && $this->chance($this->frugalPercent)) {
                    $count = min($request['min'], count($ids));
                }
                $this->act($p, 'actEffectPick', ['cardIds' => array_slice($this->shuffled($ids), 0, $count)]);
                return;
            case 'assign':
                // 候補ごとに行けない行き先（noDests）がある。許される行き先の番号から選ぶ
                $destIndexes = [];
                foreach ($request['candidates'] as $candidate) {
                    $allowed = [];
                    $kept = [];
                    foreach ($request['dests'] as $index => $dest) {
                        if (!in_array($dest, $candidate['noDests'] ?? [], true)) {
                            $allowed[] = $index;
                            if ($dest !== 'banish') {
                                $kept[] = $index;
                            }
                        }
                    }
                    // 除外を避ける（避けられる行き先があるときだけ）
                    if ($this->frugalPercent > 0 && $kept !== [] && $this->chance($this->frugalPercent)) {
                        $allowed = $kept;
                    }
                    $destIndexes[] = $this->pick($allowed);
                }
                $this->act($p, 'actEffectAssign', ['cardIds' => $ids, 'destIndexes' => $destIndexes]);
                return;
            case 'order':
                $this->act($p, 'actEffectOrder', ['order' => $this->shuffled($request['items'])]);
                return;
            case 'confirm':
                $this->act($p, 'actEffectConfirm', ['yes' => $this->chance(50)]);
                return;
            default:
                throw new \LogicException('unknown effect request type ' . $request['type']);
        }
    }

    /**
     * @param array<string, mixed> $private
     */
    private function simultaneous(int $p, array $private): void
    {
        $seen = $this->ids($private['seenCards']);
        $candidates = $this->ids($private['candidates']);
        switch ($private['effect']) {
            case 'arrangeTop':
                $seen = $this->shuffled($seen);
                $this->act($p, 'actArrangeTop', ['firstId' => $seen[0], 'secondId' => $seen[1]]);
                return;
            case 'yesNo':
                $this->act($p, 'actYesNo', ['yes' => $this->chance(50)]);
                return;
            case 'topOrBottom':
                $this->act($p, 'actTopOrBottom', ['position' => $this->chance(50) ? 'top' : 'bottom']);
                return;
            case 'pickFromDeck':
                $this->act($p, 'actPickFromDeck', ['cardId' => $this->chance(80) ? $this->pick($candidates) : 0]);
                return;
            case 'pickOne':
                $this->act($p, 'actPickOne', ['cardId' => $this->pick($seen)]);
                return;
            default:
                throw new \LogicException('unknown simultaneous effect ' . $private['effect']);
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    private function act(int $playerId, string $method, array $args = []): void
    {
        if (!in_array($playerId, $this->humans, true)) {
            throw new \LogicException("the policy tried to act as a non-human: $playerId");
        }
        $this->actionCounts[$method] = ($this->actionCounts[$method] ?? 0) + 1;
        $this->machine->act($playerId, $method, $args);
    }

    /**
     * @param list<array<string, mixed>> $views
     * @return list<int>
     */
    private function ids(array $views): array
    {
        return array_map(static fn(array $view): int => $view['id'], $views);
    }

    /**
     * @template T
     * @param list<T> $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        if ($items === []) {
            throw new \LogicException('nothing to pick from');
        }
        return $items[$this->rng->__invoke(0, count($items) - 1)];
    }

    /**
     * @param list<int> $items
     * @return list<int>
     */
    private function shuffled(array $items): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = $this->rng->__invoke(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }
        return $items;
    }

    /** 準備場が小さいうちはよくドローし、大きくなるとストップしやすくなる */
    private function drawChance(int $playerId): int
    {
        $base = match (($this->rigSize)($playerId)) {
            0, 1 => 90,
            2 => 70,
            3 => 45,
            4 => 25,
            default => 10,
        };
        return $this->drawBoost === null ? $base : min(95, $base + ($this->drawBoost)());
    }

    private function chance(int $percent): bool
    {
        return $this->rng->__invoke(1, 100) <= $percent;
    }
}
