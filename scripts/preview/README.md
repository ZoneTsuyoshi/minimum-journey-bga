# ローカルのプレビュー環境

BGA Studio に上げなくても、実際のクライアント（`src/modules/js/Game.js` と `src/minimumjourney.css`）を手元のブラウザで表示し、各画面幅のスクリーンショットを撮るための開発用ツール。BGA へは同期しない（仕様書 013 §11.1）。

## 前提

- `npm ci` 済みであること。
- スプライト（`src/img/*.webp`。盤面用の面は `cards_art`・`cards_panel`・`card_back`、拡大表示は `cards_zoom_*`）はコミットされている（仕様書 019 §2.3 の A1）。作り直すときは revision のチェックアウトから `npm run import:faces -- --source <revision のチェックアウト>`（カード・文中アイコン）、`npm run build:sprites`（初版のアイコンは `data/` から、背景は `scripts/lib/background.mjs` が描く星空。023 §7）を実行する。
- ネットワークに接続できること。bga-cards と bga-animations を BGA の CDN（`x.boardgamearena.net`）から読み込む。
- スクリーンショットには Google Chrome が必要。場所は環境変数 `CHROME_PATH`（既定 `/Applications/Google Chrome.app/Contents/MacOS/Google Chrome`）。ブラウザのダウンロードはしない。

## 使い方

```bash
npm run preview        # サーバーを起動し、開く URL を表示（ポートは PREVIEW_PORT、既定 8765）
npm run preview:shots  # 全 fixture × 全サイズ × 2 テーマを撮影（約 3 分）
npm run preview:check  # 拡大表示・ツールチップ・準備場・ジャンプリンクを機械的に検査（約 1 分。CI には入れない）
npm run preview:shots -- --fixture 4p-prep-late --size 1920x1080 --theme dark
```

- 拡大表示だけを撮る: `npm run preview:shots -- --zoom 8,38,1:3 --zoom-width 360,300,250 --lang en,pseudo`（typeId。初期カードは `typeId:絵柄`）。出力は `out/zoom/`。
- `card-info.json` は `node scripts/preview/build-card-info.mjs`（Docker の PHP で `CardInfoView::build` を呼ぶ。`--check` で一致の確認）で作る。
- URL の引数: `lang=pseudo`（英文の各語を 1.4 倍に伸ばす擬似言語。文字の層の収まりの確認用）、`lang=ja`（`docs/publishing/card-text-ja.csv` の和文をカード名・効果文・フレーバー・`_()` に当てる。`<html lang="ja">` にする。CSV に無い文字列は英語のまま。プレビューだけで、`src/` に日本語のデータは入れない）、`fixture`（固定データの名前）、`theme`（`light` / `dark`）、`spectator=1`（観戦者）、`animations=1`（アニメーションを有効に。既定は無効）、`touch=0/1`（タッチ端末の扱いを固定）、`automata=noelement`（AI のパネルで `getElement` が使えないときの代わりの形を確かめる。020 §6-6）。
- `preview:shots` の引数は `--fixture` / `--size` / `--theme`（いずれもカンマ区切りで複数可）と `--spectator`。サイズは 360x780、390x844、768x1024、1024x768、1280x800、1366x768、1440x900、1920x1080、2560x1440。
- 出力は `scripts/preview/out/<fixture>/<W>x<H>-<theme>.png`（見えている範囲）と `...-full.png`（ページ全体）。`out/` は `.gitignore` 済み。
- ページのエラー（`pageerror`、`console.error`、リクエスト失敗、`data-error`）があると一覧を出して終了コード 1 になる。読み込みが終わると `<html data-ready="1">` が立つ。
- 操作の記録: `performAction` は `console.log` され、`window.__mjActions` に積まれる。

## 自動チェック（`npm run preview:check`）

