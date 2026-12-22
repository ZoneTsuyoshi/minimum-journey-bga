# 006: 状態遷移

| 項目 | 内容 |
| --- | --- |
| ステータス | Draft |
| 対応タスク | T-006 |
| 作成日 | 2026-10-14 |
| 関連仕様書 | 001（ゲームルール）、002（カードデータ）、003（BGA アーキテクチャ）、009（UI・アセット）、010（ドロー時効果の優先度）、011（探査力変動効果の適用順） |

> **改訂版（段階 5A 以降）の注記（2026-12-13、I-28）**: 改訂版との差分は [018](018-revised-engine.md)（§11 が状態遷移・データモデル・通知、§8 がフェイズ別の変更）が示し、ルールは [016](016-revised-rules.md)・カードは [017](017-revised-card-data.md) を正とする。この文書は初版の記録として残し、本文は書き換えない（018 §14）。食い違うときは、新しい 016・017・018 が優先する。

## 目的

BGA のゲームはサーバー側の状態機械で進行する。この仕様書は、MINIMUM JOURNEY の各状態について「誰がアクティブか」「どのアクションを受け付けるか」「クライアントへ何を渡すか」「どこへ遷移するか」を定義する。後続のデータモデル・通知（T-007）、カード効果（T-008）、実装は、この仕様書の状態 ID・状態クラス名・アクション名を土台にする。

## スコープ

- 対象: 状態の一覧と遷移、準備フェイズの同時選択と「全員が選ぶまで変更可能」の実現方法、ドロー時効果の解決の状態設計、探査フェイズ・帰還フェイズの状態設計、zombie の既定行動、ゲーム進行度の式、状態ごとの非公開情報の方針、テスト観点
- 対象外: ルールそのもの（001・010・011 が正）、カード効果の内部実装（T-008）、DB スキーマ・通知の詳細一覧（T-007）、画面の見た目（009 / T-009）。擬似コードは示すが実コードは書かない

## 記法

- **【確認】** は BGA 公式ドキュメント（`https://en.doc.boardgamearena.com/` 配下）で確認した事実。URL を添える。ページは WebFetch（本文を要約して返すツール）で取得した要約を介した確認で、メソッドの細かい挙動は Studio での実機確認を前提とする。
- **【提案】** は本仕様書の設計案。公式ドキュメントでは確認していない。
- **【未確認】** は確認を試みたが公式ドキュメントから判断できなかった事項（「未確定事項 A」に集約）。
- ルールの根拠は `001 §N`、`010 §N（D2 などの作者回答番号）`、`002 No.N` の形式で示す。
- 「P0〜P6、P2a、6b」は 010 の優先度と手順番号。

確認に使った BGA 公式ページ（調査日 2026-10-14）:

| 略称 | URL |
| --- | --- |
| StateDir | https://en.doc.boardgamearena.com/State_classes:_State_directory |
| StatesInc | https://en.doc.boardgamearena.com/Your_game_state_machine:_states.inc.php |
| GamePhp | https://en.doc.boardgamearena.com/Main_game_logic:_Game.php |
| Zombie | https://en.doc.boardgamearena.com/Zombie_Mode |

## 仕様

### 1. BGA の仕組みの確認結果

#### 1.1 【確認】した事実

| No. | 事実 | 出典 |
| --- | --- | --- |
| B1 | 状態クラスは `Bga\GameFramework\States\GameState` を継承し、コンストラクタで `id`・`type` を必須、`name`・`description`・`descriptionMyTurn`・`transitions`・`updateGameProgression`・`initialPrivate` を任意で渡す。`type` は `StateType::ACTIVE_PLAYER` / `MULTIPLE_ACTIVE_PLAYER` / `PRIVATE` / `GAME` | StateDir |
| B2 | 状態 ID は正の整数で一意。**1 と 99 は予約**（1 = 初期状態、99 = ゲーム終了）。本番稼働後に ID を変えると進行中のゲームの挙動が不定になる | StateDir、StatesInc |
| B3 | 遷移は `onEnteringState` やアクションの**戻り値**で表す。遷移名（文字列）、状態クラス名（`NextState::class`）、状態 ID（int）のいずれかを返せる。`setupNewGame` も初期状態のクラスを返す | StateDir |
| B4 | アクションは `act` で始まる public メソッドに `#[PossibleAction]` を付ける。呼び出し時にアクティブかどうかの `checkAction` が自動で行われ、`#[CheckAction(false)]` で無効にできる。非アクティブなプレイヤーに追加で許可したい場合は `checkPossibleAction()`（「アクティブでないプレイヤーにも追加のアクションを許可するための検証」） | StateDir、GamePhp |
| B5 | `getArgs()` は配列を返す。`_private` キーにプレイヤー ID ごとの値を入れると、その本人だけが `args._private` で受け取れる。`'active'` キーで「アクティブな全員に」も指定できるが、**`'active'` 形式とプレイヤー ID 形式は併用できない**（複数人に別々の private args を送るならプレイヤー ID 形式）。args は**アクションより先に呼ばれ、args 内で DB を変更してはならない** | StateDir、StatesInc |
| B6 | `MULTIPLE_ACTIVE_PLAYER` では、アクティブにするのは状態の途中（`onEnteringState`）。`setAllPlayersMultiactive()`、`setPlayersMultiactive($players, $nextState, $bExclusive=false)`（空配列なら即 `$nextState` へ遷移）、`setPlayerNonMultiactive($playerId, $nextState)`（**最後の 1 人が非アクティブになると `$nextState` へ自動遷移**）、`setAllPlayersNonMultiactive($nextState)`。`getActivePlayerList()`、`isPlayerActive()` | StatesInc、GamePhp |
| B7 | `setPlayersMultiactive` で非アクティブだったプレイヤーを再びアクティブにできる（`bExclusive=false` なら他のアクティブを保つ） | GamePhp |
| B8 | private parallel states: マスター状態は `MULTIPLE_ACTIVE_PLAYER` で `initialPrivate` を持つ。`initializePrivateStateForAllActivePlayers()`、`nextPrivateState($playerId, $transition)`、`nextPrivateStateForAllActivePlayers($transition)`。private 状態内の遷移は private 状態の階層内かマスターへ。private 状態から出すには `setPlayerNonMultiactive()` と `unsetPrivateState()` を併用。private 状態では ACTIVE_PLAYER 型は使えない。private 状態の args にはプレイヤー ID が渡る | StateDir、StatesInc、GamePhp |
| B9 | 全ての（GAME 以外の）状態クラスに `zombie(int $playerId)` が必要。`getCurrentPlayerId()` は使えず `$playerId` を使う。zombie でゲームを早期終了させてはならない。複数アクティブ状態では zombie プレイヤーを非ブロッキング状態（`setPlayerNonMultiactive`）にする | StateDir、Zombie |
| B10 | `updateGameProgression: true` の状態に入るたびに `getGameProgression()`（0〜100）が呼ばれる。進行度は離脱時の ELO 計算に使われる | StateDir、GamePhp |
| B11 | 公開通知（`notify->all`）に非公開データを入れてはならない。本人だけに送るには `_private`（通知の引数内）か `notify->player()` | GamePhp |
| B12 | 乱数は `bga_rand(min, max)` / `random_int()`。`rand()`・`mt_rand()`・`array_rand()`・SQL の `RAND()` は避ける | GamePhp |
| B13 | 今の状態クラスに無い操作は、フレームワークが `Game.php` の同名のメソッドを探す（どの状態でも受け付ける操作を定義できる）。どちらにも無いと予期しない例外「`… method is not defined in this game`」になる（HTTP 500。画面に「The server reported an error.」、クライアントに unhandled promise rejection）。状態クラスのメソッドには `#[PossibleAction]` を付け、`Game` は受け皿の操作を持てる。`#[CheckAction(false)]` は手番外の人から受け付ける操作にだけ付け、参加・脱落・権限・今の状態の規則は自前で検査する。Studio で 2026-12-22 に実際に起きた（5 人の卓で、準備の選択の確定と同時に届いた `actSelectPrep`）。受け皿は I-84 で `Game.php` に足した（§4.4） | https://doc.studio.boardgamearena.com/framework-documentation/back-end/game-state-classes/ 、https://doc.studio.boardgamearena.com/framework-documentation/back-end/main-game-logic/actions/ |

#### 1.2 【未確認】のまま設計に影響する点

| No. | 事項 | 設計上の扱い |
| --- | --- | --- |
| U1 | `setPlayerNonMultiactive` 済みの（非アクティブな）プレイヤーのアクションを、状態クラス方式で `#[CheckAction(false)]` と `checkPossibleAction()` により受け付けた場合の、フレームワーク側の拒否条件（状態が変わった後の呼び出し時の挙動を含む） | 準備選択の変更に使う（§4）。**確認済み（I-84）**: 非アクティブな人の操作は `#[CheckAction(false)]` で受け付けられる（Studio の通しの確認で動作）。状態が変わった後に届いた操作は、今の状態クラスに無ければ `Game.php` を探し、どちらにも無いと予期しない例外になる（B13。2026-12-22 に Studio で発生）。対策として、`#[CheckAction(false)]` の操作と同名の何もしない受け皿を `Game.php` に置いた（§4.4） |
| U2 | 複数アクティブ状態で、選び終えてもアクティブのまま待つプレイヤーの持ち時間が、待っている間も減るか | §4 の比較材料。減ると仮定して設計する |
| U3 | 同一テーブルへのリクエストが直列化されるか（最後の 1 人の選択と他プレイヤーの変更が同時に届いたとき） | サーバーが先に処理した方を有効とし、後続は状態チェックで弾く（§4.4）。**確認済み（I-84）**: 遅れた `actSelectPrep` が、最後の 1 人の確定（21 → 22 → 24）の後に処理された（直列化され、先着順に処理される）。後続は受け皿が受け流す（§4.4） |
| U4 | private 状態に入った後、`initialPrivate` から別の private 状態へ `nextPrivateState` で飛ばせるか、private 状態の `onEnteringState` の戻り値で遷移できるか | private parallel states を採用しない推奨のため影響は小さい（§5.3） |
| U5 | クラス方式で終了状態（ID 99）へ遷移する書き方（`return 99;` で足りるか） | §2 では「99 へ遷移」と書く。実装時に Hearts チュートリアル（https://en.doc.boardgamearena.com/Tutorial_hearts ）で確認**確認済み（I-04）**: State_classes: State directory（https://en.doc.boardgamearena.com/State_classes:_State_directory ）に「`return 99;`（int。文字列は不可）またはクラス名」で遷移できると明記。 |
| U6 | GAME 状態を連鎖させたときの 1 リクエスト内の再帰上限 | 本設計の GAME 連鎖は最長でも十数段。実機で確認 |
| U7 | クライアント状態（サーバーを進めない選択状態）の JS API 名 | 探査の確認ステップ（009 §9.2）に使う。T-009 で確認 |

### 2. 状態の一覧

状態 ID は 10 刻みのブロックで割り当てる（1・99 は予約のため避ける。B2）。状態は **26 個**（GAME 13、ACTIVE_PLAYER 10、MULTIPLE_ACTIVE_PLAYER 3）。private parallel states は採用しない（§5.3）。

**共通の約束**

- クラス名は `Bga\Games\minimumjourney\States\<クラス名>`（名前空間の大文字小文字は 003 の U1 に従う）。
- 全ての GAME 以外の状態に `zombie()` を実装する（§7）。
- 「args」の【公開】は全員、【本人】は `_private[プレイヤー ID]`。
- 遷移は戻り値（遷移名）で書く。表の「→」は `transitions` に登録する遷移名と先の状態。
- 永続データ（`prep_choice`、`resolve_level` など）の保存先・名前は T-007 で決める。この表では論理名で書く。

#### 2.1 ゲーム開始・ラウンド開始

