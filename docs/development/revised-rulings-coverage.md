# 改訂版の Q&A の裁定とテストの対応表

改訂版（段階 5A・5B。STANDARD 58 種・2〜4 人）の Q&A の裁定（仕様書 [017](../specs/017-revised-card-data.md) §9 の索引。原文は revision の `data/qa.csv`）のうち、5A の実装に直接かかわるものを、どのテストが押さえているかを一覧にする。仕様書 [018](../specs/018-revised-engine.md) §13-4 が挙げる裁定を含む。2026-12-13（I-28）に作った。

## 対象と区分

- 対象: `qa.csv` の `set` が STANDARD か共通で、`status` が「確認済み」「公開済み」のもの。ABYSS・BLUR・CREW & DUAL（国家・イベント・整備場・鑑定）のカードが要る裁定、`status` が想定のものは、この節の対応表では対象外（2 人用ルール（AI）の STANDARD に関わる裁定は、5B で「2 人用ルール（段階 5B）」の節に、ABYSS の裁定は 5C（I-48）で「ABYSS」の節に入れた）（「対象外」の行に理由を書く）。
- 期待値は、テストを書くときに**裁定の答えから導いた**。実装に合わせて期待値を変えていない。
- 区分: **既存**（このタスクの前からテストがある。Q 番号がテストに書かれていないものも、同じ場面を見ていれば数える）、**追加**（このタスクで足したテスト。`tests/Unit/RevisedRulingsPowerTest.php`・`tests/Integration/RevisedRulingsDrawTest.php`・`tests/Integration/RevisedRulingsExploreTest.php`）、**食い違い**（裁定の答えと実装が違う。テストは裁定どおりの期待値で書き、`markTestIncomplete` にした）、**対象外**。

## 食い違い

なし。Q411（何かの部品の横の国旗・乗組員を、準備場の種別として数える）は、I-23d（2026-12-13）で `PowerMod::node` が付加カードの種別も node の種別に入れるように直し、テストが通る。

## 2026-12-13 の版の更新（revision `07b9518`）の注記

017 §9 の索引を `bee95f2` から `07b9518` に作り直したとき、この表の Q 番号について確かめたこと（詳しくは [revision-diff-2026-12-13](revision-diff-2026-12-13.md)）。テストは変えていない。

- **この表の Q 番号で、答えが変わったもの・取り下げになったものは 0 件。** 新しく足された裁定（Q888〜Q904）も、この表の対象（STANDARD・共通・2 人用）に入るものはない。
- Q393・Q400・Q411 は、`related_card_ids`・`card_ids` の中の ABYSS・BLUR のカードの ID が付け替えられて直っただけ（A127 → A129、B108 → B109）。答えは同じ。Q409 は答えの中の CREW & DUAL のカード名（緋燕旗 → パワー・フラッグ）が変わっただけ。
- **Q060（共通。「1 枚目」の判定）は、2026-12-12 にアーカイブ**（revision 側で決め直し中）。この表には入っていない。実装は 018 N-13 のとおり「今の並びの先頭」で判定し、`PowerModTest::testFirstPreparedBonusUsesTheCurrentOrder`（143・126）が押さえている。作者の決め直しの結果で変わりうる（016 の未確定事項 No.24）。

## 2026-12-21 の版の更新（revision `c09057b5`）の注記

017 §9 の索引を `07b9518` から `c09057b5` に作り直したとき、この表の Q 番号について確かめたこと（詳しくは [revision-diff-2026-12-21](revision-diff-2026-12-21.md)）。**テストは変えていない。**

- **この表の Q 番号で、答えの意味が変わったもの・取り下げになったものは 0 件。**
- **アーカイブになったもの（26 件）**: Q003・Q314・Q330・Q351・Q355・Q359・Q365・Q367・Q450・Q805 と、CREW & DUAL のカードにかかわる Q078・Q101・Q337・Q341・Q354・Q391・Q406・Q408・Q449・Q451・Q460・Q464・Q468・Q589・Q592・Q620。**答えの文は 1 字も変わっていない**（Q450 だけ、答えの中の A107 の名前が「星間直行便」になった）。アーカイブは、revision が、関係するカードの効果が変わったときに自動で付ける印（note に「効果が変わった: <カード>」とある。STANDARD・ABYSS・共通のうち 143「先駆者の道標」〔段の順の入れ替え〕・135・A140〔所属 → 宙域〕に由来するのは Q003・Q359・Q450・Q805。ほかは CREW & DUAL のカード〔O02「巡礼守り」・KA-04「破滅の宝珠」・N08-0「宇宙海賊連合」・CA-10・CA-05・Q03-1 など〕の変更）。**この表のテストが押さえる答えは今も有効なので、期待値は変えない**（アーカイブの裁定を根拠にした実装を巻き戻す必要はない）。
- **Q805（「所属」は 6 種類）は Q992（「宙域」は 6 つ・領域は 8 つ・所属はアイコン全部）に引き継がれた**（Q969 を経て）。135 アップグレードパーツ・A140 女神の息吹の「宙域の種類数」は 6 種類で、お守り・Unknown は数えない。実装（`PowerMod::KINDS`・`FameModifiers::KINDS`）と同じで、`testKindCountOf135IsHalvedAndIgnoresTheCharmAndUnknownBand` などの期待値は同じ。Q145・Q146（STANDARD）は、答えの中の「所属」が「宙域」になっただけ。
- Q054・Q083・Q867 の答えは「発動条件」が「発動タイミング」に、Q544・Q545 は「山札の上を表向きにして」が「先に引いて」に、Q559 は例から麒麟商会が外れただけ。意味は同じ。
- 新しい裁定（STANDARD・ABYSS・共通）: **Q934**（遺物鑑定のドローで獲得・交換・入れ替える効果は使える。Q330 の引き継ぎ）、**Q954**（同じドローの他の効果で引いたカードが準備場から離れても、「引いた」ことをきっかけにする効果は発動する。Q367 の言い換えで、答えは同じ）、**Q992**（上）。**どれも遺物鑑定・国家効果（CREW & DUAL。BGA 版の対象外）の例を使った裁定で、この表の対象（STANDARD 58 種・ABYSS 56 種・2 人用）に新しい期待値は足さない。**
  - **2026-12-25 の訂正**: Q954 の今の答え（`aa770e40`）は逆で、引いたカードを見る効果は、解決するときにそのカードが準備場になければ**発動しない**。BGA 版の実装は、引いたカードが準備場を離れていたら何もしないので、変えない（[017](../specs/017-revised-card-data.md) §1「2026-12-25 の版の確認」）。
- **Q060（共通。「1 枚目」の判定）は、`c09057b5` でも未決定のままアーカイブ**（017 U-22・016 No.24）。実装は変えない。

