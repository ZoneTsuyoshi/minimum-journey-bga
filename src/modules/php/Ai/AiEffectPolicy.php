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
     * 136 の獲得（コスト 4 以下の探査場の 1 枚）。候補がなければ null（何もしない）。
     *
     * @param array{rows: list<Card>, decks: list<int>} $candidates AcquirePhase::freeCandidates の結果
     * @return array{type: string, ref: int}|null type は 'row'（ref = カード ID）か 'deck'（ref = 山札のコスト）
     */
    public function freeAcquireTarget(array $candidates): ?array;

    /**
     * 155 の除外（デッキの 2 枚まで）。枚数を選ぶ強制の効果は 0 枚（015 No.18）。
     *
     * @param list<Card> $deckCards デッキ全体の候補
     * @return list<int> 除外するカード ID
     */
    public function deckExclusion(array $deckCards): array;
}
