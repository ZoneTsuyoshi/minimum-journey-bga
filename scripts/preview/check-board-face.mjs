// 盤面用の面（023 §5。Game.js の setupBoardFace・BOARD_FACE、CSS の .mj-bf…）を、プレビューで機械的に確かめる。実行: node scripts/preview/check-board-face.mjs（npm run preview:check の一部）
// 素材（絵・効果の面・裏面・所属のアイコン）は本物を読む。404 は「ページのエラー」に数え、面の背景に当たっていること・画像として読めることを確かめる（assets 項目）。
// Chrome の場所は環境変数 CHROME_PATH。CI には入れない。引数: --shots（検査中の画面を scripts/preview/out/check/ に保存）
import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const saveShots = process.argv.includes('--shots');
/** 小さい面に切り替える幅（px。CSS の @container (max-width: 89.5px)。90 ちょうどが小数の誤差で割れないよう半 px 下げてある） */
const SMALL_BELOW = 89.5;
/** 絵だけにする極小の面の幅（px。整備場の小さいカード。CSS の @container (max-width: 54.5px)。数字・所属・コスト・効果の面を出さない） */
const TINY_BELOW = 54.5;
/** 検査する面の幅（px）。50 = 極小の面（絵だけ）、55・61 = スマートフォンの小さい面（61 は 390 px 幅の実寸）、89・92 = 切り替えの境目（90 ちょうどは小数の誤差で割れるので避ける）、100・121・184 = PC */
const WIDTHS = [50, 55, 61, 89, 92, 100, 121, 184];
const FIXTURES = ['4p-prep-late', '4p-prep-long', '4p-explore', '4p-abyss-full', '6p-abyss-full', '4p-abyss-faces', '4p-abyss-return', '4p-end'];
/** 画面の字の下限（px）と、数字の色の対の下限（WCAG のコントラスト比） */
const MIN_PX = 11;
const MIN_CONTRAST = 4.5;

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
 * @param {string} fixture
 * @param {string} size
 * @param {Record<string, string>} [extra] URL の追加の引数（lang=pseudo など）
 */
