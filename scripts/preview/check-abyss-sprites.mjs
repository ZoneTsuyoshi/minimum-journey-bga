// ABYSS のシートが「ABYSS を使う卓だけ」で読み込まれることを確かめる（022 §3-3・§14-2。I-61）。実行: npm run preview:check
// Chrome の場所は環境変数 CHROME_PATH。CI には入れない。
//  (a) fixture 4p-abyss-faces（gamedatas.options.abyss = true）: 盤面用の面の ABYSS のシート（絵・効果の面。023 §5.4）が読み込まれ、zoom の 2 枚が起動後に読み込まれ、
//      ABYSS のカードの面が盤面用のシートの正しいセル（絵 8 列・効果の面 7 列。セルの番号 = face − 80）を指す。
//  (b) 既存の fixture（ABYSS を使わない卓）の全部: `img/abyss/` への要求が 1 件も出ない。
//  (c) 4p-abyss-faces の options.abyss だけを false に書き換えた卓: 要求が出ず、ABYSS のカードは裏面（5A の方針）。
import { chromium } from 'playwright-core';
import { readdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';
import { ABYSS_SHEET_PLAN } from '../lib/sprite-layout.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const ABYSS_FIXTURE = '4p-abyss-faces';
/** 盤面用の面の ABYSS のシート（023 §5.4。ファイル・列の数・最初の face） */
const BOARD_ABYSS = { art: { file: 'abyss/cards_art_abyss.webp', cols: 8, first: 80 }, panel: { file: 'abyss/cards_panel_abyss.webp', cols: 7, first: 80 } };

const { server, url } = await startServer(0);
const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true });
/** @type {string[]} */
const failures = [];
let passes = 0;
const check = (/** @type {string} */ label, /** @type {boolean} */ ok, /** @type {string} */ message) => {
  if (ok) passes++;
  else failures.push(`${label}: ${message}`);
};

/**
 * @param {string} fixture
 * @param {(json: any) => any} [rewrite] fixture の JSON を書き換える
 */
async function open(fixture, rewrite) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1 });
  const page = await context.newPage();
  /** @type {string[]} */
  const requests = [];
  /** @type {string[]} */
  const errors = [];
  page.on('request', (r) => requests.push(new URL(r.url()).pathname));
  page.on('pageerror', (e) => errors.push(e.message));
  if (rewrite !== undefined) {
    await page.route(`**/fixtures/${fixture}.json`, async (route) => {
      const json = await (await route.fetch()).json();
      await route.fulfill({ json: rewrite(json) });
    });
  }
  await page.goto(`${url}/scripts/preview/index.html?${new URLSearchParams({ fixture, touch: '0' })}`);
  await page.waitForFunction(() => document.documentElement.dataset.ready === '1' || document.documentElement.dataset.error !== undefined, null, { timeout: 30000 });
  const pageError = await page.evaluate(() => document.documentElement.dataset.error);
  if (pageError !== undefined) throw new Error(`${fixture}: ${pageError}`);
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.waitForTimeout(2500); // 拡大用シートは起動後のアイドル時間に読む（requestIdleCallback。なければ 2 秒後）
  return { page, context, requests, errors };
}

const isAbyssImage = (/** @type {string} */ p) => p.startsWith('/src/img/abyss/');