| ID | クラス名 | 種別 | 説明 | アクティブ | アクション | args | 遷移 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| （setupNewGame） | — | — | 状態ではない初期化。4/3 人の判定、初期デッキ配布とシャッフル、3 人なら各探査山札からランダムに 2 枚を伏せて除外（001 §3）、探査場の列の公開（4 人 4/3/2/2、3 人 3/3/2/2）、未確認帯域を置く、お守りの面（ゲームオプション）と初期所持者（ランダム）の決定。初期所持者が厄除けでも獲得時効果は発動しない（001 Q-4） | — | — | — | 初期状態として `RoundStart` を返す |
| 10 | `RoundStart` | GAME | ラウンド番号を +1。ラウンド単位のデータを初期化（全員の `prep_finished=false`、`prep_choice=null`、`next_choice_records` の消去、`resolve_*`、`explore_*`）。`updateGameProgression: true` | なし | なし | — | `toPrep` → 20 `PrepStepStart` |

#### 2.2 準備フェイズ

| ID | クラス名 | 種別 | 説明 | アクティブ | アクション（引数） | args | 遷移 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 20 | `PrepStepStart` | GAME | 準備選択 1 回分の開始。(1) 054 の強制ドロー記録があれば、全員の `prep_finished` を解除し（N38、準備終了の打ち消し）、山札のあるプレイヤーを「ドロー確定」、山札 0 枚を「ストップ確定」にする。(2) 記録がなければ選択者 = `prep_finished=false` の全員とし、各選択者を分類: 028 →「ドロー確定」、029 →「ストップ確定」、山札 0 枚 →「ストップ確定」（E1）、それ以外 →「要選択」。049 の持ち主（記録あり）で 054 が無く山札があれば「後選び」。(3) 確定済みの選択を `prep_choice` に書く。(4) 記録（028・029・049・054）を消費する | なし | なし | — | `needChoice`（要選択かつ後選びでないプレイヤーがいる）→ 21 `PrepChoice`。それ以外で後選びがいれば `skipToLock` → 22 `PrepLock`。どちらもなければ `skipToLock` → 22 |
| 21 | `PrepChoice` | MULTIPLE_ACTIVE_PLAYER | ドロー／ストップの同時・秘密選択（§4）。`onEnteringState` で「要選択」のプレイヤーだけを `setPlayersMultiactive` する | 要選択のプレイヤー（選び終えた人は非アクティブになる。§4.3） | `actSelectPrep(string $choice)`：`'draw'` / `'stop'`。初回は選択を記録して `setPlayerNonMultiactive`、2 回目以降は全員が選び終わるまでの変更（`#[CheckAction(false)]` で自前検証） | 【公開】`selectors`（この回の選択者）、`chosen`（選択済みのプレイヤー ID 配列。内容は含めない）、`forced`（028・029・山札 0 枚などで選択不要のプレイヤー ID と理由）。【本人】`myChoice`（`null`/`'draw'`/`'stop'`）、`canDraw`（山札が 1 枚以上か） | `allChosen`（最後の 1 人が選んだとき自動）→ 22 `PrepLock` |
| 22 | `PrepLock` | GAME | 選択の確定。「後選び」を除く全員の選択を固定する。後選びがいなければそのまま 24 へ。後選びがいる場合は、固定した全員の選択（ドロー／ストップ）を**公開通知**する（049 の開示後の選択。D9）。山札 0 枚のプレイヤーのストップ確定はここで通知してよい（公開情報） | なし | なし | — | `lateChoice` → 23 `PrepChoiceLate`、`reveal` → 24 `PrepReveal` |
| 23 | `PrepChoiceLate` | ACTIVE_PLAYER | 049 時間停止装置の持ち主が、他プレイヤーの選択の開示後にドロー／ストップを選ぶ。**押した時点で確定**（009 §9.1、D9）。選べる選択肢が 1 つだけなら状態に入らない（`PrepStepStart` で確定済み） | 049 の持ち主 1 人 | `actSelectPrepLate(string $choice)`：`'draw'` / `'stop'` | 【公開】`revealedChoices`（他プレイヤーの選択）、`canDraw`。持ち主本人にだけ意味があるが秘密情報はない | `chosen` → 24 `PrepReveal` |
| 24 | `PrepReveal` | GAME | 選択開示と分岐（001 §5 ②③）。(1) 全員の選択を公開。(2) ドローしたプレイヤーが山札の上から 1 枚を表向きで準備場に置く。(3) ストップしたプレイヤー（この回に初めてストップした人）の `prep_finished=true` を設定。ドローが 1 人以上なら、ストップした各プレイヤー（山札があれば）は山札の上から 1 枚を**裏向きの別置き場**へ引く（準備したカードではない。全員ストップの回は誰も引かない）。(4) 分岐: ドロー 0 人 → ③-1、ドロー 1 人 → ③-3（そのカードを横向きにする）、2 人以上 → ③-2。(5) ③-2 では 010 §6.1 の手順 1〜3 の準備（引かれたカード D の確定）を行い、解決キューを作る | なし | なし | — | `allStop` / `soloDraw` → 40 `ExploreStart`、`resolve` → 30 `DrawResolve` |

#### 2.3 ドロー時効果の解決（010 §6）

| ID | クラス名 | 種別 | 説明 | アクティブ | アクション（引数） | args | 遷移 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 30 | `DrawResolve` | GAME | 解決エンジン。永続カーソル `resolve_level` を持ち、レベルを P0 → P1 → P2 → P2a → 6b → P3 → P4 → P5-順番 → P5-同時 → P6 → 最終確定の順に進める（§5.2）。自動処理できるレベルは状態を出ずに実行し、プレイヤーの選択が要るレベルで下の割り込み状態へ遷移する。割り込み状態は終了時にここへ戻る | なし | なし | — | `pod` → 31、`copy` → 32、`wormhole` → 33、`laser` → 34、`simul` → 35、`done` → 20 `PrepStepStart` |
| 31 | `ReturnPodDecision` | MULTIPLE_ACTIVE_PLAYER | P2。043 の対象（043 の持ち主以外で、この回にカードを引いた全員）が、自分の引いたカードを山札へ戻すかを同時・非公開に決める（H8） | 対象全員 | `actDecideReturn(bool $doReturn)`（押した時点で確定） | 【公開】`targets`（決める人の ID）、`decided`（決定済みの ID。内容なし）。【本人】`myCard`（自分の引いたカード ID。公開済み情報）、`myDecision` | `allDecided` → 30 |
| 32 | `CopySourceChoice` | ACTIVE_PLAYER | 6b。有効な 008 の持ち主が、その時点の探査場の列から[太陽系]または[天の川銀河]を持つカードを 1 枚選ぶ（K1）。046 の付加カードとして引かれた 008 も同じ。008 は 1 枚だけ存在するので常に 1 人 | 008 の持ち主 | `actChooseCopySource(int $cardId)` | 【公開】`candidates`（列のカード ID）。対象が 0 枚なら状態に入らない | `chosen` → 30 |
| 33 | `WormholeChoice` | ACTIVE_PLAYER | P4。036 の持ち主の山札の上のカードを表にして**公開**し、列の同コストのカードと入れ替えるかを選ぶ（入れ替えない場合も山札へ戻してシャッフルする。001 Q-28） | 036 の持ち主 | `actWormhole(int $rowCardId)`（`0` = 入れ替えない） | 【公開】`revealedCard`、`candidates`（列の同じ探査コストのカード ID）。同コストの列カードが 0 枚なら入れ替え不可（シャッフルのみ自動） | `done` → 30、`acquire` → 44（入れ替えで山札に入った列のカードに【獲得時】効果があるとき。2.6） |
| 34 | `LaserSightChoice` | ACTIVE_PLAYER | P5-順番。007（または 007 をコピーした 008）の持ち主が、036 の入れ替え後の列から 1 枚選ぶ。[未確認帯域]は選べない。選んだカードは、このラウンド中、他プレイヤーが獲得できない（探査中効果として保持。002 No.27） | 007 の持ち主（同優先度が複数なら D4 の順に 1 人ずつ。現行カードでは常に最大 1 人） | `actChooseLockedCard(int $cardId)` | 【公開】`candidates`（列のカード ID。056 を除く） | `done` → 30 |
| 35 | `SimultaneousEffects` | MULTIPLE_ACTIVE_PLAYER | P5-同時。自分にしか影響しない選択付き効果（005・009・010・014・020・035・050・052、および 008 がコピーした同種の効果）を、該当する全員が同時に解決する。各プレイヤーの「効果の種類と選択肢」を `_private` args で渡し、アクションは効果の種類で分ける（§5.3） | 選択が要る効果を持つプレイヤーのみ | `actArrangeTop(int $firstId, int $secondId)`（005。先に渡した方が一番上）、`actYesNo(bool $yes)`（009・014）、`actTopOrBottom(string $position)`（010。`'top'` / `'bottom'`）、`actPickFromDeck(int $cardId)`（020・035・050。`0` = 置かない）、`actPickOne(int $cardId)`（052） | 【公開】`pending`（未完了のプレイヤー ID と効果カード ID。何をするかは効果カードから分かる公開情報）。【本人】`effect`（種類）、`seenCards`（山札から見たカード ID 配列。005・010・052）、`candidates`（020・035・050 の山札内の候補）、`prevCard`（009 の直前のカード） | `allDone` → 30 |

#### 2.4 探査フェイズ

