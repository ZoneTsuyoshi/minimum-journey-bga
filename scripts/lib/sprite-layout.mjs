// スプライトの並び順の規則（仕様書 019 §3）。build-sprites.mjs・import-revised-faces.mjs・check-sprites.mjs が共用する純関数と定数。
// 副作用（ファイル読み書き）は持たない。Game.js の SHEETS と同じ値を持ち、check-sprites.mjs が突き合わせる。
//
// セルの番号（face index）は 019 §3.2 の固定の並びで、**追記だけ**にする（一度出したら動かさない）。
// 印刷の ID が付け替わっても face index は動かない（typeId から決まる。019 §3.3）。

/** 面の数（STANDARD の 79 面 + 裏面）。ABYSS は 80 から追記する（5C。019 §3.8） */
export const FACE_COUNT = 80;
/** 裏面の face index */
export const FACE_BACK = 27;

/**
 * typeId（018 の登録簿）→ face index の割り当て。絵柄違い（国旗・乗組員・初期探査船）は連続したセルで、先頭と枚数を持つ。
 * `key` は scripts/card-registry.json の key と一致しなければならない（取り込みが検査する）。
 * @type {{ typeId: number, key: string, first: number, count: number }[]}
 */
export const FACE_RANGES = [
  { typeId: 1, key: 'flag', first: 0, count: 6 },
  { typeId: 2, key: 'crew', first: 6, count: 12 },
  { typeId: 3, key: 'starter_ship', first: 18, count: 6 },
  { typeId: 56, key: 'unknown', first: 24, count: 1 },
  { typeId: 57, key: 'safe_voyage_charm', first: 25, count: 1 },
  { typeId: 58, key: 'ward_charm', first: 26, count: 1 },
  // 28〜79: 漂流カード 52 枚。登録簿の typeId 4〜55 の順（印刷の ID の順ではない）
  ...Array.from({ length: 52 }, (_, i) => ({ typeId: i + 4, key: '', first: 28 + i, count: 1 })),
];

/** 絵柄違いの枚数（国旗 6・乗組員 12・初期探査船 6）。typeId → 枚数 */
export const ART_COUNTS = new Map(FACE_RANGES.filter((r) => r.count > 1).map((r) => [r.typeId, r.count]));

/** セルの寸法（019 §3.4） */
export const CELLS = {
  base: { w: 300, h: 419 },
  zoom: { w: 400, h: 559 },
};

/**
 * シートの分け方（019 §3.4）。`set` は取り込みの単位（standard。5C で abyss を足す）。
 * 各シートは face index の連続した範囲 [first, first + count) を、cols 列で左上から行ごとに詰める。
 */
export const SHEET_PLAN = {
  base: {
    cell: CELLS.base,
    sheets: [
      { name: 'start', set: 'standard', file: 'cards_start.webp', first: 0, count: 28, cols: 6, rows: 5 },
      { name: 'drift_a', set: 'standard', file: 'cards_drift_a.webp', first: 28, count: 26, cols: 13, rows: 2 },
      { name: 'drift_b', set: 'standard', file: 'cards_drift_b.webp', first: 54, count: 26, cols: 13, rows: 2 },
    ],
  },
  zoom: {
    cell: CELLS.zoom,
    sheets: [
      { name: 'start', set: 'standard', file: 'cards_zoom_start.webp', first: 0, count: 28, cols: 6, rows: 5 },
      { name: 'drift_a', set: 'standard', file: 'cards_zoom_drift_a.webp', first: 28, count: 26, cols: 6, rows: 5 },
      { name: 'drift_b', set: 'standard', file: 'cards_zoom_drift_b.webp', first: 54, count: 26, cols: 6, rows: 5 },
    ],
  },
};

// ---- ABYSS（5C。022 §3-2）。STANDARD の face index・シート・faceCell の規則は変えず、追記だけにする（019 §3.8） ----

/** ABYSS の face index は 80 から 56 面（A101〜A156。登録簿の ABYSS の順＝typeId 1001〜1056 の順） */
export const ABYSS_FACE_FIRST = 80;
export const ABYSS_FACE_COUNT = 56;
export const ABYSS_TYPE_FIRST = 1001;
/** typeId → face index の割り当て（ABYSS。1 枚 1 面） */
export const ABYSS_FACE_RANGES = Array.from({ length: ABYSS_FACE_COUNT }, (_, i) => ({
  typeId: ABYSS_TYPE_FIRST + i, key: '', first: ABYSS_FACE_FIRST + i, count: 1,
}));

/**
 * ABYSS のシート。`img/abyss/`（サブフォルダは BGA が先読みしない。022 §3-3）。base・zoom とも 2 枚（7 列×4 行）。
 * 1 枚 2 MB 以下の目安のため、56 面を 28 面ずつに分ける。
 */
