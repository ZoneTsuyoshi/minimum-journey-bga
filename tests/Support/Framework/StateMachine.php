<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Support\Framework;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\Table;

/**
 * テスト用の BGA 代用品の状態機械（`$this->gamestate`）。本物の状態クラス（src/modules/php/States/*.php）を、
 * 各クラスが宣言している遷移の表に従って動かす。本物の動きを勝手に緩めない:
 *
 * - 宣言されていない遷移名・存在しない状態への遷移は失敗にする。GAME 状態が何も返さなければ「止まった」として失敗にする。
 * - 状態に入ったとき、ACTIVE_PLAYER なら player テーブルにいるアクティブなプレイヤーが必要。MULTIPLE_ACTIVE_PLAYER なら
 *   誰かがアクティブでなければならない。player テーブルにいないプレイヤー（AI）はアクティブにできない。
 * - アクションは #[PossibleAction] が付いたメソッドだけ。#[CheckAction(false)] でなければ、アクティブなプレイヤーだけが呼べる。
 * - 引数は名前で渡し、型・#[StringParam] の enum・#[IntArrayParam] の上限を検査する。`activePlayerId` はアクティブなプレイヤーが入る。
 * - changeActivePlayer は GAME 状態の中だけ。setPlayersMultiactive / setPlayerNonMultiactive は MULTIPLE_ACTIVE_PLAYER の中だけ。
 *
 * 本物との違い（把握している範囲）:
 * - 遷移は本物では setPlayerNonMultiactive の中で入れ子に起きる。ここでは、メソッドが戻ってから行う（呼ぶ側はそのあと何もしない作りなので同じ）。
 * - setPlayersMultiactive に空の配列を渡すと、その場で nextState へ遷移する（本物の動きは記憶による。公式ドキュメントでは確かめられていない）。
 * - 離脱は zombie() で 1 人ずつ呼べる（タイマーは扱わない）。undo、private state は扱わない。
 */
final class StateMachine
{
    /** ゲーム終了（BGA の予約） */
    private const GAME_END = 99;

    /** 遷移の回数の上限（止まらないループの検出） */
    private const MAX_ENTRIES = 200000;

    /** @var array<int, GameState> */
    private array $states = [];

    /** @var array<class-string, int> */
    private array $idByClass = [];

    private ?GameState $current = null;
    private bool $ended = false;
    private ?string $pending = null;

    public ?int $activePlayerId = null;

    /** @var list<int> */
    public array $activePlayers = [];

    /** 状態に入った回数 */
    public int $entries = 0;

    /** @var array<string, int> 状態クラスの短い名前 => 入った回数 */
    public array $entryCounts = [];

    /** @var list<string> 直近に入った状態（失敗の診断用。最大 40） */
    public array $recent = [];

    /** @var (\Closure(GameState): void)|null 状態に入る直前に呼ぶ（onEnteringState の前） */
    public ?\Closure $beforeEnter = null;

    public function __construct(private readonly Table $table)
    {
    }

    /**
     * States/ の全クラスを状態として読む（本物と同じ）。
     */
    public function load(string $dir, string $namespace): void
    {
        foreach (glob($dir . '/*.php') ?: [] as $file) {
            $class = $namespace . '\\' . basename($file, '.php');
            $state = new $class($this->table);
            if (!$state instanceof GameState) {
                throw new \LogicException("$class is not a state");
            }
            $id = $state->frameworkId();
            if (isset($this->states[$id])) {
                throw new \LogicException("duplicate state id $id");
            }
            $this->states[$id] = $state;
            $this->idByClass[$class] = $id;
        }
    }

    /**
     * @return array<int, GameState>
     */
    public function states(): array
    {
        return $this->states;
    }

    public function current(): GameState
    {
        return $this->current ?? throw new \LogicException('the game has not started');
    }

    public function hasEnded(): bool
    {
        return $this->ended;
    }

    public function start(mixed $initial): void
    {
        $this->go($this->resolveFrom(null, $initial));
    }

    // ---- ゲームが呼ぶ gamestate の口 ----

