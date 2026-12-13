// プレビューのスクリーンショットを撮る。実行: npm run preview:shots（絞り込みの例は README.md）
// Chrome の場所は環境変数 CHROME_PATH（既定は macOS の Google Chrome）
import { chromium } from 'playwright-core';
import { mkdir, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const MOBILE_MAX_WIDTH = 980;
const SIZES = ['360x780', '390x844', '768x1024', '1024x768', '1280x800', '1366x768', '1440x900', '1920x1080', '2560x1440'];
const THEMES = ['light', 'dark'];
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

/** @returns {{ fixture: string[], size: string[], theme: string[], spectator: boolean, zoom: string[], 'zoom-width': string[], lang: string[] }} */
function parseArgs() {
  const result = {
    fixture: /** @type {string[]} */ ([]), size: /** @type {string[]} */ ([]), theme: /** @type {string[]} */ ([]), spectator: false,
    zoom: /** @type {string[]} */ ([]), 'zoom-width': /** @type {string[]} */ ([]), lang: /** @type {string[]} */ ([]),
  };
  const argv = process.argv.slice(2);
  for (let i = 0; i < argv.length; i++) {
    const key = argv[i];
    if (key === '--spectator') {
      result.spectator = true;
    } else if (key === '--fixture' || key === '--size' || key === '--theme' || key === '--zoom' || key === '--zoom-width' || key === '--lang') {
      const value = argv[++i];
      if (value === undefined) {
        throw new Error(`${key} に値がありません`);
      }
      result[key.slice(2)].push(...value.split(','));
    } else {
      throw new Error(`不明な引数: ${key}（--fixture / --size / --theme / --zoom / --zoom-width / --lang（カンマ区切り可）、--spectator）`);
    }
  }
  return result;
}

const args = parseArgs();
if (args.zoom.length > 0) {
  await shootZoom(args);
  process.exit(0);
}
const allFixtures = (await readdir(path.join(here, 'fixtures')))
  .filter((f) => f.endsWith('.json') && !f.startsWith('card-info'))
  .map((f) => f.replace(/\.json$/, ''));
const fixtures = args.fixture.length > 0 ? args.fixture : allFixtures;
const sizes = args.size.length > 0 ? args.size : SIZES;
const themes = args.theme.length > 0 ? args.theme : THEMES;
for (const [list, known, label] of [[fixtures, allFixtures, 'fixture'], [sizes, SIZES, 'size'], [themes, THEMES, 'theme']]) {
  for (const item of list) {
    if (label === 'size' ? !/^\d+x\d+$/.test(item) : !known.includes(item)) {
      throw new Error(`不明な ${label}: ${item}`);
    }
  }
}

const { server, url } = await startServer(0);
const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true });
/** @type {string[]} */
const errors = [];
let count = 0;
try {
  for (const fixture of fixtures) {
    const dir = path.join(here, 'out', args.spectator ? `${fixture}-spectator` : fixture);
    await mkdir(dir, { recursive: true });
    for (const size of sizes) {
      const [width, height] = size.split('x').map(Number);
      for (const theme of themes) {
        const label = `${fixture} ${size} ${theme}`;
        const mobile = width < MOBILE_MAX_WIDTH;
        const context = await browser.newContext({
          viewport: { width, height },
          hasTouch: mobile,
          isMobile: false,
          deviceScaleFactor: 1,
          colorScheme: theme,
        });
        const page = await context.newPage();
        page.on('pageerror', (e) => errors.push(`[${label}] pageerror: ${e.message}`));
        page.on('console', (m) => {
          // 背景画像（src/img/background.webp）は I-17 が生成する。無い間の 404 は無視する
          if (m.type() === 'error' && !m.location().url?.endsWith('/src/img/background.webp')) {
            errors.push(`[${label}] console.error: ${m.text()} ${m.location().url ?? ''}`);
          }
        });
        page.on('response', (r) => {
          if (r.status() >= 400 && !r.url().endsWith('/src/img/background.webp')) {
            errors.push(`[${label}] HTTP ${r.status()}: ${r.url()}`);
          }
        });
        page.on('requestfailed', (r) => errors.push(`[${label}] requestfailed: ${r.url()} ${r.failure()?.errorText ?? ''}`));
        const query = new URLSearchParams({ fixture, theme });
        if (args.spectator) {
          query.set('spectator', '1');
        }
        await page.goto(`${url}/scripts/preview/index.html?${query}`);
        try {
          await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
        } catch {
          errors.push(`[${label}] data-ready になりませんでした（タイムアウト）`);
        }
        const pageError = await page.evaluate(() => document.documentElement.dataset.error);
        if (pageError !== undefined) {
          errors.push(`[${label}] data-error: ${pageError.trim()}`);
        }
        await page.waitForLoadState('networkidle').catch(() => {});
        await page.waitForTimeout(300);
        // ページが横にはみ出していないこと（013 §3.3）
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (overflow > 0) {
          errors.push(`[${label}] ページが横にはみ出しています（scrollWidth が clientWidth より ${overflow}px 大きい）`);
        }
        const base = path.join(dir, `${size}-${theme}`);
        await page.screenshot({ path: `${base}.png` });
        await page.screenshot({ path: `${base}-full.png`, fullPage: true });
        count += 2;
        await context.close();
      }
    }
  }
} finally {
  await browser.close();
  server.close();
}

