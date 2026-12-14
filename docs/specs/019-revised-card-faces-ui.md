# 019: 改訂版のカード面・アセット・UI（段階 5A）

| 項目 | 内容 |
| --- | --- |
| ステータス | Implemented（2026-12-13。PR #106 で `main` に入った。Studio の実物での確認は作者がこれから行う）。承認: Approved（2026-12-12。#84。U-02・U-05・U-20 は確定。ほかの未確定事項は暫定案で進める） |
| 対応タスク | T-019 |
| 作成日 | 2026-12-12 |
| 関連仕様書 | 009（UI・アセット設計）、013（Public Alpha 審査の UI 指摘への対応）、014（UX 追加対応）、015（改訂版への移行と拡張の全体方針）、016（改訂版ルール）、017（改訂版カードデータ）、018（エンジンの変更。並行して作成中）、020（2 人用 AI）、022（ABYSS の UI） |

## 目的

BGA 版を改訂版に全面移行する（015 A）。改訂版のカード面は、文字を描かない画像（スプライト）に、翻訳できる HTML の文字（カード名・効果文・フレーバー）を重ねる方式に決まった（015 §3.4。作者の決定、2026-12-12）。この仕様書は、その画像の受け取りとスプライト化、文字の重ね、拡大表示とツールチップ、英語の用語、5A（STANDARD・3〜4 人）で増える・変わる UI、プレビューと自動チェック、実装タスクの分け方を、別の実装者がこの仕様書だけを読んで実装できる粒度で決める。

## スコープ

- 対象（段階 5A。015 §6.1）:
  - STANDARD の 79 面と裏面 1 面の取り込み、スプライト、アイコンの画像。
  - 文字の重ね（領域・書体・収まりの規則・アイコンの差し込み・DOM と CSS・読み上げ）。
  - 翻訳できる文字列の持ち方と、日本語訳を入れる手順。
  - カードの大きさの段階ごとの見せ方。拡大表示・ツールチップの見直し。
  - 英語の用語を改訂版に合わせる変更（015 の I-27）。
  - 5A で増える・変わる UI（準備場の積み方の再検討、除外場、探査列の詰め方の向き、お守りの名前など）。
  - プレビューと自動チェック、`docs/development/ui-conventions.md` の骨子、審査チェックリスト、実装タスクの分割。
- 対象外:
  - エンジン（優先度・発動条件・カード定義・ID の移行・カードを参照するキー）は 018。019 は、018 に要るデータ・通知を §9.7 に列挙し、キーの形は 018 に合わせる。
  - 2 人用 AI（020）、ABYSS のエンジン（021）、ABYSS の UI（022。整備場・コスト 10 の段・5〜6 人の配置・強弱のお守り）。019 は、ABYSS の 56 面を後から足せる形（§3.8）と接ぎ目（§9.6）だけを決める。
  - ルール（016）、カードごとの数値・効果文（017）。
  - コードの変更。この仕様書の承認後に、別の PR（I-25〜I-27 など）で実装する。

## 記法と一次情報

- 記法は 013・014・015 と同じ。**【確認】** は一次情報・公式ドキュメントで確かめた事実、**【実測】** は今回、実物のファイルやコードを読んで確かめた値、**【計算】** は式から求めた値、**【試算】** は試作で見積もった値、**【提案】** はこの仕様書の案（決めるのは作者）、**【未確認】** は確かめられなかった点。調査日は 2026-12-12。
- revision のファイルは `revision: data/en/cards.csv` のように書く（private リポジトリ。ローカルのパスは書かない）。文字なしの画像と位置の一覧は revision の `e502294`（2026-12-12）で届いた。revision はまだ動いているので、取り込みのたびに入力の検査（§2.2）をやり直す。

| 略称 | 資料 |
| --- | --- |
| GameArt | https://doc.studio.boardgamearena.com/framework-documentation/front-end/game-art/ |
| Translations | https://en.doc.boardgamearena.com/Translations |
| StyleSheet | https://doc.studio.boardgamearena.com/framework-documentation/front-end/game-interface-stylesheet/ |
| UxGuide | https://doc.studio.boardgamearena.com/framework-documentation/guidelines/ （"UX/UI"。Version 1.0.0。A.1〜F.3 と Pre-release Checklist。旧い PDF の URL は 404。2026-12-12 に確認） |
| GameFonts | https://doc.studio.boardgamearena.com/framework-documentation/front-end/game-fonts/ （2026-12-12 にメインエージェントが取得） |
| 既存の根拠 | 009 §1.1（画像の制約。Img・Checklist・`img/README`）、013 §3（配置）、014 §2・§3（拡大表示・ツールチップ） |

### 公式ドキュメントで確かめた点と確かめられなかった点

| 項目 | 結果 |
| --- | --- |
| 画像の形式・大きさ | 【確認】GameArt: "Use WebP whenever possible."。**4096×4096 は理由つきの決まり**（"Do not use images larger than 4096 × 4096 pixels, as they will not work on mobile devices"）。**12 個・2 MB は目安**（"As a general recommendation, use no more than a dozen image files, each no larger than 2 MB."）。総量の数値はこのページにない（15 MB の出どころは 009 §1.1 の Checklist）。`img` 直下の画像は全員に先読みされる。"Images in subdirectories of img are not preloaded by default, so you can use subdirectories for images that are only needed when an expansion is enabled."（拡張のときだけ要る画像は、サブフォルダに置くのが公式の勧め。009 §1.1 の `img/README`「サブディレクトリを使わない」とは食い違うので、§3.8 で扱う） |
| 文字入りの画像 | 【確認】GameArt "Text on game art": "It's best to use images without text in your project and overlay translatable text." |
| 高解像度 | 【確認】GameArt: 表示サイズより高解像度の画像を用意し、`background-size` で表示の大きさに合わせる |
| 翻訳 | 【確認】Translations: ゲームは英語で書く。PHP は `clienttranslate()`、JS は `_()`。翻訳文字列を連結したり、変数や `sprintf()` の結果を包んだりしない（スキャナが拾えない）。変数は `${argument}` の置き換えで渡す。翻訳は、ゲームが Beta に入った後に BGA の翻訳ツールで利用者（コミュニティ）が行う。開発者は翻訳ツールに文脈のコメントを足せる。Studio では URL に `&dummyTranslations` を足すと、翻訳できる文字が «» で包まれる |
| サーバーのデータの翻訳 | 【確認】Translations: 翻訳の印（`clienttranslate()`）の中の文字列だけが翻訳される。【未確認】`getAllDatas` が返す値を PHP の `_()` で翻訳して渡す方法（既存の `CardInfoView`）が Studio で期待どおり動くか。文面は公式ドキュメントに書かれていない。実装（I-26）の前に Studio で `&dummyTranslations` を付けて確かめる（§5.2） |
| 書体（Web フォント） | 【確認】GameFonts: "You must upload all fonts used in your game interface to the `fonts` directory."、"You do not need to declare a `@font-face` rule."（`font-family` は、拡張子を除いたファイル名のダッシュを空白にしたもの。`custom-font.woff2` → `font-family: 'custom font'`。太字は `custom-font-bold.woff2` を `font-weight: bold` で）。形式の優先は woff2 > woff > otf > ttf。ファイル名に空白・特殊文字を使わない。"The fonts should be freeware. Please include a `.txt` file with the license information alongside the font files."、"Fonts in your `fonts` directory are loaded in each player's browser when they load the game." 外部 URL（Google Fonts など）の可否は書かれていない。**独自の書体は載せてよい**。ただし UxGuide C.1 が一貫した 1 つの書体を求める（下の行。どの書体を載せるかは U-19） |
| UX ガイドライン | 【確認】UxGuide（HTML のページに移った）。C.1: "All text must be translatable using BGA's built-in translation system. Never embed words into graphics."／"Respect minimum sizes: text must be readable on a small phone screen."／"Use one consistent font across your game."／"Stick to the default BGA font unless there's a compelling reason otherwise."。C.4: "Do not rely on zoom for legibility — all core components must be readable and usable at 100% scale."／"No interactive element (button, token, card, tile) should be smaller than 32x32px."。B.1: "They have to give insightful information, translatable text, ..."。A.5: "instead of relying on zoom, it's almost always better to think carefully about how to arrange components"。**019 の「拡大表示」は B.1 のツールチップに当たり、C.4 の言う zoom（ブラウザやページの拡大）に頼る形ではない**。ただし C.4・C.1 から、**盤面のカードの数字とアイコンは、100 % の表示・小さいスマホでも読める必要がある**（§6.2） |
| 対応ブラウザ | 【未確認】BGA が保証するブラウザの下限。CSS の新しい機能（コンテナクエリ単位など）は使わず、既存の CSS 変数と `calc()` で書く（§4.3） |

## 仕様

### 1. 前提（現状と改訂版の事実）

#### 1.1 いまの実装【確認】

| 項目 | 現状 | 根拠 |
| --- | --- | --- |
| スプライトの入力 | `data/cards/` の 72 面（初版の日本語の画像）。`scripts/build-sprites.mjs` が `src/img/` に WebP を出す。生成物は `.gitignore` 済みで、CD（`.github/workflows/bga-sync.yml`）が転送の前に `npm run build:sprites` で作る | `build-sprites.mjs`、`.gitignore`、bga-sync.yml |
| スプライトの構成 | base（セル 300×419）: `cards_start.webp`（4×5）・`cards_drift.webp`（13×4）。zoom（500×699）: `cards_zoom_start/drift_a/drift_b.webp`。`icons.webp`、`background.webp`。計 7 ファイル | `scripts/lib/sprite-layout.mjs`、009 §4.1 （→ 023 §5 で変更。2026-12-14） |
| スプライトの参照 | `Game.js` の `spriteKey(cardNo, art)`（初版の番号と絵柄から `'04'`・`'01_2'` を作る）と `cardPosition(key, tier)` が、`sprite-layout.mjs` の `cardPosition` と同じ規則を持つ。`check-sprites.mjs` が突き合わせる（009 §4.3 の案 M1）。BGA が `modules/js/` に複数ファイルを置けるかは未確認のまま、JS は `Game.js` の 1 ファイル | `Game.js`、009 §4.3 |
| 拡大表示 | `#mj-zoom` = 画像（`#mj-zoom-img`。zoom のスプライト）＋英文の欄（`#mj-zoom-text`。`getCardTooltipHtml`＋`zoomStateHtml`）。`layoutZoom` が英文の高さを測って縦並び・横並びを決める（014 §2.2） | `Game.js` の `showZoom`・`layoutZoom` |
| 英文の持ち方 | PHP の `CardTexts.php`（`clienttranslate()`。本文に `{power}` などのトークン）。`CardInfoView::build` が `$translate`（PHP の `_()`）で訳して `gamedatas.cardInfo` に入れ、JS の `termHtml`・`effectTextHtml` がトークンをアイコン付きの用語にする | `CardTexts.php`、`CardInfoView.php`、`Game.js` |
| アイコン | `icons.webp`（12 個の記号と 6 個のタイミングの札。`data/icons/*.svg` から 5 倍で生成。セル 24×22 で表示）。`.mj-icon-*` の `background-position` | `sprite-layout.mjs`、`minimumjourney.css` |

#### 1.2 改訂版のカード面【実測】

`revision: build/textless/`（`e502294`。文字なしの画像と `layout.json`）と、`build/png/en/standard/` の実物（`101-1`・`104`・`123`・`143`・`146`・`157`）を見て、`revision: scripts/gen/en_text.py`・`cockpit_d.py` を読んだ。

- 画像は 756×1056 px の RGBA。63×88 mm のカードを 12 px/mm で描いたもの。縦横比は 1056/756 = 1.3968 で、いまのセル（419/300）と同じ。**セルの縦横比と CSS の定数（419/300）はそのまま使える**。
- 文字なしの画像は `build/textless/standard/`（79）・`abyss/`（56）で、全て 756×1056・RGBA。1 面 約 0.7 MB（135 面で約 95 MB）。`build/` は revision の `.gitignore` に入っていて、**PNG は git で追跡されていない**（作者の Mac と Dropbox にだけある）。置き場所（§2.3）の前提。
- **`layout.json`**（上位のキー `image`・`note`・`styles`・`cards`）: `cards` は 135 個で、キーは PNG のファイル名（拡張子なし）と一致する（【実測】）。
- 文字を重ねる領域（px。**カード名・効果文・フレーバーの矩形は 135 枚すべて共通**【実測】）:

| 層 | 位置・大きさ | 書体・大きさ（印刷の組み方） | 色 |
| --- | --- | --- | --- |
| カード名 | x 225.6、y 35.4、幅 432、高さ 58.8、縦の中心 `mid_y` 64.8。中央ぞろえ | Barlow Semi Condensed 800。11.5 pt = 48.69 px、0.25 pt ずつ縮めて最小 8 pt = 33.87 px。1 行。大文字の高さの中心を `mid_y` に置く | `#1A1C22` |
| 効果文 1 段目（`text1`。107 枚にある） | x 360、y 654.6、幅 343.2、高さ 136.5、`mid_y` 722.9。左ぞろえ | Barlow Semi Condensed 500。8 pt = 33.87 px 固定（縮めない）。行送り 1.17 em。`padding_y` 3.6 px。行のまとまりを枠の上下の真ん中に置く。折り返しは語と「/」の後ろ | `#1A1C22` |
| 効果文 2 段目（`text2`。19 枚） | x 360、y 824.7、幅 343.2、高さ 136.5、`mid_y` 892.9 | 同上 | 同上 |
| フレーバー | x 39.6、y 989.4、幅 513.6、高さ 37.8、`mid_y` 1008。左ぞろえ | Spectral 600 italic。6 pt = 25.4 px、最小 5 pt = 21.17 px。1 行 | `#F0ECDF`（暗い蹴込み板の上） |
| 所属名（`aff_names`。134 枚に 1 つずつ。**151 だけ無い**＝所属が 5 つ） | x 172.8、y 561.8、幅 366.6、高さ 18.6、`baseline_y` 580.5。左ぞろえ。**位置・大きさ・字間は 134 枚で共通**。色だけ所属ごと（8 種） | Chakra Petch 700。25.2 px、字間 1.68 px、全部大文字。字の外側に `halo_color` の縁（太さ 5.4 px。板の網点を消す） | 所属ごとの濃い色 `color`、縁は `halo_color`（8 種。所属ごとに 1 組で、カードによらない） |
| 語（`words`。20 枚。1 枚に 1 つ） | **カードごとに違う**: `row`（段。1 が上）、`center_x`・`mid_y`（字の墨の中心）、`size_px`（22.6〜31.8） | Tektur 800。中央ぞろえ。`font-variant-numeric: lining-nums` | `#F0ECDF` |

- 効果文は最大 3 行まで入る（高さ 136.5 px、行送り 39.6 px、アイコンの受け 37.3 px）。STANDARD の英文は最長 107 文字。
- **語**: 20 枚にある（STANDARD 12 枚: 111 COPY、116 MIN、128・132・154 MUST、131・139 LAST、140 ONLY、141・143 FIRST、150 WAIT、157 R≧2。ABYSS 8 枚: A101・A125・A127・A142 ANY、A116・A144 MAX、A150 LAST、A155 R≧2）。種類は 10（FIRST・LAST・MIN・MAX・R≧2・ONLY・WAIT・MUST・COPY・ANY。表記は `layout.json` の `s` を正とする）。語には枠がなく、効果アイコンの式の中の字。
- **画像に残るもの**: 数字、不等号（`≦4` など）、変数の N（104）、倍率の x2（A117）、ID。ギリシャ文字は STANDARD・ABYSS に無い。所属名・語は画像に無く、文字の層で出す（U-02 確定。015 No.13 の再回答。C.1）。
- 文中アイコンは `build/textless/inline/<トークン>.svg`（39 個。§3.7）。`styles.text.inline_icon`: 大きさ 1.1 em、左右の余白 0.08 em、アイコンの中心はベースラインの 0.34 em 上。

#### 1.3 いまのカード幅【実測】【計算】

- 【実測】I-21 のプレビュー（PR #81。4 人の fixture）: 390×844 は **61 px**、360 幅は **55 px**。
- 【計算】`Game.js` の `computeLayout`（`CARD_MAX` = 120、広い配置 100〜120、標準 96〜120、狭い 48 超〜120）に、盤面の内側の幅 = 画面幅 − 16 px（PC はプレイヤーパネル約 276 px を引く）と探査場の段の最大スロット数（3 人 3、4 人 4）を入れると、390 は 65 px、360 は 59 px で、**実測より 4 px 大きい**。差の理由は【未確認】。有力な理由は、プレビューのゲーム領域が画面幅より約 20 px 狭いこと（014 §4 の表も、390 px の画面を 370 px の領域として c = 61 と推定している）。BGA の実物の余白は【未確認】。
- 以降は、モバイルの 4 人は実測の値、それ以外は計算値を使う。

