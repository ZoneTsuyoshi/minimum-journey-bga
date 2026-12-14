// import-revised-faces.mjs のテスト（019 §2.2。I-25）。実行: npm run test:scripts
// revision の代わりに、小さな合成の入力（756×1056 の単色の PNG 79 面 + 裏面、layout.json、文中アイコン 39 個ほか）を一時ディレクトリに作って、
// スクリプトを実際に走らせる。実物の画像（revision）が無くても動く。
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, it } from 'node:test';
import sharp from 'sharp';
import { FACE_RANGES, INLINE_ICON_NAMES, faceCell, faceIndexOf, FACE_COUNT } from './lib/sprite-layout.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const script = path.join(here, 'import-revised-faces.mjs');
const registry = JSON.parse(readFileSync(path.join(here, 'card-registry.json'), 'utf8'));
const COMMIT = 'a'.repeat(40);
/** 盤面用の素材の統合テストは Chrome が要る（環境変数 CHROME_PATH。既定は macOS の Google Chrome）。無ければ飛ばす */
const CHROME = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

const NAME = { x: 225.6, y: 35.4, w: 432, h: 58.8, mid_y: 64.8, align: 'center' };
const TEXT1 = { x: 360, y: 654.6, w: 343.2, h: 136.5, mid_y: 722.9, align: 'left' };
const TEXT2 = { x: 360, y: 824.7, w: 343.2, h: 136.5, mid_y: 892.9, align: 'left' };
const FLAVOR = { x: 39.6, y: 989.4, w: 513.6, h: 37.8, mid_y: 1008, align: 'left' };
const AFF = { x: 172.8, y: 561.8, w: 366.6, h: 18.6, baseline_y: 580.5, size_px: 25.2, size_max_px: 25.2, letter_spacing_px: 1.68, halo_px: 5.4 };

const STYLES = {
  name: { font: 'Barlow Semi Condensed', weight: 800, color: '#1A1C22', size_px: 48.69, min_px: 33.87 },
  text: { font: 'Barlow Semi Condensed', weight: 500, color: '#1A1C22', size_px: 33.87, line_height_em: 1.17, padding_y_px: 3.6, inline_icon: { size_em: 1.1, gap_em: 0.08, center_above_baseline_em: 0.34 } },
  flavor: { font: 'Spectral', weight: 600, style: 'italic', color: '#F0ECDF', size_px: 25.4, min_px: 21.17 },
  aff_names: { font: 'Chakra Petch', weight: 700 },
  words: { font: 'Tektur', weight: 800 },
};

/** 面のファイル名（印刷の ID）から typeId（効果の行を持つ面の判定用） */
function typeIdOf(/** @type {string} */ id) {
  const lastId = id.split('-')[0];
  return registry.cards.find((/** @type {any} */ c) => c.lastId === lastId).typeId;
}

/** 面のファイル名（印刷の ID）。FACE_RANGES と登録簿から */
function faceIds() {
  const ids = [];
  for (const r of FACE_RANGES) {
    const entry = registry.cards.find((/** @type {any} */ c) => c.typeId === r.typeId);
    for (let n = 1; n <= r.count; n++) {
      ids.push({ typeId: r.typeId, id: r.count === 1 ? entry.lastId : `${entry.lastId}-${entry.key === 'crew' ? String(n).padStart(2, '0') : n}` });
    }
  }
  return ids;
}

/** 単色の RGBA の PNG（四角の塗りつぶしつき） */
async function png(/** @type {string} */ file, /** @type {number} */ shade, /** @type {{ x: number, y: number, w: number, h: number, c: number }[]} */ rects = [], width = 756, height = 1056) {
  const composites = await Promise.all(rects.map(async (r) => ({
    input: await sharp({ create: { width: r.w, height: r.h, channels: 4, background: { r: r.c, g: r.c, b: r.c, alpha: 1 } } }).png().toBuffer(),
    left: r.x, top: r.y,
  })));
  await sharp({ create: { width, height, channels: 4, background: { r: shade, g: shade, b: shade, alpha: 1 } } })
    .composite(composites).png().toFile(file);
}