## 対応表

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q001 | 除外したカードの名声は数えない | 既存 | `ReturnPhaseTest::testFinalScoringCountsDeckFameCharmAndTieBreakers`、`FameModifiersTest::testTcF2ExcludedCardsAreNotCounted` |
| Q003 | 探査山札の上から獲得したカードの獲得時も発動する | 追加 | `RevisedRulingsExploreTest::testQ003AcquireEffectTriggersForACardExploredFromAPileTop` |
| Q004 | 粉塵バキューマで獲得したコロニーキャンプの獲得時も発動する | 既存 | `AcquireEffectsTest::testTc0342And0041ChainedColonyCampTriggersAndDustVacuumStays` |
| Q006・Q007 | 破れた地図・乙女座銀河団の地図は、列と探査山札の上の両方のコストを下げる。両方の所属を持つカードは両方で下がる | 既存 | `ExploreEffectsTest::testTcX1StackedModifiersOnRowPilesAndUnknownBand` |
| Q008 | コストは探査したときに確定する（牽引可能コンテナの 2 枚目は、記録したコストの合計で判定する） | 既存 | `ExploreEffectsTest::testTc0121AdditionalExploreUsesTheSumOfCosts`、`testTc0123RecordedCostsUseTheEffectiveCostWithModifiers` |
| Q013 | 広範囲レーダーで公開した列のカードを、探査する必要はない | 既存 | `ExploreEffectsTest::testStartActionsCanBeSkippedOneAtATime` |
| Q014 | 列が規定枚数を超えていても、帰還で減らさない | 既存 | `ReturnPhaseTest::testRefillDoesNotMoveOrAddAnythingWhenTheRowIsLongerThanTheRegularSizeWithoutHoles` |
| Q015 | コストの増減は、牽引可能コンテナの複数枚の探査それぞれに適用する | 既存 | `CostContextTest::testAdditionalExploreUsesTheSumOfRecordedCosts`、`ExploreEffectsTest::testTc0123RecordedCostsUseTheEffectiveCostWithModifiers` |
| Q016 | リサイクル装置は、準備場の地球を全部まとめて引き直すか選ぶ（一部だけは選べない） | 既存 | `DrawResolverTest::testDrillAndRecycler`（はい・いいえの 1 つの答えだけ） |
| Q017 | ローバー探査機は、探査出力が最小のとき（同点を含む）に働く | 既存 | `ExploreEffectsTest::testRoverProbeAppliesOnlyToTheMinimumOutputAndTies` |
| Q018 | 愛国ロボットは、国旗を後に準備しても +3 | 追加（既存の `PowerModTest::testPatriotRobotAndRelayCamera` に、順を変えた場合を足した） | `RevisedRulingsPowerTest::testQ018PatriotRobotCountsAFlagPreparedAfterIt` |
| Q019 | 中継カメラは、乗組員がカメラより前に準備されているときだけ +2 | 追加 | `RevisedRulingsPowerTest::testQ019RelayCameraNeedsTheCrewPreparedBeforeIt` |
| Q022 | 鉱石ミキサーと重力反転装置が両方あるとき、直後のカードは名声が探査力になる | 既存 | `PowerModTest::testQ394GravityInverterFiresAfterTheOreMixer` |
| Q023 | 太陽系・天の川探査マニュアルは、ゼウスマテリアルも選べる | 追加 | `RevisedRulingsDrawTest::testQ023SolarSurveyManualMayPickZeusMaterial` |
| Q029 | 曇った宇宙望遠鏡の人は、尽きた探査山札のコストのカードを探査できない | 追加 | `RevisedRulingsExploreTest::testQ029CloudedTelescopeCannotExploreAnExhaustedPile` |
| Q034 | 山札の最後のカードが思い出のアルバム・ビッグバンの種でも、山札が無ければストップが優先 | 既存 | `PrepClassifierTest::testMemoryAlbumCannotDrawFromEmptyDeck` |
| Q036 | 核熱ブースターが 1 枚目のとき、直前が無いので何も起きない | 既存 | `PowerModTest::testNuclearBoosterZeroesThePreviousCardWhenNotStopped` |
| Q044・Q145 | アップグレードパーツは自身の所属（おとめ座）も数える | 既存 | `PowerModTest::testUpgradePartsCountKindsUpToThree` |
| Q047 | ビッグバンの種の後、準備終了の人は次の準備選択に戻らない | 既存 | `PrepClassifierTest::testFinishedPlayerIsNotASelectorAfterTheBigBangRound`、`PrepPhaseTest::testBigBangForcesTheDrawForFinishedPlayersWhoStayFinished` |
| Q048 | 強制ドローで思い出のアルバムを引いたら、準備終了の人も次にドローする（N-3） | 既存 | `PrepClassifierTest::testMemoryAlbumRecordForcesAFinishedPlayerToDraw`、`PrepPhaseTest::testMemoryAlbumRecordForcesAFinishedPlayerToDrawOnlyOnce` |
| Q049 | ブラックホール発生機は 0 枚でもよい | 既存 | `AcquireEffectsTest::testTc0552ZeroCardsIsAllowed` |
| Q051 | ゲーム開始時のお守りの持ち主は、厄除けのお守りの獲得時を発動しない | 既存（お守りの獲得時は帰還フェイズの `ReturnPhase::moveCharmStep` だけが起こす。セットアップは起こさない） | `SetupNewGameTest::testCharmHolderIsRandomPlayer`、`testCharmFaceFollowsOption` |
| Q052 | 所有権が自分から自分へ移っても、厄除けのお守りの獲得時が発動する | 既存 | `AcquireEffectsTest::testTc0582TheEffectTriggersEvenWhenTheHolderDoesNotChange` |
| Q053・Q054・Q379 | 横向きのカードは準備枚数に数えるが、所属・探査力などを数える効果には入らない | 既存 | `PowerModTest::testSidewaysCardsAreNotCountedForSymbolsAndKinds`、`testSidewaysCardsHaveZeroPowerAndNoEffect`、`testKnowledgeDatabaseCountsEveryPreparedCardUpToFive` |
| Q055 | 探索で山札の上に置いたカードを、ストップで裏向きに引くと、そのラウンドは準備されない | 既存 | `PrepPhaseTest::testFacedownCardLeavesTheDeckAndTheNextTopIsTheFollowingCard` |
| Q058 | 準備場の途中のカードが離れたら、「直前」は今の並びの 1 つ前 | 追加 | `RevisedRulingsPowerTest::testQ058PreviousCardIsTheOneBeforeInTheCurrentRig`、`RevisedRulingsExploreTest::testQ058PreviousCardIsRecomputedAfterACardLeavesTheRig` |
| Q059 | 最後の準備は、横向きのカードを含めた並びの最後 | 既存 | `ExploreEffectsTest::testFluffyBedNeedsToBeTheLastPreparedCardEvenBeforeASidewaysCardIsNotLast` |
| Q064・Q142 | 所属の組はアイコンの数で作る。両方を持つカード 1 枚で 1 組 | 既存 | `FameModifiersTest::testPairCountOf042UsesTheSmallerSide` |
| Q067 | ブラックホール発生機の候補は、お守り以外のデッキ全部 | 既存 | `AcquireEffectsTest::testTc0551CandidatesCoverTheWholeDeckExceptTheCharm` |
| Q069 | 粉塵バキューマは、探査山札の上のカードも獲得できる | 既存 | `AcquireEffectsTest::testFreeAcquireFromAPileTopRevealsItAndNoCostIsPaid` |
| Q070・Q135・Q136 | 大振りエンジン: 実効コスト 4 以下は列も山札の上も探査できない。コスト 8 のゼウスマテリアルは探査できる | 既存 | `CostContextTest::testOversizedEngineBansCostFourOrLessEverywhereInTheExploreField`、`ExploreEffectsTest::testOversizedEngineBansEffectiveCostFourOrLessIncludingPileTops`、`testOversizedEngineJudgesTheCostAfterLocalMap` |
| Q086 | 優先度が同じ探査力変動の順は、出所の並び（準備場・お守りなど）の決まった順。順で結果が変わる組は探査出力が最大の順を使う | 既存 | `EffectOrderTest::testPicksTheOrderWithTheLargestScore`、`testTieGoesToTheFirstOrderInLexicographicOrder`、`PowerModTest::testSameCardsOfThePriorityAreOrderedToMaximizeTheOutput` |
| Q110 | コストは 0 未満にならない | 既存 | `CostContextTest::testTcX2FloorIsZero`、`ExploreEffectsTest::testSkippingRadarOnlyStillLetsLocalMapBeUsedAndTheCostNeverGoesBelowZero` |
| Q121 | 補充で最も遠い探査山札が尽きたら、終了条件を満たす | 既存 | `ReturnPhaseTest::testRefillThatEmptiesThePile8EndsTheGame` |
| Q123 | 厄除けのお守り・コロニーキャンプで、横向きのカードも除外できる | 既存 | `AcquireEffectsTest::testTc0042SidewaysCardIsACandidate`、`testTc0581TheNewHolderMayExcludeOneCardFromTheirPrepArea` |
| Q124・Q139 | 簡易ワームホールの入れ替えは獲得ではない。獲得時は発動しない | 既存 | `AcquireEffectsTest::testTc036SwappedInRowCardDoesNotTriggerItsAcquireEffect` |
| Q125 | レーザー照準器で予約された列のカード: 粉塵バキューマでは獲得できず、簡易ワームホールでは入れ替えられる | 既存 | `AcquireEffectsTest::testTc0343HeldCardIsNotACandidateForTheOthers`、`DrawResolverTest::testWormholeCanSwapTheCardLockedByAnotherPlayer` |
| Q126 | 観測衛星は、候補が無ければ選択を求めない | 既存 | `DrawResolverTest::testSatelliteWithoutCandidatesIsDoneWithoutAsking` |
| Q127 | ドリル・リサイクル装置で引き直したカードは、それらより後に準備されたカード（準備場の最後） | 追加 | `RevisedRulingsDrawTest::testQ127DrillReplacementIsPreparedAfterTheDrill` |
| Q128・Q430 | 何かの部品の横のカードは、何かの部品の位置で数える | 既存 | `PowerModTest::testQ128GambleChargerNextToTheMysteryPartCountsAtThePartPosition`、`testQ430AttachedNuclearBoosterActsAtTheMysteryPartPosition` |
| Q129 | 鉱石ミキサーは、名声変動を持つ人力発電機を書き換えない | 既存 | `PowerModTest::testOreMixerRewritesTheNextCardToItsFameUnlessItHasFameChange` |
| Q130 | 探索でカードを選ばなくても、山札をシャッフルする | 既存 | `DrawResolverTest::testSearchManualWithoutCandidatesShufflesOnly` |
| Q131・Q132 | 溢れ出る燃料は、準備終了した人（ビッグバンの種で強制ドローした人を含む）に補充させる。補充したカードのドロー時は発動せず、ドローも選べない | 既存 | `DrawResolverTest::testExample5FuelPreparesForFinishedPlayers`、`testFuelRefillsAPlayerWhoWasForcedToDrawByBigBangWhileFinished`、`PrepPhaseTest::testBigBangForcesTheDrawForFinishedPlayersWhoStayFinished` |
| Q133 | 準備終了の人が補充したカードの「直前」は、最後に表向きで準備したカード（裏向きのカードは準備場に入らない） | 既存（裏向きは `Zone::Facedown` で `Zone::Prep` に入らない構造で満たす） | `PrepPhaseTest::testFacedownCardLeavesTheDeckAndTheNextTopIsTheFollowingCard` |
| Q134 | 曇った宇宙望遠鏡の人も、粉塵バキューマで探査列のカードを獲得できる（止めるのは探査による獲得だけ） | 既存 | `AcquireEffectsTest::testDustVacuumIgnoresTheClouded25And26Bans` |
| Q140 | 何かの部品の横が 140・153 のとき、まだ解決していないドロー時を止める | 既存 | `DrawResolverTest::testExample14AttachedJammer`、`testAttachedSuperflareStopsUnresolvedEffects` |
| Q141・Q325 | 140 と 153 が同じドロー: お守りの持ち主から時計回りで先の方が後を止める | 既存 | `DrawResolverTest::testQ141TheEarlierOfJammerAndSuperflareStopsTheOther`、`testExample2JammerSuperflareAndPod` |
| Q144 | 145 の引き直しで引いたカードのドロー時は発動しない | 既存 | `DrawResolverTest::testCardsDrawnAfterReturningDoNotTriggerTheirEffects` |
| Q146・Q805（Q992 に引き継ぎ） | アップグレードパーツは宙域 2 種類につき名声 +1。お守り・Unknown は数えない | 既存 | `FameModifiersTest::testKindCountOf135IsHalvedAndIgnoresTheCharmAndUnknownBand`、`PowerModTest::testUpgradePartsCountKindsUpToThree` |
| Q147 | お守りは準備枚数にも「準備場の〜」にも数えない | 追加（既存の `PowerModTest::testCharmDoesNotAddToAnyCard` に、準備枚数で数えるカードを足した） | `RevisedRulingsPowerTest::testQ147TheCharmIsNotCountedAsAPreparedCard` |
| Q311 | 探査山札の上は、その段の所属で判定する | 既存 | `CostContextTest::testTcX1PileTopsAreJudgedByThePileSymbol` |
| Q319 | 効果による獲得のコスト判定は、増減を反映した後 | 既存 | `AcquireEffectsTest::testTc0341CostIsJudgedAfterTheCostModifiersInEffect` |
| Q321 | 効果による獲得は、探査の 1 枚に数えない | 既存 | `AcquireEffectsTest::testTc0342And0041ChainedColonyCampTriggersAndDustVacuumStays` |
| Q323 | 山札の上を見る効果で見たカードは、他の人に見せない | 既存 | `DrawResolverTest::testSimultaneousDeckEffects`（`deckLooked` に券面を載せない） |
| Q326 | 140・153 は他の人の思い出のアルバム・安全装置を止めるが、優先度 6 のビッグバンの種は止めない | 追加（ビッグバンの種だけは既存の `testExample10BigBangIsNotSuppressed`） | `RevisedRulingsDrawTest::testQ326JammerStopsAlbumAndSafetyButNotTheBigBangSeed` |
| Q327 | 鉱石ミキサーの直後の愛国ロボットは、名声 1 が探査力（+3 は発動しない） | 追加 | `RevisedRulingsPowerTest::testQ327OreMixerStopsThePatriotRobotBonus` |
| Q328・Q476 | 簡易ワームホール: シャッフルしない。入れ替えなければ山札の上に戻す | 既存 | `DrawResolverTest::testWormholeKeepReturnsRevealedCardWithoutShuffling`、`testWormholeSwapAndKeep` |
| Q329 | 観測衛星は使わなくてよい | 既存 | `DrawResolverTest::testSatelliteMayBeSkipped` |
| Q338 | 次の準備選択を縛る効果がぶつかったら、先に解決した方（優先度が大きい方）に従う。同じ優先度は後の方 | 既存 | `PrepClassifierTest::testBigBangForcesDrawForEveryoneWithADeckAndKeepsFinishedPlayersFinished`、`testLaterRestrictionOfTheSamePriorityWins`、`testHigherPriorityRestrictionWinsOverALaterOne` |
| Q339 | 観測衛星が借りた 153 は、まだ解決していない行だけを止める | 既存 | `DrawResolverTest::testBorrowedSuperflareStopsOnlyUnresolvedRows` |
| Q346 | 探査力が効果で上がるカードの印刷の探査力（104・134 は 0、119 は 1） | 追加（巨大シーソー・割れない鏡以外のイベントの場面は対象外） | `RevisedRulingsPowerTest::testQ346PrintedPowerOfTheCardsThatGainPowerByEffect` |
| Q348 | 鉱石ミキサーの直後の核熱ブースターは、探査力変動が発動せず、名声 3 のまま | 既存 | `PowerModTest::testQ348OreMixerStopsTheNextNuclearBooster` |
| Q368 | 牽引可能コンテナの 2 枚目に Unknown を選べる（合計コストが探査出力以下なら）。探査出力は変わらない | 追加 | `RevisedRulingsExploreTest::testQ368TowableContainerMayTakeTheUnknownBandAsTheSecondCard` |
| Q373 | 強制ドローでも、ドローしたのが 1 人だけなら準備失敗 | 既存 | `PrepClassifierTest::testRevealOfASingleForcedDrawIsSoloDraw`、`PrepPhaseTest::testBigBangWithOnlyOnePlayerWhoCanDrawIsSoloDraw` |
| Q380 | 「最小なら」は、同数でも成り立つ | 既存 | `ExploreEffectsTest::testRoverProbeAppliesOnlyToTheMinimumOutputAndTies` |
| Q393 | 145 が 132 を戻したら 132 は解決しない。154 は戻されても残る | 既存 | `DrawResolverTest::testPodReturnsPendingEffectsButNotTheBigBangRecord`、`testExample13aBigBangReturnedByPod` |
| Q394 | 重力反転装置は、鉱石ミキサーの直後でも発動する（上位互換） | 既存 | `PowerModTest::testQ394OreMixerCannotStopTheGravityInverter` |
| Q400 | 何かの部品を戻すときは、付加カードも一緒に戻し、補充は 1 枚 | 既存 | `DrawResolverTest::testPodReturnsTheHostAndTheAttachedCardTogether` |
| Q408 | お守りの +1 も半減に含める | 既存 | `PowerModTest::testCharmIsAddedBeforeHalving` |
| Q409 | 核熱ブースターで 0 にした後の、優先度 2 の足し算は足す | 既存 | `PowerModTest::testQ409AdditionAfterTheNuclearBoosterStillCounts` |
| Q410 | 鉱石ミキサーの直後の何かの部品は、名声を合わせた値が探査力 | 既存 | `PowerModTest::testQ410OreMixerRewritesTheMysteryPartWithItsAttachedFame`、`testQ410AttachedGravityInverterDoesNotFireWhenTheOreMixerStopsIt` |
| Q411 | 何かの部品の横の国旗は、準備場の国旗として数える | 追加（I-23d で修正） | `RevisedRulingsPowerTest::testQ411AttachedFlagCountsAsAFlagInThePrepArea`、`testQ411AttachedCrewCountsForTheRelayCameraByTheMysteryPartPosition` |
| Q429 | 観測衛星が借りたドリルが引き直せるのは、観測衛星の直前のカード | 追加 | `RevisedRulingsDrawTest::testQ429SatelliteBorrowingTheDrillReturnsTheCardBeforeTheSatellite` |
| Q470・Q108 | Unknown を獲得しても、そのラウンドの探査は続く。牽引可能コンテナは 2 枚目を探査できる | 追加 | `RevisedRulingsExploreTest::testQ108AndQ470TheRoundContinuesAfterTheUnknownBandIsAcquired` |
| Q480 | 同点は Unknown の獲得 → ラニアケア → おとめ座 → 天の川 → 太陽系が少ない人 | 既存 | `FinalScorerTest::testAuxOrdersTheTieBreakersInPriority` |
| Q482 | 何かの部品の横が人力発電機のとき、重力反転装置は何かの部品に効かない | 既存 | `PowerModTest::testQ482AttachedCardWithPowerChangeIsNotRewrittenByTheGravityInverter` |
| Q504 | 探査出力で届くカードがあっても、何も獲得せずにパスしてよい | 追加 | `RevisedRulingsExploreTest::testQ504MayPassEvenWhenSomethingIsAffordable` |
| Q559 | 効果による獲得で、コストの条件を満たせば Unknown を獲得できる（そのラウンドでゲームが終わる。STANDARD の 136 では届かない） | 追加（I-52） | `AcquireEffectsTest::testQ559FreeCandidatesIncludeUnknownOnlyWhenItsCostAfterTheModifiersIsWithinTheLimit`、`testQ559FreeAcquireOfUnknownMarksTheGameEndAndOnlyWhenItIsACandidate`、`testQ559FreeAcquireOfUnknownIsRefusedWhenItsCostIsTooHigh`、`testQ559ZombieDustVacuumTakesUnknownOnlyWhenItIsTheOnlyCandidate`、`testTc0341CandidatesAreExploreFieldCardsWithEffectiveCostFourOrLess`（STANDARD では届かない）、`AbyssGainEffectsTest::testQ559A109CanGainUnknownWhenItsCostAfterTheModifiersIsSixAndItEndsTheGameThisRound`、`testQ559A109DoesNotOfferUnknownWhenItsCostIsStillTooHighOrItWasAlreadyGained`、`testQ559A145OffersUnknownWhenItIsAtLeastTwoCheaperThanTheGainedCardAndGainingItEndsTheGame`、`testQ559A145DoesNotOfferUnknownWhenItIsOnlyOneCheaperThanTheGainedCard`、`testQ559DustVacuumStateAcceptsUnknownOnlyWhileItsCostIsWithinFour`、`testQ559DustVacuumStateRejectsUnknownWhoseCostIsTooHigh`、`testQ559AnAiHoldingA145TakesUnknownWhenItIsACandidate`、`AiEffectPolicyTest::testQ559TheAiTakesUnknownWhenItIsACandidate` |
| Q789 | STANDARD だけを 4 人で遊ぶと、探査列は 4/3/2/2 枚 | 既存 | `SetupNewGameTest::testCardCountsAndZones` |
| Q850 | 「準備場の 1 枚を」は、そのカード自身も選べる | 既存 | `AcquireEffectsTest::testTc0553CanExcludeItselfAndTcSelectionRules` |
| Q853 | 探査中の行動は手番の初めに優先度の順に出る。コストの増減は手番の間ずっと | 既存 | `ExploreEffectsTest::testTc0113RadarComesBeforeLocalMapAndTheOrderIsFixed` |

