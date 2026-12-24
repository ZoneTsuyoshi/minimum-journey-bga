// 盤面の面の数字（探査力・名声。023 §5.2 で数字のチップを置き換えた）・準備場の積み・探査列の向き・除外場を、プレビューで機械的に確かめる（019 §10.2）。実行: npm run preview:check（check-faces.mjs の後に走る）
// Chrome の場所は環境変数 CHROME_PATH。CI には入れない。引数: --shots（検査中の画面を scripts/preview/out/check/ に保存）
import { chromium } from 'playwright-core';
import { mkdir, readdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
/** アニメーションありの配置の比較をくり返す回数（--repeat N で変える。既定 3） */
const repeatArg = process.argv.indexOf('--repeat');
const ANIMATION_REPEATS = repeatArg >= 0 ? Number(process.argv[repeatArg + 1]) : 3;
const saveShots = process.argv.includes('--shots');
const MOBILE_MAX_WIDTH = 980;
/** 数字を検査する画面（カード幅 120 px 前後と 55 px 前後） */
const SIZES = ['1280x800', '360x780'];
const CHIP_FIXTURES = ['4p-explore', '4p-prep-late', '4p-prep-long', '4p-void'];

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
 * @param {Record<string, string>} [extra] URL の追加の引数（animations=1 など）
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

// ---- 面の数字（探査力・名声）・準備場の積み ----
for (const size of SIZES) {
  for (const fixture of CHIP_FIXTURES) {
    const label = `${size} ${fixture}`;
    const { page, context, errors } = await openPage(size, fixture);
    const r = await page.evaluate(() => {
      const game = /** @type {any} */ (window).__mjGame;
      /** @type {string[]} */
      const noChip = [];
      /** @type {string[]} */
      const small = [];
      /** @type {string[]} */
      const clickable = [];
      let cards = 0;
      let withChip = 0;
      for (const el of document.querySelectorAll('#mj-board .mj-card[data-mj-key]')) {
        const card = /** @type {HTMLElement} */ (el);
        if (!card.checkVisibility() || card.classList.contains('mj-sideways') || card.classList.contains('mj-attached')) {
          continue;
        }
        // 獲得カードの重なりの下のカード（数字が重なりに隠れる）は除く
        if (card.closest('.mj-acquired') !== null && card.nextElementSibling !== null) {
          continue;
        }
        const chips = [...card.querySelectorAll('.mj-bf-pow, .mj-bf-fame')];
        // 幅 55 px 未満の面（整備場の小さいカード）は数字を出さない決まり（check-board-face.mjs が見る）
        const stats = card.querySelector('.mj-bf-stats');
        if (chips.length === 2 && stats !== null && getComputedStyle(stats).display === 'none') {
          continue;
        }
        cards++;
        if (chips.length !== 2) {
          noChip.push(`${card.dataset.mjKey}: ${chips.length} 個`);
          continue;
        }
        withChip++;
        for (const chip of chips) {
          const cs = getComputedStyle(chip);
          const rect = chip.getBoundingClientRect();
          // 幅 90 px 未満の小さい面は、帯の左の列に縦に並べる（14 px 角以上。付加カードを持つ本体も同じ。023 §5.3）
          const minBox = card.offsetWidth < 90 ? 13.5 : 15.5;
          if (parseFloat(cs.fontSize) < 11 || Number(cs.fontWeight) < 700 || rect.width < minBox || rect.height < minBox) {
            small.push(`${card.dataset.mjKey}: ${cs.fontSize} ${cs.fontWeight} ${rect.width}x${rect.height}`);
          }
          if (cs.pointerEvents !== 'none') {
            clickable.push(card.dataset.mjKey ?? '?');
          }
        }
      }
      // 準備場: 値が rigCards（無ければ cardInfo の印字）と一致し、古いカードのチップが見える帯にあること
      /** @type {string[]} */
      const valueMismatch = [];
      /** @type {string[]} */
      const hidden = [];
      let bandChips = 0;
      let changed = 0;
      for (const [pidText, area] of Object.entries(game.areas)) {
        const rigs = new Map((game.gamedatas.players[pidText]?.rigCards ?? []).map((/** @type {any} */ e) => [e.id, e]));
        const stock = /** @type {any} */ (area).prep;
        for (const data of stock.getCards()) {
          const card = /** @type {HTMLElement | null} */ (stock.getCardElement(data));
          if (card === null || data.sideways === true || (data.attachedTo !== undefined && data.attachedTo !== null)) {
            continue;
          }
          const power = card.querySelector('.mj-bf-pow');
          const fame = card.querySelector('.mj-bf-fame');
          if (power === null || fame === null) {
            continue;
          }
          const info = game.cardInfo[data.cardNo];
          const rig = /** @type {any} */ (rigs.get(data.id));
          const expectPower = rig?.power ?? info.power;
          const expectFame = rig?.fame ?? info.fame;
          if (power.textContent !== String(expectPower) || fame.textContent !== String(expectFame)) {
            valueMismatch.push(`${data.cardNo}: 画面 ${power.textContent}/${fame.textContent} 期待 ${expectPower}/${expectFame}`);
          }
          if (power.hasAttribute('data-mj-changed') || fame.hasAttribute('data-mj-changed')) {
            changed++;
          }
          // 見える帯: チップの中心の点で、いちばん上の要素がそのカード自身であること（新しいカードに隠れていない）
          for (const chip of [power, fame]) {
            chip.scrollIntoView({ block: 'center' }); // elementFromPoint は画面の外の点に null を返す
            const rect = chip.getBoundingClientRect();
            const top = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2)?.closest('.mj-card');
            if (top !== card) {
              hidden.push(`${data.cardNo} の ${chip.className}`);
            }
          }
          if (card.previousElementSibling !== null) {
            bandChips++;
          }
        }
      }
      return { cards, withChip, noChip, small, clickable, valueMismatch, hidden, bandChips, changed };
    });
    check(label, '盤面の表向きのカードの面に探査力・名声の数字がある', r.cards > 0 && r.noChip.length === 0, `${r.noChip.join(', ')}（検査したカード ${r.cards} 枚）`);
    check(label, '数字の字が 11 px 以上の太字で、枠が 15.5 px 以上（小さい面は 14 px 以上）', r.small.length === 0, r.small.join(', '));
    check(label, '数字がクリックなどの判定を変えない（pointer-events: none）', r.clickable.length === 0, r.clickable.join(', '));
    check(label, '準備場の数字が rigCards（無ければ cardInfo）と一致する', r.valueMismatch.length === 0, r.valueMismatch.join(' / '));
    check(label, '準備場の数字が新しいカードに隠れていない（古いカードは見える帯 = 下の 45 % に出る）', r.hidden.length === 0, r.hidden.slice(0, 6).join(', '));
    if (fixture === '4p-prep-long') {
      check(label, '準備場の古いカードの見える帯に数字が出ている', r.bandChips >= 5, `古いカードの数字 ${r.bandChips} 組`);
      check(label, '効果で変わった値の数字に印（data-mj-changed）が付く', r.changed >= 3, `${r.changed} 枚`);
    }
    if (saveShots && size === '1280x800') {
      await page.screenshot({ path: path.join(shotDir, `board-${fixture}-${size}.png`), fullPage: true });
    }
    check(label, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
    await context.close();
  }
}

// ---- 拡大表示に盤面の面・数字のチップを出さない ----
{
  const label = '1280x800 4p-explore 拡大表示';
  const { page, context } = await openPage('1280x800', '4p-explore');
  const box = await page.locator('#mj-row-2 .mj-card').first().boundingBox();
  if (box !== null) {
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.waitForTimeout(650);
  }
  const z = await page.evaluate(() => ({ open: document.getElementById('mj-zoom')?.hidden === false, chips: document.querySelectorAll('#mj-zoom .mj-chip, #mj-zoom .mj-bf').length }));
  check(label, '拡大表示が開く', z.open, 'ホバーしても開きません');
  check(label, '拡大表示に盤面の面・数字のチップを出さない（印刷の面のまま）', z.chips === 0, `${z.chips} 個`);
  await context.close();
}

// ---- 探査列の向き（スロット 0 が探査山札から遠い端）----
for (const size of SIZES) {
  for (const fixture of ['4p-explore', '4p-row-compact']) {
    const label = `${size} ${fixture}`;
    const { page, context, errors } = await openPage(size, fixture);
    const r = await page.evaluate(() => {
      /** @type {string[]} */
      const bad = [];
      let rows = 0;
      for (const row of document.querySelectorAll('.mj-row')) {
        const cost = /** @type {HTMLElement} */ (row).dataset.cost;
        const pile = row.querySelector('.mj-explore-deck')?.getBoundingClientRect();
        const slots = [...row.querySelectorAll('.mj-row-slots > [data-slot-id]')].map((el) => ({
          id: Number(/** @type {HTMLElement} */ (el).dataset.slotId),
          x: el.getBoundingClientRect().x,
          filled: el.querySelector('.mj-card') !== null,
        })).sort((a, b) => a.id - b.id);
        if (pile === undefined || slots.length === 0) {
          continue;
        }
        rows++;
        // スロット番号が大きいほど探査山札に近い（x が小さい）。スロット 0 がいちばん遠い
        for (let i = 1; i < slots.length; i++) {
          if (!(slots[i].x < slots[i - 1].x)) {
            bad.push(`コスト${cost}: スロット${slots[i].id} が スロット${slots[i - 1].id} より山札に近くない`);
          }
        }
        if (!(slots[0].x > pile.x)) {
          bad.push(`コスト${cost}: スロット 0 が山札の右にない`);
        }
      }
      return { bad, rows };
    });
    check(label, '探査列でスロット 0 が探査山札から遠い端にある', r.rows > 0 && r.bad.length === 0, r.bad.join(' / ') || '行がありません');
    if (saveShots && size === '1280x800') {
      await page.screenshot({ path: path.join(shotDir, `row-${fixture}-${size}.png`), fullPage: true });
    }
    check(label, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
    await context.close();
  }
}

// 詰めの後（fixture 4p-row-compact は replay で rowCompacted を流す）: 埋まったスロットが 0 から連続する
for (const size of SIZES) {
  const label = `${size} 4p-row-compact（詰めた後）`;
  const { page, context } = await openPage(size, '4p-row-compact');
  const r = await page.evaluate(() => {
    /** @type {string[]} */
    const bad = [];
    for (const row of document.querySelectorAll('.mj-row')) {
      const cost = /** @type {HTMLElement} */ (row).dataset.cost;
      const slots = [...row.querySelectorAll('.mj-row-slots > [data-slot-id]')].map((el) => ({
        id: Number(/** @type {HTMLElement} */ (el).dataset.slotId),
        filled: el.querySelector('.mj-card') !== null,
        x: el.getBoundingClientRect().x,
      })).sort((a, b) => a.id - b.id);
      const filledIds = slots.filter((s) => s.filled).map((s) => s.id);
      if (filledIds.some((id, i) => id !== i)) {
        bad.push(`コスト${cost}: 埋まったスロット ${filledIds.join(',')}`);
      }
      // 画面でも、カードは遠い端（右）に寄り、空きは探査山札の側にある
      const filledX = slots.filter((s) => s.filled).map((s) => s.x);
      const emptyX = slots.filter((s) => !s.filled).map((s) => s.x);
      if (filledX.length > 0 && emptyX.length > 0 && Math.min(...filledX) < Math.max(...emptyX)) {
        bad.push(`コスト${cost}: 空きが遠い端にある`);
      }
    }
    return bad;
  });
  check(label, '詰めの後、カードは探査山札から遠い端に寄る', r.length === 0, r.join(' / '));
  await context.close();
}

// 補充（rowRefilled）と広範囲レーダーの追加（rowCardAdded）。fixture 4p-row-refill は、詰めの後に補充・追加を replay で流す。
// アニメーションを切った（プレビューの既定）ときと、入れた（animations=1）ときで、最終の配置が同じ
/** ページ側: 各行の埋まったスロットの番号・カード・x 座標（行の左端からの相対）を返す */
const readRows = () => {
  /** @type {Record<string, { slot: number, key: string | undefined, x: number, y: number, empty: boolean }[]>} */
  const rows = {};
  for (const row of document.querySelectorAll('.mj-row')) {
    const cost = /** @type {HTMLElement} */ (row).dataset.cost ?? '?';
    const origin = row.getBoundingClientRect();
    rows[cost] = [...row.querySelectorAll('.mj-row-slots > [data-slot-id]')].map((el) => {
      const card = /** @type {HTMLElement | null} */ (el.querySelector('.mj-card'));
      const rect = (card ?? el).getBoundingClientRect();
      return { slot: Number(/** @type {HTMLElement} */ (el).dataset.slotId), key: card?.dataset.mjKey, x: Math.round(rect.x - origin.x), y: Math.round(rect.y - origin.y), empty: card === null };
    }).sort((a, b) => a.slot - b.slot);
  }
  return rows;
};
for (const size of SIZES) {
  const label = `${size} 4p-row-refill`;
  const quiet = await openPage(size, '4p-row-refill');
  const moving = await openPage(size, '4p-row-refill', { animations: '1' });
  const a = await quiet.page.evaluate(readRows);
  const b = await moving.page.evaluate(readRows);
  const bad = [];
  // 期待: 詰めの後の埋まり + 補充（通知の slot どおり）
  const want = { 2: { 0: '11', 1: '14', 2: '18', 3: '5', 4: '4' }, 4: { 0: '28', 1: '27', 2: '6' }, 6: { 0: '37', 1: '45', 2: '9' } };
  for (const [cost, slots] of Object.entries(want)) {
    for (const [slot, key] of Object.entries(slots)) {
      const got = a[cost]?.find((s) => s.slot === Number(slot));
      if (got?.key !== key) {
        bad.push(`コスト${cost} スロット${slot}: 期待 ${key} 実際 ${got?.key}`);
      }
    }
  }
  for (const [cost, slots] of Object.entries(a)) {
    const filled = slots.filter((s) => !s.empty);
    // 穴が無い: 埋まったスロットが 0 から連続する
    if (filled.some((s, i) => s.slot !== i)) {
      bad.push(`コスト${cost}: 穴がある ${filled.map((s) => s.slot)}`);
    }
    // スロット 0 が探査山札から遠い端のまま・補充は山札の側（x が小さい側）に入る
    for (let i = 1; i < filled.length; i++) {
      if (!(filled[i].x < filled[i - 1].x)) {
        bad.push(`コスト${cost}: スロット${filled[i].slot} が スロット${filled[i - 1].slot} より山札に近くない`);
      }
    }
  }
  // 広範囲レーダー（最大のスロット番号 + 1）が、探査山札の隣（いちばん山札に近い）に出る
  const r6 = (a['6'] ?? []).filter((s) => !s.empty);
  if (r6.length !== 3 || r6[2].key !== '9' || !(r6[2].x < r6[1].x)) {
    bad.push(`コスト6 の広範囲レーダー ${JSON.stringify(r6)}`);
  }
  check(label, '補充・追加したカードが通知のスロットの位置（探査山札の側の隣）に入り、穴が無い', bad.length === 0, bad.join(' / '));
  // アニメーションの有無で、全ての行の最終の配置が同じ（崩れ方が実行ごとに変わる不具合だったので、ANIMATION_REPEATS 回くり返す。
  // 原因は、setup() で置いたカードの animation が走ったまま、続く通知（rowCompacted）の移動が同じカードに重なること。I-26c）
  const diffs = [];
  for (let run = 0; run < ANIMATION_REPEATS; run++) {
    const again = run === 0 ? moving : await openPage(size, '4p-row-refill', { animations: '1' });
    const c = run === 0 ? b : await again.page.evaluate(readRows);
    for (const cost of Object.keys(a)) {
      if (JSON.stringify(a[cost]) !== JSON.stringify(c[cost])) {
        diffs.push(`${run + 1} 回目 コスト${cost}: なし ${a[cost].map((s) => `${s.slot}:${s.key ?? '-'}`).join(' ')} / あり ${c[cost].map((s) => `${s.slot}:${s.key ?? '-'}`).join(' ')}`);
      }
    }
    if (run > 0) await again.context.close();
  }
  check(label, `アニメーションの有無で、探査列の最終の配置（スロット・カード・位置）が同じ（${ANIMATION_REPEATS} 回）`, diffs.length === 0, diffs.join(' / '));
  if (saveShots && size === '1280x800') {
    await quiet.page.screenshot({ path: path.join(shotDir, `row-4p-row-refill-${size}.png`), fullPage: true });
  }
  await quiet.context.close();
  await moving.context.close();
}

// ---- 除外場 ----
for (const size of SIZES) {
  // 0 枚の fixture では出ない
  {
    const label = `${size} 4p-explore（除外 0 枚）`;
    const { page, context } = await openPage(size, '4p-explore');
    const shown = await page.evaluate(() => document.getElementById('mj-void-wrap')?.checkVisibility() === true);
    // 広い配置は 0 枚でも専用の列（空の破線の枠）を出す（024 §1.2）。標準・狭い配置は出さない
    const wideLayout = await page.evaluate(() => document.getElementById('mj-board')?.dataset.mjLayout === 'wide');
    check(label, wideLayout ? '広い配置の除外場は 0 枚でも列（空の枠）が出る' : '除外場は 0 枚のとき出ない（標準・狭い配置）', shown === wideLayout, `0 枚で shown=${shown} wide=${wideLayout}`);
    // 通知 cardsRemoved（to = void）で足される
    await page.evaluate(async () => {
      const game = /** @type {any} */ (window).__mjGame;
      const row = game.rowStocks[2].getCards()[0];
      await game.notif_cardsRemoved({ player_id: Number(Object.keys(game.stats)[1]), card: { id: row.id, cardNo: row.cardNo, art: row.art }, from: 'row', to: 'void' });
    });
    const after = await page.evaluate(() => ({
      shown: document.getElementById('mj-void-wrap')?.checkVisibility() === true,
      count: document.getElementById('mj-void-count')?.textContent,
      top: document.querySelectorAll('#mj-void-top .mj-card, #mj-void-column .mj-card').length,
    }));
    check(label, '通知 cardsRemoved（to = void）で除外場が出て、枚数が 1 になる', after.shown && after.count === '1' && after.top === 1, JSON.stringify(after));
    await context.close();
  }
  // 3 枚の fixture
  {
    const label = `${size} 4p-void`;
    const { page, context, errors } = await openPage(size, '4p-void');
    const r = await page.evaluate(() => {
      const wrap = document.getElementById('mj-void-wrap');
      const open = document.getElementById('mj-void-open');
      const openRect = open?.getBoundingClientRect();
      const top = document.querySelector('#mj-void-top .mj-card, #mj-void-column .mj-card');
      const unknown = document.querySelector('#mj-unknown')?.getBoundingClientRect();
      const wr = wrap?.getBoundingClientRect();
      return {
        wraps: document.querySelectorAll('#mj-void-wrap').length,
        shown: wrap?.checkVisibility() === true,
        count: document.getElementById('mj-void-count')?.textContent,
        openW: openRect?.width ?? 0,
        openH: openRect?.height ?? 0,
        topFaceUp: top !== null && top.querySelector('.mj-bf') !== null && (top.getAttribute('data-mj-key') ?? '') !== '',
        // 未確認帯域の行の右の空き（右または下）に置かれ、探査山札の列と重ならない
        placed: unknown !== undefined && wr !== undefined && (wr.x >= unknown.right - 1 || wr.y >= unknown.bottom - 1),
        label: wrap?.textContent?.trim(),
      };
    });
    check(label, '除外場が 1 つだけ出て、枚数のバッジが 3', r.wraps === 1 && r.shown && r.count === '3', JSON.stringify(r));
    check(label, '除外場の見出しのボタンが 32 px 以上', r.openW >= 32 && r.openH >= 32, `${r.openW}x${r.openH}`);
    check(label, '除外場に表向きのカードが見える', r.topFaceUp, 'いちばん上のカードがありません');
    check(label, '除外場が未確認帯域の右または下の空きに置かれる', r.placed, '位置が重なっています');
    await page.locator('#mj-void-open').click();
    await page.waitForTimeout(150);
    const list = await page.evaluate(() => {
      const modal = document.getElementById('mj-void-modal');
      const dialog = modal?.querySelector('.mj-pile-dialog');
      const scrollers = [...(dialog?.querySelectorAll('*') ?? [])].filter((el) => ['auto', 'scroll'].includes(getComputedStyle(el).overflowY)).length
        + (dialog !== null && dialog !== undefined && ['auto', 'scroll'].includes(getComputedStyle(dialog).overflowY) ? 1 : 0);
      return {
        open: modal !== null && !modal.hidden,
        items: modal?.querySelectorAll('.mj-void-item .mj-card[data-mj-key]').length ?? 0,
        by: [...(modal?.querySelectorAll('.mj-void-by') ?? [])].map((el) => el.textContent),
        order: [...(modal?.querySelectorAll('.mj-void-item .mj-card') ?? [])].map((el) => el.getAttribute('data-mj-key')),
        scrollers,
        overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      };
    });
    check(label, '押すと除外されたカードの一覧が開く', list.open && list.items === 3, JSON.stringify(list));
    check(label, '一覧に除外した順にカードが並ぶ', list.order.join(',') === '7,20,41', list.order.join(','));
    check(label, '一覧に除外した人の名前が添えられる', list.by.length === 3 && list.by.every((t) => /Ben|Chika|Aiko/.test(t ?? '')), JSON.stringify(list.by));
    check(label, '一覧に入れ子のスクロールがない（スクロールの要素は 1 つまで）', list.scrollers <= 1, `${list.scrollers} 個`);
    check(label, '一覧を開いてもページが横にはみ出さない', list.overflow <= 0, `${list.overflow}px`);
    if (saveShots) {
      await page.screenshot({ path: path.join(shotDir, `void-list-${size}.png`) });
    }
    // 一覧のカードも拡大表示できる（マウスのホバー。タッチの長押しは check-zoom のタッチ検査と同じ部品）
    if (!(Number(size.split('x')[0]) < MOBILE_MAX_WIDTH)) {
      const box = await page.locator('#mj-void-modal .mj-void-item .mj-card').first().boundingBox();
      if (box !== null) {
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.waitForTimeout(650);
        const zoom = await page.evaluate(() => document.getElementById('mj-zoom')?.hidden === false);
        check(label, '一覧のカードも拡大表示できる', zoom, 'ホバーしても開きません');
        await page.mouse.move(2, 2);
        await page.waitForTimeout(100);
      }
    }
    await page.locator('#mj-void-close').click();
    await page.waitForTimeout(100);
    check(label, '閉じるボタンで一覧が閉じる', await page.evaluate(() => document.getElementById('mj-void-modal')?.hidden === true), '閉じません');
    await page.locator('#mj-void-open').click();
    await page.keyboard.press('Escape');
    check(label, 'Esc で一覧が閉じる', await page.evaluate(() => document.getElementById('mj-void-modal')?.hidden === true), '閉じません');
    check(label, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
    await context.close();
  }
}

// ---- コスト 10 の段・Unknown II（022 §5。I-63） ----
const ROW10_SIZES = ['360x780', '768x1024', '1280x800'];
for (const size of ROW10_SIZES) {
  const label = `${size} 4p-abyss-row10`;
  const { page, context, errors } = await openPage(size, '4p-abyss-row10');
  const r = await page.evaluate(() => {
    const rows = [...document.querySelectorAll('#mj-explore .mj-row')];
    const costs = rows.map((row) => Number(/** @type {HTMLElement} */ (row).dataset.cost));
    const tops = rows.map((row) => row.getBoundingClientRect().top);
    const row10 = document.getElementById('mj-row-10');
    const deck10 = document.getElementById('mj-explore-deck-10');
    const token = rows.at(-1)?.querySelector('.mj-cost-token')?.textContent?.trim() ?? '';
    const unknown = document.getElementById('mj-unknown');
    const small = [...document.querySelectorAll('#mj-explore .mj-explore-deck, #mj-explore .mj-card')]
      .filter((el) => /** @type {HTMLElement} */ (el).checkVisibility())
      .map((el) => el.getBoundingClientRect())
      .filter((rect) => rect.width < 32 || rect.height < 32).length;
    const board = document.getElementById('mj-board');
    return {
      costs,
      ordered: tops.every((top, i) => i === 0 || top > tops[i - 1]),
      wide: document.getElementById('mj-board')?.dataset.mjLayout === 'wide',
      // 広い配置: 2・4・6・8 は上から順、10 は 8 と同じ高さで右
      tens: (() => {
        const t = (/** @type {number} */ i) => /** @type {Element} */ (rows[i]).getBoundingClientRect();
        return rows.length === 5 && [0, 1, 2].every((i) => t(i + 1).top > t(i).top) && Math.abs(t(4).top - t(3).top) < 2 && t(4).left > t(3).right - 1;
      })(),
      cards10: row10?.querySelectorAll('.mj-card[data-mj-key]').length ?? 0,
      deck10: deck10?.getAttribute('aria-label') ?? '',
      count10: deck10?.querySelector('.mj-count')?.textContent?.trim() ?? '',
      token,
      unknownLabel: unknown?.getAttribute('aria-label') ?? '',
      unknownText: unknown?.textContent ?? '',
      unknownCardLabel: unknown?.querySelector('.mj-card')?.getAttribute('aria-label') ?? '',
      small,
      overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      boardOverflow: board === null ? 0 : board.scrollWidth - board.clientWidth,
    };
  });
  // 標準・狭い: 5 段が上から順。広い配置: 4 段で、コスト 10 の段は 8 の段の右に同じ高さで並ぶ（023 §2）
  check(label, 'コスト 10 を使う卓は探査場が 5 つの段（2・4・6・8・10）。標準・狭いは上から順、広い配置は 10 が 8 の右', r.costs.join(',') === '2,4,6,8,10' && (r.wide ? r.tens : r.ordered), `${r.costs.join(',')} 並び ${r.ordered} 広い ${r.wide} 8 と 10 ${r.tens}`);
  check(label, '5 段目の探査山札に見出し（コストの札「10」と「Supply pile: Cost 10」の名前・枚数 5）がある', r.token === '10' && r.deck10.includes('Cost 10') && r.count10 === '5', JSON.stringify({ token: r.token, deck: r.deck10, count: r.count10 }));
  check(label, '5 段目の探査列にカードが 2 枚ある', r.cards10 === 2, `${r.cards10} 枚`);
  check(label, 'Unknown II の説明にコスト 12 が出る（10 の決め打ちでない）', r.unknownLabel.includes('Cost 12') && !r.unknownLabel.includes('Cost 10'), r.unknownLabel);
  check(label, 'Unknown II のカード名が出る', `${r.unknownText} ${r.unknownCardLabel}`.includes('Unknown II'), JSON.stringify({ text: r.unknownText, label: r.unknownCardLabel }));
  check(label, '探査場の山札・カードが 32 px 以上', r.small === 0, `${r.small} 個`);
  check(label, 'ページ・盤面が横にはみ出さない（5 段）', r.overflow <= 0 && r.boardOverflow <= 0, `ページ ${r.overflow}px、盤面 ${r.boardOverflow}px`);
  check(label, 'ページのエラーが無い（コスト 10）', errors.length === 0, errors.join(' / '));
  if (saveShots) {
    await page.screenshot({ path: path.join(shotDir, `row10-${size}.png`), fullPage: true });
  }
  await context.close();
}
// コスト 10 の段の通知（詰める・補充・広範囲レーダーの追加）と、コスト 10 の山が尽きたときのバナー
for (const size of ROW10_SIZES) {
  {
    const label = `${size} 4p-abyss-row10-refill`;
    const { page, context, errors } = await openPage(size, '4p-abyss-row10-refill');
    const r = await page.evaluate(() => {
      const slots = [...document.querySelectorAll('#mj-row-10 > [data-slot-id]')]
        .map((el) => ({ id: Number(/** @type {HTMLElement} */ (el).dataset.slotId), key: el.querySelector('.mj-card')?.getAttribute('data-mj-key') ?? null }))
        .sort((a, b) => a.id - b.id);
      return { slots, count: document.querySelector('#mj-explore-deck-10 .mj-count')?.textContent?.trim() };
    });
    check(label, 'コスト 10 の列: 詰める・補充・追加の後、スロット 0〜2 が埋まる', r.slots.length === 3 && r.slots.every((slot) => slot.key !== null), JSON.stringify(r.slots));
    check(label, 'ページのエラーが無い（コスト 10 の通知）', errors.length === 0, errors.join(' / '));
    await context.close();
  }
  {
    const label = `${size} 4p-abyss-row10-empty`;
    const { page, context, errors } = await openPage(size, '4p-abyss-row10-empty');
    const r = await page.evaluate(() => ({
      banner: document.getElementById('pv-lastturn')?.textContent ?? '',
      empty: document.getElementById('mj-explore-deck-10')?.classList.contains('mj-empty') === true,
      empty8: document.getElementById('mj-explore-deck-8')?.classList.contains('mj-empty') === true,
    }));
    check(label, 'コスト 10 の山が尽きると、最終ラウンドのバナーが「Cost 10」で出る', r.banner.includes('Cost 10 supply pile') && r.empty && !r.empty8, JSON.stringify(r));
    check(label, 'ページのエラーが無い（コスト 10 の山が尽きた）', errors.length === 0, errors.join(' / '));
    await context.close();
  }
}
{
  // 通知 gameEndTriggered の reason: 想定の pile10 と、unknown。コスト 10 を使う卓で pile8 が来ても（旧値）最も遠い山の文にはしない
  const { page, context } = await openPage('1280x800', '4p-abyss-row10');
  const r = await page.evaluate(async () => {
    const game = /** @type {any} */ (window).__mjGame;
    await game.notif_gameEndTriggered({ reason: 'pile10' });
    return document.getElementById('pv-lastturn')?.textContent ?? '';
  });
  check('1280x800 4p-abyss-row10 notif', '通知 gameEndTriggered（reason = pile10）のバナーが Cost 10', r.includes('Cost 10 supply pile'), r);
  await context.close();
}
// コスト 10 を使わない卓（STANDARD。ABYSS だけの卓も）には 5 段目がなく、Unknown の説明はコスト 10 のまま
for (const size of ['360x780', '1280x800']) {
  for (const fixture of ['4p-explore', '4p-pile8-empty', '3p-prep-mid', '4p-abyss-faces', '4p-end']) {
    const label = `${size} ${fixture}`;
    const { page, context } = await openPage(size, fixture);
    const r = await page.evaluate(() => ({
      costs: [...document.querySelectorAll('#mj-explore .mj-row')].map((row) => Number(/** @type {HTMLElement} */ (row).dataset.cost)),
      row10: document.getElementById('mj-row-10') !== null || document.getElementById('mj-explore-deck-10') !== null,
      unknown: document.getElementById('mj-unknown')?.getAttribute('aria-label') ?? '',
      banner: document.getElementById('pv-lastturn')?.textContent ?? '',
    }));
    check(label, 'コスト 10 を使わない卓には 5 段目がない（4 段のまま）', r.costs.join(',') === '2,4,6,8' && !r.row10, JSON.stringify(r));
    check(label, 'コスト 10 を使わない卓の Unknown の説明はコスト 10・バナーはコスト 8', r.unknown.includes('Cost 10') && (r.banner === '' || r.banner.includes('Cost 8')), JSON.stringify(r));
    await context.close();
  }
}

// ---- 2 人用の AI の領域・目印・ダイス・結果（020 §6-6・§10） ----
const AI_FIXTURES = ['2p-prep-ai', '2p-explore-ai', '2p-end-ai-lost'];
for (const size of ['360x780', '768x1024', '1280x800']) {
  for (const fixture of AI_FIXTURES) {
    const label = `${size} ${fixture}`;
    const { page, context, errors } = await openPage(size, fixture);
    const r = await page.evaluate(() => {
      const area = document.getElementById('mj-player--1');
      const areas = [...document.querySelectorAll('#mj-players > .mj-player')];
      const die = document.querySelector('#mj-ai-dice .mj-die b')?.textContent ?? null;
      const title = document.getElementById('pv-title')?.textContent ?? '';
      return {
        hasArea: area !== null,
        last: areas.at(-1) === area,
        badge: area?.querySelector('.mj-ai-badge')?.textContent ?? null,
        panel: document.querySelector('#pv-panel-body--1 .mj-stat') !== null,
        die,
        diceVisible: document.getElementById('mj-ai-dice')?.hidden === false,
        diceRect: document.querySelector('#mj-ai-dice .mj-die')?.getBoundingClientRect().height ?? 0,
        outcome: document.getElementById('mj-ai-outcome')?.textContent ?? null,
        active: area?.classList.contains('mj-active-turn') === true,
        humanActive: [...document.querySelectorAll('.mj-player.mj-active-turn')].filter((el) => el !== area).length,
        title,
        buttons: document.querySelectorAll('#pv-buttons button').length,
        overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        boardOverflow: (() => {
          const board = document.getElementById('mj-board');
          return board === null ? 0 : board.scrollWidth - board.clientWidth;
        })(),
      };
    });
    check(label, 'AI の領域がある（いつも最後）', r.hasArea && r.last, `領域 ${r.hasArea}、最後 ${r.last}`);
    check(label, 'AI の目印の文字（バッジ）がある', r.badge === 'AI', `バッジ ${JSON.stringify(r.badge)}`);
    check(label, 'AI のパネルに数値が入る', r.panel, '取れません');
    check(label, 'ページが横にはみ出さない（AI）', r.overflow <= 0 && r.boardOverflow <= 0, `ページ ${r.overflow}px、盤面 ${r.boardOverflow}px`);
    if (fixture !== '2p-end-ai-lost') {
      check(label, 'ダイスの出目の文字がある', r.diceVisible && /^[1-6]$/.test(r.die ?? ''), `出目 ${JSON.stringify(r.die)}`);
      check(label, 'ダイスが 32px 以上', r.diceRect >= 32, `${r.diceRect}px`);
    } else {
      check(label, '「2 人とも負け」の文がある', (r.outcome ?? '').includes('Both players scored less than the AI'), `文 ${JSON.stringify(r.outcome)}`);
    }
    if (fixture === '2p-explore-ai') {
      check(label, 'AI の手番の強調が AI の領域だけに付く', r.active && r.humanActive === 0, `AI ${r.active}、人 ${r.humanActive}`);
      check(label, 'ステータスバーに「AI is exploring」・操作ボタンなし', r.title.includes('AI is exploring') && r.buttons === 0, `${r.title} / ボタン ${r.buttons}`);
    }
    check(label, 'ページのエラーが無い（AI）', errors.length === 0, errors.join(' / '));
    await context.close();
  }
}
{
  // 通知: N40 でダイスが替わり、N42 で「2 人とも負け」の文が出る。パネルが取れないときは見出しの下に同じ数値を出す。3〜4 人には AI の部品が出ない
  const label = '1280x800 2p-prep-ai notif';
  const { page, context, errors } = await openPage('1280x800', '2p-prep-ai');
  const r = await page.evaluate(async () => {
    const game = /** @type {any} */ (window).__mjGame;
    await game.notif_aiDiceRolled({ player_id: -1, die: 6, prep_count: 3, choice: 'draw' });
    const text = document.getElementById('mj-ai-dice')?.textContent ?? '';
    const aria = document.getElementById('mj-ai-dice')?.getAttribute('aria-label') ?? '';
    await game.notif_aiTargetChosen({ player_id: -1, reason: 'none', cost: null });
    await game.notif_aiOutcome({ ai_fame: 20, humans: [], both_lost: true });
    return { text, aria, outcome: document.getElementById('mj-ai-outcome')?.textContent ?? '' };
  });
  // fixture の直前の出目は 1・準備枚数 2・Stop。通知の後は 6・3・Draw に替わる
  check(label, 'N40 でダイスの出目と結果が替わる', r.text.includes('6') && r.text.includes('3') && r.text.includes('Draw') && !r.text.includes('Stop') && r.aria.includes('Draw'), JSON.stringify(r));
  check(label, 'N42 で「2 人とも負け」の文が出る', r.outcome.includes('(20 Fame)'), r.outcome);
  check(label, 'ページのエラーが無い（AI の通知）', errors.length === 0, errors.join(' / '));
  await context.close();
}
for (const size of ['360x780', '1280x800']) {
  const label = `${size} 2p-prep-ai automata=noelement`;
  const { page, context, errors } = await openPage(size, '2p-prep-ai', { automata: 'noelement' });
  const r = await page.evaluate(() => ({
    inline: document.querySelectorAll('#mj-player--1 .mj-panel-ai-inline .mj-stat').length,
    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
  }));
  check(label, 'パネルが取れないとき AI の見出しの下に数値を出す', r.inline >= 2 && r.overflow <= 0, JSON.stringify(r));
  check(label, 'ページのエラーが無い（代わりの形）', errors.length === 0, errors.join(' / '));
  await context.close();
}
{
  const label = '1280x800 4p-explore（AI なし）';
  const { page, context } = await openPage('1280x800', '4p-explore');
  const n = await page.evaluate(() => document.querySelectorAll('.mj-ai-badge, .mj-ai-dice, .mj-ai-outcome, #mj-player--1').length);
  check(label, '3〜4 人には AI の部品が出ない', n === 0, `${n} 個`);
  await context.close();
}

// ---- 整備場（022 §4。I-64） ----
/** ページ側: 各プレイヤーの整備場（見えるカードの ID・向き・幅・高さ・「+N」の札・見出し）を読む */
const readDocks = () => {
  /** @type {Record<string, any>} */
  const out = {};
  for (const root of document.querySelectorAll('.mj-player')) {
    const pid = /** @type {HTMLElement} */ (root).dataset.mjPid ?? '?';
    const wrap = root.querySelector('.mj-dock-wrap');
    const cards = [...(wrap?.querySelectorAll('.mj-dock > .mj-card') ?? [])].map((el) => {
      const r = el.getBoundingClientRect();
      return { key: /** @type {HTMLElement} */ (el).dataset.mjKey, sideways: el.classList.contains('mj-sideways'), aria: el.getAttribute('aria-label') ?? '', w: r.width, h: r.height, x: r.x, y: r.y, mark: el.querySelector(':scope > .mj-sideways-mark') !== null, tiny: el.querySelector('.mj-bf-stats') !== null && getComputedStyle(/** @type {Element} */ (el.querySelector('.mj-bf-stats'))).display === 'none', face: el.querySelector('.mj-bf') !== null };
    });
    const more = /** @type {HTMLElement | null} */ (wrap?.querySelector('.mj-dock-more') ?? null);
    const mr = more?.getBoundingClientRect();
    out[pid] = {
      exists: wrap !== null && wrap !== undefined,
      visible: wrap?.getClientRects().length ? wrap.getClientRects().length > 0 : false,
      height: wrap?.getBoundingClientRect().height ?? 0,
      count: wrap?.querySelector('.mj-dock-count')?.textContent ?? null,
      note: wrap?.querySelector('.mj-dock-note:not([hidden])')?.textContent ?? null,
      cards,
      more: more === null ? null : { text: more.textContent, w: mr?.width ?? 0, h: mr?.height ?? 0 },
      right: (wrap?.getBoundingClientRect().right ?? 0) - (root.getBoundingClientRect().right),
    };
  }
  return out;
};
for (const size of ['360x780', '768x1024', '1280x800']) {
  // 0 枚の卓（整備場が空の既存の fixture）には、整備場の部品が無い
  for (const fixture of ['4p-explore', '2p-prep-ai']) {
    const { page, context } = await openPage(size, fixture);
    const n = await page.evaluate(() => document.querySelectorAll('.mj-dock-wrap, .mj-dock, #mj-dock-modal, .mj-return-dock').length);
    check(`${size} ${fixture}`, '整備場が空の卓（ABYSS を使わない）に整備場の部品が無い', n === 0, `${n} 個`);
    await context.close();
  }
  // 基本の fixture
  {
    const label = `${size} 4p-abyss-dock`;
    const { page, context, errors } = await openPage(size, '4p-abyss-dock');
    const d = await page.evaluate(readDocks);
    const ids = Object.keys(d);
    const me = d[ids[0]];
    check(label, '整備場が整備した順（左から）・向き（縦 / 横）どおりに並ぶ', me.cards.map((c) => `${c.key}${c.sideways ? 's' : 'u'}`).join(',') === '1009u,1019s,1021s,1029u', JSON.stringify(me.cards.map((c) => `${c.key}${c.sideways ? 's' : 'u'}`)));
    check(label, '整備場の見出しの枚数と、横向きの枚数の文字', me.count === '4' && me.note === '2 sideways', `${me.count} / ${me.note}`);
    check(label, '整備場の人ごとの枚数（1・6・2）', [d[ids[1]].count, d[ids[2]].count, d[ids[3]].count].join(',') === '1,6,2', JSON.stringify([d[ids[1]].count, d[ids[2]].count, d[ids[3]].count]));
    check(label, '6 枚は畳まない（「+N」の札が無い）', d[ids[2]].cards.length === 6 && d[ids[2]].more === null, `${d[ids[2]].cards.length} 枚`);
    const all = ids.flatMap((id) => d[id].cards);
    check(label, '整備場のカードの幅が 32 px 以上', all.every((c) => c.w >= 31.5 && c.h >= 31.5), all.map((c) => c.w.toFixed(1)).join(','));
    check(label, '横向きのカードに斜線と aria-label（Sideways）があり、縦向きには斜線が無い', all.every((c) => (c.sideways ? c.mark && /dock(?: of [^·]+)? · Sideways/.test(c.aria) : !c.mark && /dock(?: of [^·]+)? · Upright/.test(c.aria))), '手がかりが揃っていません');
    check(label, '整備場のカードは盤面の面で、幅 55 px 未満のときだけ数字を出さない', all.every((c) => c.face && c.tiny === (c.w < 54.5)), all.map((c) => `${c.w.toFixed(1)}:${c.tiny}`).join(','));
    check(label, '整備場が領域の幅の内側にある', ids.every((id) => d[id].right <= 0.5), ids.map((id) => d[id].right).join(','));
    const wrapped = await page.evaluate(() => {
      // 折り返しの行が崩れない: 同じ行のカードの上下の中心がそろい、行の間でカードが重ならない
      /** @type {string[]} */
      const bad = [];
      for (const dock of document.querySelectorAll('.mj-dock')) {
        const rects = [...dock.querySelectorAll(':scope > .mj-card')].map((el) => {
          const sides = el.querySelector('.bga-cards_card-sides')?.getBoundingClientRect() ?? el.getBoundingClientRect();
          return sides;
        });
        for (let i = 0; i < rects.length; i++) for (let j = i + 1; j < rects.length; j++) {
          const a = rects[i]; const b = rects[j];
          if (a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1) bad.push(`${i}-${j}`);
        }
      }
      return bad;
    });
    check(label, '整備場のカード（回転後の見た目）が重ならない', wrapped.length === 0, wrapped.join(','));
    check(label, '帰還整備の印: 準備場では表向きの印つきカード 1 枚だけに出る（横向きの準備失敗には出ない。盤面の面の一部。024 §2）', await page.evaluate(() => {
      const marks = [...document.querySelectorAll('.mj-return-dock')];
      const shown = (/** @type {Element} */ m) => getComputedStyle(m).display !== 'none';
      const prepShown = marks.filter((m) => m.closest('.mj-prep') !== null && shown(m));
      const bust = document.querySelector('.mj-prep > .mj-card[data-mj-key="1009"]');
      const bustMark = bust?.querySelector('.mj-return-dock') ?? null;
      return prepShown.length === 1 && marks.every((m) => m.getAttribute('aria-label') === 'Return Dock' && getComputedStyle(m).pointerEvents === 'none' && m.closest('.mj-bf-in') !== null) && bust !== null && (bustMark === null || !shown(bustMark));
    }), 'マークの数・位置が違います');
    check(label, '整備場の見出し・部品に title 属性が無い', await page.evaluate(() => document.querySelectorAll('.mj-dock-wrap [title], #mj-dock-modal [title]').length === 0), 'title があります');
    check(label, 'ページが横にはみ出さない', await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth <= 0), '横にはみ出します');
    // 拡大表示（状態の行に向きの意味）
    if (!(Number(size.split('x')[0]) < MOBILE_MAX_WIDTH)) {
      await page.locator('.mj-dock > .mj-card.mj-sideways').first().scrollIntoViewIfNeeded();
      const box = await page.locator('.mj-dock > .mj-card.mj-sideways').first().boundingBox();
      if (box !== null) {
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.waitForTimeout(650);
        const text = await page.evaluate(() => (document.getElementById('mj-zoom')?.hidden === false ? document.getElementById('mj-zoom-text')?.textContent ?? '' : null));
        check(label, '整備場のカードを拡大表示でき、状態の行に向きの意味が出る', text !== null && /dock(?: of [^·]+)? · Sideways: not shuffled/.test(text), String(text));
        await page.mouse.move(2, 2);
      }
    } else {
      // タッチ: 長押しの代わりに、拡大の関数で状態の行を確かめる
      const text = await page.evaluate(() => {
        const game = /** @type {any} */ (window).__mjGame;
        const el = document.querySelector('.mj-dock > .mj-card.mj-sideways');
        return el === null ? null : game.zoomStateHtml(el, game.cardInfo[el.getAttribute('data-mj-key') ?? ''] ?? undefined);
      });
      check(label, '整備場のカードの状態の行に向きの意味が出る', text !== null && /dock(?: of [^·]+)? · Sideways: not shuffled/.test(text), String(text));
    }
    check(label, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `dock-${size}.png`), fullPage: true });
    await context.close();
  }
  // 畳み
  {
    const label = `${size} 4p-abyss-dock-many`;
    const { page, context, errors } = await openPage(size, '4p-abyss-dock-many');
    const d = await page.evaluate(readDocks);
    const ids = Object.keys(d);
    const me = d[ids[0]];
    check(label, '9 枚は左から 5 枚 + 「+4」の札（見える要素が 6）', me.cards.length === 5 && me.more?.text === '+4' && me.count === '9', JSON.stringify({ n: me.cards.length, more: me.more, count: me.count }));
    check(label, '7 枚は 5 枚 + 「+2」', d[ids[1]].cards.length === 5 && d[ids[1]].more?.text === '+2', JSON.stringify(d[ids[1]].more));
    check(label, '「+N」の札が 32 px 以上', me.more !== null && me.more.w >= 31.5 && me.more.h >= 31.5, JSON.stringify(me.more));
    check(label, '0 枚の整備場は場所を取らない', d[ids[3]].visible === false && d[ids[3]].height === 0, JSON.stringify([d[ids[3]].visible, d[ids[3]].height]));
    await page.locator('.mj-player').first().locator('.mj-dock-more').click();
    await page.waitForTimeout(150);
    const list = await page.evaluate(() => {
      const modal = document.getElementById('mj-dock-modal');
      const dialog = modal?.querySelector('.mj-pile-dialog');
      const scrollers = [...(dialog?.querySelectorAll('*') ?? [])].filter((el) => ['auto', 'scroll'].includes(getComputedStyle(el).overflowY)).length
        + (dialog !== null && dialog !== undefined && ['auto', 'scroll'].includes(getComputedStyle(dialog).overflowY) ? 1 : 0);
      return {
        open: modal !== null && !modal.hidden,
        order: [...(modal?.querySelectorAll('.mj-dock-item .mj-card') ?? [])].map((el) => `${el.getAttribute('data-mj-key')}${el.classList.contains('mj-sideways') ? 's' : 'u'}`),
        states: [...(modal?.querySelectorAll('.mj-dock-item-state') ?? [])].map((el) => el.textContent),
        scrollers,
        overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      };
    });
    check(label, '「+N」を押すと一覧が開き、9 枚が整備した順・向きつきで並ぶ', list.open && list.order.join(',') === '1009u,1019s,1021u,1029u,1017s,1020s,1023u,1026u,1036s', list.order.join(','));
    check(label, '一覧に向きの文字（Upright / Sideways）がある', list.states.length === 9 && list.states[1] === 'Sideways' && list.states[0] === 'Upright', JSON.stringify(list.states));
    check(label, '一覧に入れ子のスクロールが無い（1 つまで）・横にはみ出さない', list.scrollers <= 1 && list.overflow <= 0, `${list.scrollers} / ${list.overflow}`);
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `dock-list-${size}.png`) });
    await page.locator('#mj-dock-close').click();
    check(label, '閉じるボタンで一覧が閉じる', await page.evaluate(() => document.getElementById('mj-dock-modal')?.hidden === true), '閉じません');
    // 全部並べる（選択のときの用意。setDockExpanded）
    await page.evaluate(() => /** @type {any} */ (window).__mjGame.setDockExpanded(true));
    await page.waitForTimeout(100);
    const open = await page.evaluate(readDocks);
    check(label, '全部並べる（setDockExpanded）と 9 枚が並び「+N」が消え、畳み直すと戻る', open[ids[0]].cards.length === 9 && open[ids[0]].more === null, JSON.stringify(open[ids[0]].cards.length));
    await page.evaluate(() => /** @type {any} */ (window).__mjGame.setDockExpanded(false));
    const back = await page.evaluate(readDocks);
    check(label, '畳み直すと 5 枚 + 「+4」に戻る', back[ids[0]].cards.length === 5 && back[ids[0]].more?.text === '+4', JSON.stringify(back[ids[0]].more));
    check(label, 'ページが横にはみ出さない・エラーが無い', errors.length === 0 && await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth <= 0), errors.join(' / '));
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `dock-many-${size}.png`), fullPage: true });
    await context.close();
  }
}
// 通知の後の状態（4p-abyss-dock-flow）と帰還の動き（4p-abyss-return）。アニメーションの有無で最終の状態が同じ
/** ページ側: 自分の整備場の画面の状態と、データの状態 */
const readFlow = () => {
  const game = /** @type {any} */ (window).__mjGame;
  const me = Number(Object.keys(game.stats)[0]);
  const shown = [...document.querySelectorAll(`#mj-dock-${me} > .mj-card`)].map((el) => `${el.getAttribute('data-mj-key')}${el.classList.contains('mj-sideways') ? 's' : 'u'}`);
  const entries = game.dockEntries[me].map((/** @type {any} */ e) => `${e.cardNo}${e.sideways ? 's' : 'u'}`);
  const more = document.querySelector(`#mj-dock-${me} > .mj-dock-more`)?.textContent ?? null;
  const prep = game.areas[me].prep.getCards().map((/** @type {any} */ c) => c.cardNo);
  const row2 = game.rowStocks[2].getCards().map((/** @type {any} */ c) => `${c.slot}:${c.cardNo}`).sort();
  return { shown, entries, more, prep, row2, count: document.getElementById(`mj-dock-count-${me}`)?.textContent, deck: game.areas[me].deck.getCardNumber(), voidCount: game.voidCards.length, dockStat: game.stats[me].dockCount };
};
for (const [fixture, want] of /** @type {[string, any][]} */ ([
  ['4p-abyss-dock-flow', { entries: '1013s,1019u,1018s,1024s,1033s', more: null, count: '5', voidCount: 1, deck: 9 }],
  ['4p-abyss-return', { entries: '1019u,1021u,1018u', more: null, count: '3', voidCount: 0 }],
])) {
  const size = '1280x800';
  const label = `${size} ${fixture}`;
  const quiet = await openPage(size, fixture);
  const moving = await openPage(size, fixture, { animations: '1' });
  const a = await quiet.page.evaluate(readFlow);
  const b = await moving.page.evaluate(readFlow);
  check(label, '通知の後の整備場のデータが期待どおり（整備した順・向き）', a.entries.join(',') === want.entries, `${a.entries.join(',')} / 期待 ${want.entries}`);
  check(label, '通知の後の画面がデータと一致し（畳み・枚数・件数）', a.shown.join(',') === a.entries.join(',') && a.more === want.more && a.count === want.count && a.dockStat === Number(want.count) && a.voidCount === want.voidCount && (want.deck === undefined || a.deck === want.deck), JSON.stringify(a));
  check(label, 'アニメーションの有無で最終の状態が同じ', JSON.stringify(a) === JSON.stringify(b), `${JSON.stringify(a)} / ${JSON.stringify(b)}`);
  if (fixture === '4p-abyss-dock-flow') {
    check(label, '探査列との交換（rowSwap）で、列のスロット 1 に整備場のカードが入る', a.row2.includes('1:1009'), a.row2.join(','));
    check(label, '整備場から準備場へ動いたカードが準備場にある', a.prep.includes(1029), a.prep.join(','));
  }
  if (saveShots) await quiet.page.screenshot({ path: path.join(shotDir, `${fixture}-${size}.png`), fullPage: true });
  await quiet.context.close();
  await moving.context.close();
}

