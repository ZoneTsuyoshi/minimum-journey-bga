# 025: BGA 版の遊び方動画（英語）

| 項目 | 内容 |
| --- | --- |
| ステータス | Implemented（2026-12-24 に動画が完成し、公開した。構成と話し手は作者の回答 2026-12-24。台本の文面はメインエージェントが決めた） |
| 対応タスク | T-032 |
| 作成日 | 2026-12-24 |
| 関連仕様書 | 016（改訂版のルール）、018（改訂版のエンジン）、019（カード面と UI）、020（2 人用 AI ルール） |

## 目的

BGA の Public Alpha が許可された（2026-12-24、作者から）ので、alpha reviewer 向けに、ルールと操作を 1 本で説明する英語の動画の内容と作り方を決める。
中心は、そのまま音声合成と収録に使える英語台本である。
形式は、作者の別のゲーム PROJECT EDGEWORTH の BGA 版の遊び方動画（2026-12-23 完成）に合わせる。

## スコープ

- 対象: 動画の構成、英語台本（日本語訳つき）、画面の構成、BGA Studio での収録の手順、編集と音声、納品物と公開
- 対象外
  - 動画の制作そのもの（tasks.md の I-87）
  - 初期設定以外のゲームオプションの説明（ABYSS と 2 人戦は、最後の章で触れるだけにする）
  - 日本語版の動画
  - 動画・音声・収録素材・制作の道具をこのリポジトリに入れること

## 仕様

### 1. 作者の承認（2026-12-24）

作者が承認したのは、約 5 分の構成案（BGA Studio の実画面、合成音声、英語字幕）と、次の 3 点の変更である。
**台本の 1 行ずつの文面は、作者はまだ見ていない。** 文面はメインエージェントに任されているものとして進め、完成した動画で確認してもらう。

1. 最後の章（2 人戦の AI・ABYSS・締め）の前に、カードの発動タイミングを例のカードで説明する章（第 7 章）を入れる。
2. 完成後の公開も、メインエージェントが作者のブラウザで、だんじり協奏曲のアカウントから行う。
3. 話し手は、乗組員カード 102-1 の Alice（アリス）と 102-9 の Brian（ブライアン。絵は左右反転）にする。前例の話し手 2 人は別作品の登場人物なので使わない。

### 2. 動画の基本

- 話し手は 2 人の会話にする。
  - Brian: 学ぶ人。視聴者の席。字幕の帯の左
  - Alice: 説明する人。字幕の帯の右
- 卓は 4 人（Brian、Alice、Jesse、Koki）で、ゲームオプションはすべて既定にする（`src/gameoptions.jsonc`）。第 8 章の 2 人の卓（70 行）と卓の設定の画面（71 行）だけは別に撮る。
- 画面は Brian の席から見せる。
- 画面に出る本当のアカウント名は、収録のときに表示だけ Brian / Alice / Jesse / Koki に差し替える。サーバーの値は変えない。
- 例のカードは、作者が日本語のルール説明動画の台本で決めた 5 枚（2026-12-23）にする。

| 発動タイミング | カード | 日本語名 | 番号 |
| --- | --- | --- | --- |
| On Draw | Lean Dev Manual | 効率的な開発マニュアル | 110 |
| Power Change | Patriot Robot | 愛国ロボット | 117 |
| Exploring | Rough Map | 大まかな地図 | 141 |
| On Gain | Dust Vacuum | 粉塵バキューマ | 136 |
| Fame Change | Solar Array | 太陽光発電設備 | 124 |

### 3. 画面の構成

- 1920×1080、30fps。
- 上の 1920×930 に BGA の画面、下の 1920×150 に字幕と話し手の帯を置く。帯が BGA の画面を隠さないように、ビューポートを 1920×930、`deviceScaleFactor` を 2 にして撮る。
- 帯は Brian を左、Alice を右に置いて 2 人を向かい合わせ、両方を常に出して、聞いている側を暗くする。
- 話し手の絵は、乗組員カードの絵を使う。Alice は 102-1、Brian は 102-9 を左右反転する。`src/img/cards_zoom_start.webp`（横 6 セル）の 0 始まりで 6 番目と 14 番目のセルが、この 2 枚である（絵を開いて確かめた。2 枚とも元の絵は左を指している）。
- 話し手の色は、作者の説明書の例の人の色にする。

| 話し手・席 | 色 |
| --- | --- |
| Alice | `#6CC4F0` |
| Brian | `#FF8CDB` |
| Koki | `#F0A830` |
| Jesse | `#E2DA5A` |

- 説明する場所へ拡大・移動する。撮影の解像度が 2 倍なので、2 倍までは画質を落とさずに拡大できる。
- カーソルの動きとクリックの波紋は、撮影の後に描く。
- 字幕は 2 行までに収める。

### 4. 章と時間

語数は、英数字の連なりを 1 語とし、アポストロフィの短縮形と `{…}` も 1 語として、台本の英語からスクリプトで数えた。
開始時刻は、前例の実績の 154 語/分（行の間を含む）で計算した目安である。
YouTube の章の時刻は、合成した音声の長さから求めた値を使う。

| 章 | 開始 | 題 | 行数 | 語数 |
| --- | --- | --- | --- | --- |
| 1 | 0:00 | The goal and your first table | 7 | 139 |
| 2 | 0:54 | Finding your way around | 10 | 173 |
| 3 | 2:02 | Prep: Draw or Stop | 11 | 182 |
| 4 | 3:12 | Output and turn order | 6 | 88 |
| 5 | 3:47 | Explore | 7 | 117 |
| 6 | 4:32 | Return, the end and scoring | 7 | 129 |
| 7 | 5:23 | Reading a card: when effects work | 18 | 275 |
| 8 | 7:10 | Last tips | 8 | 116 |
| 合計 | — | — | 74 | 1219 |