## 対象外にしたもの

| Q | 理由 |
| --- | --- |
| Q057・Q066・Q075・Q084・Q313・Q322・Q330〜Q333・Q342・Q343・Q344・Q345・Q347・Q350・Q351・Q357・Q365・Q367・Q369・Q370・Q374・Q375・Q314・Q316・Q867 | 整備場・帰還整備・鑑定・イベント・国家・ABYSS・CREW & DUAL のカードが要る（STANDARD 58 種にない）。5C 以降 |
| Q077 | 「不変の真理」（BLUR のイベント）が要る |
| Q109・Q312 | 交信アンテナ（CREW & DUAL のカード）・遺物鑑定が要る |
| Q120・Q513・Q364 | CREW & DUAL・ABYSS のカードが要る（Q364 の「除外場の別の人の初期カードを獲得・整備する」は 5A に無い。除外場に同じ `typeId` のカードが並ぶことは `CardRepositoryTest::testVoidKeepsTheRemoverAndTheRemovalOrder` で見る） |
| Q320 | 初期漂流カードのコスト 0 は、国家の初期カードと「準備場のコストが全て違えば」が要る（STANDARD の効果は、初期漂流カードのコストを使わない）。コストの値は `CardDefinitionsTest` が見る |
| Q359 | 「シャッフル後に山札の上に置く」効果が 2 つ以上重なる場面は、先駆者の道標（143）が 1 種類しかない 5A では起きない（ABYSS のカードと重なる） |
| Q820 | 2 人用ルールの物理のダイスの代用（探査手番カード）。BGA ではサーバーの乱数で振るので不要（016 §6-6） |
| Q778・Q779〜Q782・Q796・Q798・Q804 など、2 人用ルールのうち CREW & DUAL・BLUR・ABYSS のカードが要るもの | STANDARD にないカードが要る（Q778 の STANDARD 版は、小型衛星（125）の左隣で、Q775 の行が見る） |
| （注）Q140・Q141 | `status` は「想定」だが、016 No.7 と 018 §13-4 が挙げているので、対象に含めた（対応表の既存の行） |

