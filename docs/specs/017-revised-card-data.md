# 017: 改訂版のカードデータ（STANDARD・ABYSS）

| 項目 | 内容 |
| --- | --- |
| ステータス | Approved（2026-12-12。#80。未確定事項 U-04〜U-14・U-16〜U-20 は暫定案で進める）。5A の範囲（STANDARD 58 種）は実装済み（2026-12-13、#106）。ABYSS（5C）は未実装なので Implemented にしない。2026-12-13 に revision の版 `07b9518` に合わせて表を作り直した（§1）。2026-12-21 に `c09057b5` に合わせて、変わった 5 枚の行と §9 を直した（§1「2026-12-21 の版の更新」） |
| 対応タスク | T-017 |
| 作成日 | 2026-12-12 |
| 関連仕様書 | 002（初版のカードデータ）、008（カード効果の実装方針）、010（ドロー時効果の優先度）、011（探査力変動効果の適用順）、015（全体方針）、016（改訂版のルール） |

## 目的

作者が改訂したデザイン（改訂版）の STANDARD 58 種（101〜158）と ABYSS 56 種（A101〜A156）のカードデータを 1 本の仕様書にまとめる。BGA 版は初版のカード 58 種（001〜058）で実装されているので、(1) 改訂版の全カードの一覧、(2) STANDARD の初版（いまの BGA 実装）からの差分の分類、(3) ABYSS のカードを実装の観点で分類したもの、を作り、後続の実装（カード定義データの作り直し、効果の追加）の入力にする。

## スコープ

- 対象: 改訂版 STANDARD 58 種と ABYSS 56 種の一覧（番号・名前（和・英）・所属・探査コスト・探査力・名声・発動条件・優先度・帰還整備・効果文（和・英））、データの形（改訂版の CSV と BGA 側のカード定義の対応）、STANDARD の初版からの差分、ABYSS の仕組みごとの分類、英語名・英文と用語の対応、カード画像との対応、関係する Q&A（裁定）の索引、未確定事項。
- 対象外: BLUR・CREW & DUAL（改訂版にあるが BGA 版の対象ではない）。カードによらないルール（フェイズの手順、発動条件の定義、解決の順、整備のルール、人数ごとの準備）は 016 が決める。本書は発動条件・キーワードを名前で参照し、定義は「016 を参照」とする。効果をプログラムでどう実装するかも決めない（後続の仕様書）。
- 本書の表は、改訂版の `data/cards_v2.csv` などをスクリプトで読み出して作った（手で写していない）。改訂版はまだ動いている（作者が作業中）ので、再取り込みできるように、読んだファイルと版を §1 に記す。

## 仕様

### 1. 根拠と版

本書の根拠は、改訂版の作業リポジトリ（private。以下 `revision:`）のファイルである。**読むだけで、書き込んでいない。** 本書にローカルの絶対パスは書かない。

| 項目 | 内容 |
| --- | --- |
| 読んだ日 | 2026-12-12（初版）。2026-12-13 に `07b9518` へ合わせ直した（「2026-12-13 の版の更新」の節）。**2026-12-21 に今の版 `c09057b5` へ合わせ直した**（「2026-12-21 の版の更新」の節）。2026-12-25 に `aa770e40` と比べた（表の基準は `c09057b5` のまま。「2026-12-25 の版の確認」の節） |
| revision の HEAD | **`c09057b5`（2026-12-21 09:48 +0900）**。表の基準はこの版のままで、2026-12-25 に `aa770e40` と比べた。表（§4・§6）の変わった行と §9 の索引は、`git show c09057b5:<ファイル>` の**コミット済みの内容**から作り直した（2026-12-21 に確かめた時点で、`cards_v2.csv` の作業ツリーの未コミットの差はない。A152 の優先度は作者が 5 と決めた。U-21）。その前に合わせたのは `07b9518`（2026-12-13 12:24 +0900）で、そのときの記録は次のとおり（作業ツリーの未コミットの差の件は解決済み）。最初に書いたときは `bee95f2`（2026-12-12 10:46 +0900。依頼時は `aa001e0` と聞いていたが、作業中に進んだ。revision は作者が編集中）。表（§6）と §9 の索引は、`git show 07b9518:<ファイル>` の**コミット済みの内容**から作り直した。作業ツリーに未コミットの差が 1 つある（`data/cards_v2.csv` の A152 惰眠香の 2 段目の優先度が、コミット済みの 5 に対して作業ツリーは 2。「2026-12-13 の版の更新」の節と未確定事項 U-21）ので、**表は作業ツリーではなくコミット済みの 5 を採った** |
| `revision: data/cards_v2.csv` | **改訂版カードの正本**（`c09057b5` のコミット済みの内容の SHA-256 `bbe7825deae34f16386574056122c977f441e4ddcf17bd11154a5cb00f0d6fcc`。`07b9518` のときは `61a411d8ef544a4dc0746dba582220d84aa12fe6e0dcf546736e3d1c7788b8a5`、`bee95f2` のときは `fa70dce66d9adac27619f9583a22072192dee77f4de0f4691c16ec7aa9552bea`）。列は id, ext, kind, name, subtype, affiliations, cost, power, fame, return_maintain, t1, e1, p1, t2, e2, p2, status, note, v1_timing, v1_effect。ext = `BASE` が STANDARD、`ABYSS` が ABYSS（`BLUR`・`CREW`・`DOUBLE`・`UNUSED(-1)` は対象外） |
| `revision: data/card_renumber.csv` | いまの ID（id）・初版の ID（v1）・途中の番号（r62）・名前。SHA-256 `002de65b0ed6df9cef51535ee758e5a63651aa91becb0785500d3ee9b7ad04dd`（`07b9518` のときは `43a661ed3a8cd02240d274fcf3432cd6b2659c0d003e45b2a0fabcd473213c3a`、`bee95f2` のときは `abcffa18d9b72afc680498f44ddefdd01179bde4ab813120ab7b3020384b3783`）。列 `r1129`（2026-11-29 の番号）が増え、`c09057b5` で列 `r1220`（2026-12-20 の番号）も増えた（STANDARD・ABYSS の行は `id` と同じ。付け替えは BLUR・CREW & DUAL だけ） |
| `revision: data/en/cards.csv` | 英語のカード名と効果文（id, name, e1, e2, note）。SHA-256 `10f84c7ab187669a664ad9a33e50662900b0229ab73ad24d9f590a1c5b0aae9f`（`07b9518` のときは `3310485baf8140db2c444a4f2666ab75e782249904c96391c175c3d7b17ed3d1`、`bee95f2` のときは `fbc8a2aa76d69e11c04d703e76e7eb05f1a0eeacfef25c31d4d040b2ed74ced8`） |
| `revision: data/en/terms.csv`・`data/icon_tokens.csv` | 英語の用語の表と、効果文の `[トークン]` とアイコンの対応 |
| `revision: data/amulets.csv`・`data/card_complexity.csv`・`data/flavor.csv`・`data/en/flavor.csv` | お守りの表裏と強弱、複雑度、フレーバー（和・英）。複雑度は §4.1 に入れた。フレーバーは一覧に入れない（カードごとに 1 行あり、初期カードは絵柄ごと。`flavor.csv` の key は `101-1`・`A101` の形）。BGA のカード面にフレーバーを出すと決まった（015 の未確定事項 No.10、作者回答 2026-12-12）ので、取り込みの対象には入れる |
| `revision: data/qa.csv` | Q&A（裁定）。status が 確認済み・公開済み・想定 の行だけ使う（アーカイブ・取り下げは使わない）。SHA-256 `a246c2967aa026d63dbb9227fde7c0c436a79b902395cee0afe6d9bdfc887d07`（`07b9518` のときは `49de2236063bb532d6518fc4daf5f549ba10bb7953b1222e9babd66a6b607853`、`bee95f2` のときは `1d23146d0edc3fb5bcee37f304d6eb3b18a419ee3f59f5ac8e3e5fa5e3ca93a4`） |
| `revision: scripts/text/priority.py`・`docs/glossary.md`・`docs/priority.md`・`docs/rules-summary.md`・`CLAUDE.md` | 優先度の付け方、用語の定義、解決の順、ルール概要 |
| `revision: scripts/sim/effects.py` | シミュレータの効果の実装。読みに迷ったときの参考にしただけで、簡略化があるので根拠にしていない |
| `revision: build/png/{standard,abyss,en/standard,en/abyss}/` | カード画像（756×1056 px）。§8 |

初版（いまの BGA 実装）の根拠は、このリポジトリの `docs/specs/002-card-data.md`、`docs/specs/008-card-effects.md`、`src/modules/php/Material/CardDefinitions.php`、`src/modules/php/Material/CardTexts.php` である。

**2026-12-13 の版の更新**（`bee95f2` → `07b9518`。018・020 を書く前に、016・017 を今の版に合わせた。比べ方の詳細と STANDARD・2 人用への影響は [revision-diff-2026-12-13](../development/revision-diff-2026-12-13.md)）。

- **STANDARD 58 種のデータに差はない。** `cards_v2.csv`・`en/cards.csv`・`card_complexity.csv`・`flavor.csv`・`en/flavor.csv`・`amulets.csv` の STANDARD の行（`101`〜`158`、フレーバーは `101-1` の形も）を `bee95f2` と `07b9518` で 1 行ずつ比べて、全て同じ（`card_renumber.csv` は `id`・`v1`・`r62`・`name` が同じで、列 `r1129` が増えただけ）。だから §2・§4・§5 は直していない。5A で生成した `CardDefinitions.php` なども、`npm run import:cards` で作り直すと、入力の SHA-256 と `revisionCommit` の記録が変わるだけで、カード定義は 1 字も変わらない。
- **ABYSS は 6 枚の ID が付け替えられた**（名声の変更で並びがずれたため。revision の `ideas/text/09-renumber.md` r3、2026-12-12）。中身は動かず、名前・値・効果文が ID と一緒に動いただけ（`bee95f2` の行と、ID を除いて 1 列ずつ比べて確かめた）。新旧の対応: 蒼炎のガイドマップ A119 → **A121**、壊れかけのGPS A120 → **A119**、特大拡声器 A121 → **A120**、異常検知センサー A127 → **A129**、異世界の古文書 A128 → **A127**、簡易無重力スフィア A129 → **A128**。ほかの ABYSS の 50 枚の ID・値は同じ。**帰還整備の 19 枚の ID の列は変わった**（A127 が外れ、A128 が入った。異世界の古文書は帰還整備がなく、簡易無重力スフィアはある）。
- 表は**スクリプトで作り直した**（手で写していない）: §6.1・§6.2・§6.6・§9 の行は、`git show 07b9518:data/cards_v2.csv` などから機械的に出した。作り方が正しいことは、同じスクリプトを `bee95f2` の CSV に当てて、元の表（§6.1 56 行・§6.2 56 行・§6.6 56 行・§9 241 行）が 1 字も違わずに再現できることで確かめた。§6.2 の「仕組み」の列と §6.3・§6.4 の ID の並びは、6 枚の ID を新旧の対応で置き換えて並べ直した（§6.3 の各記号のカードの一覧が §6.2 の「仕組み」の列と一致することは、スクリプトで確かめた）。§3.4 の段の数・§3.6 の帰還整備の枚数・§1 の status の件数は、`07b9518` の CSV から数え直して、変わらなかった。
- **§9（Q&A の索引）**: 239 行（241 行から、Q060・Q473・Q864 がアーカイブになって抜け、Q888 が足された）。Q060（共通。143 と CREW & DUAL の「古い鈴」。「1 枚目」の判定）は、カードの効果が変わって**アーカイブ**になり、新しい答えは出ていない（016 の未確定事項 No.24）。Q473 は Q888 に置き換わった（答えは同じ）。Q864 は CREW & DUAL のカードの効果が変わってアーカイブ。そのほか、カードの ID の付け替えに合わせて `card_ids` が直ったもの、CREW & DUAL のカード名の改名（緋燕旗 → パワー・フラッグ）に合わせて答えの文が直ったものがある（答えの意味は変わらない）。**STANDARD・ABYSS に効く新しい裁定は 0 件**（新しい裁定 Q888〜Q904 の 17 件は、Q888 が BLUR のカードと A108 の「表向き」（想定）、Q889 が BLUR、Q890〜Q904 が CREW & DUAL）。
- 作業ツリーに未コミットの差がある（上の HEAD の行。A152 の 2 段目の優先度）。作者が編集中なので、U-21 に書いた。
- この更新で見ていないもの: BLUR・CREW & DUAL の行（件数だけ）、カードの画像（revision の `build/`・`artwork/` は git の管理外で、版を比べられない）、シミュレータ。

**2026-12-21 の版の更新**（`07b9518` → `c09057b5`。作者の依頼「カード ID やイラスト・カード名が一部変わっているため、それを反映してください。blur 中心に変わったから、STANDARD・ABYSS では変わっていないかも」。比べ方・影響の一覧・裁定・ルールの文章・絵・取り込みの手順は [revision-diff-2026-12-21](../development/revision-diff-2026-12-21.md)）。

- **カード ID の付け替えは STANDARD・ABYSS とも 0 件。** `card_renumber.csv` の列 `r1220` は、`id` と違うのが BLUR・CREW & DUAL の 18 行だけ。枚数も STANDARD 58・ABYSS 56 のまま。
- **カードのデータが変わったのは 5 枚**（STANDARD 2・ABYSS 3）。値（コスト・探査力・名声・帰還整備・所属）・優先度は 1 枚も変わらない。(1) **135 アップグレードパーツ・A140 女神の息吹**: 文の「所属」が「**宙域**」（英: affiliation types → region types）。数え方は同じ（[地球]〜[深淵]の 6 種類。[Unknown]・[お守り]は数えない）。(2) **143 先駆者の道標**: 効果の段の順が入れ替わった（1 段目 探査力変動、2 段目 獲得時。中身は同じ。revision が段の順の規則（探査力変動 → 獲得時）に揃えた）。**U-12 の「CLAUDE.md の段の順と逆」は解消した。** (3) **A107**: 名前が「短気なスパナ / Short-Fuse Wrench」から「**星間直行便 / Interstellar Express**」になり、フレーバー（和・英）と絵も変わった。効果は同じ。(4) **A155 門出のお守り**: 1 段の 2 文が **2 段**（どちらも探査力変動・優先度 2）に分かれた。1 段目「2ラウンド目以降なら[探査力]+1。」、2 段目「準備場の[地球]が1枚以下なら[探査力]+1。」（英: `+1 [Power] from round 2 on.` / `+1 [Power] if your rig has 1 or fewer [Earth].`）。結果は同じ（Q383。2 つは別の条件）。**U-16 の「和文に準備場と書かれていない」は解消した。** 効果の段の数は ABYSS 67 → **68**（§3.4）。
- **A152 惰眠香の 2 段目の優先度は 5 で確定した**（作者 2026-12-20「a152は5ですね」。`07b9518` のコミット済みの値と同じ。作業ツリーの 2 は消えた）。**U-21 は解決。**
- **§9（Q&A の索引）**: 214 行（239 行から、アーカイブになった 28 行が抜け、Q934・Q954・Q992 が足された）。答えの意味が変わったものはない。答えの文が変わったのは、言い回しの追随だけ（宙域: Q145・Q146・Q821、発動タイミング: Q054・Q083・Q867、引く: Q544・Q545、改名: Q450、国家の例: Q559）。アーカイブのうち STANDARD・ABYSS・共通は Q003・Q314・Q330・Q351・Q355・Q359・Q365・Q367・Q450・Q805（理由は、関係するカードの効果が変わったという自動の印。答えの文は変わっていない。Q330 は Q934、Q367 は Q954、Q805 は Q992（Q969 を経て）に引き継がれた）。Q060 は引き続きアーカイブ（U-22）。
- 表は、変わった行だけを直した（§4.2・§6.1・§6.2・§7.2 の 135・143・A107・A140・A155 の行、§3.4 の段の数）。このうち 143・A107・A155 の名前と発動条件の行（§4.2・§6.1・§6.2）は、`check:cards` がカード定義のコードと照らすので、実装 I-76 の PR（#171）で直した。§9 と、§5.3・§5.4・§6.6 の「関係する Q&A」の列は、`git show c09057b5:data/qa.csv` からスクリプトで作り直した（作り方は下）。
- **カード面の絵と文字は、STANDARD・ABYSS とも広く変わっている**（原画 STANDARD 18 ファイル・ABYSS 11 枚の描き直しと、カード面の枠・効果の行・文中アイコンの描き方の変更）。データの仕様ではないので本書の表には入らない。取り込み直しは実装 I-76（[revision-diff-2026-12-21](../development/revision-diff-2026-12-21.md)）。
- 確かめ方（§9 の作り直し）: 同じスクリプトを `07b9518` の `qa.csv` に当てると、関係するカード・区分・status の列と、§5.3・§5.4・§6.6 の Q 番号の列（想定の印を含む）が元の表と 1 字も違わずに再現された（§9 の要点の列は人が言い換えた行があるので、答えが変わっていない行は元の要点を引き継いだ）。そのうえで `c09057b5` に当てた。

**2026-12-25 の版の確認**（`c09057b5` → `aa770e40`）。表は作り直していない。

- **カードのデータの差は 0。** STANDARD・ABYSS の `cards_v2.csv`・`en/cards.csv`・フレーバー・`card_renumber.csv`・用語・文中アイコン・`fx_mapping.csv` の行は変わっていない。
- **原画の差は 147 の 1 枚だけ**（取り込みは別の PR。I-89）。カード面の印刷用の飾り（縁など）の変更は、BGA 版に取り込まない。
- **BGA 版にかかわって意味が変わった裁定は 3 点で、どれも実装は変えない。**
  1. **Unknown は探査場のカードだが、探査列のカードでも探査山札のカードでもない**（作者 2026-12-21。Q109・Q437・Q926）。実装は Unknown を別の領域（`Zone::Unknown`）に置き、138・A134 の交換の候補は `Zone::Row` だけを見て、129・A119 は Unknown を除いて止めるので、結果は同じ。
  2. **引いたカードを見る効果は、解決するときにそのカードが準備場になければ発動しない**（作者 2026-12-21。Q954）。BGA 版で当たるのは整備中(ドロー時) の A117・A123・A129 だけで、実装（`DisposeEffects::beginDrawnConfirm`・`DrawResolver::repeatable`）は、引いたカードが準備場を離れていたら何もしないので、結果は同じ。
  3. **【コスト】の増減が効くのは探査フェイズの間だけ**（Q319・Q998）。STANDARD・ABYSS に「今ラウンド」のコストの増減をするカードはないので、影響はない。
- そのほかの答えの変更は、「改訂版の」「初版の文」などの説明を外した言い回し、参照する Q 番号の変更など。
- **§9 の索引の全体は作り直していない**（直したのは Q109・Q437・Q954 の 3 行だけ）。ほかの行の status は `c09057b5` の時点のままで、`aa770e40` では想定が確認済みになった行や、取り下げになった行（Q836・Q887）がある。

**status の意味。** `cards_v2.csv` の status は `draft`・`sample`・`balance`・`no-effect` の 4 種だが、revision のどこにも定義が書かれていない（`ideas/text/02-terms.md` に「status = sample は書き直し例」とあるだけ）。読み取れる範囲を示す。作者に確認する（未確定事項 U-01）。

| status | 件数（STANDARD / ABYSS） | 読み取れること |
| --- | --- | --- |
| `no-effect` | 5 / 2 | 効果なし（101・102・103・151・156、A153・A154） |
| `sample` | 12 / 4 | 文面を短く書き直した例（`ideas/text/02-terms.md` の「書き直し例」の節） |
| `balance` | 2 / 0 | 数値を調整したカード（119 割れない鏡、146 何かの部品。note に調整の記録がある） |
| `draft` | 39 / 50 | 上のどれでもない（下書き）。定義は不明 |

**改訂版はまだ動いている**ので、BGA 側のカード定義は、改訂版の CSV から機械的に作り直せる形にする（受け入れ条件）。ただし `revision:` は private なので、取り込みは作者の手元で行い、生成物（PHP のカード定義と英文）だけを public のこのリポジトリに置く。改訂版の内容（カード名・数値・効果文）を public のこのリポジトリに載せることは、作者が了承した（2026-12-12「push してよい」。未確定事項 U-00、015 の未確定事項 No.5）。

**用語の対応（カードデータに要る分）。** 用語の全体は 016 にもある。

| revision の用語 | CLAUDE.md の用語（BGA 版） | 備考 |
| --- | --- | --- |
| 所属 | シンボル | 初版 002 のシンボル。改訂版は「所属」（アイコンが所属を表す）。2026-12-19 から、[地球]〜[深淵]の 6 つを「宙域」、宙域＋[聖域]・[禁域]の 8 つを「領域」、カードの所属のアイコン全部（領域＋[お守り]・[Unknown]）を「所属」と呼び分ける（`revision: data/en/terms.csv`。英: region・domain・affiliation）。STANDARD・ABYSS のカードの文に出る「宙域」は 135・A140 |
| 発動条件 | 効果タイミング | ドロー時・探査力変動など（§3.4） |
| 探査コスト（[コスト]） | 探査コスト | 2 / 4 / 6 / 8 / 10（深淵）。Unknown は 10・12・13 |
| 探査力（[探査力]） | 探査力 | カード個別の値 |
| 名声（[名声]） | 名声 | 勝利点 |
| 探査出力（Output） | 探査出力 | 準備場の探査力の合計に効果を適用した値 |
| 準備場（rig） | 準備場 | 横向きのカードも準備枚数に数える |
| 山札（deck） | 山札 | 裏向きで積まれている部分 |
| デッキ（your cards） | デッキ | 改訂版では**山札・準備場・整備場**の全部（初版の BGA 版は整備場がない） |
| 探査列（the row） | 探査場の列 | 探査場のうち表向きのカード |
| 探査山札（supply pile） | 探査山札 | コスト別 |
| 整備場（dock） | （新規） | 整備したカードを置く場所。縦向き・横向きがある。016 |
| 除外場（void） | （新規。初版は「ゲームから除外」） | 除外されたカード全体。誰のものでもない（Q364・Q651） |
| 未確認帯域 / Unknown | 未確認帯域 | カード名は「Unknown」。改訂版の和文は「Unknown」と書く |
| お守り（Amulet） | お守り（Charm） | 英名が Charm から Amulet に（カード名は「… Charm」のまま。§7） |
| 補充・引き直し・探索 | （初版は文章で説明） | 用語になった。定義は `revision: docs/glossary.md`（016） |

### 2. ID の対応（STANDARD 58 種）

改訂版の ID（101〜158）は 2026-11-29 に並び順どおりに付け直したもので、初版の番号 +100 ではない（`revision: CLAUDE.md`、`data/card_renumber.csv`）。カードに刷る ID も、リポジトリの key も同じ。r62 は 2026-11-26〜29 の途中の番号で、その間に書かれた revision の古い文書の ID を読むときに使う。**名前が変わったカードは 2 枚**（137・144）。

| ID（改訂版） | 初版の ID | 途中の番号（r62） | 名前（改訂版） | 名前（初版） | 名前の変更 |
| --- | --- | --- | --- | --- | --- |
| 101 | 001 | 101 | 国旗 | 国旗 | — |
| 102 | 002 | 102 | 乗組員 | 乗組員 | — |
| 103 | 003 | 103 | 初期探査船 | 初期探査船 | — |
| 104 | 018 | 118 | ギャンブルチャージャー | ギャンブルチャージャー | — |
| 105 | 005 | 105 | ロボットアーム | ロボットアーム | — |
| 106 | 006 | 106 | 破れた地図 | 破れた地図 | — |
| 107 | 004 | 104 | コロニーキャンプ | コロニーキャンプ | — |
| 108 | 007 | 107 | レーザー照準器 | レーザー照準器 | — |
| 109 | 009 | 109 | 気まぐれなドリル | 気まぐれなドリル | — |
| 110 | 010 | 110 | 効率的な開発マニュアル | 効率的な開発マニュアル | — |
| 111 | 008 | 108 | 観測衛星 | 観測衛星 | — |
| 112 | 014 | 114 | リサイクル装置 | リサイクル装置 | — |
| 113 | 011 | 111 | 広範囲レーダー | 広範囲レーダー | — |
| 114 | 012 | 112 | 牽引可能コンテナ | 牽引可能コンテナ | — |
| 115 | 013 | 113 | 局所的な地図 | 局所的な地図 | — |
| 116 | 015 | 115 | ローバー探査機 | ローバー探査機 | — |
| 117 | 016 | 116 | 愛国ロボット | 愛国ロボット | — |
| 118 | 017 | 117 | 中継カメラ | 中継カメラ | — |
| 119 | 031 | 131 | 割れない鏡 | 割れない鏡 | — |
| 120 | 020 | 120 | 太陽系探査マニュアル | 太陽系探査マニュアル | — |
| 121 | 019 | 119 | 鉱石ミキサー | 鉱石ミキサー | — |
| 122 | 021 | 121 | 乙女座銀河団の地図 | 乙女座銀河団の地図 | — |
| 123 | 032 | 132 | 人力発電機 | 人力発電機 | — |
| 124 | 033 | 133 | 太陽光発電設備 | 太陽光発電設備 | — |
| 125 | 022 | 122 | 小型衛星 | 小型衛星 | — |
| 126 | 023 | 123 | こだわりの操縦桿 | こだわりの操縦桿 | — |
| 127 | 024 | 124 | 溢れ出る燃料 | 溢れ出る燃料 | — |
| 128 | 028 | 128 | 思い出のアルバム | 思い出のアルバム | — |
| 129 | 025 | 125 | 曇った宇宙望遠鏡 | 曇った宇宙望遠鏡 | — |
| 130 | 026 | 126 | 大振りエンジン | 大振りエンジン | — |
| 131 | 027 | 127 | 賞味期限が近い宇宙食 | 賞味期限が近い宇宙食 | — |
| 132 | 029 | 129 | 安全装置 | 安全装置 | — |
| 133 | 030 | 130 | 核熱ブースター | 核熱ブースター | — |
| 134 | 044 | 144 | ナレッジデータベース | ナレッジデータベース | — |
| 135 | 045 | 145 | アップグレードパーツ | アップグレードパーツ | — |
| 136 | 034 | 134 | 粉塵バキューマ | 粉塵バキューマ | — |
| 137 | 035 | 135 | 天の川探査マニュアル | 天の川銀河探査マニュアル | **変更** |
| 138 | 036 | 136 | 簡易ワームホール | 簡易ワームホール | — |
| 139 | 037 | 137 | ふかふかのベッド | ふかふかのベッド | — |
| 140 | 039 | 139 | 妨害電波発信機 | 妨害電波発信機 | — |
| 141 | 038 | 138 | 大まかな地図 | 大まかな地図 | — |
| 142 | 042 | 142 | アップグレードパッチ | アップグレードパッチ | — |
| 143 | 040 | 140 | 先駆者の道標 | 先駆者の道標 | — |
| 144 | 041 | 141 | 祓串 | 綺麗な小箱 | **変更** |
| 145 | 043 | 143 | 暴走転送ポッド | 暴走転送ポッド | — |
| 146 | 046 | 146 | 何かの部品 | 何かの部品 | — |
| 147 | 048 | 148 | 重力反転装置 | 重力反転装置 | — |
| 148 | 047 | 147 | 栄光への地図 | 栄光への地図 | — |
| 149 | 050 | 150 | 宇宙探査マニュアル | 宇宙探査マニュアル | — |
| 150 | 049 | 149 | 時間停止装置 | 時間停止装置 | — |
| 151 | 051 | 151 | ゼウスマテリアル | ゼウスマテリアル | — |
| 152 | 052 | 152 | 運命の天秤 | 運命の天秤 | — |
| 153 | 053 | 153 | スーパーフレア誘発装置 | スーパーフレア誘発装置 | — |
| 154 | 054 | 154 | ビッグバンの種 | ビッグバンの種 | — |
| 155 | 055 | 155 | ブラックホール発生機 | ブラックホール発生機 | — |
| 156 | 056 | 156 | Unknown | Unknown | — |
| 157 | 057 | 157 | 航路安全のお守り | 航路安全のお守り | — |
| 158 | 058 | 158 | 厄除けのお守り | 厄除けのお守り | — |

名前が変わったのは 137（天の川銀河探査マニュアル → 天の川探査マニュアル）と 144（綺麗な小箱 → 祓串。効果・数値は同じで、名前だけが変わった）。ABYSS の ID の対応（A101 ↔ 頒布済みの A001 など）は §6.1。

### 3. データの形

#### 3.1 改訂版の列と BGA 側の項目の対応