全体の長さの目安は約 7 分 55 秒で、最初の構成案の「約 5 分」より長い（未確定事項 No.1）。
話者ごとの語数は Alice 1040 語、Brian 179 語（Brian 14.7%）。最長の行は 32 語。

### 5. 台本

#### 5.1 台本の決まり

- `{…}` は卓ごとに変わる値である。収録後に画面の実際の値へ置き換える。文の構成は変えない。台本にあるのは `{card}`・`{card2}`（カード名）、`{power}`（引いたカードの探査力）、`{output}`（探査出力）。
- 英語の列は、読み上げと字幕の原文である。照合で見つけた食い違い（未確定事項 No.2〜10）は、直してある。
- ボタンと見出しの名前は、画面の文字と同じ綴りにする。
- 画面の列の矢印（→）は操作の順を示す。

#### 5.2 本文

#### 第 1 章 0:00 The goal and your first table

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 1 | Alice | Welcome to MINIMUM JOURNEY on Board Game Arena. This video covers the rules and the controls together, so you can go straight into your first game. | Board Game Arena 版 MINIMUM JOURNEY へようこそ。この動画ではルールと操作をまとめて説明するので、見終わったらすぐに最初のゲームを始められます。 | 終盤の卓の上にタイトル。ゆっくり拡大 |
| 2 | Brian | I've never played it. What's the game about? | 遊んだことがありません。どんなゲームですか。 | 同じ |
| 3 | Alice | You're racing into deep space. Each round, you flip cards from your own deck to build up Power, and use it to gain a new card. | 深宇宙へ進む競争です。毎ラウンド、自分の山札からカードをめくって探査力を稼ぎ、その力で新しいカードを 1 枚獲得します。 | 準備場 → パネルの探査出力 → 探査列から移るカード |
| 4 | Alice | Most cards are worth Fame, shown on the gold star. When the game ends, the player with the most Fame wins. | ほとんどのカードには名声があり、金色の星に書かれています。ゲーム終了時に名声がいちばん多い人の勝ちです。 | 2〜3 枚のカードの金色の星 |
| 5 | Brian | So I flip cards, gain a better one, and shuffle it into my deck? | つまり、カードをめくって、もっと良いカードを獲得して、山札に混ぜるんですね。 | 自分の領域 |
| 6 | Alice | Exactly. Each round has three phases: Prep, Explore and Return. A game takes about 20 to 30 minutes. | そのとおりです。各ラウンドは準備、探査、帰還の 3 つのフェイズです。1 ゲームは 20〜30 分ほどです。 | 図: 3 つのフェイズを横に並べる |
| 7 | Alice | When you create a table, keep the game options at their defaults for your first game. Here we have four players: you, me, Jesse and Koki. | 卓を作るとき、最初のゲームはゲームオプションを初期設定のままにしてください。今回は 4 人で、あなた、私、Jesse、Koki です。 | 卓の作成画面のオプション → 4 人のプレイヤーパネル |

#### 第 2 章 0:54 Finding your way around

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 8 | Brian | Where do I look first? | 最初にどこを見ればいいですか。 | 卓の全景（第 1 ラウンド） |
| 9 | Alice | Start at the top. This bar tells you what you need to do, and it holds the buttons. | まず上です。このバーに今やることが出て、ボタンもここに並びます。 | ステータスバー |
| 10 | Alice | Below it is the Explore space. It has four rows of cards, at Cost 2, 4, 6 and 8, and each row has its own face-down supply pile. | その下が探査場です。コスト 2、4、6、8 の 4 つの列があり、列ごとに裏向きの探査山札があります。 | 4 つの列、次に 4 つの探査山札 |
| 11 | Alice | This special card is Unknown. It costs 10, and once someone gains it, that round is the last. | この特別なカードは Unknown（未確認帯域）です。コストは 10 で、誰かが獲得すると、そのラウンドが最後になります。 | Unknown |
| 12 | Alice | Here is your own area: your deck, and the cards you flip, which are called your rig. | ここがあなたの領域です。山札と、めくったカードがあります。めくったカードの置き場を準備場と呼びます。 | 自分の領域（山札、準備場） |
| 13 | Brian | And what are the numbers on a card? | カードの数字は何ですか。 | 探査列の 1 枚 |
| 14 | Alice | The number at the top left is the Cost. The gear is Power, and the star is Fame. The card's effect is written near the bottom. | 左上の数字が探査コストです。歯車は探査力、星は名声です。カードの効果は下の方に書かれています。 | 探査コスト、探査力、名声、効果を強調 |
| 15 | Alice | Point at a card for a moment, and a large version with the full text appears. On a touch screen, tap the card. If it can be selected, press and hold instead. | カードに少しカーソルを合わせると、全文つきの拡大表示が出ます。タッチ画面ではカードをタップします。選べるカードの場合は、長押ししてください。 | ホバー → 拡大表示 |
| 16 | Brian | What do I start with? | 最初は何を持っていますか。 | 自分の山札 |
| 17 | Alice | A Flag, two Crew and a Starter Ship. Everyone starts with the same four cards. | 国旗 1 枚、乗組員 2 枚、初期探査船 1 枚です。全員が同じ 4 枚で始めます。 | 初期カード 4 枚の大写し |

