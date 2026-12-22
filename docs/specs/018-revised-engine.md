# 018: 改訂版のエンジン（段階 5A: STANDARD・3〜4 人）

| 項目 | 内容 |
| --- | --- |
| ステータス | Implemented（2026-12-13。PR #106 で `main` に入った。Studio の実物での確認は作者がこれから行う）。承認: Approved（2026-12-12。#83。未確定事項 N-1〜N-13 は暫定案で進める。N-14 は 2026-12-12 に回答済み。N-9 は案 A で進めると決定、N-10 は暫定案のとおり） |
| 対応タスク | T-018 |
| 作成日 | 2026-12-12 |
| 関連仕様書 | 006（状態遷移）、007（データモデル・通知）、008（カード効果の実装方針）、010（ドロー時効果の優先度）、011（探査力変動の適用順）、012（チュートリアル台本）、015（改訂版への移行計画）、016（改訂版ルール）、017（改訂版カードデータ） |

## 目的

BGA 版は初版（STANDARD 58 種・3〜4 人）で実装されている。作者は 2026-12-12 に、改訂版へ全面移行し初版を外すと決めた（015 の未確定事項 No.1）。016 がルールの差分、017 がカードデータ、015 が全体方針を決めた。この仕様書は、そのうち**段階 5A（改訂版 STANDARD・3〜4 人）に必要なサーバー（PHP）の変更**を、いまの実装のファイルと関数に対応づけて決める。

後で実装者（sonnet）が、018・016・017 だけを読んで実装できる水準にする。ルールそのものは 016、カードの値と文面は 017 を正とし、この仕様書で繰り返さない。この仕様書が決めるのは、カードの参照キー、データの形、優先度エンジンの処理の順、状態遷移・データモデル・通知の差分、セットアップ、テスト、実装タスクの分け方と `main` への入れ方である。

## スコープ

- 対象（5A）:
  - 改訂版 STANDARD 58 種（017 §4）と、016 の STANDARD に関するルール（優先度 R1〜R11、準備フェイズの変更、探査フェイズの発動条件の整理、帰還フェイズの探査列の詰め方、終了条件・勝敗）を、PHP のエンジンに実装するための変更。
  - カードの参照キーと、revision の CSV からカード定義を生成する取り込み（スクリプトの入出力）。
  - 除外場のデータと通知（見た目は 019）。
  - セットアップとゲームオプション（5A で出すもの・出さないもの）。
  - テスト、実装タスクの分割、`main` への入れ方。
- 対象外:
  - 新しいカード面・スプライト・文字の重ね・UI（019）。この仕様書は UI を決めない。サーバーが 019 に渡すデータ（キー、通知の形）だけ決める。
  - 2 人用 AI（020）、ABYSS のカード 1 枚ずつの実装方針（021）、ABYSS の UI（022）。5C で要る仕組みは、後から足せる接ぎ目だけを §2 に書く。
  - BLUR・CREW & DUAL（016 の対象外のまま）。
  - 初版の仕様書 001〜014 の書き換え。015 の方針 H のとおり初版の記録として残し、改訂版は 016 以降を正とする。

## 記法と根拠

- 【確認】: 資料（仕様書・revision のファイル・公式ドキュメント）で確かめた事実。
- 【実測】: この仕様書の作成時に、自分でファイルを読み、数えて確かめた事実。
- 【提案】: この仕様書の案。決めるのは作者で、未確定事項に対応する No. を添える。
- 【未確認】: 確かめられなかった点。推測で確定させない。
- `revision:` は作者の別リポジトリ（private）のファイル。**読むだけで、書き込んでいない**。ローカルの絶対パスは書かない。
- 「Q141」のような番号は `revision: data/qa.csv` の Q&A。「No.9」のように 016 の未確定事項・017 の U-xx と区別が要るときは「016 No.9」「017 U-04」と書き、この仕様書の未確定事項は「**N-1**」の形で書く。

### 参照した版【実測】

| 項目 | 内容 |
| --- | --- |
| revision の HEAD | `7c88d38`（2026-12-12） |
| 016・017 が読んだ版との差 | 017 は `bee95f2` を読んだ。`bee95f2` から HEAD までの `data/cards_v2.csv` の差は、BASE（STANDARD）の行には**ない**（差は ABYSS の A119〜A121・A127〜A129 の ID の付け替えと、BLUR の行）。`docs/priority.md` の差は 1 行（BLUR のカード名）。`data/en/cards.csv` の差もこの仕様書の範囲には影響しない |
| `data/card_renumber.csv` の列 | `id, v1, r62, name, r1129`。`r1129` が増えた（2026-11-29 の番号）。STANDARD の 58 行は `id` と `r1129` が同じ。ABYSS の A119・A120・A121・A127・A128・A129 だけが違う |
| `v1` 列 | 初版の ID。172 行（BASE 58・ABYSS 56・BLUR 58）のうち、BLUR の B119 だけが空で、ほかは空でなく、重複もない |
| Q&A の状態の変化 | Q060（「1 枚目」の判定）は 017 §9 の時点で 確認済み だったが、HEAD ではアーカイブ（note: 「最初に準備されたカード」を文字どおり読むと、そのカードが離れたら 1 枚目はなくなる。決めたい）。Q058 は「直前」の裁定で、「1 枚目」は決めていない。**「1 枚目」は revision 側で未決定に戻った**。この仕様書は 016 §3-10 の決定とアーカイブ前の Q060 の答えに従い、N-13 に出す（§9-3） |

016 の根拠となる Q&A のうち、この仕様書が実装の根拠にする行は、本文の中で Q 番号を引く。

## 仕様

### 1. 変更の全体像

いまの実装（初版）から、5A で変わるものを大きさ順に並べる。ファイルの行数は【実測】（`src/modules/php/` 以下）。

| 区分 | 内容 | 主なファイル | 規模 |
| --- | --- | --- | --- |
| A. カードの参照キー | カードを数字のリテラルで参照するのをやめ、変わらないキーで参照する（§3）。DB の値は変えない案 | `Material/CardDefinitions.php`（359 行）・`Material/CardTexts.php`（380 行）・`Flow/DrawResolver.php`（1,059 行）・`Flow/FameModifiers.php`・`Stats/StatsRecorder.php`・`Setup/GameSetup.php` | 中 |
| B. カード定義の生成 | revision の CSV から `CardDefinitions.php`・`CardTexts.php` を生成するスクリプト（§3-4） | `scripts/`（新規）・`scripts/check-card-definitions.mjs`（96 行。作り直し） | 中 |
| C. データの形 | `EffectTiming`・`DrawLevel`・`PowerModStage` を、発動条件と優先度（1〜6）に置き換える（§4） | `Material/EffectDefinition.php`・`EffectTiming.php`・`DrawLevel.php`・`PowerModStage.php` | 中 |
| D. ドロー時の優先度エンジン | P0〜P6 のカーソルを優先度 6〜1 のカーソルに置き換え、同じ優先度は持ち主の席順（R2）にする（§5） | `Flow/DrawResolver.php`・`Flow/DrawEffects.php`・`Flow/DrawRules.php`・`Data/ResolveLevel.php`・`Data/ResolveEntry.php`・`States/DrawResolve.php`・`CopySourceChoice.php`・`WormholeChoice.php`・`LaserSightChoice.php`・`ReturnPodDecision.php` | 大 |
| E. 探査力変動 | 段階 S1〜S4 を優先度 5〜1 の順の処理に置き換え、同じ優先度の自分の効果は探査出力が最大になる順に自動で並べる（§6） | `Flow/PowerMod.php`・`Flow/PowerModNode.php`・`Flow/ExploreOutputCalculator.php`・`Flow/ExploreOutput.php` | 大 |
| F. 準備フェイズ | ビッグバンの種の後も準備終了のまま（016 No.9）（§8-1） | `Flow/PrepClassifier.php`・`Flow/PrepPhase.php`・`States/PrepStepStart.php` | 中 |
| G. 探査フェイズ | 探査時を探査中にまとめる（優先度順の行動）、探査開始時の接ぎ目、禁止・コストの条件の変更（§8-2） | `Flow/ExplorePhase.php`（555 行）・`Flow/CostContext.php`・`Flow/ExploreRules.php`・`States/ExploreOnExploreChoice.php` | 中 |
| H. 帰還・終了 | 探査列を右に詰めて左に足す（016 No.21）、お守りの名声は印字の値、除外場（§8-3・§8-4） | `Flow/RowCompact.php`・`Flow/ReturnPhase.php`・`Flow/FinalScorer.php`・`Flow/FameModifiers.php`・`Flow/CardRemoval.php`・`Data/Zone.php` | 中 |
| I. セットアップ・オプション・統計 | 規定枚数の表、無作為に選ぶ、6 人分の初期カードの絵柄、お守りの名称（§10） | `Setup/GameSetup.php`・`gameoptions.jsonc`・`stats.jsonc` | 小 |
| J. 効果の差分 | 017 §5 の 26 枚の変更（§7） | `Flow/AcquirePhase.php`・`DrawEffects.php`・`PowerMod.php`・`CostContext.php` ほか | 大 |

### 2. 5A のスコープと、5B・5C への接ぎ目

#### 2-1. 5A で実装するもの

- STANDARD 58 種のカード定義（101〜158）と、016 のうち STANDARD に関する全てのルール。
- 人数は 3〜4 人のまま（`gameinfos.jsonc` の `players` は `[3, 4]` のまま）。
- 優先度は 1〜6 の全段をデータとエンジンの形で持つ。STANDARD のカードが実際に使うのは、ドロー時が 6・5・4・3・2・1、探査力変動が 4・3・2・1、探査中が 3・2、獲得時と名声変動が 2【確認】（017 §3.5）。
- 除外場（STANDARD だけでも画面に出す。017 U-17 の暫定案）。

#### 2-2. 5B・5C へ送るもの

| 送り先 | もの | 理由 |
| --- | --- | --- |
| 5B（2 人用 AI） | AI の席、AI の準備・探査、ダイス、2 人の敗北の表し方、`gameinfos` の `players` に 2 を足すこと | 020 の範囲。公式ドキュメントでの確認が要る（015 §2 の【未確認】） |
| 5C | 整備場（縦・横）、帰還整備、整備時・除外時・整備中(…)・準備中・探査開始時・帰還時の効果、コスト 10（深淵）の探査山札、強いお守り、5〜6 人、Unknown II・III、同点処理の深淵、優先度 5 の探査力変動の止める効果（堕落の石など） | 021・022 の範囲 |
| 019 | カード面、スプライト、文字の重ね、ツールチップ、除外場・探査列の見た目 | 画面の仕様 |

#### 2-3. 後から足せる形にする接ぎ目（塞がないこと）

5A では作り込まない。5C で足すときに、既存のコードを書き換えなくて済む形にしておく。

| No. | 接ぎ目 | 5A での形 | 5C で足すもの |
| --- | --- | --- | --- |
| S-1 | 発動条件 | `Trigger` に 5A で使わない値も**先に定義する**（`ExploreStart`・`Return`・`Banish`・`Dock`・`Docked`・`Prepping`）。5A のカードは使わない | ABYSS のカードがそのまま書ける |
| S-2 | 優先度 | データは 1〜6 を受ける。エンジンは優先度ごとの処理を**表（優先度 → 処理）**で持ち、5A の STANDARD にない組み合わせ（例: 探査力変動の 5）は「何もしない」処理を登録する | 堕落の石などを足す |
| S-3 | 探査開始時 | `ExploreStart`（状態 40）の中で、探査出力の確定の後・探査手番の決定の前に、`ExploreStartEffects::resolve()` を呼ぶ。5A の中身は空 | 探査出力・手番の順を書き換える効果 |
| S-4 | 場所 | `Zone` に除外場（`Void`）を持つ。整備場（`Dock`）は 5A では**足さない**が、`FameTotals::deckCardNos`・`FinalScorer`・`DeckExcludeChoice` の「デッキの全ゾーン」を 1 か所の定数（`Zone::deckZones()`）から引く | `Dock` を足すだけで、デッキ・名声・除外の候補に入る |
| S-5 | コスト | 探査山札のコストの集合を `GameSetup::EXPLORE_COSTS`（いまは 2・4・6・8）から引く。終了条件の「最も遠い探査山札」は、その集合の最大のコストで判定する（`pile8` の名前を `farthest_pile` に直す。§10-3） | コスト 10 を足すだけで終了条件が動く |
| S-6 | お守り | `Zone::Amulet` は 1 枚の前提で書かず、持ち主を `location_arg` で引く。強・弱の 2 枚は、持ち主の取得を `amuletHolders(): list<int>`（5A は 1 人）にして、R2 の「持ち主から時計回り」は強の持ち主を使う | 5〜6 人 |
| S-7 | 人数 | `GameSetup::ROW_SIZES`・規定枚数の表を、016 §3-9 の表の全人数（2〜6）ぶんの**データとして持つ**。5A の入口（`run()`）は 3・4 人だけを受ける | 2 人（AI）・5〜6 人 |
| S-8 | 状態 ID | 5C が使う状態 ID の範囲を予約する（§11-4）。5A では作らない | 帰還整備・準備中などの状態 |
| S-10 | 探査列の位置 | スロット番号の向きを定義する（§8-3）。5B の AI の「いちばん右」は「スロット番号が最小のカード」と書ける | AI の探査（020） |
| S-9 | 通知 | 除外の通知に `to`（`void`）を持たせる。整備の通知（`cardDocked`）は 5C で足す。名前は予約するだけ | 整備場の表示 |

### 3. カードの参照キーと取り込み

#### 3-1. なぜキーが要るか

【確認】015 §4・017 U-04: カードの ID（印刷の番号）は、作者が「まだ少し変わるかもしれない」と言っている。実際に、017 の作成後（`bee95f2` より後）に ABYSS の 6 枚の ID が付け替えられた【実測】（A119 と A120 と A121 の入れ替え、A127〜A129 の回転。`data/card_renumber.csv`）。STANDARD の 101〜158 は 2026-11-29 以降変わっていない【実測】が、変わらない保証はない。

【実測】いまのコードは、カードを整数の `cardNo`（1〜58）で参照している。`src/modules/php/` の中で `cardNo` または `card_no` が現れるファイルは 27 個、現れる行は 155 行。ロジックの中で数字のリテラルを使う所は次のとおり（**I-22a の前の位置**。I-22a は PR #85 で `main` にマージ済み（2026-12-12）で、この表の場所に加えて、表になかった `PrepPhase` の 28・29・54、`AcquirePhase` の 4・34・55、`ReturnPhase` の 58 にもリテラルがあったので、**全部 `CardKey` の定数に置き換えた**。行番号は I-22a の前のもので、いまは当てにならない）。

| 場所 | リテラル | 意味 |
| --- | --- | --- |
| `Flow/DrawResolver.php` 211・246・438 行 | `43` | 暴走転送ポッド |
| 同 451・489・1014 行 | `8` | 観測衛星 |
| 同 958 行 | `54` | ビッグバンの種 |
| `Flow/FameModifiers.php` 33〜62 行 | `32`・`33`・`41`・`42`・`45`・`47`・`56` | 名声変動を持つカード、Unknown |
| `Stats/StatsRecorder.php` 67 行 | `56` | Unknown の獲得 |
| `Flow/PowerMod.php` | `'card_no' => '001'`・`'002'` | 国旗・乗組員（定義の params） |
| `Setup/GameSetup.php` 33〜38 行 | `CARD_FLAG = 1` ほか | 初期カード・Unknown・お守り |
| `Material/CardDefinitions.php` の `card()` | `$n <= 3`・`$n <= 55`・`$n === 56` | 区分 |
| `Data/CardRepository.php` | `ATTACH_HOST_CARD_NO`（46） | 何かの部品 |
| `src/modules/js/Game.js` 1426〜1431 行 | `cardNo <= 3` | スプライトの名前（`01_1` の形） |

#### 3-2. 案の比較

| 案 | キー | 長所 | 短所 |
| --- | --- | --- | --- |
| K-1（推し） | **初版の番号（revision の `v1` 列）を整数の `typeId` として使う**。STANDARD は 1〜58、ABYSS は A001〜A056 を 1001〜1056 にする。DB の `card_no` の値と、通知の `cardNo` は変えない。コードは `typeId` の数字を直接書かず、**英語の識別子（slug）の定数**（`CardKey::OreMixer` など）で参照する | (1) `v1` は初版の ID で、revision が付け替えた 2026-11-29 の番号とも今回の ABYSS の付け替えとも無関係に変わらない。(2) DB の既存の値（1〜58）をそのまま読める（Studio の既存テーブルの `card` が壊れない）。(3) JS・スプライト（旧）が動き続けるので、キーの間接化だけを先に `main` に入れられる（§12）。(4) 名前が変わったカード（137・144）や効果が変わったカードも、同じカードとして連続する | `typeId` の数字は初版の番号で、改訂版の印刷の ID と一致しない。数字を読んだ人が混同する → コードでは数字を使わない決まりと、`printedId` を別の属性で持つことで防ぐ。STANDARD（1〜58）と ABYSS（1001〜）の `typeId` は、印刷の ID の数字（101〜158、A101〜A156 の数字部）と**重ならない**ので、「104」がどちらのカードかの混同は起きない。`v1` の無い新カードには、登録簿が空き番号を振る（§3-3） |
| K-2 | 新しい整数の範囲（1001 から）を、取り込みの時に登録簿が振る | 初版の番号と混同しない。旧い DB の値を誤読しない | 旧い DB の値が読めない（移行が要る）。JS・スプライトを同時に変える必要があり、`main` へ分けて入れられない |
| K-3 | 文字列の英語識別子（`ore_mixer`）だけをキーにし、DB の `card_no` を VARCHAR にする | 読みやすい。数字の混同がない | DB の型と全ての `int $cardNo` が変わる（155 行）。英名が変わるとキーが変わる（017 U-04 の「一度決めたら英名が変わっても変えない」に反する）。通知・JS の `cardNo` も文字列になる |
| K-4 | 改訂版の印刷の ID（`101`・`A121`）をそのまま使う | 一致していて分かりやすい | ID が変わる（実際に変わった）。`A121` は整数に収まらない。015 §4 の方針に反する |

【提案】K-1。N-1 で作者に確認する。K-1 の `typeId` の数字は「内部の通し番号」であり、印刷の ID でも順序でもない。

#### 3-3. 登録簿（registry）

【提案】カードごとの `typeId`・`key`（slug）・`v1`・直近に取り込んだ印刷の ID を、1 つの JSON に持つ。置き場は `scripts/card-registry.json`（`src/` に置かないので BGA には同期されない。`data/` には置かない）。revision の内容は含まない（ID と英語識別子だけ。名前や数値は含めない）。

```json
{
  "version": 1,
  "cards": [
    { "typeId": 18, "key": "gamble_charger", "v1": "018", "lastId": "104" },
    { "typeId": 8, "key": "observation_satellite", "v1": "008", "lastId": "111" }
  ]
}
```

