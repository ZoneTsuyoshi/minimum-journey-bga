// 盤面用カードの「効果の面」（発動条件のタイルと式のタイル）を、revision の面の SVG から組み直す（仕様書 023 §5。I-71）。
//
// 入力: <revision>/build/textless/html/<番号>.html（1 枚 1 つの <svg viewBox="0 0 63 88">。印刷の面のベクター。語は入っていない）。
// 出力: 1 枚の効果の面（280×205 の面の単位 × 2 = 560×410 px の透明な PNG）と、語の位置（boardWords）。
//
// 印刷の面の効果の行は、発動条件のタイル（アイコン・優先度の点）・式のタイル・効果文の箱が横に並ぶ。
// ここでは、印刷の枠・網点・継ぎ目を持ち込まず、中身（<g color><svg> のアイコン・<text> の数字・<path>・<circle>）だけを取り出して、
// 盤面用の濃い紺のタイルに、余白を詰めて最大の倍率で置き直す。語（FIRST・MIN など）は画像に焼かない（翻訳するため。位置だけをデータにする）。
//
// このファイルの純関数（行の取り出し・倍率の計算・語の座標・タイルの割り付け）は単体テストがある。Chrome を使う部分（描画・墨の範囲の測定）は
// `createRenderer()` に分けてあり、テストでは使わない。
/* global document, requestAnimationFrame -- page.evaluate に渡す関数は Chrome の中で動く */
import { readFileSync } from 'node:fs';
import { serialize, parseSvg } from './svg-tree.mjs';

// ---- 寸法（023 §5。面の単位 = 幅 400 × 高さ 480） ----

/** 面の単位での、効果の面の左上（面の中。右端 391・下端 471 の枠の内側） */
export const PANEL_ORIGIN = { x: 109, y: 269 };
/** 効果の面の大きさ（面の単位）と、シートの 1 単位あたりの px（2 倍の細かさ） */
export const PANEL_UNIT = { w: 280, h: 205 };
export const PANEL_PX = 2;
export const PANEL_CELL_PX = { w: PANEL_UNIT.w * PANEL_PX, h: PANEL_UNIT.h * PANEL_PX };
/** 効果 2 つのときの行の高さと間（面の単位） */
const ROW_H2 = 98;
const ROW_GAP2 = PANEL_UNIT.h - 2 * ROW_H2; // 9
/** 発動条件のタイルの幅（効果 1 つ・2 つ）と、タイルの間 */
const TRIG_W = { 1: 104, 2: 78 };
const TILE_GAP = 6;
/** タイルの角の丸み（面の単位）・地の色・縁 */
export const TILE_RADIUS = 10;
export const TRIG_FILL = '#0d1830';
export const FORM_FILL = '#1a2a4c';
export const TILE_EDGE = 'rgb(255 255 255 / 14%)';
/** タイルの中身のまわりの余白（タイルの短辺でなく、辺ごとの割合）と、倍率（面の単位 / SVG の 1 単位）の上限 */
export const CONTENT_MARGIN = 0.06;
export const MAX_SCALE_TRIG = 13;
export const MAX_SCALE_FORM = 15;
/** 印刷の面の設計寸法（756 px）→ SVG の単位（63 単位）。1 単位 = 12 px */
export const SVG_UNIT_PX = 12;
/** 語の幅の見積もり（字の大きさに対する 1 字の幅。Tektur の太字を測った値の余裕つき）と、大文字の高さ */
export const WORD_CAP_HEIGHT = 0.72;

/**
 * 効果の数 → 行の割り付け（面の単位。効果の面の左上が原点）。
 * @param {number} count 効果の数（0〜2）
 * @returns {{ trig: Rect, form: Rect }[]}
 */