| 画面（幅×高さ） | 3 人【計算】 | 4 人 |
| --- | --- | --- |
| 360×780（モバイル） | 狭い、約 72 px（計算 76 から 4 引いた目安） | 狭い、**55 px【実測】** |
| 390×844（モバイル） | 狭い、約 79 px（同 83） | 狭い、**61 px【実測】** |
| 768×1024 | 標準、120 px | 標準、100 px |
| 1024×768 | 標準、120 px | 標準、97 px |
| 1280×800 | 標準、120 px | 標準、120 px |
| 1366×768 | 広い、100 px | 標準、120 px |
| 1440×900 | 広い、102 px | 標準、120 px |
| 1920×1080 以上 | 広い、120 px | 標準、120 px |

**盤面のカード幅は 55〜120 px（上限 120）**。014 の拡大表示は最大 360 px。

### 2. 入力（画像・位置の一覧・アイコン・書体）

#### 2.1 受け取るもの

revision 側のセッションに依頼した書き出しは、**2026-12-12 に届いた**（revision の `e502294`。R1・R1'・R1''・R2）。R3・R4・R5 は実物で足りるかを確かめた。R2〜R4 は依頼に入っていないので、追加の依頼が要る（作者を通して revision 側のセッションに頼む。このリポジトリのエージェントは revision を編集しない。015 No.3）。

| 番号 | 内容 | 形 | 状態 |
| --- | --- | --- | --- |
| R1 | 文字なしのカード画像。`build/textless/standard/`（79。`101-1`〜`158`）・`abyss/`（56。`A101`〜`A156`）。756×1056、RGBA、ファイル名は英語版と同じ（拡張子を除いたものが「印刷の ID」）。描かないのは、カード名・効果文（文の中のアイコンも）・フレーバー・所属名・効果アイコン枠の語。残すのは、絵・枠・銘板・効果文の枠（空）・数字と印（不等号・N・x2）・所属アイコン・発動条件アイコンと優先度の点・種別バッジ・ID（ギリシャ文字は対象のカードが無い） | PNG | **届いた**（`e502294`）。作り直しは `python scripts/ai/png_en.py --textless` |
| R1' | 裏面 `build/png/back/drift.png`（756×1056） | PNG | revision にある（【実測】）。裏面に文字が無いことは目で確かめる |
| R1'' | `build/textless/layout.json`: 上の §1.2 の表の値（共通の矩形・書体・大きさ・色。カードごとの `aff_names`・`words`） | JSON | **届いた**。`--json` で JSON と inline だけ作り直せる |
| R2 | 文中アイコン `build/textless/inline/<トークン>.svg`（39 個。受けの背景つき。viewBox 0 0 100 100。名前は `icon_tokens.csv` の `en` 列。`Power`・`Cost`・`Fame`・`Earth`・`OnDraw`・`PowerChange` など。STANDARD の 18 個と ABYSS の `Abyss`・`ExploreStart`・`Exploring`・`OnGain`・`OnBanish`・`OnDock`・`OnReturn`・`ReturnDock`・`Docked` を含む） | SVG | **届いた** |
| R3 | 印刷の ID とカードの対応: `data/card_renumber.csv`。**実物で足りる**: `layout.json` の `cards` のキーと PNG のファイル名が 135 個で一致し、初期カードの絵柄（`101-1`〜`6`・`102-01`〜`12`・`103-1`〜`6`）もこの名前で区別される | CSV・JSON | 足りる |
| R4 | 書体のファイル: `revision: build/fonts/` に、印刷が使う 4 ファミリーがある（【実測】）: Barlow Semi Condensed（Medium・Bold・ExtraBold）、Spectral（SemiBoldItalic）、Chakra Petch（Bold ほか）、Tektur（`Tektur[wdth,wght].ttf`。可変の 1 ファイル）。どれを載せるかは U-19。載せるときは WOFF2（ラテン文字のサブセット）にして `src/fonts/` に置く（【確認】GameFonts）。OFL のライセンス文を `.txt` で添える | TTF → WOFF2 | 足りる |
| R5 | 英語・日本語の文: `data/en/cards.csv`（名前・e1・e2）、`data/en/flavor.csv`、`data/cards_v2.csv`（和名・和文の効果文・優先度・発動条件）、`data/flavor.csv`（和文のフレーバー）、`data/icon_tokens.csv`（和と英のトークン）、`data/en/terms.csv` | CSV | revision にある。取り込み（§2.2）が読む |

#### 2.2 受け取りの検査（`scripts/import-revised-faces.mjs`。I-25 で作る）

- 入力は 2 つの引数: `--source <revision のチェックアウト>`（既定は環境変数 `REVISION_DIR`）と `--textless <文字なしの PNG のフォルダ>`（既定は `<source>/build/textless`。`standard/`・`abyss/`・`layout.json`・`inline/` を読む）。**revision のコミットを `git -C <source> rev-parse HEAD` で読んで記録する**（§2.3）。
- 検査（1 つでも落ちたら終了コード 1。一覧を出す）:

| 検査 | 内容 |
| --- | --- |
| 枚数 | STANDARD は 79 面と `drift.png`。ABYSS は 56 面（5C。`--set abyss` のときだけ）。ファイル名の集合が、R3 の一覧と一致する（欠けも余りもない） |
| 寸法・形式 | 全て 756×1056、RGBA（`sharp` の `metadata()`） |
| 文字が残っていない | 各面について、同じ印刷の ID の文字入りの画像（`<source>/build/png/en/<set>/<ID>.png`）との画素の差を計算し、**差のある画素が `layout.json` の文字の領域（カード名・効果文 2 段・フレーバー・所属名・語）の中に収まる**ことを確かめる。領域の外に差があれば、絵や枠が変わっている（文字なし以外の変更）ので失敗にする。領域の中の画素が、周囲の枠の色に比べて文字の濃さ（輝度の分散）が残っていないことも見る（分散が閾値以下。閾値は I-25 で、文字入りの画像と比べて決める）。目でも 10 枚ほど確かめる（`123`・`143`・`146`・`157`・`101-1`・`156` を含む） |
| 領域 | `layout.json` の `cards` のキーと PNG のファイル名が一致する（135 個。欠けも余りもない）。矩形が画像の内側にあり、効果文 2 段が重ならない。`aff_names` が 134 枚（151 を除く）、`words` が 20 枚で、語が §5.1 の 10 種に収まる |
| 書体・アイコン | 書体ファイルがある。R2 のトークンが、使うトークン（§5.4）を全て含む |
| ID の対応 | `card_renumber.csv` で、印刷の ID が 018 の `typeId`（§3.3）に 1 対 1 で対応する。**ID が付け替わっていたら、対応表だけを更新し、セルの位置は動かさない**（§3.3） |

- 出力: `scripts/data/revised-source.json`（コミットする。取り込んだ revision のコミット 40 桁、各面のファイル名と SHA-256、取り込みの日付）。5C のときは ABYSS の面を同じファイルに足す。

#### 2.3 置き場所（確定: A1。作者回答 2026-12-12。015 No.4 と同じ決定）

【実測】revision の PNG は git の外にあるので、「CI が revision を読む」案は成り立たない（CI は private の revision を読めず、読めても PNG がない）。比べた案を残す（採ったのは A1）。

| 案 | 内容 | 容量（【試算】英語の文字入りの 3 枚の平均） | CI（CD）への影響 | 再取り込み |
| --- | --- | --- | --- | --- |
| A. チェックアウトを引数で渡す | `data/` には何も足さない。作者の Mac（revision のある所）で取り込み、スプライトを作る。**A1（確定）**: スプライトをリポジトリにコミットする（`src/img/*.webp` の `.gitignore` を外す）。A2（不採用）: 作者が手で Studio に転送する | A1 は STANDARD の 80 面で base 約 2.8 MB + zoom 約 4.4 MB = 約 7.2 MB（§3.5）。ABYSS を足すと約 12.5 MB。1 回の取り込みごとに履歴が増える | A1: CD の「スプライトを生成」の手順を省ける（または検査だけ）。`data/cards/**` などのトリガーの `paths` を直す。A2: 自動同期の方針（005）から外れる | 作者の Mac で引数を指定して再実行。取り込みの版は `revised-source.json` で追える |
| B. `data/` に写しを置く（不採用） | `data/revised/` に PNG・アイコン・書体を追加。CD は今までどおり CI で生成 | PNG は 1 面 約 0.74 MB で STANDARD 約 58 MB、ABYSS を足すと約 100 MB。非可逆 WebP（品質 92）なら約 30 MB（【試算】） | 変わらない | 絵が変わるたびに履歴が増える |
| C. 入れ物を別にする（不採用） | Release の資産などに置き、CI が取りに行く | リポジトリは増えない | 認証と版の固定の仕組みが増える | 作者が上げ直す |

**確定: A1**（作者回答「おすすめで」。2026-12-12）。理由: (1) A1 は `data/` を触らない。(2) revision の PNG が git の外にあるので、B の「写し」は結局、作者の Mac から取り込む作業が要る。(3) 生成物（スプライト）は、BGA に置くもの自体で、公開してよい範囲（`revised-edition-public-ok`。作者が改訂版のカード面を公開のリポジトリに置くことを了承した）に含まれる。A1 の条件: スプライトの取り込みは**区切りのとき（PR の直前）だけ**行い、1 回の増加を 7〜13 MB に抑える。

- 【実測】いまの `data/cards` は 31 MB。B は全面が変わるたびに約 58 MB、A1 は 1 回約 7 MB 増える。
- A1 の弱点: 入力の PNG が git の外にあるので、**リポジトリのコミットだけでは入力を再現できない**。`revised-source.json` の SHA-256 で「どの入力か」は分かり、原本は作者の Mac と Dropbox に残る。
- **U-05 と 015 の No.4 は同じ 1 つの決定**。作者の回答は 1 つでよい。

どの案でも変えないこと: `data/` の既存の内容は触らない（CLAUDE.md の絶対ルール 6）。スプライトは `src/img/` に出す（`src/` と BGA 側のフォルダは 1 対 1）。`data/` には何も足さない（B・C は採らない）。

#### 2.4 文字なしの画像が届いたあとの進め方

文字なしの画像と位置の一覧は届いた（2026-12-12。`e502294`）。**英語の文字入りの画像で仮に進める手順と、`FACE_TEXT_MODE = 'baked-en'` のフォールバックはやめる**（届いたので不要。文字の重ねに問題が出たときは、`main` に入れずに直す。§13.2）。revision が動いて画像・位置の一覧が変わったら、`import-revised-faces.mjs` を再実行する（§2.2）。位置の一覧が変わっても、共通の値（§1.2）は JS の定数、カードごとの値は生成物（§4.9）なので、取り込みだけで追従できる。

### 3. スプライト

#### 3.1 方針の要約

- 入力は文字なしの 79 面 + 裏面 = **80 セル**（STANDARD）。5C で ABYSS の 56 セルを足す（§3.8）。
- 画像の形式は WebP（非可逆、品質 80、アルファあり。009 §3.4）。【確認】GameArt が WebP を勧める。
- 解像度は 2 段階（base と zoom）を続ける。**zoom は 500 px から 400 px に下げる**（§3.4）。
- 参照は「`typeId`（018）→ face index」（§3.3）。印刷の ID の数字に依存しない。

#### 3.2 面の数と並べ方

| 種類 | 面の数 | 備考 |
| --- | --- | --- |
| 国旗（絵柄違い） | 6 | `101-1`〜`101-6`（017 §8） |
| 乗組員（絵柄違い） | 12 | `102-01`〜`102-12`（**2 桁**。017 §8） |
| 初期探査船（絵柄違い） | 6 | `103-1`〜`103-6` |
| Unknown | 1 | `156` |
| お守り | 2 | `157`（航路安全）・`158`（厄除け）。1 枚の両面で、別ファイル（017 §8） |
| 漂流カード | 52 | `104`〜`155` |
| 裏面 | 1 | `back/drift.png` |
| 計 | **80** | 初版は 72 |

**セルの番号（face index）**は、次の固定の並びで 0 から付ける。以降は**追記だけ**にし、一度出したら動かさない（§3.3）。

| face index | 内容 |
| --- | --- |
| 0〜5 | 国旗 絵柄 1〜6 |
| 6〜17 | 乗組員 絵柄 1〜12 |
| 18〜23 | 初期探査船 絵柄 1〜6 |
| 24 | Unknown |
| 25・26 | お守り（航路安全・厄除け） |
| 27 | 裏面 |
| 28〜79 | 漂流カード 52 枚（並びは 018 の登録簿の `typeId` の順。**印刷の ID の順ではなく、固定の一覧の順**） |
| 80 以降 | 5C の ABYSS（§3.8） |

絵柄違いは**連続したセル**にする（国旗 0〜5 など）。実行時は `faceIndex = base + (art − 1)`（`art` は既存のカードごとの絵柄番号。1 始まり）で求める。

#### 3.3 変わらないキーとセルの対応（018 と合わせる点）

- 015 §4・018 §3（K-1）: カードは印刷の ID でなく、**整数の `typeId`**（初版の番号を内部の通し番号にしたもの。STANDARD は 1〜58、ABYSS は 1001〜1056、それ以外は 2001〜。018 §3-3）で参照する。PHP は `CardKey` の定数。通知・DB の `cardNo`（= `typeId`）の名前は 5A では据え置き（018 N-11）。印刷の ID は表示用（`printedId`）。
- 019 の前提【提案】:
  1. **`typeId` → face index の対応は、サーバーの生成物 `Material/FaceCells.php` に持つ**。`import-revised-faces.mjs` が、018 の登録簿（`scripts/card-registry.json`。`typeId`・`key`・`lastId`）と、取り込んだ面から作る。JS には持たせない（`Game.js` は 1 ファイルで、生成物を埋め込めない。§1.1）。`FaceCells.php` は `typeId` ごとに `face` と、語のあるカードの `words`（§4.9）を持つ。`CardInfoView` に `face`・`words` を足す変更も I-25 に含める（018 §11-3 の表で、`face` は I-25 まで無い）。**018 §3-5・§12-1 の「`typeId` から `printedId` を引いてスプライトを選ぶ」は使わない**（印刷の ID が変わっても絵のセルが動かないようにするため）。
  2. JS は face index から、シートと列・行を求める**規則だけ**を持つ（`faceCell(faceIndex, tier)`。シートごとの先頭の番号・列数・行数の定数。`sprite-layout.mjs` と同じ値で、`check-sprites.mjs` が突き合わせる。009 の案 M1 を、キーでなく番号に変えた形）。
  3. 印刷の ID が付け替わったとき: 取り込みが `card_renumber.csv` と登録簿で「PNG のファイル名（印刷の ID）→ `typeId`」を引き直す。**`typeId` → face index は変えない**。
  4. 新しいカードを足すとき（5C）は、face index を**末尾に追記**する。
- **018 に直してもらう点**: (a) スプライトは `typeId` → face index で引く（上の 1）。(b) `cardInfo` の項目（§9.7）。(c) 初期カードの絵柄（`art`。017 U-11）。

#### 3.4 解像度とシートの分け方

| 解像度 | セル | 理由 |
| --- | --- | --- |
| base | 300×419（変更なし） | 盤面のカード幅は最大 120 px。DPR 2 で 240 画素 （→ 023 §5 で変更。2026-12-14） |
| zoom | **400×559**（500×699 から変更） | 拡大表示は最大 360 px（014）。文字は HTML の文字（ベクター）なので、画像で文字を読ませるための高解像度（009 §3.1 の「250 px 以上」）は要らない。**絵が見えれば足りる**。これでシートが 2 MB に収まる（下） |

縦横比: 400×559 は 1.3975 で、1056/756 = 1.3968 との差は 0.05 %。CSS の `699/500` は `559/400` に直す。 （→ 023 §5 で変更。2026-12-14）

【試算】文字入りの英語の画像 5 枚（`104`・`123`・`143`・`146`・`151`）を PIL で縮めて WebP（品質 80）にした大きさ: 300×419 で 32〜44 KB/面（平均約 35 KB）、500×699 で 71〜110 KB/面（平均約 80 KB）。400×559 は面積比から約 55 KB/面と見積もる。**初版は 1 面 23〜47 KB だったので、新しい絵（網点・細かい模様）は約 1.5〜1.7 倍重い**。sharp での実測は I-25 で行う（今回は `sharp` が入っていない環境で、PIL の値）。

