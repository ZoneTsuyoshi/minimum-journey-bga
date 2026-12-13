# ルール概要（Gamehelp）の文面と掲載手順

BGA のゲームページと対局画面に表示される「ルール概要（Rules summary）」の文面。中身は BGA の wiki のページ `Gamehelpminimumjourney` で、読者の言語のページがあればそれを、なければ英語版を表示する。このファイルを原本とし、wiki へは貼り付けて掲載する。

根拠（確認日 2026-11-10）:

- <https://en.doc.boardgamearena.com/Help>（wiki のヘルプ一覧）
- <https://en.doc.boardgamearena.com/Wiki_formatting>（wiki の書式）

ルールの内容は、改訂版（段階 5A）の仕様書 [016](../specs/016-revised-rules.md)・[017](../specs/017-revised-card-data.md)・[018](../specs/018-revised-engine.md)（作者の裁定と Q&A を含む）に基づく（初版の [001](../specs/001-game-rules.md) は記録）。英語の用語は、リポジトリ内の表 [terms.md](terms.md) と、その一次情報の revision の `data/en/terms.csv`（rig・banish・the void・gain・Power・Cost・Fame・Output・Amulet・Unknown・bust など。「決定」を優先し、「案」は暫定）と、`src/modules/php/Material/CardTexts.php` のカード名・効果文に合わせている。ゲームオプションの表示名は `src/gameoptions.jsonc` と一致させる。

## 載せる場所

| 言語 | URL |
| --- | --- |
| 英語 | <https://en.doc.boardgamearena.com/Gamehelpminimumjourney> |
| 日本語 | <https://ja.doc.boardgamearena.com/Gamehelpminimumjourney> |

## 作者がやる手順

1. BGA のアカウントで wiki にログインする（未ログインでページを開くと「Login required」と表示される。2026-11-10 に確認）。
2. 英語版の URL を開き、ページを作成する（英語版を先に作る）。
3. 下の「英語版」のコードブロックの中身をそのまま貼る。
4. プレビューで崩れがないか確認し（見出し、箇条書きの代わりの `•`、行間）、保存する。
5. 日本語版の URL でも同様に、「日本語版」の中身を貼って保存する。
6. ゲームページの「ルール概要」と対局画面で表示を確認する。
7. ルールや画面の用語が変わったら、このファイルを先に直してから wiki を更新する。

## 書き方の決まり

BGA での表示に合わせた制約。

- 見出しは `== 見出し ==`（h2）と `==== 見出し ====`（h4）だけを使う。h1 はページのタイトル用、h3 は対局画面で前の節の文に重なるので使わない。
- 箇条書きの `*` `#` と字下げは消える。`•` や `1.` を文字として書き、項目を空行で区切る。
- 表は崩れやすいので使わない。画像も使わない。
- 対局画面では h2 の節ごとに枠が分かれるので、節単位で読んで完結させる。
- 外部リンクは公式サイトだけにし、最後に 1 か所入れる。
- 先頭に `__NOTOC__` を置き、自動の目次を出さない。目次は節へのリンク（`#`）で、BGA の画面では動かない。
- 分量は英語版で 700〜1,100 語を目安にする。全カードの効果は載せない（ゲーム中にカードのツールチップで見られる）。

## 英語版