/** 盤面用の合成の面の SVG（行数 rows の効果の行つき）。所属のタイル・効果の行（発動条件のタイル・式のタイル・効果文の箱）の並びだけを、実物と同じ目印で作る */
function fakeFaceSvg(/** @type {number} */ rows, /** @type {string} */ color = '#3FA9F5') {
  const octagon = (/** @type {number} */ x0, /** @type {number} */ x1, /** @type {number} */ y0, /** @type {number} */ y1, /** @type {number} */ c) =>
    `${x0},${y0} ${x1},${y0} ${x1 + c},${y0 + c} ${x1 + c},${y1 - c} ${x1},${y1} ${x0},${y1} ${x0 - c},${y1 - c} ${x0 - c},${y0 + c}`;
  const fmt = (/** @type {string} */ pts) => pts.replace(/-?\d+\.?\d*/g, (n) => Number(n).toFixed(3));
  const icon = (/** @type {number} */ y, /** @type {string} */ col) => `<g color="${col}"><svg x="4.88" y="${y}" width="6.84" height="6.84" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3"><rect x="11" y="4" width="26" height="40" fill="currentColor" stroke="none"/></svg></g>`;
  let body = `<polygon fill="#0A121E" points="${fmt(octagon(5.06, 11.54, 40.6, 49.6, 1.26))}"/>${icon(41.68, color)}`;
  for (let r = 0; r < rows; r++) {
    const y0 = 54.438 + r * 14.174;
    body += `<polygon fill="#0B141F" points="${fmt(octagon(5.06, 11.54, y0, y0 + 9, 1.26))}"/>`
      + `<path d="M5.060 ${y0.toFixed(3)} L11.540 ${y0.toFixed(3)} Z" fill="none" stroke="#120E18" stroke-width="0.2"/>`
      + `${icon(y0 + 1.08, '#B4BCC8')}`
      + [5, 6.65, 8.3, 9.95, 11.6].map((x, i) => `<circle cx="${x}" cy="${(y0 + 10.5).toFixed(3)}" r="0.42" fill="${i < 2 ? '#B4BCC8' : '#0E1622'}"${i < 2 ? ' stroke="#120E18" stroke-width="0.1"' : ''}/>`).join('')
      + `<polygon fill="#22324A" points="${fmt(octagon(15, 26.9, y0 + 0.112, y0 + 11.5, 1.4))}"/>`
      + `<path d="M15.000 ${(y0 + 0.112).toFixed(3)} L26.900 ${(y0 + 0.112).toFixed(3)} Z" fill="none" stroke="#120E18" stroke-width="0.2"/>`
      + `<clipPath id="cl${r}"><polygon points="1,1 2,2 3,1"/></clipPath><g clip-path="url(#cl${r})"><g fill="#000" fill-opacity="0.5"></g></g>`
      + `${icon(y0 + 1.5, '#F0ECDF').replace('x="4.88"', 'x="17.7"')}`
      + `<text x="23.2" y="${(y0 + 6).toFixed(3)}" font-size="2.651" font-family="mj-tektur, Hiragino Sans" font-weight="800" text-anchor="middle" fill="#F0ECDF">+${r + 1}</text>`
      + `<polygon points="${fmt(octagon(30.85, 58.45, y0 + 0.5, y0 + 11.8, 1.4))}" fill="#120E18" fill-opacity="0.85"/>`;
  }
  return `<!doctype html><html><body><svg xmlns="http://www.w3.org/2000/svg" width="756" height="1056" viewBox="0 0 63 88"><g clip-path="url(#c)">${body}</g></svg></body></html>`;
}

