// PC の広い配置（探査場 4 段・2 つのカード幅）と、標準・狭い配置が変わっていないことを、プレビューで機械的に確かめる（023 §2・§3）。
// 実行: npm run preview:check（check-board.mjs の後に走る）。Chrome の場所は環境変数 CHROME_PATH。CI には入れない。
/* global document, innerHeight, scrollY */
import { chromium } from 'playwright-core';
import { startServer } from './serve.mjs';

const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const MOBILE_MAX_WIDTH = 980;

/**
 * 変更前（main。I-56 の前）に測った、広い配置にならない画面の配置とカード幅（cL = cS）。標準・狭い配置は 1 px も変えない決まり。
 * @type {{ fixture: string, size: string, layout: string, cw: number }[]}
 */
const SAME_AS_MAIN = [
  ...['4p-explore', '4p-prep-late'].flatMap((fixture) => [
    { fixture, size: '1024x768', layout: 'narrow', cw: 120 },
    { fixture, size: '768x1024', layout: 'standard', cw: 97 },
    { fixture, size: '390x844', layout: 'narrow', cw: 61 },
    { fixture, size: '360x780', layout: 'narrow', cw: 55 },
  ]),
  { fixture: '6p-abyss-full', size: '1024x768', layout: 'standard', cw: 111 },
  { fixture: '6p-abyss-full', size: '768x1024', layout: 'standard', cw: 113 },
  { fixture: '6p-abyss-full', size: '390x844', layout: 'narrow', cw: 50 },
  { fixture: '6p-abyss-full', size: '360x780', layout: 'narrow', cw: 45 },
  { fixture: '3p-prep-mid', size: '1024x768', layout: 'standard', cw: 120 },
  { fixture: '3p-prep-mid', size: '390x844', layout: 'narrow', cw: 78 },
  { fixture: '2p-explore-ai', size: '768x1024', layout: 'standard', cw: 120 },
  { fixture: '5p-abyss-full', size: '1024x768', layout: 'standard', cw: 120 },
  { fixture: '5p-abyss-full', size: '360x780', layout: 'narrow', cw: 55 },
];

/** 広い配置の cL の下限（Game.js の CARD_FLOOR_WIDE）。これで決まった低い画面は、探査場が画面からはみ出してよい（OVERFLOW_MAX まで） */
const CL_FLOOR = 110;
const OVERFLOW_MAX = 120;

/**
 * 広い配置の画面。minCl = cL の下限、bottomInside = 探査場の下端がページ上端のとき画面の中
 * （高さの上限 cH が CL_FLOOR 未満の低い画面は、はみ出し OVERFLOW_MAX px 以内）、floorBound = cL が max(CL_FLOOR, cH) に等しい（高さで決まる）
 * @type {{ fixture: string, size: string, minCl: number, bottomInside?: boolean, floorBound?: boolean }[]}
 */
const WIDE = [
  ...['4p-explore', '4p-prep-late', '6p-abyss-full'].map((fixture) => ({ fixture, size: '1920x1080', minCl: 150, bottomInside: true })),
  ...['4p-explore', '6p-abyss-full'].map((fixture) => ({ fixture, size: '1440x900', minCl: CL_FLOOR, bottomInside: true })),
  ...['1366x768', '1280x800'].map((size) => ({ fixture: '4p-explore', size, minCl: CL_FLOOR, bottomInside: true, floorBound: true })),
];

const WIDTHS = [360, 390, 600, 768, 900, 1024, 1100, 1280, 1366, 1440, 1600, 1920, 2560];
const OVERFLOW_FIXTURES = ['2p-explore-ai', '3p-prep-mid', '4p-explore', '4p-row-refill', '5p-abyss-full', '6p-abyss-full'];

const { server, url } = await startServer(0);
const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true });

/** @type {{ item: string, label: string, message: string }[]} */
const failures = [];
/** @type {Map<string, number>} */
const passed = new Map();
const check = (/** @type {string} */ label, /** @type {string} */ item, /** @type {boolean} */ ok, /** @type {string} */ message) => {
  if (ok) passed.set(item, (passed.get(item) ?? 0) + 1);
  else failures.push({ item, label, message });
};

/**
 * @param {string} size
 * @param {string} fixture
 * @param {Record<string, string>} [extra]
 */
