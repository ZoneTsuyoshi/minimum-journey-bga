// スプライト生成物・背景画像の検査（仕様書 009 第 5.4 節、013 第 7 節、019 §3.6）。生成はしない。
// 使い方: npm run check:sprites [-- --out <dir>] [--manifest <path>]
//
// コミットされたスプライト（src/img/*.webp）と scripts/data/ の生成物だけで通る（revision が無い CI でも動く）。
// revision の画像が要る検査（文字が残っていないこと・寸法・ID の対応）は import-revised-faces.mjs が取り込みの時に行う。
import { readFileSync } from 'node:fs';
import { readdir, readFile, stat } from 'node:fs/promises';
import path from 'node:path';
import vm from 'node:vm';
import { isDeepStrictEqual } from 'node:util';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';
import {
  SHEET_PLAN, ABYSS_SHEET_PLAN, ABYSS_FACE_COUNT, ABYSS_FACE_FIRST, ABYSS_FACE_RANGES, FACE_COUNT, FACE_BACK, FACE_RANGES, ICON_FILE, ICON_SHEET, INLINE_ICON_FILE, INLINE_ICON_SHEET,
  INLINE_ICON_NAMES, INLINE_ICON_COLS, INLINE_ICON_ROWS, INLINE_ICON_CELL, CELLS,
  faceCell, abyssFaceCell, sheetSize, inlineIconCells, FACE_DESIGN,
  BOARD_SHEETS, BOARD_BACK, BOARD_SYMBOLS, BOARD_PANEL_ORIGIN, BOARD_FACE, BOARD_PANEL_EXTRA_CELLS, boardSheetSize, boardCell, boardCellIndex,
} from './lib/sprite-layout.mjs';
import { checkFonts } from './subset-fonts.mjs';
import { CSS_FILE, extractIconCss, generateIconCss } from './gen-icon-css.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
export const DEFAULT_MANIFEST = path.join(ROOT, 'scripts/data/sprite-manifest.json');
const SOURCE_JSON = path.join(ROOT, 'scripts/data/revised-source.json');
const FACE_CELLS_PHP = path.join(ROOT, 'src/modules/php/Material/FaceCells.php');
const CARD_INFO_ABYSS = path.join(ROOT, 'scripts/preview/fixtures/card-info-abyss.json');
const GAME_JS = path.join(ROOT, 'src/modules/js/Game.js');
const MAX_FILE_BYTES = 2_000_000; // 1 ファイル 2 MB（自分たちで決めた基準。004 §2.9。GameArt の目安は 2 MB）
const MAX_TOTAL_BYTES = 15_000_000; // 総量 15 MB（009 §1.1 の Checklist）
const WARN_TOTAL_BYTES = 14_000_000; // 目標 14 MB（5A は 10 MB。ABYSS のシート約 4.6 MB を足した後は 14 MB。022 §3-3・019 §3.5）
const MAX_DIM = 4096; // GameArt: モバイルで動かなくなる
const BACKGROUND_FILE = 'background.webp';
const BOARD_FILES = [...BOARD_SHEETS.map((sh) => sh.file), BOARD_BACK.file, BOARD_SYMBOLS.file];
const WARN_BACKGROUND_BYTES = 300_000; // 背景は毎回読み込むので 300 KB 以下が目安
const BACKGROUND_DIM = { w: 2560, h: 1440 }; // 描き起こした星空（scripts/lib/background.mjs。023 §7）
const WARN_FILE_COUNT = 12; // GameArt の「12 個」の目安（019 §3.5）
const ALLOWED_SUBDIRS = ['abyss']; // 019 §3.8・022 §3-3: ABYSS のシートの置き場（サブフォルダは BGA が先読みしない）
/** カードのシートの全部（STANDARD は img/ 直下、ABYSS は img/abyss/）。[解像度, シート] */
const ALL_PLANS = [['standard', SHEET_PLAN], ['abyss', ABYSS_SHEET_PLAN]];
const NAME_RE = /^[A-Za-z0-9_]+\.webp$/;
const IMAGE_EXT_RE = /\.(webp|png|jpe?g|gif|svg)$/i;

async function listFiles(dir, base = dir) {
  const out = [];
  let entries;
  try {
    entries = await readdir(dir, { withFileTypes: true });
  } catch {
    return out;
  }
  for (const e of entries) {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) out.push(...(await listFiles(p, base)));
    else out.push(path.relative(base, p).split(path.sep).join('/'));
  }
  return out.sort();
}

/** Game.js の `const <name> = <式>;` の式を評価して返す（式は定数の連なりだけ）。無ければ null */
function readJsConst(source, name) {
  const m = new RegExp(`^const ${name} = ([\\s\\S]*?);(?:[ \\t]*//[^\\n]*)?\\n`, 'm').exec(source);
  if (m === null) return null;
  return JSON.parse(JSON.stringify(vm.runInNewContext(`(${m[1]})`))); // 別の realm のオブジェクトを、比較できる普通のオブジェクトにする
}