/** 合成の revision 一式を作る。`textlessRects` で文字なしの面に残る「文字」を、`enRects` で文字入りの面の「文字」を足せる */
async function setup(/** @type {{ leftover?: boolean, outside?: boolean, size?: [number, number], dropSvg?: boolean, wrongRenumber?: boolean, uncommonName?: boolean, abyss?: boolean, abyssNameMismatch?: boolean, abyssDropPng?: boolean, board?: boolean, swapArt?: boolean, dropArt?: boolean }} */ o = {}) {
  const dir = mkdtempSync(path.join(os.tmpdir(), 'mj-faces-'));
  const src = path.join(dir, 'revision');
  const textless = path.join(src, 'build/textless');
  for (const d of ['build/textless/standard', 'build/textless/abyss', 'build/png/en/abyss', 'build/textless/inline', 'build/png/en/standard', 'build/png/back', 'build/fonts', 'data/en']) mkdirSync(path.join(src, d), { recursive: true });
  const ids = faceIds();
  const cards = {};
  for (const [i, { typeId, id }] of ids.entries()) {
    const shade = 20 + i;
    const card = { part: 'standard', key: id, name: NAME, text1: TEXT1, flavor: FLAVOR, aff_names: [{ s: 'EARTH', ...AFF, color: '#120E18', halo_color: '#3AA5F1' }] };
    if (typeId % 5 === 0) card.text2 = TEXT2;
    if (id === '151') delete card.aff_names;
    if (typeId === 8) card.words = [{ s: 'COPY', row: 1, center_x: 224.6, mid_y: 752.2, size_px: 31.81, color: '#F0ECDF' }];
    if (o.uncommonName && id === '107') card.name = { ...NAME, x: NAME.x + 1 };
    cards[id] = card;
    // 文字入り = 文字なし + 領域の中の「文字」（文字なしと違う明るさの四角）
    const textRects = [NAME, TEXT1, FLAVOR, ...(card.text2 ? [TEXT2] : [])].map((r) => ({ x: Math.ceil(r.x) + 5, y: Math.ceil(r.y) + 5, w: 60, h: 20, c: 255 }));
    if (card.aff_names) textRects.push({ x: 180, y: 565, w: 80, h: 12, c: 255 }); // 所属名
    if (card.words) textRects.push({ x: 200, y: 740, w: 50, h: 24, c: 255 });
    await png(path.join(textless, 'standard', `${id}.png`), shade, o.leftover && id === '104' ? textRects.slice(0, 1).map((r) => ({ ...r, x: r.x + 3, w: 3, h: 40, c: 250 })) : [], ...(o.size && id === '105' ? o.size : []));
    await png(path.join(src, 'build/png/en/standard', `${id}.png`), shade, [...textRects, ...(o.outside && id === '106' ? [{ x: 10, y: 500, w: 5, h: 5, c: 255 }] : [])]);
  }
  // ABYSS の合成の入力（o.abyss）: 56 面。1001 は語 ANY、typeId が 5 の倍数のカードは 2 段
  const abyssCsv = [];
  const v2Csv = ['id,ext,kind,name,e1,e2'];
  if (o.abyss) {
    for (const c of registry.cards.filter((/** @type {any} */ x) => x.set === 'abyss')) {
      const id = c.lastId;
      const shade = 100 + (c.typeId - 1001);
      const card = {
        part: 'abyss', key: id, name: { ...NAME, en: `Name ${id}` }, text1: { ...TEXT1, en: `Text ${id} [Power]` }, flavor: FLAVOR,
        aff_names: [{ s: 'ABYSS', ...AFF, color: '#120E18', halo_color: '#CD864B' }],
      };
      if (c.typeId % 5 === 0) card.text2 = { ...TEXT2, en: `Second ${id}` };
      if (c.typeId === 1001) card.words = [{ s: 'ANY', row: 1, center_x: 251.4, mid_y: 693.5, size_px: 28.29, color: '#F0ECDF' }];
      cards[id] = card;
      const textRects = [NAME, TEXT1, FLAVOR, ...(card.text2 ? [TEXT2] : [])].map((r) => ({ x: Math.ceil(r.x) + 5, y: Math.ceil(r.y) + 5, w: 60, h: 20, c: 255 }));
      textRects.push({ x: 180, y: 565, w: 80, h: 12, c: 255 });
      if (card.words) textRects.push({ x: 230, y: 685, w: 50, h: 16, c: 255 });
      if (!(o.abyssDropPng && id === 'A110')) await png(path.join(textless, 'abyss', `${id}.png`), shade);
      await png(path.join(src, 'build/png/en/abyss', `${id}.png`), shade, textRects);
      abyssCsv.push(`${id},${o.abyssNameMismatch && id === 'A120' ? 'Other' : card.name.en},${card.text1.en},${card.text2?.en ?? ''},`);
      v2Csv.push(`${id},ABYSS,card,名,${card.text1.en},${card.text2?.en ?? ''}`);
    }
  }
  if (o.board) {
    // 盤面用の合成の入力: 原画（面の絵と同じ明るさの単色 3:2）・面の SVG（効果の行つき）・書体（Chrome が読める woff2 を Tektur の名前で置く）
    for (const d of ['artwork/standard', 'artwork/abyss', 'build/textless/html']) mkdirSync(path.join(src, d), { recursive: true });
    const art = async (/** @type {string} */ name, /** @type {number} */ shade) => sharp({ create: { width: 300, height: 200, channels: 3, background: { r: shade, g: shade, b: shade } } }).png().toFile(path.join(src, 'artwork', name));
    for (const [i, { id }] of ids.entries()) {
      const [base, n] = id.split('-');
      const file = n === undefined ? `${base}.png` : `${base}${String.fromCharCode(96 + Number(n))}.png`;
      if (!(o.dropArt && id === '110')) await art(`standard/${file}`, o.swapArt && id === '105' ? 20 + i + 150 : 20 + i);
      const card = cards[id];
      const rows = (card.text1 ? 1 : 0) + (card.text2 ? 1 : 0);
      writeFileSync(path.join(textless, 'html', `${id}.html`), fakeFaceSvg(typeIdOf(id) >= 4 ? rows : 0));
    }
    for (const c of registry.cards.filter((/** @type {any} */ x) => x.set === 'abyss')) {
      await art(`abyss/${c.lastId}.png`, 100 + (c.typeId - 1001));
      const card = cards[c.lastId];
      writeFileSync(path.join(textless, 'html', `${c.lastId}.html`), fakeFaceSvg(o.abyss ? (card.text1 ? 1 : 0) + (card.text2 ? 1 : 0) : 1, '#CD864B'));
    }
  }
  writeFileSync(path.join(textless, 'layout.json'), JSON.stringify({ image: {}, styles: STYLES, cards }));
  await png(path.join(src, 'build/png/back/drift.png'), 5);
  for (const n of INLINE_ICON_NAMES) {
    if (o.dropSvg && n === 'Dice') continue;
    writeFileSync(path.join(textless, 'inline', `${n}.svg`), '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100"><circle cx="50" cy="50" r="40" fill="#336"/></svg>');
  }
  for (const f of ['BarlowSemiCondensed-Medium.ttf', 'BarlowSemiCondensed-ExtraBold.ttf', 'Spectral-SemiBoldItalic.ttf', 'ChakraPetch-Bold.ttf', 'Tektur[wdth,wght].ttf']) writeFileSync(path.join(src, 'build/fonts', f), 'x');
  if (o.board) writeFileSync(path.join(src, 'build/fonts', 'Tektur[wdth,wght].ttf'), readFileSync(path.join(here, '../src/fonts/barlow-semi-condensed-bold.woff2')));
  writeFileSync(path.join(src, 'data/en/cards.csv'), `id,name,e1,e2,note\n104,Gamble,"+1 [Power] and [OnDraw]",,\n${abyssCsv.join('\n')}${abyssCsv.length > 0 ? '\n' : ''}`);
  writeFileSync(path.join(src, 'data/cards_v2.csv'), `${v2Csv.join('\n')}\n`);
  const rows = registry.cards.map((/** @type {any} */ c) => `${c.lastId},${o.wrongRenumber && c.typeId === 4 ? '099' : String(c.typeId).padStart(3, '0')},,x,${c.lastId}`);
  writeFileSync(path.join(src, 'data/card_renumber.csv'), `id,v1,r62,name,r1129\n${rows.join('\n')}\n`);
  // board: true のときだけ、盤面用の素材（原画・面の SVG・Chrome が要る）も扱う。既定は --no-board（印刷の面の取り込みだけのテスト）
  const run = (/** @type {string[]} */ extra = [], name = 'out', /** @type {{ board?: boolean }} */ { board = false } = {}) => spawnSync('node', [
    script, '--source', src, '--registry', path.join(here, 'card-registry.json'), '--out', path.join(dir, name),
    '--manifest', path.join(dir, `${name}-manifest.json`), '--source-json', path.join(dir, `${name}-source.json`), '--cells-out', path.join(dir, `${name}-FaceCells.php`),
    '--source-commit', COMMIT, '--date', '2026-12-12', '--no-final-check', ...(board ? [] : ['--no-board']), ...extra,
  ], { encoding: 'utf8' });
  return { dir, src, run, read: (/** @type {string} */ f) => readFileSync(path.join(dir, f), 'utf8') };
}