// (a) ABYSS を使う卓
{
  const { page, context, requests, errors } = await open(ABYSS_FIXTURE);
  const wantBoard = [BOARD_ABYSS.art.file, BOARD_ABYSS.panel.file].map((f) => `/src/img/${f}`);
  const wantZoom = ABYSS_SHEET_PLAN.zoom.sheets.map((s) => `/src/img/${s.file}`);
  for (const f of [...wantBoard, ...wantZoom]) check(`(a) ${f}`, requests.includes(f), '要求が出ていません');
  check('(a) ページのエラー', errors.length === 0, errors.join(' / '));
  const rows = await page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    return [...document.querySelectorAll('#mj-board .mj-card[data-mj-key]')]
      .map((el) => {
        const key = Number(/** @type {HTMLElement} */ (el).dataset.mjKey);
        const face = el.querySelector('.mj-bf');
        if (!(face instanceof HTMLElement) || key < 1001) return null;
        const v = (/** @type {string} */ name) => face.style.getPropertyValue(name);
        return {
          key, expectFace: game.cardInfo[key]?.face, effects: game.cardInfo[key]?.effects.length ?? 0,
          art: { url: v('--bf-aimg'), col: Number(v('--bf-acol')), row: Number(v('--bf-arow')), cols: Number(v('--bf-acols')) },
          panel: { url: v('--bf-pimg'), col: Number(v('--bf-pcol')), row: Number(v('--bf-prow')), cols: Number(v('--bf-pcols')) },
        };
      })
      .filter((r) => r !== null);
  });
  check('(a) ABYSS のカードが盤面にある', rows.length >= 8, `${rows.length} 枚`);
  for (const r of rows) {
    for (const kind of /** @type {const} */ (['art', 'panel'])) {
      if (kind === 'panel' && r.effects === 0) continue;
      const sheet = BOARD_ABYSS[kind];
      const n = r.expectFace - sheet.first;
      const got = r[kind];
      check(`(a) typeId ${r.key}（face ${r.expectFace}）の ${kind}`, got.url.includes(`/img/${sheet.file}`) && got.cols === sheet.cols && got.col === n % sheet.cols && got.row === Math.floor(n / sheet.cols),
        `画面 ${got.url} (${got.col},${got.row}) cols=${got.cols} / 期待 ${sheet.file} (${n % sheet.cols},${Math.floor(n / sheet.cols)})`);
    }
  }
  // 拡大用のシートが実際に表示できる大きさで届いている（盤面用のシートは I-71 が入れるまで無いので、ここでは見ない）
  const sizes = await page.evaluate(async (files) => Promise.all(files.map(async (f) => {
    const img = new Image();
    img.src = f;
    await img.decode();
    return [f, img.naturalWidth, img.naturalHeight];
  })), wantZoom);
  for (const [f, w, h] of sizes) check(`(a) ${f} の寸法`, w > 0 && h > 0, `${w}x${h}`);
  await context.close();
}

// (b) ABYSS を使わない卓（gamedatas.options.abyss が true でない fixture の全部。名前ではなく中身で見分ける）
/** @type {string[]} */
const fixtures = [];
for (const f of await readdir(path.join(here, 'fixtures'))) {
  if (!f.endsWith('.json') || f.startsWith('card-info')) continue;
  const json = JSON.parse(await readFile(path.join(here, 'fixtures', f), 'utf8'));
  if (json?.gamedatas?.options?.abyss !== true) fixtures.push(f.slice(0, -5));
}
for (const fixture of fixtures) {
  const { context, requests, errors } = await open(fixture);
  const abyss = requests.filter(isAbyssImage);
  check(`(b) ${fixture}: ABYSS の画像の要求`, abyss.length === 0, `${abyss.length} 件: ${abyss.join(', ')}`);
  check(`(b) ${fixture}: ページのエラー`, errors.length === 0, errors.join(' / '));
  await context.close();
}

// (c) ABYSS の fixture の options.abyss だけを false にした卓: 読み込まず、ABYSS のカードは裏面
{
  const { page, context, requests } = await open(ABYSS_FIXTURE, (json) => {
    json.gamedatas.options.abyss = false;
    return json;
  });
  const abyss = requests.filter(isAbyssImage);
  check('(c) ABYSS の画像の要求', abyss.length === 0, `${abyss.length} 件: ${abyss.join(', ')}`);
  const rows = await page.evaluate(() => [...document.querySelectorAll('#mj-board .mj-card[data-mj-key]')]
    .map((el) => ({ key: Number(/** @type {HTMLElement} */ (el).dataset.mjKey), face: el.querySelector('.mj-bf'), back: el.querySelector('.mj-bfb') }))
    .filter((r) => r.key >= 1001)
    .map((r) => ({ key: r.key, face: r.face !== null, back: r.back !== null })));
  check('(c) ABYSS のカードが盤面にある', rows.length >= 8, `${rows.length} 枚`);
  for (const r of rows) {
    check(`(c) typeId ${r.key} は裏面`, !r.face && r.back, `表の面 ${r.face}・裏面 ${r.back}`);
  }
  await context.close();
}

await browser.close();
server.close();
if (failures.length > 0) {
  console.error(`check-abyss-sprites: 失敗 ${failures.length} 件（成功 ${passes} 件）`);
  for (const f of failures) console.error(`  - ${f}`);
  process.exit(1);
}
console.log(`check-abyss-sprites: OK（${passes} 項目。ABYSS の卓 1・使わない卓 ${fixtures.length}＋ABYSS を切った卓 1）`);
