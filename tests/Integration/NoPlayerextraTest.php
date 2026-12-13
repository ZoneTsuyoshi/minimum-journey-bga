<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\ResolveEntryRepository;
use Bga\Games\MinimumJourney\Flow\DrawResolver;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\PrepPhase;
use Bga\Games\MinimumJourney\Flow\ReturnPhase;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use MinimumJourneyTests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 3 人・4 人のテーブルは playerextra に一切触れない（このデプロイより前に作られた進行中のテーブルには playerextra が無い。
 * 仕様書 020 I-30）。playerextra を DROP した状態で、準備・ドロー時の解決・探査・帰還・最終得点と盤面が従来どおり動くこと。
 */
final class NoPlayerextraTest extends DatabaseTestCase
{
    private const PLAYER_IDS = [2310001, 2310002, 2310003, 2310004];

    /**
     * @return iterable<string, array{int}>
     */
    public static function playerCounts(): iterable
    {
        yield '3 players' => [3];
        yield '4 players' => [4];
    }

    #[DataProvider('playerCounts')]
    public function testWholeRoundRunsWithoutThePlayerextraTable(int $count): void
    {
        $ids = array_slice(self::PLAYER_IDS, 0, $count);
        $this->addPlayers($ids);
        (new GameSetup($this->cards, $this->globals, $this->rand))->run($ids, null);
        $this->db->execute('DROP TABLE `playerextra`');
        $this->globals->setRoundNo(1);

        $name = static fn(int $id): string => 'P' . $id;
        $calculator = new ExploreOutputCalculator($this->cards, $this->globals, fn(): array => $ids);
        $prep = new PrepPhase($this->cards, $this->players, $this->globals, $name, $calculator);
        $resolver = new DrawResolver(
            $this->cards,
            $this->players,
            $this->globals,
            new ResolveEntryRepository($this->db),
            $calculator,
            $name,
            fn(): array => $ids,
        );
        $explore = new ExplorePhase($this->cards, $this->players, $this->globals, $calculator, $name);
        $return = new ReturnPhase($this->cards, $this->players, $this->globals, $name);
        $view = new BoardView($this->cards, $this->globals, $this->players, $calculator);

        // 準備: 先頭の 2 人がドロー、残りはストップ
        $this->players->resetRoundValues();
        $prep->begin($ids);
        $selectors = $this->globals->prepSelectors();
        self::assertSame($ids, $selectors);
        foreach ($selectors as $i => $id) {
            $prep->select($id, $i < 2 ? PrepChoice::Draw : PrepChoice::Stop);
        }
        self::assertSame(array_fill_keys($ids, true), $this->players->prepChosenMap());
        $revealed = $prep->reveal($ids);
        self::assertSame('resolve', $revealed->transition);

        // ドロー時の解決
        $resolver->enqueue($revealed->drawn);
        for ($i = 0; $i < 20; $i++) {
            if ($resolver->advance()->transition === 'done') {
                break;
            }
        }

        self::assertSame($ids, array_keys($view->build($ids)['players']));

        // 探査: 1 手番（パス）
        $explore->start($ids);
        $turn = $explore->beginTurn();
        self::assertNotNull($turn->playerId);
        $explore->pass($turn->playerId);

        // 帰還と最終得点
        $return->moveCharmStep($ids);
        $return->shuffle($ids);
        $return->refill($ids);
        $final = $return->finalScoring($ids);
        self::assertSame($ids, array_keys($final->scores));
        $this->players->clearPrepChoices();
        $this->players->resetRoundValues();
        self::assertSame(array_fill_keys($ids, false), $this->players->prepFinishedMap());
    }
}