| 改訂版の列（`cards_v2.csv`） | 初版の項目（002 §2・`CardDefinition`） | 改訂版での扱い（案） |
| --- | --- | --- |
| id | カード番号（3 桁。`cardNo`） | 文字列。STANDARD は `101`〜`158`、ABYSS は `A101`〜`A156`。初版の `001`〜`058` と衝突しない |
| ext | （なし） | `BASE` = STANDARD、`ABYSS` = ABYSS。BGA 側では拡張の別（`set`）として持つ（016・後続） |
| kind / subtype | カード区分（`CardCategory`）・[国旗]・[乗組員]の判定 | `kind` は 112 行が `card`、A155・A156 だけが `amulet`（157・158 は `card`。区分は番号から決めるので `kind` は使わない）。`subtype` は 101 = 国旗、102 = 乗組員、103 = 探査船で、それ以外は空。[国旗]・[乗組員]を文に書くカード（117・118）は subtype で判定する（初版は `card_no` で判定）。区分は番号から決める（初期 = 101〜103、お守り = 157・158・A155・A156、Unknown = 156・A153・A154、他は漂流） |
| name | 名称（`nameJa`） | 和名。`revision: data/en/cards.csv` の name が英名（`nameEn`） |
| （なし） | 英語識別子（`id`。snake_case） | 未確定事項 U-04。暫定は改訂版の英名を snake_case にしたもの（§2 の表に載せていない。§3.9） |
| affiliations | シンボル（`symbols`） | `\|` 区切りのキー（§3.2）。151 だけ 5 つ |
| cost | 探査コスト（`cost`。お守りは null） | 整数。`-` は「コスト欄なし」（お守り）で null |
| power / fame | 探査力・名声（`power`・`fame`） | 印刷値は先頭の整数（§3.3）。`+`・`*`・`X` は表示上の印 |
| return_maintain | （なし） | `1` なら**帰還整備**（§3.6）。ABYSS の 19 枚 |
| t1, e1, p1 / t2, e2, p2 | 効果記述子（`effects`。1 ラベル = 1 記述子）・効果テキスト | 発動条件のキー（§3.4）・効果文・優先度（§3.5）の 3 つ組が最大 2 つ。2 段の順は `revision: CLAUDE.md` の段の順（ドロー時 → 探査力変動 → … → 整備中 → 名声変動）に従うはずだが、143 は逆（未確定事項 U-12） |
| status | （なし） | 取り込まない案（未確定事項 U-01）。意味が不明 |
| note | （なし） | 取り込まない。調整の履歴（根拠として §5・§9 に引く） |
| v1_timing, v1_effect | （初版の効果タイミング・効果テキスト） | 取り込まない。§5 の差分の根拠 |
| （`data/en/cards.csv`） e1, e2 | 英語の効果文（`CardTexts`） | 発動条件の段ごとに 1 文。§7 |
| （なし） | 枚数（`count`）・絵柄の数（`artCount`） | 101 = 6、102 = 12、103 = 6、他は 1（§8）。お守りは 157 と 158（A155 と A156）が**両面 1 枚** |

#### 3.2 所属（シンボル）のキー

`cards_v2.csv` の `affiliations` のキーと、002・実装（`Symbol` の enum）の識別子の対応。

| 改訂版のキー | 和名 | 英名（`revision: data/en/terms.csv`） | 002 の識別子 | 改訂版 STANDARD・ABYSS で持つカード |
| --- | --- | --- | --- | --- |
| `earth` | 地球 | Earth | `EARTH` | 101・102・103（と 151） |
| `solar` | 太陽系 | Solar System | `SOLAR_SYSTEM` | コスト 2（と 151） |
| `milkyway` | 天の川（銀河） | Milky Way | `MILKY_WAY` | コスト 4（と 151） |
| `virgo` | おとめ座（銀河団） | Virgo Cluster | `VIRGO_CLUSTER` | コスト 6（と 151） |
| `laniakea` | ラニアケア（超銀河団） | Laniakea | `LANIAKEA` | コスト 8（と 151） |
| `abyss` | 深淵 | Abyss | （初版にない。ABYSS の新所属。提案 `ABYSS`） | ABYSS のコスト 10（A137〜A152 の 16 枚。A130 は[深淵]を効果で参照するだけで、所属はラニアケア） |
| `unknown` | Unknown | Unknown | `UNKNOWN` | 156・A153・A154 |
| `amulet` | お守り | Amulet | `CHARM` | 157・158・A155・A156 |

- 所属は**コスト帯と対応**する（2 = 太陽系、4 = 天の川、6 = おとめ座、8 = ラニアケア、10 = 深淵。`revision: CLAUDE.md`）。探査山札の上（伏せたカード）は、そのコスト帯の所属だけを持つ効果なしのカードとして扱う（`revision: docs/glossary.md`）。
- **151 ゼウスマテリアルは所属を 5 つ**持つ（`earth|solar|milkyway|virgo|laniakea`。初版と同じ集合）。深淵は持たない。
- 「宙域」と書いた効果は[地球]〜[深淵]の 6 種類で、[お守り]・[Unknown]（と CREW & DUAL の聖域・禁域）は数えない（Q992。2026-12-19 から、文に「所属」と書いていたものを「宙域」に直した。「領域」は宙域＋[聖域]・[禁域]の 8 つ、「所属」はカードの所属のアイコン全部。旧 Q805）。
- CLAUDE.md は「お守り」を「シンボル」の 1 つとしているので、`CHARM` を `AMULET` に改名するかは未確定事項 U-04。

#### 3.3 探査力・名声の表記（`+`・`*`・`X`）

`power`・`fame` は、数字のほかに `+`・`*`・`X` を付けた文字列である。

| 表記 | 例 | 意味 | 根拠 |
| --- | --- | --- | --- |
| `N` | `2` | 印刷値が N | — |
| `N+` | `2+`（104 の `0+` など） | 印刷値が N で、効果で**増える**ことを示す印 | revision: `scripts/gen/cockpit_d.py` の `stat_base`・`stat_trend`（数字の書き方から増減の向きを決める。`7+X`・`2+`・`2*`・`X` は上がる） |
| `N*` | `2*`（126 だけ） | `+` と同じ扱い（描画は同じ）。`*` が `+` と何が違うかは書かれていない | 同上。未確定事項 U-05 |
| `X` | `X`（A130 の名声） | 印刷値は 0 で、効果で増える | 同上（`X` → 基本の値 0）。PNG も 0 に「+」の印 |
| `N+X` | `1+X`（A137〜A141 の名声）、`2+X`・`3+X` | 印刷値は N で、効果で増える | 同上 |

- **BGA 側のデータには印刷値（整数）だけを持つ**のが自然（案）。`+` などの印は効果から決まる表示の属性である。PNG の印は効果から**自動で描かれる**ので、CSV の `+` と**一致しない**カードがある。PNG にだけ印があるもの: 探査力は 121・147・157・A112・A137〜A141・A144・A155（他のカードの探査力を変える効果・お守りの効果）、名声は 135（CSV は `1`）。CSV にあって PNG にないものは無い（Python で PNG の印の位置を調べた）。値（数字）は CSV と PNG が全 114 種で矛盾しない（§8）。
- 印刷値と効果の関係の裁定: 効果で探査力が上がるカードの印刷値は、効果が発動しないとき（イベントの不変の真理など）もそのまま使う。例: 104 は 0、A118 は 2、119 は 1（Q346）。

#### 3.4 発動条件のキーと効果タイミング

`t1`・`t2` のキーと、初版の効果タイミング（002 §3.2・`EffectTiming`）の対応。定義は 016 を参照（本書は名前で参照する）。件数は STANDARD・ABYSS の効果の段の数（t1 と t2 の合計）。

| 改訂版のキー | 和名 | 英名（`revision: data/en/terms.csv`） | 初版の `EffectTiming` | 段の数（STANDARD / ABYSS） |
| --- | --- | --- | --- | --- |
| `draw` | ドロー時 | On Draw | `ON_DRAW` | 20 / 15 |
| `power-change` | 探査力変動 | Power Change | `POWER_MOD` | 17 / 4 |
| `fame-change` | 名声変動 | Fame Change | `FAME_MOD` | 5 / 9 |
| `gain` | 獲得時 | On Gain | `ON_ACQUIRE` | 5 / 5 |
| `exploring` | 探査中 | Exploring | `DURING_EXPLORE`（初版の `ON_EXPLORE`（探査時）もここに統合） | 12 / 4 |
| `explore-start` | 探査開始時 | Explore Start | （新。提案 `EXPLORE_START`） | 0 / 2 |
| `return` | 帰還時 | On Return | （新。提案 `ON_RETURN`） | 0 / 6 |
| `exclude` | 除外時 | On Banish | （新。提案 `ON_EXCLUDE`） | 0 / 1 |
| `maintain` | 整備時 | On Dock | （新。提案 `ON_MAINTAIN`） | 0 / 1 |
| `maintaining` | 整備中（常時） | Docked | （新。提案 `DOCKED`） | 0 / 2 |
| `maintaining:draw` | 整備中(ドロー時) | Docked (On Draw) | （新。提案 `DOCKED`、中の発動条件 `draw`） | 0 / 5 |
| `maintaining:power-change` | 整備中(探査力変動) | Docked (Power Change) | （新。提案 `DOCKED`、中の発動条件 `power-change`） | 0 / 7 |
| `maintaining:exploring` | 整備中(探査中) | Docked (Exploring) | （新。提案 `DOCKED`、中の発動条件 `exploring`） | 0 / 4 |
| `maintaining:gain` | 整備中(獲得時) | Docked (On Gain) | （新。提案 `DOCKED`、中の発動条件 `gain`） | 0 / 1 |
| `maintaining:preparing` | 整備中(準備中) | Docked (Prepping) | （新。提案 `DOCKED`、中の発動条件 `preparing`） | 0 / 2 |
| 合計 | | | | 59 / 68 |

- **探査時（`ON_EXPLORE`）は廃止**された。2026-11-16（r54）に探査中にまとめ、行動は自分の探査手番の初めに 1 回、[コスト]の増減は手番のあいだずっと、と決めた（`revision: docs/glossary.md`）。初版の実装で `ON_EXPLORE` だった 011・013 は、改訂版の 113・115 で `exploring` になる。
- **整備中(…)** は `maintaining:<中の発動条件>` と書かれる。中の発動条件は `draw`・`power-change`・`exploring`・`gain`・`preparing`（準備中）の 5 種で、中身のない `maintaining`（A110・A128）は、整備場にあるあいだずっと働く効果。`maintaining:preparing`（準備中）は準備選択のたびに効く。
- 新しい発動条件のキー（`explore-start`・`return`・`exclude`・`maintain`・`maintaining`・`maintaining:*`）の識別子は、後続の仕様書で決める（上の表の「提案」は仮）。
- `status = no-effect` のカードは `t1` が空（効果なし）。151 の `v1_timing` は「常時」だが効果文はない。

#### 3.5 優先度

`p1`・`p2` は同時に発動した効果の解決の順で、**数字が大きい方から先に解決する**（1〜6、既定 2）。カードの発動条件のアイコンの下の点の数で、6 は点 5 つをつないだ棒（ビッグバンの種だけ）。2026-11-26（r9）に、それまでの「0〜5 で小さい方が先」から数字を逆にした（新しい数字 = 6 − 古い数字）（`revision: scripts/text/priority.py`、`docs/glossary.md`）。**初版の 010・011 は小さい方が先（P0 が最先）なので、数字の向きが逆である。** 同じ優先度の順（お守りの持ち主から時計回り。r11）は 016。

優先度の意味（`revision: docs/priority.md` §2）: 6 最優先、5 抑止・強制、4 書き換え、3 他者・共有、2 自分、1 参照・次回。

初版の解決段階（010 §4.1・011 §4-2）と改訂版の p の対応。「同じ」は動作の順が変わらないもの。

| 初版の段階 | 初版のカード | 改訂版の p | 順の変化 |
| --- | --- | --- | --- |
| ドロー P0 | 054 | 6（154） | 同じ |
| ドロー P1 | 039・053 | 5（140・153） | 同じ |
| ドロー P2 | 043 | 4（145） | 同じ |
| ドロー P2A | 046 | 5（146） | **変わる**。P2A は P2（043）の後・P3（024）の前だったが、p5 は p4（145）より先で、140・153 と同じ数字 |
| ドロー COPY | 008 | 借りた効果の優先度（111。p2 は付くが、借りた効果の p で解決。Q339） | **変わる**。初版は「P2A の直後・P3 の前」にコピー元を選ぶ（010 K1） |
| ドロー P3 | 024 | 3（127） | 同じ |
| ドロー P4 | 036 | 3（138） | 同じ数字になる（127・138・108 が全て 3） |
| ドロー P5-順番 | 007 | 3（108） | 同じ数字になる（上と同じ） |
| ドロー P5-同時 | 005・009・010・014・020・035・050・052 | 2（105・109・110・112・120・137・149・152） | 同じ |
| ドロー P6 | 028・029・049 | 1（128・132・150） | 同じ |
| 探査力変動 S1 書き換え | 019・048 | 4（121・147） | 同じ |
| 探査力変動 S2 無効化 | 030 | 3（133） | 同じ |
| 探査力変動 S3 自身 | 016〜018・022・023・032・033・040・041・042・044・045・057 | 2（104・117・118・123・124・126・134・135・142・143・144・157） | 125（初版 022）だけ p1 になる |
| 探査力変動 S4 参照 | 031 | 1（119） | 同じ |
| 探査時・探査中（優先度なし） | 006・007・011〜013・015・021・025〜027・037・038・047 | 2（113 だけ 3） | 優先度が付く。113 は探査列を変えるので 3 |
| 獲得時・名声変動（優先度なし） | 獲得時は 004・034・040・055・058、名声変動は 032・033・041・042・045・047 | 2 | 優先度が付く |

#### 3.6 帰還整備

`return_maintain = 1` は**帰還整備**のバッジ（[帰還整備]）で、準備されていれば、帰還フェイズの初めにそのカードが整備場に置かれる（横向き）。ABYSS の 19 枚: A110・A112・A117・A119・A120・A121・A126・A128・A129・A136〜A141・A145・A150〜A152。基本的に**整備中(…)の効果を持つカードに付く**（例外: A123 スワッピングボルトはドロー時に自分を整備する。`revision: docs/glossary.md`）。整備時の効果を持つカードには付けない。準備失敗で横向きになったカードは帰還整備しない（Q081）。手順は 016。STANDARD のカードに帰還整備はない（何かの部品の横のカードが帰還整備を持つと、2 枚とも整備される。Q362）。

#### 3.7 お守り

- 表と裏が組になった**両面 1 枚**（`revision: data/amulets.csv`）: STANDARD は 157 航路安全のお守り ⇔ 158 厄除けのお守り（弱）、ABYSS は A155 門出のお守り ⇔ A156 招福のお守り（強）。同じ強さのお守りどうしが表裏（Q355）。
- 強弱は**絵の右下のバッジ**で表し、所属ではない（所属は[お守り] 1 つ。Q887。想定）。強いお守りは 5〜6 人用（ABYSS）。
- コストは `-`（なし）。157・158 は探査力 0・名声 1、A155・A156 は探査力 0・名声 2（CSV に `+` の印はない。PNG の探査力には印がある。§3.3）。名声の数え方（印刷値を数えるか、保持で +1 か）は 002 No.57 の裁定（+1 のみ）があるが、強いお守りの名声 2 についての裁定は無い（未確定事項 U-14）。
- お守りは準備枚数にも「準備場の〜」にも数えない（Q147）。1 人 1 枚まで。除外できない（初版の裁定。002 D11）。

#### 3.8 Unknown

| ID | 名前 | コスト | 探査力 | 名声 | 使う場面 |
| --- | --- | --- | --- | --- | --- |
| 156 | Unknown | 10 | 10 | 10 | コスト 10（深淵）の探査山札を入れないとき。5〜6 人は A154（`revision: ideas/rulebook/03-abyss-blur.md` の準備の手順 5） |
| A153 | Unknown II | 12 | 12 | 12 | コスト 10 を入れるとき（同上） |
| A154 | Unknown III | 13 | 13 | 13 | 5〜6 人（同上） |

- 3 種とも効果なし・両面にしない（漂流カードと同じ裏。`revision: ideas/rulebook/03-abyss-blur.md`）。1 枚ずつ。
- 終了条件（Unknown を獲得、または最上位の探査山札が尽きる。コスト 10 を入れたときは深淵の山札が尽きる）は 016。

#### 3.9 英語識別子

初版の英語識別子（002 §3・`CardDefinition::$id`）は 002 の英名案から付けた snake_case。改訂版の英名（`revision: data/en/cards.csv`）は 22 枚で初版の英名と違うので、識別子を**改訂版の英名から付け直す**か、**初版のまま**にするかを決める必要がある（未確定事項 U-04）。本書の暫定案は、改訂版の英名を snake_case にしたもの（アポストロフィは消す。例: Pioneer's Beacon → `pioneers_beacon`）。114 種で一意になることを確かめた。§2 の表と §6.1 に、暫定の識別子と初版の識別子を載せる。

### 4. STANDARD の一覧（58 種）

#### 4.1 基本の表

列: ID、名前（和・英）、所属（§3.2 のキー。`\|` 区切り）、探査コスト、探査力・名声（`cards_v2.csv` の表記のまま。§3.3）、複雑度（`revision: data/card_complexity.csv` の complexity。1 が最も単純）、status（§1）、暫定識別子（§3.9）。機械で読む表なので、列の並びを変えない（受け入れ条件）。

| ID | 初版の ID | 名前 | 英名 | 所属 | コスト | 探査力 | 名声 | 複雑度 | status | 暫定識別子 | 初版の識別子 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101 | 001 | 国旗 | Flag | `earth` | 0 | 0 | 3 | 1 | no-effect | `flag` | `flag` |
| 102 | 002 | 乗組員 | Crew | `earth` | 0 | 1 | 2 | 1 | no-effect | `crew` | `crew` |
| 103 | 003 | 初期探査船 | Starter Ship | `earth` | 0 | 2 | 1 | 1 | no-effect | `starter_ship` | `starter_ship` |
| 104 | 018 | ギャンブルチャージャー | Gamble Charger | `solar` | 2 | 0+ | 1 | 3 | draft | `gamble_charger` | `gamble_charger` |
| 105 | 005 | ロボットアーム | Robot Arm | `solar` | 2 | 2 | 0 | 2 | sample | `robot_arm` | `robot_arm` |
| 106 | 006 | 破れた地図 | Torn Map | `solar` | 2 | 2 | 0 | 2 | draft | `torn_map` | `torn_map` |
| 107 | 004 | コロニーキャンプ | Colony Camp | `solar` | 2 | 2 | 0 | 2 | sample | `colony_camp` | `colony_camp` |
| 108 | 007 | レーザー照準器 | Laser Sight | `solar` | 2 | 2 | 1 | 3 | draft | `laser_sight` | `laser_sight` |
| 109 | 009 | 気まぐれなドリル | Fickle Drill | `solar` | 2 | 2 | 2 | 2 | sample | `fickle_drill` | `capricious_drill` |
| 110 | 010 | 効率的な開発マニュアル | Lean Dev Manual | `solar` | 2 | 2 | 2 | 2 | sample | `lean_dev_manual` | `efficient_development_manual` |
| 111 | 008 | 観測衛星 | Observation Satellite | `solar` | 2 | 2 | 2 | 3 | draft | `observation_satellite` | `observation_satellite` |
| 112 | 014 | リサイクル装置 | Recycler | `solar` | 2 | 2 | 2 | 3 | sample | `recycler` | `recycler` |
| 113 | 011 | 広範囲レーダー | Wide-Area Radar | `solar` | 2 | 2 | 2 | 2 | draft | `wide_area_radar` | `wide_area_radar` |
| 114 | 012 | 牽引可能コンテナ | Towable Container | `solar` | 2 | 2 | 2 | 3 | sample | `towable_container` | `towable_container` |
| 115 | 013 | 局所的な地図 | Local Map | `solar` | 2 | 2 | 2 | 3 | draft | `local_map` | `local_map` |
| 116 | 015 | ローバー探査機 | Rover Probe | `solar` | 2 | 2 | 2 | 3 | sample | `rover_probe` | `rover_probe` |
| 117 | 016 | 愛国ロボット | Patriot Robot | `solar` | 2 | 2+ | 1 | 2 | sample | `patriot_robot` | `patriot_robot` |
| 118 | 017 | 中継カメラ | Relay Camera | `solar` | 2 | 2+ | 2 | 4 | draft | `relay_camera` | `relay_camera` |
| 119 | 031 | 割れない鏡 | Unbreakable Mirror | `milkyway` | 4 | 1+ | 3 | 4 | balance | `unbreakable_mirror` | `unbreakable_mirror` |
| 120 | 020 | 太陽系探査マニュアル | Solar Survey Manual | `milkyway` | 4 | 2 | 3 | 2 | sample | `solar_survey_manual` | `solar_system_exploration_manual` |
| 121 | 019 | 鉱石ミキサー | Ore Mixer | `milkyway` | 4 | 2 | 4 | 4 | draft | `ore_mixer` | `ore_mixer` |
| 122 | 021 | 乙女座銀河団の地図 | Virgo Cluster Map | `milkyway` | 4 | 2 | 4 | 2 | draft | `virgo_cluster_map` | `virgo_cluster_map` |
| 123 | 032 | 人力発電機 | Pedal Generator | `milkyway` | 4 | 2+ | 1+ | 4 | sample | `pedal_generator` | `pedal_generator` |
| 124 | 033 | 太陽光発電設備 | Solar Array | `milkyway` | 4 | 2+ | 1+ | 4 | draft | `solar_array` | `solar_power_plant` |
| 125 | 022 | 小型衛星 | Microsatellite | `milkyway` | 4 | 2+ | 2 | 3 | draft | `microsatellite` | `small_satellite` |
| 126 | 023 | こだわりの操縦桿 | Trusty Joystick | `milkyway` | 4 | 2* | 2 | 3 | draft | `trusty_joystick` | `fussy_control_stick` |
| 127 | 024 | 溢れ出る燃料 | Fuel Overflow | `milkyway` | 4 | 3 | 2 | 4 | draft | `fuel_overflow` | `overflowing_fuel` |
| 128 | 028 | 思い出のアルバム | Memory Album | `milkyway` | 4 | 3 | 3 | 4 | draft | `memory_album` | `memory_album` |
| 129 | 025 | 曇った宇宙望遠鏡 | Clouded Telescope | `milkyway` | 4 | 3 | 3 | 3 | draft | `clouded_telescope` | `clouded_space_telescope` |
| 130 | 026 | 大振りエンジン | Brute Engine | `milkyway` | 4 | 3 | 3 | 3 | draft | `brute_engine` | `oversized_engine` |
| 131 | 027 | 賞味期限が近い宇宙食 | Expiring Space Food | `milkyway` | 4 | 3 | 4 | 3 | draft | `expiring_space_food` | `nearly_expired_space_food` |
| 132 | 029 | 安全装置 | Safety Lock | `milkyway` | 4 | 4 | 2 | 4 | draft | `safety_lock` | `safety_device` |
| 133 | 030 | 核熱ブースター | Nuclear Booster | `milkyway` | 4 | 4 | 3 | 5 | draft | `nuclear_booster` | `nuclear_thermal_booster` |
| 134 | 044 | ナレッジデータベース | Knowledge Database | `virgo` | 6 | 0+ | 3 | 3 | draft | `knowledge_database` | `knowledge_database` |
| 135 | 045 | アップグレードパーツ | Upgrade Parts | `virgo` | 6 | 1+ | 1 | 4 | draft | `upgrade_parts` | `upgrade_parts` |
| 136 | 034 | 粉塵バキューマ | Dust Vacuum | `virgo` | 6 | 3 | 2 | 2 | draft | `dust_vacuum` | `dust_vacuum` |
| 137 | 035 | 天の川探査マニュアル | Milky Way Survey Manual | `virgo` | 6 | 3 | 3 | 2 | draft | `milky_way_survey_manual` | `milky_way_exploration_manual` |
| 138 | 036 | 簡易ワームホール | Pocket Wormhole | `virgo` | 6 | 3 | 3 | 5 | draft | `pocket_wormhole` | `makeshift_wormhole` |
| 139 | 037 | ふかふかのベッド | Fluffy Bed | `virgo` | 6 | 3 | 3 | 3 | draft | `fluffy_bed` | `fluffy_bed` |
| 140 | 039 | 妨害電波発信機 | Signal Jammer | `virgo` | 6 | 3 | 4 | 4 | draft | `signal_jammer` | `jamming_transmitter` |
| 141 | 038 | 大まかな地図 | Rough Map | `virgo` | 6 | 3 | 4 | 2 | draft | `rough_map` | `rough_map` |
| 142 | 042 | アップグレードパッチ | Upgrade Patch | `virgo` | 6 | 3+ | 2+ | 5 | sample | `upgrade_patch` | `upgrade_patch` |
| 143 | 040 | 先駆者の道標 | Pioneer's Beacon | `virgo` | 6 | 3+ | 3 | 4 | draft | `pioneers_beacon` | `pioneers_beacon` |
| 144 | 041 | 祓串 | Purification Wand | `virgo` | 6 | 3+ | 3+ | 3 | draft | `purification_wand` | `pretty_little_box` |
| 145 | 043 | 暴走転送ポッド | Runaway Teleport Pod | `virgo` | 6 | 4 | 4 | 5 | draft | `runaway_teleport_pod` | `runaway_transfer_pod` |
| 146 | 046 | 何かの部品 | Mystery Part | `laniakea` | 8 | 2 | 3 | 5 | balance | `mystery_part` | `some_part` |
| 147 | 048 | 重力反転装置 | Gravity Inverter | `laniakea` | 8 | 3 | 3 | 5 | draft | `gravity_inverter` | `gravity_inverter` |
| 148 | 047 | 栄光への地図 | Map to Glory | `laniakea` | 8 | 3 | 3 | 2 | draft | `map_to_glory` | `map_to_glory` |
| 149 | 050 | 宇宙探査マニュアル | Cosmic Survey Manual | `laniakea` | 8 | 3 | 4 | 2 | draft | `cosmic_survey_manual` | `space_exploration_manual` |
| 150 | 049 | 時間停止装置 | Time Stopper | `laniakea` | 8 | 3 | 4 | 3 | draft | `time_stopper` | `time_stopper` |
| 151 | 051 | ゼウスマテリアル | Zeus Material | `earth\|solar\|milkyway\|virgo\|laniakea` | 8 | 4 | 3 | 1 | no-effect | `zeus_material` | `zeus_material` |
| 152 | 052 | 運命の天秤 | Scales of Fate | `laniakea` | 8 | 4 | 4 | 3 | draft | `scales_of_fate` | `scales_of_fate` |
| 153 | 053 | スーパーフレア誘発装置 | Superflare Trigger | `laniakea` | 8 | 4 | 5 | 4 | draft | `superflare_trigger` | `superflare_trigger` |
| 154 | 054 | ビッグバンの種 | Big Bang Seed | `laniakea` | 8 | 4 | 5 | 5 | draft | `big_bang_seed` | `seed_of_the_big_bang` |
| 155 | 055 | ブラックホール発生機 | Black Hole Generator | `laniakea` | 8 | 4 | 6 | 2 | draft | `black_hole_generator` | `black_hole_generator` |
| 156 | 056 | Unknown | Unknown | `unknown` | 10 | 10 | 10 | 1 | no-effect | `unknown` | `unknown` |
| 157 | 057 | 航路安全のお守り | Safe Voyage Charm | `amulet` | - | 0 | 1 | 2 | sample | `safe_voyage_charm` | `safe_passage_charm` |
| 158 | 058 | 厄除けのお守り | Ward Charm | `amulet` | - | 0 | 1 | 2 | draft | `ward_charm` | `misfortune_warding_charm` |

#### 4.2 効果の表（発動条件・優先度・効果文）

発動条件は `t1`・`t2` のキー（§3.4）、括弧の数字は優先度 p（§3.5）。効果が 2 段のカードは `<br>` で区切った（上が t1）。英文は `revision: data/en/cards.csv` の e1・e2（§7）。効果なしのカードは「—」。

