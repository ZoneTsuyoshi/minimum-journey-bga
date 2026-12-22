<?php

/**
 *------
 * BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
 * MinimumJourney implementation : © <Your name here> <Your email address here>
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.php
 *
 * This is the main file for your game logic.
 *
 * In this PHP file, you are going to defines the rules of the game.
 */

declare(strict_types=1);

namespace Bga\Games\MinimumJourney;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\AiRepository;
use Bga\Games\MinimumJourney\Data\BgaDatabase;
use Bga\Games\MinimumJourney\Data\BoardView;
use Bga\Games\MinimumJourney\Data\CardInfoView;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\ResolveEntryRepository;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Flow\AiOutcome;
use Bga\Games\MinimumJourney\Flow\DrawPileView;
use Bga\Games\MinimumJourney\Flow\DrawResolver;
use Bga\Games\MinimumJourney\Flow\DrawRuleViolation;
use Bga\Games\MinimumJourney\Flow\EffectRuleViolation;
use Bga\Games\MinimumJourney\Flow\ExploreOutputCalculator;
use Bga\Games\MinimumJourney\Flow\ExplorePhase;
use Bga\Games\MinimumJourney\Flow\FameTotals;
use Bga\Games\MinimumJourney\Flow\ExploreRuleViolation;
use Bga\Games\MinimumJourney\Flow\Notification;
use Bga\Games\MinimumJourney\Flow\PlayerCounters;
use Bga\Games\MinimumJourney\Flow\PrepPhase;
use Bga\Games\MinimumJourney\Flow\PrepRuleViolation;
use Bga\Games\MinimumJourney\Flow\ReturnAmuletPhase;
use Bga\Games\MinimumJourney\Flow\ReturnPhase;
use Bga\Games\MinimumJourney\Flow\ReturnStartPhase;
use Bga\Games\MinimumJourney\Flow\RoundFlow;
use Bga\Games\MinimumJourney\Flow\StateId;
use Bga\Games\MinimumJourney\Setup\GameSetup;
use Bga\Games\MinimumJourney\Setup\GameVariant;
use Bga\Games\MinimumJourney\Stats\BgaStatStore;
use Bga\Games\MinimumJourney\Stats\StatsRecorder;
use Bga\Games\MinimumJourney\States\RoundStart;

class Game extends \Bga\GameFramework\Table
{
    public CardRepository $cards;
    public GlobalValues $globalValues;
    public PlayerValues $playerValues;
    public AiRepository $aiRepository;
    private ?bool $aiEnabled = null;
    public ExploreOutputCalculator $outputCalculator;
    public PlayerCounters $playerCounters;
    public PrepPhase $prepPhase;
    public ExplorePhase $explorePhase;
    public ReturnPhase $returnPhase;
    public ReturnStartPhase $returnStartPhase;
    public ReturnAmuletPhase $returnAmuletPhase;
    public DrawResolver $drawResolver;
    public StatsRecorder $stats;

    public function __construct()
    {
        parent::__construct();

        $this->stats = new StatsRecorder(new BgaStatStore($this->bga->tableStats, $this->bga->playerStats));

        $database = new BgaDatabase();
        $this->cards = new CardRepository($database);
        $this->globalValues = new GlobalValues($this->bga->globals);
        $this->aiRepository = new AiRepository($database, fn(): bool => $this->mjIsAiEnabled());
        $this->playerValues = new PlayerValues($database);
        $this->outputCalculator = new ExploreOutputCalculator($this->cards, $this->globalValues, fn(): array => $this->mjSeatOrder());
        $this->playerCounters = new PlayerCounters($this->cards, $this->globalValues, $this->outputCalculator);
        $this->prepPhase = new PrepPhase(
            $this->cards,
            $this->playerValues,
            $this->globalValues,
            fn(int $playerId): string => $this->mjPlayerName($playerId),
            $this->outputCalculator,
        );
        $this->explorePhase = new ExplorePhase(
            $this->cards,
            $this->playerValues,
            $this->globalValues,
            $this->outputCalculator,
            fn(int $playerId): string => $this->mjPlayerName($playerId),
        );
        $this->drawResolver = new DrawResolver(
            $this->cards,
            $this->playerValues,
            $this->globalValues,
            new ResolveEntryRepository($database),
            $this->outputCalculator,
            fn(int $playerId): string => $this->mjPlayerName($playerId),
            fn(): array => $this->mjSeatOrder(),
            null,
            $this->explorePhase->acquirePhase()->effectRunner(),
        );
        $this->returnPhase = new ReturnPhase(
            $this->cards,
            $this->playerValues,
            $this->globalValues,
            fn(int $playerId): string => $this->mjPlayerName($playerId),
            null,
            $this->explorePhase->acquirePhase()->effectRunner(),
        );
        $this->returnAmuletPhase = new ReturnAmuletPhase(
            $this->cards,
            $this->globalValues,
            $this->returnPhase,
            $this->explorePhase->acquirePhase()->effectRunner(),
        );
        $this->returnStartPhase = new ReturnStartPhase(
            $this->cards,
            $this->globalValues,
            $this->explorePhase->acquirePhase()->effectRunner(),
        );
    }