    public function changeActivePlayer(int $playerId): void
    {
        if ($this->current()->frameworkType() !== StateType::GAME) {
            throw new \LogicException('changeActivePlayer is only allowed in a GAME state');
        }
        $this->requirePlayerRow($playerId);
        $this->activePlayerId = $playerId;
    }

    /**
     * @param list<int> $players
     */
    public function setPlayersMultiactive(array $players, string $nextState, bool $exclusive = false): bool
    {
        $this->requireMultiple('setPlayersMultiactive');
        foreach ($players as $playerId) {
            $this->requirePlayerRow($playerId);
        }
        $this->activePlayers = array_values(array_unique($players));
        if ($this->activePlayers === []) {
            $this->requireNoPending();
            $this->pending = $nextState;
            return true;
        }
        return false;
    }

    public function setPlayerNonMultiactive(int $playerId, string $nextState): void
    {
        $this->requireMultiple('setPlayerNonMultiactive');
        $before = $this->activePlayers;
        $this->activePlayers = array_values(array_diff($this->activePlayers, [$playerId]));
        if ($before !== [] && $this->activePlayers === []) {
            $this->requireNoPending();
            $this->pending = $nextState;
        }
    }

    public function getCurrentMainStateId(): int
    {
        return $this->ended ? self::GAME_END : $this->current()->frameworkId();
    }

    public function jumpToState(int $id): void
    {
        throw new \LogicException('jumpToState is not supported in the tests');
    }

    // ---- 人のプレイヤーが呼ぶ口 ----

    /**
     * 現在の状態の getArgs。本物は状態に入るとき・アクションのあとに呼ぶ。ここでは、待っている人が次の操作を選ぶたびに呼ぶ
     * （待ちの状態では必ず操作が選ばれるので、本物と同じだけ呼ばれる）。JSON にできることも確かめる。
     *
     * @return array<string, mixed>
     */
    public function args(): array
    {
        $state = $this->current();
        if ($state->frameworkType() === StateType::GAME || !method_exists($state, 'getArgs')) {
            return [];
        }
        $args = $this->call($state, new \ReflectionMethod($state, 'getArgs'), []);
        json_encode($args, JSON_THROW_ON_ERROR);
        return $args;
    }

    /**
     * アクションを呼ぶ。$playerId がリクエストしたプレイヤー。
     *
     * @param array<string, mixed> $args
     */
    public function act(int $playerId, string $method, array $args = []): void
    {
        if ($this->ended) {
            throw new \LogicException("$method after the game ended");
        }
        $state = $this->current();
        if (!method_exists($state, $method) && method_exists($this->table, $method)) {
            // 本物のフレームワークと同じく、今の状態に無い操作は Game の同名のメソッドを探す（状態が移った直後に届いた手番外の操作の受け皿。I-84）。
            // 状態は変えない（遷移の判定もしない）。
            $fallback = new \ReflectionMethod($this->table, $method);
            if (($fallback->getAttributes(CheckAction::class)[0] ?? null)?->newInstance()->enabled ?? true) {
                throw new \LogicException("$method of the game is not available outside the requester's turn without #[CheckAction(false)]");
            }
            Environment::$currentPlayerId = $playerId;
            $fallback->invokeArgs($this->table, $this->arguments($state, $fallback, $args));
            return;
        }
        $ref = new \ReflectionMethod($state, $method);
        if ($ref->getAttributes(PossibleAction::class) === []) {
            throw new \LogicException("$method is not a possible action of " . $state::class);
        }
        $check = ($ref->getAttributes(CheckAction::class)[0] ?? null)?->newInstance()->enabled ?? true;
        if ($check) {
            $allowed = match ($state->frameworkType()) {
                StateType::ACTIVE_PLAYER => $this->activePlayerId === $playerId,
                StateType::MULTIPLE_ACTIVE_PLAYER => in_array($playerId, $this->activePlayers, true),
                StateType::GAME => false,
            };
            if (!$allowed) {
                throw new \LogicException("player $playerId is not active for $method in " . $state::class);
            }
        }
        Environment::$currentPlayerId = $playerId;
        $next = $this->invoke($state, $ref, $args);
        if ($next !== null) {
            $this->go($next);
        }
    }

