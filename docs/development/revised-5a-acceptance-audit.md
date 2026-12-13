# 改訂版（段階 5A）の受け入れ条件の監査

監査日: 2026-12-13。対象: 統合用のブランチ `feat/revised-5a`（`origin/feat/revised-5a`）。実装者の報告や PR の説明は根拠にせず、コードの読み取り・テストの読み取り・コマンドの実行だけを根拠にした（005 §14.4 の「PR の説明」の項目だけは PR の説明そのものを読んだ）。

## 結論

- 018（15 項目）: 満たす 13、一部だけ 2、満たさない 0。
- 019（受け入れ 4 項目 + 実装 19 項目。U-05 は回答済み）: 満たす 19（U-05 を含む）、一部だけ 3、作者の回答待ち 1、満たさない 0。
- 005 §14: 満たす 1、一部だけ 1。
- 仕様書のステータスは変えない（満たさない・一部だけ・確かめられない項目が残るため。015 は 5B・5C が残る）。

## 満たさない・一部だけ・確かめられない項目

| 仕様 | 項目 | 判定 | 足りないこと・再現・要るもの |
| --- | --- | --- | --- |
| 018 | コードにカードを数字のリテラルで参照しない | 一部だけ | `src/modules/php/` と `Game.js` は 0 件（grep）。`tests/Integration/` は typeId の整数のまま（`ExploreEffectsTest` 約 94 行、`AcquireEffectsTest` 約 77 行、`DrawResolverTest` は `ROBOT_ARM = 5` などの定数、`ReturnPhaseTest` の `create(46, …)`）。I-22a の「tests は ID の定数化のみ」には合う。テストを含めるかは作者の判断 |
| 018 | `main` への入れ方（案 A） | 一部だけ | 確認できた: `main` に 5A の途中の状態は入っていない（`main` は I-22a と文書・CI だけ）、`bga-sync.yml` の push は `main` のみ、dispatch は 2 ブランチの完全一致、`data/` は差分なし。確かめられない: 統合ブランチの `main` への最終マージ後の状態、「5A がそろうまで再申請しない」（作者の運用） |
| 019 | U-01（準備場の積み方）の作者回答 | 作者の回答待ち | 暫定案 P1 で実装済み（チップ）。作者の明言はまだ |
| 019 | 全カード × 英語・日本語・擬似言語で枠に収まる | 一部だけ | `check-faces.mjs` は `en` と `pseudo` だけ（`for (const lang of ['en', 'pseudo'])`）。§10.2 は `card-text-ja.csv` があれば日本語も検査するとあるが、無い（ファイルは存在する）。擬似言語は切れた層 11 で、省かれて下の欄に全文が出る検査は通る |
| 019 | 探査列（右に詰め、山札の側に補充、アニメーションを切っても同じ） | 一部だけ | 検査があるのは配置（スロット 0 が遠い端）と詰め（`4p-row-compact`）。`rowRefilled` の画面と、アニメーション切りの比較の検査が無い。スロット番号は CSS で向きを決める作りで、PHP のテスト（`ReturnPhaseTest`）は通る |
| 019 | `preview:check` に §10.2 の検査が加わる | 一部だけ | 通る。ただし上の日本語の検査が無い |
| 005 | 統合ブランチ宛ての PR の説明に `test:integration` の結果 | 一部だけ | 14 件中 10 件に有る。#93・#94・#97・#98 に無い（PHP の `src` は変えていない PR） |
| 019 | 書体（U-19） | 満たす（注） | ファイル名と `.txt`、`@font-face`（プレビュー）は確認。BGA の GameFonts の規則は、仕様書の【確認】に依り、公式ページを再取得していない。実機の読み込みは Studio で確かめる |
| 018・019 | Studio の実機でしか確かめられない点 | 確かめられない | 書体の読み込み、`&dummyTranslations`、スプライトの先読み、拡大表示の位置。作者が Studio で確認する（019 §10.3） |

## 受け入れ条件以外の気づき