    // ---- 遅れて届いた手番外の操作の受け皿（I-84。006 §1.1・§4.4、009 §9.1） ----
    // 今の状態クラスに無い操作は、フレームワークが Game を探す。どちらにも無いと「… method is not defined in this game」の
    // 予期しない例外になる（2026-12-22 に Studio で、準備の選択の確定と同時に届いた actSelectPrep で発生）。
    // 状態クラスで `#[CheckAction(false)]` を付けた操作は、すべて同じ名前・引数の受け皿をここに置く（tests/Unit/LateActionFallbackTest.php が検査する）。
    // 何もしない（例外・DB の変更・通知なし）。確定済みであることは、その後の開示の通知で本人の画面に出る。

    #[PossibleAction]
    #[CheckAction(false)]
    public function actSelectPrep(string $choice): void
    {
        $this->mjIgnoreLateAction();
    }

    #[PossibleAction]
    #[CheckAction(false)]
    public function actArrangeTop(int $firstId, int $secondId): void
    {
        $this->mjIgnoreLateAction();
    }

    #[PossibleAction]
    #[CheckAction(false)]
    public function actYesNo(bool $yes): void
    {
        $this->mjIgnoreLateAction();
    }

    #[PossibleAction]
    #[CheckAction(false)]
    public function actTopOrBottom(string $position): void
    {
        $this->mjIgnoreLateAction();
    }

    #[PossibleAction]
    #[CheckAction(false)]
    public function actPickFromDeck(int $cardId): void
    {
        $this->mjIgnoreLateAction();
    }

    #[PossibleAction]
    #[CheckAction(false)]
    public function actPickOne(int $cardId): void
    {
        $this->mjIgnoreLateAction();
    }

    #[PossibleAction]
    #[CheckAction(false)]
    public function actDecideReturn(bool $doReturn): void
    {
        $this->mjIgnoreLateAction();
    }

    /** 状態が移った直後に届いた手番外の操作を受け流す（006 §4.4、009 §9.1）。 */
    private function mjIgnoreLateAction(): void
    {
    }

    /** player_id を持たなくても、デッキの一覧の更新の位置を決める「関わる通知」に数えない通知（表示だけの更新） */
    private const DRAW_PILE_NEUTRAL_NOTIFICATIONS = ['countersUpdate'];

    /**
     * 準備フェイズの処理が返した通知を送る（to が null なら全員、そうでなければ本人のみ）。
     *
     * @param list<Notification> $notifications
     */
    public function mjSendNotifications(array $notifications): void
    {
        $this->stats->recordNotifications(
            $notifications,
            $this->globalValues->roundNo(),
            $this->globalValues->isAbyss(),
            $this->globalValues->farthestCost() >= 10,
        );
        $viewable = $notifications !== [] && $this->mjIsDrawPileViewable();
        // デッキの一覧の更新は、人ごとに 1 回、その人に関わる最後の通知の直後に送る（開示の動きの間に一覧が遅れないため。I-85）
        $updateAfter = $viewable ? self::mjLastRelatedIndexes($notifications, $this->mjHumanOrder()) : [];
        foreach ($notifications as $index => $n) {
            if ($n->to === null) {
                $this->bga->notify->all($n->name, $n->message, $n->args);
            } elseif (!AiSeat::isAi($n->to)) {
                // AI は BGA のプレイヤーではないので、個人あての通知は送れない（宛先にしない。020 §5-2）
                $this->bga->notify->player($n->to, $n->name, $n->message, $n->args);
            }
            foreach ($updateAfter as $playerId => $after) {
                if ($after === $index) {
                    $this->mjSendDrawPileUpdateTo($playerId);
                }
            }
        }
        if ($this->mjIsFameShown() && FameTotals::affectedBy($notifications)) {
            $this->mjSendFameUpdate();
        }
        foreach ($updateAfter as $playerId => $after) {
            if ($after === null) {
                $this->mjSendDrawPileUpdateTo($playerId);
            }
        }
    }

