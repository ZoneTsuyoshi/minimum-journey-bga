# 改訂版（revision）の版の差分の確認（2026-12-13。段階 5C の前）

段階 5C（ABYSS・5〜6 人）の仕様書 021・022 を書く前に、仕様書 [016](../specs/016-revised-rules.md)（ルール）・[017](../specs/017-revised-card-data.md)（カードデータ）を書いた後に revision がどう変わったかを確かめた記録。016・017 は、この確認の結果に合わせて直した（各書の「2026-12-13 の版の更新」の節）。

## 結論

- **実装（STANDARD 58 種・3〜4 人・2 人用 AI）を直す必要があるものは、0 件。** STANDARD のカードの値・効果文（和・英）・フレーバー・お守り・優先度・2 人用の裁定に差はない。差が出たのは、ABYSS の 6 枚の ID の付け替えと、BLUR・CREW & DUAL の変更と、Q&A の整理（アーカイブ・追加）。
- **作者に確認する点が 3 つ**ある。どれも今の実装を変えない: (1) 「1 枚目」の裁定 Q060 がアーカイブになった（016 の未確定事項 No.24、017 U-22）。(2) A152 惰眠香の 2 段目の優先度が、コミット済みの 5 と作業ツリーの未コミットの 2 で違う（017 U-21）。(3) 5C の実装は ABYSS の新しい ID（下の対応）で書く。
- 取り込みスクリプトは、STANDARD（`ext = BASE`）の 58 種だけを読む。ABYSS は取り込めない（5C の実装タスクで広げる）。

## 読んだ版と比べた版

| 項目 | 内容 |
| --- | --- |
| revision の HEAD | `07b9518`（2026-12-13 12:24 +0900） |
| 比べた版 | 017 が読んだ `bee95f2`（2026-12-12 10:46）。016 が読んだ `1f00644`（2026-12-12）も比べた。5A のカード面のスプライトを作った `11466b1` の画像は、revision の git に入っていない（`build/`・`artwork/` は管理外）ので比べられない |
| 作業ツリーの未コミットの差 | `data/cards_v2.csv`（A152 の p2 が 5 → 2）と `ideas/text/08-qa.md`（表の行の削除）。作者が編集中。**この確認は、コミット済みの内容（`git show 07b9518:<ファイル>`）で行った**。取り込みスクリプトの再実行だけは、スクリプトの作りで作業ツリーを読む（STANDARD の行に差はないので結果は同じ） |
| 比べ方 | CSV は Python で、`id` ごとに 1 行ずつ全列を比べた（STANDARD は `101`〜`158` とフレーバーの `101-1` の形、ABYSS は `A101`〜`A156`）。ルールの文章は `git diff --stat <版> 07b9518 -- <ファイル>` |

## 差の大きさ（`bee95f2` → `07b9518`）

| ファイル | 変更の行数（`git diff --numstat`） | 内訳 |
| --- | --- | --- |
| `data/cards_v2.csv` | 18 行（コミット済み） | ABYSS 6 行（ID の付け替え）、BLUR 12 行。STANDARD 0 行 |
| `data/en/cards.csv` | 16 行 | ABYSS 6 行（同上）、BLUR 10 行。STANDARD 0 行 |
| `data/card_renumber.csv` | 全行（列 `r1129` が増えた） | `id`・`v1`・`r62`・`name` の差は ABYSS 6 行だけ。STANDARD 0 行 |
| `data/card_complexity.csv` | 39 行 | ABYSS 8 行（付け替え 6 行と、A151・A152 の理由の文言）、ほか 31 行は BLUR・CREW & DUAL。STANDARD 0 行 |
| `data/amulets.csv` | 6 行 | BLUR の 4 行（表裏の組を B120↔B121・B122↔B123 に）、CREW & DUAL の 2 行（O07・O08 の改名）。STANDARD（157・158）・ABYSS（A155・A156）0 行 |
| `data/en/terms.csv` | 1 行 | 文の型「〜したら、…してよい（1回）：…」（（1回）の位置の決まり） |
| `data/icon_tokens.csv` | 0 行 | — |
| `docs/priority.md` | 1 行 | 例に挙げた CREW & DUAL のカード名の改名のみ |
| `docs/rules-summary.md`・`docs/glossary.md`・`ideas/rulebook/05-text-abyss-blur.md`・`03-abyss-blur.md` | 0 行 | ルールの文章に差はない。`1f00644` と比べても同じ |
| `data/qa.csv` | 17 件追加・53 件の内容変更・取り下げ 0 | 下の表 |