`scripts/preview/check-zoom.mjs`（仕様書 014 §9.2）。`preview:shots` と同じく Chrome（`CHROME_PATH`）と Playwright を使う。全カードの効果文を最長の英文（`CardTexts.php` の効果文のうち最長のもの）に差し替えて、次を確かめる。失敗した項目の一覧を出して終了コード 1 にする。

- マウス（1280×480・1280×800・1366×768・1440×900・1920×1080。fixture `4p-explore`・`4p-prep-late`）: 拡大表示の英文が切れない・画面内・ステータスバー（`#page-title`）の下・ホバーしたカードに重ならない。1280×480 は横並びの検査用の低い画面。
- タッチ（390×844・768×1024。`4p-explore`）: 長押しで拡大が開き、指を離しても閉じず、「Tap the card to select it」が出て、拡大のタップでそのカードが選ばれる。選べるカードの単発タップは拡大せずに選ぶ。閉じるタップ・外側のタップは下の要素に届かない。
- 全画面幅（360〜2560px。`4p-prep-late`）: 準備場が横にはみ出さない・ジャンプリンクが無い（どちらも I-21 の実装後に通る項目。I-21 のマージ前は失敗する）・`[title]` 属性が無い・ページが横にはみ出さない。
- 引数: `--shots`（検査中の画面を `out/check/` に保存）、`--ignore-i21`（I-21 待ちの項目の失敗を終了コードに数えない。一覧には出す）。

## 固定データ

`fixtures/*.json` は `{ preview, gamedatas }`。`gamedatas` は `getAllDatas` と同じ形、`preview` は自分の ID、プレイヤー名と色、入る状態（名前・args・自分がアクティブか）、`replay`（`setup` の後に呼ぶ `notif_*`）を持つ。`card-info.json` はツールチップ用のカード情報（`CardInfoView::build` の出力。英語のまま。`face`・`words` を含む）で、各 fixture が `cardInfo` を持たないときに使う。カード定義を変えたら `build-card-info.mjs` で作り直す。

| 名前 | 内容 |
| --- | --- |
| `4p-prep-start` | 4 人、1 ラウンド目の準備の開始。自分は未選択 |
| `4p-prep-late` | 4 人、3 ラウンド目の準備の後半。46 と付加カード、横向き、選択済み、ストップ済み |
| `4p-explore` | 4 人、探査フェイズ。自分の手番（`ExploreChoose`）、獲得カード、お守り |
| `3p-prep-mid` | 3 人、準備の途中（列 3/3/2/2） |
| `4p-pile8-empty` | 4 人、探査フェイズ。コスト 8 の探査山札が 0 枚（最終ラウンドのバナー） |
| `4p-row-compact` | 4 人。列に穴がある状態（011 で伸びた列と、中ほどが空いた列）に、`replay` で `rowCompacted`（スロット 0 の側へ詰める）を流す |
| `4p-row-refill` | `4p-row-compact` の続き。`replay` で補充（`rowRefilled`。コスト 2 のスロット 4・コスト 4 のスロット 2）と広範囲レーダーの追加（`rowCardAdded`。コスト 6 のスロット 2）を流す |
| `4p-prep-long` | 4 人、準備の後半。自分の準備場が 8 枚（`rigCards` つき。効果で値が変わったカードを含む。019 §9.1） |
| `4p-void` | 4 人、探査フェイズ。除外場に 3 枚（019 §9.3） |
| `4p-end` | 4 人、ゲーム終了（`finalDecks`・`finalSummaries`） |
| `2p-prep-ai` | 2 人用（人 2 人と AI。ID `-1`）、準備の途中。`ai.lastRoll`（直前のダイスの出目）つき |
| `2p-explore-ai` | 2 人用、探査フェイズ。AI の手番（状態 `ExploreAiTurn`。アクティブなプレイヤーなし）。お守りは AI |
| `2p-end-ai-lost` | 2 人用、ゲーム終了。2 人とも AI に負け（`aiOutcome`・`finalDecks`・`finalSummaries` に AI のぶん） |
| `2p-explore-ai-abyss` | 2 人用 + ABYSS、探査フェイズ。AI の整備場 8 枚（畳む）、自分 3 枚、Ben 2 枚 |
| `2p-end-ai-abyss` | 2 人用 + ABYSS、ゲーム終了。深淵の枚数（`finalSummaries.abyss`）・整備場のカードつきの券面・2 人とも AI に負け |
| `4p-abyss-attached-many` | 4 人 + ABYSS。付加カードが 2〜3 枚付く本体（自分 2 組、Ben・Chika に各 1 組。024 §6） |
| `4p-abyss-select-flip` | 4 人 + ABYSS。状態 27 の confirm（`flipAmulet`）。選択パネルに今の面と裏返した後の面（024 §4） |
| `4p-abyss-end` | 4 人 + ABYSS、ゲーム終了。コスト 10 の山が 0。深淵の枚数・整備場のカードつき |
| `4p-void-many` | 4 人 + ABYSS（`4p-abyss-dock` の盤面）。除外場に 22 枚（帰還整備の印つきを含む）。広い配置の除外場の列が畳まれて「+M」の札が出る（024 §1） |