#### 第 3 章 2:02 Prep: Draw or Stop

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 18 | Alice | First comes the Prep phase. Everyone chooses Draw or Stop, secretly and at the same time. | まず準備フェイズです。全員が、ドローかストップかを、秘密に同時に選びます。 | Draw / Stop のボタン |
| 19 | Brian | I'll press Draw. | ドローを押します。 | Draw を押す |
| 20 | Alice | You can change your choice until everyone has chosen. Then all the choices are revealed together. | 全員が選び終えるまでは、選び直せます。そのあと、全員の選択が一度に公開されます。 | ステータスバーの文 "You can change your choice until everyone has chosen" |
| 21 | Alice | If you chose Draw, the top card of your deck goes into your rig, face up. Then you choose again. | ドローを選ぶと、山札の一番上のカードが表向きで準備場に置かれます。そして、また選びます。 | 引いたカード |
| 22 | Brian | I drew my {card}, so I have {power} Power. | {card} を引いたので、探査力は {power} です。 | 引いたカードとパネル |
| 23 | Alice | If you chose Stop, you're done for this phase. If anyone drew, your top card also goes beside your rig, face down. It doesn't add to your Output or your rig size. | ストップを選ぶと、このフェイズのあなたの準備は終わりです。誰かがドローしていれば、山札の一番上のカードを準備場の横に裏向きで置きます。探査出力にも準備枚数にも数えません。 | ストップした人と裏向きのカード |
| 24 | Brian | Then why not just keep drawing? | それなら、ずっとドローし続ければいいのでは。 | 自分の山札 |
| 25 | Alice | Because of the most important rule in the game. If you're the only one who draws, you bust. | このゲームでいちばん大事なルールがあるからです。ドローしたのがあなただけだと、準備失敗になります。 | 準備失敗の瞬間（3 人がストップ、1 人がドロー） |
| 26 | Alice | The card you drew turns sideways, so its Power and effects are ignored. Your Output is cut in half, rounded down, and the Prep phase ends for everyone. | 引いたカードは横向きになり、探査力と効果は無視されます。探査出力は半分（端数切り捨て）になり、全員の準備フェイズが終わります。 | 横向きのカード、パネルの "÷2" |
| 27 | Brian | So I need to guess whether anyone else will draw again. | つまり、ほかの誰かがまたドローするかを読まないといけないんですね。 | ほかの人のパネル |
| 28 | Alice | That's the heart of the game. And if everyone still choosing picks Stop, nobody draws and nobody busts. The Prep phase just ends. | そこがこのゲームの核心です。そして、まだ選んでいる人の全員がストップを選ぶと、誰もドローせず、誰も準備失敗になりません。準備フェイズが終わるだけです。 | 全員がストップした状態 |

#### 第 4 章 3:12 Output and turn order

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 29 | Alice | Now add up the Power in your rig. That's your Output, and the game counts it for you. | 次に、準備場の探査力を合計します。これが探査出力で、ゲームが数えてくれます。 | 準備場 → パネルの探査出力 |
| 30 | Alice | One player also holds the Amulet. This one adds 1 Power from round two on. | また、誰か 1 人がお守りを持っています。このお守りは、第 2 ラウンドから探査力を 1 足します。 | お守りと持ち主 |
| 31 | Brian | Who explores first? | 誰が最初に探査するんですか。 | 4 つのパネル |
| 32 | Alice | The player with the smallest rig. A sideways card counts toward your rig size, but a face-down card doesn't. | 準備場の枚数がいちばん少ない人です。横向きのカードは準備枚数に数えますが、裏向きのカードは数えません。 | パネルの準備枚数、#1〜#4 |
| 33 | Alice | If that's a tie, the lower Output goes first. If it's still a tie, go clockwise from the Amulet holder. | 同じなら、探査出力が低い人が先です。それも同じなら、お守りの持ち主から時計回りです。 | 準備枚数が同じ 2 人のパネル |
| 34 | Brian | So a small rig goes early, and a big one reaches further. | つまり、準備場が小さいと先に動けて、大きいと遠くまで届くんですね。 | #1 と #4 |

#### 第 5 章 3:47 Explore

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 35 | Alice | On your turn, you can gain one card whose Cost is no higher than your Output. | 自分の手番では、探査コストが自分の探査出力以下のカードを 1 枚獲得できます。 | 選べるカードが光る |
| 36 | Brian | My Output is {output}. I'll click {card2}, then Explore. | 私の探査出力は {output} です。{card2} を押して、Explore を押します。 | カードを押す → Explore を押す |
| 37 | Alice | You'll shuffle it into your deck at the end of the round. Your Output isn't spent. It's a limit, not money. | そのカードは、ラウンドの終わりに山札に混ぜます。探査出力は支払いません。お金ではなく、上限です。 | 自分の領域の獲得したカード |
| 38 | Brian | Can I also take a card from a face-down pile? | 裏向きの探査山札からも取れますか。 | 探査山札 |
| 39 | Alice | Yes. Click the pile, then Explore, and you gain its top card. It's revealed when you press Explore, and you can't undo that. | はい。探査山札を押して Explore を押すと、一番上のカードを獲得します。カードは Explore を押したときに公開され、取り消せません。 | 探査山札を押す → バーの確認の文 |
| 40 | Alice | If you don't want a card, press Pass. If nothing is within your Output, the game passes for you. | 欲しいカードがなければ、Pass を押します。探査出力の範囲に何もないときは、自動でパスになります。 | Pass |
| 41 | Alice | The rows aren't refilled until the end of the round, so going first gives you the widest choice. | 列はラウンドの終わりまで補充されないので、先に動くほど選択肢が多くなります。 | 列の空いた場所 |

