// カード面の文字の層・拡大表示の下の欄を、全カード（STANDARD 58 種と、ABYSS の 56 種。022 §3-6）× 言語（英語・擬似言語・日本語）で機械的に確かめる（019 §10.2）。実行: npm run preview:check（check-zoom.mjs の後に走る）
// Chrome の場所は環境変数 CHROME_PATH。CI には入れない。引数: --shots（拡大表示を scripts/preview/out/check/ に保存）
import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const saveShots = process.argv.includes('--shots');
const WIDTHS = [100, 150, 223, 268, 360];
/** 拡大表示を開く画面（高さで画像の幅が約 360・300・250 になる） */
const VIEWPORTS = ['1280x800', '1280x560', '1280x480'];
/** 019 §4.5・§6.1 の値（Game.js の定数とは別に、検査側で持つ） */
const MIN = { name: 10, fx: 10, flavor: 9, aff: 9, word: 9 };
const BASE = { name: 48.69, fx: 33.87, flavor: 25.4, aff: 25.2 };
const STEPS = { name: [1, 0.88, 0.78, 0.7], fx: [1, 0.92, 0.84, 0.76], flavor: [1, 0.88, 0.78], aff: [1, 0.85, 0.7] };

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

/** ページ側: 全カード × 絵柄を列挙し、検査する。失敗は [項目, 内容] の配列で返す */
async function pageChecks(/** @type {import('playwright-core').Page} */ page, /** @type {{ widths: number[], min: any, base: any, steps: any, only: 'standard' | 'abyss' }} */ cfg) {
  return page.evaluate((c) => {
    const game = /** @type {any} */ (window).__mjGame;
    /** @type {[string, string][]} */
    const bad = [];
    /** @type {Record<string, number>} */
    const stat = { cards: 0, fx: 0, fxShrunk: 0, shrunk: 0, clipped: 0, omittedChecks: 0, layers: 0 };
    /** @type {string[]} */
    const clippedList = [];
    const cases = [];
    // STANDARD の cardInfo は set を持たない（ABYSS を使うゲームの cardInfo だけが持つ。CardInfoView）
    const wanted = (/** @type {any} */ info) => (info.set === 'abyss') === (c.only === 'abyss');
    for (const info of Object.values(game.cardInfo).filter(wanted)) {
      const arts = Array.isArray(info.flavor) ? info.flavor.map((_, i) => i + 1) : [1];
      for (const art of arts) cases.push({ info, art });
    }
    const norm = (/** @type {string} */ t) => t.replace(/\s+/g, ' ').trim();
    const scratch = (/** @type {number} */ w) => {
      const el = document.createElement('div');
      el.className = 'mj-face';
      el.style.cssText = `position:absolute;left:0;top:0;width:${w}px;height:${w * 1056 / 756}px;overflow:hidden`;
      document.body.appendChild(el);
      return el;
    };
    for (const { info, art } of cases) {
      stat.cards++;
      const label = `${info.printedId} ${info.name} 絵柄${art}`;
      const fit = game.fitFaceText(info, art);
      for (const [k, v] of Object.entries(fit)) {
        const kind = k.startsWith('fx') ? 'fx' : k;
        if (!c.steps[kind].includes(v.f)) bad.push(['縮め方の範囲', `${label} ${k} f=${v.f}`]);
        if (kind === 'fx') {
          stat.fx++;
          if (v.f < 1) stat.fxShrunk++;
        }
        stat.layers++;
        if (v.f < 1) stat.shrunk++;
        if (v.clipped) {
          stat.clipped++;
          clippedList.push(`${label} ${k}`);
        }
      }
      // 規則どおりに省かれる（面の幅ごと）
      for (const w of c.widths) {
        const el = scratch(w);
        const r = game.renderFaceText(el, info, art, w);
        const s = w / 756;
        const expectLayers = (/** @type {string} */ k) => {
          const kind = k.startsWith('fx') ? 'fx' : k.startsWith('word') ? 'word' : k;
          const f = fit[k]?.f ?? 1;
          const size = kind === 'word' ? info.words[Number(k.slice(4)) - 1].size : c.base[kind];
          return size * f * s >= c.min[kind] - 1e-6;
        };
        const all = ['name', ...info.effects.slice(0, 2).map((_, i) => `fx${i + 1}`), ...(info.flavor === null || info.flavor === '' ? [] : ['flavor']),
          ...(info.symbols.length === 1 ? ['aff'] : []), ...info.words.map((_, i) => `word${i + 1}`)];
        const want = all.filter(expectLayers);
        if (JSON.stringify(want) !== JSON.stringify(r.layers)) bad.push(['規則どおりに省かれる', `${label} 幅${w}: 期待 [${want}] 実際 [${r.layers}]`]);
        stat.omittedChecks++;
        if (w <= 120 && el.querySelector('.mj-ftl') !== null) bad.push(['拡大表示の規則では 120 px 以下の面に層が無い', `${label} 幅${w}`]);
        el.remove();
      }
      // 盤面のカード（board = true）には、下限の規則を当てはめず、全部の層を作る（019 §6.1b。拡大表示の層の省き方は上の検査）
      const bel = scratch(120);
      const br = game.renderFaceText(bel, info, art, 120, true);
      const boardWant = ['name', ...info.effects.slice(0, 2).map((_, i) => `fx${i + 1}`), ...(info.flavor === null || info.flavor === '' ? [] : ['flavor']),
        ...(info.symbols.length === 1 ? ['aff'] : []), ...info.words.map((_, i) => `word${i + 1}`)];
      if (bel.querySelector('.mj-ftl') === null || JSON.stringify(boardWant) !== JSON.stringify(br.layers)) {
        bad.push(['盤面のカードに全部の層がある', `${label}: 期待 [${boardWant}] 実際 [${br.layers}]`]);
      }
      bel.remove();
      // 設計寸法（s = 1）で、層が指定の領域に収まり、2 つの効果段が重ならない
      const el = scratch(756);
      game.renderFaceText(el, info, art, 756);
      const box = (/** @type {Element} */ e) => {
        const a = e.getBoundingClientRect();
        const o = el.getBoundingClientRect();
        return { x: a.left - o.left, y: a.top - o.top, r: a.right - o.left, b: a.bottom - o.top };
      };
      const region = { name: [225.6, 35.4, 432, 58.8], fx1: [360, 654.6, 343.2, 136.5], fx2: [360, 824.7, 343.2, 136.5], flavor: [39.6, 989.4, 513.6, 37.8] };
      for (const [k, [x, y, w, h]] of Object.entries(region)) {
        const layer = el.querySelector(`.mj-ft-${k}`);
        if (layer === null) continue;
        const inner = /** @type {Element} */ (layer.firstElementChild);
        const b = box(k.startsWith('fx') ? inner : layer);
        if (b.x < x - 1 || b.y < y - 1 || b.r > x + w + 1 || b.b > y + h + 1) bad.push(['文字が領域に収まる', `${label} ${k} 箱 ${JSON.stringify(b)}`]);
      }
      const p1 = el.querySelector('.mj-ft-fx1 > p');
      const p2 = el.querySelector('.mj-ft-fx2 > p');
      if (p1 !== null && p2 !== null && box(p1).b > box(p2).y) bad.push(['2 つの効果段が重ならない', label]);
      for (const t of el.querySelectorAll('.mj-ft-fx1, .mj-ft-fx2')) {
        const m = norm(t.textContent ?? '').match(/\[\w+\]/);
        if (m !== null) bad.push(['未登録のトークン', `${label} ${m[0]}`]);
      }
      // 文中のトークン（[Power] など）が、文中アイコンに差し替わる（設計寸法では層は省かれない）
      info.effects.slice(0, 2).forEach((/** @type {{ text: string }} */ e, /** @type {number} */ i) => {
        const tokens = e.text.match(/\[\w+\]/g) ?? [];
        const icons = el.querySelectorAll(`.mj-ft-fx${i + 1} .mj-ti`).length;
        if (icons !== tokens.length) bad.push(['トークンが文中アイコンになる', `${label} fx${i + 1}: トークン ${tokens.length} 個、アイコン ${icons} 個`]);
      });
      el.remove();
    }
    return { bad, stat, clippedList };
  }, cfg);
}

