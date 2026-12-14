// 盤面用カードの素材（絵・裏面・効果の面・所属のアイコン）のスプライトを作る（仕様書 023 §5。I-71）。
// 並びとセルの寸法は scripts/lib/sprite-layout.mjs の BOARD_*。ここは sharp で組むだけで、取り込みの検査は import-revised-faces.mjs が行う。
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import sharp from 'sharp';
import { BOARD_ART_CELL, BOARD_BACK, BOARD_SYMBOLS, boardCellIndex, boardSheetSize } from './sprite-layout.mjs';
import { serialize } from './svg-tree.mjs';

/** 絵の WebP の品質。細かい網点の絵なので、STANDARD 79 枚で 1.2〜1.5 MB になる低い値にする（縮小表示では差が見えない。1 ファイル 2 MB 以下の目安のため） */
export const ART_QUALITY = 12;
/** 裏面の WebP の品質 */
export const BACK_QUALITY = 74;
/** 効果の面の WebP の品質。ベクターの細い線と透明な縁なので、可逆にする（不可逆だと細い線のまわりと透明の境にすじが出た） */
export const PANEL_QUALITY = 'lossless';
/** 裏面の切り出し。756×1056 のうち、リングの中心（y≈540）を中心に高さ 907（= 756 × 1.2）を取る */
export const BACK_CROP = { left: 0, top: 86, width: 756, height: 907 };

/** @typedef {typeof import('./sprite-layout.mjs').BOARD_SHEETS[number]} BoardSheet */

/** セルの左上（px） */
function cellPos(/** @type {BoardSheet} */ sheet, /** @type {number} */ face) {
  const n = boardCellIndex(sheet, face);
  if (n === null) throw new Error(`${sheet.file} に face ${face} のセルがありません`);
  return { left: (n % sheet.cols) * sheet.cell.w, top: Math.floor(n / sheet.cols) * sheet.cell.h };
}

async function writeSheet(/** @type {BoardSheet} */ sheet, /** @type {any[]} */ composites, /** @type {string} */ outDir, /** @type {number | 'lossless'} */ quality) {
  const size = boardSheetSize(sheet);
  const dest = path.join(outDir, sheet.file);
  await mkdir(path.dirname(dest), { recursive: true });
  await sharp({ create: { width: size.w, height: size.h, channels: 4, background: { r: 0, g: 0, b: 0, alpha: 0 } } })
    .composite(composites)
    .webp(quality === 'lossless' ? { lossless: true, effort: 6 } : { quality, effort: 6, alphaQuality: 100, smartSubsample: true })
    .toFile(dest);
  return { file: sheet.file, w: size.w, h: size.h, cols: sheet.cols, rows: sheet.rows, first: sheet.first, count: sheet.count, cell: sheet.cell };
}

/**
 * 絵のシート。原画（3:2）を 420×280 に縮めて、face の順に並べる。
 * @param {BoardSheet} sheet
 * @param {Map<number, string>} files face index → 原画の PNG
 * @param {Set<number>} skip 空にする face（STANDARD の 27 = 裏面の番号）
 */
export async function buildArtSheet(sheet, files, skip, outDir, quality = ART_QUALITY) {
  const composites = [];
  for (let face = sheet.first; face < sheet.first + sheet.count; face++) {
    if (skip.has(face)) continue;
    const file = files.get(face);
    if (file === undefined) throw new Error(`face ${face} の原画がありません`);
    const meta = await sharp(file).metadata();
    // 3:2 に中央で合わせる（原画は 3:2 のはず。ずれていれば、はみ出す辺を切る）
    const want = BOARD_ART_CELL.w / BOARD_ART_CELL.h;
    const input = await sharp(file).removeAlpha().resize(BOARD_ART_CELL.w, BOARD_ART_CELL.h, { fit: 'cover', position: 'centre', kernel: 'lanczos3' }).raw().toBuffer({ resolveWithObject: true });
    if (Math.abs((meta.width ?? 1) / (meta.height ?? 1) - want) > 0.02) console.warn(`警告: 原画 ${path.basename(file)} の縦横比が 3:2 ではありません（${meta.width}x${meta.height}）。中央で切りました`);
    composites.push({ input: input.data, raw: { width: input.info.width, height: input.info.height, channels: 3 }, ...cellPos(sheet, face) });
  }
  return writeSheet(sheet, composites, outDir, quality);
}