| シート | 収録 | 列×行 | 寸法 | 容量の見積り |
| --- | --- | --- | --- | --- |
| base `cards_start.webp` | face 0〜27 | 6×5（28 セル） | 1800×2095 | 約 1.0 MB （→ 023 §5 で変更。2026-12-14） |
| base `cards_drift_a.webp` | face 28〜53（26 枚） | 13×2 | 3900×838 | 約 0.9 MB （→ 023 §5 で変更。2026-12-14） |
| base `cards_drift_b.webp` | face 54〜79（26 枚） | 13×2 | 3900×838 | 約 0.9 MB （→ 023 §5 で変更。2026-12-14） |
| zoom `cards_zoom_start.webp` | face 0〜27 | 6×5 | 2400×2795 | 約 1.5 MB |
| zoom `cards_zoom_drift_a.webp` | face 28〜53 | 6×5（26 枚。余り 4 セルは透明） | 2400×2795 | 約 1.4 MB |
| zoom `cards_zoom_drift_b.webp` | face 54〜79 | 6×5 | 2400×2795 | 約 1.4 MB |

- 4096×4096 は理由つきの決まり（【確認】GameArt: モバイルで動かなくなる）。2 MB は GameArt の**目安**。`check-sprites.mjs` の 2 MB のエラーは、**自分たちで決めた基準**として残す（既存）。**超えたときは、シートの分け方を直す**（セル数を減らす。品質を 75 に下げるのは最後）。500 px のままだと約 80 KB/面で、28 セルの start が 2.2 MB になって基準に収まらない（zoom を 400 px にする理由の 2 つ目）。
- base の drift を 1 枚（13×4 = 52 枚）にすると約 1.8 MB で 2 MB に近い。**2 枚に分ける**（余裕のため）。

#### 3.5 ファイル数・総量

| 項目 | 5A | 5C を足した後 |
| --- | --- | --- |
| カードのシート | base 3 + zoom 3 = 6 | + base 1〜2 + zoom 2 = 9〜10 |
| `icons.webp`、`background.webp` | 2 | 2 |
| 計（`img/` 直下） | **8** | ABYSS をサブフォルダに置けば `img/` 直下は 8 のまま（§3.8）。直下に置くと **11〜12**（GameArt の「12 個」の目安に近い） |
| 総量【試算】 | 約 7.2 MB（カード）+ アイコン約 0.1 MB + 背景約 0.2 MB = **約 7.5 MB** | 約 13 MB（15 MB は 009 §1.1 の Checklist の記述。GameArt に総量の数値はない。近い） |

- 総量の目標（009 の 6 MB 以下）は守れない。`check-sprites.mjs` の `WARN_TOTAL_BYTES` を **10 MB** に、5C を足した後は **14 MB** に直す（上限 15 MB は変えない）（【提案】）。アルファの申請で理由を書く（009 §1.1 の Checklist の記述）。**ABYSS を使わない卓で ABYSS のシートを読み込ませない**（§3.8）。
- 書体のファイルは `fonts` ディレクトリ（`src/fonts/`）に置くので、`img/` の画像の数には入らない（§4.4）。12 個は目安なので、超えても直ちに問題ではないが、5C で超えそうならアイコンのシートを SVG の埋め込みにする案を 022 で検討する。
- zoom のシートは今までどおり先読みしない（`dontPreloadImages`。起動後にアイドル時間で読む。009 §3.3）。base は `img/` 直下なので全員に先読みされる（約 2.8 MB）。

#### 3.6 生成スクリプトの変更点

| ファイル | 変更 |
| --- | --- |
| `scripts/lib/sprite-layout.mjs` | `START_KEYS`・`DRIFT_KEYS`・`CARD_KEYS`・`cardPosition(key, tier)`（キー → 位置）を廃止し、`FACE_COUNT`・`SHEET_PLAN`（シートごとの先頭の face index・個数・列数・行数・ファイル名）と `faceCell(faceIndex, tier)` に置き換える。`TIERS` のセルを 300×419・400×559 に。`ICON_*` は §3.7 に合わせて作り直す |
| `scripts/build-sprites.mjs` | 入力を `data/cards`（初版）から、`import-revised-faces.mjs` が検査した面に変える（A1: 取り込みの段階でスプライトまで作る）。`readCardInputs` は face index の順で面を読む。`fit: 'fill'` のリサイズは同じ。背景（`data/banner`）は変えない。決定性の検査（`--verify-determinism`）は残す。マニフェストの `version` を 2 に |
| `scripts/check-sprites.mjs` | 期待するファイルの一覧を `SHEET_PLAN` から作る。`source.count` を 80 にする。**`Game.js` の定数（シートの列数・行数・先頭の face index）と `sprite-layout.mjs` の一致を検査する**（既存の方式を継続）。ファイル数・総量・サブフォルダなしの検査は既存。警告の閾値は §3.5 |
| `scripts/import-revised-faces.mjs`（新規） | §2.2 |
| `.github/workflows/bga-sync.yml`、`.gitignore` | A1（確定）: `/src/img/cards_*.webp`・`icons.webp` の `.gitignore` を外し、CD の `Build sprites` を `check:sprites` だけに（スプライトの生成は作者の Mac）。トリガーの `paths` から `data/cards/**`・`data/icons/**` を外す。**005 の更新を伴うので、I-25 の PR に含める** |
| `Game.js` | `SHEETS`・`START_KEYS`・`spriteKey`・`cardPosition` を `SHEETS`（新しい構成）と `faceCell` に置き換える。`setupSprite(div, faceIndex)`。裏面は face index 27 |

#### 3.7 アイコンのシート

- 文中アイコン・用語の札（`termHtml`）・パネルの記号は、**`build/textless/inline/*.svg`（R2。39 個。受け付き）に統一**する（現在の `icons.webp` は初版の `data/icons/*.svg`。見た目が改訂版の文中アイコンと違う）。
- 取り込みが 39 個を 1 枚のシートにする: セル 64×64（表示は 1.1 em ≒ 18〜26 px。DPR 3 でも足りる）、8 列×5 行（512×320。40 セル）、可逆の WebP。SVG の viewBox は 100×100 なので、`sharp` の density で 64 px に描く。表示は `background-size` で合わせる。
- 名前は `icon_tokens.csv` の `en` 列（`Power`・`Earth`・`OnDraw` など）。`mj-ti-<名前>` の CSS クラスを、この名前から**生成**する（手で書かない。`sprite-layout.mjs` の一覧から CSS の断片を作る `scripts/gen-icon-css.mjs`。生成物は `src/minimumjourney.css` の末尾の領域に貼る）。

#### 3.8 ABYSS の 56 面を後から足せる形

- face index は 80 から**追記**する（ABYSS の並びは 021・022 で決める。019 は「追記だけ・動かさない」を決める）。
- シートは `img/abyss/`（サブフォルダ。例 `img/abyss/cards_abyss_a.webp`）に置く。【確認】GameArt が「拡張のときだけ要る画像はサブフォルダに」と勧め、サブフォルダの画像は先読みされない。**ABYSS を使う卓でだけ読み込む**（ゲームの開始時に `gamedatas.options` を見て読む）。STANDARD だけの卓の読み込み量は 5C の前後で変わらない。009 §1.1 の `img/README`（「サブディレクトリを使わない」）と食い違うので、`check-sprites.mjs` の「サブディレクトリはエラー」を `img/abyss/` だけ許す形に直す。【未確認】`getImgUrl('abyss/…')` が Studio でサブフォルダの画像を返すか（I-26 より前に Studio で確かめる。だめなら `img/` 直下に置き、先読みを `dontPreloadImages` で外す）。
- `SHEET_PLAN` に `set: 'abyss'` のシートを足し、`import-revised-faces.mjs --set abyss` で取り込む。JS の `faceCell` は `SHEET_PLAN` の定数（先頭の face index・列・行）を引くだけなので、ABYSS のシートを足しても規則は変わらない。
- 5C で面が足りるか: 56 面 × 約 35 KB = 約 2.0 MB（base）。2 MB を超えるので base も 2 枚に分ける。zoom は 56 × 約 55 KB = 約 3.1 MB で 2 枚。
- ABYSS の裏面は同じ `drift.png`（【未確認】ABYSS だけ別の裏面があるか。`revision: build/png/back/` には `drift.png` だけで、`event.png`・`turn.png` は対象外）。

#### 3.9 プレイヤーごとの絵柄違い

- 初期カードは 6 人分の絵柄（国旗 6・乗組員 12・初期探査船 6）。017 U-11 の暫定案（作者の指摘なし）: 人数分の絵柄の番号 k（1〜6）をランダムに選び、1 人分 = 国旗 k・乗組員 `2k−1` と `2k`・初期探査船 k。割り当てるのは 018（サーバー）。**019 は、各カードが `art`（1 始まり。国旗・初期探査船は 1〜6、乗組員は 1〜12）を持つことだけを前提にする**（初版と同じ。`card.art`）。
- 絵柄は表示だけの属性で、ゲームには影響しない。フレーバーは絵柄ごとに違う（`revision: data/en/flavor.csv` の key が `101-1` の形）。cardInfo は、国旗・乗組員・初期探査船だけ、フレーバーを絵柄の配列で持つ（§5.3）。

### 4. 文字の重ね

#### 4.1 いつ重ねるか（要点）

盤面のカードは最大 120 px 幅で、文字を重ねても読めない（§6）。**文字を重ねるのは、画面上の字が読める大きさになる面（実際には拡大表示）だけ**にする。盤面のカードは、画像のアイコンと数字チップ（§6.2）で一目で分かることを優先し、全文は拡大表示（ホバー・長押し）で読む。015 §3.2 の BGA の回答（小さなカードの上で全文が読める必要はない。翻訳された全文にツールチップでたどり着けること）と、UxGuide C.1（"Respect minimum sizes: text must be readable on a small phone screen."）に沿う。盤面のカードにも重ねる案は U-08 で並べる。（→ §6.1b で変更。2026-12-14） （→ 023 §5 で変更。2026-12-14）

#### 4.2 領域と大きさ（設計寸法で組み、`scale` で合わせる）

- 文字の層 `.mj-ftl` は、**設計寸法 756×1056 の CSS px** で組む。領域の矩形・字の大きさ・行送りは §1.2 の値を px のまま使う。`transform-origin: 0 0; transform: scale(var(--mj-s))` で面に合わせる。`--mj-s` = 面の幅 ÷ 756 で、JS が面に `style.setProperty` で渡す（面の幅が変わるたびに更新）。
- 利点: (a) 折り返しと収まりが表示の幅に依存しない。収まりの計算は「カード × 言語 × 書体の状態」ごとに 1 回で済み、結果を `Map` に入れて使い回す（拡大表示を開くたびに測り直さない）。(b) ブラウザの「最小フォントサイズ」の設定の影響を受けない（設計上の字は 21〜49 px で、いつも最小より大きく、`transform` はフォントサイズの計算値を変えない）。(c) どの幅でも組みが同じになる。
- 欠点: 画面上の字の大きさ = 設計上の大きさ × `s`。縮小した字の輪郭が小数 px になる。画面上 10 px 以上の層だけ表示する（§6）ので影響は小さいと見るが、実物は【未確認】（I-26 で撮って確かめる）。
- `container-type`・`cqw`・字の大きさの `calc(var(--mj-fw) * k)` は使わない。

#### 4.3 CSS の方針

- `.mj-ftl`: `position: absolute; left: 0; top: 0; width: 756px; height: 1056px; pointer-events: none; user-select: none`。面（`.mj-face`）は `overflow: hidden`。
- 領域: `.mj-ft-name`・`.mj-ft-fx1`・`.mj-ft-fx2`・`.mj-ft-flavor`・`.mj-ft-aff`・`.mj-ft-word`（§4.9）。すべて `position: absolute`・`overflow: hidden` で、`left`・`top`・`width`・`height` を設計 px で書く。**値は §1.2 の表（`layout.json`）のとおり**（カード名 `left: 225.6px; top: 35.4px; width: 432px; height: 58.8px`、効果文 1 段目 `360 / 654.6 / 343.2 / 136.5`、2 段目 `360 / 824.7 / 343.2 / 136.5`、フレーバー `39.6 / 989.4 / 513.6 / 37.8`）。これらは 135 枚で共通なので、`Game.js` の定数 `FACE_LAYOUT` に持つ。取り込みが全カードで共通であることを検査し、`check-sprites.mjs` が `FACE_LAYOUT` と `layout.json` の一致を検査する（既存の突き合わせの方式）。
- 色: カード名・効果文 `#1A1C22`、フレーバー `#F0ECDF`（`styles`）。**ライト・ダークのテーマには従わない**（面の色は画像で決まるため）。

#### 4.4 書体の読み込み

- 【確認】GameFonts: 書体のファイルを `fonts` ディレクトリ（`src/fonts/`）に置けば、`@font-face` を書かずに、ファイル名（拡張子なし・ダッシュを空白に）を `font-family` にして使える。全員のブラウザが、ゲームを開くときに読み込む。形式は woff2 が優先。ライセンスの `.txt` を同梱する。
- **どの書体を載せるか**は U-19。UxGuide C.1 が「ゲーム全体で一貫した 1 つの書体」「特別な理由がなければ BGA の既定の書体」を求めるため。【提案】カード面だけ **Barlow Semi Condensed の 1 ファミリー**（Medium・ExtraBold。フレーバーも同じファミリーの Medium）。UI の文字は BGA の既定の書体のまま。理由: 効果文の枠は、この幅の狭い書体の 8 pt で設計されていて、BGA の既定の書体では縮小・省略が増える。代案 A: BGA の既定の書体だけ（ファイルなし。ガイドラインに最も沿うが、縮小が増える）。代案 B: Barlow ＋ Spectral（印刷に忠実。2 ファミリー）。
- 暫定案のファイル: カード面の層（カード名・効果文・フレーバー・所属名・語）は**全部 Barlow Semi Condensed の 1 ファミリー**にする（U-19。印刷は 4 ファミリー: Barlow Semi Condensed・Spectral・Chakra Petch・Tektur）。`src/fonts/barlow-semi-condensed.woff2`（family `barlow semi condensed`。Medium = 500）、`barlow-semi-condensed-bold.woff2`（`font-weight: bold`。ExtraBold = 800。カード名・所属名・語）、`barlow-semi-condensed.txt`（OFL の全文と著作権表示）。CSS は `font-family: 'barlow semi condensed', 'Arial Narrow', Arial, sans-serif`。フレーバーは Medium の直立（Spectral の italic は載せない）。

> **実装との差・確認（2026-12-13、#93）**: (1) カード面の文字の層は、**全部 Barlow Semi Condensed の 1 ファミリー**で組む（`src/fonts/` のファイルは Barlow の 2 つ。U-19 の暫定案のとおり。作者に質問済みで、指摘なし）。レイアウトの値に残る印刷の書体名（Chakra Petch・Tektur・Spectral）は、組むときに使わない。(2) お守りの語 `R≧2` は、Barlow に「≧」の字が無いので、**「≥」で表示する**（`Game.js` の `replace('≧', '≥')`）。翻訳のキー（`_('R≧2')` の文字列）は `R≧2` のまま（`≦` も同じく `≤` で表示）。

- 全員に読み込まれるので、**ラテン文字のサブセット**にする（`scripts/subset-fonts.mjs` か `pyftsubset`。大きさは【未確認】。1 ファイル 20〜40 KB の想定）。【未確認】OFL の Reserved Font Name の有無（あれば、サブセット化した書体は元の名前を使えない場合がある。サブセット化の前に、元のライセンス文で確かめる）。
- `@font-face` を書かないので、`font-display` は指定できない。読み込みが終わる前の拡大表示は代替の書体で組まれるので、`document.fonts.ready` の後に、収まりのキャッシュ（§4.2）を捨てて測り直す。
- プレビュー（`scripts/preview/`）には BGA の仕組みが無いので、`preview.css` に `@font-face`（同じ family 名で、`src/fonts/` のファイルを指す）を書く。
- 日本語など、書体に字が無いとき: ブラウザの代替（`font-family` の後ろに `"Hiragino Sans", "Yu Gothic", "Noto Sans JP", sans-serif`）で組む。字幅が変わるので、§4.5 の収まりの規則に任せる。和文は `line-break: strict`、`overflow-wrap: anywhere`。`lang` 属性を層に付ける（`document.documentElement.lang`）。

#### 4.5 枠に収める規則

revision は効果文を 8 pt で縮めず、入らない訳を短くして直している（`en_text.py` の MIN = 8）。BGA では、言語が増えて長さが読めない。そこで縮める段階を持つ。**縮める倍率 `f` は設計寸法の中で決める**（表示の幅に依らない）。

