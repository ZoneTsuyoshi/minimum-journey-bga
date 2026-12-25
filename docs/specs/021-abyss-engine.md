# 021: ABYSS のエンジン（段階 5C）

| 項目 | 内容 |
| --- | --- |
| ステータス | Approved（#117。未確定事項は暫定案で進める。No.14 は作者が回答（直す）。重要度の高い No.1〜3 は作者の回答待ち。2026-12-13） |
| 対応タスク | T-021 |
| 作成日 | 2026-12-13 |
| 関連仕様書 | 015（改訂版への移行計画。§2 人数とセットとゲームオプション）、016（改訂版のルール。§3-2・§3-3・§3-7・§4・§5）、017（改訂版のカードデータ。§6）、018（5A のエンジン）、020（5B の 2 人用 AI。§9 が 5C との接ぎ目）、022（ABYSS の UI。並行して作成中） |

## 目的

改訂版の ABYSS（整備場・新しい発動条件・コスト 10 の深淵・Unknown II／III・強弱のお守り・5〜6 人）を、BGA のサーバー側（PHP のエンジン・データ・状態・通知・ゲームオプション・テスト）でどう実装するかを決める。016・017 を写し直す文書ではなく、5A（018）・5B（020）の実装の上に、**何を足し、何を変え、何を変えないか**と、実装タスクの切り方を決める。

ABYSS のカード 56 種（探査カード 52・Unknown II・III・お守り（強）の両面 2）の効果は、1 枚ずつ「既存の仕組みで足りるか・新しく要るか・選択は誰が何を」まで落とす（§9）。裁定にも 016・017 にも書かれていない所は、推測で埋めず、暫定案と理由を付けて未確定事項に集める。

## スコープ

- 対象（5C のサーバー側）: ABYSS 56 種のカード定義の取り込み、整備場、新しい発動条件の解決、フェイズ別の変更、コスト 10・Unknown II／III、5〜6 人と（強）（弱）のお守り、ABYSS と 2 人用 AI、ゲームオプション、状態・データ・通知・統計、テスト、実装タスクの分割。
- 対象外:
  - 画面（JS・CSS・カード面・スプライト・プレビュー）の設計は **022**。この仕様書は、画面が必要とする `gamedatas` と通知の形だけを §16 の表で渡す。
  - BLUR・CREW & DUAL（016 のとおり対象外）。ただし、整備場・発動条件・優先度エンジンの形は、BLUR・CREW & DUAL の効果（整備中(帰還時)・整備中(準備開始時)・イベント・鑑定時など）を足せる形にし、塞がない（§2-4）。
  - 016・017・018・020 の書き換え（見つけた誤り・不足は §17 に書く）。
- この仕様書では実装しない。`src/`・`tests/`・`scripts/`・`data/` は変えない。

## 仕様

記法: 【確認】資料または公式ドキュメントに書いてある（場所を添える）、【実測】このリポジトリのコード・データを数えた、【未確認】確かめられなかった、【提案】この仕様書の案（決めるのは作者）。revision の裁定は `Q374` のように番号で引く（revision の `data/qa.csv`）。説明書の文章案は `ABYSS-3` のようにブロック ID で引く（`ideas/rulebook/05-text-abyss-blur.md`）。016 の優先度の一般則は R1〜R11、020 の接ぎ目は §9、018 の接ぎ目は S-1〜S-10。

### 1. 根拠と版

#### 1-1. 読んだ資料

revision は **読み取りだけ**で、書き込み・git の状態を変える操作はしていない。根拠にしたのは**コミット済みの内容**（`git show 07b9518:<ファイル>`）。revision の作業ツリーには未コミットの変更がある（`git status` で `artwork/` の画像などが M。A152 の 2 段目の優先度の差は 017 U-21 のとおり）が、`HEAD` は `07b9518`（2026-12-13 12:24 +0900）で、016・017 を合わせ直した版と同じ【実測】。

| 資料 | 版 | 使い方 |
| --- | --- | --- |
| `data/cards_v2.csv`（`ext = ABYSS` の 56 行、`ext = BASE` の 58 行） | `07b9518`。SHA-256 `61a411d8ef544a4dc0746dba582220d84aa12fe6e0dcf546736e3d1c7788b8a5`（017 §1 の記録と一致） | §9 の表の骨組み（ID・名前・コスト・発動条件・優先度・帰還整備）を機械的に作った |
| `data/qa.csv`（`set` が ABYSS・共通、ABYSS のカードを指すもの。status が 確認済み・公開済み・想定） | `07b9518`。SHA-256 `49de2236063bb532d6518fc4daf5f549ba10bb7953b1222e9babd66a6b607853`（904 行。ABYSS が 23 行、共通が 71 行、ほか） | 裁定。§9 のカード別の Q 番号は 017 §6.6 から |
| `ideas/rulebook/05-text-abyss-blur.md`（`ABYSS-1`・`ABYSS-3`・`ABYSS-4`・`ABYSS-5`・`ABYSS-7`・`ABYSS-8`・`SETUP-2`・`SETUP-3`・`RET-1`・`END-2`・`TWO-1`） | `07b9518`。SHA-256 の先頭 `24fc8920b79b8f0e` | 手順の確認。16 の写しと食い違いがないことを確かめた |
| `data/amulets.csv`・`data/en/cards.csv` | `07b9518` | お守りの表裏と強弱（157⇔158 が弱、A155⇔A156 が強）。A101〜A156 の英名 |
| `docs/priority.md`・`docs/glossary.md`・`docs/rules-summary.md`・`data/en/terms.csv`・`ideas/rulebook/03-abyss-blur.md`・`ideas/design/06-priority.md` | **直接は読み直していない**【未確認】 | 016 §1-3 が `07b9518` と `1f00644` の差がない（または STANDARD・ABYSS に効かない）ことを確かめている。021 は 016・017 経由で使った |
| シミュレータ（`scripts/sim/`） | 読んでいない | 根拠にしない（指示のとおり） |

#### 1-2. BGA の公式ドキュメント（確認日 2026-12-13）

| ページ | 確かめたこと |
| --- | --- |
| ゲームオプション <https://doc.studio.boardgamearena.com/framework-documentation/back-end/table-options/> | オプション ID は 100〜199。**一度使った ID は変えず、削除した ID も使い回さない**【確認】。`displaycondition` は `minplayers`（**人数の配列も取れる**）・`maxplayers`・`otheroption`（`id` と `value`）・`otheroptionisnot`、`displayconditionoperand` は `and`（既定）か `or`。`startcondition` は値ごとの開始条件で、`minplayers` は配列不可。`notdisplayedmessage` は条件で隠したときにセレクタの代わりに出す文。`level` は `base`・`major`（ゲームに 1 つだけ。上部の専用の見せ方）・`additional`（既定で隠れる）。`default` は作成時の値。**値の ID を後から変えてよいかは書かれていない**【未確認】。隠れているオプションを `tableOptions->get` で読んだときの値も書かれていない【未確認】 → サーバーは 5〜6 人のとき、オプションの値によらず ABYSS・コスト 10 を入れる（§12） |
| ゲーム情報 <https://doc.studio.boardgamearena.com/framework-documentation/back-end/game-meta-information/> | `suggest_player_number`（人数 1 つか null。省略すると自動ロビーは最小の人数から試す。Elo の K 係数の上限にも使う）、`not_recommend_player_number`（配列か null）、`player_colors`（最大人数より多くてよい）。**`players`（対応人数）の項目の説明はこのページにない**【未確認】（020 §1-2 と同じ）。5A・5B の `[3, 4]`→`[2, 3, 4]` と同じ書式で `[2, 3, 4, 5, 6]` と書く（§12） |
| DB のモデル <https://doc.studio.boardgamearena.com/framework-documentation/back-end/game-database-model/> | `dbmodel.sql` は新しいテーブルの作成時に実行。既存のテーブルへの変更は `upgradeTableDb($fromVersion)` で `applyDbUpgradeToAllDB`（テーブル名に `DBPREFIX_`）。進行中のテーブルの扱いは詳しく書かれていない【確認】。**`player`・`global`・`stats`・`gamelog`・`bga_*` は BGA の内部のテーブルで、「スキーマを変えてはならない」「ゲームのコードから直接問い合わせない（フレームワークの API を通す）」**と書かれている【確認】。**列を足すことがこの「変える」に当たるかは、ページに書かれていない**（`ALTER TABLE player ADD` の例も、禁止の明記もない）【未確認】。5A の `dbmodel.sql` は `player` に `ALTER TABLE ... ADD` で 4 列を足し、`PlayerValues` と `Game.php` が `player` を直接 SQL で読み書きしている【実測】（020 §12 が指摘済み。5C は足さない。扱いは未確定 No.14） |
| 統計 <https://doc.studio.boardgamearena.com/framework-documentation/back-end/game-statistics/> | 型は `int`・`float`・`bool`。**ID は 10 以上。ID を変えると履歴が消え、削除した ID は使い回さない**。初期化は `setupNewGame`。**変種でだけ使う統計は、その変種のときだけ初期化する**（初期化しなければ「-」、0 で初期化すると平均に入る）。公開後の変更が進行中のゲームに及ぼす影響は、別のページ（公開後の変更）を見るよう書かれているだけ【未確認】 |
| メインのゲームロジック <https://doc.studio.boardgamearena.com/framework-documentation/back-end/main-game-logic/> | `nextState` は現在の状態の `transitions` にあるラベルだけ。`jumpToState` は例外用。多重アクティブ（`setAllPlayersMultiactive`・`setPlayersMultiactive`・`setPlayerNonMultiactive`・`getActivePlayerList`・`isPlayerActive`）。GAME 状態では `getActivePlayerList` が空。**多重アクティブの状態は undo の対象外**。ゾンビは各状態クラスに書く（`zombie`）。詳しいページへのリンクは他にある（プレイヤー・notify・globals・tableOptions・playerScore・logs・debug など） |

5A・5B で確かめた他のページ（`players`・`notify`・`playerScore`・Zombie mode・Guidelines など）の結論は 018・020 の §1 のまま使う。**この仕様書の範囲で確かめられなかったこと**: (a) `players` に 5・6 を足してよいか、Elo が 5〜6 人でも付くか（Studio で確かめる。作者の作業）、(b) 多重アクティブの状態で `getArgs` の `_private` を使う細部（5A の実績に頼る）、(c) 隠したオプションの値。

#### 1-3. 公式ドキュメントから言えること

- オプション 103〜106 は、5A（018 §10-2）が予約した番号をそのまま使える。5〜6 人のときに ABYSS 系のオプションを隠す書き方（`displaycondition` の `maxplayers`・`minplayers` の配列）は公式にある。
- **5C は `dbmodel.sql` を変えなくてよい**（§13-2）。進行中のテーブルのスキーマ変更（`upgradeTableDb`）は要らず、`player` テーブルにも触れない。
- 5C で増える統計は「変種でだけ初期化」の決まりに従う（§13-4）。

### 2. 5A・5B のコードで、変える所・変えない所

#### 2-1. 変えない所

- 状態の ID・遷移名（5A・5B。10〜60・70・99）、既存の通知の名前と args の意味、統計の ID（10〜37）、オプション 100〜102、`player` テーブル、`card` の列。
- **2〜4 人の STANDARD のゲームの挙動**。ABYSS はオプション 103 で入れたときだけ、5〜6 人は `players` を広げるまで通らない（§15-3）。
- `gameinfos.jsonc` の `players` は現在 `[2, 3, 4]`、`suggest_player_number` は `3`【実測】。

#### 2-2. 018 §2-3・020 §9 の接ぎ目が実際に使えるか

| 接ぎ目 | 現状【実測】 | 判定 |
| --- | --- | --- |
| S-1 発動条件 | `Material/Trigger.php` に `Draw`・`PowerChange`・`FameChange`・`Gain`・`Exploring`・`ExploreStart`・`Return`・`Banish`・`Dock`・`Docked`・`Prepping` の 11 個が**すでにある**。`EffectDefinition` に `dockedInner` がある | 使える。足すものは `EffectKind` と `ExploringStage::Reaction`（§4） |
| S-2 優先度の表 | `Flow/DrawPriorities.php`（86 行）に優先度→処理の表。探査力変動は `PowerMod` | 使える。ただし**表は「ドロー時」専用**。帰還時・探査開始時には同じ形の表が要る（§6-6） |
| S-3 探査開始時 | `Flow/ExploreStartEffects::resolve()`（22 行）が空で、`ExplorePhase.php` 77 行から呼ばれる | 使える。中身を実装する（§6-4）。引数がないので、席順・お守り・準備場を渡す形に直す |
| S-4 場所 | `Data/Zone.php` に `Void` はあるが `Dock` はない。`Zone::deckZones()` は `[Deck, Prep, Acquired, Facedown]` | 使える。`Dock` を足して `deckZones()` に入れる。ただし `deckZones()` を使わない所がある可能性は §5-3 の確認項目 |
| S-5 コスト | `GameSetup::EXPLORE_COSTS = [2, 4, 6, 8]`、`farthestCost()` が最大を返し、`farthest_pile_initial` がグローバル値にある。`GameSetup::QUOTAS`・`ROW_SIZES` は 2〜6 人・コスト 2〜10 の全部がデータとして**すでにある** | 使える。コスト 10 を足すだけで終了条件が動く（§7） |
| S-6 お守り | `CardRepository::amuletHolders(): list<int>`（265 行）がある。**ただし `ReturnPhase::moveCharmStep` は `list(Zone::Amulet)[0]`（1 枚）と `CardKey::WardCharm` を直書き**している | 半分使える。1 枚の前提が `ReturnPhase`・`BoardView`（`charm` が 1 つのオブジェクト）・`ExploreOutputCalculator`・`FameTotals`・`GameSetup` にある（`Zone::Amulet` を使う 6 ファイル・7 か所）。§8 で直す |
| S-7 人数 | `GameSetup::SUPPORTED_PLAYER_COUNTS = [3, 4]`（席の数） | 使える。`[3, 4, 5, 6]` に広げる |
| S-8 状態 ID | 25〜29・54〜59 は未使用、70 は 5B の `ExploreAiTurn` | 使える（§13-1） |
| S-9 通知 | `cardsRemoved` に `to = 'void'`。`cardDocked` の名前だけ予約 | 使える（§13-3） |
| S-10 探査列の位置 | スロット 0 が探査山札から最も遠い端。`rowAppendSlot` がある | 使える。コスト 10 の列も同じ |
| 020 §9 AI | `Ai/AiEffectPolicy`（68 行。`skipsOptional`・`peekAction`・`lockTarget`・`rigTarget`・`freeAcquireTarget`・`deckExclusion`）、`Ai/LiteralAiEffectPolicy`（82 行） | 使える。メソッドを足す（§11） |

つまり、**型・表・定数の接ぎ目は予定どおり使える**。使えない（直す）のは、「お守りは 1 枚」「ドロー時だけの優先度の表」「`CardDefinitions` の全カードが常に入る前提」の 3 つ。

#### 2-3. 変える所の全体像【実測・見積り】

数字は `find src/modules/php -name '*.php' | xargs cat | wc -l` が 12,421 行・111 ファイル（状態クラス 27）、テストが `ls tests/Unit tests/Integration | grep -c Test` で 48 ファイル。

| 区分 | 内容 | 主なファイル（行数） | 規模 |
| --- | --- | --- | --- |
| A. カード定義 | 取り込みスクリプトを ABYSS に広げ、`CardDefinitions`・`CardTexts`・`CardKey` に 56 種を足す。`CardDefinition::set`、`Symbol::Abyss` | `scripts/import-revised-cards.mjs`（650）・`card-registry.json`（64）・`card-effects.json`（740）・`check-card-definitions.mjs`（165）・`Material/CardDefinitions.php`（349）・`CardKey.php`（187）・`CardTexts.php`（475） | 中 |
| B. データの形 | `EffectKind` の追加、`ExploringStage::Reaction`、`EffectDefinition` に条件・対象の項目 | `Material/EffectDefinition.php`（81）・`EffectKind.php`（36） | 小〜中 |
| C. 整備場 | `Zone::Dock`、デッキの定義、整備・縦横・動かす処理、効果の源（準備場・整備場・お守り）の統一 | `Data/Zone.php`・`CardRepository.php`（425）・`Flow/FameTotals.php`（134）・`FinalScorer.php`（136）・`CardRemoval.php`（54）・新規 `Flow/Dock*.php`・`Flow/EffectSources.php` | 大 |
| D. 効果の実行 | 選択を要求する汎用の状態、イベント（獲得・除外・整備）の入れ子 | `Flow/AcquirePhase.php`（491）・`DrawEffects.php`（391）・`DrawResolver.php`（1,236）・新規 `Flow/EffectRunner.php` ほか・状態 3〜5 個 | 大 |
| E. フェイズ | 準備中・ストップ→ドロー・探査開始時・探査中の抑止・帰還（帰還時・帰還整備・縦横・シャッフル後）・コスト 10・終了条件・同点 | `Flow/PrepClassifier.php`（145）・`PrepPhase.php`（395）・`ExplorePhase.php`（638）・`ExploreOrder.php`（39）・`CostContext.php`（89）・`ReturnPhase.php`（341）・`FinalScorer.php` | 大 |
| F. お守り（強・弱） | 2 枚、移動、獲得時の同時解決、解決の順の基準 | `ReturnPhase.php`・`CharmTransfer.php`（36）・`BoardView.php`（99）・`GameSetup.php`（200） | 中 |
| G. セットアップ・オプション | ABYSS の選び方、コスト 10、Unknown II／III、5〜6 人 | `Setup/GameSetup.php`・`gameoptions.jsonc`・`gameinfos.jsonc` | 中 |
| H. AI | ABYSS の強制の選択 | `Ai/AiEffectPolicy.php`・`LiteralAiEffectPolicy.php` | 小 |
| I. 統計・進行度 | 統計 3〜4 個、`end_reason`、進行度 | `Stats/StatsRecorder.php`（240）・`stats.jsonc` | 小 |

見積り: 変える PHP は 30 ファイル前後、新しい PHP は 12〜15 ファイル、状態クラスは 5 個前後、`card-effects.json` は 56 種ぶん（+約 800 行）、テストは新規 10 ファイル前後と既存の十数ファイルの追加【見積り】。5A（PR #87〜#105 の 19 本）の約半分。**PHP だけで、JS・CSS は 022**。

#### 2-4. BLUR・CREW & DUAL を塞がない

- 整備場は `Zone::Dock`（持ち主ごと）。BLUR の準備開始時・CREW & DUAL の聖域などが整備場を参照しても、データの形は足りる。
- 発動条件の定義に `Docked` + `dockedInner`（中の発動条件）を持つ形は 5A のまま。`Prepping`・`Return` に加えて、BLUR・CREW の `整備中(帰還時)`・`整備中(準備開始時)` は `dockedInner` に値を足すだけ（今は `Trigger` にない値は足さない）。
- 優先度のエンジンは、タイミングごとの「優先度→処理」の表（§6-6）にして、BLUR の準備開始時・イベント公開時を後から足せる形にする。

### 3. カードの取り込みを ABYSS に広げる

#### 3-1. いまの取り込み【実測】

- `scripts/import-revised-cards.mjs` は 92 行目で `csv('data/cards_v2.csv').filter((r) => r.ext === 'BASE')` として **STANDARD の 58 種だけ**を読む。登録簿 `scripts/card-registry.json` は 58 種（`version: 1`、`revisionCommit`、`cards[].{typeId, key, v1, lastId}`）。`card-effects.json` は key をキーに効果（`trigger`・`priority`・`kind`・`params`・`choice`・`exploringStage` など）を手で書く表。
- `scripts/check-card-definitions.mjs` は 017 の §4.1・§4.2 の表（STANDARD）と生成物を突き合わせる。
- `CardDefinitions::get(string $cardNo)` は typeId を `sprintf('%03d', …)` した文字列で引く（4 桁の `1001` も `%03d` で壊れない）。`byCost()`・`bySymbol()`・`byTrigger()`・`byCategory()` は**全カード**から引く【実測】。`GameSetup::createExploreDecks` は `CardDefinitions::byCost($cost)` から規定枚数を選ぶ。

#### 3-2. 案の比較

| 案 | 内容 | 長所 | 短所 |
| --- | --- | --- | --- |
| **I-1（推す）同じスクリプト・同じ生成物に ABYSS を足す** | `ext` が `BASE` か `ABYSS` の行を読み、登録簿に ABYSS 56 種を足す。`CardDefinition` に `set`（`standard`／`abyss`）を足す。`CardDefinitions::byCost()` などは `set` で絞る引数を取る | 取り込みの手順・`check:cards`・登録簿が 1 つのまま。018 §3-3 が予約した範囲（ABYSS は `1000 + v1`）をそのまま使える | `CardDefinitions.php` が約 2 倍（349 → 約 700 行）。`byCost` などを呼ぶ全ての所が `set` を意識する |
| I-2 ABYSS だけ別のクラス（`AbyssDefinitions`） | 生成物を分ける | 5A の生成物が変わらない | `CardKey`・`CardDefinitions::get` が 2 か所を見る。typeId の一意性の検査が 2 か所。同じ `Material/` の中で二重になる |

【提案】I-1。`set` を持たせるのは、**ABYSS を入れないゲームで ABYSS のカードを作らない**ための 1 か所の判定にするため（`GameSetup`・ドロー時の観測衛星の候補・`CardDefinitions::totalCount()` のテスト）。

#### 3-3. ID と typeId（ID が動いても壊れない形）

- **typeId** は 018 §3-3 のとおり、ABYSS は `1000 + v1 の数値`（`A001` → 1001 … `A056` → 1056）【確認】。`card.card_no` は `SMALLINT UNSIGNED`（最大 65,535）で収まる【実測】。`v1` は `card_renumber.csv` の `v1` 列（`A001`〜`A056`）で、今回の ID の付け替え（A119・A120・A121・A127・A128・A129。017 §1）の前後で**変わらない**【実測】。付け替えで変わるのは `lastId`（印刷の ID）だけで、取り込みは「ID の変更」として報告して続ける（018 §3-4 の 3）。
- **key（slug）** は 017 §6.1 の「暫定識別子」を登録簿の初回の値にする（114 種で一意。017 §3.9）。一度登録したら英名が変わっても変えない。
- 印刷の ID は文字列（`A121`）。`CardDefinition::$printedId` に持つ（5A のまま）。**ABYSS の `cardNo`（typeId の文字列）は `'1001'`〜`'1056'`** になり、`CardKey::fromTypeId(1001)` で引く。`FinalScorer::earthCount` のような `sprintf('%03d', $cardNo)` は 4 桁でも動く【実測】ので直さなくてよい。
- 区分（`CardCategory`）は 017 §3.1 の `kind`・`subtype`・所属から決める 5A の作りのまま。**A153・A154 は Unknown 区分、A155・A156 はお守り区分**。
- `Symbol` に `Abyss`（値 `'ABYSS'`。017 §3.2 の `abyss`）を足す。取り込みスクリプトの `SYMBOL_CASE`・`check-card-definitions.mjs` の `SYMBOL_CASE` にも足す。

#### 3-4. 取り込みスクリプトの変更

| 項目 | 変更 |
| --- | --- |
| 入力 | 同じ（`--source`・`--registry`・`--check`）。`data/amulets.csv` を読んで、お守りの表裏（`back`）と強弱（`strength`）を登録簿・定義に持たせる（§8-1） |
| 行の選び方 | `r.ext === 'BASE' \|\| r.ext === 'ABYSS'`。`BLUR`・`CREW`・`DOUBLE`・`UNUSED(-1)` は読まない（読まないことのテストを足す） |
| 登録簿 | `version` を 2 に上げ、カードに `set`（`standard`／`abyss`）を足す。ABYSS は `typeId = 1000 + v1` |
| `card-effects.json` | key ごとの手書き表を ABYSS 56 種ぶん足す（§9 の表が下書き。「効果の種別」「選択」「params」）。CSV の `t`・`p` と突き合わせて食い違えば失敗（5A と同じ） |
| 発動条件の変換表 | `explore-start`→`ExploreStart`、`return`→`Return`、`exclude`→`Banish`、`maintain`→`Dock`、`maintaining`→`Docked`（`dockedInner = null`）、`maintaining:draw`→`Docked`＋`Draw`、`maintaining:power-change`→`Docked`＋`PowerChange`、`maintaining:exploring`→`Docked`＋`Exploring`、`maintaining:gain`→`Docked`＋`Gain`、`maintaining:preparing`→`Docked`＋`Prepping`（018 §4-1 の変換表の続き） |
| 帰還整備 | `return_maintain = 1` を `CardDefinition::$returnDock`（bool）に。19 枚（017 §3.6）。生成物の件数を `check:cards` で検査 |
| 出力 | `CardDefinitions.php`・`CardTexts.php`・`CardKey.php`・登録簿（`FaceCells.php` は 022・`import-revised-faces.mjs` の範囲） |
| `--check` | 同じ。ABYSS を足した生成物が CSV から作り直せること |

#### 3-4b. 実装（I-40）で決まったこと

- 取り込みの元は、revision の作業ツリーではなく、**コミット済みの内容**（`git archive <版> data` で取り出したコピー）を `--source` に渡し、版は `--source-commit` で記録する（作業ツリーに未コミットの変更があるため。017 U-21）。取り込んだ版は `07b9518`。
- `CardDefinitions::all()`・`byCost()`・`bySymbol()`・`byCategory()`・`byTrigger()`・`totalCount()` は、**既定で STANDARD だけ**を返す（引数 `CardSet::Abyss` か `null`（全セット）で広がる）。`get()`・`getById()` はセットによらず引ける。一覧を引く呼び出し側は `GameSetup`（探査山札）と `CardInfoView`（画面の `cardInfo`）の 2 か所で、どちらも既定のまま。
- 注意: `all(null)` のキーは、ABYSS のぶん（`'1001'` 以上）だけ PHP が整数に変える。キーを使う側は文字列に直す。STANDARD のコスト 10 は Unknown（156）なので、`byCost(10)` の既定は Unknown だけを返す。
- `card-effects.json` の ABYSS のぶんは**下書き**（`CARD_DISPOSE` の `source`・`then` の語彙、`FAME_BONUS` の数え方の名前などは I-40 で仮に決めた）。動きを実装するタスク（I-43〜I-45）で直してよい。`choice`（選択の状態）は、状態が決まる I-43 以降で付ける。
- A148 の帰還時の効果の元は**準備場**（§4-2・§9-3。§9-2 の表の「元が整備場」は誤記）。
- `EffectDefinition::stopsPowerChange()` は、A144（`higher_of`）を「止める書き換え」に数えない（121 の判定は変わらない）。
- `check-sprites.mjs` の「効果文のトークンが画面にあるか」の検査は、ABYSS のカードを除いている。画面が ABYSS を使い始める 022 の I-62 で戻す。

#### 3-5. `check:cards` の拡張

5A の 4 つの検査（018 §3-6）に、次を足す。いずれも revision の CSV がなくても走る（017 の表を読む）。

1. **017 §6.1・§6.2 の表と生成物の一致**（ID・所属・コスト・探査力・名声・帰還整備・発動条件・優先度）。`check-card-definitions.mjs` は 017 §4.1・§4.2（STANDARD）を読んでいたので、§6.1・§6.2 の表（列の並びが少し違う）を読む関数を足す。
2. ABYSS の探査コスト別の枚数（2: 13、4: 8、6: 8、8: 7、10: 16）・Unknown 2・お守り 2・合計 56。STANDARD とあわせた探査カードの数が、全人数の規定枚数に足りること（016 §3-9。コスト 2 は 28 ≥ 21、10 は 16 ≥ 12）。
3. `typeId` の範囲（STANDARD 1〜58、ABYSS 1001〜1056）と一意性、`key` の一意性。
4. 帰還整備のバッジが 19 枚で、017 §3.6 の ID の並びと一致。
5. 全カードの `EffectDefinition` が `check-effects` の規則を満たす（`EffectKind` が列挙にある、`trigger`・`dockedInner` の組が許される組、優先度が 1〜6）。

### 4. データの形

#### 4-1. 発動条件（`Trigger`）と探査中の段階

- `Trigger` は 5A のまま（11 個）。**足さない**。
- `ExploringStage` に `Reaction` を足す【提案】。値は `START_ACTION`（手番の初めに 1 回）・`ONGOING`（手番の間ずっと）・`REACTION`（「〜したら」。獲得したときなど、起きたときに働く）。ABYSS では A107（獲得したカードを任意整備）が `REACTION`。5A の STANDARD の探査中にはない形（113・115 は `START_ACTION`）。
- 整備中(…) は `Docked` + `dockedInner`。`dockedInner` の値は `Draw`・`PowerChange`・`Exploring`・`Gain`・`Prepping`・null（ずっと）の 6 通り（017 §3.4）。
- **整備中(…) が働く条件**（016 No.12 の確定のとおり）: 整備場にあるとき縦・横とも働く。置かれた後のタイミングから働く。整備中(帰還時) は ABYSS のカードにない（BLUR・CREW & DUAL のみ）ので実装しない。

#### 4-2. `EffectKind` の案の比較

ABYSS の 56 種のうち、効果のあるカードは 54 枚。効果を既存の `EffectKind` に載せるか、新しい種別を足すか。

| 案 | 内容 | 長所 | 短所 |
| --- | --- | --- | --- |
| **E-1（推す）移動の汎用 + 個別の静的な効果** | 「カードを動かす」系は汎用の `CARD_DISPOSE`（元・条件・枚数・行き先・後処理をパラメーターに持つ）に統一する。そのほか（コストの増減・抑止・ドロー時を 2 回にする・お守りなど）は、効果ごとの個別の種別にする | 動かす系は ABYSS の過半数（§9 の表で `CARD_DISPOSE` を使うカードが 20 枚近く）。選択の状態・AI の動き・通知・テストを 1 か所にまとめられる。パラメーターは `card-effects.json` に書ける | `CARD_DISPOSE` のパラメーターの設計が重い（元・条件・枚数の種類・行き先・後処理が組み合わさる）。実行系（`EffectRunner`）は 1 つの大きな関数になりやすい |
| E-2 カードごとの個別の種別 | 56 種ぶんの `EffectKind` を足す | 1 種類 1 実装で、読むのは簡単 | 種別が 40 個以上になる。AI・通知・テストが種別ごとに散る。BLUR・CREW & DUAL でさらに増える |
| E-3 カードキーで分岐（`switch (CardKey)`） | `EffectKind` を足さずに、定義の `kind` を `CUSTOM` にして、実行時にカードで分ける | 追加が最小 | データ駆動でなくなる。`check:cards` で効果の整合を検査できない。018 §3-5 の「数字のリテラルをやめる」の方針と逆向き |

【提案】E-1。`CARD_DISPOSE` が表す形は次のとおり。

| パラメーター | 値 | 例 |
| --- | --- | --- |
| `source` | `rig`（準備場。`filter` で絞る）・`deck`（デッキ。整備場を含むか `includeDock`）・`deckTop`（山札の上 N 枚）・`void`・`gained`（獲得したカード）・`self`・`prev`（直前） | A101: `rig`＋地球、A104: `deckTop(1)`、A133: `void` |
| `filter` | 所属・表向き・コスト・「[名声変動]を持つ」など | A105: 地球 |
| `count` | `{exact: n}`・`{upTo: n}`・`any`・`optional`（0 か 1） | A146: `upTo 4`、A101: `any` |
| `dest` | `dock`・`banish`・`deckTop`・`deckBottom`・`rig`・`rowSwap` の 1 つか組（各カードに行き先を選ぶ） | A147: 4 択を各カードに、A156: `dock`か`banish` |
| `then` | `shuffleDeck`・`refill(n)`・`dockMore`（A131 の整備場→山札の上）など | A105: `shuffleDeck` |

そのほかの新しい `EffectKind`（18 個）と、拡張する既存の `EffectKind`（8 個）は §9 の表の「効果の種別（案）」の列で示す。**新設 18**: `CARD_DISPOSE`・`DOCK_TURN`・`DOCK_MOVE`・`REFILL`・`GAIN_TO_TOP`・`LOOK_TOP_ANYTIME`・`AMULET_FLIP`・`AMULET_POWER`・`DRAW_TWICE`・`PREP_STOP_TO_DRAW`・`DOCK_SWAP_PREP`・`TURN_ORDER_AMONG_EQUAL`・`ALL_OPTIONAL`・`DECK_BOTTOM_REFILL`・`SUPPRESS_OTHERS`・`POWER_BOOST_FILTER`・`ADDITIONAL_GAIN_ON_GAIN`・`PREP_LATE_ALWAYS`。**拡張 8**: `DECK_TOP_PEEK`（行き先に整備場・除外）・`COST_MODIFIER`（`condition`・所属）・`POWER_SELF_BONUS`（`DOCK_COUNT`・`SYMBOL_AT_MOST`・種類数の rule）・`POWER_REWRITE`（`higher_of`）・`FAME_BONUS`（`per`・除外場・名声変動の数など）・`EXCLUDE_FROM_DECK`（枚数）・`DECK_SEARCH_TO_TOP`（枚数 2）・`MARK_TOP_AFTER_SHUFFLE`（元が準備場の帰還時）。【実測】5A の `EffectKind` は 24 種（36 行）。

#### 4-3. `EffectDefinition` に足す項目

| 項目 | 型 | 内容 |
| --- | --- | --- |
| `returnDock` | `bool`（`CardDefinition` の項目） | 帰還整備のバッジ。効果ではなくカードの属性（17 の `return_maintain`）。効果文のない `status = no-effect` のカードにはない |
| `condition` | `?array` | 効果が働く条件（例: `{dock: 'empty'}`・`{dock: 'most'}`・`{round: '>=2'}`）。`COST_MODIFIER`・`POWER_SELF_BONUS` が読む |
| `targets` | `?array` | `SUPPRESS_OTHERS` の止める対象（`draw`・`explore-start`・`exploring`・`power-rise`） |
| `stage` | （既存の `exploringStage`） | `Reaction` を足す |

`optional`・`choice`・`supersetOf`・`suppressRule` は 5A のまま。**優先度は 1〜6 の既存の `priority`**（017 の `p`。空なら 2）。

#### 4-4. 帰還整備のバッジ

- 帰還整備は**優先度 2 の帰還フェイズの処理**（016 §3-7 の手順 1）として、`returnDock = true` のカードが準備場に（横向きでなく）あるとき、整備場に横向きで置く（ABYSS-3 の注: 縦向きで置いてもよいが、016 §3-7 の手順 3（山札の作り直し）の混ぜから外すために**横向きで置いて、山札の作り直しの後に縦にする**。結果が同じで、混ぜる処理が「縦向きだけを混ぜる」だけで済む）。優先度 2 は、作者が確認した（2026-12-14:「帰還整備は優先度2でok」。016 §3-7）。
- 任意でなければ必ず行う。A128（簡易無重力スフィア）が整備場にあるとき（準備場の効果がすべて任意）だけ、本人が選ぶ（Q343）。
- 準備失敗で横向きになったカードは整備しない（Q081）。何かの部品（146）と横のカードが帰還整備を持つなら、2 枚とも整備し、整備場ではそれぞれ 1 枚（Q362・Q479）。
- 整備場に置かれたカードは**別の 1 枚ずつ**になる。付加カードの関係（`attached`）は解く。

### 5. 整備場

#### 5-1. データ

| 項目 | 内容 |
| --- | --- |
| 置き場所 | `Zone::Dock`（値 `'dock'`）。`card_location_arg` = 持ち主のプレイヤー ID。`card_order` = 整備した順（先が小さい。左から並べる。020 の AI が「いちばん左」で使う）。`card_sideways` = 1 なら横向き、0 なら縦向き |
| 準備場の横向きとの違い | 準備場の `card_sideways` は「準備失敗で横向き」（`Zone::Prep`）。整備場の横向きは別の意味。ゾーンが違うので同じ列を使って衝突しない（列の意味の説明を `dbmodel.sql` のコメントに足す。**列の追加はない**） |
| 公開 | 整備場は全員に表向きで見える（カードの券面・縦横）。`getAllDatas`・通知で全員に出す |
| デッキ | `Zone::deckZones()` に `Dock` を入れる（山札・準備場・獲得したカード・裏向き・**整備場**）。お守りは入れない（016 §2-2） |
| 順の入れ替え | 動かす・向きを変えるときは `card_order` を変えない。整備場から出て戻ったカードは最後尾 |

#### 5-2. デッキに整備場が入ることで変わる所

| 対象 | 変更 |
| --- | --- |
| `FameTotals`・`FinalScorer`・`StatsRecorder`（`deck_size_final`・`deck_*`） | `Zone::deckZones()` から引いている所は自動。引いていない所（直接 `Zone::Deck` などを書いている所）があれば直す。**§5-3 の確認項目**で洗い出す |
| 155 ブラックホール発生機・A133・A142・A146・A149・A156 の「デッキの N 枚」 | 候補にデッキ（山札・準備場・獲得したカード・整備場）。**整備する効果は整備場のカードを選べない**（Q521）。除外する効果は整備場のカードも選べる（017 U-18 の暫定案）。`DeckExcludeChoice`（47）の候補に整備場を足す |
| お守りの名声 | 変更なし（カードの印字。強は 2、弱は 1） |
| 山札の作り直し | §6-7。整備場の縦のカードを混ぜる |
| 山札の一覧（オプション 102） | 本人の山札だけ（整備場は公開なので別に見える）。`DrawPileView` は変えない |
| 名声変動の「デッキの〜」（A130・A137〜A142） | 整備場を含むデッキで数える（`FameModifiers` が `deckZones()` から引く） |
| 最終得点のデッキ全体の公開 | `finalDecks` に整備場のカードも含める |

#### 5-2b. 実装（I-42）で決まったこと

- 部品は `Flow/DockService`: `dock()`（整備場の最後尾に横向きで置く。元の場所ごとに `cardDocked`。除外場からのときは先に `cardLeftVoid`）、`turn()`（縦 ⇔ 横。`dockTurned`。順は変えない。帰還で縦にするときは `reason: 'return'`）、`moveOut()`（山札の上・準備場・探査列との交換。`dockMoved`）、`counters()`。**整備時の効果（A114）は、呼び出し側が `dock()` の戻り値を受けた直後に積む**（I-43）。
- 整備場の効果の源は `EffectSources::forPlayer(..., withDock: true)`（既定は false。準備場の後・お守りの前に、整備した順で返す）。整備中の効果が探査中の段階を持たないときは「常時」として扱う【暫定。I-44b で確定】。
- 既存の通知に足す args（`countersUpdate` の `dockCount` など）は、**ABYSS を入れたゲーム（グローバル値 `abyss` が true）のときだけ**足す。ABYSS を入れていないゲームの通知は 1 字も変わらない（通しのテストの全ゲームのハッシュが一致）。`getAllDatas` の `players[id].dock`・`dockCount` は、ABYSS を入れていなくても常に出す（空の配列と 0）。
- 通知の `from` は、裏向きのカードを整備したときも `deck`（§13-3 に `facedown` の値はない）。`cardLeftVoid` にも、効果から起きたときは `source`・`source_card_id` を載せる。除外場から整備場に戻ると名声が変わるので、名声の合計を送り直す通知の一覧に `cardLeftVoid` を足した。
- 山札の上へ動かしたカード（`dockMoved` の `deckTop`）は ID を付け替えない（既存の「山札の上に置く」と同じ）。探査列との交換（`rowSwap`）の「同じコスト」の検査は、効果の側（I-44b）で行う。
- **何かの部品（146）の付加カード**: I-42 の `dock()` は、付加カードを宿主と同じ順・同じ向きで整備場に置く。裁定は「整備場では別々の 1 枚」（Q362・Q479。§10）なので、**帰還整備を実装する I-45 で、別々の順を持つ 2 枚として置く形に直す**。
- 通知のログの英語（022 I-70 で確定: `docks`・`turns … sideways in their dock`・`turns … upright in their dock`）。用語は 022 の I-70 で決める（「sideways」は古い用語の検査に当たるので使っていない。022 §4-4 の「Sideways」「Upright」も、そのときに検査と合わせて決める）。

