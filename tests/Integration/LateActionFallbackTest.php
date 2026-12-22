<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Integration;

use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Game;
use MinimumJourneyTests\Support\DatabaseTestCase;
use MinimumJourneyTests\Support\Framework\Environment;
use MinimumJourneyTests\Support\Framework\GameRandom;
use MinimumJourneyTests\Support\Framework\QueueEnded;
use MinimumJourneyTests\Support\Schema;

/**
 * 状態が移った直後に届いた手番外の操作は、エラーにせず無視する（I-84。006 §1.1・§4.4、009 §9.1）。
 * 2026-12-22 に Studio で、準備の選択の確定（21 → 22 → 24）と同時に届いた actSelectPrep が
 * 「actSelectPrep method is not defined in this game」の予期しない例外になった。
 */
final class LateActionFallbackTest extends DatabaseTestCase
{
    private const A = 2484001;
    private const B = 2484002;
    private const C = 2484003;

    private Game $game;

    protected function tearDown(): void
    {
        Environment::$db = null;
        Environment::$beforeWrite = null;
        parent::tearDown();
    }

    private function newGame(): void
    {
        $ids = [self::A, self::B, self::C];
        Schema::reset($this->db);
        $this->db->execute('START TRANSACTION');
        GameRandom::seed(11);
        Environment::reset($this->db, [], $ids);
        $game = new Game();
        $game->bga->playerStats->knownPlayers = $ids;
        $game->gamestate->load(dirname(__DIR__, 2) . '/src/modules/php/States', 'Bga\\Games\\MinimumJourney\\States');
        $players = [];
        foreach ($ids as $id) {
            $players[$id] = ['player_name' => 'P' . $id];
        }
        $game->frameworkSetup($players, []);
        $this->game = $game;
        $this->cards = $game->cards;
        $this->globals = $game->globalValues;
        $this->players = $game->playerValues;
        $game->gamestate->beforeEnter = static function ($state): void {
            if ($state->frameworkId() === StateId::EXPLORE_START || $state->frameworkId() === StateId::DRAW_RESOLVE) {
                throw new QueueEnded();
            }
        };
    }

    private function act(int $playerId, string $method, array $args = []): void
    {
        try {
            $this->game->gamestate->act($playerId, $method, $args);
        } catch (QueueEnded) {
        }
    }

    private function stateName(): string
    {
        return (new \ReflectionClass($this->game->gamestate->current()))->getShortName();
    }

    private function confirmAllChoices(): void
    {
        $this->newGame();
        try {
            $this->game->gamestate->start(StateId::PREP_STEP_START);
        } catch (QueueEnded) {
        }
        foreach ([self::A, self::B, self::C] as $id) {
            $this->act($id, 'actSelectPrep', ['choice' => 'stop']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'state' => $this->stateName(),
            'active' => $this->game->gamestate->activePlayers,
            'cards' => $this->db->rows('SELECT * FROM `card` ORDER BY `card_id`'),
            'players' => $this->db->rows('SELECT * FROM `playerextra` ORDER BY 1'),
            'log' => count($this->game->bga->notify->log),
        ];
    }

    public function testActSelectPrepAfterTheChoicesAreConfirmedIsIgnored(): void
    {
        $this->confirmAllChoices();
        self::assertNotSame('PrepChoice', $this->stateName(), '全員が選び終えて、状態が移っている');
        $before = $this->snapshot();
        $choice = $this->players->prepChoice(self::A);
        self::assertSame(PrepChoice::Stop, $choice);

        $this->act(self::A, 'actSelectPrep', ['choice' => 'draw']); // 遅れて届いた「Stop → Draw」

        self::assertSame($before, $this->snapshot(), '状態・DB・通知は変わらない');
        self::assertSame(PrepChoice::Stop, $this->players->prepChoice(self::A));
    }

    public function testEveryOffTurnFallbackDoesNothing(): void
    {
        $this->confirmAllChoices();
        $before = $this->snapshot();
        $calls = [
            ['actSelectPrep', ['choice' => 'draw']],
            ['actArrangeTop', ['firstId' => 1, 'secondId' => 2]],
            ['actYesNo', ['yes' => true]],
            ['actTopOrBottom', ['position' => 'top']],
            ['actPickFromDeck', ['cardId' => 1]],
            ['actPickOne', ['cardId' => 1]],
            ['actDecideReturn', ['doReturn' => true]],
        ];
        foreach ($calls as [$method, $args]) {
            $this->act(self::A, $method, $args);
        }
        self::assertSame($before, $this->snapshot());
    }
}