| ID | 名前 | 発動条件（優先度） | 効果文（和） | 効果文（英） |
| --- | --- | --- | --- | --- |
| 101 | 国旗 | — | — | — |
| 102 | 乗組員 | — | — | — |
| 103 | 初期探査船 | — | — | — |
| 104 | ギャンブルチャージャー | `power-change` (2) | このカードが準備場のN枚目なら[探査力]+N（最大5）。 | If this is the Nth card in your rig, +N [Power] (max 5 [Power]). |
| 105 | ロボットアーム | `draw` (2) | 山札の上2枚を見て、好きな順で戻す。 | Look at your top 2 cards and put them back in any order. |
| 106 | 破れた地図 | `exploring` (2) | [天の川]/[ラニアケア]の[コスト]-1。 | [MilkyWay]/[Laniakea]: [Cost]-1. |
| 107 | コロニーキャンプ | `gain` (2) | 準備場の1枚を除外する。 | Banish 1 card in your rig. |
| 108 | レーザー照準器 | `draw` (3) | 探査列の1枚を、自分しか獲得できなくする（[Unknown]除く）。 | Choose 1 card in the row (not [Unknown]). Only you can gain it. |
| 109 | 気まぐれなドリル | `draw` (2) | 直前のカードを引き直してよい。 | You may redraw the previous card. |
| 110 | 効率的な開発マニュアル | `draw` (2) | 山札の上1枚を見て、上/下に置く。 | Look at your top card. Put it on the top or bottom. |
| 111 | 観測衛星 | `draw` (2) | 探査列の[太陽系]/[天の川]1枚の[ドロー時]を発動してよい。 | You may trigger the [OnDraw] of 1 [Solar]/[MilkyWay] card in the row. |
| 112 | リサイクル装置 | `draw` (2) | 準備場の[地球]を全て引き直してよい。 | You may redraw all [Earth] in your rig. |
| 113 | 広範囲レーダー | `exploring` (3) | 探査山札1つの上1枚を探査列に加えてよい。 | You may add the top card of 1 supply pile to the row. |
| 114 | 牽引可能コンテナ | `exploring` (2) | 合計[コスト]が探査出力以下なら、もう1枚探査してよい。 | You may explore 1 more card if the total [Cost] is within your Output. |
| 115 | 局所的な地図 | `exploring` (2) | 準備場のこのカードを任意除外：[コスト]-2。 | You may banish this card from your rig: [Cost]-2. |
| 116 | ローバー探査機 | `exploring` (2) | 探査出力が最小なら[コスト]-2。 | If your Output is the lowest, [Cost]-2. |
| 117 | 愛国ロボット | `power-change` (2) | 準備場に[国旗]があれば[探査力]+3。 | +3 [Power] if your rig has a [Flag]. |
| 118 | 中継カメラ | `power-change` (2) | このカードより前に[乗組員]があれば[探査力]+2。 | +2 [Power] if a [Crew] was prepped before this card. |
| 119 | 割れない鏡 | `power-change` (1) | [探査力]+直前の[探査力]（[探査力変動]を含む。最大4）。 | +[Power] equal to the previous card's [Power] (with [PowerChange]; max 4). |
| 120 | 太陽系探査マニュアル | `draw` (2) | [太陽系]を探索してよい。 | You may search for a [Solar]. |
| 121 | 鉱石ミキサー | `power-change` (4) | 直後が非[名声変動]なら、その[探査力変動]は発動せず[名声]を[探査力]とする。 | If the next card is not [FameChange], its [PowerChange] doesn't trigger and its [Fame] becomes its [Power]. |
| 122 | 乙女座銀河団の地図 | `exploring` (2) | [おとめ座]の[コスト]-1。 | [Virgo]: [Cost]-1. |
| 123 | 人力発電機 | `power-change` (2)<br>`fame-change` (2) | 準備場の[地球]1枚につき[探査力]+1（最大3）。<br>デッキの[地球]2枚につき[名声]+1。 | +1 [Power] per [Earth] in your rig (max 3 [Power]).<br>+1 [Fame] per 2 [Earth] you own. |
| 124 | 太陽光発電設備 | `power-change` (2)<br>`fame-change` (2) | 準備場の[太陽系]1枚につき[探査力]+1（最大2）。<br>デッキの[太陽系]2枚につき[名声]+1。 | +1 [Power] per [Solar] in your rig (max 2 [Power]).<br>+1 [Fame] per 2 [Solar] you own. |
| 125 | 小型衛星 | `power-change` (1) | 準備枚数が左隣以下なら[探査力]+1。 | +1 [Power] if your rig size is no more than your left neighbor's. |
| 126 | こだわりの操縦桿 | `power-change` (2) | 直前が[太陽系]以外/1枚目なら[探査力]+1。 | +1 [Power] if the previous card is not [Solar], or this is your first card. |
| 127 | 溢れ出る燃料 | `draw` (3) | 準備終了した人は全員、補充1。 | Each player who has stopped: Refill 1. |
| 128 | 思い出のアルバム | `draw` (1) | 次の準備選択はドローしか選べない。 | Your next choice must be Draw. |
| 129 | 曇った宇宙望遠鏡 | `exploring` (2) | 探査列のカードを探査できない（[Unknown]除く）。 | You can't explore cards in the row (except [Unknown]). |
| 130 | 大振りエンジン | `exploring` (2) | [コスト]4以下のカードを探査できない。 | You can't explore cards of [Cost] 4 or less. |
| 131 | 賞味期限が近い宇宙食 | `exploring` (2) | 手番が最後なら[コスト]+1。 | If you go last, [Cost]+1. |
| 132 | 安全装置 | `draw` (1) | 次の準備選択はストップしか選べない。 | Your next choice must be Stop. |
| 133 | 核熱ブースター | `power-change` (3) | 直前の[探査力]を0にし、[探査力変動]を無効にする。 | The previous card's [Power] becomes 0, and its [PowerChange] is negated. |
| 134 | ナレッジデータベース | `power-change` (2) | 準備場1枚につき[探査力]+1（最大5）。 | +1 [Power] per card in your rig (max 5 [Power]). |
| 135 | アップグレードパーツ | `power-change` (2)<br>`fame-change` (2) | 準備場の宙域1種類につき[探査力]+1（最大3）。<br>デッキの宙域2種類につき[名声]+1。 | +1 [Power] per region type in your rig (max 3 [Power]).<br>+1 [Fame] per 2 region types you own. |
| 136 | 粉塵バキューマ | `gain` (2) | [コスト]4以下を1枚獲得する。 | Gain 1 card of [Cost] 4 or less. |
| 137 | 天の川探査マニュアル | `draw` (2) | [天の川]を探索してよい。 | You may search for a [MilkyWay]. |
| 138 | 簡易ワームホール | `draw` (3) | 山札の上1枚を、同じ[コスト]の探査列と交換してよい。 | You may swap your top card with a card of the same [Cost] in the row. |
| 139 | ふかふかのベッド | `exploring` (2) | このカードが最後の準備なら[コスト]-1。 | If this is the last card you prepped, [Cost]-1. |
| 140 | 妨害電波発信機 | `draw` (5) | このドローは全員、[おとめ座]の[ドロー時]だけ発動する。 | For this draw, everyone triggers only the [OnDraw] of [Virgo]. |
| 141 | 大まかな地図 | `exploring` (2) | 手番が最初なら[コスト]-1。 | If you go first, [Cost]-1. |
| 142 | アップグレードパッチ | `power-change` (2)<br>`fame-change` (2) | 直前が[太陽系]/[天の川]なら[探査力]+1。<br>デッキの[太陽系]と[天の川]の組ごとに[名声]+1。 | +1 [Power] if the previous card is [Solar]/[MilkyWay].<br>+1 [Fame] per pair of [Solar] and [MilkyWay] you own. |
| 143 | 先駆者の道標 | `power-change` (2)<br>`gain` (2) | このカードが1枚目なら[探査力]+1。<br>帰還時のシャッフル後、このカードを山札の上に置く。 | +1 [Power] if this is your first card.<br>On return, after shuffling, put this card on top of your deck. |
| 144 | 祓串 | `power-change` (2)<br>`fame-change` (2) | [お守り]を保持していれば[探査力]+1。<br>[お守り]を保持していれば[名声]+1。 | +1 [Power] if you hold the [Amulet].<br>+1 [Fame] if you hold the [Amulet]. |
| 145 | 暴走転送ポッド | `draw` (4) | 他の人はこのドローで引いたカードを引き直してよい。 | Other players may redraw the card they drew on this draw. |
| 146 | 何かの部品 | `draw` (5) | 1枚引いて横に置き、[探査力]・[名声]・効果・所属を加える。 | Draw 1 card beside this. Add its [Power], [Fame], effects, and affiliations. |
| 147 | 重力反転装置 | `power-change` (4) | 準備場の[探査力変動]を持たない全カードは[名声]を[探査力]とする。 | Every card in your rig without [PowerChange] uses its [Fame] as its [Power]. |
| 148 | 栄光への地図 | `exploring` (2) | [Unknown]の[コスト]-2。 | [Unknown]: [Cost]-2. |
| 149 | 宇宙探査マニュアル | `draw` (2) | 好きな1枚を探索してよい。 | You may search for any 1 card. |
| 150 | 時間停止装置 | `draw` (1) | 次の準備選択は他の人の後に選ぶ。 | Make your next choice after the other players. |
| 151 | ゼウスマテリアル | — | — | — |
| 152 | 運命の天秤 | `draw` (2) | 山札の上2枚を見て、1枚を上、残りを下に置く。 | Look at your top 2 cards. Put 1 on top and the other on the bottom. |
| 153 | スーパーフレア誘発装置 | `draw` (5) | このドローの他の人の[ドロー時]は発動しない。 | On this draw, other players' [OnDraw] don't trigger. |
| 154 | ビッグバンの種 | `draw` (6) | 次の準備選択は全員ドロー（準備終了した人も）。 | Everyone's next choice is Draw (even players who stopped). |
| 155 | ブラックホール発生機 | `gain` (2) | デッキの2枚までを除外する。 | Banish up to 2 of your cards. |
| 156 | Unknown | — | — | — |
| 157 | 航路安全のお守り | `power-change` (2) | 2ラウンド目以降なら[探査力]+1。 | +1 [Power] from round 2 on. |
| 158 | 厄除けのお守り | `gain` (2) | 準備場の1枚を任意除外。 | You may banish 1 card in your rig. |

### 5. STANDARD の初版からの差分

初版（いまの BGA 実装）と改訂版の STANDARD 58 種を、2 通りで突き合わせた。(a) `cards_v2.csv` の `v1_effect`・`v1_timing` と新しい t/e、(b) BGA 側の実装（`CardDefinitions.php`。初版の番号は `card_renumber.csv` の v1 で対応づける）の数値（探査コスト・探査力・名声・シンボル）・効果の記述子と、改訂版の値（スクリプトで比べた。数値が 1 つでも違えば「数値の変更」）。「変更なし」は、効果文を 1 枚ずつ読んで、言い換えだけで動作が初版の実装と同じと確かめたもの。

**分類**（複数に当たれば全部書く）:

- **N 変更なし**: 文面の言い換えだけで、動作が初版の実装と同じ。
- **V 数値の変更**: 探査コスト・探査力・名声・シンボルのどれかが違う（`+` などの印だけの違いは含めない）。
- **E 効果の変更**: 動作が変わる（上限が付く、任意になる、条件が変わる、名声変動が消える・「2 枚につき」になる、など）。
- **T 発動条件・優先度の変更**: 初版 010・011 で決めた順や、記述子の発動条件が変わるもの。
- **C 要確認**: 文面だけでは初版と同じ動作か判断できない。
- **R 名称の変更**: 和名が変わった（分類の件数には「その他」として別に数える）。

**集計**（58 種）: 変更なし 32 枚・数値の変更 13 枚（117・121・123・124・128・134・135・137・142・146・148・154・157）・効果の変更 14 枚（104・111・115・119・123・124・130・134・135・136・138・146・147・148）・発動条件・優先度の変更 8 枚（108・111・113・115・121・125・138・146）・要確認 1 枚（143）・名称の変更 2 枚（137・144）。「効果の変更」「数値の変更」は 1 枚が複数に当たる（効果と数値の両方が変わる 123・124・134・135・146・148 など）

#### 5.1 数値の変更（13 枚）

数値が違うカードは、探査コスト・シンボルは全て同じで、**名声 12 枚、探査力 1 枚**。

| ID | 名前 | 変更 |
| --- | --- | --- |
| 117 | 愛国ロボット | 名声 2 → 1 |
| 121 | 鉱石ミキサー | 名声 2 → 4 |
| 123 | 人力発電機 | 名声 0 → 1 |
| 124 | 太陽光発電設備 | 名声 0 → 1 |
| 128 | 思い出のアルバム | 名声 4 → 3 |
| 134 | ナレッジデータベース | 名声 4 → 3 |
| 135 | アップグレードパーツ | 名声 0 → 1 |
| 137 | 天の川探査マニュアル | 名声 2 → 3 |
| 142 | アップグレードパッチ | 名声 3 → 2 |
| 146 | 何かの部品 | 名声 4 → 3 |
| 148 | 栄光への地図 | 名声 2 → 3 |
| 154 | ビッグバンの種 | 名声 6 → 5 |
| 157 | 航路安全のお守り | 探査力 1 → 0 |

#### 5.2 全体にかかわる変更（カード単位の表に入らないもの）

STANDARD のカードの動作に効くが、016 が決める共通のルールの変更を挙げる（本書は定義しない。影響するカードだけを示す）。

| 記号 | 変更 | 影響するカード | 根拠 |
| --- | --- | --- | --- |
| A | **探査時の廃止**。「探査時」を「探査中」にまとめた | 113・115（初版の 011・013）。ほかの探査中のカードも優先度が付く | `revision: docs/glossary.md`（2026-11-16、r54） |
| B | **除外先が除外場**になった（初版は「ゲームから除外」）。除外したカードの名声は数えない点は同じ（Q001）が、除外場から整備・獲得できる効果が ABYSS・CREW & DUAL にある | 107・115・155・158 | `revision: docs/glossary.md`（除外場）、Q001・Q364・Q384 |
| C | **「デッキ」に整備場が入る**（初版の BGA 実装は山札・準備場・このラウンドの獲得カード。008 §0.2）。ABYSS を入れたときに効く | 155（デッキの 2 枚まで除外）、123・124・135・142・148 の名声変動（デッキを数える） | `revision: docs/glossary.md`（デッキ）。ただし整備はデッキの整備場のカードを選べない（Q521） |
| D | **交換・入れ替えは獲得ではない**（[獲得時]は発動せず、「獲得できない」でも止まらない。1 ラウンド 1 枚の獲得にも数えない）。初版の実装は 036 の入れ替えを獲得とみなし、[獲得時]を発動する（008 N-1、002 No.42） | 138 | Q124・Q125・Q139・Q259・Q435 |
| E | **優先度の数字が逆向き**（大きい方が先）。同じ優先度は、お守りの持ち主から時計回り。ほかの人に影響しない効果は全員が同時に解決してよい（r11） | 全ドロー時・探査力変動・探査中・帰還時 | `revision: docs/priority.md`、§3.5 |
| F | **横向き（準備失敗）のカードの数え方**（2026-11-16）: 所属・[コスト]・[名声]・[探査力]を数える・合計する・比べる効果に入れない。準備枚数にはいつも数える。除外・整備・引き直しの対象にはできる | 所属・[探査力変動]の有無を数える・見る 117・118・123・124・126・135・142・147。準備枚数を数える 104・125・134（横向きも数える） | `revision: docs/glossary.md`（横向き）、Q379 |
| G | **[コスト]の条件は増減を反映した後で見る**（効果で獲得・除外するときの「[コスト] 4 以下」など。探査手番のあいだは探査中の増減も入る） | 130・136 | Q070・Q319・Q481 |
| H | **何かの部品と横のカードは準備場では一体の 1 枚**（探査力・名声・コスト・効果・所属・種別を合わせ持つ。準備枚数は 1。整備場ではそれぞれ 1 枚） | 146 と、準備場の枚数・所属を数える全カード | Q128・Q362・Q410・Q412・Q479・Q519 |
| I | 引き直し・探索・補充が用語になった（定義は `revision: docs/glossary.md`）。動作は初版の実装と同じと読める | 109・112・120・127・137・149 | `revision: docs/glossary.md`（改訂版の用語）、Q130 |
| J | **初期カードの絵柄が 6 人分**（国旗 6・乗組員 12・初期探査船 6）。初版は 4 人分 | 101・102・103 | §8 |

#### 5.3 カードごとの差分

「初版の実装のどこに影響するか」は、初版の効果記述子のキー（`EffectKind`）・パラメーターと、008・010・011 の節。Q&A は、そのカードの `card_ids`・`related_card_ids` に入っている行（status が想定のものは「想定」と付けた。全文は §9 の索引）。

| ID | 名前 | 分類 | 何が変わったか | 初版の実装での影響 | 関係する Q&A |
| --- | --- | --- | --- | --- | --- |
| 104 | ギャンブルチャージャー | 効果の変更 | 「このカードを含め、準備場にある自分のカードの枚数だけ +1」が「このカードが準備場の N 枚目なら +N（**最大 5**）」になり、上限 5 が付いた。探査力の印は「0+」（印刷値は 0 のまま）。 | `POWER_SELF_BONUS`（rule=`INDEX_IN_PREP`）に上限（5）のパラメーターが要る。008 の 018、011 の S3。 | Q127・Q128・Q346・Q414・Q482 |
| 108 | レーザー照準器 | 発動条件・優先度の変更 | 初版の実装は `ON_DRAW`（P5-順番）と `DURING_EXPLORE` の 2 つの記述子だったが、改訂版は「ドロー時」の 1 段（p3）。効果（今ラウンドのあいだ、選んだ探査列のカードは自分しか獲得できない。[Unknown]は選べない）は同じ。 | `LOCK_ROW_CARD` の記述子が 2 つ → 1 つ。`draw_level` P5_SEQ → p3（127・138 と同じ数字になる。§3.5）。008 の 007。 | Q109・Q125・Q349・Q438・Q440・Q445（想定）・Q455・Q459・Q829（想定）・Q830（想定） |
| 111 | 観測衛星 | 効果の変更・発動条件・優先度の変更 | (1) 「発動する」が「**発動してよい**」になり、任意になった（Q329。初版の実装は強制）。(2) 借りた効果は、借りたカードではなく**借りた効果の優先度**で解決する（Q339）。初版は「P2A の直後・P3 の前に選ぶ」（010 K1）。(3) 整備中(ドロー時)は借りられない（Q126）。(4) 引き直しなど「直前」を使う効果を借りたら、観測衛星の直前のカードが対象（Q429）。 | `COPY_DRAW_EFFECT` を `optional` にする。`draw_level` COPY（順序 27）の扱いを改める。010 K1・§6.1 手順 6b、008 の 008。 | Q126・Q329・Q339・Q424・Q427・Q429 |
| 113 | 広範囲レーダー | 発動条件・優先度の変更 | 効果は同じ（探査山札 1 つの上 1 枚を探査列に加えてよい）。発動条件が「探査時」から「**探査中**」になり（r54 で探査時を探査中にまとめた）、優先度 3 が付いた（探査列を変える効果）。 | `ON_EXPLORE` を廃止して `DURING_EXPLORE` に統合する（§3.4）。`ADD_PILE_TOP_TO_ROW` の記述子の timing と優先度。008 の 011、docs/priority.md（revision）の「探査中」。 | Q013・Q014・Q377・Q382 |
| 115 | 局所的な地図 | 効果の変更・発動条件・優先度の変更 | (1) [コスト]の減り方が **-1 から -2** になった。(2) 発動条件が「探査時」から「探査中」になった（他は同じ。準備場のこのカードを任意除外して、[コスト]を下げる）。 | `COST_MODIFIER` の amount -1 → -2、timing `ON_EXPLORE` → `DURING_EXPLORE`。008 の 013。 | Q001・Q015・Q110・Q317・Q456・Q457・Q853・Q863 |
| 117 | 愛国ロボット | 数値の変更 | **名声 2 → 1**。探査力は 2 のまま（印「2+」）。効果は同じ（準備場に[国旗]があれば[探査力]+3）。 | カード定義の名声のみ。 | Q018・Q327・Q411 |
| 119 | 割れない鏡 | 効果の変更 | (1) 「直前の[探査力]だけ +1」に**上限 4** が付いた。(2) 初版の「1 枚目なら +1」が**なくなった**（強いため。revision: cards_v2.csv の note）。(3) 「[探査力変動]を含む」と明記された（直前のカードの探査力変動を反映した値を足す。初版の実装の S4 と同じ）。探査力の印は「1+」（印刷値は 1）。 | `POWER_REFERENCE` に上限（4）を足し、「1 枚目なら +1」の分岐を消す。008 の 031、011 の S4。 | Q127・Q133・Q346・Q414・Q425・Q430 |
| 121 | 鉱石ミキサー | 数値の変更・発動条件・優先度の変更 | **名声 2 → 4**。文面は言い換え（直後が[名声変動]を持たなければ、その[探査力変動]は発動せず、[名声]を[探査力]とする。「次に準備するカード」が「直後」になった）。ただし**直後が 133 核熱ブースターのときの結果が、初版の実装と変わる**: 初版は「019 は 030 の効果を妨げない」（011 No.2）で鉱石ミキサーが 0 になったが、改訂版は核熱ブースターの[探査力変動]も発動しないので、核熱ブースターは名声の 3、鉱石ミキサーは 2 のまま（Q348）。016 §3-4-3・016 の未確定事項 No.10。 | カード定義の名声。`POWER_REWRITE`（target=次のカード）が、次のカードの `POWER_NEGATE` も止めるようにする。011 §4-4、008 の 019。 | Q022・Q079・Q129・Q327・Q347・Q348・Q394・Q410・Q430・Q482・Q513・Q514 |
| 123 | 人力発電機 | 効果の変更・数値の変更 | **名声 0 → 1**。探査力変動に**上限 3** が付いた（初版は枚数分 +1・上限なし）。名声変動は「デッキの[地球]**2 枚につき**+1」になった（初版は 1 枚につき +1）。 | `POWER_SELF_BONUS`（`COUNT_SYMBOL`）に上限、`FAME_BONUS`（`COUNT_SYMBOL`）に「N 枚につき」（割る数 2）を足す。008 の 032、008 §3。 | Q129・Q482・Q626 |
| 124 | 太陽光発電設備 | 効果の変更・数値の変更 | **名声 0 → 1**。探査力変動に**上限 2** が付いた。名声変動は「デッキの[太陽系]2 枚につき」+1（初版は 1 枚につき）。 | 123 と同じ（008 の 033）。 | — |
| 125 | 小型衛星 | 発動条件・優先度の変更 | 効果は同じ（準備枚数が左隣以下なら[探査力]+1）。優先度が p1（参照）になった（初版の実装は S3 `SELF`）。 | `power_mod_stage` SELF → REFERENCE 相当。011 §3・§8。結果は変わらないはず（準備枚数は他の探査力変動で変わらない）だが、段階の定義は 016・後続で確かめる。 | Q775・Q778 |
| 128 | 思い出のアルバム | 数値の変更 | **名声 4 → 3**。効果は同じ（次の準備選択はドローしか選べない）。 | カード定義の名声のみ。 | Q034・Q048・Q132・Q326・Q338・Q393・Q423・Q545 |
| 130 | 大振りエンジン | 効果の変更 | 「探査できない」対象が**所属（[太陽系]・[天の川]）から[コスト] 4 以下**に変わった（Q135・Q136。ゼウスマテリアルは探査できる。[コスト]は増減を反映した後で見る。Q070）。 | `EXPLORE_BAN`（scope=`EXPLORE_FIELD`, symbols）→ [コスト]の上限（4）を条件にする。008 の 026。 | Q070・Q135・Q136 |
| 134 | ナレッジデータベース | 効果の変更・数値の変更 | **名声 4 → 3**。探査力変動に**上限 5** が付いた（初版は準備枚数分 +1・上限なし）。探査力の印は「0+」。 | `POWER_SELF_BONUS`（`PREP_COUNT`）に上限（5）。008 の 044。 | Q346 |
| 135 | アップグレードパーツ | 効果の変更・数値の変更 | **名声 0 → 1**。探査力変動の「宙域の種類数」（2026-12-21 までは「所属の種類数」）に**上限 3**。名声変動は「デッキの宙域**2 種類につき** +1」（同じく旧「所属」。初版は 1 種類につき）。「宙域の種類」は[地球]〜[深淵]の 6 種類で、[お守り]・[Unknown]は数えない（Q992。2026-12-21 までは文に「所属の種類」と書いてあり、Q805）。 | `POWER_SELF_BONUS`・`FAME_BONUS`（`KIND_COUNT`）に上限（3）と割る数（2）。種類の集合が 5 から 6（深淵が入る）に変わる。008 の 045。 | Q044・Q145・Q146・Q821・Q992（想定） |
| 136 | 粉塵バキューマ | 効果の変更 | 獲得する対象が「探査場の[太陽系]または[天の川]**のみ**を持つカード」から「**[コスト] 4 以下**のカード」に変わった（Q134・Q069。探査山札の上も選べる。[コスト]は増減を反映した後で見る。Q319）。 | `FREE_ACQUIRE` の候補の条件（シンボル → [コスト] 4 以下）。008 の 034。 | Q004・Q069・Q070・Q125・Q134・Q319・Q386・Q435・Q455・Q465・Q559 |
| 137 | 天の川探査マニュアル | 数値の変更・名称の変更 | **名声 2 → 3**。名称が「天の川**銀河**探査マニュアル」から「天の川探査マニュアル」に変わった。効果は同じ（[天の川]を探索してよい）。 | カード定義の名声と名称のみ。 | Q023・Q130・Q403・Q413 |
| 138 | 簡易ワームホール | 効果の変更・発動条件・優先度の変更 | (1) 入れ替えた後に**山札をシャッフルしない**（交換したカードは山札の上に残る。Q328）。初版の実装はシャッフルする。(2) 山札の上に来るカードは**獲得ではない**ので、そのカードの[獲得時]は発動しない（Q124・Q139）。初版の実装は獲得とみなして発動する。(3) 優先度が p3 になった（初版は P4）。(4) 入れ替えないときは山札の上に戻し、表にして全員に見せる（Q476）。 | `SWAP_ROW_WITH_DECK_TOP` の手順 5（シャッフル）と手順 6（獲得時の発動）を消す。`draw_level` P4 → p3。008 の 036、010 §4.1 の P4、008 N-1。 | Q124・Q125・Q139・Q328・Q413・Q416・Q474・Q476・Q934 |
| 142 | アップグレードパッチ | 数値の変更 | **名声 3 → 2**（印「2+」）。探査力変動・名声変動の文は言い換えのみ（直前が[太陽系]/[天の川]なら[探査力]+1。デッキの[太陽系]と[天の川]の組ごとに[名声]+1。組はアイコンの数で作る。Q064・Q142）。 | カード定義の名声のみ。 | Q064・Q142 |
| 143 | 先駆者の道標 | 要確認 | 獲得時の文が「帰還時のシャッフル後、このカードを山札の上に置く」だけになり、初版の「**探査フェイズで**このカードを獲得したとき」という限定が文面から消えた。初版の実装は探査フェイズの獲得だけを記録する（探査フェイズ以外の獲得は記録しない）。「1 枚目なら[探査力]+1」は同じ。未確定事項 U-08。 | `MARK_TOP_AFTER_SHUFFLE`（params only_phase=`EXPLORE`）。008 の 040、002 No.45。 | Q060（アーカイブ）・Q414・Q535・Q549 |
| 144 | 祓串 | 名称の変更 | 名称が「綺麗な小箱」から「**祓串**」に変わった（英名は Pretty Little Box → Purification Wand）。効果は同じ（[お守り]を保持していれば[探査力]+1、[名声]+1）。数値も同じ。 | 名称・英語識別子（`pretty_little_box`）のみ。008 の 041。 | — |
| 146 | 何かの部品 | 効果の変更・数値の変更・発動条件・優先度の変更 | (1) **名声 4 → 3**（revision: cards_v2.csv の note は「4→2」だが値は 3 で、PNG も 3。未確定事項 U-07）。(2) 横に置いたカードの**[名声]も加わる**（初版は[探査力]・効果・所属）。準備場では一体の 1 枚として扱い、[コスト]も 2 枚の合計（Q410・Q519）。(3) 優先度が p5 になり、初版の「P2A（043 の後、024 の前）」と順が変わった。140・153（p5）と同じ数字で、お守りの持ち主から時計回り（Q140。想定）。 | `ATTACH_CARD` の「加えるもの」に名声を足す。`draw_level` P2A → p5。010 §4.1 の P2A・H6・J1・J2、008 の 046。 | Q128・Q140（想定）・Q361・Q362・Q363・Q400・Q410・Q411・Q412・Q418・Q422・Q424・Q430・Q479・Q482・Q483・Q519 |
| 147 | 重力反転装置 | 効果の変更 | 対象が「準備場の全カード」から「準備場の**[探査力変動]を持たない**全カード」に絞られた。初版は[探査力変動]を持つカードも発動しなくして書き換えていた。[名声変動]を持つカードに効かない点は共通の決まり（revision: docs/glossary.md）。何かの部品の横のカードが[探査力変動]を持てば、部品も持つことになる（Q482）。 | `POWER_REWRITE`（target=`ALL`）の対象判定。011 §3・§4-4、008 の 048。 | Q022・Q347・Q348・Q394・Q410・Q482・Q513・Q514 |
| 148 | 栄光への地図 | 効果の変更・数値の変更 | (1) **名声変動がなくなった**（初版は「デッキに[Unknown]があれば[名声]+3」）。探査中の「[Unknown]の[コスト]-2」だけが残る。(2) **名声 2 → 3**。 | `FAME_BONUS`（`HAS_CARD` 056）の記述子を消す。`reads_deck` の対象から外れる。008 の 047。 | Q068・Q456 |
| 154 | ビッグバンの種 | 数値の変更 | **名声 6 → 5**。効果は同じ（次の準備選択は全員ドロー。準備終了した人も）。優先度 p6 = 初版の P0。 | カード定義の名声のみ。 | Q034・Q047・Q048・Q132・Q133・Q326・Q338・Q339・Q373・Q393・Q401・Q405・Q423・Q741 |
| 157 | 航路安全のお守り | 数値の変更 | 探査力の**印刷値 1 → 0**（CSV に印はないが、PNG には探査力の印がある）。効果が「1 ラウンド目はこのカードの[探査力]は 0 として扱う」から「2 ラウンド目以降なら[探査力]+1」になった。ラウンドごとの探査力は同じ（1 ラウンド目 0、2 ラウンド目以降 1）。名声 1 は同じ。Q346・Q077。 | `CHARM_POWER`（zero_on_round=1）を「+1（ラウンド 2 以降）」の形に直す。カード定義の探査力 1 → 0。008 の 057。 | Q077・Q147・Q422・Q432・Q442・Q467・Q515 |