| ID | クラス名 | 種別 | 説明 | アクティブ | アクション（引数） | args | 遷移 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 40 | `ExploreStart` | GAME | 探査出力の決定（011 §6 の手順で全員分を計算し、1 度だけ確定。以後再計算しない。A2）、探査手番の決定（001 §6-2。枚数 → 探査出力 → お守りからの時計回り距離）、順序を永続化。出力・順序を公開通知 | なし | なし | — | `start` → 41 |
| 41 | `ExploreTurnStart` | GAME | 次の探査手番のプレイヤーを決める（`changeActivePlayer`）。全員終わっていれば帰還へ。そのプレイヤーの準備場（表向き・横向きでない）に使用可能な【探査時】効果（011・013）があれば 42 へ。なければ 43 へ | なし | なし | — | `onExplore` → 42、`choose` → 43、`allDone` → 50 `ReturnAmulet` |
| 42 | `ExploreOnExploreChoice` | ACTIVE_PLAYER | 探査時効果（011・013）の使用。プレイヤーが選んだ順に 1 つずつ（任意効果）。使い切るか「終了」で 43 へ | 手番のプレイヤー | `actUseOnExplore(int $cardId, int $deckCost)`（クライアントでは 011 の山札を探査山札のクリックで選び、確定ボタンで送る。011 は `$deckCost` = 加える山札のコスト 2/4/6/8、013 は `0`）、`actSkipOnExplore()` | 【公開】`usable`（使える効果カード ID と、011 の選べる山札コスト） | `again` → 42（残りの効果があれば）、`done` → 43 |
| 43 | `ExploreChoose` | ACTIVE_PLAYER | 探査対象の選択（009 §9.2）。サーバーが実効コスト（探査中効果・007 のロック・025/026 の制限を反映）を計算し、探査できる対象と**パス可否**を args で送る。探査できる対象が 1 つもなければ**状態に入らず自動パス**（ログに出す）。追加探査（012）のときは同じ状態を `additional=true` で再入場する。確認ステップ（選ぶ → [Explore]）はクライアント状態で行い、サーバーには確定時の 1 アクションだけが届く | 手番のプレイヤー | `actExplore(string $source, int $cardId, int $cost)`：`source` = `'row'`（`cardId` = カード ID）/ `'unknown'`（未確認帯域。`cardId` = そのカード ID）/ `'deck'`（`cost` = 山札のコスト）。使わない方は `0`。`actPass()` | 【公開】`output`（探査出力）、`rowTargets`（探査できる列のカード ID と実効コスト）、`unknownTarget`（探査できるか・実効コスト）、`deckTargets`（探査できる山札のコストと実効コスト。枚数 0 の山札は除く）、`additional`、`exploredCostSum`、`canPass`、`lockedCard`（007 のロック） | `acquired` → 44 `AcquireDispatch`、`passed` → 48 `ExploreTurnEnd` |
| 44 | `AcquireDispatch` | GAME | 獲得時効果の解決（獲得の都度ただちに。001 Q-17）。獲得したカードを獲得エリアへ置き、終了条件を判定（未確認帯域の獲得、コスト 8 の探査山札が 0 枚）。【獲得時】を持つカードで分岐: 004 → 45、034 → 46、055 → 47、040 → 帰還フェイズで山札の上に置く記録を残す（探査フェイズでの獲得のみ。自動）。連鎖（034 で獲得したカードの獲得時効果）はここへ戻って再処理。全て終わったら、012（有効かつ追加探査可能）なら 43 を `additional` で再入場、そうでなければ 48 | なし | なし | — | `exclude` → 45、`freeAcquire` → 46、`blackHole` → 47、`additional` → 43、`done` → 48、`resume` → 30（探査フェイズ以外から来たとき。2.6） |
| 45 | `AcquireExcludeChoice` | ACTIVE_PLAYER | 004 コロニーキャンプ：自分の準備場の表向きのカード（横向き含む）から**1 枚を選んで除外**（必須。対象なしなら状態に入らない。002 No.25）。除外しても探査出力は変わらない（A2） | 獲得したプレイヤー | `actExcludePrepCard(int $cardId)` | 【公開】`candidates`（準備場の表向き・横向きのカード ID。裏向きの別置き場のカードと 046 の付加カードは含まない。046 は本体のみ） | `done` → 44 |
| 46 | `FreeAcquireChoice` | ACTIVE_PLAYER | 034 粉塵バキューマ：探査場（列、探査山札の上、未確認帯域）の[太陽系]または[天の川銀河]のみを持つカードを 1 枚選び、**無料で獲得**（必須。002 No.41・61）。裏向きの探査山札の上も対象。候補にできる探査山札の上は**コスト 2 とコスト 4 の山札の 2 つだけ**（コスト 2 の山札は全 15 枚が[太陽系]のみ、コスト 4 の山札は全 15 枚が[天の川銀河]のみ。コスト 6・8 の山札の上は条件を満たさない。002 §4）。このため、選んだ山札の上のカードが条件に合わないことは起こらず、山札の上を見る必要も、選び直しもない（未確定事項 No.7 の回答） | 獲得したプレイヤー | `actFreeAcquire(string $type, int $ref)`（`'row'`（`ref` = カード ID）/ `'deck'`（`ref` = 山札のコスト）） | 【公開】`rowCandidates`、`deckCandidates`（山札のコスト。コスト 2 とコスト 4 の山札のうち、1 枚以上残っているもの。上のカードの中身は送らない） | `acquired` → 44 |
| 47 | `DeckExcludeChoice` | ACTIVE_PLAYER | 055 ブラックホール発生機：自分のデッキからカードを**最大 2 枚**選んで除外（0 枚可）。お守りは対象外。候補は、山札・準備場（横向き含む）・このラウンドの獲得カードに加えて、ストップ時に引いた裏向きのカード（別置き場）も含む（未確定事項 No.11 の回答「自分のデッキは山札も準備場も含むため」）。山札の内容を確認して選べる（002 No.19）。055 は「デッキ」を参照する効果なので、解決中は本人にデッキ全体（山札・準備場・獲得カード・別置き場の裏向きカード）の券面を見せる（未確定事項 No.13 の回答） | 獲得したプレイヤー | `actExcludeDeckCards(array $cardIds)`（カード ID の配列。0〜2 件） | 【本人】`deckCards`（選べるカード ID。山札・準備場・獲得カード・別置き場の裏向きカード。山札と別置き場の分も含め、券面は本人だけに見せる。003 §4。デッキを参照する効果の解決中の例外として、本人にだけ ID と券面を送る（007 参照）。未確定事項 No.13） | `done` → 44 |
| 48 | `ExploreTurnEnd` | GAME | その手番を終了し、手番インデックスを進める。探査力に関係する一時データ（013 の使用済み、手番中のみの値）を消す | なし | なし | — | `next` → 41 |

#### 2.5 帰還フェイズ・ゲーム終了

| ID | クラス名 | 種別 | 説明 | アクティブ | アクション（引数） | args | 遷移 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 50 | `ReturnAmulet` | GAME | 帰還フェイズ①。探査出力が最小のプレイヤー（同点は探査手番が遅い方。001 §7-1）に所有権を移す（出力は探査手番決定に使った最終値。Q-20）。面が厄除け（058）なら新所有者の獲得時効果へ（所有者が変わらなくても発動。FAQ 10）。準備場の表向きのカードが 0 枚なら状態に入らず次へ | なし | なし | — | `exclude` → 51、`next` → 52 |
| 51 | `AmuletExcludeChoice` | ACTIVE_PLAYER | 058 厄除けのお守り：新所有者が自分の準備場の表向きのカード（横向き含む）から**最大 1 枚**を除外（0 枚可。Q-21）。裏向きの別置き場のカードは対象外（Q-5・Q-32） | 新所有者 | `actExcludePrepCard(int $cardId)`（`0` = 除外しない） | 【公開】`candidates` | `done` → 52 |
| 52 | `ReturnShuffle` | GAME | 帰還フェイズ②。各プレイヤーの準備場（046 の付加カードは別カードとして）、獲得カード、裏向きの別置き場、山札をまとめてシャッフル（`bga_rand` 系）。040 を探査フェイズで獲得していれば、シャッフル後に山札の上へ置く。枚数だけを通知 | なし | なし | — | `next` → 53 |
| 53 | `ReturnRefill` | GAME | 帰還フェイズ③④。補充の前に各列を左に詰め（スロット番号の振り直し。`rowCompacted`。作者の指示 2026-11-18「広範囲レーダーで列が伸びたあと、1番右のカード以外をとると、列に穴ができる状態になる。ラウンド終了時に左詰めして欲しい。」）、列を規定枚数まで補充（山札が足りなければあるだけ。Q-24）。コスト 8 の探査山札が 0 枚になったら終了フラグを立てる。`updateGameProgression: true`。終了フラグがあれば 60、なければ 10 | なし | なし | — | `nextRound` → 10 `RoundStart`、`end` → 60 `FinalScoring` |
| 60 | `FinalScoring` | GAME | 名声計算（名声変動を反映、お守り所持者 +1。001 §9-2）、同点処理（未確認帯域の獲得 → ラニアケア少 → 乙女座少 → 天の川少 → 太陽系少。§9-3）。`playerScore` に名声、`playerScoreAux` に同点処理の値を保存。統計を確定 | なし | なし | — | `gameEnd` → 99（予約。U5） |

#### 2.6 実装との対応（I-04〜I-11 で確定した点）

実装（`src/modules/php/States/`、状態は 26 個）で決めた細部と、上の表に足した点をまとめる。作者の確定事項は変えていない。

- **状態 ID**: 定数は `src/modules/php/Flow/StateId.php` に置く（`ROUND_START = 10` から `FINAL_SCORING = 60`、`GAME_END = 99`）。BGA は `States/` の中の全クラスを状態として読むため、この定数クラスは `States/` に置かない。
- **遷移の表し方**: `transitions` の行き先は、状態クラス名ではなく**状態 ID（int）**（`StateId::DRAW_RESOLVE` など）で書く（B3）。
- **追加した遷移**: 36 の入れ替えで山札に入った列のカードに【獲得時】効果があるとき、探査フェイズ以外でも 44 を使う（008 N-1）。
  - `33 -acquire→ 44`: `WormholeChoice` が、獲得時効果の解決待ち（`acquire_queue`。007 §4.2）があれば `'acquire'` を返す。なければ従来どおり `'done'` → 30。
  - `44 -resume→ 30`: `AcquireDispatch` は待ちが空になったとき、グローバル値 `phase` が探査（`explore`）でなければ `'resume'` を返して 30 へ戻る。探査フェイズなら従来どおり `additional` / `done`（012 の再入場と 48）。
- **アクションの引数**: BGA の呼び出しは `null` を渡せないため、省略可能な値は `0` で表す。`ACTIVE_PLAYER` 状態のアクションには、フレームワークが `int $activePlayerId` を渡す（下表では省略）。
- **アクション名と引数の形**（上の表を実装に合わせた。判定は `Flow/` の純粋なクラスに置き、状態クラスは入出力に専念する）:

| 状態 | アクション |
| --- | --- |
| 21 | `actSelectPrep(string $choice)`（`#[CheckAction(false)]`。案 B。確定後に届いたものは `Game.php` の受け皿が受け流す） |
| 23 | `actSelectPrepLate(string $choice)` |
| 31 | `actDecideReturn(bool $doReturn)`（`#[CheckAction(false)]`。決定後に届いたものは `Game.php` の受け皿が受け流す） |
| 32 | `actChooseCopySource(int $cardId)` |
| 33 | `actWormhole(int $rowCardId)`（`0` = 入れ替えない） |
| 34 | `actChooseLockedCard(int $cardId)` |
| 35 | `actArrangeTop(int $firstId, int $secondId)`、`actYesNo(bool $yes)`、`actTopOrBottom(string $position)`、`actPickFromDeck(int $cardId)`、`actPickOne(int $cardId)`（いずれも `#[CheckAction(false)]`。状態が移った後に届いたものは `Game.php` の受け皿が受け流す） |
| 42 | `actUseOnExplore(int $cardId, int $deckCost)`、`actSkipOnExplore()` |
| 43 | `actExplore(string $source, int $cardId, int $cost)`、`actPass()` |
| 45 | `actExcludePrepCard(int $cardId)` |
| 46 | `actFreeAcquire(string $type, int $ref)` |
| 47 | `actExcludeDeckCards(array $cardIds)` |
| 51 | `actExcludePrepCard(int $cardId)`（`0` = 除外しない） |

- **args**: 43 は表の項目に加えて `canPass`、`lockedCard` を返す。32 は `copyCardId`、34・33 は `ownerId`、31 は `podOwner`、35 は `effectCardNo`・`effectName` も返す。21 の `forced` は `{player_id, reason}` の配列。
- **準備フェイズの内部値**: 20 は、この回に選択が確定した人の理由（`memoryAlbum` / `safetyDevice` / `bigBang` / `emptyDeck`）をグローバル値 `prep_reasons` に書き、N2 `choiceRevealed` の `reason` と 21 の `forced` に使う（007 §4.2）。
- **U2・U4・U6・U7 は未確認のまま**: 21 と 35 の変更・再選択は案 B（`#[CheckAction(false)]` と自前検証）で実装した。U1・U3 は I-84 で確認済み（上記）、U5 は I-04 で確認済み。
- **遅れて届いた手番外の操作の受け皿（I-84）**: `#[CheckAction(false)]` を付けた操作（21 の `actSelectPrep`、35 の 5 操作、31 の `actDecideReturn`）は、状態が移った直後に届くと今の状態クラスに無い。`Game.php` に同名・同じ引数の何もしない受け皿（`#[CheckAction(false)]`）を置いて受け流す（B13）。状態クラスに同名の操作があればそちらが先に呼ばれる。取りこぼしは `tests/Unit/LateActionFallbackTest.php` が検査する。

### 3. 状態遷移図

