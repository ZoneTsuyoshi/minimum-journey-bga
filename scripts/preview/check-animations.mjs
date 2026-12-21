// カードの動き（animations=1）が有効なときの不具合を、プレビューで機械的に確かめる（Studio の実物で見つかったもの。024 §1・§7）。
// 手元のプレビューは既定で動きが切ってあるため、ほかの検査では見つからない。実行: npm run preview:check。Chrome の場所は環境変数 CHROME_PATH。CI には入れない。
// bga-cards の addCard は、要素がまだ document に無いと既定で fadeIn し、動いている間（約 500 ms）要素は置き場でなく animation surface にある。
/* global document, window, requestAnimationFrame, getComputedStyle */
import { chromium } from 'playwright-core';
import { startServer } from './serve.mjs';

const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const ME = 2310001;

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
  const context = await browser.newContext({ viewport: { width, height }, hasTouch: false, deviceScaleFactor: 1 });
  const page = await context.newPage();
  /** @type {string[]} */
  const errors = [];
  page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(`console.error: ${m.text()}`); });
  await page.addInitScript(() => {
    /** @type {any} */ (window).__rejections = [];
    window.addEventListener('unhandledrejection', (e) => /** @type {any} */ (window).__rejections.push(String(e.reason?.message ?? e.reason)));
  });
  await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture, touch: '0', animations: '1', ...extra })}`);
  await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
  const pageError = await page.evaluate(() => document.documentElement.dataset.error);
  if (pageError !== undefined) throw new Error(`${fixture} ${size}: ${pageError}`);
  await page.waitForLoadState('networkidle').catch(() => {});
  // 読み込み直後に走る動き（ResizeObserver → rAF の updateLayout など）が落ち着くのを待たない: 実物で壊れるのは、この最中だからである
  return { page, context, errors };
}

/** 除外場の列の状態と、animation surface に取り残されたカード（動きの最中でなく、置き場の外に出たままのもの）を数える */
const voidState = () => {
  const column = document.getElementById('mj-void-column');
  const shown = column?.querySelectorAll(':scope > .mj-card').length ?? 0;
  const more = column?.querySelector(':scope > .mj-void-more')?.textContent ?? '';
  const folded = /^\+(\d+)$/.exec(more)?.[1];
  const game = /** @type {any} */ (window).__mjGame;
  return {
    shown,
    folded: folded === undefined ? 0 : Number(folded),
    total: game.voidCards.length,
    onSurface: document.querySelectorAll('.bga-animations_animation-surface .mj-card').length,
    orphans: document.querySelectorAll('body > .mj-card').length,
    rejections: /** @type {any} */ (window).__rejections.length,
  };
};

// ---- 1. 除外場の列: 動きの最中に描き直しが重なっても壊れない ----
for (const [fixture, size] of [['4p-void', '1920x1080'], ['4p-void-many', '1920x1080'], ['4p-void', '1440x900']]) {
  const label = `${fixture} ${size} animations=1`;
  const { page, context, errors } = await openPage(size, fixture);
  const sample = (/** @type {string} */ when) => page.evaluate(voidState).then((r) => ({ when, ...r }));
  /** @type {any[]} */
  const samples = [];
  // 描き直しを続けて呼ぶ（updateLayout 経由・直接）。最中に置いた要素が surface に残ると、次の addCard が失敗する
  // 同期の例外は errors に記録して続ける（修正前は 2 回目の addCard が「not attached to any Stock」を投げる）
  const attempt = (/** @type {string} */ name) => page.evaluate((n) => {
    const g = /** @type {any} */ (window).__mjGame;
    try { if (n === 'twice') { g.renderVoid(); g.renderVoid(); } else g.updateLayout(); return ''; } catch (e) { return String(/** @type {any} */ (e).message); }
  }, name).then((m) => { if (m !== '') errors.push(`同期の例外: ${m}`); });
  await attempt('twice');
  samples.push(await sample('renderVoid x2 直後'));
  await attempt('layout');
  samples.push(await sample('updateLayout 直後'));
  // 窓の大きさを変える（ResizeObserver → rAF → updateLayout）
  const [w, h] = size.split('x').map(Number);
  await page.setViewportSize({ width: w - 40, height: h - 80 });
  await page.waitForTimeout(30);
  samples.push(await sample('窓の大きさを変えた直後'));
  await page.setViewportSize({ width: w, height: h });
  await page.waitForTimeout(30);
  // cardsRemoved の通知を続けて 2 回（列のカードを 2 枚、除外場へ）
  const sent = await page.evaluate(async (me) => {
    const g = /** @type {any} */ (window).__mjGame;
    const ids = [];
    for (const cost of Object.keys(g.rowStocks)) {
      for (const c of g.rowStocks[cost].getCards()) ids.push({ id: c.id, cardNo: c.cardNo, art: c.art });
    }
    const two = ids.slice(0, 2);
    const ps = two.map((card) => g.notif_cardsRemoved({ player_id: me, card, from: 'row', to: 'void' }));
    await new Promise((r) => requestAnimationFrame(() => r(null)));
    try { g.renderVoid(); } catch (e) { /** @type {any} */ (window).__rejections.push(String(/** @type {any} */ (e).message)); } // 通知の最中にもう 1 回
    await Promise.all(ps).catch((e) => { /** @type {any} */ (window).__rejections.push(String(e.message)); });
    return two.length;
  }, ME);
  samples.push(await sample('cardsRemoved x2 の直後'));
  await page.waitForTimeout(1500);
  samples.push(await sample('1.5 秒後'));
  const last = samples[samples.length - 1];
  check(label, '除外場の列: 通知を 2 回流せた', sent === 2, String(sent));
  check(label, '除外場の列: どの時点でも列の枚数 + 「+M」が除外場の枚数に合う（0 でない）', samples.every((s) => s.shown > 0 && s.shown + s.folded === s.total), JSON.stringify(samples));
  check(label, '除外場の列: animation surface にも body 直下にもカードが残らない', samples.every((s) => s.onSurface === 0 && s.orphans === 0), JSON.stringify(samples));
  check(label, '除外場の列: 未処理の拒否・エラーが 0 件', last.rejections === 0 && errors.length === 0, `${last.rejections} / ${errors.join(' | ')}`);
  check(label, '除外場の列: 一覧を開いても枚数が合う', await (async () => {
    await page.evaluate(() => { try { const g = /** @type {any} */ (window).__mjGame; g.toggleVoid(true); g.renderVoid(); } catch { /* 列が壊れていれば、枚数の検査で落ちる */ } });
    const n = await page.evaluate(() => document.querySelectorAll('#mj-void-modal-cards .mj-card').length);
    const total = await page.evaluate(() => /** @type {any} */ (window).__mjGame.voidCards.length);
    const surf = await page.evaluate(() => document.querySelectorAll('.bga-animations_animation-surface .mj-card').length);
    return n === total && surf === 0;
  })(), '一覧の枚数');
  await context.close();
}

// ---- 1b. 整備場の一覧・山札の一覧・除外場の一覧: 描き直しても stock が重ならない・要素が surface に残らない ----
{
  const label = '4p-abyss-dock 1280x800 animations=1';
  const { page, context, errors } = await openPage('1280x800', '4p-abyss-dock');
  const r = await page.evaluate(async (me) => {
    const g = /** @type {any} */ (window).__mjGame;
    g.toggleVoid(true);
    g.renderVoid();
    g.renderVoid();
    g.toggleDock(true, me);
    g.renderDockModal();
    g.renderDockModal();
    await new Promise((res) => setTimeout(res, 100));
    const ids = [...document.querySelectorAll('#mj-void-modal-cards .mj-card, #mj-dock-modal-cards .mj-card, #mj-void-column .mj-card')].map((el) => el.id);
    return {
      dockCards: document.querySelectorAll('#mj-dock-modal-cards .mj-card').length,
      duplicateIds: ids.length - new Set(ids).size,
      onSurface: document.querySelectorAll('.bga-animations_animation-surface .mj-card').length,
      rejections: /** @type {any} */ (window).__rejections.length,
    };
  }, ME);
  check(label, '一覧の窓: 描き直しても重複した ID・取り残された要素・未処理の拒否が無い', r.dockCards > 0 && r.duplicateIds === 0 && r.onSurface === 0 && r.rejections === 0 && errors.length === 0, `${JSON.stringify(r)} ${errors.join(' | ')}`);
  await context.close();
}

// ---- 2. 選択パネルの場所ごとの見出し: 動きがあっても、動きを切ったときと同じ見出しがパネルの中に出る ----
for (const fixture of ['4p-abyss-select-deck', '4p-abyss-select-dock', '4p-abyss-select-flip', '4p-explore-deck-banish', '4p-abyss-deck-banish']) {
  const read = () => ({
    heads: [...document.querySelectorAll('#mj-choice-cards .mj-choice-head')].map((t) => t.textContent ?? ''),
    pickHeads: [...document.querySelectorAll('#mj-choice-cards .mj-pick-head')].map((t) => t.textContent ?? ''),
    cards: document.querySelectorAll('#mj-choice-cards .mj-card').length,
    sections: (() => {
      const out = /** @type {number[]} */ ([]);
      for (const el of document.querySelectorAll('#mj-choice-cards > *')) {
        if (el.classList.contains('mj-choice-head')) out.push(0);
        else if (el.classList.contains('mj-card') && out.length > 0) out[out.length - 1]++;
      }
      return out;
    })(),
    onSurface: document.querySelectorAll('.bga-animations_animation-surface .mj-card').length,
  });
  const label = `${fixture} 1280x800`;
  const base = await openPage('1280x800', fixture, { animations: '0' });
  const expected = await base.page.evaluate(read);
  await base.context.close();
  const o = await openPage('1280x800', fixture);
  const got = await o.page.evaluate(read);
  check(label, '選択パネル: animations=1 でも見出し・段の枚数・本人だけの文字が animations=0 と同じ', JSON.stringify({ ...got, onSurface: 0 }) === JSON.stringify({ ...expected, onSurface: 0 }) && got.onSurface === 0 && o.errors.length === 0, `animations=1 ${JSON.stringify(got)} / animations=0 ${JSON.stringify(expected)} ${o.errors.join(' | ')}`);
  if (fixture === '4p-abyss-select-deck' || fixture.endsWith('deck-banish')) {
    check(label, '選択パネル: 場所ごとの見出しが 2 つ以上出て、段の枚数の合計がカードの枚数', got.heads.length >= 2 && got.sections.reduce((a, b) => a + b, 0) === got.cards, JSON.stringify(got));
  }
  await o.context.close();
}

// ---- 3. 準備場の選べるカードの印: 探査場の列・整備場と同じ mj-selectable（bga-cards の標準の点線にならない）----
{
  const label = '4p-abyss-select-rig 1280x800';
  const { page, context, errors } = await openPage('1280x800', '4p-abyss-select-rig', { animations: '0' });
  const r = await page.evaluate((me) => {
    const prep = document.getElementById(`mj-prep-${me}`);
    return {
      selectable: prep?.querySelectorAll('.mj-card-front.mj-selectable').length ?? 0,
      bgaDefault: document.querySelectorAll('[class*="bga-cards_selectable-card"], [class*="bga-cards_selected-card"], [class*="bga-cards_unselectable-card"]').length,
    };
  }, ME);
  check(label, '準備場の選択: 選べるカードが mj-selectable で、bga-cards の標準の点線のクラスが 1 つも付かない', r.selectable > 0 && r.bgaDefault === 0 && errors.length === 0, JSON.stringify(r));
  await context.close();
}

// ---- 3b. 選んだカードは「+」が「✓」に変わる（準備場・整備場・選択パネル・探査場の列・山。I-77）----
/** 面（または山）の ::after の形: '+'（選べる）/ 'check'（選んだ。背景の絵）/ 'none' */
const markOf = (/** @type {Element} */ el) => {
  const cs = getComputedStyle(el, '::after');
  if (cs.content === 'none' || cs.content === 'normal') return 'none';
  if (cs.content === '"+"') return '+';
  return cs.backgroundImage.includes('url(') ? 'check' : `other:${cs.content}`;
};
for (const [fixture, scope, label] of [
  ['4p-abyss-select-rig', `#mj-prep-${ME}`, '準備場'],
  ['4p-abyss-select-dock', `#mj-dock-${ME}`, '整備場'],
  ['4p-abyss-select-deck', '#mj-choice-cards', '選択パネル'],
  ['4p-explore-deck-banish', '#mj-choice-cards', 'ブラックホール発生機の選択パネル'],
]) {
  const { page, context, errors } = await openPage('1280x800', fixture, { animations: '0' });
  const cards = page.locator(`${scope} .mj-card:has(.mj-card-front.mj-selectable)`);
  const n = await cards.count();
  const id = n > 0 ? await cards.first().evaluate((el) => el.id) : '';
  if (n > 0) await page.locator(`#${id}`).dispatchEvent('click');
  await page.waitForTimeout(80);
  const r = await page.evaluate(({ scope: sc, id: cid, mk }) => {
    const fn = new Function('el', `return (${mk})(el)`);
    const picked = /** @type {HTMLElement} */ (document.getElementById(cid)).querySelector('.mj-card-front');
    const rest = [...document.querySelectorAll(`${sc} .mj-card-front.mj-selectable`)];
    return { picked: picked?.classList.contains('mj-selected') ? fn(picked) : 'not-selected', restMarks: [...new Set(rest.map((el) => fn(el)))], restN: rest.length };
  }, { scope, id, mk: markOf.toString() });
  check(`${fixture} 1280x800`, `選んだ印: ${label}の選んだカードは「✓」、残りの選べるカードは「+」`, n > 1 && r.picked === 'check' && r.restN > 0 && r.restMarks.length === 1 && r.restMarks[0] === '+' && errors.length === 0, `${n} ${JSON.stringify(r)} ${errors.join(' | ')}`);
  await context.close();
}
{
  const { page, context } = await openPage('1280x800', '4p-explore', { animations: '0' });
  const r = await page.evaluate((mk) => {
    const fn = new Function('el', `return (${mk})(el)`);
    const g = /** @type {any} */ (window).__mjGame;
    const cost = Object.keys(g.rowStocks).find((c) => g.rowStocks[c].getCards().some((/** @type {any} */ x) => g.rowStocks[c].isSelectable(x)));
    const stock = g.rowStocks[cost];
    const cards = stock.getCards().filter((/** @type {any} */ x) => stock.isSelectable(x));
    stock.selectCard(cards[0]);
    const face = (/** @type {any} */ c) => document.getElementById(g.cardsManager.getCardElementId(c))?.querySelector('.mj-card-front');
    const pile = document.querySelector('.mj-pile.mj-selectable');
    const before = pile === null ? 'no-pile' : fn(pile);
    pile?.classList.add('mj-selected');
    const after = pile === null ? 'no-pile' : fn(pile);
    return { picked: fn(face(cards[0])), others: cards.slice(1).map((/** @type {any} */ c) => fn(face(c))), before, after };
  }, markOf.toString());
  check('4p-explore 1280x800', '選んだ印: 探査場の列の選んだカードは「✓」、ほかは「+」。選んだ山は「✓」、選べる山は「+」', r.picked === 'check' && r.others.length > 0 && r.others.every((/** @type {string} */ m) => m === '+') && r.before === '+' && r.after === 'check', JSON.stringify(r));
  await context.close();
}

