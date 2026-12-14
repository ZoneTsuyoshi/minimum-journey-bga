// 改訂版（revision リポジトリ）の文字なしのカード画像・文中アイコンを検査して取り込み、スプライトを作る（仕様書 019 §2.2・§3。I-25）。
//
//   node scripts/import-revised-faces.mjs --source <revision のチェックアウト> [--textless <フォルダ>] [--set standard] [--check]
//
// 入力: <source>/build/textless/{standard/*.png, layout.json, inline/*.svg}（--textless で差し替え可）、
//       <source>/build/png/back/drift.png（裏面）、<source>/build/png/en/standard/*.png（文字入り。文字が残っていないことの検査の比較相手）、
//       <source>/data/card_renumber.csv・data/en/cards.csv、<source>/build/fonts/。ほかに scripts/card-registry.json（018 の登録簿）。
// 出力: src/img/cards_*.webp・icons_inline.webp、scripts/data/sprite-manifest.json・revised-source.json、src/modules/php/Material/FaceCells.php。
// --check は検査だけを行い、何も書かない。
// --set abyss は ABYSS の 56 面（A101〜A156。face 80〜135）を src/img/abyss/ のシート 4 枚にする（022 §3-2。I-60）。入力は <textless>/abyss/*.png と、
//   <source>/build/png/en/abyss/*.png（文字入りの比較相手）、data/en/cards.csv・data/cards_v2.csv の**コミット済み**の内容（作業ツリーの未コミットの編集は読まない）。
//   STANDARD のシート・マニフェストの standard の部分・FaceCells.php の STANDARD の行には触らない（追記だけ。019 §3.8）。
// 盤面用の素材（023 §5。I-71）: 同じ実行で、盤面のカードの絵（cards_art.webp・abyss/cards_art_abyss.webp）・効果の面（cards_panel.webp・abyss/cards_panel_abyss.webp）・
//   裏面（card_back.webp）・所属のアイコン（card_symbols.webp。STANDARD の実行で 8 種とも作る）も作る。入力は <source>/artwork/{standard,abyss}/*.png と、
//   <textless>/html/*.html（面のベクター）。効果の面の描画に Chrome を使う（環境変数 CHROME_PATH。既定は macOS の Google Chrome）。語の位置は FaceCells.php の BOARD_WORDS に出す。
// --board-only は、盤面用の素材だけを検査して作り直す（--set standard か abyss。印刷の面のシート・文中アイコン・記録の面の部分には触らない。先に印刷の面を取り込んであること）。
//   --no-board は逆に、盤面用の素材を作らない・検査しない（テスト用）。
// `data/` には何も足さない。revision のリポジトリには書き込まない（読むだけ）。
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';
import { parseCsvObjects } from './lib/csv.mjs';
import {
  ABYSS_FACE_FIRST, ABYSS_FACE_COUNT, ABYSS_FACE_RANGES, ABYSS_TYPE_FIRST, abyssFaceCell,
  FACE_BACK, FACE_COUNT, FACE_RANGES, INLINE_ICON_NAMES, INLINE_ICONS_REQUIRED, INLINE_ICON_COLS, INLINE_ICON_ROWS, INLINE_ICON_CELL, INLINE_ICON_FILE,
  faceCell,
} from './lib/sprite-layout.mjs';
import { buildAbyssSprites, buildFaceSprites, buildInlineIcons, DEFAULT_QUALITY } from './build-sprites.mjs';
import { checkSprites, DEFAULT_MANIFEST } from './check-sprites.mjs';
import { boardHashes, buildBoard, checkArtMapping, planBoard } from './lib/board-import.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

// ---- 定数（019 §1.2・§2.2） ----

const IMAGE = { w: 756, h: 1056 };
/** 語の 10 種（019 §1.2。表記は layout.json の `s` を正とする） */
const WORD_KINDS = new Set(['FIRST', 'LAST', 'MIN', 'MAX', 'R≧2', 'ONLY', 'WAIT', 'MUST', 'COPY', 'ANY']);
/** 文字入りの画像との差とみなす画素の差（RGBA の各チャンネルの最大。圧縮のゆれは 0 なので小さくてよい） */
const DIFF_THRESHOLD = 8;
/** 文字の領域の外側に許す余白（px。字の輪郭の滲み・イタリックのはみ出し）と、所属名の縁（halo）の余白 */
const REGION_PAD = 6;
const AFF_PAD = 14;
/** 領域の中で、文字が消えた（文字入りとの差がある）とみなす最小の画素数 */
const MIN_REMOVED_PIXELS = { name: 100, text1: 100, text2: 100, flavor: 100, aff: 50, word: 20 };
/** 文字の領域の輝度の標準偏差が、全面の中央値の何倍＋定数まで許されるか（文字が残っていると大きくなる） */
const STD_FACTOR = 1.05;
const STD_SLACK = 1;
/** 取り込みに使う書体（019 §2.1 の R4。ファイル名の末尾） */
const REQUIRED_FONTS = ['BarlowSemiCondensed-Medium.ttf', 'BarlowSemiCondensed-ExtraBold.ttf', 'Spectral-SemiBoldItalic.ttf', 'ChakraPetch-Bold.ttf', 'Tektur[wdth,wght].ttf'];

// ---- 引数 ----

function parseArgs(argv) {
  const opts = {
    source: process.env.REVISION_DIR, textless: undefined, set: 'standard', check: false,
    registry: path.join(root, 'scripts/card-registry.json'),
    out: path.join(root, 'src/img'),
    manifest: DEFAULT_MANIFEST,
    sourceJson: path.join(root, 'scripts/data/revised-source.json'),
    cellsOut: path.join(root, 'src/modules/php/Material/FaceCells.php'),
    sourceCommit: undefined, date: undefined, quality: DEFAULT_QUALITY, finalCheck: true, board: true, boardOnly: false,
  };
  const value = (/** @type {number} */ i) => {
    if (argv[i + 1] === undefined) throw new Error(`${argv[i]} に値がありません`);
    return argv[i + 1];
  };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a === '--source') opts.source = value(i++);
    else if (a === '--textless') opts.textless = path.resolve(value(i++));
    else if (a === '--set') opts.set = value(i++);
    else if (a === '--check') opts.check = true;
    else if (a === '--registry') opts.registry = path.resolve(value(i++));
    else if (a === '--out') opts.out = path.resolve(value(i++));
    else if (a === '--manifest') opts.manifest = path.resolve(value(i++));
    else if (a === '--source-json') opts.sourceJson = path.resolve(value(i++));
    else if (a === '--cells-out') opts.cellsOut = path.resolve(value(i++));
    else if (a === '--source-commit') opts.sourceCommit = value(i++);
    else if (a === '--date') opts.date = value(i++);
    else if (a === '--quality') opts.quality = Number(value(i++));
    else if (a === '--no-final-check') opts.finalCheck = false; // テスト用: 出力先が src/img でないときの check-sprites を省く
    else if (a === '--board-only') opts.boardOnly = true; // 盤面用の素材（絵・効果の面・裏面・所属のアイコン）だけを検査して作り直す
    else if (a === '--no-board') opts.board = false; // テスト用: 盤面用の素材（原画・面の SVG・Chrome が要る）を作らない・検査しない
    else throw new Error(`不明なオプション: ${a}`);
  }
  return opts;
}

/** card_renumber.csv の v1 列が、登録簿の typeId と合うか。STANDARD は 3 桁の数字（= typeId）、ABYSS は `A001`〜（= typeId − 1000） */
const v1Matches = (/** @type {string} */ v1, /** @type {number} */ typeId) => (/^A\d+$/.test(v1) ? typeId >= ABYSS_TYPE_FIRST && Number(v1.slice(1)) === typeId - (ABYSS_TYPE_FIRST - 1) : Number(v1) === typeId);

const sha = (/** @type {Buffer} */ buffer) => createHash('sha256').update(buffer).digest('hex');
const list = (/** @type {string} */ dir, /** @type {string} */ ext) => (existsSync(dir) ? readdirSync(dir).filter((f) => f.endsWith(ext)).sort() : []);

// ---- 領域（layout.json） ----

/** @typedef {{ x: number, y: number, w: number, h: number }} Rect */