```text
[setupNewGame] --> 10 RoundStart --> 20 PrepStepStart
                         ^                |
                         |      +---------+-----------------------+
                         |      | needChoice                      | skipToLock
                         |      v                                 |
                         |   21 PrepChoice (MULTI, 全員同時)        |
                         |      | allChosen                       |
                         |      v                                 v
                         |   22 PrepLock (GAME) <------------------+
                         |      | lateChoice          | reveal
                         |      v                     |
                         |   23 PrepChoiceLate        |
                         |   (049 持ち主, ACTIVE)      |
                         |      | chosen              |
                         |      v                     v
                         |   +--------- 24 PrepReveal (GAME) ---------+
                         |   | allStop / soloDraw          resolve    |
                         |   |                                        v
                         |   |        +----------------------- 30 DrawResolve (GAME 解決エンジン) <-------+
                         |   |        | P0,P1 自動                |                                      |
                         |   |        | P2: pod --> 31 ReturnPodDecision (MULTI) ----------------------+
                         |   |        | P2a: 046 自動（付加カードが P1/P2 なら P1/P2 を再評価）            |
                         |   |        | 6b: copy --> 32 CopySourceChoice (008) -------------------------+
                         |   |        | P3: 024 自動                                                      |
                         |   |        | P4: wormhole --> 33 WormholeChoice (036) ----------------------+
                         |   |        | P5順: laser --> 34 LaserSightChoice (007) ---------------------+
                         |   |        | P5同: simul --> 35 SimultaneousEffects (MULTI) -----------------+
                         |   |        | P6, 最終確定: 自動                                              |
                         |   |        +--- done --> 20 PrepStepStart（次の準備選択へ。ループ）
                         |   v
                         | 40 ExploreStart (GAME: 探査出力, 手番順)
                         |   |
                         |   v
                         | 41 ExploreTurnStart <----------------------------------+
                         |   | onExplore            | choose        | allDone      |
                         |   v                      |               |              |
                         | 42 ExploreOnExploreChoice|               |              |
                         |   | (again ↺) done       |               |              |
                         |   +----------> 43 ExploreChoose <--------+              |
                         |        ^          | acquired    | passed / 自動パス      |
                         |        |          v             |                       |
                         |        | additional(012)  44 AcquireDispatch (GAME)     |
                         |        +------------------|  exclude  --> 45 (004) --+   |
                         |                           |  freeAcq  --> 46 (034) --+   |
                         |                           |  blackHole--> 47 (055) --+   |
                         |                           |<-------------------------+   |
                         |                           | done                         |
                         |                           v                              |
                         |                      48 ExploreTurnEnd --next--> 41 -----+
                         |                                                          |
                         |                          50 ReturnAmulet <---------------+
                         |                             | exclude        | next
                         |                             v                |
                         |                          51 AmuletExcludeChoice (058)
                         |                             | done           |
                         |                             +----> 52 ReturnShuffle <---+
                         |                                        |
                         |                                        v
                         +---------- nextRound ------------- 53 ReturnRefill
                                                                  | end
                                                                  v
                                                           60 FinalScoring --> 99 (終了)
```

ループの要点:

- **準備選択のループ**: 20 → 21/22/23 → 24 → 30 → 20。24 で `allStop` か `soloDraw` になるまで繰り返す（001 §5）。
- **ドロー時効果の解決ループ**: 30 は割り込み状態（31〜35）から必ず 30 へ戻り、`resolve_level` を進める。31〜35 にはサーバー側のカーソルがあるので、再入場しても同じレベルを二重に実行しない。
- **探査手番のループ**: 41 → 42 → 43 → 44 → 48 → 41。**追加探査**（012）は 44 から 43 への再入場（`additional=true`）。**効果の対象選択の割り込み**は 44 → 45/46/47 → 44。
- **36 の入れ替えによる獲得時効果**: 33 → 44 → 30（`acquire` と `resume`。2.6）。
- ゲーム終了条件が成立しても、ラウンドは最後まで進める（001 Q-18）。終了判定は 53 で行う。

### 4. 準備フェイズの詳細設計

#### 4.1 要件

| No. | 要件 | 根拠 |
| --- | --- | --- |
| R1 | 全員が同時に・秘密裏に選ぶ。他プレイヤーには「選択済みかどうか」だけが見える | 001 §5 ①、009 §9.1 |
| R2 | 選択は全員が選び終わるまで何度でも変更できる。最後の 1 人が選んだ瞬間に全員の選択が確定する | 009 §9.1（作者回答「変更可能」） |
| R3 | 049 の持ち主は他プレイヤーの選択の開示後に選ぶ。その選択は押した時点で確定 | 010 D9、009 §9.1 |
| R4 | 山札 0 枚のプレイヤーは「ドロー」を選べない（実質ストップ） | 001 §5 ①-2、E1 |
| R5 | ストップ済み（準備終了）のプレイヤーは以後選ばない。054 の強制ドローで準備終了が打ち消される | 001 §5 ①-3、N38 |
| R6 | 離脱・時間切れで準備が止まらない | 003 §4（zombie） |

#### 4.2 実現方法の比較

| 案 | 方式 | 長所 | 短所 |
| --- | --- | --- | --- |
| A | 全員が `MULTIPLE_ACTIVE_PLAYER` でアクティブのまま。選択を DB に保存するだけで `setPlayerNonMultiactive` は呼ばない。全員の選択が埋まった時点で、サーバーが `setAllPlayersNonMultiactive('allChosen')` を呼ぶ | 選択後の変更が通常のアクションで済み、フレームワークの追加機能に依存しない。「選択済み」はアクティブ一覧とは無関係に自前で管理でき、確定の瞬間も自前で決められる | 選び終えた人も全員が確定するまでアクティブ扱い。BGA の持ち時間が選び終えた人にも減る可能性が高い（U2）。BGA 標準の「待機中」表示と食い違い、チェックマークは自前の表示になる。早く選んだ人の持ち時間が不利になる |
| B | 選んだ人を `setPlayerNonMultiactive` で非アクティブにし、変更アクションだけ `#[CheckAction(false)]` と `checkPossibleAction()` で非アクティブな人にも許可する。最後の 1 人が非アクティブになった時点でフレームワークが自動遷移する | 選び終えた人の持ち時間が止まる。BGA 標準の「待機中の人」表示がそのまま「選択済み」の情報になる（他プレイヤーに見せてよい情報と一致）。最後の 1 人の選択が確定のトリガーになり、`allChosen` 遷移はフレームワークが担う | 非アクティブな人のアクション受け付けがフレームワークの想定する使い方か未確認（U1）。確定後に届いた変更の拒否条件が U1・U3 に依存 |
| C | 選んだ人を非アクティブにし、変更時に `setPlayersMultiactive([$id], '')` で再びアクティブに戻す | 変更もアクティブな人のアクションになる | 変更の間に最後の 1 人が非アクティブになる瞬間とぶつかると、再アクティブ化と自動遷移の順序が絡む。再アクティブ化のたびに全員へアクティブ状態が通知される。複雑で競合に弱い |
| D | 選択は ACTIVE_PLAYER の連鎖にして 1 人ずつ | 実装が最も簡単 | 同時選択・秘匿の要件を満たさない（不採用） |

#### 4.3 推奨【提案】: 案 B（フォールバックは案 A）

推奨は **案 B** とする。理由は、(1) 持ち時間が選び終えた人に減らない（U2 の懸念を避けられる）、(2) 「選択済みかどうか」を BGA 標準の待機表示で表せて 009 §9.1 の「チェックマークだけ見せる」と一致する、(3) 最後の 1 人の選択が確定のトリガーなので、009 のエッジケース（直前の変更との競合）をサーバー側の状態チェックだけで順序付けできる、の 3 点。案 C は競合が複雑なので採用しない。

**案 B の動作**

```text
onEnteringState (PrepChoice):
    needChoice = PrepStepStart が決めた「要選択」のプレイヤー集合   # 後選び・確定済みは含めない
    setPlayersMultiactive(needChoice, 'allChosen', bExclusive = true)

actSelectPrep(choice):           # #[CheckAction(false)] で自前検証
    state が PrepChoice であり、playerId が needChoice に含まれることを検証
    choice == 'draw' なら 山札が 1 枚以上であることを検証（R4）
    first = (prep_choice[playerId] is null)
    prep_choice[playerId] = choice                 # 上書き可
    通知: 本人にだけ「選択を記録」（_private）。公開通知には内容を載せない（選択済みかどうかだけを内容なしの `prepMarked` で送る。007 参照）
    if first:
        setPlayerNonMultiactive(playerId, 'allChosen')   # 最後の 1 人なら自動遷移
    # 2 回目以降（変更）は何もせず、アクティブ状態も変えない
```

- 変更の可否はサーバーが「現在の状態が `PrepChoice` で、自分が選択者で、`prep_choice` が既にある」ことで判定する。確定（`allChosen` 遷移）後は状態が変わるので、遅れて届いた変更アクションは今の状態クラスに無い。`Game.php` の同名の受け皿が何もせず受け流す（エラーは出さない。§4.4）。
- クライアントは `allChosen` 後の公開通知（開示）を受けたら、[Draw]/[Stop]/[Change] を無効にする（009 §9.1）。
- 公開される情報は `chosen`（選び終えた人の ID）だけ。args の公開部分には選択内容を絶対に入れない（B5、B11）。`myChoice` は `_private` で本人にだけ返す。再読み込み（F5）後も `getArgs` が `_private.myChoice` を返すので、選択済み表示と [Change] 操作が復元できる。

**案 A に切り替える条件**: Studio での検証（テスト観点 T1）で、非アクティブな選択済みプレイヤーの `actSelectPrep` が受け付けられない、または確定後の変更要求が不整合を起こす場合。案 A では `PrepChoice` で `setAllPlayersMultiactive` の代わりに `setPlayersMultiactive` で要選択者全員をアクティブにし、`prep_choice` が全員分埋まった時点で `setAllPlayersNonMultiactive('allChosen')` を呼ぶ。「選択済み」の公開は通知（内容なし）で行う。

#### 4.4 最後の 1 人の選択と直前の変更の競合

| 状況 | 結果 |
| --- | --- |
| 最後の 1 人の `actSelectPrep` が先に処理された | 全員の選択が確定し 22 `PrepLock` へ遷移。後から届いた変更要求は、今の状態（22 以降）に `actSelectPrep` が無いので、`Game.php` の受け皿が何もせず受け流す（B13。受け皿が無いと「`actSelectPrep method is not defined in this game`」の予期しない例外になる。2026-12-22 に Studio で発生）。エラーは出さない（009 §9.1「エラーにせず無視」）。確定済みであることは、その後の開示（24 `PrepReveal` の公開通知）で本人の画面に出る。クライアントは、返事が来たときに状態が 21 でなければ、選択の表示とボタンを触らない |
| 変更要求が先に処理された | 変更後の選択が有効。その後に最後の 1 人が選ぶ |
| 同時に届いた | サーバーが処理した順（U3）。どちらが先でも不整合は起きない（選択は上書き、確定は「全員の選択が埋まった」ときに 1 回だけ） |

確定の判定は `setPlayerNonMultiactive` の「最後の 1 人」ではなく、常に永続データ（`prep_choice`）を正とする。通知の到着順や画面の表示は判定に使わない。

#### 4.5 049 の後選び

- 049 の持ち主（記録は P6 で作られ、次の `PrepStepStart` で読む）は、`PrepChoice` に参加しない。他の要選択者が全員選び終えて 22 `PrepLock` に入った時点で、**他プレイヤーの選択を公開**する（D9「他プレイヤーの開示後に選べます」）。続いて 23 `PrepChoiceLate` で 049 の持ち主が選び、押した時点で確定（009 §9.1）。
- 他プレイヤーの選択は 22 で確定し、049 の持ち主の選択を見て変更することはできない（「全員が選び終わるまで変更可能」の「全員」に 049 の持ち主は含めない。未確定事項 No.1 の暫定案了承で確定）。
- 054 の強制ドローがあるときは 049 の持ち主もドロー固定（H3）。`PrepStepStart` がドロー確定にするので 23 には入らない。
- 049 の持ち主の山札が 0 枚なら、ストップ確定（選べない）で 23 には入らない。
- 049 の持ち主が 028・029 の影響を同時に受けることはない（引いたカードは 1 枚。H7）。

#### 4.6 強制・確定の整理（`PrepStepStart` の分類表）

| 条件 | 分類 | 状態に入るか | 根拠 |
| --- | --- | --- | --- |
| `prep_finished = true`（054 の打ち消しがない） | 選択しない | 入らない | 001 §5 ①-3、Q-6 |
| 前回 054 が有効（H2 で取り消されなかった） | 全員の `prep_finished` を解除。山札あり → ドロー確定 | 入らない（選択がない） | N38、H3 |
| 同上で山札 0 枚 | ストップ確定。準備終了の打ち消しは起きるが、ドローできず何も起きない（J3）。山札 0 枚の人は `prep_finished = true` に戻す | 入らない | H4、J3 |
| 028 の記録 | ドロー確定（山札があれば） | 入らない | 028 の文面 |
| 029 の記録 | ストップ確定 | 入らない | 029 の文面（054 の記録があれば無視） |
| 山札 0 枚 | ストップ確定 | 入らない | 001 E1 |
| 049 の記録（054 なし） | 後選び（山札あり） | 23 | D9 |
| 上記のどれでもない | 要選択 | 21 | 001 §5 ① |

