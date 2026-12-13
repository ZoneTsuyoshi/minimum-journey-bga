<?php

declare(strict_types=1);

namespace Bga\Games\MinimumJourney\Flow;

use Bga\Games\MinimumJourney\Ai\AiSeat;
use Bga\Games\MinimumJourney\Data\Card;
use Bga\Games\MinimumJourney\Data\CardRepository;
use Bga\Games\MinimumJourney\Data\GlobalValues;
use Bga\Games\MinimumJourney\Data\PlayerValues;
use Bga\Games\MinimumJourney\Data\PrepChoice;
use Bga\Games\MinimumJourney\Data\Zone;
use Bga\Games\MinimumJourney\Material\EffectKind;
use Bga\Games\MinimumJourney\Material\Trigger;

/**
 * ストップ→ドロー（A136・A120。021 §6-1・§13-1。状態 25・26）の待ちと適用（グローバル値 `switch_wait`）。
 *
 * 変えられる人は、**この準備選択でストップした人**で、ストップしか選べない縛り（132。Q404）の人・山札 0 枚の人・AI を含まない
 * （準備選択の開示（PrepPhase::reveal）が記録する。前の準備選択でストップした人は準備終了なので入らない。Q405）。
 * 決める人は同時・非公開（決めた内容は全員が決めるまで本人以外に送らない）。決めたら、変える人は、ストップで裏向きに引いたカードを
 * 表向きにして準備場の最後に置き（準備したカード。ドロー時の行は DrawResolver が足す）、準備終了ではなくなる（Q405）。
 */
final class StopSwitch
{
    public const KIND_PREP = 'prep';
    public const KIND_DRAW = 'draw';

    /** @var callable(int): string */
    private $playerName;
    private readonly EffectSources $sources;

    /**
     * @param callable(int): string $playerName
     */
    public function __construct(
        private readonly CardRepository $cards,
        private readonly PlayerValues $players,
        private readonly GlobalValues $globals,
        callable $playerName,
    ) {
        $this->playerName = $playerName;
        $this->sources = new EffectSources($cards);
    }

    /**
     * いまドローに変えられる人（この準備選択でストップした人のうち、裏向きのカードが別置き場に残っている人。席順）。
     * 裏向きのカードが効果で動いた人（A146 で整備した、など）は変えられない。
     *
     * @return list<int>
     */
    public function eligible(): array
    {
        return array_values(array_filter(
            $this->globals->switchWait()['stoppers'],
            fn(int $playerId): bool => !AiSeat::isAi($playerId) && $this->cards->count(Zone::Facedown, $playerId) > 0,
        ));
    }

    /**
     * 整備場に A136（ストップして 2 人以上がドローなら、ドローに変えてよい）を持つ、変えられる人。
     *
     * @return list<int>
     */
    public function prepCandidates(): array
    {
        return array_values(array_filter(
            $this->eligible(),
            fn(int $playerId): bool => $this->prepSource($playerId) !== null,
        ));
    }

    /**
     * その人の A136 のカード（整備場。なければ null）。
     */
    public function prepSource(int $playerId): ?Card
    {
        return $this->sources->dockedCardOfKind($playerId, Trigger::Prepping, EffectKind::PrepStopToDraw);
    }

    /**
     * 決める人を待ち始める（決めた内容は空から）。
     *
     * @param list<int> $players 決める人（席順）
     */
    public function begin(string $kind, array $players): void
    {
        $wait = $this->globals->switchWait();
        $wait['kind'] = $kind;
        $wait['players'] = $players;
        $wait['decisions'] = [];
        $this->globals->setSwitchWait($wait);
    }

    public function waitingKind(): ?string
    {
        return $this->globals->switchWait()['kind'];
    }

    /**
     * 決める人（席順）。待っていなければ空。
     *
     * @return list<int>
     */
    public function players(): array
    {
        return $this->globals->switchWait()['players'];
    }