`data/flavor.csv`・`data/en/flavor.csv` は、STANDARD に差はなく、ABYSS の 6 行が ID と一緒に動いた。`1f00644` と比べると、STANDARD の 105・111・117・129 のフレーバーが違うが、`bee95f2` までの差で、5A はこれを含む版から生成している（再取り込みで差が出ないことを下で確かめた）。

### `data/qa.csv` の内訳

| set | 追加 | 内容が変わった | うち、アーカイブになった | 備考 |
| --- | --- | --- | --- | --- |
| STANDARD | 0 | 3（Q393・Q400・Q411） | 0 | `related_card_ids` の ABYSS・BLUR の ID が付け替えに追随しただけ。答えは同じ |
| 共通 | 0 | 3（Q060・Q342・Q343） | 1（Q060） | Q342・Q343 は ID の追随だけ |
| ABYSS | 0 | 6（Q403・Q404・Q405・Q409・Q415・Q483） | 0 | ID の追随。Q409 は答えの中の改名（緋燕旗 → パワー・フラッグ）だけ |
| BLUR | 2（Q888・Q889） | 12 | 1（Q473） | 対象外。ただし Q888（想定）は ABYSS の A108 に関わる（5C） |
| CREW & DUAL | 15（Q890〜Q904） | 29 | 16 | 対象外（件数だけ） |
| タグ「2 人用」（21 件。Q633〜Q640・Q775〜Q782・Q820・Q830 など） | 0 | 0 | 0 | 全て同じ |

## (a) STANDARD・2 人用への影響の一覧

「合っているか」は、`src/modules/php/` と `tests/`、取り込みの再実行の結果で判断した。

