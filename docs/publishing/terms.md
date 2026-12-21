# 英語の用語の表（BGA の画面・ログ）

画面・ログ・状態の説明・ツールチップ・統計・オプションの英語は、この表の語に揃える（仕様書 019 §8、015 No.15）。
一次情報は改訂版の `data/en/terms.csv`（revision リポジトリ）。「案」の語は暫定で入れ、`terms.csv` で変わったら直す。
`terms.csv` と仕様書 019 §8.1 の表が食い違うときは `terms.csv` を正とする（食い違いは末尾）。

文言の決まり（BGA の翻訳の決まり。<https://en.doc.boardgamearena.com/Translations>）:

- 文は 1 つの文字列にして、変わる値は `${}` の引数で入れる（文字列を連結しない）。
- 選択肢の名前（Draw・Stop）は大文字で始める。用語（Power・Cost・Fame・Output）は文中でも大文字で始める。
- ボタン・見出しに終止符を付けない。文には付ける。
- カードの名前を文に入れるときは、文字で書かず `${card}`（JS は `cardInfo` の訳済みの名前。PHP は `card_name` と `i18n`）で入れる。
- 識別子（変数名・クラス名・CSS のクラス名・通知名・統計 ID）は変えない。`charm` を含むものも。
- 日本語で遊ぶ人が読む文（画面・ルール概要）では「発動タイミング」と書く。仕様書・コードの議論では「発動条件」のまま（2026-12-21 に作者が決定。説明書に合わせた）。

## 用語の表