#### 5.4 変更なしと判断した 32 枚の根拠

**変更なし**の 32 枚は、効果文・数値・所属を初版の実装と 1 枚ずつ突き合わせ、言い換えだけと確かめた。優先度は、初版の段階（`DrawLevel`・`PowerModStage`。§3.5 の対応）から期待される p と改訂版の p が一致することをスクリプトで確かめた（優先度のない探査中・獲得時・名声変動は 2）。「初版の実装」は 008 の節と `CardDefinitions.php` の記述子。

| ID | 名前 | 確かめたこと | 初版の実装 → 改訂版の発動条件（優先度） | 関係する Q&A |
| --- | --- | --- | --- | --- |
| 101 | 国旗 | 効果なし。数値・所属も同じ。絵柄が 4 種から 6 種に増えた（§8）。 | 効果なし | Q327・Q409・Q411 |
| 102 | 乗組員 | 効果なし。数値・所属も同じ。絵柄が 8 種から 12 種に増えた（§8）。 | 効果なし | — |
| 103 | 初期探査船 | 効果なし。数値・所属も同じ。絵柄が 4 種から 6 種に増えた（§8）。 | 効果なし | Q410・Q422 |
| 105 | ロボットアーム | 言い換えのみ（山札の上 2 枚を見て、好きな順で戻す）。 | 初版 `ON_DRAW DECK_TOP_PEEK[n=2, mode=REORDER] P5Sim` → 改訂版 `draw` (2) | Q084 |
| 106 | 破れた地図 | 言い換えのみ（[天の川]/[ラニアケア]の[コスト]-1）。初版の実装も `DURING_EXPLORE`（探査中）。 | 初版 `DURING_EXPLORE COST_MODIFIER[amount=-1, scope=EXPLORE_FIELD, symbol_filter=[MILKY_WAY, LANIAKEA]]` → 改訂版 `exploring` (2) | Q006・Q007・Q008・Q015・Q456 |
| 107 | コロニーキャンプ | 言い換えのみ（準備場の 1 枚を除外する。強制）。除外したカードが「除外場」に置かれる点は全体の変更（§5.2 の B）。 | 初版 `ON_ACQUIRE ACQUIRE_EXCLUDE_PREP[min=1, max=1]` → 改訂版 `gain` (2) | Q001・Q004・Q123・Q124・Q366・Q435・Q465・Q808 |
| 109 | 気まぐれなドリル | 言い換えのみ（直前のカードを引き直してよい。新しく引いたカードのドロー時は発動しない）。 | 初版 `ON_DRAW RETURN_AND_REDRAW[selector=PREV_CARD] P5Sim/optional` → 改訂版 `draw` (2) | Q089・Q127・Q400・Q413・Q429・Q483・Q862 |
| 110 | 効率的な開発マニュアル | 言い換えのみ（山札の上 1 枚を見て、上か下に置く）。 | 初版 `ON_DRAW DECK_TOP_PEEK[n=1, mode=TOP_OR_BOTTOM] P5Sim` → 改訂版 `draw` (2) | Q427 |
| 112 | リサイクル装置 | 言い換えのみ（準備場の[地球]を全て引き直してよい）。 | 初版 `ON_DRAW RETURN_AND_REDRAW[selector=SYMBOL_CARDS, symbol=EARTH] P5Sim/optional` → 改訂版 `draw` (2) | Q016・Q127・Q400・Q413・Q429 |
| 114 | 牽引可能コンテナ | 言い換えのみ（合計[コスト]が探査出力以下なら、もう 1 枚探査してよい）。 | 初版 `DURING_EXPLORE ADDITIONAL_EXPLORE optional` → 改訂版 `exploring` (2) | Q008・Q015・Q110・Q368・Q392・Q441・Q447・Q470・Q653・Q725・Q735 |
| 116 | ローバー探査機 | 言い換えのみ（探査出力が最小なら[コスト]-2。同数でも最小。Q017・Q380）。 | 初版 `DURING_EXPLORE COST_MODIFIER[amount=-2, scope=EXPLORE_FIELD, condition=MIN_OUTPUT]` → 改訂版 `exploring` (2) | Q015・Q017・Q380・Q392・Q442・Q456 |
| 118 | 中継カメラ | 言い換えのみ（このカードより前に[乗組員]があれば[探査力]+2）。 | 初版 `POWER_MOD POWER_SELF_BONUS[rule=HAS_CARD_BEFORE, card_no=002, amount=2] own/target=Own` → 改訂版 `power-change` (2) | Q019・Q411・Q430 |
| 120 | 太陽系探査マニュアル | 言い換えのみ（[太陽系]を探索してよい）。 | 初版 `ON_DRAW DECK_SEARCH_TO_TOP[symbol=SOLAR_SYSTEM] P5Sim/optional` → 改訂版 `draw` (2) | Q023・Q055・Q130・Q403・Q413 |
| 122 | 乙女座銀河団の地図 | 言い換えのみ（[おとめ座]の[コスト]-1）。 | 初版 `DURING_EXPLORE COST_MODIFIER[amount=-1, scope=EXPLORE_FIELD, symbol_filter=[VIRGO_CLUSTER]]` → 改訂版 `exploring` (2) | Q006・Q007・Q008・Q015・Q287・Q345・Q456・Q461 |
| 126 | こだわりの操縦桿 | 言い換えのみ。「/1 枚目なら」が文に入ったが、初版の実装（008 の 023）も「最初に準備されたカードでも +1」だった。探査力の印は「2*」（§3.3）。 | 初版 `POWER_MOD POWER_SELF_BONUS[rule=PREV_LACKS_SYMBOL, symbol=SOLAR_SYSTEM, amount=1] own/target=Own` → 改訂版 `power-change` (2) | Q414・Q430 |
| 127 | 溢れ出る燃料 | 言い換えのみ（準備終了した人は全員、補充 1）。優先度 p3 = 初版の P3。 | 初版 `ON_DRAW EXTRA_PREPARE_FINISHED P3` → 改訂版 `draw` (3) | Q055・Q131・Q132・Q133・Q334・Q401・Q413 |
| 129 | 曇った宇宙望遠鏡 | 言い換えのみ（探査列のカードを探査できない。[Unknown]除く）。 | 初版 `DURING_EXPLORE EXPLORE_BAN[scope=ROW, except=UNKNOWN]` → 改訂版 `exploring` (2) | Q029・Q109・Q134・Q437 |
| 131 | 賞味期限が近い宇宙食 | 言い換えのみ（手番が最後なら[コスト]+1）。 | 初版 `DURING_EXPLORE COST_MODIFIER[amount=1, scope=EXPLORE_FIELD, condition=LAST_IN_ORDER]` → 改訂版 `exploring` (2) | Q015・Q868 |
| 132 | 安全装置 | 言い換えのみ（次の準備選択はストップしか選べない）。 | 初版 `ON_DRAW NEXT_CHOICE_RESTRICTION[mode=STOP_ONLY] P6` → 改訂版 `draw` (1) | Q326・Q338・Q393・Q404・Q423・Q545 |
| 133 | 核熱ブースター | 言い換えのみ（直前の[探査力]を 0 にし、[探査力変動]を無効にする）。 | 初版 `POWER_MOD POWER_NEGATE Negate/target=Prev` → 改訂版 `power-change` (3) | Q036・Q133・Q348・Q409・Q414・Q425・Q430 |
| 139 | ふかふかのベッド | 言い換えのみ（このカードが最後の準備なら[コスト]-1）。 | 初版 `DURING_EXPLORE COST_MODIFIER[amount=-1, scope=EXPLORE_FIELD, condition=IS_LAST_PREPARED]` → 改訂版 `exploring` (2) | Q015・Q059・Q434 |
| 140 | 妨害電波発信機 | 言い換えのみ（このドローは全員、[おとめ座]の[ドロー時]だけ発動する）。優先度 p5 = 初版の P1。 | 初版 `ON_DRAW DRAW_SUPPRESSION P1` → 改訂版 `draw` (5) | Q076・Q140（想定）・Q141（想定）・Q326・Q407・Q427 |
| 141 | 大まかな地図 | 言い換えのみ（手番が最初なら[コスト]-1）。 | 初版 `DURING_EXPLORE COST_MODIFIER[amount=-1, scope=EXPLORE_FIELD, condition=FIRST_IN_ORDER]` → 改訂版 `exploring` (2) | Q015 |
| 145 | 暴走転送ポッド | 言い換えのみ（他の人はこのドローで引いたカードを引き直してよい）。「ドロー時効果を発動する前に決める」の一文が消えたが、p4 は p3 以下より前に解決するので同じ。優先度 p4 = 初版の P2。 | 初版 `ON_DRAW RETURN_DRAWN_CARD P2/optional` → 改訂版 `draw` (4) | Q143（想定）・Q144・Q393・Q400・Q954（想定） |
| 149 | 宇宙探査マニュアル | 言い換えのみ（好きな 1 枚を探索してよい）。 | 初版 `ON_DRAW DECK_SEARCH_TO_TOP[symbol=null] P5Sim/optional` → 改訂版 `draw` (2) | Q130・Q403・Q413 |
| 150 | 時間停止装置 | 言い換えのみ（次の準備選択は他の人の後に選ぶ）。優先度 p1 = 初版の P6。 | 初版 `ON_DRAW NEXT_CHOICE_RESTRICTION[mode=LATE_CHOICE] P6` → 改訂版 `draw` (1) | Q350・Q390・Q393・Q415・Q544・Q545・Q801 |
| 151 | ゼウスマテリアル | 効果なし。所属は 5 つ（地球・太陽系・天の川・おとめ座・ラニアケア）で同じ。初版 CardDefinitions では順が違うが集合は同じ。 | 効果なし | Q006・Q008・Q016・Q023・Q136・Q142・Q145・Q146 |
| 152 | 運命の天秤 | 言い換えのみ（山札の上 2 枚を見て、1 枚を上、残りを下に置く）。 | 初版 `ON_DRAW DECK_TOP_PEEK[n=2, mode=PICK_TOP_REST_BOTTOM] P5Sim` → 改訂版 `draw` (2) | — |
| 153 | スーパーフレア誘発装置 | 言い換えのみ（このドローの他の人の[ドロー時]は発動しない）。優先度 p5 = 初版の P1。 | 初版 `ON_DRAW DRAW_SUPPRESSION P1` → 改訂版 `draw` (5) | Q075・Q080・Q140（想定）・Q141（想定）・Q144・Q325・Q326・Q339・Q360・Q407 |
| 155 | ブラックホール発生機 | 言い換えのみ（デッキの 2 枚までを除外する）。「デッキ」に整備場が入ること、除外先が除外場になることは全体の変更（§5.2 の B・C）。 | 初版 `ON_ACQUIRE EXCLUDE_FROM_DECK[max=2] optional` → 改訂版 `gain` (2) | Q001・Q049・Q067・Q139・Q435・Q463 |
| 156 | Unknown | 効果なし。数値（コスト・探査力・名声ともに 10）も同じ。 | 効果なし | Q105・Q368・Q386・Q437・Q470・Q813 |
| 158 | 厄除けのお守り | 言い換えのみ（準備場の 1 枚を任意除外）。数値も同じ。 | 初版 `ON_ACQUIRE ACQUIRE_EXCLUDE_PREP[min=0, max=1] optional` → 改訂版 `gain` (2) | Q001・Q051・Q052・Q123・Q147・Q432・Q467・Q515 |

### 6. ABYSS の一覧（56 種）と仕組みの分類

ABYSS は整備（整備場・帰還整備・整備中(…)）と、コスト 10（深淵）の探査山札を加える拡張で、5〜6 人でも遊べるようにするお守り（強）と Unknown II・III を含む（`revision: docs/rules-summary.md`）。BGA 版にはまだ ABYSS がない。初版の ID（頒布済みの ABYSS。`A001`〜）は `card_renumber.csv` の v1。**頒布済みの ABYSS の文面との差分は本書の対象外**（BGA 版に初版の ABYSS がない）。`cards_v2.csv` の note に調整の履歴があるカードは、未確定事項 U-13 などで必要な分だけ引く。

#### 6.1 基本の表

列は §4.1 と同じ。「帰還整備」は `return_maintain`（§3.6）。「初版 ID」は頒布済みの ABYSS の ID。

| ID | 初版 ID | 名前 | 英名 | 所属 | コスト | 探査力 | 名声 | 帰還整備 | 複雑度 | status | 暫定識別子 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| A101 | A001 | ファンダクレーン | Funda Crane | `solar` | 2 | 2 | 1 | — | 3 | draft | `funda_crane` |
| A102 | A002 | やんちゃなドライバー | Naughty Screwdriver | `solar` | 2 | 2 | 2 | — | 3 | draft | `naughty_screwdriver` |
| A103 | A003 | テレポーション・アイ | Teleportation Eye | `solar` | 2 | 2 | 2 | — | 3 | draft | `teleportation_eye` |
| A104 | A004 | まどろみの秒針 | Drowsy Second Hand | `solar` | 2 | 2 | 2 | — | 3 | draft | `drowsy_second_hand` |
| A105 | A005 | マジックハンド | Magic Hand | `solar` | 2 | 2 | 2 | — | 3 | draft | `magic_hand` |
| A106 | A006 | エマージェンシーボタン | Emergency Button | `solar` | 2 | 2 | 2 | — | 3 | draft | `emergency_button` |
| A107 | A007 | 星間直行便 | Interstellar Express | `solar` | 2 | 2 | 2 | — | 2 | draft | `short_fuse_wrench` |
| A108 | A008 | シャッフルバナナ | Shuffle Banana | `solar` | 2 | 2 | 2 | — | 2 | draft | `shuffle_banana` |
| A109 | A010 | スパローボックス | Sparrow Box | `solar` | 2 | 2 | 2 | — | 4 | sample | `sparrow_box` |
| A110 | A009 | 常視の天体窓 | Ever-Watching Skylight | `solar` | 2 | 2 | 2 | ○ | 3 | draft | `ever_watching_skylight` |
| A111 | A011 | 宣教師の遺筆 | Missionary's Last Letter | `solar` | 2 | 2 | 2+ | — | 4 | draft | `missionarys_last_letter` |
| A112 | A012 | アストロ破魔矢 | Astro Hamaya | `solar` | 2 | 2 | 2+ | ○ | 3 | sample | `astro_hamaya` |
| A113 | A013 | オペレーター通信装置 | Operator Comms | `solar` | 2 | 3 | 1 | — | 3 | draft | `operator_comms` |
| A114 | A014 | 織姫の涙 | Weaver's Tear | `milkyway` | 4 | 2 | 1 | — | 4 | draft | `weavers_tear` |
| A115 | A015 | 極小グレーホール生成器 | Micro Gray Hole Maker | `milkyway` | 4 | 2 | 2 | — | 3 | draft | `micro_gray_hole_maker` |
| A116 | A016 | 熟練の工具キット | Veteran's Toolkit | `milkyway` | 4 | 2 | 2 | — | 2 | draft | `veterans_toolkit` |
| A117 | A019 | パラレルサモンの書 | Tome of Twin Summoning | `milkyway` | 4 | 2 | 3 | ○ | 4 | draft | `tome_of_twin_summoning` |
| A118 | A017 | 巨大シーソー | Giant Seesaw | `milkyway` | 4 | 2+ | 2 | — | 4 | draft | `giant_seesaw` |
| A119 | A020 | 壊れかけのGPS | Failing GPS | `milkyway` | 4 | 3 | 3 | ○ | 4 | draft | `failing_gps` |
| A120 | A018 | 特大拡声器 | Mega Megaphone | `milkyway` | 4 | 3 | 3 | ○ | 5 | draft | `mega_megaphone` |
| A121 | A021 | 蒼炎のガイドマップ | Blue Flame Guide Map | `milkyway` | 4 | 3 | 4 | ○ | 3 | draft | `blue_flame_guide_map` |
| A122 | A022 | オートメンテナンスロボ | Auto-Maintenance Bot | `virgo` | 6 | 3 | 3 | — | 3 | draft | `auto_maintenance_bot` |
| A123 | A023 | スワッピングボルト | Swapping Bolt | `virgo` | 6 | 3 | 3 | — | 8 | draft | `swapping_bolt` |
| A124 | A024 | 発射施設の株券 | Launch Site Stock | `virgo` | 6 | 3 | 3 | — | 3 | draft | `launch_site_stock` |
| A125 | A025 | 張り切りコンベアー | Eager Conveyor | `virgo` | 6 | 3 | 3 | — | 3 | draft | `eager_conveyor` |
| A126 | A027 | リモートスコープ | Remote Scope | `virgo` | 6 | 3 | 3 | ○ | 3 | draft | `remote_scope` |
| A127 | A028 | 異世界の古文書 | Otherworld Codex | `virgo` | 6 | 3 | 4 | — | 4 | draft | `otherworld_codex` |
| A128 | A029 | 簡易無重力スフィア | Pocket Zero-G Sphere | `virgo` | 6 | 3 | 4 | ○ | 4 | draft | `pocket_zero_g_sphere` |
| A129 | A026 | 異常検知センサー | Anomaly Sensor | `virgo` | 6 | 3 | 4 | ○ | 5 | sample | `anomaly_sensor` |
| A130 | A030 | 真っ黒な地図 | Pitch-Black Map | `laniakea` | 8 | 3 | X | — | 4 | draft | `pitch_black_map` |
| A131 | A032 | トリニティ精錬炉 | Trinity Smelter | `laniakea` | 8 | 4 | 4 | — | 4 | draft | `trinity_smelter` |
| A132 | A031 | 極小ワームホール生成器 | Micro Wormhole Maker | `laniakea` | 8 | 4 | 4 | — | 6 | draft | `micro_wormhole_maker` |
| A133 | A033 | ブラックホール抽出器 | Black Hole Extractor | `laniakea` | 8 | 4 | 4 | — | 5 | draft | `black_hole_extractor` |
| A134 | A034 | 質量同調化の門 | Mass Sync Gate | `laniakea` | 8 | 4 | 5 | — | 6 | draft | `mass_sync_gate` |
| A135 | A035 | ダーク・マターズ | Dark Matters | `laniakea` | 8 | 4 | 5 | — | 5 | draft | `dark_matters` |
| A136 | A036 | 認識書き換え装置 | Perception Rewriter | `laniakea` | 8 | 4 | 5 | ○ | 6 | draft | `perception_rewriter` |
| A137 | A040 | アテネ・コル | Athena Cor | `abyss` | 10 | 4 | 1+X | ○ | 5 | draft | `athena_cor` |
| A138 | A041 | 天使の蒼き羽 | Angel's Blue Feather | `abyss` | 10 | 4 | 1+X | ○ | 5 | draft | `angels_blue_feather` |
| A139 | A042 | 天使の紅き羽 | Angel's Red Feather | `abyss` | 10 | 4 | 1+X | ○ | 5 | draft | `angels_red_feather` |
| A140 | A039 | 女神の息吹 | Goddess's Breath | `abyss` | 10 | 4 | 1+X | ○ | 6 | draft | `goddesss_breath` |
| A141 | A038 | オーロラのカーテン | Aurora Curtain | `abyss` | 10 | 4 | 2+X | ○ | 5 | draft | `aurora_curtain` |
| A142 | A037 | ホワイトホール発生機 | White Hole Generator | `abyss` | 10 | 4 | 3+X | — | 6 | draft | `white_hole_generator` |
| A143 | A050 | 亜空間収納 | Subspace Storage | `abyss` | 10 | 4 | 4 | — | 3 | draft | `subspace_storage` |
| A144 | A045 | 英雄像 | Hero Statue | `abyss` | 10 | 4 | 4 | — | 6 | draft | `hero_statue` |
| A145 | A044 | サレスチャルギフト | Celestial Gift | `abyss` | 10 | 4 | 4 | ○ | 4 | draft | `celestial_gift` |
| A146 | A046 | ヴィア・ルキス | Via Lucis | `abyss` | 10 | 4 | 5 | — | 4 | draft | `via_lucis` |
| A147 | A047 | 理の予言書 | Book of Providence | `abyss` | 10 | 4 | 5 | — | 5 | sample | `book_of_providence` |
| A148 | A051 | 虚空の天球儀 | Void Armillary | `abyss` | 10 | 4 | 5 | — | 4 | draft | `void_armillary` |
| A149 | A048 | 運命の墓標 | Tombstone of Fate | `abyss` | 10 | 4 | 5 | — | 5 | draft | `tombstone_of_fate` |
| A150 | A043 | カイロスグラス | Kairos Glass | `abyss` | 10 | 4 | 5 | ○ | 5 | draft | `kairos_glass` |
| A151 | A049 | 堕落の石 | Fallen Stone | `abyss` | 10 | 4 | 5 | ○ | 5 | draft | `fallen_stone` |
| A152 | A052 | 惰眠香 | Slumber Incense | `abyss` | 10 | 4 | 5 | ○ | 6 | draft | `slumber_incense` |
| A153 | A053 | Unknown II | Unknown II | `unknown` | 12 | 12 | 12 | — | 1 | no-effect | `unknown_ii` |
| A154 | A054 | Unknown III | Unknown III | `unknown` | 13 | 13 | 13 | — | 1 | no-effect | `unknown_iii` |
| A155 | A055 | 門出のお守り | Send-off Charm | `amulet` | - | 0 | 2 | — | 3 | draft | `send_off_charm` |
| A156 | A056 | 招福のお守り | Fortune Charm | `amulet` | - | 0 | 2 | — | 3 | draft | `fortune_charm` |

#### 6.2 効果の表（発動条件・優先度・効果文・仕組み）

「仕組み」は §6.3 の記号。効果なしのカードは「—」。

| ID | 名前 | 発動条件（優先度） | 効果文（和） | 効果文（英） | 仕組み |
| --- | --- | --- | --- | --- | --- |
| A101 | ファンダクレーン | `return` (2) | 準備場の[地球]を好きな枚数整備する。 | Dock any number of [Earth] in your rig. | M01・M25 |
| A102 | やんちゃなドライバー | `draw` (2) | 整備場の縦の1枚を横にしてよい。 | You may turn 1 upright card in your dock sideways. | M06 |
| A103 | テレポーション・アイ | `draw` (2) | 直前のカードを任意整備：補充1。 | You may dock the previous card: Refill 1. | M01・M12 |
| A104 | まどろみの秒針 | `draw` (2) | 山札の上1枚を見て、整備/上に戻す。 | Look at your top card. Dock it or put it back. | M02・M13 |
| A105 | マジックハンド | `draw` (2) | 山札から[地球]1枚を整備し、山札をシャッフルする。 | Dock 1 [Earth] from your deck, then shuffle your deck. | M02 |
| A106 | エマージェンシーボタン | `draw` (2) | 整備場の1枚を山札の上に置いてよい。 | You may put 1 card from your dock on top of your deck. | M05・M13 |
| A107 | 星間直行便 | `exploring` (2) | 獲得したカードを任意整備。 | You may dock the card you gained. | M03 |
| A108 | シャッフルバナナ | `return` (2) | 準備場の表向きの1枚を整備する。 | Dock 1 face-up card in your rig. | M01・M25 |
| A109 | スパローボックス | `exclude` (2) | [コスト]6以下を1枚獲得し、山札の上に置く。 | Gain 1 card of [Cost] 6 or less and put it on top of your deck. | M11・M14 |
| A110 | 常視の天体窓 | `maintaining` (2) | いつでも山札の上1枚を見てよい。 | You may look at the top card of your deck at any time. | M08・M13 |
| A111 | 宣教師の遺筆 | `return` (1)<br>`fame-change` (2) | [お守り]を獲得したら、それを裏返してよい。<br>[お守り]を保持していれば[名声]+1。 | If you gained the [Amulet], you may flip it.<br>+1 [Fame] if you hold the [Amulet]. | M20・M22・M25 |
| A112 | アストロ破魔矢 | `maintaining:power-change` (2)<br>`fame-change` (2) | [お守り]の[探査力]+1。<br>[お守り]を保持していれば[名声]+1。 | The [Amulet] gets +1 [Power].<br>+1 [Fame] if you hold the [Amulet]. | M08・M20・M21・M22 |
| A113 | オペレーター通信装置 | `exploring` (2) | 整備場が0枚なら[コスト]+1。 | If your dock is empty, [Cost]+1. | M07・M15 |
| A114 | 織姫の涙 | `maintain` (2) | [コスト]4以下を1枚獲得し、山札の上に置く。 | Gain 1 card of [Cost] 4 or less and put it on top of your deck. | M14・M28 |
| A115 | 極小グレーホール生成器 | `draw` (2) | 山札の上1枚を見て、除外/上に戻す。 | Look at your top card. Banish it or put it back. | M09・M13 |
| A116 | 熟練の工具キット | `exploring` (2) | 整備場の枚数が最多なら[コスト]-1。 | If your dock has the most cards, [Cost]-1. | M07・M15 |
| A117 | パラレルサモンの書 | `maintaining:draw` (2) | ドローしたら、[ドロー時]を2回発動してよい。 | When you Draw, you may trigger its [OnDraw] twice. | M08・M23 |
| A118 | 巨大シーソー | `power-change` (2) | 整備場1枚につき[探査力]+1（最大3）。 | +1 [Power] per card in your dock (max 3 [Power]). | M07・M21 |
| A119 | 壊れかけのGPS | `maintaining:exploring` (2) | 探査列のカードを探査できない（[Unknown]除く）。 | You can't explore cards in the row (except [Unknown]). | M08・M16 |
| A120 | 特大拡声器 | `maintaining:draw` (3) | 自分がドローしたら、ストップした人はドローにしてよい。 | When you Draw, players who stopped may switch to Draw. | M08・M19 |
| A121 | 蒼炎のガイドマップ | `maintaining:exploring` (2) | [コスト]+1。 | [Cost]+1. | M08・M15 |
| A122 | オートメンテナンスロボ | `draw` (2) | 山札から1枚を整備し、山札をシャッフルする。 | Dock 1 card from your deck, then shuffle your deck. | M02 |
| A123 | スワッピングボルト | `draw` (2)<br>`maintaining:draw` (2) | このカードを任意整備：整備場の1枚を準備する。<br>引いたカードを任意整備：このカードを準備する。 | You may dock this card: prep 1 card from your dock.<br>You may dock the card you drew: prep this card. | M03・M05・M08 |
| A124 | 発射施設の株券 | `explore-start` (3) | 準備枚数が同じ人より、手番を先にする。 | Go before players with the same rig size. | M17・M26 |
| A125 | 張り切りコンベアー | `return` (2) | 準備場のカードを好きな枚数整備する。 | Dock any number of cards in your rig. | M01・M25 |
| A126 | リモートスコープ | `maintaining:exploring` (2) | [コスト]-1。 | [Cost]-1. | M08・M15 |
| A127 | 異世界の古文書 | `draw` (2) | 整備場の縦のカードを好きな枚数横にする。 | Turn any number of upright cards in your dock sideways. | M06 |
| A128 | 簡易無重力スフィア | `maintaining` (2) | 準備場の効果は全て任意になる。 | All effects in your rig become optional. | M08・M24 |
| A129 | 異常検知センサー | `maintaining:draw` (2) | 引いたカードとこれを山札の下に置いてよい：補充1。 | You may put this and the drawn card on the bottom of your deck: Refill 1. | M08・M12・M13 |
| A130 | 真っ黒な地図 | `exploring` (2)<br>`fame-change` (2) | [ラニアケア]/[深淵]の[コスト]-2。<br>デッキの[ラニアケア]/[深淵]1枚につき[名声]+1。 | [Laniakea]/[Abyss]: [Cost]-2.<br>+1 [Fame] per [Laniakea]/[Abyss] you own. | M15・M20 |
| A131 | トリニティ精錬炉 | `draw` (2) | 山札3枚を整備し、整備場の1枚を山札の上に置いてよい。 | Dock your top 3 cards. You may put 1 from your dock on top of your deck. | M02・M05・M13 |
| A132 | 極小ワームホール生成器 | `draw` (3) | 上1枚を任意除外：[コスト]+2以下を山札の上に獲得。 | You may banish your top card: gain a card up to its [Cost]+2 as your top card. | M09・M13・M14 |
| A133 | ブラックホール抽出器 | `gain` (2) | デッキの5枚までを除外し、同数を除外場から整備する。 | Banish up to 5 of your cards, then dock as many from the void. | M04・M09・M10 |
| A134 | 質量同調化の門 | `draw` (3) | 整備場の1枚を、同じ[コスト]の探査列と交換してよい。 | You may swap 1 card in your dock with a card of the same [Cost] in the row. | M05 |
| A135 | ダーク・マターズ | `explore-start` (5) | 他の人の[探査開始時][探査中]は発動しない。 | Other players' [ExploreStart] and [Exploring] don't trigger. | M18・M26 |
| A136 | 認識書き換え装置 | `maintaining:preparing` (2) | ストップして2人以上がドローなら、ドローに変えてよい。 | If you stopped and 2+ players Draw, you may switch to Draw. | M08・M19 |
| A137 | アテネ・コル | `maintaining:power-change` (2)<br>`fame-change` (2) | [名声変動]の[探査力]+2（最大2枚）。<br>デッキの[名声変動]1枚につき[名声]+1。 | [FameChange] cards get +2 [Power] (max 2 cards).<br>+1 [Fame] per [FameChange] you own. | M08・M20・M21 |
| A138 | 天使の蒼き羽 | `maintaining:power-change` (2)<br>`fame-change` (2) | [地球]の[探査力]+2（最大2枚）。<br>デッキの[地球]1枚につき[名声]+1。 | [Earth] cards get +2 [Power] (max 2 cards).<br>+1 [Fame] per [Earth] you own. | M08・M20・M21 |
| A139 | 天使の紅き羽 | `maintaining:power-change` (2)<br>`fame-change` (2) | [太陽系]の[探査力]+2（最大2枚）。<br>デッキの[太陽系]1枚につき[名声]+1。 | [Solar] cards get +2 [Power] (max 2 cards).<br>+1 [Fame] per [Solar] you own. | M08・M20・M21 |
| A140 | 女神の息吹 | `maintaining:power-change` (2)<br>`fame-change` (2) | 準備場の宙域1種類につき[探査力]+1（準備枚数まで）。<br>デッキの宙域2種類につき[名声]+1。 | +1 [Power] per region type in your rig (up to your rig size).<br>+1 [Fame] per 2 region types you own. | M08・M20・M21 |
| A141 | オーロラのカーテン | `maintaining:power-change` (2)<br>`fame-change` (2) | [探査力変動]の[探査力]+1（最大3枚）。<br>デッキの[探査力変動]2枚につき[名声]+1。 | [PowerChange] cards get +1 [Power] (max 3 cards).<br>+1 [Fame] per 2 [PowerChange] you own. | M08・M20・M21 |
| A142 | ホワイトホール発生機 | `gain` (2)<br>`fame-change` (2) | デッキのカードを好きな枚数除外する。<br>除外場2枚につき[名声]+1（最大4）。 | Banish any number of your cards.<br>+1 [Fame] per 2 cards in the void (max 4 [Fame]). | M09・M10・M20 |
| A143 | 亜空間収納 | `draw` (2) | 好きな2枚を探索してよい。 | You may search for any 2 cards. | M12 |
| A144 | 英雄像 | `power-change` (4) | 準備場の全カードは[探査力]と[名声]の高い方を[探査力]とする。 | Each card in your rig uses the higher of its [Power] and [Fame] as its [Power]. | M21 |
| A145 | サレスチャルギフト | `maintaining:gain` (2) | 獲得したら、それより[コスト]2以上低い1枚も獲得（1回）。 | When you gain a card, also gain 1 card at least 2 [Cost] lower (once). | M08・M14 |
| A146 | ヴィア・ルキス | `draw` (2) | デッキの4枚までを整備し、山札をシャッフルする。 | Dock up to 4 of your cards, then shuffle your deck. | M02 |
| A147 | 理の予言書 | `draw` (2) | 山札の上3枚を見て、各々を整備/除外/上/下に置く。 | Look at your top 3 cards. Dock, banish, or put each on the top or bottom. | M02・M09・M13 |
| A148 | 虚空の天球儀 | `gain` (2)<br>`return` (1) | このカードを整備する。<br>シャッフル後、このカードを山札の上に置く。 | Dock this card.<br>After shuffling, put this card on top of your deck. | M03・M05・M25 |
| A149 | 運命の墓標 | `gain` (2)<br>`return` (2) | デッキの5枚までを整備する。<br>整備場の3枚まで、整備状態を変えない。 | Dock up to 5 of your cards.<br>Up to 3 cards in your dock keep their state. | M02・M06・M25 |
| A150 | カイロスグラス | `maintaining:preparing` (1) | 準備選択は他の人の後に選ぶ。 | Make your choices after the other players. | M08・M19 |
| A151 | 堕落の石 | `maintaining:power-change` (5) | 他の人は[探査力変動]で[探査力]が上がらない。 | Other players' [Power] can't rise from [PowerChange]. | M08・M18・M21 |
| A152 | 惰眠香 | `maintaining:draw` (5)<br>`maintaining:exploring` (5) | 他の人の[ドロー時]は発動しない。<br>他の人の[探査中]は発動しない。 | Other players' [OnDraw] don't trigger.<br>Other players' [Exploring] don't trigger. | M08・M18 |
| A153 | Unknown II | — | — | — | M27 |
| A154 | Unknown III | — | — | — | M27 |
| A155 | 門出のお守り | `power-change` (2)<br>`power-change` (2) | 2ラウンド目以降なら[探査力]+1。<br>準備場の[地球]が1枚以下なら[探査力]+1。 | +1 [Power] from round 2 on.<br>+1 [Power] if your rig has 1 or fewer [Earth]. | M21・M22 |
| A156 | 招福のお守り | `gain` (2) | デッキの2枚までを整備/除外する。 | Dock/banish up to 2 of your cards. | M02・M09・M22 |