- `typeId` の割り当て: STANDARD は `v1` の数値（1〜58）。ABYSS は `1000 + v1 の数値`（A001 → 1001、A056 → 1056。印刷の ID の数字と重ならない範囲。`card_no` は SMALLINT UNSIGNED で収まる）。**ABYSS の取り込みは 5C**だが、登録簿の形（範囲の予約）は 5A で決める。`v1` が空の新カード（BLUR・今後の追加）は、登録簿の最大の `typeId` の次（STANDARD・ABYSS 以外は 2001 から）を振る。
- `key`（slug）: 初回に revision の英名（`data/en/cards.csv` の `name`）を小文字・アンダースコアに直して振る（017 §3.9 のとおり。アポストロフィは消す）。**一度登録したら英名が変わっても変えない**（017 U-04 の暫定案）。017 §4.1 の「暫定識別子」と、初版の識別子（`CardDefinitions.php` の `id`）が違う 22 枚は、**登録簿の初回の値を 017 の暫定識別子にそろえる**（例: `lean_dev_manual`）。
- `lastId`: 直近の取り込みで見た印刷の ID。取り込みのたびに更新し、変わったら報告する。

#### 3-4. 取り込みスクリプト

【提案】`scripts/import-revised-cards.mjs`（新規。Node。既存の `scripts/` の流儀に合わせる）。

入力:

| 引数 | 内容 |
| --- | --- |
| `--source <dir>` | revision のチェックアウトの**ディレクトリ**（同じ相対パスに並べた写しでも動く）。その下に `data/cards_v2.csv`・`data/card_renumber.csv`・`data/en/cards.csv`・`data/en/terms.csv`・`data/icon_tokens.csv` があるもの（revision のチェックアウトならそのまま。スナップショットなら同じ相対パスで置いたもの） |
| `--registry <file>` | 登録簿（既定は `scripts/card-registry.json`） |
| `--check` | 生成物を書かず、いまの `src/` の生成物と一致するかだけを調べる（CI 用。`check:cards` と同じ使い方） |

015 の未確定事項 No.4 は 2026-12-12 に確定した: **`data/` には置かない**（作者回答「おすすめで」。019 U-05 の案 A1）。`--source` には revision のチェックアウト（作者の手元。private）を渡す。スクリプトは入力の置き場を引数で受け取るだけで、`data/` には何も足さない。CI は revision を読めないので、CI で走る検査は §3-6 の 2〜4（017 の表との一致など）だけになる。

処理:

1. `cards_v2.csv` の `ext = BASE` の行を読み、`card_renumber.csv` の `id` で `v1` を引く。
2. 登録簿に `v1` で突き合わせる。見つからなければ `lastId` で、それでも見つからなければ英名で探す。どれにも当たらなければ新しい `typeId` を振って登録簿に追記し、報告する。
3. `lastId` と印刷の ID が違えば更新し、「ID の変更」として報告する（取り込みは失敗させない）。
4. 列を §4 のデータの形に変換する（`affiliations` → `Symbol`、`t1・t2` → `Trigger`、`p1・p2` → `priority`、`power`・`fame` の `+`・`*`・`X` は先頭の整数だけを持つ。017 §3.3）。
5. `CardDefinitions.php` と `CardTexts.php` を出力する。出力の先頭に「生成物。手で編集しない。`scripts/import-revised-cards.mjs` で作る」と、入力の `cards_v2.csv` の SHA-256 を書く。
6. 効果の中身（`EffectKind` とパラメーター）は CSV にない。**効果のパラメーターは手で書く表**（`scripts/card-effects.json`。key をキーに、`kind`・`params`・`optional`・`choice`・`supersetOf` など）に持ち、スクリプトが CSV の `t`・`p` と突き合わせる。表と CSV が食い違えば（`t` の数、`p` の値）、失敗させる。

出力が `CardDefinitions.php` の本体（`build()`）と、`CardKey` の定数（§3-5）になる。`status`（`draft` など）は取り込まない（017 U-01 の暫定案）が、`status` を JSON の注釈として生成物の末尾のコメントに載せるかは N-2。

#### 3-5. コードでの参照

【提案】

- `Material/CardKey.php`（生成物。`enum CardKey: string`。値は slug。`typeId(): int` と `fromTypeId(int): self` を持つ）。コードは `CardKey::BigBangSeed` のように参照する。
- 数字のリテラルを置き換える（§3-1 の表）。`DrawResolver` の `=== 43` は `CardKey::fromTypeId(...) === CardKey::RunawayTeleportPod`。判定は 1 か所のヘルパー（`CardDefinition::is(CardKey)`）に集める。
- 種別（`subtype`）: 国旗・乗組員は `CardDefinition::$subtype`（`flag`・`crew`・`ship`）で判定する。`POWER_SELF_BONUS` の params の `card_no`（`'001'`・`'002'`）は `subtype` に置き換える（017 §3.1）。
- 区分（`CardCategory`）は番号の範囲（`$n <= 3` など）でなく、`cards_v2.csv` の `kind`・`subtype` と所属から決める（017 §3.1: 101〜103 = 初期、156・A153・A154 = Unknown、157・158・A155・A156 = お守り）。
- 数値の列挙の `Symbol::Charm`（`'CHARM'`）は `Symbol::Amulet`（`'AMULET'`）に改名する（017 U-04 の暫定案）。DB には保存していない【実測】（`card` テーブルに symbol の列はない）ので、移行は要らない。**I-22a では PHP の名前だけ `Symbol::Amulet` に改名し、外に出る値 `'CHARM'` は据え置いた**。値の `'AMULET'` への改名は I-22b か I-27 で行う（通知・JS・翻訳の文字列に影響するため）。
- 表示用の印刷の ID は `CardDefinition::$printedId`（文字列。`'104'`）に持ち、`cardInfo[typeId].printedId` で渡す。**スプライトは `printedId` から引かない**。019 が取り込みの時に決める変わらない番号（face index）を `cardInfo[typeId].face` で渡し、JS はセルの番号だけで画像を選ぶ（019 §3.3。`Material/FaceCells.php`（`typeId` → face index）は 019 の I-25 が、018 の登録簿 `scripts/card-registry.json`（I-22a で作る）を読んで生成する。`CardInfoView` に `face` を足す変更も I-25 に含む）。`typeId` が変わらないので、印刷の ID が付け替わっても `face` は変わらない。

#### 3-6. `check:cards` の扱い

`scripts/check-card-definitions.mjs`（初版の 002 の表と `CardDefinitions.php` を正規表現で突き合わせる）は役目を終える。【提案】作り直して、次を機械的に確かめる。

1. 生成物（`CardDefinitions.php`）が、`--source` の CSV から作り直した結果と一致する（`import-revised-cards.mjs --check`）。CSV が手元にない CI では、この検査は走らせず、次の 2〜4 だけを走らせる。
2. `CardDefinitions.php` の項目（`typeId`・`key`・所属・コスト・探査力・名声・発動条件・優先度）が、**017 §4.1・§4.2 の表**と一致する（017 の受け入れ条件。`+`・`*`・`X` は先頭の整数に直して比べる）。017 の表を読むのは、初版の 002 の表を読んでいた現行のスクリプトと同じやり方で、CSV が無くても CI で走る。
3. `typeId` と `key` が一意で、登録簿と一致する。
4. 探査コスト別の枚数（STANDARD: 2 が 15、4 が 15、6 が 12、8 が 10。016 §3-9）と、漂流カード 52 枚・総枚数【実測】: 初期カード 3 種（6・12・6 枚）、Unknown 1、お守り 1（両面）、探査カード 52 → 合計 78 枚（初期 24 + 探査 52 + Unknown 1 + お守り 1（両面））。

#### 3-7. DB に保存しているカードの値と、進行中のテーブル

【確認】`dbmodel.sql` は新しいテーブルの作成時に実行され、既存のテーブルのスキーマ変更は `upgradeTableDb($fromVersion)` に書く（https://doc.studio.boardgamearena.com/framework-documentation/back-end/game-database-model/ 。進行中のテーブルの扱いは、このページに詳しくは書かれていない【未確認】）。

【実測】`card` テーブルが持つカードの値は `card_no`（SMALLINT UNSIGNED）と `card_art` だけで、効果・シンボル・コストは保存していない。`resolve_entry` は `entry_card_no`・`entry_copy_no` を持つ。

K-1 を選ぶと、`card_no` の値の意味（初版の番号）が改訂版でも同じカードを指すので、**キーの移行は要らない**。ただし、5A は次を変えるので、**Studio にある進行中のテーブルは引き継がない**（作者了承済みの方針。017 U-03「移行中のテーブルは無いものとする」・015 の方針 A）。

| 変更 | 進行中のテーブルへの影響 |
| --- | --- |
| `resolve_entry` の列（優先度のカーソルへ。§11-2） | 変わる。`upgradeTableDb` は**書かない** |
| `Zone` の値（`charm` → `amulet`、`removed` → `void`。§8-3） | 値が変わる（旧い値は読めない） |
| グローバル値（`resolve_level` → `resolve_cursor` ほか。§11-2） | 変わる |
| カードの効果・数値 | 進行中のゲームの途中で意味が変わる |

【提案】5A の公開（`main` へのマージ）の前に、Studio 上の進行中のテーブルを全て終了させる。【未確認】Private Alpha の段階で、Studio の外（BGA の本番）に進行中のテーブルがあるか（015 は「公開の対局がない」と書く）。あれば作者が BGA に確認する。

### 4. データの形

#### 4-1. `Trigger`（発動条件）

`Material/EffectTiming.php` を `Material/Trigger.php` に置き換える（`mj` 接頭辞の決まりは、フレームワークのクラスを継承するクラスに足すメソッドの話で、この enum には関係しない）。

| `Trigger` | 値 | 017 §3.4 のキー | 初版の `EffectTiming` | 5A の STANDARD の段の数【確認】 |
| --- | --- | --- | --- | --- |
| `Draw` | `draw` | `draw` | `OnDraw` | 20 |
| `PowerChange` | `power-change` | `power-change` | `PowerMod` | 17 |
| `FameChange` | `fame-change` | `fame-change` | `FameMod` | 5 |
| `Gain` | `gain` | `gain` | `OnAcquire` | 5 |
| `Exploring` | `exploring` | `exploring` | `DuringExplore` と `OnExplore` | 12 |
| `ExploreStart` | `explore-start` | `explore-start` | （なし） | 0 |
| `Return` | `return` | `return` | （なし） | 0 |
| `Banish` | `exclude` → `banish` | `exclude` | （なし） | 0 |
| `Dock` | `maintain` → `dock` | `maintain` | （なし） | 0 |
| `Docked` | `maintaining` | `maintaining`・`maintaining:*` | （なし） | 0 |

- 017 の CSV のキー（`exclude`・`maintain`）は、016 の用語（除外時 = On Banish、整備時 = On Dock）に合わせて、**enum の値は英語の用語（`banish`・`dock`）**にし、取り込みスクリプトが CSV のキーを変換する表を持つ（017 §3.4 の「識別子は後続で決める」に当たる）。
- `Docked` は、中の発動条件を `?Trigger $dockedInner` で持つ（`maintaining:draw` なら `Docked` + `Draw`、`maintaining` だけなら `dockedInner = null`）。5C の準備中（`Prepping`）は `Trigger::Prepping` を足す。
- 5A の効果の段の数の合計は 59（STANDARD）【確認】（017 §3.4）。

#### 4-2. `EffectDefinition` の新しい形

【提案】

| 項目 | 型 | 内容 | 初版の項目との対応 |
| --- | --- | --- | --- |
| `trigger` | `Trigger` | 発動条件 | `timing` |
| `dockedInner` | `?Trigger` | `Docked` のときの中の発動条件（5A は常に null） | （新） |
| `priority` | `int`（1〜6） | 優先度。CSV の `p`。空なら 2 | `drawLevel`・`powerModStage` を置き換える |
| `kind` | `EffectKind` | 効果の種類 | 同じ（§4-3 で整理） |
| `params` | `array` | 効果のパラメーター（上限 `max`、割る数 `per` などを足す。§4-4） | 同じ |
| `optional` | `bool` | 任意（「〜してよい」） | 同じ |
| `choice` | `?array` | 選択が要る効果の状態と操作 | 同じ |
| `exploringStage` | `?ExploringStage` | 探査中の効果の区分: `START_ACTION`（手番の初めに 1 回の行動）／`ONGOING`（手番の間ずっと） | 初版の `OnExplore`（行動）と `DuringExplore`（常時）の区別を引き継ぐ |
| `supersetOf` | `list<CardKey>` | この効果が、同じ優先度の別の効果の上位互換であることを示す（R6） | `absorbedBy` を置き換える（向きが逆: 上位互換の側が持つ） |
| `fameChangeExempt` | `bool` | 名声変動を持つカードには作用しない（鉱石ミキサー・重力反転装置） | `fameModExempt` と同じ |
| `suppressRule` | `?string` | 妨害電波発信機・スーパーフレア誘発装置の通す条件 | 同じ |
| `readsDeck` | `bool` | デッキを参照する（山札と違って、解決中に本人にデッキ全体を見せる。007 §7.5） | 同じ |

削除するもの:

| 項目 | 理由 |
| --- | --- |
| `drawLevel`（`DrawLevel`） | `priority` に統合（§4-5） |
| `powerModStage`（`PowerModStage`） | `priority` に統合（§4-5） |
| `immuneToSuppression` | 優先度 6 は止められない（R5）という**規則**にし、カードのフラグにしない（054 の定義から消す） |
| `ignoresBlock` | 011 の C2（核熱ブースターが書き換えを上書きする）は、Q348 で逆になるので不要 |
| `absorbedBy` | `supersetOf`（R6）に置き換え |
| `powerModTarget`（`PowerModTarget`） | `params['target']`（`self`・`next`・`prev`・`all`）に落とす。5A の使用は 121（next）・133（prev）・147（all）だけ |

#### 4-3. `EffectKind` の整理

初版の 25 種のうち、5A で**変わる**のは次のとおり（他は据え置き）。

| `EffectKind` | 変更 |
| --- | --- |
| `CHARM_POWER` | 廃止。157 の「2 ラウンド目以降なら +1」は `POWER_SELF_BONUS`（`rule = ROUND_AT_LEAST`、`round = 2`、`amount = 1`）で表し、探査力変動（p2）の記述子にする（§6-4）。印刷の探査力は 0 |
| `POWER_REFERENCE` | 「1 枚目なら +1」を削除し、`max` を持つ（119） |
| `POWER_REWRITE` | `target`（`next`・`all`）、`fameChangeExempt`、`lacksPowerChange`（147: 探査力変動を持たないカードだけ）、`supersetOf` |
| `POWER_NEGATE` | 同じ。ただし対象のカードの探査力変動が発動していないとき（121 に止められた）は働かない（Q348） |
| `POWER_SELF_BONUS` | `max`・`per` を足す。`rule` の増減は §4-4 |
| `FAME_BONUS` | `per`（N 枚につき）を足す。`HAS_CARD`（148 の Unknown）を使わなくなる |
| `ACQUIRE_EXCLUDE_PREP`・`EXCLUDE_FROM_DECK` | 除外先が除外場（§8-3） |
| `LOCK_ROW_CARD` | 記述子を 1 つにする（108）。探査中の記述子は消す |
| `COPY_DRAW_EFFECT` | `optional = true`。解決の位置は借りた効果の優先度（§5-5） |
| `ADD_PILE_TOP_TO_ROW` | `trigger = Exploring`、`exploringStage = START_ACTION`、`priority = 3` |
| `COST_MODIFIER` | `amount` が -2（115）になる。`this_turn_only` と `trigger = Exploring`・`exploringStage = START_ACTION`（115） |
| `EXPLORE_BAN` | `scope`・`symbols` の代わりに `max_cost`（130）も受ける |
| `FREE_ACQUIRE` | 候補の条件を `max_cost`（136）にする |
| `SWAP_ROW_WITH_DECK_TOP` | シャッフルしない・獲得ではない（138） |
| `ATTACH_CARD` | 名声も加える（146） |
| `MARK_TOP_AFTER_SHUFFLE` | `only_phase` を外す（143） |

#### 4-4. `POWER_SELF_BONUS` の rule と上限

017 §5.3 の上限と「N 枚につき」を、パラメーターで持つ。計算は `Flow/PowerMod.php` の `bonus()`（`switch ($rule)`）。

| key | カード | rule | 追加するパラメーター | 計算 |
| --- | --- | --- | --- | --- |
| `gamble_charger` | 104 | `INDEX_IN_PREP` | `max = 5` | `min(5, 準備場の N 枚目の N)`（N は横向きを含む並びの位置） |
| `knowledge_database` | 134 | `PREP_COUNT` | `max = 5`, `amount = 1` | `min(5, 準備枚数)`（横向きを含む。F）|
| `pedal_generator` | 123 | `COUNT_SYMBOL`（earth） | `max = 3` | `min(3, 準備場の[地球]を持つカード数)`（横向きを数えない） |
| `solar_array` | 124 | `COUNT_SYMBOL`（solar） | `max = 2` | 同上 |
| `upgrade_parts` | 135 | `KIND_COUNT` | `max = 3` | `min(3, 準備場の宙域の種類数)`（6 種。お守り・Unknown は数えない。Q992。2026-12-21 までカードの文は「所属」。旧 Q805） |
| `unbreakable_mirror` | 119 | `POWER_REFERENCE` | `max = 4` | `min(4, 直前の探査力)`。直前が無い（1 枚目）なら 0 |
| `safe_voyage_charm` | 157 | `ROUND_AT_LEAST` | `round = 2`, `amount = 1` | ラウンド数が 2 以上なら +1 |
| `patriot_robot` | 117 | `HAS_SUBTYPE_IN_PREP` | `subtype = flag`, `amount = 3` | 準備場に[国旗]があれば +3 |
| `relay_camera` | 118 | `HAS_SUBTYPE_BEFORE` | `subtype = crew`, `amount = 2` | このカードより前に[乗組員]があれば +2 |

名声変動（`FameModifiers`）の「N 枚につき」: `floor(数 / per)`。123 は地球の枚数 / 2、124 は太陽系の枚数 / 2、135 は宙域の種類数 / 2（種類は 6 種。2026-12-21 までカードの文は「所属」）。142 は組の数（`min(太陽系の枚数, 天の川の枚数)`。アイコンの数で数える。Q064・Q142）。144 は「お守りを保持していれば +1」。端数は切り捨て【確認】（017 のエッジケース「割り切れない分を数えない」）。

#### 4-5. 初版の列挙との対応表

| 初版（`DrawLevel`） | 優先度 | 備考 |
| --- | --- | --- |
| `P0` | 6 | 154 |
| `P1` | 5 | 140・153 |
| `P2` | 4 | 145 |
| `P2A` | 5 | 146。140・153 と同じ優先度になり、席順（R2）で並ぶ |
| `Copy` | （借りた効果の優先度） | 111。自分の優先度は 2 |
| `P3` | 3 | 127 |
| `P4` | 3 | 138 |
| `P5Seq` | 3 | 108 |
| `P5Sim` | 2 | 105・109・110・112・120・137・149・152 |
| `P6` | 1 | 128・132・150 |