console.log(`${count} 枚を scripts/preview/out/ に保存しました`);
if (errors.length > 0) {
  console.error(`\nエラーが ${errors.length} 件ありました:`);
  for (const e of new Set(errors)) {
    console.error(`  ${e}`);
  }
  process.exit(1);
}

/**
 * 拡大表示だけを撮る（019 §10.2）。`--zoom 8,40,1:3`（typeId。初期カードは typeId:絵柄。ABYSS は 1001〜1056）、`--zoom-width 360,300,250`（画像の幅 px）、`--lang en,pseudo,ja`。
 * 出力は scripts/preview/out/zoom/<typeId>-<絵柄>-<幅>[-pseudo].png（拡大表示の要素だけ。解像度 2 倍）。
 * 画像の幅は、画面の幅で決まる（zw = min(360, 画面の幅 × 0.9)）ので、画面の幅を zw ÷ 0.9 に合わせる。
 * @param {ReturnType<typeof parseArgs>} a
 */
async function shootZoom(a) {
  const widths = (a['zoom-width'].length > 0 ? a['zoom-width'] : ['360']).map(Number);
  const langs = a.lang.length > 0 ? a.lang : ['en'];
  // ABYSS のカード（typeId 1001 以降）は、ABYSS を使う卓の cardInfo を持つ fixture で撮る（022 I-62）
  const zoomFixture = a.zoom.some((spec) => Number(spec.split(':')[0]) >= 1000) ? '4p-abyss-faces' : '4p-explore';
  const dir = path.join(here, 'out', 'zoom');
  await mkdir(dir, { recursive: true });
  const zoomServer = await startServer(0);
  const zoomBrowser = await chromium.launch({ executablePath: CHROME_PATH, headless: true });
  try {
    for (const lang of langs) {
      for (const width of widths) {
        const viewWidth = width >= 360 ? 1000 : Math.ceil(width / 0.9) + 1;
        const context = await zoomBrowser.newContext({ viewport: { width: viewWidth, height: 1300 }, deviceScaleFactor: 2, hasTouch: false });
        const page = await context.newPage();
        page.on('pageerror', (e) => console.error(`pageerror: ${e.message}`));
        await page.goto(`${zoomServer.url}/scripts/preview/index.html?${new URLSearchParams({ fixture: zoomFixture, touch: "0", ...(lang !== "en" ? { lang } : {}) })}`);
        await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
        for (const spec of a.zoom) {
          const [typeId, art = '1'] = spec.split(':');
          const ok = await page.evaluate(([id, artNo]) => {
            const game = /** @type {any} */ (window).__mjGame;
            const info = game.cardInfo[id];
            if (info === undefined) {
              return false;
            }
            document.getElementById('pv-shoot-card')?.remove();
            const card = document.createElement('div');
            card.id = 'pv-shoot-card';
            card.className = 'mj-card';
            card.dataset.mjKey = id;
            card.dataset.mjFace = String(info.face + Number(artNo) - 1);
            card.style.cssText = 'position:fixed;left:0;top:0;width:10px;height:14px;opacity:0;pointer-events:none';
            document.body.appendChild(card);
            game.lastPointerType = 'touch'; // 中央に出す（横の空きで幅が縮まない）
            game.showZoom(card);
            return true;
          }, [typeId, art]);
          if (!ok) {
            console.error(`typeId ${typeId} は cardInfo にありません`);
            continue;
          }
          await page.waitForTimeout(150);
          const file = path.join(dir, `${typeId}-${art}-${width}${lang !== 'en' ? `-${lang}` : ''}.png`);
          await page.locator('#mj-zoom').screenshot({ path: file });
          console.log(file);
        }
        await context.close();
      }
    }
  } finally {
    await zoomBrowser.close();
    zoomServer.server.close();
  }
}