| 何が変わったか | 根拠 | いまの実装と合っているか | 直す所 | 重さ |
| --- | --- | --- | --- | --- |
| STANDARD 58 種の値・所属・コスト・効果の段・優先度・効果文（和）: 変更なし | `cards_v2.csv` の `ext = BASE` の 58 行を `bee95f2` と 07b9518 で 1 行ずつ比べて、全列が同じ | 合っている | なし | 0 |
| STANDARD の英名・英文: 変更なし | `en/cards.csv` の 101〜158 を同様に比べて同じ | 合っている | なし | 0 |
| STANDARD のフレーバー（和・英）・複雑度・お守り（157・158）: 変更なし | `flavor.csv`・`en/flavor.csv`・`card_complexity.csv`・`amulets.csv` を同様に比べて同じ | 合っている | なし | 0 |
| 取り込みの再実行: 生成物の差はハッシュと版の記録だけ | `npm run import:cards -- --source <revision>` と `npm run export:translations` の結果（下の「取り込みの検査」） | 合っている（`CardDefinitions.php`・`CardTexts.php`・`CardKey.php` のカード定義と、`card-text-ja.csv` は 1 字も変わらない） | 5C の取り込みのとき、入力のハッシュと `revisionCommit` を更新する（`scripts/card-registry.json`） | 0 |
| `card_renumber.csv` に列 `r1129` が増えた | `data/card_renumber.csv` の見出し | 合っている（取り込みスクリプトは列名で読み、`id`・`v1`・`r62`・`name` を使うので、列が増えても動く。再実行で確かめた） | なし | 0 |
| 用語「〜したら、…してよい（1回）：…」（（1回）は回数を数える行動の後） | `en/terms.csv` の文の型の 1 行 | 合っている（STANDARD の効果文に（1回）はない。（1回）を持つのは ABYSS の A145 と BLUR のイベント 2 枚で、A145 の文は同じ） | なし | 0 |
| 優先度の表の例の改名（緋燕旗 → パワー・フラッグ） | `docs/priority.md` の 1 行 | 関係なし（CREW & DUAL のカード名。優先度の数字・分類は同じ） | なし | 0 |
| **Q060（共通。「1 枚目」の判定）がアーカイブ。新しい答えはまだない** | `qa.csv` の Q060（status・note）。卓の効果が変わった CREW & DUAL の C2-26「古い鈴」が理由。note は「『最初に準備されたカード』を文字どおり読むと、そのカードが離れたら 1 枚目はなくなる。決めたい」 | 暫定で合っている。実装（018 N-13）は、126 こだわりの操縦桿・143 先駆者の道標の「1 枚目」を「今の準備場の並びの先頭」で判定する（アーカイブ前の Q060 の答えと同じ）。テスト `PowerModTest::testFirstPreparedBonusUsesTheCurrentOrder`。**ただし revision 側で未決定に戻った**ので、決まった答えが変わるかもしれない | 作者が決めたら、`PowerMod` の 1 枚目の判定と上のテストを直す（変わらなければ何もしない）。016 の未確定事項 No.24・017 U-22・018 N-13 に記録 | 小（待ち） |
| Q393・Q400・Q411（STANDARD）の `related_card_ids`・Q342・Q343（共通）の `card_ids` の ID の付け替え（A127 → A129、A128 → A127 など。B108 → B109） | `qa.csv` | 影響なし（答えは同じ。実装・テストは Q 番号と STANDARD のカードで引いていて、ABYSS・BLUR の ID を使っていない） | なし。017 §9 の索引は作り直した | 0 |
| Q409（ABYSS）・Q425・Q578 などの答えの中のカード名の改名 | `qa.csv` | 影響なし（CREW & DUAL のカード名。答えの意味は同じ。Q409 は `PowerModTest::testQ409AdditionAfterTheNuclearBoosterStillCounts` の根拠で、期待値は同じ） | なし | 0 |
| 2 人用の裁定（Q633〜Q637・Q775・Q778・Q830 ほか、タグ「2 人用」の 21 件）: 変更なし | `qa.csv` のタグ「2 人用」の行を比べて全て同じ（追加・変更・アーカイブとも 0） | 合っている | なし | 0 |
| `revised-rulings-coverage.md` の表の Q 番号で、答えが変わったもの・取り下げ・アーカイブになったもの | 上の `qa.csv` の内訳と、表の Q 番号の突き合わせ | 0 件（Q060 は表に入っていない） | なし（表に注記を足した） | 0 |
| 新しい裁定 Q888〜Q904（17 件）のうち、STANDARD・共通・2 人用に効くもの | `qa.csv` の追加行の `set`・`tags`・`card_ids` | 0 件（Q888・Q889 は BLUR。Q890〜Q904 は CREW & DUAL。Q888 は ABYSS の A108 に関わる = (b)） | なし | 0 |

実装を直す必要があるものは、ない。待ちの項目は Q060（上の 1 行）だけ。

## (b) 5C（ABYSS・5〜6 人・強弱のお守り・コスト 10・Unknown II・III）に効くもの