export const ABYSS_SHEET_PLAN = {
  base: {
    cell: CELLS.base,
    sheets: [
      { name: 'abyss_a', set: 'abyss', file: 'abyss/cards_abyss_a.webp', first: 80, count: 28, cols: 7, rows: 4 },
      { name: 'abyss_b', set: 'abyss', file: 'abyss/cards_abyss_b.webp', first: 108, count: 28, cols: 7, rows: 4 },
    ],
  },
  zoom: {
    cell: CELLS.zoom,
    sheets: [
      { name: 'abyss_a', set: 'abyss', file: 'abyss/cards_zoom_abyss_a.webp', first: 80, count: 28, cols: 7, rows: 4 },
      { name: 'abyss_b', set: 'abyss', file: 'abyss/cards_zoom_abyss_b.webp', first: 108, count: 28, cols: 7, rows: 4 },
    ],
  },
};

/**
 * ABYSS の face index → シート・列・行。範囲外は例外。
 * @param {number} faceIndex
 * @param {'base'|'zoom'} tier
 */
export function abyssFaceCell(faceIndex, tier) {
  const plan = ABYSS_SHEET_PLAN[tier];
  if (plan === undefined) throw new Error(`未知の解像度: ${tier}`);
  for (const sheet of plan.sheets) {
    if (faceIndex >= sheet.first && faceIndex < sheet.first + sheet.count) {
      const n = faceIndex - sheet.first;
      return { sheet: sheet.name, file: sheet.file, col: n % sheet.cols, row: Math.floor(n / sheet.cols) };
    }
  }
  throw new Error(`未知の ABYSS の face index: ${faceIndex}`);
}

/** シートの寸法（px） */
export function sheetSize(tier, sheet) {
  const cell = SHEET_PLAN[tier].cell;
  return { w: sheet.cols * cell.w, h: sheet.rows * cell.h };
}

/**
 * face index → 指定解像度でのシート・列・行。範囲外は例外（JS 側は裏面にする）。
 * @param {number} faceIndex
 * @param {'base'|'zoom'} tier
 * @returns {{sheet: string, file: string, col: number, row: number}}
 */
export function faceCell(faceIndex, tier) {
  const plan = SHEET_PLAN[tier];
  if (plan === undefined) throw new Error(`未知の解像度: ${tier}`);
  if (!Number.isInteger(faceIndex)) throw new Error(`face index が整数ではありません: ${faceIndex}`);
  for (const sheet of plan.sheets) {
    if (faceIndex >= sheet.first && faceIndex < sheet.first + sheet.count) {
      const n = faceIndex - sheet.first;
      return { sheet: sheet.name, file: sheet.file, col: n % sheet.cols, row: Math.floor(n / sheet.cols) };
    }
  }
  throw new Error(`未知の face index: ${faceIndex}`);
}

/**
 * typeId と絵柄（1 始まり。絵柄のないカードは 0 か 1）→ face index。未知の typeId は null。
 * @param {number} typeId
 * @param {number} [art]
 * @returns {number | null}
 */
export function faceIndexOf(typeId, art = 1) {
  const range = FACE_RANGES.find((r) => r.typeId === typeId);
  if (range === undefined) return null;
  const offset = Math.min(Math.max(art, 1), range.count) - 1;
  return range.first + offset;
}

// ---- 盤面用の素材（023 §5。I-71）。盤面のカードは、印刷の面の縮小ではなく、BGA 用に組み直した面（幅 400 × 高さ 480 の単位）にする ----
//
// 絵（原画。3:2）・効果の面（発動条件のタイルと式のタイル。語は抜く）・裏面・所属のアイコンの 4 種類。
// セルの番号 = face index − そのシートの first（左上から右へ、次に下へ。例外は BOARD_PANEL_EXTRA_CELLS）。クライアント（I-58）はこの表を読む。

/** 盤面用の面の単位（幅 × 高さ。縦横比 1:1.2） */
export const BOARD_FACE = { w: 400, h: 480 };
/** 絵のセル（420×280。原画を中央で 3:2 に合わせて縮めたもの） */
export const BOARD_ART_CELL = { w: 420, h: 280 };
/** 効果の面のセル（面の単位 280×205 の 2 倍） */
export const BOARD_PANEL_CELL = { w: 560, h: 410 };
/** 面の中の効果の面の左上（面の単位）。語の座標（boardWords）はこの位置を前提に出す */
export const BOARD_PANEL_ORIGIN = { x: 109, y: 269 };
/** 裏面（1:1.2 に中央で切った 1 枚） */
export const BOARD_BACK = { file: 'card_back.webp', w: 440, h: 528 };
/** 所属のアイコン。112×112 を 8 列 × 1 行。順は固定（追記だけ） */
export const BOARD_SYMBOLS = {
  file: 'card_symbols.webp', cell: 112, cols: 8, rows: 1,
  order: ['EARTH', 'SOLAR_SYSTEM', 'MILKY_WAY', 'VIRGO_CLUSTER', 'LANIAKEA', 'UNKNOWN', 'AMULET', 'ABYSS'],
};