/** 文字の領域の一覧 [種類, 矩形]。語は字数と大きさから見積もった箱（中心 ± ）。 */
function textRegions(/** @type {any} */ card) {
  /** @type {[string, Rect][]} */
  const regions = [];
  for (const k of ['name', 'text1', 'text2', 'flavor']) {
    if (card[k] !== undefined) regions.push([k, { x: card[k].x - REGION_PAD, y: card[k].y - REGION_PAD, w: card[k].w + 2 * REGION_PAD, h: card[k].h + 2 * REGION_PAD }]);
  }
  for (const a of card.aff_names ?? []) {
    regions.push(['aff', { x: a.x - AFF_PAD, y: a.y - AFF_PAD, w: a.w + 2 * AFF_PAD, h: a.h + 2 * AFF_PAD }]);
  }
  for (const w of card.words ?? []) {
    const hw = (w.size_px * [...w.s].length * 0.9) / 2 + AFF_PAD;
    const hh = w.size_px * 0.8 + AFF_PAD;
    regions.push(['word', { x: w.center_x - hw, y: w.mid_y - hh, w: 2 * hw, h: 2 * hh }]);
  }
  return regions;
}

const inside = (/** @type {number} */ x, /** @type {number} */ y, /** @type {Rect} */ r) => x >= r.x && x < r.x + r.w && y >= r.y && y < r.y + r.h;

/** 文字入りとの差の画素を、領域の内側・外側に分けて数える。領域の内側は種類ごと */
function diffCounts(/** @type {Buffer} */ a, /** @type {Buffer} */ b, /** @type {[string, Rect][]} */ regions) {
  /** @type {Record<string, number>} */
  const insideCount = {};
  let outside = 0;
  let first = null;
  for (let y = 0; y < IMAGE.h; y++) {
    for (let x = 0; x < IMAGE.w; x++) {
      const i = (y * IMAGE.w + x) * 4;
      let d = 0;
      for (let k = 0; k < 4; k++) d = Math.max(d, Math.abs(a[i + k] - b[i + k]));
      if (d <= DIFF_THRESHOLD) continue;
      const hit = regions.find(([, r]) => inside(x, y, r));
      if (hit === undefined) {
        outside++;
        first ??= [x, y];
      } else {
        insideCount[hit[0]] = (insideCount[hit[0]] ?? 0) + 1;
      }
    }
  }
  return { insideCount, outside, first };
}

function lumaStd(/** @type {Buffer} */ buf, /** @type {Rect} */ r) {
  let n = 0;
  let s = 0;
  let s2 = 0;
  for (let y = Math.floor(r.y); y < Math.ceil(r.y + r.h); y++) {
    for (let x = Math.floor(r.x); x < Math.ceil(r.x + r.w); x++) {
      const i = (y * IMAGE.w + x) * 4;
      const l = 0.299 * buf[i] + 0.587 * buf[i + 1] + 0.114 * buf[i + 2];
      n++;
      s += l;
      s2 += l * l;
    }
  }
  const mean = s / n;
  return Math.sqrt(Math.max(0, s2 / n - mean * mean));
}

const median = (/** @type {number[]} */ xs) => {
  const sorted = [...xs].sort((p, q) => p - q);
  return sorted[Math.floor(sorted.length / 2)];
};

// ---- 検査と取り込み ----

/**
 * @param {ReturnType<typeof parseArgs>} opts
 */