async function openPage(fixture, size, extra = {}) {
  const [width, height] = size.split('x').map(Number);
  const context = await browser.newContext({ viewport: { width, height }, hasTouch: false, deviceScaleFactor: 1 });
  const page = await context.newPage();
  /** @type {string[]} */
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  // 素材（絵・効果の面・裏面・所属のアイコン）の読み込みの失敗も、ページのエラーに数える
  page.on('response', (r) => {
    if (r.status() >= 400 && new URL(r.url()).pathname.startsWith('/src/img/')) errors.push(`HTTP ${r.status()}: ${new URL(r.url()).pathname}`);
  });
  await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture, touch: '0', ...extra })}`);
  await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
  const pageError = await page.evaluate(() => document.documentElement.dataset.error);
  if (pageError !== undefined) throw new Error(`${fixture} ${size}: ${pageError}`);
  await page.evaluate(() => document.fonts.ready);
  await page.waitForLoadState('networkidle').catch(() => {});
  return { page, context, errors };
}

/** ページ側: 盤面の面を全部調べる。失敗は [項目, 内容] の配列で返す */
function faceReport(/** @type {{ small: number, tiny: number, minPx: number, minContrast: number, lang: string }} */ cfg) {
  /** @type {[string, string][]} */
  const bad = [];
  const stat = { fxSmall: 0, faces: 0, small: 0, normal: 0, twoDigits: 0, negatives: 0, names: 0, nameShrunk: 0, nameEllipsis: 0 };
  const px = (/** @type {Element} */ el) => parseFloat(getComputedStyle(el).fontSize);
  // 面（.mj-bf-in）の中での位置と大きさ（offset 系は回転・拡縮の影響を受けない。整数に丸まるので 1 px の誤差を許す）
  const rel = (/** @type {HTMLElement} */ el, /** @type {HTMLElement} */ root) => {
    let x = 0;
    let y = 0;
    /** @type {HTMLElement | null} */
    let cur = el;
    while (cur !== null && cur !== root) {
      x += cur.offsetLeft;
      y += cur.offsetTop;
      cur = /** @type {HTMLElement | null} */ (cur.offsetParent);
    }
    return { x, y, w: el.offsetWidth, h: el.offsetHeight, r: x + el.offsetWidth, b: y + el.offsetHeight };
  };
  const overlap = (/** @type {any} */ a, /** @type {any} */ b) => a.x < b.r - 1 && b.x < a.r - 1 && a.y < b.b - 1 && b.y < a.b - 1;
  const lum = (/** @type {string} */ value) => {
    const hex = /^#[0-9a-f]{3}$/i.test(value) ? `#${[...value.slice(1)].map((d) => d + d).join('')}` : value;
    const c = [1, 3, 5].map((i) => Number.parseInt(hex.slice(i, i + 2), 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  };
  const contrast = (/** @type {string} */ a, /** @type {string} */ b) => {
    const [hi, lo] = [lum(a), lum(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
  };
  let contrastDone = false;
  for (const face of document.querySelectorAll('#mj-board .mj-bf')) {
    const root = /** @type {HTMLElement} */ (face);
    const inner = /** @type {HTMLElement | null} */ (root.querySelector(':scope > .mj-bf-in'));
    const card = /** @type {HTMLElement} */ (root.closest('.mj-card'));
    // 幅は CSS の切り替え（コンテナの幅）と同じ小数のまま測る。横向きのカードは回転で変わるので offsetWidth
    const w = card?.classList.contains('mj-sideways') === true ? root.offsetWidth : root.getBoundingClientRect().width;
    if (inner === null || w === 0) continue; // 畳まれて見えていない面は測れない
    const key = card?.dataset.mjKey ?? '?';
    const label = `key=${key} 幅${w.toFixed(2)}`;
    stat.faces++;
    const small = w < cfg.small;
    const tiny = w < cfg.tiny;
    stat[small ? 'small' : 'normal']++;
    if (inner.getAttribute('aria-hidden') !== 'true') bad.push(['面の中は読み上げから外れる', label]);
    if (getComputedStyle(inner).pointerEvents !== 'none') bad.push(['面の中の当たり判定が無い', label]);
    if (card?.querySelector(':scope .mj-chip') !== null) bad.push(['旧の数字のチップ（.mj-chip）が残っていない', label]);
    if (!contrastDone) {
      contrastDone = true;
      const cs = getComputedStyle(root);
      for (const [fg, bg] of [['--bf-cost-fg', '--bf-cost-bg'], ['--bf-pow-fg', '--bf-pow-bg'], ['--bf-fame-fg', '--bf-fame-bg']]) {
        const ratio = contrast(cs.getPropertyValue(fg).trim(), cs.getPropertyValue(bg).trim());
        if (!(ratio >= cfg.minContrast)) bad.push(['数字の色の比が 4.5 以上', `${fg} / ${bg} = ${ratio.toFixed(2)}`]);
      }
    }
    const box = rel(inner, root);
    if (tiny) {
      // 極小の面は、数字・所属・コスト・効果の面を出さない（整備場の小さいカード）
      for (const el of inner.querySelectorAll('.mj-bf-cost, .mj-bf-stats, .mj-bf-fx')) {
        if (getComputedStyle(el).display !== 'none') bad.push(['極小の面は数字・所属・コスト・効果の面を出さない', `${label} ${el.className}`]);
      }
      continue;
    }
    // 全部の部品が面の中に収まる
    for (const el of inner.querySelectorAll(':scope > *:not(.mj-bf-frame), .mj-bf-stats > *')) {
      const e = /** @type {HTMLElement} */ (el);
      if (getComputedStyle(e).display === 'none') continue;
      const isWord = e.classList.contains('mj-bf-word');
      // 語は字の中心を (left, top) に置く（translate(-50%, -50%)）ので、箱は中心から半分ずつ。英語以外は訳が長くて端で切れてよい（面の中で切る）
      if (isWord && cfg.lang !== 'en') continue;
      const r0 = rel(e, inner);
      const r = isWord ? { x: r0.x - r0.w / 2, y: r0.y - r0.h / 2, w: r0.w, h: r0.h, r: r0.x + r0.w / 2, b: r0.y + r0.h / 2 } : r0;
      if (r.x < -1 || r.y < -1 || r.r > w + 1 || r.b > box.h + 1) bad.push(['部品が面の中に収まる', `${label} ${e.className} ${JSON.stringify(r)} 面 ${w}×${box.h}`]);
    }
    const sym = /** @type {HTMLElement} */ (inner.querySelector('.mj-bf-sym'));
    const pow = /** @type {HTMLElement} */ (inner.querySelector('.mj-bf-pow'));
    const fame = /** @type {HTMLElement} */ (inner.querySelector('.mj-bf-fame'));
    const cost = /** @type {HTMLElement | null} */ (inner.querySelector('.mj-bf-cost'));
    const band = /** @type {HTMLElement} */ (inner.querySelector('.mj-bf-band'));
    const name = /** @type {HTMLElement} */ (inner.querySelector('.mj-bf-name'));
    const fx = /** @type {HTMLElement | null} */ (inner.querySelector('.mj-bf-fx'));
    const symShown = getComputedStyle(sym).display !== 'none';
    const rs = symShown ? rel(sym, inner) : { x: -1000, y: -1000, w: 0, h: 0, r: -1000, b: -1000 };
    const rp = rel(pow, inner);
    const rf = rel(fame, inner);
    const rb = rel(band, inner);
    // 所属・探査力・名声は重ならず、帯の中にある
    if (overlap(rs, rp) || overlap(rs, rf) || overlap(rp, rf)) bad.push(['所属・探査力・名声が重ならない', `${label} ${JSON.stringify([rs, rp, rf])}`]);
    for (const [n, r] of [['所属', rs], ['探査力', rp], ['名声', rf]]) {
      if (!symShown && n === '所属') continue;
      // 小さい面の所属は、探査コストの下（絵の左の端）にある。絵の中に収まることは下で見る
      if (small && n === '所属') continue;
      if (r.x < rb.x - 1 || r.r > rb.r + 1 || r.y < rb.y - 1 || r.b > rb.b + 1) bad.push(['情報の帯の中に収まる', `${label} ${n} ${JSON.stringify(r)} 帯 ${JSON.stringify(rb)}`]);
    }
    // 数字: 画面上 11 px 以上、枠（歯車・星・八角形）からはみ出さない。回転している（横向き）カードは字の幅を測らない
    const rotated = card?.classList.contains('mj-sideways') === true;
    for (const [n, el] of /** @type {[string, HTMLElement | null][]} */ ([['探査力', pow], ['名声', fame], ['探査コスト', cost]])) {
      if (el === null) continue;
      if (px(el) < cfg.minPx - 0.01) bad.push(['数字は 11 px 以上', `${label} ${n} ${px(el).toFixed(2)}px`]);
      const text = (el.textContent ?? '').trim();
      if (!/^-?\d+$/.test(text)) bad.push(['数字が整数', `${label} ${n} 「${text}」`]);
      if (text.length >= 2) stat.twoDigits++;
      if (text.startsWith('-')) stat.negatives++;
      if (!rotated) {
        const range = document.createRange();
        range.selectNodeContents(el);
        const tw = range.getBoundingClientRect().width;
        const limit = (n === '探査コスト' ? 0.8 : 0.78) * el.getBoundingClientRect().width;
        if (tw > limit + 0.5) bad.push(['数字が枠に収まる', `${label} ${n} 「${text}」 字 ${tw.toFixed(1)} px / 枠 ${el.getBoundingClientRect().width.toFixed(1)} px`]);
      }
    }
    if (small) {
      // 小さい面（023 §5.3）: 名前・語を出さない。探査コストの下に所属、帯の左の列に 探査力（上）・名声（下）、右に効果の面
      for (const el of inner.querySelectorAll('.mj-bf-name, .mj-bf-word')) {
        if (getComputedStyle(el).display !== 'none') bad.push(['小さい面は名前・語を出さない', `${label} ${el.className}`]);
      }
      if (!symShown) bad.push(['小さい面は所属を出す', label]);
      else {
        const unit = w / 400;
        if (rs.w < 14 - 0.5 || rs.h < 14 - 0.5) bad.push(['小さい面の所属は 14 px 以上', `${label} ${rs.w}×${rs.h}`]);
        if (rs.x < -1 || rs.y < -1 || rs.b > 267 * unit + 1) bad.push(['小さい面の所属は絵の中に収まる', `${label} ${JSON.stringify(rs)} 絵の高さ ${(267 * unit).toFixed(1)}`]);
        if (cost !== null) {
          const rc = rel(cost, inner);
          if (rs.y < rc.b - 1 || overlap(rs, rc)) bad.push(['小さい面の所属は八角形の下', `${label} 所属 ${JSON.stringify(rs)} 八角形 ${JSON.stringify(rc)}`]);
          if (Math.abs(rs.x + rs.w / 2 - (rc.x + rc.w / 2)) > 1.5) bad.push(['小さい面の所属は八角形と左右の中心がそろう', `${label} 所属 ${rs.x + rs.w / 2} 八角形 ${rc.x + rc.w / 2}`]);
        } else if (rs.y > 8 * unit + 2) bad.push(['探査コストが無い小さい面の所属は左上', `${label} ${JSON.stringify(rs)}`]);
      }
      if (!(rp.b <= rf.y + 1)) bad.push(['小さい面は探査力が名声の上', `${label} ${JSON.stringify([rp, rf])}`]);
      if (rp.x + rp.w / 2 > rb.x + 0.45 * rb.w || rf.x + rf.w / 2 > rb.x + 0.45 * rb.w) bad.push(['小さい面の探査力・名声は帯の左の列', `${label} ${JSON.stringify([rp, rf])} 帯 ${JSON.stringify(rb)}`]);
      if (fx !== null) {
        const rx = rel(fx, inner);
        if (getComputedStyle(fx).display === 'none') bad.push(['小さい面は効果の面を出す', label]);
        if (Math.abs(rx.h - (rx.w * 205) / 280) > 1) bad.push(['小さい面の効果の面は縦横比 280:205', `${label} ${rx.w}×${rx.h}`]);
        if (rx.x < rb.x - 1 || rx.r > rb.r + 1 || rx.y < rb.y - 1 || rx.b > rb.b + 1) bad.push(['小さい面の効果の面は帯の中に収まる', `${label} ${JSON.stringify(rx)} 帯 ${JSON.stringify(rb)}`]);
        if (overlap(rx, rs) || overlap(rx, rp) || overlap(rx, rf) || (cost !== null && overlap(rx, rel(cost, inner)))) bad.push(['小さい面の効果の面は所属・探査力・名声・探査コストに重ならない', label]);
        stat.fxSmall++;
      }
      if (cost !== null) {
        const rc = rel(cost, inner);
        if (rc.w < 18 - 0.5) bad.push(['小さい面の探査コストの八角形は 18 px 以上', `${label} ${rc.w}`]);
      }
    } else {
      // 通常の面: 名前は絵の上端、左 80 単位（探査コストの右）から。効果の面は帯の右（左の列と重ならない）
      stat.names++;
      const unit = w / 400;
      const span = /** @type {HTMLElement} */ (name.firstElementChild);
      if (getComputedStyle(name).display === 'none') bad.push(['通常の面は名前を出す', label]);
      const rn = rel(span, inner);
      if (cost !== null && rn.x < rel(cost, inner).r - 1) bad.push(['名前が探査コストに重ならない', `${label} 名前 x=${rn.x} コスト右端=${rel(cost, inner).r}`]);
      if (rn.r > w + 1) bad.push(['名前が面の中に収まる', `${label} 名前の右端 ${rn.r}`]);
      if (Number(name.style.getPropertyValue('--bf-nf') || 1) < 1) stat.nameShrunk++;
      const clipped = span.scrollWidth > span.clientWidth + 1;
      if (clipped) {
        stat.nameEllipsis++;
        if (cfg.lang === 'en') bad.push(['英語の名前は省略記号にならない', `${label} 「${span.textContent}」`]);
      }
      if (fx !== null) {
        const rx = rel(fx, inner);
        const exp = { x: 109 * unit, y: 269 * unit, w: 280 * unit, h: 205 * unit };
        if (Math.abs(rx.x - exp.x) > 1.5 || Math.abs(rx.y - exp.y) > 1.5 || Math.abs(rx.w - exp.w) > 1.5 || Math.abs(rx.h - exp.h) > 1.5) bad.push(['効果の面は (109, 269) に 280×205', `${label} ${JSON.stringify(rx)} 期待 ${JSON.stringify(exp)}`]);
        if (overlap(rx, rs) || overlap(rx, rp) || overlap(rx, rf)) bad.push(['効果の面が左の列と重ならない', label]);
      }
      // 語は効果の面の中に中心がある
      for (const word of inner.querySelectorAll('.mj-bf-word')) {
        const r = rel(/** @type {HTMLElement} */ (word), inner);
        if (fx !== null) {
          const rx = rel(fx, inner);
          const cx = r.x; // 字の中心が left（translate(-50%, -50%)）
          const cy = r.y;
          if (cx < rx.x || cx > rx.r || cy < rx.y || cy > rx.b) bad.push(['語の中心が効果の面の中にある', `${label} ${word.textContent}`]);
        }
      }
    }
  }
  return { bad: bad.slice(0, 40), stat };
}

for (const lang of ['en', 'pseudo', 'ja']) {
  for (const fixture of FIXTURES) {
    const { page, context, errors } = await openPage(fixture, '1920x1080', lang === 'en' ? {} : { lang });
    for (const width of WIDTHS) {
      await page.addStyleTag({ content: `html{--mj-cw:${width}px !important;--mj-cs:${width}px !important}` });
      await page.waitForTimeout(150);
      const label = `${fixture} lang=${lang} 幅${width}`;
      const r = await page.evaluate(faceReport, { small: SMALL_BELOW, tiny: TINY_BELOW, minPx: MIN_PX, minContrast: MIN_CONTRAST, lang });
      check(label, '盤面の面（.mj-bf）がある', r.stat.faces > 0, '面が 1 枚も無い');
      const items = new Set(r.bad.map(([i]) => i));
      for (const [item, message] of r.bad) check(label, item, false, message);
      for (const item of ['極小の面は数字・所属・コスト・効果の面を出さない', '面の中は読み上げから外れる', '面の中の当たり判定が無い', '旧の数字のチップ（.mj-chip）が残っていない', '部品が面の中に収まる', '所属・探査力・名声が重ならない', '情報の帯の中に収まる', '数字は 11 px 以上', '数字が整数', '数字が枠に収まる']) {
        if (!items.has(item)) check(label, item, true, '');
      }
      if (fixture === '4p-abyss-faces' && lang === 'en') console.log(`${label}: 面 ${r.stat.faces}（小 ${r.stat.small}・通常 ${r.stat.normal}）、小さい面の効果の面 ${r.stat.fxSmall}、2 桁の数字 ${r.stat.twoDigits}、名前を縮めた ${r.stat.nameShrunk} / ${r.stat.names}、省略記号 ${r.stat.nameEllipsis}`);
      if (fixture === '4p-abyss-faces' && lang !== 'en' && width === 121) console.log(`${label}: 名前を縮めた ${r.stat.nameShrunk} / ${r.stat.names}、省略記号 ${r.stat.nameEllipsis}（英語以外は省略記号を許す）`);
    }
    check(`${fixture} lang=${lang}`, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
    await context.close();
  }
}

// 幅が変わっても作り直さない（面の要素が同じまま）、90 px を境に形が切り替わる、拡大表示は印刷の面のまま
{
  const { page, context } = await openPage('4p-prep-late', '1920x1080');
  await page.addStyleTag({ content: 'html{--mj-cw:121px !important;--mj-cs:121px !important}' });
  await page.waitForTimeout(150);
  await page.evaluate(() => {
    for (const el of document.querySelectorAll('#mj-board .mj-bf-in')) /** @type {any} */ (el).__mark = 1;
  });
  const shape = (/** @type {number} */ cw) => page.evaluate(async (v) => {
    const style = document.createElement('style');
    style.textContent = `html{--mj-cw:${v}px !important;--mj-cs:${v}px !important}`;
    document.head.appendChild(style);
    await new Promise((resolve) => setTimeout(resolve, 200));
    const faces = [...document.querySelectorAll('#mj-board .mj-bf-in')].filter((e) => /** @type {HTMLElement} */ (e).offsetWidth > 0);
    return {
      n: faces.length,
      kept: faces.filter((e) => /** @type {any} */ (e).__mark === 1).length,
      nameShown: faces.filter((e) => getComputedStyle(/** @type {Element} */ (e.querySelector('.mj-bf-name'))).display !== 'none').length,
    };
  }, cw);
  for (const [cw, small] of /** @type {[number, boolean][]} */ ([[184, false], [100, false], [92, false], [89, true], [61, true], [55, true], [121, false]])) {
    const r = await shape(cw);
    check(`4p-prep-late 幅${cw}`, '幅が変わっても面を作り直さない', r.n > 0 && r.kept === r.n, `面 ${r.n} 枚のうち、同じ要素のまま ${r.kept} 枚`);
    check(`4p-prep-late 幅${cw}`, '幅 90 px 未満で形が切り替わる', small ? r.nameShown === 0 : r.nameShown === r.n, `名前が出ている面 ${r.nameShown} / ${r.n}`);
  }
  // 拡大表示は印刷の面のまま（盤面用の面を使わず、文字の層がある）
  const zoom = await page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    const info = game.cardInfo[8];
    const card = document.createElement('div');
    card.className = 'mj-card';
    card.dataset.mjKey = '8';
    card.dataset.mjFace = String(info.face);
    card.style.cssText = 'position:fixed;left:0;top:0;width:10px;height:14px;opacity:0;pointer-events:none';
    document.body.appendChild(card);
    game.lastPointerType = 'touch';
    game.showZoom(card);
    const img = document.getElementById('mj-zoom-img');
    const result = { board: img?.querySelector('.mj-bf') !== null, layers: img?.querySelectorAll('.mj-ft').length ?? 0, sprite: (img?.style.backgroundImage ?? '').includes('cards_zoom') };
    game.hideZoom();
    return result;
  });
  check('拡大表示', '拡大表示は印刷の面のまま', !zoom.board && zoom.layers > 0 && zoom.sprite, JSON.stringify(zoom));
  await context.close();
}

// 数字の値と「変わった」印（019 §6.2・§9.1 の規則）: 4p-prep-long は効果で値が変わったカードを含む
{
  const { page, context } = await openPage('4p-prep-long', '1920x1080');
  await page.addStyleTag({ content: 'html{--mj-cw:121px !important;--mj-cs:121px !important}' });
  await page.waitForTimeout(150);
  const r = await page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    /** @type {string[]} */
    const bad = [];
    let changed = 0;
    let checked = 0;
    for (const [pid, area] of Object.entries(game.areas)) {
      const stock = /** @type {any} */ (area).prep;
      if (stock === undefined) continue;
      /** @type {any[]} */
      const cards = stock.getCards();
      for (const card of cards) {
        const el = stock.getCardElement(card);
        const info = game.cardInfo[card.cardNo];
        if (el === null || info === undefined) continue;
        const rig = game.rigValues.get(Number(card.id));
        const live = card.sideways !== true && (card.attachedTo === undefined || card.attachedTo === null);
        const attachedFame = cards.filter((/** @type {any} */ c) => c.attachedTo !== undefined && c.attachedTo !== null && Number(c.attachedTo) === Number(card.id)).reduce((sum, /** @type {any} */ c) => sum + Number(game.cardInfo[c.cardNo]?.fame ?? 0), 0);
        const wantP = live && rig !== undefined ? rig.power : info.power;
        const wantF = live && rig !== undefined ? rig.fame : info.fame;
        const pow = el.querySelector('.mj-bf-pow');
        const fame = el.querySelector('.mj-bf-fame');
        if (pow === null || fame === null) continue;
        checked++;
        if (pow.textContent !== String(wantP)) bad.push(`player ${pid} id ${card.id} 探査力 ${pow.textContent} 期待 ${wantP}`);
        if (fame.textContent !== String(wantF)) bad.push(`player ${pid} id ${card.id} 名声 ${fame.textContent} 期待 ${wantF}`);
        const wantChangedP = live && rig !== undefined && wantP !== info.power;
        const wantChangedF = live && rig !== undefined && wantF !== info.fame + attachedFame;
        if ((pow.dataset.mjChanged !== undefined) !== wantChangedP) bad.push(`player ${pid} id ${card.id} 探査力の印`);
        if ((fame.dataset.mjChanged !== undefined) !== wantChangedF) bad.push(`player ${pid} id ${card.id} 名声の印`);
        if (wantChangedP || wantChangedF) changed++;
      }
    }
    return { bad: bad.slice(0, 10), changed, checked };
  });
  check('4p-prep-long', '数字が rigCards の値と同じで、変わったときの印が付く', r.checked > 0 && r.bad.length === 0, `${r.bad.join(' / ')}（検査 ${r.checked} 枚）`);
  check('4p-prep-long', '値が変わったカードが検査に含まれる', r.changed > 0, `変わったカード ${r.changed} 枚`);
  await context.close();
}

