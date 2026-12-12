<?php

declare(strict_types=1);

namespace MinimumJourneyTests\Unit;

use Bga\Games\MinimumJourney\Data\CardInfoView;
use Bga\Games\MinimumJourney\Material\CardDefinitions;
use Bga\Games\MinimumJourney\Material\CardKey;
use Bga\Games\MinimumJourney\Material\FaceCells;
use PHPUnit\Framework\TestCase;

/**
 * typeId → face index（スプライトのセル。019 §3.2・§3.3）と、cardInfo の face・words（018 §11-3）。
 */
final class FaceCellsTest extends TestCase
{
    /** 語の 10 種（019 §1.2） */
    private const WORD_KINDS = ['FIRST', 'LAST', 'MIN', 'MAX', 'R≧2', 'ONLY', 'WAIT', 'MUST', 'COPY', 'ANY'];

    public function testFixedLayoutOfTheFaces(): void
    {
        self::assertSame(27, FaceCells::BACK);
        self::assertSame(0, FaceCells::face(CardKey::Flag->typeId()));
        self::assertSame(6, FaceCells::face(CardKey::Crew->typeId()));
        self::assertSame(18, FaceCells::face(CardKey::StarterShip->typeId()));
        self::assertSame(24, FaceCells::face(CardKey::Unknown->typeId()));
        self::assertSame(25, FaceCells::face(CardKey::SafeVoyageCharm->typeId()));
        self::assertSame(26, FaceCells::face(CardKey::WardCharm->typeId()));
        // 漂流カードは typeId の順に 28〜79（印刷の ID の順ではない）
        self::assertSame(28, FaceCells::face(4));
        self::assertSame(79, FaceCells::face(55));
        self::assertNull(FaceCells::face(9999), '未知の typeId');
    }

    public function testEveryCardHasItsOwnCellsAndNoneUsesTheBack(): void
    {
        $used = [];
        foreach (CardDefinitions::all() as $cardNo => $definition) {
            $face = FaceCells::face((int) $cardNo);
            self::assertNotNull($face, "{$cardNo} の face");
            for ($art = 0; $art < $definition->artCount; $art++) {
                $cell = $face + $art;
                self::assertGreaterThanOrEqual(0, $cell);
                self::assertLessThan(80, $cell, "{$cardNo} のセルが 80 面の範囲内");
                self::assertNotSame(FaceCells::BACK, $cell, "{$cardNo} が裏面のセルを使わない");
                self::assertArrayNotHasKey($cell, $used, "セル {$cell} が重ならない（{$cardNo}）");
                $used[$cell] = true;
            }
        }
        // 79 面（STANDARD。裏面を除く）がすべて使われる
        self::assertCount(79, $used);
    }

    public function testCardInfoCarriesFaceAndWords(): void
    {
        $info = CardInfoView::build(static fn(string $text): string => $text);
        self::assertCount(58, $info);
        foreach ($info as $cardNo => $card) {
            self::assertSame(FaceCells::face($cardNo), $card['face'], "{$cardNo} の face");
            self::assertSame(FaceCells::words($cardNo), $card['words'], "{$cardNo} の words");
            foreach ($card['words'] as $word) {
                self::assertContains($word['text'], self::WORD_KINDS, "{$cardNo} の語");
                self::assertContains($word['row'], [1, 2], "{$cardNo} の語の段");
                self::assertGreaterThan(0.0, $word['size']);
                self::assertGreaterThan(0.0, $word['x']);
                self::assertLessThan(756.0, $word['x']);
                self::assertLessThan(1056.0, $word['y']);
            }
        }
        // 国旗は絵柄 1 のセル（0）。絵柄違いは JS が `face + (art − 1)` で引く
        self::assertSame(0, $info[CardKey::Flag->typeId()]['face']);
        // 語のあるカード（STANDARD 12 枚）と、語の無いカード
        $withWords = array_filter($info, static fn(array $c): bool => $c['words'] !== []);
        self::assertCount(12, $withWords);
        self::assertSame([], $info[CardKey::Flag->typeId()]['words']);
        $observation = $info[CardKey::ObservationSatellite->typeId()]['words'];
        self::assertSame('COPY', $observation[0]['text'], '111 観測衛星の語（019 §1.2）');
    }
}