```text
__NOTOC__
'''MINIMUM JOURNEY''' is a card game for 2 to 4 players (20-30 minutes). Each round you flip cards from your deck to build up Power, use it to explore and gain new cards from deep space, then shuffle everything together again. The player with the most Fame at the end wins.

== Goal ==

Each card has a Fame value. When the game ends, the player with the most Fame wins. Gaining the Unknown card triggers the end of the game, but it does not win the game by itself.

== Setup ==

• Each player starts with 4 Starter cards: 1 Flag, 2 Crew and 1 Starter Ship, all Earth. Shuffle them to form your face-down deck.

• Sort the exploration cards by Cost into 4 face-down supply piles: Solar System (Cost 2), Milky Way (Cost 4), Virgo Cluster (Cost 6) and Laniakea (Cost 8). Each pile gets a set number of cards, chosen at random from all the cards of that Cost: 13/13/10/8 with 3 players, 15/15/12/10 with 4 players. Cards that were not chosen stay in the box.

• Turn cards face up from the top of each pile to form its row: 3/3/2/2 cards with 3 players, 4/3/2/2 with 4 players.

• The Unknown card (Cost 10) lies face up beside the rows.

• One player randomly receives the Amulet. The game option chooses the Safe Voyage Charm (default) or the Ward Charm.

A round has three phases: Prep, Explore and Return.

== 1. Prep phase ==

All players who have not stopped yet choose Draw or Stop at the same time. You can change your choice until everyone has chosen. Then all choices are revealed:

• Players who chose '''Draw''' place the top card of their deck face up in their rig.

• Players who chose '''Stop''' have stopped for this round. If at least one player drew in that step, they also put the top card of their deck beside their rig, face down. A face-down card is not a prepped card: it does not count, and has no Power or effects.

Then, depending on how many players drew:

• '''Nobody drew''' (everyone who chose, stopped): the Prep phase ends. Nobody puts a card face down.

• '''Two or more drew:''' resolve the On Draw effects of the drawn cards (the game does this automatically, see "Priority" below), then everyone who has not stopped chooses again.

• '''Only one player drew:''' that player busts. The card is turned '''sideways''' and the Prep phase ends for everyone (even if others had stopped earlier). A sideways card still counts toward your rig size, but its Power, effects and affiliations are ignored, and your Output is '''halved''' (rounded down).

A player who has stopped does not choose again, except when an effect says so (for example, Big Bang Seed makes everyone draw once more, but players who had stopped stay stopped afterwards). A player with an empty deck can only Stop.

'''Priority.''' When several effects trigger at the same time, they resolve in order of priority, from 6 down to 1 (the dots under the trigger icon). Effects of the same priority resolve starting from the Amulet holder, clockwise. An effect that stops other effects only stops those that have not resolved yet.

== 2. Explore phase ==

'''Output.''' Add up the Power of the face-up cards in your rig (including Power Change effects), and the Amulet's Power (the Safe Voyage Charm gives +1 from round 2 on; +0 in round 1). If you busted, halve the result, rounding down. It never goes below 0 and does not change during the Explore phase.

'''Turn order.''' Players explore one at a time, in this order:

1. Smaller rig size (face-up and sideways cards count; face-down cards and the Amulet do not).

2. Lower Output.

3. Closest clockwise from the Amulet holder (the holder goes first).

'''On your turn''' you may explore one card whose Cost is at most your Output, and gain it. Your Output is not spent. You can choose:

• a face-up card in a row, or the Unknown card, or

• the top card of a supply pile, with the Cost of that pile. It is revealed when you choose it and you cannot take it back.

You may also pass. Exploring effects that let you do something (for example, adding a card to the row) happen at the start of your turn, and Cost Change effects last for your whole turn. An effect that forbids exploring works as its text says. On Gain effects happen as soon as you gain the card, also when an effect gives you a card. Swapping a card is not gaining it. Rows are not refilled until the Return phase.

== 3. Return phase ==

1. '''The Amulet moves''' to the player with the lowest Output (on a tie, the one who explored later). With the Ward Charm, the new holder, even if it is the same player, may banish up to 1 card in their rig (sideways cards included).

2. '''Everyone reshuffles.''' Gather your rig, face-down cards, cards gained this round and deck, and shuffle them into a new deck.

3. '''Refill the rows.''' The remaining cards in each row slide to the end far from the supply pile, then each row is refilled from its pile, next to the pile, up to its set size (as many as are left). A row that has more cards than its set size keeps them.

== End of the game ==

The game ends at the end of the round in which someone gained the Unknown card, or the Cost 8 Laniakea pile ran out (including when refilling in the Return phase). The rest of that round, including the Return phase, is played in full.

== Scoring ==

Add up the Fame of all your cards (deck, rig and cards gained this round), including Fame Change effects. The Amulet holder (after the Return phase of the last round) also gets the Fame printed on the Amulet (1). Cards in the void (banished cards) do not count. The player with the most Fame wins.

'''Tie-breakers, in order:''' the player who gained the Unknown card; then the player with fewer Laniakea, then fewer Virgo Cluster, then fewer Milky Way, then fewer Solar System icons among all their cards. If still tied, the players share the victory.

== Triggers ==

• '''On Draw:''' when you draw the card face up in the Prep phase (not when it is turned sideways, and not when it was redrawn by an effect).

• '''Power Change:''' changes Power when you calculate your Output.

• '''Fame Change:''' changes Fame when final scores are counted.

• '''Exploring:''' works during your own explore turn: actions at the start of your turn, Cost Change for the whole turn.

• '''On Gain:''' as soon as you gain the card.

== Good to know ==

• "Banish" sends the card to the void: it is no longer anyone's, and you lose its Fame. Banished cards can be seen by everyone.

• Your "rig" includes sideways cards, but sideways cards give no Power, Fame, Cost or affiliation to any effect.

• "Up to N cards" can be 0 cards.

• The Amulet is not part of your cards and not part of your rig, but it gives its holder its printed Fame at the end.

• A card's Cost never goes below 0.

== 2-player game ==

With 2 players, an '''AI''' takes the third seat. Set up as a 3-player game. The AI gets the leftover set of Starter cards (1 Flag, 2 Crew, 1 Starter Ship) and a deck of its own. It sits to the left of the second player; the first player is to the left of the AI. Only the 2 players can receive the Amulet at the start. The AI is not a BGA player: it is never "active", and the game plays for it.

'''Prep.''' After the 2 players have revealed their choices, the game rolls a six-sided die for the AI and shows the result to everyone. If the die is greater than the number of cards in the AI's rig (sideways cards included), the AI draws. Otherwise it stops. With 0 cards it always draws, and with 6 or more cards it always stops. The AI counts when deciding whether only one player drew: if the AI is the only one to draw, the AI busts; if the AI stops and only one of the 2 players draws, that player busts. When an effect forces the AI to draw or stop, or when the AI has stopped or has no cards left in its deck, no die is rolled.

'''Explore.''' The AI takes its turn in the usual order. It gains the Unknown card if it can. If not, it picks the highest Cost at which it can gain a card (a card in the row, or the top card of the supply pile), and gains the rightmost card it can gain in that Cost's row. If the row has no such card, it gains the top card of that Cost's supply pile. If it can gain nothing, it passes. The AI never explores a second card.

'''Effects.''' The AI never uses an optional effect ("may", "optional"). When a mandatory effect makes the AI choose, it takes the top card of its deck, the last card prepped in its rig, or the rightmost card in a row. "Up to N cards" means 0 cards. This is also true when the AI holds the Amulet. When effects of the same priority resolve, the AI's seat counts too: the order starts from the Amulet holder, even if that is the AI.

'''Neighbors.''' For the effects of a player's cards, the AI is skipped: the other player is both your left and right neighbor. For the AI's own cards, the neighbors are the usual ones.

'''End of the game.''' The AI scores Fame like a player, including the Amulet. If both players have less Fame than the AI, both lose (a tie with the AI is not a loss). Otherwise the 2 players are compared as usual. When both lose, the 2 players are tied in the BGA ranking, and their real Fame and the AI's Fame are shown in the game log.

== Tips ==

• '''Count the others' Output.''' Drawing alone is usually a loss. Look at the other players' current Output and guess whether they will draw again.

• '''Remember the cards you gained.''' Knowing your cards tells you what you may flip next, so you can decide whether to gamble on Draw or play safe with Stop. The game option for viewing your own deck shows the list of cards in it.

• '''Keep Fame in mind.''' The player with the most Fame wins, so you can win even if someone else gains the Unknown card. When unsure what to gain, a high-Fame card is a fine choice. Strong effects often come with low Fame, so adjust your strategy to the situation.

== Game options ==

• '''Amulet side:''' Safe Voyage Charm (default) or Ward Charm.

• '''Show total Fame during the game:''' shows each player's total Fame during the game (off by default).

• '''View your own deck:''' lets you see the list of cards in your own deck, sorted by card number so the order is not revealed (on by default).

Official site: https://danjiri-concerto.github.io/minimum-journey/
```