#### 6.3 実装の観点での分類（使う仕組みごと）

1 枚が複数の仕組みを使う。仕組みの名前・説明は実装の方針ではなく、カードが何をするかの分類である。

| 記号 | 仕組み | 説明 | カード | 枚数 |
| --- | --- | --- | --- | --- |
| M01 | 準備場のカードを整備する | 準備場（rig）のカードを整備場（dock）へ置く。対象は「直前」「表向きの 1 枚」「[地球]を好きな枚数」「好きな枚数」など。 | A101・A103・A108・A125 | 4 |
| M02 | 山札・デッキのカードを整備する | 山札の上から、または山札・デッキから選んで整備する。整備した後に山札をシャッフルするものがある。 | A104・A105・A122・A131・A146・A147・A149・A156 | 8 |
| M03 | 獲得したカード・このカード自身を整備する | 獲得したカードを整備する（A107）、獲得時にこのカードを整備する（A148）、このカードを整備して整備場のカードを準備する（A123）。 | A107・A123・A148 | 3 |
| M04 | 除外場から整備する | 除外場（void）のカードを整備場へ置く（A133。いま除外したカードも選べる。Q384）。 | A133 | 1 |
| M05 | 整備場のカードを別の場所へ動かす | 整備場から山札の上（A106・A131・A148）、整備場から準備場（A123）、整備場と探査列の交換（A134）。 | A106・A123・A131・A134・A148 | 5 |
| M06 | 整備場の縦横 | 縦のカードを横にする（A102・A127）、整備状態を変えない（A149）。帰還フェイズでの縦横の切り替えと混ぜる処理は 016。 | A102・A127・A149 | 3 |
| M07 | 整備場の枚数・状態を参照する | 整備場の枚数が 0（A113）、最多（A116。同数でも最多。Q380）、1 枚につき（A118。何かの部品と横のカードは 2 枚。Q479）。 | A113・A116・A118 | 3 |
| M08 | 整備中(…)・整備場にあるあいだの効果 | 整備場にあるときだけ発動する継続効果。ほとんどが帰還整備のバッジ付き（§3.6）。種類は下の小表。 | A110・A112・A117・A119・A120・A121・A123・A126・A128・A129・A136・A137・A138・A139・A140・A141・A145・A150・A151・A152 | 20 |
| M09 | 除外する | 山札の上 1 枚（A115・A132）、デッキの好きな枚数・5 枚まで・2 枚まで（A142・A133・A156）、整備/除外の選択（A147・A156）。 | A115・A132・A133・A142・A147・A156 | 6 |
| M10 | 除外場を参照する | 共有の除外場の枚数を数える名声変動（A142）、除外場から整備する（A133）。除外場のカードは誰のものでもない（Q364）。 | A133・A142 | 2 |
| M11 | 除外時 | 除外されたときに発動する（A109）。 | A109 | 1 |
| M12 | 探索・補充 | 探索（A143: 好きな 2 枚）、補充（A103・A129: 山札の上から 1 枚準備する。補充したカードのドロー時は発動しない）。 | A103・A129・A143 | 3 |
| M13 | 山札の上を見る・山札の上と下に置く | 見てから選ぶ（A104・A115・A147）、いつでも見てよい（A110）、山札の下に置く（A129）、山札の上に置く（A106・A131・A132）。 | A104・A106・A110・A115・A129・A131・A132・A147 | 8 |
| M14 | 獲得 | 除外時の獲得（A109）、整備時の獲得（A114）、除外したカードのコスト + 2 以下を山札の上に獲得（A132）、獲得したら追加で 1 枚（A145。1 ラウンドに 1 回。Q353）。 | A109・A114・A132・A145 | 4 |
| M15 | 探査コストの増減 | 整備場が 0 枚なら +1（A113）、最多なら -1（A116）、+1（A121）、-1（A126）、[ラニアケア]/[深淵]の -2（A130）。 | A113・A116・A121・A126・A130 | 5 |
| M16 | 探査の制限 | 探査列のカードを探査できない（[Unknown]除く）（A119。整備中(探査中)）。 | A119 | 1 |
| M17 | 手番の順 | 準備枚数が同じ人より手番を先にする（A124。探査開始時）。 | A124 | 1 |
| M18 | ほかの人の効果を止める | 他の人の探査開始時・探査中（A135）、探査力変動による上昇（A151）、ドロー時と探査中（A152）。 | A135・A151・A152 | 3 |
| M19 | 準備選択の変更・順 | ストップをドローに変えてよい（A120・A136）、他の人の後に選ぶ（A150）。 | A120・A136・A150 | 3 |
| M20 | 名声変動 | お守り保持で +1（A111・A112）、[ラニアケア]/[深淵]の数（A130）、「1+X」型（A137〜A141）、除外場の枚数（A142）。 | A111・A112・A130・A137・A138・A139・A140・A141・A142 | 9 |
| M21 | 探査力変動（整備場・お守り・書き換え） | 整備場の枚数（A118）、整備中に他のカードの探査力を上げる（A112・A137〜A141）、名声との高い方に書き換える（A144。p4）、他の人の上昇を止める（A151。p5）、お守り（A155）。 | A112・A118・A137・A138・A139・A140・A141・A144・A151・A155 | 10 |
| M22 | お守り | お守りを裏返す（A111）、お守りの探査力を上げる（A112）、強いお守り（A155・A156）。 | A111・A112・A155・A156 | 4 |
| M23 | ドロー時を 2 回発動する | 引いたカードのドロー時を 2 回発動してよい（A117。整備中(ドロー時)。Q483）。 | A117 | 1 |
| M24 | 効果を任意にする | 準備場の効果が全て任意になる（A128。帰還整備も。Q343）。 | A128 | 1 |
| M25 | 帰還時 | 帰還フェイズに発動する（A101・A108・A111・A125・A148・A149）。 | A101・A108・A111・A125・A148・A149 | 6 |
| M26 | 探査開始時 | 探査フェイズの初め、手番を決める前に発動する（A124・A135）。 | A124・A135 | 2 |
| M27 | Unknown II・III | コスト・探査力・名声が 12（A153）と 13（A154）。コスト 10 の探査山札を入れるときに使う。 | A153・A154 | 2 |
| M28 | 整備時 | 整備されたときに発動する（A114）。 | A114 | 1 |

**整備中(…)** の中身の内訳（`t` が `maintaining:*` の段）:

| 整備中の中の発動条件 | カード | 段の数 |
| --- | --- | --- |
| 整備中（常時） | A110・A128 | 2 |
| 整備中(ドロー時) | A117・A120・A123・A129・A152 | 5 |
| 整備中(探査中) | A119・A121・A126・A152 | 4 |
| 整備中(探査力変動) | A112・A137・A138・A139・A140・A141・A151 | 7 |
| 整備中(獲得時) | A145 | 1 |
| 整備中(準備中) | A136・A150 | 2 |

#### 6.4 新しく必要になる仕組み

初版の BGA 実装・002・008 にない（または形が変わる）仕組み。決まりの定義は 016、実装は後続の仕様書で決める。

| No. | 仕組み | 関係するカード | 初版の実装との関係 |
| --- | --- | --- | --- |
| N-01 | **整備場**（dock）。整備したカードを置く自分の場所。縦向き・横向きの状態がある（縦のカードは次の帰還で山札に混ざり、横のカードは縦になる。`revision: docs/rules-summary.md`。手順は 016）。デッキの一部。カードごとの整備場の枚数を数える効果がある | A101・A102・A103・A104・A105・A106・A107・A108・A110・A112・A113・A114・A116・A117・A118・A119・A120・A121・A122・A123・A125・A126・A127・A128・A129・A131・A133・A134・A136・A137・A138・A139・A140・A141・A145・A146・A147・A148・A149・A150・A151・A152・A156 | 無い（新規ゾーン）。「デッキ」の定義が変わる（§5.2 C） |
| N-02 | **除外場**（void）。除外されたカード全体を置く共有の場。誰のものでもない。除外場から整備・獲得でき、枚数を数える名声変動がある | A133・A142（参照）。除外する A109・A115・A132・A133・A142・A147・A156。STANDARD 107・115・155・158 も除外先が除外場 | 無い（初版は「ゲームから除外」） |
| N-03 | **帰還整備**。帰還フェイズの初めに準備場の帰還整備のカードを整備場へ置く（横向き）。準備失敗の横向きは対象外（Q081）。`maintaining` を持つカードの 19 枚が持つ | §3.6 の 19 枚 | 無い |
| N-04 | **新しい発動条件**: 帰還時（A101・A108・A111・A125・A148・A149）、探査開始時（A124・A135）、除外時（A109）、整備時（A114）、整備中(…)（§6.4 の内訳）。探査時は廃止（探査中に統合） | A101・A108・A109・A110・A111・A112・A114・A117・A119・A120・A121・A123・A124・A125・A126・A128・A129・A135・A136・A137・A138・A139・A140・A141・A145・A148・A149・A150・A151・A152 | `EffectTiming` に無い。`ON_EXPLORE` を廃止する（§3.4） |
| N-05 | **整備場の縦横を変える**: 縦を横にする（A102・A127）、整備状態を変えない（A149）。交換で受け取ったカードは出したカードと同じ向きで置く（Q389） | A102・A127・A134・A149 | 無い |
| N-06 | **整備場から動かす**: 山札の上へ（A106・A131・A148）、準備場へ準備する（A123。準備場の最後に並ぶ。Q375）、探査列と交換する（A134。同じコスト。交換は整備ではなく獲得でもない） | A106・A123・A131・A134・A148 | 無い（探査列との交換は 036 に似るが、整備場のカードが相手） |
| N-07 | **帰還時のシャッフル後**に解決する効果（山札の上に置く。優先度 1）。シャッフルの後・お守りが移った後に解決する | A148・A111（お守りが移った後） | 040 の `MARK_TOP_AFTER_SHUFFLE` に近い（008・§5 の 143） |
| N-08 | **ドロー時を 2 回発動する**（A117。引いたカードのドロー時だけ。整備中(ドロー時)は 2 回にならない。Q483。何かの部品の効果は 1 回ごとに 1 枚引く。Q361） | A117 | 無い |
| N-09 | **ストップをドローに変える**（A120・A136）。変えた人は裏向きに引いたカードを表向きにして準備し、そのドロー時も同じドローで解決する。準備終了にならない。変えられるのはこの準備選択でストップした人だけ。ストップしか選べない縛りは破れない（Q404・Q405） | A120・A136 | 無い（準備選択は 006 の状態遷移を変える） |
| N-10 | **準備選択の順を変える**（他の人の後に選ぶ。A150）。整備中(準備中)として準備選択のたびに効く | A136・A150 | 049 の `LATE_CHOICE` に近い（次の準備選択 1 回だけだった） |
| N-11 | **ほかの人の効果を止める新しい形**: 探査開始時・探査中（A135）、探査力変動による**上昇だけ**（下がる効果は通常どおり。A151。Q347）、ドロー時と探査中（A152） | A135・A151・A152 | 039・053 の `DRAW_SUPPRESSION` に近い。段階 p5 |
| N-12 | **効果を任意にする**（A128。準備場の効果が全て任意。帰還整備も任意。Q343・Q423） | A128 | 無い（`optional` は個別のカードの属性） |
| N-13 | **探査力変動の新しい形**: 整備場の枚数に比例（A118）、整備中に他のカードを最大 N 枚まで上げる（A137〜A141）、名声との高い方に書き換える（A144。p4。[名声変動]を持つカードに効かない）、準備枚数まで（A140）。印刷値に印（`+`）が付く | A112・A118・A137・A138・A139・A140・A141・A144・A151・A155 | 011 の段階 S1〜S4 の中に収まるか確かめる（016・後続） |
| N-14 | **山札の上をいつでも見てよい**（A110。整備中。非公開の情報を本人にだけ見せる）。山札の上 3 枚を見て各々を整備/除外/上/下に置く（A147） | A110・A147 | 005・010・052 の `DECK_TOP_PEEK` に近いが、各々の行き先が増える |
| N-15 | **補充**（山札の上から 1 枚準備する。ドロー時は発動しない）をカードの効果に使う（A103・A129） | A103・A129 | 024 の `EXTRA_PREPARE_FINISHED` と同系統 |
| N-16 | **獲得の追加と 1 ラウンド 1 回の制限**（A145。整備中(獲得時)。それより[コスト] 2 以上低い 1 枚も獲得）、除外・整備時の獲得（A109・A114・A132）。獲得は探査場の列・探査山札の上から | A109・A114・A132・A145 | 034 の `FREE_ACQUIRE` に近い |
| N-17 | **お守りの強弱と裏返し**（A111 が裏返す。強いお守り A155・A156）。お守りの探査力を上げる効果（A112）、保持の判定 | A111・A112・A155・A156 | 057・058 は弱のみ。両面 1 枚の扱い（§3.7） |
| N-18 | **Unknown II・III**（コスト 12・13）と、コスト 10 の探査山札 | A153・A154・A137〜A152 | 056 のみ。探査山札が 4 種（2・4・6・8）から 5 種になる（016・後続） |

#### 6.5 STANDARD のカードで ABYSS の仕組みに触れるもの

STANDARD だけで遊ぶとき（整備場・除外場・帰還整備がない）に、STANDARD のカードが ABYSS の仕組みに**依存する**ものはない。STANDARD のカードが ABYSS を入れたときにだけ効く点を挙げる。

| カード | 触れる点 | 根拠 |
| --- | --- | --- |
| 111 観測衛星 | 探査列に ABYSS のカード（[太陽系]・[天の川]）があると、そのドロー時（整備・補充・除外など）を借りる。整備中(ドロー時)は借りられない | Q126・Q429 |
| 146 何かの部品 | 横のカードが帰還整備を持てば、2 枚とも整備される。整備場では別々の 1 枚 | Q362・Q479 |
| 155 ブラックホール発生機 | 「デッキ」に整備場が入る | `revision: docs/glossary.md`、§5.2 C |
| 107・115・155・158 | 除外先が除外場。STANDARD だけでも除外場は存在する（誰も使わない） | §5.2 B |
| 135 アップグレードパーツ | 宙域の種類が 5 から 6（深淵が入る）。STANDARD だけなら 5 | Q992 |
| 157・158 | 弱いお守り。ABYSS を入れると強いお守りが加わる（5〜6 人） | §3.7 |

#### 6.6 ABYSS の関係する Q&A

各カードの `card_ids`・`related_card_ids` に入っている Q&A の id（status が想定のものは「想定」と付けた）。全文の要点は §9。

| ID | 名前 | 関係する Q&A |
| --- | --- | --- |
| A101 | ファンダクレーン | Q374・Q431 |
| A102 | やんちゃなドライバー | Q342・Q528 |
| A103 | テレポーション・アイ | Q429 |
| A104 | まどろみの秒針 | Q416 |
| A105 | マジックハンド | — |
| A106 | エマージェンシーボタン | Q331・Q420 |
| A107 | 星間直行便 | Q472・Q549 |
| A108 | シャッフルバナナ | Q431・Q436・Q888（想定） |
| A109 | スパローボックス | Q344・Q370・Q453・Q465・Q472 |
| A110 | 常視の天体窓 | Q343・Q362・Q431・Q452・Q484・Q618 |
| A111 | 宣教師の遺筆 | Q431・Q432・Q436・Q515 |
| A112 | アストロ破魔矢 | Q422・Q431・Q452・Q887（想定） |
| A113 | オペレーター通信装置 | Q479 |
| A114 | 織姫の涙 | Q370・Q440・Q453・Q465・Q472・Q550 |
| A115 | 極小グレーホール生成器 | Q416・Q474 |
| A116 | 熟練の工具キット | Q380・Q479 |
| A117 | パラレルサモンの書 | Q075・Q361・Q407・Q417・Q418・Q427・Q483 |
| A118 | 巨大シーソー | Q346・Q479 |
| A119 | 壊れかけのGPS | Q437 |
| A120 | 特大拡声器 | Q399・Q404・Q405・Q415・Q417 |
| A121 | 蒼炎のガイドマップ | — |
| A122 | オートメンテナンスロボ | Q416 |
| A123 | スワッピングボルト | Q331・Q375・Q417・Q419・Q420 |
| A124 | 発射施設の株券 | Q836・Q837・Q853・Q867・Q868・Q869・Q870 |
| A125 | 張り切りコンベアー | Q374・Q431・Q436 |
| A126 | リモートスコープ | — |
| A127 | 異世界の古文書 | Q342 |
| A128 | 簡易無重力スフィア | Q343・Q389・Q423・Q431・Q452 |
| A129 | 異常検知センサー | Q393・Q400・Q403・Q417・Q419・Q483 |
| A130 | 真っ黒な地図 | — |
| A131 | トリニティ精錬炉 | Q331・Q416・Q475 |
| A132 | 極小ワームホール生成器 | Q370・Q416・Q445（想定）・Q472・Q474・Q476・Q829（想定）・Q830（想定）・Q934 |
| A133 | ブラックホール抽出器 | Q364・Q384・Q435・Q458・Q463 |
| A134 | 質量同調化の門 | — |
| A135 | ダーク・マターズ | Q074・Q433・Q671・Q826 |
| A136 | 認識書き換え装置 | Q404・Q405・Q415・Q417 |
| A137 | アテネ・コル | Q409 |
| A138 | 天使の蒼き羽 | Q409・Q887（想定） |
| A139 | 天使の紅き羽 | Q409 |
| A140 | 女神の息吹 | Q992（想定） |
| A141 | オーロラのカーテン | Q079・Q409 |
| A142 | ホワイトホール発生機 | Q435・Q463 |
| A143 | 亜空間収納 | Q403・Q413 |
| A144 | 英雄像 | Q347・Q410・Q482・Q513・Q514 |
| A145 | サレスチャルギフト | Q353・Q366・Q481 |
| A146 | ヴィア・ルキス | Q416 |
| A147 | 理の予言書 | Q416 |
| A148 | 虚空の天球儀 | Q431・Q436・Q535 |
| A149 | 運命の墓標 | Q431・Q435・Q452 |
| A150 | カイロスグラス | Q350・Q390・Q415・Q417・Q419・Q544・Q801 |
| A151 | 堕落の石 | Q347・Q421・Q431 |
| A152 | 惰眠香 | Q381・Q407・Q433・Q471・Q739 |
| A153 | Unknown II | Q105・Q437・Q813 |
| A154 | Unknown III | Q105・Q437・Q813 |
| A155 | 門出のお守り | Q383・Q432・Q467・Q594・Q887（想定） |
| A156 | 招福のお守り | Q432・Q463・Q467 |

### 7. 英語の文と用語

BGA 版は英語が原文で、BGA の翻訳機構（`clienttranslate`）で日本語化する（CLAUDE.md）。改訂版の和文は日本語訳の元になる。改訂版の英語名・英文は `revision: data/en/cards.csv`（STANDARD・ABYSS の全 114 種に name があり、効果のあるカードに e1・e2 がある）。いまの BGA 版の英語は `CardTexts.php`（初版 58 種。作者が確認済みの英文）。

#### 7.1 カード名の違い（STANDARD の 22 枚）

改訂版の英名が、いまの BGA 版（`CardTexts.php` の name）と違うカード。残りの 36 枚は同じ。ABYSS の英名は BGA 版にまだない（`revision: data/en/cards.csv` が初出）。

| ID | 名前 | BGA 現行 | 改訂版 | 暫定識別子（改訂版 / 初版） |
| --- | --- | --- | --- | --- |
| 109 | 気まぐれなドリル | Capricious Drill | Fickle Drill | `fickle_drill` / `capricious_drill` |
| 110 | 効率的な開発マニュアル | Efficient Development Manual | Lean Dev Manual | `lean_dev_manual` / `efficient_development_manual` |
| 120 | 太陽系探査マニュアル | Solar System Exploration Manual | Solar Survey Manual | `solar_survey_manual` / `solar_system_exploration_manual` |
| 124 | 太陽光発電設備 | Solar Power Plant | Solar Array | `solar_array` / `solar_power_plant` |
| 125 | 小型衛星 | Small Satellite | Microsatellite | `microsatellite` / `small_satellite` |
| 126 | こだわりの操縦桿 | Fussy Control Stick | Trusty Joystick | `trusty_joystick` / `fussy_control_stick` |
| 127 | 溢れ出る燃料 | Overflowing Fuel | Fuel Overflow | `fuel_overflow` / `overflowing_fuel` |
| 129 | 曇った宇宙望遠鏡 | Clouded Space Telescope | Clouded Telescope | `clouded_telescope` / `clouded_space_telescope` |
| 130 | 大振りエンジン | Oversized Engine | Brute Engine | `brute_engine` / `oversized_engine` |
| 131 | 賞味期限が近い宇宙食 | Nearly Expired Space Food | Expiring Space Food | `expiring_space_food` / `nearly_expired_space_food` |
| 132 | 安全装置 | Safety Device | Safety Lock | `safety_lock` / `safety_device` |
| 133 | 核熱ブースター | Nuclear Thermal Booster | Nuclear Booster | `nuclear_booster` / `nuclear_thermal_booster` |
| 137 | 天の川探査マニュアル | Milky Way Exploration Manual | Milky Way Survey Manual | `milky_way_survey_manual` / `milky_way_exploration_manual` |
| 138 | 簡易ワームホール | Makeshift Wormhole | Pocket Wormhole | `pocket_wormhole` / `makeshift_wormhole` |
| 140 | 妨害電波発信機 | Jamming Transmitter | Signal Jammer | `signal_jammer` / `jamming_transmitter` |
| 144 | 祓串 | Pretty Little Box | Purification Wand | `purification_wand` / `pretty_little_box` |
| 145 | 暴走転送ポッド | Runaway Transfer Pod | Runaway Teleport Pod | `runaway_teleport_pod` / `runaway_transfer_pod` |
| 146 | 何かの部品 | Some Part | Mystery Part | `mystery_part` / `some_part` |
| 149 | 宇宙探査マニュアル | Space Exploration Manual | Cosmic Survey Manual | `cosmic_survey_manual` / `space_exploration_manual` |
| 154 | ビッグバンの種 | Seed of the Big Bang | Big Bang Seed | `big_bang_seed` / `seed_of_the_big_bang` |
| 157 | 航路安全のお守り | Safe Passage Charm | Safe Voyage Charm | `safe_voyage_charm` / `safe_passage_charm` |
| 158 | 厄除けのお守り | Misfortune-Warding Charm | Ward Charm | `ward_charm` / `misfortune_warding_charm` |

#### 7.2 効果文の違い（STANDARD）

「BGA 現行」は `CardTexts.php` の効果文（`{power}` などのトークン付き）、「改訂版」は `revision: data/en/cards.csv`（`[Power]` などのトークン付き）。複数の段は `<br>` で区切った。**初版の英文は 1 文の説明調（"During your exploration turn, …"）、改訂版は短い定型（"[MilkyWay]/[Laniakea]: [Cost]-1."）で、全カードで書き換えが要る**。

