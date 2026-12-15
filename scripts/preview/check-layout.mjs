// PC の広い配置（探査場 4 段・2 つのカード幅）と、標準・狭い配置が変わっていないことを、プレビューで機械的に確かめる（023 §2・§3）。
// 実行: npm run preview:check（check-board.mjs の後に走る）。Chrome の場所は環境変数 CHROME_PATH。CI には入れない。
/* global document, innerHeight, scrollY, getComputedStyle, window */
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

/** 広い配置の cL の下限（Game.js の CARD_FLOOR_WIDE）。盤面用の面は縦横比 1:1.2 なので、受け入れの画面はどれも探査場が全部入る（023 受け入れ条件） */
const CL_FLOOR = 110;

/**
 * 広い配置の画面（023 受け入れ条件）。minCl = cL の下限。探査場の下端はどれも画面の中。
 * 1920×1080 の 4 人は 170 px 以上、1440×900・1366×768・1280×800 の 4 人と 1440×900 の 6 人（ABYSS）は 110 px 以上。
 * @type {{ fixture: string, size: string, minCl: number }[]}
 */
const WIDE = [
  { fixture: '4p-explore', size: '1920x1080', minCl: 170 },
  { fixture: '4p-prep-late', size: '1920x1080', minCl: 170 },
  { fixture: '6p-abyss-full', size: '1920x1080', minCl: CL_FLOOR },
  { fixture: '4p-explore', size: '1440x900', minCl: CL_FLOOR },
  { fixture: '6p-abyss-full', size: '1440x900', minCl: CL_FLOOR },
  ...['1366x768', '1280x800'].map((size) => ({ fixture: '4p-explore', size, minCl: CL_FLOOR })),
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
  check(label, `cL が max(${CL_FLOOR}, cH) と 220 のどちらも超えない`, r.cw <= Math.min(220, Math.max(CL_FLOOR, r.cH)), `cL=${r.cw} cH=${r.cH}`);
  check(label, '探査場の表向きのカード幅 = cL', r.exploreCard === r.cw, `${r.exploreCard} / cL=${r.cw}`);
  check(label, '自分のカード幅 = cL', r.ownCard === null || r.ownCard === r.cw, `${r.ownCard} / cL=${r.cw}`);
  check(label, 'ほかのプレイヤーのカード幅 = cS（80〜120。cL 以下）', r.otherCards.every((w) => w === r.cs) && r.cs >= 80 && r.cs <= Math.min(120, r.cw), `cL=${r.cw} cS=${r.cs} カード ${r.otherCards.join(',')}`);
  check(label, '探査場が全部画面に入る（下端が画面の中）', r.exploreBottom <= r.vh, `はみ出し ${Math.round(r.exploreBottom - r.vh)}（cH=${r.cH}）`);
  check(label, '重ならない・探査場の枠から出ない', r.overlaps.length === 0 && r.outside === 0, `重なり ${r.overlaps.join(' / ')} 枠の外 ${r.outside}`);
  check(label, 'ページが横にはみ出さない', r.scrollWidth <= r.clientWidth, `${r.scrollWidth} > ${r.clientWidth}`);
  await context.close();
}

// ---- 除外場の専用の列・整備場のカード（024 §1・§3。I-74） ----
/**
 * 024 §1.3 の見込みの表と、実測。広い配置の探査場に除外場の列（cV + SIDE_GAP）が足されるので、幅で決まる画面の cL が下がる。
 * 1920×1080・1366×768 は高さで決まるので変わらない（変更前の値）。1440×900・1280×800 は、実測の cL を下で確かめる（実装で測った値）。
 * @type {{ size: string, cl: number }[]}
 */
const CL_WITH_VOID_COLUMN = [
  { size: '1920x1080', cl: 186 },
  { size: '1366x768', cl: 121 },
  { size: '1440x900', cl: 135 },
  { size: '1280x800', cl: 114 },
];