| 初版（`PowerModStage`） | 優先度 | 備考 |
| --- | --- | --- |
| `Rewrite` | 4 | 121・147 |
| `Negate` | 3 | 133 |
| `Own` | 2 | ほとんど。ただし 125 は 1 |
| `Reference` | 1 | 119、125 |

【確認】017 §3.5 の表と一致する。探査中・獲得時・名声変動は、初版は優先度を持たなかった。CSV の `p` が持つ（113 だけ 3、他は 2）。

### 5. 優先度エンジン

#### 5-1. 共通の部品

016 §3-3 の R1〜R11 を、次の部品で実装する。DB・BGA に依存しない純粋な関数にして、`tests/Unit/` で直接試す。

| 部品 | 内容 | 初版の対応 |
| --- | --- | --- |
| `Flow/PriorityOrder::players(seatOrder, amuletHolder): list<int>` | **お守りの持ち主を先頭に、席順（時計回り）**で並べる（R2）。持ち主がいなければ席順のまま | `DrawRules::farthestFirst`（持ち主が最後・遠い人から）を**削除**する。向きが逆になる |
| `Flow/PriorityOrder::explore(...)` | 探査手番の第 3 条件（持ち主から時計回りに近い人）。**同じ向き**なので、`ExploreOrder::distance` と同じ計算を共用してよい（初版は「関数を共用しない」としていたが、向きが同じになるので共用する） | `ExploreOrder::distance` |
| `Flow/EffectOrder::autoBest(...)` | 同じ優先度の自分の探査力変動を、探査出力が最大になる順に並べる（No.11。§6-3） | （新） |
| 優先度の表（`Flow/DrawPriorities`） | 優先度 → その優先度を解決する処理（§5-3） | `DrawResolver::advance()` の `match` |

#### 5-2. ドロー時の解決エンジン（状態 30）

初版の `DrawResolver` は、グローバル値 `resolve_level`（P0〜P6 と待ちの状態）をカーソルにして、レベルごとの `stepXxx()` を進めた（【実測】`DrawResolver::advance()`）。新しい形は次のとおり。

**カーソル**: グローバル値 `resolve_cursor`（JSON）= `{ "p": 6〜1 または 0（開始前）, "wait": null | "pod" | "copy" | "wormhole" | "laser" | "simul" }`。`Data/ResolveLevel` の enum は削除し、`Data/ResolveCursor`（値クラス）にする。

**キュー**（`resolve_entry`。§11-2）: 1 行 = 1 つの解決対象。初版の `drawn`・`attached` に、`borrowed`（観測衛星が借りた効果）を足す。

| 状態（`status`） | 意味 |
| --- | --- |
| `pending` | まだ解決していない（止められうる） |
| `done` | 解決した |
| `stopped` | 止められた（発動しない） |
| `returned` | カードが準備場を離れた（暴走転送ポッドで戻された）。まだ解決していなかった効果は発動しない（R9）。すでに解決した効果は取り消さない |

（初版の `valid` は廃止する。初版は優先度 P1 の全員同時の判定で `pending → valid / invalid` にしていたが、新しい形は 1 つずつ逐次に判定するので、`pending` のまま持つ。）

> **実装との差・確認（2026-12-13、#91）**: (1) 戻して引き直す効果（109・112）で、まだ解決していない**自分の**引いたカードが準備場を離れたときも、その行は `returned` にする（`DrawResolver::syncReturned`。R9 の読み。145 で他の人に戻されたときだけではない）。(2) 付加カード（146）・借りた効果（111）の行を、止める効果（140・153）に通すかの判定は、付加カード・コピー元のシンボルではなく**引いたカード（付け先の 146・借りた側の 111）のシンボル**で行う（`rootOf`。016 No.7）。上の「判定のシンボル」と同じ。

**解決の手順**【提案】。擬似コードで書く。`order = PriorityOrder::players(seatOrder, amuletHolder)` は、状態 30 に入るたびに、そのときのお守りの持ち主で数える（R11。ドロー時は準備フェイズなのでお守りは動かない）。

```text
enqueue(drawn):
  1. 全員の引いたカードを、効果の有無によらず行にする（145 の対象判定に使う）
  2. 行の順は order の順（同じ人の中は引いた順）
  3. 効果を持たない行（priority が null）は status = done にする
  4. draw_filters = []（有効な止める効果の記録）
  5. cursor = {p: 6, wait: null}

advance():
  for p in 6, 5, 4, 3, 2, 1:                       # cursor.p から再開
    loop:
      e = pending のうち priority(実効) == p の最初の行（order の順、同じ人は seq の順）
      if e == null: break
      resolve(e)                                   # 5-3 の表
      if resolve が選択の待ちを返す: return（cursor.wait を書く）
  最後に records を確定し、キューを空にして 'done' を返す
```

`resolve(e)` は、行の `kind` で振り分ける（5-3）。**同じ優先度の中は `order` の順**（R2）。自分の効果どうしの順は自動（5A の STANDARD では、同じ人の同じ優先度の行は 1 組しかない: 何かの部品とその付加カードが両方 5 のとき。ホスト → 付加カードの順に固定。§5-6）。

**借りた効果（R8）**: 何かの部品（146）の付加カード、観測衛星（111）のコピー元は、**借りた効果の優先度**で解決する。借りた時点の優先度 `p` と借りた効果の優先度 `q` について:

- `q >= p`: その場で `resolve` する（さかのぼらない。借りた効果が止める効果でも、止めるのは**まだ解決していない行だけ**）。
- `q < p`: 行を `pending`（実効優先度 `q`）で追加し、カーソルが `q` に来たときに解決する。

**止める効果（R5）**: `DrawSuppression` の行（140・153）を解決するとき、`pending` の全ての行（自分の行を含む。ただし 140 は自分の行も絞る。初版の `applyFilters` と同じ）を `suppressRule` で判定し、通らなければ `stopped` にして通知 N9 を出す。その後、`draw_filters` に追記する。**あとから行が追加されたとき**（付加カード・借りた効果）も、追加の時点で `draw_filters` に照らして判定する（Q140: 先に解決した止める効果は、さかのぼらないが、まだ解決していない行には効く）。優先度 6 の行は止めない（R5。054 が `pending` の間は 6 が最初に解決されるので、そもそも判定の対象にならない）。

**判定のシンボル**: `DrawRules::passes` は据え置く。付加カードの行は、ホストの引いた時点のシンボルで判定する（016 No.7）。

#### 5-3. 優先度ごとの処理

【提案】5A で現れるカードの処理。`kind` の列は `EffectKind`。

| 優先度 | カード（key） | kind | 処理 |
| --- | --- | --- | --- |
| 6 | 154 `big_bang_seed` | `NEXT_CHOICE_RESTRICTION`（`FORCE_DRAW`） | 解決した時点で `next_choice_records` に記録する（取り消さない）。**145 で戻されても残る**（016 No.4・Q393）。初版の `force_draw_tmp`・`forceDrawEntry()` による後の取り消し（010 H2）を削除する |
| 5 | 140 `signal_jammer`・153 `superflare_trigger` | `DRAW_SUPPRESSION` | `order` の順に 1 つずつ。止められていなければ、まだ `pending` の行を絞り、`draw_filters` に追記する。**先に解決した方が後を止める**（Q141） |
| 5 | 146 `mystery_part` | `ATTACH_CARD` | 山札の上 1 枚を横に置き、行を足す（付加カード。借りた効果）。山札が 0 枚なら何もしない |
| 4 | 145 `runaway_teleport_pod` | `RETURN_DRAWN_CARD` | 状態 31 で、対象の全員が**同時・非公開**に決める（016 No.5）。戻す人は、引いたカードを山札に戻してシャッフルし、**1 枚補充**する（ドロー時は働かない。Q144）。戻したカードの `pending` の行は `returned`。すでに `done` の行は取り消さない |
| 3 | 127 `fuel_overflow` | `EXTRA_PREPARE_FINISHED` | 準備終了している人全員が 1 枚補充（ドロー時は働かない）。山札が 0 枚の人は補充しない |
| 3 | 138 `pocket_wormhole` | `SWAP_ROW_WITH_DECK_TOP` | 状態 33。山札の上を表にして全員に見せる。同じコストの列のカードと入れ替えてもよい。入れ替えたら山札の上に残し、**シャッフルしない**。入れ替えは獲得ではない（獲得時は発動せず、1 ラウンドの獲得にも数えない）。入れ替えなければ山札の上に戻す |
| 3 | 108 `laser_sight` | `LOCK_ROW_CARD` | 状態 34。列の 1 枚（Unknown 除く）を選び、`locked_card` に記録する（このラウンドのあいだ、自分だけが獲得できる） |
| 2 | 105・109・110・112・120・137・149・152 | `DECK_TOP_PEEK`・`RETURN_AND_REDRAW`・`DECK_SEARCH_TO_TOP` | 他の人に影響しないので全員**同時**（R4）。状態 35。ただし観測衛星（111）の行が間にあるとき、そこで区切る（§5-4） |
| 2 | 111 `observation_satellite` | `COPY_DRAW_EFFECT`（任意） | 状態 32。コピー元は**この位置（優先度 2）で選ぶ**（016 No.6）。「使わない」も選べる（Q329）。選んだら借りた効果の行を作り、5-2 の R8 で解決する |
| 1 | 128・132・150 | `NEXT_CHOICE_RESTRICTION`（`DRAW_ONLY`・`STOP_ONLY`・`LATE_CHOICE`） | `next_choice_records` に記録する。全員同時（自分にだけ作用） |

> **実装との差（2026-12-13、#91）**: 138 の入れ替えで、108 が予約した列のカード（`locked_card`）が列を離れたら、**予約は終わる**（`locked_card` を空にする。`DrawResolver::wormhole`）。他の人が予約したカードも入れ替えられる（Q125。入れ替えは獲得ではないので予約に止められない）。

#### 5-4. 優先度 2 の区切り（同時と逐次）

R4 は「他の人に影響しない効果は全員が同時に解決してよい」。ただし観測衛星（111）は借りた効果が他の人に作用しうる（153 を借りれば、まだ解決していない他の人の行を止める。Q339）。**優先度 2 は次のように区切る**【提案】。

1. 優先度 2 の `pending` の行を `order` の順に並べる。
2. 先頭から、観測衛星の行の**手前まで**を 1 つの同時の組にする。状態 35 で全員が同時に解決する（選択が要る行がなければ状態に入らず自動）。
3. 観測衛星の行は単独で解決する（状態 32 → 借りた効果の解決）。
4. 残りを同じ手順で続ける。

5A の STANDARD で観測衛星は 1 枚（111）なので、区切りは最大 1 か所。5C で他の「借りる」「他の人に作用する優先度 2」が増えたら、区切りの条件（`EffectDefinition::interferes()`。5A は `kind == COPY_DRAW_EFFECT` だけ）を足す。

#### 5-5. 観測衛星（111）の借りた効果

初版は `ResolveLevel::Copy`（010 K1: P2a の直後にコピー元を選び、コピー元のレベルで解決）。新しい形は 5-2 の R8 に従う。

| 項目 | 初版 | 新しい形 |
| --- | --- | --- |
| コピー元を選ぶ位置 | P2a の直後（P3 の前） | 優先度 2 の位置（5-4 の区切り） |
| 解決の位置 | コピー元のレベル（024 なら P3 の位置） | コピー元の優先度が 2 以上ならその場。1 なら優先度 1 まで待つ |
| 任意 | 強制 | 任意（Q329） |
| 候補 | 探査列の太陽系・天の川のカードのうち、ドロー時の効果を持つもの | 同じ。整備中(ドロー時)は候補外（Q126。5C） |
| 「直前」を使う効果 | — | 111 の直前のカードが対象（Q429） |

コピー元が優先度 3 の 127・138・108 のとき、初版は P3 の位置（P2a の後）、新しい形は優先度 2 の位置でその場。コピー元が 5 の 140・153 のときも、その場で解決し、止めるのは**まだ解決していない行だけ**（Q339）。コピー元が 6 の 154 のとき、記録はその場で確定する（取り消されない）。

> **実装との差（2026-12-13、#91）**: コピー元の候補は**太陽系・天の川のカードだけ**（`DrawResolver::copyCandidates`）なので、STANDARD では妨害電波発信機（140）・スーパーフレア誘発装置（153）・ビッグバンの種（154）は 111 の候補にならない（所属がおとめ座・ラニアケア）。上の「140・153・154 をコピー」の場面（E-4 など）は 5A では起きない（5C で候補が広がるなら再確認する）。優先度の違う効果を借りる経路は、思い出のアルバム（128。優先度 1。優先度 1 まで待つ）とレーザー照準器（108。優先度 3。その場で解決）で確かめている（`DrawResolverTest::testSatelliteCopiesAnPriorityOneEffectAndWaitsForPriorityOne`・`testSatelliteCopiesLaserSightAndResolvesItInPlace`）。

#### 5-6. 同じ人の同じ優先度の行（R3）

【実測】5A の STANDARD で、1 回のドローで同じ人に同じ優先度の `pending` の行が 2 つになるのは、何かの部品（146、5）の付加カードが 140・153（5）のときだけ。ホストの行 → 付加カードの行の順で固定し、順の選択は求めない。ほかの組（例: 146 の付加カードが 111 の 2）は優先度が違う。

【提案】この性質（「同じ人の同じ優先度が 2 つ以上になるのは、ホストと同じ優先度の付加カードだけ」）を、全カードの組を列挙するユニットテストで保証する（§13-1）。5C で崩れたら、016 §7 の「順で結果が変わるときだけ順を選ばせる」を実装する（`EffectDefinition::orderSensitive`）。

#### 5-7. プレイヤーが選ぶ状態（006 の差分）

| 状態 | 初版 | 新しい形 |
| --- | --- | --- |
| 30 `DrawResolve` | P0〜P6 のカーソル | 優先度 6〜1 のカーソル（§5-2） |
| 31 `ReturnPodDecision` | 同時・非公開。決定後に 043 を適用 | 変更なし（016 No.5）。適用後に 054 を取り消さない |
| 32 `CopySourceChoice` | 強制。位置は P2a の直後 | 任意（`actSkipCopy` を足す）。位置は優先度 2。ゾンビは「使わない」 |
| 33 `WormholeChoice` | 山札をシャッフル。獲得時があれば 44 へ（`acquire`） | シャッフルしない。獲得時は発動しないので 44 へ行かない。`acquire` の遷移は 5A では使わない（5C の準備フェイズの獲得のために残す） |
| 34 `LaserSightChoice` | P5-順番 | 優先度 3 の位置（`order` の順） |
| 35 `SimultaneousEffects` | P5-同時 | 優先度 2 の同時の組（5-4） |

状態の ID と遷移の名前は変えない（006: 本番稼働後は値を変えない）。

> **実装との差（2026-12-13、#91）**: 34 `LaserSightChoice` で予約した列のカードを 33 `WormholeChoice` で入れ替えたら、予約は終わる（§5-3 の注記）。他の人が予約したカードも入れ替えられる（Q125）。

### 6. 探査力変動（011 の置き換え）

#### 6-1. 初版の構造と、残すもの

初版の `PowerMod::apply()` は、準備場の表向きのカードに、S1 書き換え → S2 無効化 → S3 自身 → S4 参照の 4 段を順に適用した（【実測】`Flow/PowerMod.php`）。新しい形は、段を**優先度 5・4・3・2・1** に置き換える。012 の「探査出力は探査フェイズの初めに 1 回だけ決める」（016 No.23 の確定）は変えない。準備中の表示（`outputNow`）は、同じ計算を準備の途中の準備場で行う。

| 初版 | 新しい形 |
| --- | --- |
| S1（019・048）→ S2（030）→ S3 → S4（031） | 優先度 5（5A は何もしない）→ 4（121・147）→ 3（133）→ 2（足し引き。お守りを含む）→ 1（119・125） |
| 準備場の左から S3 を評価 | 同じ優先度の中の順は §6-3 |
| 019 は 030 の無効化を妨げない（011 C2・No.2）。030 が 019 の結果を上書きする（`ignoresBlock`） | 鉱石ミキサー（4）が直後の探査力変動を止めるので、直後が核熱ブースター（3）なら核熱ブースターは働かず、鉱石ミキサーは 0 にならない（Q348） |
| `absorbedBy`: 048 があれば 019 を処理しない | `supersetOf`（R6）: 上位互換の効果は、同じ優先度で止められない |
| お守りの探査力は `CHARM_POWER` で別計算 | お守りの探査力変動（157）は優先度 2 の効果。**合計に足してから半減**する（016 No.13・Q408） |
| 「1 枚目なら +1」（031） | 削除（119） |

#### 6-2. 計算の手順

【提案】`PowerMod::apply()` の新しい形。入力は `PrepCardInput` の並び（準備した順。横向きは末尾）、ラウンド数、お守りの持ち主か、左隣の準備枚数。出力は、カードごとの探査力と、準備場の外から足す値（お守りの探査力変動）。

```text
nodes = 準備場の各カード（付加カードがあれば 1 つの node に合成: 探査力・名声・所属・効果を足す。Q128・Q410）
        # 2026-12-13 注記（I-23d）: 付加カードの種別（国旗・乗組員）も node の種別に入れる（Q411）。117・118 が数える
live  = 横向きでない node（横向きは所属・探査力・効果を数えない。F）
power[i] = node の印刷の探査力 + 付加カードの探査力（live のみ。横向きは 0）
active[i] = true                                    # その node の探査力変動が発動するか
extra = 0                                           # お守りの探査力変動

for p in 5, 4, 3, 2, 1:
  effects = live の node の探査力変動の効果（active[i] のもの）のうち priority == p
            ＋ お守りの探査力変動のうち priority == p
  順を決める（§6-3。同じ人の同じ優先度の効果の並べ替え）
  順に apply する:
    p == 5: 5A は空（5C: 他の人の探査力変動の上昇を止める）
    p == 4 の POWER_REWRITE:
        対象（next: 直後の live の node／all: 探査力変動も名声変動も持たない live の全 node）のうち、
        fameChangeExempt の効果は名声変動を持つ node を除く
        対象 t について: power[t] = fame[t]; active[t] = false（探査力変動を発動させない）
        ただし対象 t の効果が supersetOf にこの効果の key を含めば、t は止められない（power[t] = fame[t] にはするが、active[t] のまま）。
        この判定は、対象の node の本体のカードの効果だけで行う（付加カードの効果は見ない。Q410 の note）
    p == 3 の POWER_NEGATE: 直前の live の node の power = 0、active = false（この効果の node が active のときだけ）
    p == 2 の POWER_SELF_BONUS: power[i] += bonus(...)（§4-4。max を適用）
        お守りの効果は extra += bonus（持ち主だけ）
    p == 1 の POWER_REFERENCE（119）: power[i] += min(max, 直前の live の node の現在の power)
    p == 1 の POWER_SELF_BONUS（125）: 同じ（左隣の準備枚数と比べる）
total = Σ power[i] + extra
```

