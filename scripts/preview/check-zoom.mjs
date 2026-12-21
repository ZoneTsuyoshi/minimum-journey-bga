// 拡大表示・ツールチップ・準備場などを、プレビューで機械的に確かめる（014 §9.2）。実行: npm run preview:check
// Chrome の場所は環境変数 CHROME_PATH（preview:shots と同じ）。CI には入れない（Chrome が要るため）。
// 引数: --shots（検査中の画面を scripts/preview/out/check/ に保存する）、--ignore-i21（I-21 待ちの項目の失敗を、終了コードに数えない）
import { chromium } from 'playwright-core';
import { mkdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
// 先頭の 1280x480 は、低い画面の検査用（下の欄がスクロールになる）
const MOUSE_SIZES = ['1280x480', '1280x800', '1366x768', '1440x900', '1920x1080'];
const TOUCH_SIZES = ['390x844', '768x1024'];
// 準備場の横スクロールの検査に使う幅（shoot.mjs の SIZES と同じ）
const ALL_SIZES = ['360x780', '390x844', '768x1024', '1024x768', '1280x800', '1366x768', '1440x900', '1920x1080', '2560x1440'];
const MOBILE_MAX_WIDTH = 980;
const FIXTURES = ['4p-explore', '4p-prep-late', '4p-prep-long', '4p-void', '4p-abyss-faces'];
// 画面の寸法ごとの検査（準備場・title・横はみ出し）に使う fixture
const SIZE_FIXTURES = ['4p-prep-late', '4p-prep-long', '4p-void'];

const argv = process.argv.slice(2);
const saveShots = argv.includes('--shots');
const ignoreI21 = argv.includes('--ignore-i21');
for (const a of argv) {
  if (a !== '--shots' && a !== '--ignore-i21') {
    throw new Error(`不明な引数: ${a}（--shots / --ignore-i21）`);
  }
}

/** @type {{ label: string, item: string, message: string, i21: boolean }[]} */
const failures = [];
/** @type {Map<string, number>} */
const passed = new Map();
/**
 * @param {string} label 画面の名前
 * @param {string} item 検査項目
 * @param {boolean} ok
 * @param {string} message
 * @param {boolean} [i21] I-21（ジャンプリンク・準備場の横スクロール）の実装を前提にする項目
 */
function check(label, item, ok, message, i21 = false) {
  if (ok) {
    passed.set(item, (passed.get(item) ?? 0) + 1);
  } else {
    failures.push({ label, item, message, i21 });
  }
}

// ---- 最長の英文を CardTexts.php（生成物）から取り出す ----
const php = await readFile(path.join(here, '..', '..', 'src', 'modules', 'php', 'Material', 'CardTexts.php'), 'utf8');
const texts = [...php.matchAll(/'text' => clienttranslate\('((?:[^'\\]|\\.)*)'\)/g)].map((m) => m[1].replace(/\\'/g, "'"));
if (texts.length === 0) {
  throw new Error('CardTexts.php から効果文を取り出せません');
}
const LONGEST = texts.reduce((longest, text) => (text.length > longest.length ? text : longest));

const { server, url } = await startServer(0);
const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true });
const shotDir = path.join(here, 'out', 'check');
if (saveShots) {
  await mkdir(shotDir, { recursive: true });
}

/**
 * @param {import('playwright-core').Browser} b
 * @param {string} size
 * @param {boolean} touch
 * @param {string} fixture
 */