## BGA の画面との違い

模している範囲: 上のトップバー（ダミー）、ステータスバー（タイトルとボタン。青・赤・白枠・灰の 4 色）、ゲーム領域、プレイヤーパネル（デスクトップは右に幅 260px の列、モバイルは 2 列の格子をゲーム領域の上）。`body` の `id="ebd-body"`、`desktop_version` / `mobile_version`、`touch-device` / `notouch-device`、`html[data-theme]`、`html` の木目風の背景（ゲームの CSS が `body` に背景を指定するとそちらが前に出る）。

違い・模していない点:

- モバイルの境目は `MOBILE_MAX_WIDTH = 980`（`preview.js` と `shoot.mjs` の定数）。BGA の実際の境目は未確認。
- `touch-device` は実際のタッチ検出（`navigator.maxTouchPoints`）で決める。幅を変えても切り替わらない（`touch=` で固定可）。撮影は 980px 未満でタッチ端末として開く。
- ステータスバーは BGA の想定どおり `id="page-title"` で `position: sticky` にし、トップバー（高さ 50px。これも sticky）の下端に張り付かせている。BGA の実物で `#page-title` が sticky か、下端が何 px かは **未確認**（仕様書 014 §9.3 で作者が Studio で確かめる）。ボタンやパネルの寸法・フォント・色は目安で、BGA の実物と一致しない。
- BGA のツールチップ（`addTooltip`）は模さない。文を要素の `data-pv-tooltip` に控えるだけで、画面には出ない（`title` 属性は使わない。014 §3）。
- パネルの中身は `Game.js` が入れた要素だけ（BGA のアバター、時計、スコア欄などは無い）。
- 翻訳（`_()`）は原文をそのまま返す。ログ、通知、手番の進行、サーバー側の処理は無い。`gamedatas.gamestate` は fixture から作る。
- 画像・ライブラリは手元の `src/img/` と CDN の最新（1.x）を使う。

`check-layout.mjs`（023 §1〜§4。`check-board.mjs` の後）: PC の広い配置と、標準・狭い配置が変わっていないこと。

- 広い配置（盤面用の面は縦横比 1:1.2。023 受け入れ条件）: 1920×1080（`4p-explore`・`4p-prep-late`。cL 170 px 以上）・1920×1080 の `6p-abyss-full`・1440×900（`4p-explore`・`6p-abyss-full`）・1366×768・1280×800（`4p-explore`）は cL 110 px 以上。どれも探査場の下端が画面の中。cL は max(110, 高さの上限 cH) と 220 を超えない。探査場の表向きのカード幅 = cL、自分 = cL、ほかのプレイヤー = cS（80〜120。cL 以下）、重ならない・枠から出ない・ページが横にはみ出さない。
- 変更前（main）と同じ: 1024×768・768×1024・390×844・360×780 などの配置とカード幅（変更前に測った値を表で持つ）。
- 360〜2560 px の 13 の幅 × 2〜6 人の 6 つの fixture（`4p-row-refill` を含む）で、ページが横にはみ出さない・段（8 と 10 の段を含む）・右の列・領域が重ならない。
- 観戦者（`spectator=1`、1920×1080）: 探査場が cL、全員が cS、自分の領域が無い。