// ---- 強弱のお守り（022 §7。I-66） ----
/** ページ側: お守りの画面の状態（名札・持ち主・面）と、データの状態 */
const readAmulets = () => {
  const game = /** @type {any} */ (window).__mjGame;
  const tags = [...document.querySelectorAll('.mj-amulet-tag')].map((el) => {
    const area = el.closest('[data-mj-pid]');
    const r = el.getBoundingClientRect();
    return { text: el.textContent ?? '', holder: area?.getAttribute('data-mj-pid') ?? null, font: parseFloat(getComputedStyle(el).fontSize), right: r.right, areaRight: area?.getBoundingClientRect().right ?? 0, visible: /** @type {HTMLElement} */ (el).checkVisibility() };
  });
  const cards = [...document.querySelectorAll('.mj-charm .mj-card[data-mj-key]')].map((el) => `${el.closest('[data-mj-pid]')?.getAttribute('data-mj-pid')}:${el.getAttribute('data-mj-key')}`).sort();
  const data = Object.entries(game.amulets).map(([id, a]) => `${id}:${/** @type {any} */ (a).holder}:${/** @type {any} */ (a).strong ? 's' : 'w'}`).sort();
  const hiddenWraps = [...document.querySelectorAll('.mj-charm-wrap')].filter((el) => /** @type {HTMLElement} */ (el).hidden).length;
  return { tags, cards, data, hiddenWraps, ghosts: document.querySelectorAll('.mj-amulet-ghost').length, overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth, wraps: document.querySelectorAll('.mj-charm-wrap').length };
};
for (const size of ['1280x800', '360x780']) {
  // 2 枚の卓: 名札が 2 つ（強・弱）、文字、11 px 以上、領域の中、横にはみ出さない
  {
    const label = `${size} 5p-abyss-amulets`;
    const { page, context, errors } = await openPage(size, '5p-abyss-amulets');
    const r = await page.evaluate(readAmulets);
    const byText = Object.fromEntries(r.tags.map((t) => [t.text, t]));
    check(label, '強弱の名札が 2 つ（Strong Amulet・Amulet。文字）', r.tags.length === 2 && byText['Strong Amulet'] !== undefined && byText['Amulet'] !== undefined && r.tags.every((t) => t.visible), JSON.stringify(r.tags));
    check(label, '名札が持ち主の領域にある（強 Ben・弱 Aiko）', byText['Strong Amulet']?.holder === '2310002' && byText['Amulet']?.holder === '2310001', JSON.stringify(r.tags));
    check(label, '名札の字が 11 px 以上で、領域からはみ出さない', r.tags.every((t) => t.font >= 11 && t.right <= t.areaRight + 0.5), JSON.stringify(r.tags));
    check(label, 'お守りを持たない人の領域に名札・お守りの枠が見えない', r.cards.length === 2 && r.hiddenWraps === r.wraps - 2, JSON.stringify(r));
    check(label, 'ページが横にはみ出さない・エラーが無い（お守り）', r.overflow <= 0 && errors.length === 0, `${r.overflow} ${errors.join(' / ')}`);
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `5p-abyss-amulets-${size}.png`), fullPage: true });
    await context.close();
  }
  // 1 枚の卓（ABYSS の 4 人と STANDARD）: 名札が DOM にも無い
  for (const fixture of ['4p-abyss-dock', '4p-explore', '2p-explore-ai']) {
    const label = `${size} ${fixture}`;
    const { page, context } = await openPage(size, fixture);
    const r = await page.evaluate(readAmulets);
    check(label, 'お守りが 1 枚の卓には名札が DOM にも無い', r.tags.length === 0 && r.cards.length === 1, JSON.stringify(r));
    await context.close();
  }
}
// 持ち主の移動（強 → 弱の直列。入れ替え・同じ持ち主・裏返し）と A111 の裏返し。アニメーションの有無で最終の状態が同じ
for (const [fixture, want] of /** @type {[string, any][]} */ ([
  ['5p-abyss-amulets-return', { data: ['3055:2310001:s', '3057:2310002:w'], cards: ['2310001:1056', '2310002:57'], tags: { 'Strong Amulet': '2310001', Amulet: '2310002' } }],
  ['4p-abyss-amulet-flip', { data: ['1057:2310003:w'], cards: ['2310003:58'], tags: {} }],
])) {
  const size = '1280x800';
  const label = `${size} ${fixture}`;
  const quiet = await openPage(size, fixture);
  const moving = await openPage(size, fixture, { animations: '1' });
  // 広い配置は探査場の右の列の幅が中身で決まるので、動きが終わってから読む（動いている最中は領域の位置が 1〜数 px ずれる）
  await moving.page.waitForTimeout(2500);
  const a = await quiet.page.evaluate(readAmulets);
  const b = await moving.page.evaluate(readAmulets);
  const holders = Object.fromEntries(a.tags.map((t) => [t.text, t.holder]));
  check(label, '通知の後の持ち主・面・名札が期待どおり', JSON.stringify(a.data) === JSON.stringify(want.data) && JSON.stringify(a.cards) === JSON.stringify(want.cards) && JSON.stringify(holders) === JSON.stringify(want.tags), JSON.stringify(a));
  check(label, 'アニメーションの有無で最終の状態が同じ・写しが残らない', JSON.stringify(a) === JSON.stringify(b) && b.ghosts === 0, `${JSON.stringify(a)} / ${JSON.stringify(b)}`);
  check(label, 'エラーが無い（お守りの移動）', quiet.errors.length === 0 && moving.errors.length === 0, [...quiet.errors, ...moving.errors].join(' / '));
  if (saveShots) await quiet.page.screenshot({ path: path.join(shotDir, `${fixture}-${size}.png`), fullPage: true });
  await quiet.context.close();
  await moving.context.close();
}