async function openPage(b, size, touch, fixture) {
  const [width, height] = size.split('x').map(Number);
  const context = await b.newContext({ viewport: { width, height }, hasTouch: touch, isMobile: false, deviceScaleFactor: 1 });
  const page = await context.newPage();
  /** @type {string[]} */
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture, touch: touch ? '1' : '0' })}`);
  await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
  const pageError = await page.evaluate(() => document.documentElement.dataset.error);
  if (pageError !== undefined) {
    throw new Error(`${fixture} ${size}: ${pageError}`);
  }
  await page.waitForLoadState('networkidle').catch(() => {});
  // 全カードの効果文を最長の英文にする（showZoom は cardInfo を開くたびに読む）
  // ABYSS の fixture（022 I-62）は、凡例がいちばん高くなる形にする: 整備中（中の発動条件つき）の 2 段の効果 + 帰還整備の印（下の欄の行が増える）
  await page.evaluate(([text, abyss]) => {
    const game = /** @type {any} */ (window).__mjGame;
    for (const info of Object.values(game.cardInfo)) {
      /** @type {any} */ (info).effects = abyss === 'abyss'
        ? [{ trigger: 'maintaining', dockedInner: 'power-change', priority: 2, text }, { trigger: 'fame-change', dockedInner: null, priority: 2, text }]
        : [{ trigger: 'draw', priority: 2, text }];
      if (abyss === 'abyss') /** @type {any} */ (info).returnDock = true;
    }
  }, [LONGEST, fixture === '4p-abyss-faces' ? 'abyss' : 'standard']);
  // 下に届いた click を、bubble のリスナーで記録する
  await page.evaluate(() => {
    const w = /** @type {any} */ (window);
    w.__clicks = [];
    document.addEventListener('click', (event) => {
      const card = event.target instanceof Element ? event.target.closest('.mj-card') : null;
      w.__clicks.push(card?.getAttribute('aria-label') ?? (event.target instanceof Element ? event.target.tagName : '?'));
    });
  });
  return { page, context, errors };
}

/** 拡大表示の状態を測る */
const measureZoom = () => {
  const zoom = document.getElementById('mj-zoom');
  const text = document.getElementById('mj-zoom-text');
  const bar = document.getElementById('page-title');
  if (zoom === null || text === null || zoom.hidden) {
    return null;
  }
  const r = zoom.getBoundingClientRect();
  return {
    rect: { left: r.left, top: r.top, right: r.right, bottom: r.bottom },
    textClipped: text.scrollHeight - text.clientHeight > 1 && getComputedStyle(text).overflowY !== 'auto',
    textScrollHeight: text.scrollHeight,
    textClientHeight: text.clientHeight,
    scrollMode: text.classList.contains('mj-zoom-text-scroll'),
    layout: zoom.dataset.mjZoomLayout,
    barBottom: bar === null ? 0 : bar.getBoundingClientRect().bottom,
    viewWidth: Math.min(window.innerWidth, document.documentElement.clientWidth),
    viewHeight: window.innerHeight,
    html: text.innerHTML,
  };
};

/** @param {{ left: number, top: number, right: number, bottom: number }} a @param {{ left: number, top: number, right: number, bottom: number }} b */
const intersects = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;

// ---- マウス: 位置・寸法 ----
for (const size of MOUSE_SIZES) {
  for (const fixture of FIXTURES) {
    const label = `マウス ${size} ${fixture}`;
    const { page, context, errors } = await openPage(browser, size, false, fixture);
    // 画面の中の盤面のカードから、左・中・右・下のものなどを選ぶ（画面内で、ステータスバーに隠れず、いちばん上の要素のもの）
    const picks = await page.evaluate(() => {
      const bar = document.getElementById('page-title')?.getBoundingClientRect().bottom ?? 0;
      const cards = [...document.querySelectorAll('#mj-board .mj-card[data-mj-key]')].filter((el) => {
        const r = el.getBoundingClientRect();
        return r.width > 20 && r.top >= bar + 4 && r.bottom <= window.innerHeight - 4 && r.left >= 0 && r.right <= window.innerWidth
          && el.checkVisibility();
      });
      const ids = cards.map((el, i) => {
        el.setAttribute('data-pv-pick', String(i));
        return i;
      });
      const n = ids.length;
      return n === 0 ? [] : [...new Set([0, Math.floor(n / 4), Math.floor(n / 2), Math.floor((n * 3) / 4), n - 1])];
    });
    check(label, '拡大表示を検査できるカードがある', picks.length > 0, '画面内にカードがありません');
    for (const pick of picks) {
      const box = await page.locator(`[data-pv-pick="${pick}"]`).boundingBox();
      if (box === null) {
        continue;
      }
      await page.mouse.move(2, 2);
      await page.waitForTimeout(80);
      await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
      await page.waitForTimeout(650);
      const z = await page.evaluate(measureZoom);
      const where = `${label} カード#${pick}`;
      if (z === null) {
        check(where, '拡大表示が開く', false, 'ホバーしても開きません');
        continue;
      }
      check(where, '英文が切れない', z.scrollMode || !z.textClipped, `scrollHeight ${z.textScrollHeight} > clientHeight ${z.textClientHeight}`);
      check(where, '画面内', z.rect.left >= -0.5 && z.rect.top >= -0.5 && z.rect.right <= z.viewWidth + 0.5 && z.rect.bottom <= z.viewHeight + 0.5,
        `rect=${JSON.stringify(z.rect)} view=${z.viewWidth}x${z.viewHeight}`);
      check(where, 'ステータスバーの下', z.rect.top >= z.barBottom - 0.5, `top=${z.rect.top} barBottom=${z.barBottom}`);
      check(where, 'ホバーしたカードと重ならない', !intersects(z.rect, { left: box.x, top: box.y, right: box.x + box.width, bottom: box.y + box.height }),
        `zoom=${JSON.stringify(z.rect)} card=${JSON.stringify(box)}`);
      if (saveShots && pick === picks[0]) {
        await page.screenshot({ path: path.join(shotDir, `mouse-${fixture}-${size}-${pick}.png`) });
      }
    }
    check(label, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
    await context.close();
  }
}