- 取り込みの版が古い: revision の現 HEAD（`1418ef4`）に対して `import-revised-faces.mjs --check` は `151.png` で失敗する（文字なしと文字入りで 1111 画素の差）。コミット済みのスプライトは `11466b1` から。`import-revised-cards.mjs` は、現 HEAD から作り直しても `CardDefinitions.php`・`CardTexts.php`・`CardKey.php` の内容は同じ（先頭の SHA-256 の行だけ違う）。revision 側の変化なので、取り込み直すかは作者の判断。
- 019 §6.1 の表の境（155・223・268 px）は丸めた値。規則どおりの境は約 155.3・223.2・267.9 px で、155 px・223 px ちょうどでは名前・効果文の層が出ない（9.98・9.99 px）。実装は規則（`size × f × s ≥ 下限`）どおり。
- `check:types` は `tools/bga/bga-framework.d.ts` が無くスキップされる（既存の仕様）。
- S-3（探査開始時の入口 `ExploreStartEffects::resolve()`）を呼ぶ順を確かめるテストは無い。S-8（状態 ID の予約）は仕様書にだけ書かれ、コードには印が無い（25〜29・54〜59・70〜79 は未使用）。
- `Game.js` に `COSTS = [2, 4, 6, 8]` の定数がある（コスト 10 は 5C で足す）。PHP 側は `GameSetup::EXPLORE_COSTS` の 1 か所。

## 実行したコマンドと結果

| コマンド | 結果 |
| --- | --- |
| `npm ci` | 成功 |
| `npm run lint` | 通過（Markdown 0 件、PHP の strict 102 件、`check:cards` OK） |
| `composer lint`（Docker） | 144 ファイル、構文エラー 0、phpcs 通過 |
| `npm run check:cards` | 58 種すべて 017 §4.1・§4.2 と一致。コスト別 15/15/12/10、合計 78 枚 |
| `npm run check:sprites` | OK（警告 0）。9 ファイル、合計 6,615,852 バイト、最大 1,425,054 バイト |
| `npm run test:scripts` | 23 件通過 |
| `npm run test:integration`（Docker） | 535 tests、7847 assertions、失敗 0 |
| `npm run preview:check` | 通過。`lang=en`: 79 面・効果文の層 59、縮めた 0、切れた 0。`lang=pseudo`: 縮めた 19、切れた 11 |
| `import-revised-cards.mjs --source <revision> --check` | 現 HEAD では不一致（SHA-256 の行のみ）。`--out-dir` を外に取った生成の内容は一致 |
| `import-revised-faces.mjs --source <revision> --check` | 失敗（151.png。上記） |
| `export-translation-list.mjs` | 196 行。コミット済みの `card-text-ja.csv` と差なし |

## 018 の受け入れ条件（15）

| 項目 | 判定 | 根拠 |
| --- | --- | --- |
| 取り込みスクリプト | 満たす | `import-revised-cards.test.mjs`（付け替えで typeId・key 不変、変更の報告、`--check`、再現性）。現 HEAD から作り直して内容一致 |
| `check:cards` | 満たす | 実行結果。`check-card-definitions.mjs` の一意性・枚数の検査 |
| 数字のリテラル | 一部だけ | 上の表 |
| 発動条件・優先度、`DrawLevel`・`PowerModStage` 廃止 | 満たす | `Trigger`・`EffectDefinition::$priority`。`src`・`tests`・`scripts` に参照なし（`remote-delete.txt` のみ） |
| ドロー時 6→1 | 満たす | `DrawPriorities::ORDER`。`testQ141…`（3・4 人 × 持ち主の席）、`testExample13BigBangSurvivesSuperflare`・`testPodReturnsPendingEffectsButNotTheBigBangRecord`（154）、`testSatelliteMayBeSkipped`・`testSatelliteCopiesAnPriorityOneEffectAndWaitsForPriorityOne`・`testSatelliteDividesTheSimultaneousGroup`（111）。借りた 140 は 153 を直接足した `testBorrowedSuperflareStopsOnlyUnresolvedRows` で代える |
| 探査力変動 4→1 | 満たす | `PowerMod::PRIORITIES`、`EffectOrderTest`（最大の順・同値は辞書順）、`PowerModTest::testQ348…`（133 = 名声 3、121 = 2。`qa.csv` Q348 と一致）、`testSameCardsOfThePriorityAreOrdered…` |
| ビッグバンの種の後 | 満たす | `testExample6Variant2BigBangFixesTimeStopper`（準備終了のまま）、`PrepClassifierTest`・`PrepPhaseTest`（Q048。N-3 の暫定案。指摘なしで了承扱い） |
| 探査中・入口 | 満たす | `Trigger` に「探査時」なし。`ExploringStage::StartAction`、`testTc0113RadarComesBeforeLocalMapAndTheOrderIsFixed`、`ExploreStartEffects`（空）を `ExplorePhase::start` が出力確定の後・手番決定の前に呼ぶ |
| 探査列のスロット | 満たす | `RowCompactTest`、`ReturnPhaseTest::testRefill…`（3・4 人）、`CardRepositoryTest::testRowAppendSlotIsMaxPlusOne…`、`testRadarAddsToMaxSlotPlusOne…` |
| 除外場 | 満たす | `Zone::Void`、`BoardViewTest::testVoid…`、`FameTotalsTest`（除外した国旗の名声が引かれる）、`deckZones()` に含まない |
| 変更 26 枚 | 満たす | 下の表 |
| 3・4 人の枚数 | 満たす | `GameSetup::QUOTAS`・`ROW_SIZES`。`SetupNewGameTest`（13/13/10/8、列 3/3/2/2。15/15/12/10、列 4/3/2/2） |
| お守りの名声 | 満たす | `FinalScorerTest::testCharmHolderGetsThePrintedFameOfTheAmuletOnce`・`testAmuletInTheDeckListIsNotCountedTwice`。`charmPower` は廃止 |
| `main` への入れ方 | 一部だけ | 上の表 |
| 接ぎ目 S-1〜S-10 | 満たす | S-1 `Trigger`、S-2 `DrawPriorities::handlerFor`（noop）、S-3 `ExploreStartEffects`、S-4 `Zone::deckZones()`（`Dock` は無い）、S-5 `farthestCost()`、S-6 `amuletHolders(): list<int>`、S-7 `QUOTAS`・`ROW_SIZES` に 2〜6 人（`run()` は 3・4）、S-8 範囲は未使用、S-9 `cardsRemoved` の `to`（`cardDocked` は無い）、S-10 は探査列の向き |