- 確定済みのプレイヤー（強制ドロー・強制ストップ）は `PrepChoice` に参加しない。このため、**選択の秘匿は要選択者の間だけ**で成り立つ。強制の理由（028・029・054・山札 0 枚）は公開情報（カードは全て表向きに公開済み）なので、確定済みの選択が他プレイヤーから推測できることは仕様どおり。
- 全員が確定済み（要選択者 0 人）なら 21 に入らず 22 へ進む（`skipToLock`）。
- 選べる選択肢が実質 1 つのプレイヤーを自動確定にして状態に入れないのは、未確定事項 No.5 の暫定案了承（2026-10-14）で確定。

#### 4.7 開示後の処理（24 `PrepReveal`）と山札 0 枚・準備終了

- ドロー人数の判定は、054 による強制ドローを含め、実際に山札から引けた人数で行う（001 §5 ③-3、D12）。山札 0 枚でドローできない人はストップ扱い。
- 「準備終了」（`prep_finished`）は、ストップを選んだ（または山札 0 枚でストップ確定になった）プレイヤーに、開示時点で立てる（確定。未確定事項 No.2）。024 の P3 の「既に準備終了しているプレイヤー」には、その回にストップしたプレイヤーと山札 0 枚の強制ストップのプレイヤーも含める（未確定事項 No.2 の暫定案了承、2026-10-14）。
- ストップした人が引く裏向きカードは、ドロー 1 人以上の回に限り、山札の上から実際に取り出して「裏向きの別置き場」に移す（001 §5 ②-3、Q-32）。同じプレイヤーが 054 の打ち消しの後に再びストップすると別置き場に 2 枚以上になりうる。打ち消されたプレイヤーの既存の裏向きカードは**別置き場にそのまま残す**（未確定事項 No.6 の暫定案了承で確定。001 Q-34 も同じ内容で確定）。状態機械は別置き場を枚数の制限なしの集合として扱う。
- 054 のカードが 043 で山札に戻された場合は強制ドローの記録を作らない（H2）。その回の最終確定（P6 の最後）まで記録は仮扱い（§5.2）。

### 5. ドロー時効果の解決の状態設計

入力は 010 §6.1 の手順 3〜10 と §6.2 の擬似コード。1 人だけのドロー（③-3）では呼ばれない（F5）。

#### 5.1 自動処理と、プレイヤーの選択が要る効果

002 の効果テキスト（【ドロー時】を持つ 20 枚）を全て確認した結果:

| 区分 | カード | 選択 | 状態への影響 |
| --- | --- | --- | --- |
| 自動（選択なし） | 024（P3）、028・029（P6 の記録）、039・053（P1 の判定）、046（P2a で山札の上から 1 枚引いて横に置く。付加カードの効果が選択を要するならそのレベルで割り込み）、049（P6 の記録）、054（P0 の仮記録）、008 の「カードを適用する」部分（コピー元選択後は元のレベルで解決） | なし | `DrawResolve` の中で実行し、状態に入らない |
| 選択あり・他プレイヤーに影響しない（P5-同時） | 005、009、010、014、020、035、050、052（および 008 がコピーしたこれらの効果） | あり | 35 `SimultaneousEffects` |
| 選択あり・順番に処理（P5-順番） | 007（および 007 をコピーした 008） | 列から 1 枚 | 34 `LaserSightChoice` |
| 選択あり・探査場を変える（P4） | 036 | 入れ替えるか／どの列のカードか | 33 `WormholeChoice` |
| 選択あり・他プレイヤーの引いたカードに作用（P2） | 043 | 戻すか（対象全員が同時・非公開） | 31 `ReturnPodDecision` |
| 選択あり・コピー元（6b） | 008 | 列から 1 枚 | 32 `CopySourceChoice` |

**プレイヤーの選択が要るドロー時効果の一覧（全 12 枚）**

| カード | レベル | 誰が | 同時／順番 | 公開／非公開 | 状態 | アクション | args（本人／公開） |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 043 暴走転送ポッド | P2 | 043 の持ち主以外で、この回に引いた全員 | 同時（H8） | 決定は非公開。戻された結果は決定後に公開 | 31 `ReturnPodDecision` | `actDecideReturn(bool)` | 公開: 対象 ID、決定済み ID。本人: 自分の引いたカード |
| 008 観測衛星 | 6b | 持ち主 | 1 人 | 選択は公開（列のカード） | 32 `CopySourceChoice` | `actChooseCopySource(cardId)` | 公開: 候補（[太陽系]/[天の川銀河]を持つ列のカード） |
| 036 簡易ワームホール | P4 | 持ち主 | 1 人 | 山札の上のカードは「表にする」ので公開。入れ替え対象も公開 | 33 `WormholeChoice` | `actWormhole(?rowCardId)` | 公開: 表にしたカード、同コストの列のカード |
| 007 レーザー照準器（008 経由含む） | P5-順番 | 持ち主 | 順番（D3。現行カードでは 1 人） | 公開（他者が獲得不可になるため） | 34 `LaserSightChoice` | `actChooseLockedCard(cardId)` | 公開: 候補（列のカード、056 除く） |
| 005 ロボットアーム | P5-同時 | 持ち主 | 同時（D5） | 見た 2 枚と並べ替えは本人のみ | 35 `SimultaneousEffects` | `actArrangeTop(int[] order)` | 本人: 見たカード 2 枚 |
| 009 気まぐれなドリル | P5-同時 | 持ち主 | 同時 | 戻すか否かは、戻した後に公開される事実（カードが準備場から消える） | 35 | `actYesNo(bool)` | 本人: 直前のカード（公開情報）。直前がなければ状態に入らない |
| 010 効率的な開発マニュアル | P5-同時 | 持ち主 | 同時 | 見たカードは本人のみ | 35 | `actTopOrBottom('top'/'bottom')` | 本人: 山札の上のカード |
| 014 リサイクル装置 | P5-同時 | 持ち主 | 同時 | 戻す枚数は公開（準備場から消える） | 35 | `actYesNo(bool)`（[地球]の全て戻すか 0 枚か。部分選択不可。002 No.29(d)） | 本人: 対象カード（公開情報）。対象が 0 枚なら入らない |
| 020 太陽系探査マニュアル | P5-同時 | 持ち主 | 同時 | 山札の内容と選んだカードは本人のみ。山札をシャッフルした事実は公開 | 35 | `actPickFromDeck(?cardId)`（`null` = 置かない。それでもシャッフルする。FAQ 4） | 本人: 山札内の[太陽系]を持つカード |
| 035 天の川銀河探査マニュアル | P5-同時 | 持ち主 | 同時 | 同上 | 35 | 同上 | 本人: 山札内の[天の川銀河]を持つカード |
| 050 宇宙探査マニュアル | P5-同時 | 持ち主 | 同時 | 同上 | 35 | 同上 | 本人: 山札内の全カード |
| 052 運命の天秤 | P5-同時 | 持ち主 | 同時 | 見た 2 枚と選択は本人のみ | 35 | `actPickOne(cardId)`（選んだ 1 枚が山札の上、残りが下） | 本人: 見たカード 2 枚。山札が 1 枚以下なら選択不要 |

- 山札の上のカードが足りない場合は、あるだけで処理する（002 No.24）。選択の余地がなくなる場合（2 枚見るのに 1 枚しかない、候補が 0 枚など）は、状態に入らず自動で解決する（009 §9.3「選択できる対象がない効果は自動で解決」）。
- 020・035・050 は候補が 0 枚でも「山札をシャッフル」の工程を省略しない（001 Q-28）。候補が 0 枚のときは本人に選ばせずシャッフルだけを自動実行する。

#### 5.2 解決エンジン（30 `DrawResolve`）の設計【提案】

010 §6.1 の手順を、永続カーソル `resolve_level` と解決キューで状態に落とす。キューは「このドローで引かれたカードすべて」（ドロー時効果を持たないカードも含む。効果の解決はスキップするが、043 の対象〔この回にカードを引いた全員〕の判定には使う）と「046 の付加カード」を要素とし、各要素は `owner`・`cardId`・`level`・`status`（`pending` / `valid` / `invalid` / `returned` / `done`）・`copySource`（008 のみ）を持つ。

```text
state DrawResolve.onEnteringState():
    loop:
        switch resolve_level:
            case INIT:          # 010 §6.1 手順 3: キュー構築。このドローで引かれたカードはすべてキューに入れる。ドロー時効果を持たないカードは効果の解決をスキップする（043 の対象判定には使う）
                resolve_level = P0
            case P0:            # 手順 4: 054 の仮記録（039・053 の影響を受けない。D2）
                recordForceDraw(queue.filter(054)); resolve_level = P1
            case P1:            # 手順 5: 抑止の判定。結果は status に書き、公開通知
                applyFilters(queue); resolve_level = P2
            case P2:            # 手順 6: 043
                if existsValid(043) and targets nonempty:
                    resolve_level = P2_WAIT; return 'pod'        # → 31。戻ってきたら P2_WAIT で結果を適用
                resolve_level = P2A
            case P2_WAIT:       # 31 の決定を適用: 戻したカードを山札へ → シャッフル → 1 枚準備（効果は発動しない。D7）
                applyReturns(); 戻された 054 の仮記録を取り消す（H2）; resolve_level = P2A
            case P2A:           # 手順 6a: 046
                for 046 in queue where valid: attach top card
                    付加カードが 039/053（P1 相当）: そのフィルタを「未解決の効果」にだけ適用（J2）
                    付加カードが 043（P2 相当）: P2 を再実行（31 を再入場。J2: 決着済みには遡らない）
                    付加カードが 054（P0 相当）: 解決位置が未確定（010 Q-22）→ 暫定: その場で P0 の記録だけ行う
                    付加カードが P3〜P6 相当: キューに本来のレベルで追加（J1）
                resolve_level = COPY
            case COPY:          # 手順 6b: 008 のコピー元（K1）
                for 008 in queue where valid and not returned (付加カードの 008 を含む):
                    if candidates nonempty: resolve_level = COPY_WAIT; return 'copy'   # → 32
                resolve_level = P3
            case COPY_WAIT:     # 選んだカードのレベルを 008 の level に設定（H5）。次の 008 があれば COPY に戻る
                resolve_level = COPY
            case P3:            # 手順 7: 024。準備終了済みのプレイヤー（強制ドローの回は空。N38）が山札の上から 1 枚準備（効果は発動しない）
                resolve P3 entries; resolve_level = P4
            case P4:            # 手順 8: 036
                if existsValid(036): resolve_level = P4_WAIT; return 'wormhole'        # → 33
                resolve_level = P5_SEQ
            case P4_WAIT:       # 33 の結果（入れ替え・シャッフル）を適用
                resolve_level = P5_SEQ
            case P5_SEQ:        # 手順 9: 007（または 007 をコピーした 008）。D4 の順に 1 人ずつ
                if next owner exists: return 'laser'                                   # → 34（戻るたびに次の 1 人）
                resolve_level = P5_SIM
            case P5_SIM:        # 手順 9: 選択付きの効果を持つ全員を同時に
                resolve automatic parts; if anyone needs choice: resolve_level = P6; return 'simul'   # → 35
                resolve_level = P6
            case P6:            # 手順 10: 028・029・049 の記録（有効なものだけ）。054 の記録は P2 で戻されなかった場合のみ確定（H2）
                finalizeNextChoiceRecords(); 通知; return 'done'                       # → 20
```

- 「状態に入る前に自動で解決できるか」は `DrawResolve` が判定する。対象が 0 人のレベルは、状態を出ずに次のレベルへ進む（無駄な状態遷移を作らない）。
- 31〜35 の各状態の `onEnteringState` では、DB を変更するのは `getArgs` の外の副作用として扱い（B5）、`getArgs` は読み取りのみにする。
- **同優先度の順番処理（D4）**: 順番に処理する効果が複数あるレベルに備え、`DrawResolve` は「お守り所持者からの時計回り距離の大きい順」に所有者を並べ、1 人ずつ割り込み状態へ送る。探査手番決定の関数（所持者が最優先）と逆向きなので、関数を共用しない（010 §8-3）。現行カードでは 1 レベルに 1 人だけ。
- **付加カード・コピーの扱い**: 046 の付加カードは、P1・P2 相当の効果を持てば他プレイヤーの P3 以降に先立って処理される（H6）。上の擬似コードは 010 §6.2 と同じ位置に置いた。

#### 5.3 状態の割り当て方の比較と推奨