| ID | BGA 現行（`CardTexts.php`） | 改訂版（`data/en/cards.csv`） |
| --- | --- | --- |
| 101 | — | — |
| 102 | — | — |
| 103 | — | — |
| 104 | This card gets +1 {power} for each of your cards prepared up to and including this one (for example, if this is the 3rd card prepared, +3 {power}). | If this is the Nth card in your rig, +N [Power] (max 5 [Power]). |
| 105 | Look at the top 2 cards of your deck, then put them back on top of your deck in any order. | Look at your top 2 cards and put them back in any order. |
| 106 | During your exploration turn, the {cost} of cards in the exploration area that have {milky} or {laniakea} is reduced by 1. | [MilkyWay]/[Laniakea]: [Cost]-1. |
| 107 | Choose 1 face-up card in your prep area. Remove that card from the game. | Banish 1 card in your rig. |
| 108 | Choose 1 card in the exploration rows. For the rest of the round, no player other than you can explore that card. {unknown} cannot be chosen. | Choose 1 card in the row (not [Unknown]). Only you can gain it. |
| 109 | You may return the card prepared right before this one to your deck. If you do, shuffle your deck and draw 1 card. The When Drawn effect of the newly drawn card does not trigger. | You may redraw the previous card. |
| 110 | Look at the top card of your deck. Put it back on top of your deck or on the bottom of your deck. | Look at your top card. Put it on the top or bottom. |
| 111 | Choose 1 card with {solar} or {milky} in the exploration rows and apply its When Drawn effect. | You may trigger the [OnDraw] of 1 [Solar]/[MilkyWay] card in the row. |
| 112 | You may return all cards with {earth} in your prep area to your deck. If you do, shuffle your deck and prepare as many cards as you returned. The When Drawn effects of the newly drawn cards do not trigger. | You may redraw all [Earth] in your rig. |
| 113 | You may choose an exploration pile. If you do, add the top card of the chosen pile face up to the exploration rows. | You may add the top card of 1 supply pile to the row. |
| 114 | You may explore 1 more card, as long as the total {cost} of the cards explored this round stays at or below your exploration output. | You may explore 1 more card if the total [Cost] is within your Output. |
| 115 | During your exploration turn, you may remove this card in your prep area from the game. If you do, the {cost} of cards in the exploration area is reduced by 1. | You may banish this card from your rig: [Cost]-2. |
| 116 | If your exploration output is the lowest among all players, during your exploration turn the {cost} of cards in the exploration area is reduced by 2. | If your Output is the lowest, [Cost]-2. |
| 117 | If a {flag} is prepared in your prep area, this card gets +3 {power}. | +3 [Power] if your rig has a [Flag]. |
| 118 | If a {crew} was prepared before this card, this card gets +2 {power}. | +2 [Power] if a [Crew] was prepped before this card. |
| 119 | This card gets additional {power} equal to the {power} of the card prepared right before this one. If this is the first card prepared, this card gets +1 {power}. | +[Power] equal to the previous card's [Power] (with [PowerChange]; max 4). |
| 120 | You may choose 1 card with {solar} from your deck and set it aside face down. Shuffle your deck, then place the set-aside card face down on top of your deck. | You may search for a [Solar]. |
| 121 | The next card you prepare has its {fame} treated as its {power}, and its Exploration Power Change effects are ignored. However, if that card has a Fame Change effect, this card's effect does not trigger. | If the next card is not [FameChange], its [PowerChange] doesn't trigger and its [Fame] becomes its [Power]. |
| 122 | During your exploration turn, the {cost} of cards in the exploration area that have {virgo} is reduced by 1. | [Virgo]: [Cost]-1. |
| 123 | This card gets +1 {power} for each card with {earth} in your prep area.<br>+1 {fame} for each card with {earth} among all your cards. | +1 [Power] per [Earth] in your rig (max 3 [Power]).<br>+1 [Fame] per 2 [Earth] you own. |
| 124 | This card gets +1 {power} for each card with {solar} in your prep area.<br>+1 {fame} for each card with {solar} among all your cards. | +1 [Power] per [Solar] in your rig (max 2 [Power]).<br>+1 [Fame] per 2 [Solar] you own. |
| 125 | If the number of cards in your prep area is equal to or less than the number of cards in the prep area of the player to your left, this card gets +1 {power}. | +1 [Power] if your rig size is no more than your left neighbor's. |
| 126 | If the card prepared right before this one does not have {solar}, this card gets +1 {power} (also +1 {power} if this is the first card prepared). | +1 [Power] if the previous card is not [Solar], or this is your first card. |
| 127 | Each player who has already finished preparing prepares 1 card from the top of their own deck. The When Drawn effects of the newly drawn cards do not trigger. | Each player who has stopped: Refill 1. |
| 128 | In your next preparation choice, you can only choose Draw. | Your next choice must be Draw. |
| 129 | You cannot explore cards in the exploration rows. However, you can explore {unknown}. | You can't explore cards in the row (except [Unknown]). |
| 130 | During your exploration turn, you cannot explore cards that have {solar} or {milky}. | You can't explore cards of [Cost] 4 or less. |
| 131 | If your exploration turn is the last, during your exploration turn the {cost} of cards in the exploration area is increased by 1. | If you go last, [Cost]+1. |
| 132 | In your next preparation choice, you can only choose Stop. | Your next choice must be Stop. |
| 133 | The {power} of the card prepared right before this one becomes 0, and its Exploration Power Change effect does not trigger. | The previous card's [Power] becomes 0, and its [PowerChange] is negated. |
| 134 | This card gets +1 {power} for each card in your prep area. | +1 [Power] per card in your rig (max 5 [Power]). |
| 135 | This card gets +1 {power} for each kind of {earth}, {solar}, {milky}, {virgo} and {laniakea} in your prep area.<br>+1 {fame} for each kind of {earth}, {solar}, {milky}, {virgo} and {laniakea} among all your cards. | +1 [Power] per region type in your rig (max 3 [Power]).<br>+1 [Fame] per 2 region types you own. |
| 136 | Choose 1 card in the exploration area that has only {solar} or {milky} (no other symbols) and acquire it for free. | Gain 1 card of [Cost] 4 or less. |
| 137 | You may choose 1 card with {milky} from your deck and set it aside face down. Shuffle your deck, then place the set-aside card face down on top of your deck. | You may search for a [MilkyWay]. |
| 138 | Turn the top card of your deck face up. You may swap it with a card of the same {cost} in the exploration rows and add the swapped-in card to your deck. Shuffle your deck. | You may swap your top card with a card of the same [Cost] in the row. |
| 139 | If this card is the last card you prepared, during your exploration turn the {cost} of cards in the exploration area is reduced by 1. | If this is the last card you prepped, [Cost]-1. |
| 140 | In this draw, only the When Drawn effects of each player's cards with {virgo} trigger. | For this draw, everyone triggers only the [OnDraw] of [Virgo]. |
| 141 | If your exploration turn is the first, during your exploration turn the {cost} of cards in the exploration area is reduced by 1. | If you go first, [Cost]-1. |
| 142 | If the card prepared right before this one has {solar} or {milky}, this card gets +1 {power}.<br>+1 {fame} for each pair of a {solar} card and a {milky} card among all your cards. | +1 [Power] if the previous card is [Solar]/[MilkyWay].<br>+1 [Fame] per pair of [Solar] and [MilkyWay] you own. |
| 143 | When you acquire this card in the exploration phase, in the next return phase, place this card on top of your deck after shuffling your deck.<br>If this card is the first card prepared, this card gets +1 {power}. | +1 [Power] if this is your first card.<br>On return, after shuffling, put this card on top of your deck. |
| 144 | If you hold the {charm}, this card gets +1 {power}.<br>At the end of the game, if you hold the {charm}, +1 {fame}. | +1 [Power] if you hold the [Amulet].<br>+1 [Fame] if you hold the [Amulet]. |
| 145 | Other players may return the card they drew in this draw to their deck and shuffle. If they do, that player prepares 1 card. Decide whether to apply this effect before the When Drawn effects trigger. The When Drawn effect of the newly prepared card does not trigger. | Other players may redraw the card they drew on this draw. |
| 146 | Draw 1 card from your deck and place it beside this card. That card does not count toward the number of cards in your prep area. Its {power}, effects and symbols are added to this card. | Draw 1 card beside this. Add its [Power], [Fame], effects, and affiliations. |
| 147 | All cards in your prep area have their {fame} treated as their {power}, and their Exploration Power Change effects do not trigger. However, this card's effect does not apply to cards with a Fame Change effect. | Every card in your rig without [PowerChange] uses its [Fame] as its [Power]. |
| 148 | During your exploration turn, the {cost} of {unknown} is reduced by 2.<br>If you have {unknown} among all your cards, +3 {fame}. | [Unknown]: [Cost]-2. |
| 149 | You may choose 1 card from your deck and set it aside face down. Shuffle your deck, then place the set-aside card face down on top of your deck. | You may search for any 1 card. |
| 150 | In the next preparation choice, after the other players have chosen Draw or Stop, you choose Draw or Stop. | Make your next choice after the other players. |
| 151 | — | — |
| 152 | Look at the top 2 cards of your deck and choose 1 of them. Put the chosen card back on top of your deck and put the other card on the bottom of your deck. | Look at your top 2 cards. Put 1 on top and the other on the bottom. |
| 153 | The When Drawn effects of other players' cards drawn in this draw do not trigger. | On this draw, other players' [OnDraw] don't trigger. |
| 154 | In the next preparation choice, all players must choose Draw. Players who have already finished preparing must also draw, and Stop from other card effects is ignored. | Everyone's next choice is Draw (even players who stopped). |
| 155 | Choose up to 2 cards from among all your cards and remove them from the game. | Banish up to 2 of your cards. |
| 156 | — | — |
| 157 | In round 1, treat this card's {power} as 0. | +1 [Power] from round 2 on. |
| 158 | Choose up to 1 face-up card in your prep area and remove it from the game. | You may banish 1 card in your rig. |

#### 7.3 効果文のトークン

効果文の `[トークン]` は `revision: data/icon_tokens.csv` に登録されたものだけ。BGA 版の本文は `{power}` の形で、クライアントがアイコン付きの用語に置き換える（`CardTexts.php` の冒頭の注）。STANDARD・ABYSS の効果文（和）に出るトークンの対応と使用回数。

| 和文のトークン | 英文のトークン | `svg`（icon_tokens.csv） | BGA 現行 | 使用回数（和文） |
| --- | --- | --- | --- | --- |
| [探査力] | [Power] | `stat-power` | {power} | 30 |
| [コスト] | [Cost] | `stat-cost` | {cost} | 22 |
| [名声] | [Fame] | `stat-fame` | {fame} | 18 |
| [太陽系] | [Solar] | `aff-1-solar` | {solar} | 9 |
| [地球] | [Earth] | `aff-0-earth` | {earth} | 8 |
| [探査力変動] | [PowerChange] | `trig-power-change` | **（新規）** | 7 |
| [お守り] | [Amulet] | `aff-A-amulet` | {charm}（Charm） | 6 |
| [天の川] | [MilkyWay] | `aff-2-milkyway` | {milky} | 5 |
| [ドロー時] | [OnDraw] | `trig-draw` | **（新規）** | 5 |
| [Unknown] | [Unknown] | `aff-6-unknown` | {unknown} | 4 |
| [ラニアケア] | [Laniakea] | `aff-4-laniakea` | {laniakea} | 3 |
| [名声変動] | [FameChange] | `trig-fame-change` | **（新規）** | 3 |
| [おとめ座] | [Virgo] | `aff-3-virgo` | {virgo} | 2 |
| [深淵] | [Abyss] | `aff-5-abyss` | **（新規）** | 2 |
| [探査中] | [Exploring] | `trig-exploring` | **（新規）** | 2 |
| [国旗] | [Flag] | `sub-flag` | {flag} | 1 |
| [乗組員] | [Crew] | `sub-crew` | {crew} | 1 |
| [探査開始時] | [ExploreStart] | `trig-explore-start` | **（新規）** | 1 |

和文のトークンはどれも `icon_tokens.csv` に登録済みで、英文のトークンも全て登録済み。発動条件・[帰還整備]などのアイコン（[OnGain]・[OnReturn]・[OnBanish]・[OnDock]・[Docked]・[ReturnDock]）は、カードの発動条件の欄に出るもので、効果文の本文には出ない。

#### 7.4 用語の対応

`revision: data/en/terms.csv`（status は決定 / 案）と、いまの BGA 版の UI・ログ・カード文の用語（`src/` を検索した。`CardTexts.php`・`Game.js`・PHP の通知）。**カード文だけ改訂版の英語にすると UI・ログの用語と食い違う**ので、UI も揃えるか決める必要がある（未確定事項 U-15）。

| 日本語 | 改訂版の英語（terms.csv。status） | いまの BGA 版 | 備考 |
| --- | --- | --- | --- |
| 準備場 | rig（決定） | prep area（カード文）・Prepared cards（UI） | 「in your rig」 |
| 探査列 | the row（決定） | exploration rows・the row | |
| 探査山札 | supply pile（決定） | exploration pile | 「[Cost] 2 pile」 |
| 山札 | deck（決定） | deck・My draw pile（UI） | |
| デッキ（自分のカード全体） | your cards（決定） | all your cards・deck | 山札・準備場・整備場の全部 |
| 除外場 | the void（決定） | （なし） | 新規 |
| 整備場 | dock（決定） | （なし） | 新規 |
| 除外 | banish（決定） | exclude（UI）・remove from the game（カード文） | 「Banish 1 card in your rig.」 |
| 整備 | dock（決定） | （なし） | 動詞も dock |
| 獲得 | gain（決定） | acquire（UI・ログ・When Acquired） | |
| 探査 | explore（決定） | explore | 同じ |
| 探査出力 | Output（決定） | exploration output・explore output | 「your Output」 |
| 探査コスト | Cost（決定） | {cost}（Exploration cost・explore cost） | |
| 探査力 | Power（決定） | {power}（Exploration power） | |
| 名声 | Fame（決定） | {fame}（Fame） | |
| 探査手番 | turn（explore turn）（決定） | exploration turn・explore | go first / go last |
| 準備（する） | prep（決定） | prepare・prepared | 「prep 1 card」 |
| 準備失敗（バースト） | bust（決定） | sideways（「turned sideways」） | 専用の語がない |
| 準備終了した人 | stopped（決定） | Preparation finished・Stopped | 「Each player who has stopped」 |
| ドロー・ストップ | Draw・Stop（決定） | Draw・Stop | 同じ。選択の名前は大文字 |
| お守り | Amulet（決定。カード名は … Charm） | Charm・{charm} | トークンは [Amulet] |
| Unknown | Unknown（決定） | Unknown Region（UI）・{unknown} | カード名は「Unknown」 |
| 補充 | Refill（決定） | （「prepare as many cards」） | 新規の用語 |
| 引き直し | redraw（決定） | Return and redraw | 近い |
| 探索 | search for（決定） | （「choose 1 card … set aside」） | 新規の用語 |
| 交換 | swap（決定） | swap | 同じ |
| ドロー時 | On Draw（決定） | When Drawn | |
| 探査力変動 | Power Change（決定） | Exploration Power Change | |
| 名声変動 | Fame Change（決定） | Fame Change | 同じ |
| 探査中 | Exploring（決定） | While Exploring・On Exploring | |
| 獲得時 | On Gain（決定） | When Acquired | |
| 探査開始時 | Explore Start（決定） | （なし） | 新規 |
| 帰還時・除外時・整備時 | On Return・On Banish・On Dock（決定） | （なし） | 新規 |
| 整備中(〜) | Docked (…)（決定） | （なし） | 新規 |
| 帰還整備 | Return Dock（決定） | （なし） | 新規 |
| 国旗・乗組員・探査船 | Flag・Crew・Ship（決定） | Flag・Crew・Starter Ship | 探査船は subtype |
| 直前・直後 | the previous card・the next card（決定） | the card prepared right before | |
| 準備枚数 | rig size（決定） | the number of cards in your prep area | |

#### 7.5 和文と英文の違い（読み取れたもの）

全 114 種の和文と英文を 1 枚ずつ読み比べた。意味が食い違うものはなかった。表現のずれが残るものを挙げる（未確定事項 U-16）。

| カード | 違い |
| --- | --- |
| A155 門出のお守り | **解消**（2026-12-21）。和文は 2 段目が「準備場の[地球]が1枚以下なら[探査力]+1」で、英文「if your rig has 1 or fewer [Earth]」と同じ（準備場）。2026-12-21 の版の前は、和文が「[地球]1枚以下なら+1」で準備場と書かれていなかった（読みを準備場とすることは作者 ok、2026-12-11） |
| 146 何かの部品 | 英文は「Draw 1 card beside this.」。選択の名前 Draw と紛れる（terms.csv は「選択の名前は大文字で始める」）。和文の「1枚引いて」は紛れない |
| 114 牽引可能コンテナ | 英文は「if the total [Cost] is within your Output」で、何の合計かが書かれていない（和文の「合計[コスト]」も同じ。このラウンドに探査したカードの[コスト]の合計。初版の文に例がある） |
| 119 割れない鏡 | 英文は「(with [PowerChange]; max 4)」。和文の「（[探査力変動]を含む。最大4）」と同じ意味だが、with は「付き」とも読める |
| 143 先駆者の道標 | 英文・和文とも「帰還時のシャッフル後」と書くが、発動条件は[獲得時]（[帰還時]ではない）。アイコンで区別される（2026-12-21 から 2 段目） |

#### 7.6 表現の注意（翻訳）

- 英文は「最大 N」の**対象を明示**する（`(max 3 [Power])`・`(max 4 [Fame])`。`revision: data/en/terms.csv` の「最大N」の決め。zone 2026-12-11）。和文は「（最大3）」と書くだけなので、`[Power]` の数が英文の方が多い（104・123・124・134・135・A118・A142）。意味は同じ。
- `revision: data/en/terms.csv` の status が「案」の語が多い（準備フェイズ・探査フェイズ・整備場以外の場所など）。英語は作者の確定前の語がある（未確定事項 U-15）。

### 8. カード画像との対応

画像は `revision: build/png/` にある（756×1056 px。初版の `data/cards/` は 715×999 px で縦横比は同じ）。和文は `standard/`・`abyss/`、英語版は `en/standard/`・`en/abyss/`（同じファイル名）。

| 種類 | ファイル名の規則 | 面の数（和 / 英） | 初版（`data/cards/` と CLAUDE.md）との対応 |
| --- | --- | --- | --- |
| STANDARD の漂流カード・Unknown | `<ID>.png`（`104.png`〜`156.png`） | 53 / 53 | 初版のカード番号 `04`〜`56`（`56` = Unknown）。番号は +100 ではなく §2 の対応表 |
| お守り（STANDARD） | `157.png`・`158.png`（表と裏で別ファイル） | 2 / 2 | 初版 `57`・`58` |
| 国旗 | `101-1.png`〜`101-6.png`（絵柄違い 6 種） | 6 / 6 | 初版 `01_1`〜`01_4`（4 種） |
| 乗組員 | `102-01.png`〜`102-12.png`（**2 桁**。12 種） | 12 / 12 | 初版 `02_1`〜`02_8`（8 種） |
| 初期探査船 | `103-1.png`〜`103-6.png`（6 種） | 6 / 6 | 初版 `03_1`〜`03_4`（4 種） |
| ABYSS の漂流カード・Unknown II・III | `A<番号>.png`（`A101.png`〜`A154.png`） | 54 / 54 | （初版に ABYSS の画像はない） |
| お守り（ABYSS） | `A155.png`・`A156.png`（表と裏で別ファイル） | 2 / 2 | （なし） |
| 裏面 | `build/png/back/drift.png`（漂流カードの裏）。`event.png`・`turn.png` は BLUR・手番カード用で対象外 | 1（共通） | 初版 `rev.png` |

- STANDARD の画像は 79 面（24 + 52 + 1 + 2）、ABYSS は 56 面（54 + 2）で、全て和・英とも存在する（スクリプトで確かめた）。**物理的なカード**は STANDARD が 78 枚（初期 24 + 漂流 52 + Unknown 1 + お守り 1。お守りは両面 1 枚）、ABYSS が 55 枚（漂流 52 + Unknown 2 + お守り 1）。初版は 70 枚（初期 16 + 漂流 52 + Unknown 1 + お守り 1）。
- 初期カードの絵柄が 4 人分から **6 人分**に増えた（国旗 6・乗組員 12・初期探査船 6。数値・所属・効果は絵柄によらず同じ）。絵柄をどのプレイヤーに割り当てるか、乗組員 2 枚の組み合わせは `revision:` から読み取れていない（未確定事項 U-11）。初版の 002 は「ランダム」と決めている（002 No.3）。
- フレーバーは `revision: data/flavor.csv`（和）・`data/en/flavor.csv`（英）に、カードごとに 1 行（初期カードは絵柄ごと。key は `101-1` の形）。カードの下部に印刷される。一覧には入れない。
- BGA 側の画像パイプライン（009）は `data/cards/` のファイル名（初版）を前提にしている。改訂版の画像の取り込み先・ファイル名は 009 の更新で決める（本書の対象外）。`data/` は原本で編集しない。

**CSV と PNG の突き合わせ**（114 種）。Python で PNG の数字・所属アイコン・優先度の点・帰還整備のバッジを調べ、数枚は実物を見た。

| 項目 | 方法 | 結果 |
| --- | --- | --- |
| 優先度の点の数（p1・p2） | 点の位置の明るさを数える（効果のある 107 枚。6 = 棒は 154 の 1 枚） | 全て CSV の p と一致（154 は棒で p6 のとおり） |
| 帰還整備のバッジ | 画像の左下の緑のバッジの有無 | 全て CSV の return_maintain と一致 |
| 探査コスト・探査力・名声の数字 | 同じ値のカードの数字の画像が互いに最も近いか（最近傍） | 矛盾なし（値が 1 枚だけのもの 155 の名声 6・156・A153・A154 は確かめられない）。126・135・143・144・146・148・151・157・A130・A137・A155 は目で確認し、CSV の値と一致 |
| 所属アイコン | 同じ所属のカードの画像が最も近いか | 矛盾なし（151 は 1 枚だけ。目で 5 つの所属アイコンを確認） |
| `+`・`*`・`X` の印 | PNG の印の有無と CSV の記号 | CSV の印は PNG にも必ずある。PNG にだけある印がある（§3.3、未確定事項 U-06） |
| 効果文 | 数枚を目で読み、CSV と一致するか | 126・135・143・144・146・148・A130・A137・A155（英語版は A155・143）が一致 |

### 9. 関係する Q&A（裁定）の索引

`revision: data/qa.csv` のうち、status が確認済み・公開済み・想定の行で、`card_ids`・`related_card_ids` に 101〜158・A101〜A156 のいずれかを含むもの（アーカイブ・取り下げは使わない）。全 214 行（`07b9518` のときは 239 行、`bee95f2` のときは 241 行。`c09057b5` では、アーカイブになった 28 行が抜け、Q934・Q954・Q992 が足された。Q060・Q473・Q864 は `07b9518` で既に抜けた）。要点は答えの最初の 1〜2 文（120 字まで）で、全文は `revision: data/qa.csv` を見る。status = 想定は作者が未確認（未確定事項 U-13）。区分は Q&A の set。