async function openPage(size, fixture, extra = {}) {
  const [width, height] = size.split('x').map(Number);
  const touch = width < MOBILE_MAX_WIDTH;
  const context = await browser.newContext({ viewport: { width, height }, hasTouch: touch, isMobile: false, deviceScaleFactor: 1 });
  const page = await context.newPage();
  await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture, touch: touch ? '1' : '0', ...extra })}`);
  await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
  const pageError = await page.evaluate(() => document.documentElement.dataset.error);
  if (pageError !== undefined) {
    throw new Error(`${fixture} ${size}: ${pageError}`);
  }
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.waitForTimeout(300);
  return { page, context };
}

/** ページ側: 配置・カード幅・探査場の位置・重なりを測る */
function measure() {
  const root = document.documentElement;
  const board = /** @type {HTMLElement} */ (document.getElementById('mj-board'));
  const px = (/** @type {string} */ name) => parseFloat(root.style.getPropertyValue(name));
  const width = (/** @type {string} */ sel, /** @type {ParentNode} */ scope = document) => {
    for (const el of scope.querySelectorAll(sel)) {
      const b = el.getBoundingClientRect();
      if (b.width > 0 && /** @type {HTMLElement} */ (el).checkVisibility()) return Math.round(b.width * 10) / 10;
    }
    return null;
  };
  const rect = (/** @type {Element} */ el) => {
    const b = el.getBoundingClientRect();
    return { x: b.left, y: b.top + scrollY, r: b.right, b: b.bottom + scrollY };
  };
  const overlap = (/** @type {{ x: number, y: number, r: number, b: number }} */ a, /** @type {{ x: number, y: number, r: number, b: number }} */ c) =>
    Math.min(a.r, c.r) - Math.max(a.x, c.x) > 1 && Math.min(a.b, c.b) - Math.max(a.y, c.y) > 1;
  const explore = /** @type {HTMLElement} */ (document.getElementById('mj-explore'));
  const eRect = rect(explore);
  // 探査場の中の部品どうし（段・右の列・8 と 10 の段）と、探査場と各プレイヤーの領域が重ならない
  const parts = [...explore.querySelectorAll(':scope > .mj-row, :scope > .mj-row-last > .mj-row, :scope > .mj-top-row')].filter((el) => /** @type {HTMLElement} */ (el).checkVisibility());
  /** @type {string[]} */
  const overlaps = [];
  for (let i = 0; i < parts.length; i++) {
    for (let j = i + 1; j < parts.length; j++) {
      if (overlap(rect(/** @type {Element} */ (parts[i])), rect(/** @type {Element} */ (parts[j])))) {
        overlaps.push(`${/** @type {HTMLElement} */ (parts[i]).className}${/** @type {HTMLElement} */ (parts[i]).dataset.cost ?? ''} × ${/** @type {HTMLElement} */ (parts[j]).className}${/** @type {HTMLElement} */ (parts[j]).dataset.cost ?? ''}`);
      }
    }
  }
  // スロット（スロットが増えた段も）が探査場の枠から出ない
  const outside = [...explore.querySelectorAll('.mj-slot, .mj-pile, .mj-unknown')].filter((el) => {
    const r = rect(el);
    return r.x < eRect.x - 0.5 || r.r > eRect.r + 0.5 || r.b > eRect.b + 0.5;
  }).length;
  const areas = [...document.querySelectorAll('.mj-player')];
  const own = areas.find((a) => a.classList.contains('mj-player-me')) ?? null;
  const others = areas.filter((a) => a !== own);
  for (const a of areas) {
    if (overlap(eRect, rect(a))) overlaps.push(`探査場 × ${a.id}`);
  }
  for (let i = 0; i < areas.length; i++) {
    for (let j = i + 1; j < areas.length; j++) {
      if (overlap(rect(/** @type {Element} */ (areas[i])), rect(/** @type {Element} */ (areas[j])))) overlaps.push(`${areas[i]?.id} × ${areas[j]?.id}`);
    }
  }
  const cardOf = (/** @type {Element | null} */ area) => (area === null ? null : width('.mj-prep .mj-card, .mj-acquired .mj-card, .mj-charm .mj-card', area));
  // 高さの上限 cH（Game.js の computeLayout と同じ式。カードの縦横比は --mj-aspect から測る）
  const probe = document.createElement('div');
  probe.style.cssText = 'position:absolute;visibility:hidden;height:calc(100px * var(--mj-aspect))';
  document.body.appendChild(probe);
  const aspect = probe.getBoundingClientRect().height / 100;
  probe.remove();
  const area = /** @type {HTMLElement} */ (board.parentElement);
  const visibleHeight = innerHeight - (area.getBoundingClientRect().top + scrollY) - 8;
  return {
    cH: Math.floor((visibleHeight - 3 * 12 - 22) / (4 * aspect)),
    layout: board.dataset.mjLayout,
    cw: px('--mj-cw'),
    cs: px('--mj-cs'),
    exploreCard: width('#mj-explore .mj-slot .mj-card'),
    ownCard: cardOf(own),
    otherCards: others.map(cardOf).filter((w) => w !== null),
    hasOwn: own !== null,
    exploreBottom: eRect.b,
    vh: innerHeight,
    scrollWidth: root.scrollWidth,
    clientWidth: root.clientWidth,
    overlaps,
    outside,
  };
}

// ---- 広い配置 ----
for (const spec of WIDE) {
  const label = `${spec.fixture} ${spec.size}`;
  const { page, context } = await openPage(spec.size, spec.fixture);
  const r = await page.evaluate(measure);
  check(label, '広い配置になる', r.layout === 'wide', `layout=${r.layout}`);
  check(label, `cL が ${spec.minCl} px 以上`, r.cw >= spec.minCl, `cL=${r.cw}`);
  if (spec.floorBound) check(label, `cL = max(${CL_FLOOR}, cH)（高さで決まる）`, r.cw === Math.min(220, Math.max(CL_FLOOR, r.cH)), `cL=${r.cw} cH=${r.cH}`);
  check(label, '探査場の表向きのカード幅 = cL', r.exploreCard === r.cw, `${r.exploreCard} / cL=${r.cw}`);
  check(label, '自分のカード幅 = cL', r.ownCard === null || r.ownCard === r.cw, `${r.ownCard} / cL=${r.cw}`);
  check(label, 'ほかのプレイヤーのカード幅 = cS（80〜120。cL 以下）', r.otherCards.every((w) => w === r.cs) && r.cs >= 80 && r.cs <= Math.min(120, r.cw), `cL=${r.cw} cS=${r.cs} カード ${r.otherCards.join(',')}`);
  if (spec.bottomInside) {
    const limit = r.cH < CL_FLOOR ? OVERFLOW_MAX : 0;
    check(label, limit === 0 ? '探査場の下端が画面の中' : `下限で決まる低い画面: 探査場のはみ出しが ${OVERFLOW_MAX} px 以内`, r.exploreBottom - r.vh <= limit, `はみ出し ${Math.round(r.exploreBottom - r.vh)}（cH=${r.cH}）`);
  }
  check(label, '重ならない・探査場の枠から出ない', r.overlaps.length === 0 && r.outside === 0, `重なり ${r.overlaps.join(' / ')} 枠の外 ${r.outside}`);
  check(label, 'ページが横にはみ出さない', r.scrollWidth <= r.clientWidth, `${r.scrollWidth} > ${r.clientWidth}`);
  await context.close();
}

// ---- 標準・狭い配置は変更前と同じ ----
for (const spec of SAME_AS_MAIN) {
  const label = `${spec.fixture} ${spec.size}`;
  const { page, context } = await openPage(spec.size, spec.fixture);
  const r = await page.evaluate(measure);
  check(label, '標準・狭い配置が変更前と同じ（配置）', r.layout === spec.layout, `layout=${r.layout} 期待 ${spec.layout}`);
  check(label, '標準・狭い配置が変更前と同じ（カード幅）', r.cw === spec.cw && r.cs === spec.cw && r.exploreCard === spec.cw, `cL=${r.cw} cS=${r.cs} 探査場 ${r.exploreCard} 期待 ${spec.cw}`);
  await context.close();
}

// ---- 全部の幅 × 人数: 横にはみ出さない・重ならない ----
for (const fixture of OVERFLOW_FIXTURES) {
  for (const width of WIDTHS) {
    const size = `${width}x${width < 700 ? 780 : width < 1100 ? 900 : 900}`;
    const label = `${fixture} ${width}px`;
    const { page, context } = await openPage(size, fixture);
    const r = await page.evaluate(measure);
    check(label, '全部の幅・人数でページが横にはみ出さない', r.scrollWidth <= r.clientWidth, `${r.layout} ${r.scrollWidth} > ${r.clientWidth}`);
    check(label, '全部の幅・人数で段・右の列・領域が重ならない', r.overlaps.length === 0 && r.outside === 0, `${r.layout} 重なり ${r.overlaps.join(' / ')} 枠の外 ${r.outside}`);
    await context.close();
  }
}

// ---- 観戦者 ----
{
  const label = '4p-explore 1920x1080 観戦者';
  const { page, context } = await openPage('1920x1080', '4p-explore', { spectator: '1' });
  const r = await page.evaluate(measure);
  check(label, '観戦者: 広い配置・自分の領域が無い', r.layout === 'wide' && !r.hasOwn, `layout=${r.layout} own=${r.hasOwn}`);
  check(label, '観戦者: 探査場が cL', r.exploreCard === r.cw && r.cw >= 150, `${r.exploreCard} / cL=${r.cw}`);
  check(label, '観戦者: 全員が cS', r.otherCards.length === 4 && r.otherCards.every((w) => w === r.cs) && r.cs <= 120, `cS=${r.cs} カード ${r.otherCards.join(',')}`);
  check(label, '観戦者: 重ならない', r.overlaps.length === 0 && r.outside === 0, r.overlaps.join(' / '));
  await context.close();
}

await browser.close();
server.close();

const total = [...passed.values()].reduce((a, b) => a + b, 0) + failures.length;
for (const [item, n] of passed) console.log(`  ok  ${item}（${n}）`);
if (failures.length > 0) {
  console.log(`\n失敗 ${failures.length} / ${total}`);
  for (const f of failures) console.log(`  NG  [${f.item}] ${f.label}: ${f.message}`);
  process.exit(1);
}
console.log(`\ncheck-layout: ${total} 項目すべて通りました`);