/** ページ側: 実際の拡大表示を開いて、全文が出ること・二重に出さないことを検査する */
async function zoomChecks(/** @type {import('playwright-core').Page} */ page, /** @type {'standard' | 'abyss'} */ only) {
  return page.evaluate(async (which) => {
    const game = /** @type {any} */ (window).__mjGame;
    /** @type {[string, string][]} */
    const bad = [];
    const widths = new Set();
    const normalize = (/** @type {Element} */ el) => {
      const copy = /** @type {Element} */ (el.cloneNode(true));
      for (const icon of copy.querySelectorAll('.mj-ti')) icon.replaceWith(`[${icon.getAttribute('data-mj-token')}]`);
      return (copy.textContent ?? '').replace(/\s+/g, ' ').trim();
    };
    const norm = (/** @type {string} */ t) => t.replace(/\s+/g, ' ').trim();
    const zoom = /** @type {HTMLElement} */ (document.getElementById('mj-zoom'));
    for (const info of Object.values(game.cardInfo).filter((/** @type {any} */ i) => (i.set === 'abyss') === (which === 'abyss'))) {
      const arts = Array.isArray(info.flavor) ? info.flavor.map((_, i) => i + 1) : [1];
      for (const art of arts) {
        const label = `${info.printedId} ${info.name} 絵柄${art}`;
        document.getElementById('pv-chk-card')?.remove();
        const card = document.createElement('div');
        card.id = 'pv-chk-card';
        card.className = 'mj-card';
        card.dataset.mjKey = String(info.cardNo);
        card.dataset.mjFace = String(info.face + art - 1);
        card.style.cssText = 'position:fixed;left:0;top:0;width:10px;height:14px;opacity:0;pointer-events:none';
        document.body.appendChild(card);
        game.lastPointerType = 'touch';
        game.showZoom(card);
        widths.add(Math.round(zoom.getBoundingClientRect().width / 10) * 10);
        const img = /** @type {HTMLElement} */ (document.getElementById('mj-zoom-img'));
        const text = /** @type {HTMLElement} */ (document.getElementById('mj-zoom-text'));
        const lower = normalize(text);
        const clipped = (img.dataset.mjClipped ?? '').split(' ').filter(Boolean);
        const layers = (img.dataset.mjLayers ?? '').split(' ').filter(Boolean);
        /** @type {[string, string, Element | null][]} */
        const parts = [['name', String(info.name), img.querySelector('.mj-ft-name')]];
        info.effects.forEach((/** @type {{ text: string }} */ e, /** @type {number} */ i) => parts.push([`fx${i + 1}`, e.text, img.querySelector(`.mj-ft-fx${i + 1}`)]));
        const flavor = Array.isArray(info.flavor) ? info.flavor[art - 1] : info.flavor;
        if (flavor) parts.push(['flavor', flavor, img.querySelector('.mj-ft-flavor')]);
        for (const [key, full, layerEl] of parts) {
          const inLayer = layers.includes(key) && layerEl !== null;
          const layerText = inLayer ? normalize(layerEl) : '';
          const isClipped = clipped.includes(key);
          const inLower = lower.includes(norm(full));
          // 全文: 切れていない層に全文があるか、下の欄に全文がある
          if (!((inLayer && !isClipped && layerText === norm(full)) || inLower)) bad.push(['全文が拡大表示で出る', `${label} ${key}: 「${full}」`]);
          // 二重に出さない
          if (inLayer && !isClipped && inLower) bad.push(['二重に出さない', `${label} ${key} が層と下の欄の両方にある`]);
        }
        if (info.effects.length > 0 && text.querySelectorAll('.mj-tip-legend').length !== info.effects.length) bad.push(['凡例の行が常に出る', label]);
        if (which === 'abyss') {
          // 凡例の行（022 §3-5）: 整備中の効果は「Docked のアイコン + 中の発動条件のアイコン」、帰還整備の印は文字で出る
          const rows = [...text.querySelectorAll(':scope > .mj-tip-legend')];
          info.effects.forEach((/** @type {{ trigger: string, dockedInner: string | null }} */ e, /** @type {number} */ i) => {
            const row = rows[i];
            if (row === undefined) return;
            const icons = [...row.querySelectorAll('.mj-ti')].map((x) => x.getAttribute('data-mj-token'));
            const iconOf = { draw: 'OnDraw', 'power-change': 'PowerChange', 'fame-change': 'FameChange', gain: 'OnGain', exploring: 'Exploring', 'explore-start': 'ExploreStart', return: 'OnReturn', banish: 'OnBanish', dock: 'OnDock' };
            const want = e.trigger === 'maintaining' ? ['Docked', ...(e.dockedInner === null || iconOf[e.dockedInner] === undefined ? [] : [iconOf[e.dockedInner]])] : (iconOf[e.trigger] === undefined ? [] : [iconOf[e.trigger]]);
            if (JSON.stringify(icons) !== JSON.stringify(want)) bad.push(['凡例のアイコン', `${label} 効果${i + 1}: 期待 [${want}] 実際 [${icons}]`]);
            const t = norm(row.textContent ?? '');
            if (e.trigger === 'maintaining' && !/^D/.test(t)) bad.push(['凡例の整備中の名前', `${label} 効果${i + 1}: 「${t}」`]);
            if (!new RegExp(`${e.priority}$`).test(t)) bad.push(['凡例の優先度', `${label} 効果${i + 1}: 「${t}」`]);
          });
          const mark = text.querySelector('.mj-tip-state-icon .mj-ti-return-dock');
          if ((mark !== null) !== (info.returnDock === true)) bad.push(['帰還整備の印の文字', `${label}: returnDock=${info.returnDock} 印の行=${mark !== null}`]);
          if (text.querySelectorAll('.mj-ti-return-dock').length > 1) bad.push(['帰還整備の印の文字', `${label}: 二重に出ている`]);
        }
        if (zoom.getAttribute('role') !== 'dialog' || zoom.getAttribute('aria-label') !== info.name) bad.push(['拡大表示の role・aria-label', label]);
        if (/Priority/.test(lower) && /(^| )Cost \d|Fame \d/.test(lower)) bad.push(['名前・数字の行を出さない', label]);
        if (getComputedStyle(img.querySelector('.mj-ftl') ?? img).pointerEvents !== 'none' && img.querySelector('.mj-ftl') !== null) bad.push(['層が pointer-events: none', label]);
        game.hideZoom();
      }
    }
    return { bad, widths: [...widths] };
  }, only);
}