| 何が変わったか | 根拠 | 5C への影響 | 仕様書での扱い |
| --- | --- | --- | --- |
| **ABYSS の 6 枚の ID の付け替え**: 蒼炎のガイドマップ A119 → A121、壊れかけのGPS A120 → A119、特大拡声器 A121 → A120、異常検知センサー A127 → A129、異世界の古文書 A128 → A127、簡易無重力スフィア A129 → A128。名前・値・効果文・優先度・複雑度・英文は ID と一緒に動いただけ（ID を除いた全列が `bee95f2` の行と一致）。名声の変更で並びがずれたため（revision の `ideas/text/09-renumber.md` r3） | `cards_v2.csv`・`en/cards.csv`・`card_renumber.csv`・`card_complexity.csv`・`flavor.csv`・`en/flavor.csv` | 5C のカード定義・テストは、新しい ID で書く。**帰還整備のバッジを持つ 19 枚の ID の列が変わった**（A127 が外れ、A128 が入った）。018 の方針（K-4: 印刷の ID をそのままキーにしない案は採らない）に従えば、この付け替えは識別子（英名の snake_case）に影響しない | 017 §6.1・§6.2・§6.3・§6.4・§6.6・§9 を作り直した（スクリプトで）。018 はすでにこの付け替えを知っている（018 §3 の「参照した版」の表と、3-2 の案 K-4） |
| A152 惰眠香の 2 段目（整備中(探査中)）の優先度: コミット済みは 5、作業ツリーの未コミットは 2 | `cards_v2.csv`（`git diff`）。`docs/priority.md` は「他の人の探査開始時・探査中を止める」を優先度 5 に分類 | 5C の 5〜6 人の探査で、A152 と他の探査中の効果の順に効く（小） | 017 U-21（暫定案: コミット済みの 5） |
| 帰還整備のバッジ・段の数・所属・名声などの値: ABYSS の他の 50 枚は変更なし | `cards_v2.csv` を 1 行ずつ比べた | なし | — |
| A151・A152 の複雑度の「理由」の文言と自動の点（A152: 7 → 10。採用の複雑度は 6 のまま） | `card_complexity.csv` | なし（複雑度の値は同じ） | 017 §6.1 の複雑度の列は同じ |
| 強いお守り（A155・A156）・弱いお守り（157・158）・Unknown II・III（A153・A154）・コスト 10 の探査山札: 値・所属・文・表裏の組に変更なし | `cards_v2.csv`・`amulets.csv`・`card_complexity.csv` の該当行を比べて同じ | なし | — |
| 5〜6 人・コスト 10・整備・除外場のルールの文章: 変更なし | `ideas/rulebook/05-text-abyss-blur.md`・`03-abyss-blur.md`・`docs/rules-summary.md`・`docs/glossary.md`・`ideas/design/06-priority.md` が `1f00644` と `07b9518` で同じ | なし | 016 §4・§5 は直していない |
| 5〜6 人・強弱のお守り・コスト 10・Unknown II・III の裁定（Q105・Q467・Q813・Q887 など） | `qa.csv` の該当行が同じ | なし | — |
| Q888（想定、BLUR）: 準備失敗で横向きになったカードは、シャッフルバナナ（A108）の「表向きの 1 枚」に入る。横向きは「表向き」で、動かす効果の対象にもできる（Q473 の置き換え。答えは同じ） | `qa.csv` | A108 は「準備場の表向きの 1 枚を整備する」ので、横向きのカードも対象にできる。5C の A108 の実装・テストの根拠に入れる | 017 §6.6・§9 に追加 |
| Q060・Q473・Q864 がアーカイブ | `qa.csv` | Q060 は上の(a)。Q473 は Q888 に置き換え。Q864 は CREW & DUAL の「古い鈴」の効果が変わった件で、ABYSS の A118 巨大シーソーの数え方（Q346・Q479）は同じ | 017 §6.6・§9 から外した |
| Q403・Q404・Q405・Q415・Q483 ほか、ABYSS・BLUR・CREW & DUAL の Q&A の `card_ids` の ID の追随 | `qa.csv` | 答えは同じ。5C のテストの根拠に Q 番号を使うときは、いまの ID で引く | 017 §6.6・§9 を作り直した |

## (c) 対象外（件数だけ）

| 区分 | 件数 |
| --- | --- |
| BLUR のカード（`cards_v2.csv`） | 12 行（B108・B109 の入れ替え、Unknown α 系 3 枚の文、お守りの組の入れ替え 4 枚、B129・B130・B145 の文） |
| BLUR の英文（`en/cards.csv`） | 10 行 |
| BLUR・CREW & DUAL の Q&A | 追加 17（BLUR 2、CREW & DUAL 15）・内容変更 41（BLUR 12、CREW & DUAL 29。アーカイブ 17 を含む） |
| お守りの表（`amulets.csv`） | BLUR 4 行・CREW & DUAL 2 行 |
| 複雑度（`card_complexity.csv`） | BLUR・CREW & DUAL の 31 行 |
| 用語（`en/terms.csv`）・優先度（`docs/priority.md`） | 各 1 行（BLUR のイベントの文型・CREW & DUAL の改名） |
| 絵・レイアウト・シミュレータ・設計メモ（`ideas/`・`artwork/`・`scripts/`・`data/md/`） | 数えていない。画像は revision の git に入っておらず、5A のスプライトの元と比べられない |