### 018 §7-2 の 26 枚

判定はすべて「満たす」（定義は `Material/CardDefinitions.php`、`check:cards` が値・発動条件・優先度を突き合わせる）。

| ID | 変更点 | 実装の場所 | テスト |
| --- | --- | --- | --- |
| 104 | N 枚目、上限 5 | `PowerMod`（`INDEX_IN_PREP`、max 5） | `PowerModTest::testGambleChargerIsCappedAtFive`・`testQ128…` |
| 108 | 優先度 3 の 1 つ | `CardDefinitions`、`DrawResolver`、`LaserSightChoice` | `testExample8WormholeBeforeLaser`・`testLaserSightFirstThenWormholeSwapsTheReservedCard` |
| 111 | 任意、借りた効果の優先度 | `CopySourceChoice`、`DrawResolver`、`ResolveEntry` | `testSatellite…`（上記ほか `testSatelliteCopiesLaserSightAndResolvesItInPlace`） |
| 113 | 探査中・優先度 3 | `ExplorePhase::useOnExplore`、状態 42 | `testTc0113…`・`testTc0111RadarAddsThePileTop…` |
| 115 | コスト -2、優先度 2 | `CostModifier` | `testTc0131And0132…`・`testSkippingRadarOnly…CostNeverGoesBelowZero` |
| 117 | 名声 1 | 生成データ | `CardDefinitionsTest::testRevisedValues` |
| 119 | 1 枚目の +1 削除、上限 4 | `PowerMod`（`PowerReference`） | `testUnbreakableMirrorHasNoFirstCardBonusAndIsCappedAtFour`・`testQ425…` |
| 121 | 名声 4、優先度 4、止める | `EffectDefinition::stopsPowerChange`、`PowerMod` | `testQ348…`・`testQ394…`・`testOnlyTheOreMixerStopsPowerChange` |
| 123 | 名声 1、探査力上限 3、地球 / 2 | `PowerMod`、`FameModifiers` | `testPedalGeneratorCountsEarthCardsUpToThree`・`FameModifiersTest::testEarthCountOf123…` |
| 124 | 同、太陽系 / 2、上限 2 | 同 | `testSolarArray…`・`testSolarCountOf124…` |
| 125 | 優先度 1 | `CardDefinitions` | `testMicrosatelliteComparesWithTheLeftNeighbor` |
| 128 | 名声 3 | 生成データ | `testRevisedValues` |
| 130 | 実効コスト 4 以下を禁止（山札の上・Unknown も） | `CostContext`、`ExploreRules::targets` | `CostContextTest::testOversizedEngine…`（Q070・Q135・Q136）・`ExploreEffectsTest::testOversizedEngine…` |
| 134 | 名声 3、枚数 max 5 | `PowerMod` | `testKnowledgeDatabaseCountsEveryPreparedCardUpToFive` |
| 135 | 名声 1、上限 3、種類数 / 2 | `PowerMod`、`FameModifiers` | `testUpgradePartsCountKindsUpToThree`・`testKindCountOf135…` |
| 136 | 実効コスト 4 以下の無料獲得 | `FreeAcquireChoice`、`AcquirePhase` | `AcquireEffectsTest::testTc0341…`・`testDustVacuumIgnoresTheClouded25And26Bans` |
| 137 | 名声 3 | 生成データ | `testRevisedValues` |
| 138 | シャッフルなし、獲得時なし、表のまま | `DrawResolver::wormhole`、状態 33 | `testWormholeSwapAndKeep`・`testWormholeKeepReturnsRevealedCardWithoutShuffling`・`testTc036SwappedInRowCardDoesNotTriggerItsAcquireEffect` |
| 142 | 名声 2 | 生成データ | `testRevisedValues` |
| 143 | 準備フェイズの制限を外す | `MARK_TOP_AFTER_SHUFFLE`、`ReturnPhase` | `testTc0401AndTcA2…`・`testBeaconRecordHasNoPhaseRestrictionAnymore` |
| 144 | 名称 | `CardKey::PurificationWand` | `FameModifiersTest::testPurificationWandNeedsTheCharm`・`CardTextsTest` |
| 146 | 名声 3、優先度 5、付加カード | `AttachCard`、`DrawResolver` | `testExample14*`・`testAttachedSuperflareStopsUnresolvedEffects`・`testPodReturnsTheHostAndTheAttachedCardTogether`・`testQ430…` |
| 147 | 探査力変動・名声変動を持たない対象 | `PowerMod`（`lacksPowerChange`） | `testGravityInverterRewritesEveryCard…`・`testQ482…` |
| 148 | Unknown +3 を削除 | `CardDefinitions` | `FameModifiersTest::testMapToGloryHasNoFameChangeAnymore` |
| 154 | 名声 5 | 生成データ | `testRevisedValues`・`testExample13a…` |
| 157 | 探査力 0、2 ラウンド目以降 +1 | `PowerSelfBonus`（`ROUND_AT_LEAST`） | `testSafeVoyageCharmAddsOneFromTheSecondRound`・`FinalScorerTest` |