## 日本語版

```text
__NOTOC__
'''MINIMUM JOURNEY''' は 2〜4 人で遊ぶカードゲームです（20〜30 分）。毎ラウンド、山札からカードをめくって探査力を稼ぎ、その力で宇宙のカードを探査して獲得し、最後に全カードを混ぜ直します。ゲーム終了時に名声がもっとも多い人の勝ちです。

== 目的 ==

カードには名声が書かれています。ゲーム終了時に名声の合計が最も多いプレイヤーが勝ちます。Unknown の獲得はゲーム終了のきっかけですが、それだけで勝つわけではありません。

== 準備 ==

• 各プレイヤーは、国旗 1 枚・乗組員 2 枚・初期探査船 1 枚の計 4 枚（すべて所属は地球）の初期漂流カードを持ちます。シャッフルして裏向きの山札にします。

• 探査カードを探査コスト別に分け、裏向きの探査山札を 4 つ作ります。コスト 2 が太陽系、4 が天の川銀河、6 がおとめ座銀河団、8 がラニアケア超銀河団です。各探査山札は、そのコストの全カードから規定枚数をランダムに選んで作ります（3 人は 13 / 13 / 10 / 8 枚、4 人は 15 / 15 / 12 / 10 枚）。選ばれなかったカードは箱に戻します。

• 各探査山札の上から表向きにカードを並べて探査列にします。3 人なら 3 / 3 / 2 / 2 枚、4 人なら 4 / 3 / 2 / 2 枚です。

• Unknown（コスト 10）を表向きで探査列の横に置きます。

• お守りはランダムに決めた 1 人が持ちます。ゲームオプションで、航路安全のお守り（初期設定）か厄除けのお守りを選びます。

1 ラウンドは、準備・探査・帰還の 3 つのフェイズです。

== 1. 準備フェイズ ==

まだストップしていない全員が、同時に「Draw（ドロー）」か「Stop（ストップ）」を選びます。全員が選び終わるまでは選び直せます。その後、選択が一斉に公開されます。

• '''ドロー'''を選んだ人は、山札の一番上を表向きで準備場に置きます。

• '''ストップ'''を選んだ人は、このラウンドの準備を終えます（準備終了）。その回に 1 人以上がドローした場合は、山札の一番上を裏向きで準備場の横に置きます。裏向きのカードは準備したカードではなく、枚数にも数えず、探査力も効果もありません。

その後は、ドローした人数で分かれます。

• '''誰もドローしなかった'''（選んだ全員がストップ）: 準備フェイズが終わります。誰も裏向きのカードを置きません。

• '''2 人以上がドローした:''' 引いたカードのドロー時の効果を解決し（複数の効果が重なるときは、下の「優先度」のとおりゲームが自動的に処理します）、ストップしていない人がもう一度選びます。

• '''1 人だけがドローした:''' その人は'''準備失敗'''です。そのカードは'''横向き'''になり、準備フェイズが終わります（ほかの人がすでにストップしていても同じです）。横向きのカードは準備枚数には数えますが、探査力・効果・所属は無視されます。さらに、その人の探査出力は'''半分'''（切り捨て）になります。

ストップした人は、効果が指示するとき以外はもう選びません（たとえばビッグバンの種は全員にもう一度ドローさせますが、ストップしていた人はその後も準備終了のままです）。山札が 0 枚の人はストップしか選べません。

'''優先度。''' 複数の効果が同時に発動したときは、優先度が 6 から 1 の順（発動条件のアイコンの下の点の数）に解決します。同じ優先度は、お守りの持ち主から時計回りの順です。ほかの効果を止める効果は、まだ解決していない効果だけを止めます。

== 2. 探査フェイズ ==

'''探査出力。''' 準備場の表向きのカードの探査力を合計します（探査力変動の効果を含みます）。そこにお守りの探査力（航路安全のお守りは 2 ラウンド目から +1、1 ラウンド目は +0）を足します。準備失敗した人は、その結果を半分にします（切り捨て）。0 未満にはならず、探査フェイズの間は変わりません。

'''探査手番の順番。''' 1 人ずつ、次の順で探査します。

1. 準備枚数が少ない人（表向きと横向きを数えます。裏向きのカードとお守りは数えません）。

2. 探査出力が小さい人。

3. お守りの持ち主から時計回りに近い人（持ち主が最初）。

'''自分の番''' には、探査コストが自分の探査出力以下のカードを 1 枚探査して獲得できます。探査出力は消費しません。選べるのは次のカードです。

• 探査列の表向きのカード、または Unknown。

• 探査山札の一番上のカード（コストはその探査山札と同じ）。選んだ時点で公開して獲得し、取り消せません。

パスもできます。探査中の効果のうち、行動（探査列にカードを加えるなど）は自分の番の始めに、探査コストの増減は自分の番の間ずっと働きます。探査を禁止する効果は、その文のとおりに働きます。獲得時の効果は、カードを獲得したらすぐに働きます（効果でカードを獲得したときも同じです）。カードの入れ替えは獲得ではありません。探査列は帰還フェイズまで補充しません。

== 3. 帰還フェイズ ==

1. '''お守りが移動します。''' 探査出力がもっとも小さい人へ移ります（同点なら探査手番が遅い人）。厄除けのお守りのときは、新しい持ち主（持ち主が変わらない場合も）が、自分の準備場（横向きのカードを含む）のカードを最大 1 枚除外できます。

2. '''全員が混ぜ直します。''' 準備場のカード、裏向きのカード、このラウンドに獲得したカード、山札をすべて混ぜて、新しい山札にします。

3. '''探査列を補充します。''' 各探査列の残ったカードを探査山札から遠い端に詰めてから、探査山札の側に、規定の枚数になるまで探査山札から足します（足りなければあるだけ）。規定の枚数より多い探査列は、そのままです。

== ゲームの終了 ==

誰かが Unknown を獲得したラウンド、またはコスト 8 のラニアケアの探査山札がなくなったラウンド（帰還フェイズの補充でなくなった場合も含む）の終わりにゲームが終わります。そのラウンドの残りの探査と帰還フェイズは、最後まで行います。

== 得点 ==

自分のカード（山札・準備場・このラウンドに獲得したカード）の全カードの名声を合計します。名声変動の効果も含めます。最後のラウンドの帰還フェイズの後にお守りを持っている人は、お守りに印刷された名声（1）も足します。除外場のカード（除外したカード）は数えません。名声がもっとも多い人の勝ちです。

'''同点の場合は''' 次の順で決めます。Unknown を獲得した人。次に、ラニアケア、おとめ座、天の川、太陽系の順に、その所属のアイコンを持つカード（自分のカード全体）が少ない人。それでも同じなら、勝利を分け合います。

== 発動条件 ==

• '''ドロー時:''' 準備フェイズでカードを表向きで引いたとき（横向きになったときや、効果で引き直したときは発動しません）。

• '''探査力変動:''' 探査出力を計算するときに、探査力を変えます。

• '''名声変動:''' ゲーム終了時の名声の計算で、名声を変えます。

• '''探査中:''' 自分の探査手番の間に働きます。行動は番の始めに、探査コストの増減は番の間ずっと働きます。

• '''獲得時:''' そのカードを獲得したときにすぐ働きます。

== 知っておくと役立つこと ==

• 「除外」したカードは除外場へ置かれ、だれのものでもなくなります。名声も失います。除外場のカードは全員が見られます。

• 「準備場」には横向きのカードも含まれますが、横向きのカードは、探査力・名声・探査コスト・所属を数える効果には入りません。

• 「最大 N 枚」は 0 枚でもかまいません。

• お守りは自分のカードにも準備場にも入りませんが、持ち主はゲーム終了時にお守りに印刷された名声を得ます。

• 探査コストは 0 未満になりません。

== 2 人用ルール ==

2 人のときは、3 人目の席に'''AI'''が座ります。準備は 3 人用です。AI は、余った初期漂流カードの 1 組（国旗 1 枚・乗組員 2 枚・初期探査船 1 枚）で自分の山札を持ちます。AI は 2 人目の左隣に座り、1 人目は AI の左隣です。最初にお守りを持つのは、人の 2 人のうちのどちらかです。AI は BGA のプレイヤーではなく、「手番のプレイヤー」にもなりません。ゲームが代わりに動かします。

'''準備。''' 人の 2 人が選択を公開した後に、ゲームが AI のために 6 面ダイスを振り、出目を全員に見せます。出目が AI の準備枚数（横向きのカードを含む）より大きければ AI はドロー、そうでなければストップです。準備枚数が 0 枚なら必ずドロー、6 枚以上なら必ずストップです。「1 人だけがドローしたか」は AI も数えます。AI だけがドローしたら AI は準備失敗です。AI がストップして人の 2 人のうち 1 人だけがドローしたら、その人が準備失敗です。効果で AI がドローまたはストップを強制されるとき、AI がすでにストップしているとき、AI の山札が 0 枚のときは、ダイスを振りません。

'''探査。''' AI は通常の順番で探査します。獲得できるなら Unknown を獲得します。獲得できないときは、獲得できるカード（探査列のカードか、探査山札の一番上のカード）がある最も高いコストを選び、そのコストの探査列の獲得できるカードのうち、いちばん右のカードを獲得します。探査列に獲得できるカードがなければ、そのコストの探査山札の一番上のカードを獲得します。何も獲得できなければパスします。AI がもう 1 枚探査することはありません。

'''効果。''' AI は任意の効果（「してよい」「任意」）を使いません。AI が強制の効果で選ぶときは、山札は一番上、準備場は最後に準備したカード、探査列はいちばん右のカードを選びます。「最大 N 枚」は 0 枚です。AI がお守りを持っていても同じです。同じ優先度の効果を解決する順には AI の席も入り、AI がお守りの持ち主なら AI から始まります。

'''隣。''' 人のカードの効果では、AI を飛ばします。もう 1 人の人が、左隣でも右隣でもあります。AI 自身のカードの隣は、ふつうどおりです。

'''ゲームの終了。''' AI も人と同じように名声を数え、お守りの名声も数えます。人の 2 人がどちらも AI より名声が少なければ、2 人とも負けです（AI と同点なら負けではありません）。そうでなければ、2 人をふつうに比べます。2 人とも負けのときは、BGA の順位では 2 人が同順位になり、2 人と AI の実際の名声はログに表示されます。

== コツ ==

• '''他人の探査出力を計算しよう。''' 自分だけがドローすると、基本的には損をします。ほかの人が次もドローするかが大事です。ほかの人の今の探査出力を見て、次にドローするかを想像してみましょう。

• '''これまでに獲得したカードを覚えておこう。''' 自分のカードを覚えておくと、次にどんなカードをめくる可能性があるかがわかります。ドローで勝負を仕掛けるか、ストップで手堅く進めるかを判断しやすくなります。ゲームオプションで、自分の山札のカード一覧を見られます。

• '''名声も意識して探査しよう。''' 勝つのは名声が最も多い人なので、ほかの人に Unknown を獲得されても、自分の名声が多ければ勝てます。獲得するカードに困ったら、名声の高いカードを取るのも手です。一方、強い効果のカードには名声が低いものも多いので、状況に応じて戦略を変えましょう。

== ゲームオプション ==

• '''お守りの面:''' 航路安全のお守り（初期設定）か、厄除けのお守りか。

• '''ゲーム中に名声の合計を表示:''' ゲーム中、各プレイヤーの名声の合計を表示します（初期設定は表示しない）。

• '''自分の山札を見る:''' 自分の山札のカード一覧を見られます。カード番号順に並べるので、山札の順番はわかりません（初期設定は有効）。

公式サイト: https://danjiri-concerto.github.io/minimum-journey/
```

## 記録

| 日付 | 内容 |
| --- | --- |
| 2026-11-10 | 英語版・日本語版の文面と掲載手順を作成。wiki への掲載は未 |
| 2026-12-13 | 改訂版（段階 5A）に合わせて文面を更新（I-28）。優先度、ビッグバンの種の後の準備終了、探査列の詰め方、探査時の廃止、お守りの名声、除外場、規定枚数の選び方、英語の用語（terms.csv）。wiki への掲載は未（5A がそろうまで再申請しない。018 §12-1） |
| 2026-12-13 | 2 人用ルール（AI の席・ダイス・AI の探査・AI の効果・隣・2 人とも AI に負け）の節を足し、人数を 2〜4 人に直した（I-36）。wiki への掲載は未 |