/**
 * 効果の面のシート。
 * @param {BoardSheet} sheet
 * @param {Map<number, Buffer | null>} panels face index → 560×410 の PNG（効果の無いカードは null）。シートに入る face（boardCellIndex が非 null）だけ
 */
export async function buildPanelSheet(sheet, panels, outDir, quality = PANEL_QUALITY) {
  const composites = [];
  for (const [face, png] of panels) {
    if (png === null) continue;
    composites.push({ input: png, ...cellPos(sheet, face) });
  }
  return writeSheet(sheet, composites, outDir, quality);
}

/** 裏面を 1:1.2 に切って 440×528 にする */
export async function buildBack(file, outDir, quality = BACK_QUALITY) {
  const dest = path.join(outDir, BOARD_BACK.file);
  await mkdir(path.dirname(dest), { recursive: true });
  await sharp(file)
    .extract(BACK_CROP)
    .removeAlpha()
    .resize(BOARD_BACK.w, BOARD_BACK.h, { kernel: 'lanczos3' })
    .webp({ quality, effort: 6, smartSubsample: true })
    .toFile(dest);
  return { file: BOARD_BACK.file, w: BOARD_BACK.w, h: BOARD_BACK.h };
}

/** 所属の色（023 §A-2） */
export const SYMBOL_COLORS = {
  EARTH: '#3aa5f1', SOLAR_SYSTEM: '#ee5739', MILKY_WAY: '#efc02b', VIRGO_CLUSTER: '#1ec789', LANIAKEA: '#9777fb',
  UNKNOWN: '#7b7f92', AMULET: '#dedbd0', ABYSS: '#cd864b',
};