describe('sprite-layout の face index', () => {
  it('79 面と裏面が重ならずに 0〜79 を埋め、絵柄違いは連続したセルになる', () => {
    assert.equal(FACE_COUNT, 80);
    const seen = new Set();
    for (const r of FACE_RANGES) for (let n = 0; n < r.count; n++) seen.add(r.first + n);
    seen.add(27);
    assert.equal(seen.size, 80);
    assert.deepEqual([...seen].sort((a, b) => a - b), Array.from({ length: 80 }, (_, i) => i));
    assert.equal(faceIndexOf(1, 1), 0);
    assert.equal(faceIndexOf(1, 6), 5);
    assert.equal(faceIndexOf(2, 12), 17);
    assert.equal(faceIndexOf(3, 6), 23);
    assert.equal(faceIndexOf(4), 28);
    assert.equal(faceIndexOf(55), 79);
    assert.equal(faceIndexOf(1000), null);
  });

  it('faceCell がシートの範囲に収まる（base の 6 列・13 列、zoom の 6 列）', () => {
    assert.deepEqual(faceCell(0, 'base'), { sheet: 'start', file: 'cards_start.webp', col: 0, row: 0 });
    assert.deepEqual(faceCell(27, 'base'), { sheet: 'start', file: 'cards_start.webp', col: 3, row: 4 });
    assert.deepEqual(faceCell(28, 'base'), { sheet: 'drift_a', file: 'cards_drift_a.webp', col: 0, row: 0 });
    assert.deepEqual(faceCell(54, 'base'), { sheet: 'drift_b', file: 'cards_drift_b.webp', col: 0, row: 0 });
    assert.deepEqual(faceCell(79, 'base'), { sheet: 'drift_b', file: 'cards_drift_b.webp', col: 12, row: 1 });
    assert.deepEqual(faceCell(79, 'zoom'), { sheet: 'drift_b', file: 'cards_zoom_drift_b.webp', col: 1, row: 4 });
    assert.throws(() => faceCell(80, 'base'), /未知の face index/);
  });
});