| Q | status | 区分 | 関係するカード | 要点 |
| --- | --- | --- | --- | --- |
| Q001 | 確認済み | STANDARD | 107・115・155・158 | いいえ、加味されません。カードをゲームから除外した場合、いずれのプレイヤーが保持しているカードでもなくなります。 |
| Q004 | 公開済み | STANDARD | 107・136 | はい、1枚除外しなければなりません。「獲得時効果」は探査以外による獲得でも効果が発動します。 |
| Q006 | 公開済み | STANDARD | 106・122・151 | はい、下がります。「ゼウスマテリアル」の探査コストは2下がり探査コストが6となります。 |
| Q007 | 公開済み | STANDARD | 106・122 | はい、下がります。「破れた地図」は探査コスト2,8の探査山札の探査コスト、「乙女座銀河団の地図」は探査コスト6の探査山札の探査コストが1下がります。 |
| Q008 | 公開済み | STANDARD | 106・114・122・151 | いいえ、できません。探査時に探査コストが確定するため、「破れた地図」や「乙女座銀河団の地図」が探査山札のコストを下げるのは、探査するカードが確定する前だけです。 |
| Q013 | 公開済み | STANDARD | 113 | いいえ、ありません。カードを公開した探査場の列のカードを獲得する必要性はありません。 |
| Q014 | 公開済み | STANDARD | 113 | いいえ、ありません。帰還フェイズでは、規定枚数未満の探査場の列のみカードを探査山札から補充します。 |
| Q015 | 公開済み | STANDARD | 106・114・115・116・122・131・139・141 | はい、適用されます。例えば、自分の探査出力が6であり、「牽引可能コンテナ」「破れた地図」の2枚ともが準備されている場合、探査コスト4の【天の川銀河】アイコンを持つカードを2枚探査することができます。 |
| Q016 | 公開済み | STANDARD | 112・151 | いいえ、できません。「リサイクル装置」の効果は、【地球】アイコンを持つ自分の準備場にある全てのカードに対して一律に効果を適用するか否かを選びます。 |
| Q017 | 公開済み | STANDARD | 116 | はい、発動します。「ローバー探査機」の効果は自分の探査出力が最小タイでも発動します。 |
| Q018 | 公開済み | STANDARD | 117 | はい、増加します。「愛国ロボット」の効果は「国旗」が自分の準備場にあれば発動します。 |
| Q019 | 公開済み | STANDARD | 118 | いいえ、増加しません。「中継カメラ」の効果は、「乗組員」が「中継カメラ」より以前に準備されている必要があります。 |
| Q022 | 公開済み | STANDARD | 121・147 | はい、扱われます。「鉱石ミキサー」と「重力反転装置」は、いずれも【名声】を【探査力】として扱う効果であり、2回適用されればループして【探査力】を参照するよう戻らないです |
| Q023 | 確認済み | STANDARD | 120・137・151 | はい、できます。「ゼウスマテリアル」は【太陽系】【天の川】アイコンを持つため、選択対象として扱えます。 |
| Q029 | 公開済み | STANDARD | 129 | いいえ、できません。「曇った宇宙望遠鏡」を準備しているプレイヤーは、探査山札が尽きている探査コストのカードは探査できません。 |
| Q034 | 公開済み | STANDARD | 128・154 | いいえ、ありません。自分の山札のカードがない場合、いずれのカード効果よりも準備選択において「ストップ」が優先されます。 |
| Q036 | 公開済み | STANDARD | 133 | いいえ、発動しません。「核熱ブースター」の直前のカードの探査力を0にする効果が発動するのは、「核熱ブースター」が自分の準備場で2枚目以降に準備されているカードである場合のみです。 |
| Q044 | 公開済み | STANDARD | 135 | はい、含みます。他のカードの効果を受けない限り、「アップグレードパーツ」の探査力は2以上、名声は1以上になります。 |
| Q047 | 公開済み | STANDARD | 154 | いいえ、できません。プレイヤーCは、このラウンドで既にストップを選択しているためです。 |
| Q048 | 公開済み | STANDARD | 128・154 | はい、あります。「ビッグバンの種」によってドローしたカードのドロー時効果は発動するため、既にストップを選択していても「思い出のアルバム」の効果によって再びドローを選択する必要があります。 |
| Q049 | 確認済み | STANDARD | 155 | はい、除外しなくてもよいです。「ブラックホール発生機」の効果は、最大2枚までデッキからカードを除外することなので、0枚や1枚でも構いません。 |
| Q051 | 公開済み | STANDARD | 158 | いいえ、できません。「厄除けのお守り」の獲得時効果が発動するのは、帰還フェイズにおいてお守りの所有権が移転したときのみです。 |
| Q052 | 公開済み | STANDARD | 158 | はい、できます。お守りの所有権が自分から自分へ移転したとみなされます。 |
| Q055 | 確認済み | 共通 | 120・127 | いいえ、できません。ストップでは山札の上のカードを裏向きで引くので、探索で上に置いたカードはそのラウンドには準備されません。 |
| Q059 | 確認済み | 共通 | 139 | いいえ、最後の準備ではありません。横向きのカードも準備したカード（準備枚数に数える）なので、最後の準備は横向きのカードです。 |
| Q064 | 確認済み | 共通 | 142 | いいえ、1 組です。組はアイコンの数で作るので、【太陽系】2 つ・【天の川】1 つなら 1 組です（1 つのアイコンは 1 つの組にしか使えない）。 |
| Q067 | 確認済み | STANDARD | 155 | はい、できます。デッキには山札のほか準備場・整備場と、このラウンドに獲得したカードも含むためです。 |
| Q068 | 確認済み | 共通 | 148 | はい、効きます。【コスト】の増減は書かなければ探査場の全カードが対象で、探査場には探査列のほか探査山札の上と Unknown も含みます。 |
| Q069 | 確認済み | STANDARD | 136 | はい、できます。獲得するカードは書かなければ探査場から選び、探査場には探査山札の上も含むためです。 |
| Q070 | 確認済み | STANDARD | 130・136 | いいえ、できません。【探査中】の効果は自分の探査手番のあいだずっと働くので、【コスト】が 4 に下がったカードは「【コスト】4以下」に当たります。 |
| Q074 | 確認済み | ABYSS | A135 | いいえ、発動しません。「ダーク・マターズ」は【探査開始時】（探査フェイズの初め、手番を決める前）の効果なので、手番の前後によらず、他の全員の【探査開始時】【探査中】が発動しません。 |
| Q075 | 確認済み | 共通 | 153・A117 | いいえ、発動しません。効果文の【ドロー時】は、【ドロー時】のアイコンを含む効果すべて（整備中(ドロー時)・国家の【ドロー時】も）を指します。 |
| Q076 | 確認済み | CREW&DUAL | 140 | いいえ、発動しません。国家カードは【おとめ座】を持たないので当てはまりません（整備場の【おとめ座】のカードの【整備中(ドロー時)】は発動します）。 |
| Q077 | 確認済み | BLUR | 157 | いいえ、発動しません。お守りのこの効果も【探査力変動】のアイコンを含む効果なので、ほかの【探査力変動】と同じく止まります。 |
| Q079 | 確認済み | ABYSS | 121・A141 | いいえ、みなしません。「鉱石ミキサー」は「次のカードが【名声変動】を持たないなら」で、「オーロラのカーテン」は【名声変動】を持つからです。 |
| Q080 | 確認済み | CREW&DUAL | 153 | いいえ、裏返しません。「スーパーフレア誘発装置」（優先度 5）が先に解決するので、そのドローでは国家効果を使えません。 |
| Q084 | 確認済み | 共通 | 105 | はい、できます。同じ優先度で決まっているのはプレイヤーの間の順だけなので、自分の効果どうしの順は自分で決めます。 |
| Q089 | 確認済み | CREW&DUAL | 109 | はい、できます。鑑定のドローでも【ドロー時】は発動し、鑑定で引いたカードは準備場のカードとして扱います。 |
| Q105 | 確認済み | CREW&DUAL | 156・A153・A154 | Unknown の II 系統（「Unknown Σ-II」「Π-II」「Φ-II」や、ABYSS の「Unknown II」、BLUR の「Unknown α-II」）なら、どれを使ってもかまいません。 |
| Q109 | 確認済み | 共通 | 108・129 | いいえ、選べません。Unknown は探査場のカードですが、探査列のカードでも探査山札のカードでもないためです。 |
| Q110 | 確認済み | 共通 | 114・115 | はい、0 として扱います。探査コストは 0 より小さくならないので、「牽引可能コンテナ」の合計コストでもマイナスにはなりません。 |
| Q123 | 確認済み | STANDARD | 107・158 | はい、できます。横向きのカードも準備場のカードです（準備枚数にも数えます）。 |
| Q124 | 確認済み | STANDARD | 107・138 | いいえ、除外しません。入れ替えは獲得ではないので、入れ替えて山札に来た「コロニーキャンプ」の【獲得時】は発動しません。 |
| Q125 | 確認済み | STANDARD | 108・136・138 | 「粉塵バキューマ」では獲得できず、「簡易ワームホール」では入れ替えられます。 |
| Q126 | 確認済み | STANDARD | 111 | いいえ、できません。【整備中(ドロー時)】は整備場にあるときだけ発動するので、探査列のカードのものは発動できません。 |
| Q127 | 確認済み | STANDARD | 104・109・112・119 | はい、扱います。引き直しでは戻したカードの代わりに補充したカードが準備場の最後に並ぶので、「直前」「1枚目」「準備場の N 枚目」などの参照先が変わることがあります。 |
| Q128 | 確認済み | STANDARD | 104・146 | いいえ、+2 です。「何かの部品」の横に置いたカードは準備枚数に数えず、効果・探査力・所属は「何かの部品」に加わるので、「何かの部品」の位置（準備場の 2 枚目）で数えます。 |
| Q129 | 確認済み | STANDARD | 121・123 | いいえ、みなしません。「鉱石ミキサー」は「次のカードが【名声変動】を持たないなら」で、「人力発電機」は【名声変動】を持つからです。 |
| Q130 | 確認済み | STANDARD | 120・137・149 | はい、シャッフルします。山札の中を見たら、カードを選ばなくても山札をシャッフルします（初版 FAQ のまま）。 |
| Q131 | 確認済み | STANDARD | 127 | はい、できます。C はこのときストップした（準備終了した）人なので、山札の上から 1 枚を表向きで準備します。 |
| Q132 | 確認済み | STANDARD | 127・128・154 | いいえ、どちらもありません。補充したカードの【ドロー時】は発動せず、その人はすでに準備終了している（ストップした）ので、そのラウンドはドローを選べません。 |
| Q133 | 確認済み | STANDARD | 119・127・133・154 | はい、最後に表向きで準備したカードです。直前は「このカードの 1 つ前に準備されたカード」で、ストップで裏向きに引いたカードは準備したカードではないためです。 |
| Q134 | 確認済み | STANDARD | 129・136 | はい、できます。「曇った宇宙望遠鏡」の文は「探査できない」なので、止めるのは探査による獲得だけで、効果による獲得は止めません。 |
| Q135 | 確認済み | STANDARD | 130 | いいえ、できません。改訂版の「大振りエンジン」は「【コスト】4以下のカードを探査できない」なので、所属ではなくコストで決まります。 |
| Q136 | 確認済み | STANDARD | 130・151 | はい、できます。改訂版の「大振りエンジン」が止めるのは【コスト】4以下のカードだけで、「ゼウスマテリアル」はコスト 8 だからです。 |
| Q139 | 確認済み | STANDARD | 138・155 | いいえ、除外できません。入れ替えは獲得ではないので、入れ替えて山札に来た「ブラックホール発生機」の【獲得時】は発動しません。 |
| Q140 | 想定 | STANDARD | 140・146・153 | はい、まだ解決していない【ドロー時】は止まります。「何かの部品」は優先度 5 で、同じ優先度 5 の効果とは、お守りの持ち主から時計回りの順に解決し、横に置いたカードの【ドロー時】はそのカードの優先度で解決します（「妨害電波発信機」「スーパ… |
| Q141 | 想定 | STANDARD | 140・153 | いいえ、全員とは限りません。どちらも優先度 5 なので、お守りの持ち主から時計回りの順で先に解決した方が、後の方を止めます。 |
| Q142 | 確認済み | STANDARD | 142・151 | はい、+1 されます。改訂版は「【太陽系】と【天の川】の組ごとに」で、両方を持つカードは 1 枚で 1 組になるためです。 |
| Q143 | 想定 | STANDARD | 145 | はい、あります。お守り（5〜6 人は（強）お守り）の持ち主から時計回りの順に決めます（持ち主が最初）。 |
| Q144 | 確認済み | STANDARD | 145・153 | いいえ、発動しません。改訂版の「暴走転送ポッド」は引き直しで、引き直しで補充したカードの【ドロー時】は発動しないからです。 |
| Q145 | 確認済み | STANDARD | 135・151 | いいえ、+3 です。改訂版の「アップグレードパーツ」は「準備場の宙域1種類につき【探査力】+1（最大3）」なので、宙域の種類数が 5 でも +3 までです。 |
| Q146 | 確認済み | STANDARD | 135・151 | はい、数えます。ただし改訂版は「デッキの宙域2種類につき【名声】+1」なので、種類数が 1 増えても【名声】が 1 増えるとは限りません。 |
| Q147 | 確認済み | STANDARD | 157・158 | いいえ、数えません。お守りは準備場のカードとは別に持っているので、準備枚数にも「準備場の〜」にも数えません。 |
| Q287 | 確認済み | CREW&DUAL | 122 | はい、反映した後の【コスト】で見ます。その時点で効いている【コスト】の増減（自分の探査手番中なら【探査中】の効果など）を反映します。 |
| Q317 | 確認済み | 共通 | 115 | 探査出力は準備フェイズの後、探査フェイズの初めに決まり、その後に準備場のカードを除外・整備しても下がりません（「局所的な地図」の「準備場のこのカードを任意除外：【コスト】-2」もこの前提）。 |
| Q319 | 確認済み | 共通 | 136 | はい、反映した後のコストで見ます。その時点で効いている増減を反映するので、自分の探査手番中なら【探査中】のコストの増減も入ります。 |
| Q325 | 確認済み | 共通 | 153 | はい、含みます。【X】はそのアイコンを含む効果全て（整備中(X)・国家効果の【X】も）を指します。 |
| Q326 | 確認済み | STANDARD | 128・132・140・153・154 | 「思い出のアルバム」「安全装置」は止まり、「ビッグバンの種」は止まりません。 |
| Q327 | 確認済み | STANDARD | 101・117・121 | 1 です。「鉱石ミキサー」は、直後のカードが【名声変動】を持たなければ、その【探査力変動】を発動させず、【名声】を【探査力】とします。 |
| Q328 | 確認済み | STANDARD | 138 | いいえ、シャッフルしません。入れ替えて来たカードは山札の上に残るので、次にドローを選べばそのカードを引きます。 |
| Q329 | 確認済み | STANDARD | 111 | はい、構いません。改訂版の「観測衛星」は「探査列の【太陽系】/【天の川】1枚の【ドロー時】を発動してよい」なので、発動するかどうかを選べます。 |
| Q331 | 確認済み | 共通 | A106・A123・A131 | はい、使えて、準備場に来たカードも数えます。鑑定では、準備場にある（鑑定で引いた）カードのアイコンを数え、整備場へ移したカードは数えないためです（Q265）。 |
| Q334 | 確認済み | CREW&DUAL | 127 | はい、補充し、補充したカードも数えます。強制なので、補充で【禁域】や「破滅の宝珠」が出ることもあります。 |
| Q338 | 確認済み | 共通 | 128・132・154 | 先に解決した効果（優先度の数字が大きい方）のとおりになり、B はストップです。 |
| Q339 | 確認済み | 共通 | 111・153・154 | 借りた効果の優先度が、借りる効果と同じか大きければその場で、小さければその優先度まで待って解決します。 |
| Q342 | 確認済み | 共通 | A102・A127 | いいえ、発動しません。横にするのは整備場の中で向きを変えるだけで、整備（整備場にカードを置くこと）ではないためです（入れ替えが整備でないのと同じ。 |
| Q343 | 確認済み | 共通 | A110・A128 | はい、できます。帰還整備も準備場のカードの効果なので（Q081）、任意になります。 |
| Q344 | 確認済み | 共通 | A109 | いいえ、発動しません。カードの効果を使えるのはそのカードを持っている人で、探査列のカードは誰のカードでもないためです。 |
| Q345 | 確認済み | 共通 | 122 | デッキのカードは印刷の【コスト】、探査場のカードは増減を反映した後の【コスト】で比べます。 |
| Q346 | 確認済み | 共通 | 104・119・134・A118 | 印刷の【探査力】は 0（「巨大シーソー」は 2、「割れない鏡」は 1）で、効果で足します。 |
| Q347 | 確認済み | 共通 | 121・147・A144・A151 | いいえ、上がりません。書き換えや 2 倍も【探査力変動】の効果なので、上がるときは元の【探査力】のままです。 |
| Q348 | 確認済み | STANDARD | 121・133・147 | 【探査力】は、「核熱ブースター」が【名声】の 3、「鉱石ミキサー」が 2 のままです。 |
| Q349 | 確認済み | CREW&DUAL | 108 | 誰も獲得できません。どちらの「自分しか獲得できない」も効くので、A も B もそのカードを獲得できません。 |
| Q350 | 確認済み | 共通 | 150・A150 | ほかの人が選んだ後に、A と B が同時に選びます。「影の誓約書」（【禁域】が少ない人から順に選ぶ）も重なったときは、A・B 以外の人が【禁域】の少ない順に選び、最後に A と B が同時に選びます。 |
| Q353 | 確認済み | ABYSS | A145 | 1 ラウンドに 1 回です。この効果で獲得したカードでは、そのラウンドはもう発動しません。 |
| Q360 | 確認済み | BLUR | 153 | いいえ、発動しません。個別のイベントは適用されている人の効果なので、「他の人の【ドロー時】」に入ります。 |
| Q361 | 確認済み | CREW&DUAL | 146・A117 | 3 回です。「パラレルサモンの書」の 2 回に、国家効果の 1 回を足します。 |
| Q362 | 確認済み | ABYSS | 146・A110 | はい、2 枚とも整備されます。「何かの部品」と横に置いたカードは一体の 1 枚のカードと考えるので、横に置いたカードの帰還整備で、2 枚とも整備場に置きます。 |
| Q363 | 確認済み | BLUR | 146 | いいえ、数えません。横に置いたカードは準備枚数に数えない（Q128）ので、「準備場1枚」にも数えません。 |
| Q364 | 確認済み | CREW&DUAL | A133 | はい、できます。除外場のカードは誰のものでもないので、獲得や整備で自分のカードになります（【コスト】は 0。 |
| Q366 | 確認済み | CREW&DUAL | 107・A145 | はい、発動します。効果による獲得でも【獲得時】は発動し（Q291）、獲得した人の効果として解決します。 |
| Q368 | 確認済み | STANDARD | 114・156 | 【Unknown】も選べます（合計の【コスト】が探査出力以下なら）。探査出力そのものは変わらないので、「最小なら」などの条件は元の探査出力で見ます。 |
| Q370 | 確認済み | 共通 | A109・A114・A132 | すぐ山札の上に置きます。そのラウンドのうちにドローを選べば、そのカードを引きます。 |
| Q373 | 確認済み | 共通 | 154 | はい、準備失敗です。強制されたドローでも、ドローしたのが 1 人だけなら準備失敗です（「魔導書」の Q250 と同じ）。 |
| Q374 | 確認済み | 共通 | A101・A125 | いいえ、発動しません。同じ優先度の効果は解決する順で結果が変わり、解決する前に準備場を離れたカード（整備・除外・交換で探査列へ）の効果は発動しないからです。 |
| Q375 | 確認済み | 共通 | A123 | 「入れ替える」なら抜けたカードの場所に、「準備する」（「スワッピングボルト」「帰郷便」）なら準備場の最後（補充と同じ）に並びます。 |
| Q377 | 確認済み | CREW&DUAL | 113 | はい、できません（自分しか獲得できません）。「探査列1つ」はその列全体を指すので（Q276）、後から列に並んだカードも含みます。 |
| Q380 | 確認済み | 共通 | 116・A116 | はい、成り立ちます。同数でも最少・最多です（「ローバー探査機」の「最小」と同じ。 |
| Q381 | 確認済み | CREW&DUAL | A152 | 止まらず、持ち越しもありません。「回収ユニット」の効果は【除外時】で、除外されたときにすぐ発動します（r54 で「探査時、」を消した）。 |
| Q382 | 確認済み | CREW&DUAL | 113 | いいえ、成り立ちません。ちょうど規定枚数のときだけです。 |
| Q383 | 確認済み | ABYSS | A155 | はい、成り立ちます。2 つの文は別々の条件です（初版の文も「2ラウンド目以降であれば+1。 |
| Q384 | 確認済み | ABYSS | A133 | はい、できます。除外したカードは除外場に置かれるので、除外場のカードとして選べます。 |
| Q386 | 確認済み | BLUR | 136・156 | はい、探査手番中に獲得したカードは全て整備します（【Unknown】も）。 |
| Q389 | 確認済み | CREW&DUAL | A128 | 出したカードと同じ向きで整備場に置き、【整備時】は発動しません。交換は出したカードの場所にそのまま置き換えるだけで、整備ではないためです（縦を横にするのも整備ではない。 |
| Q390 | 確認済み | CREW&DUAL | 150・A150 | はい、変わります。鑑定のドローでも【ドロー時】は発動し（Q089）、鑑定の選択も準備選択と同じ形なので、次の鑑定の選択に効きます。 |
| Q392 | 確認済み | BLUR | 114・116 | はい、なります。「オールオアナッシング！」は【探査開始時】（優先度 4）の効果で、探査出力が決まった後、手番を決める前に解決します。 |
| Q393 | 確認済み | STANDARD | 128・132・145・150・154・A129 | いいえ、解決しません。「暴走転送ポッド」（優先度 4）は「安全装置」「思い出のアルバム」（優先度 1）より先に解決し、引いたカード自身の【ドロー時】は、解決する前にそのカードが準備場を離れたら発動しないためです（初版の文「この効果の適用は、… |
| Q394 | 確認済み | STANDARD | 121・147 | はい、発動します。同じ優先度では、止められる効果が止める効果の上位互換（同じことをより広く・強く行う）なら発動します。 |
| Q399 | 確認済み | BLUR | A120 | いいえ、効きません。1 人だけのドローでは、そのドローの【ドロー時】（【整備中(ドロー時)】も）を解決せずに準備フェイズが終わるためです（Q082）。 |
| Q400 | 確認済み | STANDARD | 109・112・145・146・A129 | 横に置いたカードも一緒に山札に戻してシャッフルし、補充は 1 枚です。 |
| Q401 | 確認済み | BLUR | 127・154 | はい、なくなります。補充も山札の上から準備することなので、補充したカードがあれば「1枚も準備していない」になりません。 |
| Q403 | 確認済み | ABYSS | 120・137・149・A129・A143 | はい、できます。どちらも優先度 2 の自分の効果なので好きな順に解決でき（Q084）、探索の後に「宇宙探査マニュアル」と「異常検知センサー」を山札の下に置けば、補充するのは探索で上に置いたカードです（その【ドロー時】は発動しません）。 |
| Q404 | 確認済み | ABYSS | 132・A120・A136 | いいえ、変えられません。「ストップしか選べない」はその準備選択の行動を決める縛りで、ドローに変えるとその縛りに反するためです。 |
| Q405 | 確認済み | ABYSS | 154・A120・A136 | 裏向きに引いたカードを表向きにして準備し、そのカードの【ドロー時】も同じドローとして解決します。 |
| Q407 | 確認済み | CREW&DUAL | 140・153・A117・A152 | いいえ、発動しません。整備場は鑑定にそのまま引き継ぎ（Q313）、整備中の効果も鑑定で働く（Q267）ので、「惰眠香」は鑑定のあいだずっと、他の人の【ドロー時】（整備中(ドロー時)・国家効果も。 |
| Q409 | 確認済み | ABYSS | 101・133・A137・A138・A139・A141 | 2 です。「核熱ブースター」は優先度 3 で 0 にし、その後に優先度 2 の「天使の蒼き羽」の +2 を足すためです（「パワー・フラッグ」の Q204 と同じ）。 |
| Q410 | 確認済み | STANDARD | 103・121・146・147・A144 | 4 です。「何かの部品」と横のカードは準備場では一体のカードとして扱うので、【名声】も足して 3 + 1 = 4 になり、「鉱石ミキサー」がそれを【探査力】にします。 |
| Q411 | 確認済み | STANDARD | 101・117・118・146 | はい、成り立ちます。「何かの部品」と横のカードは準備場では一体のカードとして扱うので、横のカードが「国旗」なら準備場に【国旗】があります。 |
| Q412 | 確認済み | CREW&DUAL | 146 | はい、どちらも発動します。「何かの部品」は横のカードと一体のカードとして引いたものとして扱い、横のカードの【ドロー時】も発動するので、「【地球】を引いたとき」「【禁域】を引いたら」も横のカードの所属で発動します（整備場の【整備中(ドロー時)… |
| Q413 | 確認済み | BLUR | 109・112・120・127・137・138・149・A143 | どちらも、そのラウンドに使っている右隣の山札です（探索・引き直して戻す・補充のどれも）。 |
| Q414 | 確認済み | BLUR | 104・119・126・133・143 | はい、準備失敗です。ふつうの準備と同じく、引いた枚数が単独で最も多い人が準備失敗になります。 |
| Q415 | 確認済み | ABYSS | 150・A120・A136・A150 | はい、効きます。鑑定の選択も準備選択と同じ形で（Q390）、整備場は鑑定に引き継ぐ（Q313）ためです。 |
| Q416 | 確認済み | BLUR | 138・A104・A115・A122・A131・A132・A146・A147 | いいえ、どちらもできません。「時空の歪み」の右隣の山札のカードは、除外・整備などで移せないためです。 |
| Q417 | 確認済み | BLUR | A117・A120・A123・A129・A136・A150 | 【整備中(ドロー時)】の「特大拡声器」「パラレルサモンの書」は働かず、【整備中(準備中)】の「認識書き換え装置」「カイロスグラス」は働きます。 |
| Q418 | 確認済み | BLUR | 146・A117 | 2 回です。「2回発動してよい」が 2 つあっても、どちらも【ドロー時】を 2 回にする効果なので、重ねて 3 回・4 回にはなりません（「共鳴連邦カデナ」の国家効果は「もう1回」なので足して 3 回。 |
| Q419 | 確認済み | BLUR | A123・A129・A150 | 「デュアルモニター」です。写した効果は「デュアルモニター」が持っている効果なので、「これ」「このカード」は効果を持っているカードを指します（Q263・Q247）。 |
| Q420 | 確認済み | BLUR | A106・A123 | いいえ、働きません。「デュアルモニター」で写した効果が働くのは、写したカードが整備場にある間だけです。 |
| Q421 | 確認済み | CREW&DUAL | A151 | はい、受けられます。この +1 は【ドロー時】の効果で【探査力変動】ではないので、「堕落の石」やイベント「不変の真理」「一時的な同盟」（【探査力変動】は発動しない）では止まりません。 |
| Q422 | 確認済み | BLUR | 103・146・157・A112 | 2 です。「何かの部品」と横のカードは一体の 1 枚なので（Q362）、横のカードの【探査力】を加えた後の【探査力】も 2 になります。 |
| Q423 | 確認済み | CREW&DUAL | 128・132・154・A128 | いいえ、従います。任意になるのは自分の準備場のカードの効果だけで（初版の文「自分の準備場にあるカードは強制力を失う」）、他の人の準備場のカードの効果は他の人の効果だからです。 |
| Q424 | 確認済み | CREW&DUAL | 111・146 | 「セイレーンの貝」の横に置き、横のカードの【探査力】・効果・所属は「セイレーンの貝」に加わります。 |
| Q425 | 確認済み | CREW&DUAL | 119・133 | 0 です。「パワー・フラッグ」（優先度 3）は直前の【探査力】を 0 にして【探査力変動】も無効にするので、「割れない鏡」（優先度 1）の「+直前の【探査力】」は発動しません。 |
| Q427 | 確認済み | CREW&DUAL | 110・111・140・A117 | いいえ、発動しません。「エコーの竪琴」は直前のカードの【ドロー時】をそのままもう一度解決する効果（Q378）で、もう一度解決するのは【太陽系】のカードの【ドロー時】なので、このドローでは発動しません。 |
| Q429 | 確認済み | STANDARD | 109・111・112・A103 | 「観測衛星」の直前のカードです。借りた効果は借りたカード（「観測衛星」）が持っているものとして解決するためです（「セイレーンの貝」の Q247 と同じ）。 |
| Q430 | 確認済み | STANDARD | 118・119・121・126・133・146 | 「何かの部品」の直後・直前のカードです。横のカードの効果は「何かの部品」に加わり、横のカードは「何かの部品」の位置で数えるためです（Q128。 |
| Q431 | 確認済み | BLUR | A101・A108・A110・A111・A112・A125・A128・A148・A149・A151 | いいえ、どちらでも発動しません。「トロイの木馬」は優先度 4 で、優先度 2 の【帰還時】・帰還整備より先に解決するので、渡したカードは解決する前に準備場を離れており、受け取った人は準備場ではなく山札に加えるためです。 |
| Q432 | 確認済み | ABYSS | 157・158・A111・A155・A156 | はい、発動します。【帰還時】と【獲得時】の優先度は別の決まりで比べないので、「宣教師の遺筆」で裏返した後のお守りの【獲得時】も発動します。 |
| Q433 | 確認済み | BLUR | A135・A152 | 個別のイベントは他の人には効かなくなり、全体のイベントは効きます。個別のイベントは適用されている人の効果（Q360）なので「他の人の【探査開始時】【探査中】」に入り、「国際ルールの制定」の制限も外れます。 |
| Q434 | 確認済み | BLUR | 139 | いいえ、さらに半分にはなりません。その人はすでに準備失敗しているので、「準備失敗する」で変わることはありません。 |
| Q435 | 確認済み | BLUR | 107・136・155・A133・A142・A149 | いいえ、発動しません。渡されて受け取るのは、交換・入れ替えと同じく獲得ではない（探査場や除外場から自分のものにするのではない）ので、【獲得時】も「〜を獲得したとき」も発動しません。 |
| Q436 | 確認済み | CREW&DUAL | A108・A111・A125・A148 | いいえ、発動しません。「ノストスの桟橋」の整備は強制で、優先度 2 なので先に解決し、「星の記録装置」は優先度 1 を解決するときには準備場を離れているためです（「張り切りコンベアー」で「虚空の天球儀」「宣教師の遺筆」を整備したときも同じ。 |
| Q437 | 確認済み | BLUR | 129・156・A119・A153・A154 | はい、できます。「国際ルールの制定」が止めるのは探査列のカードの探査だけで、【Unknown】は探査列のカードではないためです（Q109）。 |
| Q438 | 確認済み | CREW&DUAL | 108 | いいえ、どちらもできません。「探査列1つ」はコストごとの列（Q276）で、【Unknown】はコストが同じでもどの列にも並ばないためです。 |
| Q440 | 確認済み | CREW&DUAL | 108・A114 | 帰還フェイズでは獲得できず、次のラウンドには残りません。どちらもそのラウンドの終わりまで効き（「レーザー照準器」は初版の文が「このラウンド中」）、次の準備フェイズの初めに外れます。 |
| Q441 | 確認済み | BLUR | 114 | はい、合計の【コスト】が探査出力以下なら 3 枚まで探査できます。効果はそれぞれ働くので、「もう1枚」が 2 回になります。 |
| Q442 | 確認済み | BLUR | 116・157 | はい、0 として比べます。「オールオアナッシング！」は手番を決める前に探査出力を書き換える【探査開始時】の効果なので、手番の順もお守りの移る先も、書き換えた後の探査出力で決めます。 |
| Q445 | 想定 | CREW&DUAL | 108・A132 | お守りの持ち主から時計回りの順で、先に解決した方のとおりになります。どちらも探査場にかかわる効果で優先度 3（他者・共有）で、同じ優先度の効果はお守りの持ち主から時計回りの順に解決するためです。 |
| Q447 | 確認済み | BLUR | 114 | いいえ、ふつうはできません。2 枚目も探査出力と同じ【コスト】でなければならず、合計の【コスト】が探査出力を超えるためです。 |
| Q452 | 確認済み | BLUR | A110・A112・A128・A149 | どちらも変わりません。縦のカードは山札に戻らず縦のまま、横のカード（この帰還フェイズに帰還整備したものも）は横のままで、次のラウンドの帰還フェイズで縦になります。 |
| Q453 | 確認済み | CREW&DUAL | A109・A114 | はい、発動します。横向きのカードも準備場から別の場所に移す効果の対象になり（Q295）、別の場所に移ることで発動する【整備時】【除外時】は発動します。 |
| Q455 | 確認済み | CREW&DUAL | 108・136 | はい、獲得できます。「探査列」は探査場のうち表向きのカードなので、伏せたままの探査山札の上は入らないためです（「水先案内人」の Q229 と同じ）。 |
| Q456 | 確認済み | BLUR | 106・115・116・122・148 | はい、探査できます。【コスト】は 0 より小さくならず 0 として扱い（Q110）、探査出力 0 は【コスト】0 に届くためです。 |
| Q457 | 確認済み | BLUR | 115 | はい、下がります。【探査コスト変動】はそのカードが探査場にある間ずっと効き、そのときの準備場の枚数で数えるので、除外の -2 と枚数が減った分の -1 で -3 になります（探査出力は下がりません。 |
| Q458 | 確認済み | CREW&DUAL | A133 | はい、できます。除外したときに旗の【除外時】を解決して除外場の【コスト】4以下を 1 枚獲得し、その後に「解体ユニット」で、【地球】を持つ旗を除外場から獲得できます（除外したカードは除外場のカードとして選べる。 |
| Q459 | 確認済み | CREW&DUAL | 108 | はい、獲得できます。「自分しか獲得できなくする」のは探査列にあるあいだで、除外場に移ったカードには効きません。 |
| Q461 | 確認済み | CREW&DUAL | 122 | いいえ、下がった後の値では分けず、コストごとの探査列（印刷の【コスト】の列）で数えます。 |
| Q463 | 確認済み | CREW&DUAL | 155・A133・A142・A156 | はい、1 枚ずつ除外して好きな順に解決できるので、できます。【除外時】は除外されたときにすぐ解決する（Q381）ので、先に「回収ユニット」を除外すれば、そのカードは「継ぎ接ぎの旗」を除外するときには除外場にあります（除外場では印刷の【コスト… |
| Q465 | 確認済み | BLUR | 107・136・A109・A114 | どちらも発動します（獲得してから整備するので【獲得時】→【整備時】の順。 |
| Q467 | 確認済み | BLUR | 157・158・A155・A156 | （強）のお守りを持つ人が先に獲得します。「【お守り】を獲得した人」は（強）のお守りから順に確かめるので、（強）の人 →（弱）の人の順に解決します。 |
| Q470 | 確認済み | STANDARD | 114・156 | はい、できます。ゲームが終わるのはそのラウンドの終わりで（Q108）、「牽引可能コンテナ」の条件は合計【コスト】だけだからです。 |
| Q471 | 確認済み | CREW&DUAL | A152 | いいえ、発動しません。どちらも【ドロー時】の効果なので「惰眠香」で発動せず、引いた人がふつうに準備失敗します（引いたカードは横向き、探査出力は半分）。 |
| Q472 | 確認済み | BLUR | A107・A109・A114・A132 | 整備します。「興味津々な整備士」は獲得したときにすぐ働くので、「スパローボックス」が山札の上に置く前に整備場へ移ります。 |
| Q474 | 確認済み | ABYSS | 138・A115・A132 | はい、見てから決めます（初版の文「自分の山札の1番上のカードを見る。そのカードを除外してもよい」）。 |
| Q475 | 確認済み | ABYSS | A131 | 山札の上から 3 枚です（初版の文「自分の山札の上から3枚表向きにして整備する」）。 |
| Q476 | 確認済み | STANDARD | 138・A132 | 表にして全員に見せ、入れ替えなければ山札の上に戻します（初版の文「自分の山札の上のカードを1枚表にする」。 |
| Q479 | 確認済み | ABYSS | 146・A113・A116・A118 | 2 枚と数えます。「何かの部品」と横のカードを一体として扱うのは準備場だけで、整備場ではそれぞれ 1 枚のカードです。 |
| Q481 | 確認済み | ABYSS | A145 | 増減を反映した後の【コスト】と比べます。探査で獲得したなら、探査したときの（下がった）【コスト】です。 |
| Q482 | 確認済み | STANDARD | 104・121・123・146・147・A144 | いいえ、効きません。横に置いたカードの効果は「何かの部品」に加わる（Q128）ので、「何かの部品」は【探査力変動】と【名声変動】を持つカードになるためです。 |
| Q483 | 確認済み | ABYSS | 109・146・A117・A129 | いいえ、2 回にできるのは引いたカードの【ドロー時】だけです。また「異常検知センサー」は使うと山札の下に置くので、1 回のドローで 2 回は使えません。 |
| Q484 | 確認済み | BLUR | A110 | 山札の上に戻し、全員が中身を知ったまま次の準備選択に進みます（初版の文「他プレイヤーは次の準備選択の前にそれぞれの山札の1番上のカードを表向きにする」）。 |
| Q513 | 確認済み | CREW&DUAL | 121・147・A144 | 「英雄像」は発動し、「桂冠詩人」は発動しません。「英雄像」の「準備場の全カードは【探査力】と【名声】の高い方を【探査力】とする」は、「鉱石ミキサー」の「【名声】を【探査力】とする」の上位互換ですが（Q394）、「桂冠詩人」は直前のカード（「… |
| Q514 | 確認済み | CREW&DUAL | 121・147・A144 | 自分で好きな順に決めます。同じ優先度の自分の効果どうしは好きな順（Q084）なので、「英雄像」を先にすれば「予備タンク」は【名声】の 4 になり、「怨念の鏡」で 2 倍（最大 +4）して 8 です。 |
| Q515 | 確認済み | ABYSS | 157・158・A111 | はい、できます。どちらも自分の効果で、【帰還時】と【獲得時】の優先度は比べない（Q432）ので、好きな順に解決できます（Q084）。 |
| Q519 | 確認済み | CREW&DUAL | 146 | はい、入ります。「何かの部品」と横のカードは準備場では一体のカードとして扱い、【名声】も足す（Q410）ので、【コスト】も 2 枚の合計を「何かの部品」の【コスト】とします。 |
| Q528 | 確認済み | CREW&DUAL | A102 | はい、できます。国家効果は毎ラウンドの帰還時に使えるので、同じカードを続けて選んでもかまいません。 |
| Q535 | 確認済み | CREW&DUAL | 143・A148 | はい、鑑定の 1 枚目に引きます。最終ラウンドも帰還フェイズを通常どおり行い、その山札で鑑定するためです。 |
| Q544 | 確認済み | CREW&DUAL | 150・A150 | まず自分だけがドローかストップを選んで見せ、ドローなら先に山札から 1 枚引いて準備場に置きます。 |
| Q545 | 確認済み | CREW&DUAL | 128・132・150 | 3 枚目まで引いた後の最初の選択（4 枚目）で、自分だけ先に選び、ドローなら先に引いてから、ほかの人が選びます。 |
| Q549 | 確認済み | CREW&DUAL | 143・A107 | 獲得したときに決めます。整備場に置くなら、そのときすぐ整備場に横向きに置きます（整備なので【整備時】も発動）。 |
| Q550 | 確認済み | CREW&DUAL | A114 | はい、どちらも働きます。整備場に置くのは整備なので「軌道ドック」の【整備時】が発動します。 |
| Q559 | 確認済み | 共通 | 136 | はい、【コスト】の条件を満たせば獲得できます（そのラウンドでゲームが終わります）。 |
| Q594 | 確認済み | CREW&DUAL | A155 | はい、+1 されます。2 つの文は別の条件で、「2ラウンド目以降」は 1 つ目の文だけに掛かるためです（「門出のお守り」と同じ。 |
| Q618 | 確認済み | CREW&DUAL | A110 | 自分の準備場にある帰還整備のカード全てに、1 枚ずつ使うかを選べます（「船渠旗」「ガレージ号」だけでなく、「常視の天体窓」などの探査カードにも使えます）。 |
| Q626 | 確認済み | CREW&DUAL | 123 | 引き直すのは直前のカード（「アストラガルス号」のすぐ前に準備したカード）です。 |
| Q653 | 確認済み | CREW&DUAL | 114 | 1 回の探査で獲得できるカードの枚数です（ふつうは 1）。「三連カーゴアーム」があれば 3 枚まで、「牽引可能コンテナ」も一緒なら 4 枚まで獲得できます。 |
| Q671 | 確認済み | CREW&DUAL | A135 | はい、止めます（「ダーク・マターズ」と同じ）。手番が後の人は、今ラウンドの探査手番で【探査中】が発動せず、【コスト】も 1 上がります。 |
| Q725 | 確認済み | CREW&DUAL | 114 | はい、【コスト】の合計が探査出力以下なら獲得できます（ゲームが終わるのはラウンドの終わり。 |
| Q735 | 確認済み | CREW&DUAL | 114 | 6 枚までです。探査可能数はふだん 1 で、+3 と +2 を足して 6 です（「牽引可能コンテナ」もあればさらに +1）。 |
| Q739 | 確認済み | CREW&DUAL | A152 | お守りを保持している人がドローしたときに、1 ラウンドに 1 回使えます。 |
| Q741 | 確認済み | CREW&DUAL | 154 | 「ビッグバンの種」の強制のドローも準備選択のドローなので使えます。補充はドローではないので使えません。 |
| Q775 | 確認済み | 共通 | 125 | 人のカードや国家の効果では、AI を飛ばして数えます。左隣も右隣も、もう 1 人の人です。 |
| Q778 | 確認済み | CREW&DUAL | 125 | 左隣も右隣ももう 1 人の人なので、準備枚数がその人以下なら【探査力】+2、その人より多ければ +0 です。 |
| Q801 | 確認済み | CREW&DUAL | 150・A150 | はい、「時透旗」は【禁域】のアイコンを持つので条件を満たします（「先触れの時守」（地球・おとめ座）も満たします）。 |
| Q808 | 確認済み | CREW&DUAL | 107 | はい、成り立ちます。国家効果（優先度 2）は「後詰めの時守」（優先度 1）より先に解決するので、「後詰めの時守」は入れ替えた後の並び（「時透旗」・「後詰めの時守」・「コロニーキャンプ」）で直前を見ます。 |
| Q813 | 確認済み | BLUR | 156・A153・A154 | 無印の系統（「Unknown」「Unknown II」「Unknown III」）と α 系（「Unknown α」「Unknown α-II」「Unknown α-III」）の、どちらを使ってもかまいません。 |
| Q821 | 確認済み | CREW&DUAL | 135 | 【地球】【太陽系】【天の川】がそれぞれ 2 つで、2 つ以上ある宙域が 3 種類なので【コスト】-2 です（3 種類・4 種類になっても -2 のままで、1 種類だけなら下がりません）。 |
| Q826 | 確認済み | CREW&DUAL | A135 | 他の人のカードや国家の効果のうち、自分にかかるものを無効にできます。たとえば「宇宙海賊連合」の国家効果（他の全員の【コスト】+2）、「重力井戸」（他の人の【Unknown】の【コスト】+2）、「ダーク・マターズ」（他の人の【探査開始時】【探… |
| Q829 | 想定 | 共通 | 108・A132 | いいえ、選びません。お守りの持ち主から時計回りの順で、2 人のうち先に来る人の効果から解決します。 |
| Q830 | 想定 | 共通 | 108・A132 | AI から時計回りの順に解決します。同じ優先度の効果は、AI がお守りの持ち主でも、持ち主から時計回りに解決するためです。 |
| Q836 | 確認済み | CREW&DUAL | A124 | いいえ、先になるのは準備枚数が同じ人の中だけです。準備枚数が少ない人や、「発射施設の株券」で手番を最初にした人は、自分より先のままです。 |
| Q837 | 確認済み | CREW&DUAL | A124 | 先です。「MAXIMUM JOURNEY」（優先度 4）で順を逆にしてから、「先触れの時守」（優先度 3）で準備枚数が同じ人の中の最初に移ります。 |
| Q853 | 確認済み | 共通 | 115・A124 | 【探査開始時】は探査フェイズの初め、探査手番を決める前に全員が解決します（準備フェイズの【準備開始時】と同じ形）。 |
| Q862 | 確認済み | CREW&DUAL | 109 | 直前のカード（もう1回発動されたカード）を指します。「もう1回発動」は直前のカードの効果をそのままもう一度解決するもので（Q246）、借りる効果（「セイレーンの貝」。 |
| Q863 | 確認済み | CREW&DUAL | 115 | 「天秤棒」なら【コスト】8 以下、初期漂流カード（【コスト】0。Q166）なら【コスト】4 以下の、【Unknown】以外のカードを 1 枚、探査列か探査山札の上から獲得します。 |
| Q867 | 確認済み | 共通 | A124 | いいえ、探査フェイズの初め、探査手番を決める前に使います。手番の順を変える効果は、発動タイミングを【探査開始時】にしました（「発射施設の株券」「暗黒物質エンジン」、イベントの「MAXIMUM JOURNEY」「紙一重の探査」）。 |
| Q868 | 確認済み | BLUR | 131・A124 | 先です。「MAXIMUM JOURNEY」（優先度 4）で順を逆にしてから、「発射施設の株券」（優先度 3）で準備枚数が同じ人の中の最初に移ります。 |
| Q869 | 確認済み | CREW&DUAL | A124 | 準備した順によらず、手番は最後です。「発射施設の株券」は準備枚数が同じ人の間の順を変えるだけで、「暗黒物質エンジン」で最後にした手番はその後ろになります。 |
| Q870 | 確認済み | CREW&DUAL | A124 | いいえ、先になるのは準備枚数が同じ人の中だけです。準備枚数が少ない人は、自分より先のままです。 |
| Q887 | 想定 | 共通 | A112・A138・A155 | いいえ、1 回です。（強）のお守りも所属の【お守り】は 1 つで、（強）は絵の右下のバッジで表します（バッジは所属ではありません）。 |
| Q888 | 想定 | BLUR | A108 | はい、どちらも入ります。横向きのカードも準備場のカードで、準備枚数と同じく枚数に数えます（Q379）。 |
| Q934 | 確認済み | 共通 | 138・A132 | はい、使えます。鑑定のドローでも【ドロー時】は発動するためです（Q088・Q264）。 |
| Q954 | 確認済み | 共通 | 145 | いいえ、発動しません。「【地球】を引いたら」のように引いたカードを見る効果は、解決するときにそのカードが準備場になければ発動しないためです。 |
| Q992 | 想定 | 共通 | 135・A140 | 宙域は【地球】〜【深淵】の 6 つ、領域は宙域と【聖域】【禁域】の 8 つ、所属はカードの所属のアイコン全部（領域と【お守り】【Unknown】）です。 |