// ---- 5〜6 人の配置（022 §6。I-65） ----
/**
 * 列の数・カード幅の期待値（022 §6-3 の表。画面の幅 → 人数 → [列の数, カード幅 c]）。
 * 表は盤面の幅（画面の幅 − 16）で計算してある。プレビューのデスクトップ（980 px 以上）は右にプレイヤーパネルの列（260 px）があり、
 * ゲーム領域が狭いので、同じ画面の幅でも表より列が少ない・カードが小さい。c はプレビューの測定値（表の値から 3〜4 px 引いた値）の ±4 を許す。
 */
/** 広い配置（1280 px 以上のデスクトップ）は 023 §3 の規則（cL = min(220, cW, max(110, cH))）。表でなく範囲と形で確かめる */
const EXPECT_LAYOUT = {
  360: { 5: [2, 59], 6: [3, 48] },
  768: { 5: [3, 120], 6: [3, 116] },
  1024: { 5: [3, 120], 6: [3, 111] },
  1280: { 5: [5, 104], 6: [3, 120] },
  1440: { 5: [5, 120], 6: [6, 104] },
  1920: { 5: [5, 106], 6: [6, 120] },
};
const readMany = () => {
  const board = /** @type {HTMLElement} */ (document.getElementById('mj-board'));
  const boardRect = board.getBoundingClientRect();
  const players = [...document.querySelectorAll('#mj-board .mj-player')].map((el) => el.getBoundingClientRect());
  const xs = new Set(players.map((r) => Math.round(r.x)));
  const rows = new Set(players.map((r) => Math.round(r.y)));
  let overlap = 0;
  for (let i = 0; i < players.length; i++) {
    for (let j = i + 1; j < players.length; j++) {
      const a = players[i];
      const b = players[j];
      if (a.x < b.right - 1 && b.x < a.right - 1 && a.y < b.bottom - 1 && b.y < a.bottom - 1) overlap++;
    }
  }
  const explore = /** @type {HTMLElement} */ (document.getElementById('mj-explore'));
  const er = explore.getBoundingClientRect();
  const outside = [...explore.querySelectorAll('.mj-card, .mj-pile')].filter((el) => {
    const r = el.getBoundingClientRect();
    return r.width > 0 && (r.right > er.right + 1 || r.left < er.left - 1);
  }).length;
  const rowSlots = Object.fromEntries([...explore.querySelectorAll('.mj-row')].map((row) => [/** @type {HTMLElement} */ (row).dataset.cost, row.querySelectorAll('.mj-row-slots > *').length]));
  const small = [...document.querySelectorAll('#mj-board button, #mj-board .mj-selectable, #mj-board .mj-dock-more, #page-title button')]
    .filter((el) => /** @type {HTMLElement} */ (el).checkVisibility())
    .map((el) => ({ el, r: el.getBoundingClientRect() }))
    .filter(({ r }) => r.width > 0 && (r.width < 32 || r.height < 32))
    .map(({ el, r }) => `${el.className} ${Math.round(r.width)}x${Math.round(r.height)}`);
  const statText = [...document.querySelectorAll('.mj-panel .mj-stat-text')].map((el) => getComputedStyle(el).display);
  const panels = [...document.querySelectorAll('.mj-panel')].map((el) => el.getBoundingClientRect());
  const panelTop = Math.min(...panels.map((r) => r.top));
  const panelBottom = Math.max(...panels.map((r) => r.bottom));
  const labelled = [...document.querySelectorAll('.mj-panel .mj-stat[data-mj-stat="chosen"]:not([hidden]), .mj-panel .mj-stat[data-mj-stat="prepDone"]:not([hidden])')].map((el) => el.getAttribute('aria-label') ?? '');
  const bust = [...document.querySelectorAll('.mj-panel .mj-stat[data-mj-kind="bust"]:not([hidden]) [data-mj-mark]')].map((el) => getComputedStyle(el, '::before').content);
  return {
    pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    boardOverflow: board.scrollWidth - board.clientWidth,
    boardRight: Math.round(boardRect.right),
    cols: xs.size,
    gridRows: rows.size,
    count: players.length,
    overlap,
    outside,
    rowSlots,
    small,
    cw: Number.parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--mj-cw')),
    layout: board.dataset.mjLayout,
    statText,
    panelHeight: Math.round(panelBottom - panelTop),
    labelled,
    bust,
    expl: Math.round(er.width),
  };
};
for (const fixture of ['5p-abyss', '6p-abyss']) {
  const players = fixture === '5p-abyss' ? 5 : 6;
  for (const width of [360, 768, 1024, 1280, 1440, 1920]) {
    const size = `${width}x${width === 360 ? 780 : width === 768 ? 1024 : width === 1920 ? 1080 : 800}`;
    const label = `${size} ${fixture}`;
    const { page, context, errors } = await openPage(size, fixture);
    const r = await page.evaluate(readMany);
    console.log(`  ${label}: layout=${r.layout} cols=${r.cols} rows=${r.gridRows} c=${r.cw} panel=${r.panelHeight}px slots=${JSON.stringify(r.rowSlots)}`);
    check(label, '5〜6 人: ページ・盤面が横にはみ出さない', r.pageOverflow <= 0 && r.boardOverflow <= 0, `page ${r.pageOverflow} board ${r.boardOverflow}`);
    check(label, '5〜6 人: 領域が人数ぶんあり、重ならない', r.count === players && r.overlap === 0, `${r.count} 人・重なり ${r.overlap}`);
    if (r.layout === 'wide') {
      // 広い配置: 上の行（探査場・自分）と下の行（ほかの 4〜5 人。入らなければ折り返す）。cL は 110〜220
      check(label, '5〜6 人: 広い配置の cL が 110〜220・行が 2 行以上', r.cw >= 110 && r.cw <= 220 && r.gridRows >= 2, `c=${r.cw} 行 ${r.gridRows}`);
    } else {
      check(label, '5〜6 人: 列の数が 022 §6-3 の表のとおり', r.cols === EXPECT_LAYOUT[width][players][0], `${r.cols} 列（期待 ${EXPECT_LAYOUT[width][players][0]}）`);
      check(label, '5〜6 人: カード幅が 022 §6-3 の表のとおり（±4）', Math.abs(r.cw - EXPECT_LAYOUT[width][players][1]) <= 4, `c=${r.cw}（期待 ${EXPECT_LAYOUT[width][players][1]} 前後）`);
    }
    check(label, '5〜6 人: 探査場のカード・山が探査場の幅に収まる', r.outside === 0, `${r.outside} 個`);
    check(label, '5〜6 人: 探査列の枚数が規定枚数（016 §3-9）', r.rowSlots['2'] === (players === 6 ? 5 : 4) && r.rowSlots['4'] === 4 && r.rowSlots['6'] === 3 && r.rowSlots['10'] === 2, JSON.stringify(r.rowSlots));
    check(label, '5〜6 人: 押す対象が 32 px 以上', r.small.length === 0, r.small.join(', '));
    const compact = width < 600;
    check(label, compact ? '5〜6 人のモバイル: パネルの状態の文字が畳まれる' : '5〜6 人のデスクトップ: パネルの状態の文字がある', r.statText.length > 0 && r.statText.every((d) => (d === 'none') === compact), r.statText.join(','));
    if (fixture === '6p-abyss') {
      check(label, '6 人: パネルの状態に aria-label がある（Chosen / Stopped / Bust）', r.labelled.length >= 3 && r.labelled.every((t) => t !== ''), r.labelled.join(','));
      if (compact) {
        check(label, '6 人のモバイル: 準備失敗は印（✕）で分かる', r.bust.length >= 1 && r.bust.every((c) => c.includes('✕')), r.bust.join(','));
        check(label, '6 人のモバイル: パネルの高さが画面の 1/3 以内', r.panelHeight <= 780 / 3, `${r.panelHeight}px`);
      }
    }
    check(label, '5〜6 人: ページのエラーが無い', errors.length === 0, errors.join(' / '));
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `many-${fixture}-${size}.png`), fullPage: true });
    await context.close();
  }
}
// 2〜4 人のモバイルでは、パネルの状態の文字は畳まれない（5〜6 人だけ）
{
  const { page, context } = await openPage('360x780', '4p-prep-late');
  const d = await page.evaluate(() => [...document.querySelectorAll('.mj-panel .mj-stat-text')].map((el) => getComputedStyle(el).display));
  check('360x780 4p-prep-late', '3〜4 人: パネルの状態の文字は畳まれない', d.length > 0 && d.every((x) => x !== 'none'), d.join(','));
  await context.close();
}

