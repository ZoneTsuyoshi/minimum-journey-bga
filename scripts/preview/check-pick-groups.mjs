// 選択パネルの場所ごとのまとまり（024 §7.2。I-83）を、プレビューで機械的に確かめる。
// 4 か所（準備場 2・山札 1・獲得 1・裏向き 1。A156 の pick の形）の候補が、広い画面で 1 段に並び、狭い画面ではみ出さず、
// 1 か所に幅を超える枚数があれば中で折り返し、選択の動きが変わらず、場所の情報が無いパネルが今までどおりなことを確かめる。
// Chrome の場所は環境変数 CHROME_PATH。CI には入れない。引数: --shots（検査中の画面を scripts/preview/out/check/ に保存）
import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const saveShots = process.argv.includes('--shots');
const MOBILE_MAX_WIDTH = 980;
const FIXTURE = '4p-abyss-pick-places';
/** 場所ごとに 1 段ずつ並べていたとき（変更前）の、このfixtureでの選択パネルの高さ。1920×1080 と 1366×768 */
const BEFORE_HEIGHT = { '1920x1080': 1072, '1366x768': 760 };
/** 同じく狭い画面（390×844・360×780）の変更前の高さ */
const BEFORE_NARROW = { '390x844': 472, '360x780': 443 };