| 案 | 方式 | 長所 | 短所 |
| --- | --- | --- | --- |
| X | 効果ごとの状態の連鎖（ACTIVE_PLAYER／MULTIPLE_ACTIVE_PLAYER を 1 効果 1 状態で順に） | 状態が単純で、効果 1 つが 1 クラスに対応する。T-008 の見通しがよい | **P5-同時を全員同時に解決できない**。005・009・010・014・020・035・050・052 は別の効果で、同時（D5）に解決するには 1 つの状態に複数の効果を同時に載せる必要がある。連鎖にすると効果の数だけ順番待ちが生じ、D5 の「全員同時」に反する。状態数も増える（P5-同時だけで 8 状態） |
| Y | **ドロー時効果を「レベルごとの状態」に集約**し、P5-同時は 1 つの `MULTIPLE_ACTIVE_PLAYER` 状態に全員を載せる。効果の種類はプレイヤーごとの `_private` args で区別し、アクションは効果の種類ごとに用意する（採用案） | 同時解決が 1 状態で済み、状態数が少ない（解決用の割り込み状態は 5 つ）。1 人 1 効果なので追加の状態遷移が要らない。動的に変わる効果の数に対応できる（008 のコピー、046 の付加で効果の持ち主が変わる） | 1 つの状態クラスに複数の効果が混ざる。ステータスバーの文言は効果ごとに JS が切り替える必要がある。アクションの種類が多い（5 つ） |
| Z | private parallel states（マスター = `MULTIPLE_ACTIVE_PLAYER`、効果ごとに PRIVATE 状態） | BGA の標準機構で、1 人ずつ別々の状態を進められる。状態ごとに説明文を持てる | 全ての効果が「1 回の決定」で終わるので、複数ステップ用の機構が不要。private 状態への振り分け（`nextPrivateState` で効果別の状態へ飛ばす）が確認できていない（U4）。private 状態は ACTIVE_PLAYER にできず、離脱・再接続時の挙動が複雑。状態数が増える（効果の種類 6 つ分） |

**推奨【提案】: 案 Y**。ドロー時効果の選択は全て「1 回の決定」で完結する（確認した 12 枚で複数ステップのものはない）ため、private parallel states の利点（1 人が複数の状態を順に進む）が不要。割り込み状態を「レベル」単位にし、P5-同時だけを MULTIPLE_ACTIVE_PLAYER にまとめる。

- 前提が崩れる条件: 将来、同時に解決する効果の中に複数ステップのものが加わった場合は、`SimultaneousEffects` のうち該当する効果だけ private parallel states に移す（案 Z）。マスター状態の構造（`DrawResolve` からの 1 回の入場・全員終了で戻る）は変えなくてよい。
- 案 Y の `SimultaneousEffects` の実装方針: `onEnteringState` で、選択が要るプレイヤーだけ `setPlayersMultiactive`。`actXxx` は、そのプレイヤーの `pending effect` と一致するアクションだけを受け付け、実行後に `setPlayerNonMultiactive($id, 'allDone')`。

#### 5.4 非公開・同時選択の整理

| 状態 | 同時／順番 | 他プレイヤーに見えるもの | 他プレイヤーに見せないもの |
| --- | --- | --- | --- |
| 31 `ReturnPodDecision` | 同時（H8） | 誰が決め終えたか | 戻す／戻さないの内容（全員が決めるまで）。決定後に結果（戻された）を公開 |
| 32 `CopySourceChoice` | 1 人 | 選んだ列のカード | — |
| 33 `WormholeChoice` | 1 人 | 表にした山札の上のカード、入れ替えたカード | — |
| 34 `LaserSightChoice` | 順番 | 選んだ列のカード | — |
| 35 `SimultaneousEffects` | 同時 | 誰が決め終えたか、効果の結果として公開される事実（準備場に戻った・除外された・山札をシャッフルした） | 見た山札のカード、置き方（並べ方、上／下）、選んだカード |

### 6. 探査フェイズ・帰還フェイズの状態設計

#### 6.1 探査手番のループ

```text
40 ExploreStart:
    for p in players: output[p] = computeExplorationOutput(p, round)      # 011 §6-1。以後再計算しない（A2）
    explore_order = sort(players, (準備枚数, output, 所持者からの時計回り距離))   # 001 §6-2。探査フェイズ中は固定（Q-13）
    explore_index = 0

41 ExploreTurnStart:
    if explore_index == len(explore_order): return 'allDone'               # → 50
    p = explore_order[explore_index]; changeActivePlayer(p)
    explore_state[p] = { sumCost: 0, explored: 0, usedOnExplore: {}, additionalDone: false }
    if usableOnExploreEffects(p) nonempty: return 'onExplore'              # → 42
    return 'choose'                                                         # → 43

43 ExploreChoose.onEnteringState(p):
    targets = ExploreRules.targets(p)           # 実効コスト ≤ output。006/015/021/027/037/038/047 の補正、025/026 の禁止、007 のロック（他者）を反映
    if targets is empty: log("auto pass"); return 'passed'                  # 自動パス（009 §9.2、No.8 / No.17）
    # actExplore / actPass で遷移
```

- 「探査できるカード」の判定は**サーバー**が行い、選択可能な対象と実効コストを args で送る（009 §12）。クライアントは確認ステップ（選ぶ → [Explore]、[Cancel]）を**クライアント状態**で行い、サーバーには確定時の `actExplore` だけを送る（U7）。山札の上の探査は、確定までカードを公開しない（Q-15）。
- 山札の上の探査には、025・026 の探査禁止を適用しない（001 §6-3-1、FAQ 7、Q-29）。007 のロック（他者は獲得できない）も山札の上には適用しない（Q-29）。
- 探査コストの補正（探査中効果）は、手番プレイヤーの準備場の表向き（横向きでない）のカードの効果を、その手番中だけ適用する（Q-25、002 No.17）。013 を探査時に使って除外すると、その手番の補正（-1）が加わる。
- **自動パス**: 探査できる対象が 0 のときは 43 に入らずにパスし、ログに出す。ただし 41 で探査時効果（011・013）が使えるプレイヤーは必ず 42 を経由する（使った結果で探査可能になりうるため。009 No.17「任意効果を使っても探査できない場合だけ自動パス」）。
- 探査後は 44 `AcquireDispatch` へ。カードは獲得エリアへ置かれ、獲得時効果を即時解決する（001 Q-17）。

#### 6.2 追加探査（012）

| 項目 | 設計 |
| --- | --- |
| 条件 | 012 が手番プレイヤーの準備場に表向き（横向きでない）である。この手番で 1 枚以上探査した（確定。未確定事項 No.3 の暫定案了承）。追加で探査できる対象がある |
| 判定 | 追加の対象は「探査済みの実効コストの合計 + そのカードの実効コスト ≤ 探査出力」を満たすカード。通常の探査と同じ制限（025 など）を受ける（002 No.32(e)）。判定は 43 の `ExploreRules.targets` に `sumCost` を渡して行う |
| 状態 | 44 から 43 を `additional=true` で再入場。対象が 0 なら自動パス（012 は任意効果なので、パスも可） |
| 回数 | 012 は 1 枚のみ（002 No.32(d)）で、追加探査は 1 回まで |
| 探査時効果 | 追加探査では再び 42 を経由しない（探査時効果は手番開始時のみ） |

#### 6.3 探査時・探査中・獲得時効果のうち選択が要るもの

002 の【探査時】【探査中】【獲得時】を持つカードを全て確認した。

| カード | タイミング | 選択の内容 | 状態 | 誰が | 公開／非公開 |
| --- | --- | --- | --- | --- | --- |
| 011 広範囲レーダー | 探査時（手番開始時） | 探査山札を 1 つ選んで（任意）、その一番上を表向きで列に加える。空の山札は選べない。選んだ後すぐ探査可能（002 No.31） | 42 `actUseOnExplore(011, deckCost)` | 手番プレイヤー | 加えたカードは公開 |
| 013 局所的な地図 | 探査時 | 準備場のこのカードを除外してもよい（任意）。除外すれば手番中、探査場の全カードの探査コスト -1。除外しても探査出力は変わらない（002 No.33） | 42 `actUseOnExplore(013, null)` | 手番プレイヤー | 公開 |
| 012 牽引可能コンテナ | 探査中 | もう 1 枚探査するか（任意） | 43（`additional`） | 手番プレイヤー | 公開 |
| 004 コロニーキャンプ | 獲得時 | 準備場の表向きのカードを 1 枚選んで除外（必須。対象なしなら発動しない） | 45 `AcquireExcludeChoice` | 獲得したプレイヤー | 公開 |
| 034 粉塵バキューマ | 獲得時 | 探査場の[太陽系]/[天の川銀河]のみを持つカードを 1 枚選んで無料で獲得（必須）。山札の上はコスト 2 とコスト 4 の山札のみが候補で、選んだカードは常に条件を満たす。連鎖して獲得時効果が発動 | 46 `FreeAcquireChoice` | 獲得したプレイヤー | 選択は公開。山札の上を選んだ場合は獲得時に公開 |
| 055 ブラックホール発生機 | 獲得時 | 自分のデッキからカードを最大 2 枚選んで除外（0 枚可）。お守りは対象外。候補にストップ時の裏向きカード（別置き場）も含む | 47 `DeckExcludeChoice` | 獲得したプレイヤー | デッキを参照する効果なので、解決中は本人にデッキ全体の券面を見せる（他プレイヤーには見せない）。除外したカードは公開（除外はゲームから消える事実） |
| 058 厄除けのお守り | 獲得時（帰還フェイズ①） | 準備場の表向きのカードから最大 1 枚を除外（0 枚可） | 51 `AmuletExcludeChoice` | 新所有者 | 公開 |
| 040 先駆者の道標 | 獲得時 | 選択なし（記録のみ。探査フェイズでの獲得に限る） | なし（44 内で自動） | — | — |

選択のない探査中効果（006・015・021・026・027・037・038・047・025）はサーバーが補正・禁止として自動適用する。007 の「ドロー時」の選択は §5（34）で行い、探査中は保持された選択を使うだけ（選択は変更しない。002 No.27）。

#### 6.4 終了判定と帰還フェイズ

- 終了条件（001 §9-1）は 44 と 53 で判定してフラグ（`game_end_triggered`）を立てるだけにし、**その場では終了しない**（Q-18: 残りの探査手番と帰還フェイズを行う）。立てる契機は (1) 未確認帯域の獲得、(2) コスト 8 の探査山札が 0 枚になった（探査での取り切り、帰還フェイズ③の補充での取り切り。011 の効果で山札の一番上を列に加えて 0 枚になった場合も、山札が尽きたものとして扱う。未確定事項 No.8 の暫定案了承で確定）。
- 帰還フェイズは 50（お守りの移動）→ 51（厄除けのときのみ）→ 52（シャッフル）→ 53（列の補充と終了判定）。53 で補充中に山札が尽きた場合は、補充が終わった時点で `end` → 60 に進む（E11）。
- 058 の除外は 52 より前（Q-21）。除外後の準備場に対象がなければ 51 は飛ばす。
- 初期所持者が厄除けのお守りでも 1 ラウンド目の開始時に獲得時効果は発動しない（Q-4）。`setupNewGame` で処理を行わないだけで、状態には現れない。

### 7. zombie（離脱プレイヤー）の既定行動

方針（003 §4 の暫定案を具体化）: 失敗リスクを取らず、他プレイヤーに迷惑をかけない選択をする。ゲームを止めない（B9）。複数アクティブ状態では、zombie の行動の後に必ず `setPlayerNonMultiactive` で非ブロッキング状態にする。`$this->getCurrentPlayerId()` は使わず `$playerId` を使う。

