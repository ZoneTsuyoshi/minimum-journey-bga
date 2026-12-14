// 盤面用の素材（023 §5。I-71）の純関数のテスト。実行: npm run test:scripts
// Chrome を使う描画（効果の面の生成）は import-revised-faces.test.mjs の統合テストで見る。ここは Chrome・revision なしで動く。
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import sharp from 'sharp';
import { parseSvg, serialize } from './lib/svg-tree.mjs';
import {
  PANEL_ORIGIN, PANEL_UNIT, boardWord, extractAffinityIcon, extractEffectRows, fitContent, panelRows, panelSvg, priorityOf, unionBox, wordBox,
  MAX_SCALE_FORM, CONTENT_MARGIN, splitLines, reflowLines, ratioCap, REFLOW_GAP,
} from './lib/board-panel.mjs';
import { BOARD_PANEL_ORIGIN, BOARD_PANEL_EXTRA_CELLS, BOARD_SHEETS, BOARD_SYMBOLS, boardCell, boardSheetSize } from './lib/sprite-layout.mjs';
import { symbolSvg, verifyArtMapping } from './lib/board-assets.mjs';

describe('svg-tree', () => {
  it('入れ子の <svg>・<text>・自己閉じを読み、そのまま書き戻せる', () => {
    const src = '<!doctype html><html><body><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 63 88"><g clip-path="url(#a)"><g color="#fff"><svg x="1" y="2" width="3" height="3" viewBox="0 0 48 48"><path d="M0 0 L4 4" fill="none"/></svg></g><text x="1" y="2" font-family="mj-tektur, Hiragino Sans">+1</text><circle cx="1" cy="2" r="3"/></g></svg></body></html>';
    const root = parseSvg(src);
    assert.equal(root.tag, 'svg');
    const g = root.children[0];
    assert.equal(g.children.length, 3);
    assert.equal(g.children[0].children[0].tag, 'svg');
    assert.equal(g.children[1].text, '+1');
    assert.equal(g.children[1].attrs['font-family'], 'mj-tektur, Hiragino Sans');
    assert.equal(serialize(g.children[2]), '<circle cx="1" cy="2" r="3"/>');
    assert.equal(serialize(root), src.slice(src.indexOf('<svg'), src.indexOf('</body>')));
  });

  it('閉じタグが合わないと失敗する', () => {
    assert.throws(() => parseSvg('<svg><g></svg>'), /閉じタグが合いません/);
    assert.throws(() => parseSvg('<html></html>'), /<svg が見つかりません/);
  });
});

/** 実物と同じ目印（8 角形のタイルの地・枠の線・clipPath と g の網点・効果文の箱の影）を持つ、効果 rows 個の面の SVG */
function fakeSvg(/** @type {number} */ rows) {
  const fmt = (/** @type {number} */ n) => n.toFixed(3);
  const icon = (/** @type {number} */ x, /** @type {number} */ y) => `<g color="#B4BCC8"><svg x="${x}" y="${y}" width="6.84" height="6.84" viewBox="0 0 48 48"><rect x="11" y="4" width="26" height="40"/></svg></g>`;
  // 所属のタイル（y 40 台。効果の行ではない）
  let body = '<polygon points="5.060,40.600 11.540,40.600 12.800,41.860 12.800,48.340 11.540,49.600 5.060,49.600 3.800,48.340 3.800,41.860"/>';
  body += icon(4.88, 41.68);
  const y0s = Array.from({ length: rows }, (_, r) => 54.438 + r * 14.174);
  y0s.forEach((y0, r) => {
    // 発動条件の地は x 5.060・11.540 から始まる 8 点
    body += `<polygon points="5.060,${fmt(y0)} 11.540,${fmt(y0)} 12.800,${fmt(y0 + 1.26)} 12.800,${fmt(y0 + 7.74)} 11.540,${fmt(y0 + 9)} 5.060,${fmt(y0 + 9)} 3.800,${fmt(y0 + 7.74)} 3.800,${fmt(y0 + 1.26)}"/>`;
    body += `<path d="M5.060 ${fmt(y0)} L11.540 ${fmt(y0)} Z" stroke-width="0.2"/>`;
    body += icon(4.88, y0 + 1.08);
    body += [5, 6.65, 8.3, 9.95, 11.6].map((x, i) => `<circle cx="${x}" cy="${fmt(y0 + 10.5)}" r="0.42"${i < r + 1 ? ' stroke="#120E18" stroke-width="0.1"' : ''}/>`).join('');
    body += `<polygon points="15.000,${fmt(y0 + 0.112)} 26.900,${fmt(y0 + 0.112)} 28.300,${fmt(y0 + 1.5)} 28.300,${fmt(y0 + 10)} 26.900,${fmt(y0 + 11.4)} 15.000,${fmt(y0 + 11.4)} 13.600,${fmt(y0 + 10)} 13.600,${fmt(y0 + 1.5)}"/>`;
    body += `<path d="M15.000 ${fmt(y0 + 0.112)} L26.900 ${fmt(y0 + 0.112)} Z" stroke-width="0.2"/>`;
    body += `<clipPath id="c${r}"><polygon points="1,1 2,2 3,1"/></clipPath><g clip-path="url(#c${r})"><g fill="#000"></g></g>`;
    body += icon(17.7, y0 + 1.5);
    body += `<text x="23" y="${fmt(y0 + 6)}" font-size="2.651">+${r + 1}</text>`;
    body += `<polygon points="30.850,${fmt(y0 + 0.5)} 58.450,${fmt(y0 + 0.5)} 59.850,${fmt(y0 + 1.9)}"/>`;
  });
  return `<!doctype html><html><body><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 63 88"><g clip-path="url(#x)">${body}</g></svg></body></html>`;
}