| 概念 | 日本語 | 英語 | `terms.csv` | BGA での採用 | 主な場所 |
| --- | --- | --- | --- | --- | --- |
| 準備場 | 準備場 | rig | 決定 | そのまま | 状態の説明（banish a card from your rig）、パネルの Rig size |
| 準備枚数 | 準備枚数 | rig size | 決定 | そのまま（パネル・aria-label は Rig size） | パネル |
| 山札 | 山札 | deck | 決定 | そのまま | 状態の説明、ログ、ボタン（View my deck）、オプション 102 |
| 自分のカード全体 | デッキ | your cards | 決定 | そのまま。「Final deck」は Final cards、統計は Cards with …（deck は山札だけを指す） | 最終のカード一覧、同点処理、統計 |
| 除外 | 除外 | banish | 決定 | そのまま | 状態の説明、ボタン、ログ、統計 |
| 除外場 | 除外場 | the void | 決定 | そのまま | 除外場の見出し・一覧 |
| 獲得 | 獲得 | gain | 決定 | そのまま。「無料で獲得」は gain for free | 状態の説明、ボタン、ログ、統計 |
| 獲得時 | 獲得時 | On Gain | 決定 | そのまま | 拡大表示の凡例 |
| 探査 | 探査 | explore | 決定 | そのまま（カードを探査する）。ログは `explores ${card_name}` | 状態の説明、ボタン、ログ |
| 探査列 | 探査列 | the row | 決定 | そのまま | ログ、状態の説明 |
| 探査山札 | 探査山札 | supply pile | 決定 | そのまま。コスト別は Cost N supply pile | 状態の説明、ボタン、ログ、aria-label |
| 探査場 | 探査場 | space | 案 | 見出しだけ Explore space（U-13。「Explore」系を残す） | aria-label |
| 探査力 | 探査力 | Power | 決定 | そのまま | 拡大表示、パネル、状態の説明 |
| 探査コスト | 探査コスト | Cost | 決定 | そのまま。数値は `Cost 8` の形 | 同上、最終ラウンドの文 |
| 名声 | 名声 | Fame | 決定 | そのまま | パネル（Total Fame）、ログ |
| 探査出力 | 探査出力 | Output | 決定 | そのまま | パネル、状態の説明、ログ、統計 |
| 探査手番 | 探査手番 | turn（explore turn） | 決定 | そのまま。順は Turn order | パネル、ログ、統計 |
| ラウンド | ラウンド | round | 決定 | そのまま | ログ |
| 準備フェイズ | 準備フェイズ | Prep phase | 案 | 画面に出る文言には使っていない | なし |
| 探査フェイズ | 探査フェイズ | Explore phase | 案 | 暫定で採用（ログ） | ログ |
| 準備（動詞） | 準備する | prep | 決定 | そのまま（preps） | ログ |
| 準備選択 | 準備選択 | choice | 決定 | そのまま。値は Draw・Stop（大文字） | 状態の説明、ログ、統計 |
| ドロー・ストップ | ドロー・ストップ | Draw・Stop | 決定 | そのまま | ボタン、状態の説明、ログ |
| 準備失敗 | 準備失敗 | bust | 決定 | そのまま。初版の「Sideways（横向き）」の文言を置き換える | ログ、パネル、aria-label、拡大表示の状態 |
| 準備終了した人 | 準備終了 | stopped | 決定 | そのまま。パネルのタイトルは Stopped or bust（準備終了と準備失敗の両方を表すため） | パネル |
| 補充 | 補充 | Refill | 決定 | そのまま（ログの「card(s) … added to the row」は補充の結果の説明。Refill の語は使っていない） | ログ |
| 引き直し | 引き直し | redraw | 決定 | そのまま | ボタン（Return and redraw） |
| 交換 | 交換 | swap | 決定 | そのまま | 状態の説明、ボタン、ログ |
| 公開 | 公開 | reveal | 決定 | そのまま | ログ |
| 探索 | 探索 | search for | 決定 | そのまま | ログ |
| お守り | お守り | Amulet | 決定 | そのまま。ログも `flips the Amulet to ${card_name}`（文中でも大文字）。カード名は … Charm（Safe Voyage Charm・Ward Charm） | パネル（aria-label）、オプション 100 |
| 国旗・乗組員 | 国旗・乗組員 | Flag・Crew | 決定 | そのまま | 拡大表示の凡例 |
| 初期探査船 | 初期探査船 | Starter Ship（Ship） | 決定 | カード名はそのまま | カード名 |
| 所属 | 所属 | affiliation | 決定 | カードの所属のアイコン全部（領域 ＋ お守り ＋ Unknown。2026-12-19 の `terms.csv` の決め）。画面の文言には使っていない。カードの文では、135・A140 の「所属の種類」を「宙域の種類」に改めた（下の宙域） | なし |
| 宙域 | 宙域 | region | 決定 | 地球〜深淵の 6 つ（2026-12-17 に追加）。カードの文（135「+1 [Power] per region type in your rig (max 3 [Power]).」・A140）に出る。画面の文言には使っていない | カード文 |
| 領域 | 領域 | domain | 決定 | 宙域 ＋ 聖域・禁域の 8 つ（2026-12-19 に追加）。聖域・禁域は CREW & DUAL のカードにだけあるので、STANDARD・ABYSS の画面には出ない | なし |
| 地球 | 地球 | Earth | 決定 | そのまま | 拡大表示、統計 |
| 太陽系 | 太陽系 | Solar System | 決定 | そのまま | 同上 |
| 天の川銀河 | 天の川銀河 | Milky Way | 決定 | そのまま | 同上 |
| おとめ座銀河団 | おとめ座銀河団 | Virgo Cluster | 決定 | そのまま（トークンは `[Virgo]`。文言は Virgo Cluster） | 同上、同点処理 |
| ラニアケア超銀河団 | ラニアケア超銀河団 | Laniakea | 決定 | そのまま | 同上 |
| 未確認帯域 | Unknown | Unknown | 決定 | そのまま。初版の「Unknown Region」を置き換える | 状態の説明、最終ラウンドの文、同点処理、統計 |
| ドロー時 | ドロー時 | On Draw | 決定 | そのまま | 拡大表示の凡例、ログ |
| 探査力変動 | 探査力変動 | Power Change | 決定 | そのまま | 同上 |
| 名声変動 | 名声変動 | Fame Change | 決定 | そのまま | 同上 |
| 探査開始時 | 探査開始時 | Explore Start | 決定 | そのまま | 同上 |
| 探査中 | 探査中 | Exploring | 決定 | そのまま。初版の While Exploring・On Exploring を置き換える | 同上、状態の説明（Exploring effects） |
| 優先度 | 優先度 | priority | 案 | 暫定で採用（拡大表示の凡例の Priority N） | 拡大表示の凡例 |
| 勝利（Unknown 獲得） | 勝利 | gain / win | 決定 | 同点処理は「Unknown gained」 | gameinfos、統計 |
| 全員 | 全員 | everyone | 決定 | そのまま | ログ |
| AI（2 人用の 3 人目の席） | AI | AI | 案 | そのまま。名前は AI、見出しのバッジも AI（020 §5-2・§6-6）。文は「AI is exploring」「AI rolled ${die} with ${count} cards in rig: ${choice}」 | 見出し、パネル、状態の説明、ログ、ダイスの説明 |
| ダイス・出目 | ダイス・出目 | die・roll（rolls） | 案 | AI のダイスの表示（出目は数字）。ログは `${player_name} rolls ${die} (${prep_count} cards in rig): ${choice_label}` | ログ、ダイスの aria-label・ツールチップ |
| 2 人とも AI に負け | 両者が AI に負け | Both players scored less than the AI | 案 | 結果の段の見出しとログ（`${ai_fame} Fame` を添える） | 結果、ログ |
| 整備場・整備 | 整備場・整備 | dock（名詞・動詞） | 決定 | そのまま（ABYSS のカードの効果文に出る。画面の文言は I-64 から） | カードの効果文 |
| 整備場の見出し・向き | 整備場・縦向き・横向き | Dock・Upright・Sideways | 案 | 見出し `Dock`＋枚数、`N sideways`。状態の行は `In your dock · Sideways: not shuffled into your deck this Return phase`／`In your dock · Upright: will be shuffled into your deck at the next Return phase`。ログは `${player_name} turns ${card_name} sideways in their dock`・`… upright in their dock`（他人の整備場は `In the dock of ${name} · …`。翻訳の文字列にアポストロフィを入れない）。準備失敗の Bust とは別の状態で、必ず「dock」を前置する。古い用語の検査（`check-board.mjs`）は、この形の Sideways / Upright だけを許す | 整備場・一覧・拡大表示・aria-label |
| 止められた人の印 | 探査中の効果を止められた人 | `Effects stopped`（印の文字）・`Its Exploring effects are stopped this round`（説明） | 案 | 探査中の発動条件は Exploring（Explore ではない）に揃える | プレイヤーパネル |
| 整備場の一覧 | — | `Dock of ${name}`・`In the order they were docked, from the left.`・`Show all ${count} cards in the dock`・`Docked effects work while the cards are here.` | 案 | 「+N」の札から開く一覧と、見出しのツールチップ | 整備場 |
| 効果の選択の場所の見出しと文字 | — | 見出し: `In your rig (${count})`・`In your deck (${count})`・`Gained (${count})`・`Face down (${count})`・`In your dock (${count})`・`In the void (${count})`。面の外の文字: `Sideways`・（assign のみ）`In deck`・`In rig`・`In dock`・`In dock · Sideways`・`Gained`・`Face down`・`In the void`。A111 の確認の見出し: `Now`・`After flipping` | 案 | 状態 27 の選択パネル。場所ごとの段の見出し（場所の名前と枚数）と、カードの下（面の外）の文字。面の上に札は重ねない（024 §7）。dock の向きは「dock · Sideways」か語だけの形（古い用語の検査が許す） | 選択パネル |
| 効果の選択の文 | — | `${you} may dock up to ${count} card(s) from your deck`・`Waiting for ${player} to resolve ${card}` など | 案 | 一覧は 022 §8-3b | ステータスバー |
| 効果の選択の行き先・順（I-68） | — | `Dock`・`Banish`・`Top of deck`・`Bottom of deck`・`Put it there`・`Resolve this effect`・`Switch to Draw`・`Stay stopped`・`Effects stopped` | 案 | `assign` のボタン・`order` の確定・ストップ → ドロー・止められた人の印。一覧は 022 §8-3c | ステータスバー・プレイヤーパネル |
| 帰還整備 | 帰還整備 | Return Dock | 決定 | そのまま。凡例・状態の行（`Return Dock: moves to your dock at the start of the Return phase`。案）。任意の帰還整備の確認は `${you} may dock ${card} at the Return phase`（Return だけで終えない） | 拡大表示の下の欄・ステータスバー |
| 効果の選択の補助の語 | — | `Keep this order`・`Use the effect`・`Revealed from the top of the deck`・`Turn the card in your dock sideways` | 案 | 順の確定・任意の効果のボタン・山札の上の札・向きを変える選択。「Return effect」は On Return の効果を指す | ステータスバー・選択パネル |
| 帰還時 | 帰還時 | On Return | 決定 | そのまま | 拡大表示の凡例 |
| 整備時 | 整備時 | On Dock | 決定 | そのまま | 同上 |
| 除外時 | 除外時 | On Banish | 決定 | そのまま | 同上 |
| 整備中(〜) | 整備中 | Docked (…) | 決定 | `Docked (On Draw)` の形（中の発動条件を括弧に入れる。案）。中の条件が無い（ずっと働く）ものは `Docked (always)`（案） | 同上 |
| お守りの強弱の名札 | お守り（強）・お守り（弱） | Strong Amulet・Amulet | 案 | 名札は 5〜6 人のときだけ。ツールチップは `Strong Amulet: its holder goes first among ties, and effects resolve starting from its holder.`／`Amulet: at the Return phase it goes to the player with the second lowest Output, and the Strong Amulet to the lowest.`（アポストロフィを使わない。022 §7・U-06） | お守りの名札 |
| ゲームオプション（ABYSS・5〜6 人） | 拡張・コスト 10 の探査山札・探査カードの選び方・強のお守りの面 | Expansion・Cost 10 supply pile (Abyss)・Card selection・Strong Amulet side。値は `STANDARD only`・`STANDARD + ABYSS`・`No`・`Yes`・`From all cards`・`Prefer ABYSS`・`Send-off Charm`・`Fortune Charm` | 案 | 021 §12-1・§12-3 のとおり（`gameoptions.jsonc` の 103〜106）。`tmdisplay` は既定でない値にだけ付ける: `ABYSS`・`No Cost 10 supply pile`・`ABYSS preferred`・`Fortune Charm`。隠れたときの文は `ABYSS and the Cost 10 supply pile are always used with 5 or 6 players.`。アポストロフィ・引用符を使わない | ゲームオプション 103〜106 |
| 準備中 | 準備中 | Prepping | 案 | 暫定で採用（`Docked (Prepping)`。アイコンは無い） | 同上 |
| 深淵 | 深淵 | Abyss | 決定 | そのまま（所属名・`[Abyss]`） | カード面の所属名・効果文 |
| 語（ABYSS） | 任意・最大 | ANY・MAX | 案 | 画像に重ねる語。英字のまま（`LAST`・`R≧2` と同じ扱い） | カード面 |
| 探査船 | 探査船 | Ship | 決定 | `[Ship]` のアイコンの読み上げ名 | 効果文 |
| 国家など（5C・DUAL・CREW の語） | — | 5A の画面に出ない | 案 | 使わない | なし |