#### 第 6 章 4:32 Return, the end and scoring

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 42 | Alice | The Return phase runs by itself. The Amulet goes to the player with the lowest Output. | 帰還フェイズは自動で進みます。お守りは、探査出力がいちばん低い人に移ります。 | クリップ: お守りが移る |
| 43 | Alice | Then everyone shuffles all of their cards into a new deck, and the rows are refilled. | そのあと、全員が自分のカードをすべて混ぜて新しい山札にし、列が補充されます。 | クリップ: 回収と補充 |
| 44 | Brian | How does the game end? | ゲームはどう終わるんですか。 | Unknown とコスト 8 の探査山札 |
| 45 | Alice | In two ways. Someone gains Unknown, or the Cost 8 supply pile runs out. The round when that happens is the last one, and a message lets you know. | 2 通りあります。誰かが Unknown を獲得するか、コスト 8 の探査山札がなくなるかです。それが起きたラウンドが最後のラウンドで、メッセージで知らされます。 | バナー "This is the last round: ..." |
| 46 | Brian | So if I gain Unknown, I win? | では、Unknown を獲得すれば勝ちですか。 | Unknown |
| 47 | Alice | Not always. It's worth 10 Fame, but what counts is the total Fame of all your cards. Whoever holds the Amulet at the end gets 1 more. | そうとは限りません。名声は 10 ですが、大事なのは自分の全カードの名声の合計です。終了時にお守りを持っている人は、さらに 1 を得ます。 | 最終のカード一覧と合計 |
| 48 | Alice | If the totals are tied, the player who gained Unknown wins. If nobody in the tie did, fewer Laniakea cards wins, then fewer Virgo Cluster cards, and so on. | 合計が同じなら、Unknown を獲得した人の勝ちです。同点の人の中に獲得者がいなければ、ラニアケア超銀河団のカードが少ない人、次におとめ座銀河団のカードが少ない人、というように決めます。 | 最終のカード一覧の同点処理の欄にホバーし、ツールチップの文を見せる |

#### 第 7 章 5:23 Reading a card: when effects work

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 49 | Brian | Now my deck is full of new cards. How do I know when an effect works? | 山札が新しいカードで増えてきました。効果がいつ働くかは、どうすれば分かりますか。 | 効果を持つカードがある準備場 |
| 50 | Alice | Look at this icon. It's the trigger. The base game has five of them, so let's see one example of each, in the order they come up. | このアイコンを見てください。発動タイミングです。基本ゲームには 5 種類あるので、起きる順に例を 1 枚ずつ見ましょう。 | 大写しのカードの発動タイミングのアイコン → 図: 5 種類の時系列 |
| 51 | Alice | First, On Draw. The effect works when you draw the card in the Prep phase. | 1 つ目はドロー時です。準備フェイズでそのカードを引いたときに効果が働きます。 | 時系列の On Draw が点灯。Lean Dev Manual の大写し |
| 52 | Alice | With Lean Dev Manual, you look at the top card of your deck, then put it back on top or on the bottom. | 効率的な開発マニュアルでは、山札の一番上のカードを見て、上に戻すか下に置きます。 | 効果文を強調。山札とその一番上のカード |
| 53 | Brian | What if I bust with it? | このカードで準備失敗になったら、どうなりますか。 | 横向きの Lean Dev Manual |
| 54 | Alice | Then nothing happens. The effects of a sideways card are ignored. | 何も起きません。横向きのカードの効果は無視されます。 | 同じ |
| 55 | Alice | Second, Power Change. It changes Power while the card is in your rig. | 2 つ目は探査力変動です。準備場にある間、探査力を変えます。 | 時系列の Power Change。Patriot Robot の大写し |
| 56 | Alice | Patriot Robot has 2 Power. With a Flag in your rig, it gets 3 more, so it's worth 5. | 愛国ロボットの探査力は 2 です。準備場に国旗があると 3 増えて、5 になります。 | Patriot Robot と Flag、2 → 5 |
| 57 | Alice | Third, Exploring. It works during your own turn in the Explore phase. | 3 つ目は探査中です。探査フェイズの自分の手番の間に働きます。 | 時系列の Exploring。Rough Map の大写し |
| 58 | Alice | With Rough Map in your rig, every Cost is 1 lower for you if you go first. | 大まかな地図が準備場にあると、あなたが最初の手番なら、すべての探査コストが 1 下がります。 | Rough Map、手番 #1、コスト 6 のカード。6 → 5 は編集で描き足す（ゲームの表示ではないと分かる見た目にする） |
| 59 | Brian | So if I go first with an Output of 5, I can gain a Cost 6 card. | つまり、最初の手番で探査出力が 5 なら、コスト 6 のカードを獲得できるんですね。 | 同じ |
| 60 | Alice | Fourth, On Gain. It works as soon as you gain the card. | 4 つ目は獲得時です。カードを獲得した直後に働きます。 | 時系列の On Gain。Dust Vacuum の大写し |
| 61 | Alice | When you gain Dust Vacuum, you gain another card of Cost 4 or less right away, for free. | 粉塵バキューマを獲得すると、その場で探査コスト 4 以下のカードをもう 1 枚、無料で獲得します。 | Dust Vacuum → 2 枚目のカード |
| 62 | Brian | Two cards in one turn. Nice! | 1 回の手番で 2 枚ですか。いいですね。 | 同じ |
| 63 | Alice | And last, Fame Change. It works when the final Fame is counted. | 最後は名声変動です。最後の名声を数えるときに働きます。 | 時系列の Fame Change。Solar Array の大写し |
| 64 | Alice | Solar Array gives you 1 more Fame for every 2 Solar System cards you own. With four of them, it adds 2. | 太陽光発電設備は、自分の太陽系のカード 2 枚につき名声を 1 増やします。4 枚なら 2 増えます。 | Solar Array（下の効果）と太陽系のカード 4 枚、+2 |
| 65 | Brian | And the dots under the icon? | アイコンの下の点は何ですか。 | 大写しのカードの点 |
| 66 | Alice | They show the priority. When several effects trigger together, the one with more dots goes first. The game sorts that out for you. | 優先度です。複数の効果が同時に働くときは、点が多いものから先に解決します。順番はゲームが処理してくれます。 | Laser Sight（優先度 3）と Lean Dev Manual（優先度 2）を並べ、アイコンの下の点を拡大 |