## 2 人用ルール（段階 5B。人 2 人 + AI）

2 人用ルールの裁定（revision の `qa.csv` の「2 人用」タグ）のうち STANDARD に関わるものと、それを確かめるテストの一覧。仕様書 [020](../specs/020-two-player-ai.md) §3・§4 が実装の基準。通しのテスト（`tests/Integration/TwoPlayerPlaythroughTest.php`）は、本物の状態クラスと `Game` を、AI の席がある 100 ゲームで最後まで流し、ダイス（Q634）・探査（Q635）・勝敗（Q633）を毎ゲーム確かめる。

| Q | 裁定の要点（STANDARD） | 区分 | テスト |
| --- | --- | --- | --- |
| Q633 | 3 人用の準備で、AI は余った初期漂流カード 1 組を持つ。お守りの初期の持ち主は人の 2 人から | 追加 | `AiSeatFoundationTest::testTwoPlayerSetupUsesThreePlayerRowsAndGivesTheAiAStarterDeck`、`testCharmStartsWithAHumanNeverTheAi` |
| Q633 | 2 人とも AI より名声が少なければ 2 人とも負け。同点は負けではない。人 1 人でも AI に勝てば 2 人の名声で決める | 追加 | `AiOutcomeTest::testBothLostWhenBothHumansScoreLessThanTheAi`、`testTieWithTheAiIsNotALoss`、`testNotBothLostWhenOneOrBothHumansBeatTheAi`、`AiOutcomeIntegrationTest::testBothLoseWhenBothHumansScoreLessThanTheAiQ633`、`testTieWithTheAiIsNotALossQ633`、`testOneHumanBeatsTheAiAndTheOtherLoses`、`testBothHumansBeatTheAi` |
| Q633 | AI の名声は、デッキとお守りを人と同じ計算で出す（D-1。STANDARD のお守りの名声も数える） | 追加 | `AiOutcomeIntegrationTest::testAiAmuletFameCountsLikeAHumansD1` |
| Q634 | ダイスの出目が準備枚数より大きければドロー、そうでなければストップ。0 枚は必ずドロー、6 枚以上は必ずストップ | 追加 | `AiDiceTest::testWantsDrawFollowsTheQ634Table`、`AiPrepTest::testQ634AiDrawsWhenTheDieIsGreaterThanItsRigSize`、`testQ634AiStopsWhenTheDieIsNotGreaterThanItsRigSize`、`testQ634AiDrawsWhenTheDieIsOneMoreThanItsRigSize`、`testQ634AiAlwaysStopsWithSixOrMoreCards` |
| Q634 | 「1 人だけドロー」は AI も数える（AI だけがドローなら AI の準備失敗。AI がストップして人 1 人だけがドローならその人の準備失敗） | 追加 | `AiPrepTest::testQ634AiDrawsWhenTheDieIsGreaterThanItsRigSize`、`testQ634LoneHumanDrawerBustsWhenTheAiStops`、`testQ634AiAndOneHumanDrawingIsNotSolo` |
| Q634 | 通しのゲームで、ダイスを振る回・振らない回（強制・準備終了・山札 0 枚）と出目の向きが、毎回規則どおり | 追加（5B の I-36） | `TwoPlayerPlaythroughTest::testHundredTwoPlayerGamesRunFromSetupToTheFinalScoring` |
| Q635 | Unknown を獲得できれば Unknown。そうでなければ獲得できる最も高い段の探査列のいちばん右。その段の探査列になければ探査山札の上。何もなければパス | 追加 | `AiExplorePolicyTest::testQ635UnknownIsChosenWhenItCanBeAcquiredEvenIfOtherCardsAreAvailable`、`testQ635WithoutUnknownTheHighestAffordableTierIsUsed`、`testQ635RowCardWithTheSmallestSlotNumberIsTheRightmost`、`testQ635DeckTopOfTheTierIsUsedWhenTheRowHasNoAffordableCardInThatTier`、`testQ635NothingAffordableMeansPass`、`AiExplorePhaseTest::testQ635TheAiGainsTheRightmostCardOfTheHighestAffordableRowAndNamesItInN41First`、`testQ635TheAiPrefersUnknownAndTheGameEndsAtTheEndOfTheRoundG10`、`testQ635TheAiTakesTheTopOfTheSupplyPileWhenTheTierHasNoRowCardAndDoesNotRevealItInN41`、`testQ635TheAiPassesAutomaticallyWhenNothingIsAffordable` |
| Q635 | 獲得できるかは、探査禁止・ほかの人の予約・コストの増減を反映して決める。段は印刷のコスト | 追加 | `AiExplorePolicyTest::testQ635TheTierIsComparedByThePrintedCostNotTheEffectiveCost`、`AiExplorePhaseTest::testQ635ACardAnotherPlayerHasReservedIsSkipped`、`testQ635ExploreBansInTheAiPrepAreRespectedE8`、`testQ635LowCostExploreBanMakesTheAiPassE8` |
| Q635 | 通しのゲームで、AI の探査の選びと獲得が毎回規則どおり（Unknown・列のいちばん右・山札の上・パス） | 追加（5B の I-36） | `TwoPlayerPlaythroughTest::testHundredTwoPlayerGamesRunFromSetupToTheFinalScoring` |
| Q636 | AI は任意の効果（「てよい」「任意」）を使わない（見る・シャッフルもしない） | 追加 | `AiEffectPolicyTest::testQ636AiDoesNotUseAnOptionalOnDrawEffect`、`testQ636AiDoesNotUseOtherOptionalEffects`、`AiDrawEffectsTest::testCard109TheAiDoesNotReturnThePreviousCard`、`testCard112TheAiDoesNotRedrawEarthCards`、`testCard111TheAiDoesNotChooseACopySource`、`testCard138TheAiDoesNotRevealTheTopOfItsDeckOrSwapE14`、`AiAcquireEffectsTest::testCard158TheAiReceivingTheWardCharmDoesNotUseTheOptionalExcludeQ636`、`AiExplorePhaseTest::testQ636TheAiDoesNotUseTheAdditionalExploreOfTheTowableContainerButAHumanMay` |
| Q636 | 強制の効果の選び方（山札は上から・準備場は最後に準備したカード・探査列はいちばん右）。105・110・152・108・107・136、155 は 0 枚 | 追加 | `AiEffectPolicyTest::testQ636AForcedEffectIsNotSkippedAsOptional`、`testCard105KeepsTheTwoSeenCardsInTheSeenOrder`、`testCard110PutsTheSeenCardOnTop`、`testCard152KeepsTheFirstSeenCardOnTopAndPutsTheSecondOnTheBottom`、`testCard108ReservesTheRightmostCardOfTheHighestRow`、`testCard107ExcludesTheLastPreparedCardEvenIfItIsSideways`、`testCard136GainsTheRightmostCardOfTheHighestRowAmongTheCandidates`、`testCard155ExcludesNoCardsByThe015No18Answer`、`AiAcquireEffectsTest::testCard107TheAiExcludesTheLastPreparedCardQ636` |
| Q636 | AI の強制の効果は、人を待たずにその場で解決する（AI をアクティブにしない） | 追加 | `AiExplorePhaseTest::testCard107AForcedChoiceForTheAiIsResolvedInPlaceWithoutAHumanStateQ636`、`AiDrawEffectsTest::testCard105ForTheAiResolvesWhileAHumanStillWaitsInTheSimultaneousState`、`TwoPlayerPlaythroughTest::testHundredTwoPlayerGamesRunFromSetupToTheFinalScoring`（100 ゲームでどの状態も止まらず、AI がアクティブにならない） |
| Q637 | AI も 1 人の人として、準備枚数・探査出力・お守りからの席順で探査手番に入り、お守りを受け取る。AI は手番の初めの行動（42）に入らない | 追加 | `AiExplorePhaseTest::testQ637TheAiTakesAPlaceInTheExploreOrderByPrepCountAndNeverEntersTheStartActionState` |
| Q637・Q830 | 同じ優先度の効果の解決の順に AI の席も入る。AI がお守りの持ち主なら AI から（Q830 は `status` が想定） | 追加 | `PriorityOrderTest::testE7TheAiHoldingTheAmuletResolvesFirstThenClockwiseQ637`、`AiDrawEffectsTest::testE7Q830TheAiHoldingTheAmuletResolvesFirstWhen108And138ShareThePriority`、`testE7Q830WithAHumanHoldingTheAmuletTheHumanHolderResolvesFirst` |
| Q637（145） | AI が持つ暴走転送ポッドは人 2 人が同時・非公開に決める。人が持つときは AI は引き直さない（Q636 の任意の効果） | 追加 | `AiDrawEffectsTest::testCard145WhenAHumanHoldsItTheAiIsNotAnOtherPlayerAndDoesNotRedrawE15`、`testCard145WhenOnlyTheAiDrewAnotherCardNobodyIsAskedE15`、`testCard145WhenTheAiHoldsItBothHumansDecideNormallyE16` |
| Q775・Q778（STANDARD） | 人の効果の「左隣」「右隣」は AI を飛ばす（左隣も右隣も、もう 1 人の人）。AI の効果の隣はふつうどおり。STANDARD で隣を見るのは小型衛星（125）だけ（Q778 のネプトゥヌスの水車は CREW & DUAL。同じ左隣の判定を使う） | 追加 | `NeighborsTest::testHumansSkipTheAi`、`testAiHasOrdinaryNeighbors`、`testBothCountsTheSameHumanTwiceForHumans`、`testWithoutAiLeftIsNextSeatAndWrapsAround`、`AiSeatFoundationTest::testMicrosatelliteLeftNeighborSkipsTheAiForHumans` |
| （Q633 の席・BGA の仕組み） | AI が BGA のプレイヤーでないことによる、通知の宛先・得点の保存・統計・多重アクティブ・`getAllDatas` の扱い。3〜4 人のゲームが `playerextra` に触れない | 追加 | `TwoPlayerPlaythroughTest::testHundredTwoPlayerGamesRunFromSetupToTheFinalScoring`、`testThreeAndFourPlayerGamesRunWithoutTheAiAndWithoutTouchingPlayerextra`、`NoPlayerextraTest::testWholeRoundRunsWithoutThePlayerextraTable` |