| 層 | 既定の大きさ（設計 px） | 縮める段階（`f`） | 収まらないとき |
| --- | --- | --- | --- |
| カード名 | 48.7 | 1.0 → 0.88 → 0.78 → 0.70（revision の 11.5 → 8 pt と同じ比） | 1 行のまま、`text-overflow: ellipsis`。`clipped` を立てる |
| 効果文（各段） | 33.9 | 1.0 → 0.92 → 0.84 → 0.76 | 枠の高さに入る行数で切る（`line-clamp`）。`clipped` を立てる |
| フレーバー | 25.4 | 1.0 → 0.88 → 0.78 | 1 行のまま、`ellipsis`。`clipped` を立てる |

- 測り方: JS の `fitFaceText(typeId, lang)`。画面の外の `s = 1` の入れ物で、層ごとに `f` を大きい方から順に試し、`scrollHeight <= clientHeight`（カード名・フレーバーは `scrollWidth <= clientWidth`）になる最初の `f` で止める。結果 `{f, clipped}` を `Map`（キー `typeId|lang|書体の状態`）に入れる。4 回以内で終わる。
- 表示するかは `s` で決める（§6.1）。`f` を含めた画面上の大きさ = 設計上の大きさ × `f` × `s` が下限（名前 10 px・効果文 10 px・フレーバー 9 px）を下回る層は**作らず**、全文を拡大表示の下の欄に出す（§7.2）。`clipped` の層も、全文を下の欄に出す。
- 1 段目・2 段目は独立に測る。結果は面の属性（`data-mj-fit`・`data-mj-clipped`）に残し、自動チェック（§10）が読む。

> **実装との差（2026-12-13、#93）**: 効果文の収まりは、`scrollHeight <= clientHeight` ではなく、**`<p>`（`.mj-ft` の中の本文）の高さが、枠の高さ − 7.2 px（上下の余白 3.6 px × 2）以下か**で測る（`fitFaceText`）。上下中央にした効果文は、はみ出しが上側にも出るので、`scrollHeight` では上側のはみ出しを拾えないため。カード名・フレーバー・所属名は、これまでどおり `scrollWidth <= clientWidth`。引数は `fitFaceText(info, art)`（`typeId` と言語ではない）。キャッシュのキーは `cardNo|art|lang|書体の状態`。初期カード（国旗・乗組員・初期探査船）はフレーバーが**絵柄ごと**に違うので、`art` が要る。

#### 4.6 効果文の中のアイコンの差し込み

- 文字列の持ち方は §5.3: 本文は revision のトークンの形（`[Power]`・`[Cost]`・`[MilkyWay]`・`[OnDraw]`…。017 §7.3 の対応）で持つ。**翻訳（`_()`）の後に**、JS の `effectTextHtml` がトークンを `span` に差し替える（翻訳の前に差し込むと、翻訳の文字列にアイコンが混ざる）。
- 差し替えの規則: `[Token]` は `\[([A-Za-z]+)\]` で見つけ、トークン表（§5.4）に有るものだけ `span.mj-ti.mj-ti-<name>` にする。表に無いものは**文字のまま**残し、プレビューの検査（§10）が「未登録のトークン」として失敗にする。他の文字はすべて無害化（`escapeHtml`）してから差し替える。
- `.mj-ti` は `display: inline-block`、幅・高さ `1.1em`、左右の余白 `0.08em`（revision の `ICON`・`ICON_GAP`）、`vertical-align` は字の墨の中心にそろえる値（`-0.2em` 前後）、背景は §3.7 のシート。読み上げ用に `role="img"` と `aria-label`（`termLabels()`）。

#### 4.7 DOM の構造

面（`.mj-face`）の子として、文字の層を足す。表示する層が 1 つも無い面には**作らない**（盤面のカードの要素数を増やさない）。

```html
<div class="mj-card" role="img" aria-label="Pedal Generator. …">          <!-- 既存。bga-cards が作る -->
  <div class="mj-face" style="--mj-s:0.476; …スプライトの変数…">
    <div class="mj-ftl">                                                  <!-- 756×1056 の設計寸法。scale(var(--mj-s)) -->
      <div class="mj-ft mj-ft-name" lang="en"><span>Pedal Generator</span></div>
      <div class="mj-ft mj-ft-fx1"><p>+1 <span class="mj-ti mj-ti-power" role="img" aria-label="Power"></span> per …</p></div>
      <div class="mj-ft mj-ft-fx2"><p>…</p></div>
      <div class="mj-ft mj-ft-flavor"><span>No pain, no light.</span></div>
    </div>
  </div>
</div>
```

- `renderFaceText(faceEl, info, art)`（`Game.js`）が、§6.1 の規則で層を作り、`fitFaceText` の結果（キャッシュ）の `f` を各層の `font-size` に掛ける。効果が 1 つのカードは `fx2` を作らない。

#### 4.8 アクセシビリティ（読み上げ用の文字）

- 盤面のカードの `aria-label` を、カード名だけから **「カード名。効果の文（アイコンは用語にした文字）」**（長いときは先頭 200 文字まで）に広げる。状態（横向き・錠前）は今までどおり後ろに足す。`plainText(effectText)` はトークンを `termLabels()` の語に置き換える。
- 拡大表示（`#mj-zoom`）に `role="dialog"`、`aria-label` にカード名、閉じるときにフォーカスは動かさない（014 の方針を変えない）。拡大表示の文字の層は、読み上げの対象として残す。

#### 4.9 所属名と語の層（U-02 の確定。`layout.json` の値）

画像から外した所属名と語（§1.2）を、文字の層として足す。

| 層 | クラス | 値 | 収まり |
| --- | --- | --- | --- |
| 所属名 | `.mj-ft-aff` | 134 枚に 1 つ（151 は無い）。**位置・大きさ・字間は全カード共通**（§1.2: x 172.8、y 561.8、幅 366.6、高さ 18.6、ベースライン 580.5、25.2 px、字間 1.68 px）。全部大文字。色は所属ごと 8 組（`color`・`halo_color`。EARTH・SOLAR SYSTEM・MILKY WAY・VIRGO CLUSTER・LANIAKEA・ABYSS・AMULET・UNKNOWN）で、`FACE_LAYOUT.aff[所属]` の定数 | 1 行。幅 366.6 に入るまで縮める（0.85 → 0.7）。長い名前の字幅は書体で変わる |
| 語 | `.mj-ft-word` | 20 枚に 1 つ（10 種。§1.2）。**カードごとに違う**: `row`（段）、`center_x`・`mid_y`（字の墨の中心）、`size_px`（22.6〜31.8）。色 `#F0ECDF`。字の墨の中心を `(center_x, mid_y)` に置く（`transform: translate(-50%, -50%)` で中心ぞろえ） | 1 行。縮めない（枠が無く、アイコンの式の中の字）。下限（9 px）を下回るときは作らない |

- **縁（halo）の出し方**: 印刷は字の外側に `halo_color` の縁（太さ 5.4 px。`paint-order: stroke`）を付けて板の網点を消している。CSS では `paint-order: stroke fill; -webkit-text-stroke: 5.4px <halo_color>`、対応しないブラウザの代わりに 8 方向の `text-shadow`（半径 2.7 px）。見え方は I-26 のプレビューで印刷と重ねて確かめる（ブラウザの差は【未確認】）。文字の層は面の上に重なるので、縁の色が板と同じ色で網点を隠す。
- **語の値の渡し方**【提案】: カードごとの値（語・`row`・`center_x`・`mid_y`・`size_px`。20 枚）は、`import-revised-faces.mjs` が `layout.json` から `Material/FaceCells.php`（`typeId` → `face` と `words`。§3.3 と同じ生成物）に入れ、`CardInfoView` が `cardInfo[typeId].words` で渡す。共通の値は `FACE_LAYOUT`（JS の定数）。所属名はカードの所属から決まる（`cardInfo.symbols`）ので、カードごとの値を渡さない。語を訳す文字列は §5.1 の用語（`R≧2` は `R≧2` のキーで引く）。
- 出る幅の境【計算】: 9 px の下限で、所属名は面の幅 270 px 以上、語は `size_px` により 214 px（31.8 px）〜301 px（22.6 px）以上。**盤面のカード（55〜120 px）には作らない**（§6.1。U-08 が (a) のとき）。盤面では、所属は所属アイコンの並びで分かり、語の意味は効果アイコンの式と拡大表示の効果文で分かる。（→ §6.1b で変更。2026-12-14）
- DOM は `.mj-ftl` の中に `<div class="mj-ft mj-ft-aff"><span>Milky Way</span></div>`、`<div class="mj-ft mj-ft-word" style="--x:277.9px;--y:863.6px;font-size:31.51px"><span>FIRST</span></div>` の形。
- ギリシャ文字（Σ・Δ）と数字・不等号・N・x2 は画像に残り、この層には出ない。CREW & DUAL を将来取り込むときは、語（翻訳して重ねる）と記号（残す）を区別する決まりに従う（エッジケース）。

> **実装との差（2026-12-13、#93）**: 所属名は、**所属（シンボル）が 1 つのカードだけ**に出す（`faceTexts`: `info.symbols.length === 1`）。2 つ以上持つカードは所属名の層を作らない。所属名と語（`FIRST`・`LAST`・`R≧2` など）の翻訳は、`cardInfo` ではなく JS の `_()` で持つ（`faceAffLabels()`・`faceWordLabels()`）。

### 5. 翻訳

#### 5.1 翻訳する文字列と数【実測】

`revision: data/en/cards.csv`・`data/en/flavor.csv` の STANDARD の分。

| 種類 | 数 | 備考 |
| --- | --- | --- |
| カード名 | 58 | 初期カードは 1 種ずつ（Flag・Crew・Starter Ship）。お守りは `… Charm` |
| 効果文 | 59 | 1 段の文として数える（2 段のカードは 2 つ）。最長 107 文字。トークンを含む（STANDARD で 15 種。ABYSS で 14 種。重なりを除いて 17 種） |
| フレーバー | 79 | 初期カードは絵柄ごとに 1 つ（国旗 6・乗組員 12・初期探査船 6）。最長 61 文字 |
| 所属名 | 7（ABYSS で +1） | カードに出る英名（`layout.json` の `aff_names.s`）: Earth・Solar System・Milky Way・Virgo Cluster・Laniakea・Unknown・Amulet（STANDARD）。Abyss が ABYSS で足される。短い形は無い。**用語として 1 か所に持つ**（カードごとには持たない）。`terms.csv` の所属の語と同じ |
| 語 | 8（ABYSS で +2。計 10） | STANDARD: FIRST・LAST・MIN・R≧2・ONLY・WAIT・MUST・COPY。ABYSS で ANY・MAX が足される。**用語として 1 か所に持つ**。`R≧2` の R は Round の略で、訳すときは「ラウンド 2 以降」の意味を保つ（`≧2` の記号は訳さない）。画像に残る不等号（`≦4` など）・N・x2 は翻訳しない |
| 計 | **211**（名前 58 + 効果文 59 + フレーバー 79 + 所属名 7 + 語 8） | ABYSS（5C）は名前 56・効果文 66・フレーバー約 56・所属名 1（Abyss）・語 2（ANY・MAX） |

UI の文字列（`Game.js` の `_()` が約 150 個、PHP の状態説明・ログ）は別（§8）。

#### 5.2 持つ場所

| 案 | 内容 | 長所 | 短所 |
| --- | --- | --- | --- |
| **A（推奨）PHP の `CardTexts.php`** | 今までどおり。`clienttranslate()` で包み、`CardInfoView::build` が `_()` で訳して `gamedatas.cardInfo` で渡す | 既存の仕組み（009 §6）。サーバーが効果の定義と同じ場所で持てる。トークンの検査を PHP のテストでできる | `getAllDatas` の値を PHP の `_()` で訳す動きが Studio で期待どおりか【未確認】。全カードの訳が 1 回の通信に入る（196 個で約 12 KB） |
| B. JS（`Game.js` の `_()`） | 文字列を JS の定数にし、クライアントで `_()` する | 【確認】Translations が定数の `_()` を自動で拾う。通信が小さい | `Game.js` が約 3,400 行から更に長くなる。サーバー（ログ・AI）が文を使えない。カード定義との対応を JS で持つ |

【提案】**A を続ける**。ただし I-26 の最初に、Studio で `&dummyTranslations` を付けて、`cardInfo` の文字列が «» で包まれて出る（= 翻訳の対象になっている）ことを確かめる（【確認】Translations の方法）。出ないときは B に切り替える（切り替えの影響は `CardInfoView` と `Game.js` の読み出しだけ）。

#### 5.3 文字列の形

- `CardTexts.php` を、カードごと（018 の `CardKey`。`typeId`）に次の形にする。**フレーバーを足す**。

```php
CardKey::PedalGenerator->value => [          // 018 §3-3 の生成物。typeId でも引ける
    'name' => clienttranslate('Pedal Generator'),
    'effects' => [
        ['trigger' => 'power_change', 'text' => clienttranslate('+1 [Power] per [Earth] in your rig (max 3 [Power]).')],
        ['trigger' => 'fame_change', 'text' => clienttranslate('+1 [Fame] per 2 [Earth] you own.')],
    ],
    'flavor' => clienttranslate('No pain, no light.'),
],
// 初期カードの絵柄違いのフレーバーは 'flavors' => [clienttranslate('…'), …]（art − 1 の添字）
```

- 効果文は**トークン付きの 1 つの文字列**（`[Power]` などは revision の英語のトークンのまま）。文を分割・連結しない（【確認】Translations）。トークンは翻訳者が変えてはいけない（翻訳ツールのコメントに書く。コメントの書式は【未確認】）。
- `trigger`・優先度は、**018 のカード定義が持つ**値（017 §3.4・§3.5）を `CardInfoView` が足す。`CardTexts.php` の `timings`（初版の効果タイミング）は廃止。
- 初版のトークン `{power}`（波括弧）は廃止し、`[Power]` に統一する（revision の英文・`icon_tokens.csv` と同じ形。取り込みが機械的に写せる）。
- `CardInfoView` が返す `cardInfo[typeId]`: `name`（訳済み）、`printedId`（表示用）、`face`（§3.3）、`cost`・`power`・`fame`・`symbols`、`effects[{ trigger, priority, text }]`（`text` は訳済み・トークン付き）、`flavor`（訳済み。初期カードは配列）。

#### 5.4 トークンの表

017 §7.3 の対応を、JS の定数 `FACE_TOKENS`（トークン名 → アイコン名・用語キー）にする。STANDARD の 18 個と、トークンの外のアイコン（発動条件）。

| トークン | アイコン（`svg` 列） | 用語（§8） |
| --- | --- | --- |
| `[Power]`・`[Cost]`・`[Fame]` | `stat-power`・`stat-cost`・`stat-fame` | Power・Cost・Fame |
| `[Earth]`・`[Solar]`・`[MilkyWay]`・`[Virgo]`・`[Laniakea]`・`[Unknown]`・`[Amulet]` | `aff-0-earth`・`aff-1-solar`・`aff-2-milkyway`・`aff-3-virgo`・`aff-4-laniakea`・`aff-6-unknown`・`aff-A-amulet` | Earth・Solar System・Milky Way・Virgo Cluster・Laniakea・Unknown・Amulet |
| `[Flag]`・`[Crew]` | `sub-flag`・`sub-crew` | Flag・Crew |
| `[OnDraw]`・`[PowerChange]`・`[FameChange]`・`[Exploring]`・`[ExploreStart]` | `trig-draw`・`trig-power-change`・`trig-fame-change`・`trig-exploring`・`trig-explore-start` | On Draw・Power Change・Fame Change・Exploring・Explore Start |
| 5C: `[Abyss]`・`[OnGain]`・`[OnBanish]`・`[OnDock]`・`[OnReturn]`・`[ReturnDock]`・`[Docked]`・`[Ship]` | `aff-5-abyss`・`trig-gain`・`trig-exclude`・`trig-maintain`・`trig-return`・`trig-return-maintain`・`trig-maintaining`・`sub-ship` | 5C で決める |

`FACE_TOKENS` の値は `icon_tokens.csv` から生成する（`gen-icon-css.mjs` が出す。§3.7）。

#### 5.5 日本語訳を入れる手順