#### 第 8 章 7:10 Last tips

| No. | 話者 | 英語（読み上げと字幕の原文） | 日本語訳 | 画面 |
| --- | --- | --- | --- | --- |
| 67 | Alice | Some effects ask you to make a choice. Read the bar at the top, then pick a card or press a button. | 効果によっては、何かを選ぶように求められます。上のバーを読んで、カードを選ぶか、ボタンを押してください。 | 卓での効果の選択 |
| 68 | Brian | Can I check what's left in my deck? | 山札に何が残っているかは確認できますか。 | 自分の山札 |
| 69 | Alice | Yes. Press the eye on your deck. The cards are sorted by number, so you won't see the order. | はい。山札の目のボタンを押してください。カードは番号順に並ぶので、山札の順番は分かりません。 | 目のボタン → 一覧 |
| 70 | Alice | With two players, an AI takes the third seat. It rolls a die to choose Draw or Stop. | 2 人で遊ぶときは、AI が 3 つ目の席に入ります。AI はダイスを振って、ドローかストップかを選びます。 | AI のいる 2 人の卓、ダイス |
| 71 | Alice | There's also an expansion called ABYSS, with new cards and a few more rules. With five or six players, it's always used. | ABYSS という拡張もあり、新しいカードといくつかのルールが加わります。5 人か 6 人のときは必ず使います。 | 卓の設定の Expansion |
| 72 | Alice | For your first game, though, the base game is all you need. | でも、最初のゲームは基本ゲームだけで十分です。 | 卓の全景 |
| 73 | Brian | I'm ready. Let's draw! | 準備できました。ドローしましょう。 | 卓の全景 |
| 74 | Alice | Flip your cards, stop just in time, and enjoy the journey. | カードをめくって、ちょうどよいところで止まって、旅を楽しんでください。 | タイトルと公式サイト |

### 6. 根拠

行番号は 2026-12-24 の `main`（8de3af1）のもの。
`js/` は `src/modules/js/`、`php/` は `src/modules/php/`、`rs` は `docs/publishing/rules-summary.md`（英語版）を指す。

#### 6.1 画面の文字と操作

| 台本の行 | 内容 | 根拠（ファイル:行） |
| --- | --- | --- |
| 18〜20 | `Draw`・`Stop` のボタン、選び直しの文、同時の選択 | `js/Game.js:142`、`js/Game.js:147-148`、`php/States/PrepChoice.php:31` |
| 19 | 自分の山札を押してもドローできる | `js/Game.js:11` |
| 15 | 拡大表示: マウスは 0.4 秒のホバー、タッチは 0.5 秒の長押し | `js/Game.js:5574`、`js/Game.js:5586` |
| 15 | タッチで、選べないカードはタップで開く | `js/Game.js:5623` |
| 26 | パネルの `÷2`（探査出力が確定した後に出る）、横向きの説明の文 | `js/Game.js:4414`、`js/Game.js:5729` |
| 29、32 | パネルの現在の探査出力、準備枚数、手番の順 `#1`〜 | `js/Game.js:4381-4385` |
| 36、39 | `Explore`・`Cancel`・`Pass`、確認の文 | `js/Game.js:485-515` |
| 45 | 最後のラウンドのバナーの文 | `js/Game.js:3563`、`js/Game.js:3570`、`js/Game.js:3572` |
| 48 | 同点処理の文（最終のカード一覧の欄のツールチップ） | `js/Game.js:4173-4175` |
| 50〜66 | 発動タイミングの名前、拡大表示の `Priority N` | `js/Game.js:2478-2482`、`js/Game.js:5555` |
| 52 | Lean Dev Manual の 2 つのボタン | `js/Game.js:1425-1426` |
| 67 | 選択の画面（する・しない、カードを選ぶ） | `js/Game.js:1911`、`js/Game.js:1948` |
| 68、69 | 山札の目のボタン、番号順の説明 | `js/Game.js:4232`、`js/Game.js:4240` |
| 69 | 一覧はオプション 102（既定は On） | `src/gameoptions.jsonc:29-35` |
| 71 | オプション `Expansion`（2〜4 人のときに出る） | `src/gameoptions.jsonc:44-59` |

#### 6.2 ルール