export function panelRows(count) {
  if (count === 0) return [];
  if (count !== 1 && count !== 2) throw new Error(`効果が ${count} 個です（盤面用の効果の面は 2 つまで）`);
  const tw = TRIG_W[count];
  const h = count === 1 ? PANEL_UNIT.h : ROW_H2;
  return Array.from({ length: count }, (_, r) => {
    const y = r * (ROW_H2 + ROW_GAP2);
    return {
      trig: { x: 0, y, w: tw, h },
      form: { x: tw + TILE_GAP, y, w: PANEL_UNIT.w - tw - TILE_GAP, h },
    };
  });
}

/** @typedef {{ x: number, y: number, w: number, h: number }} Rect */

/**
 * 箱を、タイルの中に余白を詰めて最大の倍率で置く。
 * @param {Rect} box 中身の墨の範囲（SVG の単位）
 * @param {Rect} tile タイル（面の単位）
 * @param {number} maxScale 倍率の上限
 * @param {number} [margin]
 * @returns {{ s: number, tx: number, ty: number }} `translate(tx ty) scale(s)` で、SVG の単位の点を面の単位（効果の面の左上が原点）に写す
 */
export function fitContent(box, tile, maxScale, margin = CONTENT_MARGIN) {
  if (!(box.w > 0) || !(box.h > 0)) throw new Error('中身の範囲が空です');
  const s = Math.min((tile.w * (1 - 2 * margin)) / box.w, (tile.h * (1 - 2 * margin)) / box.h, maxScale);
  return { s, tx: tile.x + tile.w / 2 - s * (box.x + box.w / 2), ty: tile.y + tile.h / 2 - s * (box.y + box.h / 2) };
}

/** 2 つの箱を含む最小の箱 */
export function unionBox(/** @type {Rect} */ a, /** @type {Rect} */ b) {
  const x = Math.min(a.x, b.x);
  const y = Math.min(a.y, b.y);
  return { x, y, w: Math.max(a.x + a.w, b.x + b.w) - x, h: Math.max(a.y + a.h, b.y + b.h) - y };
}

/**
 * 語の箱（SVG の単位）。center_x・mid_y は字の墨の中心（大文字の高さの中心）、sizePx は設計寸法（756 px）での字の大きさ。
 * @param {{ center_x: number, mid_y: number, size_px: number }} word
 * @param {number} textWidthPerEm 字の大きさ 1 に対する語の幅（Chrome で Tektur の太字を測った値）
 * @returns {Rect}
 */
export function wordBox(word, textWidthPerEm) {
  const size = word.size_px / SVG_UNIT_PX;
  const w = textWidthPerEm * size;
  const h = WORD_CAP_HEIGHT * size;
  return { x: word.center_x / SVG_UNIT_PX - w / 2, y: word.mid_y / SVG_UNIT_PX - h / 2, w, h };
}

/**
 * 語の位置（面の単位。字の中心。面の左上が原点）。
 * @param {{ s: number, tx: number, ty: number }} fit 式のタイルの置き方
 * @param {{ s: string, center_x: number, mid_y: number, size_px: number }} word
 * @returns {{ text: string, x: number, y: number, size: number }}
 */
export function boardWord(fit, word) {
  const round = (/** @type {number} */ n) => Math.round(n * 10) / 10;
  return {
    text: word.s,
    x: round(PANEL_ORIGIN.x + fit.tx + fit.s * (word.center_x / SVG_UNIT_PX)),
    y: round(PANEL_ORIGIN.y + fit.ty + fit.s * (word.mid_y / SVG_UNIT_PX)),
    size: round(fit.s * (word.size_px / SVG_UNIT_PX)),
  };
}

// ---- SVG から中身を取り出す ----

/** @param {any} c */
const points = (c) => (c.attrs.points ?? '').split(/[ ,]+/).map(Number);

/**
 * 面の SVG（ルートの <g>）の子から、効果の行ごとの中身を取り出す。
 * 発動条件のタイルの中身 = タイルの枠の最後の線の次から、式のタイルの枠の先頭まで（アイコンと優先度の点）。
 * 式のタイルの中身 = 式のタイルの枠の最後の線の次（網点の clipPath と g を除く）から、効果文の箱の影の多角形まで。
 * @param {any} root 面の SVG のルート（<svg>）
 * @returns {{ y0: number, trigger: any[], formula: any[] }[]} 上の行から順
 */