// 素材が読めて、面の背景に当たっている（絵・効果の面・裏面・所属のアイコンの 4 種）。語（boardWords）が cardInfo のとおり重なる
for (const fixture of ['4p-prep-late', '4p-abyss-faces']) {
  const { page, context, errors } = await openPage(fixture, '1920x1080');
  const label = `${fixture} 素材`;
  const r = await page.evaluate(async () => {
    const game = /** @type {any} */ (window).__mjGame;
    /** @type {string[]} */
    const bad = [];
    /** @type {Map<string, string>} */
    const urls = new Map();
    const note = (/** @type {string} */ kind, /** @type {string} */ value) => {
      const m = /url\(["']?([^"')]+)["']?\)/.exec(value);
      if (m !== null) urls.set(m[1], kind);
    };
    const kinds = { art: 0, panel: 0, symbol: 0, back: 0, words: 0 };
    for (const face of document.querySelectorAll('#mj-board .mj-bf, #mj-board .mj-bfb')) {
      const el = /** @type {HTMLElement} */ (face);
      if (el.offsetWidth === 0) continue;
      if (el.classList.contains('mj-bfb')) {
        kinds.back++;
        const bg = getComputedStyle(el).backgroundImage;
        if (!/card_back\.webp/.test(bg)) bad.push(`裏面の背景が card_back.webp でない: ${bg.slice(0, 60)}`);
        note('裏面', bg);
        continue;
      }
      const key = /** @type {HTMLElement} */ (el.closest('.mj-card')).dataset.mjKey ?? '?';
      const info = game.cardInfo[key];
      const art = getComputedStyle(/** @type {Element} */ (el.querySelector('.mj-bf-art'))).backgroundImage;
      kinds.art++;
      if (!/cards_art(_abyss)?\.webp/.test(art)) bad.push(`key=${key} 絵の背景が cards_art でない: ${art.slice(0, 60)}`);
      note('絵', art);
      const fx = el.querySelector('.mj-bf-fx');
      if (fx !== null) {
        kinds.panel++;
        const bg = getComputedStyle(fx).backgroundImage;
        if (!/cards_panel(_abyss)?\.webp/.test(bg)) bad.push(`key=${key} 効果の面の背景が cards_panel でない: ${bg.slice(0, 60)}`);
        note('効果の面', bg);
      } else if (info.effects.length > 0) {
        bad.push(`key=${key} 効果があるのに効果の面が無い`);
      }
      const sym = el.querySelector('.mj-bf-sym-img');
      if (sym !== null) {
        kinds.symbol++;
        const bg = getComputedStyle(sym).backgroundImage;
        if (!/card_symbols\.webp/.test(bg)) bad.push(`key=${key} 所属のアイコンの背景が card_symbols でない: ${bg.slice(0, 60)}`);
        note('所属のアイコン', bg);
      }
      // 語: cardInfo の boardWords と同じ数・同じ文字（翻訳は同じ英語）が、面の座標に重なる
      const words = [...el.querySelectorAll('.mj-bf-word')];
      const want = (info.boardWords ?? []).length;
      kinds.words += words.length;
      if (words.length !== want) bad.push(`key=${key} 語の層 ${words.length} 個 / boardWords ${want} 個`);
    }
    // 画像として読める（404・空でない）
    for (const [imageUrl, kind] of urls) {
      const img = new Image();
      img.src = imageUrl;
      try {
        await img.decode();
        if (!(img.naturalWidth > 0)) bad.push(`${kind}: ${imageUrl} の寸法が 0`);
      } catch {
        bad.push(`${kind}: ${imageUrl} を画像として読めない`);
      }
    }
    return { bad: bad.slice(0, 6), kinds, urls: [...urls.values()] };
  });
  check(label, '素材の 4 種（絵・効果の面・裏面・所属のアイコン）が読めて、面の背景に当たる・語が boardWords のとおり', r.bad.length === 0 && r.kinds.art > 0 && r.kinds.panel > 0 && r.kinds.symbol > 0 && r.kinds.back > 0, `${r.bad.join(' / ')} ${JSON.stringify(r.kinds)}`);
  check(label, '素材の読み込みに失敗しない（404 なし）', errors.length === 0, errors.join(' / '));
  if (fixture === '4p-abyss-faces') console.log(`${label}: 絵 ${r.kinds.art}・効果の面 ${r.kinds.panel}・所属 ${r.kinds.symbol}・裏面 ${r.kinds.back}・語 ${r.kinds.words}`);
  await context.close();
}

