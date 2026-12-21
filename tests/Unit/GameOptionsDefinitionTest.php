<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Setup\GameSetup;
use Bga\Games\MinimumJourney\Setup\GameVariant;
use PHPUnit\Framework\TestCase;

/**
 * src/gameoptions.jsonc と src/gameinfos.jsonc の定義が、サーバーの読み方（GameSetup・GameVariant）と合っていること（021 §12。I-49）。
 */
final class GameOptionsDefinitionTest extends TestCase
{
    /**
     * JSONC（// と block コメント付きの JSON）を読む。文字列の中の // は消さない。
     *
     * @return array<mixed>
     */
    private static function readJsonc(string $file): array
    {
        $text = file_get_contents(__DIR__ . '/../../src/' . $file);
        self::assertIsString($text);
        $out = '';
        $length = strlen($text);
        $inString = false;
        for ($i = 0; $i < $length; $i++) {
            $c = $text[$i];
            if ($inString) {
                $out .= $c;
                if ($c === '\\') {
                    $out .= $text[++$i];
                } elseif ($c === '"') {
                    $inString = false;
                }
                continue;
            }
            if ($c === '"') {
                $inString = true;
                $out .= $c;
            } elseif ($c === '/' && ($text[$i + 1] ?? '') === '/') {
                while ($i < $length && $text[$i] !== "\n") {
                    $i++;
                }
                $out .= "\n";
            } elseif ($c === '/' && ($text[$i + 1] ?? '') === '*') {
                $end = strpos($text, '*/', $i + 2);
                self::assertIsInt($end);
                $i = $end + 1;
            } else {
                $out .= $c;
            }
        }
        $data = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function options(): array
    {
        /** @var array<string, array<string, mixed>> $options */
        $options = self::readJsonc('gameoptions.jsonc');
        return $options;
    }

    public function testIdsMatchTheServerConstants(): void
    {
        $options = self::options();
        self::assertSame(['100', '101', '102', '103', '104', '105', '106'], array_map('strval', array_keys($options)));
        self::assertSame(103, GameSetup::OPTION_EXPANSION);
        self::assertSame(104, GameSetup::OPTION_COST10);
        self::assertSame(105, GameSetup::OPTION_CARD_SELECTION);
        self::assertSame(106, GameSetup::OPTION_STRONG_CHARM);
        foreach ([GameSetup::OPTION_EXPANSION, GameSetup::OPTION_COST10, GameSetup::OPTION_CARD_SELECTION, GameSetup::OPTION_STRONG_CHARM] as $id) {
            self::assertArrayHasKey((string) $id, $options);
        }
    }

    public function testNewOptionsHaveValues1And2AndTheExpectedDefaults(): void
    {
        $options = self::options();
        $defaults = ['103' => 1, '104' => 2, '105' => 1, '106' => 1];
        foreach ($defaults as $id => $default) {
            self::assertIsArray($options[$id]['values']);
            self::assertSame(['1', '2'], array_map('strval', array_keys($options[$id]['values'])), "option $id");
            self::assertSame($default, $options[$id]['default'], "option $id");
        }
        // サーバーが読む値の番号（GameVariant）と一致する
        self::assertSame(2, GameVariant::EXPANSION_ABYSS);
        self::assertSame(2, GameVariant::COST10_YES);
        self::assertSame(2, GameVariant::SELECTION_PREFER_ABYSS);
        self::assertSame(2, GameVariant::STRONG_FORTUNE);
        // 既定の値で組んだ 3〜4 人のゲームは STANDARD だけ。103 = 2 の既定の 104・105 は、コスト 10 あり・全部から
        $standard = GameVariant::fromOptions(3, 1, 2, 1, 1);
        self::assertFalse($standard->abyss);
        $abyss = GameVariant::fromOptions(3, 2, 2, 1, 1);
        self::assertTrue($abyss->abyss);
        self::assertTrue($abyss->cost10);
    }

    public function testNamesAndLevels(): void
    {
        $options = self::options();
        self::assertSame('Expansion', $options['103']['name']);
        self::assertSame('major', $options['103']['level']);
        self::assertSame('Cost 10 supply pile (Abyss)', $options['104']['name']);
        self::assertSame('Card selection', $options['105']['name']);
        self::assertSame('Strong Amulet side', $options['106']['name']);
    }

    public function testExistingOptions100To102AreUnchanged(): void
    {
        $options = self::options();
        $expected = [
            '100' => ['Amulet side', ['Safe Voyage Charm', 'Ward Charm'], 1, 'base'],
            '101' => ['Show total Fame during the game', ['No', 'Yes'], 1, 'additional'],
            '102' => ['View your own deck', ['Off', 'On'], 2, 'additional'],
        ];
        foreach ($expected as $id => [$name, $valueNames, $default, $level]) {
            self::assertSame($name, $options[$id]['name']);
            self::assertIsArray($options[$id]['values']);
            self::assertSame(['1', '2'], array_map('strval', array_keys($options[$id]['values'])));
            self::assertSame($valueNames, array_values(array_map(static fn(array $v): string => $v['name'], $options[$id]['values'])));
            self::assertSame($default, $options[$id]['default']);
            self::assertSame($level, $options[$id]['level']);
        }
        self::assertSame(['100', '101', '102'], array_slice(array_map('strval', array_keys($options)), 0, 3));
    }

    public function testDisplayConditions(): void
    {
        $options = self::options();
        self::assertSame([['type' => 'minplayers', 'value' => [2, 3, 4]]], $options['103']['displaycondition']);
        self::assertSame('and', $options['104']['displayconditionoperand']);
        self::assertSame('or', $options['105']['displayconditionoperand']);
        self::assertSame([['type' => 'minplayers', 'value' => [5, 6]]], $options['106']['displaycondition']);
        // 隠れたときの文は 103 だけ（5〜6 人の説明）。104 は STANDARD だけの卓でも隠れるので、5〜6 人向けの文を付けない
        self::assertSame('ABYSS and the Cost 10 supply pile are always used with 5 or 6 players.', $options['103']['notdisplayedmessage']);
        self::assertArrayNotHasKey('notdisplayedmessage', $options['104']);
        self::assertArrayNotHasKey('notdisplayedmessage', $options['105']);
        self::assertArrayNotHasKey('notdisplayedmessage', $options['106']);
    }

    /**
     * 人数の条件（minplayers・maxplayers）の値は、必ず人数の配列で書く（I-81）。
     * 単一の値だと BGA の従来の画面・サーバーが「ちょうどその人数」（==）と読み、選んだ値が開始時に既定値へ戻る。
     */
    public function testPlayerCountConditionsAreAlwaysArrays(): void
    {
        $found = 0;
        foreach (self::options() as $id => $option) {
            /** @var list<array<string, mixed>> $conditions */
            $conditions = $option['displaycondition'] ?? [];
            foreach ($conditions as $condition) {
                if (!in_array($condition['type'], ['minplayers', 'maxplayers'], true)) {
                    continue;
                }
                $found++;
                self::assertIsArray($condition['value'], "option $id: 人数の条件は配列で書く");
                self::assertNotEmpty($condition['value'], "option $id");
            }
        }
        self::assertGreaterThan(0, $found);
    }

    /**
     * 従来の画面の読み方（配列なら「含まれるか」、単一の値なら ==）で、2〜6 人それぞれの表示を評価する。
     * otheroption は 103 = 2（ABYSS を選んだ）と仮定して評価する。
     */
    public function testWhichOptionsAreShownForEachPlayerCount(): void
    {
        $options = self::options();
        $matches = static function (array $condition, int $players, int $expansion): bool {
            $value = $condition['value'];
            switch ($condition['type']) {
                case 'minplayers':
                case 'maxplayers':
                    return is_array($value) ? in_array($players, $value, true) : $players == $value;
                case 'otheroption':
                    $other = $condition['id'] === 103 ? $expansion : null;
                    return is_array($value) ? in_array($other, $value, true) : $other == $value;
                default:
                    self::fail('未対応の条件: ' . $condition['type']);
            }
        };
        $shown = static function (array $option, int $players, int $expansion) use ($matches): bool {
            $results = array_map(static fn(array $c): bool => $matches($c, $players, $expansion), $option['displaycondition'] ?? []);
            if ($results === []) {
                return true;
            }
            return ($option['displayconditionoperand'] ?? 'and') === 'or' ? in_array(true, $results, true) : !in_array(false, $results, true);
        };
        // [人数 => [103 = 1 のとき表示される ID, 103 = 2 のとき表示される ID]]
        $expected = [
            2 => [[103], [103, 104, 105]],
            3 => [[103], [103, 104, 105]],
            4 => [[103], [103, 104, 105]],
            5 => [[105, 106], [105, 106]],
            6 => [[105, 106], [105, 106]],
        ];
        foreach ($expected as $players => [$standard, $abyss]) {
            foreach ([1 => $standard, 2 => $abyss] as $expansion => $ids) {
                $actual = [];
                foreach (['103', '104', '105', '106'] as $id) {
                    if ($shown($options[$id], $players, $expansion)) {
                        $actual[] = (int) $id;
                    }
                }
                self::assertSame($ids, $actual, "$players 人・103 = $expansion");
            }
        }
    }

    public function testTheLobbyTextIsOnlyOnNonDefaultValuesOfTheNewOptions(): void
    {
        // 103〜106 は条件で隠れることがある。隠れたオプションの既定の値の tmdisplay が卓の一覧に出るかは未確認なので、
        // 既定の値には tmdisplay を付けない（021 未確定 No.53）
        $options = self::options();
        $expected = ['103' => 'ABYSS', '104' => 'No Cost 10 supply pile', '105' => 'ABYSS preferred', '106' => 'Fortune Charm'];
        foreach ($expected as $id => $text) {
            self::assertIsArray($options[$id]['values']);
            $default = (string) $options[$id]['default'];
            $other = $default === '1' ? '2' : '1';
            self::assertArrayNotHasKey('tmdisplay', $options[$id]['values'][$default], "option $id");
            self::assertSame($text, $options[$id]['values'][$other]['tmdisplay'], "option $id");
        }
    }

    public function testOnlyTheAbyssValueIsMarkedAsNotForBeginners(): void
    {
        // 公式: nobeginner は、拡張やルールを変える値に付ける。ABYSS を入れる値（103 = 2）だけ
        $flagged = [];
        foreach (self::options() as $id => $option) {
            self::assertIsArray($option['values']);
            foreach ($option['values'] as $valueId => $value) {
                if (($value['nobeginner'] ?? false) === true) {
                    $flagged[] = $id . '=' . $valueId;
                }
            }
        }
        self::assertSame(['103=2'], $flagged);
    }

    public function testTranslatedStringsHaveNoQuotesOrBackslashes(): void
    {
        $strings = [];
        foreach (self::options() as $option) {
            $strings[] = $option['name'];
            if (isset($option['notdisplayedmessage'])) {
                $strings[] = $option['notdisplayedmessage'];
            }
            /** @var array<string, array<string, string>> $values */
            $values = $option['values'];
            foreach ($values as $value) {
                foreach (['name', 'tmdisplay', 'description'] as $key) {
                    if (isset($value[$key])) {
                        $strings[] = $value[$key];
                    }
                }
            }
        }
        self::assertNotEmpty($strings);
        foreach ($strings as $string) {
            self::assertIsString($string);
            self::assertSame(0, preg_match('/[\'"\\\\]/', $string), $string);
        }
    }

    public function testGameinfosPlayersMatchTheSupportedPlayerCounts(): void
    {
        $info = self::readJsonc('gameinfos.jsonc');
        $expected = array_merge([2], GameSetup::SUPPORTED_PLAYER_COUNTS);
        self::assertSame([2, 3, 4, 5, 6], $expected);
        self::assertSame($expected, $info['players']);
        self::assertSame(4, $info['suggest_player_number']);
    }

    public function testTheOptionsSwitchDefaultsToTrue(): void
    {
        // テストの土台（Environment::reset）は毎回 true にするので、宣言上の既定を反射で見る
        $property = new \ReflectionProperty(GameSetup::class, 'abyssOptionsDefined');
        self::assertTrue($property->getDefaultValue());
    }
}
