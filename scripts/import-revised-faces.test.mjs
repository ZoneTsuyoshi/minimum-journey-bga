// import-revised-faces.mjs のテスト（019 §2.2。I-25）。実行: npm run test:scripts
// revision の代わりに、小さな合成の入力（756×1056 の単色の PNG 79 面 + 裏面、layout.json、文中アイコン 39 個ほか）を一時ディレクトリに作って、
// スクリプトを実際に走らせる。実物の画像（revision）が無くても動く。
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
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

/** 合成の revision 一式を作る。`textlessRects` で文字なしの面に残る「文字」を、`enRects` で文字入りの面の「文字」を足せる */
async function setup(/** @type {{ leftover?: boolean, outside?: boolean, size?: [number, number], dropSvg?: boolean, wrongRenumber?: boolean, uncommonName?: boolean, abyss?: boolean, abyssNameMismatch?: boolean, abyssDropPng?: boolean }} */ o = {}) {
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
  writeFileSync(path.join(textless, 'layout.json'), JSON.stringify({ image: {}, styles: STYLES, cards }));
  await png(path.join(src, 'build/png/back/drift.png'), 5);
  for (const n of INLINE_ICON_NAMES) {
    if (o.dropSvg && n === 'Dice') continue;
    writeFileSync(path.join(textless, 'inline', `${n}.svg`), '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100"><circle cx="50" cy="50" r="40" fill="#336"/></svg>');
  }
  for (const f of ['BarlowSemiCondensed-Medium.ttf', 'BarlowSemiCondensed-ExtraBold.ttf', 'Spectral-SemiBoldItalic.ttf', 'ChakraPetch-Bold.ttf', 'Tektur[wdth,wght].ttf']) writeFileSync(path.join(src, 'build/fonts', f), 'x');
  writeFileSync(path.join(src, 'data/en/cards.csv'), `id,name,e1,e2,note\n104,Gamble,"+1 [Power] and [OnDraw]",,\n${abyssCsv.join('\n')}${abyssCsv.length > 0 ? '\n' : ''}`);
  writeFileSync(path.join(src, 'data/cards_v2.csv'), `${v2Csv.join('\n')}\n`);
  const rows = registry.cards.map((/** @type {any} */ c) => `${c.lastId},${o.wrongRenumber && c.typeId === 4 ? '099' : String(c.typeId).padStart(3, '0')},,x,${c.lastId}`);
  writeFileSync(path.join(src, 'data/card_renumber.csv'), `id,v1,r62,name,r1129\n${rows.join('\n')}\n`);
  const run = (/** @type {string[]} */ extra = [], name = 'out') => spawnSync('node', [
    script, '--source', src, '--registry', path.join(here, 'card-registry.json'), '--out', path.join(dir, name),
    '--manifest', path.join(dir, `${name}-manifest.json`), '--source-json', path.join(dir, `${name}-source.json`), '--cells-out', path.join(dir, `${name}-FaceCells.php`),
    '--source-commit', COMMIT, '--date', '2026-12-12', '--no-final-check', ...extra,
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
    assert.match(r.stderr, /v1 099（typeId 99）ですが、登録簿は typeId 4/);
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