通しのテストの代用品が、本物の BGA と同じ厳しさかを確かめるテストは `TwoPlayerPlaythroughTest::testTheStateMachineRejectsWhatTheRealFrameworkRejects`。強制の効果のカードの番号の対応は `testTheForcedAiCardsAreMappedToTheRightCardTypes`。

## ABYSS（段階 5C。ABYSS のカード 56 種・コスト 10・整備場・5〜6 人）

ABYSS の裁定のうち、仕様書 [021](../specs/021-abyss-engine.md) が根拠にしたもの（§14-2 の表と、§9 の表・§6・§7・§8 に出る Q 番号）を、確かめているテストと対応させる。I-48（2026-12-13）で作った。区分の意味は上と同じ。**ABYSS の裁定のテストは、エンジンの各タスク（I-40〜I-47）が裁定の答えから期待値を導いて書いた**ので、区分はすべて「既存」。I-48 で足したのは通しのテスト（`AbyssPlaythroughTest`）だけで、Q 番号を 1 つずつ確かめるテストではない（通しのテストは、本物の状態クラスが ABYSS のゲームを最後まで通ることと、不変条件を見る）。

- 対象: `qa.csv` の `set` が ABYSS・共通・STANDARD で、ABYSS のカード・整備場・コスト 10・5〜6 人の場面を確かめる裁定。`set` が CREW&DUAL・BLUR でも、答えが **ABYSS のカードの動きを決める**もの（例: Q082 は国家の効果の例だが、A117 が 1 人だけのドローで働かないことを決める）は、ABYSS のカードの場面で対応させた。
- 「テスト」の欄の `Unit/AbyssPowerFameTest` は `tests/Unit/AbyssPowerFameTest.php`、`AbyssPowerFameTest`（接頭辞なし）は `tests/Integration/AbyssPowerFameTest.php`。そのほかの名前は `tests/Integration/` のファイル。