// 選べる印「+」（面の ::after）が、探査力・名声の数字・効果の面・探査コストに重ならない（準備場の中は、幅 90 px 以上なら所属のアイコンの場所、小さい面なら帯の右上で、効果の面の右上の角に重なってよい。幅 55・61・121・184 px）
{
  let seenPrep = 0;
  let seenOther = 0;
  for (const fixture of ['4p-explore', '4p-abyss-select-rig', '4p-prep-late', '4p-abyss-select-gain']) {
    const { page, context } = await openPage(fixture, '1920x1080');
    for (const width of [55, 61, 121, 184]) {
      await page.addStyleTag({ content: `html{--mj-cw:${width}px !important;--mj-cs:${width}px !important}` });
      await page.waitForTimeout(150);
      for (const cls of ['mj-selectable', 'mj-selected']) {
      const mark = cls === 'mj-selectable' ? '+' : '✓';
      const label = `${fixture} 幅${width} ${mark}`;
      const r = await page.evaluate(({ small, kind }) => {
        /** @type {string[]} */
        const bad = [];
        let prep = 0;
        let other = 0;
        const rel = (/** @type {HTMLElement} */ el, /** @type {HTMLElement} */ root) => {
          let x = 0;
          let y = 0;
          /** @type {HTMLElement | null} */
          let cur = el;
          while (cur !== null && cur !== root) {
            x += cur.offsetLeft;
            y += cur.offsetTop;
            cur = /** @type {HTMLElement | null} */ (cur.offsetParent);
          }
          return { x, y, r: x + el.offsetWidth, b: y + el.offsetHeight };
        };
        // 準備場に選べるカードが出る状態が無い fixture でも位置を確かめられるよう、準備場の面に選べる印のクラスを付ける（印の位置は CSS だけで決まる）
        // 「✓」は選んだカードの印（mj-selected。選べる印は外す）。場所・重なりの規則は「+」と同じ
        const had = [...document.querySelectorAll('#mj-board .mj-bf.mj-selectable, #mj-board .mj-bf.mj-selected')];
        for (const face of had) face.classList.remove('mj-selectable', 'mj-selected');
        for (const face of had) face.classList.add(kind);
        for (const face of document.querySelectorAll('#mj-board .mj-prep .mj-bf')) face.classList.add(kind);
        for (const face of document.querySelectorAll(`#mj-board .mj-bf.${kind}`)) {
          const f = /** @type {HTMLElement} */ (face);
          const card = f.closest('.mj-card');
          if (f.offsetWidth === 0 || card === null || card.classList.contains('mj-sideways')) continue;
          const cs = getComputedStyle(f, '::after');
          if (cs.content === 'none' || cs.content === 'normal') continue;
          const expectContent = kind === 'mj-selected' ? 'url' : '"+"';
          if (kind === 'mj-selected' ? !cs.backgroundImage.includes(expectContent) || /\+/.test(cs.content) : cs.content !== expectContent) bad.push(`key=${/** @type {HTMLElement} */ (card).dataset.mjKey} 印の形が違う（${cs.content} / ${cs.backgroundImage.slice(0, 12)}）`);
          const inner = /** @type {HTMLElement} */ (f.querySelector(':scope > .mj-bf-in'));
          const plus = { x: parseFloat(cs.left), y: parseFloat(cs.top), r: parseFloat(cs.left) + parseFloat(cs.width), b: parseFloat(cs.top) + parseFloat(cs.height) };
          const inPrep = card.closest('.mj-prep') !== null;
          if (inPrep) prep++; else other++;
          const hit = (/** @type {{ x: number, y: number, r: number, b: number }} */ a, /** @type {{ x: number, y: number, r: number, b: number }} */ b) => Math.min(a.r, b.r) - Math.max(a.x, b.x) > 1 && Math.min(a.b, b.b) - Math.max(a.y, b.y) > 1;
          for (const sel of ['.mj-bf-pow', '.mj-bf-fame', '.mj-bf-cost', '.mj-bf-fx']) {
            const t = /** @type {HTMLElement | null} */ (inner.querySelector(sel));
            if (t === null || getComputedStyle(t).display === 'none' || t.offsetWidth === 0) continue;
            // 小さい面の準備場の「+」は、帯に空きが無いので、効果の面の右上の角に重なってよい（023 §5.3）
            if (small && inPrep && sel === '.mj-bf-fx') continue;
            if (hit(plus, rel(t, inner))) bad.push(`key=${/** @type {HTMLElement} */ (card).dataset.mjKey} 「+」が ${sel} に重なる（準備場 ${inPrep}）`);
          }
          if (plus.x < -1 || plus.y < -1 || plus.r > f.offsetWidth + 1 || plus.b > f.offsetHeight + 1) bad.push(`key=${/** @type {HTMLElement} */ (card).dataset.mjKey} 「+」が面の外`);
        }
        return { bad: bad.slice(0, 5), prep, other };
      }, { small: width < 89.5, kind: cls });
      seenPrep += r.prep;
      seenOther += r.other;
      check(label, `選べる印「+」・選んだ印「✓」が数字・効果の面・探査コストに重ならない（${mark}）`, r.bad.length === 0, r.bad.join(' / '));
      }
    }
    await context.close();
  }
  check('選べる印', '準備場の中と外の両方で「+」を検査できた', seenPrep > 0 && seenOther > 0, `準備場 ${seenPrep} 個・それ以外 ${seenOther} 個`);
}