describe('import-revised-faces', () => {
  it('検査に通り、スプライト・マニフェスト・取り込みの記録・FaceCells.php を作る。再実行で同じ出力になる', async () => {
    const t = await setup();
    const r = t.run();
    assert.equal(r.status, 0, r.stderr + r.stdout);
    assert.match(r.stdout, /検査 OK（面 79 \+ 裏面 1、文中アイコン 39/);
    const files = readdirSync(path.join(t.dir, 'out')).sort();
    assert.deepEqual(files, ['cards_drift_a.webp', 'cards_drift_b.webp', 'cards_start.webp', 'cards_zoom_drift_a.webp', 'cards_zoom_drift_b.webp', 'cards_zoom_start.webp', 'icons_inline.webp']);
    const zoomStart = await sharp(path.join(t.dir, 'out/cards_zoom_start.webp')).metadata();
    assert.deepEqual([zoomStart.width, zoomStart.height], [2400, 2795], 'zoom のセルは 400×559、start は 6×5');
    const baseDrift = await sharp(path.join(t.dir, 'out/cards_drift_a.webp')).metadata();
    assert.deepEqual([baseDrift.width, baseDrift.height], [3900, 838]);

    const manifest = JSON.parse(t.read('out-manifest.json'));
    assert.equal(manifest.version, 2);
    assert.equal(Object.keys(manifest.faces).length, 80);
    assert.deepEqual(manifest.faces[27].base, { sheet: 'start', col: 3, row: 4 });

    const record = JSON.parse(t.read('out-source.json'));
    assert.equal(record.source.commit, COMMIT);
    assert.equal(record.sets.standard.faces.length, 80);
    // ハッシュが先、ファイル名が後（gitleaks の誤検知を避ける）
    assert.match(record.sets.standard.faces[0], /^[0-9a-f]{64} {2}standard\/101-1\.png$/);
    assert.equal(record.sets.standard.inline.length, 39);
    // 位置・書式の共通の値（Game.js の FACE_LAYOUT と check-sprites.mjs が突き合わせる）
    const common = record.sets.standard.layoutCommon;
    assert.deepEqual(common.name, NAME);
    assert.equal(common.aff.size_px, 25.2);
    assert.deepEqual(common.affColors.EARTH, { color: '#120E18', halo: '#3AA5F1' });
    assert.equal(common.styles.text.line_height_em, 1.17);
    assert.deepEqual(common.styles.inline_icon, { size_em: 1.1, gap_em: 0.08, center_above_baseline_em: 0.34 });
    assert.equal(common.styles.word.color, '#F0ECDF');

    const php = t.read('out-FaceCells.php');
    assert.match(php, /1 => 0,\n\s+2 => 6,\n\s+3 => 18,\n\s+56 => 24,\n\s+57 => 25,\n\s+58 => 26,\n\s+4 => 28,/);
    assert.match(php, /8 => \[\['text' => 'COPY', 'row' => 1, 'x' => 224\.6, 'y' => 752\.2, 'size' => 31\.81\]\],/);
    assert.match(php, /const BACK = 27;/);

    // 再実行で同じ出力（スプライトのバイト列・記録・PHP）
    const again = t.run([], 'again');
    assert.equal(again.status, 0, again.stderr);
    for (const f of files) assert.deepEqual(readFileSync(path.join(t.dir, 'again', f)), readFileSync(path.join(t.dir, 'out', f)), f);
    assert.equal(t.read('again-source.json'), t.read('out-source.json'));
    assert.equal(t.read('again-FaceCells.php'), t.read('out-FaceCells.php'));
    assert.equal(t.read('again-manifest.json'), t.read('out-manifest.json'));
  });

  it('--check は何も書かない', async () => {
    const t = await setup();
    const r = t.run(['--check']);
    assert.equal(r.status, 0, r.stderr);
    assert.match(r.stdout, /何も書きません/);
    assert.throws(() => readdirSync(path.join(t.dir, 'out')));
  });

  it('文字なしの面に文字が残っていると失敗する', async () => {
    const t = await setup({ leftover: true });
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /104\.png: name の領域の輝度のばらつき/);
  });

  it('文字の領域の外に文字入りとの差があると失敗する（絵や枠が変わっている）', async () => {
    const t = await setup({ outside: true });
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /106\.png: 文字の領域の外に/);
  });

  it('全カード共通のはずの矩形がカードごとに違うと失敗する', async () => {
    const t = await setup({ uncommonName: true });
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /layout\.json 107: name の矩形が他のカードと違います/);
  });

  it('寸法が違うと失敗する', async () => {
    const t = await setup({ size: [700, 1000] });
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /105\.png の寸法が 700x1000/);
  });

  it('文中アイコンが欠けると失敗する', async () => {
    const t = await setup({ dropSvg: true });
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /欠け: \[Dice\]/);
  });

  it('card_renumber.csv と登録簿の typeId が食い違うと失敗する', async () => {
    const t = await setup({ wrongRenumber: true });
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /v1 099 ですが、登録簿は typeId 4/);
  });

  it('PNG が 1 枚足りないと失敗する', async () => {
    const t = await setup();
    const { unlinkSync } = await import('node:fs');
    unlinkSync(path.join(t.src, 'build/textless/standard/130.png'));
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /standard\/ の PNG が 78 枚/);
    assert.match(r.stderr, /欠け: \[130\.png\]/);
  });

  it('未知の --set は失敗する', async () => {
    const t = await setup();
    const r = t.run(['--set', 'nope']);
    assert.equal(r.status, 2);
    assert.match(r.stderr, /未対応/);
  });
});