async function run(opts) {
  if (opts.source === undefined || opts.source === '') {
    console.error('使い方: node scripts/import-revised-faces.mjs --source <revision のチェックアウト> [--textless <フォルダ>] [--check]');
    process.exit(2);
  }
  if (opts.boardOnly) {
    await runBoardOnly(opts);
    return;
  }
  if (opts.set === 'abyss') {
    await runAbyss(opts);
    return;
  }
  if (opts.set !== 'standard') {
    console.error(`--set ${opts.set} は未対応です（standard か abyss）`);
    process.exit(2);
  }
  const source = path.resolve(opts.source);
  const textless = opts.textless ?? path.join(source, 'build/textless');
  const errors = [];
  /** @param {string} message */
  const fail = (message) => errors.push(message);
  const need = (/** @type {string} */ file) => {
    if (!existsSync(file)) {
      console.error(`入力が見つかりません: ${file}`);
      process.exit(2);
    }
    return file;
  };

  // revision のコミット（git の外のテスト用には --source-commit で渡す）
  let commit = opts.sourceCommit;
  if (commit === undefined) {
    try {
      commit = execFileSync('git', ['-C', source, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim();
    } catch {
      console.error(`revision のコミットを読めません（git -C ${source} rev-parse HEAD）。git の外のときは --source-commit を渡してください`);
      process.exit(2);
    }
  }
  if (!/^[0-9a-f]{40}$/.test(commit)) fail(`revision のコミットが 40 桁の 16 進数ではありません: ${commit}`);

  const registry = JSON.parse(readFileSync(need(opts.registry), 'utf8'));
  /** @type {Map<number, { typeId: number, key: string, lastId: string }>} */
  const byType = new Map(registry.cards.map((/** @type {any} */ c) => [c.typeId, c]));
  const layout = JSON.parse(readFileSync(need(path.join(textless, 'layout.json')), 'utf8'));
  const renumberRows = parseCsvObjects(readFileSync(need(path.join(source, 'data/card_renumber.csv')), 'utf8'));

  // ---- 期待する面の一覧（face index の順。typeId → 印刷の ID → ファイル名） ----
  /** @type {{ face: number, typeId: number, art: number, id: string, file: string }[]} */
  const faces = [];
  for (const range of FACE_RANGES) {
    const entry = byType.get(range.typeId);
    if (entry === undefined) {
      fail(`登録簿に typeId ${range.typeId} がありません`);
      continue;
    }
    if (range.key !== '' && entry.key !== range.key) fail(`登録簿の typeId ${range.typeId} の key が ${entry.key}（sprite-layout は ${range.key}）です`);
    if (!/^\d{3}$/.test(entry.lastId)) fail(`登録簿の typeId ${range.typeId} の lastId が 3 桁の数字ではありません: ${entry.lastId}`);
    for (let n = 0; n < range.count; n++) {
      const art = n + 1;
      // 絵柄違いは `101-1`（国旗・初期探査船）・`102-01`（乗組員。2 桁）。ほかは `<ID>`
      const id = range.count === 1 ? entry.lastId : `${entry.lastId}-${entry.key === 'crew' ? String(art).padStart(2, '0') : art}`;
      faces.push({ face: range.first + n, typeId: range.typeId, art, id, file: path.join(textless, 'standard', `${id}.png`) });
    }
  }
  faces.sort((p, q) => p.face - q.face);
  if (faces.length !== FACE_COUNT - 1 || faces.some((f, i) => f.face !== (i < FACE_BACK ? i : i + 1))) fail('面の一覧が face index の並びになりません（FACE_RANGES を確かめてください）');

  // ---- ID の対応（card_renumber.csv。019 §3.3） ----
  const renumberById = new Map(renumberRows.map((r) => [r.id, r.v1]));
  for (const [typeId, entry] of byType) {
    const v1 = renumberById.get(entry.lastId);
    if (v1 === undefined) fail(`card_renumber.csv に印刷の ID ${entry.lastId}（typeId ${typeId} ${entry.key}）がありません。先に import:cards を実行してください（登録簿の lastId の更新）`);
    else if (v1 !== '' && !v1Matches(v1, typeId)) fail(`印刷の ID ${entry.lastId} は card_renumber.csv で v1 ${v1} ですが、登録簿は typeId ${typeId} です`);
  }
  const lastIds = new Map();
  for (const entry of byType.values()) lastIds.set(entry.lastId, (lastIds.get(entry.lastId) ?? 0) + 1);
  for (const [id, n] of lastIds) if (n > 1) fail(`印刷の ID ${id} が登録簿で複数の typeId に当たります`);

  // ---- 枚数・ファイル名 ----
  const wantNames = faces.map((f) => `${f.id}.png`).sort();
  const gotNames = list(need(path.join(textless, 'standard')), '.png');
  const missing = wantNames.filter((n) => !gotNames.includes(n));
  const extra = gotNames.filter((n) => !wantNames.includes(n));
  if (gotNames.length !== FACE_COUNT - 1) fail(`standard/ の PNG が ${gotNames.length} 枚です（想定 ${FACE_COUNT - 1}）`);
  if (missing.length > 0 || extra.length > 0) fail(`standard/ のファイル名が登録簿と一致しません。欠け: [${missing}] 余り: [${extra}]`);
  const backFile = need(path.join(source, 'build/png/back/drift.png'));

  // ---- layout.json の領域 ----
  const cards = layout.cards ?? {};
  const layoutKeys = Object.keys(cards).filter((k) => cards[k].part === 'standard').sort();
  const layoutMissing = wantNames.map((n) => n.slice(0, -4)).filter((k) => !layoutKeys.includes(k));
  const layoutExtra = layoutKeys.filter((k) => !wantNames.includes(`${k}.png`));
  if (layoutMissing.length > 0 || layoutExtra.length > 0) fail(`layout.json の cards（standard）のキーが PNG と一致しません。欠け: [${layoutMissing}] 余り: [${layoutExtra}]`);
  if (existsSync(path.join(textless, 'abyss'))) {
    const abyssKeys = Object.keys(cards).filter((k) => cards[k].part === 'abyss').sort();
    const abyssFiles = list(path.join(textless, 'abyss'), '.png').map((f) => f.slice(0, -4));
    if (JSON.stringify(abyssKeys) !== JSON.stringify(abyssFiles)) console.warn('警告: layout.json の abyss のキーと abyss/ の PNG が一致しません（5C で扱う）');
  }
  // 共通の値（019 §1.2・§4.3）: 全カードで同じこと
  /** @type {Record<string, any>} */
  const common = { name: null, text1: null, text2: null, flavor: null, aff: null };
  /** @type {Record<string, { color: string, halo: string }>} */
  const affColors = {};
  const rectOf = (/** @type {any} */ r) => ({ x: r.x, y: r.y, w: r.w, h: r.h, mid_y: r.mid_y, align: r.align });
  for (const [key, card] of Object.entries(cards)) {
    for (const k of ['name', 'text1', 'text2', 'flavor']) {
      if (card[k] === undefined) {
        if (k === 'name' || k === 'flavor') fail(`layout.json ${key}: ${k} がありません`);
        continue;
      }
      const r = rectOf(card[k]);
      if (r.x < 0 || r.y < 0 || r.x + r.w > IMAGE.w || r.y + r.h > IMAGE.h) fail(`layout.json ${key}: ${k} の矩形が画像の外に出ています`);
      if (common[k] === null) common[k] = r;
      else if (JSON.stringify(common[k]) !== JSON.stringify(r)) fail(`layout.json ${key}: ${k} の矩形が他のカードと違います（共通の値のはずです）`);
    }
    if (card.text1 !== undefined && card.text2 !== undefined && card.text1.y + card.text1.h > card.text2.y) fail(`layout.json ${key}: 効果文の 2 段が重なっています`);
    if (card.text2 !== undefined && card.text1 === undefined) fail(`layout.json ${key}: text2 だけがあります`);
    for (const a of card.aff_names ?? []) {
      const r = { x: a.x, y: a.y, w: a.w, h: a.h, baseline_y: a.baseline_y, size_px: a.size_px, letter_spacing_px: a.letter_spacing_px, halo_px: a.halo_px };
      if (a.x < 0 || a.y < 0 || a.x + a.w > IMAGE.w || a.y + a.h > IMAGE.h) fail(`layout.json ${key}: 所属名の矩形が画像の外に出ています`);
      if (common.aff === null) common.aff = r;
      else if (JSON.stringify(common.aff) !== JSON.stringify(r)) fail(`layout.json ${key}: 所属名の位置・大きさが他のカードと違います（共通の値のはずです）`);
      const prev = affColors[a.s];
      if (prev === undefined) affColors[a.s] = { color: a.color, halo: a.halo_color };
      else if (prev.color !== a.color || prev.halo !== a.halo_color) fail(`layout.json ${key}: 所属 ${a.s} の色が他のカードと違います`);
    }
    for (const w of card.words ?? []) {
      if (!WORD_KINDS.has(w.s)) fail(`layout.json ${key}: 語 ${JSON.stringify(w.s)} は想定の 10 種に入っていません`);
      if (!(w.size_px > 0) || w.center_x < 0 || w.center_x > IMAGE.w || w.mid_y < 0 || w.mid_y > IMAGE.h) fail(`layout.json ${key}: 語の位置・大きさが画像の外です`);
    }
    if ((card.words ?? []).length > 1) fail(`layout.json ${key}: 語が 2 つ以上あります（1 枚に 1 つの想定）`);
  }
  // 書体・大きさ・色（styles。019 §4.3・§4.5）。Game.js の FACE_LAYOUT と check-sprites.mjs が突き合わせる値だけを取り出す
  /** @type {Record<string, any>} */
  const styles = {};
  /** @param {string} name @param {any} src @param {string[]} keys */
  const takeStyle = (name, src, keys) => {
    /** @type {Record<string, any>} */
    const out = {};
    for (const k of keys) {
      if (src?.[k] === undefined) fail(`layout.json の styles.${name}.${k} がありません`);
      else out[k] = src[k];
    }
    styles[name] = out;
  };
  takeStyle('name', layout.styles?.name, ['font', 'weight', 'color', 'size_px', 'min_px']);
  takeStyle('text', layout.styles?.text, ['font', 'weight', 'color', 'size_px', 'line_height_em', 'padding_y_px']);
  takeStyle('inline_icon', layout.styles?.text?.inline_icon, ['size_em', 'gap_em', 'center_above_baseline_em']);
  takeStyle('flavor', layout.styles?.flavor, ['font', 'weight', 'style', 'color', 'size_px', 'min_px']);
  takeStyle('aff', layout.styles?.aff_names, ['font', 'weight']);
  takeStyle('word', layout.styles?.words, ['font', 'weight']);
  const wordColors = new Set(Object.values(cards).flatMap((/** @type {any} */ c) => (c.words ?? []).map((/** @type {any} */ w) => w.color)));
  if (wordColors.size !== 1) fail(`語の色が 1 色ではありません: ${[...wordColors]}（共通の値のはずです）`);
  else styles.word.color = [...wordColors][0];

  const noAff = layoutKeys.filter((k) => cards[k].aff_names === undefined || cards[k].aff_names.length === 0);
  if (noAff.length !== 1 || noAff[0] !== '151') fail(`所属名の無いカードが [${noAff}] です（想定は 151 だけ）`);
  if (Object.keys(affColors).length > 8) fail(`所属名の色の組が ${Object.keys(affColors).length} 組です（想定は 8 組以下）`);

  // ---- 書体・文中アイコン ----
  const fontDir = path.join(source, 'build/fonts');
  const fonts = existsSync(fontDir) ? readdirSync(fontDir) : [];
  for (const f of REQUIRED_FONTS) if (!fonts.some((n) => n.endsWith(f))) fail(`書体がありません: build/fonts/*${f}`);
  const inlineDir = path.join(textless, 'inline');
  const svgNames = list(need(inlineDir), '.svg').map((f) => f.slice(0, -4));
  const iconMissing = INLINE_ICON_NAMES.filter((n) => !svgNames.includes(n));
  const iconExtra = svgNames.filter((n) => !INLINE_ICON_NAMES.includes(n));
  if (iconMissing.length > 0 || iconExtra.length > 0) {
    fail(`inline/ の SVG が sprite-layout の INLINE_ICON_NAMES と一致しません。欠け: [${iconMissing}] 余り（INLINE_ICON_NAMES に追記してください）: [${iconExtra}]`);
  }
  for (const n of INLINE_ICONS_REQUIRED) if (!svgNames.includes(n)) fail(`STANDARD に要る文中アイコンがありません: ${n}`);
  const enCards = parseCsvObjects(readFileSync(need(path.join(source, 'data/en/cards.csv')), 'utf8'));
  const usedTokens = new Set();
  for (const row of enCards) for (const col of ['e1', 'e2']) for (const m of (row[col] ?? '').matchAll(/\[(\w+)\]/g)) usedTokens.add(m[1]);
  for (const t of usedTokens) if (!svgNames.includes(t)) fail(`効果文のトークン [${t}] の SVG が inline/ にありません`);
  const svgBuffers = new Map();
  for (const name of svgNames) {
    const buf = readFileSync(path.join(inlineDir, `${name}.svg`));
    const svg = buf.toString('utf8');
    if (!/viewBox\s*=\s*["']0 0 100 100["']/.test(svg)) fail(`inline/${name}.svg の viewBox が 0 0 100 100 ではありません`);
    if (/<text/i.test(svg)) console.warn(`警告: inline/${name}.svg は <text> を含みます（字の描画が実行する環境のフォントに依る。生成物を別の環境で作り直すと変わりうる）`);
    for (const bad of [/<script/i, /<image/i, /(?:href|src)\s*=\s*["'](?!#)/i, /url\(\s*["']?(?!#)/i]) {
      if (bad.test(svg)) fail(`inline/${name}.svg に使用できない要素・外部参照があります: ${bad}`);
    }
    svgBuffers.set(name, buf);
  }

  // ---- 寸法・形式 ----
  const imageFiles = [...faces.map((f) => ({ label: `${f.id}.png`, file: f.file })), { label: 'back/drift.png', file: backFile }];
  for (const { label, file } of imageFiles) {
    if (!existsSync(file)) continue; // 欠けは上で報告済み
    const meta = await sharp(file).metadata();
    if (meta.width !== IMAGE.w || meta.height !== IMAGE.h) fail(`${label} の寸法が ${meta.width}x${meta.height} です（想定 ${IMAGE.w}x${IMAGE.h}）`);
    if (meta.format !== 'png' || meta.channels !== 4 || !meta.hasAlpha) fail(`${label} が RGBA の PNG ではありません（${meta.format}・${meta.channels} チャンネル）`);
  }

  // ---- 文字が残っていないこと（019 §2.2） ----
  /** @type {Record<string, number[]>} */
  const stds = { name: [], text1: [], text2: [], flavor: [] };
  /** @type {Map<string, Record<string, number>>} */
  const cardStd = new Map();
  /** @type {Record<string, number>} */
  const minRemoved = {};
  let maxOutside = 0;
  if (errors.length === 0) {
    for (const f of faces) {
      const enFile = path.join(source, 'build/png/en/standard', `${f.id}.png`);
      if (!existsSync(enFile)) {
        fail(`文字入りの画像がありません（文字が残っていないことの検査の比較相手）: build/png/en/standard/${f.id}.png`);
        continue;
      }
      const a = await sharp(f.file).raw().toBuffer();
      const b = await sharp(enFile).raw().toBuffer();
      if (a.length !== b.length) {
        fail(`${f.id}.png と文字入りの画像の寸法が違います`);
        continue;
      }
      const card = cards[f.id];
      const regions = textRegions(card);
      const { insideCount, outside, first } = diffCounts(a, b, regions);
      maxOutside = Math.max(maxOutside, outside);
      if (outside > 0) fail(`${f.id}.png: 文字の領域の外に、文字入りの画像との差が ${outside} 画素あります（最初は (${first}）。絵や枠が文字なし以外の変更をされています）`);
      for (const [kind] of regions) {
        const n = insideCount[kind] ?? 0;
        // 同じ種類の領域が複数あるときは合計で見る
        minRemoved[kind] = Math.min(minRemoved[kind] ?? Infinity, n);
        if (n < MIN_REMOVED_PIXELS[/** @type {keyof typeof MIN_REMOVED_PIXELS} */ (kind)]) {
          fail(`${f.id}.png: ${kind} の領域で文字入りとの差が ${n} 画素しかありません（文字が消えていない疑い）`);
        }
      }
      const std = {};
      for (const k of Object.keys(stds)) {
        if (card[k] === undefined) continue;
        const s = lumaStd(a, card[k]);
        stds[k].push(s);
        std[k] = s;
      }
      cardStd.set(f.id, std);
    }
    for (const [id, std] of cardStd) {
      for (const [k, s] of Object.entries(std)) {
        const limit = median(stds[k]) * STD_FACTOR + STD_SLACK;
        if (s > limit) fail(`${id}.png: ${k} の領域の輝度のばらつき ${s.toFixed(1)} が中央値 ${median(stds[k]).toFixed(1)} を超えています（文字が残っている疑い）`);
      }
    }
  }

  // ---- 盤面用の素材の入力（原画・面の SVG・絵の対応。023 §5） ----
  const board = opts.board ? await planBoard({ set: 'standard', faces, source, textless, registry, layoutCards: cards, fail }) : null;
  if (board !== null && errors.length === 0) await checkArtMapping(board, fail);

  if (errors.length > 0) {
    console.error(`import-revised-faces: 検査に失敗しました（${errors.length} 件）`);
    for (const e of errors) console.error(`  - ${e}`);
    process.exit(1);
  }
  console.log(`import-revised-faces: 検査 OK（面 ${faces.length} + 裏面 1、文中アイコン ${svgNames.length}、revision ${commit.slice(0, 7)}）`);
  if (board !== null) console.log(`  盤面用の素材: 原画 ${board.entries.length} 枚が面の絵と対応、効果の面 ${board.entries.filter((e) => e.hasPanel).length} 枚の SVG から効果の行を取り出せる`);
  console.log(`  文字の領域の外の差: 最大 ${maxOutside} 画素。領域の中で文字が消えた画素の最小: ${Object.entries(minRemoved).map(([k, v]) => `${k} ${v}`).join('、')}`);
  console.log(`  領域の輝度のばらつき（中央値）: ${Object.entries(stds).map(([k, v]) => `${k} ${median(v).toFixed(1)}`).join('、')}`);
  if (opts.check) {
    console.log('import-revised-faces: --check のため、何も書きません');
    return;
  }

  // ---- 出力 ----
  /** @type {Map<number, string>} */
  const faceFiles = new Map(faces.map((f) => [f.face, f.file]));
  faceFiles.set(FACE_BACK, backFile);
  const tiers = await buildFaceSprites(faceFiles, opts.out, opts.quality);
  /** @type {Map<string, string>} */
  const svgFiles = new Map(svgNames.map((n) => [n, path.join(inlineDir, `${n}.svg`)]));
  await buildInlineIcons(svgFiles, opts.out);

  // マニフェスト（決定的。日付は入れない）
  /** @type {Record<string, any>} */
  const manifestFaces = {};
  for (let face = 0; face < FACE_COUNT; face++) {
    manifestFaces[face] = {};
    for (const tier of ['base', 'zoom']) {
      const { sheet, col, row } = faceCell(face, tier);
      manifestFaces[face][tier] = { sheet, col, row };
    }
  }
  const items = {};
  INLINE_ICON_NAMES.forEach((name, i) => {
    items[name] = { col: i % INLINE_ICON_COLS, row: Math.floor(i / INLINE_ICON_COLS) };
  });
  const manifest = {
    version: 2,
    source: { count: FACE_COUNT },
    options: { quality: opts.quality },
    tiers,
    faces: manifestFaces,
    inlineIcons: { file: INLINE_ICON_FILE, cell: INLINE_ICON_CELL, cols: INLINE_ICON_COLS, rows: INLINE_ICON_ROWS, items },
  };
  // ABYSS の部分（--set abyss が書く）は、STANDARD の取り込みで消さない
  const prevManifest = readJsonIfExists(opts.manifest);
  if (prevManifest?.abyss !== undefined) manifest.abyss = prevManifest.abyss;
  // 盤面用の素材の部分（board。023 §5）は、この後の writeBoard が足す。ここでは前回の記録を保つ
  if (prevManifest?.board !== undefined) manifest.board = prevManifest.board;
  mkdirSync(path.dirname(opts.manifest), { recursive: true });
  writeFileSync(opts.manifest, `${JSON.stringify(manifest, null, 2)}\n`);

  // 取り込みの記録。ハッシュを先、ファイル名を後にした 1 行の文字列にする（gitleaks の誤検知を避ける）
  const hashLine = (/** @type {string} */ file, /** @type {string} */ name) => `${sha(readFileSync(file))}  ${name}`;
  const prevRecord = readJsonIfExists(opts.sourceJson);
  const record = {
    version: 1,
    source: { commit, importedAt: opts.date ?? new Date().toISOString().slice(0, 10) },
    sets: {
      standard: {
        faces: [...faces.map((f) => hashLine(f.file, `standard/${f.id}.png`)), hashLine(backFile, 'back/drift.png')],
        layout: [hashLine(path.join(textless, 'layout.json'), 'layout.json')],
        inline: svgNames.map((n) => hashLine(path.join(inlineDir, `${n}.svg`), `inline/${n}.svg`)),
        layoutCommon: { ...common, affColors, styles },
        ...(prevRecord?.sets?.standard?.board === undefined ? {} : { board: prevRecord.sets.standard.board }),
      },
      // ABYSS の部分（--set abyss が書く）は、STANDARD の取り込みで消さない
      ...(prevRecord?.sets?.abyss === undefined ? {} : { abyss: prevRecord.sets.abyss }),
    },
  };
  // 入力が同じなら、前回の取り込みの日付を保つ（再実行で同じ出力になる）
  if (existsSync(opts.sourceJson) && opts.date === undefined) {
    try {
      const prev = JSON.parse(readFileSync(opts.sourceJson, 'utf8'));
      const same = JSON.stringify({ ...prev, source: { ...prev.source, importedAt: '' } }) === JSON.stringify({ ...record, source: { ...record.source, importedAt: '' } });
      if (same) record.source.importedAt = prev.source.importedAt;
    } catch { /* 読めなければ今日の日付 */ }
  }
  mkdirSync(path.dirname(opts.sourceJson), { recursive: true });
  writeFileSync(opts.sourceJson, `${JSON.stringify(record, null, 2)}\n`);

  // FaceCells.php
  /** @type {Map<number, { text: string, row: number, x: number, y: number, size: number }[]>} */
  const words = new Map();
  for (const f of faces) {
    const w = cards[f.id].words ?? [];
    if (w.length > 0) words.set(f.typeId, w.map((/** @type {any} */ x) => ({ text: x.s, row: x.row, x: x.center_x, y: x.mid_y, size: x.size_px })));
  }
  const prevParts = existsSync(opts.cellsOut) ? readFaceCellsParts(readFileSync(opts.cellsOut, 'utf8')) : null;
  writeFileSync(opts.cellsOut, faceCellsPhp({
    commit,
    faceLines: FACE_RANGES.map((r) => faceLine(r.typeId, r.first)),
    wordLines: wordLinesOf(words),
    boardWordLines: prevParts?.boardWordLines ?? [],
    abyssCommit: prevParts?.abyssCommit ?? null,
    abyssFaceLines: prevParts?.abyssFaceLines ?? [],
    abyssWordLines: prevParts?.abyssWordLines ?? [],
    abyssBoardWordLines: prevParts?.abyssBoardWordLines ?? [],
  }));

  if (board !== null) await writeBoard(opts, board, { source, textless, commit, backFile });

  if (opts.finalCheck) {
    const ok = await checkSprites({ out: opts.out, manifest: opts.manifest });
    if (!ok) process.exit(1);
  }
}

/**
 * 盤面用の素材を作って、マニフェスト（board）・取り込みの記録（sets.<set>.board）・FaceCells.php の BOARD_WORDS に足す（023 §5）。
 * ほかの部分（印刷の面のシート・STANDARD / ABYSS のもう一方）は変えない。`--board-only` ではこれだけを行う。
 * @param {ReturnType<typeof parseArgs>} opts
 * @param {Awaited<ReturnType<typeof planBoard>>} board
 * @param {{ source: string, textless: string, commit: string, backFile: string | undefined }} ctx
 */
async function writeBoard(opts, board, { source, textless, commit, backFile }) {
  const set = board.set;
  const out = await buildBoard(board, { out: opts.out, source, textless, backFile, withSymbols: set === 'standard' });
  const manifest = readJsonIfExists(opts.manifest);
  if (manifest === null) throw new Error(`マニフェストを読めません: ${opts.manifest}（先に印刷の面を取り込んでください）`);
  manifest.board = { ...(manifest.board ?? {}), [set]: boardManifest(out) };
  writeFileSync(opts.manifest, `${JSON.stringify(manifest, null, 2)}\n`);

  const record = readJsonIfExists(opts.sourceJson);
  if (record?.sets?.[set] === undefined) throw new Error(`${path.relative(root, opts.sourceJson)} に sets.${set} がありません（先に印刷の面を取り込んでください）`);
  const prevBoard = record.sets[set].board;
  const boardRecord = { source: { commit, importedAt: opts.date ?? new Date().toISOString().slice(0, 10) }, ...boardHashes(board, source), ...(out.symbolSources === undefined ? {} : { symbols: out.symbolSources }) };
  // 入力が同じなら、前回の日付を保つ（再実行で同じ出力になる）
  if (prevBoard !== undefined && opts.date === undefined && JSON.stringify({ ...prevBoard, source: { ...prevBoard.source, importedAt: '' } }) === JSON.stringify({ ...boardRecord, source: { ...boardRecord.source, importedAt: '' } })) boardRecord.source.importedAt = prevBoard.source.importedAt;
  record.sets[set].board = boardRecord;
  writeFileSync(opts.sourceJson, `${JSON.stringify(record, null, 2)}\n`);

  const parts = readFaceCellsParts(readFileSync(opts.cellsOut, 'utf8'));
  if (parts.commit === null) throw new Error('FaceCells.php の STANDARD のコミットを読めません');
  const lines = wordLinesOf(out.boardWords);
  writeFileSync(opts.cellsOut, faceCellsPhp({
    ...parts,
    commit: parts.commit,
    boardWordLines: set === 'standard' ? lines : parts.boardWordLines,
    abyssBoardWordLines: set === 'abyss' ? lines : parts.abyssBoardWordLines,
  }));
  // 式の倍率（面の単位 / SVG の 1 単位。印刷の面は 6.35）。小さいカードほど画面で読みにくい
  /** @type {{ id: string, scale: number }[]} */
  const perRow = out.scales.flatMap((/** @type {any} */ c) => c.scales.map((/** @type {any} */ x, /** @type {number} */ i) => ({ id: c.scales.length > 1 ? `${c.id}#${i + 1}` : c.id, scale: x.form })));
  // 効果が 2 つのカード: 2 行のまま（stack）の倍率と、左から右へ 1 行に並べた（flow）倍率、選んだ並べ方
  const two = out.scales.filter((/** @type {any} */ c) => c.scales.length === 2).map((/** @type {any} */ c) => `${c.id}: ${c.scales.map((/** @type {any} */ x) => `${x.stack.toFixed(1)}→${x.form.toFixed(1)}(${x.layout}${x.flow === null ? '、1 行に見えない' : ` ${x.flow.toFixed(1)}`})`).join(' / ')}`);
  if (two.length > 0) console.log(`  効果が 2 つのカードの式の倍率（前→後。並べ方）:\n    ${two.join('\n    ')}`);
  const smallest = [...perRow].sort((a, b) => a.scale - b.scale).slice(0, 10);
  console.log(`import-revised-faces: 盤面用の素材を作りました（${set}。効果の面 ${out.scales.length} 枚、式の倍率 ${smallest[0].scale.toFixed(1)}〜${Math.max(...perRow.map((x) => x.scale)).toFixed(1)}）`);
  console.log(`  式の倍率が小さい順（読みにくい順）: ${smallest.map((x) => `${x.id} ${x.scale.toFixed(1)}`).join('、')}`);
}

/**
 * `--board-only`: 盤面用の素材だけを検査して作り直す（印刷の面のシート・文中アイコン・取り込みの記録の面の部分には触らない）。
 * @param {ReturnType<typeof parseArgs>} opts
 */
async function runBoardOnly(opts) {
  if (opts.set !== 'standard' && opts.set !== 'abyss') {
    console.error(`--set ${opts.set} は未対応です（standard か abyss）`);
    process.exit(2);
  }
  const source = path.resolve(/** @type {string} */ (opts.source));
  const textless = opts.textless ?? path.join(source, 'build/textless');
  const errors = /** @type {string[]} */ ([]);
  const fail = (/** @type {string} */ m) => errors.push(m);
  let commit = opts.sourceCommit;
  if (commit === undefined) {
    try {
      commit = execFileSync('git', ['-C', source, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim();
    } catch {
      console.error(`revision のコミットを読めません（git -C ${source} rev-parse HEAD）。git の外のときは --source-commit を渡してください`);
      process.exit(2);
    }
  }
  if (!/^[0-9a-f]{40}$/.test(commit)) fail(`revision のコミットが 40 桁の 16 進数ではありません: ${commit}`);
  const registry = JSON.parse(readFileSync(opts.registry, 'utf8'));
  const layout = JSON.parse(readFileSync(path.join(textless, 'layout.json'), 'utf8'));
  const byType = new Map(registry.cards.map((/** @type {any} */ c) => [c.typeId, c]));
  /** @type {{ face: number, typeId: number, art?: number, id: string }[]} */
  const faces = [];
  if (opts.set === 'standard') {
    for (const range of FACE_RANGES) {
      const entry = /** @type {any} */ (byType.get(range.typeId));
      for (let n = 0; n < range.count; n++) {
        const art = n + 1;
        faces.push({ face: range.first + n, typeId: range.typeId, art, id: range.count === 1 ? entry.lastId : `${entry.lastId}-${entry.key === 'crew' ? String(art).padStart(2, '0') : art}` });
      }
    }
  } else {
    for (const range of ABYSS_FACE_RANGES) faces.push({ face: range.first, typeId: range.typeId, id: /** @type {any} */ (byType.get(range.typeId)).lastId });
  }
  const board = await planBoard({ set: opts.set, faces, source, textless, registry, layoutCards: layout.cards, fail });
  if (errors.length === 0) await checkArtMapping(board, fail);
  if (errors.length > 0) {
    console.error(`import-revised-faces（board）: 検査に失敗しました（${errors.length} 件）`);
    for (const e of errors) console.error(`  - ${e}`);
    process.exit(1);
  }
  console.log(`import-revised-faces（board・${opts.set}）: 検査 OK（原画 ${board.entries.length} 枚が面の絵と対応、効果の面 ${board.entries.filter((e) => e.hasPanel).length} 枚の SVG から効果の行を取り出せる。revision ${commit.slice(0, 7)}）`);
  if (opts.check) {
    console.log('import-revised-faces: --check のため、何も書きません');
    return;
  }
  const backFile = path.join(source, 'build/png/back/drift.png');
  await writeBoard(opts, board, { source, textless, commit, backFile: opts.set === 'standard' ? backFile : undefined });
  if (opts.finalCheck) {
    const ok = await checkSprites({ out: opts.out, manifest: opts.manifest });
    if (!ok) process.exit(1);
  }
}

/** マニフェストの board の 1 組分（シートの寸法・裏面・所属のアイコン・効果の面が空のカード） */
function boardManifest(/** @type {any} */ out) {
  return {
    ...(out.back === undefined ? {} : { back: out.back }),
    ...(out.symbols === undefined ? {} : { symbols: out.symbols }),
    sheets: out.sheets,
    panelEmpty: out.panelEmpty,
  };
}

const phpString = (/** @type {string} */ s) => `'${s.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
const phpFloat = (/** @type {number} */ n) => (Number.isInteger(n) ? n.toFixed(1) : String(n));

const readJsonIfExists = (/** @type {string} */ file) => {
  try {
    return JSON.parse(readFileSync(file, 'utf8'));
  } catch {
    return null;
  }
};

const faceLine = (/** @type {number} */ typeId, /** @type {number} */ first) => `        ${typeId} => ${first},`;

/** @param {Map<number, { text: string, row: number, x: number, y: number, size: number }[]>} words */
function wordLinesOf(words) {
  return [...words].sort((p, q) => p[0] - q[0]).map(([typeId, ws]) => {
    const items = ws.map((w) => `['text' => ${phpString(w.text)}, 'row' => ${w.row}, 'x' => ${phpFloat(w.x)}, 'y' => ${phpFloat(w.y)}, 'size' => ${phpFloat(w.size)}]`);
    return `        ${typeId} => [${items.join(', ')}],`;
  });
}

/**
 * 既存の FaceCells.php を、STANDARD の部分（typeId < 1000）と ABYSS の部分（typeId >= 1000）に分けて読む。
 * 片方の取り込みがもう片方の行を 1 字も変えないようにするため（019 §3.8「追記だけ」）。
 * @param {string} php
 */
function readFaceCellsParts(php) {
  const block = (/** @type {string} */ name) => (new RegExp(`private const ${name} = \\[\\n([\\s\\S]*?)\\n    \\];`).exec(php)?.[1] ?? '').split('\n').filter((l) => /^ {8}\d+ => /.test(l));
  const isAbyss = (/** @type {string} */ l) => Number(/^ {8}(\d+)/.exec(l)?.[1]) >= ABYSS_TYPE_FIRST - 1;
  const faces = block('FACES');
  const words = block('WORDS');
  const boardWords = block('BOARD_WORDS');
  return {
    commit: /取り込んだ revision のコミット: ([0-9a-f]{40})/.exec(php)?.[1] ?? null,
    abyssCommit: /ABYSS（typeId 1001 以降）の取り込み元の revision のコミット: ([0-9a-f]{40})/.exec(php)?.[1] ?? null,
    faceLines: faces.filter((l) => !isAbyss(l)),
    wordLines: words.filter((l) => !isAbyss(l)),
    abyssFaceLines: faces.filter(isAbyss),
    abyssWordLines: words.filter(isAbyss),
    boardWordLines: boardWords.filter((l) => !isAbyss(l)),
    abyssBoardWordLines: boardWords.filter(isAbyss),
  };
}

/**
 * Material/FaceCells.php の中身（typeId → face と語。019 §3.3・§4.9。盤面用の語は 023 §5）。
 * @param {{ commit: string, faceLines: string[], wordLines: string[], boardWordLines: string[], abyssCommit: string | null, abyssFaceLines: string[], abyssWordLines: string[], abyssBoardWordLines: string[] }} p
 */
function faceCellsPhp(p) {
  const lines = [...p.faceLines, ...p.abyssFaceLines];
  const wordLines = [...p.wordLines, ...p.abyssWordLines];
  const boardWordLines = [...p.boardWordLines, ...p.abyssBoardWordLines];
  const abyssHeader = p.abyssCommit === null ? '' : `\n// ABYSS（typeId 1001 以降）の取り込み元の revision のコミット: ${p.abyssCommit}（同じ記録の sets.abyss）`;
  return `<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength
// 生成物。手で編集しない。\`node scripts/import-revised-faces.mjs --source <revision のチェックアウト>\` で作る（019 §3.3）。
// 取り込んだ revision のコミット: ${p.commit}（scripts/data/revised-source.json に面ごとの SHA-256 がある）${abyssHeader}

namespace Bga\\Games\\MinimumJourney\\Material;

/**
 * カードの絵（スプライトのセル。face index）と、画像に重ねる語の値（019 §3.3・§4.9）。
 * セルの番号は 019 §3.2 の固定の並びで、追記だけにする。印刷の ID が付け替わっても動かない。
 */
final class FaceCells
{
    /** 裏面の face index */
    public const BACK = ${FACE_BACK};

    /** @var array<int, int> typeId => 絵柄 1 の face index（国旗・乗組員・初期探査船は絵柄の数だけ連続したセル） */
    private const FACES = [
${lines.join('\n')}
    ];

    /** @var array<int, list<array{text: string, row: int, x: float, y: float, size: float}>> typeId => 語（効果アイコンの式の中の字。中心 x・y と大きさは設計寸法 756×1056 の px） */
    private const WORDS = [
${wordLines.join('\n')}
    ];

    /** @var array<int, list<array{text: string, row: int, x: float, y: float, size: float}>> typeId => 盤面用の語（盤面の面の効果の面に重ねる字。単位は盤面の面 400×480。x・y は字の中心、size は字の大きさ。023 §5） */
    private const BOARD_WORDS = [
${boardWordLines.join('\n')}
    ];

    /**
     * typeId の絵柄 1 の face index。絵柄違いは \`face + (art - 1)\`。未知の typeId は null。
     */
    public static function face(int $typeId): ?int
    {
        return self::FACES[$typeId] ?? null;
    }

    /**
     * @return list<array{text: string, row: int, x: float, y: float, size: float}> 語（無いカードは空）
     */
    public static function words(int $typeId): array
    {
        return self::WORDS[$typeId] ?? [];
    }

    /**
     * 盤面の面（幅 400 × 高さ 480 の単位。023 §5）に重ねる語。x・y は字の中心（大文字の高さの中心）、size は字の大きさ（同じ単位）。
     *
     * @return list<array{text: string, row: int, x: float, y: float, size: float}> 語（無いカードは空）
     */
    public static function boardWords(int $typeId): array
    {
        return self::BOARD_WORDS[$typeId] ?? [];
    }
}
`;
}

/** 取り込み元の git の HEAD にコミット済みのファイルの内容。git の外（テスト）は作業ツリーのファイル */
function committedText(/** @type {string} */ source, /** @type {string} */ rel) {
  try {
    return execFileSync('git', ['-C', source, 'show', `HEAD:${rel}`], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 64 * 1024 * 1024 });
  } catch {
    return readFileSync(path.join(source, rel), 'utf8');
  }
}

// ---- ABYSS の取り込み（022 §3-2。I-60） ----

/**
 * @param {ReturnType<typeof parseArgs>} opts
 */
async function runAbyss(opts) {
  const source = path.resolve(/** @type {string} */ (opts.source));
  const textless = opts.textless ?? path.join(source, 'build/textless');
  const errors = [];
  const fail = (/** @type {string} */ message) => errors.push(message);
  const need = (/** @type {string} */ file) => {
    if (!existsSync(file)) {
      console.error(`入力が見つかりません: ${file}`);
      process.exit(2);
    }
    return file;
  };
  let commit = opts.sourceCommit;
  if (commit === undefined) {
    try {
      commit = execFileSync('git', ['-C', source, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim();
    } catch {
      console.error(`revision のコミットを読めません（git -C ${source} rev-parse HEAD）。git の外のときは --source-commit を渡してください`);
      process.exit(2);
    }
  }
  if (!/^[0-9a-f]{40}$/.test(commit)) fail(`revision のコミットが 40 桁の 16 進数ではありません: ${commit}`);

  const registry = JSON.parse(readFileSync(need(opts.registry), 'utf8'));
  const abyssCards = registry.cards.filter((/** @type {any} */ c) => c.set === 'abyss');
  const prevRecord = readJsonIfExists(opts.sourceJson);
  const standardCommon = prevRecord?.sets?.standard?.layoutCommon;
  if (standardCommon === undefined) fail('revised-source.json に sets.standard.layoutCommon がありません（先に STANDARD を取り込んでください）');

  // ---- 期待する面の一覧（登録簿の ABYSS の順 = typeId 1001〜1056 = A101〜A156） ----
  /** @type {{ face: number, typeId: number, id: string, file: string }[]} */
  const faces = [];
  if (abyssCards.length !== ABYSS_FACE_COUNT) fail(`登録簿の ABYSS が ${abyssCards.length} 枚です（想定 ${ABYSS_FACE_COUNT}）`);
  for (const [i, range] of ABYSS_FACE_RANGES.entries()) {
    const entry = abyssCards[i];
    if (entry === undefined) continue;
    // face index は登録簿の typeId の順（STANDARD の漂流カードと同じ。印刷の ID の順ではない。ID は付け替わっている）
    const id = entry.lastId;
    if (entry.typeId !== range.typeId) fail(`登録簿の ABYSS の ${i + 1} 番目の typeId が ${entry.typeId} です（想定 ${range.typeId}）`);
    if (!/^A1(0[1-9]|[1-4]\d|5[0-6])$/.test(id)) fail(`登録簿の typeId ${entry.typeId} の lastId が ${id} です（A101〜A156 のはず）`);
    faces.push({ face: range.first, typeId: range.typeId, id, file: path.join(textless, 'abyss', `${id}.png`) });
  }
  if (new Set(faces.map((f) => f.id)).size !== faces.length) fail('登録簿の ABYSS の lastId に重複があります');
  const wantNames = faces.map((f) => `${f.id}.png`).sort();
  const gotNames = list(need(path.join(textless, 'abyss')), '.png');
  const missing = wantNames.filter((n) => !gotNames.includes(n));
  const extra = gotNames.filter((n) => !wantNames.includes(n));
  if (gotNames.length !== ABYSS_FACE_COUNT || missing.length > 0 || extra.length > 0) fail(`abyss/ の PNG が ${gotNames.length} 枚で、登録簿と一致しません。欠け: [${missing}] 余り: [${extra}]`);

  // ---- layout.json の領域 ----
  const layout = JSON.parse(readFileSync(need(path.join(textless, 'layout.json')), 'utf8'));
  const cards = layout.cards ?? {};
  const layoutKeys = Object.keys(cards).filter((k) => cards[k].part === 'abyss').sort();
  const wantKeys = faces.map((f) => f.id).sort();
  if (JSON.stringify(layoutKeys) !== JSON.stringify(wantKeys)) fail(`layout.json の cards（abyss）のキーが A101〜A156 と一致しません。欠け: [${wantKeys.filter((k) => !layoutKeys.includes(k))}] 余り: [${layoutKeys.filter((k) => !wantKeys.includes(k))}]`);

  // ---- layout.json と、コミット済みの CSV の一致（カード名・効果文。022 §3-1） ----
  const enRows = new Map(parseCsvObjects(committedText(source, 'data/en/cards.csv')).map((r) => [r.id, r]));
  const v2Rows = new Map(parseCsvObjects(committedText(source, 'data/cards_v2.csv')).filter((r) => r.ext === 'ABYSS').map((r) => [r.id, r]));
  if (v2Rows.size !== ABYSS_FACE_COUNT || wantKeys.some((k) => !v2Rows.has(k))) fail(`cards_v2.csv（コミット済み）の ABYSS が A101〜A156 の ${ABYSS_FACE_COUNT} 枚ではありません（${v2Rows.size} 枚）`);
  const tokens = new Set();
  for (const id of wantKeys) {
    const card = cards[id];
    const en = enRows.get(id);
    const v2 = v2Rows.get(id);
    if (card === undefined) continue;
    if (en === undefined) {
      fail(`data/en/cards.csv（コミット済み）に ${id} がありません`);
      continue;
    }
    if (card.name?.en !== en.name) fail(`${id}: カード名が違います。画像 ${JSON.stringify(card.name?.en)} / CSV ${JSON.stringify(en.name)}`);
    if ((card.text1?.en ?? '') !== en.e1) fail(`${id}: 効果文 1 が違います。画像 ${JSON.stringify(card.text1?.en)} / CSV ${JSON.stringify(en.e1)}`);
    if ((card.text2?.en ?? '') !== en.e2) fail(`${id}: 効果文 2 が違います。画像 ${JSON.stringify(card.text2?.en)} / CSV ${JSON.stringify(en.e2)}`);
    if (v2 !== undefined) {
      if ((v2.e1 !== '') !== (card.text1 !== undefined)) fail(`${id}: cards_v2.csv の e1 の有無と画像の効果文 1 の有無が違います`);
      if ((v2.e2 !== '') !== (card.text2 !== undefined)) fail(`${id}: cards_v2.csv の e2 の有無と画像の効果文 2 の有無が違います`);
    }
    for (const col of [en.e1, en.e2]) for (const m of col.matchAll(/\[(\w+)\]/g)) tokens.add(m[1]);
  }
  for (const t of tokens) if (!INLINE_ICON_NAMES.includes(t)) fail(`ABYSS の効果文のトークン [${t}] が INLINE_ICON_NAMES にありません（文中アイコンのシートに無い）`);

  // ---- 共通の値（STANDARD の記録と同じこと。022 §3-5） ----
  /** @type {Record<string, { color: string, halo: string }>} */
  const affColors = {};
  const rectOf = (/** @type {any} */ r) => ({ x: r.x, y: r.y, w: r.w, h: r.h, mid_y: r.mid_y, align: r.align });
  for (const id of wantKeys) {
    const card = cards[id];
    if (card === undefined) continue;
    for (const k of ['name', 'text1', 'text2', 'flavor']) {
      if (card[k] === undefined) {
        if (k === 'name' || k === 'flavor') fail(`layout.json ${id}: ${k} がありません`);
        continue;
      }
      if (standardCommon !== undefined && JSON.stringify(standardCommon[k]) !== JSON.stringify(rectOf(card[k]))) fail(`layout.json ${id}: ${k} の矩形が STANDARD の共通の値と違います`);
    }
    if (card.text1 !== undefined && card.text2 !== undefined && card.text1.y + card.text1.h > card.text2.y) fail(`layout.json ${id}: 効果文の 2 段が重なっています`);
    if (card.text2 !== undefined && card.text1 === undefined) fail(`layout.json ${id}: text2 だけがあります`);
    if ((card.aff_names ?? []).length === 0) fail(`layout.json ${id}: 所属名がありません（ABYSS は全 56 枚にあるはず）`);
    for (const a of card.aff_names ?? []) {
      const r = { x: a.x, y: a.y, w: a.w, h: a.h, baseline_y: a.baseline_y, size_px: a.size_px, letter_spacing_px: a.letter_spacing_px, halo_px: a.halo_px };
      if (standardCommon !== undefined && JSON.stringify(standardCommon.aff) !== JSON.stringify(r)) fail(`layout.json ${id}: 所属名の位置・大きさが STANDARD の共通の値と違います`);
      const prev = affColors[a.s];
      if (prev === undefined) affColors[a.s] = { color: a.color, halo: a.halo_color };
      else if (prev.color !== a.color || prev.halo !== a.halo_color) fail(`layout.json ${id}: 所属 ${a.s} の色が他のカードと違います`);
    }
    for (const w of card.words ?? []) {
      if (!WORD_KINDS.has(w.s)) fail(`layout.json ${id}: 語 ${JSON.stringify(w.s)} は想定の 10 種に入っていません`);
      if (!(w.size_px > 0) || w.center_x < 0 || w.center_x > IMAGE.w || w.mid_y < 0 || w.mid_y > IMAGE.h) fail(`layout.json ${id}: 語の位置・大きさが画像の外です`);
      if (standardCommon !== undefined && w.color !== standardCommon.styles?.word?.color) fail(`layout.json ${id}: 語の色が STANDARD と違います`);
    }
    if ((card.words ?? []).length > 1) fail(`layout.json ${id}: 語が 2 つ以上あります（1 枚に 1 つの想定）`);
  }

  // ---- 寸法・形式 ----
  for (const f of faces) {
    if (!existsSync(f.file)) continue;
    const meta = await sharp(f.file).metadata();
    if (meta.width !== IMAGE.w || meta.height !== IMAGE.h) fail(`${f.id}.png の寸法が ${meta.width}x${meta.height} です（想定 ${IMAGE.w}x${IMAGE.h}）`);
    if (meta.format !== 'png' || meta.channels !== 4 || !meta.hasAlpha) fail(`${f.id}.png が RGBA の PNG ではありません（${meta.format}・${meta.channels} チャンネル）`);
  }

  // ---- 文字が残っていないこと（STANDARD と同じ方法。比較相手は build/png/en/abyss） ----
  /** @type {Record<string, number[]>} */
  const stds = { name: [], text1: [], text2: [], flavor: [] };
  /** @type {Map<string, Record<string, number>>} */
  const cardStd = new Map();
  /** @type {Record<string, number>} */
  const minRemoved = {};
  let maxOutside = 0;
  if (errors.length === 0) {
    for (const f of faces) {
      const enFile = path.join(source, 'build/png/en/abyss', `${f.id}.png`);
      if (!existsSync(enFile)) {
        fail(`文字入りの画像がありません（文字が残っていないことの検査の比較相手）: build/png/en/abyss/${f.id}.png`);
        continue;
      }
      const a = await sharp(f.file).raw().toBuffer();
      const b = await sharp(enFile).raw().toBuffer();
      if (a.length !== b.length) {
        fail(`${f.id}.png と文字入りの画像の寸法が違います`);
        continue;
      }
      const card = cards[f.id];
      const regions = textRegions(card);
      const { insideCount, outside, first } = diffCounts(a, b, regions);
      maxOutside = Math.max(maxOutside, outside);
      if (outside > 0) fail(`${f.id}.png: 文字の領域の外に、文字入りの画像との差が ${outside} 画素あります（最初は (${first}）。絵や枠が文字なし以外の変更をされています。画像の書き出しの時期がずれている疑い）`);
      for (const [kind] of regions) {
        const n = insideCount[kind] ?? 0;
        minRemoved[kind] = Math.min(minRemoved[kind] ?? Infinity, n);
        if (n < MIN_REMOVED_PIXELS[/** @type {keyof typeof MIN_REMOVED_PIXELS} */ (kind)]) fail(`${f.id}.png: ${kind} の領域で文字入りとの差が ${n} 画素しかありません（文字が消えていない疑い）`);
      }
      /** @type {Record<string, number>} */
      const std = {};
      for (const k of Object.keys(stds)) {
        if (card[k] === undefined) continue;
        const sd = lumaStd(a, card[k]);
        stds[k].push(sd);
        std[k] = sd;
      }
      cardStd.set(f.id, std);
    }
    for (const [id, std] of cardStd) {
      for (const [k, sd] of Object.entries(std)) {
        const limit = median(stds[k]) * STD_FACTOR + STD_SLACK;
        if (sd > limit) fail(`${id}.png: ${k} の領域の輝度のばらつき ${sd.toFixed(1)} が中央値 ${median(stds[k]).toFixed(1)} を超えています（文字が残っている疑い）`);
      }
    }
  }

  // ---- 盤面用の素材の入力（原画・面の SVG・絵の対応。023 §5） ----
  const board = opts.board ? await planBoard({ set: 'abyss', faces, source, textless, registry, layoutCards: cards, fail }) : null;
  if (board !== null && errors.length === 0) await checkArtMapping(board, fail);

  if (errors.length > 0) {
    console.error(`import-revised-faces（abyss）: 検査に失敗しました（${errors.length} 件）`);
    for (const e of errors) console.error(`  - ${e}`);
    process.exit(1);
  }
  console.log(`import-revised-faces（abyss）: 検査 OK（面 ${faces.length}、revision ${commit.slice(0, 7)}。layout.json と CSV のカード名・効果文が ${faces.length} 枚とも一致）`);
  if (board !== null) console.log(`  盤面用の素材: 原画 ${board.entries.length} 枚が面の絵と対応、効果の面 ${board.entries.length} 枚の SVG から効果の行を取り出せる`);
  console.log(`  文字の領域の外の差: 最大 ${maxOutside} 画素。領域の中で文字が消えた画素の最小: ${Object.entries(minRemoved).map(([k, v]) => `${k} ${v}`).join('、')}`);
  console.log(`  領域の輝度のばらつき（中央値）: ${Object.entries(stds).map(([k, v]) => `${k} ${median(v).toFixed(1)}`).join('、')}`);
  if (opts.check) {
    console.log('import-revised-faces: --check のため、何も書きません');
    return;
  }

  // ---- 出力（STANDARD のシートには触らない） ----
  const faceFiles = new Map(faces.map((f) => [f.face, f.file]));
  const tiers = await buildAbyssSprites(faceFiles, opts.out, opts.quality);

  const manifest = readJsonIfExists(opts.manifest);
  if (manifest === null) throw new Error(`マニフェストを読めません: ${opts.manifest}（先に STANDARD を取り込んでください）`);
  /** @type {Record<string, any>} */
  const manifestFaces = {};
  for (let face = ABYSS_FACE_FIRST; face < ABYSS_FACE_FIRST + ABYSS_FACE_COUNT; face++) {
    manifestFaces[face] = {};
    for (const tier of /** @type {const} */ (['base', 'zoom'])) {
      const { sheet, col, row } = abyssFaceCell(face, tier);
      manifestFaces[face][tier] = { sheet, col, row };
    }
  }
  manifest.abyss = { source: { first: ABYSS_FACE_FIRST, count: ABYSS_FACE_COUNT }, tiers, faces: manifestFaces };
  writeFileSync(opts.manifest, `${JSON.stringify(manifest, null, 2)}\n`);

  const hashLine = (/** @type {string} */ file, /** @type {string} */ name) => `${sha(readFileSync(file))}  ${name}`;
  const abyssRecord = {
    source: { commit, importedAt: opts.date ?? new Date().toISOString().slice(0, 10) },
    faces: faces.map((f) => hashLine(f.file, `abyss/${f.id}.png`)),
    layout: [hashLine(path.join(textless, 'layout.json'), 'layout.json')],
    layoutCommon: { affColors },
    ...(prevRecord.sets.abyss?.board === undefined ? {} : { board: prevRecord.sets.abyss.board }),
  };
  if (prevRecord.sets.abyss !== undefined && opts.date === undefined) {
    const same = JSON.stringify({ ...prevRecord.sets.abyss, source: { ...prevRecord.sets.abyss.source, importedAt: '' } }) === JSON.stringify({ ...abyssRecord, source: { ...abyssRecord.source, importedAt: '' } });
    if (same) abyssRecord.source.importedAt = prevRecord.sets.abyss.source.importedAt;
  }
  prevRecord.sets.abyss = abyssRecord;
  writeFileSync(opts.sourceJson, `${JSON.stringify(prevRecord, null, 2)}\n`);

  /** @type {Map<number, { text: string, row: number, x: number, y: number, size: number }[]>} */
  const words = new Map();
  for (const f of faces) {
    const w = cards[f.id].words ?? [];
    if (w.length > 0) words.set(f.typeId, w.map((/** @type {any} */ x) => ({ text: x.s, row: x.row, x: x.center_x, y: x.mid_y, size: x.size_px })));
  }
  const prevParts = readFaceCellsParts(readFileSync(need(opts.cellsOut), 'utf8'));
  if (prevParts.commit === null) throw new Error('FaceCells.php の STANDARD のコミットを読めません');
  writeFileSync(opts.cellsOut, faceCellsPhp({
    commit: prevParts.commit,
    faceLines: prevParts.faceLines,
    wordLines: prevParts.wordLines,
    boardWordLines: prevParts.boardWordLines,
    abyssCommit: commit,
    abyssFaceLines: ABYSS_FACE_RANGES.map((r) => faceLine(r.typeId, r.first)),
    abyssWordLines: wordLinesOf(words),
    abyssBoardWordLines: prevParts.abyssBoardWordLines,
  }));

  if (board !== null) await writeBoard(opts, board, { source, textless, commit, backFile: undefined });

  if (opts.finalCheck) {
    const ok = await checkSprites({ out: opts.out, manifest: opts.manifest });
    if (!ok) process.exit(1);
  }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  let opts;
  try {
    opts = parseArgs(process.argv.slice(2));
  } catch (e) {
    console.error(`import-revised-faces: ${e.message}`);
    process.exit(2);
  }
  run(opts).catch((e) => {
    console.error(`import-revised-faces: ${e.message}`);
    process.exit(1);
  });
}