// ---- 4. 獲得したカードに選択の印が残らない（探査の状態を抜ける前・後のどちらの順でも）----
for (const order of ['前', '後']) {
  const label = `4p-explore 1280x800 animations=1 状態を抜けるのが獲得の${order}`;
  const { page, context, errors } = await openPage('1280x800', '4p-explore');
  const r = await page.evaluate(async ({ me, order: ord }) => {
    const g = /** @type {any} */ (window).__mjGame;
    const w = /** @type {any} */ (window);
    const selectableBefore = document.querySelectorAll('#mj-explore .mj-card .mj-selectable, #mj-explore .mj-card.mj-selectable').length;
    const cost = Object.keys(g.rowStocks).find((c) => g.rowStocks[c].getCards().some((/** @type {any} */ card) => document.getElementById(g.cardsManager.getCardElementId(card))?.querySelector('.mj-selectable') !== null && g.rowStocks[c].isSelectable?.(card)));
    const card = g.rowStocks[cost].getCards().find((/** @type {any} */ c) => g.rowStocks[cost].isSelectable(c));
    const raw = { id: card.id, cardNo: card.cardNo, art: card.art };
    const leave = () => w.__mjStates.ExploreChoose.onLeavingState({}, true);
    if (ord === '後') leave();
    await g.notif_cardAcquired({ player_id: me, card: raw, from: 'row', cost: Number(cost) });
    if (ord === '前') leave();
    await new Promise((res) => setTimeout(res, 50));
    const el = document.getElementById(g.cardsManager.getCardElementId(card));
    const acquired = document.getElementById(`mj-acquired-${me}`);
    return {
      selectableBefore,
      cost,
      inAcquired: el !== null && acquired?.contains(el) === true,
      leftover: el === null ? -1 : el.querySelectorAll('.mj-selectable, .mj-selected, .mj-unselectable').length + (['mj-selectable', 'mj-selected', 'mj-unselectable'].filter((c) => el.classList.contains(c)).length),
    };
  }, { me: ME, order });
  check(label, '獲得: 獲得の置き場へ動いたカードに mj-selectable・mj-selected・mj-unselectable が残らない', r.selectableBefore > 0 && r.inAcquired && r.leftover === 0 && errors.length === 0, `${JSON.stringify(r)} ${errors.join(' | ')}`);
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
console.log(`\ncheck-animations: ${total} 項目すべて通りました`);