## 019 の受け入れ条件

| 項目 | 判定 | 根拠 |
| --- | --- | --- |
| U-01 の回答 | 作者の回答待ち | 暫定案 P1 |
| U-05 | 満たす（既に `[x]`） | A1。`data/` は差分なし |
| 018 と `cardInfo`（§9.7）が合う | 満たす | `CardInfoView` の項目（`printedId`・`face`・`words`・`effects[].trigger`・`priority`）が §9.7 と一致 |
| markdownlint | 満たす | `npm run lint:md` 0 件 |
| 80 セル・`check-sprites` | 満たす | `sprite-layout.mjs`（28 + 26 + 26）、`check:sprites` OK |
| `import-revised-faces.mjs` | 満たす（注） | テスト 11 件（検査の失敗の各種・再実行で同じ出力）、`revised-source.json` に commit と SHA-256。現 HEAD への `--check` は 151.png で失敗（気づきを参照） |
| 文字の重ね・境の値 | 満たす | `BOARD_TEXT = false`、`renderFaceText` の規則（`size × f × s ≥ 下限`）、`check-faces` の「規則どおりに省かれる」「盤面のカードに文字の層が無い」。境は丸めの注記あり |
| 全カード × 言語 | 一部だけ | 上の表 |
| 全文を拡大表示で読める、タッチ操作 | 満たす | `check-faces`「全文が拡大表示で出る」、`check-zoom` の長押し・閉じるタップ・単発タップ・ホバー |
| 下の欄 | 満たす | 「二重に出さない」「凡例の行が常に出る」 |
| 準備場の古いカード | 満たす | `check-board`「準備場の古いカードの見える帯にチップが出ている」。`4p-prep-long` の画像を見た |
| 除外場 | 満たす | `check-board` の除外場 14 項目 |
| 探査列 | 一部だけ | 上の表 |
| 英語の用語 | 満たす | `check-board`「古い用語が無い」（画面 9、ソース 75）。`clienttranslate` の grep でも残りなし（カード名の Charm を除く） |
| `card-text-ja.csv` | 満たす | 再生成して差なし |
| `preview:check` の追加 | 一部だけ | 上の表 |
| `ui-conventions.md` | 満たす | §1〜6 のとおりの章立てと、§7 のチェックリスト。`docs/README.md` に索引あり |
| §12 のチェックリスト | 満たす | #93・#97 の説明に表がある（#88・#99 には無いが UI の変更ではない） |
| 画像に残る文字 | 満たす | 16 面（語を持つ 12 面、国旗・乗組員、Unknown、お守り、154 など）を目視。数字・符号・ID だけ |
| 書体 | 満たす（注） | `src/fonts/` に Barlow の woff2 2 つと OFL の `.txt`、`preview.css` に `@font-face`、`FACE_FONT_CHECKS` |
| 盤面の数字 | 満たす | `check-board`「チップの字が 11 px 以上の太字」8 画面 |
| 翻訳（U-20） | 満たす | 日本語は画面に出ない（`nameJa` はデータで持つのみ）。和文は CSV |
| スプライトとカード定義の同じ版 | 満たす | `card-registry.json` と `revised-source.json` が同じ commit `11466b1`。`check:sprites` が `FaceCells`・`Game.js` と一致 |