### 整備・整備場

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q066 | 整備場のカードはデッキに含まれ、名声に数える（除外場は数えない） | 既存 | `AbyssPowerFameTest::testFameChangeCountsTheDockButNotTheVoid`、`AbyssEndTest::testDockedAbyssCardsAreCounted`、`AbyssReturnTest::testDockCardsCountAsTheDeckInTheFinalRoundFameQ312` |
| Q342 | 整備場の縦のカードを横にしても整備ではなく、整備時は発動しない | 既存 | `AbyssDrawEffectsTest::testA102TurnsOneUprightDockCardSidewaysAndItsOnDockDoesNotTriggerQ342`、`EffectRunnerTest::testA114TriggersEvenWhenDockedSidewaysQ453AndTurningInTheDockDoesNotQ342` |
| Q389 | 整備場のカードと探査列のカードの交換は整備ではなく、向きは出したカードと同じ | 既存 | `AbyssDrawEffectsTest::testA134SwapsADockCardWithARowCardOfTheSameCostAndTheOnDockDoesNotTriggerQ389` |
| Q479・Q362 | 何かの部品と横のカードは、整備場ではそれぞれ 1 枚。帰還整備は 2 枚とも整備する | 既存 | `AbyssReturnTest::testAttachedCardsAreDockedAsSeparateCardsWithTheirOwnOrderQ362Q479`、`Unit/AbyssPowerFameTest::testQ479A118CountsTheMysteryPartAndItsAttachedCardAsTwoInTheDock`、`EffectRunnerTest::testAnAttachedA114TriggersItsOnDockWhenItsHostIsDockedAndThenTheyAreSeparateCardsNo15Q479`（付加カードの整備時は宿主と一体で出る。作者の裁定 No.15） |
| Q364・Q384 | 除外場から整備するのは獲得ではない。他の人の初期カードも、いま除外したカードも選べる | 既存 | `AbyssGainEffectsTest::testA133BanishesUpToFiveFromTheDeckIncludingTheDockThenDocksTheSameNumberFromTheVoidIncludingTheJustBanishedQ384Q364`、`testA133CanDockAnotherPlayersStarterCardFromTheVoidQ364` |
| Q521 | デッキの整備の候補に、整備場のカードは入らない（獲得したカードは入る） | 既存 | `AbyssDrawEffectsTest::testA146DocksUpToFourOfTheDeckAndAlwaysShufflesQ521`、`AbyssGainEffectsTest::testA149DocksUpToFiveFromTheDeckAndNeverOffersTheDockQ521Q435` |

### 帰還

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q081 | 準備失敗で横向きのカードは帰還整備も帰還時も発動しない | 既存 | `AbyssReturnTest::testReturnDockPutsOnlyFaceUpBadgeCardsSidewaysIntoTheDockAndSkipsPrepFailureQ081` |
| Q312 | 最終ラウンドも帰還フェイズを行う | 既存 | `AbyssReturnTest::testDockCardsCountAsTheDeckInTheFinalRoundFameQ312` |
| Q343 | 帰還整備は任意（A128） | 既存 | `AbyssReturnTest::testAHolderOfA128CanDeclineEachReturnDockCardQ343` |
| Q374・Q436 | 解決する前に準備場を離れたカードの効果は発動しない。順は自分で選ぶ | 既存 | `AbyssReturnTest::testOrderMattersSoThePlayerChoosesAndACardLeftBeforeItsTurnDoesNothingQ374Q436`、`testAnEffectResolvedFirstCanStillBeUsedAndTheOtherPlayerKeepsWaitingNothingQ374`、`testPriorityOneReturnEffectsLeftInTheRigAreRecordedWithoutBeingResolvedQ436`、`AbyssReturnAmuletTest::testA111CardThatLeftTheRigBeforeItsTurnDoesNothingQ436` |
| Q452 | 整備状態を変えない（A149）。縦は縦のまま、横は横のまま | 既存 | `AbyssReturnTest::testA149KeepsUpToThreeDockCardsIncludingThoseDockedThisReturnAndTheShuffleLeavesThemQ452` |
| Q359 | シャッフル後に山札の上に置く効果が 2 つ以上あれば、順を選び、最後に置いたカードが一番上 | 既存 | `AbyssReturnAmuletTest::testTwoCardsToPutOnTopOfTheSamePlayersDeckAskTheOrderAndTheLastPlacedIsOnTopQ359` |
| Q341 | 整備場にある A148 の獲得時は何も起きない（自分を整備し直さない） | 既存 | `AbyssReturnAmuletTest::testA148AlreadyInTheDockWhenItsGainIsResolvedDoesNothingQ341`、`testA148GainedDocksItselfFromTheAcquiredCardsQ341` |
| Q450 | 整備した 143（先駆者の道標）も、シャッフル後に山札の上に置く | 既存 | `AbyssGainEffectsTest::testA107OffersToDockTheGainedCardOnlyAfterItsOwnGainEffectsHaveResolvedQ472Q450` |
| Q355・Q432・Q515 | お守りは表裏の組で、裏返した面の獲得時は（まだなら）発動し、同じ面の獲得時は 2 度出ない | 既存 | `AbyssReturnAmuletTest::testA111FlipsTheAmuletToTheWardCharmAndItsGainTriggersBecauseItWasNotResolvedYetQ355Q432`、`testA111FlippingTheStrongAmuletToA156ResolvesA156sGainQ432`、`testFlippingBackToAFaceAlreadyResolvedDoesNotResolveItsGainAgainQ515` |
| Q467・Q463 | 5〜6 人のお守りの獲得時は（強）→（弱）の順（BGA は同時）。A156 は 2 枚まで選び、整備か除外 | 既存 | `AbyssReturnAmuletTest::testAStrongA156MovedToTheLowestOutputPlayerResolvesItsGainThenReturnsToTheAmuletNotToReturnStartQ432Q463Q467`、`AbyssGainEffectsTest::testA156PicksUpToTwoThenAssignsEachToTheDockOrTheVoidQ432Q463Q467` |
| Q592 | 同じ人が続けて持っても獲得時が発動する | 既存 | `AbyssReturnAmuletTest::testTheSameHolderKeepingTheStrongAmuletStillResolvesItsGainQ592` |
| Q589 | 5〜6 人の（弱）の最初の持ち主は（強）の持ち主の左隣。移動は小さい出力の 2 人 | 既存 | `AbyssReturnAmuletTest::testTwoAmuletsMoveToTheTwoLowestOutputsStrongFirstAndEachHolderGetsOneQ589`、`LargeTableSetupTest::testAmuletsAreStrongPlusWeakAndWeakHolderIsTheLeftNeighbour` |
| Q085（想定） | 帰還時の効果も優先度（大きい順）と、同じ優先度はお守りの持ち主から時計回りで解決する。自分の効果どうしは好きな順 | 既存（一部） | 自分の効果どうしの順は `AbyssReturnTest::testOrderMattersSoThePlayerChoosesAndACardLeftBeforeItsTurnDoesNothingQ374Q436`。**他の人の効果との順で結果が変わる組が ABYSS の帰還時にない**（どれも自分のカードだけに作用する）ので、持ち主からの順は確かめていない |

### ドロー時・準備中

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q075 | 整備中(ドロー時) も、A152 など「ドロー時は発動しない」で止まる | 既存 | `AbyssDrawDockEffectsTest::testA152AlsoStopsOthersDockedOnDrawEffectsQ075` |
| Q082・Q399 | 1 人だけのドローは、そのドローのドロー時（整備中(ドロー時) も）を解決しない | 既存 | `AbyssDrawDockEffectsTest::testA117IsNotUsedByAnotherPlayerOrWhenOnlyOnePlayerDrawsQ082`、`AbyssPrepSwitchTest::testA136IsNotOfferedToAStopperWhoDoesNotOwnItOrWhenOnlyOnePlayerDrawsQ399Q404Q405` |
| Q083（想定）・Q829 | 優先度の大きい効果が先。同じ優先度は（強）のお守りの持ち主から時計回り（持ち主に効果がなくても持ち主から数える） | 既存 | `AbyssDrawEffectsTest::testPriorityThreeAbyssEffectsResolveBeforePriorityTwoOnesAndInSeatOrderQ829`、`AbyssDrawEffectsTest::testTwoPlayersWithAbyssPriorityTwoEffectsAreAskedAtTheSameTimeAndTheLastOneMovesOnR4`、`Unit/PriorityOrderTest::testHolderComesFirstThenClockwise` |
| Q830（想定）・Q445（想定） | AI がお守りの持ち主なら AI から時計回り。A132 と 108 は持ち主からの順に先に解決した方のとおり | 既存 | `AiDrawEffectsTest::testE7Q830TheAiHoldingTheAmuletResolvesFirstWhen108And138ShareThePriority`、`testE7Q830WithAHumanHoldingTheAmuletTheHumanHolderResolvesFirst`、`AbyssDrawEffectsTest::testPriorityThreeAbyssEffectsResolveBeforePriorityTwoOnesAndInSeatOrderQ829`（A132 と 108 の組） |
| Q350・Q415 | 時間停止装置（150）・A150 の後選びは、他の人が選んだ後に同時（毎ラウンド） | 既存 | `AbyssPrepSwitchTest::testA150AndTheTimeStopperRecordChooseAtTheSameTimeAfterTheOthersQ350`、`testA150IsALateChooserEveryRoundNotOnlyTheNextOneQ415` |
| Q361・Q483 | A117 は引いたカードのドロー時を 2 回にしてよい（任意）。引いたカードだけ。A129 は 1 回のドローで 2 回は使えない | 既存 | `AbyssDrawDockEffectsTest::testA117MakesTheDrawnCardsOnDrawTriggerTwiceQ361`、`testA117CanBeDeclinedAndIsNotAskedWhenTheDrawnCardHasNoOnDrawQ483`、`testA129CanBeDeclinedAndItsOwnerNeverAsksTheAiOrAnotherPlayerQ483` |
| Q403・Q419 | A129 は A143 の探索の後に使え、補充するのは探索で上に置いたカード。A123 の整備場の効果の準備 | 既存 | `AbyssDrawDockEffectsTest::testA129FirstMakesTheDrawnCardsOwnEffectNotTriggerQ403Q393`、`testA129PutsTheDrawnCardAndItselfOnTheBottomAndRefillsTheCardSearchedFirstQ403`、`testA123InTheDockDocksTheDrawnCardAndPrepsItselfQ419` |
| Q404・Q405 | A136・A120 は「ストップしかできない」縛りを破れない。ストップからドローに変えたら裏向きのカードを表で準備し、準備終了にならない | 既存 | `AbyssPrepSwitchTest::testA120StoppersWhoAreForcedOrDecliningStayStoppedAndTheDecisionIsHiddenUntilAllDecideQ404`、`testA120LetsTheStopperSwitchAndTheirCardIsResolvedAsTheSameDrawQ405`、`testA136LetsAStopperSwitchToDrawAndTheCardIsPlayedFaceUpQ405` |
| Q407・Q471 | A152 は持ち主がドローしなくても他の人のドロー時を止める（持ち主のは止めない） | 既存 | `AbyssDrawDockEffectsTest::testA152StopsOthersOnDrawEvenIfItsOwnerDoesNotDrawAndNotItsOwnersQ471Q407` |
| Q057・Q058 | 補充したカードのドロー時は出ない。直前は今の並び（A103） | 既存 | `AbyssDrawEffectsTest::testA103DocksThePreviousCardAndRefillsOneQ058Q057` |
| Q416 | A122 は自分の山札だけを見る | 既存 | `EffectRunnerTest::testA122OnlyTouchesTheOwnersDeckQ416` |
| Q474・Q475 | A132 は山札の上 1 枚を見てから除外を決める。A131 は山札の上から 3 枚 | 既存 | `AbyssDrawEffectsTest::testA132BanishesTheTopCardThenGainsUpToItsCostPlusTwoOnTopOfTheDeckQ474`、`testA131DocksTheTopThreeThenMayPutOneDockCardOnTopQ475Q331` |

