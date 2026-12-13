// スプライトと背景画像の生成（仕様書 009 第 4・5 節、013 第 7 節、019 §3）。
// 使い方: npm run build:sprites [-- --out <dir>] [--quality <n>] [--verify-determinism]
//   既定（revision なし）: 初版のアイコン（data/icons/*.svg → icons.webp）と背景（data/banner → background.webp）だけを作る。
//   カードのシート（cards_*.webp）と文中アイコン（icons_inline.webp）は、revision の画像が要るので
//   `npm run import:faces`（scripts/import-revised-faces.mjs。019 §2.2）が buildFaceSprites・buildInlineIcons で作り、リポジトリにコミットする（019 §2.3 の A1）。
// data/ は読み取りのみ。
import { createHash } from 'node:crypto';
import { mkdir, mkdtemp, readdir, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';
import {
  SHEET_PLAN, ABYSS_SHEET_PLAN, ABYSS_FACE_FIRST, ABYSS_FACE_COUNT, ICON_FILE, ICON_DENSITY, ICON_SHEET, FACE_COUNT,
  INLINE_ICON_CELL, INLINE_ICON_FILE, INLINE_ICON_SHEET,
  faceCell, abyssFaceCell, sheetSize, iconCells, inlineIconCells,
} from './lib/sprite-layout.mjs';
import { checkSprites } from './check-sprites.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const ICONS_DIR = path.join(ROOT, 'data/icons');
const BANNER_FILE = path.join(ROOT, 'data/banner/thumbnail_banner.png');
const BANNER_SIZE = { w: 3930, h: 1134 };
// 右端の宇宙の部分（箱・カード・ロゴを含まない。x≈2750〜2790 にカードの角があるので右から切る）
const BACKGROUND_CROP = { left: 2850, top: 0, width: 1080, height: 1134 };
const BACKGROUND_BLUR = 10; // シグマ
const BACKGROUND_BRIGHTNESS = 0.55;
const BACKGROUND_SATURATION = 0.85;
const BACKGROUND_QUALITY = 70;
export const BACKGROUND_FILE = 'background.webp';
export const DEFAULT_QUALITY = 80;

function parseArgs(argv) {
  const opts = {
    out: path.join(ROOT, 'src/img'),
    quality: DEFAULT_QUALITY,
    verifyDeterminism: false,
  };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a === '--out') opts.out = path.resolve(argv[++i]);
    else if (a === '--quality') opts.quality = Number(argv[++i]);
    else if (a === '--verify-determinism') opts.verifyDeterminism = true;
    else throw new Error(`不明なオプション: ${a}`);
  }
  if (!Number.isInteger(opts.quality) || opts.quality < 1 || opts.quality > 100) {
    throw new Error('--quality は 1〜100 の整数で指定してください');
  }
  return opts;
}