    /**
     * 人ごとに、その人に関わる最後の通知の位置を返す。関わる通知が無い人は null（まとまりの最後に送る）。
     * 関わる通知: 本人あて、または全員あて（to が null）で、args の player_id がその人（int にそろえて比べる）か、player_id が無いもの。
     * ただし、山札の一覧に関わらない表示だけの通知（DRAW_PILE_NEUTRAL_NOTIFICATIONS）は、player_id が無くても数えない
     * （準備フェイズの開示は最後に countersUpdate が付くので、数えると全員の更新が最後に回って直らない。I-85）。
     *
     * @param list<Notification> $notifications
     * @param list<int> $humans
     * @return array<int, int|null> プレイヤー ID => 通知の位置
     */
    private static function mjLastRelatedIndexes(array $notifications, array $humans): array
    {
        $last = [];
        foreach ($humans as $playerId) {
            $last[$playerId] = null;
            foreach ($notifications as $index => $n) {
                $related = $n->to === null
                    ? (array_key_exists('player_id', $n->args)
                        ? (int) $n->args['player_id'] === $playerId
                        : !in_array($n->name, self::DRAW_PILE_NEUTRAL_NOTIFICATIONS, true))
                    : $n->to === $playerId;
                if ($related) {
                    $last[$playerId] = $index;
                }
            }
        }
        return $last;
    }

    /**
     * ゲームオプション 102（自分の山札一覧）が有効か（007 §13.1）。
     */
    public function mjIsDrawPileViewable(): bool
    {
        return $this->bga->tableOptions->get(GameSetup::OPTION_VIEW_DRAW_PILE) === 2;
    }

    /**
     * N36 drawPileUpdate: 山札の一覧（カード番号順）を、その山札の持ち主にだけ送る。notify->all は観戦者に届くので使わない。
     * 通知のまとまりごとに、人ごとに 1 回、その人に関わる最後の通知の直後に送る（関わる通知が無ければまとまりの最後。
     * 画面は通知を順に処理し、開示は 1 人ずつ動きつきで見せるので、全員ぶんをまとまりの最後に送ると先に開示された席の一覧が遅れる。I-85、007 §13.1）。
     */
    public function mjSendDrawPileUpdateTo(int $playerId): void
    {
        $this->bga->notify->player($playerId, 'drawPileUpdate', '', ['cards' => DrawPileView::cards($this->cards, $playerId)]);
    }

    /**
     * ゲームオプション 103〜105 と人数から、ABYSS・コスト 10・探査カードの選び方を決める（021 §12-1 の「サーバーの判定」を 1 か所に）。
     * オプションの値がない（まだ定義されていない・古い卓）ときは STANDARD だけ。準備（setupNewGame）が一度だけ呼び、
     * 決めた値はグローバル値（abyss・cost10・card_selection）に書かれるので、以降はそれを読む。
     *
     * @param int $playerCount 人の数（2 人用ルールの AI は数えない）
     */
    public function mjGameOptions(int $playerCount): GameVariant
    {
        if (!GameSetup::$abyssOptionsDefined) {
            // 切り替えが false（定義の読み込み前の動きを確かめるテスト用）の間は、103〜106 を読まない（未確定 No.43）。3〜4 人（2 人 + AI）は STANDARD だけ。
            // 5〜6 人は人数で ABYSS・コスト 10 が決まるので、オプションの値なし（既定の選び方・既定の（強）の面）で ABYSS になる
            return $playerCount >= GameVariant::ALWAYS_ABYSS_FROM
                ? GameVariant::fromOptions($playerCount, null, null, null, null)
                : GameVariant::standard();
        }
        return GameVariant::fromOptions(
            $playerCount,
            $this->mjOptionOrNull(GameSetup::OPTION_EXPANSION),
            $this->mjOptionOrNull(GameSetup::OPTION_COST10),
            $this->mjOptionOrNull(GameSetup::OPTION_CARD_SELECTION),
            $this->mjOptionOrNull(GameSetup::OPTION_STRONG_CHARM),
        );
    }

