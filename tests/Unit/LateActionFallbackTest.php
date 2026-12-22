<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\MinimumJourney\Game;
use PHPUnit\Framework\TestCase;

/**
 * 手番外から受け付ける操作（`#[CheckAction(false)]`）の「遅れて届いたときの受け皿」の検査（I-84。006 §1.1・§4.4）。
 * 状態が移った直後に届いた操作は、今の状態クラスに無ければフレームワークが Game.php を探し、そこにも無いと
 * 「… method is not defined in this game」の予期しない例外になる（2026-12-22 に Studio で発生）。
 * 今後 `#[CheckAction(false)]` の操作を足したときに、受け皿の足し忘れを防ぐ。
 */
final class LateActionFallbackTest extends TestCase
{
    /**
     * @return array<string, array{class-string, string}>
     */
    public static function offTurnActions(): array
    {
        $cases = [];
        foreach (glob(__DIR__ . '/../../src/modules/php/States/*.php') ?: [] as $file) {
            $class = 'Bga\\Games\\MinimumJourney\\States\\' . basename($file, '.php');
            foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class || $method->getAttributes(PossibleAction::class) === []) {
                    continue;
                }
                $check = $method->getAttributes(CheckAction::class)[0] ?? null;
                if ($check !== null && !$check->newInstance()->enabled) {
                    $cases[$class . '::' . $method->getName()] = [$class, $method->getName()];
                }
            }
        }
        return $cases;
    }

    public function testThereAreOffTurnActions(): void
    {
        self::assertNotSame([], self::offTurnActions(), '手番外の操作が 1 つも見つからない（検査の対象が空）');
    }

    /**
     * @param class-string $class
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('offTurnActions')]
    public function testGameHasAFallbackWithTheSameSignature(string $class, string $name): void
    {
        $game = new \ReflectionClass(Game::class);
        self::assertTrue($game->hasMethod($name), "Game に受け皿 $name が無い（$class の手番外の操作）");
        $fallback = $game->getMethod($name);
        self::assertTrue($fallback->isPublic());
        $check = $fallback->getAttributes(CheckAction::class)[0] ?? null;
        self::assertNotNull($check, "Game::$name に #[CheckAction(false)] が無い");
        self::assertFalse($check->newInstance()->enabled);

        $original = new \ReflectionMethod($class, $name);
        $expected = array_map(static fn(\ReflectionParameter $p): array => [$p->getName(), (string) $p->getType()], $original->getParameters());
        $actual = array_map(static fn(\ReflectionParameter $p): array => [$p->getName(), (string) $p->getType()], $fallback->getParameters());
        self::assertSame($expected, $actual, "Game::$name の引数の名前と型が $class と違う");
    }
}