#### 5-3. 実装前の確認項目【未確認】

I-40（§15）の最初に次を `grep` で洗い出して、一覧にする。

- `Zone::Deck`・`Zone::Prep`・`Zone::Acquired`・`Zone::Facedown` を直接並べている所（`deckZones()` を使っていない所）。
- `card_location` が `'prep'` などの文字列で書かれている SQL（`CardRepository`・テストの fixture）。
- 5A の `BoardView`・`ReturnPhase::cardView` など、場所を列挙して出力している所。

### 6. フェイズ別の変更（016 §3-3・§3-7 を状態と処理の順に落とす）

#### 6-0. 効果の源の統一（`EffectSources`）【提案】

5A は、効果の源（準備場のカード・お守り・付加カード・借りた効果）を、`DrawResolver`・`PowerMod`・`CostContext`・`FameModifiers` がそれぞれ読む。ABYSS は**整備場**が源になるので、4 か所に同じ分岐を足すと食い違う。

- 新規 `Flow/EffectSources`: `forPlayer(playerId, Trigger, ?Trigger $dockedInner)` が、(1) 準備場の横向きでないカードの `Trigger` の効果、(2) 整備場のカード（縦・横）の `Docked` + `dockedInner` の効果、(3) お守りの効果、を**出所の種類つきの一覧**で返す。出所の順は Q086（準備場のカード自身 → 準備場の他のカード → 整備場 → お守り）。
- `DrawResolver`（行の作成）・`PowerMod`・`CostContext`・`FameModifiers`・探査開始時の処理は、この一覧を読む。借りた効果（観測衛星・何かの部品）は 5A のまま。
- 5A の STANDARD の挙動を変えないこと: 整備場が空なら、一覧は 5A と同じ。**この変更だけを先に入れる PR（I-41）**で、既存のテストが全部通ることを確かめる。

#### 6-1. 準備フェイズ

| 項目 | 変更 |
| --- | --- |
| 準備中（A136・A150） | 整備中(準備中) は準備選択のたびに効く。A150（他の人の後に選ぶ）は 5A の `late`（時間停止装置 150）の仕組み（`prep_late_player`・状態 23 `PrepChoiceLate`）を使う。**同時に複数人**（150 と A150 を持つ人が重なる。Q350）が後選びになるので、`prep_late_player`（1 人）を `prep_late_players`（配列）に広げ、状態 23 は後選びの人たちが同時に選ぶ。5A のグローバル値の形は読み替えで残す（古い値が 1 人なら配列にする） |
| ストップ→ドロー（A120・A136） | 次項 |
| 横向きの扱い | 変更なし |
| 1 人だけのドロー | 変更なし。1 人だけのドローでは、ドロー時（整備中(ドロー時) も）を解決せずに準備失敗になる（Q082・Q399）。A120・A117・A129 は出ない |

**ストップ→ドロー（A136・A120）の流れ**【提案】。015・016 に手順の詳細がない（Q404・Q405 が結果の裁定）ので、次の形にする。

1. 準備選択の開示（状態 24）の後、分類（A: 2 人以上がドロー）に入ったとき、**A136 を整備場に持ち、このラウンドの準備選択でストップした人**（かつドローが 2 人以上）が、同時・非公開に「ドローに変えるか」を決める（新しい状態 25 `PrepSwitchChoice`。多重アクティブ）。前にストップした人（準備終了の人）は変えられない（Q405）。「ストップしか選べない」縛り（132）の人は変えられない（Q404）。
2. 変えた人は、裏向きで引いたカードを表向きにして準備場に置き、準備終了にならない（次の準備選択も選べる）。変えたカードは**同じドローとして、ドロー時の解決の行に足す**（Q405）。
3. A120（整備中(ドロー時) 優先度 3。持ち主がドローしていること）は、ドロー時の解決（状態 30）のカーソルが優先度 3 に来たときに、ストップした全員が同時に決める（新しい状態 26 `DrawSwitchChoice`。145 の `ReturnPodDecision`（31）と同じ形）。変えたカードの行は、借りた効果（R8）と同じに、**効果の優先度が現在のカーソル以上ならその場で、小さければその優先度まで待つ**（さかのぼらない）【提案】。→ 未確定 No.2。
4. 変えた後のドローの人数が変わるので、準備失敗の判定は**変える前の人数**で 1 人だけかどうかを決め（1 人だけのドローは変える状態に入らない。Q399）、2 人以上のときだけ状態に入る。AI は、ストップしたときに任意の効果を使わない（020 §3）。

#### 6-2. ドロー時の解決

- 行の作成は `EffectSources`（§6-0）から。整備中(ドロー時) の行は、**持ち主がドローしたとき**に作る（A117・A120・A123・A129）。**A152 の整備中(ドロー時) は例外**で、持ち主がドローしなくても、そのドローで「他の人のドロー時を止める」行（優先度 5）を持つ（Q471・Q407。→ 未確定 No.3）。
- 優先度 5 の行（5A は 140・153・146）に A152 が加わる。R2 の順で先に解決した方が後を止める（Q141）。A152 は**他の人の行**だけを止め、自分の行は止めない。
- A117（ドロー時を 2 回発動してよい）: 持ち主が「2 回にする」を決める（新しい行の `repeat` の指定）。引いたカードの行（持ち主のもの）だけが 2 回になる。同時に使う A117 が 2 枚あっても 2 回（Q418）。1 回の解決の中で `DrawResolver` の `resolve(e)` を 2 回呼ぶ。
- A123・A129（整備中(ドロー時)）: 持ち主が選ぶ。行は優先度 2（自分の効果）で、他の優先度 2 と**好きな順**（R3。Q084・Q403）。
- 5A の優先度 2 の「全員同時」は、ABYSS のドロー時の優先度 2（A102〜A106・A122・A123・A127・A129・A131・A143・A146・A147）にも同じ。ただし優先度 2 の区切り（018 §5-4 の `interferes()`）には、**他の人の行に影響する優先度 2 を足さない**（ABYSS の優先度 2 のドロー時は全て自分だけの効果）。

#### 6-2b. 実装（I-44a1）で決まったこと

I-44a は 2 つに分けた。**I-44a1 は、ドロー時の解決への接続と、ドロー時にカードを動かす 14 枚**。準備の選択に関わるもの（状態 25・26、A150、A136、A120）と、A117・A123・A129・A152 は I-44a2。

- **優先度 2 の同時の解決は、状態 35 ではなく状態 27 で行う**（§13-1 の【提案】「35 の中で ABYSS の要求も扱う」は採らない）。理由: 35 の引数とアクションは STANDARD の 5 種類の計画に結び付いていて、27 は人ごとの要求・ゾンビ・再読み込みをすでに持つ。35 に ABYSS を入れると二重の実装になる。
  - 状態 30 が、同じ組の ABYSS の効果を `EffectRunner::beginSimultaneous()` でまとめて始め、人ごとの要求を同時に出す（遷移 `effect` → 27。戻りは `toDrawResolve`）。AI のぶんはその場で解決する。
  - **STANDARD と ABYSS が同じ組に混ざるとき**は、STANDARD の同時の解決（35）を先に済ませてから ABYSS（27）を始める。自分だけに作用する効果なので結果は変わらないが、同時に待つのが 2 回に分かれる。
  - 同じ人が優先度 2 の行を 2 つ持つとき、2 つ目は 1 つ目の後の組で解決する（人ごとの要求は 1 つ。順は行の並び）。自分の効果どうしの順を選ぶ形（R3）は、同じ人が 2 つ持つカード（A117・A129）が出る I-44a2 で決める。
- **優先度 3（A132・A134）**は、1 つずつ列に積んで状態 44（遷移 `acquire`）で解決する。整備時・除外時・獲得時の列が残ったときも、30 から 44 に渡し、44 は準備フェイズの間は既存の `resume` で 30 に戻る。獲得したカードの STANDARD の獲得時（状態 45〜47）も、その中で解決される。
- 30 に戻ったとき（カーソルの待ち `effect`）、列に残りがあれば再び 27 か 44 に渡す。なければ待ちを外し、解決前に準備場を離れた行を外す（R9）。
- ABYSS の行は `DisposeEffects::supports()` で見分ける。STANDARD の行の分岐は変えていない（通しのテストのハッシュが一致）。
- 実装した 14 枚: A102・A127（整備場の縦のカードを横にする。整備時は出ない。Q342）、A103（直前のカードを整備してよく、整備時を先に解決してから補充 1。Q057・Q429）、A104・A105・A115・A122（I-43a の動きを、ドロー時の解決から呼ぶ）、A106（整備場の 1 枚を山札の上へ。Q331）、A131（山札の上 3 枚を整備し、整備場の 1 枚を山札の上へ。Q475）、A132（山札の上 1 枚を除外してよく、除外したらそのコスト +2 以下を獲得して山札の上へ。Q474）、A134（整備場の 1 枚と、探査列の同じコストの 1 枚を交換。Q389）、A143（山札から 2 枚を探して上に置いてよい）、A146（デッキの 4 枚までを整備してシャッフル。Q365・Q521）、A147（山札の上 3 枚を、整備・除外・上・下に振り分ける）。
- 任意の効果は、0 枚（または「しない」）を選べる（§6-6c の (a) を直した）。AI は任意の効果を使わず、見る・シャッフルするも行わない。
- **A143 の「探してよい」は 2 段階**（する／しない → カードを選ぶ）。5A の STANDARD の探索は、候補を見せてから 0 枚を選べる形だが、それだと断る人にも山札の中身が見える。A143 は、断れば見ず、シャッフルもしない。
- A132 の「コスト +2」は、除外したカードの印刷のコスト。獲得できるカードの判定は、無料の獲得（136）と同じ（コストの増減を反映する）。
- 状態 27 の `prompt` のキーが増えた（`dockTurn`・`dockPrevious`・`dockToDeckTop`・`peekBanishThenGain`・`peekEach`・`orderOnTop`・`orderOnBottom`・`deckDock`・`swapDockCard`・`swapRowCard`・`searchConfirm`・`searchToTop`）。要求の種類 `confirm`（A103・A143）と `order`（A147）が、初めて使われる。整備場のカードの候補には `zone: 'dock'` と `sideways` が付く。新しい通知の名前はない（ABYSS のゲームのときだけ、`cardDrawn` に `reason: 'refill'` が出る）。

#### 6-2c. 実装（I-44a2）で決まったこと

準備の選択に関わる効果（A150・A136・A120）と、ドロー時の整備中の効果（A117・A123・A129・A152）、自分の効果の順（R3）を入れた。

- **後選び（状態 23・28。A150）**: **状態 23 `PrepChoiceLate` は 5A のまま**（ACTIVE_PLAYER・説明文・公開の `canDraw`・アクション `actSelectPrepLate`・ゾンビ。`PrepLock` の `mjChangeActivePlayer` も同じ）。後選びが **1 人**（150 だけ・A150 だけ・同じ人に両方）のときは、いままでどおり 23 に入る。後選びが **2 人以上**（150 と A150、または A150 が複数。ABYSS のゲームだけ。Q350）のときだけ、`PrepLock` の新しい遷移 `lateChoiceMulti` で**新しい状態 28 `PrepChoiceLateMulti`**（MULTIPLE_ACTIVE。§13-1 の 28・29 の予約から 28 を使った）に入り、後選びの人が同時・非公開に選ぶ（アクション名は 23 と同じ `actSelectPrepLate(string choice)`）。全員が選び終えたら遷移 `chosen` で 24 へ。`getArgs` は、公開が `revealedChoices`（後選び以外の人の選択）と `waiting`（まだ選んでいない後選びの人）、本人の `_private[playerId].canDraw`。ゾンビはストップ。グローバル値は `prep_late_players`（配列。古い `prep_late_player`（1 人）は配列にして読む）。`PrepClassifier::plan` に第 5 引数 `lateAlways`（整備場に A150 を持つ人）を足した。後選びになるのは、整備場に A150 を持つ人（縦・横とも）と 150 の記録の人で、強制された選択（128・132・154）・準備終了・山札 0 枚・AI は後選びにならない。後選びの選択は、全員が選び終えるまで開示しない。**画面（022 の I-67・I-68）は、状態 28 を扱う必要がある**（`_private` の `canDraw`・複数人が同時に選ぶ題。23 の画面を流用できる）。この仕様書は JS を変えない。
- **ストップ→ドロー（状態 25・26）**: 変えられる人は、**この準備選択でストップした人**のうち、ストップしか選べない縛り（132。Q404）・山札 0 枚の人・AI を除いた人（準備選択の開示が、ドローが 2 人以上のときだけ、グローバル値 `switch_wait` の `stoppers` に書く）。前にストップした人は入らない（Q405）。裏向きのカードが効果で別置き場から動いた人は変えられない。待ちと適用は新しい `Flow/StopSwitch`。変える人は、裏向きのカードを表向きにして準備場の最後に置き、`prep_finished` を外し、準備選択を「ドロー」にする（Q405）。
  - **状態 25（A136）**: 準備選択の開示（24）が、ABYSS のゲームで、A136 を整備場に持つ変えられる人がいるとき遷移 `switch` で入る。全員が決めたら（最後の 1 人のアクションの中で）変える人のカードを準備し、遷移 `allDecided` で 30 へ。AI・ゾンビは変えない。
  - **状態 26（A120）**: 状態 30 のカーソルが優先度 3 の A120 の行に来たとき、A120 の持ち主以外の変えられる人が、遷移 `switch` で入る。決めた後の適用は 30 が行う（145 の 31 と同じ）。
  - 変えたカードの行は、引いたカードの行として足す。持ち主の整備中(ドロー時) の行（A117・A120・A123・A129）も足す（ドローしたことになる）。優先度がいまのカーソル以上ならその場で、小さければそこまで待つ（さかのぼらない。借りた効果と同じ。未確定 No.2 の暫定案のとおり）。
  - **§16 から変えた点**: 状態 25・26 の `_private` に**裏向きのカードの券面（`faceDown`）は載せない**。ストップで引いた裏向きのカードは持ち主にも見えず、表向きにして初めて分かるので、見ずに決める（見せると、見て決められる）。代わりに `canSwitch`・`source`（A136 または A120 のカードの券面）・`myDecision` を載せる。公開は `targets`（決める人）と `decided`（決めた人。内容は含めない）。通知 `switchDecided`（`player_id`・`player_name`）を足した（決めた事実だけ。内容は載せない）。アクション名は `actDecideSwitch(bool doSwitch)`（25・26 とも）。通知 `stopSwitched` は §13-3 のとおりに、`order`（準備場の位置）を足した。未確定 No.23。
  - E-10〜E-12 は、1 人だけのドロー（`switch_wait` を書かない）・A136 が先（変えた人は、もうストップした人ではない）・縛りの人と前にストップした人は入らない、で満たす。
- **整備中(ドロー時) の行**: ドロー時の解決の行（`resolve_entry`）に出所 `docked` を足した。`enqueue` が、ABYSS のゲームで、整備場の整備中(ドロー時) の効果（縦・横とも）から行を作る。A117・A120・A123・A129 は持ち主がドローしたときだけ、A152 は持ち主がドローしなくても（Q471・Q407。未確定 No.3 の (a) のとおり）。解決の前に整備場を離れたカードの行は働かない。
  - **A152（優先度 5）** は 140・153 と同じ止める処理で、止める条件は「持ち主のドロー時だけ通す」（153 と同じ）。**他の人の整備中(ドロー時) の行も止める**（Q075）。同じ優先度は R2 の順で、先に解決した方が後を止める（Q141・E-13）。A152 の「探査中」の段はこのタスクでは触らない（I-44b1）。
  - **A117（優先度 2）**: 持ち主が、引いたカードに止められていないドロー時があるときだけ、状態 27 の `confirm` で聞く。「2 回にする」なら、引いたカードの行にもう 1 つ行を足す（借りた効果と同じ扱い。R8）ので、何かの部品なら 2 枚目も付く（Q361）。2 回までで、3 回・4 回にはならない（Q418）。整備中(ドロー時)（A123・A129）は 2 回にならない（Q483）。回答は `draw_repeat` に書き、状態 27 から戻った 30 が行を足す。未確定 No.24。
  - **A123**: ドロー時（準備場）は、整備場にほかのカードがあるとき、整備場の 1 枚を選ぶ（`pick`。0 枚で使わない）。選んだら、A123 を整備して、その 1 枚を準備場の最後に置く。整備中(ドロー時)（整備場）は、引いたカードがまだ準備場にあるとき `confirm`。する場合、引いたカードを整備して、A123 を準備場の最後に置く。準備したカードのドロー時は出ない（E-17）。整備場が空のときは聞かない。未確定 No.25。（→ §6-5d で変更。2026-12-14）
  - **A129**: 引いたカードがまだ準備場にあるとき `confirm`。する場合、引いたカード（付加カードも一緒。Q400）と A129 を山札の下に置き（引いたカードの次に A129。いちばん下は A129。カードの ID は付け替える）、補充 1（ドロー時は出ない）。引いたカードの行が残っていれば、準備場を離れたので働かない（R9。Q393）。未確定 No.26。
- **同じ人の優先度 2 の自分の効果の順（R3。Q084・Q403）**: 人（AI を除く）が、優先度 2 の同時の組に、**違うカードの行を 2 つ以上**持つとき（引いたカード・整備場のカード・付加カードなど。同じカードの行は 1 つと数える）、本人が解決する順を選ぶ（状態 27 の `order`。`items` はカード ID）。答えは `draw_order`（人 → 行の ID の列）に書き、`pendingRows` が同じ優先度・同じ人の行をこの順に並べる。選んだ人にはもう聞かない。ゾンビ・AI は行の並びのまま。先に解決する行が選択待ちのとき、同じ人の後の行は、その後の組で解決する（STANDARD の同時の解決（35）・ABYSS（27）が混ざっても、選んだ順を守る）。STANDARD のカードだけのゲームでは、同じ人が優先度 2 の行を 2 つ持つことはない（5A の挙動は変わらない）。優先度 5・3 の同じ人の行は、順を聞かず行の並びで解決する。未確定 No.27。
- **選択の状態 27 の `prompt` が増えた**: `drawTwice`・`swapBoltDock`・`swapBoltDrawn`・`anomalyBottomRefill`・`drawOrder`。通知 `dockMoved` の `to` に `deckBottom`（A129 の整備場のカード）を足した。
- AI は、A117・A120・A123・A129・A136 を使わない（任意）。AI の整備場の A150 は働かない（AI の選択はもともと人の後）。A152 は AI の整備場でも他の人のドロー時を止める。ゾンビは、25・26 では変えない、23・28 ではストップ、27 では何も選ばない・順は既定。
- 再読み込み: 23・25・26 の `getArgs` は `prep_late_players`・`switch_wait`・DB のカードから再計算できる（再読み込みを挟むテストがある）。

#### 6-3. 探査力変動

- 5A の `PowerMod::apply()`（優先度 5→1）に、**整備場・お守り（強）の源**と、新しい効果を足す。
  - 優先度 5: A151（他の人の探査力変動による上昇を止める）。5A の STANDARD では「何もしない」処理が登録されていた（S-2）。ここを実装する。止めるのは**上がるだけ**（下がる・書き換えて下がるのは通す。Q347）。止める判定は、効果を適用した結果の探査力が元より大きいとき、元の値に戻す。持ち主自身の探査力変動は止めない。
  - 優先度 4: A144（英雄像）は `POWER_REWRITE`（`higher_of`: 探査力と名声の高い方を探査力にする）。[名声変動]を持つカードは対象外。121・147 と同じ優先度 4 で、順は 5A の `EffectOrder::autoBest`（探査出力が最大になる順）。Q513・Q514 の組で結果が変わるのを、5A の実装で扱う（順列は上限 720。5C の ABYSS で超えるかは §14 のテスト `testEveryPriority4Combination` で確かめる）。
  - 優先度 2: A112（お守りの探査力 +1）・A118（整備場の枚数）・A137〜A141（「N 枚まで +k」）・A155（お守り（強））。A137〜A141 の「最大 N 枚」は、該当が上限より多いとき**探査出力が最大になる組を自動で選ぶ**【提案】（016 No.11 の趣旨。→ 未確定 No.5）。A141 の「[探査力変動]を持つカード」に自分自身を含めるかは、A141 が探査力変動を持つので含む読み（Q079・Q409 の例が A141 を指す）【暫定】。
- 整備場のカードの探査力変動は、**縦・横とも**働く（016 No.12）。準備場の横向き（準備失敗）のカードには、整備場のカードの「+N」の対象にもならない（横向きは探査力・所属を数えない）。
- 準備失敗の半減は、これらを足してから（お守りも含めて）行う（Q408）。5A のとおり。
- 評価は探査フェイズの初め 1 回（016 No.26）。準備中の `outputNow` も同じ関数で、整備場・お守りを含む。

#### 6-3b. 実装（I-44c）で決まったこと

- `PowerMod::apply()` は純粋な関数のままで、整備場のカード番号の一覧と「上昇を止められているか」を引数で受ける。DB を読むのは `ExploreOutputCalculator`。出所の順は Q086（準備場 → 整備場 → お守り）。整備場のカードは縦・横とも働く。準備中の見込み（`outputNow`）と準備場の各カードの値（`rigCards`）も同じ計算を通る。
- 効果: A112（お守りを持っていれば +1。1 回だけ。Q887）、A118（整備場の枚数。最大 3。Q346・Q479）、A137〜A139・A141（該当のカードに +k。「N 枚まで」は、探査出力が最大になる組を自動で選ぶ。同じ値なら準備場の先頭から。No.5）、A140（準備場の所属の種類の数。準備枚数まで。Q805）、A144（探査力と名声の高い方。名声変動を持つカードは対象外。Q513・Q514）、A151（他の人の探査力変動で**上がった分**を元の値に戻す。下がる分は通す。持ち主自身は止めない。Q078・Q347・Q421）、A155（2 ラウンド目以降と、準備場の[地球]が 1 枚以下、の合計。Q383）。
- 整備場のカードが足す探査力（A140 など）は、お守りと同じく「準備場の外の加算」として扱う（準備場のどのカードの値でもない）。
- 名声変動（`FameModifiers`）: A111・A112（お守りの保持）、A130（深淵かラニアケア）、A137・A141（発動条件ごとの枚数）、A138・A139（所属）、A140 と STANDARD の 135（所属の種類。深淵を 6 つ目に数える）、A142（除外場の 2 枚ごと。最大 4）。デッキは整備場を含み、除外場は含まない。ゲーム中の名声の合計（`FameTotals`）と最終得点（`FinalScorer`）で同じ結果になる。
- 優先度 4 の探査力変動（121・147・A144）は 6 通りの並びを全部試す（順列の上限を超えない。§17）。
- **`card-effects.json` で後から直すこと**: A144 に `"supersetOf": ["ore_mixer"]`（Q513。英雄像は鉱石ミキサーの上位互換）。いまは `PowerMod` が、書き換えの形（`higher_of`）から同じ判定をしているので、動きは正しい。定義に足すのは、ドロー時の担当（I-44a）の変更と重ならない次の機会に行う。
- 同点処理の値（`aux`）の符号化・深淵の同点処理は I-46。

#### 6-4. 探査開始時

5A の `ExploreStartEffects::resolve()` を実装する。引数は席順・お守り（強）の持ち主・各人の準備場・整備場・探査出力。

1. `EffectSources` から `ExploreStart` の効果を集め、優先度 5 → 1 の順に、同じ優先度は R2 の順（強の持ち主から時計回り）で解決する。ABYSS では**優先度 5 の A135（ダーク・マターズ）と優先度 3 の A124（発射施設の株券）**だけ。
2. A135: 他の人の探査開始時と探査中を止める。止めた結果は「このラウンドの止めた人の一覧」（`explore_suppressed`: 止められた人 → 止めた人）に記録する。**手番の前後によらず、探査フェイズ全体で止める**（Q074）。
3. A124: 準備枚数が同じ人の間で、持ち主を最初にする。複数の人が A124 なら、その人たちの間は通常の決め方（探査出力が小さい方、同じならお守りから時計回りに近い方。Q836・Q870）。準備枚数が違う人との順は変えない。
4. 結果を `ExploreOrder::decide` に渡す（第 1・第 2 条件の後、**同じ準備枚数の中だけ**で A124 の持ち主を先に並べる）。
5. 探査出力を書き換える効果は ABYSS にない。順は固定（001 Q-13）。

**探査中の抑止（A152 の整備中(探査中)・A135）**: 探査中の効果は人ごとの手番の初めに解決するので、**探査開始時の処理の最後に前処理で止める人を確定**する【提案】。止める効果（A135 の探査開始時 p5 と、A152 の整備中(探査中) p5）を R2 の順に見て、**先に解決した止める効果が、後の止める効果を止める**（R5・Q141 の考え方）。A135 が止めた人の A152 の探査中の半分は止められる。A152 が 2 人にあれば、先の人が後の人の A152 の探査中の半分を止め、先の人の探査中は止まらない。→ 未確定 No.3。

#### 6-5. 探査中・獲得時・除外時・整備時

- 探査中の常時の効果（コストの増減・探査禁止）は 5A の `CostContext`・`ExploreRules` が読む。源に整備場（A119・A121・A126。整備中(探査中)）を足す。止められた人（`explore_suppressed`）の探査中の効果は読まない。
- `COST_MODIFIER` の条件: A113（整備場が 0 枚なら +1）・A116（整備場の枚数が最多なら -1。同数でも最多。Q380）は、**探査中の間の整備場の枚数**で見る（手番の間に変わりうるので、コストを読むたびに計算する）。A130 は所属（[ラニアケア]/[深淵]）で、コスト 10 の探査山札の上は[深淵]の効果なしのカードとして扱う（016 §4-5）。
- **獲得**: 獲得したとき、(1) 獲得時の効果（準備場・整備中(獲得時)・お守りが獲得したとき）、(2) 探査中の反応（`Reaction`。A107）、(3) A145（整備中(獲得時): 1 ラウンド 1 回、獲得したカードより 2 以上低いコストをもう 1 枚）を解決する。順は自分の効果どうし（R3）で、5A の `AcquireDispatch`（44）が獲得時の効果を積むキュー（`acquire_queue`）をそのまま広げる（§6-6）。
- **除外**: `CardRemoval`（5A の唯一の除外の入口。`removeFromGame` を呼ぶのはここだけ【実測】）が、除外したカードの**除外時**（A109）をキューに積む。除外したカードの持ち主 = そのカードの `card_location_arg` が指す人（デッキ・準備場・整備場から出たとき）。探査列のカードの除外は積まない（Q344）。横向きのカードの除外でも積む（Q453）。
- **整備**: `Flow/DockService::dock()`（新規）が、カードを整備場に置いて**整備時**（A114）をキューに積む。整備場の中の向きを変える・交換は整備ではない（Q342・Q389）。
- 獲得と整備・除外の入れ子（A133 が除外し、除外時の A109 が獲得し、その獲得時が…）は、§6-6 のキューで順に解決する。

#### 6-5b. 実装（I-44b1）で決まったこと

I-44b は 2 つに分けた。**I-44b1 は、探査開始時の効果・探査中の抑止・探査中のコストと禁止**。獲得時の A133・A142・A149・A156、探査中の反応（`ExploringStage::Reaction`。A107）、A145、115 の除外の後の `drain()` は I-44b2。

- **探査開始時**: `ExploreStartEffects::resolve()` は、席順・お守りの持ち主・各人の探査開始時の効果の源・探査中を止める源を受ける純粋な関数にした（結果は `ExploreStartOutcome`: 止められた人 → 止めた人、A124 の持ち主、起きたことの記録）。DB を読むのは `ExplorePhase::start`（`EffectSources::forPlayer(…, withDock: true)`）。優先度の大きい順、同じ優先度は R2 の順（`PriorityOrder::players`）。
  - A135（優先度 5）: 止められていない人が、他の全員のうちまだ止められていない人を止める。先に解決した A135 が後の A135 を止める（R5・Q141）。手番の前後によらず探査フェイズ全体（Q074）。
  - A124（優先度 3）: 止められていない人だけが働く（A135 が先に解決する。Q351）。`ExploreOrder::decide` に `firsts` を足し、**同じ準備枚数の中だけで**先に並べる（準備枚数が少ない人・多い人との順は変えない。A124 の持ち主どうしは第 2・第 3 条件。Q836・Q837・Q868・Q870）。
- **探査中の抑止**（探査開始時の処理の最後に確定。§6-4 の【提案】どおり）: A135 の後、A152 の整備中(探査中) を R2 の順に見て、止められていない人の A152 が、まだ止められていない他の人を止める。A135 に止められた人の A152 は働かない（E-14）。A152 は探査開始時を止めないので、A152 だけに止められた人の A124 は働く（Q351）。結果は新しいグローバル値 `explore_suppressed`（止められた人 → 止めた人。`GlobalValues::exploreSuppressed()`）に書き、探査フェイズのたびに上書きする（誰も止められなければ空）。
  - 止められた人の探査中の効果は読まない: `ExplorePhase::costContext`（補正・禁止とも空）、`usableOnExplore`（113・115 の手番の初めの行動）、`afterAcquisitions`（114 の追加探査）。AI にも同じ。
  - **記録は 1 人に 1 つ**（最初に止めた人）。2 人が止めようとしたとき、後の人は止めた人として記録されない。
- **探査中のコスト・禁止**: `ExplorePhase::costContext` が `EffectSources::forPlayer(…, withDock: true)` で整備場の探査中の効果を読む（A119 の探査列の禁止・A121 の +1・A126 の -1。縦・横とも。整備場の効果は段階を持たないので常時として読む）。A121 は自分の探査のコスト +1（未確定 No.9 の暫定案どおり）。
  - A113・A116 の条件（`EffectDefinition::$condition` の `dock`: `empty`・`most`）は、コストを読むたびにそのときの整備場の枚数（横向きも数える。何かの部品などは 1 枚ずつ。Q479）で計算する。`most` は、探査手番の順（`explore_order`。AI の席も入る）の全員と比べ、同数でも真（Q380）。
  - A130 は既存の `symbol_filter`（[ラニアケア]/[深淵]）で足りた。変えたのは `CostContext::pileSymbol(10)` を `Symbol::Abyss` にしたこと（コスト 10 の探査山札の上は[深淵]の効果なしのカード。016 §4-5）。列のカードは定義のシンボルで見る。Unknown は[深淵]ではない（A130 は効かない）。
  - A119 は、探査列のカードだけを禁じる（Unknown と探査山札の上は探査できる。Q437）。`CostContext::banned` が既にその形（`ROW`）。AI は `AiExplorePolicy` のまま、禁止とコストに従う（探査列が禁じられれば、探査山札の上を選ぶ）。
- **通知**: 新しい名前は §13-3 の `exploreStartEffect` だけ。args は `player_id`・`player_name`・`card_name`・`source_card_id`・`kind`（`suppress`・`turnOrder`）・`targets`（止めた人の ID の一覧。`turnOrder` は空）。`suppress` には `target_names` も付ける。ログの文は、探査開始時も止めるもの（A135）と探査中だけを止めるもの（A152）で分けた。**A152 の止めたことも `exploreStartEffect`（`kind: suppress`）で知らせる**（§13-3 は A135・A124 だけを挙げていたが、探査開始時の処理の最後に確定するので同じ通知にした）。起きたことがなければ（STANDARD のゲームは常に）通知は出ない。`exploreStartEffect` は A124・A135・A152 が起きたときだけ出るので、STANDARD の通知は変わらない。順は `exploreOutputDecided` の後・`exploreOrderDecided` の前（A124 の持ち主 → A135 → A152 の順で、解決した順）。
- **`getAllDatas`**: `exploreSuppressed: [{player, by}]` を `BoardView` が返す。ABYSS のゲーム（グローバル `abyss` が true）のときだけキーがあり、探査フェイズの間だけ中身がある（それ以外は空の配列）。再読み込みはグローバル値から復元する。
- 仕様書から変えた点: (1) §6-4 は「`explore_suppressed` に記録」とだけ書いていた。形（1 人 1 つ・最初に止めた人）と、`explore_suppressed` を探査フェイズのたびに上書きすることを決めた。(2) A152 の止めたことの通知（上記）。

#### 6-5c. 実装（I-44b2）で決まったこと

- **獲得に反応する効果の続き**（`Flow/GainEvents`）: 獲得の出来事（`gain`）を積む所（探査・136 の無料の獲得・A109/A114 の山札の上への獲得・A145）は、`GainEvents::entries()` を通す。ABYSS のゲームでは、獲得したカード自身の獲得時の効果（出来事）の**直後**に、反応する効果を `effect` の要素として並べる: (2) 探査中の反応（A107）→ (3) 整備中(獲得時)（A145）。獲得時の効果が起こした入れ子の出来事（除外・整備・獲得）は列の先頭に積まれるので、反応の前に全部解決する（Q472: 獲得時はすぐ解決する）。ABYSS を入れていないゲームは、出来事 1 要素のまま（ctx も空）。出来事の ctx に、獲得したときの（増減を反映した）コスト（`cost`）を残す（探査なら払ったコスト。A145 が比べる。Q481）。`AcquirePhase::enqueue()` に任意の `$cost` を足した。
  - 反応する効果の続きは、列に積む時点の持ち物から作る。動かす（`DisposeEffects::begin`）ときに、効果のカードがまだ働ける場所にあるか・止められていないか（A107）・使い切っていないか（A145）を確かめ直す（獲得時の効果が A107 を除外した、などに備える。R9）。
  - 反応する効果が **2 つ**（A107 と A145。人だけ）あるときは、1 つの要素（ctx の `stage: followOrder`）にして、本人に解決する順を選ばせる（要求の種類 `order`。R3。既定の順は A107 → A145。AI は順を聞かない）。A145 は、使い切ったあとは数えない（A145 で獲得したカードの出来事に、順の要求を出さない）。獲得したカード自身の獲得時の効果と、A107・A145 の順は固定（獲得時が先。→ 未確定 No.30）。（→ §6-5d で変更。2026-12-14）
- **A133**（`CARD_DISPOSE` の `deck`・`dest: banish`）: デッキ（山札・準備場・獲得したカード・裏向き・**整備場**。獲得した A133 自身も）の 5 枚まで（0 枚可。pick）を除外する。除外時の効果を先に解決してから（続きの効果 `stage: fromVoid` を除外の出来事の後ろに積む。R10）、**除外した数と同じ枚数**（除外場がそれより少なければあるだけ）を除外場から整備する（pick。いま除外したカードも選べる。Q384。他の人の初期カードも。Q364）。整備は獲得ではない（獲得時は出ない。Q364）。0 枚を除外したら続きはない。AI は 0 枚（`disposeCount`）。
- **A142**（`EXCLUDE_FROM_DECK` の `count: any`）: デッキ（整備場を含む）の好きな枚数（0 枚可。pick）を除外する。STANDARD の 155（`max: 2`・状態 47）とは別の道（`DisposeEffects::supports` が `count: any` を見分ける）。名声変動の段は I-44c のまま。
- **A149 の獲得時**（`CARD_DISPOSE` の `deck`・`dest: dock`）: デッキの 5 枚まで（0 枚可。pick）を整備する。**整備場のカードは候補にならない**（Q521。§5-2 の表のとおり。`card-effects.json` の `include_dock: true` は「デッキに整備場を含む」という宣言で、整備の候補には入れない。→ 未確定 No.31）。「帰還時」の段（`DOCK_TURN` の `KEEP_STATE`）は I-45。
- **A156 の獲得時**（`CARD_DISPOSE` の `deck`・`dest: [dock, banish]`）: お守り（強）の獲得時の効果そのものを、獲得の出来事から解決できる形で実装した（帰還フェイズのお守りの移動から出来事を積むのは I-45）。デッキ（整備場を含む）の 2 枚まで（0 枚可。pick）を選び、続けて 1 枚ずつ整備か除外を選ぶ（assign。同じ人への続きの要求。`stage: assignDest`）。**整備場のカードは除外だけ**（Q521）。そのため候補の券面に `noDests: ['dock']` を持たせ、`EffectRequests::validate` が候補ごとの行き先の禁止を見る（追加のみ）。回答は、除外 → 整備の順に動かすので、**整備時の効果が先、除外時の効果が後**に解決する（裁定なし。→ 未確定 No.31）。
- **A107**（探査中の反応。`CARD_DISPOSE` の `gained`）: 獲得した人の探査手番の間、準備場の横向きでない（付加カードを含む）A107 が、獲得したカードを整備してよい（confirm。任意。獲得したカードの置き場所は、獲得したカードの置き場か山札の上）。**止められた人（`explore_suppressed`）は働かない**。獲得時の効果は探査中ではないので止まらない。探査フェイズでない・他の人の手番・整備場にある・準備失敗の横向き・AI は働かない。探査・効果による獲得（山札の上に置いたカードを含む）・A145 で獲得したカードの、どれにも反応する（獲得のたびに）。整備したあとも、獲得時の記録（143 の帰還のシャッフル後に山札の上）は残る（Q450）。→ 未確定 No.32。
- **A145**（整備中(獲得時)。`ADDITIONAL_GAIN_ON_GAIN`）: 整備場（縦・横）の持ち主が獲得したとき、獲得したカードより 2 以上低いコスト（**増減を反映した後**のコスト。獲得したカードは払った／獲得したときのコスト、もう 1 枚は `freeCandidates` と同じ判定。Q481）の探査列・探査山札の上を 1 枚獲得する（pick。強制。Unknown の獲得でも出る。Q353）。**1 ラウンドに 1 回**: 獲得したときに使い切る（グローバル値 `gain_once_used` にカード ID を持ち、状態 10 `RoundStart` で空にする）。**候補がなければ何もせず、使い切らない**（→ 未確定 No.28）。獲得したカードは獲得したカードの置き場へ（通知 `cardAcquired`、`source`・`source_card_id` つき）で、その獲得時の効果も解決する（使い切ったので A145 は出ない）。お守りの獲得では出ない（コストがない。Q354）。AI は §11 の表のとおり `AI-FREE` で獲得する（→ 未確定 No.29）。候補は探査列・探査山札の上だけで、Unknown は入れていない（→ §6-5d で変更。2026-12-14）
- **状態 44 の外で起きた出来事の解決**: 探査中の手番の初めの行動（42。115 の除外）で、除外が積んだ出来事が列に残ったときは、42 から 44 へ出て（遷移 `drain`。グローバル値 `acquire_return` に 42 を書く）解決し、終わったら 42 へ戻る（44 の遷移 `onExplore`。残りの行動がなければ 42 が探査の選択へ進める）。除外時を持つカードは付加カードの付け先（046）になれないので、115 の除外が出来事を積む場面は 5C のカードの組ではふつう起きない（道だけを備えた）。帰還フェイズのぶん（58 の除外など）は I-45。
- **AI・ゾンビ・再読み込み**: AI は A133・A142・A149・A156 を 0 枚で（選択の状態に入らない）、A107 は使わず、A145 は `AI-FREE`。ゾンビは何も選ばない・「しない」・順は既定。要求と続きは列（`effect_queue`）と要求（`effect_request`）から復元できる（再読み込みのテストがある）。
- **山札の券面を見せた効果**（A133・A142・A149・A156）は、解決の最後に本人の山札・裏向きの ID を付け替える（155 と同じ。007 §7.5）。A156 は 2 段階の最後だけ。
- **仕様書から変えた点**: (1) §6-5 は「A107 → A145」の順を R3 としか書いていなかった。2 つあるときだけ本人が選ぶことにした（獲得時の効果との順は固定）（→ §6-5d で変更。2026-12-14）。(2) §6-6b の「115 の除外の直後に `drain()` を呼ぶ」は、状態 42 から 44 へ出て戻る形にした（`drain()` は状態クラスより下の層で、選択の状態への出入りは遷移でしかできないため）。(3) 通知の新しい名前・args はない（既存の `cardAcquired`・`cardsRemoved`・`cardDocked`・`cardLeftVoid` を使う）。