const hexToRgb = (/** @type {string} */ h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
const mix = (/** @type {string} */ a, /** @type {string} */ b, /** @type {number} */ t) => {
  const [r, g, bl] = hexToRgb(a).map((v, i) => Math.round(v * (1 - t) + hexToRgb(b)[i] * t));
  return `#${[r, g, bl].map((v) => v.toString(16).padStart(2, '0')).join('')}`;
};

const luminance = (/** @type {string} */ h) => {
  const [r, g, b] = hexToRgb(h).map((v) => v / 255);
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

/**
 * 所属のアイコン 1 つの SVG（112×112）。色のついた角の丸い四角の中に、明るい絵柄（面の所属のアイコンのベクター）。
 * @param {string} symbol BOARD_SYMBOLS.order の 1 つ
 * @param {any} icon 面の SVG の所属のアイコン（`<svg x y width height viewBox="0 0 48 48">`）
 */
export function symbolSvg(symbol, icon) {
  const cell = BOARD_SYMBOLS.cell;
  const color = /** @type {Record<string, string>} */ (SYMBOL_COLORS)[symbol];
  if (color === undefined) throw new Error(`未知の所属: ${symbol}`);
  const pad = 13;
  const node = { ...icon, attrs: { ...icon.attrs, x: String(pad), y: String(pad), width: String(cell - 2 * pad), height: String(cell - 2 * pad) } };
  // 地は所属の色（明るい色の所属は暗めに寄せて、白い絵柄が読めるようにする）、絵柄は白に近い色
  const light = luminance(color) > 0.35;
  const fill = mix(color, '#0c1326', light ? 0.5 : 0.18);
  const glyph = '#fffdf6';
  return `<svg xmlns="http://www.w3.org/2000/svg" width="${cell}" height="${cell}" viewBox="0 0 ${cell} ${cell}">`
    + `<rect x="1.5" y="1.5" width="${cell - 3}" height="${cell - 3}" rx="${Math.round(cell * 0.22)}" fill="${fill}" stroke="${color}" stroke-width="3"/>`
    + `<g color="${glyph}">${serialize(node)}</g></svg>`;
}

/**
 * 所属のアイコンのシート（112×112 を 8 列 × 1 行）。
 * @param {Map<string, Buffer>} pngs 所属 → 112×112 の PNG
 */
export async function buildSymbolSheet(pngs, outDir) {
  const { cell, cols, rows, order, file } = BOARD_SYMBOLS;
  const composites = order.map((name, i) => {
    const png = pngs.get(name);
    if (png === undefined) throw new Error(`所属のアイコンがありません: ${name}`);
    return { input: png, left: i * cell, top: 0 };
  });
  const dest = path.join(outDir, file);
  await mkdir(path.dirname(dest), { recursive: true });
  await sharp({ create: { width: cols * cell, height: rows * cell, channels: 4, background: { r: 0, g: 0, b: 0, alpha: 0 } } })
    .composite(composites)
    .webp({ lossless: true, effort: 6 })
    .toFile(dest);
  return { file, cell, cols, rows, order };
}

/**
 * 原画と面の絵の対応の検査: 面の PNG（文字なし）の絵の領域と、原画を小さくして比べる。自分の原画が一番近いこと。
 * @param {{ face: number, label: string, artFile: string, faceFile: string }[]} entries
 * @param {Map<string, string>} candidates 原画の全部（ファイル名 → パス。同じ組の中で一番近いものを探す）
 * @returns {Promise<string[]>} エラー
 */
export async function verifyArtMapping(entries, candidates) {
  // 面の PNG（756×1056）の絵の枠は x 196.8〜722.4・y 115.2〜465.6（SVG 単位 16.4,9.6 / 43.8×29.2 を 12 倍）。八角形の角・数字のバッジを避けて中央の 60% で比べる
  const box = { left: 197 + 105, top: 115 + 70, width: 316, height: 210 };
  const small = async (/** @type {sharp.Sharp} */ s) => s.removeAlpha().resize(40, 27, { fit: 'fill' }).greyscale().raw().toBuffer();
  /** @type {Map<string, Buffer>} */
  const arts = new Map();
  for (const [name, file] of candidates) {
    const meta = await sharp(file).metadata();
    const w = meta.width ?? 1;
    const h = meta.height ?? 1;
    // 面の絵の枠は原画の全面。その中央 60% で比べる
    arts.set(name, await small(sharp(file).extract({ left: Math.round(w * 0.2), top: Math.round(h * 0.2), width: Math.round(w * 0.6), height: Math.round(h * 0.6) })));
  }
  const diff = (/** @type {Buffer} */ a, /** @type {Buffer} */ b) => a.reduce((s, v, i) => s + Math.abs(v - b[i]), 0) / a.length;
  const errors = [];
  for (const e of entries) {
    const faceRegion = await small(sharp(e.faceFile).extract({ left: box.left, top: box.top, width: box.width, height: box.height }));
    const own = arts.get(path.basename(e.artFile));
    let best = null;
    for (const [name, buf] of arts) {
      const d = diff(buf, faceRegion);
      if (best === null || d < best.d) best = { name, d };
    }
    const ownDiff = own === undefined ? Infinity : diff(own, faceRegion);
    if (best === null || best.name !== path.basename(e.artFile)) errors.push(`${e.label}（face ${e.face}）: 原画 ${path.basename(e.artFile)} より ${best?.name} の方が面の絵に近い（差 ${ownDiff.toFixed(1)} 対 ${best?.d.toFixed(1)}）`);
    else if (ownDiff > 30) errors.push(`${e.label}（face ${e.face}）: 原画 ${path.basename(e.artFile)} と面の絵の差が大きい（${ownDiff.toFixed(1)}）`);
  }
  return errors;
}