describe('import-revised-faces --set abyss（022 §3-2。I-60）', () => {
  it('ABYSS のシート 4 枚を作り、STANDARD の出力を 1 字も変えず、追記だけにする。再実行・STANDARD の再取り込みで変わらない', async () => {
    const t = await setup({ abyss: true });
    const std = t.run();
    assert.equal(std.status, 0, std.stderr + std.stdout);
    const stdSheets = readdirSync(path.join(t.dir, 'out')).sort();
    const before = { manifest: JSON.parse(t.read('out-manifest.json')), record: JSON.parse(t.read('out-source.json')), php: t.read('out-FaceCells.php') };

    const r = t.run(['--set', 'abyss']);
    assert.equal(r.status, 0, r.stderr + r.stdout);
    assert.match(r.stdout, /検査 OK（面 56/);
    const abyssFiles = readdirSync(path.join(t.dir, 'out/abyss')).sort();
    assert.deepEqual(abyssFiles, ['cards_abyss_a.webp', 'cards_abyss_b.webp', 'cards_zoom_abyss_a.webp', 'cards_zoom_abyss_b.webp']);
    assert.deepEqual(readdirSync(path.join(t.dir, 'out')).sort(), [...stdSheets, 'abyss'].sort(), 'STANDARD のシートは増えも減りもしない');
    const base = await sharp(path.join(t.dir, 'out/abyss/cards_abyss_a.webp')).metadata();
    assert.deepEqual([base.width, base.height], [2100, 1676], 'base は 7 列×4 行（300×419）');
    const zoom = await sharp(path.join(t.dir, 'out/abyss/cards_zoom_abyss_b.webp')).metadata();
    assert.deepEqual([zoom.width, zoom.height], [2800, 2236], 'zoom は 7 列×4 行（400×559）');

    const manifest = JSON.parse(t.read('out-manifest.json'));
    const { abyss, ...manifestRest } = manifest;
    assert.deepEqual(manifestRest, before.manifest, 'マニフェストの STANDARD の部分は変わらない');
    assert.equal(Object.keys(abyss.faces).length, 56);
    assert.deepEqual(abyss.faces[80].base, { sheet: 'abyss_a', col: 0, row: 0 });
    assert.deepEqual(abyss.faces[108].zoom, { sheet: 'abyss_b', col: 0, row: 0 });
    assert.deepEqual(abyss.faces[135].base, { sheet: 'abyss_b', col: 6, row: 3 });

    const record = JSON.parse(t.read('out-source.json'));
    assert.deepEqual(record.sets.standard, before.record.sets.standard);
    assert.equal(record.sets.abyss.source.commit, COMMIT);
    assert.equal(record.sets.abyss.faces.length, 56);
    assert.match(record.sets.abyss.faces[0], /^[0-9a-f]{64} {2}abyss\/A\d{3}\.png$/);

    // FaceCells.php: STANDARD の行は 1 字も変わらず、ABYSS の行が足される
    const php = t.read('out-FaceCells.php');
    const addedOnly = php.split('\n').filter((l) => !before.php.split('\n').includes(l));
    assert.ok(addedOnly.every((l) => /^( {8}(10\d\d) => |\/\/ ABYSS（typeId 1001 以降）)/.test(l)), `追記だけのはず: ${addedOnly.filter((l) => !/^ {8}10\d\d => /.test(l))}`);
    assert.equal(addedOnly.filter((l) => /^ {8}10\d\d => \d+,$/.test(l)).length, 56);
    assert.match(php, /1001 => 80,/);
    assert.match(php, /1056 => 135,/);
    assert.match(php, /1001 => \[\['text' => 'ANY', 'row' => 1, 'x' => 251\.4, 'y' => 693\.5, 'size' => 28\.29\]\],/);
    assert.match(php, /8 => \[\['text' => 'COPY'/);

    // 再実行で同じ出力
    const hashes = (/** @type {string} */ name) => abyssFiles.map((f) => readFileSync(path.join(t.dir, name, 'abyss', f)).toString('base64'));
    const first = hashes('out');
    const again = t.run(['--set', 'abyss']);
    assert.equal(again.status, 0, again.stderr);
    assert.deepEqual(hashes('out'), first);
    assert.equal(t.read('out-FaceCells.php'), php);
    assert.equal(t.read('out-source.json'), JSON.stringify(record, null, 2) + '\n');

    // STANDARD を取り込み直しても、ABYSS の部分を消さない
    const std2 = t.run();
    assert.equal(std2.status, 0, std2.stderr);
    assert.equal(t.read('out-FaceCells.php'), php);
    assert.deepEqual(JSON.parse(t.read('out-manifest.json')), manifest);
    assert.deepEqual(JSON.parse(t.read('out-source.json')), record);
  });

  it('--check は何も書かない', async () => {
    const t = await setup({ abyss: true });
    assert.equal(t.run().status, 0);
    const manifest = t.read('out-manifest.json');
    const r = t.run(['--set', 'abyss', '--check']);
    assert.equal(r.status, 0, r.stderr);
    assert.match(r.stdout, /何も書きません/);
    assert.throws(() => readdirSync(path.join(t.dir, 'out/abyss')));
    assert.equal(t.read('out-manifest.json'), manifest);
  });

  it('画像のカード名とコミット済みの CSV のカード名が違うと失敗する', async () => {
    const t = await setup({ abyss: true, abyssNameMismatch: true });
    assert.equal(t.run().status, 0);
    const r = t.run(['--set', 'abyss', '--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /A120: カード名が違います/);
  });

  it('PNG が 1 枚足りないと失敗する', async () => {
    const t = await setup({ abyss: true, abyssDropPng: true });
    assert.equal(t.run().status, 0);
    const r = t.run(['--set', 'abyss', '--check']);
    assert.equal(r.status, 1);
    assert.match(r.stderr, /欠け: \[A110\.png\]/);
  });
});

describe('import-revised-faces 盤面用の素材（023 §5。I-71）', () => {
  it('--board-only: 入力の検査だけなら、Chrome なしで通る（原画と面の絵の対応・効果の行の数）。壊れた入力は失敗する', async () => {
    const t = await setup({ board: true });
    const ok = t.run(['--board-only', '--check'], 'out', { board: true });
    assert.equal(ok.status, 0, ok.stderr + ok.stdout);
    assert.match(ok.stdout, /検査 OK（原画 79 枚が面の絵と対応、効果の面 54 枚の SVG から効果の行を取り出せる/);
    assert.match(ok.stdout, /何も書きません/);

    const swapped = await setup({ board: true, swapArt: true });
    const r1 = swapped.run(['--board-only', '--check'], 'out', { board: true });
    assert.equal(r1.status, 1);
    assert.match(r1.stderr, /105（face 29）: 原画 105\.png より .*の方が面の絵に近い/);

    const dropped = await setup({ board: true, dropArt: true });
    const r2 = dropped.run(['--board-only', '--check'], 'out', { board: true });
    assert.equal(r2.status, 1);
    assert.match(r2.stderr, /原画がありません: artwork\/standard\/110\.png/);
  });

  it('--board-only: 絵・効果の面・裏面・所属のアイコンを作り、語の座標を FaceCells.php に出す。印刷の面の取り込みで消えず、再実行で同じ出力になる', { skip: !existsSync(CHROME) && `Chrome がありません（${CHROME}）` }, async () => {
    const t = await setup({ board: true, abyss: true });
    const std = t.run();
    assert.equal(std.status, 0, std.stderr + std.stdout);
    const before = JSON.parse(t.read('out-manifest.json'));
    assert.equal(before.board, undefined, '--no-board では board を作らない');

    const r = t.run(['--board-only'], 'out', { board: true });
    assert.equal(r.status, 0, r.stderr + r.stdout);
    const dims = async (/** @type {string} */ f) => { const m = await sharp(path.join(t.dir, 'out', f)).metadata(); return [m.width, m.height]; };
    assert.deepEqual(await dims('cards_art.webp'), [3780, 2520], '420×280 を 9 列 × 9 行');
    assert.deepEqual(await dims('cards_panel.webp'), [3920, 3280], '560×410 を 7 列 × 8 行');
    assert.deepEqual(await dims('card_back.webp'), [440, 528]);
    assert.deepEqual(await dims('card_symbols.webp'), [896, 112]);

    const manifest = JSON.parse(t.read('out-manifest.json'));
    assert.deepEqual(manifest.board.standard.sheets.art, { file: 'cards_art.webp', w: 3780, h: 2520, cols: 9, rows: 9, first: 0, count: 80, cell: { w: 420, h: 280 } });
    assert.equal(manifest.board.standard.sheets.panel.first, 28);
    assert.deepEqual(manifest.board.standard.symbols.order.length, 8);
    const { board, ...rest } = manifest;
    assert.deepEqual(rest, before, '印刷の面の部分は変わらない');
    assert.equal(board.abyss, undefined);

    // 面の絵のセル: 27（裏面の番号）は透明で、ほかは不透明。効果の面のセル: 27 は透明、28 は不透明な画素がある
    const cell = async (/** @type {string} */ f, /** @type {number} */ col, /** @type {number} */ row, /** @type {number} */ w, /** @type {number} */ h) => {
      const { data } = await sharp(path.join(t.dir, 'out', f)).extract({ left: col * w, top: row * h, width: w, height: h }).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
      let n = 0;
      for (let i = 3; i < data.length; i += 4) if (data[i] > 0) n++;
      return n;
    };
    assert.equal(await cell('cards_art.webp', 0, 3, 420, 280), 0, 'face 27 は空');
    assert.equal(await cell('cards_art.webp', 1, 3, 420, 280), 420 * 280, 'face 28 は全面が絵');
    assert.ok(await cell('cards_panel.webp', 0, 0, 560, 410) > 50000, 'face 28 の効果の面（セル 0）');
    assert.ok(await cell('cards_panel.webp', 3, 7, 560, 410) > 50000, 'お守り face 25 の効果の面（セル 52）');
    assert.ok(await cell('cards_panel.webp', 4, 7, 560, 410) > 50000, 'お守り face 26 の効果の面（セル 53）');
    assert.equal(await cell('cards_panel.webp', 5, 7, 560, 410), 0, 'セル 54 は空き');

    const record = JSON.parse(t.read('out-source.json'));
    assert.equal(record.sets.standard.board.artwork.length, 79);
    assert.equal(record.sets.standard.board.html.length, 54);
    assert.equal(record.sets.standard.board.symbols.length, 8);
    assert.match(record.sets.standard.board.artwork[0], /^[0-9a-f]{64} {2}artwork\/standard\/101a\.png$/);
    assert.equal(record.sets.standard.board.source.commit, COMMIT);

    // 語（typeId 8 の COPY）: 盤面の面（400×480）の効果の面（左上 109,269。280×205）の中。印刷の面の語（WORDS）はそのまま
    const php = t.read('out-FaceCells.php');
    const word = /private const BOARD_WORDS = \[[\s\S]*?\n {8}8 => \[\['text' => 'COPY', 'row' => 1, 'x' => ([\d.]+), 'y' => ([\d.]+), 'size' => ([\d.]+)\]\],/.exec(php);
    assert.ok(word !== null, php);
    const [x, y, size] = [Number(word[1]), Number(word[2]), Number(word[3])];
    assert.ok(x > 109 && x < 389 && y > 269 && y < 474 && size > 5 && size < 100, `${x} ${y} ${size}`);
    assert.match(php, /private const WORDS = \[[\s\S]*?8 => \[\['text' => 'COPY', 'row' => 1, 'x' => 224\.6, 'y' => 752\.2, 'size' => 31\.81\]\],/);
    assert.match(php, /public static function boardWords\(int \$typeId\): array/);

    // ABYSS: --set abyss で abyss/ のシートを足し、STANDARD の board・BOARD_WORDS を消さない
    const abyssFaces = t.run(['--set', 'abyss']); // 印刷の面（--no-board）を先に取り込む
    assert.equal(abyssFaces.status, 0, abyssFaces.stderr + abyssFaces.stdout);
    const ra = t.run(['--board-only', '--set', 'abyss'], 'out', { board: true });
    assert.equal(ra.status, 0, ra.stderr + ra.stdout);
    assert.deepEqual(await dims('abyss/cards_art_abyss.webp'), [3360, 1960], '420×280 を 8 列 × 7 行');
    assert.deepEqual(await dims('abyss/cards_panel_abyss.webp'), [3920, 3280]);
    const m2 = JSON.parse(t.read('out-manifest.json'));
    assert.deepEqual(m2.board.standard, board.standard);
    assert.equal(m2.board.abyss.sheets.panel_abyss.first, 80);
    const php2 = t.read('out-FaceCells.php');
    assert.match(php2, /private const BOARD_WORDS = \[[\s\S]*?\n {8}8 => \[\['text' => 'COPY'[\s\S]*?\n {8}1001 => \[\['text' => 'ANY'/);

    // 印刷の面を取り込み直しても、board の部分を消さない（FaceCells.php の BOARD_WORDS・記録・マニフェスト）
    const again = t.run();
    assert.equal(again.status, 0, again.stderr);
    assert.equal(t.read('out-FaceCells.php'), php2);
    assert.deepEqual(JSON.parse(t.read('out-manifest.json')), m2);
    const record2 = JSON.parse(t.read('out-source.json'));
    assert.equal(record2.sets.standard.board.artwork.length, 79);
    assert.equal(record2.sets.abyss.board.artwork.length, 56);

    // 印刷の面と同時に取り込む（--board-only なし）と、盤面用の素材は --board-only と同じ出力になる
    const full = t.run([], 'full', { board: true });
    assert.equal(full.status, 0, full.stderr + full.stdout);
    assert.deepEqual(JSON.parse(t.read('full-manifest.json')).board.standard, board.standard);
    for (const f of ['cards_art.webp', 'cards_panel.webp', 'card_back.webp', 'card_symbols.webp']) {
      assert.deepEqual(readFileSync(path.join(t.dir, 'full', f)), readFileSync(path.join(t.dir, 'out', f)), f);
    }
    assert.match(t.read('full-FaceCells.php'), /private const BOARD_WORDS = \[[\s\S]*?\n {8}8 => \[\['text' => 'COPY'/);

    // 再実行で同じ出力（スプライトのバイト列・記録・PHP）
    assert.equal(t.run([], 'again').status, 0);
    const second = t.run(['--board-only'], 'again', { board: true });
    assert.equal(second.status, 0, second.stderr + second.stdout);
    for (const f of ['cards_art.webp', 'cards_panel.webp', 'card_back.webp', 'card_symbols.webp']) {
      assert.deepEqual(readFileSync(path.join(t.dir, 'again', f)), readFileSync(path.join(t.dir, 'out', f)), f);
    }
  });
});