// ---- 2 人 + AI + ABYSS・結果（022 §10・§12。I-69） ----
for (const size of ['360x780', '768x1024', '1280x800']) {
  // AI の整備場（8 枚。畳み・向き・一覧・状態の文）
  {
    const label = `${size} 2p-explore-ai-abyss`;
    const { page, context, errors } = await openPage(size, '2p-explore-ai-abyss');
    const d = await page.evaluate(readDocks);
    const ai = d['-1'];
    check(label, 'AI の整備場が出る（8 枚。左から 5 枚 + 「+3」。見出しの枚数と横向きの文字）', ai.exists && ai.cards.length === 5 && ai.more?.text === '+3' && ai.count === '8' && ai.note === '3 sideways', JSON.stringify({ n: ai.cards.length, more: ai.more, count: ai.count, note: ai.note }));
    const all = Object.values(d).flatMap((x) => x.cards);
    check(label, 'AI を含む整備場のカード・「+N」の札が 32 px 以上', all.every((c) => c.w >= 31.5 && c.h >= 31.5) && ai.more !== null && ai.more.w >= 31.5 && ai.more.h >= 31.5, all.map((c) => c.w.toFixed(1)).join(','));
    check(label, 'AI の整備場が AI の領域の幅の内側にある・ページが横にはみ出さない', Object.values(d).every((x) => x.right <= 0.5) && await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth <= 0), JSON.stringify(Object.values(d).map((x) => x.right)));
    check(label, 'AI の横向きのカードに斜線と aria-label（dock of AI の名前 · Sideways）がある', await page.evaluate(() => {
      const cards = [...document.querySelectorAll('#mj-player--1 .mj-dock > .mj-card.mj-sideways')];
      return cards.length > 0 && cards.every((el) => el.querySelector(':scope > .mj-sideways-mark') !== null && /In the dock of AI · Sideways/.test(el.getAttribute('aria-label') ?? ''));
    }), '手がかりが揃っていません');
    check(label, '整備場が AI の名札・ダイスと重ならない（見出し・ダイスより下にある）', await page.evaluate(() => {
      const root = document.getElementById('mj-player--1');
      const dock = root?.querySelector('.mj-dock-wrap')?.getBoundingClientRect();
      const head = root?.querySelector('.mj-player-name')?.getBoundingClientRect();
      const dice = document.getElementById('mj-ai-dice')?.getBoundingClientRect();
      return dock !== undefined && head !== undefined && dock.top >= head.bottom - 1 && (dice === undefined || dock.top >= dice.bottom - 1);
    }), '重なっています');
    check(label, 'AI の名札（バッジ）・ダイスが残る', await page.evaluate(() => document.querySelector('#mj-player--1 .mj-ai-badge')?.textContent === 'AI' && document.getElementById('mj-ai-dice')?.hidden === false), 'AI の部品が消えています');
    await page.locator('#mj-player--1 .mj-dock-more').click();
    await page.waitForTimeout(150);
    const list = await page.evaluate(() => {
      const modal = document.getElementById('mj-dock-modal');
      return {
        open: modal !== null && !modal.hidden,
        title: modal?.querySelector('.mj-label')?.textContent ?? '',
        n: modal?.querySelectorAll('.mj-dock-item .mj-card').length ?? 0,
        states: [...(modal?.querySelectorAll('.mj-dock-item-state') ?? [])].map((el) => el.textContent).join(','),
        overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      };
    });
    check(label, 'AI の「+N」を押すと一覧が開き、8 枚が向きの文字つきで並ぶ（題に AI の名前）', list.open && list.n === 8 && list.title.includes('AI') && list.states === 'Upright,Sideways,Upright,Sideways,Upright,Sideways,Upright,Upright' && list.overflow <= 0, JSON.stringify(list));
    await page.locator('#mj-dock-close').click();
    if (!(Number(size.split('x')[0]) < MOBILE_MAX_WIDTH)) {
      const box = await page.locator('#mj-player--1 .mj-dock > .mj-card.mj-sideways').first().boundingBox();
      if (box !== null) {
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.waitForTimeout(650);
        const text = await page.evaluate(() => (document.getElementById('mj-zoom')?.hidden === false ? document.getElementById('mj-zoom-text')?.textContent ?? '' : null));
        check(label, 'AI の整備場のカードの拡大表示に「In the dock of AI · Sideways」が出る', text !== null && /In the dock of AI · Sideways: not shuffled into their deck/.test(text), String(text));
        await page.mouse.move(2, 2);
      }
    }
    check(label, 'ページのエラーが無い（AI + ABYSS）', errors.length === 0, errors.join(' / '));
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `ai-abyss-${size}.png`), fullPage: true });
    await context.close();
  }
  // 結果（ABYSS の卓。深淵の枚数の欄・整備場のカードを含む券面・バナーの食い違い）
  for (const [fixture, wantAbyss, wantDeck] of /** @type {[string, Record<string, string>, Record<string, number>][]} */ ([
    ['2p-end-ai-abyss', { 2310001: '2', 2310002: '1', '-1': '3' }, { 2310001: 13, 2310002: 13, '-1': 16 }],
    ['4p-abyss-end', { 2310001: '3', 2310002: '1', 2310003: '2', 2310004: '0' }, { 2310001: 16, 2310002: 13, 2310003: 14, 2310004: 11 }],
  ])) {
    const label = `${size} ${fixture}`;
    const { page, context, errors } = await openPage(size, fixture);
    const r = await page.evaluate(() => {
      const items = (/** @type {string} */ pid) => [...document.querySelectorAll(`#mj-tie-summary-${pid} .mj-tie-item`)];
      /** @type {Record<string, any>} */
      const out = {};
      for (const sec of document.querySelectorAll('.mj-final-player')) {
        const id = sec.querySelector('.mj-final-deck')?.id.replace('mj-final-deck-', '') ?? '';
        const its = items(id);
        out[id] = {
          labels: its.map((el) => el.querySelector('[role="img"]')?.getAttribute('aria-label') ?? ''),
          values: its.map((el) => el.querySelector('b')?.textContent ?? ''),
          deck: sec.querySelectorAll('.mj-final-deck .mj-card').length,
          count: sec.querySelector('.mj-final-deck-count')?.textContent ?? '',
          right: sec.getBoundingClientRect().right - document.documentElement.clientWidth,
          tipHtml: document.getElementById(`mj-tie-summary-${id}`)?.outerHTML.includes('title=') ?? false,
        };
      }
      return {
        out,
        banner: document.querySelector('.bga-last-turn-banner, #last-turn-banner, [class*="last-turn"]') !== null,
        overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        outcome: document.getElementById('mj-ai-outcome')?.textContent ?? null,
        farthest: (/** @type {any} */ (window).__mjGame).pileCounts[10],
      };
    });
    const ids = Object.keys(wantAbyss);
    check(label, '同点処理の欄の順が Unknown → Abyss → Laniakea → …（深淵のアイコンに名前がある）', ids.every((id) => r.out[id]?.labels.join(',') === 'Unknown,Abyss,Laniakea,Virgo Cluster,Milky Way,Solar System,Earth'), JSON.stringify(ids.map((id) => r.out[id]?.labels)));
    check(label, '深淵の枚数が finalSummaries のとおり', ids.every((id) => r.out[id]?.values[1] === wantAbyss[id]), JSON.stringify(ids.map((id) => r.out[id]?.values)));
    check(label, '券面に整備場のカードも入り、枚数が見出しと一致する', ids.every((id) => r.out[id]?.deck === wantDeck[id] && r.out[id]?.count === `(${wantDeck[id]})`), JSON.stringify(ids.map((id) => [r.out[id]?.deck, r.out[id]?.count])));
    check(label, '結果の欄が幅の内側・ページが横にはみ出さない・title が無い', ids.every((id) => r.out[id]?.right <= 0.5 && !r.out[id]?.tipHtml) && r.overflow <= 0, JSON.stringify({ o: r.overflow, right: ids.map((id) => r.out[id]?.right) }));
    check(label, 'コスト 10 が尽きた終了で、終了後にバナーを出し直さない（理由の文と食い違わない）', r.farthest === 0 && !r.banner, `山 ${r.farthest}、バナー ${r.banner}`);
    if (fixture === '2p-end-ai-abyss') {
      check(label, 'AI の勝敗の文が出る（2 人とも AI に負け）', (r.outcome ?? '').includes('Both players scored less than the AI (31 Fame)'), String(r.outcome));
    }
    check(label, 'ページのエラーが無い（ABYSS の結果）', errors.length === 0, errors.join(' / '));
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `${fixture}-${size}.png`), fullPage: true });
    await context.close();
  }
}
{
  // 通知 finalScore（symbols.abyss）でも、再読み込みと同じ欄が出る
  const { page, context, errors } = await openPage('1280x800', '4p-abyss-dock');
  const r = await page.evaluate(async () => {
    const game = /** @type {any} */ (window).__mjGame;
    document.getElementById('mj-final')?.replaceChildren();
    await game.notif_finalScore({ player_id: 2310001, fame: 20, deck_cards: [{ id: 9901, cardNo: 1, art: 1 }], unknown_acquired: false, symbols: { laniakea: 0, virgo: 1, milkyWay: 2, solar: 3, abyss: 4 }, earth: 5 });
    const live = [...document.querySelectorAll('#mj-tie-summary-2310001 .mj-tie-item b')].map((el) => el.textContent).join(',');
    return { live };
  });
  check('1280x800 4p-abyss-dock notif', '通知 finalScore から同点処理の欄（Unknown・Abyss・…・Earth）を出す', r.live === '–,4,0,1,2,3,5', r.live);
  check('1280x800 4p-abyss-dock notif', 'ページのエラーが無い（finalScore）', errors.length === 0, errors.join(' / '));
  await context.close();
}
{
  // ABYSS を使わない卓でも、通知 finalScore から再読み込みと同じ欄が出る（I-88）
  const { page, context, errors } = await openPage('1280x800', '4p-end');
  const r = await page.evaluate(async () => {
    const game = /** @type {any} */ (window).__mjGame;
    const labels = () => [...document.querySelectorAll('#mj-tie-summary-2310001 [role="img"]')].map((el) => el.getAttribute('aria-label')).join(',');
    const reloaded = labels();
    document.getElementById('mj-final')?.replaceChildren();
    await game.notif_finalScore({ player_id: 2310001, fame: 20, deck_cards: [{ id: 9901, cardNo: 1, art: 1 }], unknown_acquired: false, symbols: { laniakea: 0, virgo: 1, milkyWay: 2, solar: 3, abyss: 0 }, earth: 5 });
    const live = [...document.querySelectorAll('#mj-tie-summary-2310001 .mj-tie-item b')].map((el) => el.textContent).join(',');
    return { live, liveLabels: labels(), reloaded };
  });
  check('1280x800 4p-end notif', 'ABYSS を使わない卓でも、通知 finalScore から同点処理の欄を出す（深淵の欄は無い）', r.live === '–,0,1,2,3,5', JSON.stringify(r.live));
  check('1280x800 4p-end notif', '通知の欄のアイコンの名前の並びが再読み込みと同じ', r.reloaded !== '' && r.liveLabels === r.reloaded, JSON.stringify({ live: r.liveLabels, reloaded: r.reloaded }));
  check('1280x800 4p-end notif', 'ページのエラーが無い（finalScore・ABYSS を使わない卓）', errors.length === 0, errors.join(' / '));
  await context.close();
}
{
  // 使わない卓（既存の終了の fixture）: 欄に深淵が増えない
  for (const fixture of ['4p-end', '2p-end-ai-lost']) {
    const { page, context } = await openPage('1280x800', fixture);
    const r = await page.evaluate(() => [...document.querySelectorAll('.mj-tie-summary')].map((el) => [...el.querySelectorAll('[role="img"]')].map((i) => i.getAttribute('aria-label')).join(',')));
    check(`1280x800 ${fixture}`, 'ABYSS を使わない卓の同点処理の欄に深淵が増えない', r.length > 0 && r.every((x) => x === 'Unknown,Laniakea,Virgo Cluster,Milky Way,Solar System,Earth'), JSON.stringify(r));
    await context.close();
  }
}