export function extractEffectRows(root) {
  const g = root.children.find((/** @type {any} */ c) => c.tag === 'g');
  if (g === undefined) throw new Error('面の SVG にルートの <g> がありません');
  /** @type {any[]} */
  const ch = g.children;
  const starts = [];
  ch.forEach((c, i) => {
    if (c.tag !== 'polygon') return;
    const p = points(c);
    // 発動条件のタイルの地（8 角形。x 5.060〜11.540）。y > 50 は効果の行（上の y 40 台は所属の行）
    if (p.length === 16 && p[0] === 5.06 && p[2] === 11.54 && p[1] === p[3] && p[1] > 50) starts.push({ i, y0: p[1] });
  });
  return starts.map(({ i, y0 }) => {
    const find = (/** @type {number} */ from, /** @type {(c: any) => boolean} */ pred, /** @type {string} */ what) => {
      for (let k = from; k < ch.length; k++) if (pred(ch[k])) return k;
      throw new Error(`面の SVG（y=${y0}）に ${what} がありません`);
    };
    const tLast = find(i, (c) => c.tag === 'path' && c.attrs.d.startsWith(`M5.060 ${y0.toFixed(3)}`) && c.attrs['stroke-width'] === '0.2', '発動条件のタイルの枠');
    const fStart = find(tLast + 1, (c) => c.tag === 'polygon' && /^15\.000,/.test(c.attrs.points ?? ''), '式のタイルの地');
    const fLast = find(fStart, (c) => c.tag === 'path' && c.attrs.d.startsWith('M15.000 ') && c.attrs['stroke-width'] === '0.2', '式のタイルの枠');
    const end = find(fLast + 1, (c) => c.tag === 'polygon' && /^30\.850,/.test(c.attrs.points ?? ''), '効果文の箱');
    const decor = (/** @type {any} */ c) => c.tag === 'clipPath' || (c.tag === 'g' && c.attrs['clip-path'] !== undefined);
    const trigger = ch.slice(tLast + 1, fStart);
    const formula = ch.slice(fLast + 1, end).filter((c) => !decor(c));
    if (!trigger.some((c) => c.tag === 'g' && c.attrs.color !== undefined)) throw new Error(`面の SVG（y=${y0}）の発動条件のタイルにアイコンがありません`);
    if (formula.length === 0) throw new Error(`面の SVG（y=${y0}）の式のタイルが空です`);
    return { y0, trigger, formula };
  });
}

/**
 * 所属の行の最初のアイコン（`<g color><svg>`）。所属のアイコンのシート用。
 * @param {any} root
 * @returns {{ color: string, svg: any }}
 */
export function extractAffinityIcon(root) {
  const g = root.children.find((/** @type {any} */ c) => c.tag === 'g');
  /** @type {any[]} */
  const ch = g.children;
  const start = ch.findIndex((c) => c.tag === 'polygon' && (c.attrs.points ?? '').startsWith('5.060,40.600'));
  if (start < 0) throw new Error('所属のタイルがありません');
  for (let i = start; i < start + 40; i++) {
    if (ch[i].tag === 'g' && ch[i].attrs.color !== undefined && ch[i].children[0]?.tag === 'svg') return { color: ch[i].attrs.color, svg: ch[i].children[0] };
  }
  throw new Error('所属のアイコンがありません');
}

/** 優先度の点（発動条件のタイルの中の円）のうち、塗りの点（アイコンの色で塗り、縁が暗い）の数。確認用 */
export function priorityOf(/** @type {any[]} */ trigger) {
  return trigger.filter((c) => c.tag === 'circle' && c.attrs.stroke === '#120E18' && c.attrs['stroke-width'] === '0.1').length;
}