describe('extractEffectRows', () => {
  it('効果の行ごとに、発動条件のタイルの中身（アイコンと点）と式のタイルの中身（網点を除く）を取り出す', () => {
    const rows = extractEffectRows(parseSvg(fakeSvg(2)));
    assert.equal(rows.length, 2);
    assert.deepEqual(rows.map((r) => r.y0.toFixed(3)), ['54.438', '68.612']);
    assert.deepEqual(rows[0].trigger.map((c) => c.tag), ['g', 'circle', 'circle', 'circle', 'circle', 'circle']);
    assert.equal(priorityOf(rows[0].trigger), 1);
    assert.equal(priorityOf(rows[1].trigger), 2);
    assert.deepEqual(rows[1].formula.map((c) => c.tag), ['g', 'text'], 'clipPath と g[clip-path]（網点）は除く');
    assert.equal(rows[0].formula[1].text, '+1');
  });

  it('効果の行が無い面は空。所属の行（y 40 台）は効果の行ではない', () => {
    assert.deepEqual(extractEffectRows(parseSvg(fakeSvg(0))), []);
  });

  it('目印が欠けると、何が欠けたかを言って失敗する', () => {
    const broken = fakeSvg(1).replace(/<polygon points="30\.850[^>]*>/, '');
    assert.throws(() => extractEffectRows(parseSvg(broken)), /効果文の箱 がありません/);
    assert.throws(() => extractEffectRows(parseSvg(fakeSvg(1).replace('<g color="#B4BCC8"><svg x="4.88" y="55.5', '<g><svg x="4.88" y="55.5'))), /発動条件のタイルにアイコンがありません/);
  });

  it('所属のアイコンを取り出す', () => {
    const { color, svg } = extractAffinityIcon(parseSvg(fakeSvg(1)));
    assert.equal(color, '#B4BCC8');
    assert.equal(svg.tag, 'svg');
  });
});

describe('効果の面の割り付け', () => {
  it('効果 1 つは 1 行（高さ 205）、2 つは 2 行（各 98、間 9）。幅は 発動条件 104 / 78 + 間 6 + 式', () => {
    assert.deepEqual(panelRows(0), []);
    assert.deepEqual(panelRows(1), [{ trig: { x: 0, y: 0, w: 104, h: 205 }, form: { x: 110, y: 0, w: 170, h: 205 } }]);
    const two = panelRows(2);
    assert.deepEqual(two.map((r) => [r.trig.y, r.trig.h, r.trig.w, r.form.x, r.form.w]), [[0, 98, 78, 84, 196], [107, 98, 78, 84, 196]]);
    assert.equal(two[1].trig.y + two[1].trig.h, PANEL_UNIT.h);
    assert.throws(() => panelRows(3), /2 つまで/);
  });

  it('効果の面の左上は面の (109, 269)（sprite-layout と一致）', () => {
    assert.deepEqual(PANEL_ORIGIN, BOARD_PANEL_ORIGIN);
    // 右端は 389（枠の内側 391 に収まる）。下端は 474 で、枠の内側（471）より 3 単位下（枠の 9 の中に 3 入る）。式・発動条件のタイルの中身は上下に 6% 以上の余白があるので、中身は枠にかからない
    assert.equal(PANEL_ORIGIN.x + PANEL_UNIT.w, 389);
    assert.equal(PANEL_ORIGIN.y + PANEL_UNIT.h, 474);
  });

  it('fitContent: 余白 6% を残して収まる最大の倍率。上限で止め、中央に置く', () => {
    const tile = { x: 110, y: 0, w: 170, h: 205 };
    const wide = fitContent({ x: 14, y: 55, w: 10, h: 4 }, tile, 99);
    assert.ok(Math.abs(wide.s - (170 * (1 - 2 * CONTENT_MARGIN)) / 10) < 1e-9, '幅で決まる');
    // 中心が一致
    assert.ok(Math.abs(wide.tx + wide.s * 19 - (110 + 85)) < 1e-9);
    assert.ok(Math.abs(wide.ty + wide.s * 57 - 102.5) < 1e-9);
    const tall = fitContent({ x: 0, y: 0, w: 2, h: 10 }, tile, 99);
    assert.ok(Math.abs(tall.s - (205 * (1 - 2 * CONTENT_MARGIN)) / 10) < 1e-9, '高さで決まる');
    assert.equal(fitContent({ x: 0, y: 0, w: 1, h: 1 }, tile, MAX_SCALE_FORM).s, MAX_SCALE_FORM, '上限');
    assert.throws(() => fitContent({ x: 0, y: 0, w: 0, h: 1 }, tile, 1), /空です/);
  });

  it('wordBox と unionBox: 語の幅を含めて箱を広げる', () => {
    // 設計寸法 756 px の語（中心 251.4, 693.5。大きさ 28.29）→ SVG の単位（÷12）
    const box = wordBox({ center_x: 251.4, mid_y: 693.5, size_px: 28.29 }, 2);
    assert.ok(Math.abs(box.x + box.w / 2 - 20.95) < 1e-9);
    assert.ok(Math.abs(box.y + box.h / 2 - 693.5 / 12) < 1e-9);
    assert.ok(Math.abs(box.w - 2 * 2.3575) < 1e-9);
    assert.deepEqual(unionBox({ x: 0, y: 0, w: 2, h: 2 }, { x: 1, y: -1, w: 4, h: 2 }), { x: 0, y: -1, w: 5, h: 3 });
  });

  it('boardWord: 式のタイルの置き方から、語の面の中の座標（字の中心・字の大きさ）を作る', () => {
    const fit = { s: 10, tx: 110, ty: 5 };
    const w = boardWord(fit, { s: 'ANY', center_x: 252, mid_y: 696, size_px: 28.8 });
    // (252/12, 696/12) = (21, 58)。tx・ty は効果の面の左上が原点なので、面の座標は 109 + tx + s×21、269 + ty + s×58
    assert.deepEqual(w, { text: 'ANY', x: 109 + 110 + 210, y: 269 + 5 + 580, size: 24 });
  });
});

describe('盤面用のシートの規則（sprite-layout）', () => {
  it('シートの寸法・セル数・face の範囲', () => {
    const by = Object.fromEntries(BOARD_SHEETS.map((s) => [s.name, s]));
    assert.deepEqual(boardSheetSize(by.art), { w: 3780, h: 2520 });
    assert.deepEqual(boardSheetSize(by.art_abyss), { w: 3360, h: 1960 });
    assert.deepEqual(boardSheetSize(by.panel), { w: 3920, h: 3280 });
    assert.deepEqual(boardSheetSize(by.panel_abyss), { w: 3920, h: 3280 });
    for (const s of BOARD_SHEETS) assert.ok(s.count <= s.cols * s.rows, s.name);
    assert.equal(by.panel.first, 28, 'STANDARD の効果の面は face 28〜79（セル face − 28）と、お守りの例外 25・26');
    assert.deepEqual(BOARD_PANEL_EXTRA_CELLS, { 25: 52, 26: 53 });
    assert.equal(by.panel_abyss.first + by.panel_abyss.count, 136);
    assert.deepEqual(BOARD_SYMBOLS.order, ['EARTH', 'SOLAR_SYSTEM', 'MILKY_WAY', 'VIRGO_CLUSTER', 'LANIAKEA', 'UNKNOWN', 'AMULET', 'ABYSS']);
  });

  it('boardCell: face → シート・列・行（セルの番号 = face − first）', () => {
    assert.deepEqual(boardCell('art', 0), { sheet: 'art', file: 'cards_art.webp', col: 0, row: 0 });
    assert.deepEqual(boardCell('art', 27), { sheet: 'art', file: 'cards_art.webp', col: 0, row: 3 });
    assert.deepEqual(boardCell('art', 79), { sheet: 'art', file: 'cards_art.webp', col: 7, row: 8 });
    assert.deepEqual(boardCell('art', 80), { sheet: 'art_abyss', file: 'abyss/cards_art_abyss.webp', col: 0, row: 0 });
    assert.deepEqual(boardCell('art', 135), { sheet: 'art_abyss', file: 'abyss/cards_art_abyss.webp', col: 7, row: 6 });
    assert.deepEqual(boardCell('panel', 28), { sheet: 'panel', file: 'cards_panel.webp', col: 0, row: 0 });
    assert.deepEqual(boardCell('panel', 79), { sheet: 'panel', file: 'cards_panel.webp', col: 2, row: 7 });
    assert.deepEqual(boardCell('panel', 25), { sheet: 'panel', file: 'cards_panel.webp', col: 3, row: 7 }, 'お守り（face 25）はセル 52');
    assert.deepEqual(boardCell('panel', 26), { sheet: 'panel', file: 'cards_panel.webp', col: 4, row: 7 }, 'お守り（face 26）はセル 53');
    assert.deepEqual(boardCell('panel', 135), { sheet: 'panel_abyss', file: 'abyss/cards_panel_abyss.webp', col: 6, row: 7 });
    assert.throws(() => boardCell('panel', 24), /face 24 がありません/);
    assert.throws(() => boardCell('panel', 27), /face 27 がありません/);
    assert.throws(() => boardCell('art', 136), /face 136 がありません/);
    assert.throws(() => boardCell('art', 1.5), /整数/);
  });
});

describe('所属のアイコン・原画の対応', () => {
  it('symbolSvg: 色のついた角の丸い四角に、明るい絵柄（面の SVG のアイコンを 112×112 に置き直す）', () => {
    const { svg } = extractAffinityIcon(parseSvg(fakeSvg(1)));
    const out = symbolSvg('SOLAR_SYSTEM', svg);
    assert.match(out, /^<svg [^>]*width="112" height="112"/);
    assert.match(out, /stroke="#ee5739"/);
    assert.match(out, /<g color="#fffdf6"><svg x="13" y="13" width="86" height="86"/);
    assert.throws(() => symbolSvg('NOPE', svg), /未知の所属/);
  });

  /** 756×1056 の面の PNG（絵の領域に、与えた単色の縞を置く）と、同じ縞の原画 */
  async function stripes(/** @type {number} */ seed) {
    const w = 60;
    const h = 40;
    const data = Buffer.alloc(w * h * 3);
    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) data.fill(((x * 7 + y * 13 + seed * 53) % 200) + 20, (y * w + x) * 3, (y * w + x) * 3 + 3);
    return sharp(data, { raw: { width: w, height: h, channels: 3 } });
  }

  it('verifyArtMapping: 自分の原画が一番近ければ通り、別の原画の方が近ければ失敗する', async () => {
    const { mkdtempSync } = await import('node:fs');
    const os = await import('node:os');
    const path = await import('node:path');
    const dir = mkdtempSync(path.join(os.tmpdir(), 'mj-art-'));
    const arts = new Map();
    for (const seed of [1, 2, 3]) {
      const file = path.join(dir, `a${seed}.png`);
      await (await stripes(seed)).png().toFile(file);
      arts.set(`a${seed}.png`, file);
    }
    const face = async (/** @type {number} */ seed, /** @type {string} */ name) => {
      const art = await (await stripes(seed)).resize(526, 350, { fit: 'fill' }).png().toBuffer();
      const file = path.join(dir, name);
      await sharp({ create: { width: 756, height: 1056, channels: 3, background: '#222' } }).composite([{ input: art, left: 197, top: 115 }]).png().toFile(file);
      return file;
    };
    const f1 = await face(1, 'f1.png');
    const f2 = await face(2, 'f2.png');
    assert.deepEqual(await verifyArtMapping([{ face: 1, label: 'x1', artFile: arts.get('a1.png'), faceFile: f1 }, { face: 2, label: 'x2', artFile: arts.get('a2.png'), faceFile: f2 }], arts), []);
    const errors = await verifyArtMapping([{ face: 1, label: 'x1', artFile: arts.get('a2.png'), faceFile: f1 }], arts);
    assert.equal(errors.length, 1);
    assert.match(errors[0], /x1（face 1）: 原画 a2\.png より a1\.png の方が面の絵に近い/);
  });

  it('panelSvg: 560×410 の SVG に、タイルの地（発動条件 #0d1830・式 #1a2a4c）と中身の <g transform> を行ごとに並べる', () => {
    const [row] = panelRows(1);
    const svg = panelSvg([{ ...row, trigNodes: [], formNodes: [], trigFit: { s: 1, tx: 0, ty: 0 }, formFit: { s: 2, tx: 3, ty: 4 } }]);
    assert.match(svg, /width="560" height="410" viewBox="0 0 280 205"/);
    assert.match(svg, /fill="#0d1830"/);
    assert.match(svg, /fill="#1a2a4c"/);
    assert.match(svg, /transform="translate\(3\.000 4\.000\) scale\(2\.0000\)"/);
  });
});