- 「active」は、その node の**探査力変動の効果が発動するか**。121 に止められた node は、それより優先度が低い（p ≤ 3）自分の効果が働かない。優先度が同じ（p = 4）の効果は、R6（上位互換）以外は止められうる。
- 147 の「探査力変動を持たない」は、**付加カードを合わせた node が探査力変動の効果を 1 つも持たない**ことで判定する（Q482）。持つかどうかは印刷の効果で決め、発動の有無（active）では決めない。
- 133 は、直前の node が 121 に止められていないとき（その node が `active` のとき）だけ、直前を 0 にする、ではない。**133 の node 自身が active のとき**だけ働く（Q348: 121 の直後に 133 が来ると、133 の探査力変動が発動しないので、直前の 121 は 0 にならない）。
- 横向きの node は live に入らない。準備枚数（104・134・125）は横向きを数える（`count($nodes)`、`$live[$pos] + 1`）。

#### 6-3. 同じ優先度の自分の効果の順（016 No.11）

016 は「持ち主に順を選ばせず、探査出力が最大になる順をサーバーが自動で選ぶ」と決めた。【提案】

1. 1 人の 1 回の計算で、同じ優先度の `POWER_REWRITE`・`POWER_NEGATE`・`POWER_REFERENCE` などの**順に依存しうる**効果（`EffectDefinition::orderSensitive`。5A: 優先度 4 の 121・147）が 2 つ以上あるとき、全ての順列を試す。
2. 試す順列は、効果を (出所の並び: 準備場のカード自身 → 準備場の他のカード → 整備場 → お守り（Q086）、準備場の位置、効果の添字) の順に並べたものを辞書順に列挙する。**候補数の上限は 720**（6 個の順列）。個数が 7 以上なら、上限を超えるので、辞書順の最初の 1 通りだけを使い、`warning` を日誌に出す（5C の ABYSS で超えるかは 021 で確かめる。N-6）。
3. 各順列について、5・4・3・2・1 の全ての優先度の処理を行って `total` を求める（優先度ごとに順列の組があるときは、優先度の高い方から貪欲に決める: 優先度 4 の順は、後の優先度は辞書順の既定で評価して決める）。
4. `total` が最大の順列を使う。**同じ値のときは辞書順で最初のもの**（毎回同じになる）。
5. 順に依存しない効果（優先度 2 の足し引きのどうしなど）は並べ替えない（Q086）。
6. **止める効果（鉱石ミキサー。`EffectDefinition::stopsPowerChange()`）は、同じ優先度のほかの自分の効果より先に解決する**（revision の `docs/priority.md` の探査力変動の行、Q513・Q410）。順列を試すのは、止める効果の組の中と、それ以外の組の中。止める効果の組を先に決め（そのとき残りは辞書順で評価する）、次にそれ以外の組を決める。止める効果どうし（121 が 2 枚）の順は裁定がなく、**暫定で最大になる順**とする。

【実測】STANDARD で順に依存しうるのは、同じ人の優先度 4 の 121・147 の 1 組だけ（2 通り）。147 が準備場のカード自身なら、R6 により 147 は止められないので、121 → 147 の順でも 147 → 121 の順でも結果は同じになる。しかし 147 が付加カード（何かの部品の横）のときは R6 が働かず（判定は本体のカードだけ）、147 を先に解決すると乗組員などを書き換えてしまい、121 に止められた結果（Q410）と食い違う。そのため手順 6 で止める効果を先に解決する。手順 1〜4 の順列の探索を実装するのは、5C で組が増えるため（英雄像・怨念の鏡・桂冠詩人。Q513・Q514）。

#### 6-4. 呼び出し側の変更

| ファイル・関数 | 変更 |
| --- | --- |
| `Flow/ExploreOutputCalculator::total` | `PowerMod::apply` の戻り値に `extra`（お守りの探査力変動）を含め、`total` に足す。`charmPower()` を削除（`ExploreOutput::charmPower` も） |
| `Flow/ExploreOutput::now / decided` | 引数の `charmPower` を取り除き、合計（お守り込み）を半減する（`floor(total / 2)`、下限 0）。016 No.13 の確定どおり、お守りの +1 は半減の前 |
| `Flow/PowerModNode` | `active`・`hasPowerChange`・`fame`・`subtypes` を持つ。`hasFameMod` は `hasFameChange` に改名 |
| `Flow/PowerMod::node` | 付加カードを合成するとき、探査力変動の効果の有無・名声変動の有無も合わせる |
| 準備中の表示 | `outputNow` は、探査出力（半減なし）を同じ計算で出す。ただし、まだ決まっていないので、準備失敗の半減の予告は出さない（初版の 009 §8.3 のとおり） |

【確認】016 No.23: 探査力変動の評価は探査フェイズの初めの 1 回で、STANDARD に準備中の探査力を読む効果はない。

### 7. STANDARD 58 種の効果（カード別）

#### 7-1. 全 58 種の対応表

列: ID（改訂版。017 §2）、key（§3。017 §4.1 の暫定識別子）、名前、発動条件と優先度（017 §4.2。CSV の `t`・`p`）、いまの実装の種別と段（初版の番号。`CardDefinitions.php` を読んで抜き出した【実測】。「種別」は `EffectTiming`: `ON_DRAW`・`ON_EXPLORE`・`DURING`・`POWER`・`FAME`・`ACQ`）、どう変えるか。**変更なしの行も載せる**。

| ID（改） | key | 名前 | 発動条件（p）【確認】 | いまの実装（初版番号: 種別/段）【実測】 | どう変えるか【提案】 |
| --- | --- | --- | --- | --- | --- |
| 101 | `flag` | 国旗 | — | 001: — | 効果なし。数値・所属は同じ |
| 102 | `crew` | 乗組員 | — | 002: — | 効果なし。数値・所属は同じ |
| 103 | `starter_ship` | 初期探査船 | — | 003: — | 効果なし。数値・所属は同じ |
| 104 | `gamble_charger` | ギャンブルチャージャー | `power-change`(2) | 018: `POWER:PowerSelfBonus/Own` | `POWER_SELF_BONUS`(`INDEX_IN_PREP`) に上限 `max`=5 を足す（`PowerMod::bonus`） |
| 105 | `robot_arm` | ロボットアーム | `draw`(2) | 005: `ON_DRAW:DeckTopPeek/P5Sim` | `drawLevel` を `priority` に置換するだけ。挙動は同じ |
| 106 | `torn_map` | 破れた地図 | `exploring`(2) | 006: `DURING:CostModifier` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 107 | `colony_camp` | コロニーキャンプ | `gain`(2) | 004: `ACQ:AcquireExcludePrep` | 除外先を除外場（`Zone::Void`）へ（`CardRemoval`）。ほかは同じ |
| 108 | `laser_sight` | レーザー照準器 | `draw`(3) | 007: `ON_DRAW:LockRowCard/P5Seq`<br>`DURING:LockRowCard` | 記述子 2 つ（ドロー時と探査中）を、ドロー時 1 つ（p3）に。予約の強制は `globals.locked_card` が担う |
| 109 | `fickle_drill` | 気まぐれなドリル | `draw`(2) | 009: `ON_DRAW:ReturnAndRedraw/P5Sim` | `drawLevel` を `priority` に置換するだけ。挙動は同じ |
| 110 | `lean_dev_manual` | 効率的な開発マニュアル | `draw`(2) | 010: `ON_DRAW:DeckTopPeek/P5Sim` | `drawLevel` を `priority` に置換するだけ。挙動は同じ |
| 111 | `observation_satellite` | 観測衛星 | `draw`(2) | 008: `ON_DRAW:CopyDrawEffect/Copy` | `optional` にする（Q329）。解決の位置は借りた効果の p（R8）。コピー元は p2 の位置で選ぶ（016 No.6）。整備中(ドロー時)は候補外（5C） |
| 112 | `recycler` | リサイクル装置 | `draw`(2) | 014: `ON_DRAW:ReturnAndRedraw/P5Sim` | `drawLevel` を `priority` に置換するだけ。挙動は同じ |
| 113 | `wide_area_radar` | 広範囲レーダー | `exploring`(3) | 011: `ON_EXPLORE:AddPileTopToRow` | `ON_EXPLORE` を `exploring`（手番の初めの行動 `START_ACTION`）に。p3 |
| 114 | `towable_container` | 牽引可能コンテナ | `exploring`(2) | 012: `DURING:AdditionalExplore` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 115 | `local_map` | 局所的な地図 | `exploring`(2) | 013: `ON_EXPLORE:CostModifier` | `ON_EXPLORE` を `exploring`（`START_ACTION`）に。p2。コスト -1 を -2 に |
| 116 | `rover_probe` | ローバー探査機 | `exploring`(2) | 015: `DURING:CostModifier` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 117 | `patriot_robot` | 愛国ロボット | `power-change`(2) | 016: `POWER:PowerSelfBonus/Own` | 名声 2 → 1（データのみ）。[国旗] は種別 `subtype=flag` で判定 |
| 118 | `relay_camera` | 中継カメラ | `power-change`(2) | 017: `POWER:PowerSelfBonus/Own` | [乗組員] は種別 `subtype=crew` で判定 |
| 119 | `unbreakable_mirror` | 割れない鏡 | `power-change`(1) | 031: `POWER:PowerReference/Reference` | p1。「1 枚目なら +1」を削除し、上限 `max`=4 を足す（`PowerMod` の参照の段） |
| 120 | `solar_survey_manual` | 太陽系探査マニュアル | `draw`(2) | 020: `ON_DRAW:DeckSearchToTop/P5Sim` | `drawLevel` を `priority` に置換するだけ。挙動は同じ |
| 121 | `ore_mixer` | 鉱石ミキサー | `power-change`(4) | 019: `POWER:PowerRewrite/Rewrite` | 名声 2 → 4。p4。直後の探査力変動を止める範囲に核熱ブースターを含める（Q348）。`absorbedBy` を `supersetOf` に置換 |
| 122 | `virgo_cluster_map` | 乙女座銀河団の地図 | `exploring`(2) | 021: `DURING:CostModifier` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 123 | `pedal_generator` | 人力発電機 | `power-change`(2)<br>`fame-change`(2) | 032: `POWER:PowerSelfBonus/Own`<br>`FAME:FameBonus` | 名声 0 → 1。探査力に上限 3。名声変動を「地球 2 枚につき」（`per`=2）に（`FameModifiers`） |
| 124 | `solar_array` | 太陽光発電設備 | `power-change`(2)<br>`fame-change`(2) | 033: `POWER:PowerSelfBonus/Own`<br>`FAME:FameBonus` | 名声 0 → 1。探査力に上限 2。名声変動を「太陽系 2 枚につき」に |
| 125 | `microsatellite` | 小型衛星 | `power-change`(1) | 022: `POWER:PowerSelfBonus/Own` | 段階 `Own` を p1 に。結果は同じ（準備枚数だけを読む） |
| 126 | `trusty_joystick` | こだわりの操縦桿 | `power-change`(2) | 023: `POWER:PowerSelfBonus/Own` | 探査力の印 `*` は表示のみ。挙動は同じ |
| 127 | `fuel_overflow` | 溢れ出る燃料 | `draw`(3) | 024: `ON_DRAW:ExtraPrepareFinished/P3` | p3。補充の対象は「準備終了している人」。016 No.9 で準備終了が残るので、強制ドローした人も含む |
| 128 | `memory_album` | 思い出のアルバム | `draw`(1) | 028: `ON_DRAW:NextChoiceRestriction/P6` | 名声 4 → 3（データのみ）。p1 |
| 129 | `clouded_telescope` | 曇った宇宙望遠鏡 | `exploring`(2) | 025: `DURING:ExploreBan` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 130 | `brute_engine` | 大振りエンジン | `exploring`(2) | 026: `DURING:ExploreBan` | `EXPLORE_BAN` の対象を「所属」から「実効コスト 4 以下」（`max_cost`=4）に。列・探査山札の上・Unknown とも実効コストで判定 |
| 131 | `expiring_space_food` | 賞味期限が近い宇宙食 | `exploring`(2) | 027: `DURING:CostModifier` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 132 | `safety_lock` | 安全装置 | `draw`(1) | 029: `ON_DRAW:NextChoiceRestriction/P6` | p1。挙動は同じ |
| 133 | `nuclear_booster` | 核熱ブースター | `power-change`(3) | 030: `POWER:PowerNegate/Negate` | p3。鉱石ミキサー（p4）に止められたら働かない（Q348） |
| 134 | `knowledge_database` | ナレッジデータベース | `power-change`(2) | 044: `POWER:PowerSelfBonus/Own` | 名声 4 → 3。探査力に上限 5 |
| 135 | `upgrade_parts` | アップグレードパーツ | `power-change`(2)<br>`fame-change`(2) | 045: `POWER:PowerSelfBonus/Own`<br>`FAME:FameBonus` | 名声 0 → 1。探査力に上限 3。名声変動を「所属 2 種類につき」に。種類の集合を 6 種に（深淵を足す。5A では 0 枚） |
| 136 | `dust_vacuum` | 粉塵バキューマ | `gain`(2) | 034: `ACQ:FreeAcquire` | `FREE_ACQUIRE` の候補を「実効コスト 4 以下の探査場のカード」に（探査山札の上も可。`FreeAcquireChoice`） |
| 137 | `milky_way_survey_manual` | 天の川探査マニュアル | `draw`(2) | 035: `ON_DRAW:DeckSearchToTop/P5Sim` | 名声 2 → 3。名称変更 |
| 138 | `pocket_wormhole` | 簡易ワームホール | `draw`(3) | 036: `ON_DRAW:SwapRowWithDeckTop/P4` | p3。山札をシャッフルしない。入れ替えは獲得ではない（`acquire_queue` に積まない）。入れ替えなければ山札の上に戻す |
| 139 | `fluffy_bed` | ふかふかのベッド | `exploring`(2) | 037: `DURING:CostModifier` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 140 | `signal_jammer` | 妨害電波発信機 | `draw`(5) | 039: `ON_DRAW:DrawSuppression/P1` | p5。「先に解決した方が後を止める」に（R5）。`DrawRules::passes` は据え置き |
| 141 | `rough_map` | 大まかな地図 | `exploring`(2) | 038: `DURING:CostModifier` | 探査中の常時効果（`ONGOING`）。挙動は同じ |
| 142 | `upgrade_patch` | アップグレードパッチ | `power-change`(2)<br>`fame-change`(2) | 042: `POWER:PowerSelfBonus/Own`<br>`FAME:FameBonus` | 名声 3 → 2（データのみ） |
| 143 | `pioneers_beacon` | 先駆者の道標 | `gain`(2)<br>`power-change`(2) | 040: `ACQ:MarkTopAfterShuffle`<br>`POWER:PowerSelfBonus/Own` | 獲得時の `only_phase=EXPLORE` を外す（017 U-08 の (a)）。探査力変動の「1 枚目」は現在の並びで判定（Q058） |
| 144 | `purification_wand` | 祓串 | `power-change`(2)<br>`fame-change`(2) | 041: `POWER:PowerSelfBonus/Own`<br>`FAME:FameBonus` | 名称のみ変更（key は `purification_wand`）。お守りの保持判定は `AMULET` |
| 145 | `runaway_teleport_pod` | 暴走転送ポッド | `draw`(4) | 043: `ON_DRAW:ReturnDrawnCard/P2` | p4。054 を戻しても強制ドローは残す（016 No.4）。決定は同時・非公開のまま（No.5） |
| 146 | `mystery_part` | 何かの部品 | `draw`(5) | 046: `ON_DRAW:AttachCard/P2A` | 名声 4 → 3。p5。付加カードの名声も加える。140・153 と同じ p5 で R2 の順。付加カードの効果は借りた効果（R8） |
| 147 | `gravity_inverter` | 重力反転装置 | `power-change`(4) | 048: `POWER:PowerRewrite/Rewrite` | p4。対象を「探査力変動を持たないカード」に絞る。持つかは付加カードの効果も合わせて見る（Q482） |
| 148 | `map_to_glory` | 栄光への地図 | `exploring`(2) | 047: `DURING:CostModifier`<br>`FAME:FameBonus` | 名声変動の記述子（デッキに Unknown があれば +3）を削除。名声 2 → 3 |
| 149 | `cosmic_survey_manual` | 宇宙探査マニュアル | `draw`(2) | 050: `ON_DRAW:DeckSearchToTop/P5Sim` | `drawLevel` を `priority` に置換するだけ。挙動は同じ |
| 150 | `time_stopper` | 時間停止装置 | `draw`(1) | 049: `ON_DRAW:NextChoiceRestriction/P6` | p1。挙動は同じ |
| 151 | `zeus_material` | ゼウスマテリアル | — | 051: — | 効果なし。数値・所属は同じ |
| 152 | `scales_of_fate` | 運命の天秤 | `draw`(2) | 052: `ON_DRAW:DeckTopPeek/P5Sim` | `drawLevel` を `priority` に置換するだけ。挙動は同じ |
| 153 | `superflare_trigger` | スーパーフレア誘発装置 | `draw`(5) | 053: `ON_DRAW:DrawSuppression/P1` | p5。140 と同じく R5 |
| 154 | `big_bang_seed` | ビッグバンの種 | `draw`(6) | 054: `ON_DRAW:NextChoiceRestriction/P0` | 名声 6 → 5。p6。記録は p6 の解決時に確定し、145 で戻されても残る（016 No.4） |
| 155 | `black_hole_generator` | ブラックホール発生機 | `gain`(2) | 055: `ACQ:ExcludeFromDeck` | 除外先を除外場へ。「デッキ」に整備場を足す（5C） |
| 156 | `unknown` | Unknown | — | 056: — | 効果なし。数値・所属は同じ |
| 157 | `safe_voyage_charm` | 航路安全のお守り | `power-change`(2) | 057: `POWER:CharmPower/Own` | 探査力 1 → 0。`CHARM_POWER` を廃し、探査力変動 p2「2 ラウンド目以降なら +1」に |
| 158 | `ward_charm` | 厄除けのお守り | `gain`(2) | 058: `ACQ:AcquireExcludePrep` | 除外先を除外場へ。お守りの獲得時（p2） |

件数【実測】: 効果なし 5 枚（101・102・103・151・156）、効果あり 53 枚。効果の段の数は 59（017 §3.4）。

#### 7-2. 変更のある 26 枚（効果 14・数値 13・発動条件／優先度 8・要確認 1・名称 2 の和集合）

017 §5.3 の 26 枚を 1 枚ずつ、実装の変更点（ファイルと関数）・関係する Q&A・確かめるテストで示す。数値だけの変更（117・128・137・142・154）はデータの生成で済むので、末尾の表にまとめる。区分は 017 §5 の記号（E 効果、V 数値、T 発動条件・優先度、C 要確認、R 名称）。