/**
 * 盤面用のシート。`kind` は art（絵）か panel（効果の面）、`set` は取り込みの単位（import:faces の --set）。
 * 絵は STANDARD の face 0〜79（27 = 裏面の番号は空）と ABYSS の face 80〜135。効果の面は、効果のある面（効果の無いカードのセルは透明）。
 * STANDARD の効果の面は、漂流カード face 28〜79 がセル face − 28（0〜51）、例外としてお守り 2 種（face 25・26）がセル 52・53（BOARD_PANEL_EXTRA_CELLS）。
 * セル 54・55 は空き。国旗・乗組員・初期探査船・未確認帯域（face 0〜24）には効果が無いので、シートに無い（boardCell('panel', 0〜24) は例外）。
 */
export const BOARD_SHEETS = [
  { name: 'art', kind: 'art', set: 'standard', file: 'cards_art.webp', first: 0, count: 80, cols: 9, rows: 9, cell: BOARD_ART_CELL },
  { name: 'art_abyss', kind: 'art', set: 'abyss', file: 'abyss/cards_art_abyss.webp', first: 80, count: 56, cols: 8, rows: 7, cell: BOARD_ART_CELL },
  { name: 'panel', kind: 'panel', set: 'standard', file: 'cards_panel.webp', first: 28, count: 56, cols: 7, rows: 8, cell: BOARD_PANEL_CELL },
  { name: 'panel_abyss', kind: 'panel', set: 'abyss', file: 'abyss/cards_panel_abyss.webp', first: 80, count: 56, cols: 7, rows: 8, cell: BOARD_PANEL_CELL },
];

/** 効果の面のシートで、face − first の規則に従わない例外（face → セルの番号）。STANDARD のお守り 2 種（face 25 = Safe Voyage Charm、26 = Ward Charm） */
export const BOARD_PANEL_EXTRA_CELLS = /** @type {Record<number, number>} */ ({ 25: 52, 26: 53 });

/**
 * face が盤面用のシートのどのセルか（セルの番号。範囲外は null）。効果の面の STANDARD だけ、BOARD_PANEL_EXTRA_CELLS の例外がある。
 * @param {{ kind: string, set: string, first: number, count: number }} sheet
 * @param {number} face
 * @returns {number | null}
 */
export function boardCellIndex(sheet, face) {
  if (sheet.kind === 'panel' && sheet.set === 'standard' && face in BOARD_PANEL_EXTRA_CELLS) return BOARD_PANEL_EXTRA_CELLS[face];
  return face >= sheet.first && face < sheet.first + sheet.count && !(sheet.kind === 'panel' && sheet.set === 'standard' && face >= sheet.first + 52) ? face - sheet.first : null;
}

/** 盤面用のシートの実寸 */
export function boardSheetSize(/** @type {{ cols: number, rows: number, cell: { w: number, h: number } }} */ sheet) {
  return { w: sheet.cols * sheet.cell.w, h: sheet.rows * sheet.cell.h };
}

/**
 * face index → 盤面用のシートのセル。シートの範囲外（効果の面の無い初期カードなど）は例外。
 * @param {'art'|'panel'} kind
 * @param {number} faceIndex
 */
export function boardCell(kind, faceIndex) {
  if (!Number.isInteger(faceIndex)) throw new Error(`face index が整数ではありません: ${faceIndex}`);
  for (const sheet of BOARD_SHEETS) {
    if (sheet.kind !== kind) continue;
    const n = boardCellIndex(sheet, faceIndex);
    if (n === null) continue;
    return { sheet: sheet.name, file: sheet.file, col: n % sheet.cols, row: Math.floor(n / sheet.cols) };
  }
  throw new Error(`盤面用の ${kind} のシートに face ${faceIndex} がありません`);
}

// ---- 旧いアイコンのシート（初版の `data/icons/*.svg` から。パネルの記号・用語の札が使う。I-26 で mj-ti に切り替わるまで残す） ----

export const ICON_FILE = 'icons.webp';
/** SVG の viewBox の 1 単位 = 5 px（sharp の density 360 = 5 倍） */
export const ICON_SCALE = 5;
export const ICON_DENSITY = 360;

/** 記号セル 96×88 を 6 列×2 行（576×176）。ラベルセル 240×64 を 2 列×3 行（480×192）。全体 576×368 */
export const ICON_SYMBOL_CELL = { w: 96, h: 88, cols: 6, rows: 2 };
export const ICON_LABEL_CELL = { w: 240, h: 64, cols: 2, rows: 3 };
export const ICON_SHEET = { w: 576, h: 368 };