// ---- 入力の検査 ----
async function readIconInputs() {
  const cells = iconCells();
  const inputs = new Map();
  for (const [name, info] of Object.entries(cells)) {
    const file = path.join(ICONS_DIR, `${info.src}.svg`);
    let svg;
    try {
      svg = await readFile(file, 'utf8');
    } catch {
      throw new Error(`アイコンの原本がありません: data/icons/${info.src}.svg（${name}）`);
    }
    if (!/viewBox\s*=/.test(svg)) throw new Error(`${info.src}.svg に viewBox がありません`);
    for (const bad of [/<script/i, /<image/i, /<text/i, /(?:href|src)\s*=\s*["'](?!#)/i, /url\(\s*["']?(?!#)/i]) {
      if (bad.test(svg)) throw new Error(`${info.src}.svg に使用できない要素・外部参照があります: ${bad}`);
    }
    inputs.set(name, file);
  }
  return inputs;
}

// ---- 生成 ----

/**
 * カードのシートを作る（019 §3.4）。
 * @param {Map<number, string>} faceFiles face index → 入力の PNG（756×1056）。0〜FACE_COUNT-1 の全部が要る
 * @param {string} outDir
 * @param {number} quality
 * @returns {Promise<Record<string, any>>} マニフェストの tiers
 */
export async function buildFaceSprites(faceFiles, outDir, quality) {
  for (let i = 0; i < FACE_COUNT; i++) {
    if (!faceFiles.has(i)) throw new Error(`face index ${i} の入力がありません`);
  }
  return buildSheets(SHEET_PLAN, faceCell, faceFiles, outDir, quality);
}

/**
 * ABYSS のシートを作る（022 §3-2。`outDir/abyss/` に 4 枚。STANDARD のシートには触らない）。
 * @param {Map<number, string>} faceFiles face index（80〜135）→ 入力の PNG（756×1056）
 * @param {string} outDir
 * @param {number} quality
 */
export async function buildAbyssSprites(faceFiles, outDir, quality) {
  for (let i = ABYSS_FACE_FIRST; i < ABYSS_FACE_FIRST + ABYSS_FACE_COUNT; i++) {
    if (!faceFiles.has(i)) throw new Error(`face index ${i} の入力がありません`);
  }
  return buildSheets(ABYSS_SHEET_PLAN, abyssFaceCell, faceFiles, outDir, quality);
}

/**
 * @param {Record<string, any>} plan SHEET_PLAN か ABYSS_SHEET_PLAN
 * @param {(face: number, tier: 'base'|'zoom') => { col: number, row: number }} cellOf
 * @param {Map<number, string>} faceFiles
 * @param {string} outDir
 * @param {number} quality
 * @returns {Promise<Record<string, any>>}
 */
async function buildSheets(plan, cellOf, faceFiles, outDir, quality) {
  /** @type {Record<string, any>} */
  const manifestTiers = {};
  for (const [tierName, tier] of Object.entries(plan)) {
    const { w: cw, h: ch } = tier.cell;
    manifestTiers[tierName] = { cell: { w: cw, h: ch }, sheets: {} };
    for (const sheet of tier.sheets) {
      const size = sheetSize(/** @type {'base'|'zoom'} */ (tierName), sheet);
      const composites = [];
      for (let face = sheet.first; face < sheet.first + sheet.count; face++) {
        // 1 枚ずつ縮小して raw バッファにする（メモリを抑える）
        const { data, info } = await sharp(faceFiles.get(face))
          .resize(cw, ch, { fit: 'fill', kernel: 'lanczos3' })
          .ensureAlpha()
          .raw()
          .toBuffer({ resolveWithObject: true });
        const pos = cellOf(face, /** @type {'base'|'zoom'} */ (tierName));
        composites.push({
          input: data,
          raw: { width: info.width, height: info.height, channels: 4 },
          left: pos.col * cw,
          top: pos.row * ch,
        });
      }
      const dest = path.join(outDir, sheet.file);
      await mkdir(path.dirname(dest), { recursive: true });
      await sharp({
        create: { width: size.w, height: size.h, channels: 4, background: { r: 0, g: 0, b: 0, alpha: 0 } },
      })
        .composite(composites)
        .webp({ quality, effort: 6, alphaQuality: 100, smartSubsample: true })
        .toFile(dest);
      manifestTiers[tierName].sheets[sheet.name] = {
        file: sheet.file, w: size.w, h: size.h, cols: sheet.cols, rows: sheet.rows, first: sheet.first, count: sheet.count,
      };
    }
  }
  return manifestTiers;
}

/**
 * 文中アイコンのシートを作る（019 §3.7。セル 64×64、8 列×5 行、可逆の WebP）。
 * @param {Map<string, string>} svgFiles 名前 → SVG のファイル（viewBox 0 0 100 100）
 * @param {string} outDir
 */
export async function buildInlineIcons(svgFiles, outDir) {
  const cells = inlineIconCells();
  const composites = [];
  for (const [name, cell] of Object.entries(cells)) {
    const file = svgFiles.get(name);
    if (file === undefined) throw new Error(`文中アイコンの入力がありません: ${name}`);
    // 400 px で描いてから 64 px に縮める（細い線を保つ）
    const { data, info } = await sharp(file, { density: 288 })
      .resize(INLINE_ICON_CELL, INLINE_ICON_CELL, { fit: 'contain', background: { r: 0, g: 0, b: 0, alpha: 0 }, kernel: 'lanczos3' })
      .ensureAlpha()
      .raw()
      .toBuffer({ resolveWithObject: true });
    composites.push({ input: data, raw: { width: info.width, height: info.height, channels: 4 }, left: cell.x, top: cell.y });
  }
  await mkdir(outDir, { recursive: true });
  await sharp({
    create: { width: INLINE_ICON_SHEET.w, height: INLINE_ICON_SHEET.h, channels: 4, background: { r: 0, g: 0, b: 0, alpha: 0 } },
  })
    .composite(composites)
    .webp({ lossless: true, effort: 6 })
    .toFile(path.join(outDir, INLINE_ICON_FILE));
}

async function buildIcons(inputs, outDir) {
  const cells = iconCells();
  const composites = [];
  const items = {};
  for (const [name, cell] of Object.entries(cells)) {
    const { data, info } = await sharp(inputs.get(name), { density: ICON_DENSITY })
      .ensureAlpha()
      .raw()
      .toBuffer({ resolveWithObject: true });
    if (info.width > cell.w || info.height > cell.h) {
      throw new Error(`アイコン ${name} の出力 ${info.width}x${info.height} がセル ${cell.w}x${cell.h} に収まりません`);
    }
    const left = cell.x + Math.floor((cell.w - info.width) / 2);
    const top = cell.y + Math.floor((cell.h - info.height) / 2);
    composites.push({ input: data, raw: { width: info.width, height: info.height, channels: 4 }, left, top });
    items[name] = {
      cell: { x: cell.x, y: cell.y, w: cell.w, h: cell.h },
      image: { x: left, y: top, w: info.width, h: info.height },
    };
  }
  await mkdir(outDir, { recursive: true });
  await sharp({
    create: { width: ICON_SHEET.w, height: ICON_SHEET.h, channels: 4, background: { r: 0, g: 0, b: 0, alpha: 0 } },
  })
    .composite(composites)
    .webp({ lossless: true, effort: 6 })
    .toFile(path.join(outDir, ICON_FILE));
  return { file: ICON_FILE, w: ICON_SHEET.w, h: ICON_SHEET.h, items };
}

// 背景画像: バナーの宇宙の部分をぼかして暗くする（013 §7.1 案 A）。拡大はしない。
async function buildBackground(outDir) {
  const meta = await sharp(BANNER_FILE).metadata();
  if (meta.width !== BANNER_SIZE.w || meta.height !== BANNER_SIZE.h) {
    throw new Error(`data/banner/thumbnail_banner.png の寸法が想定外です: ${meta.width}x${meta.height}（想定 ${BANNER_SIZE.w}x${BANNER_SIZE.h}）`);
  }
  await mkdir(outDir, { recursive: true });
  await sharp(BANNER_FILE)
    .extract(BACKGROUND_CROP)
    .removeAlpha()
    .blur(BACKGROUND_BLUR)
    .modulate({ brightness: BACKGROUND_BRIGHTNESS, saturation: BACKGROUND_SATURATION })
    .webp({ quality: BACKGROUND_QUALITY, effort: 6 })
    .toFile(path.join(outDir, BACKGROUND_FILE));
}

/** revision なしで作れるもの（初版のアイコンと背景）を作る */
export async function buildAll({ out }) {
  const iconInputs = await readIconInputs();
  await buildIcons(iconInputs, out);
  await buildBackground(out);
}

async function hashTree(dir) {
  const result = new Map();
  async function walk(d) {
    for (const e of (await readdir(d, { withFileTypes: true })).sort((a, b) => (a.name < b.name ? -1 : 1))) {
      const p = path.join(d, e.name);
      if (e.isDirectory()) await walk(p);
      else result.set(path.relative(dir, p), createHash('sha256').update(await readFile(p)).digest('hex'));
    }
  }
  await walk(dir);
  return result;
}

async function main() {
  const opts = parseArgs(process.argv.slice(2));
  const t0 = Date.now();
  await buildAll(opts);
  console.log(`build-sprites: ${ICON_FILE}・${BACKGROUND_FILE} を生成（${((Date.now() - t0) / 1000).toFixed(1)} 秒）→ ${path.relative(ROOT, opts.out)}`);
  console.log('build-sprites: カードのシートは npm run import:faces で作る（revision が要る。コミット済みのものを使う）');
  const ok = await checkSprites({ out: opts.out });
  if (!ok) process.exit(1);

  if (opts.verifyDeterminism) {
    const tmp = await mkdtemp(path.join(tmpdir(), 'mj-sprites-'));
    try {
      await buildAll({ out: tmp });
      const a = await hashTree(opts.out);
      const b = await hashTree(tmp);
      const bad = [...b].filter(([k, h]) => a.get(k) !== h).map(([k]) => k);
      if (bad.length) {
        console.error(`build-sprites: 決定性の検査に失敗（2 回の出力が一致しません）: ${bad.join(', ')}`);
        process.exit(1);
      }
      console.log(`build-sprites: 決定性 OK（${b.size} ファイルが 2 回の生成で一致）`);
    } finally {
      await rm(tmp, { recursive: true, force: true });
    }
  }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  main().catch((e) => {
    console.error(`build-sprites: ${e.message}`);
    process.exit(1);
  });
}
