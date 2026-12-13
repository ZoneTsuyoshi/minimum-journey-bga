# ゲーム紹介文（英語）

BoardGameGeek（BGG）のゲーム登録と、BGA の Game Metadata Manager の説明文に使う英語の紹介文。ルールの内容は、改訂版（段階 5A。STANDARD の 58 種、2〜4 人。2 人は AI が 3 人目）の仕様書 016・017・018 に基づく（初版の 001 は記録）。英語の用語は、リポジトリ内の表 [terms.md](terms.md) と、その一次情報の revision の `data/en/terms.csv`（Power・Output・Fame・Cost・gain・Unknown・Virgo Cluster・Laniakea など。「決定」を優先）に合わせる。2026-12-13 に改訂版へ更新した（I-28）。

## 短い説明（Short description）

BGG の短い説明欄用（85 文字以内）。

```text
Build your deck, flip cards together, and stop just in time to explore deep space.
```

## 説明文（Description）

```text
Year 2XXX. A meteor strike pushed humanity to the brink, and the space programs of the old world were lost with it. A century later, civilization has recovered, and a new generation of scientists has begun building exploration ships from the relics their predecessors left behind. The space race has started again.

In MINIMUM JOURNEY, you are an astronaut in charge of your nation's exploration ship. Each round, all players secretly and simultaneously choose to Draw or Stop. Drawing flips the top card of your deck and adds its Power to your ship, but be careful: if you are the only player who draws, you bust. That card is turned sideways and ignored, and your Output is halved for the round.

Once everyone has stopped, players explore in order: those who prepared fewer cards and have a lower Output go first. Use your Output to explore and gain new cards from the Solar System, the Milky Way, the Virgo Cluster, and Laniakea. Each card brings Fame and a special effect that triggers when drawn, while exploring, or when gained, and effects that happen together resolve in order of priority. At the end of every round, all your cards are shuffled into a new deck.

The game ends in the round when someone gains the Unknown card, or when the Laniakea pile runs out. The player with the most Fame wins.

Push your luck against your rivals, read their Output, and decide how far to go in a race where a small ship can still make a long journey.
```

## 基本情報

| 項目 | 値 |
| --- | --- |
| 名前 | MINIMUM JOURNEY |
| 別名 | ミニマム・ジャーニー |
| 人数 | 2–4（2 人は AI が 3 人目の席に座る。仕様書 020） |
| 対象年齢 | 10+ |
| プレイ時間 | 20–30 分（016 §3-1。`gameinfos.jsonc` の見積もりは 30 分） |
| 発売年 | 作者に確認 |
| デザイナー | だんじり協奏曲（ぞね、まや、ひのき、たづくり。英語表記は作者に確認） |
| 出版社 | だんじり協奏曲（英語表記は作者に確認） |

## カテゴリーとメカニクス（BGG の選択肢から）

| 種類 | 候補 | 理由 |
| --- | --- | --- |
| Category | Card Game | カードだけで遊ぶ |
| Category | Science Fiction | 未来の宇宙開発が題材 |
| Category | Space Exploration | 宇宙探査が題材 |
| Mechanism | Deck, Bag, and Pool Building | デッキを強化していく |
| Mechanism | Push Your Luck | 1 人だけドローすると準備失敗（ペナルティ） |
| Mechanism | Simultaneous Action Selection | ドロー／ストップを全員同時に選ぶ |
| Mechanism | Turn Order: Stat-Based | 準備枚数と探査出力で探査手番の順番が決まる |
| Mechanism | Open Drafting | 公開された列からカードを獲得する |