## 取り込みの検査

このリポジトリのワークツリー `.worktrees/revision-diff-5c` で実行し、結果は捨てた（`git checkout -- src scripts docs/publishing`）。

| 検査 | 結果 |
| --- | --- |
| `npm run import:cards -- --source <revision>` | 「生成しました: 58 種」。`git diff --stat`: `CardDefinitions.php`・`CardTexts.php`・`CardKey.php` の冒頭のコメントの入力の SHA-256 の 4 行ずつ（`cards_v2.csv`・`card_renumber.csv`・`en/cards.csv`・`en/flavor.csv`）と、`scripts/card-registry.json` の `revisionCommit`（`11466b1…` → `07b9518…`）だけ。**カード定義・英文・フレーバーの行は 1 字も変わらない**。この SHA-256 は revision の**作業ツリー**（未コミットの A152 の差を含む）のもの。コミット済みの内容の `cards_v2.csv` は `61a411d8…` |
| `node scripts/export-translation-list.mjs --source <revision>`（`npm run export:translations` は `--source` が要る） | 196 行（名前 58・効果文 59・フレーバー 79）。`docs/publishing/card-text-ja.csv` に差なし |
| 取り込みの範囲 | スクリプトは `ext = BASE` の 58 種だけを読む（`import-revised-cards.mjs` の `cardRows`）。ABYSS（`ext = ABYSS`）の取り込み・手で書く効果の表（`scripts/card-effects.json`）・`scripts/check-card-definitions.mjs` の検査は STANDARD の形のまま。発動条件の変換表（`TRIGGERS`・`INNER_TRIGGERS`）は、ABYSS の探査開始時・帰還時・整備時・整備中(…)などをすでに含む。**5C の実装で、`ext` の絞り込みと、ABYSS の所属（`abyss`）・効果の表を広げる** |

## 017 の表の作り方

手で写していない。使い捨てのスクリプト（リポジトリには入れていない）で、次のとおりに作った。

1. `git show 07b9518:data/{cards_v2,en/cards,card_renumber,card_complexity,qa}.csv` を読む。
2. §6.1（基本の表）・§6.2（効果の表）・§6.6（関係する Q&A）の行を、CSV から組み立てる。§6.2 の「仕組み」の列（M01〜M28）は CSV にないので、`bee95f2` の表からカード名で引き継ぐ（カード名は付け替えで変わっていない）。
3. §9（Q&A の索引）は、`status` が確認済み・公開済み・想定で、`card_ids`・`related_card_ids` に 101〜158・A101〜A156 のいずれかを含む行。要点の列は、答えが同じ行は元の要点を使い、答えの言い回しが変わった 4 行（Q363・Q409・Q425・Q457）は同じ言い換えを当て、新しい 1 行（Q888）は答えの最初の 2 文にした。
4. **検証**: 同じスクリプトを `bee95f2` の CSV に当てると、元の 017 の §6.1（56 行）・§6.2（56 行）・§6.6（56 行）・§9（241 行。ID の列・status・区分）が 1 字も違わずに再現された。そのうえで今の版に当てて、行数は ABYSS 56 行（`cards_v2.csv` の `ext = ABYSS` の行数と同じ）・§9 239 行。
5. §3.4（段の数）・§3.6（帰還整備 19 枚）・status の件数・§6.3 の M 記号ごとのカードの一覧（§6.2 の「仕組み」の列と一致）は、今の CSV から数え直して確かめた。
6. 本文の ABYSS の ID（6 枚）は、新旧の対応で一括して置き換え、ID の並びを昇順に直した。

## 確かめられなかったこと

- カードの画像（revision の `build/`・`artwork/` は git の管理外）。5A のスプライトの元（`11466b1`）から STANDARD の絵・文字なしの画像が変わったかは分からない。
- revision の作業ツリーの未コミットの編集（A152 の優先度）が、作者の意図か途中かは分からない（017 U-21）。
- 5C の取り込みスクリプトの拡張（ABYSS の効果の表）。このタスクの対象外。