- 【確認】Translations: "Once your game enters Beta, the BGA player community will ... translate it into dozens of languages ..."。翻訳は、ゲームが Beta に入った後に、BGA の翻訳ツールで利用者が行う。開発者が翻訳を自分で入れる方法は書かれていない（"not stated"）。**5A の後は、初版の画像に焼き込まれていた日本語が無くなり、Beta まで画面は英語だけになる**（§7.2 で和名の併記もやめる案なので、日本語は一切出ない）。**Alpha の間は英語だけでよい（U-20 確定。2026-12-12）**。開発者は文脈のコメントを足せる。つまり、**Alpha の間は日本語訳は画面に出ない**（`&lang=ja` や `&dummyTranslations` で確かめる範囲）。Alpha の間も、英語で遊べればよい（015 §3.2 の BGA の回答）。
- 【未確認】開発者が日本語訳を一括で入れる方法（翻訳ツールの取り込み・翻訳ファイル）が公式ドキュメントにあるか。Translations のページには書かれていなかった。作者が BGA に確認する（U-18）。
- 【提案】Beta のときに作者（日本語の翻訳者）が使えるよう、**和文の一覧を作って渡せる形にする**。`scripts/export-translation-list.mjs`（I-27 に含める）が、revision の和文から、英文と対にした CSV `docs/publishing/card-text-ja.csv`（列: `key, kind, en, ja`）を出す。
  - 対にする規則: カード名は `cards_v2.csv` の `name`（和）と `data/en/cards.csv` の `name`（英）を、印刷の ID で結ぶ。効果文は `e1`・`e2` を同じ段の順で。フレーバーは `data/flavor.csv` と `data/en/flavor.csv` を key で結ぶ。
  - 和文のトークン（`[探査力]`）は、`icon_tokens.csv` の `token` 列と `en` 列で英語のトークン（`[Power]`）に直して出す（和訳の文にも英語のトークンを残す。翻訳ツールに貼れば、そのまま使える形）。
  - 一覧は revision の再取り込みで作り直す。CI では検査しない（revision が読めない）。
- 日本語の読み上げ・表示を、Studio の `&lang=ja` で確かめる手順は、Beta の前の作者の確認項目（§10.3）。

### 6. カードの大きさと、何を出すか

「何を表示するか」は、面の幅から決まる**規則**（§6.1）で、固定の段階を持たない。数字とアイコンが読めない盤面の補い（§6.2）は、UxGuide C.1・C.4 に関わるので U-01 と合わせて決める。

#### 6.1 文字の層を出す規則

- 面の幅を `c`、`s = c / 756`（§4.2）とする。層の画面上の大きさ = 設計上の字の大きさ × `f`（§4.5）× `s`。**この大きさが下限（名前 10 px・効果文 10 px・フレーバー 9 px）以上の層だけ作る**。作らない層の全文は、拡大表示の下の欄に出す（§7.2）。
- 下限は、UxGuide C.1 の "text must be readable on a small phone screen" を、BGA の目安が無いので【提案】の値で置いたもの（U-12）。定数は `Game.js` の 1 か所（`FACE_TEXT_MIN`）。
- `f = 1`（既定の大きさ）のときの値【計算】。

| 面の幅 | `s` | 名前（48.7 設計 px） | 効果文（33.9） | フレーバー（25.4） | 出る層 | 該当 |
| --- | --- | --- | --- | --- | --- | --- |
| 55 px | 0.073 | 3.5 px | 2.5 px | 1.8 px | なし | モバイルの盤面（実測） |
| 120 px | 0.159 | 7.7 px | 5.4 px | 4.0 px | なし | PC の盤面（最大） |
| 155 px | 0.205 | 10.0 px | 6.9 px | 5.2 px | 名前 | — |
| 223 px | 0.295 | 14.4 px | 10.0 px | 7.5 px | 名前・効果文 | — |
| 268 px | 0.354 | 17.3 px | 12.0 px | 9.0 px | 名前・効果文・フレーバー | — |
| 360 px | 0.476 | 23.2 px | 16.1 px | 12.1 px | すべて | 拡大表示の通常の幅 |

- 所属名・語の層（§4.9）は、所属名が 270 px 以上、語が 214〜301 px 以上で出る【計算】。
- `f < 1` の言語では、同じ層を出す幅が上がる（例: 効果文 `f = 0.76` は 293 px 以上）。
- **盤面のカード（55〜120 px）には、どの層も成立しない**。盤面の名前・効果は、拡大表示（ホバー 400 ms・長押し 500 ms。014）で読む。盤面にも重ねる案は U-08。`BOARD_TEXT`（盤面に層を作るか）1 つで切り替えられる。（→ §6.1b で変更。2026-12-14） （→ 023 §5 で変更。2026-12-14）

#### 6.1b. 盤面のカードにも文字を重ねる（2026-12-14 に変更） （→ 023 §5 で変更。2026-12-14）

- 盤面のカード（すべての大きさ）にも、拡大表示と同じ文字の層（名前・効果文・フレーバー・所属・語）を、面の幅に合わせて縮めて重ねる。拡大表示の「画面上の字の大きさの下限を下回る層は作らない」という規則は、盤面のカードには当てはめない（全部の層を作る）。
- 盤面の文字は、小さい面では読めない大きさになる（幅 120 px で名前が約 7.7 px、スマートフォンの幅 55 px 前後では約 3.5 px）。**読むのは、いままでどおり拡大表示**（効果文が 16 px 前後）と、盤面の数字のチップ（U-01）。盤面の文字は、カードがどれかを見分ける手がかりと、印刷のカードと同じ見た目のため。
- **このタスクの規則（U-08 の (b)・U-23 の「全部の層を重ねる」）は、[023](023-pc-readable-layout.md) §5 の盤面用カードの面で置き換わる**（2026-12-14）。盤面のカードの表は、印刷の面のスプライトと文字の層をやめて、盤面用の面を HTML で組む。盤面では、発動条件と効果のアイコン・探査力・名声だけを出し、効果文・フレーバー・所属の名前は出さない。それらは拡大表示（この節の規則。印刷の面のまま）で読む。
- 盤面のカードの効果が読める大きさになるのは、023 の広い配置（カード幅 110〜220 px。探査場が 1 画面に入る最大）と、§5 の盤面用の面による。
- 理由: (a) では銘板と効果文の枠が空に見え、文字が抜けたように見える（作者の指摘）。BGA の Images のページ（<https://doc.studio.boardgamearena.com/framework-documentation/front-end/game-art/>）の「Text on game art」は、文字のない画像を使い、翻訳できる文字を重ねるのが最良、と書いている。
- 残る懸念: §12 の審査の指摘「カードの文字が小さい。過度な拡大なしで読めること」は、盤面の文字が小さいままなので、この変更では解消しない（(a) でも、読むのに拡大表示が要る点は同じだった）。BGA の UX/UI の指針（<https://doc.studio.boardgamearena.com/framework-documentation/guidelines/>）の文言を添える。
  - C.1: "text must be readable on a small phone screen"
  - C.4: "Do not rely on zoom for legibility"
  - A.5: 既定の表示で、ズームなしに遊べること

#### 6.2 盤面の数字とアイコンは読めるか【実測】【提案】 （→ 023 §5 で変更。2026-12-14）

UxGuide C.4: "Do not rely on zoom for legibility — all core components must be readable and usable at 100% scale."。C.1: "text must be readable on a small phone screen."。019 の拡大表示は B.1 のツールチップ（情報を足す）で、C.4 の言う zoom に頼る形ではないが、**盤面で読めない部品を拡大表示に頼らせてよいわけではない**。

- 【実測】`123.png`（756×1056）の探査力「2」の数字は、幅 20 px・高さ 27 px。カードの幅に比例して、盤面では次の大きさになる。

| カード幅 | 数字の高さ | 左上の数字の列の幅（約 145 px の 0.19 倍） |
| --- | --- | --- |
| 55 px（モバイル 4 人） | 2.0 px | 10 px |
| 61 px | 2.2 px | 12 px |
| 100 px | 3.6 px | 19 px |
| 120 px（PC の最大） | 4.3 px | 23 px |

- **コスト・探査力・名声の数字は、どの盤面の幅でも読めない**（C.1・C.4 に反しうる）。所属アイコンや発動条件のアイコンも同じ比で小さい（アイコンは形で見分けるので、数字よりは読める。実物で【未確認】）。拡大表示でしか数字が読めないのは、審査で指摘されうる。
- 【提案】補い: **数字のチップ**（HTML。言語に依らない数字で、翻訳する文字ではない）を、盤面の表向きのカードの左上の列に重ねる。探査力と名声（U-15）。字は 11 px 以上の太字、チップは約 16×16 px で、列の幅（10〜23 px）より大きいときは絵の上に少しはみ出す。値は画像と同じ（効果で変わったら、変わった値。§9.1）。コストは、探査場の行の札と山札の見出しに出ているので、チップにしない。 （→ 023 §5 で変更。2026-12-14）
- この補いは、§9.1 の準備場の積み（古いカードの数字が隠れる問題）と**同じ仕組み**で解ける。U-01 で一緒に決める。チップの要素数は、表向きの盤面のカード × 2（探査場 18 + 準備場・獲得カードなど）。

> **実装の結果（2026-12-13、#97）**: 数字のチップは、探査力（左・灰）と名声（右・金）の 2 つ。**11 px の太字・約 16 px**（`min-width` 16 px・高さ 16 px）。印字の値から効果で変わった値のチップは、**白い輪（`box-shadow`）と下線**で示す（`data-mj-changed`。色だけに頼らない）。横向きのカード・付加カード・裏向きのカードには出さない。獲得したカードの重なり（14 px ずつずらす）は、**いちばん上のカードのチップだけ**を出す。幅 55 px で、名声のチップを探査力の下へ押し下げる（アイコンの間隔が 16 px 未満のため）。 （→ 023 §5 で変更。2026-12-14）

### 7. 拡大表示・ツールチップの見直し

014 §2・§3 の実装（I-20）を前提に、変えるところだけを決める。**変えないもの**: 開く条件（ホバー 400 ms・長押し 500 ms）、位置の決め方（014 §2.1）、タッチの操作（014 §2.3。閉じるタップを下に通さない・長押しの指を離したときの click・選べるカードの単発タップは選ぶだけ・`pointer-events`）、ツールチップの `title` を使わない規則（014 §3）。

#### 7.1 寸法（014 §2.2 の置き換え）

英文の欄が小さくなるので、拡大表示の寸法は**画像の幅 `zw` を先に決める**。

- `zw = min(360, viewWidth × 0.9, (available − 下の欄の高さ) / 1.3975)`。下の欄（§7.2）の高さは、測って（014 の方法）決める。
- 縦並び（画像の下に欄）だけにする。**横並び（`data-mj-zoom-layout="side"`）は廃止**。下の欄が小さいので、横に並べる必要が無い。1280×480 のような低い画面では `zw` が小さくなる（約 250 px）が、§6.1 の規則で名前・効果文は出る。層が下限を下回る幅（`zw` < 155 など）では、その層を作らず、下の欄に全文を出す（§7.2）。`--mj-s` = `zw` ÷ 756 を拡大表示の面に渡す。
- 画像は zoom のスプライト（400×559 のセル）を使う。読み込み前は base のセルで代用（既存）。

> **実装との差（2026-12-13、#93）**: 拡大表示の画像の幅に**下限 140 px** を足した（`ZOOM_MIN_IMAGE_WIDTH`）。低い画面で下の欄が高いときも、画像は 140 px までしか縮めない。それでも入らなければ、下の欄をスクロールさせる。

#### 7.2 「英文の欄」の扱い

014 §2.2 の英文の欄（`#mj-zoom-text`）は、名前・数字・シンボル・タイミング・効果文を全部出していた。文字を重ねると、名前・効果文・フレーバーが二重になる（014 §3 の B.1: 同じ情報を同じ形で 2 度出さない）。

**下の欄は次の場合だけ、次のものを出す**（【提案】）。

| 内容 | 出す条件 |
| --- | --- |
| 効果の凡例（段ごとに 1 行: 発動条件のアイコン＋名前、優先度。例 `[OnDraw] On Draw · Priority 2`）。画像の発動条件アイコンと優先度の点は、文字で意味を教えないと分からない | **常に**。発動条件の名前・優先度は画像にも文字にも出ない情報（アイコンと点だけ） |
| 状態の説明の行（錠前・横向き・付加カード。014 §3 の `zoomStateHtml`） | 状態があるとき |
| 「Tap the card to select it」（タッチで、選べるカードのとき） | 今までどおり |
| 省かれた文字（効果文の全文。名前。フレーバー） | §6.1 の規則で層を作らないとき、または `clipped` の層があるとき。省かれた層の全文だけを出す |

- 名前（英名・和名の併記）、コスト・探査力・名声の行、所属のアイコン行は**やめる**（画像にある。014 の `getCardTooltipHtml` の `mj-tip-head`・`mj-tip-stats`・`mj-tip-symbols` を削除）。和名の併記（`mj-tip-ja`）は、翻訳できない日本語を埋め込む形で C.1・翻訳の決まりに反する恐れがあるので**廃止**する。ただし Beta まで日本語が一切出なくなる（§5.5）。Beta まで日本語の補助を残す案は採らない（U-20 確定: Beta まで英語だけ）。
- 下の欄の高さは、凡例の行（1〜2 行）+ 状態の行 = 多くのカードで 40〜80 px【提案。実装で測る】。014 の 218 px から大きく減る。

#### 7.3 ツールチップ（盤面のカード以外）

- **盤面のカードの「ツールチップ」は拡大表示**（ホバー・長押し）で、PC でもモバイルでも、マウスでもタッチでも全文にたどり着ける（015 §3.2 の BGA の回答 2）。これを変えない。
- フレーバーが `data-mj-clipped` で省かれた場合の全文は、下の欄に出す（§7.2）。
- パネルの数値・同点処理の内訳・錠前・横向きの斜線（014 §3）は変えない。用語の語だけ §8 に従って変える。

#### 7.4 タッチ操作を保つこと

014 §2.3 のうち、次を**自動チェック（§10）で保つ**。(a) 閉じるタップを下に通さない。(b) 長押しの指を離しても閉じない。(c) 選べるカードの単発タップは拡大せずに選ぶ。(d) 拡大表示の中の下の欄がスクロールできる（高さが足りないとき）。(e) 文字の層が `pointer-events: none` で、拡大表示のタップの判定を変えない（重ねた文字がクリックを奪わない）。

### 8. 英語の用語を改訂版に合わせる（I-27）

015 No.15（確定）: 英語の用語は、改訂版の `data/en/terms.csv` に合わせる（「案」の語は暫定で入れ、変わったら直す）。UI・ログ・ツールチップ・状態の説明・カード文を揃える（017 U-15）。

#### 8.1 変更の一覧

【実測】`Game.js` の `_()`、`termLabels`・`timingLabels`、PHP の `clienttranslate()`（`States/*.php`・`Flow/*.php`）、`CardTexts.php` を検索した。「いま」は現行の英語。「改訂版」は `terms.csv`（status）。