#### 6-5d. 作者の裁定（2026-12-14）による変更

作者の回答（未確定 No.15・25・30 (a)・33）で、いまの実装（I-44・I-45 まで）と変わる所。**実装はまだ**で、I-50〜I-52 で行う。変わる所の古い記述には「（→ §6-5d で変更。2026-12-14）」の印を付けた。

- **付加カードの整備時・除外時（No.15。I-50）**: 何かの部品（146）と付加カードは、**一体の 1 枚**として処理する（作者の回答: 付加カードは常に一体で、カード 1 枚に対して効果処理しているのと同じ扱い）。宿主が準備場から整備・除外されるとき（帰還整備を含む）、付加カードの整備時（A114）・除外時（A109）も出る。出来事は、宿主の出来事の次に付加カードの出来事を積む（146 自身は整備時・除外時を持たない）。整備場・除外場に置かれた後は別々の 1 枚（Q479 のまま）。いまの実装は、整備時の効果を宿主だけが出す（§6-7b。除外も同様）ので、付加カードの分を足す。未確定 No.54。
- **A123 の候補（No.25。I-50）**: ドロー時（準備場）の候補は、整備場のカードと **A123 自身**。整備場にほかのカードがなくても聞く（いまは、整備場にほかのカードがあるときだけ聞く）。A123 自身を選んだら、A123 を整備して（整備時があれば出る）、すぐ準備場の最後に置く。準備したカードのドロー時は出ない（E-17 のまま）。整備中(ドロー時) の半分は変えない。未確定 No.58。
- **獲得したときの自分の効果の順（No.30 (a)。I-51）**: 獲得したカード自身の獲得時の効果・A107・A145 のうち、働くものが 2 つ以上あるとき、本人（人だけ）が解決する順を選ぶ（状態 27 の `order`。項目は 2 つか 3 つ）。根拠は revision の `docs/priority.md` §1 の 3（同じ優先度の自分の効果は好きな順。Q084）で、3 つとも優先度 2。既定の順（AI・ゾンビ・順を聞かないとき）は、いまと同じ 獲得時 → A107 → A145。獲得時の効果が起こした入れ子の出来事は、その効果の解決の中で先に全部解決する（Q472 のまま）。いまは獲得時が先で固定、A107 と A145 の間だけ本人が選ぶ（§6-5c）。未確定 No.55。
- **効果による獲得の候補に Unknown を含める（No.33・Q559。I-52）**: 効果による獲得（136・A109・A114・A145）の候補に、未確認帯域のカード（そのゲームの Unknown 1 枚）を、**増減を反映した後のコストが条件を満たすとき**に含める。探査禁止の効果は効果による獲得を止めない（Q134・Q437 のまま）。Unknown を獲得したら、探査で獲得したときと同じ扱い（そのラウンドでゲームが終わる）。未確定 No.56・57。
  - いまのカードの組で届くか: 136（4 以下）・A114（4 以下）は届かない（Unknown の実効コストは最低 6）。A109（6 以下）は届きうる（156: 10 − 2（148）− 1（A126）− 1（A116）= 6）。A145 は、いまのカードの組では届かない（Unknown II は 12 − 2 = 10 で、[深淵]の 10 より 2 以上低くならない）が、ルールとして入れる。
- **優先度と獲得時**: STANDARD・ABYSS の獲得時・A107・A145 はすべて優先度 2 なので、いまの実装は獲得時の順に優先度を使っていない（使っても結果は同じ）。優先度の違う獲得時が入る拡張を実装するときに、「優先度の大きい順 → 同じ優先度は本人が選ぶ」にする。未確定 No.59。

#### 6-5e. 実装（I-50）で決まったこと

§6-5d の最初の 2 つ（未確定 No.15・25）を実装した。

- **付加カードの整備時・除外時（No.15。未確定 No.54）**:
  - `DockService::dock` は、宿主の出来事（整備時を持つときだけ）の次に、付加カード（動かす前に `attachedTo` で読む）の整備時の出来事を積む。元が整備場（`from = dock`）のときは積まない（Q342・Q389 のまま）。出来事の `player_id` は整備した人、`card_id` は付加カード。
  - `CardRemoval` は、除外する前に宿主の付加カードを読み（除外すると付け先の関係が解けるため）、`banishEvents` で、宿主の次に付加カードの除外時の出来事を積む。`player_id` は宿主の持ち主（付加カードの `locationArg` は宿主の ID なので使わない）。探査列のカードは、宿主・付加カードとも積まない（Q344）。横向きでも出る（Q453）。複数枚の除外は、除外した順に「宿主 → その付加カード」と積む。
  - 出来事を解決する側（`EffectRunner::drain`）は `card_id` で、そのときの付加カード（整備場・除外場にある別々の 1 枚）を引くので、変更はない。置かれた後は別々の 1 枚（Q479。整備場の枚数は 2 枚）。
  - **帰還整備では、いまのカードの組では付加カードの整備時は起きない**: 帰還整備は付加カードを含む宿主の組に帰還整備の印があるときに行うが、整備時を持つのは A114 だけで、A114 に印はない（146 に付けても印がないので帰還整備されない）。実装は `DockService::dock` 1 か所なので、帰還整備も同じ経路で出る（将来、印と整備時を両方持つカードが入れば働く）。テストは `dock` を直接呼ぶ形で確かめた。
  - 146 の付加カード自身が整備時・除外時を持たない場合（146 は持たない）は何も積まない。
- **A123 の候補（No.25。未確定 No.58）**:
  - ドロー時（準備場）の `pick` の候補を、整備場のカード（`dock`）＋ A123 自身（`prep`。末尾）にした。整備場が空でも聞く。A123 が準備場にないとき・持ち主でないときは聞かない（いまのまま）。
  - A123 自身を選んだときは、`DockService::dock` で A123 を整備し、そのまま `moveOut(rig)` で準備場の最後に置く（ほかのカードを選ぶときと同じ経路。整備時の出来事は通常の整備と同じ。`cardDocked` と `dockMoved` の通知が出る）。準備したカードのドロー時は出ない（E-17）。統計の「整備したカードの数」は 1 枚と数える（No.58）。
  - 整備中(ドロー時)（`DRAWN_TO_DOCK`）・AI・ゾンビ（使わない）は変えない。
  - 画面（`Game.js`）の変更はない。`buildPick` は候補の `zone` が `prep`・`dock` だけなら盤面の中で直接選ばせ、候補に発動元が入っていれば発動元の強調を外す作りで、準備場の A123 を選べる。文言（`swapBoltDock`）は、A123 を整備してから選ぶ形なので、A123 自身を選ぶときにも当てはまる。
- **仕様書から変えた点**: なし（§6-5d のとおり）。ABYSS の通しのテストのハッシュは、A123 が整備場が空でも聞くようになったので、A123 を持つゲームで変わる。

#### 6-5f. 実装（I-51）で決まったこと

獲得したカード自身の獲得時の効果・A107・A145 の順を、本人が選べるようにした（§6-5d・未確定 No.30 (a)・55・59）。

- **順を聞く条件**（`GainEvents::entries`）: 獲得した人が人で、反応する効果（A107・A145）が 1 つ以上あり、数える項目が合わせて 2 つ以上あるとき。項目は、獲得したカード自身の獲得時の効果（カード ID はそのカード。あれば先頭）→ A107 → A145 の既定の順。獲得したカードに獲得時の効果がないとき、獲得時の効果が MARK_TOP_AFTER_SHUFFLE（143）だけのとき、使い切った A145、お守りの獲得は、数えない。数えない獲得時の効果は、順を選ばず先に解決する（獲得の出来事を、順を聞く要素の前に積む。いままでと同じ 獲得時 → 反応の順）。反応する効果がなければ（STANDARD・ABYSS で反応がないとき）、獲得の出来事 1 要素のままで、ctx も変わらない。
- **要求の運び手**: 順を聞く要求（`stage: followOrder`）は、列の `effect` 要素で、反応する効果（A107・A145。動かせる効果）の先頭のカードが運ぶ。獲得したカード自身の獲得時には STANDARD の効果（107・136・155・158。状態 45・46・47・51 で解決する）があり、`effect` 要素の運び手にできないため。要求の `source` は運び手のカード、`items`・`candidates` は項目のカード（獲得したカード自身は `zone = acquired`。画面は「Gained」の札で出す）。獲得したカードの出来事に必要な `origin`・`cost` は ctx の `gain_origin`・`gain_cost` に持つ（再読み込みしても、要求の ctx だけから続きを作れる）。
- **答えたあと**（`GainEvents::orderedEntries`）: 選んだ順に、獲得の出来事（獲得したカード自身。`cost` つき）・A107 の `effect`・A145 の `effect` を列の先頭に積む。獲得時の効果が起こした入れ子の出来事は、その効果の解決の中で先に全部解決する（Q472）。動かすときの確かめ直し（A107 がまだ準備場にあるか・探査中を止められていないか、A145 を使い切っていないか）は、いままでどおり `DisposeEffects::begin` が行う。107 の獲得時で A107 を除外してから反応させると、A107 は動かない。A107 を先にすれば、獲得したカードを整備してから、獲得時の効果を解決する（獲得時の効果は、獲得したカードが整備場にあっても解決する）。
- **既定の順**（AI・ゾンビ・順を聞かないとき）: 獲得時 → A107 → A145（いままでと同じ）。AI には聞かず（AI の獲得は、獲得の出来事 → A107 → A145 の `effect` 要素を直接積む）、ゾンビの回答は `emptyAnswer`（項目の並びのまま）。
- **優先度**: 獲得時の順に優先度は使わない（No.59 のとおり。全部が優先度 2）。コード（`GainEvents::entries`）のコメントに、優先度の違う獲得時が入る拡張では「優先度の大きい順 → 同じ優先度は本人が選ぶ」にすると書いた。
- **仕様書から変えた点**: (1) §6-5c は「獲得時が先で固定、A107 と A145 の間だけ本人が選ぶ」だった。獲得時を含む 2〜3 項目から選ぶ形にした。(2) 獲得時の効果が働くかは、カードの定義に獲得時の効果があるか（143 の記録だけは数えない）で決める。107 の準備場が空など、解決しても何も起きない場合も数える（解決する前には分からない場面がある。No.55 の暫定案のまま）。
- **画面**: `Game.js` の `order`（`buildOrder`）は、候補が準備場・整備場と獲得したカード（`acquired`）の混在のとき選択パネルで出す。獲得したカードを選んでも正しく出るので、変えていない。見出しの文（`gainOrder`）は「choose which effect to resolve next」で、獲得時の効果も含む言い回しのままにした。
- **テスト**: `AbyssGainEffectsTest` の `testTheOwnerChoosesBetweenTheGainedCardsOwnGainEffectAndA107AndExcludingA107FirstStopsItReactingQ084Q472`・`testChoosingA107FirstDocksTheGainedCardBeforeItsOwnGainEffectIsResolved`・`testTheGainedCardsGainEffectA107AndA145AreThreeItemsInTheOrderGainA107A145`・`testTheOrderIsNotAskedWhenTheGainedCardsGainEffectOnlyRecordsQ450`・`testNoOrderIsAskedForACardWithoutAGainEffectAndA107Only`・`testANoReactionGameWithAGainEffectCardIsUnchanged`・`testAnAiAndAZombieKeepTheDefaultOrderGainA107A145`・`testReloadingWhileTheOrderIsAskedRestoresTheRequestAndTheChosenOrderIsFollowed`。獲得時のあるカードと A107（または A145）が出る既存のテスト 2 つ（`testA107DoesNothingWhenTheGainTimeEffectBanishedA107ItselfR9`・`testACardGainedByA145ResolvesItsOwnGainEffectButDoesNotTriggerA145AgainQ353`）は、先に順の要求に答える形に直した。

#### 6-5g. 実装（I-52）で決まったこと

効果による獲得（136・A109・A114・A145）の候補に Unknown を含めた（未確定 No.33・56・57。Q559）。

- **候補**: `AcquirePhase::freeCandidates` の戻り値に `unknown`（`Card|null`）を足した（`['rows', 'decks', 'unknown']`）。Unknown は、そのゲームの `Zone::Unknown` の 1 枚（156・A153・A154 のどれか。すでに誰かが獲得していれば無い）で、**印字のコスト（`UnknownBand::cost`。10・12・13）に、探査と同じ `CostContext::effective`（シンボルは `[Unknown]`）を通した実効コスト**が上限以下のときだけ入る。148 の「[Unknown]のコスト -2」・手番の間の補正（115）などが入る。探査禁止（129・A119 など）は見ない（Q134・Q437 のまま）。136 の上限（4）には、いまのカードの組でも STANDARD でも届かない（STANDARD は 8 までしか下がらない）。STANDARD のゲームの動きは変わらない（ハッシュも同じ）。
- **獲得の扱い**: Unknown を効果で獲得したら、探査で獲得したとき（`ExplorePhase::explore`）と同じ後始末をする。`setUnknownAcquirer`（同点処理・名声の Unknown の持ち主）と、`GameEndTrigger::trigger(END_UNKNOWN)`（そのラウンドの終わりにゲームが終わる。通知 `gameEndTriggered`）。統計は `StatsRecorder` が `cardAcquired` の `card_no` が Unknown 区分かで数えるので、新しい処理は要らない。通知 `cardAcquired` の `from` は `unknown`、`cost` は増減を反映した後のコスト（探査のときと同じ）、`slot` は null。136 は `free = true`、A145 は `source`・`source_card_id` つき、A109・A114 は `to = deckTop`。獲得したカードの獲得の出来事（獲得時の効果・A107・A145）は、ほかのカードと同じ経路で積む（`origin` は `unknown`。A145 に払ったコストとして増減を反映した後のコストを残す）。Unknown に効果はない（A153・A154 も）ので、獲得時の効果は出ない。
- **要求の候補（状態 27 の `pick`。A109・A114・A145）**: Unknown は `{id: カード ID, cardNo, art, zone: 'unknown', cost: 印字のコスト}`。回答は、探査列と同じ正のカード ID（探査山札の上は負のコスト）。`apply` は、カードの `zone` が `Unknown` なら Unknown として扱う。`DisposeEffects::freeCandidateViews`・`unknownGained` に共通の部分をまとめた。
- **136 の選択の状態（`FreeAcquireChoice`）**: `getArgs` に `unknownCandidate`（`cardView`、なければ null）を足した。`actFreeAcquire` の `type` に `unknown`（`ref` = Unknown のカード ID）を足した。条件を満たさない Unknown は `NOT_A_TARGET` で拒否する。ゾンビは、候補が Unknown だけのときだけ Unknown を取る（強制の効果で、ほかに取れるものがないため。ほかに候補があれば、いままでどおり名声最大の列のカード）。候補が Unknown だけでも 136 は出る（`resolveStandardGain`）。
- **AI（No.57）**: `AI-FREE`（`LiteralAiEffectPolicy::freeAcquireTarget`）は、Unknown が候補にあれば **Unknown を取る**（段の決め方は変えない。Unknown の印字のコスト 10 以上は、列・山のどの段よりも高い段なので、「印刷のコストが最も高い段」に自然に当たる。`AI-EXPLORE` の 1 と同じ結果）。ABYSS のゲームでは、AI は A109・A114・A145 で同じ。いまのカードの組で AI がこの場面に入ることは、A145 の 12 以上のコストを払った獲得に限られ、実際には起きない見込み（コードは備えた）。
- **画面**: `Game.js` の `enableRowSelection`・`disableRowSelection` は、Unknown のカードが選べるとき（ID が選べる ID に入っているとき）だけ、Unknown の置き場を探査列と同じ「1 つだけ選ぶ」の選択に加える（ほかの選択では触らない）。136 の選択の状態は `unknownCandidate` を選べるようにして、`type = unknown` で送る。状態 27 の `pick` は、`zone: 'unknown'` を直接選べる領域に足した（`EFFECT_DIRECT_ZONES`）。新しい英語の文言はない（ログは既存の `${player_name} gains ${card_name} for free` などと、`gameEndTriggered` の `Unknown was gained`）。
- **画面の既存の不足を 1 つ直した**: 通知 `cardAcquired` の `to = deckTop`（A109・A114）を、`notif_cardAcquired` が見ていなかった（獲得したカードの置き場に入ってしまい、山札の枚数も増えなかった）。`to = deckTop` のときは、見えている置き場（探査列・Unknown）のカードを持ち主の山札へ飛ばして `deckCount` を増やし、獲得したカードの置き場は増やさないようにした。
- **仕様書から変えた点**: §6-5・§6-5c の「候補は探査列・探査山札の上だけで、Unknown は入れていない」を、この節で上書きする。Unknown の実効コストを、`ExplorePhase::targets` と同じ `CostContext`・`effective` の道で出している（新しい計算は作っていない）。`RandomHumans` は `unknownCandidate` があるときだけ選択肢に足す（STANDARD は常に null なので乱数の呼び出しは同じ）。
- **ハッシュ**: STANDARD の 4 つ（`[digest]`・`[digest-no-aux]`・3〜4 人の 2 つ）も、ABYSS の 2 つも**変わらない**（I-51 の後の値 `[digest abyss] db688aaa…`・`[digest-no-aux abyss] 65c250fb…` のまま）。通しのテストの中で、Unknown が効果による獲得の候補に入る場面が起きないため。メインエージェントが、通しのテストだけを `main` とこの枝で単独に流して比べ、全体も流して確かめた。
- **質問・採った案**: (1) 候補が Unknown だけのとき 136 のゾンビは Unknown を取る。案: ゾンビも強制の効果なので取る（ゲームが終わる）。候補が空なら効果が出ない既存の動きと並べた。(2) AI は Unknown を最優先。案: `AI-EXPLORE` の 1 と同じ。代案: 段の高さだけで決める（結果は同じ）。(3) `cardAcquired` の `cost`（Unknown）は実効コスト（探査と同じ）。列のカードは、いままでどおり段のコスト。

#### 6-6. イベントの入れ子と再開（`EffectRunner`）【提案】

ABYSS の効果は、1 つの効果が別の効果を起こす（除外 → 除外時 → 獲得 → 獲得時 → 整備 → 整備時）。5A は獲得時だけを `acquire_queue` に積んで `AcquireDispatch`（44）が順に解決する。これを一般化する。

| 項目 | 内容 |
| --- | --- |
| キュー | グローバル値 `effect_queue`（JSON の配列）。要素は `{kind: gain\|banish\|dock, player_id, card_id, card_no, origin, ctx}`。5A の `acquire_queue`（`{card_id, player_id}`）は `kind = gain` の要素として読み替える（古い形の値も読める） |
| 積む所 | 獲得（`AcquirePhase`・お守りの移動）・除外（`CardRemoval`）・整備（`DockService`） |
| 解決 | `EffectRunner::drain()` が、キューの先頭から 1 つずつ取り、そのイベントで働く効果（`Gain`・`Banish`・`Dock`・`Docked(Gain)` など）を `EffectSources` から集めて解決する。解決中に起きた新しいイベントは**先頭に**積む（深さ優先。「すぐ解決」＝ R10） |
| 選択が要るとき | 効果が選択を要求したら、`effect_request`（要求の内容）を保存して、汎用の選択の状態 27 `EffectChoice` へ。選択を受けたら `resume` で呼び出し元の状態に戻り、`drain()` を続ける（5A の `AcquireDispatch` の `resume` と同じ。戻り先は `effect_resume`＝状態 ID に保存） |
| 優先度の表 | 5A の `DrawPriorities`（ドロー時専用）に倣い、タイミングごとに「優先度→処理」の表を持つ: `ReturnPriorities`（帰還時）・`ExploreStartPriorities`（探査開始時）。**同じ入口（`EffectRunner`）から呼ぶ** |

汎用の選択の状態 27 `EffectChoice` は、**多重アクティブ**で、人ごとの `effect_request` を持つ。同じタイミングで複数の人が自分だけの効果を解決するとき（ドロー時の優先度 2・帰還時の優先度 2・お守りの獲得時（強）と（弱））に同時に決められ、1 人だけのときは 1 人がアクティブになる。要求の種類は `pick`（カードを選ぶ）・`assign`（各カードに行き先を選ぶ。A104・A115・A147・A156）・`order`（効果の順を選ぶ。§6-7）・`confirm`（する・しない）。

| 案 | 内容 | 長所 | 短所 |
| --- | --- | --- | --- |
| **S-1（推す）汎用の選択の状態 1 つ（27）+ 要求の種類** | §6-6 のとおり | 状態の数が少ない（5A の 32〜35・45〜47 の「効果ごとの状態」が増えない）。選択の UI（022）が要求の種類ごとに 4 つで済む | 多重アクティブの中で人ごとの要求を持つので、`getArgs` の `_private` が複雑。undo は多重アクティブでは使えない（公式。5A も同じ） |
| S-2 効果の種類ごとに状態を足す | `CARD_DISPOSE`・`DOCK_MOVE`・`DOCK_TURN`・`GAIN_TO_TOP` … | 5A と同じ書き方で読める | 状態が 10 個以上（25〜29 の範囲に収まらない）。UI の部品も同数 |

【提案】S-1。ただし、**5A の既存の状態（32〜35・45〜47・51）に STANDARD の効果の選択を残す**。ABYSS の `CARD_DISPOSE` などだけが状態 27 を使う。

#### 6-6b. 実装（I-43a）で決まったこと

I-43 は 2 つに分けた。**I-43a は状態クラスより下の層（`Flow/`）**、I-43b が状態 27・アクション・`Game.php` の配線。

- 部品: `Flow/EffectQueue`（列）、`Flow/EffectRunner`（`drain()`・`answer()`・`zombie()`・`requestFor()`・`waitingPlayers()`・`hasRequests()`・`enqueueEffect()`・`resumeState()`）、`Flow/DisposeEffects`（動かす効果の実行）、`Flow/EffectRequests`（要求の組み立て・回答の検査・ゾンビの回答・画面に渡す形）、`Flow/EffectRuleViolation`。取り出し口は `AcquirePhase::effectRunner()`。
- **列の要素**: `{kind: gain|banish|dock|effect, player_id, card_id, card_no, origin, step, ctx}`。`effect` は、出来事でない効果（ドロー時など）を直接動かすための種類で、I-44a が使う。5A の `acquire_queue` は、`effect_queue` がないときだけ獲得の出来事として読む（古い形のテーブルも続けられる）。
- **解決の順**: `drain()` は、効果を始める前にその効果を列から外す（`step` を進める）。効果が積んだ新しい出来事は残りの前に並ぶ（深さ優先）。選択待ちの間、列には「まだ始めていない効果」だけが残り、**列と要求だけから状態を復元できる**（再読み込みをはさむテストがある）。
- **要求**（`effect_request`。人ごと）: 画面に渡す項目は §16 の状態 27 の形（`type`・`source`・`candidates`・`min`・`max`・`dests`・`items`・`optional`・`prompt`）。回答は、`pick` が ID の list、`assign` が「カード ID → 行き先」、`order` が ID の list、`confirm` が真偽。**探査山札の上の候補**（A109・A114）は、伏せたカードの ID を漏らさないよう `id = −コスト`・`cardNo = 0`・`zone = 'pile'` で表し、回答も同じ値で指す。
- **遷移**: STANDARD の獲得時の効果は、いままでどおり状態 44〜47（遷移 `exclude`・`freeAcquire`・`blackHole`）。ABYSS の選択待ちは遷移 `effect`（→ 状態 27。I-43b）。
- **積む所**: 除外時は `CardRemoval`（デッキ・準備場・整備場から除外したときだけ。探査列では積まない。Q344）。**整備時は `DockService::dock()` の中で積む**（§5-2b は「呼び出し側が積む」と書いたが、積み忘れを防ぐため中に入れた）。ABYSS を入れていないゲームでは、何も積まれない。
- 5A の除外（107・155）は、「解決待ちを外す → 除外する」の順に入れ替えた（除外が積む出来事を、列の正しい位置に並べるため）。STANDARD の通知と順は同じ（通しのテストのハッシュが一致）。
- **獲得の解決の外で起きた除外**（探査中の 115 の除外、帰還のお守り 158 の除外）が積んだ出来事は、その場では解決されない。次に `drain()` が呼ばれたときに解決される。**I-44b（探査中）と I-45（帰還）で、除外の直後に `drain()` を呼ぶ**。
- 実装した 6 枚: A104・A115（山札の上 1 枚を見て、整備／除外か、上に戻す）、A105・A122（山札から 1 枚を整備してシャッフル。対象が 0 枚でもシャッフル。No.8）、A109（除外時）・A114（整備時。条件に合うカードを獲得して山札の上へ）。`card-effects.json` の下書きは直していない。`CARD_DISPOSE` の「元」の語彙に、山札だけを指す `pile` を使う（§4-2 の表にない名前。デッキ全体の `deck` と区別する）。
- AI（§11-2）: `AiEffectPolicy` に `topAssignment`（上に戻す）・`deckPick`（山札の上から最初の候補）・`disposeCount`（0。§17 の `count()` にあたる）・`dockTarget`（整備した順が最小）を足した。AI の要求は選択待ちにせず、その場で解決する。
- ゾンビ: 何も選ばない・動かさない・しない（A105 のように山札を見た効果は、シャッフルだけする）。

#### 6-6c. 実装（I-43b）で決まったこと

- **状態 27 `EffectChoice`**（多重アクティブ）。入るとき、`EffectRunner::waitingPlayers()` の人（AI は含まない）をアクティブにする。全員が答えたら、呼び出し元へ戻る。
- **`getArgs`**: 全員に渡すのは `pending: [{playerId, sourceCardId, sourceCardNo}]`（誰が・どのカードの効果で選んでいるか）だけ。要求の中身（候補・山札の中身）は、本人の `_private[playerId]` にだけ渡す（形は §16 の状態 27 の行。`type`・`source`・`candidates`・`min`・`max`・`dests`・`items`・`optional`・`prompt`）。
- **アクション**（アクティブな人だけ）: `actEffectPick(?array $cardIds)`、`actEffectAssign(array $cardIds, array $destIndexes)`（`cardIds[i]` の行き先が、要求の `dests` の `destIndexes[i]` 番目。0 始まり。全部の候補に必要）、`actEffectOrder(array $order)`、`actEffectConfirm(bool $yes)`。要求の種類と合わないアクション、候補にないカード・枚数・行き先の違反は、翻訳つきのエラーになる。`assign` の行き先を番号で受けるのは、文字列の配列の引数の受け方を公式のページで確かめられなかったため【未確認】。
- `effectChoiceRecorded`（§13-3）は送らない（要求は `effect_request` から再計算できる。5A の状態 31・35 も確認の通知を送らない）。回答で起きた通知だけを送る。
- **戻り先**: 呼び出し元が、状態 27 に出る前に `EffectRunner::setResumeState(自分の状態 ID)` を書く。27 は、表 `EffectChoice::RESUME_TRANSITIONS`（状態 ID → 遷移名）から戻る。いまの呼び出し元は 44 `AcquireDispatch`（遷移 `effect` → 27、戻りは `toAcquireDispatch`）だけ。**呼び出し元を足す手順**（I-44a の 30、I-45 の 54・55・52）: (1) 呼び出し元の `transitions` に `'effect' => StateId::EFFECT_CHOICE` を足す。(2) `drain()` が `effect` を返したら、`setResumeState` を書いて `'effect'` を返す。(3) `RESUME_TRANSITIONS` に 1 行足す。(4) 戻ってきたら `drain()` を続ける。
- 同じ人に続きの要求が出たときは、その人をアクティブのままにする（画面に新しい引数が届くかは Studio で未確認。続きの要求を出すカードは、いまの 6 枚にはない）。
- ゾンビ: その人に要求がある間、`EffectRunner::zombie()` を繰り返す。
- 6 枚の `choice`: A104・A115 は `actEffectAssign`、A105・A122・A109・A114 は `actEffectPick`（どれも状態 27）。
- **後のタスクで直すこと**: (a) `EffectRequests::validate` は `optional` を見ていない（任意の効果で 0 枚を返すと枚数の違反になる）。任意の効果を入れるタスク（I-44）で、任意なら最小を 0 にする。(b) `drain()` は 1 人の要求で止まる。複数の人が同時に要求を持つ形（ドロー時の優先度 2 など）は、I-44a で決める。(c) `prompt` は文言のキー。画面（022 の I-67）が、キーから文を作る。

- **続きの要求の届け方（I-68）**: 答えた後に同じ人へ次の要求が残るとき、`EffectChoice` は本人だけへの通知 `effectRequest`（引数 `request` = `getArgs` の `_private[playerId]` と同じ形）と、全員への通知 `effectPending`（引数 `pending` = `getArgs` の `pending` と同じ形）を送る（ログの文は空）。Studio で新しい `args` が届くかを確かめなくても、画面は通知で作り直せる。詳しくは [022 §8-3c](022-abyss-ui.md)。

#### 6-7. 帰還フェイズ（ABYSS を入れるとき）

016 §3-7 の手順を、状態に落とす（この節の「順」は下の表の番号。お守りの後の優先度 1 の帰還時を別の順にした分、016 の手順の番号とずれる）。ABYSS を入れないゲームでは、**今の遷移（48 → 50 → 52 → 53）のまま**で、新しい状態に入らない（§15-3）。

| 順 | 処理 | 状態 |
| --- | --- | --- |
| 1 | 帰還時・帰還整備（優先度 5 → 2。ABYSS の帰還時は 2 と 1 だけ）。お守りが移る**前**の持ち主で順を数える（R11）。準備場の横向きでないカードだけ | 新規 54 `ReturnStart`（GAME。48 の次。ABYSS のときだけ入る）。選択は状態 27（`resume` で 54 に戻る） |
| 2 | お守りが移る。（強）と（弱）の獲得時を同時に解決（016 No.15）。A156（招福のお守り）・158（厄除けのお守り）の獲得時 | 50 `ReturnAmulet`・51（5A の。お守りが 2 枚のとき、獲得時の選択を状態 27 で同時に行う） |
| 3 | 優先度 1 の帰還時（お守りが移った後）: A111（お守りを獲得したら裏返してよい） | 新規 55 `ReturnLate`（GAME。51 の次） |
| 4 | 山札を作り直す（準備場・獲得・裏向き・整備場の縦・山札）。その後、整備場の横を縦にする。シャッフルの後の効果（143・A148）。A149 の「状態を変えない」の 3 枚まで | 52 `ReturnShuffle`（5A の。整備場の処理を足す。`placeBeacons` の記録に A148 を足す） |
| 5 | 探査列を詰めて足す（コスト 10 の列も） | 53 `ReturnRefill`（5A のまま） |

**順 1 の実装**【提案】: 優先度 5 → 2 のカーソルで進める。

1. 帰還時・帰還整備を、各人の「準備場の横向きでないカード」から作る（A128 の持ち主の帰還整備は任意）。解決する前に準備場を離れたカードの効果は発動しない（R9。Q374・Q436）。後から準備場に来たカード（交換）は、その優先度がまだなら発動する（Q391。ABYSS では起きない）。
2. 各人の優先度 2 の行は、帰還時の行（A101・A108・A125・A149）と帰還整備のバッジのカード。**自分だけに作用するので、全員が同時に解決する**（R4）。人ごとに「次に解決する行」を選ぶ（順が結果を変えうる: 解決前に離れたカードの効果は出ないので、帰還整備や A101・A125 の整備で準備場から離すと、そのカードの効果が出なくなる）。順の扱いは**未確定 No.1**。暫定案: 2 つ以上の行が残っていて、そのうち動かす効果（`CARD_DISPOSE` など）が 1 つ以上あるときだけ本人に順を選ばせる（状態 27 の `order`）。帰還整備のバッジは「いつでも最後に自動」にはしない（A108・A125 の効果で整備されるカードの帰還整備が不要になる、A128 で任意になる、などで本人の判断が要る）。
3. 手順 1 が終わるとき、帰還整備のカードを整備場に横向きで置く（`DockService::dock`）。整備時（A114）が出る。
4. **A111・A148 の優先度 1 の帰還時**は、順 1 が終わった時点で準備場に残っているカードを**記録**する（`return_records`）。A111 は順 3 で、A148 はシャッフルの後（順 4）で、記録されたカードの効果を解決する（シャッフルで準備場が空になるので、混ぜる前に記録する。Q436: 順 1 で整備場に移ったカードは記録されず、発動しない。→ 未確定 No.4）。

**順 4（山札の作り直し）の整備場の処理**:

1. 各人について、混ぜる対象 = 準備場のカード（横向き・裏向きも）・このラウンドに獲得したカード・**整備場の縦向きのカード**・山札。ただし A149 の「状態を変えない」を選んだ最大 3 枚は混ぜず、向きも変えない（Q452）。
2. 混ぜた後、整備場の**横向きのカードを縦向きにする**（A149 の対象を除く）。このラウンドの手順 1 で整備場に置いたカード（帰還整備）も、ここで縦向きになる（ABYSS-3）。
3. シャッフルの後の効果（優先度 1）を解決する。自分の効果どうしは好きな順で、**最後に置いたカードが山札の一番上**（Q359）。5A の `placeBeacons`（143）の記録の仕組みに、A148（`return` 優先度 1）の記録を足す。置く順の選択は、同じ人に 2 枚以上あるときだけ本人に選ばせる（未確定 No.1 と同じ扱い）。
4. 通知: 5A の `cardsGatheredToDecks`（N29）に整備場から混ざったカードの ID を足す（`fromDock`）。縦向きになったことの通知 `dockUprighted`（§13-3）。

**最終ラウンド**: 帰還フェイズは通常どおり行う（Q312）。整備場のカードはデッキとして名声に数える。

#### 6-7b. 実装（I-45a）で決まったこと

I-45 は 2 つに分けた。**I-45a は順 1（状態 54）と順 4 の整備場の処理**。お守りの移動（順 2。強弱 2 枚・A156・158 の除外の後の解決・`amuletMoved` の `strong`）、状態 55（A111 の裏返し）、A148（獲得時の自分自身の整備・シャッフルの後に山札の上）は **I-45b**。状態 50・51 は触っていない。