`npm run preview:check` は `check-zoom.mjs` の後に `check-faces.mjs`（拡大表示の文字の層。全カード × 英語・擬似言語・日本語。019 §10.2）を走らせる。盤面の面は `check-board-face.mjs`。

`check-board-face.mjs`（023 §5。盤面用の面）: 素材（絵・効果の面・裏面・所属のアイコン）は本物を読み、404 を数える。4 種が面の背景に当たり画像として読めること、語の層が `boardWords` と同じ数であること、選べる印「+」・帰還整備の印・ロックの印が数字・効果の面・探査コストに重ならないこと（幅 55・61・121・184 px。準備場の小さい面の「+」だけ、効果の面の右上の角に重なってよい）も確かめる。幅 50・55・61・89・92・100・121・184 px・英語・擬似言語・日本語で、部品が面に収まる・所属・探査力・名声が重ならない・数字が 11 px 以上で枠に収まる（負の値・2〜3 桁も）・色の比 4.5 以上・小さい面（90 px 未満。名前・語を出さない、所属が八角形の下、探査力が名声の上で帯の左の列、効果の面が縦横比 280:205 で帯に収まり重ならない）と極小の面（55 px 未満。絵だけ）の形・幅が変わっても面を作り直さない・値と「変わった」印が `rigCards` と一致・拡大表示が印刷の面のまま。盤面の全部の置き場（カード・空きスロット・裏面・山札・獲得カード・整備場・除外場）が 1:1.2、準備場の送りが 0.45。

`check-layout.mjs` の除外場の専用の列・整備場の検査（024 §1・§3。1440×900・1920×1080・1280×800・1366×768）: 除外場の列が 0 枚でもある（空の破線の枠）・幅が round(0.6 × cL)・探査場の 4 段の高さに収まり探査場の右端にある・最初の 1 枚が除外されても cL・列の幅・位置が変わらない・ページが横にはみ出さない（`4p-abyss-dock`）、除外場が多いと新しい N − 1 枚と「+M」の札になり（`4p-void-many`。いちばん新しいカードが上で前、古いカードは 0.45 の送りで重なる、押すと一覧が開く）、整備場のカード幅が広い配置で max(55, round(0.6c))（自分 cL・ほかの人 cS）・1 行に 2 枚まで・領域の幅の内側（標準・狭い配置は max(32, 0.45c) のまま、列は出ない）。cL の実測（`4p-explore`）は 1920×1080 = 186、1366×768 = 121（変わらない）、1440×900 = 135、1280×800 = 114。

`check-board-face.mjs` の帰還整備の印の検査（024 §2）: 帰還整備のカードの盤面の面（探査列・準備場・整備場・除外場の一覧。幅 50〜184 px）の絵の左下に印が 1 つあり、大きさが 18 px（PC の面）・14 px（小さい面）・出さない（55 px 未満）、準備失敗で横向きのカードには無い、所属・八角形・探査力・名声に重ならない、拡大表示には無い。

`check-board.mjs`（019 §10.2。1280×800 と 360×780）: 盤面の表向きのカードの面の数字（11 px 以上の太字・枠 15.5 px 以上・判定を変えない・拡大表示に出さない）、準備場の積みの数字が `rigCards` と一致し新しいカードに隠れないこと（古いカードは下の 45 % の帯）、探査列のスロット 0 が探査山札から遠い端にあること（`4p-row-compact` の詰めの後も）、除外場（標準・狭い配置は 0 枚で出ない、広い配置は 0 枚でも列が出る・通知で足される・一覧の開閉・除外した順と人の名前・入れ子のスクロールなし）。