// 帰還整備の印・ロックの印が、探査力・名声・探査コストの数字に重ならない（幅 55・121・184 px。ロックは検査が付ける）
{
  let marks = 0;
  for (const fixture of ['4p-abyss-return', '4p-abyss-full', '6p-abyss-full']) {
    const { page, context } = await openPage(fixture, '1920x1080');
    for (const width of [55, 121, 184]) {
      await page.addStyleTag({ content: `html{--mj-cw:${width}px !important;--mj-cs:${width}px !important}` });
      await page.waitForTimeout(150);
      const label = `${fixture} 幅${width}`;
      const r = await page.evaluate(() => {
        /** @type {string[]} */
        const bad = [];
        let n = 0;
        // 準備場の表向きのカードにロックの印を付けて、位置を確かめる（印の位置は CSS だけで決まる）
        for (const card of document.querySelectorAll('#mj-board .mj-card[data-mj-key]')) {
          if (card.querySelector('.mj-bf') !== null && card.closest('.mj-prep') !== null && card.querySelector(':scope > .mj-lock') === null) {
            card.insertAdjacentHTML('beforeend', '<span class="mj-lock" aria-hidden="true"></span>');
          }
        }
        const hit = (/** @type {DOMRect} */ a, /** @type {DOMRect} */ b) => Math.min(a.right, b.right) - Math.max(a.left, b.left) > 1 && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 1;
        for (const mark of document.querySelectorAll('#mj-board .mj-card .mj-return-dock, #mj-board .mj-card > .mj-lock')) {
          const card = /** @type {HTMLElement} */ (mark.closest('.mj-card'));
          if (card.classList.contains('mj-sideways') || card.offsetWidth === 0) continue;
          n++;
          const mr = mark.getBoundingClientRect();
          for (const sel of ['.mj-bf-pow', '.mj-bf-fame', '.mj-bf-cost']) {
            const t = card.querySelector(sel);
            if (t === null || t.getBoundingClientRect().width === 0) continue;
            if (hit(mr, t.getBoundingClientRect())) bad.push(`key=${card.dataset.mjKey} ${mark.className} が ${sel} に重なる`);
          }
        }
        return { bad: bad.slice(0, 5), n };
      });
      marks += r.n;
      check(label, '帰還整備の印・ロックの印が探査力・名声・探査コストに重ならない', r.bad.length === 0, r.bad.join(' / '));
    }
    await context.close();
  }
  check('印', '印を検査できた', marks > 0, `印 ${marks} 個`);
}