- **状態 54 `ReturnStart`**（GAME）。ABYSS のゲーム（`abyss` が true）だけ、`ExploreTurnStart`（41）の `allDone` が新しい遷移 `returnStart` で 54 に入る（§13-1 の「48 の遷移を足す」は、実際の 50 への道が 41 の `allDone` なので、そこに足した）。それ以外は 5A のまま 50 へ。54 の遷移: `effect` → 27（戻りは 54）、`acquire` → 44、`next` → 50。処理は新しい `Flow/ReturnStartPhase`。入るとき `phase` を `return` にする（A107 の「探査フェイズだけ」が働かない）。
- **27・44 から 54 へ戻る**: `EffectChoice::RESUME_TRANSITIONS` に `RETURN_START => 'toReturnStart'`。44 は `phase` が `return` のとき遷移 `toReturnStart`（新設）で 54 に戻る。整備時の効果（A114）が積んだ出来事は、54 が列が空でないのを見て 44 に渡す（R10）。
- **行**（グローバル値 `return_cursor`。`started`・`rows`（人 → 行の並び）・`next`）: 人（AI の席を含む）ごとに、優先度 2 の帰還時の行（準備場の横向きでないカード（付加カードを含む）の `Trigger::Return` の効果。準備した順）→ 帰還整備の行（準備場の宿主。印は宿主か付加カードのどちらかが持てばよい。Q362）。組ごとに、人ごとに行を 1 つずつ始め（`EffectRunner::beginReturnStarts`）、選択が要る人の要求を同時に出す。組のたびに、残りの行から準備場を離れたものを外す（R9。Q374・Q436）。
- **順の選択（未確定 No.1 の暫定案のとおり。残りが帰還整備だけのときは → 024 §5 で変更（2026-12-15）。順は聞かず、A128 が無ければまとめて整備、あれば準備した順に 1 枚ずつ確認）**: 人（AI を除く）に、残りが 2 行以上で、動かす行（帰還整備・`CARD_DISPOSE`）が 1 つ以上あるとき、**次に解決する行を 1 つ選ばせる**（状態 27 の `pick`。`prompt: returnNext`。候補は行のカード。ゾンビは何も選ばず、先頭の行から）。結果が順で変わる組（A125 と A101 など）にだけ出る。A149 は、帰還整備が先に済んでいるかで選べる整備場のカードが変わるので、動かす行と一緒に残るときに順を聞く。AI は行の並びのまま（帰還時 → 帰還整備）。
- **A101・A108・A125**（新しい `DisposeEffects` の変種 `rigDock`）: 準備場のカード（付加カードを除く）から `pick`。A101 は[地球]を 0 枚から好きな枚数、A125 は 0 枚から好きな枚数、A108 は表向き（横向きも）1 枚（強制。準備場が空なら何もしない）。整備は `DockService::dock`（横向き。整備時が出る）。AI は A101・A125 が 0 枚、A108 は準備場の最後に準備したカード（`rigTarget`）。
- **帰還整備**: 強制は、その場で整備場に横向きで置く（通知 `cardDocked` の `from: rig`。`source` なし）。A128 が整備場にある人は任意（`confirm`。`prompt: returnDock`。行ごと）。AI は A128 があると整備しない（未確定 No.7）。ゾンビは「しない」。A128 は A108 も任意にする（`min` が 0）。
- **A149 の帰還時**（`DOCK_TURN` の `KEEP_STATE`。変種 `keepState`）: 整備場（縦・横。この帰還フェイズに整備したものも）から 3 枚まで（0 枚可。`prompt: dockKeep`）を選び、`return_records` の `keep`（人 → カード ID）に記録するだけ。AI は 0 枚。
- **`return_records`**: `late` = 順 1 が終わった時点で準備場に残っている優先度 1 の帰還時の効果（`{player_id, card_id, card_no, index}`。A111・A148）。**記録するだけ**。`keep` = A149 の記録。54 の初めに全体を初期化する。52 は `keep` だけを空にする（`late` は **I-45b が 55・52 で解決して空にする**）。
- **付加カード（146）**: `CardRepository::moveToDock` は、付加カードを宿主の次から 1 枚ずつ別の順で置く（付け先との関係は解く。向きは同じ）。`DockService::dock` の通知 `cardDocked` の `cards`・`orders` に付加カードも別々に載る。整備時の効果は宿主だけが出す（未確定 No.15 のまま）（→ §6-5d で変更。2026-12-14）。元が付加カード（`Zone::Attached`）のカードの `from` は `rig`。
- **順 4（52 `ReturnShuffle`。ABYSS のときだけ）**: 混ぜる対象に整備場の**縦向き**を足す（A149 の `keep` のカードを除く）。混ぜた後、整備場の**横向き**を縦にする（`keep` のカードを除く。通知 `dockTurned`、`reason: return`、ログなし。§13-3 の `dockUprighted` は使わず、すでにある `dockTurned` に合わせた）。`cardsGatheredToDecks` に `fromDock`（**人 → 混ぜた整備場のカード ID**。空の人は `[]`。ABYSS のときだけ）を足し、整備場の枚数を知らせる `countersUpdate`（`dockCount` など）も送る。`gathered`（準備場・獲得したカード）は変えない。整備場から混ざったカードの ID は付け替える。`keep` はここで空にする。
- **最終ラウンド（Q312）**: 帰還フェイズは通常どおり。整備場のカードは `Zone::deckZones()` に入っており、名声に数える（`FameTotals`。テストで確認）。
- **AI・ゾンビ・再読み込み**: 要求は `effect_request`・`return_cursor`・列から復元できる（再読み込みのテストがある）。AI は選択の状態に入らない。
- **STANDARD の道を変えた所**: ABYSS を入れないゲームは `ExploreTurnStart` が今までどおり 50 へ（`isAbyss()` が false）。44 の `phase === return` の分岐は、STANDARD では帰還フェイズに 44 へ入らないので通らない。52 の整備場の処理と `fromDock` は `abyss` が true のときだけ。
- **I-45b がつなぐ所**: (1) 54 の次は 50（お守りの移動）。強弱 2 枚・獲得時の同時の解決・A156・158 の除外が積んだ出来事は、帰還フェイズでは 50・51 から 44 へ出て、`phase === return` の遷移 `toReturnStart` が 54 に戻ってしまうので、**50・51 から出る場合は戻り先を別に持つ**（`acquire_return` の仕組み）こと。(2) `return_records.late` を 55（A111。51 の次）と 52（A148。シャッフルの後。`placeBeacons` の記録に足す）が解決して空にする。(3) 52 の `fromDock` の後で A148 を山札の上に置く。

#### 6-7c. 実装（I-45b）で決まったこと

I-45b は、順 2（お守りの移動の後の獲得時）・順 3（状態 55）・順 4 のシャッフルの後の効果（A148）と、A148 の獲得時。新しい部品は `Flow/ReturnAmuletPhase`（状態 50・51・55 の ABYSS の道）、`States/ReturnLate`（55）、グローバル値 `return_progress`（進み具合）。

- **状態 50（ABYSS のゲームだけ新しい道）**: `ReturnAmuletPhase::advanceAmulet`。お守りを強い方から移し（`ReturnPhase::transferAmulets`）、動かす獲得時（A156）の獲得の出来事を、強い方から列に積んで状態 44 へ（遷移 `acquire`）。44 が終わると 50 へ戻り（遷移 `toReturnAmulet`）、158 の獲得時（準備場の 1 枚を任意除外）を状態 51 に求め、すべて終わったら 55 へ（遷移 `late`）。ABYSS を入れないゲームは、今までどおり 50 →（51 →）52（`moveCharmStep`）で、55 に入らない。獲得時は、所有権が変わらず自分のままのときも出す（Q592）。獲得者が AI なら、A156 は 0 枚（要求を出さない）、158 は使わず 51 に入らない。
- **戻り先**: 50・51・55 から状態 44 へ出るときは、グローバル値 `acquire_return` に自分の状態 ID（50 か 55）を書く。44 は、帰還フェイズ（`phase = return`）で `acquire_return` が 50・55 なら、それを消して遷移 `toReturnAmulet`・`toReturnLate` で戻る（書いていなければ、今までどおり 54 へ。`toReturnStart`）。状態 27 へ出るのは 44・55・52 からで、27 の戻り先の表（`RESUME_TRANSITIONS`）に 55（`toReturnLate`）と 52（`toReturnShuffle`）を足した。50 は直接 27 へ出ない（選択はいつも 44 を経る）。
- **状態 51（158）**: 型・説明文・`getArgs`・アクションは変えない。遷移を足しただけ（`acquire` → 44、`toReturnAmulet` → 50、`toReturnLate` → 55）。ABYSS のゲームでは、除外が積んだ除外時の出来事（A109 など）があれば 44 へ出て、終わったら呼び出し元（50 か 55。グローバル値 `return_progress.back`）へ戻る。ABYSS を入れないゲームは今までどおり `done` → 52。
- **強弱 2 枚の獲得時は、同時にではなく、強 → 弱の順に 1 つずつ解決する**（A156 が先、158 が後）。016 No.15 の作者回答は「同時」（互いに干渉しない）だが、158 は状態 51（ACTIVE_PLAYER）で、A156 は状態 27 なので、同時に待てない。互いに干渉しないので結果は変わらず、待つ人が順番になるだけ。→ 未確定 No.37。
- **通知 `amuletMoved`**: ABYSS のゲームだけ `strong`（bool）を足す。ABYSS を入れないゲームの args は変わらない。
- **状態 55 `ReturnLate`（GAME。ABYSS のゲームだけ）**: `ReturnAmuletPhase::advanceLate`。`return_records.late` の A111 の記録を、（強）の持ち主が先、同じなら記録の順に 1 つずつ取り出し（記録から外す）、次の条件をすべて満たすときだけ解決する: 効果のカードがまだ準備場の横向きでないカード（付加カードを含む）にある（R9・Q436。158 の除外・A156 の整備などで離れたら発動しない）、その人がお守りを持っている（持っているお守りは、この帰還フェイズでみな獲得している。持ち続けた場合も。Q592。→ 未確定 No.38）、AI でない。要求は状態 27 の `confirm`（`prompt: flipAmulet`・`optional`。候補は持っているお守り）。ゾンビは「しない」。遷移: `effect` → 27（戻りは 55）、`acquire` → 44（戻りは 55）、`exclude` → 51（戻りは 55）、`next` → 52。
- **A111 の裏返し**: `CardRepository::setCardNo` で、お守りの `card_no` を相手の面（`CardDefinition::amuletBack`）に書き換える。通知 `amuletFlipped`（`player_id`・`player_name`・`from_card_no`・`to_card_no`・`card: {id, cardNo, art}`（`cardNo` は裏返した後の面）・`card_name`）。**裏返した面の獲得時は、この帰還フェイズにまだ出していなければ出す**（Q432）。出した面は `return_progress.resolved`（お守りのカード ID → 面のカード番号）に持つ（50 の獲得時を出した面を最初に入れる）ので、すでに出した面へ裏返しても、もう一度は出ない（Q515）。裏返して A156 になれば、獲得の出来事を積んで 44 で解決する。158 になれば、`return_progress.ward` に人を書き、55 が状態 51 へ送る（準備場が空なら送らない）。→ 未確定 No.39。
- **A148 の獲得時**（`DisposeEffects` の変種 `selfDock`。`CARD_DISPOSE` の `source: self`）: このカード自身を整備する（強制。選択なし）。獲得したカードの置き場か山札の上にあるときだけ。すでに整備場にあるときは何もしない（Q341）。AI も整備する。
- **A148 の帰還時**: 順 1 の終わりの記録（`late`）のうち、シャッフルの直前にまだ準備場の横向きでない所にあるものだけを、混ぜるときに新しい ID に書き直して残す（`ReturnPhase::shuffle`。55 までの間に A156 の整備・158 の除外で準備場を離れたカードは、ここで外れる。R9・Q436）。シャッフルの後、143（`top_after_shuffle`）→ A148（記録の順）の並びで、山札の上に 1 枚ずつ置く（最後に置いたカードが一番上。Q359。通知は 143 と同じ `beaconPlaced`）。置いたら記録（`top_after_shuffle`・`late`）は空にする。
- **山札の上に置く順の選択**（ABYSS のゲームだけ）: 同じ人（AI でない）に 2 枚以上あるとき、本人に順を選ばせる（状態 27 の `order`。`prompt: returnTopOrder`。先頭が先に置くカード。ゾンビ・AI は既定の順）。そのため状態 52 は、`ReturnPhase::shuffleStep` で混ぜて 1 人以上に順を聞くとき遷移 `effect` → 27（戻りは 52。遷移 `toReturnShuffle`）で出る。戻ったら（`return_progress.shuffled`）片づけて 53 へ。順を聞かない人のぶんは、そのとき置く。→ 未確定 No.40。
- **`return_progress`**（グローバル値。ABYSS のゲームだけ）: `amulet`（50 の段。''・`gain`・`ward`・`done`）・`back`（51 の戻り先。50 か 55）・`resolved`・`ward`・`shuffled`。54 の初めと、52 の終わりに初期化する。再読み込みしても、50・55・52 の続きは `return_progress`・`return_records`・`effect_queue`・`effect_request` から復元できる（テストがある）。
- **STANDARD の道を変えた所**: ABYSS を入れないゲームは、50 が `moveCharmStep`（今までと同じ。内部で `transferAmulets` に分けたが、動きと通知は同じ）、51 は `done` → 52、52 は `shuffleStep` が `shuffle` をそのまま呼ぶだけ（`placeTops` は 143 の記録だけを、今までと同じ順で置く）。通しのテストの全ゲームのハッシュが一致することで確かめた。
- **AI・ゾンビ・再読み込み**: 上の各項のとおり。AI は A111 を使わず、お守りを受け取るときの獲得時は 020 のとおり（A156 は 0 枚、158 は使わない）。
- **仕様書から変えた点**: (1) 強弱 2 枚の獲得時を、同時にではなく強 → 弱の順に解決した（理由は上。未確定 No.37）。(2) 158 は 5〜6 人でも状態 27 でなく状態 51 のまま（§8-3 の【提案】どおり。51 の型を変えない）。(3) 52 の「置く順の選択」を、A148 だけでなく 143 も含めた同じ人の山札の上に置くカードすべてにした（未確定 No.40）。

#### 6-8. 終了条件・同点

- 終了条件: 5A の `GameEndTrigger` を、`farthest_pile`（コスト 10 を入れたら 10、入れなければ 8）の探査山札が尽きたとき、または Unknown を獲得したときにする。**コスト 10 を入れたとき、コスト 8 が尽きても終わらない**（016 §3-8）。尽きる判定は探査・補充の両方（5A のまま）。
- 通知・統計の `reason`: 5A は `unknown`・`pile8`。コスト 10 が尽きたときの値を足す（§13-4）。**通知 `gameEndTriggered` の `reason` は、コスト 10 を使うゲームで最も遠い探査山札が尽きたとき `pile10` にする**（5A の `pile8` は、コスト 8 が最も遠いゲームのときだけ。画面（022 の I-63）は `unknown`・`pile8` 以外を「最も遠い探査山札が尽きた」として扱う。I-46 で実装する）。
- 同点: Unknown の獲得 → **深淵を持つカードが少ない人** → ラニアケア → おとめ座 → 天の川 → 太陽系 → 同順位。`FinalScorer::symbolCounts` に `abyss` を足し、`aux` の符号化を直す。**5A の符号化は 10 進の 2 桁ずつ（上限 99）で、深淵を足すと 10 桁を超えて符号付き 32 ビットに収まらない**【実測】（5A の `aux` は最大でも約 2 億）。【提案】2 進の 6 ビットずつ（各数を 63 で打ち切る）にし、上から Unknown（1 ビット）・深淵・ラニアケア・おとめ座・天の川・太陽系の順に詰める。合計 31 ビットで `2147483647` 以下。デッキの 1 所属のアイコンが 63 を超えることはない（デッキは最大でも数十枚）。`player_score_aux` は終了時にだけ書くので、**進行中のゲームへの影響はない**。
- 深淵の数え方: 深淵を持つカードの数はコスト 10 を入れなければ 0（016 §3-8）。A130 は所属がラニアケアで、深淵を持たない。
- 公開する同点処理のサマリー（`tieBreakSummaries`・`finalScore`（N35）の `symbols`）に `abyss` を足す。5A は `abyss: 0` を出している【実測】ので、形は変わらない。

#### 6-8b. 実装（I-46a）で決まったこと

I-46 は 2 つに分けた。**I-46a は終了条件・同点処理・統計・`tie_breaker_description`**（この節）。`GameSetup` の ABYSS・コスト 10 の山札づくり・Unknown II／III、ゲームオプション 103〜105、`getAllDatas` の `options.abyss`・`options.cost10` は **I-46b**（`setupNewGame` は `abyss` を false のまま、`explore_costs` を 5A の既定のまま書く）。

- **終了条件**: 尽きる判定（`ExplorePhase`・`ReturnPhase::refill`）は、すでに `farthestCost()`（= `max(exploreCosts())`）で判定していたので、判定そのものは変えていない。理由の文字列だけを `GlobalValues::farthestPileReason()` に替えた（コスト 10 を使うゲームは `pile10`、使わないゲームは `pile8`）。`setEndReason` は `pile10` を受ける。`gameEndTriggered` の `reason_label` は `the Cost 10 supply pile is empty`（`pile10` のとき）。
- **同点**: `FinalScorer::symbolCounts` は `abyss` を**最後のキー**に足した（通知 `finalScore` の `symbols` のキーの順を 5A から変えないため）。`aux` は 2 進の 6 ビットずつ（上から 未確認帯域 1 ビット・深淵・ラニアケア・乙女座・天の川・太陽系。各数は 63 で打ち切り、63 から引く）で 31 ビット。深淵が 0 枚のとき、5A の符号化と同じ順位になる（単体テストで、5A の式を参照用に残して乱数の 2 万組で比べている）。
- **サマリー**: 通知 `finalScore` の `symbols.abyss` は実際の枚数（STANDARD のゲームは 0 で、形は 5A と同じ）。`FameTotals::tieBreakSummaries`（`finalSummaries`）は、`abyss` が true のゲームのときだけ**平らな `abyss`** を足す（STANDARD は 5A の形のまま）。
- **統計**: 38 `cards_docked`（ABYSS のときだけ初期化。通知 `cardDocked` の `cards` の枚数。`from` が `dock`（整備場の中で動くだけ）は数えない）、39 `deck_abyss`（コスト 10 のときだけ初期化。`finalScore` の `symbols.abyss`）、40 `strong_amulet_rounds`（5〜6 人のときだけ初期化。状態 50 で（強）の持ち主に 1）。`end_reason` の値 3 = コスト 10 の山札が尽きた。記録は、`Game::mjSendNotifications` が `abyss`・コスト 10 のゲームかを渡し、その変種のときだけ書く（初期化していない統計に書くとフレームワークがエラーにする）。
- **`tie_breaker_description`**: `Unknown gained; then fewer Abyss, Laniakea, Virgo Cluster, Milky Way and Solar System cards owned, in this order`。§12-2 は `Virgo` と書くが、`terms.md` が決定済みで **Virgo Cluster**（文言は Virgo Cluster。`[Virgo]` はトークンだけ）なので、Virgo Cluster のままにした（未確定 No.41）。
- **進行度**: 変えていない。`getGameProgression` は `farthestCost()`・`exploreCosts()` で数えるので、コスト 10 を使うゲームはコスト 10 の山札で進む。
- **基準のハッシュ**（通しのテスト。`player_score_aux` の値の符号化を直したので、`[digest]` の 2 行は今回に限って変わる。`player_score_aux` の列だけを除いた `[digest-no-aux]` は実装の前後で一致した）:

| 行 | 実装の前 | 実装の後（新しい基準） |
| --- | --- | --- |
| `[digest]` | `568329799f5fcf000d1977a6e93908c0` | `76160e2ca95da0696036ac6d4ef2bf1c` |
| `[digest 3-4 players]` | `fe5538ed10fa6fe6db8e9606115ff943` | `3cf4b297c85b2966b23e1778dc04f8ad` |
| `[digest-no-aux]` | `b9adf9a5f6e640b9762fc9869aa85666` | 同じ |
| `[digest-no-aux 3-4 players]` | `2bb3ad3f30fa50d2c097008239481ac4` | 同じ |

- **既存のテストの直し（統計）**: ABYSS のゲームをグローバル値で作る 5 つのテスト（`AbyssDrawEffectsTest`・`AbyssDrawDockEffectsTest`・`AbyssGainEffectsTest`・`AbyssReturnTest`・`EffectChoiceStateTest`）は、`setupNewGame` の後に `abyss` を true にするので、その後に `$game->stats->init(false, true)` を足した（`cards_docked` を初期化するため。I-46b で `setupNewGame` が `abyss` を書けば不要になる）。
- **I-46b に残したこと**: セットアップ（ABYSS・コスト 10 の山札・Unknown II／III・お守りの強弱の準備）、ゲームオプション、`getAllDatas` の `options`。これらができるまで、`abyss` が true のゲームは本物のゲームには現れない（テストはグローバル値を直接置く）。

### 7. コスト 10（深淵）・Unknown II／III

#### 7-1. 探査山札・探査列

- 5A の `GameSetup::EXPLORE_COSTS = [2, 4, 6, 8]`（定数）は、**ゲームごとに決まる値**にする。コスト 10 を入れるとき `[2, 4, 6, 8, 10]`。入れないとき 5A のまま。【実測】`EXPLORE_COSTS` を直接読む所は 9 か所（`Game`・`BoardView`・`DrawResolver` 2・`AcquirePhase`・`ExplorePhase` 2・`ReturnPhase` 2）、`farthestCost()` を読む所は `GameSetup`・`Game`・`ExplorePhase` 2・`ReturnPhase`（`grep -rn "EXPLORE_COSTS\|farthestCost" src/modules/php`）。
- 【提案】グローバル値 `explore_costs`（`setupNewGame` が書く `list<int>`）を `Data/GlobalValues::exploreCosts()` で読む。古いテーブル（値がない）は `[2, 4, 6, 8]` を返す。`farthestCost()` は `max(exploreCosts())`。`GameSetup::EXPLORE_COSTS` は「5A の既定」の定数として残し、直接読む 9 か所を `exploreCosts()` に替える（挙動を変えない PR にできる。§15 の I-42）。
- 規定枚数と列の枚数は、`GameSetup::QUOTAS`・`ROW_SIZES`（016 §3-9 の表。5A がすでに 2〜6 人・コスト 10 まで持つ）から引く。**2 人は 3 席**（人 2 人＋AI）の列を使うので、`run()` に渡す席の数（3）で引く（5B のまま）。`SUPPORTED_PLAYER_COUNTS` を `[3, 4, 5, 6]` にする。
- コスト 10 の探査山札の上は、**所属が[深淵]の効果のないカード**として扱う（016 §4-5）。`CostContext::pileSymbol`（5A）に `Symbol::Abyss` を足す。
- 探査列の位置: コスト 10 の列はコスト 8 の隣（探査山札から遠い端が 0 番。5A の定義のまま）。画面での段の並びは 022。

#### 7-2. 探査カードの選び方（オプション 105）

| 場合 | コスト 2〜8 の候補 | コスト 10 の候補 |
| --- | --- | --- |
| ABYSS を入れない（拡張 = STANDARD のみ。3〜4 人・2 人） | STANDARD の探査カード | なし |
| ABYSS を入れる・**全部から**（既定） | STANDARD ＋ ABYSS の探査カードをコストごとに合わせた全部から規定枚数を無作為に | ABYSS の 16 枚から規定枚数（6／8／10／12）を無作為に |
| ABYSS を入れる・**ABYSS を優先** | ABYSS のそのコストのカードを先に全部入れ、足りない枚数を STANDARD から無作為に足す（ABYSS が規定枚数を超えるコストは ABYSS から無作為に選ぶ） | 同上（ABYSS のみ） |
| ABYSS を入れる・コスト 10 を入れない（3〜4 人・2 人） | 上の「ABYSS を入れる」と同じ。ただしコスト 10 の山札・列は作らない | 作らない |

- 【実測】ABYSS の探査カードの数は、コスト 2 が 13、4 が 8、6 が 8、8 が 7、10 が 16（`cards_v2.csv` の `ext = ABYSS`、`kind = card`、`cost` で数えた）。STANDARD は 2・4 が 15、6 が 12、8 が 10。各人数の規定枚数（2〜3 人 13/13/10/8/6、4 人 15/15/12/10/8、5 人 18/18/15/12/10、6 人 21/21/18/14/12）に対して、**ABYSS を優先するとき ABYSS が規定枚数を超えるのは、コスト 10（16 > 6/8/10/12）**だけ（コスト 2 は 2〜3 人で 13 と同数）。それ以外は STANDARD から足す。
- **選ばれなかったカードは作らない**（5A のとおり）。
- `GameSetup::createExploreDecks` は、候補の取り方（`CardDefinitions::byCost($cost)` が**全カード**から引く）を、`set` と「ABYSS を入れるか」で絞る。乱数の呼び出しの順は、ABYSS を入れないとき 5A と変えない（既存のテストの種の再現性）。

#### 7-3. Unknown

| 人数・オプション | 使う Unknown |
| --- | --- |
| コスト 10 を入れない（STANDARD のみ、または ABYSS でコスト 10 なし） | 156（無印。コスト・探査力・名声 10） |
| 3〜4 人・2 人でコスト 10 あり | A153（Unknown II。12） |
| 5〜6 人 | A154（Unknown III。13） |

- Unknown の獲得は、**区分が Unknown のカード**（156・A153・A154）で判定する。5A は `CardKey::Unknown`（156 のみ）で判定する所がある【実測】: `Stats/StatsRecorder.php` 87・134 行。`ExplorePhase`・`BoardView` は `Zone::Unknown` で引くので影響しない。`CardKey::Unknown->matches` を `CardCategory::UnknownBand`（5A の区分名）の判定に替える（I-42）。
- 探査できる条件は、Unknown のコスト（10・12・13）を探査出力が満たすこと。**Unknown は探査場のカードだが、探査列のカードでも探査山札のカードでもない**（Q109・Q437）。探査列のカードを探査できなくする効果（A119・曇った宇宙望遠鏡）は、Unknown を止めない（カードの文にも「[Unknown]除く」とある）。

#### 7-4. 「ABYSS を入れてコスト 10 を入れない」とき