const { server, url } = await startServer(0);
const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true });
const shotDir = path.join(here, 'out', 'check');
if (saveShots) await mkdir(shotDir, { recursive: true });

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
  /** @type {string[]} */
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture, touch: touch ? '1' : '0', ...extra })}`);
  await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
  const pageError = await page.evaluate(() => document.documentElement.dataset.error);
  if (pageError !== undefined) {
    throw new Error(`${fixture} ${size}: ${pageError}`);
  }
  await page.waitForLoadState('networkidle').catch(() => {});
  return { page, context, errors };
}

/** パネルの形を測る（まとまりごとの位置・見出し・カードの位置） */
const measure = () => {
  const box = (/** @type {Element} */ el) => { const r = el.getBoundingClientRect(); return { l: r.left, r: r.right, t: r.top, b: r.bottom }; };
  const holder = document.getElementById('mj-choice-cards');
  const panel = document.getElementById('mj-choice');
  if (holder === null || panel === null) return null;
  const groups = [...holder.querySelectorAll('.mj-choice-group')].map((g) => ({
    box: box(g),
    head: g.querySelector('.mj-choice-head')?.textContent ?? null,
    headBox: g.querySelector('.mj-choice-head') === null ? null : box(/** @type {Element} */ (g.querySelector('.mj-choice-head'))),
    headWhiteSpace: g.querySelector('.mj-choice-head') === null ? '' : getComputedStyle(/** @type {Element} */ (g.querySelector('.mj-choice-head'))).whiteSpace,
    cards: [...g.querySelectorAll('.mj-card')].map(box),
  }));
  return {
    panelHeight: panel.getBoundingClientRect().height,
    holder: box(holder),
    holderClass: holder.className,
    holderChildren: [...holder.children].map((c) => c.className),
    groups,
    cardsTotal: holder.querySelectorAll('.mj-card').length,
    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
  };
};

const EPS = 1;
/** 計測が想定の形でないとき（まとまりが無いなど）に例外にせず、不一致として扱う */
const safe = (/** @type {() => boolean} */ fn) => { try { return fn(); } catch { return false; } };
const sameRow = (/** @type {number[]} */ v) => Math.max(...v) - Math.min(...v) <= EPS;
const WANT_HEADS = 'In your rig (2)|In your deck (1)|Gained (1)|Face down (1)';

// ---- (a) 広い画面: 4 つのまとまりが 1 段に並び、高さが変更前の半分以下 ----
for (const size of /** @type {('1920x1080' | '1366x768')[]} */ (['1920x1080', '1366x768'])) {
  const label = `${size} ${FIXTURE}`;
  const o = await openPage(size, FIXTURE);
  const r = await o.page.evaluate(measure);
  if (r === null) throw new Error('選択パネルが無い');
  check(label, '4 か所の候補: 場所ごとのまとまりが 4 つ、見出しと順（準備場 → 山札 → 獲得 → 裏向き）と枚数が合う', r.groups.length === 4 && r.groups.map((g) => g.head).join('|') === WANT_HEADS && r.groups.map((g) => g.cards.length).join(',') === '2,1,1,1', JSON.stringify(r.groups.map((g) => [g.head, g.cards.length])));
  check(label, '4 か所の候補: まとまりが左から右へ 1 段に並び、上の端がそろう', sameRow(r.groups.map((g) => g.box.t)) && r.groups.every((g, i) => i === 0 || g.box.l >= r.groups[i - 1].box.r - EPS), JSON.stringify(r.groups.map((g) => g.box)));
  check(label, '4 か所の候補: まとまりの間は 24 px・まとまりの中のカードの間は 8 px', safe(() => r.groups.every((g, i) => i === 0 || Math.abs(g.box.l - r.groups[i - 1].box.r - 24) <= EPS) && (() => { const c = r.groups[0].cards; return Math.abs(c[1].l - c[0].r - 8) <= EPS; })()), JSON.stringify(r.groups.map((g) => g.box)));
  check(label, '4 か所の候補: 見出しは折り返さず、線の幅はまとまりの幅で、カードは見出しの下にある', r.groups.every((g) => g.headBox !== null && g.headWhiteSpace === 'nowrap' && Math.abs(g.headBox.l - g.box.l) <= EPS && Math.abs(g.headBox.r - g.box.r) <= EPS && g.cards.every((c) => c.t >= (g.headBox?.b ?? 0) - EPS && c.l >= g.box.l - EPS && c.r <= g.box.r + EPS)), JSON.stringify(r.groups.map((g) => [g.headBox, g.cards])));
  check(label, '4 か所の候補: 並びがパネルの中で中央に寄る', safe(() => { const left = r.groups[0].box.l - r.holder.l; const right = r.holder.r - r.groups[3].box.r; return Math.abs(left - right) <= 2; }), JSON.stringify({ holder: r.holder, groups: r.groups.map((g) => g.box) }));
  check(label, '4 か所の候補: パネルの高さが変更前（場所ごとに 1 段）の半分以下', r.panelHeight <= BEFORE_HEIGHT[size] / 2, `${r.panelHeight} px（変更前 ${BEFORE_HEIGHT[size]} px）`);
  check(label, '4 か所の候補: 横にはみ出さない・エラーが無い', r.overflow <= 0 && o.errors.length === 0, `${r.overflow} ${o.errors.join(' / ')}`);
  if (saveShots) await o.page.locator('#mj-choice').screenshot({ path: path.join(shotDir, `pick-groups-${size}.png`) });
  await o.context.close();
}

// ---- (b) 狭い画面: 横にはみ出さず、まとまりの途中で分かれない ----
for (const size of /** @type {('390x844' | '360x780')[]} */ (['390x844', '360x780'])) {
  const label = `${size} ${FIXTURE}`;
  const o = await openPage(size, FIXTURE);
  const r = await o.page.evaluate(measure);
  if (r === null) throw new Error('選択パネルが無い');
  check(label, '狭い画面: 横にはみ出さず、まとまりがパネルの幅の内側に収まる', r.overflow <= 0 && r.groups.every((g) => g.box.l >= r.holder.l - EPS && g.box.r <= r.holder.r + EPS), JSON.stringify({ o: r.overflow, holder: r.holder, groups: r.groups.map((g) => g.box) }));
  check(label, '狭い画面: まとまりの途中で分かれない（見出し・カードがまとまりの箱の中。見出しはカードの上）', r.groups.length === 4 && r.groups.every((g) => g.headBox !== null && g.headBox.t >= g.box.t - EPS && g.cards.every((c) => c.t >= (g.headBox?.b ?? 0) - EPS && c.b <= g.box.b + EPS && c.l >= g.box.l - EPS && c.r <= g.box.r + EPS)), JSON.stringify(r.groups.map((g) => [g.box, g.headBox, g.cards])));
  check(label, '狭い画面: まとまり同士が重ならない・まとまりの間は 16 px（同じ段）', r.groups.every((a, i) => r.groups.every((b, j) => j <= i || a.box.b <= b.box.t + EPS || b.box.b <= a.box.t + EPS || a.box.r <= b.box.l - EPS || b.box.r <= a.box.l - EPS)) && r.groups.every((g, i) => i === 0 || !(Math.abs(g.box.t - r.groups[i - 1].box.t) <= EPS) || Math.abs(g.box.l - r.groups[i - 1].box.r - 16) <= EPS), JSON.stringify(r.groups.map((g) => g.box)));
  check(label, '狭い画面: パネルの高さが変更前（場所ごとに 1 段）より低い', r.groups.length === 4 && r.panelHeight < BEFORE_NARROW[size] - 20, `${r.panelHeight} px（変更前 ${BEFORE_NARROW[size]} px）`);
  check(label, '狭い画面: エラーが無い', o.errors.length === 0, o.errors.join(' / '));
  if (saveShots) await o.page.locator('#mj-choice').screenshot({ path: path.join(shotDir, `pick-groups-${size}.png`) });
  await o.context.close();
}

// ---- パネルを直接開く（Game#showPickPanel）ためのカード ----
const manyCards = (/** @type {string} */ zone, /** @type {number} */ n, /** @type {number} */ base) => [5, 9, 12, 14, 16, 20, 21, 22, 23, 24, 25, 26].slice(0, n).map((cardNo, i) => ({ id: base + i, cardNo, art: 0, zone }));

// ---- (c) 1 か所に幅を超える枚数: そのまとまりが幅いっぱいを使い、中で折り返す ----
for (const size of ['390x844', '1280x800']) {
  const label = `${size} 12 枚の山札`;
  const o = await openPage(size, FIXTURE);
  const r = await o.page.evaluate((cards) => {
    const game = /** @type {any} */ (window).__mjGame;
    game.showPickPanel('Test', [...cards.deck, ...cards.prep], 2, () => {});
    return null;
  }, { deck: manyCards('deck', 12, 7000), prep: manyCards('prep', 2, 7100) });
  void r;
  const m = await o.page.evaluate(measure);
  if (m === null) throw new Error('選択パネルが無い');
  const deck = m.groups.find((g) => g.head === 'In your deck (12)');
  const rows = deck === undefined ? 0 : new Set(deck.cards.map((c) => Math.round(c.t))).size;
  check(label, '幅を超える場所: そのまとまりが幅いっぱいを使い、中のカードが折り返す', deck !== undefined && Math.abs(deck.box.l - m.holder.l) <= EPS && Math.abs(deck.box.r - m.holder.r) <= EPS && rows >= 2, JSON.stringify({ holder: m.holder, deck: deck?.box, rows }));
  check(label, '幅を超える場所: 見出しは 1 つ・まとまりの途中で分かれず、他のまとまり（準備場）が離れすぎない・横にはみ出さない', deck !== undefined && deck.headBox !== null && deck.cards.every((c) => c.t >= (deck.headBox?.b ?? 0) - EPS && c.b <= deck.box.b + EPS && c.r <= deck.box.r + EPS && c.l >= deck.box.l - EPS) && m.overflow <= 0, JSON.stringify(deck));
  if (saveShots) await o.page.locator('#mj-choice').screenshot({ path: path.join(shotDir, `pick-groups-many-${size}.png`) });
  await o.context.close();
}

// ---- (d) 選ぶ・選び直す・上限を超えたとき。動きがあっても同じ ----
for (const animations of ['0', '1']) {
  const label = `1280x800 animations=${animations}`;
  const o = await openPage('1280x800', FIXTURE, { animations });
  await o.page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    /** @type {any} */ (window).__picked = [];
    const cards = [
      { id: 11, cardNo: 5, art: 0, zone: 'deck' }, { id: 12, cardNo: 9, art: 0, zone: 'deck' },
      { id: 13, cardNo: 16, art: 0, zone: 'acquired' }, { id: 14, cardNo: 20, art: 0, zone: 'facedown' },
      { id: 15, cardNo: 2, art: 2, zone: 'prep' },
    ];
    game.showPickPanel('Test', cards, 2, (/** @type {number[]} */ ids) => /** @type {any} */ (window).__picked.push(ids));
  });
  const cards = o.page.locator('#mj-choice-cards .mj-card');
  const selected = () => o.page.evaluate(() => document.querySelectorAll('#mj-choice-cards .mj-card-front.mj-selected').length);
  const last = () => o.page.evaluate(() => { const p = /** @type {any} */ (window).__picked; return p[p.length - 1]; });
  // 並び順は prep(15) → deck(11, 12) → acquired(13) → facedown(14)。nth(0) = 15、nth(2) = 12、nth(4) = 14
  const order = await o.page.evaluate(() => [...document.querySelectorAll('#mj-choice-cards .mj-card')].map((el) => el.id));
  check(label, '選択: カードの並びがまとまりの順（準備場 → 山札 → 獲得 → 裏向き）', order.map((id) => id.match(/pick-(\d+)/)?.[1]).join(',') === '15,11,12,13,14', order.join(','));
  const selectable = await o.page.locator('#mj-choice-cards .mj-card-front.mj-selectable').count();
  check(label, '選択: 5 枚とも選べる印（mj-selectable）が付く', selectable === 5, String(selectable));
  await cards.nth(0).click();
  const a = await last();
  await cards.nth(2).click();
  const b = await last();
  const nb = await selected();
  await cards.nth(4).click();
  const c = await last();
  const nc = await selected();
  await cards.nth(0).click();
  const d = await last();
  const nd = await selected();
  check(label, '選択: 1 枚選ぶと元の ID で返り、2 枚選べ、3 枚目は上限で選べず（選択は 2 枚のまま）、選び直せる', JSON.stringify([a, b, nb, c, nc, d, nd]) === JSON.stringify([[15], [15, 12], 2, [15, 12], 2, [12], 1]), JSON.stringify([a, b, nb, c, nc, d, nd]));
  // 閉じる: 要素が残らず、続けて別のパネルを開いても正しい
  const after = await o.page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    const holder = /** @type {HTMLElement} */ (document.getElementById('mj-choice-cards'));
    game.hideChoicePanel();
    const closed = { children: holder.children.length, cls: holder.classList.contains('mj-pick-grouped'), cards: document.querySelectorAll('#mj-choice-cards .mj-card, [id^="mj-card-pick"]').length, hidden: /** @type {HTMLElement} */ (document.getElementById('mj-choice')).hidden };
    game.showPickPanel('Test 2', [{ id: 21, cardNo: 5, art: 0, zone: 'deck' }, { id: 22, cardNo: 9, art: 0, zone: 'prep' }], 1, () => {});
    const reopened = { groups: holder.querySelectorAll('.mj-choice-group').length, cards: holder.querySelectorAll('.mj-card').length, heads: [...holder.querySelectorAll('.mj-choice-head')].map((h) => h.textContent) };
    game.hideChoicePanel();
    game.showPickPanel('Test 3', [{ id: 31, cardNo: 5, art: 0 }, { id: 32, cardNo: 9, art: 0 }], 1, () => {});
    const plain = { groups: holder.querySelectorAll('.mj-choice-group').length, heads: holder.querySelectorAll('.mj-choice-head').length, direct: [...holder.children].filter((el) => el.classList.contains('mj-card')).length, cls: holder.classList.contains('mj-pick-grouped') };
    game.hideChoicePanel();
    return { closed, reopened, plain };
  });
  check(label, '閉じる: 要素もまとまりの印も残らず、続けて別のパネルを開いても正しい（まとまり 2・カード 2。場所の情報の無いパネルはまとまり無し）', after.closed.children === 0 && !after.closed.cls && after.closed.cards === 0 && after.closed.hidden && after.reopened.groups === 2 && after.reopened.cards === 2 && after.reopened.heads.join('|') === 'In your rig (1)|In your deck (1)' && after.plain.groups === 0 && after.plain.heads === 0 && after.plain.direct === 2 && !after.plain.cls, JSON.stringify(after));
  check(label, '選択: エラーが無い', o.errors.length === 0, o.errors.join(' / '));
  await o.context.close();
}

// ---- (e) 1 か所だけ・場所の情報が無いパネル・知らない zone ----
{
  const label = '1280x800 そのほかの形';
  const o = await openPage('1280x800', FIXTURE);
  const single = await o.page.evaluate((cards) => {
    const game = /** @type {any} */ (window).__mjGame;
    game.showPickPanel('Test', cards, 1, () => {});
    return null;
  }, manyCards('void', 3, 7200));
  void single;
  const one = await o.page.evaluate(measure);
  check(label, '1 か所だけ: まとまりが 1 つで、見出しと 3 枚が同じまとまりに入る', one !== null && one.groups.length === 1 && one.groups[0].head === 'In the void (3)' && one.groups[0].cards.length === 3 && sameRow(one.groups[0].cards.map((c) => c.t)), JSON.stringify(one?.groups));
  await o.page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    game.showPickPanel('Test', [{ id: 41, cardNo: 5, art: 0, zone: 'mystery' }, { id: 42, cardNo: 9, art: 0, zone: 'deck' }, { id: 43, cardNo: 12, art: 0, zone: 'other' }], 1, () => {});
  });
  const unknown = await o.page.evaluate(measure);
  check(label, '知らない zone: 見出しなしのまとまり 1 つが最後に出る（山札のまとまりの後ろ）', unknown !== null && unknown.groups.length === 2 && unknown.groups[0].head === 'In your deck (1)' && unknown.groups[1].head === null && unknown.groups[1].cards.length === 2, JSON.stringify(unknown?.groups.map((g) => [g.head, g.cards.length])));
  await o.page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    game.showPickPanel('Test', [{ id: 51, cardNo: 5, art: 0, caption: 'Now' }, { id: 52, cardNo: 9, art: 0, head: 'After' }], 1, () => {});
  });
  const plain = await o.page.evaluate(measure);
  check(label, '場所の情報が無いパネル: まとまり・見出しが無く、カードが並びの直下にあり、今までの並び（gap 8 px・折り返し）', plain !== null && plain.groups.length === 0 && plain.holderChildren.length === 2 && plain.holderChildren.every((c) => c.includes('mj-card')) && !plain.holderClass.includes('mj-pick-grouped') && plain.cardsTotal === 2, JSON.stringify(plain));
  check(label, 'エラーが無い', o.errors.length === 0, o.errors.join(' / '));
  await o.context.close();
}

await browser.close();
server.close();
if (failures.length > 0) {
  console.error(`check-pick-groups: ${failures.length} 件の失敗`);
  for (const f of failures) console.error(`  [${f.label}] ${f.item}\n    ${String(f.message).slice(0, 600)}`);
  process.exit(1);
}
console.log(`check-pick-groups: OK（${[...passed.values()].reduce((a, b) => a + b, 0)} 件。${passed.size} 項目）`);