| 台本の行 | 内容 | 根拠（ファイル:行） |
| --- | --- | --- |
| 3、4、6 | ゲームの流れ、名声、人数と 20〜30 分、3 つのフェイズ | `rs:47`、`rs:67`、`rs:87`、`rs:107` |
| 10 | 列はコスト 2・4・6・8 | `php/Setup/GameSetup.php:55`、`php/Setup/GameSetup.php:77` |
| 11、47 | Unknown は探査コスト 10、名声 10 | `php/Material/CardDefinitions.php:365` |
| 17 | 初期カードは国旗 1・乗組員 2・初期探査船 1 | `php/Setup/GameSetup.php:189-192` |
| 21、25 | ドローは準備場へ。ドローが 1 人だけなら準備失敗 | `php/Flow/PrepPhase.php:227`、`php/Flow/RoundFlow.php:28` |
| 23、28 | 誰かがドローした回だけ、ストップした人は裏向きの 1 枚を置く | `php/Flow/PrepClassifier.php:121-145`、`php/Flow/PrepPhase.php:271` |
| 26 | 横向き、探査出力の半減（切り捨て） | `php/Flow/PrepPhase.php:286-287`、`php/Flow/ExploreOutput.php:30`、`rs:81` |
| 30 | お守り（既定の面）は第 2 ラウンドから探査力 +1 | `php/Material/CardDefinitions.php:366-367`、`php/Material/CardTexts.php:452`、`php/Flow/PowerMod.php:341` |
| 30 | お守りの最初の持ち主は無作為 | `php/Setup/GameSetup.php:291` |
| 32、33 | 手番の順（準備枚数、探査出力、お守りから時計回り） | `php/Flow/ExploreOrder.php:40`、`php/Flow/ExplorePhase.php:73`、`php/Flow/PriorityOrder.php:62` |
| 35 | 探査コストが探査出力以下なら選べる | `php/Flow/ExploreRules.php:53-72` |
| 40 | 選べるものがなければ自動でパス | `php/Flow/ExplorePhase.php:532-534`、`php/Flow/ExplorePhase.php:711` |
| 41、43 | 列の補充は帰還フェイズ。全カードを山札に混ぜる | `php/Flow/ReturnPhase.php:168`、`php/Flow/ReturnPhase.php:448`、`rs:113` |
| 42 | お守りは探査出力が最小の人へ（同点は手番が遅い方） | `php/Flow/CharmTransfer.php:43`、`php/Flow/ReturnPhase.php:96` |
| 45 | 終了条件（Unknown の獲得、コスト 8 の山札の枯渇。補充で尽きた場合も含む）。そのラウンドで終わる | `php/Flow/ExplorePhase.php:617-621`、`php/Flow/ReturnPhase.php:499-503`、`php/Flow/RoundFlow.php:64`、`rs:117` |
| 47 | 名声は全カードとお守りの合計 | `php/Flow/FinalScorer.php:34-46`、`rs:121` |
| 48 | 同点処理の順 | `php/Flow/FinalScorer.php:137` |
| 50 | 基本ゲームの発動タイミングは 5 種類（`CardDefinitions.php` の STANDARD の定義をスクリプトで数えた） | `php/Material/CardDefinitions.php`、`rs:125` |
| 66 | 優先度は 6 から 1 の順（アイコンの下の点） | `php/Flow/DrawPriorities.php:18`、`rs:85`、[016](016-revised-rules.md) の 115 行目 |
| 70 | 人が 2 人のとき AI が入り、ダイスで選ぶ | `php/Ai/AiSeat.php:36`、`php/Ai/AiDice.php:25` |
| 71 | 5 人以上は ABYSS が必須 | `php/Setup/GameVariant.php:32`、`php/Setup/GameSetup.php:154` |

#### 6.3 カードの数字と文

| 台本の行 | カード | 探査コスト・探査力・名声 | 定義 | 文 |
| --- | --- | --- | --- | --- |
| 17 | Flag / Crew / Starter Ship | 0・0・3 / 0・1・2 / 0・2・1 | `php/Material/CardDefinitions.php:202-204` | 効果なし |
| 52〜54 | Lean Dev Manual | 2・2・2 | `php/Material/CardDefinitions.php:223` | `php/Material/CardTexts.php:121` |
| 56 | Patriot Robot | 2・2・1 | `php/Material/CardDefinitions.php:241` | `php/Material/CardTexts.php:163` |
| 58、59 | Rough Map | 6・3・4 | `php/Material/CardDefinitions.php:309` | `php/Material/CardTexts.php:319` |
| 61 | Dust Vacuum | 6・3・2 | `php/Material/CardDefinitions.php:297` | `php/Material/CardTexts.php:291` |
| 64 | Solar Array（所属は天の川銀河なので、自分は太陽系に数えない） | 4・2・1 | `php/Material/CardDefinitions.php:293` | `php/Material/CardTexts.php:284` |
| 66 | Laser Sight（優先度 3） | 2・2・1 | `php/Material/CardDefinitions.php:214` | `php/Material/CardTexts.php:100` |

14 行と 65 行のカード面の配置（左の縦に探査コスト・探査力・名声、下の効果の欄にアイコンと点）は、`src/img/cards_zoom_start.webp` と `cards_zoom_drift_a.webp`・`cards_zoom_drift_b.webp` の絵を開いて確かめた。

### 7. 収録の手順

#### 7.1 準備

1. BGA Studio の実際の卓で撮る。Studio へのサインインは作者が行う。認証情報は扱わない。パスワードや Cookie はファイルに書き出さない。
2. 卓は Express start で作り、席は作者の開発用アカウントで埋める。ほかの席は `testuser` の枠で操作する。"Play until the end of the game" は使わない（このゲームでは終わらない）。
3. 表示名は画面上だけ Brian / Alice / Jesse / Koki に差し替える（パネル、各自の領域、ログ、ステータスバー、最終のカード一覧、ツールチップ）。後から追加される要素にも効くように、DOM の変化を監視して差し替える。
4. Studio の開発用の表示は、撮影する画面の上で CSS により隠す。
5. 撮る前に画像の読み込みの完了を待つ。`bga-sync` のワークフローがファイルをコピーしている間は、卓を作らず、開かない。
6. 卓のログは、卓が終わると Studio から早めに消えるので、必要な値は撮った直後に控える。
7. 撮り終えたら、ロビーの設定を元に戻す（4 人、STANDARD のみ、Safe Voyage Charm）。