describe('2 行の式を 1 行に並べ直す（効果が 2 つのカード）', () => {
  it('splitLines: 上下 2 段に分かれていれば [上, 下] に分ける。太さの無い線（矢印の軸）も落とさない。1 行なら null', () => {
    const rects = [
      { x: 0, y: 0, w: 3, h: 3 }, // 上: アイコン
      { x: 4, y: 0.5, w: 2, h: 2 }, // 上: アイコン
      { x: 0, y: 5, w: 0.4, h: 1 }, // 下: 「:」
      { x: 1, y: 5.5, w: 2, h: 0 }, // 下: 太さ 0 の軸
      { x: 3, y: 5, w: 3, h: 2 }, // 下: アイコン
    ];
    assert.deepEqual(splitLines(rects), [[0, 1], [2, 3, 4]]);
    assert.equal(splitLines([{ x: 0, y: 0, w: 3, h: 3 }, { x: 4, y: 0.2, w: 3, h: 2.5 }, { x: 8, y: 1, w: 2, h: 1 }]), null, '同じ高さに並ぶ 1 行');
    assert.equal(splitLines([{ x: 0, y: 0, w: 3, h: 3 }]), null);
  });

  it('reflowLines: 上の段を左、下の段を右に、縦の中心をそろえて置く。読む順は変わらない', () => {
    const a = { x: 3, y: 10, w: 4, h: 2 };
    const b = { x: 13, y: 15, w: 6, h: 4 };
    const f = reflowLines(a, b);
    assert.deepEqual(f.box, { x: 0, y: -2, w: 4 + REFLOW_GAP + 6, h: 4 });
    assert.equal(a.x + f.da.x, 0, '上の段は左端から');
    assert.ok(Math.abs(b.x + f.db.x - (4 + REFLOW_GAP)) < 1e-9, '下の段は上の段の右に余白をあけて');
    assert.ok(Math.abs(a.y + a.h / 2 + f.da.y) < 1e-9 && Math.abs(b.y + b.h / 2 + f.db.y) < 1e-9, '縦の中心が 0');
  });

  it('ratioCap: 2 段の倍率が 1.35 倍を超えて違うときだけ、大きい方を小さい方の 1.35 倍に抑える', () => {
    assert.equal(ratioCap([10, 13]), null);
    assert.ok(Math.abs(ratioCap([10, 15]) - 13.5) < 1e-9);
    assert.ok(Math.abs(ratioCap([15, 10]) - 13.5) < 1e-9);
  });
});