    /**
     * 離脱したプレイヤーの zombie を呼ぶ（待っている人（アクティブな人）に対してだけ。本物はタイマー切れ・離脱のときに呼ぶ）。
     */
    public function zombie(int $playerId): void
    {
        $state = $this->current();
        $waiting = match ($state->frameworkType()) {
            StateType::ACTIVE_PLAYER => $this->activePlayerId === $playerId,
            StateType::MULTIPLE_ACTIVE_PLAYER => in_array($playerId, $this->activePlayers, true),
            StateType::GAME => false,
        };
        if (!$waiting) {
            throw new \LogicException("zombie($playerId) was called for a player who is not waiting in " . $state::class);
        }
        Environment::$currentPlayerId = $playerId;
        $next = $this->invoke($state, new \ReflectionMethod($state, 'zombie'), ['playerId' => $playerId]);
        if ($next !== null) {
            $this->go($next);
        }
    }

    // ---- 内部 ----

    private function go(?int $id): void
    {
        while ($id !== null && !$this->ended) {
            $id = $this->enter($id);
        }
    }

    private function enter(int $id): ?int
    {
        if (++$this->entries > self::MAX_ENTRIES) {
            throw new \LogicException('too many state entries: the game does not stop. recent: ' . implode(' > ', $this->recent));
        }
        if ($id === self::GAME_END) {
            $this->ended = true;
            $this->current = null;
            $this->recent[] = 'GAME_END';
            return null;
        }
        $state = $this->states[$id];
        $name = (new \ReflectionClass($state))->getShortName();
        $this->recent[] = $name;
        $this->recent = array_slice($this->recent, -40);
        $this->entryCounts[$name] = ($this->entryCounts[$name] ?? 0) + 1;
        $this->current = $state;
        $this->pending = null;
        $type = $state->frameworkType();
        $this->activePlayers = [];
        if ($this->beforeEnter !== null) {
            ($this->beforeEnter)($state);
        }
        if ($type === StateType::ACTIVE_PLAYER) {
            if ($this->activePlayerId === null) {
                throw new \LogicException("$name needs an active player but there is none");
            }
            $this->requirePlayerRow($this->activePlayerId);
        }
        if ($state->frameworkUpdatesProgression()) {
            $progress = $this->table->getGameProgression();
            if (!is_int($progress) || $progress < 0 || $progress > 100) {
                throw new \LogicException('getGameProgression must return an int in 0..100');
            }
        }

        $next = null;
        if (method_exists($state, 'onEnteringState')) {
            $next = $this->invoke($state, new \ReflectionMethod($state, 'onEnteringState'), []);
        }
        if ($type === StateType::GAME) {
            return $next ?? throw new \LogicException("the GAME state $name returned nothing, so the game stalls");
        }
        if ($next !== null) {
            return $next;
        }
        if ($type === StateType::MULTIPLE_ACTIVE_PLAYER && $this->activePlayers === []) {
            throw new \LogicException("the multiple active player state $name has no active player");
        }
        // getArgs は、待っている人が操作を選ぶとき（args()）に呼ぶ。本物は状態に入ったときとアクションのあとに呼ぶ
        return null;
    }

    /**
     * メソッドを呼び、返り値と保留の遷移から、次の状態の ID を決める（なければ null = その状態に留まる）。
     *
     * @param array<string, mixed> $given
     */
    private function invoke(GameState $state, \ReflectionMethod $ref, array $given): ?int
    {
        $this->pending = null;
        $result = $ref->invokeArgs($state, $this->arguments($state, $ref, $given));
        $pending = $this->pending;
        $this->pending = null;
        if ($pending !== null && $result !== null) {
            throw new \LogicException($state::class . '::' . $ref->getName() . ' both transitioned in the framework and returned a value');
        }
        return $this->resolveFrom($state, $pending ?? $result);
    }

    /**
     * @param array<string, mixed> $given
     */
    private function call(GameState $state, \ReflectionMethod $ref, array $given): mixed
    {
        return $ref->invokeArgs($state, $this->arguments($state, $ref, $given));
    }