| ID | 名前 | 区分 | 実装の変更（ファイル・関数） | 関係する Q&A | 確かめるテスト（§13） |
| --- | --- | --- | --- | --- | --- |
| 104 | ギャンブルチャージャー | E | `PowerMod::bonus` の `INDEX_IN_PREP` に `max`（5）。探査力の印は表示のみ | Q127・Q128・Q346・Q414・Q482 | `PowerModTest`: 5 枚目以降は +5 で止まる。何かの部品の横に置いたとき +2（Q128） |
| 108 | レーザー照準器 | T | `CardDefinitions` の記述子を 1 つにする。`DrawResolver` は優先度 3 の位置（`order` の順）で `LaserSightChoice` へ。探査中の記述子の削除に伴い `ExplorePhase::costContext` などが `LockRowCard` の探査中の記述子を読んでいないことを確かめる | Q109・Q125・Q349・Q438・Q440・Q445（想定）・Q455・Q459・Q829（想定）・Q830（想定） | `DrawResolverTest`: 108 と 138 が同じドローで重なり、席順で 108 が先のとき、予約した列のカードを 138 で交換できる（Q125・016 No.8） |
| 111 | 観測衛星 | E・T | `CopySourceChoice` に `actSkipCopy`（任意）。`DrawResolver`: コピー元を優先度 2 の位置で選び、借りた効果の優先度で解決（§5-5）。`EffectDefinition::optional = true`。`ResolveEntry` に `origin = borrowed` | Q126・Q329・Q339・Q424・Q427・Q429 | コピー元が 127（3）・140（5）・154（6）・128（1）のときの解決の位置。「使わない」 |
| 113 | 広範囲レーダー | T | `Trigger::Exploring`・`exploringStage = START_ACTION`・優先度 3。`ExplorePhase::usableOnExplore`・`useOnExplore`・`State 42` が、手番の初めの行動を優先度の大きい順に 1 つずつ出す（§8-2） | Q013・Q014・Q377・Q382 | `ExploreEffectsTest`: 113（3）が 115（2）より先に出る。使わなくてもよい |
| 115 | 局所的な地図 | E・T | `COST_MODIFIER` の `amount` を -2 に。`START_ACTION`。優先度 2 | Q001・Q015・Q110・Q317・Q456・Q457・Q853・Q863 | `ExploreEffectsTest`: 115 を使うと手番の間 -2。コストは 0 未満にならない（Q110） |
| 119 | 割れない鏡 | E | `PowerMod`: 参照の段（優先度 1）。「1 枚目なら +1」を削除し、上限 4 | Q127・Q133・Q346・Q414・Q425・Q430 | `PowerModTest`: 1 枚目は 0。直前が 6 でも +4。直前の探査力変動を含む |
| 121 | 鉱石ミキサー | V・T | 名声 4。優先度 4。`POWER_REWRITE` の対象が止まるとき、核熱ブースターの優先度 3 の探査力変動も止まる（`active = false`）。`absorbedBy` を `supersetOf` に | Q022・Q079・Q129・Q327・Q347・Q348・Q394・Q410・Q430・Q482・Q513・Q514 | 121 の直後が 133 のとき 133 = 名声 3、121 = 2（Q348）。121 の直後が 147 のとき 147 は発動する（Q394） |
| 123 | 人力発電機 | E・V | 名声 1。探査力に `max = 3`。`FameModifiers`: 地球の枚数 / 2 | Q129・Q482・Q626 | `FameModifiersTest`: 地球 3 枚で +1、4 枚で +2。`PowerModTest`: 4 枚以上でも +3 |
| 124 | 太陽光発電設備 | E・V | 名声 1。探査力に `max = 2`。名声変動は太陽系の枚数 / 2 | — | 同上 |
| 125 | 小型衛星 | T | 優先度 1。`PowerMod` の `PREP_COUNT_LE_LEFT_NEIGHBOR` を優先度 1 の処理へ | Q775・Q778 | `PowerModTest` の `testTc022LeftNeighborCount` を優先度 1 に合わせて更新（結果は同じ） |
| 130 | 大振りエンジン | E | `CostContext::rowBanned`: 対象を「実効コスト 4 以下」に。探査山札の上・Unknown も実効コストで判定する（探査山札の上は `rowBanned` の対象外だったので、`ExploreRules::targets` で山札の上にも `maxCost` の禁止を適用する） | Q070・Q135・Q136・Q468 | `CostContextTest`: コスト 6 が -2 で 4 になれば探査できない（Q070）。151（コスト 8）は探査できる（Q136）。コスト 2・4 の山札の上は探査できない（Q135） |
| 134 | ナレッジデータベース | E・V | 名声 3。`PREP_COUNT` に `max = 5` | Q346 | `PowerModTest` |
| 135 | アップグレードパーツ | E・V | 名声 1。探査力 `max = 3`。名声変動は宙域の種類数 / 2（旧「所属」）。種類の集合に深淵を足す（5A は 0 枚） | Q044・Q145・Q146・Q992（旧 Q805）・Q821 | `FameModifiersTest` の `testKindCountOf045IgnoresTheCharmAndUnknownBand` を更新 |
| 136 | 粉塵バキューマ | E | `FreeAcquireChoice`・`AcquirePhase`: 候補を「実効コスト 4 以下の探査場のカード」にする（探査山札の上・列。Unknown は 10 なので入らない（裁定 Q559: コストの条件を満たせば Unknown も候補になる。STANDARD では実効コストが 8 までしか下がらず届かない。021 §6-5d））。コストは `CostContext::effective` | Q003・Q004・Q069・Q070・Q125・Q134・Q319・Q386・Q435・Q455・Q465・Q559 | `AcquireEffectsTest`: `testTc0341CandidatesAreSolarOrMilkyWayOnlyAndTheTwoLowPiles` を置き換える。曇った宇宙望遠鏡・大振りエンジンの禁止は効果による獲得を止めない（Q134） |
| 138 | 簡易ワームホール | E・T | `DrawResolver::wormhole`・`wormholeKeep`・`State 33`: シャッフルしない・獲得時を `acquire_queue` に積まない・入れ替えなければ山札の上に戻して表のまま全員に見せる（Q476）。同じ「コスト」は印刷のコスト（017 U-09）。優先度 3 | Q124・Q125・Q139・Q328・Q330・Q413・Q416・Q474・Q476 | `DrawResolverTest`: `testWormholeSwapAndKeep`・`testWormholeKeepShufflesAndReturnsRevealedCard` を更新。`AcquireEffectsTest::testTc036SwappedInRowCardTriggersItsAcquireEffectAfterwards` を削除（獲得時は発動しない）して逆のテストを足す（Q124） |
| 143 | 先駆者の道標 | C | `MARK_TOP_AFTER_SHUFFLE` の `only_phase` を外す（017 U-08 の (a)）。`ReturnPhase::placeBeacons`。「1 枚目」は 016 §3-10 とアーカイブ前の Q060 に従い現在の並びで判定（revision 側は未決定。N-13） | Q003・Q060（アーカイブ。未決定）・Q341・Q359・Q414・Q450・Q535・Q549 | `AcquireEffectsTest::testTc0401AndTcA2BeaconGoesOnTopAfterTheShuffleUnlessExcluded` を維持。`testTcA3BeaconSwappedIntoTheDeckInThePrepPhaseIsNotRecorded` は入れ替えが獲得でなくなったので意味が変わる（削除し、準備フェイズで獲得が起きないことの確認に置き換える） |
| 144 | 祓串 | R | 名称のみ。key は `purification_wand`。`FameModifiers`: お守りの保持判定 | Q449 | `CardTextsTest` |
| 146 | 何かの部品 | E・V・T | 名声 3。`ATTACH_CARD` が名声も加える（`PowerMod::node` の `$fame += ...` は既に加算。`FameTotals` は付加カードを別カードとして数える。準備場の合成は探査力のみ）。優先度 5。`DrawResolver`: 5 の中で `order` の順。付加カードは借りた効果（R8） | Q128・Q140（想定）・Q335・Q361・Q362・Q363・Q400・Q410・Q411・Q412・Q418・Q422・Q424・Q430・Q479・Q482・Q483・Q519 | `DrawResolverTest` の `testExample14*`・`testAttachedSuperflareStopsUnresolvedEffects`・`testAttachedPodLetsOthersReturn` を優先度の順に直す。145 で戻すとき横のカードも一緒（Q400） |
| 147 | 重力反転装置 | E | `POWER_REWRITE` の対象を「探査力変動も名声変動も持たない node」に（`lacksPowerChange`）。付加カードの効果を合わせて持つかを見る（Q482） | Q022・Q347・Q348・Q394・Q410・Q482・Q513・Q514 | `PowerModTest`: 探査力変動を持つカードは書き換えない。何かの部品の横が人力発電機なら効かない（Q482） |
| 148 | 栄光への地図 | E・V | `FAME_BONUS`（Unknown +3）を削除。名声 3 | Q068・Q456 | `FameModifiersTest`: Unknown を持っても +3 にならない。`reads_deck` の対象から外す |
| 157 | 航路安全のお守り | V | 探査力 0。探査力変動 p2（ラウンド 2 以降 +1）。`ExploreOutputCalculator::charmPower` を廃止。名声は印字の値（1）。157 と 158 は表裏の 1 枚（`Zone::Amulet`） | Q077・Q147・Q355・Q385・Q408・Q422・Q432・Q442・Q467・Q515 | `PowerModTest::testE9CharmAddedBeforeHalving`（半減の前に足す）を維持。1 ラウンド目は 0、2 ラウンド目は +1 |

数値のみの変更（`CardDefinitions` の生成で済む）:

| ID | 変更 |
| --- | --- |
| 117 | 名声 2 → 1 |
| 128 | 名声 4 → 3 |
| 137 | 名声 2 → 3（名称も変更） |
| 142 | 名声 3 → 2 |
| 154 | 名声 6 → 5 |

【確認】017 §5.3 の「初版の実装での影響」と一致する。この仕様書で足した点は、130 の探査山札の上への適用、136 の探査山札の上、143 の `only_phase` を外す場合の準備フェイズの確認である。

### 8. フェイズ別の変更

#### 8-1. 準備フェイズ（016 No.9。ビッグバンの種の後は準備終了のまま）

【実測】初版の `PrepClassifier::plan`（054 の記録 `force_draw` があるとき）は、準備終了していた人を `cancelled` に入れ（準備終了を打ち消し）、山札のある人をドロー確定、ない人をストップ確定にして、その後の準備選択にも選択者として参加させた。

新しい形（016 §3-5・No.9）:

| 項目 | 新しい形 |
| --- | --- |
| 準備終了していた人 | 山札があれば**その回だけ**ドロー確定（理由 `bigBang`）。**準備終了のまま**（`prep_finished` を下ろさない）。山札が 0 枚なら何もしない |
| 準備終了していなかった人 | 山札があればドロー確定、なければストップ確定（初版と同じ） |
| その後の準備選択 | 準備終了のままの人は選択者に戻らない |
| 裏向きのカード | ストップした人が裏向きで引くのは、その人がストップを選んだ回だけ。強制ドローの回には引かない。1 人が 2 枚以上になる場面（初版の Q-34）はなくなる |
| 通知 N5 `prepFinishedCleared` | 使わなくなる（送らない）。N2 の `reason = bigBang` は残す |
| 1 人だけがドロー | 強制ドローでも準備失敗（Q373）。初版と同じ |
| 優先度 1 の記録との関係 | 054 の記録がある回は、128・132・150 の記録を無視する（優先度 6 が先。Q338）。初版の H3 と同じ |

**Q048 との関係**【実測・要確認】: Q048（公開済み）は「ビッグバンの種でドローしたカードが思い出のアルバム（128）なら、すでにストップしていた人も、次の準備選択でドローする必要がある」と答える。016 No.9 の「その後の準備選択には参加しない」と食い違いうる。016・017 はこの Q&A に触れていない。【提案】Q048 を取り入れる: 優先度 1 の記録 `draw_only`（128）は、準備終了している人にも適用する（`PrepClassifier::plan` の `$isFinished` の分岐で、`draw_only` があれば `fixed[player] = Draw`、理由 `memoryAlbum`）。`stop_only`（132）は準備終了している人には意味がないので無視、`late`（150）は準備終了している人には適用しない。N-3 で作者に確認する。

**127（溢れ出る燃料）の対象**: 「準備終了した人は全員、補充 1」。初版は、054 の回に準備終了が打ち消されているので誰にも作用しなかった（`DrawResolver::stepP3` の `prepFinished` の判定。010 N38）。新しい形では準備終了が残るので、強制ドローをした人も「準備終了した人」に当たる。【提案】当たるとして補充する（Q132 の「その人はすでに準備終了している」の読みと同じ）。N-4。

> **実装の結果（2026-12-13、#92）**: Q048 を取り入れた（N-3 の暫定案のとおり）。128 の記録（`draw_only`）は、準備終了している人にもその回だけ適用し、理由は `memoryAlbum`（`PrepClassifier::plan`）。132（`stop_only`）は準備終了している人には無視し、150（`late`）は適用しない。ビッグバンの種で強制ドローをした人は準備終了のままで、127 の補充の対象に当たる（N-4 の暫定案のとおり）。

変更するファイル:

| ファイル・関数 | 変更 |
| --- | --- |
| `Flow/PrepClassifier::plan` | 上の表。`PrepPlan::$cancelled` を削除する |
| `Flow/PrepPhase::begin`・`forcedNotifications` | `prepFinishedCleared` を送らない。理由の通知（`prepForced`）は残す |
| `Flow/PrepPhase::reveal` | 変更なし（開示の分岐は同じ） |
| `Data/PlayerValues::setPrepFinished` | 強制ドローで下ろさない |
| `Data/GlobalValues`: `next_choice_records` | 形を `{ forceDraw: bool, restrictions: [{ player, mode, priority, seq }], late: ?int }` に（§11-2）。同じ人に複数あるときは優先度が大きい方（先に解決した方）が勝ち、同じ優先度は後の方（Q338） |

#### 8-2. 探査フェイズ

| 項目 | 変更 |
| --- | --- |
| 状態 40 `ExploreStart` | 探査出力を全員ぶん確定 → **`ExploreStartEffects::resolve()`（5A は空）** → 探査手番の決定、の順にする（S-3）。探査手番の第 3 条件は `PriorityOrder` と同じ向き（持ち主から時計回り）。順は固定（001 Q-13） |
| 状態 41・42 | 探査時を廃止して探査中にまとめる。手番の初めに、`START_ACTION` の効果（113 の優先度 3、115 の優先度 2）を、**優先度の大きい順に 1 つずつ**出す。使うか使わないかは本人が選ぶ（任意）。初版は使う順を本人が選べた（`ExploreEffectsTest::testTc0113BothOnExploreEffectsCanBeUsedInEitherOrder`）が、R3（優先度が違えば大きい方から）に従い**順を固定**する。同じ優先度が複数あれば、本人が選ぶ（5A では起きない） |
| `ONGOING` の効果 | 手番の間ずっと働く（コストの増減・探査の禁止・追加探査）。`ExplorePhase::costContext` が `Trigger::Exploring` かつ `ONGOING` の効果を読む。115 のようなコストの増減は `START_ACTION` で使うと手番の間 `costContext` に足される |
| コストの条件 | 「コスト 4 以下」（130・136）は増減を反映した後で見る（Q070・Q319）。帰還フェイズの効果には探査中の増減は入らない |
| 探査山札の上 | コストは山札の段のコスト。所属は段の所属だけを持つ効果なしのカードとして扱う（`CostContext::pileSymbol`）。禁止の効果は効果文に従う（016 No.20）: 129 は列のカードだけ（山札の上は対象外）、130 は実効コストで山札の上も対象 |
| 獲得 | `AcquirePhase`: 獲得時（優先度 2 のみ）は獲得のたびにすぐ解決。入れ替えは獲得ではない（138） |
| 終了条件 | 変更なし（Unknown を獲得、またはコスト 8 の探査山札が尽きる） |

> **実装との差・確認（2026-12-13、#96）**: (1) 手番の初めの行動の「使わない」は、**いま出ている優先度の行動（同じ優先度の組）を、その手番では出さない**という意味（`ExplorePhase::skipOnExplore`。使った・使わないと決めたカードの ID を `used_on_explore` に積む）。次の優先度の行動が残っていれば続けて出る。(2) 粉塵バキューマ（136）の候補は、実効コスト 4 以下の列のカードと探査山札の上で、Unknown は入らない（コスト 10。`AcquirePhase::freeCandidates`）。他の人が 108 で予約した列のカードも入らない（Q125）。(3) アップグレードパーツ（135）の所属の種類数は、5A では**地球・太陽系・天の川・おとめ座・ラニアケアの 5 種**で数える（`PowerMod::KINDS`・`FameModifiers::KINDS`。深淵は 5C で足す。Q805 のとおり Unknown・お守りは数えない）。

#### 8-3. 帰還フェイズ・除外場・探査列

**帰還フェイズ**（016 §3-7）: 5A は ABYSS がないので、手順は初版と同じ（お守りの移動 → 全カードを混ぜる → 探査列を足す）。お守りの移動で、新しい持ち主の獲得時（158 の任意除外）を解決する。帰還時・帰還整備・整備場の縦横の処理は 5C（`ReturnPhase` に、探査力変動と同じ形の優先度の処理の入口を作らない。5C で足す）。

**探査列を右に詰めて左に足す**（016 No.21）。スロットの持ち方（`card_order` をスロット番号に使い、ラウンド中は穴を許す）は**いまのまま**で、**番号の向きだけを読み替える**。

| 項目 | 新しい定義 |
| --- | --- |
| スロット番号 | **探査山札からいちばん遠い端を 0** とし、探査山札に近づくほど大きくなる（初版の読みは逆）。画面の「右」は 019 が、スロット s を探査山札から遠い側から数えて描く |
| ラウンド中 | 取ったカードの跡は穴のまま（初版と同じ） |
| 詰める（帰還） | 「0 の側に寄せる」。`RowCompact::moves`（スロットの昇順に 0 から振り直す）の**計算はそのまま**で、画面上は「右に詰める」になる |
| 補充 | 空いている小さい番号から埋まる（= 残ったカードの隣から探査山札の側へ）。`CardRepository::rowFillSlots`（`DeckMath::freeSlots`: 空きの小さい順）の**計算はそのまま**で定義に合う。`ReturnPhase::refill` も変えない |
| 113 が足すカード | **最大のスロット番号 + 1**（探査山札の隣）。負の値も振り直しも要らない。**ここだけコードを変える**: `ExplorePhase::useOnExplore` は `rowFillSlots` を使っており、穴があるとその穴（小さい番号）に入って山札の隣にならない。専用の `rowAppendSlot(cost)`（最大 + 1。列が空なら 0）に置き換える |
| 規定枚数を超えた列 | 補充しない。詰めても動かない |
| 通知 | N39 `rowCompacted`（動いたカードの `id`・`slot`）・N31 `rowRefilled`（`slot`）・N21 `rowCardAdded`（`slot`）の形は**変えない** |

変更は、番号の向きの定義（`RowCompact`・`CardRepository` のコメント、仕様、テストの名前と期待値）と、113 の足し方の 1 か所である。5B の AI の「いちばん右」は、**スロット番号が最小のカード**と書ける（S-10）。

**除外場**（017 U-17）:

| 項目 | 内容 |
| --- | --- |
| データ | 初版の `Zone::Removed`（値 `'removed'`）を `Zone::Void`（値 `'void'`。terms.csv の「the void」）に改名する。除外場のカードは誰のものでもない。`location_arg` には**除外した人の ID**を記録だけのために持つ（0 = なし。持ち主ではない。019 §9.3 の「除外した人の名前」用）。除外された順を `card_order` で持つ（先の除外が小さい） |
| 公開 | 除外場のカードは全員に公開する（券面・ID。007 §3.3 の `removed` の扱いは「除外されたカードの正体は通知で公開済み」）。`getAllDatas` に `void`（`[{ id, cardNo, art, by }]`。`by` は除外した人。順は除外した順）を足す |
| 除外の通知 | N20 `cardsRemoved` の名前は変えず、args に `to = 'void'` を足す（S-9）。ログの文言は改訂版の用語（`banish`。英語は `revision: data/en/terms.csv`。I-27） |
| 名声 | 数えない（Q001）。`FameTotals::deckCardNos` は `Zone::deckZones()`（§2-3 S-4）から引く |
| 統計 | `cards_removed` の値の意味は同じ（自分のデッキのカードを除外した数）。表示名は N-8 |
| 除外場から取る効果 | 5C |
| 山札・列からの除外 | 列のカードを除外する効果は 5A にない |

> **実装との差（2026-12-13、#95）**: 除外場の順（`card_order`）は、除外した人ごとではなく**除外場全体の通し番号**（先の除外が小さい）。`CardRepository::removeFromGame` が、除外のたびに除外場全体の最大の order に 1 を足して振る（`location_arg` ごとの最大ではない）。

**初期カードの絵柄**: 国旗 6・乗組員 12・初期探査船 6 種（017 §8）。`artCount` を新しい数にする。割り当ては 017 U-11 の暫定案と 019 §3.9 に合わせる: 人数分の番号 k を 1〜6 から重ならないよう無作為に選んで席に配り、その人の国旗は k、乗組員は 2k-1 と 2k、初期探査船は k（初版の `shuffledArts` の「種類ごとの独立のシャッフル」を置き換える）。乗組員の組の対応は revision から読み取れていない（U-11）。

#### 8-4. 終了条件・勝敗・統計

| 項目 | 5A | 根拠 |
| --- | --- | --- |
| 終了条件 | 次のどちらかが起きたラウンドの帰還フェイズの後に終わる: Unknown の獲得、コスト 8 の探査山札が尽きる（探査でも補充でも）。変更なし。`GameEndTrigger` の `END_PILE8` は、S-5 の `farthest_pile` の最大コストで判定する形にして、5A は 8 | 016 §3-8 |
| 名声 | デッキ（山札・準備場・獲得したカード・裏向きのカード。5C で整備場）の全カードの名声（名声変動を含む）と、持っているお守りの**印字の名声**（STANDARD の 157・158 は 1）。`FinalScorer::baseFame` が除外している Charm 区分を、`baseFame` と別に「お守りの名声」（`Amulet` のカードの `fame`）として足す形にする。結果は初版の「+1 固定」と同じ | 016 §3-8、017 U-14 |
| 勝者・同点 | 名声が最大。同点は Unknown の獲得 → ラニアケア → おとめ座 → 天の川 → 太陽系を持つカードが少ない人（深淵は 5C）。それでも同じなら同順位。`FinalScorer::aux` の符号化は変えない。5C で深淵の項を、Unknown の項とラニアケアの項の間に足す（`player_score_aux` の桁の余裕は、`FinalScorerTest::testAuxFitsInSigned32BitAndCapsCounts` が見ている符号付き 32 ビットの範囲に収まるか 021 で確かめる【未確認】） | 016 §3-8 |
| `tie_breaker_description` | 5A は変えない（Unknown の獲得 → ラニアケア → おとめ座 → 天の川 → 太陽系）。用語（Virgo Cluster → Virgo）は I-27 | gameinfos |
| 統計（`stats.jsonc`） | ID は変えない（007 §12。公開後は変更しない）。`unknown_acquired` は `CardKey::Unknown` で判定（`StatsRecorder` の `=== 56` を置き換える）。`end_reason` の値は `unknown`・`pile8` のまま（`pile8` の意味は「最も遠い探査山札」）。`deck_virgo` などのキーは変えない。表示名（`name`）の用語の揃え直し（Charm → Amulet、removed → banished、Virgo Cluster → Virgo）は N-8 | 007 §12 |
| 進行度 | `getGameProgression` は探査山札の消費で測る（`pile8Initial`・`pilesInitialTotal`）。3 人は 13/13/10/8、4 人は 15/15/12/10 で初版と同じ量なので、式は変えない | 006 §8 |

### 9. 016 §3-4 の食い違い（最重要）の 1 件ずつ

016 §3-4 の項目ごとに、実装の変更（ファイルと関数）と、影響するテストを対応づける。区分は 016 のとおり。

#### 9-1. 一覧

| No. | 項目（016 の節） | 初版 → 改訂版 | 実装の変更 | 影響するテスト（更新・追加） |
| --- | --- | --- | --- | --- |
| D-1 | 優先度の体系（§3-4-1） | P0〜P6（小さい方が先）→ 6〜1（大きい方が先） | `Material/DrawLevel`・`PowerModStage` を削除し `priority` に統合（§4）。`Data/ResolveLevel` を `ResolveCursor` に。`DrawResolver::advance` を 6〜1 のループに | `DrawResolverTest` 全体、`PowerModTest` |
| D-2 | 同じ優先度で持ち主が違うときの向き（§3-4-1） | お守りから遠い人から反時計回り → 持ち主から時計回り | `DrawRules::farthestFirst` を削除し `PriorityOrder::players`。`DrawResolver` の `seatOrder` の使い方を `order` に | `DrawRulesTest` の `testFarthestFirst*` 3 件を削除し、`PriorityOrderTest` を足す。`testLaserSightWithLastSeatHolder` を更新 |
| D-3 | 039 と 053 の相互無効（§3-4-2 P1・No.3） | 互いに無効 → 先に解決した方が後を止める | `DrawResolver::stepP1`・`applyFilters` を 5-2 の逐次の判定に置き換え | `testExample1JammerAndPod`・`testExample2JammerSuperflareAndPod`・`testExample3SuperflareStopsPod`・`testExample4*` を更新。席順で 140 が先／153 が先の 2 通りを足す（Q141） |
| D-4 | 054 を 043 で引き直したとき（No.4） | 強制ドローが残らない → 残る | `stepP0`・`forceDrawTmp`・`forceDrawEntry`・`stepP6` を、054 の解決時に記録を確定する形に | `testExample13aBigBangReturnedByPod`・`testExample13BigBangSurvivesSuperflare`・`testExample10BigBangIsNotSuppressed`・`testExample6Variant2BigBangFixesTimeStopper` |
| D-5 | 043 の引き直しの決め方（No.5） | 同時・非公開 → **変更なし** | なし（`ReturnPodDecision` はそのまま） | 変更なし。ただし適用後に 054 を取り消すコードを消すので `testAttachedPodLetsOthersReturn` を確認 |
| D-6 | 046 の位置（P2A → 5）（No.7） | 043 の後・024 の前 → 039・053 と同じ 5。席順 | `stepP2a` を優先度 5 の処理に。付加カードの行は借りた効果（R8）。`DrawResolver::applyFilters` の `$only` は付加カードの行の追加時の判定に | `testExample14AttachedJammer`・`testExample14VariantAttachedFuel`・`testExample11Variant2AttachedSatellite`・`testAttachedSuperflareStopsUnresolvedEffects` |
| D-7 | 008（111）のコピー（No.6） | P2A の直後に選びコピー元のレベルで解決 → 優先度 2 の位置で選び、借りた効果の優先度で解決。任意 | §5-5。`stepCopy`・`chooseCopy`・`zombieCopy`。`CopySourceChoice` に `actSkipCopy` | `testExample11SatelliteCopiesFuel`・`testExample11VariantCopyIsChosenBeforeWormhole`。コピー元 140・154・128 のとき、「使わない」を足す |
| D-8 | 024・036・007 の順（P3・P4・P5-順番 → 3）（No.8） | カード種別の順 → 席順 | `stepP3`・`stepP4`・`stepP5Seq` を優先度 3 の 1 つのループにまとめる | `testExample8WormholeBeforeLaser` を席順に直す。108 が先のとき 138 で予約した列のカードを交換できる（No.8）を足す |
| D-9 | 019・048 → 121・147（§3-4-3 S1） | 011 C2: 019 は 030 を妨げない → 121 は 133 の探査力変動を止める。147 は探査力変動を持つカードに効かない | §6-2 | `PowerModTest::testSpec011Examples` を更新（Q348・Q394 の数値で作り直す） |
| D-10 | 030 → 133（S2） | 019 の次の 030 は名声の値で、019 は 0 → 133 は名声の値、121 は 0 にならない | §6-2 の `active` | 同上 |
| D-11 | 同じ優先度の自分の効果（§3-4-3、No.11） | 準備場の左から → 探査出力が最大になる順を自動 | `Flow/EffectOrder::autoBest`（§6-3） | `EffectOrderTest`（新規）: 順で結果が変わる組、同値のときの決め方 |
| D-12 | 125（旧 022）の段 | S3 → 優先度 1 | `PowerMod` | `testTc022LeftNeighborCount` |
| D-13 | ビッグバンの種の後の準備終了（§3-5、No.9） | 打ち消す → 準備終了のまま | §8-1 | `PrepClassifierTest::testBigBangCancelsFinishedAndForcesDrawForEveryoneWithADeck`・`PrepPhaseTest::testBigBangCancelsEveryonesPrepFinishedAndForcesTheDraw`・`testBigBangForcedDrawIsLoggedAtTheStepItApplies`・`testBigBangLogsForcedStopForUnfinishedPlayerWithEmptyDeck` を更新。Q047・Q048 を足す |
| D-14 | 探査力変動の評価回数（No.23） | 1 回 → 1 回（変更なし） | なし。準備中の表示（`outputNow`）は同じ計算 | 変更なし |
| D-15 | 探査列の詰め方（§3-7、No.21） | 左詰め → 右詰めして左に足す | 計算は同じ。番号の向きの定義（コメント）と 113 の足し方（`rowAppendSlot`）を直す | `RowCompactTest`・`ReturnPhaseTest::testRefillCompactsBeforeFillingWhenTheRowIsBelowTheRegularSize`・`testRefillCompactsTheRowExtendedBy011WhenTheLeftCardIsTaken`・`testRefillFillsRowsToTheRegularSizeAndGoesToTheNextRound` は、名前と期待値の言い方を新しい定義に合わせる。`ExploreEffectsTest` に、穴のある列に 113 で足すと最大 + 1 になるケースを足す |
| D-16 | 入れ替えは獲得ではない（017 §5.2 D） | 獲得とみなす → みなさない | `WormholeChoice`・`DrawResolver::wormhole`・`GlobalValues::acquireQueue` | `AcquireEffectsTest::testTc036SwappedInRowCardTriggersItsAcquireEffectAfterwards`・`testTcA3*` |

> **実装との差（2026-12-13、#91）**: D-7 の「コピー元 140・154・128 のとき、『使わない』を足す」のうち、**140・154 は STANDARD では 111 の候補にならない**（候補は太陽系・天の川のカードだけ。§5-5 の注記）。優先度の違う効果を借りる経路は、128（優先度 1）と 108（優先度 3）で確かめている。

#### 9-2. 010 の確定事項の扱い

revision が変えていない点は 001・010・011 のままにする（016 §1-2）: 043 の決定の同時・非公開、039 の絞り込み（引いた時点のシンボル。J4）、049 の後選び、H3（054 があると 028・029・049 は無視。Q338）。D2（054 は止められない）は R5 に、D4 は D-2 に、D8・F3 は D-3 に、H2 は D-4 に、H5・K1 は D-7 に、N38 は D-13 に置き換わる。

#### 9-3. 直前・直後・1 枚目の判定（Q058）

143・126 の「1 枚目」・104 の「N 枚目」・118 の「前に乗組員」・133 の「直前」・121 の「直後」・119 の「直前」・139 の「最後の準備」は、**準備場の現在の並び**で判定する。「直前」「直後」は Q058（途中のカードが離れたら、次のカードの直前は離れたカードの 1 つ前）による。横向きのカードも「最後の準備」には数える（Q059。139。`ExploreEffectsTest::testFluffyBedNeedsToBeTheLastPreparedCardEvenBeforeASidewaysCardIsNotLast` が既に見ている）。**「1 枚目」は revision 側で決まっていない**: Q060 はアーカイブになり、note は「文字どおり読むとそのカードが離れたら 1 枚目はなくなる。決めたい」と書く。実装は 016 §3-10（現在の並びで判定）とアーカイブ前の Q060 の答えに従い、`PowerMod` の `live` の並び（横向きを除く）の先頭を「1 枚目」とする。N-13。

### 10. セットアップ・ゲームオプション

#### 10-1. セットアップ（5A）

016 §3-9 の手順のうち、5A が行うもの。

| 手順 | 5A の実装 |
| --- | --- |
| 1 初期カード | 各自、国旗 1・乗組員 2・初期探査船 1 を混ぜた山札。絵柄は人数分の番号 k（1〜6）を無作為に割り当てる（国旗 k・乗組員 2k-1・2k・初期探査船 k。§8-3） |
| 2 探査山札 | コスト 2・4・6・8 の探査カード（STANDARD 52 枚）を、コストごとに**規定枚数を無作為に選んで**探査山札にする。3 人: 13・13・10・8、4 人: 15・15・12・10。**選ばれなかったカードは作らない**（初版は `Zone::SetupRemoved` に伏せて置いたが、使わないので `SetupRemoved` を削除する）。5A の STANDARD だけなら結果の分布は初版と同じ（015 §2 の【実測】、016 §3-9） |
| 3 探査列 | 各探査山札の上から、規定の列の枚数（3 人: 3/3/2/2、4 人: 4/3/2/2）をめくって並べる。スロット 0 〜 n-1（0 が探査山札からいちばん遠い端。初期は遠い方から順にめくったカードを置く） |
| 4 お守り | 3〜4 人は（弱）1 枚。使う面はゲームオプション 100（157 または 158）。持ち主は無作為（001 Q-3・E18）。獲得時の効果は発動しない（001 Q-4・Q051） |
| 5 Unknown | 156（コスト 10・探査力 10・名声 10。無印）を `Zone::Unknown` に置く |

規定枚数の表（016 §3-9）は 2〜6 人ぶんを `GameSetup::QUOTAS` / `ROW_SIZES` にデータとして持ち、`run()` は 3・4 人だけを受ける（`testTwoPlayersAreRejected` は 2 人と 5 人以上を拒否するテストに広げる）。

> **実装との差（2026-12-13、#95）**: 選ばれなかった探査カードは**存在しなくなる**ので、テストで特定のカード（例: 003 のコスト 6 の 136 や 8 の 154）を使う手順は、「その型のカードが探査山札・列にあればそれを使い、無ければ作る」形にした（`ExplorePhaseTest` など。初版は全 52 枚があり、除外の 2 枚だけを避ければよかった）。

#### 10-2. ゲームオプション（5A）

| オプション | 5A | 理由 |
| --- | --- | --- |
| 100 お守りの面 | **残す**。値 1 = 航路安全のお守り（157）、値 2 = 厄除けのお守り（158）。表示名は改訂版の英語（Safe Voyage Charm・Ward Charm。017 §4.1）に直す | 015 §2「既存の option 100 を引き継ぐ」。名称の揃え直しは I-27 |
| 101 名声の合計の表示 | 残す | 015 §2 |
| 102 自分の山札の一覧 | 残す | 015 §2 |
| 拡張（STANDARD のみ / + ABYSS） | **出さない** | 5A に ABYSS がなく、選んでも効果がない選択肢は誤解のもと |
| コスト 10 の段 | 出さない | 同上 |
| 漂流カードの選び方 | 出さない | 同上 |
| 強いお守りの面 | 出さない | 5〜6 人（5C） |

【提案】5C のために、オプション番号を予約する: 103 = 拡張、104 = コスト 10 の段、105 = 漂流カードの選び方、106 = 強いお守りの面（BGA の決まり: 100〜199。一度使った番号は使い回さない【確認】https://doc.studio.boardgamearena.com/framework-documentation/back-end/table-options/ 。値の ID を後から変えてよいかはこのページに書かれていない【未確認】）。`gameinfos.jsonc` の `players` は `[3, 4]` のまま（2 人は 5B、5〜6 人は 5C。015 §2 の【未確認】）。

#### 10-3. 名前の整理

- `pile8Initial`・`END_PILE8`・`pile8` の名前は、S-5 に従い `farthest_pile` に直す（値の文字列 `pile8` は統計 `end_reason` に出るので、通知の `reason` の値 `pile8` は据え置き、PHP 内の名前だけ直す）。

### 11. 状態遷移・データモデル・通知（006・007 との差分）

#### 11-1. 状態（006）

状態の ID・遷移名は変えない。5A で新しい状態は作らない。

| 状態 | 変更 |
| --- | --- |
| 20 `PrepStepStart` | 054 の分類を §8-1 に |
| 21〜24 | 変更なし（`prepFinishedCleared` を送らない） |
| 30 `DrawResolve` | 優先度のカーソル（§5） |
| 31 | 変更なし |
| 32 `CopySourceChoice` | 任意（`actSkipCopy`）。ゾンビは使わない |
| 33 `WormholeChoice` | シャッフルなし。獲得時を積まない |
| 34・35 | 優先度 3・2 の位置 |
| 40 `ExploreStart` | 探査開始時の入口（空） |
| 41 `ExploreTurnStart`・42 `ExploreOnExploreChoice` | 探査時 → 探査中の `START_ACTION`。優先度の大きい順に 1 つずつ。クラス名は `ExploreStartAction` に改名してよい（ID 42 は据え置き） |
| 43〜48 | 禁止・コストの条件（§8-2）。45 `AcquireExcludeChoice`・47 `DeckExcludeChoice` は除外先が除外場 |
| 50〜53 | お守りの名称。53 の詰め方（§8-3）。44 から 30 へ戻る `resume` の経路は 5A では使わない（5C のために残す） |
| 60 | お守りの名声は印字の値 |

#### 11-2. データモデル（007）

新しいテーブルの作成で足りる変更（`dbmodel.sql`）。進行中のテーブルは引き継がない（§3-7）。