| 状態 | zombie の行動 | 理由 |
| --- | --- | --- |
| 21 `PrepChoice` | 未選択なら `'stop'`（選択済みなら変更しない）。その後 `setPlayerNonMultiactive` | 003 §4。半減・横向きの失敗リスクを避ける |
| 23 `PrepChoiceLate` | `'stop'` | 同上 |
| 31 `ReturnPodDecision` | 戻さない | 現状維持。自分の山札を変えない |
| 32 `CopySourceChoice` | ドロー時効果を持たない候補があればその最小 ID。なければ候補の最小 ID。選んだ効果は各状態の zombie 規則で解決 | 強制選択だが、無害な効果を優先 |
| 33 `WormholeChoice` | `null`（入れ替えない。山札へ戻してシャッフル） | 探査場を変えない |
| 34 `LaserSightChoice` | 候補の最小 ID（強制選択のため）。ただし zombie が 007 を持つ場合は対象を選ばない（ロックしない）。BGA の仕様として確定（未確定事項 No.9） | 強制選択 |
| 35 `SimultaneousEffects` | 005・052: 見た順のまま（052 は最初のカードを上に）。009・014: 戻さない。010: 上に戻す。020・035・050: 置かない（シャッフルのみ） | 山札・準備場を変えない |
| 42 `ExploreOnExploreChoice` | 何も使わない（`actSkipOnExplore`） | 準備場を変えない |
| 43 `ExploreChoose` | `actPass` | 獲得しない。追加探査も同様 |
| 45 `AcquireExcludeChoice`（004、必須） | 準備場の表向きのカードのうち、名声が最小のカード（同点は探査力が最小、さらに同点はカード ID 最小） | 失う名声を最小にする |
| 46 `FreeAcquireChoice`（034、必須） | 列の候補のうち名声が最大のカード（同点はカード ID 最小）。列に候補がなければ候補になる山札（コスト 2、なければコスト 4）の上 | 必須効果の中で無難に利得を取る |
| 47 `DeckExcludeChoice`（055） | 0 枚 | 任意効果は使わない |
| 51 `AmuletExcludeChoice`（058） | 除外しない | 同上 |

- GAME 状態は zombie を持たない（B9 は GAME 以外が対象）。
- 離脱により、持ち時間切れのプレイヤーを zombie として扱い続ける挙動は BGA 標準に任せる（Zombie）。
- 複数アクティブ状態で zombie を呼ばれたとき、上記の行動の後に非アクティブにしないとゲームが止まる（B9）。実装時にテスト T14 で確認する。

### 8. ゲーム進行度（`updateGameProgression`）の計算式

終了条件はコスト 8 の探査山札の枯渇と未確認帯域の獲得で、ラウンド数は不定。進行度は「終了に近づく度合い」として、探査山札の消費で測る。

```text
pile8_0    = ゲーム開始時のコスト 8 の探査山札の枚数（列に公開した後）
pile8      = 現在のコスト 8 の探査山札の枚数
g8         = 1 - pile8 / pile8_0                       # 終了条件②に最も直接つながる
cards_0    = 全探査山札（4 種）の開始時の合計枚数（列に公開した後）
cards_now  = 全探査山札の現在の合計枚数
gAll       = 1 - cards_now / cards_0                   # 未確認帯域の獲得は予測できないため補助指標
progress   = floor(100 * max(g8, 0.8 * gAll))
progress   = min(progress, 99)                         # ゲーム終了時（60 の後）にフレームワークが 100 を扱う
```

- 呼び出し: `updateGameProgression: true` を `RoundStart`（10）と `ReturnRefill`（53）に付ける。ラウンド単位で十分で、探査手番ごとの更新は不要。
- 探査山札は減る一方（036 の入れ替えと 011 の追加は山札の枚数を変えるが、減る方向のみ）なので進行度は単調増加する。
- 係数 `0.8` と「最大値を取る」方式は、実プレイのラウンド数の統計が取れるまでは現時点の確定案（未確定事項 No.10 の暫定案了承）。進行度は離脱時の ELO 計算に使われるため（B10）、極端に早く 99 に達しないことだけ確認する（未確定事項 No.10）。

### 9. 非公開情報の扱い

詳細な通知一覧は T-007 の担当。ここでは状態ごとの方針を決める。

#### 9.1 全体の方針

| 情報 | 方針 |
| --- | --- |
| 山札の順序・中身 | 誰にも送らない（枚数のみ公開）。本人が効果で見たカードだけ、その状態の `_private` args で本人に送る |
| ストップ時の裏向きカード（別置き場） | 通常は**本人にも券面を送らない**（009 §12 T-007）。送るのは枚数だけ（ID も送らない。007 §7.3 で確定）。リプレイ・観戦でも同様。**例外（確定）**: カード効果が「デッキ」を参照する間（現行では 055 の解決、状態 47）だけ、本人に限り券面を `_private` で送る（作者回答「「デッキ」を参照する場合、常にデッキ（山札、準備場、裏向きのカード）全て見えます」。未確定事項 No.13）。解決を終えたら送らない。リプレイ・観戦には送らない |
| デッキを参照する効果の解決中 | 一般則（確定）: 「デッキ」を参照する効果の解決中は、本人にデッキ全体（山札、準備場、ストップ時に引いた裏向きのカード）の券面を `_private` で送る。「山札」だけを参照する効果（山札の上を見る、など）には当てはまらず、見るのはその効果が指定した山札のカードだけ |
| 準備選択（ドロー／ストップ） | 確定まで本人以外に内容を送らない。公開するのは「選び終えたか」だけ。args の公開部分に入れない（B5） |
| 043 の決定 | 全員が決めるまで内容を送らない。決定後に結果（戻された）を公開 |
| 本人が効果で見たカード | `_private` args か `notify->player()` で本人だけ。公開通知には「山札の上のカードを見た」「山札をシャッフルした」などの事実だけ（010 §6.4） |
| 公開情報 | 表向きに引いたカード、列のカード、表にした 036 のカード、選択した列のカード（007・008）、除外されたカード、獲得したカード、探査出力、探査手番、お守りの所持者、山札の枚数、準備場の枚数 |
| 再接続・リロード | `getArgs` は同じ状態の `_private` を毎回返す（選択済みの表示・見たカードを復元できるようにする）。ただし args 内で DB を変更しない（B5） |
| 乱数 | シャッフルと3 人プレイの除外は `bga_rand` 系（B12）。結果の順序は誰にも送らない |

#### 9.2 状態ごと

| 状態 | args（公開） | args（本人 `_private`） | 通知の方針 |
| --- | --- | --- | --- |
| 20, 22, 24 | なし | なし | 24 で開示結果（誰がドロー／ストップか、引いたカード）を公開通知。ストップした人が裏向きで引いたことは「枚数 +1」のみ |
| 21 | `selectors`、`chosen`、`forced` | `myChoice`、`canDraw` | 選択の記録は本人に `notify->player`（内容付き）。選択内容は公開通知で送らない。選択済みかどうかだけを内容なしの公開通知（`prepMarked`、007 参照）で送る（009 §8.3 のチェックマーク用） |
| 23 | `revealedChoices`、`canDraw` | なし | 22 で他プレイヤーの選択を公開 |
| 30 | なし | なし | レベルごとの結果を公開通知（無効になったカード、戻されたカード、列の入れ替えなど） |
| 31 | `targets`、`decided` | `myCard`、`myDecision` | 決め終えた事実のみ。全員決定後に結果を公開 |
| 32, 33, 34 | `candidates` など（列のカード） | なし | 選択結果を公開 |
| 35 | `pending`（ID と効果カード） | `effect`、`seenCards`、`candidates`、`prevCard` | 結果は事実のみ公開（山札をシャッフル、準備場に戻った、除外された） |
| 40, 41, 48 | なし | なし | 探査出力・探査手番を公開 |
| 42, 43 | `output`、対象一覧、`additional` など | なし | 探査したカード（山札の上なら公開）を公開 |
| 44〜47 | 候補一覧 | 47 のみ `deckCards`（山札・獲得カード・準備場のカード・別置き場の裏向きカード。券面は本人だけ。デッキを参照する効果の解決中だけの例外。未確定事項 No.13） | 除外・獲得結果を公開 |
| 50〜53, 60 | なし | なし | お守りの移動、列の補充、名声計算の結果を公開。シャッフルは「混ぜた」事実と各人の山札枚数のみ |

### 10. 状態ごとのテスト観点

Studio で確認する手順のチェックリスト。3 人と 4 人の両方で、各項目を最低 1 回実施する。

| No. | 観点 | 手順と期待結果 |
| --- | --- | --- |
| T1 | 準備の同時選択と変更（案 B の検証） | 4 人で 21 に入る。3 人が選び、1 人が未選択。選び終えた人が [Change] で選択を切り替えられる。選択済みの人の持ち時間が減らない。最後の 1 人が選んだ瞬間に開示される。失敗したら案 A（§4.3）へ切替 |
| T2 | 直前の変更との競合 | 最後の 1 人の選択と、別の人の変更を、できるだけ同時に送る。どちらの結果でも不整合（選択が二重に確定、遷移の二重実行）が起きない。確定後の変更要求で穏当な表示になる |
| T3 | 全員ストップ（③-1） | 全員が最初にストップ。誰も裏向きカードを引かない。探査出力は 0（お守り所持者は航路安全なら +1）で 40 へ |
| T4 | 1 人だけドロー（③-3） | 3 人 → 2 人 → 1 人と減らす。最後のドロー者のカードが横向きになり、半減される。ストップした人は裏向きカードを引いている（枚数は準備場に数えない） |
| T5 | 2 人以上ドロー（③-2）のループ | 2 人以上がドローし、効果を解決した後に再び 20 へ戻る。ストップ済みは選択者に入らない |
| T6 | 山札 0 枚 | 山札 0 枚のプレイヤーは [Draw] が無効。山札のあるプレイヤーが 1 人だけなら③-3。全員 0 枚なら③-1 |
| T7 | 054（ビッグバンの種） | 054 を引いた回の次の選択で全員がドロー確定（21 に入らない）。ストップ済みのプレイヤーの準備終了が打ち消される。山札のあるプレイヤーが 1 人だけなら横向き・半減。山札 0 枚のプレイヤーは何も起きない。043 で戻されると強制ドローが起きない。049・029 の持ち主もドロー固定 |
| T8 | 049（時間停止装置） | 次の選択で 049 の持ち主は 21 に入らず、他プレイヤーが選び終えた後に他プレイヤーの選択が公開され、23 で選ぶ。押した時点で確定 |
| T9 | 043（暴走転送ポッド） | 043 を含む 3 人以上のドロー。対象全員が同時に [Yes]/[No]。互いの決定が見えない。戻すと山札へ戻してシャッフルし 1 枚準備する（効果は発動しない）。039 が戻されても抑止は残る |
| T10 | P1・P2 の組み合わせ | 039 + 043 + 005 の回、039 + 053 の回、053 + 043 の回を 010 の例 1〜3 と照合 |
| T11 | 046・008 | 046 の付加カードが 039・024 のとき（010 例 14）、008 が 024 をコピーするとき（例 11）のレベルと順序 |
| T12 | 同時効果（35） | 005・009・010・014・020・035・050・052 のうち 3 つ以上を同じ回に同時に解決。各人の見たカードが他人に漏れない。リロードしても選択画面が復元される |
| T13 | 探査手番 | 001 §8-1 の例を再現し、手番が 2, 1, 4, 3 になる。追加探査（012）が合計コスト ≤ 探査出力で 1 回だけ使える。探査できる対象がないとき自動パスし、ログに出る |
| T14 | zombie | 全状態で zombie になって進行が止まらない（§7）。複数アクティブ状態（21・31・35）で zombie が非アクティブになる |
| T15 | 獲得時効果 | 004・034・055 の選択と連鎖（034 で獲得したカードの獲得時効果）。055 の山札と別置き場の裏向きカードの候補が本人にだけ見える（別置き場の券面もデッキを参照する効果の解決中だけ本人に見える。未確定事項 No.13）。034 で候補になる山札がコスト 2・4 のみ |
| T16 | 帰還フェイズ | 厄除け（058）で新所有者が除外を選ぶ。所有者が変わらなくても発動。シャッフルで裏向きカード・獲得カード・準備場が山札に混ざる。040 が山札の上に来る |
| T17 | ゲーム終了 | 未確認帯域の獲得、コスト 8 の探査山札の枯渇（探査と補充の両方）で、そのラウンドの最後まで進んでから 60 へ。同点処理（001 §9-3） |
| T18 | 3 人プレイ | 各探査山札から 2 枚が伏せて除外され、列の規定枚数が 3/3/2/2 |
| T19 | 進行度 | ラウンドを進めて進行度が単調に増える。99 を超えない |
| T20 | 再接続 | 21 で選択後にリロード。選択済み表示が復元される。31・35 でも同様 |