#### 7.2 撮る場面

得点の場面は、実際に最後まで進めた卓で撮る。データベースの書き換えや状態の飛ばしはしない。
カードの引きで局面が作れないときは、ラウンドを進めるか、卓を作り直す。

| 場面 | 行 | 必要な局面 |
| --- | --- | --- |
| S01 | 7、71 | 卓の作成画面（`Expansion` を含むオプションが初期設定のまま見える） |
| S02 | 1、2、72、73 | 終盤の卓の全景 |
| S03 | 8〜17 | 第 1 ラウンドの卓。探査列、探査山札、Unknown、自分の領域、拡大表示、初期カード |
| S04 | 18〜24 | ドロー・ストップの選択、引いたカード（22 行のため、国旗でないカード）、裏向きのカード |
| S05 | 25〜28 | 準備失敗（Brian だけがドロー）と、全員がストップした回 |
| S06 | 29〜34 | 第 2 ラウンド以降。お守りの持ち主、準備枚数が同じ 2 人 |
| S07 | 35〜41 | 探査: 選べるカード、`Explore`、探査山札の確認の文、`Pass`、列の空き |
| S08 | 42、43 | 帰還: お守りが移る、回収と補充（画面の録画で撮る） |
| S09 | 44〜48 | 最後のラウンドのバナー、終了した卓の最終のカード一覧と同点処理の欄 |
| S10 | 49〜66 | 例のカード 5 枚と Laser Sight の大写し、Patriot Robot と国旗がそろった準備場 |
| S11 | 67〜69 | 効果の選択、山札の一覧 |
| S12 | 70 | 人 2 人と AI の卓のダイス |
| S13 | 74 | タイトルと公式サイト |

### 8. 編集と音声

- 声は Kokoro-82M（Apache 2.0）を手元で実行し、台本を外部のサービスへ送らない。

| 話し手 | 声 | 速さ |
| --- | --- | --- |
| Alice | `af_heart` | 0.91 |
| Brian | `am_fenrir` | 0.84 |

- 行の間は 0.85 秒。全体の音量は -16 LUFS。
- 字幕の文と読み上げの文を分けて持つ。字幕は台本の英語のままにし、読み上げだけ `MINIMUM JOURNEY` を `Minimum Journey`、`ABYSS` を `Abyss` のように直す。
- 制作の道具は、前例のもの（`~/Developments/project-edgeworth-movie/work`）を写して使ってよい。前例の側のファイルは変えない。
- 図（3 つのフェイズ、発動タイミングの時系列）とカードの大写しは、BGA の英語のカード面を使う。

#### 画面に手を加えた箇所

どれも表示だけの変更で、サーバーの値やゲームの動きは変えていない。

- 本当のアカウント名を Brian / Alice / Jesse / Koki に差し替えた。アバターは頭文字の絵に差し替え、書き換えられないアバターと国旗は隠した。
- Studio の開発用の表示を隠した。対象は `#skip_player_turn`、`#debug_output`、`.expressswitch`、`.timeToThink`、観戦と非参加の案内、「次の卓へ」のボタン、接続の状態である。
- チャットの窓、広告の枠、レートと順位、スクロールバーを隠した。
- ログのうち、持ち時間と接続の警告の行を隠した。
- No.48 の同点処理の欄は、終了した卓を再読み込みした後の画面を使った。標準の設定（STANDARD）の卓では、この欄は終了の直後には出ず、再読み込みすると出るためである。これは動画を撮った時点の動きで、その後 I-88 で直した（終了の直後にも出る）。
- No.58、59 の探査コストの変化と、発動タイミングの図（No.49〜66）は編集で作った図で、ゲームの画面ではない。

### 9. 納品物と公開

納品物はリポジトリの外の `~/Developments/minimum-journey-movie/` に置く。

- フル HD の MP4
- 英語の SRT
- 章の一覧
- YouTube の説明文
- サムネイル

公開は次のとおり。

- YouTube のだんじり協奏曲のアカウントから、メインエージェントが作者のブラウザで行う。
- アルファの間は、前例と同じく限定公開の予定。限定公開の URL は、このリポジトリ（公開）に書かない。
- BGA のゲームページの動画欄にも登録する。
- フォーラムやグループへの投稿は、作者の了承を得てから行う。

#### 完成した動画

- 2026-12-24 に完成した。
- 長さは 7 分 31 秒。1920×1080・30fps、-16.0 LUFS。
- 英語字幕は 97 件。
- 章は 8 つで、開始は 0:00 / 0:50 / 1:50 / 2:59 / 3:34 / 4:17 / 5:06 / 6:45。
- YouTube（だんじり協奏曲）に限定公開し、BGA のゲームページの動画欄に英語の動画として登録した。URL はここに書かない。
- 台本の `{…}` の値は、No.22 が Starter Ship と 2、No.36 が 8 と Zeus Material になった。
- ベータに進むときは、公開設定・タイトル・説明文（アルファ向けの案内）を見直す。

## エッジケース