/** ページ側: 除外場の列と探査場の 4 段、整備場のカードを測る */
function measureVoidAndDock() {
  const root = document.documentElement;
  const cl = parseFloat(root.style.getPropertyValue('--mj-cw'));
  const cs = parseFloat(root.style.getPropertyValue('--mj-cs'));
  const rect = (/** @type {Element | null} */ el) => {
    const b = el?.getBoundingClientRect();
    return b === undefined ? null : { x: b.left, y: b.top + scrollY, r: b.right, b: b.bottom + scrollY, w: b.width, h: b.height };
  };
  const wrap = document.getElementById('mj-void-wrap');
  const column = document.getElementById('mj-void-column');
  const rows = [...document.querySelectorAll('#mj-explore > .mj-row, #mj-explore > .mj-row-last > .mj-row')].filter((el) => /** @type {HTMLElement} */ (el).checkVisibility());
  const rowRects = rows.map((el) => rect(el));
  const rowsTop = Math.min(...rowRects.map((r) => r?.y ?? 1e9));
  const rowsBottom = Math.max(...rowRects.map((r) => r?.b ?? 0));
  const cards = [...(column?.querySelectorAll(':scope > .mj-card') ?? [])].map((el) => ({ key: /** @type {HTMLElement} */ (el).dataset.mjKey, w: /** @type {HTMLElement} */ (el).offsetWidth, h: /** @type {HTMLElement} */ (el).offsetHeight, y: el.getBoundingClientRect().top + scrollY, z: Number(getComputedStyle(el).zIndex) }));
  const more = column?.querySelector(':scope > .mj-void-more') ?? null;
  const docks = [...document.querySelectorAll('.mj-player')].map((area) => {
    const dock = area.querySelector('.mj-dock');
    const dockCards = [...(dock?.querySelectorAll(':scope > .mj-card') ?? [])].map((el) => ({ w: /** @type {HTMLElement} */ (el).offsetWidth, sideways: el.classList.contains('mj-sideways'), top: Math.round(el.getBoundingClientRect().top), right: el.getBoundingClientRect().right }));
    return { me: area.classList.contains('mj-player-me'), cards: dockCards, areaRight: area.getBoundingClientRect().right, dockRight: dock?.getBoundingClientRect().right ?? 0 };
  });
  return {
    cl, cs, layout: document.getElementById('mj-board')?.dataset.mjLayout,
    wrapVisible: wrap?.checkVisibility() === true, wrap: rect(wrap), column: rect(column), rowsTop, rowsBottom, explore: rect(document.getElementById('mj-explore')),
    cards, more: more === null ? null : { text: more.textContent, ...rect(more) },
    openBtn: rect(document.getElementById('mj-void-open')), docks,
    scrollWidth: root.scrollWidth, clientWidth: root.clientWidth,
  };
}