| 対象 | 変更 |
| --- | --- |
| `card.card_no` | 列名・型は変えない。意味は `typeId`（K-1）。コメントを直す |
| `card.card_order` | INT のまま。探査列ではスロット番号（探査山札からいちばん遠い端が 0。穴を許す。§8-3） |
| `card.card_location` | 値: `charm` → `amulet`、`removed` → `void`、`setup_removed` を使わない。他は同じ |
| `resolve_entry` | `entry_level`・`entry_eff_level` → `entry_priority`・`entry_eff_priority`（SMALLINT。1〜6。null は効果なし）。`entry_card_no` → `entry_type_id`、`entry_copy_no` → `entry_borrowed_type_id`。`entry_origin` の値に `borrowed` を足す。`entry_status` の値は `pending`・`done`・`stopped`・`returned`（`valid`・`invalid` を廃止）。`entry_decision`・`entry_host` は同じ |
| グローバル値 | 廃止: `resolve_level`、`force_draw_tmp`。追加: `resolve_cursor`、`draw_filters`（有効な止める効果の行 ID の配列）。形を変える: `next_choice_records`（§8-1）。名前を直す: `pile8_initial` → `farthest_pile_initial`。他は同じ |
| `player` の追加列 | 変更なし |

【実測】`entry_card_no` などの列名の改名は、テストの `Schema`（`tests/Support/Schema.php`）が `dbmodel.sql` を流す形なので、テストは自動で追従する。

#### 11-3. 通知（007 §10.2 の差分）

| 通知 | 変更 |
| --- | --- |
| N5 `prepFinishedCleared` | 送らない（廃止） |
| N9 `effectSuppressed` | 同じ。送る順が優先度の順（席順）になる |
| N10〜N12（043） | 同じ。N12 の `reason` は変わらない |
| N14 `attachedCardDrawn` | 同じ |
| N15 `copySourceChosen` | 同じ。使わなかったときは送らない（ログなし） |
| N17 `wormholeSwapped` | 同じ。入れ替えなかったときは新しい通知 `wormholeKept`（args: `player_id`、`player_name`、`card_name`。ログ: 山札の上に戻した）を足す。シャッフルの通知（N13）は送らない |
| N20 `cardsRemoved` | `to = 'void'` を足す。ログの語は `banish` 系（I-27） |
| N21・N31・N39（探査列） | 形は同じ。`slot` の向きが「探査山札からいちばん遠い端が 0」になる（§8-3） |
| N32 `nextChoiceRecorded` | 同じ。`kind` の値 `forceDraw`・`drawOnly`・`stopOnly`・`late` |
| N35 `finalScore` | `charm_bonus` を `amulet_fame`（印字の名声）に改名。`symbols` に `abyss` を足す（5A は 0） |
| N36 `drawPileUpdate` | 同じ |
| N37 `prepForced` | 同じ。`reason = bigBang` は準備終了のままの人にも出る |
| 新規 | なし（`wormholeKept` 以外） |
| 静的情報 `cardInfo`（`getAllDatas`。`typeId` で引く） | 下の「019 §9.7 との対応」の表のとおり |
| `getAllDatas` | `void`（除外場のカードの配列）を足す |

> **実装との差（2026-12-13、#95）**: `rigCards`（準備場のカードごとの探査力・名声）は、**準備場の枚数（`prepCount`）を載せている全ての `countersUpdate`** に足した（`PrepPhase`・`DrawResolver`・`AcquirePhase`・`ExplorePhase` が送るもの、`BoardView`）。カード面の数字のチップ（019 §6.2）が、準備場が変わるたびに値を受け取れる。

#### 019 §9.7 との対応

019 §9.7 の要望を 1 つずつ照らす。019 は文字列のキーを前提に書いたが、018 は整数の `typeId`（通知・`getAllDatas` では `cardNo` のまま。N-11）で指す。019 が合わせる。

| 019 の要望 | 018 での出し方 | 場所 |
| --- | --- | --- |
| `cardInfo` の `printedId`・`face`・`effects[].trigger`・`effects[].priority`・`flavor` | `printedId`・`effects[].trigger`・`effects[].priority` は `CardDefinition` から。**`face` は I-25 まで無い**（JS は旧いスプライトの引き方のまま）。`Material/FaceCells.php`（`typeId` → face index）は 019 の I-25 が登録簿（I-22a）を読んで生成し、`CardInfoView` への `face` の追加も I-25 に含む。`flavor` は取り込みスクリプトが `data/en/flavor.csv` から `CardTexts.php`（生成）に持たせる（019 §5.3 と同じ） | §3-4・§3-5・§11-3 |
| カードのキーで指す | 出さない（`typeId` を `cardNo` の名前のまま。`card.art` は残す）。019 が `typeId` に合わせる | §3-2・N-11 |
| 除外場 `gamedatas.void`・通知 | `gamedatas.void`（カードの一覧と、除外した人・順）。通知は N20 `cardsRemoved` に `to = 'void'` を足す形で、新しい `banished` 通知は作らない（名前は 019 と一致） | §8-3・§11-3 |
| 探査列の詰め・補充の通知 | 変えない（`rowCompacted` は動いたカードと新しいスロット、`rowRefilled` は補充のカードとスロット）。スロット番号の向きだけ定義し直す（§8-3） | §8-3 |
| 準備場の各カードの現在の探査力・名声（上限適用後） | N33 `countersUpdate` の `players[id]` に `rigCards: [{ id, power, fame }]` を足す。`power` は `PowerMod::apply` のカード別の値、`fame` は印字＋付加カード。`getAllDatas` も同じ形 | §6-4・§11-3 |
| 順の選択の状態 | **出さない**。5A に順の選択がない（§5-6、§6-3 は自動） | §5-6 |
| 状態の説明の文（新しい用語） | **出さない**。文言の変更は I-27（019 §8 の用語表）。018 は通知の名前と args だけを固定する | §11-3 |
| 5C のゲームオプション | **出さない**。オプション番号 103〜106 を予約するだけ | §10-2 |
| 初期カードの絵柄の割り当て | `card.art` で出す。割り当ては k の組（§8-3） | §8-3 |

JS の通知ハンドラ（`notif_prepFinishedCleared`・`notif_cardsRemoved` など）の変更は 019 の範囲だが、**通知の名前と args をこの仕様書で固定**するので、019 はこれに従う。

#### 11-4. 状態 ID の予約（S-8）

5C が使う状態の範囲を予約する（5A では作らない）: 25〜29（準備中の効果）、54〜59（帰還時・帰還整備・整備場の縦横）、70〜79（2 人用 AI）。BGA 予約の 1・99 と、既存の 10〜60 は変えない。

### 12. 実装タスクの分割と `main` への入れ方

#### 12-1. 制約【確認・実測】

- `main` への push で、`src/**` などが変わると `bga-sync.yml` が起動し、BGA Studio に SFTP で同期する（`on.push.branches: [main]`、`paths: src/** ほか`）。同期の job は `if: github.ref == 'refs/heads/main'` で `main` に限られる【実測】。`workflow_dispatch`（`mode`: test・dry-run・sync）はあるが、同じ `if` で `main` 以外では動かない。Secrets・Variables が未登録の間は「未設定のためスキップ」で成功終了する。登録済みかは【未確認】。BGA の本番（Alpha のテーブル）への反映は、作者の回答（N-14、2026-12-12）で**自動**と分かった: Studio に同期した内容は本番にも自動で出る。作者は「今の状態使わない」とも答えたので、移行の間、Studio と本番のいまの状態に頼る作業はない。したがって、**統合ブランチ（`feat/revised-5a`）を確認のために Studio へ同期すると、その途中の内容が本番（Alpha）にも出る**。いまの状態を使う人はいないので許容する。**5A がそろうまで、Public Alpha の再申請はしない**（途中の状態を審査に見せない）。
- `lint.yml` は `pull_request.branches: [main]` と `push.branches: [main]` で起動する【実測】。job は Markdown・Secrets・PHP（`composer lint`）・JS/CSS/JSONC・静的解析で、**PHPUnit は含まれない**【実測】（job 名の一覧。`test:integration` は Docker が要るので手元で実行する）。
- 中途半端な移行（定義だけ改訂版で、エンジンが初版、など）を `main` に入れると、Studio のゲームが壊れる。
- スプライトは `typeId` から印刷の ID を引いて選ぶのではなく、019 が取り込みの時に決める変わらない番号（face index。セルの番号）で引く。`cardInfo[typeId].face` で渡すが、`FaceCells.php` と `face` は 019 の I-25 が登録簿（018 の I-22a）を読んで作るので、I-25 までは無い。新しい定義（効果・数値・名前）と古い絵（初版）の組は、値と絵が食い違う。
- 014 の実装（I-20・I-21）は、作者の Studio での確認が残っている。**挙動を変える最初の `main` へのマージは、その確認の後**にする（I-22a は挙動を変えないので前でもよい）。

#### 12-2. タスクの分割（015 §6.3 の I-22〜I-28 を細分する案）

| ID | 内容 | 依存 | 1 PR の目安 |
| --- | --- | --- | --- |
| I-22a（**完了（#85、2026-12-12）**） | **挙動を変えない**リファクタ: `CardKey` の導入（§3-5）、数字のリテラルの置き換え、`Symbol::Charm` → `Amulet`、登録簿（`scripts/card-registry.json`、初版の 58 種ぶん）、`typeId`（K-1）。DB・通知・画面は変わらない | 018 の承認 | `tests/` は ID の定数化のみ |
| I-22b | 取り込みスクリプト（§3-4）、生成された `CardDefinitions.php`・`CardTexts.php`・`CardKey`、`Trigger`・`EffectDefinition` の新しい形（§4）、`check:cards` の作り直し（§3-6）。エンジンは新しい形を読むように最小限に直す | I-22a、017 | データとテスト（定義の表）。エンジンの挙動の変更は I-23・I-24 |
| I-23（**完了。(a)(b)(c) に分けた**） | 優先度エンジン: `PriorityOrder`・`DrawResolver`・`PowerMod`・`EffectOrder`、準備フェイズ（§8-1）、探査開始時の入口（S-3）、帰還の探査列のスロット番号の向きの定義と 113 の足し方（§8-3）。**(a) 準備フェイズ・探査開始時の入口・探査列（#92）、(b) ドロー時の解決（#91）、(c) 探査力変動（#90）** | I-22b | 016 §3-4 の D-1〜D-15 |
| I-24（**完了。(a)(b) に分けた**） | 効果の差分: §7-2 の 26 枚（上限・任意化・条件・名声変動）、除外場、お守りの名声、セットアップ（§10）、統計。**(b) 除外場・ゾーンの改名・セットアップ・画面に渡すデータ（`rigCards`）（#95）、(a) 手番の初めの行動の順・カードごとの効果・名声変動・お守りの名声（#96）** | I-22b、I-23 | カード単位 |
| I-25〜I-27 | スプライト（I-25: 登録簿から `FaceCells.php` を生成し、`CardInfoView` に `face` を足す。I-22a の後）・文字の重ね・英語の用語（019 の範囲） | 019、I-22a（I-25）、I-22b〜I-24（I-26・I-27） | — |
| I-28 | テスト・`check:cards`・チュートリアル台本（012）の見直し、ルール概要（`docs/publishing/rules-summary.md`）の更新 | I-22〜I-24 | §13、§14 |

PR の中身が重くなる I-23 は、(a) 準備フェイズと探査列、(b) ドロー時のエンジン、(c) 探査力変動、の 3 つに分けてよい（互いに独立）。

> **進み具合（2026-12-13）**: I-23 は (a)(b)(c)（#92・#91・#90）、I-24 は (a)(b)（#96・#95）に分けて完了した。I-26 も a・b に分けて完了した（019 §13.1。#93・#97）。I-28（このテストの追加と文書の見直し。対応表は `docs/development/revised-rulings-coverage.md`）は実装中。

#### 12-3. `main` への入れ方の案

| 案 | 内容 | 長所 | 短所 |
| --- | --- | --- | --- |
| **A（決定。2026-12-12）** 統合ブランチ + 先行リファクタ | (1) I-22a だけを先に `main` へ入れる（挙動は同じ。**完了: #85、2026-12-12**）。(2) 以降の I-22b・I-23・I-24・019 の I-25〜I-27・I-28 は、長命のブランチ `feat/revised-5a` に PR で積み、最後に 1 回だけ `main` へ入れる。(3) `lint.yml` の `pull_request.branches` に統合ブランチを足す（`ci(lint)` の小さな PR。005 の (iii)）。(4) Studio での確認は、**`bga-sync.yml` の `workflow_dispatch` で選んだブランチを Studio に同期できるようにして**行う（`if` を `main` 限定から外し、dispatch のときだけ任意のブランチを許す。005 の (i)）。作者の手元の SFTP は、認証情報が GitHub Secrets にある運用（CLAUDE.md の 7）と合わず、エージェントからも実行できないので使わない | `main` の `src/` が壊れない。5A を 1 回で出せ、新しいカード面（019）と同時に出せる。統合ブランチの同期で、Studio でしか見つからない不具合（`mj` 接頭辞の件）を `main` の前に見つけられる | 長命のブランチで `main` との衝突が増える。統合ブランチを同期している間に `main` の `src/` が変わると Studio が上書きされる（同期は 1 つのブランチずつ）。途中の PR で PHPUnit が赤い期間がある（I-22b〜I-23。PR 説明に赤の範囲を書く）。CLAUDE.md と `docs/development/git-workflow.md` の「PR の base は `main`」の書き換えが要る（§14） |
| **D** 今までどおり 1 PR ずつ `main` に入れる | 各 PR は動く状態・テストが通る状態を保つ。移行の途中は Studio 上で新旧が混ざる | 今の進め方（CLAUDE.md）と CI がそのまま使える。各段階を Studio で動かして確かめられ、Studio でしか見つからない不具合を早く見つけられる。長命のブランチがない | 移行の間、Studio のゲームは新旧が混ざり、作者がほかの確認に Studio を使えない。値と絵が食い違う期間がある（13 枚のカードの値が違う）。各 PR を「動く・テストが通る」に保つ順の制約が付き、I-22b と I-23 の間でテストが赤くなる期間を作れない（I-22b と I-23 を 1 つにするなど、PR が大きくなる） |
| B・C（不採用） | B: 新旧 2 版をフラグで共存させる。C: 全部を 1 本の PR にする | B: `main` に毎回入れられる。C: 歴史が単純 | B: エンジンが 2 版ぶん要り、初版のテストも二重になる。C: レビューできない大きさで、委託（CLAUDE.md の 4）と合わない |

**カード面（019）との関係**: 019 のスプライト・文字の重ねは、新しい定義と**同時に**入れる（019 §13.2 と同じ）。A なら同じ統合ブランチ、D なら I-22b・I-25 を同じ PR（または連続したマージ）にする。`cardInfo.face` と `FaceCells`（019 の生成物）が揃わない状態を `main` に入れない。

**案 A で進める理由**（決定: 作者は N-14 に答え、進め方への異論はなかった。このリポジトリの進め方で、指摘のない暫定案は了承として扱う）: 5A は定義・エンジン・カード面が全部入れ替わるので、D の「新旧が混ざった Studio」の期間が長く、値と絵の食い違いが避けられない。A は、`workflow_dispatch` で統合ブランチを Studio に同期すれば、D の長所（Studio でしか見つからない不具合の早期発見）のほぼ全部を得られる。N-14 の回答（移行の間、Studio と本番のいまの状態には頼らない）で、D の前提も満たされたが、D の短所（混在の期間・値と絵の食い違い・PR の肥大）は残るので、A で進める。進め方の決まりは `docs/development/git-workflow.md`、CI・CD の変更は 005 の (i)〜(iii) と I-29（`docs/tasks.md`）に書いた。

**最後のマージの記録（2026-12-13）**: 統合用のブランチ `feat/revised-5a` を、PR #106 で `main` に入れた（squash せず merge commit。`main` のコミットは `339f1c0`。積んだ PR は #87〜#105）。入れる前に、統合用のブランチ（コミット `29bbb71`）を手動実行の `mode: sync` で Studio に同期した（run 49040185999。成功。122 ファイル）。入れた直後の `main` の自動同期も成功した（run 49050227478。`Check sprites` が通り、122 ファイルを転送した。`fonts/` の 3 ファイルを含む）。統合用のブランチは、ローカル・リモートとも削除した。`lint.yml` と `bga-sync.yml` の統合用のブランチの条件も外した（T-024b）。**Studio の実物での動作確認は、まだ誰も行っていない**（作者がこれから行う）。

#### 12-4. サブエージェントへの委託の単位

CLAUDE.md の決まりに従い、タスクごとにワークツリーを作る。I-22a は独立に委託できる。I-22b・I-23(a)(b)(c)・I-24 は（案 A なら）統合ブランチを基点にした別のワークツリーで、I-22b の後に並列で委託してよい（I-23(b) と I-24 は `DrawResolver`・`PowerMod` で衝突しやすいので、I-23 の後に直列にする）。

### 13. テスト方針

#### 13-1. ユニットテスト（`tests/Unit/`）

| テスト | 内容 |
| --- | --- |
| `PriorityOrderTest`（新規） | 持ち主から時計回り（持ち主が先頭）。3・4 人、持ち主が最後の席のとき、持ち主がいないとき。R2 |
| `EffectOrderTest`（新規） | `autoBest`: 結果が順で変わる組で最大の順を選ぶ。同値のとき辞書順の最初（毎回同じ）。個数が 7 以上のとき警告と辞書順の最初 |
| `PowerModTest`（更新） | 優先度 5→1 の順。Q348（121 → 133）、Q394（121 → 147）、Q482（何かの部品の横が探査力変動を持つとき 147 は効かない）、Q409（133 の後に別の足し算）、上限（104・134・123・124・135・119）、119 の 1 枚目は 0、157（1 ラウンド目 0・2 ラウンド目 +1・半減の前）、横向きは数えない |
| `FameModifiersTest`（更新） | 「N 枚につき」（123・124・135）、142 の組、144、148 の名声変動なし、お守りの印字の名声 |
| `FinalScorerTest`（更新） | お守りの名声が印字の値で 1 回だけ（`testCharmHolderGetsExactlyPlusOne` を置き換える）。同点処理の符号化は同じ |
| `PrepClassifierTest`（更新） | `testBigBangCancelsFinishedAndForcesDrawForEveryoneWithADeck` を準備終了のままに。Q047・Q048（N-3 の回答に従う）・Q373 |
| `RowCompactTest`（更新） | 計算は同じ。新しい定義（0 が遠い端）での言い方に直す。穴のある並び・規定枚数を超える列 |
| `DrawRulesTest`（更新） | `farthestFirst` の 3 件を削除。`passes` の 2 件は残す |
| `CardDefinitionsTest`（新規） | 全 58 種について: `typeId`・`key` が一意。同じ人の同じ優先度の効果が 2 つになる組が、ホストと同じ優先度の付加カードだけ（§5-6）。`+`・`*` の印が定義に入らない |
| `CostContextTest`（更新） | 大振りエンジン（実効コスト 4 以下）、Q070・Q135・Q136 |
| `CardTextsTest`（更新） | 改訂版の英文（`revision: data/en/cards.csv` と一致） |

#### 13-2. 結合テスト（`tests/Integration/`、MariaDB）