## エッジケース

カードデータとして注意すべき点を挙げる（ゲーム進行は 016）。

- **151 ゼウスマテリアル**は所属を 5 つ持つ唯一のカード。所属を数える効果（123・124・135・142・A130・A138・A139 など）、探査コストを下げる効果（106・122）、探索（120・137）、大振りエンジン（130。コスト 8 なので探査できる。Q136）で 5 つの所属として扱う。初版 002 No.35 と同じ。
- **146 何かの部品**は、横に置いたカードの探査力・名声・コスト・効果・所属・種別を合わせ持つ一体の 1 枚として準備場にある。準備枚数は 1。整備場ではそれぞれ 1 枚。横のカードの[ドロー時]も発動し、そのカードの優先度で解決する（Q140。想定、Q412）。横のカードに探査力変動があれば部品も持つので、147 は効かない（Q482）。
- **お守り（157・158・A155・A156）**はコストがなく（`-`）、準備枚数に数えない（Q147）。1 人 1 枚。表裏は組（§3.7）。157 の探査力は印刷値 0 で、2 ラウンド目以降に +1（Q346）。探査力変動を止める効果（イベントの不変の真理など）が働くと +1 も止まる（Q077）。準備失敗の半減には +1 も含める（Q408）。
- **探査力・名声の印刷値が 0**のカードがある（104・134 の探査力 0、A130 の名声 0）。印は `+`・`X` で、効果が発動しなければ印刷値のまま（Q346）。
- **名声変動の「N 枚につき」**は、割り切れない分を数えないと読める（Q146 は「種類数が 1 増えても名声が 1 増えるとは限らない」と答えている）。2 つの所属を数える 142 は、アイコンの数で組を作る（両方を持つカード 1 枚で 1 組。Q064・Q142）。
- **「最大 N 枚」**（A137〜A139・A141）は、効果の対象になるカードの枚数の上限。上限を超えたときの選び方は書かれていない（未確定事項 U-19）。
- **同じカードは 1 枚しか存在しない**（初期カード・お守りを除く。`revision: CLAUDE.md`）ので、「2 人が同じカードを持つ」状況は起きない。
- **同じ優先度**の効果どうしの順は、お守りの持ち主から時計回り（r11）。108・127・138 が同じ優先度 3、146・140・153 が同じ優先度 5 になる（§3.5）。
- `cards_v2.csv` の `status` が `draft` のカードが 89 枚（STANDARD 39 + ABYSS 50）あり、作者の調整で値や文が変わりうる（§1、未確定事項 U-01・U-02）。

## 未確定事項

作者への質問。暫定案はその行の理由で進める案で、作者が回答するまで確定ではない。関係するカードと根拠の場所（`revision:` のファイルと列、Q&A の id）を添えた。回答欄は作者が埋める。

**2026-12-12 の時点**: U-00〜U-03・U-15 は作者の回答で確定した。残りの U-04〜U-14・U-16〜U-20 は、PR（#80）で一覧を示した後に作者からの指摘がなかったので、**暫定案で進める**（このリポジトリの進め方: 指摘のない暫定案は了承として扱う）。確定ではないので、作者が後から変えたい項目は、その番号を指定すれば 018 以降の仕様書と実装で直す。

| No. | 質問 | 暫定案（理由） | 関係するカードと根拠の場所 | 回答 |
| --- | --- | --- | --- | --- |
| U-00 | 改訂版の内容（カード名・数値・効果文・Q&A の要約）を、public のこのリポジトリの仕様書とコードに載せてよいか。いつから載せてよいか | **載せる前提で書いたが、確認が取れるまで push・PR をしない**。載せてよいなら、改訂版が公開される時期（頒布前なら非公開のまま）に合わせて PR を出す。載せない期間は、仕様書をローカルに置く | 本書全体。依頼の注意（public リポジトリ） | 確定（2026-12-12）。作者回答「push してよい」。公開のまま進める（015 の未確定事項 No.5） |
| U-01 | `cards_v2.csv` の status（`draft`・`sample`・`balance`・`no-effect`）の意味は。`draft`（89 枚）・`balance`（119・146）のカードを BGA 版に入れてよいか | status は取り込まず、BASE・ABYSS の全 114 種を入れる。status の意味は revision のどこにも書かれていないので推測しない。作者のテストプレイの結果で値や文が変わる前提で、取り込みを機械化する（受け入れ条件） | §1 の表。`revision: data/cards_v2.csv` の status 列。`ideas/text/02-terms.md`（sample は書き直し例） | 取り込みは確定（2026-12-12）。作者回答「ok」（015 の未確定事項 No.8）。status の意味そのものは未回答 |
| U-02 | どの版の改訂版を BGA 版に取り込むか（いつ固定するか） | 読んだ版（`bee95f2`、`cards_v2.csv` の SHA-256 は §1）で作り、作者が「固定」と言うまで、更新のたびに表（§4・§6）を作り直す。この版の値と、作者の最新の版が違えば、作者の版を優先 | §1。`revision: data/cards_v2.csv`・`data/en/cards.csv`（更新日 2026-12-11） | 確定（2026-12-12）。作者回答「ok」（015 の未確定事項 No.14）。あわせて作者から「ID はまだ少し変わるかもしれない」。**2026-12-13: 読んだ版を `07b9518` に更新した**（ABYSS の 6 枚の ID が実際に変わった。§1） |
| U-03 | 初版のカード（001〜058）の実装は、改訂版に**置き換える**のか、並存させるのか。BGA の進行中のテーブル・保存データへの影響は | 置き換える（BGA 版は改訂版へ移行する方針）。初版の番号は対応表（§2）として保持し、コード上では廃止する。BGA はまだ開発中（alpha）で、移行中のテーブルは無いものとする | §2・§3.1。`src/modules/php/Material/CardDefinitions.php`（初版 58 種） | 確定（2026-12-12）。作者回答「改訂版に全面移行」（015 の未確定事項 No.1） |
| U-04 | カードの英語識別子（`CardDefinition::$id`）を、改訂版の英名から付け直すか、初版のままにするか。シンボルの `CHARM` を `AMULET` に改名するか | 改訂版の英名を snake_case にして付け直す（§2・§6.1 の暫定識別子。114 種で一意。BGA の英語の原文と識別子が揃う）。`CHARM` は `AMULET` に改名（英名が Amulet、トークン [Amulet] のため）。**カード番号（`101`・`A101`）はまだ変わりうる**（作者、2026-12-12）ので、コード・保存データ・テストがカードを参照するキーを印刷の番号にするか、BGA 側で固定する識別子にするかは 018 で決める（015 §4）。番号を表示用の属性にし、識別子は一度決めたら英名が変わっても変えない案が安全 | §3.9。`revision: data/en/cards.csv`（22 枚の英名変更）、`data/en/terms.csv`（お守り = Amulet） | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-05 | 126 の探査力 `2*` の `*` は `+` と何が違うか | 違いはなく、`+`・`*` とも「効果で増える印」（描画は同じ。`stat_trend` は両方を上がる印とする）。印刷値は 2。BGA 側のデータには印を持たない | 126 こだわりの操縦桿。`revision: data/cards_v2.csv` の power 列、`scripts/gen/cockpit_d.py` | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-06 | CSV の `+` 印と PNG の印が一致しないカード（探査力 121・147・157・A112・A137〜A141・A144・A155、名声 135）は、どちらを正とするか。BGA 版のカード画像に印を出すか | 印は表示の属性で、PNG（効果から自動で描かれる）を正とする。CSV の印は取り込まず、印刷値（整数）だけ持つ。画像は PNG をそのまま使う | §3.3。`revision: data/cards_v2.csv`（power・fame）、`build/png/standard/135.png` ほか | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-07 | 146 の名声は 3 でよいか（note は「4→2」と書き、値は 3） | 3（`cards_v2.csv` の値、PNG の表記、Q&A（Q410 の例では 3 + 1 = 4）が一致）。note は古い履歴と読む | 146 何かの部品。`revision: data/cards_v2.csv` の fame・note 列、`build/png/standard/146.png` | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-08 | 143 の獲得時「帰還時のシャッフル後、このカードを山札の上に置く」は、初版の「探査フェイズで獲得したとき」の限定を引き継ぐか。**(a)** 文面どおり、どの獲得でもその帰還フェイズに置く。**(b)** 初版どおり、探査フェイズの獲得だけ | (a)（文面にない制限を足さない）。交換は獲得ではなくなった（Q124）ので、初版でこの限定が効いた 036 の入れ替えの場面は無くなった。残る準備フェイズの獲得（A132 の山札の上への獲得など）は、山札の上にあるのでどちらでも結果はほぼ同じ | 143 先駆者の道標。初版の実装 `MARK_TOP_AFTER_SHUFFLE`（only_phase=`EXPLORE`）、008 の 040、002 No.45。`revision: data/cards_v2.csv` の v1_effect と e1。Q450・Q341 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-09 | 138（簡易ワームホール）・A134 の「同じ[コスト]」は、印刷のコストか、増減を反映した後のコストか | 印刷のコスト（初版の 002 No.42 (a) の裁定と同じ）。効果で獲得・除外するときの「[コスト] N 以下」は増減を反映した後（Q319）だが、交換は「同じ」を比べるだけなので、どちらとも書かれていない | 138・A134。Q476・Q230（初期漂流カードにコストがないので交換できない）、`revision: docs/glossary.md`（効果の[コスト]の条件）、002 No.42 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-10 | STANDARD だけで遊ぶ人数は。初期カードの絵柄は 6 人分あるが、ABYSS が「5〜6 人」用なので、STANDARD 単体は 3〜4 人か、3〜6 人か。お守り（強）は ABYSS にしかない | STANDARD 単体は 3〜4 人、ABYSS を入れると 5〜6 人（`revision: docs/rules-summary.md` の ABYSS の見出し、`CLAUDE.md` の「3〜4人」）。2 人は AI を足した 3 人の準備で遊ぶ（016 §6。AI も初期カード 1 組を使うので、絵柄は 3 組要る）。初期カードの 6 人分の絵柄は STANDARD の箱に入っているものとして、絵柄は人数分だけ使う。人数の設定は 016 | 101〜103（絵柄 6 人分）、A155・A156（強）。`revision: docs/rules-summary.md`、`ideas/rulebook/03-abyss-blur.md` | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-11 | 初期カードの 6 人分の絵柄（国旗 6・乗組員 12・初期探査船 6）を、どうプレイヤーに割り当てるか。乗組員の 2 枚は誰と組か | 初版の 002 No.3 と同じ（ランダム。絵柄は表示上の属性でゲームに影響しない）。国旗 k・乗組員 2 枚・初期探査船 k が 1 人分になるように、人数分の絵柄の番号（1〜6）をランダムに選び、乗組員は `102-<2k-1>`・`102-<2k>` を組にする（組の対応は revision から読み取れていないので、作者に確認） | 101・102・103。`revision: build/png/standard/101-1.png`〜`103-6.png`、002 §6.1・No.3 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-12 | 143 は t1 = `gain`、t2 = `power-change` で、`CLAUDE.md` の段の順（探査力変動 → … → 獲得時）と逆だが、これでよいか（PNG も同じ並び） | これでよい（PNG の並びが正）。BGA 側では段の順を意味に使わず、発動条件のキーで引く | 143。`revision: data/cards_v2.csv`、`CLAUDE.md`（効果が 2 段あるカードの段の順）、`build/png/standard/143.png` | **解消**（2026-12-21 の版で、revision が 143 の段の順を探査力変動 → 獲得時に直した。`CLAUDE.md` の段の順と同じ） |
| U-13 | 作者がまだ確認していない（status = 想定）Q&A に頼る裁定を、そのまま採用してよいか: Q085（帰還時も優先度とお守りの順）、Q140（何かの部品の横のカードの優先度）、Q141（140 と 153 が同じドローに出たときの順）、Q143（145 の引き直しを決める順）、Q445・Q829・Q830（108 と A132 の取り合い。AI がお守りを持つ場合を含む）、Q887（強いお守りを持つとき A112 の +1 は 1 回） | 採用する（答えは `revision: data/qa.csv` に書かれたとおり。いずれも「お守りの持ち主から時計回り」（r11）で、zone が 2026-12-04 に決めた規則の適用）。作者が回答で変えたら直す。実装は規則（016）側に置き、カード単位の例外を作らない | 140・146・153・145・108・A132・A112・A138・A155。`revision: data/qa.csv`（上の id の status = 想定） | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-14 | 強いお守り（A155・A156。名声が印刷値 2）の名声は、保持して 2 か、初版の裁定（印刷の名声 1 と別に +1 は加わらず「+1 のみ」）に倣って別の数え方か | 印刷値 2 をそのまま保持者の名声に数える（初版の 057・058 は印刷値 1 = 「+1 のみ」で、印刷値を数える点が同じ）。弱いお守りは 1、強いお守りは 2 | 157・158・A155・A156・A111・A112・144。002 No.57、`revision: data/amulets.csv`、`data/cards_v2.csv` の fame、Q887 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-15 | 改訂版の英語（`data/en/cards.csv` の名前・効果文、`data/en/terms.csv` の用語）を、そのまま BGA 版の英語の原文にしてよいか。terms.csv の status が「案」の語を含む。UI・ログの用語（exclude・acquire・prep area・Charm など）も改訂版（banish・gain・rig・Amulet）に揃えるか | カード名・効果文は改訂版をそのまま原文にする（和文との対応がある）。UI・ログも改訂版の用語に揃える（カード文だけ変えると、同じ BGA 画面で exclude と banish が混ざる）。status が「案」の語が確定したら更新する。UI の揃え直しは別の仕様書 | §7。`revision: data/en/terms.csv`・`data/en/cards.csv`、`CardTexts.php`、`Game.js` | 確定（2026-12-12）。作者回答「ok」（015 の未確定事項 No.15。「案」の用語は暫定で入れ、変わったら直す） |
| U-16 | A155 の和文は「[地球]1枚以下」と書くだけで、英文は「in your rig」と明示する。BGA 版の和文（日本語訳）は「準備場の[地球]」と書き直すか | 日本語訳は英文に従い「準備場の[地球]1枚以下」にする。和文の元の文が変わるのは作者の判断 | A155。`revision: data/en/cards.csv` の note（2026-12-11 ok）、Q383 | **解消**（2026-12-21 の版で、A155 の和文が 2 段目「準備場の[地球]が1枚以下なら[探査力]+1」になった。和文に準備場と書かれた。日本語訳も同じ） |
| U-17 | STANDARD だけで遊ぶとき、除外場（107・115・155・158 の除外先）は画面に出すか | 出す（除外されたカードを誰も使えなくても、除外場として置き場を出す。ABYSS を入れたときに使う）。出さない場合は、除外したカードを「ゲームから除外」のまま捨てる。画面は別の仕様書 | 107・115・155・158。§5.2 B、Q001・Q364 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-18 | 155 ブラックホール発生機の「デッキの 2 枚まで」に、ABYSS を入れたときの整備場のカードを選べるか | 選べる（「デッキ」に整備場が入る。`revision: docs/glossary.md`）。整備の効果は整備場のカードを選べない（Q521）が、除外は選べる | 155・A133・A142。`revision: docs/glossary.md`（デッキ）、Q521 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-19 | 「最大 N 枚」（A137〜A139・A141）で、該当するカードが N 枚より多いとき、どの N 枚に効くか（選ぶのは誰か） | 本人が選ぶ（準備場のカードのうち、探査力が高くなるようにするのが自然）。ほかのカードの値を読む効果（119・125）に影響しうるので、選ぶ順は 016 で決める。作者に確認 | A137・A138・A139・A141。`revision: data/cards_v2.csv` の e1 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-20 | STANDARD の変更の表（§5）で「変更なし」とした 32 枚の判断（言い換えだけ）に、作者の意図と違うものがないか | 全て言い換えと読んだ。特に確認したいのは、111（任意化の裏の優先度）・126（「1枚目なら」が初版の実装と同じ）・145（「ドロー時効果を発動する前に決める」の一文の削除）・154 | 126・145・111・154。§5.4。`revision: data/cards_v2.csv` の v1_effect と e1 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-21 | A152 惰眠香の 2 段目（整備中(探査中)「他の人の[探査中]は発動しない」）の優先度は 5 か 2 か。コミット済み（`07b9518`）は 5、revision の作業ツリー（未コミット）は 2。**2026-12-21 に解決**: 作者が「a152は5ですね」（2026-12-20）と決め、`c09057b5` も 5 | **5**（コミット済みの版。同じカードの 1 段目（ドロー時を止める）が 5 で、`docs/priority.md` の優先度 5「抑止・強制」に他の人の探査中を止める効果（ダーク・マターズ）が入っている）。作業ツリーの 2 は、作者が編集中の途中か誤記と読む。作者が commit したら §6.2 を直す。実装への影響は小さい（A152 の探査中が他の効果と同じ優先度で並ぶかどうか） | A152。`revision: data/cards_v2.csv`（p2 列。`git diff` の未コミットの差）、`docs/priority.md` | **解決**（作者 2026-12-20「a152は5ですね」。`c09057b5` で 5 のまま。§6.2 の表は 5 のままで合っている） |
| U-22 | 「1 枚目」の判定（126 こだわりの操縦桿・143 先駆者の道標）。裁定 Q060 が 2026-12-12 にアーカイブになり、revision 側は「最初に準備されたカード」を文字どおり読むと 1 枚目はなくなる、として決め直す状態 | 016 の未確定事項 No.24 に同じ。**現在の準備場の並びの先頭**で判定する（アーカイブ前の Q060 と、sim の挙動と同じ。018 N-13 の実装済みの扱い）。作者が決めたら直す | 126・143。Q060（アーカイブ）、016 No.24、018 N-13 | 指摘なし（2026-12-14）。暫定案で進める |

## 受け入れ条件

- [ ] §4.1 と §6.1 の表の行数が STANDARD 58・ABYSS 56 で、ID が `101`〜`158`・`A101`〜`A156` で過不足がない（本書をスクリプトで読んで数えた。58 + 56 = 114）。
- [ ] 実装のカード定義（改訂版）の ID・所属・探査コスト・探査力・名声・帰還整備が、§4.1・§6.1 の表と**機械的に一致**する（初版の `scripts/check-card-definitions.mjs` と同じ形の検査を改訂版用に用意する。`+`・`*`・`X` は印刷値（先頭の整数。`X` は 0）に直して比べる）。
- [ ] 実装の効果（発動条件・優先度）が、§4.2・§6.2 の表の t と p と一致する（効果の段の数、キー、数字）。
- [ ] 英語の名前と効果文が `revision: data/en/cards.csv` と一致する（トークンは `{...}` に置き換えたもの。§7.3）。
- [ ] STANDARD の差分（§5）の「効果の変更」14 枚・「数値の変更」13 枚・「要確認」1 枚が、実装の変更の一覧として漏れなく扱われている。
- [ ] 未確定事項（§9）の各行に、作者の回答が入っている（または、暫定案のまま進めてよいと作者が決めている）。
- [x] 改訂版の内容を public のこのリポジトリに載せてよいと作者が確認している（U-00。2026-12-12）。
- [ ] 改訂版が更新されたとき、手元の `revision:` の CSV から §4・§6 の表と実装のカード定義を作り直せる（再取り込みの手順がある）。