- 016 §4-6 のとおり。コスト 10 の山札・列を作らず、終了条件は「コスト 8 の山札が尽きる、または Unknown（無印）の獲得」。ABYSS のコスト 2〜8 のカードと整備は使う。
- **深淵に触れる効果**（A130。深淵のコストを下げる・数える）は、深淵のカードがなければ、その分は何も起きない。**深淵だけに依存する効果を持つカードはない**（§9 で A130 の効果が[ラニアケア]/[深淵]の「または」であることを確認した）ので、効果が空振りしても詰まらない。
- 同点の [#2]（深淵が少ない人）は全員 0 で、次に進む。

#### 7-5. 実装（I-46b）で決まったこと

I-46 の後半。ABYSS・コスト 10 の準備と、ゲームオプション 103〜105 の値の読み取りを実装した。**`src/gameoptions.jsonc` は変えていない**（オプションを卓に出すのは、画面（022）と ABYSS の通しのテストがそろった後の別のタスク）。そのため、本物の卓では 103〜105 の値は来ず、ABYSS のゲームは現れない（テストは `Environment::$options` に値を入れる）。

- **オプションの値の読み方**: `Game::mjGameOptions(人の数)` が `Setup/GameVariant::fromOptions` を呼ぶ 1 か所。`abyss = 人 >= 5 || 103 == 2`、`cost10 = 人 >= 5 || (abyss && 104 == 2)`、`cardSelection = 105 == 2 ? 2 : 1`（§12-1 の式のとおり。2 人（AI）は人の数 2 で 3〜4 人と同じ）。値が `null`（オプションがない・古い卓）のときは、103 が 2 でなければ STANDARD だけ。**103 が 2 で 104 が `null` のときは 104 の既定（Yes）、105 が `null` のときは既定（全部から）**として扱う。**既定では 103〜105 を読まない**（`GameSetup::$abyssOptionsDefined`。既定 false のとき `mjGameOptions` は番号を読まずに STANDARD だけを返す）。`tableOptions->get` は、定義していない番号を本物のフレームワークが読んだときの挙動が公式のページに書かれていない【未確認】ので、`gameoptions.jsonc` に定義するまでは 1 回も呼ばない（`main` は Studio に自動で同期され、すべての新しい卓の準備で走るため）。**オプションを卓に出すタスクで、`gameoptions.jsonc` の定義と同時に既定を true にする**。テストは `Environment::reset` が true にして注入した値を読み、false のときに 103〜105 が読まれないことも 1 つのテストで確かめている。`mjOptionOrNull` は、読む場合の例外を null にする保険として残した。
- **対応表**:

| 103 | 104 | 105 | `abyss` | `cost10` | `explore_costs` | 候補（コスト 2〜8） | コスト 10 | Unknown |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| なし・1 | 任意 | 任意 | false | false | `[2,4,6,8]` | STANDARD のみ（5A と同じ乱数の順） | なし | 無印（typeId 56） |
| 2 | 1 | 1 | true | false | `[2,4,6,8]` | STANDARD + ABYSS の全部から | なし | 無印（56） |
| 2 | 1 | 2 | true | false | `[2,4,6,8]` | ABYSS を全部（超えたら ABYSS から）、足りない分を STANDARD から | なし | 無印（56） |
| 2 | 2 | 1 | true | true | `[2,4,6,8,10]` | 全部から | ABYSS の 16 枚から規定枚数 | II（A153。typeId 1053） |
| 2 | 2 | 2 | true | true | `[2,4,6,8,10]` | ABYSS を優先 | 同上 | II（1053） |
| 人 5〜6 | 隠す | 隠す | true | true | `[2,4,6,8,10]` | 105 に従う | ABYSS から | III（A154。1054。I-47 で使う） |

- **グローバル値**: `abyss`・`cost10`・`card_selection`・`explore_costs` を `GameSetup::run` が書く（`GlobalValues::isCost10`・`cardSelection` を足した。古いテーブルは false・1）。`getAllDatas` の `options` は、**ABYSS のゲームのときだけ** `abyss`（true）・`cost10`・`cardSelection`（1 または 2）を足す（オプションの値でなく、準備が決めた値。STANDARD のゲームの `options` は 5A の 3 項目のまま）。統計の初期化は、準備が決めた `isAbyss()`・`isCost10()` を `stats->init` に渡す（`cards_docked` は ABYSS、`deck_abyss` はコスト 10 のとき）。`strong_amulet_rounds` は 5〜6 人（I-47）。
- **探査カードの選び方**（`GameSetup::pickExploreCards`）: ABYSS を入れないゲームは、5A と同じ（STANDARD の候補をシャッフルして先頭から規定枚数。乱数の呼び出しの順を変えない）。ABYSS を入れるゲームは、候補を区分が漂流カードのものに絞る（コスト 10 には Unknown（無印）も同じ数字のコストを持つため）。「全部から」は STANDARD と ABYSS の候補を合わせてシャッフルし先頭から規定枚数。「ABYSS を優先」は、ABYSS が規定枚数以上ならそれをシャッフルして先頭から規定枚数、足りなければ ABYSS を全部入れ、不足分を STANDARD のシャッフルの先頭から足す。コスト 10 は ABYSS の 16 枚しかないので、どちらの選び方でも同じ（ABYSS から規定枚数）。
- **枚数**（テストで確かめた。探査山札 + 探査列）: 3 席（3 人・2 人 + AI）は 13/13/10/8（+ コスト 10 で 6）、4 人は 15/15/12/10（+ 8）。列は 3/3/2/2（+ 2）と 4/3/2/2（+ 2）。ABYSS を優先するときの ABYSS の枚数は、コスト 2・4・6・8 でそれぞれ 3 席は 13・8・8・7（4 席は 13・8・8・7）、コスト 10 は 6（3 席）・8（4 席）。4 席のコスト 2 は規定 15 に対し ABYSS が 13 なので、STANDARD が 2 枚入る。3 席のコスト 2 は規定 13 と ABYSS 13 が同数で、全部 ABYSS になる。
- **進行度**: 変えていない。`farthestPileInitial` はコスト 10 を使うゲームでコスト 10 の山札の枚数（規定枚数 − 列）、`pilesInitialTotal` は 5 つの山の合計になる。0〜100（99 まで）に収まることをテストで確かめた。
- **通しのテストの道具（`PlaythroughChecker`）**: 探査山札・探査列のコストを `exploreCosts()` で検査する（5 つ目のコスト 10 を許す）、整備場が空の検査は ABYSS のゲームでは外す、AI の Unknown 探査の期待コストを使う Unknown のカードから取る。STANDARD のゲームの検査は変わらない。
- **仕様書から変えた点**: なし。§7-1 の「`SUPPORTED_PLAYER_COUNTS` を `[3, 4, 5, 6]` にする」は I-47（5〜6 人）に残した（`run()` は 3〜4 席だけ受ける）。
- **残したこと**: ゲームオプション 103〜105（と 106）を `gameoptions.jsonc` に出し、`displaycondition` と翻訳を付ける（別のタスク。021 §15-3 の 4）。5〜6 人の受け付け・（強）のお守りの準備・オプション 106・左隣・Unknown III の実際の使用（`unknownKey` は 5 席以上で III を返すが、`run()` は 5〜6 席を受けない）は I-47。ABYSS の全ゲームを最終得点まで流す通しのテストは次のタスク（ここでは `AbyssSetupPlaythroughTest` が数ラウンド回すだけ）。

### 8. 5〜6 人と強弱のお守り

#### 8-1. お守りの表現

| 項目 | 内容 |
| --- | --- |
| カード | 5A は 157⇔158（弱）の 1 枚。5C は A155⇔A156（強）を足す。**表と裏が組の両面 1 枚**（`data/amulets.csv` の `strength`・`back`）。DB では 1 行（`Zone::Amulet`・`card_no` = いまの面）。裏返すと `card_no` を相手の面に書き換える（A111） |
| 強弱の判定 | `CardDefinition` に `amuletStrength`（`strong`／`weak`）と `amuletBack`（表裏の相手の `CardKey`）を持たせる（`amulets.csv` から生成）。5A の `CardKey::SafeVoyageCharm`・`WardCharm` の直書き（`GameSetup::charmCardNo`・`ReturnPhase::moveCharmStep`）を、強弱を引数に取る形に直す |
| 1 人 1 枚 | 帰還の移動で、同じ人が（強）と（弱）の両方を受け取らない（§8-3） |
| 解決の順・探査手番の第 3 条件の基準 | **（強）の持ち主**（016 §5）。`PriorityOrder::players($seatOrder, $strongHolder)` に渡す人を、お守りが 2 枚あれば（強）の持ち主、1 枚ならその持ち主にする。5A の `amuletHolder` を返す所（`Game`・`ExploreOrder`・`DrawResolver`・`PowerMod` の呼び出し）を、1 つの関数 `Game::mjOrderHolder()`（新規。`amuletHolders()` から（強）を選ぶ）にまとめる |

【実測】お守りが 1 枚の前提がある所（`Zone::Amulet` を使う 6 ファイル）: `Setup/GameSetup.php`（作成）、`Data/CardRepository.php`（`amuletHolders`）、`Data/BoardView.php`（`charm` が 1 つ）、`Flow/FameTotals.php`（名声）、`Flow/ExploreOutputCalculator.php`（お守りの探査力）、`Flow/ReturnPhase.php`（移動・獲得時）。`grep -rn "Zone::Amulet" src/modules/php`。

#### 8-1b. 実装（I-41）で決まったこと

- 解決の順・探査手番の基準になる持ち主は `CardRepository::orderHolder()`（（強）があれば（強）の持ち主、なければ 1 枚の持ち主）。`Flow/` のクラスは `Game` を持たないので実体はここに置き、`Game::mjOrderHolder()` はこれを呼ぶだけ。
- `getAllDatas` の `charmStrong` は、（強）がないゲームでも**キーを常に出し、値を `null`** にする（§16）。`charm` は（弱）。1 枚だけのときはその 1 枚。
- 帰還のお守りの移動（`ReturnPhase::moveCharmStep`）は、お守りを強い順に 1 枚ずつ、探査出力の小さい人から渡す（`CharmTransfer::newHolders`）。厄除けの獲得時は、カードの番号ではなく効果の種別（`AcquireExcludePrep`）で判定する。**2 枚の獲得時の同時の選択と、`amuletMoved` の `strong` は I-45 で足す**（I-41 は通知を変えない）。
- `EffectSources`（§6-0）は、準備場のカード（付加カードを含む）とお守りを返す。通したのは、探査中のコストの計算・手番の初めの行動の判定・追加探査の判定・お守りの探査力。**通していない所**: `DrawResolver` の行の作成（5A は引いたカード自身の行だけを作り、準備場を源として読まない。整備中(ドロー時) の行を作る I-44a で通す）、`PowerMod`（準備場の入力がノードの構造）、`FameModifiers`（デッキ全体のカード番号を読む）。
- 探査コストの一覧は `GlobalValues::exploreCosts()`（グローバル値 `explore_costs`。値のない古いテーブルは `[2, 4, 6, 8]`）。Unknown は `Flow/UnknownBand`（区分で判定し、コストはカードの定義から）。終了の文（「Cost 8 の山札が尽きた」）は固定のままで、I-46 で直す。
- 挙動が変わっていないことは、通しのテストの**全ゲームのハッシュ**（全通知と、最後のカード・プレイヤーの表）が、変更の前後で一致することで確かめた（`MJ_PLAYTHROUGH_REPORT=1` で `[digest]` が出る。`tests/README.md`）。以後の「挙動を変えない」タスクも同じ方法で確かめる。

#### 8-2. セットアップ

- 3〜4 人・2 人: 弱 1 枚（オプション 100 の面）。5〜6 人: 強 1 枚（オプション 106 の面）＋弱 1 枚（100 の面）。
- 初期の持ち主: 5A と同じく**人から無作為**（001 Q-3・016 No.14）。5〜6 人は（強）を無作為な人に、（弱）はその**左隣**（BGA の席順で次の席。016 §2-3・Q589）。初期の持ち主は獲得時を発動しない（001 Q-4・Q101）。
- 2 人（AI）では（強）は使わない（3 人の準備と同じ。016 §6-1・§5）。

#### 8-3. 帰還での移動

- 探査出力が**いちばん小さい人が（強）**、**2 番目に小さい人が（弱）**を受け取る。同じ出力なら探査手番が遅い人が先（016 §5・E-10）。5A の `CharmTransfer::newHolder`（1 人を返す）を、`newHolders(outputs, exploreOrder, count)`（順位順に `count` 人）に広げ、`newHolder` はそれを呼ぶ形にする。同じ人が両方を受け取ることはない（異なる順位の人）。
- 所有権が変わらず自分のままのときも獲得時は働く（001 FAQ 10・Q592）。
- **獲得時を同時に解決する**（016 No.15 の作者回答。互いに干渉する獲得時の効果がないため）。（強）の獲得時（A155 は効果なし・A156: デッキの 2 枚までを整備／除外）と、（弱）の獲得時（157 は効果なし・158: 準備場の 1 枚を任意除外）の選択を、状態 27 `EffectChoice` で同時に求める（§6-6）。獲得者が AI（2 人の席。AI は 3 席目で、5〜6 人とは重ならない）なら 020 §4-3 のとおり任意は使わない・枚数は 0。
- 5A の状態 51 `AmuletExcludeChoice`（158 の任意除外）は、**（弱）の 158 だけ**に使い続けるか、状態 27 に統合するかを選ぶ。【提案】統合せず、5A の 51 のまま（STANDARD の 3〜4 人の遷移を変えない）。5〜6 人の（弱）が 158 のときは、獲得時の選択を状態 27 で行う（51 には入らない）。

#### 8-4. 5〜6 人でそのほかに変わること

| 項目 | 内容 |
| --- | --- |
| 席・色 | `player_colors` は 12 色【実測】。席の数 5〜6 は `GameSetup::SUPPORTED_PLAYER_COUNTS` に足す。絵柄は初期カードが 6 組（5A が 6 人分持つ） |
| 初期デッキ | 人数によらず初期漂流カード 4 枚（Q119） |
| 規定枚数 | §7-1。5A の表のまま |
| ゲームの長さ・進行度 | `getGameProgression` は探査山札の消費（`pilesInitialTotal`・`farthestPileInitial`）で測る（006 §8）。山札の総数が増える・コスト 10 が入るだけで式は同じ |
| 通知・統計・画面の人数 | プレイヤーを `for` で回している所は人数に依存しない【未確認。I-45 の通しのテストで 5・6 人を流して確かめる】。画面の 5〜6 人の配置は 022 |
| ゾンビ | 5A のまま（準備はダイスなしの強制、探査はパス）。ABYSS の選択（状態 27・54・55）のゾンビの動き: **何も選ばない（0 枚・使わない）**。整備場に影響するので、ゾンビは任意の効果を使わず、帰還整備だけは通常どおり行う（A128 で任意になるときは行わない） |

#### 8-5. 実装（I-47）で決まったこと

5〜6 人のゲームを、エンジンで始めて最終得点まで遊べるようにした。**`src/gameinfos.jsonc` の `players`（`[2, 3, 4]`）と `src/gameoptions.jsonc` は変えていない**（本物の卓で 5〜6 人を選べるようにするのは、最後の別のタスク）。

- **人数の受け付け**: `GameSetup::SUPPORTED_PLAYER_COUNTS` を `[3, 4, 5, 6]` にした（2 人 + AI は 3 席のまま）。`run()` は、5〜6 席で変種が ABYSS・コスト 10 でないと `InvalidArgumentException`（呼び出し側 `Game::mjGameOptions` が人数で決めるので、通常は起きない保険）。
- **規定枚数**（テストで 016 §3-9 の表と突き合わせた。探査山札 + 探査列 / 列）: 5 人は コスト 2 = 18 / 4、4 = 18 / 4、6 = 15 / 3、8 = 12 / 2、10 = 10 / 2。6 人は 21 / 5、21 / 4、18 / 3、14 / 2、12 / 2。初期カードは人数によらず 4 枚（Q119）で、6 人は 6 組の絵柄を使い切る。Unknown は III（A154。`typeId` 1054）。
- **お守りの準備**（`GameSetup::createUnknownBandAndCharm`）: 5〜6 席は、人から無作為に選んだ席に（強）（オプション 106 の面）、その**席順で次の席（末尾の次は先頭）**に（弱）（オプション 100 の面）を置く。乱数の呼び出しは 1 回（（強）の持ち主の選択）で、3〜4 席と同じ。3〜4 席・2 人（AI）は従来どおり（弱）だけで、乱数の呼び出しも変えていない。初期の持ち主は獲得時を発動しない（Q101。準備は効果を動かさない）。
- **オプション 106**: `GameSetup::OPTION_STRONG_CHARM = 106`。`GameVariant::$strongCharm`（1 = 門出 A155 = `CardKey::SendOffCharm`、2 = 招福 A156 = `CardKey::FortuneCharm`。2 以外・`null` は 1）。`GameVariant::fromOptions` の最後の引数（既定 `null`）に足し、`Game::mjGameOptions` が読む。**`GameSetup::$abyssOptionsDefined` が false の間は 103〜106 を 1 回も読まない**（`FakeOptions::$requested` で確かめた）。そのとき 3〜4 人は STANDARD だけ、**5〜6 人は人数で ABYSS・コスト 10**（選び方は既定の「全部から」、（強）は既定の門出）。
- **統計 40**: `strong_amulet_rounds` の初期化の条件を、「人数が 5 以上」から「準備が（強）のお守りを置いたゲーム」にした（`Game::setupNewGame` が `amuletCards()` の先頭が（強）かで決める。記録 `ReturnAmulet` の条件と同じ）。
- **人数を決め打ちしていた所**: `Game::setupNewGame` の統計の `count($players) >= 5` だけ（上のとおり直した）。そのほか `grep` で人数を数値と比べている所・席の数を 3〜4 と置いた所は、`src/modules/php` にはなかった（AI の席番号 `AiSeat::SEAT_NO = 3` は 2 人用ルールだけ）。席順・色（`player_colors` は 12 色）・`getAllDatas`（`playerOrder`・`charm`・`charmStrong`・`players`・`rows`）・探査手番の第 3 条件と解決の順の基準（`CardRepository::orderHolder()` = （強）の持ち主）・帰還のお守りの移動（強 → 弱。`ReturnAmuletPhase`）は、5〜6 人のテスト（準備と通し）で確かめた。
- **通しのテスト**（`LargeTablePlaythroughTest`）: 5 人・6 人 × 種 8 = 16 ゲームを、`setupNewGame` から最終得点（状態 60）まで、本物の状態クラスで無作為に進める（オプション 106 は種ごとに 1・2）。`PlaythroughChecker` に、お守りの枚数が変わらない・持ち主が席にいて重ならない（1 人 1 枚）・2 枚のときは（強）がちょうど 1 枚、の検査を足した（全ゲームの全人数で働く）。統計 40 の合計がラウンド数に等しいことも確かめた。準備のテスト（`LargeTableSetupTest`）は、5・6 人 × 選び方 2 × （強）の面 2 × 種 3 で、枚数・Unknown III・お守りと持ち主（左隣）・（強）の持ち主が全席に現れること・`getAllDatas`・オプション 106 を読む／読まない、を確かめる。
- **テストの道具の変更**: `RandomHumans` に `DrawSwitchChoice`・`PrepSwitchChoice`（`actDecideSwitch`）の動きを足し、状態 27 の `assign` は、候補ごとの `noDests` を避けて行き先を選ぶようにした（どちらも、最終得点まで流すゲームで初めて出た）。通しのテストが失敗したとき、開いたままのトランザクションが次のテストの `DROP TABLE` を止めないよう、`tearDown` で `ROLLBACK` する。
- **見つけて直した不具合（ABYSS の効果。5〜6 人に限らない）**: 準備フェイズに獲得した A133（ブラックホール抽出器）の獲得時が、山札の上や裏向きにある自分自身を源として除外を解決すると、山札の ID の付け替え（`DisposeEffects::hideDeckIds`）が源のカードの ID も変え、続きの効果（除外場から整備する後半）が古い ID を指して `card not found` で止まっていた。再現: 5 人・種 2 の通しのテスト（直す前）。修正: `hideDeckIds` が源のカードを付け替えの対象から外す（源は公開されたカードなので、隠す意味はない）。山札を見せた後の同じ形の付け替え（`DisposeEffects` の 4 か所）を、すべて `hideDeckIds($playerId, $source)` にそろえた。
- **仕様書から変えた点**: なし（§8-3 の【提案】どおり、158 は状態 51 のまま。5〜6 人の（弱）の獲得時の選択は I-45b の `ReturnAmuletPhase` が既に扱う）。
- **残したこと**: 本物の卓で 5〜6 人を選べるようにする（`gameinfos.jsonc` の `players`・`gameoptions.jsonc` の 103〜106 の定義・`GameSetup::$abyssOptionsDefined` を true にする・翻訳・画面。021 §15-3 の 4）。5〜6 人の画面（022）の実機での確認。

### 9. ABYSS 56 種の効果（カード別）

#### 9-1. 読み方

- 表の骨組み（ID・名前・コスト・発動条件（優先度）・帰還整備）は、**`git show 07b9518:data/cards_v2.csv` から Python のスクリプトで機械的に作った**（手で写していない。`ext = ABYSS` の行を `csv.DictReader` で読み、`t1`・`p1`・`t2`・`p2`・`return_maintain`・`cost`・`name` を出す。スクリプトはリポジトリに入れない）。優先度が空の行は 2（017 §3.5）。
- 「効果の種別（案）」「選択」「AI」「既存で足りるか」「注意」は、017 §6.2 の効果文・§6.3 の仕組みの分類と、revision の Q&A（017 §6.6・§9）を突き合わせて書いた。**効果の読みが割れる所**は §9-3 に集めた。
- 「既存で足りるか」: 新設 38 枚・拡張 14 枚・既存 4 枚（A121・A126・A153・A154）【実測。この表を数えた】。56 枚のうち効果のあるカードは 54 枚。
- 「AI」は、020 §4 の決まり（任意は使わない・枚数を選ぶ強制は 0 枚・山札は上から・準備場は最後に準備したカード・整備場はいちばん左・探査列はいちばん右）を当てはめたもの。**ABYSS のカードで AI が整備場からカードを選ぶ場面は、現在のデータにない**（整備場から選ぶ A106・A123・A131（後半）・A134 はすべて任意で、AI は使わない）。「整備場はいちばん左」は、`AiEffectPolicy` に備える（§11）が、使われない【実測。この表で確かめた】。

#### 9-2. 表

| ID | 名前 | コスト | 発動条件（優先度） | 帰還整備 | 効果の種別（案） | 選択（誰が何を） | AI | 既存で足りるか | 関わる裁定 | 注意 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| A101 | ファンダクレーン | 2 | 帰還時（2） | — | CARD_DISPOSE（準備場の[地球]→整備場） | 本人。好きな枚数（0 枚可） | 0 枚 | 新設 | Q374・Q431・Q464 | 優先度 2。自分の他の帰還時・帰還整備と順が結果を変える（解決前に離れたカードの効果は出ない。Q374）。順の扱いは No.1 |
| A102 | やんちゃなドライバー | 2 | ドロー時（2） | — | DOCK_TURN（縦→横） | 本人。任意の 1 枚 | 使わない（任意） | 新設 | Q342・Q528 | 整備ではないので整備時は出ない（Q342） |
| A103 | テレポーション・アイ | 2 | ドロー時（2） | — | CARD_DISPOSE（直前→整備場）＋ REFILL(1) | 本人。任意（する／しない） | 使わない（任意） | 新設 | Q429 | 「直前」は今の並び（Q058）。観測衛星が借りたときの「直前」は 111 の直前（Q429）。補充したカードのドロー時は出ない（Q057） |
| A104 | まどろみの秒針 | 2 | ドロー時（2） | — | DECK_TOP_PEEK（上 1 枚 → 整備場／上に戻す） | 本人。2 択（必ずどちらか） | 上に戻す【提案】No.6 | 拡張 | Q416 | 見るのは本人だけ。山札が 0 枚なら何もしない |
| A105 | マジックハンド | 2 | ドロー時（2） | — | CARD_DISPOSE（山札の[地球] 1 枚→整備場）＋ SHUFFLE | 本人。山札の中から 1 枚（山札を見る） | 山札の上から数えて最初の[地球]を整備。シャッフルはする | 新設 | — | [地球]が山札になくても山札を見たのでシャッフルする（GLO。016 §2-2「探索」と同じ読み）→ No.8 |
| A106 | エマージェンシーボタン | 2 | ドロー時（2） | — | DOCK_MOVE（整備場→山札の上） | 本人。任意の 1 枚 | 使わない（任意） | 新設 | Q331・Q420 | 「してよい」 |
| A107 | 星間直行便（旧 短気なスパナ。2026-12-21 に改名） | 2 | 探査中（2） | — | CARD_DISPOSE（獲得したカード→整備場） | 本人。任意（する／しない） | 使わない（任意） | 新設 | Q450・Q472・Q549・Q620 | 探査中だが「獲得したら」の反応型（`ExploringStage::Reaction` を足す）。獲得時の効果（143 などの「獲得時」）との順は Q472（獲得時はすぐ解決） |
| A108 | シャッフルバナナ | 2 | 帰還時（2） | — | CARD_DISPOSE（準備場の表向き 1 枚→整備場） | 本人。準備場の表向き 1 枚（横向きの準備失敗のカードも「表向き」に入る。Q888 想定） | 準備場の最後に準備したカード（横向き含む） | 新設 | Q431・Q436・Q888 | 強制（準備場に表向きがなければ何もしない）。自分自身が横向きなら帰還時が出ない（Q081） |
| A109 | スパローボックス | 2 | 除外時（2） | — | GAIN_TO_TOP（コスト 6 以下を獲得→山札の上） | 本人。探査列・探査山札の上から 1 枚 | `AI-FREE`（コスト 6 以下の最も高い段） | 新設（FREE_ACQUIRE の拡張でも可） | Q344・Q370・Q453・Q465・Q472 | 除外時。自分のデッキのカードの除外のときだけ（Q344）。すぐ山札の上に置く（Q370）。横向きのカードの除外でも出る（Q453） （候補に Unknown を含める。→ §6-5d で変更。2026-12-14） |
| A110 | 常視の天体窓 | 2 | 整備中（2） | ○ | LOOK_TOP_ANYTIME | （選択なし）本人に山札の上を見せるだけ | 何もしない | 新設 | Q343・Q362・Q431・Q452・Q484・Q618 | 帰還整備。サーバーは本人にだけ山札の上を渡す（`deckLooked` と同じ秘密の扱い）→ 022 へ |
| A111 | 宣教師の遺筆 | 2 | 帰還時（1）<br>名声変動（2） | — | AMULET_FLIP | 本人。任意（する／しない）。お守りを獲得したときだけ | 使わない（任意） | 新設 | Q355・Q432・Q515 | 帰還時 優先度 1。お守りが移った後。裏返した面の獲得時は、まだ出していなければ出す（Q432・Q515）。名声変動は FAME_BONUS（お守りを保持） |
| A112 | アストロ破魔矢 | 2 | 整備中(探査力変動)（2）<br>名声変動（2） | ○ | AMULET_POWER（お守りの探査力 +1）＋ FAME_BONUS | （選択なし） | — | 新設 | Q408・Q422・Q449・Q452・Q887 | 整備中(探査力変動)。お守りが 2 枚あっても 1 人 1 枚（持っていれば +1 が 1 回。Q887 想定）。準備失敗の半減の前に足す（Q408） |
| A113 | オペレーター通信装置 | 2 | 探査中（2） | — | COST_MODIFIER（条件: 整備場が 0 枚）+1 | （選択なし） | — | 拡張（`condition`） | Q468・Q479 | 探査中の常時。他の人の整備場でなく自分の整備場 |
| A114 | 織姫の涙 | 4 | 整備時（2） | — | GAIN_TO_TOP（コスト 4 以下） | 本人。探査列・探査山札の上から 1 枚 | `AI-FREE`（コスト 4 以下） | 新設 | Q370・Q440・Q453・Q465・Q472・Q550 | 整備時。整備された直後にすぐ（横向きの準備失敗のカードが整備されても出る。Q453） （付加カードの整備時も出る・候補に Unknown を含める。→ §6-5d で変更。2026-12-14） |
| A115 | 極小グレーホール生成器 | 4 | ドロー時（2） | — | DECK_TOP_PEEK（上 1 枚 → 除外／上に戻す） | 本人。2 択 | 上に戻す【提案】No.6 | 拡張 | Q365・Q416・Q474 | 除外したカードの除外時が出る（A109 など） |
| A116 | 熟練の工具キット | 4 | 探査中（2） | — | COST_MODIFIER（条件: 整備場の枚数が最多）-1 | （選択なし） | — | 拡張（`condition`） | Q380・Q479 | 同数でも最多（Q380）。最多は全員の整備場の枚数と比べる |
| A117 | パラレルサモンの書 | 4 | 整備中(ドロー時)（2） | ○ | DRAW_TWICE | 本人。ドローしたとき、引いたカードのドロー時を 2 回にしてよい | 使わない（任意） | 新設 | Q075・Q361・Q407・Q417・Q418・Q427・Q483 | 引いたカードのドロー時だけ（整備中(ドロー時)は 2 回にならない。Q483）。何かの部品は 1 回ごとに 1 枚引く（Q361）。1 人だけのドローでは出ない（Q082・Q399） |
| A118 | 巨大シーソー | 4 | 探査力変動（2） | — | POWER_SELF_BONUS（rule: DOCK_COUNT, max 3） | （選択なし） | — | 拡張（新しい rule） | Q346・Q479 | 整備場の枚数（何かの部品と横のカードは 2 枚。Q479）。優先度 2。探査力変動なので 121・147 などの書き換えの対象になる |
| A119 | 壊れかけのGPS | 4 | 整備中(探査中)（2） | ○ | EXPLORE_BAN（探査列のカード。Unknown 除く） | （選択なし） | 禁止に従う（`ExplorePhase::targets`） | 拡張 | Q437 | 整備中(探査中)。探査山札の上は探査できる |
| A120 | 特大拡声器 | 4 | 整備中(ドロー時)（3） | ○ | PREP_STOP_TO_DRAW（自分がドローしたら） | ストップした人（他の全員）。ドローにしてよい。同時・非公開 | AI がストップした人のとき: 使わない（任意） | 新設 | Q399・Q404・Q405・Q415・Q417 | 整備中(ドロー時) 優先度 3。1 人だけのドローでは出ない（Q399）。切り替えた人は裏向きのカードを表向きにして準備し、同じドローとして解決（Q405）。ストップしか選べない縛りは破れない（Q404） |
| A121 | 蒼炎のガイドマップ | 4 | 整備中(探査中)（2） | ○ | COST_MODIFIER +1 | （選択なし） | — | 既存 | Q468 | 整備中(探査中)。効果文は「[コスト]+1」だけで対象が書かれていない。A126 の -1 と対の、**自分の探査のコストが上がる**（デメリット）と読む → No.9 |
| A122 | オートメンテナンスロボ | 6 | ドロー時（2） | — | CARD_DISPOSE（山札から 1 枚→整備場）＋ SHUFFLE | 本人。山札から任意の 1 枚（見る） | 山札の上から 1 枚（シャッフルする） | 新設 | Q416 | 強制。山札が 0 枚なら何もしない |
| A123 | スワッピングボルト | 6 | ドロー時（2）<br>整備中(ドロー時)（2） | — | DOCK_SWAP_PREP（ドロー時: このカードを整備して整備場の 1 枚を準備／整備中(ドロー時): 引いたカードを整備してこのカードを準備） | 本人。任意。整備場の 1 枚を選ぶ | 使わない（任意） | 新設 | Q331・Q375・Q417・Q419・Q420 | 準備場の最後に並ぶ（Q375）。準備したカードのドロー時は出ない（ドロー時の定義は「ドローを選んで準備したとき」。016 §3-2）。帰還整備はしない（例外。ドロー時に自分を整備する） （ドロー時の候補に A123 自身を含め、整備場が空でも使える。→ §6-5d で変更。2026-12-14） |
| A124 | 発射施設の株券 | 6 | 探査開始時（3） | — | TURN_ORDER_AMONG_EQUAL | （選択なし） | — | 新設 | Q836・Q837・Q853・Q867〜Q870 | 探査開始時 優先度 3。準備枚数が同じ人の中で最初に。準備枚数が違う人との順は変えない |
| A125 | 張り切りコンベアー | 6 | 帰還時（2） | — | CARD_DISPOSE（準備場の全カード→整備場） | 本人。好きな枚数 | 0 枚 | 新設 | Q374・Q431・Q464 | 優先度 2。帰還整備以外の整備なので横向きで整備場へ（ABYSS-3） |
| A126 | リモートスコープ | 6 | 整備中(探査中)（2） | ○ | COST_MODIFIER -1 | （選択なし） | — | 既存 | — | 整備中(探査中) |
| A127 | 異世界の古文書 | 6 | ドロー時（2） | — | DOCK_TURN（縦→横） | 本人。縦の好きな枚数 | 0 枚 | 新設 | Q342 | 整備ではない（Q342） |
| A128 | 簡易無重力スフィア | 6 | 整備中（2） | ○ | ALL_OPTIONAL | 本人。準備場の効果ごとに使うか選ぶ（帰還整備も） | AI は任意の効果を使わないので、AI の帰還整備もしない【提案】No.7 | 新設 | Q337・Q343・Q389・Q406・Q423・Q431・Q452 | 準備場の「効果」すべてが任意。強制だった効果（A108 など）も選べる。帰還整備のバッジも任意（Q343） |
| A129 | 異常検知センサー | 6 | 整備中(ドロー時)（2） | ○ | DECK_BOTTOM_REFILL（引いたカードとこのカードを山札の下→補充 1） | 本人。任意 | 使わない（任意） | 新設 | Q393・Q400・Q403・Q417・Q419・Q483 | 整備中(ドロー時)。1 回のドローで 1 回（Q483）。補充したカードのドロー時は出ない |
| A130 | 真っ黒な地図 | 8 | 探査中（2）<br>名声変動（2） | — | COST_MODIFIER（[ラニアケア]/[深淵]のコスト -2）＋ FAME_BONUS（デッキの[ラニアケア]/[深淵] 1 枚につき +1） | （選択なし） | — | 拡張 | — | 探査中の常時。コスト 10 を入れないときは[深淵]がなく、[ラニアケア]だけに効く（016 §4-6）。A130 自身は所属ラニアケア。名声の X は 0 + 効果 |
| A131 | トリニティ精錬炉 | 8 | ドロー時（2） | — | CARD_DISPOSE（山札の上 3 枚→整備場）＋ DOCK_MOVE（整備場の 1 枚→山札の上。任意） | 本人。後半だけ任意の 1 枚 | 前半は上の 3 枚（選択なし）、後半は使わない | 新設 | Q331・Q416・Q475 | 山札の上から 3 枚（Q475）。山札が 3 枚未満ならあるだけ |
| A132 | 極小ワームホール生成器 | 8 | ドロー時（3） | — | DECK_TOP_PEEK（上 1 枚を任意除外）→ GAIN_TO_TOP（そのコスト +2 以下） | 本人。任意（除外するか）。獲得するカードを選ぶ | 使わない（任意） | 新設 | Q330・Q370・Q416・Q445・Q474・Q476・Q829・Q830 | ドロー時 優先度 3。探査場にかかわる（取り合いは R2 の席順。Q445・Q829・Q830 は想定） |
| A133 | ブラックホール抽出器 | 8 | 獲得時（2） | — | CARD_DISPOSE（デッキ 5 枚まで→除外）→ CARD_DISPOSE（除外場から同数→整備場） | 本人。除外するカードと整備するカードを選ぶ（除外したカードも選べる。Q384） | 0 枚 | 新設 | Q364・Q384・Q435・Q458・Q463 | 獲得時。「デッキ」は整備場を含む。除外時の効果が出る。整備は獲得ではない（獲得時は出ない。Q364） |
| A134 | 質量同調化の門 | 8 | ドロー時（3） | — | DOCK_MOVE（整備場 1 枚 ⇄ 探査列の同じコスト 1 枚） | 本人。任意 | 使わない（任意） | 新設 | Q389・Q460 | ドロー時 優先度 3。交換は整備でも獲得でもない（Q389）。向きは出したカードと同じ |
| A135 | ダーク・マターズ | 8 | 探査開始時（5） | — | SUPPRESS_OTHERS（他の人の探査開始時・探査中） | （選択なし） | — | 新設 | Q074・Q351・Q433・Q671・Q826 | 探査開始時 優先度 5。手番の前後によらない（Q074）。探査開始時の他の人の効果（A124 など）も止める |
| A136 | 認識書き換え装置 | 8 | 整備中(準備中)（2） | ○ | PREP_STOP_TO_DRAW（ストップして 2 人以上がドローなら） | 本人。ドローに変えてよい | 使わない（任意） | 新設 | Q404・Q405・Q415・Q417 | 整備中(準備中) 優先度 2。準備選択の開示の後・ドロー時の解決の前に判定 |
| A137 | アテネ・コル | 10 | 整備中(探査力変動)（2）<br>名声変動（2） | ○ | POWER_BOOST_FILTER（[名声変動]を持つカード +2、最大 2 枚）＋ FAME_BONUS | 選択なし。該当が上限より多いときは自動（探査出力が最大になる組。No.13） | 自動 | 新設 | Q409 | 整備中(探査力変動)。名声は 1+X（デッキの[名声変動] 1 枚につき +1） |
| A138 | 天使の蒼き羽 | 10 | 整備中(探査力変動)（2）<br>名声変動（2） | ○ | POWER_BOOST_FILTER（[地球] +2、最大 2 枚）＋ FAME_BONUS | 選択なし。自動（No.5） | 自動 | 新設 | Q079・Q409・Q887 | 整備中(探査力変動) |
| A139 | 天使の紅き羽 | 10 | 整備中(探査力変動)（2）<br>名声変動（2） | ○ | POWER_BOOST_FILTER（[太陽系] +2、最大 2 枚）＋ FAME_BONUS | 選択なし。自動（No.5） | 自動 | 新設 | Q409 | 整備中(探査力変動) |
| A140 | 女神の息吹 | 10 | 整備中(探査力変動)（2）<br>名声変動（2） | ○ | POWER_SELF_BONUS（rule: KIND_COUNT, max=準備枚数）＋ FAME_BONUS（宙域の種類 2 種につき） | （選択なし） | — | 拡張 | Q992（旧 Q805） | 宙域は 6 種（深淵を含む。お守り・Unknown は数えない。Q992。2026-12-21 までカードの文は「所属」）。デッキの種類数は整備場を含む |
| A141 | オーロラのカーテン | 10 | 整備中(探査力変動)（2）<br>名声変動（2） | ○ | POWER_BOOST_FILTER（[探査力変動]を持つカード +1、最大 3 枚）＋ FAME_BONUS（[探査力変動] 2 枚につき +1） | 選択なし。該当が 4 枚以上のときは自動（No.5） | 自動 | 新設 | Q079・Q409 | 整備中(探査力変動)。「[探査力変動]を持つ」は自分自身も含みうる（A141 は自身を持つ）→ No.13 |
| A142 | ホワイトホール発生機 | 10 | 獲得時（2）<br>名声変動（2） | — | EXCLUDE_FROM_DECK（好きな枚数）＋ FAME_BONUS（除外場 2 枚につき +1、最大 4） | 本人。好きな枚数（0 枚可） | 0 枚 | 拡張 | Q435・Q463 | 獲得時。除外場は共通で、誰が除外したかによらない（Q364） |
| A143 | 亜空間収納 | 10 | ドロー時（2） | — | DECK_SEARCH_TO_TOP（好きな 2 枚） | 本人。任意 | 使わない（任意） | 拡張（枚数 2） | Q403・Q413 | 探索はシャッフルしてから選んだカードを上に（GLO）。2 枚の上下の順は本人 |
| A144 | 英雄像 | 10 | 探査力変動（4） | — | POWER_REWRITE（mode: higher_of。準備場の全カード） | （選択なし） | — | 拡張 | Q347・Q410・Q482・Q513・Q514 | 優先度 4。[名声変動]を持つカードは対象外。堕落の石があっても「下がる」ときは下がる（Q347）。121・147 と同じ優先度 4 で順は自動（最大になる順） |
| A145 | サレスチャルギフト | 10 | 整備中(獲得時)（2） | ○ | ADDITIONAL_GAIN_ON_GAIN（1 ラウンドに 1 回） | 本人。もう 1 枚を選ぶ（探査列・探査山札の上から） | `AI-FREE`（獲得したカードより 2 以上低いコスト） | 新設 | Q353・Q354・Q366・Q481 | 整備中(獲得時)。Unknown の獲得でも出る（Q353）。コストは増減を反映した後（Q481）。この効果で獲得したカードでは、そのラウンドはもう出ない（Q353） （候補に Unknown を含める。→ §6-5d で変更。2026-12-14） |
| A146 | ヴィア・ルキス | 10 | ドロー時（2） | — | CARD_DISPOSE（デッキ 4 枚まで→整備場）＋ SHUFFLE | 本人。好きな枚数（整備場のカードは選べない。Q521） | 0 枚（シャッフルはする） | 新設 | Q365・Q416 | 0 枚でも山札をシャッフルする（効果文のとおり）。山札を見る効果なので、見たことは通知しない（本人にだけ） |
| A147 | 理の予言書 | 10 | ドロー時（2） | — | DECK_TOP_PEEK（上 3 枚、各々 → 整備場／除外／山札の上／山札の下） | 本人。3 枚それぞれの行き先と、山札の上・下に置く順 | 見た順のまま全部山札の上（動かさない）【提案】No.6 | 拡張 | Q365・Q416 | 山札が 3 枚未満ならあるだけ |
| A148 | 虚空の天球儀 | 10 | 獲得時（2）<br>帰還時（1） | — | CARD_DISPOSE（このカード→整備場）／ MARK_TOP_AFTER_SHUFFLE（整備場から山札の上） | （選択なし） | — | 拡張（元が整備場） | Q341・Q359・Q431・Q436・Q535 | 獲得時（2）と帰還時（1）。整備場の縦のカードは山札に混ざる（帰還の手順 3）が、整備場のこのカードは「シャッフル後に山札の上」で優先して置く。置く順は好きな順（Q359） |
| A149 | 運命の墓標 | 10 | 獲得時（2）<br>帰還時（2） | — | CARD_DISPOSE（デッキ 5 枚まで→整備場）／ DOCK_TURN（keep: 3 枚まで状態を変えない） | 本人。好きな枚数と、状態を変えない 3 枚まで | 0 枚 | 新設 | Q431・Q435・Q451・Q452 | 獲得時（2）と帰還時（2）。帰還時の効果は手順 3 のとき縦を山札に混ぜず、横を縦にしない（Q452） |
| A150 | カイロスグラス | 10 | 整備中(準備中)（1） | ○ | PREP_LATE_ALWAYS | （選択なし） | （AI はもともと人の後） | 新設 | Q350・Q390・Q415・Q417・Q419・Q544・Q801 | 整備中(準備中) 優先度 1。時間停止装置と同時に選ぶ（Q350）。5A の `late` の仕組みを毎回に広げる |
| A151 | 堕落の石 | 10 | 整備中(探査力変動)（5） | ○ | SUPPRESS_OTHERS（他の人の探査力変動による上昇） | （選択なし） | — | 新設 | Q078・Q347・Q421・Q431 | 整備中(探査力変動) 優先度 5。上がるだけを止める（下がる・書き換えて下がるのは通す）。ドロー時の +1 などは止まらない（Q421） |
| A152 | 惰眠香 | 10 | 整備中(ドロー時)（5）<br>整備中(探査中)（5） | ○ | SUPPRESS_OTHERS（他の人のドロー時／探査中） | （選択なし） | — | 新設 | Q351・Q381・Q406・Q407・Q433・Q471・Q739 | 整備中(ドロー時) 5 と 整備中(探査中) 5（作業ツリーは探査中が 2。未確定 No.13）。整備場の効果も止める（Q075）。除外時は止めない（Q381）。持ち主がドローしなくても働く【提案】No.3 |
| A153 | Unknown II | 12 | — | — | （効果なし）Unknown II | — | — | 既存（Unknown と同じ区分） | Q105・Q437・Q813 | コスト 12・探査力 12・名声 12 |
| A154 | Unknown III | 13 | — | — | （効果なし）Unknown III | — | — | 既存 | Q105・Q437・Q813 | コスト 13・探査力 13・名声 13 |
| A155 | 門出のお守り | — | 探査力変動（2） | — | POWER_SELF_BONUS（rule: ROUND_AT_LEAST 2 と SYMBOL_AT_MOST earth 1。別々の条件。2026-12-21 から、カードも 2 段に分かれた。実装は I-76） | （選択なし） | — | 拡張 | Q383・Q408・Q432・Q467・Q594・Q887 | お守り（強）。名声 2。探査力変動 優先度 2 |
| A156 | 招福のお守り | — | 獲得時（2） | — | CARD_DISPOSE（デッキ 2 枚まで→整備場／除外。各々選ぶ） | 本人。0〜2 枚。各枚の行き先 | 0 枚 | 新設 | Q432・Q463・Q467 | お守り（強）の獲得時。名声 2。獲得時の順（強と弱）は同時（016 No.15） |

#### 9-3. 読みが割れる所・裁定がない所

| 場所 | 読み | 暫定案 | 質問 |
| --- | --- | --- | --- |
| A121 蒼炎のガイドマップ「[コスト]+1」 | 対象が書かれていない。自分の探査のコストが上がる（デメリット）／全員（宇宙海賊連合の「他の全員の +2」とは文が違う） | **自分の探査のコストが +1**（A126 の -1 と対。名声 4 と探査力 3 の代償）。Q468 は A121 を指すが宇宙海賊連合の裁定で、答えは A121 の読みを決めない | No.9 |
| A105 マジックハンド・A122 オートメンテナンスロボ・A146 ヴィア・ルキス | 山札を見る効果。対象が 0 枚でもシャッフルするか | **する**（探索と同じ。016 §2-2「山札を見たらシャッフルする」）。見ない効果（A131 の「上 3 枚」）はシャッフルしない | No.8 |
| A141 オーロラのカーテン「[探査力変動]を持つカード」 | 自分自身を含むか | **含む**（A141 自身が探査力変動を持つ。Q079・Q409 が A141 を指す） | No.5 |
| A137〜A139・A141 の「最大 N 枚」 | 該当が上限より多いとき、どの N 枚に効くか | **探査出力が最大になる組を自動で選ぶ**（016 No.11 の趣旨）。017 U-19 の暫定案は「本人が選ぶ」 | No.5 |
| A152 惰眠香（ドロー時 p5） | 持ち主がドローしなくても他の人のドロー時を止めるか | **止める**（Q471・Q407 は持ち主がドローしたかを条件にしていない） | No.3 |
| A152 惰眠香（探査中。作業ツリーの p は 2、コミット済みは 5） | 017 U-21 | **5**（コミット済みの版）。A135 と同じ止める効果 | No.13（017 U-21 と同じ・回答待ち） |
| A150 カイロスグラス（整備中(準備中) p1） | 時間停止装置 150（p1）と同時に選ぶ（Q350）。複数が重なっても全員が同時に最後に選ぶ | 5A の `late` を複数人に広げる（§6-1） | — |
| A123 スワッピングボルト | 準備した「このカード」「整備場のカード」のドロー時は出るか | **出ない**（ドロー時の定義は「ドローを選んで新しく準備されたとき」。016 §3-2。補充・引き直しと同じ） | — |
| A149 運命の墓標（帰還時 p2「整備場の 3 枚まで、整備状態を変えない」） | 状態を変えない = 縦は山札に混ざらず縦のまま、横は縦にならず横のまま（Q452）。A149 が帰還時に準備場にあるとき | §6-7 の順 4 のとおり | — |
| A148 虚空の天球儀（帰還時 p1「シャッフル後、このカードを山札の上」） | 帰還時の効果は準備場にあるときだけ。獲得時に自分を整備するので、準備場にあるのは**山札から引いたとき** | 準備場にあるときだけ記録して、シャッフルの後に山札の上へ（143 の `topAfterShuffle` の仕組み）。Q341・Q436 のとおり、整備場にあるときは何も起きない | — |
| A111 宣教師の遺筆（帰還時 p1「お守りを獲得したら裏返してよい」） | 強弱のどちらを獲得しても使えるか。2 枚の獲得（5〜6 人）で、両方獲得した人はいない（1 人 1 枚） | **獲得したお守り 1 枚を裏返せる**。裏返した面の獲得時は、まだ出していなければ出す（Q432・Q515） | — |
| A107 星間直行便（旧 短気なスパナ。探査中「獲得したカードを任意整備」） | 獲得時（143 など）との順 | **獲得時はすぐ解決**（Q472）→ 反応は獲得時の後。143 の「シャッフル後に山札の上」は、整備した後も整備場から山札の上に置く（Q450） | — |
| 帰還時の同優先度の自分の効果の順 | 結果が変わりうる（解決前に離れたカードの効果は出ない）。016 §7 の【提案】は「結果が変わるときだけ順を選ばせる」。作者が答えたのは探査力変動の自動だけ（016 No.11） | §6-7・No.1 | No.1 |

### 10. STANDARD のカードと ABYSS の相互作用

| STANDARD のカード | ABYSS を入れたとき・整備場があるときの変化 | 実装の場所 |
| --- | --- | --- |
| 111 観測衛星（ドロー時を借りる） | 探査列の[太陽系]・[天の川]のカードに ABYSS のドロー時の効果がある（A102〜A106（太陽系）、A115（天の川））ので、**候補が増える**（A103 の「直前」は 111 の直前。Q429）。**整備中(ドロー時) は借りられない**（Q126）。借りた効果の優先度で解決（R8）。A103 は補充 1 を含む | `DrawResolver::copyCandidates`: 候補を `Trigger::Draw` の効果を持つカードに絞る（`Docked` を除く）ように読み替え。A123（優先度 2。おとめ座）・A132・A134（ラニアケア）は候補外（所属が太陽系・天の川でない） |
| 146 何かの部品 | 横のカードが帰還整備を持てば 2 枚とも整備し、整備場では別々の 1 枚（Q362・Q479）。横のカードが A110（帰還整備）のとき、準備場の「一体」の 1 枚の扱い。A137〜A141 の「最大 N 枚」「準備場の[…]」で、一体の 1 枚は 1 枚（Q410） | `DockService::dock` が付加カードを解く |
| 155 ブラックホール発生機 | 「デッキの 2 枚まで」の候補に整備場のカード（017 U-18） | `DeckExcludeChoice`（47）の候補（§5-2） |
| 107・115・155・158（除外） | 除外時を持つ A109 を除外したら、A109 の除外時が出る（デッキのカードの除外のときだけ。Q344）。除外した人は除外場の `by` に記録（5A） | `CardRemoval`（§6-5） |
| 135 アップグレードパーツ | 宙域の種類が 6（深淵を含む。2026-12-21 までカードの文は「所属」）。`PowerMod::KINDS`・`FameModifiers::KINDS`（5A は 5 種）に `Symbol::Abyss` を足す。コスト 10 を入れないゲームでは深淵のカードがないので、結果は 5A と同じ（A140 も同じ KINDS） | `PowerMod`・`FameModifiers` の定数 |
| 140・153 ドロー時を止める | 整備中(ドロー時)も止める（Q075）。A152 が優先度 5 で同時に解決（R2 の席順。Q141 の考え方） | `DrawResolver` の優先度 5（§6-2） |
| 154 ビッグバンの種・128・132・150 | A136・A150 の準備中との関係: 132（ストップしか選べない）の人は A136 で変えられない（Q404） | `PrepClassifier`（§6-1） |
| 138 簡易ワームホール・108 レーザー照準器・113 広範囲レーダー | コスト 10 の列・探査山札も対象（Unknown は除く） | `EXPLORE_COSTS` を `exploreCosts()` に（§7-1） |
| 143 先駆者の道標 | 整備場で整備されたら、整備場から山札の上へ（Q450）。獲得時の「帰還時のシャッフル後に山札の上」の記録は、整備場にあっても有効 | `placeBeacons`（§6-7）。記録の作り方は 5A のまま |
| 157・158 お守り | 5〜6 人では（弱）として（強）と併用。1 人 1 枚 | §8 |
| 124 小型衛星（左隣の準備枚数）・116 ローバー探査機（探査出力が最小）・131・141 | 5〜6 人でも席順で動く。AI は 2 人のときだけ | 変更なし |

【実測】整備場ができることで、STANDARD の効果が「選べる候補」に整備場を含む必要があるのは 155 だけ（「デッキ」と書くのは 155・123・124・135 の名声変動の数え方も）。123・124・135 の名声変動は、「デッキの[地球]の枚数」なので整備場を含む（`FameModifiers` が `deckZones()` から引くことの確認が I-40 の項目）。

### 11. 2 人用 AI と ABYSS（020 §9）

2 人のときも、ABYSS・コスト 10 を入れられる（015 No.12・016 §6-5）。2 人は 3 席の準備（QUOTAS の 3 人の列）なので、AI の席・準備・探査は 5B のまま。次を足す。

#### 11-1. AI が選択を求められる場面

| カード | 場面 | AI の動き | 区分 |
| --- | --- | --- | --- |
| A104 まどろみの秒針・A115 極小グレーホール生成器 | 山札の上 1 枚を見て 2 択（整備／上に戻す、除外／上に戻す） | **上に戻す**（見たカードを動かさない。110 の暫定案と同じ） | 読み（No.6） |
| A147 理の予言書 | 山札の上 3 枚を各々、整備・除外・上・下 | **見た順のまま全部上に戻す**（105・152 の暫定案と同じ「動かさない」） | 読み（No.6） |
| A105 マジックハンド | 山札から[地球] 1 枚を整備して山札をシャッフル | **山札の上から数えて最初の[地球]**を整備（山札は上から）。シャッフルはする | 読み（No.6・No.8） |
| A122 オートメンテナンスロボ | 山札から 1 枚を整備してシャッフル | **山札の一番上**を整備。シャッフルはする | 読み（No.6） |
| A131 トリニティ精錬炉 | 山札の上 3 枚を整備（選択なし）。整備場の 1 枚を山札の上に置いてよい（任意） | 前半は強制で実行。後半は使わない | 決定 |
| A108 シャッフルバナナ（帰還時） | 準備場の表向きの 1 枚を整備（強制） | **準備場の最後に準備したカード**（横向きも対象。Q888） | 決定 |
| A109・A114・A145 | コスト 6／4 以下を獲得して山札の上、または追加で 1 枚獲得（強制） | `AI-FREE`（5B の粉塵バキューマの選び方）: 条件に合う候補のうち印刷のコストが最も高い段の、探査列のいちばん右（なければ探査山札の上） | 読み（5B の No.6 と同じ） |
| A101・A125・A127・A133・A142・A146・A149・A156（好きな枚数・N 枚まで） | 枚数を選ぶ強制の効果 | **0 枚**（015 No.18）。A146・A105・A122 のシャッフルはする | 決定 |
| 任意の効果（A102・A103・A106・A107・A111・A117・A120（ストップした側）・A123・A129・A132・A134・A136・A143・A128 の準備場の効果） | 「してよい」「任意」 | 使わない | 決定 |
| 帰還整備 | 整備のバッジのカード | **任意でなければ必ず整備する**（016 §6-2）。ただし A128 が AI の整備場にあるときは任意になるので**整備しない**【暫定】 | 読み（No.7） |
| 整備場から選ぶ場面 | 「整備場はいちばん左（整備した順）」 | **現在のデータにその場面がない**（§9-1）。`AiEffectPolicy::dockTarget()` を備え、BLUR・CREW & DUAL の効果が使う | — |

#### 11-2. `AiEffectPolicy` の追加

- 5B の `Ai/AiEffectPolicy`（6 メソッド）に次を足す【提案】: `topAssignment(list<Card> $cards, array $dests): array`（A104・A115・A147。5B の「動かさない」）、`deckPick(array $candidates): ?Card`（A105・A122。山札の上から最初の候補）、`disposeCount(array $request): int`（枚数を選ぶ強制の効果は 0。`AiEffectPolicy::count()` は 020 §9 にあるが、実装は I-33 の `deckExclusion` のみ【実測】）、`dockTarget(array $dockCards): ?Card`（整備場の `card_order` が最小のカード）、`returnDocks(EffectDefinition $effect, array $rigEffects): bool`（帰還整備を行うか）。
- `LiteralAiEffectPolicy` が実装する。`skipsOptional` は 5B のまま（`optional` の旗）。**ABYSS のカードの `optional` の旗**は `card-effects.json` に書く（§9 の表の「任意」の列）。
- AI が解決する場面は、`EffectRunner` が状態 27 に入らず、`AiEffectPolicy` の戻り値で続ける（アクティブにしない。5B の `Game::mjChangeActivePlayer` の例外は同じ）。
- **人の効果が AI に作用する場面**: A120・A136 の「ストップ→ドロー」の対象に AI が入る（AI がストップしたとき、AI は任意を使わず変えない）。A135・A151・A152 の止める効果は AI にも効く。A124・A135 の探査開始時は席順に AI が入る。AI の整備場の A152・A135 は、AI が持てば人を止める（`EffectSources` は AI も同じ）。
- AI の整備場は公開で、画面に出す（022）。AI の「帰還整備」の通知は人と同じ `cardDocked`。

### 12. ゲームオプションとゲーム情報

#### 12-1. ゲームオプション（018 §10-2 の予約番号 103〜106）

| ID | 名前 | 値 | `displaycondition` | 既定 | 備考 |
| --- | --- | --- | --- | --- | --- |
| 103 | Expansion | 1 = STANDARD only、2 = STANDARD + ABYSS（`tmdisplay`: `ABYSS`、`nobeginner`） | `minplayers: [2, 3, 4]`（配列。I-81）。5〜6 人は隠し、`notdisplayedmessage`: 「ABYSS and the Cost 10 supply pile are always used with 5 or 6 players.」 | 1 | `level: major`【提案】。サーバーは 5〜6 人のとき値によらず ABYSS を入れる |
| 104 | Cost 10 supply pile (Abyss) | 1 = No（`tmdisplay`: `No Cost 10 supply pile`）、2 = Yes | `otheroption`（103 = 2）と `minplayers: [2, 3, 4]`（`and`）。隠れたときの文は付けない（I-49。§12-3） | 2 | 【提案】既定 Yes（ABYSS の核。未確定 No.10）。ABYSS を入れないときは隠れる |
| 105 | Card selection | 1 = From all cards、2 = Prefer ABYSS（`tmdisplay`: `ABYSS preferred`） | `otheroption`（103 = 2）か `minplayers: [5, 6]`（`displayconditionoperand: or`） | 1 | 016 No.17 の回答（既定は「全部から」） |
| 106 | Strong Amulet side | 1 = Send-off Charm（門出のお守り）、2 = Fortune Charm（招福のお守り。`tmdisplay`: `Fortune Charm`） | `minplayers: [5, 6]` | 1 | 016 §7 の【提案】（既定は門出） |

- 既存の 100（弱のお守りの面）・101（名声の合計の表示）・102（自分の山札の一覧）は変えない。名前は 5A のまま（100 は `Amulet side`）。
- 値の ID・名前は一度公開したら変えない（公式: ID は変えない。**値の ID を後から変えてよいかは書かれていない**【未確認】ので、値は最初から決めた形にする）。
- **サーバーの判定**【提案】: `abyss = players >= 5 \|\| option(103) == 2`、`cost10 = players >= 5 \|\| (abyss && option(104) == 2)`、`strongAmulet = players >= 5`。2 人（AI）は 3〜4 人と同じ。`Game::mjGameOptions()`（新規）が 1 か所で計算し、`GameSetup::run` に渡す。**隠したオプションの値を読んだときの値は未確認**なので、値によらず人数で判定する。
- 5A の `gamedatas.options` に `abyss`（bool）・`cost10`・`cardSelection`・`strongCharmSide` を足す（§16）。

#### 12-2. ゲーム情報（`gameinfos.jsonc`）

| 項目 | 変更 |
| --- | --- |
| `players` | `[2, 3, 4]` → `[2, 3, 4, 5, 6]`。**公式のページに説明がない**【未確認】ので、Studio で 5・6 人のテーブルが作れること・Elo の扱いを実機で確かめる（作者の作業）。**最後の PR（I-49）で変えた**（§12-3） |
| `suggest_player_number` | 現状 `3` → **4**（I-53 で変える。未確定 No.12・51。作者が「推奨人数は4人」と回答）。作者の質問（2026-12-14）を受けて見直した。公式は「ある人数が明らかに良い・悪いとき以外は null」と書く。null にすると自動ロビーが 2 人（AI あり）から試すので数字は入れる。3 は自動ロビーのために入れた値で、いちばん面白い人数という意味ではなかった。Elo の K 係数の上限は 4 人ぶんになる |
| `not_recommend_player_number` | 現状 `null`。変えない |
| `tie_breaker_description` | 「Unknown gained; then fewer Laniakea, Virgo Cluster, Milky Way and Solar System cards owned, in this order」→ 「Unknown gained; then fewer Abyss, Laniakea, Virgo, Milky Way and Solar System cards owned, in this order」。用語（Virgo Cluster → Virgo）の揃え直しは 019 の I-27 の方針に従う |
| `estimated_duration` | 5〜6 人でも 20〜30 分（05 COVER-4）。現状 `30`【実測】のまま |
| `player_colors` | 12 色で足りる。変えない |
| `losers_not_ranked`・`is_coop` | 変えない |
| ルール概要（`docs/publishing/rules-summary.md`） | ABYSS・5〜6 人を足す（I-48） |

#### 12-3. 実装（I-49）で決まったこと

卓（BGA Studio）から ABYSS と 5〜6 人を選べるようにした。

- **公式で確かめた書式**（新しいサイト。確認日 2026-12-14）: [Table options](https://doc.studio.boardgamearena.com/framework-documentation/back-end/table-options/)（`level` は `base`（既定）・`major`（ゲームに 1 つ。上部の専用の見せ方）・`additional`（既定で隠す））、`displaycondition` は条件の配列で、型は `minplayers`（値は数か、飛び飛びの人数の配列）・`maxplayers`・`otheroption`（`id`・`value`。値は数か配列）・`otheroptionisnot`、`displayconditionoperand` は `and`（既定）か `or`、`notdisplayedmessage` は条件で隠れたときにドロップダウンの代わりに出る文、`tmdisplay` はロビーの卓の説明。ゲーム情報は [Game meta-information](https://doc.studio.boardgamearena.com/framework-documentation/back-end/game-meta-information/)。
- **§12-1 の表のとおりにした点**: 103〜106 の名前・値・既定。103 は `level: major`、104〜106 は `base`。103 は `maxplayers: 4`、104 は `otheroption`（103 = 2）と `maxplayers: 4`（`and`）、105 は `otheroption`（103 = 2）と `minplayers: 5`（`or`）、106 は `minplayers: 5`（I-49 の時点。人数の条件は I-81 で配列に改めた。下の「I-81 で改めた点」）。値の番号はサーバー（`GameSetup::OPTION_*`・`GameVariant`）と一致する（テスト `GameOptionsDefinitionTest`）。
- **§12-1 の表から変えた点**（I-49 の時点。この判断は I-81 で改めた。下の「I-81 で改めた点」）: `minplayers` の値を `[5, 6]` ではなく `5`（「5 人以上」）にした。公式は、配列は「飛び飛びの人数のとき」と説明している。このゲームは最大 6 人なので `5` で同じ意味になり、配列の意味（「どれか」か「以上」か）に頼らずに済む。ほかに、メインエージェントが公式のページを読み直して、次の 3 点を変えた（§12-1 の表も実装に合わせて直した）。
  - **隠れたときの文は 103 だけ**にし、文を「ABYSS and the Cost 10 supply pile are always used with 5 or 6 players.」（022 §11 の案）にした。104 の文は付けない。理由: `notdisplayedmessage` は条件で隠れたとき**いつも**出る。104 は「103 = 1（STANDARD だけ）の 4 人以下の卓」でも隠れるので、そこに「5〜6 人ではいつも使う」という文が出ると誤解を招く。
  - **`tmdisplay`（卓の一覧の文）は、既定でない値にだけ**付けた（103 = 2 `ABYSS`、104 = 1 `No Cost 10 supply pile`、105 = 2 `ABYSS preferred`、106 = 2 `Fortune Charm`）。理由: 104 の既定は Yes、106 の既定は門出で、どちらも卓によっては隠れる。隠れたオプションの既定の値の `tmdisplay` が卓の一覧に出るかは公式に書かれていない（未確定 No.53）。出る場合、STANDARD だけの卓に「Cost 10 supply pile」、3 人の卓に「Send-off Charm」が出てしまう。既定の値に付けなければ、どちらの挙動でも誤った文は出ない。公式も「On／Off の変種は、有効のときに変種の名前、無効（既定）のときは空」と書く。
  - **103 = 2（STANDARD + ABYSS）に `nobeginner: true`** を付けた。理由: 公式は `nobeginner` を「初心者に勧めない値。拡張やルールを変える変種など」に付けると書く（未確定 No.52）。
- **I-81 で改めた点（2026-12-21。Studio の実物で確認）**: 人数の条件は、単一の値でなく**人数の配列**で書く。103・104 は `minplayers: [2, 3, 4]`、105・106 は `minplayers: [5, 6]`。上の「`5` にした」判断は誤りだった。
  - 理由: BGA には判定が 2 種類ある。新しいロビーの画面は `maxplayers` の単一の値を「以下」、`minplayers` を「以上」と読むが、従来の画面とサーバーは単一の値を「ちょうど同じ人数」（`==`）と読む。値を配列で書くと、どちらの判定も「配列に入っている人数のどれか」と読む。配列が公式で認められているのは `minplayers` なので、`maxplayers` をやめて `minplayers` に揃えた。
  - 確認結果: 3 人の卓で ABYSS を選んで開始すると、画面は 103 = 2・104 = 2 を送るのに、サーバーが 103・104 を既定値（1・2）に戻し、カードは STANDARD の 58 種だけになった（2 回再現）。同じ設定の 4 人の卓では 103 = 2 のままで、114 種になった。105・106 の `minplayers: 5` も同じ理由で 6 人の卓で既定値に戻る形だったが、直した後は、6 人の卓でも 105・106 の選択が効くことを Studio で確認した（2026-12-21）。
  - テスト: `GameOptionsDefinitionTest` が、人数の条件が必ず配列であること、2〜6 人それぞれで表示されるオプションを従来の読み方で評価した結果を確かめる。
- **公式で確かめた、そのほかの点**: `major` のオプションはゲームに 1 つだけで、値の名前は「Enabled／Disabled」ではなく中身が分かる名前にする（公式の良い例が `Expansion`: `Base game`／拡張の名前）。`default` は基本のゲームの値にする（拡張を既定で有効にしない）。103 の既定 1 はこれに合う。値が 2 つで、名前が yes／no・on／off・enabled／disabled の組なら、ドロップダウンではなくチェックボックスで出る（104 が該当する）。
- **切り替え**: `GameSetup::$abyssOptionsDefined` の既定を `true` にした（仕組みと `mjOptionOrNull` の守りは残す）。`Game::mjGameOptions` の呼び出しは `setupNewGame` の 1 か所だけ（進行中の卓は読まない）なので、定義が読み込まれる前に作られた卓は影響を受けない。
- **`gameinfos.jsonc`**: `players` を `[2, 3, 4, 5, 6]` にした。`suggest_player_number`（3）ほかは変えない。公式のページは `players` 自体を説明しておらず、人数に関する項目は `suggest_player_number`（Elo の K 係数は人数倍で、この値で頭打ち）と `not_recommend_player_number` だけ。
- **作者が Studio で行う作業**: (1) Manage game の「Reload game options configuration」と「Reload game informations」で、読み込みのエラーがないことを確かめる。(2) 2・4・5・6 人の卓の作成画面で、103〜106 の出し分けが表のとおりか（4 人以下: 103 が出て、103 = 2 のとき 104・105 が出る。106 は出ない。5〜6 人: 103 は文だけ、104 は出ない、105・106 が出る）と、卓の一覧の文（STANDARD だけの卓に ABYSS の文が出ない）を確かめる。(3) 5・6 人の卓が作れる・自動ロビーが 3 人から始まることを確かめる。(4) `major` の 103 の見え方（未確定 No.50）。
- **確かめていないこと**: 未確定 No.48〜53（混ぜた `and`/`or`・隠れた値の評価と読み取り・`major` が隠れるときの見え方・Elo とロビー・`nobeginner`・隠れたオプションの `tmdisplay`）。実機（Studio）でしか確かめられない。

### 13. 状態遷移・データモデル・通知・統計・`getAllDatas`

**5A・5B の通知の名前と args、状態の ID、統計の ID、オプション 100〜102 は変えない**。足すものは**追加**（新しい名前、既存の args への任意の項目の追加）だけ。

#### 13-1. 状態（018 §11-4 の予約の範囲）

| 状態 | 変更 |
| --- | --- |
| 10〜22 | 変更なし。20 `PrepStepStart` は A150 の後選びを `prep_late_players`（配列）で分類する（§6-1） |
| 23 `PrepChoiceLate` | **5A のまま**（ACTIVE_PLAYER。後選びが 1 人のとき）。後選びが 2 人以上のときは 28（I-44a2。§6-2c） |
| 24 `PrepReveal` | ABYSS で、ストップした人にドローへ変える資格があるとき（A136・A120 の A120 は 30 の中）、新しい遷移 `switch` → 25。それ以外は 5A のまま |
| **25 `PrepSwitchChoice`（新規）** | MULTIPLE_ACTIVE。A136 の持ち主でこの準備選択でストップした人が同時・非公開に「ドローに変える」か決める。決まったら 30 へ（遷移 `allDecided`）。ゾンビ・AI は「変えない」。**実装済み（I-44a2。§6-2c）** |
| **26 `DrawSwitchChoice`（新規）** | MULTIPLE_ACTIVE。A120（整備中(ドロー時) 3）の効果で、ストップした人が同時に決める。145 の `ReturnPodDecision`（31）と同じ形。30 へ（遷移 `allDecided`）。**実装済み（I-44a2）** |
| **27 `EffectChoice`（新規）** | MULTIPLE_ACTIVE。汎用の効果の選択（§6-6）。要求の種類 `pick`・`assign`・`order`・`confirm`。呼び出し元へ `resume`（呼び出し元の状態 ID を `effect_resume` に保存）。ゾンビは「何も選ばない」（`pick` は 0 枚・`assign` は動かさない・`order` は既定の順・`confirm` は「しない」） |
| **28 `PrepChoiceLateMulti`（新規）** | MULTIPLE_ACTIVE。後選びが 2 人以上のとき（150 と A150、A150 が複数）、後選びの人が同時・非公開にドロー／ストップを選ぶ。`PrepLock` の遷移 `lateChoiceMulti` で入り、全員が選んだら 24 へ。ゾンビはストップ。**実装済み（I-44a2）** |
| 29 | 予約のまま（BLUR・CREW & DUAL 用） |
| 30 `DrawResolve` | 待ち（`wait`）に `switch`（→ 26）と `effect`（→ 27）を足す |
| 32〜35 | 5A のまま。**ABYSS の優先度 2 のドロー時は、35 ではなく 27 で同時に解決する**（I-44a1 で決めた。§6-2b。35 は STANDARD の効果だけ）。優先度 3 の逐次（A132・A134）は、44 を経て 27 |
| 40 `ExploreStart` | `ExploreStartEffects::resolve()` を実装（§6-4）。探査手番の決定（A124 を反映）の前に、止める人を確定 |
| 41〜48 | 獲得時・除外時・整備時の効果は `EffectRunner`（§6-6）。獲得者が選ぶ場面は 5A の 45〜47（STANDARD の効果）と 27（ABYSS の効果）。44 `AcquireDispatch` が `effect_queue` を読む（`acquire_queue` の形も読む） |
| 48 `ExploreTurnEnd` | 遷移を足す: ABYSS を入れたゲームは `abyss` → 54。それ以外は 5A のまま `next` → 50 |
| **54 `ReturnStart`（新規）** | GAME。帰還時・帰還整備（§6-7 の順 1）。**実装済み（I-45a。§6-7b）**。ABYSS のゲームだけ、41 の `allDone` の新しい遷移 `returnStart` で入る。遷移 `effect` → 27、`acquire` → 44、`next` → 50（55 ではなく） |
| 50 `ReturnAmulet`・51 | **実装済み（I-45b。§6-7c）**。50 は遷移 `acquire` → 44（戻りは 50）、`late` → 55 を足す。ABYSS のゲームだけ、お守りが 2 枚のときの（強）（弱）の移動と獲得時（強 → 弱の順）。51 は遷移 `acquire` → 44、`toReturnAmulet` → 50、`toReturnLate` → 55 を足す。51 は（弱）が 158 のときだけ（型・`getArgs`・アクションは STANDARD のまま） |
| **55 `ReturnLate`（新規）** | GAME。優先度 1 の帰還時（A111）（§6-7 の順 3）。52 の前。**実装済み（I-45b。§6-7c）**。ABYSS のゲームだけ。遷移 `effect` → 27、`acquire` → 44、`exclude` → 51、`next` → 52 |
| 52 `ReturnShuffle`・53 | 52 に整備場の縦・横の処理（**実装済み（I-45a）**。§6-7b）とシャッフル後の効果（A148。**実装済み（I-45b）**。§6-7c。同じ人の山札の上に置くカードが 2 枚以上のとき、遷移 `effect` → 27 で置く順を選ぶ）。53 は同じ |
| 56〜59 | 予約のまま |
| 60 `FinalScoring` | 同点の `aux` の符号化（§6-8） |
| 70 | 5B のまま |

状態の ID の範囲は 018 §11-4（25〜29・54〜59）と 020（70〜79）の予約の中に収まる。5A・5B の ID は 1 つも変えない。

#### 13-2. データモデル（`dbmodel.sql`）

**5C の ABYSS の実装は `dbmodel.sql` を変えない**【提案】（未確定 No.14 の I-41b を行う場合だけ、`player` への `ALTER` を外す変更が入る）。理由と確認:

**I-41b で決まったこと（2026-12-13 に実装）**: 準備の値 4 つは、新しいテーブル `seat_values`（`player_id INT` が主キー。AI は負の値。列は `prep_finished`・`prep_choice`・`is_halved`・`explore_output` で、型と既定値は前と同じ）に、人も AI も 1 行ずつ持つ（未確定 No.14 の暫定案は「`playerextra` に人のぶんも持たせる」だったが、`playerextra` を AI の名前・色・席・得点だけの形に戻し、席ごとの値を 1 つのテーブルにまとめる方が単純なので、こちらにした）。`dbmodel.sql` に `ALTER TABLE` はない。SQL を出すクラスはテーブルごとに 1 つ（`seat_values` は `Data/PlayerValues`、`playerextra` は `Data/AiRepository`）で、`tests/Unit/DatabaseTablesBoundaryTest.php` が確かめる。`player` を直接読み書きする SQL は、BGA が生成したひな形どおりの 2 か所（`setupNewGame` のプレイヤーの登録と、`getAllDatas` の `players`）だけを残した（公式: 生成された `players` の構造を保つ。`playerScore->getAll()` は戻り値の形がページに書かれていないので使っていない）。席順と色は `loadPlayersBasicInfos()` から取る。`upgradeTableDb` は書いていない（この変更の前に作られた進行中のテーブルは続けられない。作者は了承済み）。挙動が変わっていないことは、通しのテストの全ゲームのハッシュの一致で確かめた（§8-1b）。

- 整備場は `card` テーブルの `card_location = 'dock'`（`VARCHAR(16)` に収まる）・`card_location_arg`（持ち主）・`card_order`・`card_sideways` で持つ。列の追加は要らない【実測。`dbmodel.sql` の `card` を読んだ】。
- 新しい typeId（1001〜1056）は `card_no SMALLINT UNSIGNED`（最大 65,535）に収まる。
- 状態・要求・キューは**グローバル値（JSON）**に持つ（`bga->globals`。5A の `acquire_queue`・`resolve_cursor` と同じ）。新しいテーブルは要らない。`player` テーブルには足さない（公式: `player` のスキーマは変えない。§1-2）。
- したがって **`upgradeTableDb` も要らず**、進行中のテーブルの DB に影響しない。進行中のテーブルは、ABYSS を入れていない STANDARD のゲームで、新しいコードが古いグローバル値を読んでも既定値になる（`abyss` = false、`explore_costs` = `[2, 4, 6, 8]`）ので、そのまま続けられる【提案。I-41 で、古い形のグローバル値のテスト（`NoPlayerextraTest` と同じ形）を足す】。

新しいグローバル値（すべて 5A・5B の値と別のキー）:

| キー | 内容 |
| --- | --- |
| `abyss`・`cost10` | ゲームの設定（`setupNewGame` が決める。5〜6 人は常に true） |
| `explore_costs` | 探査山札のコスト（`[2,4,6,8]` か `[2,4,6,8,10]`） |
| `effect_queue`・`effect_request`・`effect_resume` | 効果のキュー・選択の要求（人ごと）・戻り先（§6-6） |
| `prep_late_players` | 後選びの人（150・A150。5A の `prep_late_player` を読み替える） |
| `explore_suppressed` | 探査開始時・探査中を止められた人 → 止めた人（§6-4） |
| `return_cursor`・`return_records` | 帰還時の優先度のカーソル・シャッフル後の効果の記録（§6-7） |
| `switch_wait` | ストップ→ドローの待ち（25・26） |

#### 13-3. 通知（追加のみ）

| 名前 | 宛先 | args | 用途 |
| --- | --- | --- | --- |
| `cardDocked`（S-9 で名前を予約済み） | 全員 | `player_id`・`player_name`・`cards: [{id, cardNo, art}]`・`from`（`rig`・`deck`・`deckTop`・`void`・`gained`・`self`・`dock`）・`sideways`（true）・`orders`（`card_order`）・`source`（効果のカード名） | 整備。整備場のカードは全員に公開（山札から整備したカードの券面も、整備した時点で公開） |
| `dockTurned` | 全員 | `player_id`・`cards: [{id, sideways}]`・`reason`（`effect`・`return`） | 縦↔横。帰還の縦にする処理も同じ（`reason: return`） |
| `dockMoved` | 全員 | `player_id`・`card: {id, cardNo, art}`・`to`（`deckTop`・`rig`・`rowSwap`）・`swapped`（交換した探査列のカードとスロット。なければ null） | 整備場から動かす（A106・A123・A131・A134）。山札の上へ置いたカードは、位置だけ伏せる |
| `dockUprighted` | 全員 | `player_id`・`ids` | 帰還の手順で横が縦になった（`dockTurned` にまとめてもよい。022 の都合で決める） |
| `cardLeftVoid` | 全員 | `card_ids`・`to`（`dock`） | 除外場から整備した（A133）。`gamedatas.void` から外す |
| `stopSwitched` | 全員 | `player_id`・`player_name`・`card: {id, cardNo, art}`・`source`（A120・A136 のカード名） | ストップからドローに変えた（裏向きのカードが表になる） |
| `amuletFlipped` | 全員 | `player_id`・`from_card_no`・`to_card_no`・`card` | A111 の裏返し |
| `exploreStartEffect` | 全員 | `player_id`・`card_name`・`kind`（`suppress`・`turnOrder`）・`targets` | A135・A124 の探査開始時の効果 |
| `effectChoiceRecorded` | 本人（`private`） | 要求の識別子 | 選択を受けたことの確認（再読み込みで要求が復元できるので、なくてもよい） |
| 既存に足す args | | `amuletMoved`: `strong`（bool）。`cardsRemoved`（N20）: `from`（`deck`・`prep`・`dock`）。`cardAcquired`: `to`（`deckTop`・`dock`・`deck`）。`cardsGatheredToDecks`（N29）: `fromDock`（混ぜた整備場の ID）。`countersUpdate`（N33）: `players[id].dockCount`。`effectSuppressed`（N9）: `source`（A152 の止めたカード） | 追加のみ（既存の受け手は新しい args を無視できる） |

- すべて、ログ用の `${player_name}`・`${card_name}` などの args は 5A の形（`i18n` の指定を含む）に合わせる。ログの英語・翻訳は 022 の範囲。
- 効果で起きた通知（`source` にカード名を持つもの。`cardDocked`・`dockTurned`・`dockMoved`・`cardLeftVoid`・`stopSwitched`・`exploreStartEffect`・`effectSuppressed`）には、**発動元のカードの ID（`source_card_id`）も載せる**（画面が発動元を強調するため。022 R-13）。
- 非公開の情報（山札の中身）を漏らさない: 山札を見る A104・A115・A147 は `deckLooked`（N19。本人だけ）。山札から整備・除外したカードの券面は、整備・除外した時点で公開（整備場・除外場は公開の場）。

#### 13-4. 統計（`stats.jsonc`）

公式: 統計の ID は 10 以上で変えない・削除した ID は使い回さない。**変種でだけ使う統計は、その変種のときだけ初期化する**（§1-2）。

| ID | 名前 | 型 | 内容 | 初期化 |
| --- | --- | --- | --- | --- |
| player 38 `cards_docked` | Cards docked | int | 整備したカードの数（帰還整備を含む） | ABYSS のときだけ |
| player 39 `deck_abyss` | Cards with Abyss | int | 最終デッキの深淵のカード数 | コスト 10 のときだけ |
| player 40 `strong_amulet_rounds` | Rounds holding the Strong Amulet | int | （強）のお守りを持っていたラウンド数 | 5〜6 人のときだけ |
| table `end_reason`（14）の `value_labels` | 末尾に「The Cost 10 supply pile ran out」（値 3）を足す | | コスト 10 の探査山札が尽きたときの終了理由 | 5A のまま |

- 名前は英語の原文（019 の用語に従う。`terms.md` を正とする）。
- 【提案】新しい ID の追加は作者の承認を要する（公開後は変えない。020 No.13 と同じ扱い）。**未確定 No.11**。
- 既存の統計の値の意味は変えない（`deck_size_final`・`cards_removed` は整備場・除外を含む読みのままで、数え方が自動で広がる）。`deck_*`（所属ごとの枚数）は整備場を含む。

#### 13-5. `getAllDatas`・進行度・ゾンビ

- `getAllDatas` の追加は §16 の表のとおり（`players[id].dock`・`options.*`・`charmStrong`・`explore_costs` に応じた `piles`・`rows` のキー・`cardInfo` の ABYSS のぶん・`exploreSuppressed`）。
- 進行度: `getGameProgression` は 5A の式（探査山札の消費。`pilesInitialTotal`・`farthestPileInitial`）のまま。コスト 10 を入れたときは `farthestPileInitial` がコスト 10 の山札の枚数になる。Unknown で終わるゲームは進行度が 100 に届かなくても、終了時に 100 にする（5A のまま）。
- ゾンビ: 5A の挙動は変えない。新しい状態 25・26・27 のゾンビは §13-1 のとおり「何も選ばない」。
- 再読み込み・リプレイ: 状態 25〜27 の要求は `effect_request`・`switch_wait` から復元する（`getArgs` で再計算できる形で保存する。5A の 31〜35 と同じ作法）。

### 14. テスト方針

#### 14-1. 単体・結合・通し

| 種類 | 内容 |
| --- | --- |
| 単体（`tests/Unit/`） | `CardDefinitionsTest`・`CardKeyTest`・`CardTextsTest`・`FaceCellsTest` を 58 → 114（`set` で STANDARD 58・ABYSS 56）に更新。新規: `EffectSourcesTest`（整備場・お守りの源。縦・横。Q086 の順）、`DockServiceTest`（整備・向き・動かす。`card_order`）、`ReturnOrderTest`（優先度 5→1・R9）、`ExploreStartTest`（A124・A135・Q074・Q836・Q870）、`SuppressTest`（A151・A152・A135。R5・R2 の組）、`PowerBoostFilterTest`（A137〜A141。最大 N 枚の自動の選び）、`FinalScorerTest` の `aux`（深淵を足した符号化。31 ビットに収まる・63 で打ち切り）、`CharmTransferTest`（`newHolders`。同順位・2 位）、`CostContextTest`（A113・A116・A121・A126・A130。整備場の枚数の条件）、`AiEffectPolicyTest`（§11 の表を 1 行ずつ） |
| 結合（`tests/Integration/`、MariaDB） | `SetupNewGameTest`: 2〜6 人・ABYSS・コスト 10・選び方 2 通り・Unknown の種類（156・A153・A154）・お守り（強）（弱）・初期の持ち主（強の左隣が弱）・枚数（規定枚数の表の全部）。`DrawResolverTest`／`PrepPhaseTest`: 25・26・A150・A117・A123・A129・A152。`AcquireEffectsTest`: 除外時・整備時の入れ子（A133 → A109 → 獲得時）。`ReturnPhaseTest`: 帰還整備・縦横・A149・A148・A111・2 枚のお守り。`ExplorePhaseTest`: コスト 10 の山札・終了条件・Unknown II／III。`FameTotalsTest`: 整備場がデッキに入る。`BoardViewTest`: `dock`・`charmStrong` |
| 通し（`tests/Integration/AbyssPlaythroughTest.php`、新規） | `TwoPlayerPlaythroughTest`（5B）と同じ作り（本物の `Game` と状態クラスの全部を、BGA の代用品（`tests/Support/Bga/`・`tests/Support/Framework/`）の上で、`setupNewGame` から `FinalScoring` まで流す。人の操作は種を固定した乱数で選ぶ）で、**ABYSS を入れた**ゲームを流す: 2 人（AI）・3・4 人（コスト 10 あり／なし、選び方 2 通り）・5・6 人。種 1〜100 を 2 人（AI）、3〜6 人は各 30 ゲーム。見張り（`PlaythroughChecker`）に次を足す: カードの総数が保存される（整備場・除外場を含む）、整備場の横は帰還のたびに縦になる、お守りは人数分（1 人 1 枚）、探査山札が尽きる／Unknown で終わる、選択の状態で止まらない（全部の状態クラスに入る） |
| `check:cards` | §3-5 |
| 手動（作者。Studio） | ABYSS 2〜4 人・5〜6 人の Express Start、1 ラウンド、帰還整備、A120・A136 の切り替え、お守り 2 枚、コスト 10 の山札、再読み込み・リプレイ・観戦・ゾンビ |

#### 14-2. 裁定から起こすテスト（対象の Q 番号。期待値は裁定の答えから導き、実装に合わせない）

| 区分 | Q（017 §6.6・§9・qa.csv の status が確認済み・公開済み・想定） | テスト |
| --- | --- | --- |
| 整備・整備場 | Q066（デッキに整備場）、Q342（縦→横は整備ではない）、Q389（交換は整備でない・向きは同じ）、Q479（何かの部品の 2 枚）、Q362（帰還整備は 2 枚とも）、Q364・Q384（除外場から整備は獲得でない・いま除外したカードも）、Q521（整備場のカードは整備の候補にならない） | `DockServiceTest`・`FameTotalsTest` |
| 帰還 | Q081（横向きは帰還整備・帰還時なし）、Q085（想定。帰還時の順）、Q312（最終ラウンドも帰還）、Q343・Q618（帰還整備が任意）、Q374・Q431・Q436（解決前に離れたカードは発動しない）、Q452（整備状態を変えない）、Q464（帰還整備だけが止まる）、Q359（シャッフル後の置く順）、Q341・Q450（143・A148 と整備場）、Q355・Q432・Q515（お守りの裏返し）、Q467・Q592・Q589（お守りの強弱・同じ人が続けて持つ・左隣） | `ReturnPhaseTest` |
| ドロー時・準備中 | Q075（整備中(ドロー時) も止まる）、Q082・Q399（1 人だけのドロー）、Q083（想定。優先度が先）、Q350・Q544・Q801（後選びが同時）、Q361・Q418・Q483（A117・A129）、Q403（探索と補充）、Q404・Q405（A120・A136）、Q417（イベントなし。ABYSS だけを見るテストは対象外）、Q427 | `DrawResolverTest`・`PrepPhaseTest` |
| 探査開始時・探査中 | Q074・Q351・Q433・Q671・Q826（A135・A152 の止める範囲）、Q836・Q837・Q853・Q867〜Q870（A124）、Q437（Unknown は探査列のカードではないので、探査列の禁止で止まらない）、Q468・Q380（コスト・最多） | `ExploreStartTest`・`CostContextTest` |
| 獲得時・除外時・整備時 | Q344（探査列の除外では出ない）、Q370・Q472・Q453・Q465・Q550（獲得→山札の上・すぐ・横向きのカードでも）、Q353・Q481・Q354（A145）、Q366（除外場から獲得した人の獲得時）、Q435（渡されるのは獲得でない）、Q463・Q458（除外時を持つカードを続けて除外） | `AcquireEffectsTest` |
| 探査力変動・名声変動 | Q079・Q409・Q347・Q410・Q482・Q513・Q514（書き換えと整備場の +N）、Q408（半減の前）、Q421（ドロー時の +1 は止まらない）、Q383・Q594（A155 の 2 つの条件）、Q992（宙域の種類。旧 Q805）、Q887（想定。強いお守りでの A112） | `PowerModTest`・`FameModifiersTest` |
| 5〜6 人・同点・2 人用 | Q119（初期デッキ）、Q105（Unknown の種類）、Q120・Q121（終了）、Q480（同点の分け合い）、Q445・Q829・Q830（想定。取り合いの席順）、Q445 の AI 版 | `SetupNewGameTest`・`FinalScorerTest`・`ReturnPhaseTest` |

CREW & DUAL・BLUR・鑑定のカードを前提にする裁定は対象外（`docs/development/revised-rulings-coverage.md` に ABYSS の節を足し、対象外の件数と理由を書く）。

#### 14-3. 実装（I-48）で決まったこと・通しのテストの結果

ABYSS の通しのテスト（`tests/Integration/AbyssPlaythroughTest.php`）と、裁定の対応表・ルール概要を作った。**エンジン（`src/`）の不具合は見つからなかった**（直した所はない）。通しのテストが最初に見つけた「ゲームが終わらない」は、すべてテスト側の無作為な操作が原因だった（下の「最初に見つかった、終わらないゲーム」）。

- **流したゲーム**: 83 ゲームを、`setupNewGame` から `FinalScoring` まで、本物の `Game` と状態クラスで流した。**83 ゲームとも最後まで進んだ**。ほかに、5〜6 人は `LargeTablePlaythroughTest` の 16 ゲームがある。ゲームオプション 103〜106 は `Environment::$options` に入れる。
- **組み合わせとラウンド数**（最小 / 平均 / 最大）:

| 組み合わせ | ゲーム数 | ラウンド数 |
| --- | --- | --- |
| 2 人 + AI・コスト 10 なし・全部から | 8 | 7 / 15.6 / 20 |
| 2 人 + AI・コスト 10 なし・ABYSS を優先 | 8 | 13 / 18.5 / 29 |
| 2 人 + AI・コスト 10 あり・全部から | 8 | 13 / 25.2 / 33 |
| 2 人 + AI・コスト 10 あり・ABYSS を優先 | 8 | 15 / 24.2 / 36 |
| 3 人・コスト 10 なし・全部から | 5 | 15 / 22.0 / 28 |
| 3 人・コスト 10 なし・ABYSS を優先 | 5 | 18 / 23.2 / 29 |
| 3 人・コスト 10 あり・全部から | 5 | 21 / 26.2 / 35 |
| 3 人・コスト 10 あり・ABYSS を優先 | 5 | 20 / 31.2 / 42 |
| 4 人・コスト 10 なし・全部から | 5 | 15 / 19.6 / 22 |
| 4 人・コスト 10 なし・ABYSS を優先 | 5 | 14 / 18.6 / 23 |
| 4 人・コスト 10 あり・全部から | 5 | 19 / 28.6 / 35 |
| 4 人・コスト 10 あり・ABYSS を優先 | 5 | 20 / 26.2 / 33 |
| 5 人・6 人（選び方 2 通り × 人数 2 つ × 種 2 つ） | 8 | 17 / 22.8 / 32 |
| 後選びが 2 人（A150 を 2 枚、整備場に置いて始める。3 人） | 3 | 19 / 26.0 / 35 |

- **終わり方**: 終了条件の値（統計 14）は、1（Unknown の獲得）が 72 ゲーム、2（コスト 8 の山札が尽きた）が 1 ゲーム、3（コスト 10 の山札が尽きた）が 10 ゲーム。
- **通しの中に混ぜたもの**: ゾンビ（種が 5 の倍数のゲーム 12 個で、最後の人が 3〜8 ラウンドの間離脱。`zombie` を 72 回呼んだ）、再読み込み（23 手ごとに `getAllDatas` を 2 回・`getArgs` を前後で呼び、同じ値であることを 926 回確かめた）。最終に確かめること: 保存された得点が名声と一致する・`player_score_aux` が 31 ビットに収まる・統計 38（`cards_docked`）と 39（`deck_abyss`。コスト 10 のゲームだけ）と 40（5〜6 人だけ）の有無・最終のデッキの枚数と統計 32 が一致する・`playerextra` に 3〜6 人のゲームが触れない。カードの総数・置き場所・お守りの不変条件は `PlaythroughChecker` が毎回見る。
- **通った状態**（入った回数。全ゲームの合計）: 25 `PrepSwitchChoice` 12、26 `DrawSwitchChoice` 60、27 `EffectChoice` 1,508、28 `PrepChoiceLateMulti` 27、54 `ReturnStart` 2,351、55 `ReturnLate` 1,943。**6 つとも 1 回以上通った**。ただし 28 は、無作為なゲームでは 1 回も通らなかった（A150 はコスト 10 のカードで、整備場にあって、同時に別の後選びが要る）。そこで準備の直後に探査場のカード 2 枚を A150 に書き換えて 2 人の整備場に置いて始めるゲーム 3 つを足し、それが全部の 27 回を占める。
- **状態 27 の要求の種類**: `pick` 979、`assign` 281、`order` 30、`confirm` 323。
- **`prompt`**（34 種のうち、通った種類は 26、通らなかったのは 8 つ。`DisposeEffects` の `PROMPT_*` 定数の値のうち、通らなかったものを `[abyss unseen prompts]` に出す）: 通った回数は `[abyss prompts]` に出る（`pileDock` 247・`rigDock` 316・`peekDockOrReturn` 162・`returnNext` 167・`dockGained` 108 など）。**通らなかった 8 つ**と、代わりに確かめているテスト:
  - `orderOnTop`・`orderOnBottom`（A147 の置く順）: `AbyssDrawEffectsTest::testA147AssignsEachOfTheTopThreeAndOrdersTheOnesPutOnTop`、`testA147BanishesAndPutsOnTheBottomInTheChosenOrder`
  - `swapRowCard`（A134 の探査列のカード）: `AbyssDrawEffectsTest::testA134SwapsADockCardWithARowCardOfTheSameCostAndTheOnDockDoesNotTriggerQ389`、`EffectChoiceStateTest`（`prompt` の文字列）
  - `searchToTop`（A143 の選んだカード）: `AbyssDrawEffectsTest::testA143SearchesTwoCardsAndPutsThemOnTopInTheChosenOrderAndShufflesTheRest`
  - `assignDockOrBanish`（A156 の行き先）: `AbyssGainEffectsTest::testA156PicksUpToTwoThenAssignsEachToTheDockOrTheVoidQ432Q463Q467`
  - `additionalGain`（A145）: `AbyssGainEffectsTest::testA145GainsAnotherCardAtLeastTwoCheaperThanTheGainedCardsCostAfterTheModifiersOncePerRoundQ353Q481`
  - `gainOrder`（獲得時の効果・A107・A145 の順）: `AbyssGainEffectsTest::testWhenA107AndA145BothReactTheOwnerChoosesTheOrderR3`、`testTheOwnerChoosesBetweenTheGainedCardsOwnGainEffectAndA107AndExcludingA107FirstStopsItReactingQ084Q472`
  - `returnTopOrder`（A148・143 の置く順）: `AbyssReturnAmuletTest::testTwoCardsToPutOnTopOfTheSamePlayersDeckAskTheOrderAndTheLastPlacedIsOnTopQ359`
- **カード**（A101〜A156 の 56 種。効果が観測された数）: 観測は 3 通り。効果の選択の要求の発動元（`request`）、通知の発動元（`notice`）、探査フェイズの初めに準備場（表向き）・整備場にあった回数（`in_prep`・`in_dock`。探査力変動・コストの増減・探査開始時など、選択を伴わない効果が読まれる場面）。**53 種が通った。通らなかったのは A146・A153・A154 の 3 種**。A153・A154（Unknown II・III）は効果がなく、獲得されてもされなくても効果はない（獲得は終了条件・同点処理の Unknown として確かめている: `AbyssEndTest`・`AbyssSetupTest::testUnknownCardCostsFollowTheVariant`）。A146（ヴィア・ルキス。コスト 10）は、コスト 10 の山札から獲得されなかった: `AbyssDrawEffectsTest::testA146DocksUpToFourOfTheDeckAndAlwaysShufflesQ521`。選択の要求が 1 度も出なかった（`request` なし）のに通ったカードは、A109・A113・A116・A118・A124・A130・A135・A138・A140・A141・A144（いずれも選択を伴わない効果で、`in_prep`・`in_dock` で読まれたことを確かめた）。
- **ABYSS のハッシュ**（全ゲームの全通知と最後のカード・プレイヤーの表。`MJ_PLAYTHROUGH_REPORT=1`）: `[digest abyss] db688aaac190833d5acc06a16c71ce1c`、`[digest-no-aux abyss] 65c250fb1196144f8c5834c726214c0c`（I-51 の後の値。I-50 の後は `50dd5f25…`・`f4df773d…`。I-48 の時点は `7ecb0389…`・`6b5ffcdd…`。エンジンの動きを変えるタスクのたびに取り直す）。2 回流して同じ値になる（再現性）。ABYSS の挙動を変えないリファクタの前後で、この値が一致することを確かめる。**ゲーム数・種・操作の選び方（`RandomHumans` の `$frugalPercent`・`$drawBoost`）を変えると値が変わる**。STANDARD の 4 つのハッシュ（`[digest]` 76160e2c…・`[digest-no-aux]` b9adf9a5…・`[digest 3-4 players]` 3cf4b297…・`[digest-no-aux 3-4 players]` 2bb3ad3f…）は変わっていない。
- **種を増やしたとき**（`MJ_ABYSS_SEEDS=12`。2 人 + AI は組み合わせごとに 15、3・4 人は 12、合計 167 ゲーム）: **167 ゲームとも最後まで進んだ**。通らなかったカードは A153・A154 の 2 種だけ（A146 は通った）、通らなかった `prompt` は 7 つ（`additionalGain` が通った）。このときの `[digest abyss]` は ef862125307c2b2b76a3498e3537af34（既定の値とは別）。
- **テストの時間**: 既定で 83 ゲーム、約 4 分 20 秒（12 にすると約 9 分）。`npm run test:integration` の全体は 1,321 テストで約 11 分 20 秒。
- **最初に見つかった、終わらないゲーム**（エンジンの不具合ではなかった）: 通しのテストの最初の版は、2 人 + AI のゲーム（種 1221。コスト 10 あり・ABYSS を優先）が 430 ラウンド経っても終わらなかった。原因は、`RandomHumans` が状態 27 の `pick` の枚数を 0〜最大で一様に選ぶため、A133・A142 などで自分のデッキを次々に除外したこと。メインエージェントが対策なしで種 1221 を流し直し、60 ラウンド目の盤面と通知で確かめた: 1 人はデッキが 1 枚（除外したカードが 20 枚）、もう 1 人はデッキが 8 枚。コスト 2〜8 の山札は尽き、探査場に残るのはコスト 10 のカード 3 枚と Unknown II だけ。人は探査出力 10 に届かない。AI（デッキ 25 枚）は、人が先にストップするので 1 人だけのドローになり、準備失敗（半減）で 10 に届かない。ラウンドそのものは、準備・探査（全員パス）・帰還・お守りの移動まで正しく進む（エンジンは止まっていない）。もう 1 つは、種が 5 の倍数のゲームで離脱した人がずっとストップし続け、同じ形になったこと（こちらはサブエージェントの報告で、メインエージェントは再現していない）。直し方（テスト側）: ① `RandomHumans` に任意の引数 `$frugalPercent`（既定 0。0 なら既存の通しの選び方と乱数の呼び出しのまま）を足し、ABYSS の通しは 90% で「必要な枚数だけ選ぶ・除外を避ける・任意の除外を見送る」にした。② 同じく `$drawBoost`（既定 null）で、ラウンドが進むほどドローしやすくした（安いカードを取り尽くしたあと、少ない枚数でストップし続けると誰も買えなくなる）。③ 離脱する人は 3〜8 ラウンドの間だけにした。④ 150 ラウンドを超えるゲームは「進まなくなった」として失敗にする（`MAX_ROUNDS`）。**STANDARD の通し・既存の `LargeTablePlaythroughTest`・`AbyssSetupPlaythroughTest` の選び方は変えていない**（両方とも新しい引数を渡さない）。
- **規則の確認の余地**（未確定 No.47）: 上の行き止まりは、無作為な操作が作った極端な局面だが、**ルール上は起こりうる**（安い山札が尽きた後、残りのカードのコストに誰の探査出力も届かない）。ルールの変更はしない。**作者の裁定（2026-12-14）**: 実際のゲームでは起こらない。コスト 2〜8 が尽きたら全員がコスト 10 を狙って動き、誰も何も獲得できないところでストップを選ぶことはない。ラウンドの上限などは足さず、エンジンは変えない（No.47 は確定）。
- **変えたテストの道具**: `tests/Support/Framework/RandomHumans.php`（上の 2 つの任意の引数。`DeckExcludeChoice`・`AmuletExcludeChoice` も `$frugalPercent` のとき除外を見送る）。`tests/run-integration.sh` は変えていない。
- **足したテスト以外の成果物**: `docs/development/revised-rulings-coverage.md` の ABYSS の節（対象にした裁定 87・すべてテストあり（Q085 は一部）・対象外は一覧）、`docs/publishing/rules-summary.md` の ABYSS・5〜6 人の説明（英語・日本語）、`tests/README.md`。

### 15. 実装タスクの分割と `main` への入れ方

#### 15-1. 制約【確認・実測】

- 5A の統合用のブランチは終わった。今回は、`origin/main` から 1 タスクずつワークツリーを作り、PR を 1 つずつ `main` に入れる（CLAUDE.md。020 §11 と同じ）。
- `main` に入ると自動で Studio に同期する（`bga-sync.yml`）。**5C は `dbmodel.sql` を変えない**ので、同期で進行中のテーブルの DB が変わらない（§13-2）。`gameoptions.jsonc`・`stats.jsonc`・`gameinfos.jsonc` の変更は、Studio のコントロールパネルで再読込（作者の作業）。
- PHPUnit は CI にない（lint のみ）。各 PR の前に手元で `npm run lint` と `npm run test:integration` を通す。
- 2〜4 人の STANDARD の挙動は、どの PR でも変えない（既存のテストが通ること）。

#### 15-2. タスク（ID は I-40 から。1 タスク = 1 PR。020 は I-30〜I-36 を使った）

| ID | 内容 | 依存 | 並列 |
| --- | --- | --- | --- |
| I-40 | **取り込み**: `import-revised-cards.mjs` を ABYSS に広げる（登録簿 v2・`set`・`Symbol::Abyss`・`amulets.csv` の強弱）。`card-effects.json` に 56 種（`EffectKind` の列挙に新しい種別の名前だけを足す）。`CardDefinitions` などの生成、`CardKey`、`check:cards` の拡張、`CardDefinition::set`、`byCost()` などの `set` の引数（既定は STANDARD）。**ABYSS はどこからも使われない** | 021 の承認 | — |
| I-41 | **土台の整理（挙動を変えない）**: `exploreCosts()`（グローバル値 `explore_costs`）、Unknown を区分で判定、お守りの複数枚化（`amuletHolders()`・`Game::mjOrderHolder()`・`CharmTransfer::newHolders`・`BoardView.charmStrong`・`ReturnPhase` の直書きの除去）、`EffectSources`（準備場・お守りだけ）、古い形のグローバル値のテスト | I-40 | — |
| I-41b | **`player` テーブルに触れない形に直す（未確定 No.14。作者の回答 2026-12-13「直して」）**: 準備の値 4 つを `playerextra` に移す（人のぶんの行を `setupNewGame` で作る）、`dbmodel.sql` の `ALTER TABLE player` をやめる、`player` を直接読む SQL をフレームワークの API に替える。挙動は変えない | I-41 | I-42 と並列にしない（`PlayerValues`・`Game.php` を触る） |
| I-42 | **整備場**: `Zone::Dock`・`deckZones()`・`DockService`・向き・デッキ（名声・統計・`finalDecks`）・`getAllDatas.players[].dock`・通知 `cardDocked`・`dockTurned`・`dockMoved`・`cardLeftVoid` | I-41 | I-43 と一部並列（`CardRepository` は共有。順に入れる） |
| I-43 | **効果の実行**: `EffectRunner`（`effect_queue`）・状態 27 `EffectChoice`・`CardRemoval` の除外時・整備時・獲得時の入れ子・`CARD_DISPOSE`・`GAIN_TO_TOP`・`DECK_TOP_PEEK` の拡張・`AiEffectPolicy` の追加（§11-2）。使うカードは最小（A104・A105・A109・A114・A115・A122）で、挙動を確かめる | I-42 | — |
| I-44a | **準備・ドロー時**: 状態 25・26、A150（`prep_late_players`）、A136・A120、A117・A123・A129・A152（ドロー時）、`CARD_DISPOSE` を使うドロー時（A102・A103・A106・A127・A131・A132・A134・A143・A146・A147）、優先度 5 の行 | I-43 | I-44b・I-44c と並列（`DrawResolver`・`PrepClassifier` を触る） |
| I-44b | **探査開始時・探査中・獲得時**: `ExploreStartEffects`（A124・A135）、探査中の抑止（A152）、`CostContext`（A113・A116・A121・A126・A130・A119）、`ExploringStage::Reaction`（A107）、A145、A133・A142・A149・A156 の獲得時、`ExploreOrder` | I-43 | I-44a・I-44c と並列（`ExplorePhase`・`AcquirePhase`） |
| I-44c | **探査力変動・名声変動**: A112・A118・A137〜A141・A144・A151・A155、`FAME_BONUS` の拡張（A111・A112・A130・A137〜A142）、所属の種類 6（A140・135）、`PowerMod` の源（整備場・お守り（強）） | I-42 | I-44a・I-44b と並列（`PowerMod`・`FameModifiers`） |
| I-45 | **帰還**: 状態 54・55、52 の整備場の処理、帰還整備、A101・A108・A125・A111・A148・A149、お守り 2 枚の移動と獲得時（同時）、通知 `dockUprighted`・`amuletFlipped` | I-43、I-44a〜c と一部（A148 の記録）が重なるので I-44 の後が望ましい | — |
| I-46 | **セットアップ・オプション・終了・同点**: `GameSetup`（ABYSS・コスト 10・選び方 2 通り・Unknown II／III）、オプション 103〜105、終了条件（コスト 10）、`aux` の符号化、`end_reason`、統計 38〜40、`tie_breaker_description`、進行度。**これを `main` に入れた時点で、2〜4 人・2 人（AI）の ABYSS が選べる** | I-44a〜c・I-45・**022 の UI** | — |
| I-47 | **5〜6 人**: `SUPPORTED_PLAYER_COUNTS = [3, 4, 5, 6]`、お守り（強）のセットアップ・オプション 106・（弱）が（強）の左隣・ゾンビ・5〜6 人の通し | I-46 | — |
| I-48 | **テスト・文書**: `AbyssPlaythroughTest`（§14-1）、裁定の対応表（ABYSS の節）、ルール概要（`docs/publishing/rules-summary.md`）、チュートリアルは変えない。**実装済み（I-48。§14-3）** | I-47 | — |
| I-49 | **`gameinfos.jsonc` の `players` を `[2, 3, 4, 5, 6]` に**、`gameoptions.jsonc` に 103〜106 を定義、`GameSetup::$abyssOptionsDefined` の既定を true に。作者が Studio で確認（§12-2・§12-3）。**実装済み**（§12-3） | I-48 | — |
| I-50 | **付加カードの整備時・除外時（No.15）と A123 の候補（No.25）**（§6-5d）。**実装済み**（§6-5e。#151） | I-49 | I-51・I-52 と並列可（同上の注意） |
| I-51 | **獲得したときの自分の効果の順を本人が選ぶ**（No.30 (a)。§6-5d）。**実装済み**（§6-5f。#152） | I-49 | I-50・I-52 と並列可（`DisposeEffects`・`Game.js` の別の所を触る。マージの前にリベースして通しのテストを流し直す） |
| I-52 | **効果による獲得の候補に Unknown を含める**（No.33・Q559。§6-5d）。エンジンと画面。**実装済み**（§6-5g。#153） | I-49 | I-50・I-51 と並列可（同上） |
| I-53 | **`suggest_player_number` を 4 にする**（No.12・51。§12-2）。**実装済み**（#150） | I-49 | — |

並列: I-44a・I-44b・I-44c は I-43（c は I-42）の後に、触るファイルが分かれる（ドロー時／探査・獲得／探査力・名声）ので並列にできる。I-44a と I-44b は `AiEffectPolicy`・`EffectRunner` を共用するので、`EffectRunner` の形（I-43）を先に固める。**いちばん重い所**: I-43（`EffectRunner`・状態 27。多重アクティブの `_private`・再読み込み・入れ子）と I-45（帰還: R9・順の選択・縦横・シャッフル後・2 枚のお守り）。**危ない所**: I-44a の `DrawResolver`（1,236 行）への挿入（`switch` の待ちと、優先度 5 に A152 の行）と、I-41 の `EXPLORE_COSTS` の 9 か所の置き換え（STANDARD のゲームを壊さないことの確認）。

委託の単位: I-43・I-45 は大きいので、(a) 土台と `CARD_DISPOSE` (b) 状態 27 の選択と通知、(a) 帰還時・帰還整備 (b) 縦横・シャッフル後・お守り 2 枚、に分けてよい。022 の UI のタスクとのつながり（どの PR の後に画面が要るか）は **022 が決める**（§15-3 の入れ方の前提だけを書く）。

#### 15-3. `main` への入れ方

| 案 | 内容 | 長所 | 短所 |
| --- | --- | --- | --- |
| **M-1（推す）1 PR ずつ `main`。ABYSS は I-46 まで選べない** | I-40〜I-45 は、ABYSS のカードが**どこからも使われない**（オプション 103 がない・`abyss` が false）状態で `main` に入れる。テストは `Game` にオプション値を注入して ABYSS を有効にする。I-46 は **022 の UI が `main` に入った後**。I-47（5〜6 人）は `players` を広げる I-49 まで作れない | 統合用のブランチが要らない。途中の PR が Studio の 2〜4 人の STANDARD のゲームを壊さない。`dbmodel.sql` も変わらない。020 と同じ進め方 | I-46 が 022 に依存する（画面がないと ABYSS が選べても遊べない）。I-40〜I-45 の間、新しいコードが本番にあるが通らない |
| M-2 統合用のブランチ | 5A と同じ | まとめて Studio で確認できる | 長命のブランチの衝突。CLAUDE.md で終わった方式（今後のタスクは `origin/main` から） |
| M-3 ABYSS の効果を 1 枚ずつ `main` に | カードごとの PR | 小さい | 56 枚で PR が多すぎる。カードの組み合わせ（整備中の効果の相互作用）が段階的にしか試せない |

【提案】M-1。**途中の PR を `main` に入れても、いまの 2〜4 人の STANDARD のゲームを壊さない**ための決まり:

1. I-40: ABYSS のカードは `set = abyss` で、`CardDefinitions::byCost()` などの既定が STANDARD（`set` の引数の既定）。`GameSetup` は ABYSS を選ばない。
2. I-41・I-42: 整備場・お守りの複数枚化・`exploreCosts()` は、既存のデータ（古いグローバル値）で 5A と同じ結果になること（既存のテストが全部通る）。
3. I-43〜I-45: 状態 25〜27・54・55 は、`abyss` が true のときだけ遷移する（`ExploreTurnEnd` の新しい遷移 `abyss` は、5A のゲームでは通らない）。
4. I-46 の前に `gameoptions.jsonc` を変えない（オプション 103〜106 は I-46 で出す）。
5. I-49 の前に `gameinfos.jsonc` の `players` を変えない（5〜6 人のテーブルは作れない）。
6. 各 PR の前に `npm run lint`・`npm run test:integration`。I-41 の後は、**5A・5B の通し（`TwoPlayerPlaythroughTest`・3〜4 人の通し）が変わらず通る**ことを毎回確かめる。

### 16. 022（UI）への引き渡し

画面が必要とする `gamedatas`・通知・状態の `args` を 1 つの表にまとめる。名前と形はこの仕様書で**固定**する（追加・削除は 021 を直す）。画面の作り・語・見た目は 022 が決める。

| 区分 | 名前 | 形 | いつ | 画面の用途 |
| --- | --- | --- | --- | --- |
| `gamedatas` | `players[id].dock` | `[{card: {id, cardNo, art}, sideways: bool, order: int}]`（`order` 昇順 = 左から） | 常に | 整備場の表示（縦・横）。全員に公開 |
| | `players[id].dockCount` | int | 常に | カウンター。A113・A116・A118 の整備場の枚数 |
| | `options` | `{abyss, cost10, cardSelection, strongCharmSide}`（bool・bool・1\|2・1\|2） | 常に | ABYSS の有無の分岐・コスト 10 の段・（強）のお守りの面 |
| | `piles`・`rows` | 5A の形（探査コスト → 山札の枚数・列のカード）に**キー 10 が増える**（`cost10` のとき） | 常に | コスト 10 の段（探査山札と列） |
| | `charm` | 5A のまま（（弱）。または 1 枚だけのとき） | 常に | |
| | `charmStrong` | `{card: {id, cardNo, art}, holder: playerId}` か `null` | 5〜6 人 | （強）のお守りの表示 |
| | `unknown` | 5A のまま（使う Unknown。156・A153・A154 のどれか） | 常に | |
| | `void` | 5A のまま（`[{id, cardNo, art, by}]`。除外場から外れたら要素が消える） | 常に | 除外場 |
| | `exploreSuppressed` | `[{player: id, by: id}]` | 探査フェイズ | 止められた人の表示（A135・A152） |
| | `cardInfo[typeId]` | 5A の項目に `set`・`returnDock`（bool）・`effects[].dockedInner`・`effects[].optional`・`amuletStrength`（`strong`\|`weak`\|null）・`amuletBack`（相手の面の `typeId`）。ABYSS の typeId（1001〜1056）が増える | 常に | カード面の効果の表示・帰還整備のバッジ・お守りの強弱 |
| | `finalDecks`・`finalSummaries` | `finalDecks` に整備場のカード（`zone: 'dock'` の印）、`finalSummaries.symbols` に `abyss` | 終了時 | 最終デッキの公開・同点の表示 |
| 状態の `args` | 28 `PrepChoiceLateMulti` | 公開: `revealedChoices`・`waiting`。`_private: {canDraw: bool}`（後選びの人だけ） | 後選びの人（2 人以上） | ドロー／ストップの後選び（23 の画面の流用） |
| | 25 `PrepSwitchChoice` | `_private: {canSwitch: bool, source: 発動元のカードの券面, myDecision}`・公開 `targets`・`decided`（裏向きのカードの券面は載せない。§6-2c）（切り替えられる人だけ） | ストップした人（A136） | 「ドローに変える？」の確認 |
| | 26 `DrawSwitchChoice` | 同上（`source` は A120） | ストップした人（A120） | 同上 |
| | 27 `EffectChoice` | `_private: {type: 'pick'\|'assign'\|'order'\|'confirm', source: {id, cardNo}, candidates: [{id, cardNo, art, zone}], min, max, dests: ['dock'\|'banish'\|'deckTop'\|'deckBottom'…], items, optional: bool, prompt}`（`items` は `order` のとき、`prompt` は文言のキー） | 選ぶ人（多重アクティブ） | カードを選ぶ・各カードの行き先を選ぶ・効果の順・する／しない |
| | 54 `ReturnStart`・55 `ReturnLate`・40 の探査開始時 | GAME 状態。画面は通知で更新する | | |
| 変更（§6-5d。I-50〜I-52） | 27 `EffectChoice` の `order` の `items` | 獲得したカード自身（獲得時の効果）・A107・A145 の行が入る（働くものが 2 つ以上のとき。2 つか 3 つ） | 獲得したとき（人だけ） | 獲得時の自分の効果の順を選ぶ（既存の `order` の画面を流用） |
| | 27 の `pick`（効果による獲得） | `candidates` に、条件を満たす Unknown（未確認帯域のカード）が入る | 136・A109・A114・A145 | 候補の Unknown を押して選べる（136 の選択の状態にも入る） |
| | 27 の `pick`（A123） | `candidates` に、準備場にある A123 自身が入る | A123 のドロー時 | 整備場が空でも聞く |
| 通知 | `cardDocked`・`dockTurned`・`dockMoved`・`dockUprighted`・`cardLeftVoid`・`stopSwitched`・`amuletFlipped`・`exploreStartEffect` | §13-3 | | 整備場のアニメーション・ログ |
| | `amuletMoved`（`strong` が増える）・`cardsRemoved`（`from`）・`cardAcquired`（`to`）・`cardsGatheredToDecks`（`fromDock`）・`countersUpdate`（`dockCount`）・`effectSuppressed`（`source`） | 既存に追加 | | |
| 画面で使う判定 | カード別の「選択の有無・任意」 | §9 の表の「選択」の列と `cardInfo.effects[].optional` | | 効果文のハイライト・ボタン |

#### 16-2. 022 の要求（R-01〜R-19）との対応

022 §13 は、021 と並行して書かれ、画面が必要とする情報を名前を決めずに挙げている。021 の名前との対応を次にまとめる（メインエージェントが 2 本を読み比べて足した。**名前と形は §16 の表が正**）。

| 022 の要求 | 021 での名前・場所 | 備考 |
| --- | --- | --- |
| R-01 設定済みの値（ABYSS・コスト 10・コストの一覧・Unknown の種別） | `options.abyss`・`options.cost10`、`piles`・`rows` のキー（コストの一覧）、`unknown`（使うカード） | オプションの値でなく、`setupNewGame` が決めた値を返す（§12-1 の判定） |
| R-02 整備場（整備した順・向き） | `players[id].dock`（`order` の昇順 = 左から。`sideways`） | AI のぶんも同じ |
| R-03 整備の通知 | `cardDocked`（`cards` は配列。帰還整備はまとめて 1 通知にする）・`from` | — |
| R-04 帰還フェイズの通知の順 | `cardDocked`（帰還整備）→ `amuletMoved` → `cardsGatheredToDecks`（`fromDock`）→ `dockUprighted`（§6-7） | 帰還整備のカードは「整備場へ動く」と「向きが変わる」の 2 つで、2 回は動かない |
| R-05 向きを変える・除外場から整備場へ | `dockTurned`・`cardLeftVoid`、`cardsRemoved` の `from` | — |
| R-06 お守りの一覧と（強）の保持者 | `charm`（5A のまま。（弱））と `charmStrong`（`{card, holder}` か `null`） | 一覧の形にはしない（5A の `charm` を変えないため）。画面は 2 つを読む |
| R-07 お守りを裏返す | `amuletFlipped` | — |
| R-08 準備場の値が整備中の効果を含むこと・整備場の枚数 | 5A の `rigCards` と `outputNow` は、同じ計算（§6-3。整備場・お守りを源に含む）から出す。枚数は `players[id].dockCount` と `countersUpdate` の `dockCount` | — |
| R-09 `cardInfo` の追加 | `set`・`returnDock`・`effects[].dockedInner`・`effects[].optional`・`amuletStrength`・`amuletBack` | `face`・`words` は 022 の `FaceCells`（I-60）。**これらの項目と ABYSS の 56 種は、ABYSS を使うゲームのときだけ返す**（使わないゲームの `cardInfo` は 5A のまま。022 の I-62 で実装） |
| R-10 選択の状態の引数 | 状態 27 の `_private`（`type`・`source`・`candidates[].zone`・`min`・`max`・`dests`・`optional`） | 本人にだけ渡す |
| R-11 山札の上を 1 枚ずつ聞く | 状態 27 の `assign`（候補と行き先をまとめて渡す） | 1 枚ずつ聞くのは画面の中の進め方で、送るのは 1 回（022 U-09） |
| R-12 A110（山札の上をいつでも見てよい） | §9-2 の A110（本人にだけ山札の上を渡す。`deckLooked` と同じ秘密の扱い） | 見せ方は 022 |
| R-13 発動元のカード ID | `source_card_id`（§13-3） | — |
| R-14 同点処理の内訳・最終のカード一覧 | `finalSummaries.symbols.abyss`、`finalDecks`（整備場のカードに `zone: 'dock'`） | — |
| R-15 終了の理由 | `gameEndTriggered` の `reason` にコスト 10 の値を足す（§6-8・§13-4） | 5A の `unknown`・`pile8` は変えない |
| R-16 効果の順の選択 | 状態 27 の `order`（`items`） | 順を選ばなくてよいときは状態に入らない（未確定 No.1） |
| R-17 ストップ→ドロー・任意の帰還整備 | 状態 25・26 の `_private`、A128 の帰還整備は状態 27 | — |
| R-18 5〜6 人の `playerOrder`・`players` | I-47・I-49 | — |
| R-19 準備中の効果の待ちの表示 | 状態 23・25 の引数の `source` | — |

**画面の部品との対応**（022 §8）: 022 の `StopSwitchChoice` は状態 25・26、`RigCardChoice` は状態 27 の `pick`、`TopCardsChoice` は `assign`、`EffectOrderChoice` は `order`、「する／しない」は `confirm`。

**タスクのつながり**: 022 の I-60（スプライト）・I-62（カード面の文字）は 021 の I-40（取り込み）の後。I-64（整備場）は I-42、I-66（強弱のお守り）は I-41、I-67・I-68（新しい選択）は I-43 の形が決まった後（fixture で先行できる）。021 の I-46（オプションを出す）は、022 の I-60〜I-68 が `main` に入った後。

### 17. ほかの仕様書で見つけた誤り・不足

この仕様書では直さない（016・017・018・020 は変えない）。

| 場所 | 内容 |
| --- | --- |
| 018 §8-4（符号付き 32 ビットに収まるか 021 で確かめる【未確認】） | **収まらない**。5A の `aux` は 10 進の 2 桁ずつ（上限 99）で、Unknown の 1 桁を含め約 2 億まで。深淵の 2 桁を足すと 10 桁を超え、符号付き 32 ビットの上限（2,147,483,647）を超える。§6-8 の 2 進の符号化に変える。`FinalScorerTest::testAuxFitsInSigned32BitAndCapsCounts` も更新 |
| 018 §6-3（順列の上限 720 を ABYSS で超えるか 021 で確かめる。N-6） | **超えない**。優先度 4 の探査力変動を持つカードは、STANDARD の 121・147 と ABYSS の A144 の 3 枚だけ（`cards_v2.csv` の `p` を数えた。BLUR・CREW & DUAL は対象外）。順列は 3! = 6 通り以下 |
| 018 §2-3 S-6（`amuletHolders(): list<int>`） | `CardRepository::amuletHolders()` はあるが、`ReturnPhase::moveCharmStep`・`BoardView`・`GameSetup`・`ExploreOutputCalculator`・`FameTotals` が 1 枚の前提を持ち、`ReturnPhase` は `CardKey::WardCharm` を直書きしている（§2-2）。S-6 の接ぎ目は半分しか使えない |
| 018 §2-3 S-2・S-3 | 優先度の表は `DrawPriorities`（ドロー時専用）。`ExploreStartEffects::resolve()` に引数がない。帰還時・探査開始時の「優先度→処理」の表は 5A にはない（§6-6） |
| 018 §11-4 | 25〜29・54〜59 の予約の範囲に収まる（25・26・27・54・55 を使う）。矛盾なし |
| 016 §4-2・§3-7 | 「帰還整備のカードは直接縦向きに置いてよい（山札に混ざらない）」は、同じ帰還の山札の作り直しで縦のカードを混ぜる決まりと合わせると、実装では**横で置いて山札の作り直しの後に縦にする**必要がある（直接縦で置くと、そのラウンドの混ぜに入ってしまう）。文は正しいが、「結果が同じ」は混ぜから外す処理が前提 |
| 016 §6-2 / 020 §9（`AiEffectPolicy::count()`） | 020 §9 は `AiEffectPolicy::count()` が 0 を返すと書くが、実装（5B の I-33）のインターフェースに `count()` はない（`deckExclusion()` で 0 枚を返す）。§11-2 で `disposeCount()` を足す |
| 020 §9（整備場の「いちばん左」） | ABYSS の 56 種に、AI が整備場から強制で選ぶ場面はない（§9-1）。「いちばん左」の規則は BLUR・CREW & DUAL のカード用に備えるだけ |
| 015 §6.2 | 021 の説明の「52 枚」は、探査カードの数。ABYSS は 56 種（探査カード 52・Unknown 2・お守り 2。017 §6） |
| `src/dbmodel.sql`・`Data/PlayerValues.php`・`Game.php`（5A） | `player` に `ALTER TABLE ... ADD` で 4 列（`prep_finished`・`prep_choice`・`is_halved`・`explore_output`）を足し、`player` を直接 SQL で読み書きしている【実測】（`src/modules/php` を、`player` を読み書きする SQL で検索して 9 か所: `Game.php` 3、`PlayerValues.php` 6）。公式のページは、`player` を含む内部のテーブルについて「スキーマを変えてはならない」「直接問い合わせない」と書く【確認】。列の追加がこれに当たるかは書かれていない【未確認】（§1-2）。5C は足さない。直すかどうかは未確定 No.14 |
| 016 §3-9 の枚数 | ABYSS の探査カードの数（2: 13、4: 8、6: 8、8: 7、10: 16）は `cards_v2.csv` と一致【実測】 |

## エッジケース

| # | 状況 | 挙動 |
| --- | --- | --- |
| E-1 | 帰還整備のカードが準備失敗で横向き | 整備しない。帰還時も出ない（Q081） |
| E-2 | A128 が整備場にあるラウンドの帰還整備 | 準備場の効果はすべて任意。帰還整備も本人が選ぶ（Q343）。AI は任意を使わないので整備しない |
| E-3 | 同じ帰還で A101（[地球]を好きな枚数整備）と A108（表向き 1 枚整備）が準備場にある | 同じ優先度 2。解決前に準備場を離れたカードの効果は出ない（Q374）。順は本人（No.1）。AI は A101 が 0 枚、A108 が最後に準備したカード |
| E-4 | A133 で 5 枚除外し、そのうち A109 がある | A109 の除外時がすぐ出る（コスト 6 以下を獲得して山札の上）。除外した数だけ除外場から整備する（Q384: いま除外したカードも選べる） |
| E-5 | A145（整備中(獲得時)）で Unknown を獲得 | 出る（Q353）。獲得したカードより 2 以上低いコストをもう 1 枚。1 ラウンドに 1 回 |
| E-6 | 探査山札の上（コスト 10）を探査して獲得 | 獲得時を解決。コスト 10 の山札が尽きれば終了条件（探査でも補充でも） |
| E-7 | コスト 10 を入れず ABYSS を入れた 3〜4 人・2 人で A130 | 深淵の効果は空振り（[ラニアケア]のコスト -2・名声は効く）。同点の [#2] は全員 0 |
| E-8 | 5〜6 人で出力が同じ人が（強）と（弱）の境にいる | 探査手番が遅い人が先にお守り（強）（016 E-10） |
| E-9 | 5〜6 人で（強）を受け取った人が A111 で裏返す | 裏返した面の獲得時がまだなら出す。同時に解決した（弱）の人の獲得時と干渉しない |
| E-10 | A120 を持つ人が 1 人だけでドロー | 出ない（Q399）。準備失敗になる |
| E-11 | A120 と A136 の両方を持つ人 | A136（準備中）が先（ドロー時の解決の前）。変えるのは 1 回（ドローに変えた人はもうストップしていない） |
| E-12 | 132（ストップしか選べない）の人 | A136・A120 で変えられない（Q404）。前にストップした人（準備終了）も変えられない（Q405） |
| E-13 | A152 と 140・153 が同じドロー | 優先度 5 の R2 の順。先の方が後の方を止める。A152 は自分の行を止めない |
| E-14 | A135 と A152（探査中）が別の人にある | A135 が探査開始時に先に止める。A135 に止められた人の A152 の探査中の半分は働かない（§6-4） |
| E-15 | A148 が A125 で整備された | 帰還時の効果は準備場にあるときだけ。整備したら出ない（Q436）。整備しなければ出る |
| E-16 | 山札が 3 枚未満で A131・A147・A104 | あるだけ（001 E14 と同じ） |
| E-17 | A123 で整備場のカードを準備したとき、そのドロー時 | 出ない（ドローを選んで準備したのではない。016 §3-2） |
| E-17b | A123 のドロー時で、準備場の A123 自身を選ぶ（§6-5d） | A123 を整備し、すぐ準備場の最後に置く。準備したカードのドロー時は出ない。整備時があれば整備のときに出る。整備場にほかのカードがなくても使える |
| E-18 | 2 人（AI）で ABYSS・コスト 10 | 3 席の列。Unknown は無印か II。AI の整備場は公開（§11） |
| E-19 | 最終ラウンドの帰還 | 帰還整備・縦横・お守りの移動を通常どおり。整備場はデッキとして名声に数える（Q312） |
| E-20 | 古い形のグローバル値のテーブル（STANDARD） | 新しいコードが既定値で読み、遷移も 5A のまま |
| E-21 | ゾンビが状態 27 で選ぶ | 何も選ばない（0 枚・動かさない・しない）。帰還整備は通常どおり（A128 でなければ） |

## 未確定事項

作者への質問を重要度の順に並べる。**暫定案は、作者が回答するまでこの仕様書が採用する案**で、理由と根拠の場所を付ける。016・017・015 で作者がすでに答えたことは質問にしていない。暫定案を付けられなかった項目はない。

| No. | 質問 | 暫定案と理由（根拠の場所） | 回答 |
| --- | --- | --- | --- |
| 1 | **（高）帰還時・整備時などの、同じ優先度の自分の効果の順を、本人に選ばせるか自動か**（016 No.11 が答えたのは探査力変動の自動だけ）。帰還フェイズの優先度 2 では、帰還整備・A101・A108・A125 の順で結果が変わる（解決前に離れたカードの効果は出ない。Q374・Q436） | **動かす効果が 2 つ以上あるときだけ、本人に順を選ばせる**（状態 27 の `order`）。結果が変わらない組・AI は自動（AI は 020 の決まり）。理由: 016 §7 の【提案】のとおり。「持ち主にやらせない」の趣旨（No.11）は探査力の最大化の話で、帰還の順は自動で最適が決まらない（どれを先にするかが選択）。代案: 帰還整備を最後・ほかは準備した順の自動。確認できる場所: 016 §7・No.11、Q084・Q374・Q431・Q436 | 指摘なし（2026-12-14）。暫定案で進める |
| 2 | **（高）A120・A136（ストップ→ドロー）の切り替えの位置・人数・順**。A120 の優先度 3 で切り替えたカードのドロー時を、どの位置で解決するか。切り替えで 1 人だけのドローが 2 人以上になる場合の扱い。A136 と A120 が重なる場合 | A136 は準備選択の開示の後・ドロー時の解決の前に判定（状態 25）。A120 は優先度 3 のカーソルで判定（状態 26）。切り替えたカードの行は借りた効果（R8）と同じ（優先度が現在以上ならその場、小さければその優先度まで待つ）。1 人だけのドロー（切り替え前の人数）では出ない（Q399）。理由: Q404・Q405・Q399 が結果を決めるが、手順は書かれていない。確認できる場所: 016 R8・§3-5、Q399・Q404・Q405 | 指摘なし（2026-12-14）。暫定案で進める |
| 3 | **（高）抑止の効果（A152・A135・A151）が働く条件と相互の抑止**。(a) A152 の「他の人のドロー時は発動しない」は持ち主がドローしなくても働くか。(b) A135・A152 の探査中の抑止を、探査開始時の処理の後の前処理で一括に確定してよいか。(c) A152 が 2 人にあるとき（相互）の扱い | (a) **働く**（Q471・Q407 は持ち主のドローを条件にしていない）。(b) **前処理で一括**（探査中の効果は手番の初めに解決するので、手番の前後で変わらない Q074 に合わせる）。(c) **R2 の順で先に解決した方が後を止める**（R5・Q141 の考え方）。理由: 資料に明記なし。確認できる場所: 016 R2・R5・R6、Q074・Q141・Q351・Q407・Q471 | (a)(b) は指摘なし（2026-12-14）。暫定案で進める。**(c) は起こらない**（初期カード以外は 1 枚ずつ）。作者の回答（2026-12-14）:「c。初期カード以外オールユニークカードって何度も言ってるよね？同じカードを複数人が持ってることなんてあり得ないんだから、そんなqa自体が不要」 |
| 4 | 優先度 1 の帰還時（A111・A148）が「準備場にあるか」を見る時点。シャッフル後の効果は、シャッフルで準備場が空になった後に解決する | **順 1（優先度 5〜2 の帰還時・帰還整備）が終わった時点の準備場**で記録する。A148 は記録されたカードをシャッフルの後に山札の上へ。理由: Q436（優先度 1 の効果は、先に整備したカードでは出ない）。確認できる場所: 016 §3-7・R9、Q436 | 指摘なし（2026-12-14）。暫定案で進める |
| 5 | A137〜A139・A141 の「最大 N 枚」で、該当が上限より多いとき誰が選ぶか。A141 の「[探査力変動]を持つカード」に自分自身を含むか | **自動**（探査出力が最大になる組）。A141 は**自分自身を含む**。理由: 016 No.11「BGA では複雑な処理を持ち主にやらせない」。017 U-19 の暫定案「本人が選ぶ」を、その回答の趣旨で変えたい。確認できる場所: 016 No.11、017 U-19、Q079・Q409 | 指摘なし（2026-12-14）。暫定案で進める |
| 6 | AI の ABYSS の強制の選択: A104・A115（2 択）・A147（4 択）・A105・A122（山札から 1 枚）の動き、A109・A114・A145 の `AI-FREE` | A104・A115 は**上に戻す**、A147 は**見た順のまま全部上に戻す**、A105 は山札の上から最初の[地球]、A122 は山札の一番上、A109・A114・A145 は 5B の `AI-FREE`（条件に合う最も高い段の列のいちばん右、なければ山札の上）。理由: 020 の暫定案（105・110・152 は「動かさない」）と同じ読み。020 No.1・No.7 は「指摘なし」。作者の希望「シミュレータが最適と思う挙動」（015 No.18）は 020 I-37 の差し替えで入れられる。確認できる場所: 020 §4-3・No.1・No.7、016 §6-2 | 指摘なし（2026-12-14）。暫定案で進める（020 No.1 と同じ扱い） |
| 7 | AI が整備場に A128（準備場の効果がすべて任意）を持つとき、AI の帰還整備は | **整備しない**（任意の効果は使わない。016 §6-2・Q343）。理由: 文面の機械的な適用。確認できる場所: 016 §3-10・§6-2、Q343 | 指摘なし（2026-12-14）。暫定案で進める |
| 8 | 山札を見る効果（A105・A122・A146）で、対象が 0 枚（[地球]が山札にない、選ばない）でもシャッフルするか | **する**（山札を見たらシャッフルする。016 §2-2）。見ない効果（A131）はしない。確認できる場所: 016 §2-2、017 §6.2 | 指摘なし（2026-12-14）。暫定案で進める |
| 9 | A121「[コスト]+1」の対象 | **自分の探査のコストが +1**（デメリット。A126 の -1 と対）。確認できる場所: 017 §6.2、`cards_v2.csv` の e1。Q468 は A121 を指すが宇宙海賊連合の裁定で A121 の読みは決まらない | 指摘なし（2026-12-14）。暫定案で進める |
| 10 | オプションの既定値と見せ方: 104（コスト 10）の既定、103 の `level` | 104 は **Yes**、103 は **`level: major`**（ゲームの内容が大きく変わるため）。理由: ABYSS の核がコスト 10。公式: `major` はゲームに 1 つ・上部の専用の見せ方で、「ゲームプレイに大きく影響する」ものに使う。実機で見え方を確かめて `base` に戻してよい。確認できる場所: 公式 table-options、015 §2 | 指摘なし（2026-12-14）。暫定案で進める |
| 11 | 統計の新しい ID（player 38〜40）と `end_reason` の値 3 の承認（公開後は変えない） | **承認**。理由: 人数・拡張の違いを残せる。不要なら I-46 から外す。確認できる場所: 020 No.13、公式 game-statistics | 指摘なし（2026-12-14）。暫定案で進める |
| 12 | `suggest_player_number`（現状 3）を 5〜6 人を足した後も 3 のままでよいか。Studio での 5・6 人のテーブル作成と Elo の確認（作者の作業） | **3 のまま**。理由: 公式は人数 1 つか null。ABYSS の既定が STANDARD のみなので 3 が自然。`players` の説明が公式にない【未確認】。確認できる場所: 公式 game-meta-information、020 No.11 | **4 にする、で確定**。作者の質問（2026-12-14）:「推奨人数って表示必要なん？4人とか」。公式の説明と 3 つの案（なし・3・4）を示した後の、作者の回答（2026-12-14）:「推奨人数は4人」。§12-2・I-53 |
| 13 | A152 の 2 段目（整備中(探査中)）の優先度が 5（コミット済み）か 2（revision の作業ツリー）か | **5**（017 U-21 のとおり。回答待ち）。確認できる場所: 017 U-21 | 指摘なし（2026-12-14）。暫定案で進める（017 U-21 と同じ） |
| 14 | **（高。5A からある点。メインエージェントが 021 の確認で足した）`player` テーブルの追加列と直接の SQL を、公式のページの決まりに合わせて直すか**。公式は内部のテーブル（`player` を含む）について「スキーマを変えてはならない」「ゲームのコードから直接問い合わせない」と書く。列の追加が当たるかは書かれていないが、5A は 4 列を足し、9 か所で `player` を直接読み書きしている（§1-2・§17） | **直す**。準備の値 4 つを、5B で作った `playerextra`（同じ 4 列をすでに持つ）に人のぶんも持たせ、`player` への `ALTER` をやめる。`player` を直接読む SQL（席順・得点・色）は、フレームワークの API に替える。**I-41 の次に、独立のタスク I-41b として行う**（挙動は変えない。通しのテストで確かめる）。理由: BGA の審査で指摘されうる点を先に除く（この移行の目的の 1 つ）。変更は `PlayerValues`・`AiRepository`・`dbmodel.sql`・`Game.php` の数か所に収まる【見積り】。注意: `dbmodel.sql` が変わるので、**直す前に作られた進行中のテーブルは続けられなくなる**（`playerextra` に人の行がない）。作者の回答（2026-12-12「今の状態使わない」）の範囲と考えるが、嫌なら直さない・`upgradeTableDb` で移す、を選べる。確認できる場所: 公式 game-database-model（§1-2）、020 §5-2・§12、`src/dbmodel.sql` | **直す、で確定**。作者の回答（2026-12-13）:「直して」。I-41 の次に I-41b として行う。進行中のテーブルが続けられなくなることは、質問のときに伝えてある |
| 15 | 何かの部品（146）の付加カードが、宿主と一緒に除外・整備されたとき、付加カードの除外時（A109）・整備時（A114）は出るか（I-43a で分かった。裁定が見つからない） | **出さない**（出来事を積むのは宿主だけ）。理由: 裁定がない。Q362・Q479 は帰還整備で付加カードを別々の 1 枚にする話で、除外時・整備時には触れていない。確認できる場所: `Flow/CardRemoval`・`Flow/DockService`、017 §9 | **出る、で確定**。作者の回答（2026-12-14）:「出る。付加カードは常に一体。カード1枚に対して効果処理してるのと同じ扱いになるから、整備時・除外時効果も発動する」。§6-5d・I-50 で直す |
| 16 | 効果（A109・A114 など）で探査山札の上を獲得した結果、最も遠い探査山札（コスト 8、コスト 10 を入れたら 10）が尽きたとき、終了条件を満たすか（I-43a で分かった。E-6 は探査と補充だけを書く） | **満たさない**（5A の 136 の無料の獲得と同じ扱い。尽きたことは、次の探査か補充のときに判定される）。理由: 5A の実装に合わせた。ふつうは、条件（コスト 6 以下・4 以下）に最も遠い山札は入らないが、コストを下げる効果があると入りうる。確認できる場所: `Flow/DisposeEffects`、016 §3-8 | 指摘なし（2026-12-14）。暫定案で進める |
| 17 | 「[探査力変動]を持つカード」（A141 の対象、名声変動で発動条件を数える A137・A141、鉱石ミキサー 121・147 の「探査力変動を持つ／持たない」の判定）に、**整備中(探査力変動) を持つカード**（A112・A118・A137〜A141・A151 など）を含めるか（I-44c で分かった。裁定が見つからない） | **含める**（発動条件の印を持つ、と読む）。影響: 準備場にあるこれらのカードは、121 の「探査力を 0 にして探査力変動を無効にする」の扱いと、147 の「探査力変動を持たないカード」の対象外になる（STANDARD のカードだけのゲームでは起きない）。確認できる場所: `Flow/PowerMod`、016 §3-2、017 §6.2 | 指摘なし（2026-12-14）。暫定案で進める |
| 18 | 山札から整備してシャッフルする効果（A105・A122・A146）で、整備したカードに整備時の効果（A114）があるとき、整備時を先に解決してからシャッフルするか（I-44a1 で分かった。裁定が見つからない） | **整備してすぐシャッフルし、整備時はその後**（いまの実装）。A103・A131・A132 は、効果文の順のとおり整備時・除外時を先に解決する（R10）。確認できる場所: `Flow/DisposeEffects`、016 §3-3 の R10 | 指摘なし（2026-12-14）。暫定案で進める |
| 19 | A146（デッキの 4 枚までを整備）の候補に、裏向きのカード（ストップしたときに引いた、まだ見ていないカード）を含めるか（I-44a1 で分かった） | **含める**（155 の「デッキの N 枚」の候補と同じ）。ただし、候補として本人に券面が見える。含めない案もある。確認できる場所: `Flow/DisposeEffects`、§5-2 | 指摘なし（2026-12-14）。暫定案で進める |
| 20 | A135 と A152（整備中(探査中)）が別の人にあるとき、R2 の順で A152 の持ち主が A135 の持ち主より前でも A135 が先に止めるか（I-44b1 で分かった。E-14・§6-4 の読み） | **A135 が先**（探査開始時のタイミングが探査中より前）。A135 に止められた人の A152 の探査中の半分は働かない。A135 の持ち主は、A152 の持ち主が先に解決する順でも A152 に止められない（A152 の持ち主の A152 が働かないため）。理由: E-14。確認できる場所: Q074・Q351・Q433、016 R5 | 指摘なし（2026-12-14）。暫定案で進める |
| 21 | A135 が 2 人にあるとき、先に解決した A135 が後の A135 を止めるか（I-44b1 で分かった。Q141 は 140・153 の例で、A135 の組はない） | **止める**（先の人だけが他の全員を止める。後の人は止められるので止めた人にならない）。理由: R5・Q141 の考え方を探査開始時に広げた。確認できる場所: Q141・Q074、016 R5 | **起こらない**（カードは 1 枚ずつ）。作者の回答（2026-12-14）:「同様にカードは一意なのでそんな状況ありえない」 |
| 22 | 探査中を止められた人の、**手番の初めの行動の選択を待つ状態 42 への入場**（I-44b1 で分かった。裁定が見つからない） | **止められた人は 42 に入らない**（行動が使えないので `usableOnExplore` が空。手番の初めの行動 113・115 は出ない）。理由: Q074 の「探査中が発動しない」に従う。確認できる場所: `States/ExploreTurnStart`・`Flow/ExplorePhase::usableOnExplore` | 指摘なし（2026-12-14）。暫定案で進める |
| 23 | **（I-44a2 で分かった）** A136・A120 でドローに変えるかを決める人に、ストップで引いた**裏向きのカードの券面を見せるか**。§16 は `_private.faceDown: {id, cardNo, art}` と書くが、裏向きのカードは本人にも見えないカード | **見せない**（見ずに決める。券面を載せない）。理由: 見せると、見て決められる。確認できる場所: §16 の状態 25・26 の行、007 N7（裏向きのカードの情報は誰にも送らない）、Q405 | 指摘なし（2026-12-14）。暫定案で進める |
| 24 | **（I-44a2 で分かった）** A117（「ドロー時を 2 回発動してよい」。優先度 2）の 2 回目を、いつ解決するか。引いたカードの優先度が 2 より大きい・小さいとき | **A117 を解決した時点で、引いたカードの行にもう 1 つ行を足す**（借りた効果と同じ R8: 優先度がいまのカーソル以上ならその場、小さければそこまで待つ）。理由: 資料に手順がない。確認できる場所: 016 R8、Q361・Q418・Q483 | 指摘なし（2026-12-14）。暫定案で進める |
| 25 | **（I-44a2 で分かった）** A123 のドロー時（このカードを任意整備：整備場の 1 枚を準備する）で、準備する 1 枚の候補に**整備した A123 自身を含めるか**。整備場にほかのカードがないときも使えるか | **含めない・ほかのカードがなければ使えない（聞かない）**。理由: 自分を整備して自分を準備するのは無意味なので。確認できる場所: 017 §6.2 の A123、Q331・Q375・Q420 | **含める、で確定**。作者の回答（2026-12-14）:「含める。今後、整備中(整備時)のカードが出たときに、自分自身を整備して準備し直すのに意味が出るため」。§6-5d・I-50 で直す |
| 26 | **（I-44a2 で分かった）** A129（引いたカードとこれを山札の下に置いてよい）で、**2 枚を山札の下に置く順**（どちらが一番下か） | **引いたカードの次に A129（A129 が一番下）**。理由: 裁定にない（山札の下は本人にも見えないのでゲームへの影響は小さい）。確認できる場所: Q400・Q403・Q419・Q483 | 指摘なし（2026-12-14）。暫定案で進める |
| 27 | **（I-44a2 で分かった）** 同じ人の同じ優先度の自分の効果の順（R3）を聞く範囲 | **優先度 2 の同時の組で、違うカードの行が 2 つ以上あるとき、人だけに聞く**。優先度 5・3 の同じ人の行は聞かず行の並び（引いたカード → 整備場）。理由: 優先度 5 の止める効果は順で結果が変わらず（自分のドロー時は止めない）、優先度 3 は同じ人が複数持つ組がない。確認できる場所: Q084・Q403、016 R3 | 指摘なし（2026-12-14）。暫定案で進める |
| 28 | A145 の「1 ラウンドに 1 回」を、いつ使い切ったことにするか（I-44b2 で分かった。Q353 は「この効果で獲得したカードでは、そのラウンドはもう発動しない」とだけ） | **実際にもう 1 枚を獲得したときに使い切る**。候補がなくて何もしなかったときは使い切らず、同じラウンドのあとの獲得で候補があれば使える。理由: 「1 回」は獲得する効果の回数と読む。確認できる場所: Q353・Q481、`Flow/DisposeEffects::beginAdditionalGain` | 指摘なし（2026-12-14）。暫定案で進める |
| 29 | A145 の効果は強制か（AI の動き）。§11 の表は A109・A114・A145 を「強制・`AI-FREE`」としているが、A145 を任意の効果（してよい）と読む余地がある（I-44b2 で分かった） | **強制**。人は候補があれば 1 枚を選ぶ。AI は `AI-FREE`（獲得したカードより 2 以上低いコストの最も高い段の列のいちばん右、なければ山札の上）で獲得する。理由: 効果文は「もう 1 枚も獲得」で「してよい」がない。任意なら AI は使わない。確認できる場所: §9 の A145・§11-1、Q353 | 指摘なし（2026-12-14）。暫定案で進める |
| 30 | 獲得したときの、自分の効果どうしの順。(a) 獲得したカード自身の獲得時の効果と、A107・A145 の順。(b) A107 と A145 の順（I-44b2 で分かった。R3・016 No.1 は帰還時の順だけを問うた） | (a) **獲得時が先、その後に反応**（Q472: 獲得時はすぐ解決する。§6-5 の (1)(2)(3)）。(b) **2 つあるときだけ本人が選ぶ**（既定は A107 → A145。AI・ゾンビは既定）。理由: 順で結果が変わりうる（A107 で整備しても A145 は獲得時のコストで比べるので変わらないが、入れ子の整備時・獲得時の順が変わる）。代案: 固定の順（A107 → A145）。確認できる場所: Q472・Q450、016 R3 | (a) **本人が選べる、で確定**。作者の回答（2026-12-14）:「選べる。整備中(...)は...側と同じ優先度ルールで解決すると規定してるので。獲得時も優先度ゲージに意味持たせてもいいけど。優先度ゲージ使われてる？」。(b) は指摘なし（2026-12-14）。暫定案で進める。§6-5d・I-51 で直す |
| 31 | A149・A156 の整備の候補に整備場のカードを入れるか。A156 で、整備場のカードに「整備」を選べるか。A156 で 2 枚を 1 枚ずつ整備・除外したときの、整備時・除外時の解決の順（I-44b2 で分かった。`card-effects.json` の A149・A156 は `include_dock: true`） | 整備の候補には**入れない**（Q521: 整備する効果は整備場のカードを選べない。§5-2）。A156 の整備場のカードは**除外だけ**選べる。回答は除外 → 整備の順に動かすので、整備時の効果が先・除外時の効果が後に解決する。理由: Q521。順は裁定なし。確認できる場所: Q521・Q463、§5-2 | 指摘なし（2026-12-14）。暫定案で進める |
| 32 | A107（探査中の反応）が反応する獲得の範囲（I-44b2 で分かった。§9 は「獲得したら」としか書かない） | 獲得した人の**探査手番の間**の、すべての獲得（探査・136 などの効果による獲得・A109/A114 で山札の上に置いた獲得・A145 で獲得したカード）。他の人の手番・準備フェイズ・帰還フェイズの獲得には反応しない。獲得のたびに聞く（A145 で獲得したカードにも）。理由: 探査中の効果は自分の探査手番に働く（Q074 の読み）。確認できる場所: Q386・Q472・Q549・Q620 | 指摘なし（2026-12-14）。暫定案で進める |
| 33 | A145 の「探査場のカード」にあたるもう 1 枚の候補に、未確認帯域のカード（Unknown・II・III）を含めるか（I-44b2 で分かった。Q353 は Unknown の獲得で発動すると書くが、もう 1 枚の対象は書かない） | **含めない**（探査列と探査山札の上だけ。136 の候補と同じ `freeCandidates`）。理由: 5A の無料の獲得の候補に合わせた。Unknown（コスト 10）が候補になりうるのは、コスト 12 以上（Unknown II・III）を獲得したときだけ。確認できる場所: Q353・Q437、`Flow/AcquirePhase::freeCandidates` | **含める、で確定**。作者の回答（2026-12-14）:「含める。栄光への地図などの効果でunknownの方が深淵よりコスト低くなってる可能性があるため」。§6-5d・I-52 で直す |
| 34 | 帰還整備・帰還時の行で、優先度の違う行を同じ順の選択に含めるか（I-45a で分かった）。ABYSS の帰還時は優先度 2 と 1 だけで、優先度 1 は記録するだけなので、優先度 2 の行だけを選択に含めた | **優先度 2 の行だけ**（A111・A148 は選択に含めない）。理由: 優先度の順は規則で決まる。確認できる場所: 016 §3-7・R9、Q436 | 指摘なし（2026-12-14）。暫定案で進める |
| 35 | A149 の帰還時（整備場の 3 枚まで「状態を変えない」）の選択を、同じ人の動かす行（帰還整備・A125 など）と「次に解決する行」の選択に含めるか。A149 は帰還整備のカードを選べるかが順で変わる（I-45a で分かった。Q452 は順に触れない） | **含める**（動かす行と一緒に残るとき、本人が順を選ぶ）。理由: 先に帰還整備すれば、この帰還フェイズに整備したカードも選べる。確認できる場所: Q452・Q084、§6-7b | 指摘なし（2026-12-14）。暫定案で進める |
| 36 | 何かの部品（146）の帰還整備の印を持つのが付加カードだけのとき、整備場に置くのは宿主と付加カードの 2 枚か（I-45a で分かった。Q362 は「横に置いたカードの帰還整備で 2 枚とも」） | **2 枚とも整備し、整備場では別々の 1 枚**（宿主・付加カードのどちらが印を持っても）。A128 の任意は宿主 1 組で 1 回聞く。理由: Q362・Q479。確認できる場所: Q362・Q479 | 指摘なし（2026-12-14）。暫定案で進める |
| 37 | 強弱 2 枚の獲得時（A156 と 158）を同時に解決するか（I-45b で分かった。016 No.15 は同時。158 は ACTIVE_PLAYER の状態 51、A156 は MULTIPLE_ACTIVE の状態 27 で、同時に待てない） | **強 → 弱の順に 1 つずつ**（A156 が先、158 が後）。互いに干渉しないので結果は同じ。待つ人の順が付くだけ。理由: 51 の型を変えない（STANDARD の遷移を守る）。同時にしたければ、158 を状態 27 の要求にする。確認できる場所: 016 No.15・§5、Q467 | 指摘なし（2026-12-14）。暫定案で進める |
| 38 | A111 の「お守りを獲得したら」の範囲（I-45b で分かった。Q432・Q515 は、獲得したお守りを裏返す例だけ） | **お守りを持っていれば獲得したとみなす**（同じ人が続けて持ったときも。Q592 が獲得時を出すのと同じ）。持っていない人は使えない。理由: Q592。確認できる場所: Q592・Q355・Q432 | 指摘なし（2026-12-14）。暫定案で進める |
| 39 | A111 で裏返した面の獲得時を出すか、すでに出した面へ裏返したとき（I-45b で分かった。Q432 は「出す」、Q515 は「裏返した後にもう一度は出ない」） | **この帰還フェイズにまだ出していない面なら出す**（面ごとに 1 回。50 で出した面は出し済み）。理由: Q432・Q515 のどちらにも合う。確認できる場所: Q432・Q515 | 指摘なし（2026-12-14）。暫定案で進める |
| 40 | シャッフルの後に山札の上に置くカードが同じ人に 2 枚以上あるとき、置く順の選択に 143（先駆者の道標）も含めるか。既定の順は（I-45b で分かった。Q359 は「好きな順」で、143 と A148 を分けない） | **含める**。既定の順（ゾンビ・AI）は 143 → A148（A148 が一番上）。理由: Q359 は帰還のシャッフルの後に山札の上に置く効果すべてに「好きな順」と書く。確認できる場所: Q359・Q084 | 指摘なし（2026-12-14）。暫定案で進める |
| 41 | `gameinfos.jsonc` の `tie_breaker_description` の「Virgo Cluster」を、§12-2 の「Virgo」に替えるか（I-46a で分かった。`terms.md` は文言を Virgo Cluster と決めている） | **Virgo Cluster のまま**。理由: `terms.md` が決定済み（018 N-8 の「Virgo」は `terms.csv` と食い違い、文言は `terms.csv` に従うと書かれている）。確認できる場所: `docs/publishing/terms.md`（おとめ座銀河団の行と 100 行目の注） | 指摘なし（2026-12-14）。暫定案で進める |
| 42 | 統計 38 `cards_docked` の数え方（I-46a で分かった。§13-4 は「整備したカードの数（帰還整備を含む）」だけ） | 通知 `cardDocked` の `cards` の枚数（付加カードも別の 1 枚）。整備場の中で最後尾へ動くだけのもの（`from` = `dock`）と、AI の席は数えない。確認できる場所: §13-4、`DockService::dock` | 指摘なし（2026-12-14）。暫定案で進める |
| 43 | 本物のフレームワークで、`gameoptions.jsonc` に定義していない番号のオプション（103〜105）を `tableOptions->get` で読むと、何が返るか・例外になるか・致命的エラーになるか（I-46b で分かった。公式のページに書かれていない） | **既定では読まない**（`GameSetup::$abyssOptionsDefined` = false。STANDARD だけ）。理由: I-46b は `gameoptions.jsonc` を変えず、`main` は Studio に同期されるので、読んだ瞬間に新規の卓の準備が落ちる危険を避ける。オプションを卓に出すタスクで、定義と同時に既定を true にする（その前に、Studio で挙動を確かめられるとよい。作者の作業）。確認できる場所: `Game::mjGameOptions`、§7-5。**追記（I-49）**: 103〜106 を `gameoptions.jsonc` に定義し、既定を true にした（§12-3）。この未確認の挙動に当たるのは、**定義が Studio に読み込まれる前に作られた卓**だけ（`mjOptionOrNull` の `\Throwable` の守りで STANDARD にする）。 | 指摘なし（2026-12-14）。暫定案で進める |
| 44 | 103 が 2（ABYSS）で 104（コスト 10）・105（選び方）の値が `null` のとき（`gameoptions.jsonc` の定義に不備がある場合だけ起きる。I-46b で分かった） | **104 は既定の Yes（コスト 10 あり）、105 は既定の「全部から」として扱う**。理由: §12-1 の表の既定がそうなっている。「コスト 10 なし」を既定にする案もあるが、ABYSS の核（016 §4-5）を外すので採らない。確認できる場所: `GameVariant::fromOptions`、§12-1 | 指摘なし（2026-12-14）。暫定案で進める |
| 45 | 切り替え（`GameSetup::$abyssOptionsDefined`）が false の間の、5〜6 人のゲームの 105（選び方）・106（（強）の面）（I-47 で分かった） | **読まず、既定（全部から・門出 A155）**。5〜6 人は人数で ABYSS・コスト 10 になる。理由: 未定義のオプション番号を本物のフレームワークで読んだときの挙動が未確認（No.43）。確認できる場所: `Game::mjGameOptions`、§8-5 | 指摘なし（2026-12-14）。暫定案で進める |
| 46 | 準備フェイズに獲得した ABYSS のカード（A133 など）が、山札の上・裏向きにある自分自身を源に山札の ID を付け替えたときの扱い（I-47 で分かった。上の「見つけて直した不具合」） | **源のカードの ID は付け替えない**。理由: 続きの効果が古い ID を指して止まるのを防ぐ。源は公開されたカードなので隠す意味がない。確認できる場所: `DisposeEffects::hideDeckIds`、§8-5 | 指摘なし（2026-12-14）。暫定案で進める |
| 47 | 探査場の安い山札（コスト 2〜8）が尽きた後、残りのカード（コスト 10・Unknown）のコストに誰の探査出力も届かない状態が続くと、ゲームが終わらない（I-48 の通しのテストで、無作為な操作が自分のデッキを 20 枚除外した局面で分かった。§14-3） | **ルールを変えず、何もしない**（ラウンドの上限などは足さない）。理由: ルールどおりの動きで、エンジンは止まっていない（ラウンドは進む）。実際のゲームでは、山札が尽きるほどカードを獲得した人のデッキは探査出力 10 に届く。届かなくなるのは、獲得したカードを自分で除外し続けた場合だけ。確認できる場所: `tests/Integration/AbyssPlaythroughTest.php` の `MAX_ROUNDS`、§14-3 | **何もしない、で確定**。作者の回答（2026-12-14）:「そもそもコスト2-8尽きたらみんな10を狙う動きをするので、そんなこと起こらない。だれも何も獲得できないようなところでストップの判断などあり得ないので。」ラウンドの上限などは足さない |
| 48 | `displayconditionoperand` は、1 つのオプションの条件全部に `and` か `or` のどちらか 1 つだけ（I-49 で分かった。公式の table-options）。104 の「103 = 2 **かつ** 4 人以下」と 105 の「103 = 2 **または** 5 人以上」はそれぞれ 1 種類の演算子で書けたが、**`and` と `or` を混ぜた条件が書けるか**は書かれていない | 混ぜない（実装は混ぜていない）。理由: 公式の書式で足りた。確認できる場所: `src/gameoptions.jsonc` の 104・105、§12-3 | 指摘なし（2026-12-14）。暫定案で進める |
| 49 | 5〜6 人で隠れた 103・104 の値を、`otheroption` の条件（105 の `103 = 2`）が**どう評価するか**・サーバーが `tableOptions->get(103)` で読むと**何が返るか**（I-49 で分かった。公式に書かれていない） | 105 は `minplayers: [5, 6]`（`or`。I-81 で単一の値から配列に改めた）でも出すので、103 の評価によらず 5〜6 人で出る。サーバーは 5〜6 人のとき 103・104 の値によらず人数で判定する（`GameVariant::fromOptions`）ので、何が返っても動きは変わらない。確認できる場所: §12-3、`GameVariant::fromOptions` | 指摘なし（2026-12-14）。暫定案で進める |
| 50 | `level: major` の 103 が、5〜6 人で隠れる（`notdisplayedmessage` の文だけが出る）ときの、公式の見せ方（上部の専用の見せ方・画像・値の carousel）が崩れないか。値ごとの画像は Game metadata manager で設定する（alpha 以降にだけある。Studio で試せない）（I-49 で分かった） | `major` のまま（No.10 の案）。崩れる・不自然なら `base` に戻す（サーバーに影響しない）。確認できる場所: 公式 table-options の「About major options」、§12-3 | 指摘なし（2026-12-14）。暫定案で進める。Studio で見えた結果（2026-12-21）: 値の箱は隠れず、「STANDARD only」に印が付いたままで、下に `notdisplayedmessage` の文が出る |
| 51 | `players` を `[2, 3, 4, 5, 6]` にしたときの Elo・Studio のロビーの動き（人数ごとの推奨・自動ロビー）。公式の game-meta-information に `players` 自体の説明がない（I-49 で分かった。No.12 の続き） | `suggest_player_number: 3` のまま。作者が Studio で 5・6 人の卓が作れること・自動ロビーが 3 人から始まることを確かめる。確認できる場所: 公式 game-meta-information の「Recommended player counts」「Automatic lobby」 | **4 にする、で確定**。作者の質問（2026-12-14）:「推奨人数って表示必要なん？4人とか」。公式の説明と 3 つの案（なし・3・4）を示した後の、作者の回答（2026-12-14）:「推奨人数は4人」。§12-2・I-53 |
| 52 | 103 = 2（STANDARD + ABYSS）に `nobeginner: true`（初心者に勧めない値の印）を付けるか（I-49 で分かった。021 §12-1 には無かった） | **付ける**。理由: 公式の table-options が、拡張やルールを変える値に付けると書いている。BGA の審査で指摘されうる点を先に合わせる。外すのは 1 語を消すだけで、サーバーに影響しない。5〜6 人は 103 が隠れるので、この印は関係しない。確認できる場所: `src/gameoptions.jsonc` の 103、§12-3 | 指摘なし（2026-12-14）。暫定案で進める |
| 53 | 条件で隠れたオプションの、既定の値の `tmdisplay` が、卓の一覧（ロビー）に出るか（I-49 で分かった。公式に書かれていない） | **既定の値には `tmdisplay` を付けない**（104 は No に `No Cost 10 supply pile`、106 は招福に `Fortune Charm` だけ）。理由: どちらの挙動でも誤った文が出ない。結果として、ABYSS + コスト 10 ありの卓は一覧に「ABYSS」とだけ出て、5〜6 人の卓は ABYSS・コスト 10 の文が出ない（人数で決まるため）。作者が「Cost 10 supply pile」「Send-off Charm」も一覧に出したい場合は、Studio で隠れたオプションの挙動を確かめてから付ける。確認できる場所: `src/gameoptions.jsonc` の 104・106、§12-3、テスト `GameOptionsDefinitionTest::testTheLobbyTextIsOnlyOnNonDefaultValuesOfTheNewOptions` | 指摘なし（2026-12-14）。暫定案で進める |
| 54 | 付加カードの整備時・除外時が出る範囲と Q479 との関係（No.15 の続き） | 宿主と一緒に準備場から整備・除外されたとき（帰還整備を含む）に出る。置かれた後は別々の 1 枚で、整備場の枚数は 2 枚と数える（Q479 のまま）。確認できる場所: §6-5d、Q362・Q479 | 未回答 |
| 55 | 獲得したときの自分の効果の順を聞く範囲（No.30 (a) の続き） | 働くものが 2 つ以上あるときに聞く。ただし獲得時の効果が「記録するだけ」のもの（143 先駆者の道標）は数えない（順で結果が変わらない。Q450）。確認できる場所: §6-5d、Q450・Q472 | 未回答 |
| 56 | Unknown を候補に含める効果の範囲（No.33 の続き） | A145 だけでなく、効果による獲得の全部（136・A109・A114）。理由: 裁定 Q559。確認できる場所: §6-5d、Q559・Q319 | 未回答 |
| 57 | AI の効果による獲得（`AI-FREE`）の候補にも Unknown を含めるか | 含める（人と同じ候補。段の決め方は `AI-FREE` のまま）。いまのカードの組では AI がこの場面に入ることはない（AI は任意の効果を使わず、除外は 0 枚）。確認できる場所: 020 §4 の `AI-FREE`、§11 | 未回答 |
| 58 | A123 で自分自身を選んだときの細部（No.25 の続き） | 整備してすぐ準備場の最後に置く。統計の「整備したカードの数」は 1 枚と数える。確認できる場所: §6-5d、§13-4 | 未回答 |
| 59 | 獲得時の順に優先度を使うか | いまは使わない（STANDARD・ABYSS の獲得時・A107・A145 はすべて優先度 2）。優先度の違う獲得時が入る拡張を実装するときに使う。確認できる場所: §6-5d、revision の `docs/priority.md` §1 の 3 | 未回答 |
| 60 | 獲得時の効果が、解決しても何も起きない場面（107 で準備場が空、など）でも、順を聞くか（I-51 で分かった。No.55 の続き） | **聞く**（カードの定義に獲得時の効果があれば数える。数えないのは、獲得時の効果がないカードと、143 の記録だけ）。理由: 何も起きないかどうかが、先に解決する効果で変わる場面がある（A107 で先に整備すると、準備場・整備場の中身が変わる）。確認できる場所: §6-5f、`GainEvents::gainEffectCounts` | 未回答 |

## 受け入れ条件

この仕様が正しく実装されたと判断するための条件（実装タスク I-40〜I-49 の完了で満たす）。

- [ ] ABYSS の 56 種のカード定義（ID・所属・コスト・探査力・名声・帰還整備・発動条件・優先度）が、017 §6.1・§6.2 の表と `check:cards` で一致する。`card-registry.json` に ABYSS が `typeId` 1001〜1056 で入り、印刷の ID が付け替わっても（`lastId` が変わっても）取り込みが失敗しない。
- [ ] ABYSS を入れない 2〜4 人の STANDARD のゲームの挙動が変わらない（既存のテスト・5A・5B の通しが通る。`dbmodel.sql` は変わらない）。古い形のグローバル値のテーブルが既定値で動く。
- [ ] 整備場（縦・横・整備した順）があり、デッキとして名声・統計・最終デッキに数えられる。除外場のカードは数えない。帰還整備したカードは、そのラウンドの帰還の山札の作り直しに混ざらず、帰還の最後に縦になり、次の帰還で混ざる。
- [ ] 帰還フェイズが、帰還時・帰還整備（優先度 5→2）→ お守りが移る（獲得時）→ 優先度 1 の帰還時 → 山札の作り直し（整備場の縦を混ぜ、その後に横を縦に）→ シャッフル後の効果 → 探査列の補充、の順に動く。解決前に準備場を離れたカードの効果は出ない。
- [ ] 探査開始時（A124・A135）が探査出力の確定の後・探査手番の決定の前に解決され、止める効果は探査中も止める。整備中(…) の効果（コスト・禁止・ドロー時・探査力変動・獲得時・準備中）が整備場の縦・横で働く。
- [ ] 除外時（A109）・整備時（A114）・獲得時がすぐ解決され、入れ子（A133 → A109 → 獲得時）が止まらず、再読み込みで復元できる。探査列のカードの除外では除外時が出ない。
- [ ] A120・A136 のストップ→ドローの切り替えが、Q404・Q405 のとおり動く（変えた人は裏向きのカードを表にして準備し、同じドローとして解決、準備終了にならない。1 人だけのドローでは出ない）。
- [ ] コスト 10 を入れたとき、コスト 10 の探査山札・列ができ、終了条件がコスト 10 の山札が尽きるか Unknown の獲得になる。Unknown は無印・II・III が規定どおり。入れないときはコスト 8 で終わる。
- [ ] 同点が、Unknown → 深淵が少ない人 → ラニアケア → おとめ座 → 天の川 → 太陽系の順に決まる。`player_score_aux` が符号付き 32 ビットに収まる。
- [ ] 5〜6 人で ABYSS とコスト 10 が自動で入り、（強）（弱）のお守りが配られ（弱は強の左隣）、帰還で出力が小さい人から（強）、次の人が（弱）を受け取り、獲得時を同時に解決する。探査手番の第 3 条件と解決の順は（強）の持ち主から数える。
- [ ] ゲームオプション 103〜106 が、`displaycondition`・`notdisplayedmessage` で 2〜4 人・5〜6 人に出し分けられ、`gameinfos.jsonc` の `players` が `[2, 3, 4, 5, 6]` になる（I-49）。5A・5B の通知の名前と args・状態の ID・統計の ID・オプション 100〜102 は変わらない。
- [ ] 2 人（AI）で ABYSS・コスト 10 が使え、AI は任意を使わず・枚数を選ぶ強制は 0 枚・§11 の表のとおりに動く。AI が（強）を持つとき解決の順は AI から。
- [ ] §14 の単体・結合・通し（2 人（AI）・3〜6 人の ABYSS のゲームを最後まで）が通り、裁定の対応表に ABYSS の節がある。`npm run lint` が通る。
- [ ] 未確定事項の暫定案が、実装のコメントとテスト名から追え、作者の回答で変わったときに差し替える場所（`EffectRunner` の順の選択・`PREP_STOP_TO_DRAW`・`SUPPRESS_OTHERS`・`POWER_BOOST_FILTER`・`AiEffectPolicy`）が分かる。
