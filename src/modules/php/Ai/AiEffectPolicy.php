<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Ai;

use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Flow\DrawEffects;
use Bga\Games\MinimumJourney\Material\EffectDefinition;

/**
 * AI が効果で選択を求められたときの動き（仕様書 020 §4・§6-3、裁定 Q636）。差し替え可能な形（インターフェース）。
 * 5B の実装は、説明書の文面どおりの LiteralAiEffectPolicy。シミュレータの価値の見積もりに合わせる案（未確定 No.1 の (b)(c)。I-37）
 * になったら、この 7 枚ぶんの実装だけを差し替える。
 *
 * 5A の zombie* 関数と同じ形（アクション名とペイロード）で返し、適用・通知の経路（DrawEffects::apply・DrawResolver・AcquirePhase）は人・ゾンビと共用する。
 * BGA に依存しない純粋な動きだけを持つ（DB は読まない。候補は呼び出し側が渡す）。
 *
 * @phpstan-import-type Plan from DrawEffects
 */
interface AiEffectPolicy
{
    /**
     * 任意の効果（「てよい」「任意」）を使わないか。AI が選ぶ側のときだけ使う（145 のように他の人が決める効果には使わない）。
     * true の効果は、見る・公開する・シャッフルするといった一部の動きも含めて全体を行わない（No.8）。
     */
    public function skipsOptional(EffectDefinition $effect): bool;

    /**
     * 105（並べ替え）・110（上か下）・152（1 枚を上に残りを下）の、山札の上を見た後の動き。
     *
     * @param Plan $plan
     * @return array{0: string, 1: mixed} アクション名とペイロード（DrawEffects::apply に渡す）
     */
    public function peekAction(array $plan): array;

    /**
     * 108 の予約（探査列のカード。Unknown と探査山札の上は含まない）。選べるカードがなければ null（何もしない）。
     *
     * @param list<Card> $rowCards 探査列のカード
     * @return int|null カード ID
     */
    public function lockTarget(array $rowCards): ?int;

    /**
     * 107 の除外（準備場の 1 枚）。準備場が空なら null（何もしない）。
     *
     * @param list<Card> $prepCards 準備場の候補（準備した順）
     * @return int|null カード ID
     */
    public function rigTarget(array $prepCards): ?int;

    /**
     * 効果による獲得（136・A109・A114・A145。コスト上限以下の探査場の 1 枚。Unknown も候補。Q559）。候補がなければ null（何もしない）。
     *
     * @param array{rows: list<Card>, decks: list<int>, unknown?: Card|null} $candidates AcquirePhase::freeCandidates の結果
     * @return array{type: string, ref: int}|null type は 'row'（ref = カード ID）・'deck'（ref = 山札のコスト）・'unknown'（ref = Unknown のカード ID）
     */
    public function freeAcquireTarget(array $candidates): ?array;

    /**
     * 155 の除外（デッキの 2 枚まで）。枚数を選ぶ強制の効果は 0 枚（015 No.18）。
     *
     * @param list<Card> $deckCards デッキ全体の候補
     * @return list<int> 除外するカード ID
     */
    public function deckExclusion(array $deckCards): array;

    // ---- ABYSS（021 §11-2。5C の I-43） ----

    /**
     * 山札の上を見て各カードの行き先を選ぶ強制の効果（A104・A115。021 §11-1・未確定 No.6）の動き。5B の「動かさない」: すべて山札の上に戻す。
     *
     * @param list<Card> $cards 見たカード（山札の上から）
     * @param list<string> $dests 選べる行き先（'deckTop'（上に戻す）を含む）
     * @return array<int, string> カード ID → 行き先
     */
    public function topAssignment(array $cards, array $dests): array;

    /**
     * 山札から 1 枚を選ぶ強制の効果（A105・A122。021 §11-1・No.6）の選択。山札の上から数えて最初の候補。候補がなければ null（何もしない）。
     *
     * @param list<Card> $candidates 候補（山札の上から）
     */
    public function deckPick(array $candidates): ?Card;

    /**
     * 枚数を選ぶ強制の効果（A101・A125・A127・A133・A142・A146・A149・A156 の「好きな枚数・N 枚まで」。015 No.18）で選ぶ枚数。0 枚。
     * 020 §9 の `count()` に当たる（021 §17）。
     *
     * @param array<string, mixed> $request `EffectRequests::build` の要求
     */
    public function disposeCount(array $request): int;

    /**
     * 整備場から強制で選ぶ効果の対象（021 §11-1）。整備した順がいちばん左（card_order が最小）のカード。なければ null。
     * ABYSS の 56 種にこの場面はない（BLUR・CREW & DUAL 用に備える）。
     *
     * @param list<Card> $dockCards 整備場のカード
     */
    public function dockTarget(array $dockCards): ?Card;
}