// ---- ABYSS の効果の選択（022 §8。I-67） ----
const ME = '2310001';
const readChoice = () => ({
  title: document.getElementById('pv-title')?.innerText ?? '',
  buttons: [...document.querySelectorAll('#pv-buttons button')].map((b) => ({ text: b.textContent ?? '', disabled: /** @type {HTMLButtonElement} */ (b).disabled, h: b.getBoundingClientRect().height })),
  highlighted: document.querySelectorAll('.mj-highlight').length,
  titleAttr: document.querySelectorAll('[title]').length,
  overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
  panelCards: document.querySelectorAll('#mj-choice-cards .mj-card').length,
  tags: [...document.querySelectorAll('#mj-choice-cards .mj-place-caption')].map((t) => ({ text: t.textContent ?? '', font: parseFloat(getComputedStyle(t).fontSize) })),
  heads: [...document.querySelectorAll('#mj-choice-cards .mj-choice-head')].map((t) => t.textContent ?? ''),
  pickHeads: [...document.querySelectorAll('#mj-choice-cards .mj-pick-head')].map((t) => t.textContent ?? ''),
  overlayTags: document.querySelectorAll('#mj-choice-cards .mj-place-tag').length,
  // 場所ごとのまとまり（見出しつき）の中のカード数
  sections: [...document.querySelectorAll('#mj-choice-cards .mj-choice-group')].filter((g) => g.querySelector('.mj-choice-head') !== null).map((g) => g.querySelectorAll('.mj-card').length),
  // 文字が面（.mj-card の中のカード面）の外にある（面の上に重ならない）
  captionsOutside: [...document.querySelectorAll('#mj-choice-cards .mj-place-caption')].every((t) => t.getBoundingClientRect().top >= (t.parentElement?.getBoundingClientRect().bottom ?? 0) - 0.5),
  actions: /** @type {any} */ (window).__mjActions.map((/** @type {any} */ a) => `${a.name}:${JSON.stringify(a.args)}`),
});
for (const size of ['1280x800', '360x780']) {
  const open = async (/** @type {string} */ fixture) => {
    const o = await openPage(size, fixture);
    const sel = (/** @type {string} */ css) => o.page.locator(css);
    return { ...o, sel, read: () => o.page.evaluate(readChoice) };
  };
  const shot = async (/** @type {any} */ o, /** @type {string} */ fixture) => { if (saveShots) await o.page.screenshot({ path: path.join(shotDir, `${fixture}-${size}.png`), fullPage: true }); };

  // 整備場から選ぶ（縦向きだけが候補・任意）
  {
    const f = '4p-abyss-select-dock';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択: 文・ボタン（≤4・32 px 以上）・title 属性なし', /may turn upright cards in your dock sideways/.test(r.title) && r.buttons.length === 2 && r.buttons[0].disabled && !r.buttons[1].disabled && r.buttons.every((b) => b.h >= 32) && r.titleAttr === 0, JSON.stringify(r));
    const nSel = await o.sel(`#mj-dock-${ME} .mj-card:has(.mj-card-front.mj-selectable)`).count();
    const nUn = await o.sel(`#mj-dock-${ME} .mj-card:has(.mj-card-front.mj-unselectable)`).count();
    check(label, '効果の選択: 整備場の縦向き 2 枚が選べて、横向き 2 枚は選べない見た目', nSel === 2 && nUn === 2, `${nSel}/${nUn}`);
    check(label, '効果の選択: 発動元のカードが強調される', r.highlighted >= 1, String(r.highlighted));
    await o.sel(`#mj-dock-${ME} .mj-card:has(.mj-card-front.mj-selectable)`).first().click();
    const r2 = await o.read();
    check(label, '効果の選択: 1 枚選ぶと確定のボタンが押せる', !r2.buttons[0].disabled, JSON.stringify(r2.buttons));
    await shot(o, f);
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const r3 = await o.read();
    check(label, '効果の選択: actEffectPick に選んだ ID を送り、待ちの文になる', r3.actions.length === 1 && /^actEffectPick:\{"cardIds":\[200[14]\]\}$/.test(r3.actions[0]) && /Waiting for the other players/.test(r3.title) && r3.buttons.length === 0, JSON.stringify(r3));
    check(label, '効果の選択: 横にはみ出さない・エラーが無い（整備場）', r.overflow <= 0 && o.errors.length === 0, `${r.overflow} ${o.errors.join(' / ')}`);
    await o.context.close();
    const o2 = await open(f);
    await o2.sel('#pv-buttons button').nth(1).click();
    await o2.page.waitForTimeout(100);
    const s = await o2.read();
    check(label, '効果の選択: 「しない」は空の cardIds を送る', s.actions[0] === 'actEffectPick:{"cardIds":[]}', JSON.stringify(s.actions));
    await o2.context.close();
  }
  // 整備場が 9 枚（畳まずに全部並ぶ・選び終えたら畳み直す）
  {
    const f = '4p-abyss-select-dock-many';
    const label = `${size} ${f}`;
    const o = await open(f);
    const n = await o.sel(`#mj-dock-${ME} .mj-card`).count();
    const more = await o.sel(`#mj-dock-${ME} .mj-dock-more`).count();
    const nSel = await o.sel(`#mj-dock-${ME} .mj-card:has(.mj-card-front.mj-selectable)`).count();
    check(label, '効果の選択: 整備場 9 枚が全部並び（「+N」なし）、全部選べる', n === 9 && more === 0 && nSel === 9, `${n}/${more}/${nSel}`);
    await shot(o, f);
    await o.sel(`#mj-dock-${ME} .mj-card:has(.mj-card-front.mj-selectable)`).nth(7).click();
    await o.sel(`#mj-dock-${ME} .mj-card:has(.mj-card-front.mj-selectable)`).nth(3).click();
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const after = await o.sel(`#mj-dock-${ME} .mj-card`).count();
    const moreAfter = await o.sel(`#mj-dock-${ME} .mj-dock-more`).count();
    const r = await o.read();
    check(label, '効果の選択: max 1 は 1 枚だけ送り、終わったら整備場が畳み直る', r.actions.length === 1 && /^actEffectPick:\{"cardIds":\[\d+\]\}$/.test(r.actions[0]) && after === 5 && moreAfter === 1, `${r.actions.join(',')} ${after}/${moreAfter}`);
    await o.context.close();
  }
  // 準備場から選ぶ（知らないキーは既定の文）。最大 3 枚
  {
    const f = '4p-abyss-select-rig';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択: 知らない prompt は既定の文（may resolve）', /may resolve .*: choose cards/.test(r.title) && r.buttons.length === 2, r.title);
    const cards = o.sel(`#mj-prep-${ME} .mj-card:has(.mj-card-front.mj-selectable)`);
    const n = await cards.count();
    const cardIds = await cards.evaluateAll((els) => els.map((el) => el.id));
    for (const id of cardIds) await o.sel(`#${id}`).dispatchEvent('click'); // 準備場の積みは重なるので、要素に直接 click を送る
    await o.page.waitForTimeout(50);
    const picked = await o.sel(`#mj-prep-${ME} .mj-card:has(.mj-card-front.mj-selected)`).count();
    await shot(o, f);
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const r2 = await o.read();
    const ids = r2.actions[0] ? JSON.parse(r2.actions[0].replace('actEffectPick:', '')).cardIds : [];
    check(label, '効果の選択: 準備場の 4 枚が選べ、3 枚（max）までしか選べない', n === 4 && picked === 3 && ids.length === 3, `${n}/${picked}/${ids}`);
    await o.context.close();
  }
  // デッキ全体（山札・準備場・整備場・獲得）から: 選択パネル + 場所の札
  {
    const f = '4p-abyss-select-deck';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択: 候補 8 枚が、場所ごとの段（準備場 → 山札 → 獲得 → 整備場）と見出し（枚数が候補の数と一致）になる', r.panelCards === 8 && r.heads.join('|') === 'In your rig (2)|In your deck (3)|Gained (1)|In your dock (2)' && r.sections.join(',') === '2,3,1,2', JSON.stringify({ heads: r.heads, sections: r.sections }));
    check(label, '効果の選択: 面の上に札が無く、整備場の横向きは面の外の文字 Sideways（11 px 以上）', r.overlayTags === 0 && r.tags.length === 1 && r.tags[0].text === 'Sideways' && r.tags[0].font >= 11 && r.captionsOutside, JSON.stringify(r.tags));
    check(label, '効果の選択: 文が「up to 5」で、盤面の整備場は選べない', /may banish up to 5 of your cards/.test(r.title) && (await o.sel(`#mj-dock-${ME} .mj-card:has(.mj-card-front.mj-selectable)`).count()) === 0, r.title);
    const cards = o.sel('#mj-choice-cards .mj-card');
    for (let i = 0; i < 7; i++) await cards.nth(i).click();
    await shot(o, f);
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const r2 = await o.read();
    const ids = r2.actions[0] ? JSON.parse(r2.actions[0].replace('actEffectPick:', '')).cardIds : [];
    check(label, '効果の選択: 5 枚までしか選べない（元の ID で送る）', ids.length === 5 && ids.every((/** @type {number} */ id) => [3001, 3002, 3003, 202, 101, 2002, 2001, 3101].includes(id)), JSON.stringify(ids));
    check(label, '効果の選択: 横にはみ出さない・エラーが無い（パネル）', r.overflow <= 0 && o.errors.length === 0, `${r.overflow} ${o.errors.join(' / ')}`);
    await o.context.close();
  }
  // ブラックホール発生機（状態 47 DeckExcludeChoice。I-79）: 場所ごとの見出し・2 枚まで・「✓」・送る ID
  for (const [f, heads, sections, sidewaysN, allIds] of /** @type {[string, string, string, number, number[]][]} */ ([
    ['4p-explore-deck-banish', 'In your rig (3)|In your deck (4)|Gained (1)|Face down (1)', '3,4,1,1', 0, [202, 101, 203, 3001, 3002, 3003, 3004, 3101, 3201]],
    ['4p-abyss-deck-banish', 'In your rig (2)|In your deck (3)|Gained (1)|Face down (1)|In your dock (2)', '2,3,1,1,2', 1, [202, 101, 3001, 3002, 3003, 3101, 3201, 2002, 2001]],
  ])) {
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, 'ブラックホール発生機の選択: 場所ごとの見出しと枚数が合う（見出しの数字 = 段の枚数）', r.heads.join('|') === heads && r.sections.join(',') === sections && r.panelCards === allIds.length, JSON.stringify({ heads: r.heads, sections: r.sections, cards: r.panelCards }));
    check(label, 'ブラックホール発生機の選択: 整備場の横向きだけに面の外の文字 Sideways', r.overlayTags === 0 && r.tags.length === sidewaysN && r.tags.every((/** @type {{ text: string }} */ t) => t.text === 'Sideways') && r.captionsOutside, JSON.stringify(r.tags));
    check(label, 'ブラックホール発生機の選択: ボタンは Banish the selected cards（無効）と Do not banish', r.buttons.map((b) => b.text).join('|') === 'Banish the selected cards|Do not banish' && r.buttons[0].disabled && !r.buttons[1].disabled, JSON.stringify(r.buttons));
    const cards = o.sel('#mj-choice-cards .mj-card');
    await cards.nth(0).click();
    await cards.nth(3).click();
    const picked = () => o.page.evaluate(() => {
      const faces = [...document.querySelectorAll('#mj-choice-cards .mj-card-front.mj-selected')];
      const marks = faces.map((el) => { const cs = getComputedStyle(el, '::after'); return cs.content !== 'none' && cs.content !== '"+"' && cs.backgroundImage.includes('url(') ? 'check' : cs.content; });
      return { n: faces.length, marks };
    });
    const two = await picked();
    check(label, 'ブラックホール発生機の選択: 2 枚選ぶと「✓」が 2 つ付き、確定が押せる', two.n === 2 && two.marks.every((m) => m === 'check') && !(await o.read()).buttons[0].disabled, JSON.stringify(two));
    await shot(o, f);
    await cards.nth(5).click();
    const three = await picked();
    check(label, 'ブラックホール発生機の選択: 3 枚目を選んでも 2 枚に保たれる', three.n === 2, JSON.stringify(three));
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const sent = await o.read();
    const ids = sent.actions[0] ? JSON.parse(sent.actions[0].replace('actExcludeDeckCards:', '')).cardIds : [];
    check(label, 'ブラックホール発生機の選択: actExcludeDeckCards に元の ID で 2 枚送る', sent.actions.length === 1 && /^actExcludeDeckCards:/.test(sent.actions[0]) && ids.length === 2 && ids.every((/** @type {number} */ id) => allIds.includes(id)) && !ids.includes(allIds[5]), JSON.stringify(sent.actions));
    check(label, 'ブラックホール発生機の選択: 横にはみ出さない・エラーが無い', r.overflow <= 0 && o.errors.length === 0, `${r.overflow} ${o.errors.join(' / ')}`);
    await o.context.close();
    const o2 = await open(f);
    await o2.sel('#pv-buttons button').nth(1).click();
    await o2.page.waitForTimeout(100);
    const s2 = await o2.read();
    check(label, 'ブラックホール発生機の選択: 「Do not banish」は空の cardIds を送る', s2.actions[0] === 'actExcludeDeckCards:{"cardIds":[]}', JSON.stringify(s2.actions));
    await o2.context.close();
  }
  // A111: お守りを裏返す確認。選択パネルに今の面と裏返した後の面（cardInfo.amuletBack）が並ぶ（024 §4）
  {
    const f = '4p-abyss-select-flip';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    const cards = await o.page.evaluate(() => {
      const game = /** @type {any} */ (window).__mjGame;
      return { nos: game.choiceStock.getCards().map((/** @type {any} */ c) => c.cardNo), back: game.cardInfo[57].amuletBack };
    });
    check(label, 'A111 の確認: パネルに 2 枚（今の面 57 と裏の面 = amuletBack 58）で、見出しが Now・After flipping（面の外）', r.panelCards === 2 && cards.nos[0] === 57 && cards.nos[1] === cards.back && cards.back === 58 && r.pickHeads.join('|') === 'Now|After flipping' && r.overlayTags === 0, JSON.stringify({ cards, heads: r.pickHeads }));
    check(label, 'A111 の確認: ボタンは Flip it・Do not flip のまま、選べない（見せるだけ）', r.buttons.map((b) => b.text).join('|') === 'Flip it|Do not flip' && (await o.sel('#mj-choice-cards .mj-selectable').count()) === 0, JSON.stringify(r.buttons));
    await shot(o, f);
    await o.context.close();
  }
  // 除外場から（ちょうど 2 枚・強制）
  {
    const f = '4p-abyss-select-void';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択: 除外場の 4 枚がパネルにあり、見出しは In the void (4)。強制なので「しない」が無い', r.panelCards === 4 && r.heads.join('|') === 'In the void (4)' && r.tags.length === 0 && r.overlayTags === 0 && r.buttons.length === 1 && /dock 2 card\(s\) from the void/.test(r.title), JSON.stringify(r));
    const cards = o.sel('#mj-choice-cards .mj-card');
    await cards.nth(0).click();
    const one = await o.read();
    await cards.nth(2).click();
    const two = await o.read();
    check(label, '効果の選択: 2 枚そろうまで確定が押せない', one.buttons[0].disabled && !two.buttons[0].disabled, `${one.buttons[0].disabled}/${two.buttons[0].disabled}`);
    await shot(o, f);
    await o.context.close();
  }
  // 探査列と探査山札の上（1 枚。領域をまたいで 1 つだけ）
  {
    const f = '4p-abyss-select-gain';
    const label = `${size} ${f}`;
    const o = await open(f);
    const rows = o.sel('.mj-row-slots .mj-card:has(.mj-card-front.mj-selectable)');
    const piles = o.sel('.mj-explore-deck.mj-selectable');
    check(label, '効果の選択: 列の 2 枚と山 2 つが選べる', (await rows.count()) === 2 && (await piles.count()) === 2, `${await rows.count()}/${await piles.count()}`);
    await rows.first().click();
    await piles.nth(1).click();
    const selectedRows = await o.sel('.mj-row-slots .mj-card:has(.mj-card-front.mj-selected)').count();
    const selectedPiles = await o.sel('.mj-explore-deck.mj-selected').count();
    check(label, '効果の選択: 列から山へ選び直すと、選びは 1 つだけ', selectedRows === 0 && selectedPiles === 1, `${selectedRows}/${selectedPiles}`);
    await shot(o, f);
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const r = await o.read();
    check(label, '効果の選択: 探査山札の上は -コストで送る', r.actions.length === 1 && /^actEffectPick:\{"cardIds":\[-[46]\]\}$/.test(r.actions[0]), JSON.stringify(r.actions));
    await o.context.close();
  }
  // 効果による獲得の候補に Unknown（Q559。列・山・Unknown の中から 1 つだけ）
  {
    const f = '4p-abyss-select-gain-unknown';
    const label = `${size} ${f}`;
    const o = await open(f);
    const unknown = o.sel('#mj-unknown .mj-card:has(.mj-card-front.mj-selectable)');
    check(label, '効果の選択: Unknown が候補のとき、Unknown のカードが選べる（列 1 枚・山 1 つも）', (await unknown.count()) === 1 && (await o.sel('.mj-row-slots .mj-card:has(.mj-card-front.mj-selectable)').count()) === 1 && (await o.sel('.mj-explore-deck.mj-selectable').count()) === 1, `${await unknown.count()}`);
    await o.sel('.mj-row-slots .mj-card:has(.mj-card-front.mj-selectable)').first().click();
    await unknown.first().click();
    const selectedRows = await o.sel('.mj-row-slots .mj-card:has(.mj-card-front.mj-selected)').count();
    const selectedUnknown = await o.sel('#mj-unknown .mj-card:has(.mj-card-front.mj-selected)').count();
    check(label, '効果の選択: 列から Unknown へ選び直すと、選びは Unknown だけ', selectedRows === 0 && selectedUnknown === 1, `${selectedRows}/${selectedUnknown}`);
    await shot(o, f);
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const r = await o.read();
    check(label, '効果の選択: Unknown はカード ID で送る', r.actions.length === 1 && r.actions[0] === 'actEffectPick:{"cardIds":[1056]}', JSON.stringify(r.actions));
    await o.context.close();
  }
  {
    const f = '4p-abyss-free-acquire-unknown';
    const label = `${size} ${f}`;
    const o = await open(f);
    const unknown = o.sel('#mj-unknown .mj-card:has(.mj-card-front.mj-selectable)');
    check(label, '136 の選択: Unknown が候補のとき、Unknown のカードが選べる', (await unknown.count()) === 1, `${await unknown.count()}`);
    await unknown.first().click();
    await o.sel('#pv-buttons button').first().click();
    await o.page.waitForTimeout(100);
    const r = await o.read();
    check(label, '136 の選択: Unknown は type=unknown・カード ID で送る', r.actions.length === 1 && r.actions[0] === 'actFreeAcquire:{"type":"unknown","ref":1056}', JSON.stringify(r.actions));
    await o.context.close();
  }
  // する・しない
  {
    const f = '4p-abyss-select-confirm';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択: 確認は 2 つのボタンで、対象のカードを強調する', r.buttons.length === 2 && r.buttons.every((b) => !b.disabled && b.h >= 32) && r.highlighted >= 1 && /may dock the previous card/.test(r.title), JSON.stringify(r));
    await shot(o, f);
    await o.sel('#pv-buttons button').nth(1).click();
    await o.page.waitForTimeout(100);
    const r2 = await o.read();
    check(label, '効果の選択: 「しない」は actEffectConfirm の yes=false', r2.actions[0] === 'actEffectConfirm:{"yes":false}', JSON.stringify(r2.actions));
    await o.context.close();
  }
  // 他の人を待つ
  for (const [f, re, n] of /** @type {[string, RegExp, number][]} */ ([['4p-abyss-select-wait', /Waiting for Ben, Chika to resolve their card effects/, 2], ['4p-abyss-select-wait-one', /Waiting for Chika to resolve /, 1]])) {
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択: 待ちの文に待つ人の名前が出て、ボタンは無く、発動元のカードを強調する', re.test(r.title) && r.buttons.length === 0 && r.highlighted >= 1 && r.highlighted <= n, JSON.stringify(r));
    await shot(o, f);
    await o.context.close();
  }
}