| 概念 | いま | 改訂版（status） | 変わる主な場所 |
| --- | --- | --- | --- |
| 準備場 | prep area / Prepared cards | rig（決定） | 状態の説明（`PrepChoice`・`AmuletExcludeChoice` ほか）、パネルの「Prepared cards」→「Rig size」（準備枚数は rig size。決定）、aria-label |
| 除外 | exclude / Remove … from the game | banish（決定） | `Game.js` の除外の状態（`Exclude the selected card`・`Do not exclude`・`may exclude up to 2 cards`）、PHP の状態（`DeckExcludeChoice` など）、ログ（`CardRemoval`）。除外場の語は the void（決定） |
| 獲得 | acquire / When Acquired | gain（決定）/ On Gain（決定） | `Acquire the selected card for free`・`choose a card to acquire for free`、PHP（`FreeAcquireChoice`・`AcquirePhase`）、ログ、`timingLabels` |
| 探査列・探査山札 | exploration rows・the row / exploration pile | the row（決定）/ supply pile（決定） | `Exploration pile: cost …`、`Wide-Area Radar: add the top card of the … pile to the row`、aria-label |
| 探査場 | Exploration field | space（案） | `aria-label="Exploration field"`。カード文には出ない語。【提案】案の語なので、見出しは「Explore」系の既存を残してもよい（U-13） |
| 探査力・コスト・名声・出力 | Exploration power / Exploration cost / exploration output / explore output | Power / Cost / Fame / Output（決定） | `termLabels`・`Current exploration output`・`Exploration output`・状態の「explore output: ${output}」 |
| 山札 | deck / My draw pile | deck（決定） | 「My draw pile」→「My deck」（一覧のラベル）。デッキ（自分のカード全体）は your cards |
| ドロー時 | When Drawn | On Draw（決定） | `timingLabels` |
| 探査力変動 | Exploration Power Change | Power Change（決定） | `timingLabels` |
| 探査中 | While Exploring / On Exploring | Exploring（決定） | `timingLabels`（`ON_EXPLORE` と `DURING_EXPLORE` は 016 で「探査中」にまとまる。018 の発動条件のキーに従う） |
| 探査開始時 | （なし） | Explore Start（決定） | 新規 |
| 獲得時 | When Acquired | On Gain（決定） | `timingLabels` |
| お守り | Charm / {charm} | Amulet（決定）。カード名は … Charm | `termLabels` の `charm`、`Charm` の見出し（`mj-charm` の aria-label）。カード名の「Safe Voyage Charm」「Ward Charm」はそのまま |
| Unknown | Unknown Region | Unknown（決定） | `termLabels`、aria-label、最終ラウンドの文（`This is the last round: the Unknown Region has been reached`）、同点処理（`Tie-breakers, in order: Unknown Region, …`）。ゲームの説明（`docs/publishing/game-description.md`）も |
| 準備失敗 | turned sideways / Sideways | bust（決定） | `Sideways: power and effects are ignored` → 「Bust: its Power and effects are ignored」。レーザー照準器の錠前の文は変えない（Laser Sight の名前は同じ） |
| 準備終了した人 | Preparation finished / Stopped | stopped（決定） | パネルの「Preparation finished」→「Stopped」 |
| 探査手番 | Exploration turn order / exploration turn | turn（決定）。go first / go last | パネルの `turn`、カード文 |
| 準備（動詞） | prepare / prepared | prep（決定） | 状態の説明・ログ（`prepare as many cards` など。補充は Refill、引き直しは redraw） |
| 国旗・乗組員・初期探査船 | Flag・Crew・Starter Ship | Flag・Crew・Ship（決定）。カード名は Starter Ship | 変更なし |
| 追加の新語 | — | Refill・redraw・search for・swap・banish・dock | 018 のログ・状態の文で使う |
| カード名（UI の文の中） | `Wide-Area Radar`・`Local Map`・`Laser Sight` を文字で書いた文 | 改訂版でも同名（113・115・108） | **文字で書かず、`${card}` を引数にして `cardInfo` の名前を入れる**（名前が変わった 22 枚。017 §7.1 のように、名前は付け替えがありうる）【提案】 |

- 改訂版でカード名が変わるもの（017 §7.1。22 枚）は `CardTexts.php` を全面書き換えで直る。UI の文に出ている名前（上の 3 枚）は同名なので、今回は変わらない。
- 実装の順: 用語の置き換えは、**カード定義・状態・ログを書き換える 018 の I-22〜I-24 と、同じファイルを触る**。衝突を避けるため、I-27 は I-22〜I-24 の後に行う（§13）。

#### 8.2 用語の表を一か所にまとめる

`Game.js` の `termLabels()`・`timingLabels()` と、PHP の用語を、`docs/publishing/terms.md`（新規。`terms.csv` の決定・案の別と、BGA での採用の可否）に**1 つの表**にまとめる（【提案】）。実装者は、この表を正として直す。

### 9. 5A で増える・変わる UI

013・014 の原則（中央寄せと最大幅、空の領域を作らない、浮いた操作部を置かない、入れ子のスクロールを作らない、`title` 属性を使わない、押せる要素は 32 px 以上、タッチで全部できる、操作はステータスバーと部品の強調で伝える）に照らして決める。

#### 9.1 準備場の積み方の再検討（最重要）【計算】【提案】 （→ 023 §5 で変更。2026-12-14）

**問題**【計算】: 準備場は縦に重ね、新しいカードを最上段・最前面にし、古いカードは `--mj-prep-step` = 0.58 ずつ下げて**下 58 %** を見せる（009 §8.2、`minimumjourney.css`。作者指示 2026-10-19）。初版は探査力・名声・シンボルが下半分にあった。**改訂版は、コスト・探査力・名声の縦列（y = 30〜455 px / 1056。上から約 3〜43 %）が上半分にある**ので、古いカードでは数字が新しいカードに隠れる。下 58 % に見えるのは、絵の下端・所属・効果の段・フレーバーだけ。

**一次情報**: revision の説明書の文章案（`revision: ideas/rulebook/05-text-abyss-blur.md`。準備フェイズの図は `ideas/rulebook/img/03-prep-stack-r3.png`。見た）は、作者の推奨する重ね方として「ドローしたカードは、前のカードの**右上に重ねるのがおすすめです**。前のカードの絵が隠れ、左の数字の列（[コスト]・[探査力]・[名声]）と、所属から下（効果）が見えます。」と書く。図は 4 枚を**右へ 15.5 mm・上へ 48.3 mm ずつ**ずらす（4 枚で 110×233 mm。5 枚 125×281 mm、6 枚 140×330 mm）。756×1056 では dx = 186 px（カード幅の 0.246 倍）、dy = 580 px（カードの高さの 0.549 倍）。数字の列は x = 30〜175 px、所属は y ≈ 470 px から。

**P4 の占める幅**【計算】（`c` = カード幅、n = 準備場の枚数。プレイヤーの列の内側の幅 = 1.5c + 6 px。013・014 §5。046 の組は 1.5c で、P4 では更にその分が足される）。

| カード幅 | 列の内側の幅 | n=3 | n=4 | n=5 | n=6 | n=8 |
| --- | --- | --- | --- | --- | --- | --- |
| 55 px | 88 px | 82 px（収まる） | 96（+7） | 109（+21） | 123（+34） | 150（+61） |
| 61 px | 98 px | 91（収まる） | 106（+9） | 121（+24） | 136（+39） | 166（+69） |
| 100 px | 156 px | 149（収まる） | 174（+18） | 198（+42） | 223（+67） | 272（+116） |
| 120 px | 186 px | 179（収まる） | 209（+23） | 238（+52） | 268（+82） | 327（+141） |

高さ【計算】は、現行の 0.58 とほぼ同じ（120 px で n = 3 / 5 / 8: 現行 362 / 556 / 848 px、P4 352 / 536 / 812 px）。つまり **P4 は 4 枚以上で、列の幅 1.5c に収まらない**（014 §5 の「準備場に横スクロールを作らない」に反する）。収めるには列を広げる（n = 5 で 1.98c）が、全員の列が広がってカードが小さくなる（4 人・1280 幅で約 25 % 減【計算】）。ずらす量を数字の列の幅（0.23c）まで詰めても、n = 4 で 1.69c。 （→ 023 §5 で変更。2026-12-14）

| 案 | 内容 | 長所 | 短所 |
| --- | --- | --- | --- |
| P1 | 積み方は現行のまま（新しいカードが最上段・最前面、古いカードは下 58 %）。**古いカードの見える帯の左上に、探査力・名声のチップ**（§6.2 と同じ部品）を重ねる。効果で変わった値も出せる | 作者の指示を保つ。何枚でも 1 列に収まる（現行と同じ高さ）。盤面の数字が読めない問題（§6.2）と同じ仕組みで解ける | 数字が画像と二重（新しいカードは画像のまま） （→ 023 §5 で変更。2026-12-14） |
| P2 | 新しいカードを最下段にし、古いカードの上 45 % を見せる | 数字が画像のまま見える | 作者の指示を変える。古いカードの効果が見えない |
| P3 | 横に重ね、各カードの左 25 % を見せる | 数字が見える | 横幅が増え、狭い画面で入らない |
| P4 | 説明書どおり、右上にずらして重ねる | 作者自身の推奨の見た目。数字が画像のまま読める | 4 枚以上で幅 1.5c に収まらない（上の表）。盤面で数字が読めない問題（§6.2）は残る |

【提案】**P1 を推す**（推しを変えない）。理由: P4 は 4 枚以上で幅に収まらず、準備場は 4 枚以上になるのがふつう。P4 は、列を広げてよい（カードが小さくなる）なら選べる。P1 のチップは、盤面全体の数字の読みやすさ（§6.2）にも効く。P4 を選ぶときも、チップは値が変わったとき・幅が狭いときの補いに回せる。決めるのは作者（U-01）。

**確かめること**（I-26 の最初）: 届いた文字なしの画像で、準備場の 3〜5 枚の積みを撮り、見える帯に何が出るかを確認する。この問題はエンジンでなく画像の配置の問題なので、019 の受け入れ条件に入れる。

> **実装の結果（2026-12-13、#97）**: 準備場の積みは **P1 で実装した**（新しいカードが最上段・最前面。古いカードは下 58 %）。古いカードのチップは、**見える帯（上 42 % の下）の左上**に横に 2 つ並べる（探査力は左端 3 px、名声は 23 px）。付加カードを持つ本体が古いカードになったとき（幅 55 px では付加カードが右半分を覆う）は、名声のチップを探査力の下へ**縦に並べる**。チップの値は、18 §11-3 の `rigCards`（準備場の枚数を載せる全ての `countersUpdate` に載る）を受け取って更新する。 （→ 023 §5 で変更。2026-12-14）

#### 9.2 探査列の詰め方の向き（016 No.21）

作者回答（2026-12-12）: **「右に詰めて足す」**（人数によらず。016 §7）。いまの BGA 版（I-19。`rowCompacted` が左に詰める）を逆にする。018 §8-3 の最終形に合わせる。

- 018 の形: スロット番号は `card_order` のまま。**探査山札からいちばん遠い端を 0**、探査山札に近いほど大きい。ラウンド中は穴を許す（いまと同じ）。帰還の詰めは 0 の側へ（`rowCompacted` は動いたカードの `id`・`slot`。形は変わらない）。補充は空いている小さい番号から（`rowRefilled`: `cost`・`count`・`cards[{slot, card}]`）。113 が足すカードは「最大のスロット番号 + 1」（探査山札の隣。`rowCardAdded`）。列が規定枚数より伸びるときは探査山札の側に伸びる。負のスロットは無い。
- **UI の変更は、スロットと画面の位置の対応の反転と、アニメーションが中心**。探査山札が左にあるので、スロット s は「**探査山札から遠い端（右）から数えて s 番目**」に描く。`SlotStock` のスロットの id は 0 以上のまま（スロット 0 が画面の右端）。DOM の並びか CSS（`flex-direction: row-reverse` 相当）で反転する。いまの `rowCompacted` の処理（左へ詰める）を、右へ詰める動きに変える。
- 定数 `ROW_COMPACT_DIRECTION` は「**スロット 0 が画面のどちらの端か**」（`'far-right'`）を表す定数に読み替える。逆向きに戻せる形にする。
- アニメーション【提案】: (1) 残ったカードが右へ滑る 250 ms、(2) 補充のカードが探査山札から出て、探査山札の側の空きに入る 300 ms ずつ、順に。「いちばん右」を取る AI（016・020）の選び方と、画面の右端で一致する。
- 【未確認】016 No.21 の向きが、探査山札を左に置く画面と一致するか。fixture `4p-row-compact` を撮って作者に確認してもらう（U-16）。
- `prefers-reduced-motion`・BGA のアニメーションのオフ（`bgaAnimationsActive()`）のときは、動かさず直接置く（既存の方針）。

> **実装の結果（2026-12-13、#97）**: 定数は `ROW_SLOT0_EDGE`（`'far'` = スロット 0 が探査山札から遠い端、`'near'` = 初版の向き）。本文の `ROW_COMPACT_DIRECTION`（`'far-right'`）は、この名前と値になった。**DOM のスロットの順は 0 からのまま**で、CSS の `flex-direction: row-reverse`（`.mj-board[data-mj-row0="far"] .mj-row-slots`）で反転して、0 を遠い端（右）に置く。`'near'` に戻すには定数を変えるだけ（`src/minimumjourney.css` のコメント）。

#### 9.3 除外場（017 U-17）

- 除外（banish）されたカードを置く、**全員が見られる共通の場**。STANDARD でも 107・115・155・158 が使う。017 U-17 の暫定案「STANDARD でも出す」（置き場を出す）を、013 §5.2（中身がないものは場所を取らない）と合わせて次のように読む【提案】。
  - **状態（データ）は持つ**（STANDARD でも除外場にカードが入る。018）。
  - **画面には、1 枚以上あるときだけ出す**。0 枚の枠は出さない（013 §5.2・§5.3 の「空の領域を作らない」）。U-17 の「置き場を出す」を「空でも常に出す」と読むなら、U-04 で決める。
- 置き場所: 探査場のいちばん上の行（Unknown の行。`.mj-unknown-wrap`）の**右の空き**。この行は Unknown 1 枚だけで、右が空いている（013 §3）。ここに、**探査山札と同じ形の小さな積み**（裏向きの山の大きさ 0.5 倍の規則に合わせる。013 §5.3）で出し、見出し「The void」と枚数のバッジを付ける。**表向きで、いちばん上のカードを見せる**。
- 操作: 押せる（32 px 以上）。押すと、除外されたカードの一覧（山札の一覧 `.mj-pile-modal` と同じ部品。表向き、除外した順、除外した人の名前を添える）を開く。一覧のカードも拡大表示できる。**入れ子のスクロールは作らない**（一覧は 014 の山札の一覧と同じ 1 つのスクロール）。
- 狭い配置（モバイル）では、Unknown の行の右が足りなければ、行の下に折り返す（空の領域を作らない）。
- データ・通知: 018 §8-3・§11-3 に従う。`Zone::Void`、`getAllDatas.void`（`[{ id, cardNo, art, by }]`。除外した順。`by` は除外した人）、通知は N20 `cardsRemoved` の `to = 'void'`（新しい通知は作らない）。除外されたカードは公開情報。

> **実装の結果（2026-12-13、#97）**: 除外場へカードが飛ぶアニメーションは**無い**。除外されたカードは、元の場所でフェードアウトして消え（`removeCard` の `fadeOut`）、除外場の積みの枚数と一覧（`renderVoid`）が更新される。除外場は 1 枚以上あるときだけ出す（`#mj-void-wrap`）。

#### 9.4 お守りの名前と面

- UI の語を Charm → Amulet に（§8）。カード名（Safe Voyage Charm・Ward Charm）は変えない。
- お守りの面（航路安全 157 / 厄除け 158）はゲームオプション 100 を引き継ぐ（015 §2）。強お守り（A155・A156）は 5C。

#### 9.5 優先度・上限の見せ方

- **優先度**（発動条件のアイコンの下の点）は画像にある。UI で追加の部品は作らず、拡大表示の凡例の行（`Priority N`。§7.2）で文字にする。
- **解決の順の見せ方**: 同じ優先度の効果をお守りの持ち主から時計回りで解決する（016）。**ログの順**で示す（新しい UI は作らない）。順を選ぶ状態（016 §7: 順で結果が変わるときだけ）は、ステータスバーで「Choose the order …」と出し、選べるカードを強調する（013 の「操作はステータスバーと部品の強調」）。具体的な文は 018 の状態に合わせる。
- **上限（max N）**: 探査力・名声の「最大」は効果文（`(max 3 [Power])`）にある。UI の追加は要らない。効果で変動した後の探査力を出す場所（準備場のバッジ・パネルの探査出力）には、上限が適用された値を出す（018 が計算して渡す）。

#### 9.6 5C との接ぎ目

- 整備場（dock）・コスト 10 の段・5〜6 人の配置・強弱のお守り・ABYSS の 56 面は 022。019 で決める接ぎ目: (a) face index の追記（§3.8）、(b) 発動条件・トークンの追加（§5.4）、(c) 除外場が整備場と同じ「カードの一覧を開く」部品を使う（§9.3。022 で整備場にも使う）、(d) 盤面のカードに文字を重ねるか（U-08）の決定は ABYSS でも同じ、(e) 準備場の積み方（§9.1）は ABYSS の整備場（横向きのカード）にも関わるので、022 が参照する。

#### 9.7 018（エンジン）に要るデータ・通知

018 §11-3「019 §9.7 との対応」の表と 1 つずつ照らした結果。018 が出さないと決めたのは、順の選択・状態説明の文言・5C のオプションの 3 項目。

