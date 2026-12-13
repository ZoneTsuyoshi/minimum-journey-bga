# 改訂版の Q&A の裁定とテストの対応表

改訂版（段階 5A・5B。STANDARD 58 種・2〜4 人）の Q&A の裁定（仕様書 [017](../specs/017-revised-card-data.md) §9 の索引。原文は revision の `data/qa.csv`）のうち、5A の実装に直接かかわるものを、どのテストが押さえているかを一覧にする。仕様書 [018](../specs/018-revised-engine.md) §13-4 が挙げる裁定を含む。2026-12-13（I-28）に作った。

## 対象と区分

- 対象: `qa.csv` の `set` が STANDARD か共通で、`status` が「確認済み」「公開済み」のもの。ABYSS・BLUR・CREW & DUAL（国家・イベント・整備場・鑑定）のカードが要る裁定、`status` が想定のものは対象外（2 人用ルール（AI）の STANDARD に関わる裁定は、5B で「2 人用ルール（段階 5B）」の節に入れた）（「対象外」の行に理由を書く）。
- 期待値は、テストを書くときに**裁定の答えから導いた**。実装に合わせて期待値を変えていない。
- 区分: **既存**（このタスクの前からテストがある。Q 番号がテストに書かれていないものも、同じ場面を見ていれば数える）、**追加**（このタスクで足したテスト。`tests/Unit/RevisedRulingsPowerTest.php`・`tests/Integration/RevisedRulingsDrawTest.php`・`tests/Integration/RevisedRulingsExploreTest.php`）、**食い違い**（裁定の答えと実装が違う。テストは裁定どおりの期待値で書き、`markTestIncomplete` にした）、**対象外**。

## 食い違い

なし。Q411（何かの部品の横の国旗・乗組員を、準備場の種別として数える）は、I-23d（2026-12-13）で `PowerMod::node` が付加カードの種別も node の種別に入れるように直し、テストが通る。

## 2026-12-13 の版の更新（revision `07b9518`）の注記

017 §9 の索引を `bee95f2` から `07b9518` に作り直したとき、この表の Q 番号について確かめたこと（詳しくは [revision-diff-2026-12-13](revision-diff-2026-12-13.md)）。テストは変えていない。

- **この表の Q 番号で、答えが変わったもの・取り下げになったものは 0 件。** 新しく足された裁定（Q888〜Q904）も、この表の対象（STANDARD・共通・2 人用）に入るものはない。
- Q393・Q400・Q411 は、`related_card_ids`・`card_ids` の中の ABYSS・BLUR のカードの ID が付け替えられて直っただけ（A127 → A129、B108 → B109）。答えは同じ。Q409 は答えの中の CREW & DUAL のカード名（緋燕旗 → パワー・フラッグ）が変わっただけ。
- **Q060（共通。「1 枚目」の判定）は、2026-12-12 にアーカイブ**（revision 側で決め直し中）。この表には入っていない。実装は 018 N-13 のとおり「今の並びの先頭」で判定し、`PowerModTest::testFirstPreparedBonusUsesTheCurrentOrder`（143・126）が押さえている。作者の決め直しの結果で変わりうる（016 の未確定事項 No.24）。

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
| Q146・Q805 | アップグレードパーツは所属 2 種類につき名声 +1。お守り・Unknown は数えない | 既存 | `FameModifiersTest::testKindCountOf135IsHalvedAndIgnoresTheCharmAndUnknownBand`、`PowerModTest::testUpgradePartsCountKindsUpToThree` |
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
| Q559 | 効果による獲得で Unknown は獲得できない | 既存 | `AcquireEffectsTest::testTc0341CandidatesAreExploreFieldCardsWithEffectiveCostFourOrLess` |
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