// ---- ABYSS の効果の選択 2（022 §8。I-68） ----
for (const size of ['1280x800', '360x780']) {
  const open = async (/** @type {string} */ fixture) => {
    const o = await openPage(size, fixture);
    const sel = (/** @type {string} */ css) => o.page.locator(css);
    return { ...o, sel, read: () => o.page.evaluate(readChoice) };
  };
  const shot = async (/** @type {any} */ o, /** @type {string} */ fixture) => { if (saveShots) await o.page.screenshot({ path: path.join(shotDir, `${fixture}-${size}.png`), fullPage: true }); };
  const btn = (/** @type {any} */ o, /** @type {number} */ i) => o.sel('#pv-buttons button').nth(i);
  const prepSelectable = `#mj-prep-${ME} .mj-card:has(.mj-card-front.mj-selectable)`;

  // assign: A147。1 枚ずつ 4 つの行き先を聞き、最後に 1 回だけ送る
  {
    const f = '4p-abyss-select-top';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択 2: assign は 1 枚目の文・4 つの行き先のボタン（32 px 以上）・本人だけのカード 1 枚をパネルに出す', /where to put .* \(1 of 3\)/.test(r.title) && r.buttons.map((b) => b.text).join('|') === 'Dock|Banish|Top of deck|Bottom of deck' && r.buttons.every((b) => !b.disabled && b.h >= 32) && r.panelCards === 1 && r.tags[0]?.text === 'In deck' && r.titleAttr === 0, JSON.stringify(r));
    await shot(o, f);
    await btn(o, 0).click();
    const r2 = await o.read();
    check(label, '効果の選択 2: 1 枚決めても送らず、2 枚目を聞く', r2.actions.length === 0 && /\(2 of 3\)/.test(r2.title) && r2.buttons.length === 4, JSON.stringify(r2));
    await btn(o, 1).click();
    await btn(o, 3).click();
    await o.page.waitForTimeout(100);
    const r3 = await o.read();
    check(label, '効果の選択 2: 3 枚決めたら actEffectAssign に ID と行き先の番号を 1 回だけ送り、待ちの文になる', r3.actions.length === 1 && r3.actions[0] === 'actEffectAssign:{"cardIds":[3001,3002,3003],"destIndexes":[0,1,3]}' && /Waiting for the other players/.test(r3.title) && r3.buttons.length === 0, JSON.stringify(r3));
    check(label, '効果の選択 2: 横にはみ出さない・エラーが無い（assign）', r.overflow <= 0 && o.errors.length === 0, `${r.overflow} ${o.errors.join(' / ')}`);
    await o.context.close();
  }
  // assign: 候補ごとに選べない行き先（A156）
  {
    const f = '4p-abyss-select-assign';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択 2: 整備場のカードは「Dock」が押せず「Banish」だけ押せる', r.buttons.length === 2 && r.buttons[0].disabled && !r.buttons[1].disabled && r.tags[0]?.text === 'In dock', JSON.stringify(r));
    await shot(o, f);
    await btn(o, 1).click();
    const r2 = await o.read();
    check(label, '効果の選択 2: 次の 1 枚（山札のカード）は両方押せる', r2.buttons.length === 2 && !r2.buttons[0].disabled && r2.tags[0]?.text === 'In deck', JSON.stringify(r2));
    await btn(o, 0).click();
    await o.page.waitForTimeout(100);
    const r3 = await o.read();
    check(label, '効果の選択 2: 行き先は dests の番号で送る', r3.actions[0] === 'actEffectAssign:{"cardIds":[2001,3001],"destIndexes":[1,0]}', JSON.stringify(r3.actions));
    await o.context.close();
  }
  // assign: 1 枚だけ（A104）は、その場で送る
  {
    const f = '4p-abyss-select-peek';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択 2: 1 枚の assign は 2 つのボタン（Dock・Top of deck）', r.buttons.map((b) => b.text).join('|') === 'Dock|Top of deck' && /may dock .* or put it back on top/.test(r.title), JSON.stringify(r));
    await btn(o, 1).click();
    await o.page.waitForTimeout(100);
    const r2 = await o.read();
    check(label, '効果の選択 2: 押すとすぐ actEffectAssign（山札の上 = 番号 1）を送る', r2.actions[0] === 'actEffectAssign:{"cardIds":[3001],"destIndexes":[1]}', JSON.stringify(r2.actions));
    await o.context.close();
  }
  // order: 準備場の 3 枚から、1 回に 1 つ選ぶ。最後の 1 つは自動
  {
    const f = '4p-abyss-order';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    const nSel = await o.sel(prepSelectable).count();
    check(label, '効果の選択 2: order は準備場の 3 枚が選べ、確定のボタンは 1 つ（選ぶまで灰）', /which effect to resolve next/.test(r.title) && nSel === 3 && r.buttons.length === 1 && r.buttons[0].disabled && r.buttons[0].h >= 32, `${nSel} ${JSON.stringify(r)}`);
    await shot(o, f);
    await o.sel(prepSelectable).first().dispatchEvent('click');
    const picked = await o.read();
    check(label, '効果の選択 2: 1 つ選ぶと確定が押せる', !picked.buttons[0].disabled, JSON.stringify(picked.buttons));
    await btn(o, 0).click();
    const mid = await o.read();
    const nSel2 = await o.sel(prepSelectable).count();
    check(label, '効果の選択 2: 選んだ 1 つを除いた 2 つから次を選ぶ（まだ送らない）', mid.actions.length === 0 && nSel2 === 2 && mid.buttons[0].disabled, `${nSel2} ${JSON.stringify(mid)}`);
    await o.sel(prepSelectable).nth(1).dispatchEvent('click');
    await btn(o, 0).click();
    await o.page.waitForTimeout(100);
    const end = await o.read();
    const order = end.actions[0] ? JSON.parse(end.actions[0].replace('actEffectOrder:', '')).order : [];
    check(label, '効果の選択 2: 残りが 1 つになったら自動で最後にして、順を 1 回だけ送る', end.actions.length === 1 && order.length === 3 && new Set(order).size === 3 && /Waiting for the other players/.test(end.title), JSON.stringify(end.actions));
    await o.context.close();
  }
  // order: 山札の 3 枚（選択パネル）。位置を文で示す
  {
    const f = '4p-abyss-order-top';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '効果の選択 2: 山札のカードの order は、パネルに 3 枚・札 In deck・「1 of 3」の文', r.panelCards === 3 && r.tags.every((t) => t.text === 'In deck') && /card 1 of 3 from the top/.test(r.title), JSON.stringify(r));
    await shot(o, f);
    await o.sel('#mj-choice-cards .mj-card').nth(2).click();
    await btn(o, 0).click();
    const mid = await o.read();
    check(label, '効果の選択 2: 2 つ目は「2 of 3」で、パネルは残り 2 枚', /card 2 of 3/.test(mid.title) && mid.panelCards === 2, JSON.stringify(mid));
    await o.sel('#mj-choice-cards .mj-card').nth(0).click();
    await btn(o, 0).click();
    await o.page.waitForTimeout(100);
    const end = await o.read();
    check(label, '効果の選択 2: 選んだ順（3003, 3001）の後に残りの 3002 を足して送る', end.actions[0] === 'actEffectOrder:{"order":[3003,3001,3002]}', JSON.stringify(end.actions));
    await o.context.close();
  }
  // 続きの要求（通知 effectRequest・effectPending）
  {
    const f = '4p-abyss-select-confirm';
    const label = `${size} continuing request`;
    const o = await open(f);
    const r = await o.read();
    await o.page.evaluate(async () => {
      const game = /** @type {any} */ (window).__mjGame;
      await game.notif_effectRequest({ request: { type: 'assign', source: { id: 1007, cardNo: 1003 }, candidates: [{ id: 3001, cardNo: 5, art: 0, zone: 'deck' }], min: 1, max: 1, dests: ['dock', 'deckTop'], items: null, optional: true, prompt: 'peekDockOrReturn' } });
      await game.notif_effectPending({ pending: [{ playerId: 2310001, sourceCardId: 1007, sourceCardNo: 1003 }] });
    });
    const r2 = await o.read();
    check(label, '続きの要求: 通知 effectRequest で、確認の画面が assign の画面（文・ボタン・パネル）に切り替わる', /or put it back/.test(r2.title) && r2.buttons.map((b) => b.text).join('|') === 'Dock|Top of deck' && r2.panelCards === 1 && /previous card/.test(r.title), `${r.title} -> ${JSON.stringify(r2)}`);
    await shot(o, '4p-abyss-select-confirm-continued');
    await o.page.evaluate(async () => {
      const game = /** @type {any} */ (window).__mjGame;
      await game.notif_effectRequest({ request: { type: 'pick', source: { id: 1007, cardNo: 1003 }, candidates: [{ id: 101, cardNo: 1, art: 1, zone: 'prep' }], min: 1, max: 1, dests: ['dock'], items: null, optional: false, prompt: 'pileDock' } });
    });
    const r3 = await o.read();
    check(label, '続きの要求: 2 回続けて届いても、前の画面（パネル）が残らない', r3.panelCards === 0 && /dock 1 card/.test(r3.title) && r3.buttons.length === 1, JSON.stringify(r3));
    check(label, '続きの要求: 横にはみ出さない・エラーが無い', r3.overflow <= 0 && o.errors.length === 0, `${r3.overflow} ${o.errors.join(' / ')}`);
    await o.context.close();
    // 待っている人に、待ちの一覧の更新（effectPending）が届く
    const w = await open('4p-abyss-select-wait-one');
    await w.page.evaluate(async () => {
      const game = /** @type {any} */ (window).__mjGame;
      await game.notif_effectPending({ pending: [{ playerId: 2310002, sourceCardId: 1018, sourceCardNo: 1001 }] });
    });
    const wr = await w.read();
    check(label, '続きの要求: effectPending で、待ちの文が更新される', /Waiting for Ben to resolve /.test(wr.title), wr.title);
    await w.context.close();
  }
  // ストップ → ドロー（状態 25・26）
  for (const [f, canSwitch] of /** @type {[string, boolean][]} */ ([['4p-abyss-switch', true], ['4p-abyss-switch-none', false]])) {
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, `ストップ→ドロー: 文・2 つのボタン（32 px 以上）・発動元の強調${canSwitch ? '' : '・「Switch to Draw」は押せない'}`, /may switch from Stop to Draw \(/.test(r.title) && r.buttons.map((b) => b.text).join('|') === 'Switch to Draw|Stay stopped' && r.buttons[0].disabled === !canSwitch && !r.buttons[1].disabled && r.buttons.every((b) => b.h >= 32) && r.highlighted >= 1 && r.titleAttr === 0, JSON.stringify(r));
    await shot(o, f);
    await btn(o, canSwitch ? 0 : 1).click();
    await o.page.waitForTimeout(100);
    const r2 = await o.read();
    check(label, 'ストップ→ドロー: actDecideSwitch を送り、待ちの文になる', r2.actions.length === 1 && r2.actions[0] === `actDecideSwitch:{"doSwitch":${canSwitch}}` && /Waiting for the other players/.test(r2.title) && r2.buttons.length === 0, JSON.stringify(r2));
    check(label, 'ストップ→ドロー: 横にはみ出さない・エラーが無い', r.overflow <= 0 && o.errors.length === 0, `${r.overflow} ${o.errors.join(' / ')}`);
    await o.context.close();
  }
  // 後選びが 2 人以上（状態 28）
  {
    const f = '4p-abyss-late-multi';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.read();
    check(label, '後選び（複数）: 状態 23 と同じ文・Draw と Stop のボタン', /must choose: Draw or Stop/.test(r.title) && r.buttons.map((b) => b.text).join('|') === 'Draw|Stop' && r.buttons.every((b) => !b.disabled && b.h >= 32), JSON.stringify(r));
    await shot(o, f);
    await btn(o, 1).click();
    await o.page.waitForTimeout(100);
    const r2 = await o.read();
    check(label, '後選び（複数）: actSelectPrepLate を送り、他の人を待つ文になる', r2.actions[0] === 'actSelectPrepLate:{"choice":"stop"}' && /Waiting for the other players/.test(r2.title) && r2.buttons.length === 0, JSON.stringify(r2));
    await o.context.close();
  }
  // 通知の受け口（stopSwitched・exploreStartEffect・dockMoved の deckBottom・switchDecided）
  {
    const f = '4p-abyss-notifs';
    const label = `${size} ${f}`;
    const o = await open(f);
    const r = await o.page.evaluate((me) => {
      const game = /** @type {any} */ (window).__mjGame;
      const chip = (/** @type {string} */ pid) => /** @type {HTMLElement | null} */ (document.querySelector(`[data-mj-pid="${pid}"][data-mj-stat="suppressed"]`));
      return {
        suppressedBen: chip('2310002') !== null && !(/** @type {HTMLElement} */ (chip('2310002'))).hidden,
        suppressedAiko: chip(String(me)) !== null && !(/** @type {HTMLElement} */ (chip(String(me)))).hidden,
        chipText: chip('2310002')?.textContent?.trim() ?? '',
        inPrep: game.areas[me].prep.getCards().some((/** @type {any} */ c) => c.id === 9001),
        stats: { prep: game.stats[me].prepCount, facedown: game.stats[me].facedownCount, deck: game.stats[me].deckCount, finished: game.stats[me].prepFinished },
        docked2001: game.locate(2001) !== null,
      };
    }, Number(ME));
    check(label, '通知の受け口: exploreStartEffect で止められた人（Ben）のパネルに印が出て、ほかの人には出ない', r.suppressedBen && !r.suppressedAiko && /Effects stopped/.test(r.chipText), JSON.stringify(r));
    check(label, '通知の受け口: stopSwitched で裏向きのカードが準備場に入り、準備終了でなくなる（裏向き 1→0・準備 7→8）', r.inPrep && r.stats.prep === 8 && r.stats.facedown === 0 && r.stats.finished === false, JSON.stringify(r.stats));
    check(label, '通知の受け口: dockMoved の deckBottom で整備場から消え、山札が 1 枚増える（7→8）', !r.docked2001 && r.stats.deck === 8, JSON.stringify(r));
    await shot(o, f);
    check(label, '通知の受け口: エラーが無い', o.errors.length === 0, o.errors.join(' / '));
    await o.context.close();
  }
}
// サーバーの prompt の定数（Flow/DisposeEffects.php の PROMPT_*）と、effectPromptTexts の case が全部そろっている。通知の名前と受け口（notif_*）も全部そろっている
{
  const php = await readFile(path.join(here, '../../src/modules/php/Flow/DisposeEffects.php'), 'utf8');
  const js = await readFile(path.join(here, '../../src/modules/js/Game.js'), 'utf8');
  const prompts = [...php.matchAll(/const PROMPT_\w+ = '(\w+)'/g)].map((m) => m[1]);
  const missing = prompts.filter((key) => !js.includes(`case '${key}':`));
  check('prompt', '効果の選択 2: PROMPT_* の定数 34 個すべてに effectPromptTexts の文がある', prompts.length === 34 && missing.length === 0, `${prompts.length} 個。足りない: ${missing.join(', ')}`);
  const phpFiles = [...(await readdir(path.join(here, '../../src/modules/php/Flow'))).map((n) => `Flow/${n}`), ...(await readdir(path.join(here, '../../src/modules/php/States'))).map((n) => `States/${n}`), 'Game.php'];
  /** @type {Set<string>} */
  const names = new Set();
  for (const file of phpFiles) {
    const text = await readFile(path.join(here, '../../src/modules/php', file), 'utf8');
    for (const m of text.matchAll(/new Notification\(\s*[^,]+,\s*'(\w+)'/g)) names.add(m[1]);
    for (const m of text.matchAll(/notify->(?:all|player)\(\s*(?:[^,]+,\s*)?'(\w+)'/g)) names.add(m[1]);
  }
  const noAcceptor = [...names].filter((name) => !new RegExp(`async notif_${name}\\(`).test(js));
  check('notifications', '効果の選択 2: サーバーが送る通知の名前すべてに、画面の受け口（notif_）がある', names.size >= 50 && noAcceptor.length === 0, `${names.size} 個。受け口なし: ${noAcceptor.join(', ')}`);
}
// 使わない卓（ABYSS でない fixture）: パネルに「止められた」の印の要素が増えない
{
  const o = await openPage('1280x800', '4p-explore');
  const n = await o.page.evaluate(() => document.querySelectorAll('[data-mj-stat="suppressed"]').length);
  check('1280x800 4p-explore', '効果の選択 2: ABYSS を使わない卓の DOM に「止められた」の印が増えない', n === 0, String(n));
  await o.context.close();
}

// ---- ABYSS の画面の受け入れ（022 受け入れ条件。I-70） ----
// (1) 組み合わせの卓（5〜6 人 × 強弱のお守り × 整備場 × コスト 10 の段）、(2) 6 人の帰還フェイズ、(3) ABYSS の fixture 全部への共通の検査
/** ページ側: 領域の中の部品（名前・山・準備場・整備場・お守り・獲得）が領域の中にあり、互いに重ならないか。整備場・名札・探査場の状態 */
const readCombo = () => {
  const areas = [...document.querySelectorAll('#mj-board .mj-player')];
  const rects = areas.map((el) => el.getBoundingClientRect());
  let areaOverlap = 0;
  for (let i = 0; i < rects.length; i++) {
    for (let j = i + 1; j < rects.length; j++) {
      const a = rects[i];
      const b = rects[j];
      if (a.x < b.right - 1 && b.x < a.right - 1 && a.y < b.bottom - 1 && b.y < a.bottom - 1) areaOverlap++;
    }
  }
  /** @type {string[]} */
  const outside = [];
  /** @type {string[]} */
  const overlapping = [];
  for (const area of areas) {
    const ar = area.getBoundingClientRect();
    const pid = /** @type {HTMLElement} */ (area).dataset.mjPid;
    const parts = [...area.querySelectorAll(':scope > .mj-player-name, :scope > .mj-player-piles, :scope > .mj-prep-wrap, :scope > .mj-dock-wrap, :scope > .mj-charm-wrap, :scope > .mj-acquired-wrap')]
      .filter((el) => /** @type {HTMLElement} */ (el).checkVisibility())
      .map((el) => ({ name: el.className.split(' ')[0], r: el.getBoundingClientRect() }))
      .filter(({ r }) => r.width > 0 && r.height > 0);
    for (const { name, r } of parts) {
      if (r.left < ar.left - 1 || r.right > ar.right + 1) outside.push(`${pid}:${name}`);
    }
    for (let i = 0; i < parts.length; i++) {
      for (let j = i + 1; j < parts.length; j++) {
        const a = parts[i].r;
        const b = parts[j].r;
        if (a.x < b.right - 1 && b.x < a.right - 1 && a.y < b.bottom - 1 && b.y < a.bottom - 1) overlapping.push(`${pid}:${parts[i].name}×${parts[j].name}`);
      }
    }
  }
  // 名札は領域の幅の内側にあり、同じ領域の中のほかの部品と重ならない
  const tags = [...document.querySelectorAll('.mj-amulet-tag')].map((el) => {
    const area = el.closest('.mj-player');
    const r = el.getBoundingClientRect();
    const ar = area?.getBoundingClientRect();
    const others = [...(area?.querySelectorAll(':scope > .mj-player-name, :scope > .mj-prep-wrap, :scope > .mj-dock-wrap') ?? [])].filter((o) => /** @type {HTMLElement} */ (o).checkVisibility()).map((o) => o.getBoundingClientRect());
    const hit = others.some((o) => r.x < o.right - 1 && o.x < r.right - 1 && r.y < o.bottom - 1 && o.y < r.bottom - 1);
    return { text: el.textContent ?? '', font: parseFloat(getComputedStyle(el).fontSize), inside: ar !== undefined && r.left >= ar.left - 1 && r.right <= ar.right + 1, hit, w: r.width, h: r.height, tip: /** @type {HTMLElement} */ (el).dataset.pvTooltip ?? '' };
  });
  const explore = /** @type {HTMLElement} */ (document.getElementById('mj-explore'));
  const er = explore.getBoundingClientRect();
  const exploreOutside = [...explore.querySelectorAll('.mj-card, .mj-pile, .mj-row-head, .mj-row-label')].filter((el) => {
    const r = el.getBoundingClientRect();
    return r.width > 0 && (r.right > er.right + 1 || r.left < er.left - 1);
  }).length;
  const me = document.querySelector('#mj-board .mj-player')?.getAttribute('data-mj-pid');
  const more = /** @type {HTMLElement | null} */ (document.querySelector(`.mj-player[data-mj-pid="${me}"] .mj-dock-more`));
  return {
    count: areas.length,
    areaOverlap,
    outside,
    overlapping,
    tags,
    rows: [...explore.querySelectorAll('.mj-row')].map((el) => /** @type {HTMLElement} */ (el).dataset.cost).join(','),
    exploreOutside,
    more: more?.textContent ?? null,
    pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    boardOverflow: /** @type {HTMLElement} */ (document.getElementById('mj-board')).scrollWidth - /** @type {HTMLElement} */ (document.getElementById('mj-board')).clientWidth,
    holders: Object.fromEntries([...document.querySelectorAll('.mj-amulet-tag')].map((el) => [el.textContent ?? '', el.closest('[data-mj-pid]')?.getAttribute('data-mj-pid') ?? ''])),
  };
};
for (const fixture of ['5p-abyss-full', '6p-abyss-full']) {
  const players = fixture === '5p-abyss-full' ? 5 : 6;
  for (const size of ['360x780', '768x1024', '1280x800']) {
    const label = `${size} ${fixture}`;
    const { page, context, errors } = await openPage(size, fixture);
    const r = await page.evaluate(readCombo);
    check(label, '組み合わせ（強弱のお守り・整備場・コスト 10）: 領域が人数ぶんあり、重ならない・ページ・盤面が横にはみ出さない', r.count === players && r.areaOverlap === 0 && r.pageOverflow <= 0 && r.boardOverflow <= 0, JSON.stringify(r));
    check(label, '組み合わせ: 領域の中の部品（名前・山・準備場・整備場・お守り）が領域の幅の内側にあり、重ならない', r.outside.length === 0 && r.overlapping.length === 0, `${r.outside.join(',')} / ${r.overlapping.join(',')}`);
    check(label, '組み合わせ: 強弱の名札が 2 つ（Strong Amulet・Amulet）で、字が 11 px 以上・領域の内側・ほかの部品と重ならない', r.tags.length === 2 && r.tags.map((t) => t.text).sort().join('|') === 'Amulet|Strong Amulet' && r.tags.every((t) => t.font >= 11 && t.inside && !t.hit && t.w >= 1 && t.h >= 1), JSON.stringify(r.tags));
    check(label, '組み合わせ: 名札にツールチップ（addTooltip。title ではない）があり、強は「Strong Amulet:」・弱は「Amulet:」で始まる', r.tags.every((t) => (t.text === 'Strong Amulet' ? t.tip.startsWith('Strong Amulet:') : t.tip.startsWith('Amulet:')) && t.tip.length > 40), JSON.stringify(r.tags.map((t) => t.tip)));
    check(label, '組み合わせ: 名札の持ち主（強 Ben・弱 Chika）', r.holders['Strong Amulet'] === '2310002' && r.holders['Amulet'] === '2310003', JSON.stringify(r.holders));
    check(label, '組み合わせ: コスト 10 の段がある（5 段）・探査場の幅の内側', r.rows === '2,4,6,8,10' && r.exploreOutside === 0, `${r.rows} / ${r.exploreOutside}`);
    check(label, '組み合わせ: 自分の整備場 9 枚は畳まれ「+4」', r.more === '+4', String(r.more));
    check(label, '組み合わせ: ページのエラーが無い', errors.length === 0, errors.join(' / '));
    if (saveShots) await page.screenshot({ path: path.join(shotDir, `${fixture}-${size}.png`), fullPage: true });
    await context.close();
  }
}
// 6 人の帰還フェイズ（6p-abyss-return）: 帰還整備 → お守りの移動（強 → 弱。入れ替え・同じ持ち主・裏返し）→ 山札の作り直し（整備場の縦が山札へ・横が縦へ）。
// アニメーションの有無・繰り返し（ANIMATION_REPEATS 回）で最終の配置（データ・整備場・お守り・名札・領域の位置）が同じ
/** ページ側: 帰還の後の最終の配置をまとめて読む */
const readReturn = () => {
  const game = /** @type {any} */ (window).__mjGame;
  /** @type {Record<string, any>} */
  const docks = {};
  for (const el of document.querySelectorAll('.mj-player')) {
    const pid = /** @type {HTMLElement} */ (el).dataset.mjPid ?? '?';
    docks[pid] = [...el.querySelectorAll('.mj-dock > .mj-card')].map((c) => `${c.getAttribute('data-mj-key')}${c.classList.contains('mj-sideways') ? 's' : 'u'}`).join(',') + `|${el.querySelector('.mj-dock-more')?.textContent ?? ''}|${el.querySelectorAll('.mj-return-dock').length}`;
  }
  const rect = (/** @type {Element} */ el) => { const r = el.getBoundingClientRect(); return [Math.round(r.x), Math.round(r.y), Math.round(r.width), Math.round(r.height)].join(','); };
  const layout = [...document.querySelectorAll('#mj-board .mj-player, .mj-dock-wrap, .mj-amulet-tag')].map(rect).join(';');
  const me = Number(Object.keys(game.stats)[0]);
  return { docks, entries: game.dockEntries[me].map((/** @type {any} */ e) => `${e.cardNo}${e.sideways ? 's' : 'u'}`).join(','), deck: game.areas[me].deck.getCardNumber(), prep: game.areas[me].prep.getCards().map((/** @type {any} */ c) => c.cardNo).join(','), layout, ghosts: document.querySelectorAll('.mj-amulet-ghost').length, dockStat: game.stats[me].dockCount };
};
{
  const fixture = '6p-abyss-return';
  for (const size of ['1280x800', '360x780']) {
    const label = `${size} ${fixture}`;
    const quiet = await openPage(size, fixture);
    const a = { ...(await quiet.page.evaluate(readReturn)), amulets: await quiet.page.evaluate(readAmulets) };
    const holders = Object.fromEntries(a.amulets.tags.map((t) => [t.text, t.holder]));
    check(label, '6 人の帰還: 整備場が帰還整備 → 山札の作り直し → 縦向きへ（1019u,1021u,1018u）で、件数・統計が 3', a.entries === '1019u,1021u,1018u' && a.dockStat === 3 && a.docks['2310001'].startsWith('1019u,1021u,1018u|'), JSON.stringify(a.docks));
    check(label, '6 人の帰還: お守りが強 → P1・弱 → P2 に移り、強は裏返しの面（1056）。名札も移る', JSON.stringify(a.amulets.data) === JSON.stringify(['3055:2310001:s', '3057:2310002:w']) && JSON.stringify(a.amulets.cards) === JSON.stringify(['2310001:1056', '2310002:57']) && holders['Strong Amulet'] === '2310001' && holders['Amulet'] === '2310002', JSON.stringify(a.amulets));
    check(label, '6 人の帰還: ページが横にはみ出さない・エラーが無い', a.amulets.overflow <= 0 && quiet.errors.length === 0, `${a.amulets.overflow} ${quiet.errors.join(' / ')}`);
    if (saveShots) await quiet.page.screenshot({ path: path.join(shotDir, `${fixture}-${size}.png`), fullPage: true });
    // アニメーションあり（繰り返し。崩れ方が実行ごとに変わる不具合の検出。I-26c）
    const repeats = size === '1280x800' ? ANIMATION_REPEATS : 1;
    /** @type {string[]} */
    const diffs = [];
    for (let i = 0; i < repeats; i++) {
      const moving = await openPage(size, fixture, { animations: '1' });
      await moving.page.waitForTimeout(300);
      const b = { ...(await moving.page.evaluate(readReturn)), amulets: await moving.page.evaluate(readAmulets) };
      if (JSON.stringify(a) !== JSON.stringify(b)) diffs.push(`${i}: ${JSON.stringify(b)}`);
      if (b.ghosts !== 0 || b.amulets.ghosts !== 0 || moving.errors.length > 0) diffs.push(`${i}: ghosts ${b.ghosts} errors ${moving.errors.join(' / ')}`);
      await moving.context.close();
    }
    check(label, `6 人の帰還: アニメーションの有無・${repeats} 回の繰り返しで最終の配置（データ・整備場・お守り・名札・領域の位置）が同じ。写しが残らない`, diffs.length === 0, diffs.join(' / ').slice(0, 600));
    await quiet.context.close();
  }
}
// 整備場のカードの拡大表示（マウス）: ホバーしたカードに重ならず、画面の内側に収まる（縦向き・横向きの両方）
for (const fixture of ['4p-abyss-dock', '6p-abyss-full']) {
  const size = '1280x800';
  const label = `${size} ${fixture}`;
  const { page, context } = await openPage(size, fixture);
  for (const kind of ['upright', 'sideways']) {
    const selector = kind === 'sideways' ? '.mj-dock > .mj-card.mj-sideways' : '.mj-dock > .mj-card:not(.mj-sideways)';
    const card = page.locator(selector).first();
    await card.scrollIntoViewIfNeeded();
    const box = await card.locator('.bga-cards_card-sides').boundingBox();
    if (box === null) { check(label, `整備場の${kind}のカードの拡大表示が画面の内側にあり、ホバーしたカードに重ならない`, false, 'カードが見つかりません'); continue; }
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.waitForTimeout(650);
    const zoom = await page.evaluate(() => {
      const el = document.getElementById('mj-zoom');
      if (el === null || el.hidden) return null;
      const r = el.getBoundingClientRect();
      return { x: r.x, y: r.y, right: r.right, bottom: r.bottom, w: window.innerWidth, h: window.innerHeight };
    });
    const inside = zoom !== null && zoom.x >= 0 && zoom.y >= 0 && zoom.right <= zoom.w && zoom.bottom <= zoom.h;
    const apart = zoom !== null && (zoom.right <= box.x + 1 || zoom.x >= box.x + box.width - 1 || zoom.bottom <= box.y + 1 || zoom.y >= box.y + box.height - 1);
    check(label, `整備場の${kind}のカードの拡大表示が画面の内側にあり、ホバーしたカードに重ならない`, inside && apart, JSON.stringify({ zoom, box }));
    await page.mouse.move(2, 2);
    await page.waitForTimeout(100);
  }
  await context.close();
}
// ABYSS の fixture 全部への共通の検査: 横にはみ出さない・title 属性が無い・押せる要素は 32 px 以上・入れ子のスクロールが無い（1 つまで）・
// 字は 11 px 以上（カード面の外）・色だけに頼らない（横向きは斜線の要素・選択の強調は枠か記号）・ABYSS を使わない卓に ABYSS の部品が無い
/** ページ側: ABYSS の fixture の共通の状態を読む */
const readAbyssCommon = () => {
  const visible = (/** @type {Element} */ el) => /** @type {HTMLElement} */ (el).checkVisibility();
  const root = document.getElementById('game_play_area') ?? document.body;
  const titles = [...document.querySelectorAll('[title]')].map((el) => `${el.tagName.toLowerCase()}.${el.className}`);
  const small = [...document.querySelectorAll('#game_play_area button, #game_play_area .mj-selectable, #game_play_area .mj-dock-more, #game_play_area a[href], #page-title button, #mj-choice button, #mj-dock-modal button, #mj-void-modal button')]
    .filter((el) => visible(el))
    .map((el) => ({ el, r: el.getBoundingClientRect() }))
    .filter(({ r }) => r.width > 0 && r.height > 0 && (r.width < 31.5 || r.height < 31.5))
    .map(({ el, r }) => `${el.tagName.toLowerCase()}.${el.className} ${r.width.toFixed(1)}x${r.height.toFixed(1)}`);
  const scrollers = [...document.querySelectorAll('body *')].filter((el) => {
    if (el.id === 'ebd-body' || !visible(el)) return false;
    const st = getComputedStyle(el);
    return (/(auto|scroll)/.test(st.overflowY) && el.scrollHeight > el.clientHeight + 1) || (/(auto|scroll)/.test(st.overflowX) && el.scrollWidth > el.clientWidth + 1);
  }).map((el) => `${el.tagName.toLowerCase()}#${el.id}.${el.className}`);
  const smallText = [...root.querySelectorAll('*')].filter((el) => {
    if (!visible(el) || el.closest('.mj-card, .mj-pile, svg, .mj-dice, [aria-hidden="true"]') !== null) return false;
    const own = [...el.childNodes].some((n) => n.nodeType === 3 && (n.textContent ?? '').trim() !== '');
    return own && parseFloat(getComputedStyle(el).fontSize) < 11;
  }).map((el) => `${el.tagName.toLowerCase()}.${el.className} ${getComputedStyle(el).fontSize} "${(el.textContent ?? '').trim().slice(0, 20)}"`);
  const sideways = [...document.querySelectorAll('.mj-card.mj-sideways')].filter(visible);
  const noMark = sideways.filter((el) => el.querySelector(':scope > .mj-sideways-mark') === null).length;
  const cue = (/** @type {Element} */ el) => {
    const ring = (/** @type {CSSStyleDeclaration} */ st) => st.outlineStyle !== 'none' && parseFloat(st.outlineWidth) >= 3;
    const side = el.querySelector(':scope > .bga-cards_card-sides > .bga-cards_card-side');
    return ring(getComputedStyle(el)) || ring(getComputedStyle(el, '::before')) || (side !== null && ring(getComputedStyle(side))) || getComputedStyle(el, '::after').content === '"+"';
  };
  const marked = [...document.querySelectorAll('.mj-selectable, .mj-selected, .mj-highlight')].filter(visible);
  const noCue = marked.filter((el) => !cue(el) && !el.matches('.mj-highlight')).length;
  return {
    pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    titles, small, scrollers, smallText, noMark, sideways: sideways.length, noCue, marked: marked.length,
  };
};
/** preview/fixtures の fixture 名（card-info を除く） */
const fixtureNames = (await readdir(path.join(here, 'fixtures'))).filter((name) => name.endsWith('.json') && !name.startsWith('card-info')).map((name) => name.replace('.json', ''));
const abyssFixtures = [];
for (const name of fixtureNames) {
  const data = JSON.parse(await readFile(path.join(here, 'fixtures', `${name}.json`), 'utf8'));
  if (data.gamedatas?.options?.abyss === true) abyssFixtures.push(name);
}
console.log(`  ABYSS の fixture ${abyssFixtures.length} 個（共通の検査）`);
check('fixtures', 'ABYSS の fixture が 30 個以上ある（共通の検査の対象）', abyssFixtures.length >= 30, String(abyssFixtures.length));
for (const size of ['360x780', '1280x800']) {
  for (const fixture of abyssFixtures) {
    const label = `${size} ${fixture}`;
    const { page, context, errors } = await openPage(size, fixture);
    const r = await page.evaluate(readAbyssCommon);
    check(label, 'ABYSS 共通: ページが横にはみ出さない・エラーが無い', r.pageOverflow <= 0 && errors.length === 0, `${r.pageOverflow} ${errors.join(' / ')}`);
    check(label, 'ABYSS 共通: title 属性が無い', r.titles.length === 0, r.titles.join(', '));
    check(label, 'ABYSS 共通: 押せる要素が 32 px 以上', r.small.length === 0, r.small.join(', '));
    check(label, 'ABYSS 共通: 入れ子のスクロールが無い（開いたままの一覧を除き 0）', r.scrollers.length === 0, r.scrollers.join(', '));
    check(label, 'ABYSS 共通: カード面の外の字が 11 px 以上', r.smallText.length === 0, r.smallText.join(' / '));
    check(label, 'ABYSS 共通: 横向きのカードは全部に斜線の要素がある（色・回転だけに頼らない）', r.noMark === 0, `${r.noMark} / ${r.sideways} 枚`);
    check(label, 'ABYSS 共通: 選べる・選んだカードは枠（3 px 以上）か「+」を持つ（色だけに頼らない）', r.noCue === 0, `${r.noCue} / ${r.marked} 枚`);
    await context.close();
  }
}
// ABYSS を使わない卓（fixture のうち abyss でないもの全部）: ABYSS の部品（整備場・名札・5 段目・止められた印・帰還整備のマーク）が DOM にも無く、ABYSS のシートを読み込まない
for (const fixture of fixtureNames.filter((name) => !abyssFixtures.includes(name))) {
  const label = `1280x800 ${fixture}`;
  const o = await openPage('1280x800', fixture);
  const n = await o.page.evaluate(() => document.querySelectorAll('.mj-dock-wrap, .mj-dock, #mj-dock-modal, .mj-return-dock, .mj-amulet-tag, .mj-row[data-cost="10"], [data-mj-stat="suppressed"], [data-mj-stat="dock"]').length);
  const abyssImages = await o.page.evaluate(() => performance.getEntriesByType('resource').map((e) => e.name).filter((name) => /\/img\/abyss\//.test(name)));
  check(label, 'ABYSS を使わない卓: ABYSS の部品が DOM に無く、ABYSS のシート（img/abyss/）を読み込まない', n === 0 && abyssImages.length === 0, `${n} 個 / ${abyssImages.join(',')}`);
  await o.context.close();
}

// ---- 付加カードが 2 枚以上（024 §6）: どの付加カードも帯の大部分が別のカードに覆われていない ----
for (const size of ['1440x900', '390x844']) {
  const label = `${size} 4p-abyss-attached-many`;
  const { page, context, errors } = await openPage(size, '4p-abyss-attached-many');
  const cards = await page.evaluate(async () => {
    const out = [];
    for (const el of document.querySelectorAll('.mj-prep .mj-card.mj-attached')) {
      el.scrollIntoView({ block: 'center', inline: 'center' });
      await new Promise((resolve) => setTimeout(resolve, 30));
      const r = el.getBoundingClientRect();
      const top = r.top + r.height * 0.56; // 帯 = 下の 44 %
      let seen = 0;
      let total = 0;
      for (let i = 0; i < 6; i++) {
        for (let j = 0; j < 4; j++) {
          const x = r.left + r.width * (0.1 + 0.16 * i);
          const y = top + (r.bottom - top) * (0.1 + 0.25 * j);
          total++;
          if (document.elementFromPoint(x, y)?.closest('.mj-card') === el) seen++;
        }
      }
      const host = /** @type {HTMLElement} */ (el).parentElement?.id ?? '';
      out.push({ host, k: /** @type {HTMLElement} */ (el).dataset.mjAtt, visible: seen / total, z: getComputedStyle(el).zIndex });
    }
    const box = document.querySelector('.mj-prep .mj-attached');
    return { cards: out, overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth, box: box !== null };
  });
  check(label, '付加カード: 付加カードが 10 枚（自分 5・Ben 2・Chika 3）あり、何枚目かが付く', cards.cards.length === 10 && cards.cards.every((c) => c.k !== undefined), JSON.stringify(cards.cards));
  check(label, '付加カード: どの付加カードも帯の 80 % 以上が別のカードに覆われていない（自分・ほかの人の領域）', cards.cards.every((c) => c.visible >= 0.8), JSON.stringify(cards.cards.filter((c) => c.visible < 0.8)));
  check(label, '付加カード: z が 1 枚目 > 2 枚目 > 3 枚目で、ページが横にはみ出さない・エラーが無い', cards.cards.every((c, i, all) => i === 0 || all[i - 1].host !== c.host || Number(c.k) === 1 || Number(all[i - 1].z) > Number(c.z) || Number(c.k) === 1) && cards.overflow <= 0 && errors.length === 0, `${cards.overflow} ${errors.join(' / ')}`);
  await context.close();
}

// ---- 古い用語が画面・ソースの文言に残っていない（019 §8・docs/publishing/terms.md） ----
// カード名（Safe Voyage Charm・Ward Charm）は残ってよいので、Charm は名前の一部のときだけ許す
// ABYSS のカード名（Send-off Charm・Fortune Charm）と、整備場の効果文（`in your dock sideways`。terms.csv で決定）は、古い用語ではない（022 I-62）
const OLD_TERMS = /Unknown Region|When Drawn|When Acquired|Exploration (Power|power|Cost|cost|output|Output|pile|field|turn|order)|from the game|Prepared cards|(?<!Voyage |Ward |Send-off |Fortune )\bCharm\b|\b[Ee]xclude|\b[Aa]cquir(e|es|ed)\b|Sideways|(?<!dock )\bsideways|prep area|explore output|draw pile/;
/** 整備場の向きの語（dock の Sideways / Upright。022 §4-4）は古い用語（準備失敗の Sideways）ではない。「dock · Sideways」「dock of 名前 · Sideways」「N sideways」と、語だけの文字（一覧の向きの文字）を除いて検査する */
const stripDockSideways = (/** @type {string} */ text) => text.replace(/dock(?: of [^·]+)? · (Sideways|Upright)/g, 'dock').replace(/(?:\d+|\$\{\w+\}) sideways\b/g, '').replace(/^Sideways$/gm, '');
const LOWER_TERMS = /\b(?:fame|power|cost|output|amulet)\b/;
for (const fixture of fixtureNames) {
  const label = `1280x800 ${fixture}`;
  const { page, context, errors } = await openPage('1280x800', fixture);
  const texts = await page.evaluate(() => [
    document.body.innerText,
    ...[...document.querySelectorAll('[aria-label]')].map((el) => el.getAttribute('aria-label') ?? ''),
    ...[...document.querySelectorAll('[data-mj-tip]')].map((el) => el.getAttribute('data-mj-tip') ?? ''),
  ]);
  const old = texts.map((text) => OLD_TERMS.exec(stripDockSideways(text))?.[0]).filter((word) => word !== undefined);
  check(label, '画面の文字に古い用語が無い', old.length === 0, [...new Set(old)].join(', '));
  check(label, 'ページのエラーが無い（用語）', errors.length === 0, errors.join(' / '));
  await context.close();
}
// ソースの文言（Game.js の _()・PHP の clienttranslate()・統計・オプション）。コメントや識別子は見ない
const sourceFiles = [
  'src/modules/js/Game.js', 'src/stats.jsonc', 'src/gameoptions.jsonc', 'src/gameinfos.jsonc',
  ...(await readdir(path.join(here, '../../src/modules/php/States'))).map((name) => `src/modules/php/States/${name}`),
  ...(await readdir(path.join(here, '../../src/modules/php/Flow'))).map((name) => `src/modules/php/Flow/${name}`),
];
/**
 * 翻訳の文字列に引用符を入れない（BGA の翻訳の抽出・置換でこわれる。022 §14-2・I-70）。対象は Game.js の `_()` と、PHP 全部（src/modules/php/）の `clienttranslate()`。
 * 除外（作者が決めた既存の文。変えるとカードの名前・効果文・STANDARD のログの文が変わる）:
 * - `Material/CardTexts.php`: revision から取り込んだカード名・効果文・フレーバー（`'s` を含む英文。import:cards で作る）
 * - DrawResolver の「${player_name}'s ${card_name} forces everyone to choose Draw next」: STANDARD のログ。通しのテストのハッシュに通知の文が入るので 1 字も変えない
 */
const QUOTE_EXEMPT_FILES = new Set(['src/modules/php/Material/CardTexts.php']);
const QUOTE_EXEMPT_STRINGS = new Set(["${player_name}\\'s ${card_name} forces everyone to choose Draw next"]);
/** @param {string} dir */
const listPhp = async (dir) => (await readdir(path.join(here, '../..', dir), { recursive: true })).filter((name) => name.endsWith('.php')).map((name) => `${dir}/${name}`);
const quoteFiles = ['src/modules/js/Game.js', ...(await listPhp('src/modules/php'))].filter((file) => !QUOTE_EXEMPT_FILES.has(file));
let quoteStrings = 0;
for (const file of quoteFiles) {
  const text = await readFile(path.join(here, '../..', file), 'utf8');
  const strings = [...text.matchAll(/(?:\b_|clienttranslate)\((['"])((?:\\.|(?!\1).)*)\1/g)].map((m) => m[2]).filter((value) => !QUOTE_EXEMPT_STRINGS.has(value));
  quoteStrings += strings.length;
  const quoted = strings.filter((value) => /['’‘"“”\\]/.test(value));
  check(file, '翻訳の文字列（_()・clienttranslate()）にアポストロフィ・引用符・バックスラッシュが無い', quoted.length === 0, quoted.join(' / '));
}
check('src/modules', '翻訳の文字列の検査が実際に文字列を読んでいる（300 個以上）', quoteStrings >= 300, String(quoteStrings));
for (const file of sourceFiles) {
  const text = await readFile(path.join(here, '../..', file), 'utf8');
  const strings = [...text.matchAll(/(?:\b_|clienttranslate)\((['"])((?:\\.|(?!\1).)*)\1/g)].map((m) => m[2]);
  const names = file.endsWith('.jsonc') ? [...text.matchAll(/"(?:name|tmdisplay|tie_breaker_description)": "([^"]*)"/g)].map((m) => m[1]) : [];
  const old = [...strings, ...names].filter((value) => OLD_TERMS.test(stripDockSideways(value)));
  check(file, 'ソースの文言に古い用語が無い', old.length === 0, old.join(' / '));
  // 設定ファイルの表示名では、用語 Power・Cost・Fame・Output・Amulet を大文字で始める（terms.md）。コードの文言は引数名があるので見ない
  const lower = names.map((value) => LOWER_TERMS.exec(value)?.[0]).filter((word) => word !== undefined);
  check(file, '設定の表示名で用語が大文字で始まる', lower.length === 0, lower.join(', '));
}

await browser.close();
server.close();

console.log('合格した項目（画面の数）:');
for (const [item, n] of passed) console.log(`  ${item}: ${n}`);
if (failures.length > 0) {
  console.error(`\n失敗した項目: ${failures.length} 件`);
  for (const f of failures) console.error(`  [${f.item}] ${f.label}: ${f.message}`);
}
process.exit(failures.length > 0 ? 1 : 0);