// ---- SVG の組み立て ----

const NS = 'xmlns="http://www.w3.org/2000/svg"';

/** 取り出した要素を、`<g transform>` に包んだ文字列にする */
function placed(/** @type {any[]} */ nodes, /** @type {{ s: number, tx: number, ty: number }} */ fit) {
  return `<g transform="translate(${fit.tx.toFixed(3)} ${fit.ty.toFixed(3)}) scale(${fit.s.toFixed(4)})">${nodes.map(serialize).join('')}</g>`;
}

/**
 * 中身だけを SVG の単位のまま描く（墨の範囲の測定用）。`region` が表示の範囲、`pxPerUnit` が 1 単位の px。
 * @returns {{ svg: string, w: number, h: number }}
 */
export function measureSvg(/** @type {any[]} */ nodes, /** @type {Rect} */ region, /** @type {number} */ pxPerUnit) {
  const w = Math.ceil(region.w * pxPerUnit);
  const h = Math.ceil(region.h * pxPerUnit);
  return { svg: `<svg ${NS} width="${w}" height="${h}" viewBox="${region.x} ${region.y} ${region.w} ${region.h}">${nodes.map(serialize).join('')}</svg>`, w, h };
}

/**
 * 効果の面（560×410 px）の SVG。
 * @param {{ trig: Rect, form: Rect, trigNodes: any[], formNodes: any[], trigFit: { s: number, tx: number, ty: number }, formFit: { s: number, tx: number, ty: number } }[]} rows
 */
export function panelSvg(rows) {
  const tile = (/** @type {Rect} */ r, /** @type {string} */ fill) => `<rect x="${r.x + 0.5}" y="${r.y + 0.5}" width="${r.w - 1}" height="${r.h - 1}" rx="${TILE_RADIUS}" fill="${fill}" stroke="${TILE_EDGE}" stroke-width="1"/>`;
  const body = rows.map((r, i) => {
    const clipT = `ct${i}`;
    const clipF = `cf${i}`;
    return `${tile(r.trig, TRIG_FILL)}${tile(r.form, FORM_FILL)}`
      + `<clipPath id="${clipT}"><rect x="${r.trig.x}" y="${r.trig.y}" width="${r.trig.w}" height="${r.trig.h}" rx="${TILE_RADIUS}"/></clipPath>`
      + `<clipPath id="${clipF}"><rect x="${r.form.x}" y="${r.form.y}" width="${r.form.w}" height="${r.form.h}" rx="${TILE_RADIUS}"/></clipPath>`
      + `<g clip-path="url(#${clipT})">${placed(r.trigNodes, r.trigFit)}</g><g clip-path="url(#${clipF})">${placed(r.formNodes, r.formFit)}</g>`;
  }).join('');
  return `<svg ${NS} width="${PANEL_CELL_PX.w}" height="${PANEL_CELL_PX.h}" viewBox="0 0 ${PANEL_UNIT.w} ${PANEL_UNIT.h}">${body}</svg>`;
}

// ---- Chrome での描画 ----

/** 描画を決定的にするための起動オプション（ソフトウェア描画・ラスタライズを 1 本・文字のヒンティングと LCD を切る。同じ入力で同じ画素にならないことがあった） */
const CHROME_ARGS = ['--disable-gpu', '--disable-gpu-rasterization', '--num-raster-threads=1', '--disable-lcd-text', '--font-render-hinting=none', '--disable-partial-raster'];

/** Chrome のビューポート（描くものの最大より大きく、固定する） */
const VIEW = { w: 1000, h: 800 };

/**
 * SVG を描く Chrome（playwright-core）を起こす。書体 Tektur は revision の build/fonts から読み込む（データ URI で渡すので、ファイル参照は要らない）。
 * @param {{ tekturFile: string, chromePath?: string }} opts
 */