| 項目 | 内容 | 019 の用途 |
| --- | --- | --- |
| `cardInfo[typeId]` の追加項目 | 018 §11-3 の対応表のとおり。`printedId`・`effects[].trigger`・`effects[].priority` は `CardDefinition` から（I-22b）。**`face`・`words` は I-25 が `CardInfoView` に足す**（`FaceCells.php` を I-25 が生成。§3.3）。`flavor` は 018 の取り込みスクリプト（I-22b）が `revision: data/en/flavor.csv` から `CardTexts.php` に持たせる（018 §3-4・§11-3） | §3.3、§5.3、§7.2 |
| カードの参照 | 018 のとおり（`typeId` を `cardNo` の名前のまま。N-11。`card.art` は残す）。019 の追加要望は無い。**スプライトは `typeId` → face index で引く**（`printedId` では引かない。§3.3） | §3.3 |
| 除外場 | `getAllDatas.void`（`[{ id, cardNo, art, by }]`）、通知 N20 `cardsRemoved` の `to = 'void'`（018 のとおり） | §9.3 |
| 探査列の詰め | 018 のとおり（N21・N31・N39 の形は同じ。スロット 0 が探査山札から遠い端）。N31 `rowRefilled` の args は `cost`・`count`・`cards[{slot, card}]`（007 §10.2）で、補充のアニメーションに足りる。追加要望は無い | §9.2 |
| 効果で変わった探査力・名声 | 018 のとおり: N33 `countersUpdate` の `players[id].rigCards: [{ id, power, fame }]`（`getAllDatas` も同じ形）。`power` は上限適用後 | §9.1、§6.2 |
| 順の選択 | **018 は出さない**（5A に順の選択が無い。自動）。§9.5 の「順を選ぶ状態」の UI は 5A では作らない | §9.5 |
| 状態の説明の文 | **018 は出さない**（文言の変更は 019 の I-27。018 は通知の名前と args だけを固定） | §8 |
| ゲームオプション | **018 は出さない**（5C。オプション 103〜106 を予約するだけ）。ABYSS のシートを読む条件は 5C で決める | §3.8 |
| 初期カードの絵柄 | 018 のとおり: `card.art` で出す。割り当ては同じ k の組（国旗 k・乗組員 `2k−1`・`2k`・初期探査船 k） | §3.9 |

### 10. プレビューと自動チェック

#### 10.1 fixtures の更新方針

- 現在の fixtures（`scripts/preview/fixtures/*.json`）は初版の `cardNo`（001〜058）で書かれている。018 のキーに**機械的に置き換える**（変換スクリプトを 1 回だけ使う。I-22 の ID の移行と同じ PR で行う。019 では、キーの形が決まるまで fixture を変えない）。
- `card-info.json`（ツールチップ用のカード情報）は、**`CardTexts.php`・018 のカード定義から生成**する（`scripts/preview/build-card-info.mjs`。名前・効果文・優先度・フレーバー・face index を入れる）。手で書かない。
- 追加の fixture: `4p-void`（除外場に 3 枚）、`4p-prep-long`（準備場に 8 枚。§9.1 の積みの確認）。

#### 10.2 `preview:check` に足す検査

既存（014 §9.2）の検査は残す。足すのは次。`scripts/preview/check-faces.mjs`（新規）か `check-zoom.mjs` の拡張。

| 検査 | 内容 | 条件 |
| --- | --- | --- |
| 全カード × 言語で文字が枠に収まる | `cardInfo` の全カード（STANDARD の 58 種と、初期カードの絵柄）について、拡大表示（360 px・ほかに 300・250 px）を開き、`data-mj-clipped` が無いことを確かめる。言語は、**英語**・**日本語**（`docs/publishing/card-text-ja.csv` の和文。§5.5。ファイルがあるとき）・**擬似言語**（英文の各語を 1.4 倍に伸ばす: 各語の末尾に同じ文字を足して長さ × 1.4。ストレステスト）。収まらないものは一覧に出す。**擬似言語では、縮める段階が働き、最後に省かれても下の欄に全文が出る**ことを確かめる（`clipped` のとき欄がある）。収まりは `s = 1` の測定（キャッシュ）の結果を読む | 設計寸法（`s` に依らない） |
| 縮め方の範囲 | 全カードで `data-mj-fit` が段階の範囲内。英語は `f = 1.0` が多数であること（短い英文は縮めない） | 同上 |
| 規則どおりに省かれる | 面の幅を 100・150・223・268・360 px に変え（`--mj-s`）、作られた層の組が §6.1 の規則（画面上の大きさ = 設計上の大きさ × `f` × `s` が下限以上）どおりであること。`BOARD_TEXT` が偽のとき、盤面のカード（120 px 以下）に層が無いこと | 同上 |
| 全文がツールチップ（拡大表示）で出る | 盤面のカードをホバー（マウス）・長押し（タッチ）して、拡大表示の中の文字（層と下の欄の合計）に、効果文の全文（トークンを語にした文）が含まれること。**層を作らない盤面のカード**でも | 全 fixture |
| 二重に出さない | 拡大表示で、カード名・効果文が画像の文字の層と下の欄の両方に出ていない（`data-mj-clipped` が無い層の全文が下の欄に無い） | 同上 |
| 未登録のトークン | 全カードの本文に、`FACE_TOKENS` に無い `[…]` が無い | — |
| 文字が画像に重なっていない | 層の矩形が、面の中の指定の領域に収まる。2 つの効果段が重ならない | 360 px |
| 画面幅ごとの検査 | 360〜2560 px で、盤面のカードに文字の層が無いこと、ページが横にはみ出さないこと（既存）（→ §6.1b で変更。2026-12-14） | 既存の画面幅 |
| `title` 属性・ジャンプリンク・入れ子のスクロール・タッチ操作 | 既存の検査を、新しい fixture に広げる | 既存 |
| 準備場の積みの数字 | `4p-prep-late` で、古いカードの見える帯に数字（画像の数字または P1 のバッジ）が出ていること。バッジの値が `cardInfo` の値と一致する | §9.1 の決定後 |
| 除外場 | `4p-void` で、除外場が 1 つ出て、押して一覧が開き、閉じられること。0 枚の fixture で出ないこと | — |

- 擬似言語は `?lang=pseudo` として、プレビューの `_()` が、文字列を 1.4 倍に伸ばして返す（`preview.js` の翻訳関数。BGA の実物には無い）。

#### 10.3 Studio での確認（作者。BGA の実物でしか確かめられない点）

- 書体が `fonts` から読まれ、family 名が効くこと（§4.4）、`&dummyTranslations` で `cardInfo` が翻訳の対象になること（§5.2）、`&lang=ja`、スプライトの大きさと先読み（ファイル数・総量）、拡大表示の位置（014 §9.3 と同じ項目）、準備場のバッジ、除外場の置き場所、探査列の詰め方の向き。

### 11. `docs/development/ui-conventions.md` の骨子

作成は実装タスク（I-26 の PR に含める。015 No.17 で作成が決まっている）。章立てと要点だけをここに決める。

| 章 | 要点 |
| --- | --- |
| 1. この文書の使い方 | UI を変える PR は、この文書の「手順」と「チェックリスト」を満たす。014 の `preview:check` を必須にする |
| 2. 原則（013・014 から） | 暗い卓に部品を直接置く。浮いた操作部・大きな角丸の箱を作らない。空の領域を作らない（中身がなければ場所を取らない）。中央寄せと最大幅。入れ子のスクロールを作らない。`title` 属性を使わない（BGA の `addTooltip`）。押せる要素は 32 px 以上。操作はステータスバーと部品の強調で伝える。タッチで全部できる（ホバー専用にしない）。同じ情報を 2 度出さない |
| 3. カード面 | 文字は画像に焼き込まない。文字の層は、画面上の字が下限以上の面だけ（§6.1。実際には拡大表示）。設計寸法で組んで `scale` で合わせる。書体・収まり・アイコンの差し込みの規則 |
| 4. 画像・スプライト | 形式・大きさ・ファイル数・総量の上限（【確認】GameArt）。取り込みの手順。変わらないキー |
| 5. 翻訳 | 英語が原文。連結しない。変数は `${}`。トークンは翻訳の後に差し込む。用語の表（`docs/publishing/terms.md`） |
| 6. 手順 | (1) 仕様書（`docs/specs/`）を先に書く。(2) `npm run preview:shots` で全 fixture × サイズを撮る。(3) `npm run preview:check` を通す。(4) 審査チェックリスト（§12）を PR の説明に貼って埋める。(5) Studio での確認の項目（作者）を PR に書く |

### 12. BGA の審査で指摘されやすい点のチェックリスト

013・014 の審査指摘（作者の別のゲームが受けた指摘）と 015 §3.2 の BGA の回答を、019 の新しい UI に 1 項目ずつ当てはめる。実装の PR（I-25〜I-27）の説明に貼って埋める。

| 指摘の要旨 | 019 の新しい UI への当てはめ | 確かめる方法 |
| --- | --- | --- |
| ツールチップ: 読める・正しい位置・画面内・マウスとタッチ | 拡大表示（§7）。文字の層は `pointer-events: none`。全文はタッチでもたどり着ける | `preview:check`（既存＋§10.2） |
| 重要な盤面要素を不必要に隠さない | 拡大表示は、ホバーしたカードに重ならない（014 §2.1） | `preview:check` |
| カードの文字が小さい。過度な拡大なしで読めること | 盤面の文字は読ませず、拡大表示で効果文を 16 px 前後にする（§6.1）。盤面の数字は画像のままでは読めない（2〜4 px）ので、数字のチップで補う（§6.2。U-01）（→ §6.1b で変更。2026-12-14） | `preview:check`（最小の px）、撮影 |
| 左の浮いたボタン、フッターに重なる、不要な入れ子のスクロール | 除外場の一覧は 1 つのスクロール。拡大表示の下の欄は、収まらないときだけスクロール（既存） | `preview:check`（入れ子のスクロール） |
| 文字はすべて BGA の翻訳機構で翻訳できる（C.1） | 画像に残る文字は、数字・不等号の印、ギリシャ文字、ID だけ（U-02 確定）。カード名・効果文・フレーバー・所属名・語は `clienttranslate()` | `import-revised-faces.mjs`、`&dummyTranslations` |

| モバイルでも全部できる | 盤面のカードの長押しで拡大。除外場・一覧はタップ。360 px で横にはみ出さない | `preview:check`（360〜2560） |

### 13. 実装タスクの分割と `main` への入れ方

#### 13.1 タスク

1 タスク = 1 ブランチ = 1 ワークツリー = 1 PR（CLAUDE.md）。ID は 015 §6.3 の予定を使う。

| ID | 内容 | 依存 |
| --- | --- | --- |
| I-25 | スプライトの生成: `import-revised-faces.mjs`、`sprite-layout.mjs`・`build-sprites.mjs`・`check-sprites.mjs` の更新、`FaceCells.php` の生成、アイコンのシート、CD・`.gitignore` の更新（§2.3。A1 で確定）、`revised-source.json` | 019 の承認、R1・R2（届いてから。それ以前は英語の文字入りの画像で試作） |
| I-26 | 文字の重ね: `renderFaceText`・`fitFaceText`・CSS・書体・拡大表示の見直し（§7）・準備場の数字（§9.1）・除外場（§9.3）・探査列の詰め方の向き（§9.2）・プレビューと `preview:check` の追加・`docs/development/ui-conventions.md` | I-25、018 の I-22（`cardInfo`・キー） |
| I-27 | 英語の用語: `terms.md`、`CardTexts.php`・`Game.js`・PHP の文字列、`export-translation-list.mjs` と `card-text-ja.csv` | 018 の I-22〜I-24（同じファイルを触る） |

- 依存の図: **I-25 は 018 の I-22a の後**（`FaceCells.php` を、I-22a が作る `scripts/card-registry.json` を読んで I-25 が生成し、`CardInfoView` への `face` の追加も I-25 に含める）。018 の I-22b（`cardInfo` の新しい項目）→ I-26 ← I-25。I-27 は 018 の I-22〜I-24 の後。I-25 は R1 が届けば I-22 と並行できる（スプライトは face index だけに依存し、キーは `FaceCells.php` を生成するので、**キーの一覧が決まった後**に I-25 の最後の工程を行う）。

> **進み具合（2026-12-13）**: I-26 は **a・b に分けて完了した**。**I-26a**（#93）: カード面の文字の重ねと拡大表示の見直し（文字の層、枠に収める規則、文中アイコン、書体、`preview:check` の文字の層の検査）。**I-26b**（#97）: 盤面の数字のチップと準備場の積み、探査列の詰め方の向き、除外場の UI、`docs/development/ui-conventions.md`。

#### 13.2 Studio への自動同期の下で、途中の状態でゲームを壊さない進め方

`main` にマージすると `src/` が Studio に同期される（CD。005）。新しいスプライトは、新しいカード定義（018 の I-22b）と同時でないと Studio 上のゲームが壊れる。**入れ方は 018 §12-3 の最終形に従い、019 では決めない（作者が 018 N-9 で選ぶ）**。

- 案 A（018 の推し）: I-22a だけを先に `main`。以降（018 の I-22b・I-23・I-24、019 の I-25〜I-27、I-28）は統合ブランチ `feat/revised-5a` に PR で積み、最後に 1 回だけ `main`。途中の Studio での確認は、`bga-sync.yml` の `workflow_dispatch` で統合ブランチを同期して行う。
- 案 D: 1 PR ずつ `main`。Studio は新旧が混在する。
- どちらでも 019 の条件: (1) A1（スプライトをコミットする。§2.3）のスプライト、`FaceCells.php`、`cardInfo.face`、新しい定義を、**揃わない状態で `main` に入れない**（案 D なら I-22b と I-25 を同じ PR か連続したマージに）。(2) 旧い絵のまま新しい定義を出さない。(3) `main` の前に、ローカルのプレビュー・`check:sprites`・`preview:check` が通る。

#### 13.3 I-55 で決まったこと（盤面のカードにも文字の層を重ねる。2026-12-14） （→ 023 §5 で変更。2026-12-14）

作者が Studio で「カード画像の文字が空っぽ」と指摘し、U-08 を (b)「全ての大きさで重ねる」に変えた（§6.1b）。実装は次のとおり。

- **対象**: `cardsManager` の `setupFrontDiv` から `setupBoardFaceText` を呼び、表の面（`.mj-face`）すべてに層を作る。裏面・`cardNo` が 0 以下・`cardInfo` に無いカードには作らない。層は `aria-hidden="true"`（カードの `aria-label` が読まれ、二重にならない）。
- **下限の規則は拡大表示だけ**: `renderFaceText` の `board = true` では `FACE_TEXT_MIN` で層を省かない。定数 `BOARD_TEXT` は消した。拡大表示の層の省き方・下の欄・`data-mj-*` は変えていない。
- **縮尺**: 面ごとの `ResizeObserver`（Game 1 つが共有）が、面のレイアウト上の幅（`contentRect.width`）÷ 756 を `--mj-s` に付け直す。配置の変更・ウィンドウの幅・置き場の大きさの違い（準備場 → 整備場）・選択パネルのどの経路でも外れない。`transform`（横向き・アニメーション・裏返し）ではレイアウト上の幅は変わらないので、回っていても合う。面が DOM から外れたら、次のフレームで監視も外す。
- **収まりの計算**: `fitFaceText` は「カード・絵柄・言語・書体の状態」ごとに 1 回だけ測ってキャッシュしている（既存）。盤面のカード 1 枚ごとには繰り返さない。書体の読み込み後はキャッシュを捨て、`refreshBoardFaceText` で盤面の層を作り直す。
- **測った時間**（preview・Chrome・ヘッドレス）: 6 人・ABYSS（`6p-abyss-full`）で `.mj-ftl` は 67 個（カード 78 枚）。キャッシュを捨てた全作り直しは約 11 ms、キャッシュありで約 2 ms。4 人（`4p-prep-late`）は `.mj-ftl` 38 個。
- **検査を逆にした**（`check-faces.mjs`）: 「盤面のカードに全部の層がある」（`renderFaceText(board)`）、「盤面の表向きのカードに文字の層があり、縮尺が面の幅に合う」（誤差 1 % 以内。360・768・1280・1920・2560 px × 標準・6 人 ABYSS・整備場の fixture、ウィンドウの幅を変えた後も）、「裏面に文字の層が無い」、「盤面の文字の層は読み上げから外れる」。

## エッジケース

- 印刷の ID がまた付け替わる: 取り込みが `card_renumber.csv` で対応表だけを更新する。face index は変えない（§3.3）。018 のキーが変わる場合は 018 と合わせる。
- ブラウザのズーム（Ctrl＋）・BGA の拡大縮小: `--mj-s` は面の実際の幅を測って更新する（収まりのキャッシュは `s` に依らないので、再計算は要らない）。
- 画像の側の欠け（ファイルが無い）: `import-revised-faces.mjs` が止める。`FaceCells.php` に無いキーは、`cardInfo.face` が無く、JS は裏面で出す（`faceCell` の未知は裏面。既存の方針）。
- ギリシャ文字を含む印（Σ・Δ）は画像に残す。将来のセット（CREW & DUAL）の取り込みでは、語（翻訳して重ねる）と記号（残す）を区別する決まりを、その仕様書で決める。

## 未確定事項