// 帰還整備の印（024 §2）: 帰還整備のカードの盤面の面（探査列・準備場・整備場・除外場の一覧）の絵の左下にある。大きさは面の幅で 18 px（PC の面）・14 px（小さい面）・出さない（極小の面）。
// 準備失敗で横向きのカードには出ない。拡大表示（印刷の面）には出ない。帰還整備でないカードには無い。幅は <html> の --mj-cw・--mj-cs を上書きして変える（上の検査と同じ）。
{
  /** @type {Record<string, number>} */
  const seen = { row: 0, prep: 0, dock: 0, voidList: 0, bust: 0 };
  for (const [fixture, size] of /** @type {[string, string][]} */ ([['4p-abyss-dock', '1440x900'], ['4p-abyss-full', '1440x900'], ['4p-abyss-return', '1440x900'], ['4p-void-many', '1440x900']])) {
    const { page, context } = await openPage(fixture, size);
    if (fixture === '4p-void-many') {
      await page.locator('#mj-void-open').click();
      await page.waitForTimeout(200);
    }
    for (const width of [50, 55, 61, 80, 89, 92, 100, 121, 184]) {
      await page.addStyleTag({ content: `html{--mj-cw:${width}px !important;--mj-cs:${width}px !important;--mj-cv:${width}px !important;--mj-dock-w:${width}px !important;--mj-dock-ws:${width}px !important}` });
      await page.waitForTimeout(150);
      const label = `${fixture} 面の幅 ${width}`;
      const r = await page.evaluate((cfg) => {
        const game = /** @type {any} */ (window).__mjGame;
        /** @type {string[]} */
        const bad = [];
        /** @type {Record<string, number>} */
        const seenHere = { row: 0, prep: 0, dock: 0, voidList: 0, bust: 0 };
        let n = 0;
        for (const card of document.querySelectorAll('.mj-card[data-mj-key]')) {
          const face = /** @type {HTMLElement | null} */ (card.querySelector('.mj-bf'));
          if (face === null || face.offsetWidth === 0 || card.closest('#mj-zoom') !== null) continue;
          const info = game.cardInfo[card.getAttribute('data-mj-key') ?? ''];
          const marks = card.querySelectorAll('.mj-return-dock');
          const key = card.getAttribute('data-mj-key');
          if (info?.returnDock !== true) {
            if (marks.length > 0) bad.push(`key=${key} 帰還整備でないのに印がある`);
            continue;
          }
          const mark = /** @type {HTMLElement | undefined} */ (marks[0]);
          if (marks.length !== 1 || mark === undefined) {
            bad.push(`key=${key} 印が ${marks.length} 個`);
            continue;
          }
          const inDock = card.classList.contains('mj-in-dock');
          const bust = card.classList.contains('mj-sideways') && !inDock;
          const place = card.closest('.mj-prep') !== null ? 'prep' : inDock ? 'dock' : card.closest('.mj-void-list') !== null ? 'voidList' : card.closest('.mj-slot') !== null ? 'row' : 'other';
          if (bust) seenHere.bust++;
          else seenHere[place] = (seenHere[place] ?? 0) + 1;
          const cs = getComputedStyle(mark);
          const w = face.offsetWidth;
          if (bust) {
            if (cs.display !== 'none') bad.push(`key=${key} 準備失敗（横向き）なのに印が出ている`);
            continue;
          }
          n++;
          if (w < cfg.tiny) {
            if (cs.display !== 'none') bad.push(`key=${key} 幅 ${w}: 極小の面なのに印が出ている`);
            continue;
          }
          if (cs.display === 'none') {
            bad.push(`key=${key} 幅 ${w}: 印が出ていない`);
            continue;
          }
          const want = w < cfg.small ? 14 : 18;
          // 面（.mj-bf-in）の中での位置と大きさ（offset 系は、整備場の横向きの回転の影響を受けない）
          const rel = (/** @type {HTMLElement} */ el) => {
            let x = 0;
            let y = 0;
            /** @type {HTMLElement | null} */
            let cur = el;
            while (cur !== null && !cur.classList.contains('mj-bf-in')) {
              x += cur.offsetLeft;
              y += cur.offsetTop;
              cur = /** @type {HTMLElement | null} */ (cur.offsetParent);
            }
            return { x, y, r: x + el.offsetWidth, b: y + el.offsetHeight, w: el.offsetWidth };
          };
          if (Math.abs(mark.offsetWidth - want) > 0.6 || Math.abs(mark.offsetHeight - want) > 0.6) bad.push(`key=${key} 幅 ${w}: 印の大きさ ${mark.offsetWidth}×${mark.offsetHeight}（期待 ${want}）`);
          if (cs.pointerEvents !== 'none' || mark.getAttribute('aria-label') !== 'Return Dock') bad.push(`key=${key} pointer-events / aria-label`);
          // 絵の左下: 絵の下端（面の高さの 267/480）の少し上。幅 81 px 以上は左の余白が探査コストの八角形と同じ
          const m = rel(mark);
          const artBottom = (267 / 480) * face.offsetHeight;
          if (m.b > artBottom + 0.5 || m.b < artBottom - 12) bad.push(`key=${key} 幅 ${w}: 絵の下端の近くにない（下端 ${m.b.toFixed(1)} / 絵 ${artBottom.toFixed(1)}）`);
          const costEl = /** @type {HTMLElement | null} */ (face.querySelector('.mj-bf-cost'));
          if (w >= 81) {
            const costLeft = costEl === null ? 7 * w / 400 : rel(costEl).x;
            if (Math.abs(m.x - costLeft) > 1) bad.push(`key=${key} 幅 ${w}: 左の余白 ${m.x.toFixed(1)}（八角形 ${costLeft.toFixed(1)}）`);
          } else if (m.x > w * 0.5 || m.x < 0) {
            bad.push(`key=${key} 幅 ${w}: 左の位置 ${m.x.toFixed(1)}`);
          }
          // 所属・探査コストの八角形・探査力・名声に重ならない
          for (const sel of ['.mj-bf-cost', '.mj-bf-sym', '.mj-bf-pow', '.mj-bf-fame']) {
            const t = /** @type {HTMLElement | null} */ (face.querySelector(sel));
            if (t === null || t.offsetWidth === 0) continue;
            const b = rel(t);
            if (Math.min(m.r, b.r) - Math.max(m.x, b.x) > 1 && Math.min(m.b, b.b) - Math.max(m.y, b.y) > 1) bad.push(`key=${key} 幅 ${w}: 印が ${sel} に重なる`);
          }
        }
        return { bad: bad.slice(0, 5), n, seenHere };
      }, { small: SMALL_BELOW, tiny: TINY_BELOW });
      for (const [k, v] of Object.entries(r.seenHere)) seen[k] = (seen[k] ?? 0) + v;
      check(label, '帰還整備の印: 絵の左下・大きさ（18 / 14 / なし）・準備失敗には無い・重ならない', r.bad.length === 0, r.bad.join(' / '));
    }
    await context.close();
  }
  check('帰還整備の印', '探査列・準備場・整備場・除外場の一覧・準備失敗の横向きのカードを検査できた', seen.row > 0 && seen.prep > 0 && seen.dock > 0 && seen.voidList > 0 && seen.bust > 0, JSON.stringify(seen));
  // 拡大表示（印刷の面）には出ない
  const { page, context } = await openPage('4p-abyss-dock', '1440x900');
  const target = page.locator('.mj-slot .mj-card[data-mj-key="1043"]').first();
  await target.hover();
  await page.waitForTimeout(700);
  const zoom = await page.evaluate(() => ({ open: document.getElementById('mj-zoom')?.hidden === false, marks: document.querySelectorAll('#mj-zoom .mj-return-dock').length }));
  check('4p-abyss-dock 1440x900', '帰還整備のカードの拡大表示（印刷の面）に印は出ない', zoom.open && zoom.marks === 0, JSON.stringify(zoom));
  await context.close();
  // 選択パネル（M02 など）の面にも出る
  const panel = await openPage('4p-abyss-select-deck', '1440x900');
  const inPanel = await panel.page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    const cards = [...document.querySelectorAll('#mj-choice .mj-card[data-mj-key]')];
    const wanted = cards.filter((c) => game.cardInfo[/** @type {HTMLElement} */ (c).dataset.mjKey ?? '']?.returnDock === true);
    return { wanted: wanted.length, marked: wanted.filter((c) => c.querySelectorAll('.mj-return-dock').length === 1 && getComputedStyle(/** @type {Element} */ (c.querySelector('.mj-return-dock'))).display !== 'none').length };
  });
  check('4p-abyss-select-deck 1440x900', '選択パネルの帰還整備のカードの面にも印がある', inPanel.wanted > 0 && inPanel.marked === inPanel.wanted, JSON.stringify(inPanel));
  await panel.context.close();
}