### 11. 後続への申し送り

| 宛先 | 内容 |
| --- | --- |
| T-007（データモデル・通知） | (1) 永続データ: `prep_finished`、`prep_choice`、`next_choice_records`（028/029/049/054 の記録）、裏向きの別置き場、`resolve_level` と解決キュー（§5.2）、`explore_order`・`explore_index`・`explore_state`、`locked_card`（007）、`game_end_triggered`、獲得エリア。(2) 通知は §9 の方針。内容を含む通知は `_private` か `notify->player` で。(3) 裏向きカード・山札・探査山札は ID を送らず、枚数のみ送る（007 §7.3。作者回答 2026-10-14 で確定）。`changeIds()` は、表向きだったカードが山札に戻るときと、055 の解決後（本人のクライアントが覚えている ID を使えなくする多重防御）に呼ぶ（007 §7.4）。デッキを参照する効果（現行では 055）の解決中だけ、デッキ全体の券面（別置き場の裏向きカードを含む）を本人に `_private` で送る例外が必要（未確定事項 No.13 の回答。009 §12 の例外）。(4) 進行度の式は §8。(5) `playerScoreAux` は同点処理（001 §9-3）の値を 1 つの数値に符号化する |
| T-008（カード効果） | (1) カード定義に 010 §8 の優先度項目と 011 §8 の `power_mod_stage` を持たせる。(2) 効果ごとに「選択の要否」と「割り込み状態」を持たせる（§5.1、§6.3 の表）。(3) `ExploreRules.targets(player, sumCost)` を純関数にする（実効コスト、禁止、ロック）。(4) 効果実行は状態クラスに書かず、効果クラスを呼ぶ形にして、状態クラスは入出力（args とアクション）に専念させる |
| 実装（状態クラス） | (1) §2 の ID・クラス名・遷移名をそのまま使う。(2) 全ての GAME 以外に `zombie()`（§7）。(3) 21 の変更受け付けは案 B を最初に Studio で検証（T1）。(4) 31・35 の「全員が終わったら遷移」は `setPlayerNonMultiactive` に任せる。(5) `getArgs` では DB を書かない（B5）。(6) 割り込み状態は必ず 30 へ戻す。カーソルが二重実行を防ぐ。(7) `states.inc.php` は使わない（003 §8） |
| T-009（UI） | 21 の [Change]、23 の即時確定、43 の確認ステップ（クライアント状態。U7）、35 のステータスバー文言の切り替え（効果の種類ごと）、探査の自動パスのログ |
| 010 / 002 | 010 の未確定事項 Q-1(a)、Q-8、Q-17、Q-22（P0 相当）は 010 の暫定案に従う（未確定事項 No.12）。010 側で確定するまで、`DrawResolve` の該当部分（P0 相当の付加カード、「このドロー」の範囲）は保留とする |

## エッジケース

| No. | 状況 | 挙動 |
| --- | --- | --- |
| E1 | 21 で全員が同時に変更を送る | サーバーは各人の最新の選択を保存し、確定は全員の初回選択が埋まった時点の 1 回だけ。確定済みなら後続は拒否 |
| E2 | 要選択者が 1 人だけ | その人が選ぶと即 `allChosen`。変更の余地はない |
| E3 | 要選択者が 0 人（全員が確定済み） | 21 に入らず 22 へ（`skipToLock`） |
| E4 | 049 の持ち主が山札 0 枚 | ストップ確定。23 に入らない |
| E5 | 043 の対象が実質 0 人（他に引いたプレイヤーがいない等） | 2 人以上のドローが前提なので通常は起きない。対象がいなければ 31 に入らず自動 |
| E6 | 山札の上のカードが足りない（005・052 など） | あるだけ処理。選択の余地がなければ自動（§5.1） |
| E7 | 探査できる対象が 0 | 43 に入らず自動パス（ログ）。探査時効果（011・013）が使えるプレイヤーは 42 を経由してから判定 |
| E8 | 004 を獲得したが準備場に対象がない | 発動しない（45 に入らない） |
| E9 | 034 の候補が 0 | 発動しない（46 に入らない） |
| E10 | 厄除けのお守りで準備場が空 | 51 に入らない |
| E11 | 帰還フェイズ③でコスト 8 の山札が尽きた | 補充後に 60 へ（ラウンドを延長しない） |
| E12 | 未確認帯域を獲得した後の探査手番 | 残りのプレイヤーも手番を行う。未確認帯域は 1 枚なので他者は獲得できない |
| E13 | 離脱プレイヤーがアクティブな状態（31・35 など） | zombie が行動し非アクティブにする。残りの人だけで進行 |
| E14 | 052 / 005 / 010 の対象が山札 1 枚以下 | 選択が不要になる場合は自動。1 枚だけなら上に戻す |

## 未確定事項

### A. BGA の仕組みで実現方法が確認できない点

1.2 の U1〜U7 を参照（U1: 非アクティブな人のアクション受け付け、U2: 待機中の持ち時間、U3: リクエストの直列化、U4: private 状態への振り分け、U5: 終了状態 99 への遷移、U6: GAME 連鎖の上限、U7: クライアント状態の API）。いずれも Studio での実機確認が必要で、結果に応じて案 A（§4.3）に切り替える。

### B. ルール側の仕様書から決まらない点（作者への質問）

未確定のまま残っている番号: なし（B の No.1〜13 は 2026-10-14 の作者回答で全て確定。No.1〜6・8・10・12 は暫定案了承）。A の U1〜U7 は Studio での実機確認待ち。

他の仕様書の間に食い違いが見つかった点は「食い違い」と明記した。

| No. | 質問 | 暫定案 | 回答 |
| --- | --- | --- | --- |
| 1 | 049 の持ち主が選ぶ前に、他プレイヤーの選択を開示する（D9）。このとき、他プレイヤーの選択を「開示時点で確定」としてよいか。それとも、049 の持ち主が選び終えるまで他プレイヤーも変更できるのか（001 の「全員が選び終わるまで変更可能」の「全員」に 049 の持ち主を含めるか） | 開示時点で確定（開示後の変更は不可） | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 暫定案のとおり |
| 2 | 024 の「既に準備終了しているプレイヤー」に、**その回にストップを選んだプレイヤー**は含まれるか（010 例 5 は「この回より前に準備終了済み」の人のみ記載）。山札 0 枚の強制ストップの人はどうか。**食い違い**: 002 No.11 は「ストップを選んだプレイヤーのみ（ストップ以外の理由で終えた場合は含めない）」、001 §5 ①-2 / E1 は山札 0 枚を「実質ストップ」とする | その回にストップした人を含める。山札 0 枚の強制ストップの人も含める（山札が 0 枚なのでどのみち準備できず結果は同じ） | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 暫定案のとおり（その回にストップした人と山札 0 枚の強制ストップの人も「準備終了済み」に含む。002 No.11 と 001 の食い違いはこれで解消） |
| 3 | 012 の追加探査は、その手番で 1 枚以上探査した後にだけ使えるか。パスした場合でも使えるか | 1 枚以上探査した場合のみ | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 暫定案のとおり |
| 4 | 043 の「戻すか」の決定は、押した時点で確定か、全員が決めるまで変更可能か | 押した時点で確定 | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 暫定案のとおり |
| 5 | 選択肢が 1 つしかないプレイヤー（028 の「ドローしか選べない」、029、山札 0 枚、054 の強制）を、状態に入れずに自動確定してよいか。それとも、同じ操作（ボタンを押す）を全員にさせて時間差から情報が漏れるのを防ぐか | 自動確定（強制の理由は公開情報なので漏れる情報はない） | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 暫定案のとおり |
| 6 | 054 による準備終了の打ち消しの後、ストップ時に引いていた裏向きカードの扱い（001 Q-34）。この仕様書では別置き場に残したままにする | 別置き場に残す（帰還フェイズ②で山札に混ぜる） | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 別置き場に残す。001 Q-34 も同じ内容で確定 |
| 7 | 034 は裏向きの探査山札の上のカードも対象（G4 回答）。「[太陽系]または[天の川銀河]のみを持つか」は山札の上を見るまで分からない。山札の上を選んだときに条件を満たさないカードだった場合の扱い（獲得できずに終わるか、選び直すか、条件に合うカードだけが候補か） | 山札の上は、コスト 2 とコスト 4 の山札のみを候補にする（全カードが条件を満たすため） | 「条件に合わないことはないです。」（2026-10-14）。状態 46 に反映済み |
| 8 | コスト 8 の探査山札が、帰還フェイズ以外の探査時（011）や 034 の山札の上の獲得によって 0 枚になった場合も「尽きた」として終了条件を満たすか | 満たす（山札が 0 枚になった時点でフラグ。001 Q-19） | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 暫定案のとおり |
| 9 | 007 のロックは強制選択。離脱プレイヤー（zombie）が 007 を持っているとき、他者の探査を妨げないために「選択しない」にしてもよいか | zombie は選択しない（ルールからの逸脱を許容） | 確定（2026-10-14）: 作者「なるほど、BGAの仕様ですね。それは選ばなくていいです」。zombie は 007 の対象を選ばない（§7） |
| 10 | 進行度の式（§8）の係数と方式でよいか | §8 のとおり | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 暫定案のとおり |
| 11 | 055 の「自分のデッキ」の候補に、ストップ時に引いた裏向きの別置き場のカードを含めるか。含める場合、本人は中身を見て選べるか（009 §12 は本人にも券面を送らない方針） | 含める（デッキの一部）が、本人にも中身を見せず、枚数のみ（「裏向きカード n 枚から選ぶ」はせず、選択肢に入れない） | 「含める。自分のデッキは山札も準備場も含むため」（2026-10-14）。含めるかは確定。券面を本人に見せるかは No.13 |
| 12 | 010 の未確定事項（Q-1(a)、Q-8、Q-17、Q-22 の P0 相当）は 010 の回答を待つ | 010 の暫定案に従う | 暫定案了承（2026-10-14）。作者「案のままでいいので指摘しませんでした」。確定: 010 の暫定案に従う |
| 13 | 055 の候補にストップ時の裏向きカード（別置き場）を含める（No.11 の回答）。山札の内容を確認して選べる（002 No.19）ことと合わせると、055 を解決する時点で別置き場の裏向きカードの券面も本人に見せて選ばせることになる。見せてよいか（009 §12 の「本人にも券面を送らない」の例外になる） | 055 の解決中（状態 47）だけ、本人に券面を見せる。選び終えたら再び見せない。他プレイヤー・リプレイ・観戦には送らない | 確定（2026-10-14）: 作者の一般則「「デッキ」を参照する場合、常にデッキ（山札、準備場、裏向きのカード）全て見えます」。055 はデッキを参照するので、解決中（状態 47）は本人に別置き場の裏向きカードを含むデッキ全体の券面を見せる。ストップ時の裏向きカードは通常は本人にも見せず、デッキを参照する効果の解決中だけ見せる |

## 受け入れ条件

- [ ] 状態一覧（§2）が、ID・クラス名・種別・アクティブ・アクション・args・遷移を含み、001・010・011 の全手順を過不足なく覆っている。
- [ ] 状態遷移図（§3）が、準備のループ、ドロー時効果の解決ループ、探査手番のループ、追加探査、効果の割り込みを含む。
- [ ] 準備フェイズの同時選択と「全員が選び終わるまで変更可能」の実現方法が比較され、推奨と代替案への切替条件がある。
- [ ] プレイヤーの選択が要るドロー時効果（12 枚）の状態・アクション・args が決まっている。
- [ ] 探査時・探査中・獲得時効果で選択が要るものが列挙され、状態が割り当てられている。
- [ ] 全ての GAME 以外の状態に zombie の既定行動がある。
- [ ] 進行度の式がある。
- [ ] 状態ごとの非公開情報の方針がある。
- [ ] テスト観点が 3 人・4 人を含めて列挙されている。
- [ ] 各【確認】に URL がある。確認できなかった点が 1.2 にある。
- [ ] 作者への質問が暫定案つきの表になっている。