    /**
     * 決めた人（内容は含まない。席順）。
     *
     * @return list<int>
     */
    public function decided(): array
    {
        $decisions = $this->globals->switchWait()['decisions'];
        return array_values(array_filter($this->players(), static fn(int $playerId): bool => isset($decisions[$playerId])));
    }

    /**
     * まだ決めていない人（席順）。
     *
     * @return list<int>
     */
    public function undecided(): array
    {
        return array_values(array_diff($this->players(), $this->decided()));
    }

    /**
     * 本人の決定（null = 未決定）。本人以外には返さないこと。
     */
    public function decisionOf(int $playerId): ?bool
    {
        return $this->globals->switchWait()['decisions'][$playerId] ?? null;
    }

    public function allDecided(): bool
    {
        return $this->players() !== [] && $this->undecided() === [];
    }

    /**
     * 決める。押した時点で確定する（変更できない）。
     *
     * @throws DrawRuleViolation 決める人でない・もう決めた
     */
    public function decide(int $playerId, bool $switch): void
    {
        $wait = $this->globals->switchWait();
        if (!in_array($playerId, $wait['players'], true)) {
            throw new DrawRuleViolation(DrawRuleViolation::NOT_YOUR_CHOICE);
        }
        if (isset($wait['decisions'][$playerId])) {
            throw new DrawRuleViolation(DrawRuleViolation::ALREADY_DECIDED);
        }
        $wait['decisions'][$playerId] = $switch;
        $this->globals->setSwitchWait($wait);
    }

    /**
     * 変えると決めた人を、ドローに変える（席順に。$players の順）。裏向きのカードを表向きにして準備場の最後に置き、準備終了ではなくする。
     * 変えた人は変えられる人から外す。決めた内容と待ちを片づける。
     *
     * @param callable(int): ?Card $sourceOf 人 → 発動元のカード（A136 は本人の整備場、A120 は持ち主の整備場）
     * @return array{switched: array<int, Card>, notifications: list<Notification>} 変えた人 → 準備したカード
     */
    public function apply(callable $sourceOf): array
    {
        $wait = $this->globals->switchWait();
        $switched = [];
        $notifications = [];
        foreach ($wait['players'] as $playerId) {
            if (($wait['decisions'][$playerId] ?? false) !== true) {
                continue;
            }
            $facedown = $this->cards->list(Zone::Facedown, $playerId)[0] ?? null;
            if ($facedown === null) {
                continue; // 裏向きのカードがなくなっていた（変えられない）
            }
            $this->cards->move($facedown, Zone::Prep, $playerId);
            $card = $this->cards->get($facedown->id);
            $this->players->setPrepFinished($playerId, false);
            $this->players->setPrepChoice($playerId, PrepChoice::Draw);
            $switched[$playerId] = $card;
            $source = $sourceOf($playerId);
            $notifications[] = new Notification(
                null,
                'stopSwitched',
                clienttranslate('${player_name} switches from Stop to Draw and preps ${card_name} (${source_name})'),
                [
                    'player_id' => $playerId,
                    'player_name' => ($this->playerName)($playerId),
                    'card' => DrawEffects::cardView($card),
                    'card_name' => DrawEffects::nameOf($card->cardNo),
                    'order' => $card->order,
                    'source_name' => $source === null ? '' : DrawEffects::nameOf($source->cardNo),
                    'source' => $source === null ? '' : DrawEffects::nameOf($source->cardNo),
                    'source_card_id' => $source?->id,
                    'i18n' => ['card_name', 'source_name', 'source'],
                ],
            );
        }
        $wait['stoppers'] = array_values(array_diff($wait['stoppers'], array_keys($switched)));
        $wait['kind'] = null;
        $wait['players'] = [];
        $wait['decisions'] = [];
        $this->globals->setSwitchWait($wait);
        return ['switched' => $switched, 'notifications' => $notifications];
    }

    /**
     * ストップ→ドローの記録を消す（ドロー時の解決が終わったとき）。
     */
    public function clear(): void
    {
        $this->globals->setSwitchWait(null);
    }
}