| テスト | 内容 |
| --- | --- |
| `DrawResolverTest`（大幅更新） | 既存の `testExample*` を、優先度と席順の新しい期待値に更新する（§9-1 の D-3〜D-8）。席順の違い（お守りの持ち主が各席）で結果が変わる組を、3 人・4 人で足す |
| `PrepPhaseTest`（更新） | ビッグバンの種の強制ドロー（D-13）、`prepFinishedCleared` が出ない |
| `ReturnPhaseTest`（更新） | 右詰めと左に足す（D-15）。お守りの名声 |
| `AcquireEffectsTest`・`ExploreEffectsTest`（更新） | 136・130・113・115・138 の変更（§7-2）。探査中の `START_ACTION` が優先度の順に出る |
| `SetupNewGameTest`（更新） | 規定枚数（3 人 13/13/10/8、4 人 15/15/12/10）、列（3/3/2/2、4/3/2/2）、初期カードの絵柄 6 人分、除外場が空 |
| `BoardViewTest`・`CardRepositoryTest`（更新） | `void`、`Zone` の改名 |

#### 13-3. `check:cards`

§3-6。生成物と 017 の表の一致、`typeId`・`key` の一意性、コスト別の枚数。

#### 13-4. Q&A の裁定（017 §9）から起こすテストケース

017 §9 の索引は 241 行ある。5A の実装に直接かかわるものを、テストにする（STANDARD の行で、ドロー時・探査力変動・準備・帰還の挙動を決めるもの）。

| Q | 内容 | テスト |
| --- | --- | --- |
| Q141 | 140 と 153 が同じドロー。席順で先の方が後を止める | `DrawResolverTest`（2 通り） |
| Q393 | 145 が 132 を戻す。132 は解決しない。154 は戻されても残る | 同上 |
| Q144 | 145 の引き直しで引いた 153 は発動しない | 同上 |
| Q339 | 111 が 153 を借りる。止まるのは未解決の行だけ | 同上 |
| Q140 | 146 の横が 140・153 | 同上 |
| Q326・Q338 | 6 は止まらない。5 の強制が 1 に勝つ | 同上 |
| Q124・Q125・Q328・Q476 | 138: 獲得ではない、予約された列の交換、シャッフルなし、戻す | `DrawResolverTest`・`AcquireEffectsTest` |
| Q127・Q129・Q409 | 位置依存・順 | `PowerModTest` |
| Q348・Q394・Q513 | 121 と 133・147 | `PowerModTest` |
| Q482・Q410・Q430 | 146 と 147・121・133 | `PowerModTest` |
| Q346・Q077・Q408 | 探査力の印刷値・お守り・半減 | `PowerModTest` |
| Q047・Q048・Q034・Q132・Q373 | ビッグバンの種と準備終了 | `PrepClassifierTest`・`PrepPhaseTest` |
| Q058・Q059 | 直前・最後の準備 | `PowerModTest`・`ExploreEffectsTest` |
| Q070・Q135・Q136・Q134 | 130・129・136 の禁止と効果による獲得 | `CostContextTest`・`AcquireEffectsTest` |
| Q319・Q110・Q015 | コストの条件・0 未満・重ねがけ | `CostContextTest` |
| Q049・Q003・Q004 | 155 の 0 枚、獲得時の発動 | `AcquireEffectsTest` |
| Q051・Q052 | 158 の獲得時 | `AcquireEffectsTest` |
| Q001・Q364 | 除外場 | `AcquireEffectsTest`・`FinalScorerTest` |
| Q146・Q805・Q064・Q142 | 名声変動の数え方 | `FameModifiersTest` |
| Q014 | 列は規定枚数を超えても減らさない | `ReturnPhaseTest` |

> **実施の結果（2026-12-13、I-28）**: この表の裁定と、017 §9 の索引のうち 5A にかかわる STANDARD・共通の裁定の、テストとの対応表を [revised-rulings-coverage.md](../development/revised-rulings-coverage.md) に作った（対象 95 件。既存のテスト 78・追加 16・食い違い 1・対象外 42 は別に記録）。足したテストは `tests/Unit/RevisedRulingsPowerTest.php`・`tests/Integration/RevisedRulingsDrawTest.php`・`tests/Integration/RevisedRulingsExploreTest.php`。**食い違いが 1 件あった（2026-12-13、I-23d で修正済み）**: Q411（何かの部品の横の国旗が、準備場の国旗として数えられない。`PowerMod::anyLive` が付加カードの種別を使わなかった。008 N-4 (a)）。I-23d で、付加カードの種別も node の種別に入れて直した。13-1・13-2 の表の更新は、実装の PR（#90〜#97）で行われている（`FinalScorerTest` のお守り、`DrawRulesTest` の 3 件の削除、`SetupNewGameTest` の規定枚数など）。

### 14. 影響一覧（変更は別のタスク）

| 対象 | 影響 |
| --- | --- |
| 012 チュートリアル台本 | カード番号（005・016・034 など）が改訂版の ID に変わる。1 ラウンド目のお守りの説明（探査力 0）は改訂版でも 0（157 は +1 がラウンド 2 から）。**セットアップの無作為の選び方が変わる**（初版は山を作ってから 2 枚を伏せて除外。新しい形は規定枚数を選ぶ）ので、リプレイの乱数の前提（012 §3.1・§3.2 の「3 人時に除外する 2 枚」）が使えなくなる。台本の再作成が要る（I-28） |
| `docs/publishing/rules-summary.md`（Gamehelp） | 優先度、ビッグバンの種の後の準備終了、探査列の詰め方、探査時の廃止、お守りの名称。I-28 |
| `docs/publishing/game-description.md` | 所属の名称（おとめ座）ほか |
| 001・002・010・011 | 冒頭に「改訂版は 016・017・018 を正とする」の注記を足す（015 の H） |
| 006・007・008 | 018 が差分を示す。本体の書き換えは行わない（初版の記録として残す） |
| 009・013・014 | 019 の範囲 |
| `bga-sync.yml`・005 | 案 A（決定）: `workflow_dispatch` で選んだブランチを Studio に同期できるようにする更新（005 の (i)）。スプライトをコミットする形への変更（005 の (ii)。I-25） |
| `lint.yml` | 案 A（決定）: `pull_request.branches` に統合ブランチを足す（005 の (iii)） |
| CLAUDE.md・`docs/development/git-workflow.md` | 案 A（決定）: 統合ブランチ（段階 5A）の決まりを追記済み（PR の base を統合ブランチにしてよいタスクを定めた） |

## エッジケース

| # | 状況 | 挙動 | 根拠 |
| --- | --- | --- | --- |
| E-1 | 同じドローで 140 と 153 が重なり、140 の持ち主が先 | 140 が 153 を止める。おとめ座のドロー時だけが発動する | Q141 |
| E-2 | 153 の持ち主が先 | 153 が 140 を止める。153 の持ち主以外のドロー時は発動しない | Q141 |
| E-3 | 146 の付加カードが 140 で、ホストの行より前に別の人の 153 が解決済み | 付加カードの行は追加の時点で 153 の絞り込みに通らず、`stopped` になる | R5・Q140・016 No.7 |
| E-4 | 111 が 154 をコピー | 記録はその場で確定し、取り消されない | R8・R5 |
| E-5 | 111 が 128（1）をコピー | 優先度 1 まで待つ。自分の 111 の後に引いたカードが無いので、通常の 128 と同じ | R8 |
| E-6 | 145 が 154 を戻す | 154 はすでに解決済みで残る | Q393・016 No.4 |
| E-7 | 145 が 146（付加カード付き）を戻す | 2 枚一緒に山札へ戻し、補充は 1 枚 | Q400 |
| E-8 | 山札が 0 枚の人が強制ドロー | ストップ確定。裏向きのカードは引かない（山札がない） | 初版の E22 と同じ |
| E-9 | 121 の直後が 147 | 147 は止められず発動する（R6） | Q394 |
| E-10 | 121 の直後が 133 | 133 は発動せず、121 は 0 にならない | Q348 |
| E-11 | 探査列が規定枚数を超えている（113）。帰還で右詰め | 詰めても動かない（穴がなければ）。補充もしない | Q014 |
| E-12 | 探査山札が足りない（補充） | あるだけ補充し、欠けたままにする。最も遠い山札が尽きたら終了条件 | 001 Q-24・Q-19 |
| E-13 | 準備枚数が 5 以下で 104 が 6 枚目 | +5（上限） | 017 §5.3 |
| E-14 | 除外場に同じ `typeId` のカード（初期カードの別の人の絵柄） | 別のカード ID として並ぶ | Q364 |
| E-15 | 進行中のテーブルが 5A のデプロイをまたぐ | 引き継がない（§3-7）。新しいテーブルで遊ぶ | 015 A |

## 未確定事項

作者に決めてもらう点。016・017 で決まった点は蒸し返さない。暫定案は、作者が回答するまで採用する案。

**2026-12-12 の時点**: PR（#83）で一覧を示した後、作者からの指摘がなかったので、N-1〜N-13（と、#90 の実装で足した N-15）は**暫定案で進める**（このリポジトリの進め方: 指摘のない暫定案は了承として扱う）。確定ではないので、作者が後から変えたい項目は番号を指定すれば直す。N-14 は暫定案のない確認事項で、同日に作者が回答した。N-9・N-10 はこの回答を受けて決めた（下の表）。

| No. | 質問 | 暫定案と理由 | 関係する場所 | 回答 |
| --- | --- | --- | --- | --- |
| N-1 | **（高）カードの参照キーの方式。** 初版の番号（`v1`）を内部の整数 `typeId` にし、コードは slug の定数で参照する案（K-1）でよいか。代案: 新しい整数の範囲（K-2）、文字列の slug（K-3） | **K-1**。理由: ID の付け替えの影響を受けず、DB・JS・スプライトの既存の値が読めて、キーの間接化だけを先に `main` に入れられる（§3-2）。数字を読む人の混同はコードで数字を書かない決まりで防ぐ | §3、017 U-04、015 §4 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-2 | 生成物の末尾に `status`（`draft` など）を注釈として載せるか。017 U-01 は取り込まない案 | **載せない**。意味が revision に定義されていない（017 U-01）。必要になったら足す | §3-4 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-3 | **（高）Q048 を取り入れるか。** ビッグバンの種で強制ドローした人が思い出のアルバム（128）を引いたら、準備終了していた人も次の準備選択でドローが強制されるか（Q048 は公開済み FAQ）。016 No.9「準備終了のまま」と食い違いうる。016・017 は Q048 に触れていない | **取り入れる**（128 の記録は準備終了している人にも適用）。理由: Q048 は公開済み FAQ で、016 No.9 の「その後の準備選択には参加しない」は、128 の記録がないときの話と読める。取り入れないと FAQ と実装がずれる | §8-1、016 No.9、`revision: data/qa.csv` Q047・Q048 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-4 | ビッグバンの種で強制ドローした人（準備終了のまま）は、溢れ出る燃料（127。準備終了した人全員が補充 1）の対象に当たるか | **当たる**（準備終了のフラグが残るので）。Q132 の読みと同じ | §8-1、Q132 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-5 | 探査列の補充が複数のとき、先に引いたカードをどのスロットに置くか。113（広範囲レーダー）が足すカードの位置 | 補充: **空いている小さい番号から、先に引いたカードの順**（残ったカードの隣から探査山札の側へ）。113: **最大のスロット番号 + 1**（探査山札の隣）。理由: 016 No.21 の「新しいカードはいつも探査山札の隣に出る」に合わせる。05 TWO-1 は足す順・113 の位置を決めていない【実測】 | §8-3、016 No.21 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-6 | 同じ優先度の自分の探査力変動が 7 個以上になったとき（ABYSS）、自動の最大化の候補数の上限（720）を超えたらどうするか | **辞書順の最初の 1 通りを使い、警告を出す**。STANDARD は最大 2 個。5C（021）で確かめる | §6-3、016 No.11 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-7 | 探査中の行動（113・115）の順を、優先度の大きい順に固定してよいか（初版は本人が選べた） | **固定する**。R3（優先度が違えば大きい方から）に従う。結果が順で変わる組は 5A にない | §8-2、016 R3 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-8 | `stats.jsonc` の表示名と `tie_breaker_description` の用語（Charm → Amulet、removed → banished、Virgo Cluster → Virgo）を改訂版に揃えるか。ID は変えない | **揃える**（I-27 で。015 U-15 の「UI・ログも揃える」）。ID は不変 | §8-4、015 U-15 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-9 | **（高）`main` への入れ方。** 案 A（先行リファクタ + 統合ブランチ + `workflow_dispatch` で Studio に同期 + 019 と同時）か、案 D（1 PR ずつ `main`。移行の間は Studio が新旧混在）か | **案 A**。理由: 定義・エンジン・カード面が全部入れ替わるので、D は混在の期間が長く、値と絵の食い違いが避けられない（§12-3）。旧い絵のままの公開はしない（値が違うカードが 13 枚） | §12 | **案 A で進める**（2026-12-12）。メインエージェントが案 A を勧めて 2 回質問し、作者は前提の N-14 に答え、進め方への異論はなかった（指摘のない暫定案は了承として扱う） |
| N-10 | 5A の公開の前に、Studio の進行中のテーブルを全て終了させてよいか。BGA の本番に進行中のテーブルがあるか | **終了させる**（`upgradeTableDb` は書かない）。本番にあるかは【未確認】 | §3-7、017 U-03 | 暫定案のとおり終了させてよい（2026-12-12。N-14 の作者回答「今の状態使わない」から読む）。本番にも進行中のテーブルがあるかは、いまの状態を使わないので問わない |
| N-11 | JS に渡す通知の `cardNo` の名前を、5A では `cardNo`（= `typeId`）のまま据え置いてよいか | **据え置く**（019 が JS を書き直すので、名前の変更は 019 でまとめる） | §3、§11-3 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-12 | 同点処理の深淵の項（`player_score_aux`）と `tie_breaker_description` を、5A で先に入れておくか | **5A は入れない**（5C）。`aux` の桁の余裕は 021 で確かめる | §8-4 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-13 | 1 枚目に準備したカードが準備場を離れたら、次のカードを 1 枚目として扱うか（revision 側で未決定に戻った。Q060 は 2026-12-12 にアーカイブ） | **扱う**（現在の並びで判定。016 §3-10 とアーカイブ前の Q060、sim の挙動と同じ）。関係するカード: 126（「1 枚目なら +1」）、143（「1 枚目なら +1」）。位置で数える 104（N 枚目）も同じ読みに従う | §9-3、016 §3-10 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| N-14 | 移行の間に Studio の状態に頼る人や作業があるか。BGA の本番（Alpha のテーブル）への反映は手動か | （暫定案のない確認事項） | §12-1 | 作者回答（2026-12-12）: 「今の状態使わない、本番への反映は自動」。意味: (a) 移行の間、Studio と本番のいまの状態に頼る作業はない。(b) Studio に同期した内容は本番にも自動で反映される。→ 統合ブランチの同期は本番にも出るが許容し、5A がそろうまで再申請しない（§12-1）。N-9 は案 A、N-10 は暫定案のとおり。**2026-12-22 の訂正**: 管理画面で確認したところ、同期で変わるのは Studio のファイルだけで、本番の版はビルドしてデプロイしたときに変わる（[cicd.md](../development/cicd.md)） |
| N-15 | 鉱石ミキサー（121）が 2 枚以上、準備場に並ぶとき、止める効果どうしの順は。Q394・Q513 などは 1 枚の場面で、2 枚の裁定が無い | **探査出力が最大になる順を自動で選ぶ**（同値なら辞書順の最初。§6-3 の 6）。理由: 016 No.11 の「順で結果が変わるときは最大」に従う | §6-3、016 No.11、`PowerModTest::testSameCardsOfThePriorityAreOrderedToMaximizeTheOutput` | 暫定案で進める（#90 で実装。作者に質問済みで、指摘なし）。2026-12-13 に改めて質問して、指摘なし。暫定案で確定扱い |

## 受け入れ条件

- [x] 取り込みスクリプトが、`--source` に渡した revision のチェックアウトから、STANDARD 58 種の `CardDefinitions.php`・`CardTexts.php`・`CardKey` を作る。ID が付け替わっても `typeId`・`key` は変わらず、変更を報告する。（監査 2026-12-13）
- [x] `check:cards` が、017 §4.1・§4.2 の表との一致、`typeId`・`key` の一意性、コスト別の枚数を確かめて通る。（監査 2026-12-13）
- [ ] コードに、カードを数字で参照するリテラルがない（`CardKey` の定数を使う）。（監査 2026-12-13: `src/`・JS は満たす。`tests/Integration` の多くは typeId の整数で参照したまま。テストも含めるなら未達）（2026-12-13: テストのコードの番号のリテラルは対応しない。`src/`・JS は満たすので、ステータスは Implemented にした）
- [x] 発動条件と優先度（1〜6）をデータで持ち、`DrawLevel`・`PowerModStage` がなくなっている。（監査 2026-12-13）
- [x] ドロー時が優先度 6 → 1 の順で、同じ優先度は持ち主から時計回り。140 と 153 は先に解決した方が後を止める。154 は 145 で戻されても残る。111 は借りた効果の優先度で解決し、使わないこともできる。（監査 2026-12-13）
- [x] 探査力変動が優先度 4 → 1 の順で、同じ優先度の自分の効果は探査出力が最大になる順に自動で並ぶ（同値は毎回同じ）。121 の直後の 133 は Q348 の値になる。（監査 2026-12-13）
- [x] ビッグバンの種の後、ストップ済みだった人は準備終了のまま（Q048 の扱いは N-3 の回答に従う）。（監査 2026-12-13）
- [x] 探査時が探査中にまとめられ、手番の初めの行動が優先度の順に出る。探査開始時の入口がある（中身は空）。（監査 2026-12-13）
- [x] 探査列のスロット番号は探査山札からいちばん遠い端が 0 で、帰還の補充は人数によらず「0 の側に詰め、空いた小さい番号から埋める」。113 が足すカードは最大のスロット番号 + 1。（監査 2026-12-13）
- [x] 除外したカードが除外場に残り、全員に見え、名声に数えられない。（監査 2026-12-13）
- [x] 017 §5 の変更 26 枚が、§7-2 の表のとおりに実装され、それぞれテストがある。（監査 2026-12-13）
- [x] 3 人・4 人の規定枚数・列の枚数が 016 §3-9 のとおり。（監査 2026-12-13）
- [x] お守りの名声が印字の値で 1 回だけ数えられる。（監査 2026-12-13）
- [x] `main` への入れ方が N-9 の回答（案 A）のとおりで、途中の状態は `main` に入らない（統合ブランチの Studio への同期は、手動の `workflow_dispatch` のときだけ。005 の (i)）。5A がそろうまで再申請しない（§12-1）。（監査 2026-12-13: 仕組みは確認済み。統合ブランチの `main` 未マージ、「再申請しない」は確かめられない）（2026-12-13: 案 A のとおり、統合用のブランチ `feat/revised-5a` に PR #87〜#105 で積み、PR #106 で `main` に入れた。それまで `main` に 5A の途中の状態は入っていない。統合用のブランチの Studio への同期は手動の `workflow_dispatch` だけで行った。再申請はしていない）
- [x] 5B・5C の接ぎ目（§2-3 の S-1〜S-9）を塞ぐ実装がない。（監査 2026-12-13）