// 縦横比 1:1.2 が、盤面の全部の置き場に当たる（カード・空きスロット・裏面・山札・横向き・付加カード・獲得カード・整備場・除外場）。拡大表示だけ 400×559。準備場の送りは 0.45
for (const [fixture, size] of /** @type {[string, string][]} */ ([['4p-prep-late', '1920x1080'], ['4p-abyss-full', '1440x900'], ['4p-end', '1920x1080'], ['4p-void', '1366x768'], ['4p-explore', '390x844'], ['6p-abyss-full', '1024x768']])) {
  const { page, context } = await openPage(fixture, size);
  const label = `${fixture} ${size}`;
  const r = await page.evaluate(() => {
    /** @type {string[]} */
    const bad = [];
    let boxes = 0;
    // 回転（横向き）・移動中は見た目の箱が変わるので、レイアウト上の箱（offset）で測る。整数に丸まるので、幅 100 px 以上で 1 % まで
    const ratio = (/** @type {Element} */ el) => {
      const e = /** @type {HTMLElement} */ (el);
      return e.offsetWidth > 0 ? e.offsetHeight / e.offsetWidth : 0;
    };
    for (const el of document.querySelectorAll('#mj-board .mj-card, #mj-board .mj-slot:not(:has(.mj-card)), #mj-board .mj-pile, #mj-board .mj-pile-wrap, #mj-board .mj-deck-wrap, #mj-board .mj-facedown-wrap, #mj-board .mj-void-top, #mj-board .mj-bf, #mj-board .mj-bfb')) {
      const e = /** @type {HTMLElement} */ (el);
      if (e.offsetWidth < 20 || getComputedStyle(e).display === 'none') continue;
      // 山の要素（.mj-pile）は、カードの枚数で高さがわずかに変わることがあるので対象にしない
      if (e.classList.contains('mj-pile')) continue;
      const tol = Math.max(0.03, 1.5 / e.offsetWidth);
      boxes++;
      if (Math.abs(ratio(e) - 1.2) > tol) bad.push(`${e.className.slice(0, 40)} ${e.offsetWidth}×${e.offsetHeight}`);
    }
    return { bad: bad.slice(0, 6), boxes };
  });
  check(label, '盤面の置き場の縦横比が 1:1.2', r.boxes > 0 && r.bad.length === 0, `${r.bad.join(' / ')}（検査 ${r.boxes} 個）`);
  if (fixture === '4p-prep-late') {
    const step = await page.evaluate(() => {
      /** @type {string[]} */
      const bad = [];
      let stacks = 0;
      for (const prep of document.querySelectorAll('#mj-board .mj-prep')) {
        const cards = [...prep.querySelectorAll(':scope > .mj-card:not(.mj-attached)')].filter((c) => (c.getBoundingClientRect().height > 0));
        for (let i = 1; i < cards.length; i++) {
          const a = cards[i - 1].getBoundingClientRect();
          const b = cards[i].getBoundingClientRect();
          const want = 0.45 * (cards[i].classList.contains('mj-sideways') || cards[i - 1].classList.contains('mj-sideways') ? 1 : a.height / 1);
          stacks++;
          if (Math.abs(b.top - a.top - want) > 2 && !cards[i].classList.contains('mj-sideways') && !cards[i - 1].classList.contains('mj-sideways')) bad.push(`${Math.round(b.top - a.top)} px（期待 ${want.toFixed(1)}）`);
        }
      }
      return { bad: bad.slice(0, 5), stacks };
    });
    check(label, '準備場の送りがカードの高さの 0.45', step.stacks > 0 && step.bad.length === 0, `${step.bad.join(' / ')}（検査 ${step.stacks} 組）`);
  }
  await context.close();
}