export async function createRenderer({ tekturFile: fontFile, chromePath = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' }) {
  const { chromium } = await import('playwright-core');
  /** @type {import('playwright-core').Browser} */
  let browser;
  try {
    browser = await chromium.launch({ executablePath: chromePath, headless: true, args: CHROME_ARGS });
  } catch (e) {
    throw new Error(`Chrome を起動できません（環境変数 CHROME_PATH か、既定の ${chromePath}）: ${/** @type {Error} */ (e).message.split('\n')[0]}`, { cause: e });
  }
  const page = await browser.newPage({ viewport: { width: VIEW.w, height: VIEW.h }, deviceScaleFactor: 1 });
  const font = readFileSync(fontFile).toString('base64');
  await page.setContent(`<!doctype html><meta charset="utf-8"><style>@font-face{font-family:"mj-tektur";src:url(data:font/ttf;base64,${font}) format("truetype");font-weight:100 900}`
    + 'html,body{margin:0;padding:0;background:transparent}svg{display:block}</style><body><div id="h"></div></body>');
  // 書体が読み込めないと、数字が代わりの書体になる。気づかずに作らないよう、失敗は止める
  const fontStatus = await page.evaluate(async () => {
    try {
      await document.fonts.load('800 20px mj-tektur', '0123456789+-≦≧≠＜x?nN');
    } catch { /* 状態を下で返す */ }
    return [...document.fonts].map((f) => `${f.family}:${f.status}`);
  });
  if (!fontStatus.every((x) => x.endsWith(':loaded'))) {
    await browser.close();
    throw new Error(`書体 Tektur を読み込めません（${fontFile}。${fontStatus.join(', ')}）`);
  }

  /**
   * SVG（文字列）を透明な PNG にする。ビューポートは変えず（変えると、画面の更新が間に合わないまま撮って、前の絵の残りが写ることがあった）、
   * 左上の w×h を切り出す。2 フレーム待ってから撮る。
   * @param {string} svg
   * @param {number} w
   * @param {number} h
   * @returns {Promise<Buffer>}
   */
  async function png(svg, w, h) {
    if (w > VIEW.w || h > VIEW.h) throw new Error(`描く大きさ ${w}x${h} がビューポート ${VIEW.w}x${VIEW.h} を超えています`);
    await page.evaluate((s) => { document.getElementById('h').innerHTML = s; }, svg);
    await page.evaluate(() => document.fonts.ready);
    await page.evaluate(() => new Promise((resolve) => { requestAnimationFrame(() => requestAnimationFrame(() => resolve(undefined))); }));
    return page.screenshot({ clip: { x: 0, y: 0, width: w, height: h }, omitBackground: true, type: 'png' });
  }

  /** Tektur 800 での語の幅（字の大きさ 1 に対する） */
  async function wordWidthPerEm(/** @type {string} */ text) {
    return page.evaluate((t) => {
      const el = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      el.innerHTML = `<text id="m" font-family="mj-tektur" font-weight="800" font-size="100">${t}</text>`;
      document.body.appendChild(el);
      const w = /** @type {SVGTextElement} */ (el.querySelector('#m')).getComputedTextLength() / 100;
      el.remove();
      return w;
    }, text);
  }

  // 起動直後の最初の描画は、あとの描画と画素が少し違うことがあった（初回の文字・ラスタライザの準備）。捨てる描画を先に行って、出力を決定的にする
  const warm = '<svg xmlns="http://www.w3.org/2000/svg" width="560" height="410" viewBox="0 0 280 205"><rect x="1" y="1" width="278" height="203" rx="10" fill="#1a2a4c" stroke="#fff" stroke-opacity=".14"/>'
    + '<g transform="translate(20 30) scale(12)"><text x="2" y="6" font-size="2.651" font-family="mj-tektur, Hiragino Sans" font-weight="800" fill="#F0ECDF">+1≦4</text><circle cx="5" cy="9" r="0.42" fill="#B4BCC8"/><path d="M1 1 L4 4" stroke="#fff" stroke-width="0.2"/></g></svg>';
  for (let i = 0; i < 3; i++) await png(warm, 560, 410);

  /** SVG の直下の子ごとの外接の箱（px。SVG の左上が原点） */
  async function childRects(/** @type {string} */ svg) {
    await page.evaluate((s) => { document.getElementById('h').innerHTML = s; }, svg);
    return page.evaluate(() => [...document.querySelector('#h svg').children].map((c) => { const r = c.getBoundingClientRect(); return { x: r.x, y: r.y, w: r.width, h: r.height }; }));
  }

  return { png, wordWidthPerEm, childRects, close: () => browser.close() };
}

/** @typedef {Awaited<ReturnType<typeof createRenderer>>} Renderer */

/**
 * 透明な PNG の、不透明な画素の範囲（px）。無ければ null。
 * @param {Buffer} buf
 * @param {import('sharp')} sharp
 */
export async function inkBox(buf, sharp, threshold = 24) {
  const { data, info } = await sharp(buf).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
  let x0 = info.width, y0 = info.height, x1 = -1, y1 = -1;
  for (let y = 0; y < info.height; y++) {
    for (let x = 0; x < info.width; x++) {
      if (data[(y * info.width + x) * 4 + 3] > threshold) {
        if (x < x0) x0 = x;
        if (x > x1) x1 = x;
        if (y < y0) y0 = y;
        if (y > y1) y1 = y;
      }
    }
  }
  return x1 < 0 ? null : { x: x0, y: y0, w: x1 - x0 + 1, h: y1 - y0 + 1 };
}

/** 墨の範囲の測定の解像度（SVG の 1 単位あたりの px）と、測る領域（行の y0 からの相対。SVG の単位） */
const MEASURE_PX = 48;
const TRIG_REGION = { x: 2, y: -2, w: 12, h: 16 };
const FORM_REGION = { x: 12, y: -2, w: 18, h: 16 };

/** 式を 1 行に並べ直すときの、2 つの段の間の余白（SVG の単位。区切りの「:」「→」「=」の前） */
export const REFLOW_GAP = 1.4;
/** 1 枚のカードの 2 つの段の式の倍率の差の上限（小さい方の何倍まで） */
export const MAX_SCALE_RATIO = 1.35;

/**
 * 式の中身（箱の一覧）が上下 2 段に分かれているか見て、分かれていれば [上, 下] の添字の組を返す。
 * 中心の高さで並べ、上と下の箱がほとんど重ならない切れ目のうち、隙間が最大のものを選ぶ（重なりは低い方の高さの 15 % まで）。1 行のものは null。
 * @param {Rect[]} rects
 * @returns {[number[], number[]] | null}
 */
export function splitLines(rects) {
  // 太さの無い線（矢印の軸など。高さ・幅が 0 の箱）も、どちらかの行に入れる。落とすと、並べ直しで消える
  const thin = 0.05;
  const order = rects.map((r, i) => ({ r: { ...r, w: Math.max(r.w, thin), h: Math.max(r.h, thin) }, i })).filter((x) => x.r.w > thin || x.r.h > thin || rects[x.i].w > 0 || rects[x.i].h > 0).sort((a, b) => a.r.y + a.r.h / 2 - (b.r.y + b.r.h / 2));
  /** @type {{ gap: number, k: number } | null} */
  let best = null;
  for (let k = 1; k < order.length; k++) {
    const top = order.slice(0, k).map((x) => x.r).reduce(unionBox);
    const bottom = order.slice(k).map((x) => x.r).reduce(unionBox);
    const gap = bottom.y - (top.y + top.h);
    if (gap < -0.15 * Math.min(top.h, bottom.h)) continue;
    if (best === null || gap > best.gap) best = { gap, k };
  }
  return best === null ? null : [order.slice(0, best.k).map((x) => x.i), order.slice(best.k).map((x) => x.i)];
}

/**
 * 上の段を左、下の段を右に 1 行で並べる（読む順は変えない）。各段の箱を、縦の中心をそろえて横に置く。
 * @param {Rect} a 上の段の墨の範囲
 * @param {Rect} b 下の段の墨の範囲
 * @returns {{ da: { x: number, y: number }, db: { x: number, y: number }, box: Rect }} 各段の移動量（SVG の単位）と、並べたあとの全体の箱
 */
export function reflowLines(a, b, gap = REFLOW_GAP) {
  const h = Math.max(a.h, b.h);
  return {
    da: { x: -a.x, y: -(a.y + a.h / 2) },
    db: { x: a.w + gap - b.x, y: -(b.y + b.h / 2) },
    box: { x: 0, y: -h / 2, w: a.w + gap + b.w, h },
  };
}

/** 2 つの段の倍率が大きく違うとき、大きい方を小さい方の MAX_SCALE_RATIO 倍までに抑えた倍率の上限（差が小さければ null） */
export function ratioCap(/** @type {number[]} */ scales) {
  const m = Math.min(...scales);
  return Math.max(...scales) > MAX_SCALE_RATIO * m ? MAX_SCALE_RATIO * m : null;
}

/** 1 枚のカードの効果の面を作る。
 * 効果が 2 つのカードは、各段の式が上下 2 行なら、「2 行のまま」と「左から右へ 1 行に並べる」の両方の倍率を計算して大きい方を使う（023 §5）。
 * @param {{ svgSource: string, words: { s: string, row: number, center_x: number, mid_y: number, size_px: number }[], renderer: Renderer, sharp: import('sharp') }} p
 * @returns {Promise<{ png: Buffer | null, boardWords: { text: string, row: number, x: number, y: number, size: number }[], scales: { trig: number, form: number, stack: number, flow: number | null, layout: 'stack' | 'flow' }[] }>}
 */
export async function buildPanel({ svgSource, words, renderer, sharp }) {
  const rows = extractEffectRows(parseSvg(svgSource));
  if (rows.length === 0) return { png: null, boardWords: [], scales: [] };
  const layout = panelRows(rows.length);
  /** @param {any[]} nodes @param {Rect} rel @param {number} y0 */
  const measure = async (nodes, rel, y0) => {
    const region = { x: rel.x, y: y0 + rel.y, w: rel.w, h: rel.h };
    const { svg, w, h } = measureSvg(nodes, region, MEASURE_PX);
    const ink = await inkBox(await renderer.png(svg, w, h), sharp);
    if (ink === null) throw new Error('描画しても何も見えません');
    if (ink.x === 0 || ink.y === 0 || ink.x + ink.w === w || ink.y + ink.h === h) throw new Error('中身が測る領域の端に届いています（領域を広げてください）');
    return { x: region.x + ink.x / MEASURE_PX, y: region.y + ink.y / MEASURE_PX, w: ink.w / MEASURE_PX, h: ink.h / MEASURE_PX };
  };
  const plans = [];
  for (const [r, row] of rows.entries()) {
    const trigBox = await measure(row.trigger, TRIG_REGION, row.y0);
    const myWords = words.filter((w) => w.row === r + 1);
    const wordBoxes = [];
    for (const w of myWords) wordBoxes.push(wordBox(w, await renderer.wordWidthPerEm(w.s)));
    let formBox = await measure(row.formula, FORM_REGION, row.y0);
    for (const b of wordBoxes) formBox = unionBox(formBox, b);
    const trigFit = fitContent(trigBox, layout[r].trig, MAX_SCALE_TRIG);
    /** 並べ方の候補（stack = 印刷のまま）。nodes は式の中身、box はその墨の範囲、words は語（nodes と同じ座標系に直した設計寸法の値） */
    const candidates = [{ kind: /** @type {'stack' | 'flow'} */ ('stack'), nodes: row.formula, box: formBox, words: myWords }];
    if (rows.length === 2) {
      // 式が上下 2 行に分かれていれば、左から右へ 1 行に並べた候補を足す
      const rect = await renderer.childRects(measureSvg(row.formula, { x: FORM_REGION.x, y: row.y0 + FORM_REGION.y, w: FORM_REGION.w, h: FORM_REGION.h }, MEASURE_PX).svg);
      const toUnits = (/** @type {Rect} */ q) => ({ x: FORM_REGION.x + q.x / MEASURE_PX, y: row.y0 + FORM_REGION.y + q.y / MEASURE_PX, w: q.w / MEASURE_PX, h: q.h / MEASURE_PX });
      const items = [...rect.map(toUnits), ...wordBoxes];
      const split = splitLines(items);
      if (split !== null) {
        const nNodes = rect.length;
        const part = async (/** @type {number[]} */ idx) => {
          const nodes = idx.filter((i) => i < nNodes).map((i) => row.formula[i]);
          const wIdx = idx.filter((i) => i >= nNodes).map((i) => i - nNodes);
          let box = nodes.length > 0 ? await measure(nodes, FORM_REGION, row.y0) : null;
          for (const k of wIdx) box = box === null ? wordBoxes[k] : unionBox(box, wordBoxes[k]);
          return { nodes, wIdx, box: /** @type {Rect} */ (box) };
        };
        const [a, b] = [await part(split[0]), await part(split[1])];
        const flow = reflowLines(a.box, b.box);
        const wrap = (/** @type {any[]} */ nodes, /** @type {{ x: number, y: number }} */ d) => ({ tag: 'g', attrs: { transform: `translate(${d.x.toFixed(4)} ${d.y.toFixed(4)})` }, children: nodes, text: '' });
        const shifted = [...a.wIdx.map((k) => ({ w: myWords[k], d: flow.da })), ...b.wIdx.map((k) => ({ w: myWords[k], d: flow.db }))]
          .map(({ w, d }) => ({ ...w, center_x: w.center_x + d.x * SVG_UNIT_PX, mid_y: w.mid_y + d.y * SVG_UNIT_PX }));
        candidates.push({ kind: 'flow', nodes: [wrap(a.nodes, flow.da), wrap(b.nodes, flow.db)], box: flow.box, words: shifted });
      }
    }
    plans.push({ row, trigFit, candidates, myWords });
  }
  // 各段で倍率が大きい並べ方を選ぶ。同じカードの 2 段の倍率が大きく違えば、大きい方を小さい方の 1.35 倍までに抑える
  const chosen = plans.map((p, r) => {
    const fits = p.candidates.map((c) => ({ c, fit: fitContent(c.box, layout[r].form, MAX_SCALE_FORM) }));
    const stack = fits[0];
    const flow = fits[1] ?? null;
    const pick = flow !== null && flow.fit.s > stack.fit.s ? flow : stack;
    return { ...pick, stackScale: stack.fit.s, flowScale: flow === null ? null : flow.fit.s };
  });
  const cap = chosen.length === 2 ? ratioCap(chosen.map((x) => x.fit.s)) : null;
  const outRows = [];
  const boardWords = [];
  const scales = [];
  for (const [r, p] of plans.entries()) {
    const { c } = chosen[r];
    let { fit } = chosen[r];
    if (cap !== null && fit.s > cap) fit = fitContent(c.box, layout[r].form, cap);
    scales.push({ trig: p.trigFit.s, form: fit.s, stack: chosen[r].stackScale, flow: chosen[r].flowScale, layout: c.kind });
    for (const w of c.words) boardWords.push({ row: r + 1, ...boardWord(fit, w) });
    outRows.push({ ...layout[r], trigNodes: p.row.trigger, formNodes: c.nodes, trigFit: p.trigFit, formFit: fit });
  }
  const png = await renderer.png(panelSvg(outRows), PANEL_CELL_PX.w, PANEL_CELL_PX.h);
  return { png, boardWords, scales };
}