### 探査開始時・探査中

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q074・Q351・Q433 | A135 は手番の前後によらず他の全員の探査開始時・探査中を止める。A152 は探査中（と ドロー時）だけ止める | 既存 | `Unit/ExploreStartTest::testDarkMattersStopsEveryoneElseAndOnlyTheOwnerWorks`、`testDarkMattersStopsTheIncenseExploringHalfOfAnotherPlayer`、`AbyssExploreEffectsTest::testDarkMattersStopsTheOthersAndTheirLaunchSiteStockAndIsRecorded`、`testE14DarkMattersAndIncenseOnDifferentPlayers`、`testIncenseInTheDockStopsOthersExploringButNotTheirExploreStart`。個別のイベント（Q433 の後半）は BLUR なので対象外 |
| Q853・Q867 | 探査開始時は探査手番を決める前に全員が解決する。探査中は自分の手番 | 既存 | `Unit/ExploreStartTest::testThePrepCountComesBeforeTheLaunchSiteStock`、`AbyssExploreEffectsTest::testLaunchSiteStockPutsTheOwnerFirstAmongTheSamePrepCount` |
| Q836・Q837・Q870・Q868 | A124 が先になるのは準備枚数が同じ人の中だけ。複数の持ち主は、普通の決め方で並ぶ（逆順のイベントとの組は BLUR なので対象外） | 既存 | `Unit/ExploreStartTest::testTheFirstPlayerAmongEqualPrepCountsGoesFirstEvenWithAHigherOutput`、`testSeveralOwnersAreOrderedAmongThemselvesByOutputThenDistance`、`AbyssExploreEffectsTest::testLaunchSiteStockWithADifferentPrepCountKeepsTheNormalOrder`、`testTwoLaunchSiteStocksAreOrderedByTheNormalRule` |
| Q671・Q826 | 手番が後の人を止める効果は A135 と同じ。止められた人は自分の探査中を読まない | 既存（A135 の範囲） | `AbyssExploreEffectsTest::testASuppressedPlayerDoesNotReadTheirOwnExploringEffects`、`testASuppressedPlayerLosesTheAdditionalExplore`（Q671・Q826 の国家・マモリビトのカード自体は CREW & DUAL なので対象外） |
| Q437 | Unknown は探査列のカード。A119 の探査禁止は Unknown を除く | 既存 | `AbyssExploreEffectsTest::testFailingGpsBansTheRowButNotTheUnknownBandOrThePileTops`、`CostContextTest::testBlueFlameGuideMapAndRemoteScopeCancelOut` |
| Q468 | 大振りエンジンの「コスト 4 以下」は増減を反映した後で見る | 既存 | `CostContextTest::testOversizedEngineJudgesTheCostAfterModifiers`、`testOversizedEngineAlsoBansTheUnknownBandWhenItsEffectiveCostIsLowEnough` |
| Q380 | 「最多なら」は同数でも成り立つ（A116） | 既存 | `AbyssExploreEffectsTest::testVeteransToolkitNeedsTheMostDockCardsAndTiesCount` |

### 獲得時・除外時・整備時

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q344 | 探査列のカードの除外では除外時は発動しない | 既存 | `EffectRunnerTest::testA109ItsOnBanishDoesNotTriggerForARowCardQ344`、`AbyssDrawEffectsTest::testA115BanishingAnA109RunsItsOnBanishThroughStateFortyFourAndComesBackToThirtyQ344` |
| Q370・Q472・Q453 | 獲得して山札の上に置くカードの獲得時は、置いた後にすぐ解決する。A107 の整備は獲得時の後。横向きのカードも整備時・除外時は発動する | 既存 | `EffectRunnerTest::testA109GainsAFreeCardOfCostSixOrLessOntoTheDeckTopAndResolvesItsOnGainQ370`、`AbyssGainEffectsTest::testA107AlsoReactsToACardGainedByAnEffectAndPutOnTopOfTheDeckQ472`、`AbyssGainEffectsTest::testChoosingA107FirstDocksTheGainedCardBeforeItsOwnGainEffectIsResolved`（獲得時と A107 の順は本人が選ぶ。Q084）、`EffectRunnerTest::testA109ItsOnBanishTriggersForASidewaysCardQ453`、`testAnAttachedA114StillTriggersWhenTheHostIsDockedSidewaysQ453No15`、`testAnAttachedA109TriggersItsOnBanishWhenItsHostIsBanishedAndTheOwnerIsTheHostsOwnerNo15`、`testAnAttachedCardInTheRowIsNotQueuedWhenBanishedQ344No15` |
| Q550 | 帰還整備で整備したカードの整備時が、帰還のその場で解決する | 既存 | `AbyssReturnTest::testDockTimeEffectRunsRightAfterTheReturnDockAndThenTheReturnContinues` |
| Q353・Q481 | A145 は 1 ラウンドに 1 回。増減を反映した後のコストで比べる | 既存 | `AbyssGainEffectsTest::testA145GainsAnotherCardAtLeastTwoCheaperThanTheGainedCardsCostAfterTheModifiersOncePerRoundQ353Q481`、`testA145AlsoTriggersOnUnknownQ353AndTheSecondCardCostsAtMostEight`、`testExploringLeavesTheCostPaidInTheQueueSoA145ComparesTheModifiedCostQ481` |
| Q354 | お守りの獲得は A145・A107 を起こさない | 既存 | `AbyssGainEffectsTest::testACharmGainNeitherTriggersA145NorA107Q354` |
| Q366 | 効果による獲得でも獲得時・A145 は発動する | 既存 | `AbyssGainEffectsTest::testA145IsResolvedForACardGainedByAnEffectToo` |
| Q435 | 渡されるのは獲得ではない。整備は整備場のカードを除く | 既存 | `AbyssGainEffectsTest::testA142BanishesAnyNumberIncludingTheDockAndItselfAndZeroIsAllowedQ435Q463`、`testA149DockedCardsOnDockEffectsResolveAfterTheDockingInOrderQ435` |
| Q463 | 除外を 1 枚ずつ、除外時を続けて解決する | 既存 | `AbyssGainEffectsTest::testA142BanishesAnyNumberIncludingTheDockAndItselfAndZeroIsAllowedQ435Q463` |

