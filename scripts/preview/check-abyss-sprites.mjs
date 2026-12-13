// ABYSS のシートが「ABYSS を使う卓だけ」で読み込まれることを確かめる（022 §3-3・§14-2。I-61）。実行: npm run preview:check
// Chrome の場所は環境変数 CHROME_PATH。CI には入れない。
//  (a) fixture 4p-abyss-faces（gamedatas.options.abyss = true）: base の 2 枚が読み込まれ、zoom の 2 枚が起動後に読み込まれ、
//      ABYSS のカードの面が sprite-layout の abyssFaceCell と同じシート・列・行を指す。
//  (b) 既存の fixture（ABYSS を使わない卓）の全部: `img/abyss/` への要求が 1 件も出ない。
//  (c) 4p-abyss-faces の options.abyss だけを false に書き換えた卓: 要求が出ず、ABYSS のカードは裏面（5A の方針）。
// 文字の層（カード名・効果文）は I-62 の範囲なので見ない。
import { chromium } from 'playwright-core';
import { readdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startServer } from './serve.mjs';
import { abyssFaceCell, ABYSS_SHEET_PLAN, FACE_BACK, faceCell } from '../lib/sprite-layout.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const CHROME_PATH = process.env.CHROME_PATH ?? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const ABYSS_FIXTURE = '4p-abyss-faces';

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
  const wantBase = ABYSS_SHEET_PLAN.base.sheets.map((s) => `/src/img/${s.file}`);
  const wantZoom = ABYSS_SHEET_PLAN.zoom.sheets.map((s) => `/src/img/${s.file}`);
  for (const f of [...wantBase, ...wantZoom]) check(`(a) ${f}`, requests.includes(f), '要求が出ていません');
  check('(a) ページのエラー', errors.length === 0, errors.join(' / '));
  const rows = await page.evaluate(() => {
    const game = /** @type {any} */ (window).__mjGame;
    return [...document.querySelectorAll('#mj-board .mj-card[data-mj-key]')]
      .map((el) => {
        const key = Number(/** @type {HTMLElement} */ (el).dataset.mjKey);
        const face = el.querySelector('.mj-face');
        if (!(face instanceof HTMLElement) || key < 1001) return null;
        return {
          key, expectFace: game.cardInfo[key]?.face, url: face.style.backgroundImage,
          col: Number(face.style.getPropertyValue('--mj-col')), row: Number(face.style.getPropertyValue('--mj-row')), cols: Number(face.style.getPropertyValue('--mj-cols')),
        };
      })
      .filter((r) => r !== null);
  });
  check('(a) ABYSS のカードが盤面にある', rows.length >= 8, `${rows.length} 枚`);
  for (const r of rows) {
    const cell = abyssFaceCell(r.expectFace, 'base');
    check(`(a) typeId ${r.key}（face ${r.expectFace}）`, r.url.includes(`/img/${ABYSS_SHEET_PLAN.base.sheets.find((s) => s.name === cell.sheet)?.file}`) && r.col === cell.col && r.row === cell.row && r.cols === 7,
      `画面 ${r.url} (${r.col},${r.row}) cols=${r.cols} / 期待 ${cell.file} (${cell.col},${cell.row})`);
  }
  // 読み込んだシートが実際に表示できる大きさで届いている
  const sizes = await page.evaluate(async (files) => Promise.all(files.map(async (f) => {
    const img = new Image();
    img.src = f;
    await img.decode();
    return [f, img.naturalWidth, img.naturalHeight];
  })), [...wantBase, ...wantZoom]);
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
  const back = faceCell(FACE_BACK, 'base');
  const rows = await page.evaluate(() => [...document.querySelectorAll('#mj-board .mj-card[data-mj-key]')]
    .map((el) => ({ key: Number(/** @type {HTMLElement} */ (el).dataset.mjKey), face: /** @type {HTMLElement | null} */ (el.querySelector('.mj-face')) }))
    .filter((r) => r.key >= 1001 && r.face !== null)
    .map((r) => ({ key: r.key, url: /** @type {HTMLElement} */ (r.face).style.backgroundImage, col: Number(/** @type {HTMLElement} */ (r.face).style.getPropertyValue('--mj-col')), row: Number(/** @type {HTMLElement} */ (r.face).style.getPropertyValue('--mj-row')) })));
  check('(c) ABYSS のカードが盤面にある', rows.length >= 8, `${rows.length} 枚`);
  for (const r of rows) {
    check(`(c) typeId ${r.key} は裏面`, r.url.includes(`/img/${back.file}`) && r.col === back.col && r.row === back.row, `${r.url} (${r.col},${r.row})`);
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