## カード名を引数にする文

次の文は、カード名を文字で書かず `${card}`（JS）の形にして、`cardInfo` の訳済みの名前を入れる。名前が付け替わっても文を直さなくてよい。

| 文 | カード | JS の定数（`Game.js` の `CARD_TYPE_ID`。値は PHP の `CardKey::typeId()`） |
| --- | --- | --- |
| `${you} must Draw (${card})` | Big Bang Seed・Memory Album | `bigBangSeed`・`memoryAlbum` |
| `${you} must Stop (${card})` | Safety Lock | `safetyLock` |
| `${radar}: …`・`${map}: …`（探査中の効果の状態の説明・ボタン） | Wide-Area Radar・Local Map | `wideAreaRadar`・`localMap` |
| `Locked by ${card}: other players cannot gain this card` | Laser Sight | `laserSight` |
| レーザーサイトの語は lock に揃える（ボタン `Lock the selected card`、履歴 `${player_name} locks ${card_name} for this round`。reserve は使わない。2026-12-21、作者） | Laser Sight | `laserSight` |

PHP のログは、もとから `${card_name}`・`${source_name}` と `i18n` の形で、カード名を文に埋め込んでいない。

## `terms.csv` と仕様書の食い違い

- 仕様書 018 N-8 は「Virgo Cluster → Virgo」と書くが、`terms.csv`（所属）と 019 §5.1 は **Virgo Cluster**。文言は `terms.csv` に従い **Virgo Cluster**（トークンの `[Virgo]` はそのまま）。
- 仕様書 019 §8.1 は、探査場を「Explore」系で残す提案。`terms.csv` は space（案）。見出しだけ **Explore space** とした（U-13）。
- 仕様書 019 §8.1 は「ドロー時 = On Draw」などを「発動条件の名前」とするが、`terms.csv` は発動条件に **Game Start・Prep Start・Prepping・Event Reveal・Instant・Constant** も持つ（案。5A の STANDARD のカードに無い）。使わない。
- 初版の `Wide-Area Radar` の文の「explore costs」は、`terms.csv` の `Cost` に合わせて「Costs」とした。