### 探査力変動・名声変動

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q079・Q409 | 鉱石ミキサーは名声変動を持つ A141 を書き換えない。核熱ブースターで 0 にした後の加算は足す | 既存 | `Unit/AbyssPowerFameTest::testQ409TheBlueFeatherAddsAfterTheNuclearBoosterZeroesTheFlag`、`PowerModTest::testQ409AdditionAfterTheNuclearBoosterStillCounts` |
| Q347・Q421 | A151 は書き換えの上昇を止めるが下がるときは止めない。ドロー時の +1 は止まらない | 既存 | `Unit/AbyssPowerFameTest::testQ347TheStoneStopsRisesButNotFalls`、`testQ347GravityInverterUnderTheStone`、`testQ347HeroStatueUnderTheStone` |
| Q410・Q482 | 何かの部品と横のカードは一体（名声を合わせる・探査力変動の持ち主が変わる） | 既存 | `PowerModTest::testQ410OreMixerRewritesTheMysteryPartWithItsAttachedFame`、`testQ482AttachedCardWithPowerChangeIsNotRewrittenByTheGravityInverter`、`Unit/AbyssPowerFameTest::testA144UsesTheHigherOfPowerAndFame` |
| Q513・Q514 | A144 は鉱石ミキサーの上位互換。同じ優先度の自分の効果どうしの順で最大の出力を選ぶ | 既存 | `Unit/AbyssPowerFameTest::testQ513HeroStatueIsASupersetOfOreMixer`、`testQ514HeroStatueAndGravityInverterShareTheSamePriority`、`testEveryPriority4Combination` |
| Q408 | お守りの +1 は半減の前に足す | 既存 | `Unit/AbyssPowerFameTest::testQ408TheAmuletBonusesAreHalvedAfterTheyAreAdded` |
| Q383 | A155 の 2 つの文は別の条件 | 既存 | `Unit/AbyssPowerFameTest::testQ383TheTwoSentencesOfA155AreSeparateConditions` |
| Q805（Q992 に引き継ぎ） | 「宙域」は地球〜深淵の 6 種類で、お守り・Unknown は数えない（2026-12-21 までカードの文は「所属」） | 既存 | `Unit/AbyssPowerFameTest::testA140AddsOnePerKindUpToTheRigSize`、`testUpgradePartsCountsTheAbyssAsTheSixthKind`、`FameModifiersTest::testKindCountOf135IsHalvedAndIgnoresTheCharmAndUnknownBand` |
| Q887（想定） | （強）のお守りでも A112 の +1 は 1 回 | 既存 | `Unit/AbyssPowerFameTest::testQ887A112AddsOnlyOnceEvenWithTheStrongAmulet` |

### 5〜6 人・コスト 10・同点

| Q | 裁定の要点 | 区分 | テスト |
| --- | --- | --- | --- |
| Q119 | 初期デッキは人数によらず初期漂流カード 4 枚 | 既存 | `LargeTableSetupTest::testStarterCardsAreNotAffectedByTheSeatCount` |
| Q105 | コスト 10 ありの 3〜4 人の Unknown は II。5〜6 人は III | 既存 | `AbyssSetupTest::testUnknownCardCostsFollowTheVariant`、`UnknownBandTest` |
| Q120・Q121 | コスト 10 を入れたら、コスト 8 が尽きても終わらない。探査山札が 0 枚になれば列に残っていても終わる（補充でも） | 既存 | `AbyssEndTest::testWithCost10EmptyingThePile8DoesNotEndTheGameButEmptyingThePile10DoesWithReasonPile10`、`testRefillThatEmptiesThePile10EndsWithPile10`、`testRefillWithOnlyThePile8EmptyDoesNotEndTheGameWithCost10` |
| Q480 | 同点は Unknown → 深淵 → ラニアケア → … の少ない人。それでも同じなら分け合う | 既存 | `FinalScorerTest::testAuxOrdersTheTieBreakersInPriority`、`AbyssEndTest::testFewerAbyssCardsRanksHigherOnTieAndAbyssIsCountedInTheSummary` |
| （通し） | 上のどの組み合わせでも、本物の状態クラスで ABYSS のゲームが最後まで進む（2 人 + AI・3〜6 人 × コスト 10 あり／なし × 選び方 2 通り、ゾンビ・再読み込みを含む） | 追加（I-48） | `AbyssPlaythroughTest`（全メソッド）、5〜6 人は `LargeTablePlaythroughTest` も |

STANDARD の節（上の「対応表」）で対応済みの裁定のうち、ABYSS のカードの場面にも出るもの: Q058・Q084・Q086（同じ優先度の順）・Q126・Q141・Q346・Q393・Q400・Q429（観測衛星の借りた効果）・Q476。ABYSS のカード（A103・A129 など）の場面でもテストがある（上の表）。

### 対象外にしたもの（ABYSS の節）

| Q | 理由 |
| --- | --- |
| Q078・Q082 の国家の部分・Q101・Q337・Q354 の次元の扉・Q366 の惑星粉砕機・Q389 の朱塗りの交易船・Q427・Q445 の CREW 側・Q449・Q451・Q458・Q460・Q464・Q521 の継ぎ接ぎの旗・Q535・Q544・Q549・Q594・Q618・Q620・Q671・Q739・Q801・Q826・Q836〜Q837・Q869・Q870 の国家 | CREW & DUAL のカード・国家（月桂帝国・鈴守り・簡易無重力スフィア以外の国家など）が要る。ABYSS のカードだけの場面は、上の表の行で確かめている（Q082 は A117・Q389 は A134・Q521 は A146・A149・Q836 などは A124） |
| Q386・Q399 のイベント・Q413・Q416 のイベント・Q417・Q418・Q420・Q422・Q431・Q433 のイベント・Q465・Q467 のイベント・Q472 のイベント・Q484・Q813・Q868・Q888 | BLUR のイベント（興味津々な整備士・時空の歪み・スパイ防止法の成立など）が要る。Q417 は 021 §14-2 が「イベントなし。ABYSS だけを見るテストは対象外」と書く |
| Q330・Q331・Q337・Q365・Q375・Q381・Q390・Q391・Q406・Q440・Q460・Q528・Q535 | 遺物鑑定（鑑定）・CREW & DUAL のカードが要る |
| Q085 の他の人との順 | 上の表のとおり、ABYSS の帰還時に他の人と結果が変わる組がない |

## 数（ABYSS）

ABYSS の節の対応表の Q 番号を、重複を除いて 1 つずつ数えた値（範囲の行は展開する。STANDARD の節で対応済みの 10 件は含めない）。

| 区分 | 数 |
| --- | --- |
| 対象にした裁定 | 87 |
| うち、テストがある（既存） | 87（Q085 だけは一部。他の人の効果との順で結果が変わる組が ABYSS の帰還時にないので、持ち主からの順は確かめていない） |
| うち、このタスクでテストを足した（追加） | 0（足したのは通しのテスト `AbyssPlaythroughTest` だけで、Q 番号を 1 つずつ確かめるテストではない） |
| うち、テストがない裁定 | 0（Q085 の一部を除く） |
| 対象外にした裁定 | 41（表の Q 番号と重ならないもの。CREW & DUAL の国家・カード、BLUR のイベント、遺物鑑定が要る。上の一覧） |

## 数

対応表の Q 番号を 1 つずつ数えた値（範囲の行は数を展開する）。

| 区分 | 数 |
| --- | --- |
| 対象にした裁定（対応表） | 95 |
| うち、すでにテストがあった（既存） | 78 |
| うち、このタスクでテストを足した（追加） | 16（Q003・Q018・Q019・Q023・Q029・Q058・Q108・Q127・Q147・Q326・Q327・Q346・Q368・Q429・Q470・Q504。足したテストは 17 件で、うち Q058 は 2 件。Q411 は I-23d で修正して通る） |
| うち、食い違い（`markTestIncomplete`） | 0（Q411 は I-23d で修正） |
| 対象外にした裁定 | 36（ABYSS・BLUR・CREW & DUAL のカードが要る裁定など。上の表。以前は 42 で、うち 2 人用ルールの 6 件（Q633〜Q637・Q775）は、5B で下の「2 人用ルール」の節に移した。Q820 は対象外のまま。Q778 など 2 人用で STANDARD にないカードが要るものは、数えていない） |

既存のテストは Q 番号がコメントに書かれていないものが多いので、対応は場面で見て数えた。018 §13-4 の表の Q（約 50 件）は全て、「既存」「追加」「食い違い」のどれかに入っている（Q364・Q077 は対象外）。

2 人用ルール（段階 5B）の節は、上の 95 件には入れず、別に数える。Q 番号は Q633・Q634・Q635・Q636・Q637・Q775・Q778・Q830 の 8 つ（Q633 は 3 行、Q634・Q635・Q636・Q637 は複数行に分けた）。表の行は 17。Q778 は STANDARD に無いカードの裁定なので、STANDARD 版（小型衛星 125 の左隣）として Q775 の行で見る。Q830 は `status` が想定。