## 005 §14 の受け入れ条件（未チェックだった 2 件）

| 項目 | 判定 | 根拠 |
| --- | --- | --- |
| `lint.yml` の変更が先に `main` に入っている | 満たす | `git show origin/main:.github/workflows/lint.yml` に `branches: [main, feat/revised-5a]` |
| 統合ブランチ宛ての PR の説明に `test:integration` の結果 | 一部だけ | 上の表 |

## 015〜017 の受け入れ条件

- 015: 作者の回答（No.1〜7）の項目が残り、5B・5C があるので変えない。
- 016: 規定枚数・ドロー時・探査力変動・お守りの名声・探査列の補充は 018 の項目で確認済み。ABYSS・2 人用・5〜6 人（5B・5C）は対象外。未確定事項の回答欄の項目が残る。
- 017: 5A に関わる項目（STANDARD 58 種の表との一致、`check:cards`、26 枚の扱い、再取り込みの手順）は満たす。ABYSS の 56 種と英文の一致の検査（`revision: data/en/cards.csv` との一致）は 5A の範囲外・未確認。チェックボックスは触らない。

## 監査の後の対応

監査（2026-12-13）の後の対応の記録。上の本文は書き換えていない。

| 監査で「一部だけ」だった項目 | 対応 |
| --- | --- |
| 019 全カード × 英語・日本語・擬似言語で枠に収まる（日本語の検査が無い） | 解消。#104（I-28b）で `check-faces.mjs` に `ja` を足した |
| 019 探査列（補充、アニメーションを切っても同じ） | 解消。#104（I-28b）で `check-board.mjs` に補充の位置と、アニメーションの有無での最終の配置の検査を足した。そこで見つかった表示の不具合（画面を開いた直後の初期配置のアニメーションに、続く通知の移動が重なって配置が崩れる）は、#105（I-26c）で直した |
| 019 `preview:check` に §10.2 の検査が加わる | 解消。上の 2 件（#104・#105） |
| 018 `main` への入れ方（案 A） | 解消。2026-12-13 に PR #106 で `main` に入れた（merge commit `339f1c0`）。直後の `main` の自動同期が成功した（run 49050227478。`Check sprites` が通り、122 ファイルを転送。`fonts/` の 3 ファイルを含む）。入れる前に、統合用のブランチを手動実行の `mode: sync` で Studio に同期している（コミット `29bbb71`。run 49040185999。成功。122 ファイル）。統合用のブランチは、ローカル・リモートとも削除した |
| 005 §14 統合ブランチ宛ての PR の説明に `test:integration` の結果 | 統合用のブランチが終わったので、これ以上は直さない（#93・#94・#97・#98 は PHP の `src` を変えていない PR） |
| 018 コードにカードを数字のリテラルで参照しない（テストのコードの typeId の整数） | 対応しない。`src/` と `Game.js` は 0 件。テストのコードの番号のリテラルは、そのまま残す |

まだ残っているもの:

- BGA Studio の実物での動作確認（作者が行う。まだ誰も行っていない）。
- テストのコードの番号のリテラル（上のとおり、対応しない）。