作者に決めてもらう点。暫定案は【提案】で、回答がなければ暫定案で進める（このリポジトリの進め方）。015〜017 で決まった点（フレーバーは出す、文字なしの画像に重ねる、など）は聞き直さない。U-02 は 015 No.13（所属名は画像に残す）の再回答で、決定が変わった。回答欄が「暫定案で進める」の項目は、PR（#84）で一覧を示した後に作者からの指摘がなかったもので、確定ではない（作者が後から変えたい項目は番号を指定すれば直す）。U-14・U-17 は欠番（初稿の質問を本文の方針に吸収した。盤面のカードに名前の札は付けない = §6.1、読み上げは `aria-label` = §4.8）。

| No. | 質問 | 暫定案と理由 | 関係する節・資料 | 回答 |
| --- | --- | --- | --- | --- |
| U-01 | **（高）** 盤面のカードの数字（コスト・探査力・名声）は、55〜120 px 幅で高さ 2〜4 px になり読めない（UxGuide C.1・C.4）。準備場の積みでは、古いカードの数字が隠れる。どう直すか | P1: 積み方は現行のまま、**探査力・名声のチップ**（HTML。言語に依らない数字）を盤面の表向きのカードと、準備場の古いカードの見える帯に重ねる。代案 P2（新しいカードを下に）、P3（横に重ねる）、**P4（説明書どおり、右上にずらす。4 枚以上は幅 1.5c に収まらず、収めるには列を広げてカードが約 25 % 小さくなる）**。チップを値が変わったときだけにする枝もある。**P5**: 盤面用の簡略な面（数字・所属・効果アイコンを大きくした、文字なしの小さい表示専用の面）を revision 側で描いてもらい、盤面はそれを使う。長所: 画像だけで読める（A.5 の「配置を考える」に沿う）。短所: 新しい面のデザインと書き出しが要る。効果で変わった値は出せない。5A では勧めない | §6.2、§9.1。`revision: ideas/rulebook/05-text-abyss-blur.md`・`img/03-prep-stack-r3.png`、009 §8.2 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし）。作者に質問して、指摘なし。暫定案で確定扱い（2026-12-13） （→ 023 §5 で変更。2026-12-14） |
| U-02 | **画像に残る英語の語**。UxGuide C.1 は "Never embed words into graphics."。所属名（`MILKY WAY` など）と効果アイコン枠の語（`FIRST`・`LAST`・`MAX`・`MIN`・`R≥2`）を、画像から外して翻訳できる文字を重ねるか | 外して重ねる（おすすめ）。数【実測】（`revision: data/fx_mapping.csv`）: 語の入ったカードは STANDARD が 6 枚（FIRST: 141・143、LAST: 131・139、MIN: 116、R≥2: 157）、ABYSS が 3 枚（MAX: A116・A144、R≥2: A155）。届いた実物では STANDARD 12 枚・ABYSS 8 枚（§1.2）。ギリシャ文字（Σ・Δ）は STANDARD・ABYSS に無く、CREW & DUAL にだけある。数字と不等号だけの印（`0`・`?`・`≤4`・`≤6`・`≥2`）は語でないので画像に残す（読み方はメインエージェント） | §1.2、§2.1 の R1・R1''、§4.9、§5。`revision: scripts/gen/effects.py` の `badge`、`cockpit_d.py` の `NAME_EN`・`TAG_EN` | 確定（2026-12-12）。作者回答「おすすめで」「ギリシャ文字はそのままで」。外して重ねる。届いた実物（`e502294`）では、語は **20 枚・10 種**（STANDARD 12 枚・ABYSS 8 枚。想定より多い）。N（104）・x2（A117）・不等号も画像に残る。ギリシャ文字は画像に残す。015 No.13 を変更 |
| U-03 | 文字なしの画像が遅れるとき、英語の文字入りの画像で先に出してよいか | **解決済み**: 文字なしの画像が届いた（2026-12-12。`e502294`）ので、英語の文字入りの画像は使わない。`FACE_TEXT_MODE` のフォールバックもやめた | §2.4 | 解決済み（届いたため） |
| U-04 | 除外場は、STANDARD で 0 枚のときも画面に出すか（017 U-17）。出さない案との違いは「空の領域を作らない」（013 §5.2） | 1 枚以上あるときだけ出す（探査場の Unknown の行の右の空きに、小さな積み）。0 枚の枠は出さない。データは常に持つ | §9.3 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-05 | スプライトの置き場所: A1（作者の Mac で取り込み、スプライトをリポジトリにコミット）、B（`data/revised/` に写しを置く）、C（Release に置く）のどれか。**015 の No.4 と同じ 1 つの決定**（回答は 1 つでよい） | A1。`data/` を触らず、revision の PNG が git の外にあるため。CD のスプライト生成をやめる（005 の更新を伴う）。1 回の取り込みで約 7 MB 増える。弱点: コミットだけでは入力を再現できない（SHA-256 を記録）。B は絵が変わるたび全面（約 58 MB）が履歴に増える（非可逆 WebP 品質 92 なら約 30 MB） | §2.3 | 確定（2026-12-12）。作者回答「おすすめで」。A1（`data/` には置かない。手元の revision から取り込み、スプライトをコミットする。CD でのスプライト生成はやめる）。015 No.4 も確定 |
| U-06 | zoom の解像度を 500 px から 400 px に下げてよいか（文字が HTML なので、画像で文字を読ませる必要がなくなった。シートを 2 MB（GameArt の目安）に収めるため） | 400×559。絵がぼやけるなら、シートを増やして 500 px を保つ。I-25 で実物の画像を見て決める | §3.4、§3.5 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-07 | 総量の目標（009 の 6 MB 以下）を 10 MB に（5C の後は 14 MB）緩めてよいか。GameArt に総量の数値はなく、15 MB は 009 §1.1 の Checklist の記述 | 緩める。新しい絵は網点で 1.5 倍重い。15 MB は守る。アルファの申請で理由を書く | §3.5 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-08 | 盤面のカード（55〜120 px）に文字を重ねるか | (a) 重ねない（暫定案。銘板と効果文の枠が空で見える。C.1 の「小さいスマホで読める」に反する文字を置かない。名前は 7.7 px で読めない）。(b) 全ての大きさで重ねる（印刷のカードと同じ見た目。盤面では 2〜8 px の読めない文字になり、C.1 の指摘を受けうる）。`scale` 方式なので、切り替えは定数 `BOARD_TEXT` 1 つ | §4.1、§6.1 | **(b) 全ての大きさで重ねる、に変更**。作者の指摘（2026-12-14）:「カード画像の文字が空っぽです。英語入れたんじゃないんですか？？？」。(a) で実装していたが、銘板と効果文の枠が空に見えた。I-55 で直す（§6.1b） （→ 023 §5 で変更。2026-12-14） |
| U-09 | 拡大表示の下の欄から、名前（英・和）・数字・シンボルの行を**やめる**、凡例（発動条件の名前・優先度）を常に出す、でよいか。和名の併記は U-20 と合わせる | やめる。画像にあって二重になる（B.1）。凡例は、文字にしないと分からない情報だけ | §7.2 | 確定（2026-12-12）（和名の併記をやめる部分のみ。作者回答「おすすめで」）。ほかは暫定案 |
| U-10 | 作者が Beta のときに使う和文の一覧 `docs/publishing/card-text-ja.csv` を出してよいか（revision の和文。015〜017 のとおり公開のリポジトリに置いてよい） | 出す（I-27）。Beta まで画面には出ない（U-20） | §5.5 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-11 | 文字の色・書体・位置の暫定値は revision の位置の一覧に合わせてよいか | **解決済み**: `layout.json`（`e502294`）を正とする（§1.2） | §1.2、§4.3 | 解決済み（届いたため） |
| U-12 | カード名・効果文の最小の大きさ（画面上 10〜11 px）と縮める段階（§4.5）の値でよいか。BGA に文字の最小の大きさの目安があるか | 名前 10 px・効果文 10 px（縮めた後）・フレーバー 9 px。【未確認】BGA の目安。Studio で見て調整 | §4.5、§6.1 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-13 | UI の見出し「Exploration field」を、`terms.csv` の「space（案）」に合わせるか。ほかの「案」の語（Prep phase・Explore phase・Return phase）はどうするか | 暫定で `terms.csv` の案に合わせる（015 No.15）。ただし「space」は見出しとして曖昧なので、見出しは「Explore」系を残し、確定したら直す | §8.1 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-15 | 準備場のバッジに表示する値の範囲: 探査力だけか、名声も出すか | 探査力と名声（効果で変わった値）。コストは出さない | §9.1 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-16 | 探査列の詰め方の向き: 「右に詰める」の右は、探査山札から遠い端（画面の右。018 のスロット 0）でよいか | 画面の右（探査山札から遠い端）。fixture を撮って作者が確認する | §9.2。016 No.21 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-18 | 日本語訳を、Beta の前に開発者が入れる方法が BGA にあるか（作者が BGA に確認）。Translations には「Beta の後に利用者が翻訳する」とあり、開発者が入れる方法は書かれていない（not stated） | 【未確認】。ない前提で、Beta で翻訳者が使える一覧を渡す | §5.5 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし） |
| U-19 | **カード面にどの書体を載せるか**（独自の書体を載せることは GameFonts で確認できた）。印刷は 4 ファミリー（Barlow Semi Condensed・Spectral・Chakra Petch・Tektur）。UxGuide C.1 が "Use one consistent font across your game."・"Stick to the default BGA font unless there's a compelling reason otherwise." と書く | 暫定案: カード面の文字の層は**全部 Barlow Semi Condensed の 1 ファミリー**（所属名・語も。Medium・ExtraBold）を `src/fonts/` に載せる。UI の文字は BGA の既定の書体。理由: 効果文の枠がこの幅の狭い書体の 8 pt で設計されていて、既定の書体では縮小・省略が増える。代案 A: BGA の既定の書体だけ（ファイルなし。ガイドラインに最も沿うが、縮小が増える）。代案 B: 印刷どおり 4 ファミリー（Spectral・Chakra Petch・Tektur は各 1 ファイル。ファイルが増える）。【未確認】OFL の Reserved Font Name（サブセット化の前に確認） | §4.4。GameFonts、UxGuide C.1 | 暫定案で進める（2026-12-12 の時点で作者の指摘なし）。作者に質問して、指摘なし。暫定案で確定扱い（2026-12-13） |
| U-20 | **（高）Beta まで画面は英語だけでよいか**。5A の後は、初版の画像に焼き込まれていた日本語が無くなり、翻訳は Beta の後に利用者が行う（Translations: "Once your game enters Beta, the BGA player community will ... translate it"）。§7.2 は和名の併記もやめる案 | (a) よい（暫定案。BGA の標準）。(b) Beta まで日本語の補助を残す（例: 拡大表示の下の欄に和名・和文を出す。翻訳できない日本語を埋め込む形で、C.1 と翻訳の決まりに反する恐れ） | §5.5、§7.2、U-09・U-10・U-18 | 確定（2026-12-12）。作者回答「おすすめで」。(a) Beta まで英語だけ。和名の併記もやめる |
| U-23 | 盤面の小さいカード（スマートフォンの幅 55 px 前後。名前が約 3.5 px）でも、全部の層（名前・効果文・フレーバー・所属）を重ねるか | **全部重ねる**（暫定案。どの大きさでも同じ見た目。読むのは拡大表示）。代案: 面がある幅より狭いときは、名前だけを残して効果文とフレーバーを隠す（読めない細かい線を減らす） | §6.1b、§12 | 未回答 （→ 023 §5 で変更。2026-12-14） |

## 受け入れ条件

この仕様書の受け入れ（承認の条件）と、実装が満たす条件。

- [x] 作者が U-01（準備場の積み方）に回答している（または暫定案 P1 で進めると明言している）。（監査 2026-12-13: 暫定案 P1 で実装済み。作者の明言はまだ）（2026-12-13: 作者に質問して指摘なし。暫定案 P1 で確定扱い）
- [x] 作者が U-05（スプライトの置き場所）に回答している（A1。2026-12-12）。`data/` には何も足さない。
- [x] 018 と、キーの形・`cardInfo` の項目（§9.7）が合っている。（監査 2026-12-13）
- [x] markdownlint が通る。（監査 2026-12-13）

実装（I-25〜I-27）が満たす条件:

- [x] STANDARD の 79 面 + 裏面の 80 セルがスプライトになり、`check-sprites.mjs` が通る（寸法・2 MB・4096 px・ファイル数・総量・セルの整合・`Game.js` との一致）。（監査 2026-12-13）
- [x] `import-revised-faces.mjs` が、枚数・寸法・ファイル名・文字が残っていないこと・ID の対応を検査し、`revised-source.json` に版と SHA-256 を記録する。再実行で同じ出力になる。（監査 2026-12-13。ただし revision の現 HEAD に対する `--check` は 151.png で失敗。取り込みの版 11466b1 とは別の状態）
- [x] 文字は拡大表示で重なり、盤面のカード（120 px 以下）には、U-08 の決定どおりに重ねる（既定は重ねない → 2026-12-14 に (b)「重ねる」に変更。§6.1b・I-55）。層を出す幅の境（155・223・268 px。`f = 1`）が §6.1 の表のとおり。（監査 2026-12-13） （→ 023 §5 で変更。2026-12-14）
- [x] 全カード（58 種と初期カードの絵柄）× 英語・日本語・擬似言語（1.4 倍）で、拡大表示の文字が枠に収まるか、収まらない層は省かれて下の欄に全文が出る。（監査 2026-12-13: 英語・擬似言語は検査あり。日本語の検査が `preview:check` に無い）（2026-12-13: #104（I-28b）で `check-faces.mjs` に `ja` を足した。`for (const lang of ['en', 'pseudo', 'ja'])`）
- [x] 全文が、盤面のカードからタッチ（長押し）・マウス（ホバー）で拡大表示を通して読める。014 のタッチ操作（閉じるタップ・長押しの指を離す・単発タップ）が保たれる。（監査 2026-12-13）
- [x] 拡大表示の下の欄が、画像と二重にならず、発動条件の凡例と状態の説明の行を出す。（監査 2026-12-13）
- [x] 準備場の古いカードで、探査力と名声の数字が読める（U-01 の決定どおり）。（監査 2026-12-13）
- [x] 除外場が、1 枚以上のときだけ出て、一覧を開ける。空のとき場所を取らない。（監査 2026-12-13）
- [x] 探査列が、スロット 0 = 探査山札から遠い端（右）として描かれ、右に詰め、探査山札の側に補充する（アニメーションを切ったときも同じ配置）。`SlotStock` のスロット id は 0 以上。（監査 2026-12-13: 配置・詰めは検査あり。補充の向きとアニメーション切りの検査が無い）（2026-12-13: #104（I-28b）で `check-board.mjs` に、補充の位置と、アニメーションの有無での最終の配置の検査を足した。見つかった不具合は #105（I-26c）で直した）
- [x] UI・ログ・状態の説明・ツールチップの英語が §8.1 の表に従う（`terms.md`。「exclude」「acquire」「prep area」「Charm」「Unknown Region」「When Drawn」が残らない。カード名の Charm は除く）。（監査 2026-12-13）
- [x] `card-text-ja.csv` が出せる（和英を対にした一覧）。（監査 2026-12-13）
- [x] `preview:check` に §10.2 の検査が加わり、通る。fixtures が新しいキーで動く。（監査 2026-12-13: 通るが §10.2 の日本語の検査が無い）（2026-12-13: 上の 2 件（#104・#105）で解消）
- [x] `docs/development/ui-conventions.md` が §11 の章立てで作られている。（監査 2026-12-13）
- [x] §12 のチェックリストを、実装の PR の説明で埋めている。（監査 2026-12-13）
- [x] 画像に残る文字は、数字・不等号の印、ギリシャ文字、ID だけである（所属名と語は画像に無く、文字の層で出る）。（監査 2026-12-13: 16 面を目視）
- [x] 書体は U-19 の決定どおり（`src/fonts/` のファイル名が GameFonts の規則どおりで、ライセンスの `.txt` がある。プレビューに `@font-face` がある）。（監査 2026-12-13: 公式ページの規則は未再確認）
- [x] 盤面の数字が、U-01 の決定どおり、100 % の表示で読める（チップの字が 11 px 以上）。（監査 2026-12-13）
- [x] 翻訳の扱いが U-20 の決定どおり（(a) なら、Beta まで英語だけ。日本語の文字が画面に出ない）。（監査 2026-12-13）
- [x] `main` に入る前に、スプライトとカード定義（018）が同じ版で整合する（§13.2）。（監査 2026-12-13）