// ---- タッチ: 操作 ----
/**
 * 長押し（CDP で touchStart → 待つ → touchEnd）
 * @param {import('playwright-core').Page} page
 * @param {import('playwright-core').CDPSession} cdp
 * @param {number} x
 * @param {number} y
 * @param {number} [hold]
 */
async function longPress(page, cdp, x, y, hold = 650) {
  await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] });
  await page.waitForTimeout(hold);
  await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  await page.waitForTimeout(150);
}

const cardCenter = (/** @type {string} */ selector, /** @type {number} */ index) => `
  (() => {
    const el = [...document.querySelectorAll(${JSON.stringify(selector)})].filter((e) => e.checkVisibility())[${index}];
    if (!el) return null;
    el.scrollIntoView({ block: 'center' });
    const r = el.getBoundingClientRect();
    return { x: r.x + r.width / 2, y: r.y + r.height / 2, name: el.getAttribute('aria-label') };
  })()`;

const selectableSel = '#mj-explore .mj-card:has(.mj-selectable), #mj-explore .mj-card.mj-selectable';

for (const size of TOUCH_SIZES) {
  const label = `タッチ ${size} 4p-explore`;
  /** @param {import('playwright-core').Page} page @param {import('playwright-core').CDPSession} cdp */
  const makeCtx = (page, cdp) => ({
    page,
    cdp,
    isOpen: () => page.evaluate(() => document.getElementById('mj-zoom')?.hidden === false),
    // 選ばれたカードの数（カード本体か面に mj-selected が付いたもの）
    selected: () => page.evaluate(() => [...document.querySelectorAll('.mj-card')].filter((c) => c.matches('.mj-selected') || c.querySelector('.mj-selected') !== null).length),
    clicks: () => page.evaluate(() => /** @type {any} */ (window).__clicks.length),
    clearClicks: () => page.evaluate(() => {
      /** @type {any} */ (window).__clicks.length = 0;
    }),
    center: (/** @type {string} */ selector, /** @type {number} */ index) => page.evaluate(cardCenter(selector, index)),
  });
  /**
   * 操作ごとに新しいページを開く（選択の状態が前の操作に引きずられないように）
   * @param {(ctx: ReturnType<typeof makeCtx>) => Promise<void>} body
   */
  const scenario = async (body) => {
    const { page, context, errors } = await openPage(browser, size, true, '4p-explore');
    const cdp = await context.newCDPSession(page);
    await body(makeCtx(page, cdp));
    check(label, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
    await context.close();
  };

  // 1・2. 長押し → 拡大が開き、案内が出て、指を離しても閉じない。拡大のタップでそのカードが選ばれ、閉じる
  await scenario(async ({ page, cdp, isOpen, selected, center }) => {
    const target = /** @type {{ x: number, y: number } | null} */ (await center(selectableSel, 0));
    check(label, '選べるカードがある（検査の前提）', target !== null, '4p-explore に選べるカードが見つかりません');
    if (target === null) {
      return;
    }
    await page.waitForTimeout(100);
    await longPress(page, cdp, target.x, target.y);
    const z = await page.evaluate(measureZoom);
    check(label, '長押しで拡大表示が開き、指を離しても閉じない', z !== null, '開いていません（開かなかったか、指を離した直後に閉じた）');
    if (z === null) {
      return;
    }
    check(label, '「Tap the card to select it」が出る', z.html.includes('Tap the card to select it'), '文が出ません');
    check(label, '英文が切れない（タッチ）', z.scrollMode || !z.textClipped, `scrollHeight ${z.textScrollHeight} > clientHeight ${z.textClientHeight}`);
    check(label, '画面内（タッチ）', z.rect.left >= -0.5 && z.rect.top >= -0.5 && z.rect.right <= z.viewWidth + 0.5 && z.rect.bottom <= z.viewHeight + 0.5,
      `rect=${JSON.stringify(z.rect)} view=${z.viewWidth}x${z.viewHeight}`);
    check(label, 'ステータスバーの下（タッチ）', z.rect.top >= z.barBottom - 0.5, `top=${z.rect.top} barBottom=${z.barBottom}`);
    if (saveShots) {
      await page.screenshot({ path: path.join(shotDir, `touch-longpress-${size}.png`) });
    }
    await page.touchscreen.tap((z.rect.left + z.rect.right) / 2, (z.rect.top + z.rect.bottom) / 2);
    await page.waitForTimeout(200);
    const [sel, open] = [await selected(), await isOpen()];
    check(label, '拡大表示のタップでそのカードが選ばれ、閉じる', sel === 1 && !open, `selected=${sel} open=${open}`);
  });

  // 2b. 選んであるカードの長押し → 拡大のタップは、閉じるだけで選択を変えない。案内も出ない（I-82）
  await scenario(async ({ page, cdp, isOpen, selected, center }) => {
    const t = /** @type {{ x: number, y: number } | null} */ (await center(selectableSel, 0));
    if (t === null) {
      return;
    }
    await page.touchscreen.tap(t.x, t.y);
    await page.waitForTimeout(250);
    check(label, '選んであるカードの検査の前提（単発タップで 1 枚選ばれる）', (await selected()) === 1, `selected=${await selected()}`);
    const t2 = /** @type {{ x: number, y: number } | null} */ (await center('#mj-explore .mj-card:has(.mj-selected), #mj-explore .mj-card.mj-selected', 0));
    if (t2 === null) {
      check(label, '選んであるカードが見つかる', false, '見つかりません');
      return;
    }
    await longPress(page, cdp, t2.x, t2.y);
    const z = await page.evaluate(measureZoom);
    check(label, '選んであるカードの長押しで拡大表示が開く', z !== null, '開いていません');
    if (z === null) {
      return;
    }
    check(label, '選んであるカードの拡大に「Tap the card to select it」が出ない', !z.html.includes('Tap the card to select it'), '文が出ています');
    await page.touchscreen.tap((z.rect.left + z.rect.right) / 2, (z.rect.top + z.rect.bottom) / 2);
    await page.waitForTimeout(200);
    const [sel, open] = [await selected(), await isOpen()];
    check(label, '選んであるカードの拡大のタップは閉じるだけで、選択が残る', sel === 1 && !open, `selected=${sel} open=${open}`);
  });

  // 3. 選べるカードの単発タップは、拡大表示を開かずに選ぶ
  await scenario(async ({ page, isOpen, selected, center }) => {
    const t = /** @type {{ x: number, y: number } | null} */ (await center(selectableSel, 0));
    if (t === null) {
      return;
    }
    await page.touchscreen.tap(t.x, t.y);
    await page.waitForTimeout(250);
    const [sel, open] = [await selected(), await isOpen()];
    check(label, '選べるカードの単発タップは拡大せずに選ぶ', !open && sel === 1, `open=${open} selected=${sel}`);
  });

  // 4. 選べないカードのタップで拡大を開き、その上の「下に選べるカードがある所」をタップしても、下に届かない
  await scenario(async ({ page, isOpen, selected, clicks, clearClicks, center }) => {
    const total = await page.evaluate(() => [...document.querySelectorAll('#mj-board .mj-card[data-mj-key]')].filter((e) => e.checkVisibility()).length);
    let probed = false;
    for (let i = 0; i < total && !probed; i++) {
      const c = /** @type {{ x: number, y: number } | null} */ (await center('#mj-board .mj-card[data-mj-key]', i));
      if (c === null) {
        continue;
      }
      const isSel = await page.evaluate((pt) => {
        const el = document.elementFromPoint(pt.x, pt.y)?.closest('.mj-card');
        return el !== null && el !== undefined && (el.matches('.mj-selectable, .mj-selected') || el.querySelector('.mj-selectable, .mj-selected') !== null);
      }, c);
      if (isSel) {
        continue;
      }
      await page.touchscreen.tap(c.x, c.y);
      await page.waitForTimeout(250);
      const z = await page.evaluate(measureZoom);
      if (z === null) {
        continue;
      }
      // 拡大表示の矩形に中心が入る、選べるカードを探す
      const under = await page.evaluate((rect) => {
        for (const el of document.querySelectorAll('#mj-board .mj-card')) {
          if (!(el.matches('.mj-selectable') || el.querySelector('.mj-selectable') !== null) || !el.checkVisibility()) {
            continue;
          }
          const r = el.getBoundingClientRect();
          const x = r.x + r.width / 2;
          const y = r.y + r.height / 2;
          if (x > rect.left + 4 && x < rect.right - 4 && y > rect.top + 4 && y < rect.bottom - 4 && y > 0 && y < window.innerHeight) {
            return { x, y };
          }
        }
        return null;
      }, z.rect);
      if (under === null) {
        await page.touchscreen.tap(2, 2); // 閉じる
        await page.waitForTimeout(150);
        continue;
      }
      probed = true;
      await clearClicks();
      await page.touchscreen.tap(under.x, under.y);
      await page.waitForTimeout(250);
      const [n, sel, open] = [await clicks(), await selected(), await isOpen()];
      check(label, '閉じるタップが下の選べるカードに届かない', n === 0 && sel === 0 && !open, `clicks=${n} selected=${sel} open=${open}`);
    }
    check(label, '閉じるタップの検査ができる（拡大表示の下に選べるカードがある状況がある）', probed, '該当する状況が見つかりません');
  });

  // 5. 外側のタップ: 閉じるだけで、下の要素に click が届かない
  await scenario(async ({ page, isOpen, selected, clicks, clearClicks, center }) => {
    const c = /** @type {{ x: number, y: number } | null} */ (await center('#mj-board .mj-card[data-mj-key]:not(:has(.mj-selectable))', 0));
    if (c === null) {
      return;
    }
    await page.touchscreen.tap(c.x, c.y);
    await page.waitForTimeout(250);
    const z = await page.evaluate(measureZoom);
    check(label, '選べないカードのタップで拡大表示が開く', z !== null, '開きません');
    if (z === null) {
      return;
    }
    // 拡大表示の外で、選べるカードの上の点
    const outside = await page.evaluate((rect) => {
      for (const el of document.querySelectorAll('#mj-explore .mj-card')) {
        if (!(el.matches('.mj-selectable') || el.querySelector('.mj-selectable') !== null) || !el.checkVisibility()) {
          continue;
        }
        const r = el.getBoundingClientRect();
        const x = r.x + r.width / 2;
        const y = r.y + r.height / 2;
        const inside = x > rect.left - 2 && x < rect.right + 2 && y > rect.top - 2 && y < rect.bottom + 2;
        if (!inside && y > 0 && y < window.innerHeight && x > 0 && x < window.innerWidth) {
          return { x, y };
        }
      }
      return null;
    }, z.rect);
    // 拡大表示が画面いっぱいで外に選べるカードが無いとき（390px 幅）は、画面の左端の余白をタップする
    const point = outside ?? { x: 3, y: (z.rect.top + z.rect.bottom) / 2 };
    await clearClicks();
    await page.touchscreen.tap(point.x, point.y);
    await page.waitForTimeout(250);
    const [n, sel, open] = [await clicks(), await selected(), await isOpen()];
    check(label, '外側のタップは閉じるだけで下に届かない', n === 0 && sel === 0 && !open, `clicks=${n} selected=${sel} open=${open}`);
  });
}

// ---- 画面の寸法ごと: 準備場・ジャンプリンク・title ----
for (const fixture of SIZE_FIXTURES) for (const size of ALL_SIZES) {
  const [width] = size.split('x').map(Number);
  const touch = width < MOBILE_MAX_WIDTH;
  const label = `${size} ${fixture}`;
  const { page, context } = await openPage(browser, size, touch, fixture);
  const r = await page.evaluate(() => ({
    wraps: [...document.querySelectorAll('.mj-prep-wrap')].map((el) => el.scrollWidth - el.clientWidth),
    jump: document.querySelectorAll('.bga-jump-to_controls').length,
    titles: [...document.querySelectorAll('[title]')].map((el) => `${el.tagName.toLowerCase()}.${el.className}`),
    pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
  }));
  check(label, '準備場が横にはみ出さない', r.wraps.every((v) => v <= 0), `scrollWidth - clientWidth = ${r.wraps.join(',')}（I-21 の前は 046 の組で出る）`, true);
  check(label, 'ジャンプリンクが無い', r.jump === 0, `.bga-jump-to_controls が ${r.jump} 個ある（I-21 の前は出る）`, true);
  check(label, '[title] 属性が無い', r.titles.length === 0, r.titles.join(', '));
  check(label, 'ページが横にはみ出さない', r.pageOverflow <= 0, `${r.pageOverflow}px`);
  await context.close();
}

await browser.close();
server.close();

console.log('合格した項目（画面の数）:');
for (const [item, n] of passed) {
  console.log(`  ${item}: ${n}`);
}
const blocking = failures.filter((f) => !(ignoreI21 && f.i21));
if (failures.length > 0) {
  console.error(`\n失敗した項目: ${failures.length} 件${ignoreI21 ? `（うち I-21 待ち ${failures.filter((f) => f.i21).length} 件は数えない）` : ''}`);
  for (const f of failures) {
    console.error(`  [${f.i21 ? 'I-21 待ち ' : ''}${f.item}] ${f.label}: ${f.message}`);
  }
}
process.exit(blocking.length > 0 ? 1 : 0);