for (const lang of ['en', 'pseudo', 'ja']) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, hasTouch: false, deviceScaleFactor: 1 });
  const page = await context.newPage();
  /** @type {string[]} */
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  for (const [fixture, only] of /** @type {const} */ ([['4p-explore', 'standard'], ['4p-abyss-faces', 'abyss']])) {
    const label = only === 'abyss' ? `lang=${lang} ABYSS` : `lang=${lang}`;
    const open = async (/** @type {string} */ size, /** @type {string} */ name) => {
      const [w, h] = size.split('x').map(Number);
      await page.setViewportSize({ width: w, height: h });
      await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture: name, touch: '0', ...(lang !== 'en' ? { lang } : {}) })}`);
      await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
      const err = await page.evaluate(() => document.documentElement.dataset.error);
      if (err !== undefined) throw new Error(`${label} ${size}: ${err}`);
      await page.waitForLoadState('networkidle').catch(() => {});
      await page.evaluate(() => document.fonts.ready);
    };

    await open('1280x800', fixture);
    const fontsLoaded = await page.evaluate(() => document.fonts.check('500 16px "barlow semi condensed"') && document.fonts.check('bold 16px "barlow semi condensed"'));
    check(label, '書体（barlow semi condensed）が読み込まれる', fontsLoaded, 'document.fonts.check が偽');
    const { bad, stat, clippedList } = await pageChecks(page, { widths: WIDTHS, min: MIN, base: BASE, steps: STEPS, only });
    for (const [item, message] of bad) {
      // 擬似言語では「枠に収まる」は求めず、省かれても全文が下の欄に出ることを見る（zoomChecks）。ここでの失敗は構造の失敗だけ
      check(label, item, false, message);
    }
    for (const item of ['縮め方の範囲', '規則どおりに省かれる', '文字が領域に収まる', '2 つの効果段が重ならない', '未登録のトークン', 'トークンが文中アイコンになる', '拡大表示の規則では 120 px 以下の面に層が無い', '盤面のカードに全部の層がある']) {
      if (!bad.some(([i]) => i === item)) check(label, item, true, '');
    }
    console.log(`${label}: 検査したカード × 絵柄 ${stat.cards}、層 ${stat.layers} のうち縮めた ${stat.shrunk}、切れた ${stat.clipped}（効果文の層 ${stat.fx} のうち縮めた ${stat.fxShrunk}）`);
    if (lang === 'ja') {
      // 日本語は「切れた層 0」を求めない（019 の受け入れ条件は「枠に収まる、または省かれて下の欄に全文が出る」）。切れたカード × 層は将来、訳を短くする材料
      console.log(`${label}: 切れたカード × 層 ${clippedList.length} 件${clippedList.length > 0 ? `\n${clippedList.map((l) => `    ${l}`).join('\n')}` : ''}`);
      // 検査の結果は、実際に使われた代わりの書体で変わる（macOS と CI の Linux で違う）。書体の確認は STANDARD の画面で 1 度だけ
      if (only === 'standard') {
        const cdp = await page.context().newCDPSession(page);
        await cdp.send('DOM.enable');
        await cdp.send('CSS.enable');
        const probe = await page.evaluate(() => {
          const el = document.createElement('div');
          el.className = 'mj-face';
          el.style.cssText = 'position:absolute;left:0;top:0;width:756px;height:1056px';
          el.innerHTML = '<div class="mj-ft mj-ft-fx1" id="pv-ja-probe"><p><span id="pv-ja-a">あ</span><span id="pv-ja-k">国</span><span id="pv-ja-l">A</span></p></div>';
          document.body.appendChild(el);
          const w = (/** @type {string} */ id) => /** @type {HTMLElement} */ (document.getElementById(id)).getBoundingClientRect().width;
          const size = parseFloat(getComputedStyle(/** @type {HTMLElement} */ (document.getElementById('pv-ja-a'))).fontSize);
          return { size, a: w('pv-ja-a'), k: w('pv-ja-k'), l: w('pv-ja-l') };
        });
        const doc = await cdp.send('DOM.getDocument', { depth: -1 });
        const node = await cdp.send('DOM.querySelector', { nodeId: doc.root.nodeId, selector: '#pv-ja-k' });
        const fonts = (await cdp.send('CSS.getPlatformFontsForNode', { nodeId: node.nodeId })).fonts.map((f) => f.familyName);
        await page.evaluate(() => document.getElementById('pv-ja-probe')?.parentElement?.remove());
        console.log(`${label}: 実際に使われた書体（「国」）: ${fonts.join(', ') || '不明'}、字の幅（font-size ${probe.size}px 中）あ ${probe.a.toFixed(1)} / 国 ${probe.k.toFixed(1)} / A ${probe.l.toFixed(1)}。日本語の結果は書体（環境）に依る`);
        check(label, '日本語の字が実在する書体で描かれる（豆腐でない）', fonts.length > 0 && probe.k >= probe.size * 0.9, `${fonts.join(', ')} 国の幅 ${probe.k}`);
      }
      check(label, '日本語の文が CSV から入る（未訳が少ない）', await page.evaluate((which) => {
        const g = /** @type {any} */ (window).__mjGame;
        const all = Object.values(g.cardInfo).filter((/** @type {any} */ i) => (i.set === 'abyss') === (which === 'abyss'));
        return all.filter((/** @type {any} */ i) => /[ぁ-んァ-ヶ一-龠]/.test(i.name)).length >= all.length * 0.9;
      }, only), '和文の名前が 9 割に満たない');
    } else if (lang === 'en') {
      check(label, '英語は切れない（枠に収まる）', stat.clipped === 0, `${stat.clipped} 個の層が最小の段階でも収まりません`);
      check(label, '英語の効果文は縮めないものが多数', stat.fxShrunk <= stat.fx * 0.2, `縮めた ${stat.fxShrunk} / ${stat.fx}`);
    } else if (lang === 'pseudo') {
      check(label, '擬似言語では縮める段階が働く', stat.fxShrunk > 0 || stat.clipped > 0, '縮めも切りもしていません（擬似言語が効いていない）');
    }

    const seen = new Set();
    for (const size of VIEWPORTS) {
      await open(size, fixture);
      const { bad: zbad, widths } = await zoomChecks(page, only);
      widths.forEach((w) => seen.add(w));
      for (const [item, message] of zbad) check(`${label} ${size}`, item, false, message);
      for (const item of ['全文が拡大表示で出る', '二重に出さない', '凡例の行が常に出る']) if (!zbad.some(([i]) => i === item)) check(`${label} ${size}`, item, true, '');
      if (saveShots && size === '1280x480' && only === 'standard') {
        await page.evaluate(() => {
          const game = /** @type {any} */ (window).__mjGame;
          const info = game.cardInfo[8];
          const card = document.createElement('div');
          card.className = 'mj-card';
          card.dataset.mjKey = '8';
          card.dataset.mjFace = String(info.face);
          card.style.cssText = 'position:fixed;left:0;top:0;width:10px;height:14px;opacity:0';
          document.body.appendChild(card);
          game.showZoom(card);
        });
        await page.locator('#mj-zoom').screenshot({ path: path.join(shotDir, `faces-${lang}-${size}.png`) });
      }
    }
    console.log(`${label}: 拡大表示の画像の幅（約 px）: ${[...seen].sort((a, b) => a - b).join(', ')}`);
  }
  check(`lang=${lang}`, 'ページのエラーが無い', errors.length === 0, errors.join(' / '));
  await context.close();
}

// 盤面の表向きのカードに文字の層があり、--mj-s が面の幅 ÷ 756 に合う（実際の画面。幅ごと・幅を変えた後・置き場の大きさごと。019 §6.1b・I-55）
/** ページ側: 盤面の面を調べる。誤差が 1 % を超えるもの・層が無い表の面・層がある裏面を bad に入れる */
const scaleReport = () => {
  /** @type {string[]} */
  const bad = [];
  let faces = 0;
  let backs = 0;
  /** @type {Set<string>} */
  const widths = new Set();
  for (const card of document.querySelectorAll('#mj-board .mj-card')) {
    const key = Number(card.getAttribute('data-mj-key') ?? 0);
    for (const face of card.querySelectorAll('.mj-face')) {
      const layer = face.querySelector(':scope > .mj-ftl');
      if (face.closest('.bga-cards_card-side')?.classList.contains('back') === true) {
        backs++;
        if (layer !== null) bad.push(`裏面に層がある key=${key}`);
        continue;
      }
      if (!(key > 0)) continue;
      faces++;
      if (layer === null) {
        bad.push(`層が無い key=${key}`);
        continue;
      }
      const w = parseFloat(getComputedStyle(face).width);
      if (!(w > 0)) continue; // 畳まれて見えていない面は測れない
      const s = parseFloat(/** @type {HTMLElement} */ (face).style.getPropertyValue('--mj-s'));
      const want = w / 756;
      widths.add(String(Math.round(w)));
      if (!(Math.abs(s - want) / want <= 0.01)) bad.push(`縮尺が外れている key=${key} 幅${w.toFixed(1)} --mj-s=${s} 期待${want.toFixed(4)}`);
      if (getComputedStyle(layer).pointerEvents !== 'none') bad.push(`pointer-events が none でない key=${key}`);
    }
  }
  return { bad: bad.slice(0, 10), faces, backs, widths: [...widths].sort((a, b) => Number(a) - Number(b)) };
};
const FIXTURES = [['4p-prep-late', '標準'], ['6p-abyss-full', '6 人・ABYSS（整備場）'], ['4p-abyss-dock', '整備場']];
for (const size of ['360x780', '768x1024', '1280x800', '1920x1080', '2560x1440']) {
  const [w, h] = size.split('x').map(Number);
  for (const [fixture, note] of FIXTURES) {
    const context = await browser.newContext({ viewport: { width: w, height: h }, hasTouch: w < 980 });
    const page = await context.newPage();
    await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture })}`);
    await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
    await page.waitForTimeout(200);
    const label = `${size} ${fixture}（${note}）`;
    const r = await page.evaluate(scaleReport);
    check(label, '盤面の表向きのカードに文字の層があり、縮尺が面の幅に合う', r.faces > 0 && r.bad.length === 0, `表の面 ${r.faces} 枚 ${r.bad.join(' / ')}`);
    check(label, '裏面に文字の層が無い', !r.bad.some((b) => b.startsWith('裏面')), r.bad.join(' / '));
    if (fixture === '4p-prep-late') {
      const aria = await page.evaluate(() => [...document.querySelectorAll('#mj-board .mj-card[data-mj-key]')].filter((c) => (c.getAttribute('aria-label') ?? '').includes('. ')).length);
      check(label, '盤面のカードの aria-label に効果の文が入る', aria > 0, '「カード名. 効果の文」の形のカードが無い');
      const hidden = await page.evaluate(() => [...document.querySelectorAll('#mj-board .mj-ftl')].every((l) => l.getAttribute('aria-hidden') === 'true'));
      check(label, '盤面の文字の層は読み上げから外れる', hidden, 'aria-hidden でない層がある');
    }
    // ウィンドウの幅を変えた後にも合う（配置とカード幅が変わる）
    const other = w >= 980 ? 700 : 1100;
    await page.setViewportSize({ width: other, height: h });
    await page.waitForTimeout(500);
    const r2 = await page.evaluate(scaleReport);
    check(`${label} → 幅${other}`, '盤面の表向きのカードに文字の層があり、縮尺が面の幅に合う（幅を変えた後）', r2.faces > 0 && r2.bad.length === 0, `表の面 ${r2.faces} 枚 ${r2.bad.join(' / ')}`);
    if (fixture !== '4p-prep-late' && size === '1280x800') console.log(`${label}: 面の幅（px）の種類 ${r.widths.join(', ')}、表の面 ${r.faces} 枚、裏面 ${r.backs}`);
    await context.close();
  }
}

await browser.close();
server.close();
console.log('合格した項目（数）:');
for (const [item, n] of passed) console.log(`  ${item}: ${n}`);
if (failures.length > 0) {
  console.error(`\n失敗した項目: ${failures.length} 件`);
  for (const f of failures.slice(0, 80)) console.error(`  [${f.item}] ${f.label}: ${f.message}`);
  process.exit(1);
}