/** [出力名, 原本のファイル名（拡張子なし）]。並びがそのままセルの順序 */
export const ICON_SYMBOLS = [
  ['sym_earth', 'lv0'],
  ['sym_solar', 'lv1'],
  ['sym_galaxy', 'lv2'],
  ['sym_virgo', 'lv3'],
  ['sym_laniakea', 'lv4'],
  ['sym_unknown', 'lv6'],
  ['charm', 'ammulet'],
  ['power', 'power'],
  ['fame', 'fame'],
  ['cost', 'cost'],
  ['flag', 'flag'],
  ['crew', 'crew'],
];

export const ICON_LABELS = [
  ['tm_draw', 'ドロー時'],
  ['tm_explore', '探査時'],
  ['tm_exploring', '探査中'],
  ['tm_power_mod', '探査力変動'],
  ['tm_fame_mod', '名声変動'],
  ['tm_acquire', '獲得時'],
];

/** アイコン 18 点のセル位置（スプライト内の px）。 */
export function iconCells() {
  const out = {};
  ICON_SYMBOLS.forEach(([name, src], i) => {
    const c = ICON_SYMBOL_CELL;
    out[name] = { src, kind: 'symbol', x: (i % c.cols) * c.w, y: Math.floor(i / c.cols) * c.h, w: c.w, h: c.h };
  });
  const baseY = ICON_SYMBOL_CELL.rows * ICON_SYMBOL_CELL.h;
  ICON_LABELS.forEach(([name, src], i) => {
    const c = ICON_LABEL_CELL;
    out[name] = { src, kind: 'label', x: (i % c.cols) * c.w, y: baseY + Math.floor(i / c.cols) * c.h, w: c.w, h: c.h };
  });
  return out;
}

/** 文字なしの画像の寸法 = 文字の層の設計寸法（019 §4.2。Game.js の FACE_DESIGN と同じ） */
export const FACE_DESIGN = { w: 756, h: 1056 };

// ---- 文中アイコンのシート（019 §3.7。revision の build/textless/inline/*.svg 39 個） ----

export const INLINE_ICON_FILE = 'icons_inline.webp';
/** セル 64×64、8 列×5 行（512×320。40 セル）。可逆の WebP */
export const INLINE_ICON_CELL = 64;
export const INLINE_ICON_COLS = 8;
export const INLINE_ICON_ROWS = 5;
export const INLINE_ICON_SHEET = { w: INLINE_ICON_COLS * INLINE_ICON_CELL, h: INLINE_ICON_ROWS * INLINE_ICON_CELL };

/**
 * 文中アイコンの名前（icon_tokens.csv の en 列。SVG のファイル名）。並びがそのままセルの順序で、**追記だけ**にする。
 * 取り込みは inline/ の SVG の集合がこの一覧と一致することを検査する（足りない・余るは失敗）。
 */
export const INLINE_ICON_NAMES = [
  'Abyss', 'Amulet', 'Common', 'Cost', 'CostChange', 'Crew', 'Cube', 'Dice',
  'Docked', 'Earth', 'ExploreStart', 'Exploring', 'Fame', 'FameChange', 'Flag', 'FogToken',
  'Forbidden', 'Gold', 'Individual', 'Laniakea', 'LockToken', 'MilkyWay', 'OnAppraise', 'OnBanish',
  'OnDock', 'OnDraw', 'OnGain', 'OnReturn', 'Power', 'PowerChange', 'ReturnDock', 'Sanctuary',
  'Ship', 'Solar', 'Taboo', 'TesseraToken', 'Unknown', 'Virgo', 'Weight',
];

/** STANDARD の効果文に必ず要るトークン（019 §5.4）。取り込みが inline/ にあることを検査する */
export const INLINE_ICONS_REQUIRED = [
  'Power', 'Cost', 'Fame', 'Earth', 'Solar', 'MilkyWay', 'Virgo', 'Laniakea', 'Unknown', 'Amulet',
  'Flag', 'Crew', 'OnDraw', 'PowerChange', 'FameChange', 'Exploring', 'ExploreStart',
];

/** CSS のクラス名に使う名前（PowerChange → power-change） */
export function inlineIconClass(name) {
  return name.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();
}

/** 文中アイコンのセル（名前 → {col, row, x, y}） */
export function inlineIconCells() {
  /** @type {Record<string, {col: number, row: number, x: number, y: number}>} */
  const out = {};
  INLINE_ICON_NAMES.forEach((name, i) => {
    const col = i % INLINE_ICON_COLS;
    const row = Math.floor(i / INLINE_ICON_COLS);
    out[name] = { col, row, x: col * INLINE_ICON_CELL, y: row * INLINE_ICON_CELL };
  });
  return out;
}