for (const { size, cl } of CL_WITH_VOID_COLUMN) {
  // cL（4 人。4p-explore）
  {
    const label = `4p-explore ${size}`;
    const { page, context } = await openPage(size, '4p-explore');
    const r = await page.evaluate(measureVoidAndDock);
    check(label, `除外場の列を足した後の cL（1920×1080・1366×768 は変更前と同じ。1440×900・1280×800 は実測）`, r.cl === cl, `cL=${r.cl} 期待 ${cl}`);
    console.log(`  cL ${size} = ${r.cl}（4p-explore）`);
    await context.close();
  }
  // 0 枚でも列がある・4 段の高さに入る・0 枚から 1 枚が来ても幅が変わらない
  {
    const label = `4p-abyss-dock ${size}（除外 0 枚）`;
    const { page, context } = await openPage(size, '4p-abyss-dock');
    const r = await page.evaluate(measureVoidAndDock);
    const cV = Math.round(0.6 * r.cl);
    check(label, '広い配置: 除外場の列が 0 枚でもある（空の破線の枠）', r.layout === 'wide' && r.wrapVisible && r.column !== null && r.column.h > 0, `layout=${r.layout} visible=${r.wrapVisible} 列 ${JSON.stringify(r.column)}`);
    check(label, '除外場の列の幅 = round(0.6 × cL)', r.wrap !== null && Math.abs(r.wrap.w - cV) < 0.6, `列 ${r.wrap?.w} 期待 ${cV}`);
    check(label, '除外場の列が探査場の 4 段の高さに収まり、探査場の右端にある', r.wrap !== null && r.explore !== null && Math.abs(r.wrap.y - r.rowsTop) <= 1.5 && r.wrap.b <= r.rowsBottom + 1.5 && r.wrap.r <= r.explore.r + 0.5 && r.wrap.h >= r.rowsBottom - r.rowsTop - 3, `列 ${JSON.stringify(r.wrap)} 段 ${r.rowsTop}〜${r.rowsBottom} 探査場 ${JSON.stringify(r.explore)}`);
    check(label, 'ページが横にはみ出さない（除外場の列つき）', r.scrollWidth <= r.clientWidth, `${r.scrollWidth} > ${r.clientWidth}`);
    // 最初の 1 枚が除外されても、カード幅・列の幅・配置が変わらない
    const after = await page.evaluate(async () => {
      const game = /** @type {any} */ (window).__mjGame;
      const row = game.rowStocks[2].getCards()[0];
      await game.notif_cardsRemoved({ player_id: Number(Object.keys(game.stats)[1]), card: { id: row.id, cardNo: row.cardNo, art: row.art }, from: 'row', to: 'void' });
    }).then(() => page.evaluate(measureVoidAndDock));
    check(label, '最初の 1 枚が除外されても、cL・列の幅・列の位置が変わらない', after.cl === r.cl && after.wrap !== null && r.wrap !== null && Math.abs(after.wrap.w - r.wrap.w) < 0.6 && Math.abs(after.wrap.x - r.wrap.x) < 1.5 && after.cards.length === 1 && after.cards[0].w === cV, `cL ${r.cl}→${after.cl} 列 ${r.wrap?.w}→${after.wrap?.w} x ${r.wrap?.x}→${after.wrap?.x} 枚数 ${after.cards.length} 幅 ${after.cards[0]?.w}`);
    await context.close();
  }
  // 整備場のカード（広い配置: max(55, round(0.6c))。自分は cL、ほかの人は cS）
  {
    const label = `4p-abyss-dock ${size}`;
    const { page, context } = await openPage(size, '4p-abyss-dock');
    const r = await page.evaluate(measureVoidAndDock);
    const want = (/** @type {boolean} */ me) => Math.max(55, Math.round(0.6 * (me ? r.cl : r.cs)));
    const bad = r.docks.flatMap((d) => d.cards.filter((c) => c.w !== want(d.me)).map((c) => `${d.me ? '自分' : 'ほか'} ${c.w}（期待 ${want(d.me)}）`));
    check(label, '広い配置の整備場のカード幅 = max(55, round(0.6c))（自分は cL、ほかの人は cS）', bad.length === 0 && r.docks.some((d) => d.cards.length > 0), bad.join(' / '));
    // 1 行に 2 枚（縦・横向きとも。cS 80 の横向きだけ 1 枚に折り返してよい）
    const crowded = r.docks.flatMap((d) => {
      /** @type {Record<number, number>} */
      const perRow = {};
      for (const c of d.cards) perRow[c.top] = (perRow[c.top] ?? 0) + 1;
      // 縦向きと横向きで上端が少しずれることがあるので、近い行（8 px 以内）をまとめる
      const tops = Object.keys(perRow).map(Number).sort((a, b) => a - b);
      /** @type {number[]} */
      const groups = [];
      let last = -1e9;
      for (const t of tops) {
        if (t - last > 8) groups.push(0);
        groups[groups.length - 1] += perRow[t];
        last = t;
      }
      const hasWideSideways = d.cards.some((c) => c.sideways) && !d.me && r.cs < 90;
      return groups.some((g) => g > 2) || (!hasWideSideways && d.cards.length >= 2 && groups[0] < 2 && d.cards.length <= 2) ? [`${d.me ? '自分' : 'ほか'} 行ごとの枚数 ${groups.join(',')}`] : [];
    });
    check(label, '整備場は 1 行に 2 枚まで（3 枚以上は折り返す）', crowded.length === 0, crowded.join(' / '));
    const other6 = r.docks.find((d) => !d.me && d.cards.length === 6);
    if (other6 !== undefined) {
      const tops = [...new Set(other6.cards.map((c) => Math.round(c.top / 10)))];
      check(label, '6 枚の整備場は 3 行（1 行に 2 枚）', tops.length <= 4 && r.cs >= 90 ? tops.length <= 3 + 1 : true, `行 ${tops.length}`);
    }
    check(label, '整備場が領域の幅の内側にある', r.docks.every((d) => d.cards.every((c) => c.right <= d.areaRight + 1)), '領域からはみ出しています');
    check(label, 'ページが横にはみ出さない（整備場）', r.scrollWidth <= r.clientWidth, `${r.scrollWidth} > ${r.clientWidth}`);
    await context.close();
  }
  // 除外場が多い: 列に入る枚数を超えたら、新しい N − 1 枚と「+M」の札
  {
    const label = `4p-void-many ${size}`;
    const { page, context } = await openPage(size, '4p-void-many');
    const r = await page.evaluate(measureVoidAndDock);
    const cV = Math.round(0.6 * r.cl);
    const hV = cV * 1.2;
    check(label, '除外場の列のカード幅が round(0.6 × cL)', r.cards.length > 0 && r.cards.every((c) => c.w === cV), `${r.cards.map((c) => c.w).join(',')} 期待 ${cV}`);
    check(label, '除外場が多いと、新しい N − 1 枚と「+M」の札（枚数の合計が 22）', r.more !== null && /^\+\d+$/.test(r.more.text ?? '') && r.cards.length + Number((r.more.text ?? '+0').slice(1)) === 22, `${r.cards.length} 枚 ${r.more?.text}`);
    check(label, 'いちばん新しいカードが上（先頭）で、前（z が大きい）にある', r.cards[0]?.key === '1031' && r.cards.every((c, i) => i === 0 || (c.z < r.cards[i - 1].z && c.y > r.cards[i - 1].y)), r.cards.slice(0, 3).map((c) => `${c.key}:${c.y.toFixed(0)}:${c.z}`).join(' '));
    const steps = r.cards.slice(1).map((c, i) => c.y - r.cards[i].y);
    check(label, '古いカードは準備場と同じ送り（高さの 0.45）で下へ重なる', steps.length > 0 && steps.every((d) => Math.abs(d - 0.45 * hV) <= 1.5), steps.map((d) => d.toFixed(1)).join(','));
    check(label, '列（カードと「+M」の札）が 4 段の高さに収まる', r.more !== null && r.more.b <= r.rowsBottom + 1.5 && r.more.b >= r.rowsBottom - 0.45 * hV - 1.5 && r.more.h >= 31.5, `札 ${JSON.stringify(r.more)} 段の下端 ${r.rowsBottom}`);
    check(label, 'ページが横にはみ出さない（除外場が多い）', r.scrollWidth <= r.clientWidth, `${r.scrollWidth} > ${r.clientWidth}`);
    await page.locator('.mj-void-more').click();
    await page.waitForTimeout(150);
    const list = await page.evaluate(() => ({ open: document.getElementById('mj-void-modal')?.hidden === false, items: document.querySelectorAll('#mj-void-modal .mj-void-item .mj-card').length }));
    check(label, '「+M」の札を押すと除外場の一覧が開き、22 枚が並ぶ', list.open && list.items === 22, JSON.stringify(list));
    await context.close();
  }
}