    /**
     * ゲームオプションの値。**gameoptions.jsonc に定義されていない番号**（I-49 で 103〜106 を定義した。定義が読み込まれる前に作られた卓だけが該当する）を
     * 本物のフレームワークが読んだときの挙動は公式のページに書かれていない【未確認】ので、例外になったら null（値なし）にする。
     */
    private function mjOptionOrNull(int $optionId): ?int
    {
        try {
            return $this->bga->tableOptions->get($optionId);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ゲームオプション 101（名声合計の表示）が有効か（007 §13.1）。
     */
    public function mjIsFameShown(): bool
    {
        return $this->bga->tableOptions->get(GameSetup::OPTION_SHOW_FAME) === 2;
    }

    /**
     * N34 fameUpdate: 現在の名声合計を、卓の各プレイヤーにだけ送る。notify->all は観戦者に届くので使わない（007 §11.3）。
     */
    public function mjSendFameUpdate(): void
    {
        $seatOrder = $this->mjSeatOrder();
        $fame = (new FameTotals($this->cards, $this->globalValues))->totals($seatOrder);
        foreach ($this->mjHumanOrder() as $playerId) {
            $this->bga->notify->player($playerId, 'fameUpdate', '', ['fame' => $fame]);
        }
    }

    /**
     * 準備フェイズの規則違反を、翻訳つきのユーザー向けエラーにする。
     */
    public function mjPrepError(PrepRuleViolation $violation): UserException
    {
        $message = $violation->reason === PrepRuleViolation::EMPTY_DECK
            ? $this->_('You cannot draw because your deck is empty')
            : $this->_('You cannot choose now');
        return new UserException($message);
    }

    /**
     * 探査フェイズの規則違反を、翻訳つきのユーザー向けエラーにする。
     */
    public function mjExploreError(ExploreRuleViolation $violation): UserException
    {
        $message = match ($violation->reason) {
            ExploreRuleViolation::NOT_A_TARGET => $this->_('You cannot explore that card'),
            ExploreRuleViolation::ALREADY_EXPLORED => $this->_('You have already explored this turn'),
            default => $this->_('It is not your turn to explore'),
        };
        return new UserException($message);
    }

    /**
     * ドロー時効果の選択の規則違反を、翻訳つきのユーザー向けエラーにする。
     */
    public function mjDrawError(DrawRuleViolation $violation): UserException
    {
        $message = match ($violation->reason) {
            DrawRuleViolation::INVALID_TARGET => $this->_('You cannot choose that'),
            DrawRuleViolation::ALREADY_DECIDED => $this->_('You have already decided'),
            default => $this->_('You cannot choose now'),
        };
        return new UserException($message);
    }

    /**
     * 効果の選択（状態 27）の規則違反を、翻訳つきのユーザー向けエラーにする。
     */
    public function mjEffectError(EffectRuleViolation $violation): UserException
    {
        $message = match ($violation->reason) {
            EffectRuleViolation::NOT_A_TARGET => $this->_('You cannot choose that'),
            EffectRuleViolation::BAD_COUNT => $this->_('You chose the wrong number of cards'),
            EffectRuleViolation::BAD_DEST => $this->_('You cannot send a card there'),
            default => $this->_('You cannot choose now'),
        };
        return new UserException($message);
    }

    /**
     * 人だけの席順（player_no の昇順）のプレイヤー ID。通知の宛先・アクティブ化・得点の保存など、AI に向けられない所で使う。
     *
     * @return list<int>
     */
    public function mjHumanOrder(): array
    {
        // 公式: loadPlayersBasicInfos() は player_id をキーにした配列（player_no を含む）を返す。型は保証されないので整数にそろえる
        $numbers = [];
        foreach ($this->loadPlayersBasicInfos() as $playerId => $info) {
            $numbers[(int) $playerId] = (int) $info['player_no'];
        }
        asort($numbers);
        return array_keys($numbers);
    }

    /**
     * AI の席があるか。人がちょうど 2 人のときだけ（AiSeat::enabled）。AI の有無の唯一の判定で、playerextra は読まない。
     * 人の数は 1 回のリクエストの中で変わらないので、決まったらそのまま使う（人が 0 人の間は決めない）。
     */
    public function mjIsAiEnabled(): bool
    {
        if ($this->aiEnabled === null) {
            $humans = count($this->mjHumanOrder());
            if ($humans === 0) {
                return false;
            }
            $this->aiEnabled = AiSeat::enabled($humans);
        }
        return $this->aiEnabled;
    }

    /**
     * 席順（AI を含む）のプレイヤー ID。人が 2 人のときは、末尾に AI（AiSeat::ID）が入る（020 §5-2）。
     * 3〜4 人のときは mjHumanOrder() と同じ。
     *
     * @return list<int>
     */
    public function mjSeatOrder(): array
    {
        $order = $this->mjHumanOrder();
        if ($this->mjIsAiEnabled()) {
            $order[] = AiSeat::ID;
        }
        return $order;
    }

    /**
     * 解決の順・探査手番の第 3 条件の基準になるお守りの持ち主（021 §8-1）。（強）があれば（強）の持ち主、なければ 1 枚の持ち主。
     * お守りがなければ null。5A のゲームは（弱）1 枚だけなので、その持ち主。
     */
    public function mjOrderHolder(): ?int
    {
        return $this->cards->orderHolder();
    }

    /**
     * プレイヤー名。AI の ID は player テーブルにいないので、playerextra から引く（BGA 公式: getPlayerNameById を包む）。
     */
    public function mjPlayerName(int $playerId): string
    {
        return AiSeat::isAi($playerId) ? $this->aiRepository->name() : $this->getPlayerNameById($playerId);
    }

    /**
     * アクティブなプレイヤーを変える。AI は BGA のプレイヤーではないのでアクティブにできない（公式）。
     * AI の手番・AI の効果の選択は、GAME 状態の中で解決する（状態 70、DrawResolver・AcquirePhase・ReturnPhase の AI の経路。020 §6-1）ので、
     * ここに AI の ID が来ることはない。来たら、誰もアクティブでないまま黙って止まるより、例外で知らせる。
     */
    public function mjChangeActivePlayer(int $playerId): void
    {
        if (AiSeat::isAi($playerId)) {
            throw new \LogicException('The AI seat cannot be the active player');
        }
        $this->gamestate->changeActivePlayer($playerId);
    }

    /**
     * 多重アクティブにする対象から AI を除く（AI は多重アクティブにできない）。
     *
     * @param list<int> $playerIds
     * @return list<int>
     */
    public function mjHumansOnly(array $playerIds): array
    {
        return AiSeat::humans($playerIds);
    }

    /**
     * Compute and return the current game progression.
     *
     * The number returned must be an integer between 0 and 100.
     *
     * This method is called each time we are in a game state with the "updateGameProgression" property set to true.
     *
     * @return int
     */
    public function getGameProgression()
    {
        // 006 §8。探査山札の消費で測る
        $farthest = $this->cards->count(Zone::ExploreDeck, $this->globalValues->farthestCost());
        $total = 0;
        foreach ($this->globalValues->exploreCosts() as $cost) {
            $total += $this->cards->count(Zone::ExploreDeck, $cost);
        }

        return RoundFlow::progression(
            $this->globalValues->farthestPileInitial(),
            $farthest,
            $this->globalValues->pilesInitialTotal(),
            $total,
        );
    }

    /**
     * Migrate database.
     *
     * You don't have to care about this until your game has been published on BGA. Once your game is on BGA, this
     * method is called everytime the system detects a game running with your old database scheme. In this case, if you
     * change your database scheme, you just have to apply the needed changes in order to update the game database and
     * allow the game to continue to run with your new version.
     *
     * @param int $from_version
     * @return void
     */
    public function upgradeTableDb($from_version)
    {
//       if ($from_version <= 1404301345)
//       {
//            // ! important ! Use `DBPREFIX_<table_name>` for all tables
//
//            $sql = "ALTER TABLE `DBPREFIX_xxxxxxx` ....";
//            $this->applyDbUpgradeToAllDB( $sql );
//       }
//
//       if ($from_version <= 1405061421)
//       {
//            // ! important ! Use `DBPREFIX_<table_name>` for all tables
//
//            $sql = "CREATE TABLE `DBPREFIX_xxxxxxx` ....";
//            $this->applyDbUpgradeToAllDB( $sql );
//       }

        // AI の席を持つテーブル（人が 2 人）は gameinfos の players に 2 を足す I-36 の後にしか作れず、そのテーブルは
        // dbmodel.sql の新しいスキーマ（playerextra あり、resolve_entry.entry_player は符号あり）で作られる。
        // 古いスキーマのテーブルが AI の席を持つことはなく、3〜4 人のテーブルは playerextra に触れないので、ここでは何もしない。
        // I-41b で、席ごとの値を player の追加列から専用の seat_values テーブルに移した（BGA の内部のテーブルのスキーマは変えない）。
        // 移行は書かない: これより前に作られた進行中のテーブルは、seat_values が無いので続けられない（作者は了承済み。021 未確定 No.14）。
        // 公開後にスキーマを変えるときは、ここに `DBPREFIX_` を付けた SQL を applyDbUpgradeToAllDB で足すこと。
    }

    /*
     * Gather all information about current game situation (visible by the current player).
     *
     * The method is called each time the game interface is displayed to a player, i.e.:
     *
     * - when the game starts
     * - when a player refreshes the game page (F5)
     */
    protected function getAllDatas(int $currentPlayerId): array
    {
        // 閲覧者に見せてよい情報だけを返す（山札・探査山札は枚数のみ。007 §8）
        $result = [];

        // BGA が生成したひな形のまま残す（公式 player-score のページ: getAllDatas の各プレイヤーに score を入れる。
        // 公式 getAllDatas の記述: 生成された players の構造を保ち、ゲームの項目を足す）。player の標準の列だけを読む。
        $result["players"] = $this->getCollectionFromDb(
            "SELECT `player_id` AS `id`, `player_score` AS `score` FROM `player`"
        );
        // AI の席（人が 2 人のときだけ。公式: 偽の ID をキーに id・score・color・name を足す。020 §6-7）
        $ai = $this->aiRepository->view();
        if ($ai !== null) {
            $result["players"][AiSeat::ID] = $ai;
            // 直前のダイスの出目（再読み込みで復元する。振っていなければ null）
            $result['ai'] = ['lastRoll' => $this->globalValues->aiLastRoll()];
        }

        $board = (new BoardView($this->cards, $this->globalValues, $this->playerValues, $this->outputCalculator))->build($this->mjSeatOrder());

        // 名声合計は 101 が有効なときだけ、卓のプレイヤーにだけ返す（観戦者には返さない。007 §11.3）
        $seatOrder = $this->mjSeatOrder();
        if ($this->mjIsFameShown() && in_array($currentPlayerId, $seatOrder, true)) {
            $fame = (new FameTotals($this->cards, $this->globalValues))->totals($seatOrder);
            foreach ($fame as $playerId => $total) {
                $board['players'][$playerId]['fame'] = $total;
            }
        }

        // ツールチップ用の静的なカード情報と、ゲームオプション（007 §8.2）
        $result['cardInfo'] = CardInfoView::build(fn(string $text): string => $this->_($text), $this->globalValues->isAbyss());
        $result['options'] = [
            'charmSide' => $this->bga->tableOptions->get(GameSetup::OPTION_CHARM_SIDE),
            'showFame' => $this->bga->tableOptions->get(GameSetup::OPTION_SHOW_FAME),
            'viewDrawPile' => $this->bga->tableOptions->get(GameSetup::OPTION_VIEW_DRAW_PILE),
        ];
        if ($this->globalValues->isAbyss()) {
            // 準備が決めた値（オプションの値ではない。021 §12-1・§16 R-01）。STANDARD のゲームには足さない
            $result['options']['abyss'] = true;
            $result['options']['cost10'] = $this->globalValues->isCost10();
            $result['options']['cardSelection'] = $this->globalValues->cardSelection();
        }

        // 山札の一覧は 102 が有効なとき、卓のプレイヤー本人の分だけ返す（観戦者・他のプレイヤーには返さない。007 §13.1）
        if ($this->mjIsDrawPileViewable() && in_array($currentPlayerId, $seatOrder, true)) {
            $result['myDrawPile'] = DrawPileView::cards($this->cards, $currentPlayerId);
        }

        // ゲーム終了後（状態 99。再読み込み・リプレイ）だけ、全員のデッキ全体の券面を公開する（007 §8.4）
        if ($this->gamestate->getCurrentMainStateId() === StateId::GAME_END) {
            $finalDecks = [];
            $fameTotals = new FameTotals($this->cards, $this->globalValues);
            foreach ($seatOrder as $playerId) {
                $finalDecks[$playerId] = $fameTotals->deckCards($playerId);
            }
            $result['finalDecks'] = $finalDecks;
            // 同点処理の内訳（未確認帯域と各シンボルの枚数。001 §9-3、作者指示 2026-10-19）
            $result['finalSummaries'] = $fameTotals->tieBreakSummaries($seatOrder);
            // 2 人用: 「2 人とも AI に負け」と各人の実際の名声を復元できるようにする（N42 と同じ形。020 §6-7）
            if ($this->mjIsAiEnabled()) {
                $result['aiOutcome'] = AiOutcome::summary(
                    array_map(static fn(array $summary): int => $summary['fame'], $result['finalSummaries']),
                );
            }
        }

        return array_replace_recursive($result, $board);
    }

    /**
     * This method is called only once, when a new game is launched. In this method, you must setup the game
     *  according to the game rules, so that the game is ready to be played.
     */
    protected function setupNewGame($players, $options = [])
    {
        // Set the colors of the players with HTML color code. The default below is red/green/blue/orange/brown. The
        // number of colors defined here must correspond to the maximum number of players allowed for the gams.
        $gameinfos = $this->getGameinfos();
        $default_colors = $gameinfos['player_colors'];

        $query_values = [];
        foreach ($players as $player_id => $player) {
            // Now you can access both $player_id and $player array
            $query_values[] = vsprintf("(%s, '%s', '%s')", [
                $player_id,
                array_shift($default_colors),
                addslashes($player["player_name"]),
            ]);
        }

        // Create players based on generic information.
        // BGA が生成したひな形のまま残す（player テーブルへの登録は公式の手順。席ごとの値は seat_values に持つ）。
        static::DbQuery(
            sprintf(
                "INSERT INTO `player` (`player_id`, `player_color`, `player_name`) VALUES %s",
                implode(",", $query_values)
            )
        );

        $this->reattributeColorsBasedOnPreferences($players, $gameinfos["player_colors"]);
        $this->reloadPlayersBasicInfos();

        // ゲームの準備（001 §3、007 §5.3）。BGA に依存しない部分は GameSetup にある。
        // グローバル値の初期化、カードの作成とシャッフル、列の公開、お守りの面と初期所持者もここで行う。
        // 人が 2 人のときは、末尾に AI の席（playerextra の 1 行）を足した 3 席で 3 人用の準備をする（020 §3-1）
        $seatIds = array_keys($players);
        if (AiSeat::enabled(count($seatIds))) {
            $humanColors = array_map(
                static fn(array $info): string => (string) $info['player_color'],
                array_values($this->loadPlayersBasicInfos()),
            );
            $this->aiRepository->create(AiSeat::NAME, AiSeat::pickColor($gameinfos['player_colors'], $humanColors));
            $seatIds[] = AiSeat::ID;
        }
        // 席ごとの値の行（人の全員と、2 人のときは AI）
        $this->playerValues->createSeats(array_map(static fn(mixed $id): int => (int) $id, $seatIds));
        (new GameSetup($this->cards, $this->globalValues))->run(
            $seatIds,
            $this->bga->tableOptions->get(GameSetup::OPTION_CHARM_SIDE),
            $this->mjGameOptions(count($players)),
        );

        // 統計の初期化（007 §12。定義は stats.jsonc）。ABYSS・コスト 10 は、準備が決めたグローバル値から渡す。
        // （強）のお守りの統計は、準備が（強）を置いたゲームだけ（人数ではなく置かれたカードで決める。記録の条件と同じ。021 §6-8b）
        $amulets = $this->cards->amuletCards();
        $hasStrongAmulet = $amulets !== [] && CardRepository::isStrongAmulet($amulets[0]);
        $this->stats->init(
            AiSeat::enabled(count($players)),
            $this->globalValues->isAbyss(),
            $this->globalValues->isCost10(),
            $hasStrongAmulet,
        );

        // 最初の状態は GAME 状態のラウンド開始（006 §2.1）
        return RoundStart::class;
    }

    /**
     * デバッグ用: 指定した状態へ飛ぶ（Studio の Debug ボタンから）。
     */
    public function debug_goToState(int $state = StateId::PREP_STEP_START)
    {
        $this->gamestate->jumpToState($state);
    }
}