// 負の値・3 桁の値（効果で探査力・名声が大きく変わる場合）でも、数字が枠に収まり 11 px 以上
{
  const { page, context } = await openPage('4p-prep-long', '1920x1080');
  for (const width of [55, 100, 121, 184]) {
    await page.addStyleTag({ content: `html{--mj-cw:${width}px !important;--mj-cs:${width}px !important}` });
    for (const [powerValue, fameValue] of [[-3, -12], [0, 0], [-1, 13], [12, -2]]) {
      await page.evaluate(({ power, fame }) => {
        const game = /** @type {any} */ (window).__mjGame;
        for (const [pid, area] of Object.entries(game.areas)) {
          const stock = /** @type {any} */ (area).prep;
          if (stock === undefined) continue;
          for (const card of stock.getCards()) game.rigValues.set(Number(card.id), { power, fame });
          game.refreshFaceNumbers(Number(pid));
        }
      }, { power: powerValue, fame: fameValue });
      await page.waitForTimeout(100);
      const label = `4p-prep-long 幅${width} 探査力 ${powerValue}・名声 ${fameValue}`;
      const r = await page.evaluate(faceReport, { small: SMALL_BELOW, tiny: TINY_BELOW, minPx: MIN_PX, minContrast: MIN_CONTRAST, lang: 'en' });
      const bad = r.bad.filter(([item]) => ['数字は 11 px 以上', '数字が枠に収まる', '所属・探査力・名声が重ならない', '情報の帯の中に収まる'].includes(item));
      check(label, '負の値・3 桁の値でも数字が枠に収まる', r.stat.faces > 0 && bad.length === 0, bad.map((b) => b.join(' ')).slice(0, 3).join(' / '));
      const shown = await page.evaluate(() => [...document.querySelectorAll('.mj-prep .mj-bf-pow')].map((e) => e.textContent).filter(Boolean).slice(0, 1));
      check(label, '更新した値がそのまま出る', shown[0] === String(powerValue), `出ている値 ${shown[0]} 期待 ${powerValue}`);
    }
  }
  await context.close();
}

// 準備場を離れたカードの数字は、rigValues に前の値が残っていても印字の値になり、「変わった」印も残さない（I-82）。
// 効果で変わった値を持つカードを整備場へ動かして（cardDocked）確かめる
{
  const { page, context } = await openPage('4p-abyss-full', '1920x1080');
  await page.addStyleTag({ content: 'html{--mj-cw:121px !important;--mj-cs:121px !important}' });
  await page.waitForTimeout(150);
  const r = await page.evaluate(async () => {
    const game = /** @type {any} */ (window).__mjGame;
    for (const [pidText, area] of Object.entries(game.areas)) {
      const pid = Number(pidText);
      const card = /** @type {any} */ (area).prep.getCards().find((/** @type {any} */ c) => c.sideways !== true && (c.attachedTo === undefined || c.attachedTo === null) && typeof game.cardInfo[c.cardNo]?.power === 'number');
      if (card === undefined) continue;
      const info = game.cardInfo[card.cardNo];
      // 準備場での値を、印字と違う値（準備失敗の 0 のような値・効果で増えた値）にする
      game.rigValues.set(Number(card.id), { power: info.power + 7, fame: info.fame + 5 });
      game.refreshFaceNumbers(pid);
      const before = /** @type {any} */ (area).prep.getCardElement(card).querySelector('.mj-bf-pow')?.dataset.mjChanged;
      await game.notif_cardDocked({ player_id: pid, from: 'prep', sideways: false, cards: [{ id: card.id, cardNo: card.cardNo, art: card.art }] });
      const found = game.locate(Number(card.id));
      const el = found?.stock.getCardElement(found.card);
      const pow = el?.querySelector('.mj-bf-pow');
      const fame = el?.querySelector('.mj-bf-fame');
      return {
        inDock: found?.stock === /** @type {any} */ (area).dock,
        before: before !== undefined,
        pow: pow?.textContent, fame: fame?.textContent,
        wantPow: String(info.power), wantFame: String(info.fame),
        powMark: pow?.dataset.mjChanged !== undefined, fameMark: fame?.dataset.mjChanged !== undefined,
      };
    }
    return null;
  });
  check('4p-abyss-full', '整備場へ動かす検査ができる', r !== null && r.inDock, JSON.stringify(r));
  if (r !== null) {
    check('4p-abyss-full', '準備場で値が変わっていたカードに「変わった」印が付く（検査の前提）', r.before, JSON.stringify(r));
    check('4p-abyss-full', '整備したカードの数字が印字の値で、変わった印が残らない', r.pow === r.wantPow && r.fame === r.wantFame && !r.powMark && !r.fameMark, JSON.stringify(r));
  }
  await context.close();
}

await browser.close();
server.close();
console.log('合格した項目（数）:');
for (const [item, n] of passed) console.log(`  ${item}: ${n}`);
if (failures.length > 0) {
  console.error(`\n失敗した項目: ${failures.length} 件`);
  // 同じ項目・同じ条件（key を除いたラベル）の失敗は、最初の 1 件だけ出す
  const seen = new Set();
  for (const f of failures) {
    const group = `${f.item}|${f.label}`;
    if (seen.has(group)) continue;
    seen.add(group);
    if (seen.size <= 80) console.error(`  [${f.item}] ${f.label}: ${f.message}`);
  }
  process.exit(1);
}