/** セルの中の格子点（5×5）の不透明度。used の不透明度が 0 でないことと、未使用セルが透明なことの検査に使う */
function cellOpaque(raw, info, col, row, cw, ch) {
  const stride = info.width * info.channels;
  let opaque = 0;
  for (let gy = 1; gy <= 5; gy++) {
    for (let gx = 1; gx <= 5; gx++) {
      const x = col * cw + Math.floor((cw * gx) / 6);
      const y = row * ch + Math.floor((ch * gy) / 6);
      if (raw[y * stride + x * info.channels + 3] > 0) opaque++;
    }
  }
  return opaque;
}

/** `private const <name> = [ <typeId> => [[...], ...], ... ]` を、typeId → 語の配列にする */
function readWordsTable(/** @type {string} */ php, /** @type {string} */ name) {
  const block = new RegExp(`private const ${name} = \\[\\n([\\s\\S]*?)\\n    \\];`).exec(php)?.[1] ?? '';
  /** @type {Map<number, { text: string, row: number, x: number, y: number, size: number }[]>} */
  const out = new Map();
  for (const line of block.split('\n')) {
    const m = /^ {8}(\d+) => \[(.*)\],$/.exec(line);
    if (m === null) continue;
    out.set(Number(m[1]), [...m[2].matchAll(/\['text' => '([^']*)', 'row' => (\d+), 'x' => ([\d.]+), 'y' => ([\d.]+), 'size' => ([\d.]+)\]/g)].map((x) => ({ text: x[1], row: Number(x[2]), x: Number(x[3]), y: Number(x[4]), size: Number(x[5]) })));
  }
  return out;
}

/** FaceCells.php の BOARD_WORDS（盤面用の語。023 §5）が、WORDS（印刷の面の語）と同じ語・段で、効果の面の中に収まること */
function checkBoardWords(/** @type {string} */ php, /** @type {string[]} */ errors) {
  const words = readWordsTable(php, 'WORDS');
  const board = readWordsTable(php, 'BOARD_WORDS');
  if (!/private const BOARD_WORDS = \[/.test(php)) {
    errors.push('FaceCells.php に BOARD_WORDS がありません（import:faces で作り直してください）');
    return;
  }
  const keys = (/** @type {Map<number, any>} */ m) => [...m.keys()].sort((a, b) => a - b).join(',');
  if (keys(words) !== keys(board)) errors.push(`FaceCells.php の BOARD_WORDS の typeId（${keys(board)}）が WORDS（${keys(words)}）と違います`);
  const o = BOARD_PANEL_ORIGIN;
  for (const [typeId, ws] of board) {
    const want = words.get(typeId) ?? [];
    if (JSON.stringify(ws.map((w) => [w.text, w.row])) !== JSON.stringify(want.map((w) => [w.text, w.row]))) errors.push(`FaceCells.php の BOARD_WORDS の typeId ${typeId} の語・段が WORDS と違います`);
    for (const w of ws) {
      // 字の中心が効果の面（左上 109,269。280×205）の中、字の大きさが正で面の高さ未満
      if (!(w.x > o.x && w.x < o.x + 280 && w.y > o.y && w.y < o.y + 205)) errors.push(`FaceCells.php の BOARD_WORDS の typeId ${typeId} の語 ${w.text} の位置（${w.x}, ${w.y}）が効果の面の外です`);
      if (!(w.size > 0 && w.size < 100)) errors.push(`FaceCells.php の BOARD_WORDS の typeId ${typeId} の語 ${w.text} の大きさ ${w.size} が不正です`);
      if (w.x + w.size * 1.2 > BOARD_FACE.w) errors.push(`FaceCells.php の BOARD_WORDS の typeId ${typeId} の語 ${w.text} が面の右端に近すぎます`);
    }
  }
}

/** マニフェストの board（023 §5）が、sprite-layout の BOARD_SHEETS などと一致すること */
function checkBoardManifest(/** @type {any} */ m, /** @type {string[]} */ errors) {
  const mb = m.board;
  if (!mb) {
    errors.push('manifest.board がありません');
    return;
  }
  for (const set of ['standard', 'abyss']) {
    const mset = mb[set];
    if (!mset) {
      errors.push(`manifest.board.${set} がありません`);
      continue;
    }
    for (const sheet of BOARD_SHEETS.filter((x) => x.set === set)) {
      const ms = mset.sheets?.[sheet.name];
      const size = boardSheetSize(sheet);
      if (!ms || ms.file !== sheet.file || ms.cols !== sheet.cols || ms.rows !== sheet.rows || ms.first !== sheet.first || ms.count !== sheet.count || ms.w !== size.w || ms.h !== size.h
        || ms.cell?.w !== sheet.cell.w || ms.cell?.h !== sheet.cell.h) {
        errors.push(`manifest.board.${set}.sheets.${sheet.name} が規則（sprite-layout の BOARD_SHEETS）と違います`);
      }
    }
    const panel = BOARD_SHEETS.find((x) => x.set === set && x.kind === 'panel');
    const empty = mset.panelEmpty;
    if (!Array.isArray(empty) || empty.some((/** @type {any} */ f) => !Number.isInteger(f) || boardCellIndex(panel, f) === null)) errors.push(`manifest.board.${set}.panelEmpty が不正です（効果の面の無い face の一覧）`);
  }
  if (mb.standard) {
    if (mb.standard.back?.file !== BOARD_BACK.file || mb.standard.back?.w !== BOARD_BACK.w || mb.standard.back?.h !== BOARD_BACK.h) errors.push('manifest.board.standard.back が規則と違います');
    const sy = mb.standard.symbols;
    if (sy?.file !== BOARD_SYMBOLS.file || sy?.cell !== BOARD_SYMBOLS.cell || sy?.cols !== BOARD_SYMBOLS.cols || sy?.rows !== BOARD_SYMBOLS.rows || JSON.stringify(sy?.order) !== JSON.stringify(BOARD_SYMBOLS.order)) errors.push('manifest.board.standard.symbols が規則と違います');
  }
  // 効果のあるカード（cardInfo の effects が 1 つ以上）は、全部、効果の面のシートにセルがあり、空の一覧に入っていない。効果の無いカードは空の一覧に入っている（範囲にあれば）
  try {
    const info = JSON.parse(readFileSync(CARD_INFO_ABYSS, 'utf8'));
    for (const c of Object.values(info)) {
      const card = /** @type {any} */ (c);
      const set = card.cardNo >= 1000 ? 'abyss' : 'standard';
      const panel = BOARD_SHEETS.find((x) => x.set === set && x.kind === 'panel');
      for (const face of [card.face]) {
        const n = boardCellIndex(panel, face);
        const empty = (mb[set]?.panelEmpty ?? []).includes(face);
        if (card.effects.length > 0 && (n === null || empty)) errors.push(`効果のあるカード ${card.printedId}（face ${face}）が効果の面のシートに入っていません`);
        if (card.effects.length === 0 && n !== null && !empty) errors.push(`効果の無いカード ${card.printedId}（face ${face}）が panelEmpty にありません`);
      }
    }
  } catch (e) {
    errors.push(`cardInfo の fixture を読めません: ${/** @type {Error} */ (e).message}`);
  }
  // boardCell が全 face を引ける
  for (let face = 0; face < FACE_COUNT + ABYSS_FACE_COUNT; face++) {
    if (face === FACE_BACK || (face >= FACE_COUNT && face < ABYSS_FACE_FIRST)) continue;
    try {
      boardCell('art', face);
    } catch (e) {
      errors.push(`boardCell('art', ${face}): ${/** @type {Error} */ (e).message}`);
    }
  }
}

/** 盤面用のシート（絵・効果の面・裏面・所属のアイコン）の実寸と、セルの中身（使うセルは不透明な画素がある。使わないセル・効果の無いカードのセルは透明） */
async function checkBoardSheets({ out, dims, errors, warnings }) {
  /** @type {Record<string, Set<number>>} */
  let panelEmpty;
  try {
    const mb = JSON.parse(await readFile(DEFAULT_MANIFEST_PATH.value, 'utf8')).board;
    panelEmpty = { standard: new Set(mb?.standard?.panelEmpty ?? []), abyss: new Set(mb?.abyss?.panelEmpty ?? []) };
  } catch {
    panelEmpty = { standard: new Set(), abyss: new Set() }; // マニフェストの不備は別に報告される
  }
  const opaqueIn = (data, info, cw, ch, col, row) => {
    let n = 0;
    const stride = info.width * info.channels;
    for (let y = row * ch; y < (row + 1) * ch; y += 4) {
      for (let x = col * cw; x < (col + 1) * cw; x += 4) if (data[y * stride + x * info.channels + 3] > 0) n++;
    }
    return n;
  };
  for (const sheet of BOARD_SHEETS) {
    const d = dims.get(sheet.file);
    if (d === undefined) continue;
    const size = boardSheetSize(sheet);
    if (d.w !== size.w || d.h !== size.h) {
      errors.push(`${sheet.file}: 実寸 ${d.w}x${d.h} が規則 ${size.w}x${size.h} と一致しません`);
      continue;
    }
    const { data, info } = await sharp(path.join(out, sheet.file)).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
    // セルの番号 → face（効果の面の STANDARD は、お守りの例外のセルがある）
    /** @type {Map<number, number>} */
    const faceOfCell = new Map();
    for (let face = 0; face < 200; face++) {
      const n = boardCellIndex(sheet, face);
      if (n !== null && !(sheet.kind === 'art' && sheet.set === 'standard' && face === FACE_BACK)) faceOfCell.set(n, face);
    }
    for (let n = 0; n < sheet.cols * sheet.rows; n++) {
      const col = n % sheet.cols;
      const row = Math.floor(n / sheet.cols);
      const face = faceOfCell.get(n);
      const opaque = opaqueIn(data, info, sheet.cell.w, sheet.cell.h, col, row);
      const used = face !== undefined && !(sheet.kind === 'panel' && panelEmpty[sheet.set].has(face));
      if (used && opaque < 50) errors.push(`${sheet.file}: face ${face}（${col},${row}）のセルがほぼ空です`);
      if (!used && opaque > 0) errors.push(`${sheet.file}: セル ${n}（${col},${row}）は空のはず（${face === undefined ? '使わないセル' : `face ${face} は効果の無いカード`}）ですが、不透明な画素があります`);
      if (used && sheet.kind === 'art' && opaque < (sheet.cell.w / 4) * (sheet.cell.h / 4) * 0.99) errors.push(`${sheet.file}: face ${face} の絵のセルに透明な所があります`);
    }
  }
  const back = dims.get(BOARD_BACK.file);
  if (back && (back.w !== BOARD_BACK.w || back.h !== BOARD_BACK.h)) errors.push(`${BOARD_BACK.file}: 実寸 ${back.w}x${back.h} が規則 ${BOARD_BACK.w}x${BOARD_BACK.h} と一致しません`);
  const sym = dims.get(BOARD_SYMBOLS.file);
  if (sym) {
    const w = BOARD_SYMBOLS.cols * BOARD_SYMBOLS.cell;
    const h = BOARD_SYMBOLS.rows * BOARD_SYMBOLS.cell;
    if (sym.w !== w || sym.h !== h) errors.push(`${BOARD_SYMBOLS.file}: 実寸 ${sym.w}x${sym.h} が規則 ${w}x${h} と一致しません`);
    else {
      const { data, info } = await sharp(path.join(out, BOARD_SYMBOLS.file)).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
      BOARD_SYMBOLS.order.forEach((name, i) => {
        if (opaqueIn(data, info, BOARD_SYMBOLS.cell, BOARD_SYMBOLS.cell, i, 0) < 100) errors.push(`${BOARD_SYMBOLS.file}: ${name} のセルがほぼ空です`);
      });
    }
  }
  void warnings;
}

const DEFAULT_MANIFEST_PATH = { value: DEFAULT_MANIFEST };

export async function checkSprites({ out, manifest = DEFAULT_MANIFEST } = { out: path.join(ROOT, 'src/img') }) {
  const errors = [];
  const warnings = [];
  const rows = [];

  // 期待するファイル（カードのシート 6 枚 + ABYSS の 4 枚、icons.webp、icons_inline.webp、background.webp）
  const expected = [];
  for (const [, plan] of ALL_PLANS) for (const t of Object.values(plan)) for (const s of t.sheets) expected.push(s.file);
  expected.push(ICON_FILE, INLINE_ICON_FILE, BACKGROUND_FILE, ...BOARD_FILES);

  let m = null;
  try {
    m = JSON.parse(await readFile(manifest, 'utf8'));
  } catch (e) {
    errors.push(`マニフェストを読めません: ${path.relative(ROOT, manifest)}（${e.message}）`);
  }

  // ファイルの存在・余計な画像・ファイル名
  const present = await listFiles(out);
  for (const f of expected) if (!present.includes(f)) errors.push(`ファイルがありません: ${f}`);
  const generatedLike = (f) => /(^|\/)cards?_[^/]*\.webp$/.test(f) || f === ICON_FILE || f === INLINE_ICON_FILE || f === BACKGROUND_FILE;
  for (const f of present) {
    if (expected.includes(f) || !IMAGE_EXT_RE.test(f)) continue;
    if (generatedLike(f)) errors.push(`余計な生成物があります: ${f}`);
    else warnings.push(`想定外の画像があります（手書き画像なら問題なし）: ${f}`);
  }
  for (const f of present) {
    if (!IMAGE_EXT_RE.test(f)) continue;
    const ok = (!f.includes('/') || /^abyss\/[^/]+$/.test(f)) && NAME_RE.test(f.replace(/^abyss\//, ''));
    if (!ok && generatedLike(f)) errors.push(`ファイル名が規則に合いません: ${f}`);
  }

  // 容量・寸法
  let total = 0;
  for (const f of present) {
    if (!IMAGE_EXT_RE.test(f)) continue;
    const size = (await stat(path.join(out, f))).size;
    total += size;
    let w = null;
    let h = null;
    try {
      const meta = await sharp(path.join(out, f)).metadata();
      w = meta.width;
      h = meta.height;
    } catch (e) {
      errors.push(`画像を読めません: ${f}（${e.message}）`);
    }
    if (size > MAX_FILE_BYTES) errors.push(`${f}: ${size} バイトが 1 ファイルの上限 ${MAX_FILE_BYTES} を超えています`);
    if (w > MAX_DIM || h > MAX_DIM) errors.push(`${f}: ${w}x${h} が ${MAX_DIM}px を超えています`);
    if (f === BACKGROUND_FILE && size > WARN_BACKGROUND_BYTES) warnings.push(`${f}: ${size} バイトが目安 ${WARN_BACKGROUND_BYTES} を超えています`);
    if (f === BACKGROUND_FILE && (w !== BACKGROUND_DIM.w || h !== BACKGROUND_DIM.h)) errors.push(`${f}: ${w}x${h} が想定 ${BACKGROUND_DIM.w}x${BACKGROUND_DIM.h} と違います`);
    rows.push({ f, w, h, size });
  }
  if (total > MAX_TOTAL_BYTES) errors.push(`総量 ${total} バイトが上限 ${MAX_TOTAL_BYTES} を超えています`);
  else if (total > WARN_TOTAL_BYTES) warnings.push(`総量 ${total} バイトが目標 ${WARN_TOTAL_BYTES} を超えています`);
  // サブディレクトリは abyss/ だけ許す（019 §3.8）。ファイル数は GameArt の目安（直下のファイルだけ数える）
  for (const f of present) {
    if (f.includes('/') && !ALLOWED_SUBDIRS.includes(f.split('/')[0])) errors.push(`img/ にサブディレクトリは使えません（abyss/ だけ可）: ${f}`);
  }
  const topLevel = present.filter((f) => !f.includes('/') && IMAGE_EXT_RE.test(f));
  if (topLevel.length > WARN_FILE_COUNT) warnings.push(`img/ 直下に ${topLevel.length} 個のファイルがあります（GameArt の目安は ${WARN_FILE_COUNT} 個）`);

  const dims = new Map(rows.map((r) => [r.f, r]));

  // シートの実寸と、各セルが空でないこと（used は不透明、未使用は透明）
  for (const [tierName, tier] of ALL_PLANS.flatMap(([, plan]) => Object.entries(plan))) {
    for (const sheet of tier.sheets) {
      const size = sheetSize(tierName, sheet);
      const d = dims.get(sheet.file);
      if (d === undefined) continue;
      if (d.w !== size.w || d.h !== size.h) {
        errors.push(`${sheet.file}: 実寸 ${d.w}x${d.h} が規則 ${size.w}x${size.h} と一致しません`);
        continue;
      }
      const { data, info } = await sharp(path.join(out, sheet.file)).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
      for (let n = 0; n < sheet.cols * sheet.rows; n++) {
        const col = n % sheet.cols;
        const row = Math.floor(n / sheet.cols);
        const opaque = cellOpaque(data, info, col, row, tier.cell.w, tier.cell.h);
        if (n < sheet.count && opaque < 20) errors.push(`${sheet.file}: face ${sheet.first + n}（${col},${row}）のセルがほぼ空です`);
        if (n >= sheet.count && opaque > 0) errors.push(`${sheet.file}: 未使用のセル（${col},${row}）が透明ではありません`);
      }
    }
  }
  DEFAULT_MANIFEST_PATH.value = manifest;
  await checkBoardSheets({ out, dims, errors, warnings });
  const iconDim = dims.get(ICON_FILE);
  if (iconDim && (iconDim.w !== ICON_SHEET.w || iconDim.h !== ICON_SHEET.h)) errors.push(`${ICON_FILE}: 実寸 ${iconDim.w}x${iconDim.h} が規則 ${ICON_SHEET.w}x${ICON_SHEET.h} と一致しません`);
  const inlineDim = dims.get(INLINE_ICON_FILE);
  if (inlineDim && (inlineDim.w !== INLINE_ICON_SHEET.w || inlineDim.h !== INLINE_ICON_SHEET.h)) {
    errors.push(`${INLINE_ICON_FILE}: 実寸 ${inlineDim.w}x${inlineDim.h} が規則 ${INLINE_ICON_SHEET.w}x${INLINE_ICON_SHEET.h} と一致しません`);
  }
  if (inlineDim) {
    const { data, info } = await sharp(path.join(out, INLINE_ICON_FILE)).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
    const cells = inlineIconCells();
    for (const [name, c] of Object.entries(cells)) {
      if (cellOpaque(data, info, c.col, c.row, INLINE_ICON_CELL, INLINE_ICON_CELL) < 3) errors.push(`${INLINE_ICON_FILE}: ${name} のセルがほぼ空です`);
    }
    for (let n = INLINE_ICON_NAMES.length; n < INLINE_ICON_COLS * INLINE_ICON_ROWS; n++) {
      if (cellOpaque(data, info, n % INLINE_ICON_COLS, Math.floor(n / INLINE_ICON_COLS), INLINE_ICON_CELL, INLINE_ICON_CELL) > 0) errors.push(`${INLINE_ICON_FILE}: 未使用のセル ${n} が透明ではありません`);
    }
  }

  // 規則そのものの整合（面の数・重複・範囲）
  const seen = new Set();
  for (let face = 0; face < FACE_COUNT; face++) {
    for (const tierName of Object.keys(SHEET_PLAN)) {
      const pos = faceCell(face, tierName);
      const sheet = SHEET_PLAN[tierName].sheets.find((s) => s.name === pos.sheet);
      if (!sheet || pos.col < 0 || pos.col >= sheet.cols || pos.row < 0 || pos.row >= sheet.rows) errors.push(`face ${face}（${tierName}）がシートの範囲外です`);
      const id = `${tierName}/${pos.sheet}/${pos.col}/${pos.row}`;
      if (seen.has(id)) errors.push(`セルが重複しています: ${id}（face ${face}）`);
      seen.add(id);
    }
  }
  for (let face = ABYSS_FACE_FIRST; face < ABYSS_FACE_FIRST + ABYSS_FACE_COUNT; face++) {
    for (const tierName of Object.keys(ABYSS_SHEET_PLAN)) {
      const pos = abyssFaceCell(face, tierName);
      const sheet = ABYSS_SHEET_PLAN[tierName].sheets.find((s) => s.name === pos.sheet);
      if (!sheet || pos.col < 0 || pos.col >= sheet.cols || pos.row < 0 || pos.row >= sheet.rows) errors.push(`face ${face}（${tierName}）がシートの範囲外です`);
      const id = `abyss/${tierName}/${pos.sheet}/${pos.col}/${pos.row}`;
      if (seen.has(id)) errors.push(`セルが重複しています: ${id}（face ${face}）`);
      seen.add(id);
    }
  }
  for (const tierName of Object.keys(ABYSS_SHEET_PLAN)) {
    if (ABYSS_SHEET_PLAN[tierName].sheets.reduce((n, s) => n + s.count, 0) !== ABYSS_FACE_COUNT) errors.push(`ABYSS のシート（${tierName}）の収録数の合計が ${ABYSS_FACE_COUNT} と一致しません`);
  }
  if (SHEET_PLAN.zoom.sheets.reduce((n, s) => n + s.count, 0) !== FACE_COUNT) errors.push(`シートの収録数の合計が FACE_COUNT（${FACE_COUNT}）と一致しません`);
  const rangeCount = FACE_RANGES.reduce((n, r) => n + r.count, 0) + 1; // + 裏面
  if (rangeCount !== FACE_COUNT) errors.push(`FACE_RANGES の面の数（裏面を含め ${rangeCount}）が FACE_COUNT（${FACE_COUNT}）と一致しません`);

  // マニフェストの整合
  if (m) {
    if (m.version !== 2) errors.push(`manifest.version が 2 ではありません: ${m.version}`);
    if (m.source?.count !== FACE_COUNT) errors.push(`manifest.source.count が ${FACE_COUNT} ではありません: ${m.source?.count}`);
    for (const [tierName, tier] of Object.entries(SHEET_PLAN)) {
      const mt = m.tiers?.[tierName];
      if (!mt) { errors.push(`manifest.tiers.${tierName} がありません`); continue; }
      if (mt.cell?.w !== tier.cell.w || mt.cell?.h !== tier.cell.h) errors.push(`tiers.${tierName}.cell が規則と違います`);
      for (const sheet of tier.sheets) {
        const ms = mt.sheets?.[sheet.name];
        if (!ms) { errors.push(`tiers.${tierName}.sheets.${sheet.name} がありません`); continue; }
        const size = sheetSize(tierName, sheet);
        if (ms.file !== sheet.file || ms.cols !== sheet.cols || ms.rows !== sheet.rows || ms.first !== sheet.first || ms.count !== sheet.count || ms.w !== size.w || ms.h !== size.h) {
          errors.push(`tiers.${tierName}.sheets.${sheet.name} が規則と違います`);
        }
      }
    }
    const fkeys = Object.keys(m.faces ?? {});
    if (fkeys.length !== FACE_COUNT) errors.push(`manifest.faces のキーが ${FACE_COUNT} 個ではありません: ${fkeys.length}`);
    for (let face = 0; face < FACE_COUNT; face++) {
      for (const tierName of Object.keys(SHEET_PLAN)) {
        const exp = faceCell(face, tierName);
        const got = m.faces?.[face]?.[tierName];
        if (!got || got.sheet !== exp.sheet || got.col !== exp.col || got.row !== exp.row) {
          errors.push(`manifest.faces.${face}.${tierName} が並び順の規則（sprite-layout）と一致しません`);
        }
      }
    }
    const ma = m.abyss;
    if (!ma) errors.push('manifest.abyss がありません');
    else {
      if (ma.source?.first !== ABYSS_FACE_FIRST || ma.source?.count !== ABYSS_FACE_COUNT) errors.push('manifest.abyss.source が規則と違います');
      for (const [tierName, tier] of Object.entries(ABYSS_SHEET_PLAN)) {
        for (const sheet of tier.sheets) {
          const ms = ma.tiers?.[tierName]?.sheets?.[sheet.name];
          const size = sheetSize(tierName, sheet);
          if (!ms || ms.file !== sheet.file || ms.cols !== sheet.cols || ms.rows !== sheet.rows || ms.first !== sheet.first || ms.count !== sheet.count || ms.w !== size.w || ms.h !== size.h) {
            errors.push(`manifest.abyss.tiers.${tierName}.sheets.${sheet.name} が規則と違います`);
          }
        }
      }
      if (Object.keys(ma.faces ?? {}).length !== ABYSS_FACE_COUNT) errors.push(`manifest.abyss.faces のキーが ${ABYSS_FACE_COUNT} 個ではありません`);
      for (let face = ABYSS_FACE_FIRST; face < ABYSS_FACE_FIRST + ABYSS_FACE_COUNT; face++) {
        for (const tierName of Object.keys(ABYSS_SHEET_PLAN)) {
          const exp = abyssFaceCell(face, tierName);
          const got = ma.faces?.[face]?.[tierName];
          if (!got || got.sheet !== exp.sheet || got.col !== exp.col || got.row !== exp.row) errors.push(`manifest.abyss.faces.${face}.${tierName} が並び順の規則（sprite-layout）と一致しません`);
        }
      }
    }
    checkBoardManifest(m, errors);
    const mi = m.inlineIcons;
    if (!mi) errors.push('manifest.inlineIcons がありません');
    else {
      if (mi.file !== INLINE_ICON_FILE || mi.cell !== INLINE_ICON_CELL || mi.cols !== INLINE_ICON_COLS || mi.rows !== INLINE_ICON_ROWS) errors.push('manifest.inlineIcons が規則と違います');
      const names = Object.keys(mi.items ?? {});
      if (names.length !== INLINE_ICON_NAMES.length || names.some((n, i) => n !== INLINE_ICON_NAMES[i])) errors.push('manifest.inlineIcons.items のキー（数・順序）が規則と一致しません');
    }
  }

  // Game.js の定数との一致（009 の案 M1 を face index に変えた形。019 §3.6）
  try {
    const js = await readFile(GAME_JS, 'utf8');
    const zoomSheets = readJsConst(js, 'ZOOM_SHEETS');
    const boardFace = readJsConst(js, 'BOARD_FACE');
    const back = readJsConst(js, 'FACE_BACK');
    const ratio = readJsConst(js, 'ZOOM_CARD_RATIO');
    if (back !== FACE_BACK) errors.push(`Game.js の FACE_BACK（${back}）が sprite-layout（${FACE_BACK}）と違います`);
    // 拡大表示用のシート（印刷の面）。STANDARD の並びのあとに ABYSS を足した形（set で区別。ABYSS は卓のオプションのときだけ使う）
    const wantZoom = [...SHEET_PLAN.zoom.sheets, ...ABYSS_SHEET_PLAN.zoom.sheets].map((s) => ({ set: s.set, file: s.file, first: s.first, count: s.count, cols: s.cols, rows: s.rows }));
    if (JSON.stringify(zoomSheets) !== JSON.stringify(wantZoom)) errors.push('Game.js の ZOOM_SHEETS が sprite-layout の SHEET_PLAN.zoom・ABYSS_SHEET_PLAN.zoom と違います');
    // 盤面用の面（023 §5）: シート・裏面・所属のアイコン・お守りの例外のセルが sprite-layout の BOARD_* と同じこと
    if (!boardFace) errors.push('Game.js に BOARD_FACE がありません');
    else {
      for (const kind of ['art', 'panel']) {
        const got = boardFace.sheets?.[kind];
        const want = BOARD_SHEETS.filter((s) => s.kind === kind).map((s) => ({ set: s.set, file: s.file, first: s.first, count: s.count, cols: s.cols, rows: s.rows }));
        if (JSON.stringify(got) !== JSON.stringify(want)) errors.push(`Game.js の BOARD_FACE.sheets.${kind} が sprite-layout の BOARD_SHEETS（${kind}）と違います`);
      }
      if (boardFace.back !== BOARD_BACK.file) errors.push(`Game.js の BOARD_FACE.back（${boardFace.back}）が sprite-layout の BOARD_BACK.file と違います`);
      if (boardFace.symbols?.file !== BOARD_SYMBOLS.file || JSON.stringify(boardFace.symbols?.order) !== JSON.stringify(BOARD_SYMBOLS.order)) errors.push('Game.js の BOARD_FACE.symbols が sprite-layout の BOARD_SYMBOLS と違います');
      if (!isDeepStrictEqual(boardFace.panelExtraCells, BOARD_PANEL_EXTRA_CELLS)) errors.push('Game.js の BOARD_FACE.panelExtraCells が sprite-layout の BOARD_PANEL_EXTRA_CELLS と違います');
    }
    const aspect = readJsConst(js, 'CARD_ASPECT');
    if (aspect !== BOARD_FACE.h / BOARD_FACE.w) errors.push(`Game.js の CARD_ASPECT（${aspect}）が盤面用の面 ${BOARD_FACE.h}/${BOARD_FACE.w} と違います`);
    // 文字の層（019 §4.3・§4.9）: 位置・書式・設計寸法・トークン表
    const layout = readJsConst(js, 'FACE_LAYOUT');
    const design = readJsConst(js, 'FACE_DESIGN');
    if (!isDeepStrictEqual(design, FACE_DESIGN)) errors.push('Game.js の FACE_DESIGN が sprite-layout の FACE_DESIGN と違います');
    try {
      const common = JSON.parse(await readFile(SOURCE_JSON, 'utf8')).sets?.standard?.layoutCommon;
      if (!isDeepStrictEqual(layout, common)) errors.push('Game.js の FACE_LAYOUT が revised-source.json の layoutCommon（layout.json の共通の値）と違います（import:faces で取り込み直し、Game.js を合わせてください）');
    } catch (e) {
      errors.push(`layoutCommon を読めません: ${e.message}`);
    }
    const tokens = readJsConst(js, 'FACE_TOKENS') ?? {};
    const triggerIcons = readJsConst(js, 'FACE_TRIGGER_ICONS') ?? {};
    for (const t of Object.keys(tokens)) if (!INLINE_ICON_NAMES.includes(t)) errors.push(`Game.js の FACE_TOKENS の ${t} が文中アイコンの一覧（INLINE_ICON_NAMES）にありません`);
    for (const t of Object.values(triggerIcons)) if (!INLINE_ICON_NAMES.includes(t)) errors.push(`Game.js の FACE_TRIGGER_ICONS の ${t} が INLINE_ICON_NAMES にありません`);
    // 効果文のトークンは STANDARD・ABYSS の全カードが FACE_TOKENS にあること（ABYSS は I-62 から。022 §3-5）
    const texts = await readFile(path.join(ROOT, 'src/modules/php/Material/CardTexts.php'), 'utf8');
    for (const block of texts.split(/(?=^ {12}CardKey::\w+->value => \[)/m)) {
      for (const tm of block.matchAll(/\[([A-Za-z]+)\]/g)) if (!(tm[1] in tokens)) errors.push(`CardTexts.php のトークン [${tm[1]}] が Game.js の FACE_TOKENS にありません`);
    }
    if (ratio !== CELLS.zoom.h / CELLS.zoom.w) errors.push(`Game.js の ZOOM_CARD_RATIO（${ratio}）が zoom のセル ${CELLS.zoom.h}/${CELLS.zoom.w} と違います`);
  } catch (e) {
    errors.push(`Game.js を検査できません: ${e.message}`);
  }

  // CSS: カードの縦横比（盤面用の面・zoom のセル）と、文中アイコンの生成部分
  try {
    const css = await readFile(CSS_FILE, 'utf8');
    if (!css.includes(`--mj-aspect: ${BOARD_FACE.h / BOARD_FACE.w};`)) errors.push(`minimumjourney.css の --mj-aspect が盤面用の面の縦横比 ${BOARD_FACE.h / BOARD_FACE.w} と違います`);
    if (!css.includes(`${CELLS.zoom.h} / ${CELLS.zoom.w}`)) errors.push(`minimumjourney.css に zoom のセルの縦横比（${CELLS.zoom.h} / ${CELLS.zoom.w}）がありません`);
    if (/\b699 \/ 500\b/.test(css)) errors.push('minimumjourney.css に旧い zoom の縦横比（699 / 500）が残っています');
    const block = extractIconCss(css);
    if (block === null) errors.push('minimumjourney.css に文中アイコンの生成部分（mj-ti:begin〜end）がありません');
    else if (block !== generateIconCss()) errors.push('minimumjourney.css の文中アイコンの部分が生成結果と違います（node scripts/gen-icon-css.mjs --write で直す）');
  } catch (e) {
    errors.push(`minimumjourney.css を検査できません: ${e.message}`);
  }

  // 取り込みの記録（revised-source.json）と FaceCells.php
  try {
    const src = JSON.parse(await readFile(SOURCE_JSON, 'utf8'));
    if (!/^[0-9a-f]{40}$/.test(src.source?.commit ?? '')) errors.push('revised-source.json の source.commit が 40 桁の 16 進数ではありません');
    const sets = src.sets?.standard;
    if (!sets) errors.push('revised-source.json に sets.standard がありません');
    else if (sets.faces?.length !== FACE_COUNT) errors.push(`revised-source.json の sets.standard.faces が ${FACE_COUNT} 件ではありません: ${sets.faces?.length}`);
    const abyss = src.sets?.abyss;
    if (!abyss) errors.push('revised-source.json に sets.abyss がありません');
    else {
      if (!/^[0-9a-f]{40}$/.test(abyss.source?.commit ?? '')) errors.push('revised-source.json の sets.abyss.source.commit が 40 桁の 16 進数ではありません');
      if (abyss.faces?.length !== ABYSS_FACE_COUNT) errors.push(`revised-source.json の sets.abyss.faces が ${ABYSS_FACE_COUNT} 件ではありません: ${abyss.faces?.length}`);
    }
  } catch (e) {
    errors.push(`revised-source.json を読めません: ${e.message}`);
  }
  try {
    const php = await readFile(FACE_CELLS_PHP, 'utf8');
    const block = /private const FACES = \[([\s\S]*?)\];/.exec(php)?.[1] ?? '';
    const got = new Map([...block.matchAll(/(\d+) => (\d+),/g)].map((x) => [Number(x[1]), Number(x[2])]));
    const allRanges = [...FACE_RANGES, ...ABYSS_FACE_RANGES];
    if (got.size !== allRanges.length) errors.push(`FaceCells.php の FACES が ${allRanges.length} 件（STANDARD ${FACE_RANGES.length} + ABYSS ${ABYSS_FACE_RANGES.length}）ではありません: ${got.size}`);
    for (const r of allRanges) {
      if (got.get(r.typeId) !== r.first) errors.push(`FaceCells.php の typeId ${r.typeId} の face（${got.get(r.typeId)}）が sprite-layout（${r.first}）と違います`);
    }
    if (!new RegExp(`const BACK = ${FACE_BACK};`).test(php)) errors.push(`FaceCells.php の BACK が ${FACE_BACK} ではありません`);
    checkBoardWords(php, errors);
  } catch (e) {
    errors.push(`FaceCells.php を読めません: ${e.message}`);
  }

  for (const e of checkFonts()) errors.push(e);

  for (const r of rows) console.log(`  ${r.f}  ${r.w}x${r.h}  ${r.size} バイト`);
  console.log(`  合計 ${total} バイト`);
  for (const w of warnings) console.warn(`check-sprites: 警告: ${w}`);
  for (const e of errors) console.error(`check-sprites: エラー: ${e}`);
  if (errors.length) {
    console.error(`check-sprites: 失敗（エラー ${errors.length} 件）`);
    return false;
  }
  console.log(`check-sprites: OK（警告 ${warnings.length} 件）`);
  return true;
}

function parseArgs(argv) {
  const opts = { out: path.join(ROOT, 'src/img'), manifest: DEFAULT_MANIFEST };
  for (let i = 0; i < argv.length; i++) {
    if (argv[i] === '--out') opts.out = path.resolve(argv[++i]);
    else if (argv[i] === '--manifest') opts.manifest = path.resolve(argv[++i]);
    else throw new Error(`不明なオプション: ${argv[i]}`);
  }
  return opts;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  checkSprites(parseArgs(process.argv.slice(2)))
    .then((ok) => process.exit(ok ? 0 : 1))
    .catch((e) => {
      console.error(`check-sprites: ${e.message}`);
      process.exit(1);
    });
}