日本語（`lang=ja`）の検査の読み方:

- 項目は英語・擬似言語と同じ（縮め方の範囲・規則どおりに省かれる・領域に収まる・効果段が重ならない・未登録のトークン・全文が拡大表示で出る・二重に出さない）に、文中のトークンがアイコンになること（全言語）を足した。**日本語では「切れた層 0」を要求しない**（019 の受け入れ条件は「枠に収まる、または省かれて下の欄に全文が出る」）。縮めた層・切れた層の数と、切れたカード × 層の一覧を出力する（訳を短くするときの材料）。
- 結果は **環境（代わりの書体）に依る**。ゲームの書体（barlow semi condensed）に和文の字は無く、CSS の代わりの書体（Hiragino Sans、Yu Gothic、Noto Sans JP など。019 §4.4）が使われる。macOS の Chromium と CI の Linux の Chromium では書体が違い、字の幅・行の高さが変わるので、縮めた数・切れた数も変わりうる。出力に、実際に使われた書体（Chromium の `CSS.getPlatformFontsForNode`）と字の幅を出す。数を比べるときは同じ環境で測る。
- `preview:check` は CI（`.github/workflows`）では走らせていない（Chrome と Playwright が要る手元の検査）。
- 所属名・語（`Game.js` の `_()` が持つもの）は CSV に無いので英語のまま。

`check-board.mjs` の選択パネル・付加カードの検査（024）: `4p-abyss-select-deck` などで、選択パネルが場所ごとの段と見出し（枚数が候補の数と一致）で、面の上に札が無く、整備場の横向きが面の外の `Sideways` になる。`4p-abyss-select-flip` で、パネルに 2 枚（2 枚目が `amuletBack`）と見出し `Now`・`After flipping`。`4p-abyss-attached-many`（1440×900・390×844）で、どの付加カードも帯の 80 % 以上が別のカードに覆われていない。

`check-pick-groups.mjs`（024 §7.2・I-83。`4p-abyss-pick-places`）: 選択パネルの場所ごとのまとまりが、広い画面（1920×1080・1366×768）で 1 段に並んで高さが変更前の半分以下、狭い画面（390・360 px）ではみ出さず途中で分かれない、1 か所に幅を超える枚数があれば中で折り返す、選ぶ・上限・閉じる・場所の情報が無いパネルが今までどおり。`preview:check` の最後。

`check-board.mjs` の探査列の補充の検査（`4p-row-refill`）: 補充・追加したカードが通知の `slot` の位置（探査山札の側の隣）に入る、列に穴が無い、スロット 0 が遠い端のまま、広範囲レーダーの追加が最大のスロット番号 + 1（探査山札のいちばん隣）に出る。アニメーションを切った（既定）ときと `animations=1` のときで、各行の最終の配置（スロット・カード・位置）が同じことを比べる。崩れ方が実行ごとに変わる不具合（I-26c。`setup()` の animation が走ったまま `rowCompacted` が同じカードを動かす）があったので、アニメーションありの比較は `--repeat N` 回（既定 3）くり返し、全ての行で一致を要求する。

`check-board.mjs` の 2 人用の AI の検査（`2p-prep-ai`・`2p-explore-ai`・`2p-end-ai-lost`。360・768・1280 px）: AI の領域がある（いつも最後）、「AI」のバッジの文字、AI のパネルに数値、ページ・盤面が横にはみ出さない、ダイスの出目の文字（1〜6）と 32 px、AI の手番の強調が AI の領域だけで、ステータスバーが「AI is exploring」で操作ボタンなし、「Both players scored less than the AI」の文。通知（N40・N42）での更新、`automata=noelement` の代わりの形、3〜4 人に AI の部品が出ないことも確かめる。