| 状況 | 対応 |
| --- | --- |
| 収録の前に UI が変わった | §6 の根拠の表と台本を照合し、画面の指示を直してから撮る |
| 公開の後に UI が変わった | 変わった場面だけを撮り直す。章ごとに素材を分けて持つ |
| 欲しい局面が出ない（例のカード、準備失敗、同じ準備枚数など） | ラウンドを進めるか、卓を作り直す |
| 説明していない窓が映り込んだ | 撮り直すか、別の卓で撮る |
| ログや画像に本当のアカウント名が残った | 差し替えの対象を足して撮り直す。納品の前に全編を見て確かめる |
| Studio のサインインが切れた | 作者にもう 1 回サインインしてもらう |

## 未確定事項

No.1 は長さ、No.2〜10 は台本と実装の照合（2026-12-24）で見つけた点。「メイン」はメインエージェントが決めたことを示す。

| No. | 質問（台本の行） | 暫定案 | 回答 |
| --- | --- | --- | --- |
| 1 | §4: 台本は 154 語/分で約 7 分 55 秒になり、承認された構成案の「約 5 分」を超える。第 7 章だけで約 1 分 46 秒ある | このまま約 8 分で作る。約 5 分に収める場合は、台本を約 440 語減らす必要があり、削る行を決めて作者に見せる | 約 8 分で作る。2026-12-24 に作者へ長さと理由を伝え、異論はなかった |
| 2 | 14 行: 効果のアイコンは数字の「横」ではなく、カードの下の効果の欄にある | `The number at the top left is the Cost. The gear is Power, and the star is Fame. The icons lower down show the card's effect.` | メイン: 14 行を直した（`The card's effect is written near the bottom.`） |
| 3 | 23 行: 裏向きのカードは `anything` にも数えないと言うが、ゲーム終了時の名声には数える（`rs:121`） | 最後の文を `It doesn't count toward your Output or your rig size.` にする | メイン: 23 行を直した |
| 4 | 40 行: 探査出力で届くものがないときは、`Pass` を押さなくても自動でパスになる | `If you don't want a card, press Pass. If nothing is within your Output, the game passes for you.` | メイン: 案のとおり |
| 5 | 39 行: 探査山札は、押して選んだだけでは公開されず、`Explore` を押すまで `Cancel` できる | 最後の文を `You only see it after you press Explore, and you can't undo that.` にする | メイン: 39 行を直した |
| 6 | 66 行の画面: Signal Jammer は、そのドローでおとめ座銀河団以外のドロー時効果を止めるので、Lean Dev Manual（太陽系）と並べると「次に Lean Dev Manual が働く」と誤解される | 画面を Pocket Wormhole（138。優先度 3）と Lean Dev Manual（優先度 2）にする。英語は変えない | メイン: 画面を Laser Sight（108。優先度 3）と Lean Dev Manual（優先度 2）にする。英語は変えない |
| 7 | 67 行: する・しないや上・下の選択は、ボタンを 1 回押すだけで、確定の操作がない | 2 文目を `Read the bar at the top, then pick a card or press a button.` にする | メイン: 案のとおり |
| 8 | 45 行: コスト 8 の探査山札が帰還フェイズの補充で尽きると、バナーが出てすぐ得点計算になり、次のラウンドはない | 英語は変えない（ルールとは合う）。バナーの画面は、探査で尽きた卓か Unknown を獲得した卓で撮る | メイン: 45 行を「それが起きたラウンドが最後」に直した。バナーの画面は案のとおり |
| 9 | 58、59 行の画面: ゲームは、下がった後の探査コストをカードに表示しない | `6 → 5` は編集で重ねて描き、ゲームの表示ではないと分かる見た目にする | メイン: 案のとおり。59 行に「最初の手番なら」の条件を足した |
| 10 | 48 行の画面: 同点処理の文は、画面に常に出る文ではなくツールチップである | 最終のカード一覧の同点処理の欄にホバーして撮る | メイン: 案のとおり |
| 11 | 49〜66 行: 例のカードは卓に無作為に出るので、5 枚の局面がそろわないことがある | 卓を作り直しても出ないカードは、`src/img/` の英語のカード面と効果文で図を作る | メイン: 案のとおり |
| 12 | 話し手の色と、盤面のプレイヤーの色（BGA が割り当てる）が違う | 盤面の色は BGA のままにし、名前だけを差し替える | メイン: 案のとおり |

## 受け入れ条件

- [x] 台本のルールと操作が、§6 の根拠と一致している
- [x] 完成した MP4 を最初から最後まで通して見て、崩れ、映り込み（本当のアカウント名、Studio の開発用の表示）、字幕と画面のずれがない（全編を 3 秒おきの静止画（150 枚）で見て、本当のアカウント名と開発用の表示は文字認識でも 0 件）
- [x] 映像が 1920×1080・30fps で、字幕の帯が BGA の画面を隠していない
- [x] 全体の長さが未確定事項 No.1 の回答のとおりで、章が §4 の順である
- [x] 台本のボタン名・見出し・操作の順が、映っている画面と一致する
- [x] `{…}` がすべて画面の実際の値に置き換わっている
- [x] 音声認識などで全行の読みを確かめ、用語の読み違いがない
- [x] SRT の文が台本と一致し、時刻が音声とずれていない。1 つの字幕は 2 行以内
- [x] 全体の音量が -16 LUFS（±1）で、2 人の声の大きさがそろい、音割れがない
- [x] 章の一覧の時刻が映像の章の始まりと一致する
- [x] 得点の場面が、最後まで進めた卓のものである
- [x] このリポジトリに動画、音声、収録素材、制作の道具が入っていない