    private function resolveFrom(?GameState $from, mixed $result): ?int
    {
        if ($result === null) {
            return null;
        }
        if (is_int($result)) {
            $id = $result;
        } elseif (is_string($result) && class_exists($result)) {
            $id = $this->idByClass[$result] ?? throw new \LogicException("$result is not a state");
        } elseif (is_string($result) && $from !== null) {
            $id = $from->frameworkTransitions()[$result]
                ?? throw new \LogicException($from::class . " has no transition named '$result'");
        } else {
            throw new \LogicException('invalid return value for a state: ' . var_export($result, true));
        }
        if ($id !== self::GAME_END && !isset($this->states[$id])) {
            throw new \LogicException("unknown state id $id");
        }
        return $id;
    }

    /**
     * 引数を名前で解決する。型と属性の制約を検査する。
     *
     * @param array<string, mixed> $given
     * @return list<mixed>
     */
    private function arguments(GameState $state, \ReflectionMethod $ref, array $given): array
    {
        $values = [];
        $names = array_map(static fn(\ReflectionParameter $p): string => $p->getName(), $ref->getParameters());
        foreach (array_keys($given) as $key) {
            // 本物は余分な引数を無視するが、テストの運転役の取り違えに気づけるよう失敗にする
            if (!in_array($key, $names, true)) {
                throw new \LogicException($state::class . '::' . $ref->getName() . ": unexpected argument $key");
            }
        }
        foreach ($ref->getParameters() as $param) {
            $name = $param->getName();
            if (in_array($name, ['activePlayerId', 'active_player_id'], true)) {
                if ($this->activePlayerId === null) {
                    throw new \LogicException("$name is needed but there is no active player");
                }
                $values[] = $this->activePlayerId;
                continue;
            }
            if (!array_key_exists($name, $given)) {
                if ($param->isDefaultValueAvailable()) {
                    $values[] = $param->getDefaultValue();
                    continue;
                }
                throw new \LogicException($state::class . '::' . $ref->getName() . ": missing argument $name");
            }
            $value = $given[$name];
            $this->checkType($ref, $param, $value);
            $values[] = $value;
        }
        return $values;
    }

    private function checkType(\ReflectionMethod $ref, \ReflectionParameter $param, mixed $value): void
    {
        $where = $ref->getDeclaringClass()->getShortName() . '::' . $ref->getName() . '($' . $param->getName() . ')';
        $type = $param->getType();
        if (!$type instanceof \ReflectionNamedType) {
            throw new \LogicException("$where has no simple type");
        }
        if ($value === null) {
            if (!$type->allowsNull()) {
                throw new \LogicException("$where does not accept null");
            }
            return;
        }
        $ok = match ($type->getName()) {
            'int' => is_int($value),
            'string' => is_string($value),
            'bool' => is_bool($value),
            'array' => is_array($value),
            default => false,
        };
        if (!$ok) {
            throw new \LogicException("$where has the wrong type: " . get_debug_type($value));
        }
        $string = ($param->getAttributes(StringParam::class)[0] ?? null)?->newInstance();
        if ($string !== null && $string->enum !== null && !in_array($value, $string->enum, true)) {
            throw new \LogicException("$where is not in the enum");
        }
        $ints = ($param->getAttributes(IntArrayParam::class)[0] ?? null)?->newInstance();
        if ($ints !== null) {
            foreach ((array) $value as $item) {
                if (!is_int($item)) {
                    throw new \LogicException("$where must be a list of integers");
                }
            }
            if ($ints->max !== null && count((array) $value) > $ints->max) {
                throw new \LogicException("$where has more than {$ints->max} items");
            }
        }
    }

    private function requirePlayerRow(int $playerId): void
    {
        if ((int) Environment::db()->value('SELECT COUNT(*) FROM `player` WHERE `player_id` = ' . $playerId) !== 1) {
            throw new \LogicException("player $playerId is not a player of this table (the AI cannot be active)");
        }
    }

    private function requireMultiple(string $method): void
    {
        if ($this->current()->frameworkType() !== StateType::MULTIPLE_ACTIVE_PLAYER) {
            throw new \LogicException("$method is only allowed in a MULTIPLE_ACTIVE_PLAYER state");
        }
    }

    private function requireNoPending(): void
    {
        if ($this->pending !== null) {
            throw new \LogicException('two transitions were requested from one call');
        }
    }
}