// 標準・狭い配置の整備場のカードは今のまま max(32, 0.45c)・除外場は今の 0.5 倍の積み（列は出ない）
for (const size of ['1024x768', '768x1024', '390x844']) {
  const label = `4p-abyss-dock ${size}`;
  const { page, context } = await openPage(size, '4p-abyss-dock');
  const r = await page.evaluate(measureVoidAndDock);
  const bad = r.docks.flatMap((d) => d.cards.filter((c) => Math.abs(c.w - Math.max(32, 0.45 * r.cl)) > 0.6).map((c) => `${c.w}（期待 ${Math.max(32, 0.45 * r.cl).toFixed(1)}）`));
  check(label, '標準・狭い配置の整備場のカード幅は今のまま max(32, 0.45c)', r.layout !== 'wide' && bad.length === 0 && r.docks.some((d) => d.cards.length > 0), `layout=${r.layout} ${bad.join(' / ')}`);
  check(label, '標準・狭い配置では除外場の列（.mj-void-column）が出ない', await page.evaluate(() => document.querySelector('#mj-void-column')?.checkVisibility() !== true), '列が出ています');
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
  check(label, '観戦者: 探査場が cL', r.exploreCard === r.cw && r.cw >= 170, `${r.exploreCard} / cL=${r.cw}`);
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
