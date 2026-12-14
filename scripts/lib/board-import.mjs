// 盤面用の素材の取り込み（仕様書 023 §5。I-71）。import-revised-faces.mjs から呼ぶ。
// 入力の検査（原画・面の SVG・書体・絵の対応・効果の行の数）と、シート・語の座標の生成。revision には書き込まない（読むだけ）。
import { createHash } from 'node:crypto';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import sharp from 'sharp';
import { parseSvg } from './svg-tree.mjs';
import { BOARD_SHEETS, BOARD_SYMBOLS, FACE_BACK, boardCellIndex } from './sprite-layout.mjs';
import { buildArtSheet, buildBack, buildPanelSheet, buildSymbolSheet, symbolSvg, verifyArtMapping } from './board-assets.mjs';
import { buildPanel, createRenderer, extractAffinityIcon, extractEffectRows } from './board-panel.mjs';

const sha = (/** @type {Buffer} */ buffer) => createHash('sha256').update(buffer).digest('hex');

/** 所属 → 見本のカード（面の SVG の所属のアイコンを取る）。set は見本のある組 */
const SYMBOL_SOURCES = {
  EARTH: { set: 'standard', id: '101-1' },
  SOLAR_SYSTEM: { set: 'standard', id: '104' },
  MILKY_WAY: { set: 'standard', id: '119' },
  VIRGO_CLUSTER: { set: 'standard', id: '134' },
  LANIAKEA: { set: 'standard', id: '146' },
  UNKNOWN: { set: 'standard', id: '156' },
  AMULET: { set: 'standard', id: '157' },
  ABYSS: { set: 'abyss', id: 'A137' },
};

/**
 * 盤面用の入力の一覧を作って検査する。
 * @param {{ set: 'standard'|'abyss', faces: { face: number, typeId: number, art?: number, id: string }[], source: string, textless: string,
 *   registry: any, layoutCards: Record<string, any>, fail: (m: string) => void }} p
 */
export async function planBoard({ set, faces, source, textless, registry, layoutCards, fail }) {
  /** @type {Map<number, { lastId: string, key: string }>} */
  const byType = new Map(registry.cards.map((/** @type {any} */ c) => [c.typeId, c]));
  const artDir = path.join(source, 'artwork', set);
  const htmlDir = path.join(textless, 'html');
  const fontDir = path.join(source, 'build/fonts');
  const tekturFile = existsSync(fontDir) ? readdirSync(fontDir).map((f) => path.join(fontDir, f)).find((f) => f.endsWith('Tektur[wdth,wght].ttf')) : undefined;
  if (tekturFile === undefined) fail('書体がありません: build/fonts/*Tektur[wdth,wght].ttf（効果の面の数字に使う）');
  if (!existsSync(artDir)) fail(`原画のフォルダがありません: artwork/${set}`);
  if (!existsSync(htmlDir)) fail(`面の SVG のフォルダがありません: ${path.relative(source, htmlDir)}`);
  const panelSheet = /** @type {any} */ (BOARD_SHEETS.find((x) => x.kind === 'panel' && x.set === set));
  const entries = [];
  for (const f of faces) {
    const entry = byType.get(f.typeId);
    if (entry === undefined) continue; // 登録簿の欠けは取り込み本体が報告する
    const letter = f.art !== undefined && faces.filter((x) => x.typeId === f.typeId).length > 1 ? String.fromCharCode(96 + f.art) : '';
    const artFile = path.join(artDir, `${entry.lastId}${letter}.png`);
    const htmlFile = path.join(htmlDir, `${f.id}.html`);
    if (!existsSync(artFile)) fail(`原画がありません: artwork/${set}/${path.basename(artFile)}（face ${f.face}）`);
    if (!existsSync(htmlFile)) fail(`面の SVG がありません: ${path.relative(source, htmlFile)}（face ${f.face}）`);
    const card = layoutCards[f.id];
    entries.push({
      face: f.face, typeId: f.typeId, id: f.id, artFile, htmlFile, faceFile: path.join(textless, set, `${f.id}.png`),
      /** 効果の数（layout.json の効果文の段の数）と語 */
      effectCount: card === undefined ? 0 : (card.text1 === undefined ? 0 : 1) + (card.text2 === undefined ? 0 : 1),
      words: card?.words ?? [],
      hasPanel: boardCellIndex(panelSheet, f.face) !== null,
    });
  }
  // 面の SVG の効果の行の数が、layout.json の効果文の段の数と同じこと（効果の面に過不足が出ない）。語の段が行の範囲にあること
  for (const e of entries) {
    if (!e.hasPanel || !existsSync(e.htmlFile)) continue;
    try {
      const rows = extractEffectRows(parseSvg(readFileSync(e.htmlFile, 'utf8')));
      if (rows.length !== e.effectCount) fail(`${e.id}: 面の SVG の効果の行が ${rows.length} 個で、layout.json の効果文の段（${e.effectCount}）と違います`);
      for (const w of e.words) if (!(w.row >= 1 && w.row <= rows.length)) fail(`${e.id}: 語 ${w.s} の段 ${w.row} が効果の行（${rows.length}）の外です`);
    } catch (err) {
      fail(`${e.id}: 面の SVG から効果の行を取り出せません（${/** @type {Error} */ (err).message}）`);
    }
  }
  return { set, entries, artDir, tekturFile, byType };
}

/** 絵の対応（面の絵と原画）の検査。`fail` に報告する */
export async function checkArtMapping(/** @type {Awaited<ReturnType<typeof planBoard>>} */ plan, /** @type {(m: string) => void} */ fail) {
  const candidates = new Map(readdirSync(plan.artDir).filter((f) => f.endsWith('.png')).map((f) => [f, path.join(plan.artDir, f)]));
  const target = plan.entries.filter((e) => existsSync(e.artFile) && existsSync(e.faceFile));
  for (const m of await verifyArtMapping(target.map((e) => ({ face: e.face, label: e.id, artFile: e.artFile, faceFile: e.faceFile })), candidates)) fail(m);
}

/** 記録（revised-source.json）に入れる、入力の SHA-256 の行（ハッシュを先に書く） */
export function boardHashes(/** @type {Awaited<ReturnType<typeof planBoard>>} */ plan, /** @type {string} */ source) {
  const line = (/** @type {string} */ file) => `${sha(readFileSync(file))}  ${path.relative(source, file).split(path.sep).join('/')}`;
  return {
    artwork: plan.entries.map((e) => line(e.artFile)),
    html: plan.entries.filter((e) => e.hasPanel).map((e) => line(e.htmlFile)),
  };
}

/**
 * 盤面用のシートを作る。
 * @param {Awaited<ReturnType<typeof planBoard>>} plan
 * @param {{ out: string, source: string, textless: string, backFile?: string, withSymbols: boolean }} p
 *   backFile と withSymbols は STANDARD の取り込みだけ（裏面・所属のアイコン。ABYSS の見本 A137 の SVG を使う）
 */
export async function buildBoard(plan, { out, source, textless, backFile, withSymbols }) {
  const set = plan.set;
  const artSheet = /** @type {any} */ (BOARD_SHEETS.find((s) => s.kind === 'art' && s.set === set));
  const panelSheet = /** @type {any} */ (BOARD_SHEETS.find((s) => s.kind === 'panel' && s.set === set));
  const result = /** @type {Record<string, any>} */ ({ sheets: {}, panelEmpty: [], boardWords: new Map(), scales: [] });

  result.sheets[artSheet.name] = await buildArtSheet(artSheet, new Map(plan.entries.map((e) => [e.face, e.artFile])), new Set(set === 'standard' ? [FACE_BACK] : []), out);

  if (backFile !== undefined) result.back = await buildBack(backFile, out);

  const renderer = await createRenderer({ tekturFile: /** @type {string} */ (plan.tekturFile) });
  try {
    const panels = /** @type {Map<number, Buffer | null>} */ (new Map());
    for (const e of plan.entries) {
      if (!e.hasPanel) continue;
      const built = await buildPanel({ svgSource: readFileSync(e.htmlFile, 'utf8'), words: e.words, renderer, sharp });
      panels.set(e.face, built.png);
      if (built.png === null) result.panelEmpty.push(e.face);
      if (built.boardWords.length > 0) result.boardWords.set(e.typeId, built.boardWords);
      result.scales.push({ id: e.id, face: e.face, scales: built.scales });
    }
    result.sheets[panelSheet.name] = await buildPanelSheet(panelSheet, panels, out);

    if (withSymbols) {
      const pngs = new Map();
      const sourceLines = [];
      for (const name of BOARD_SYMBOLS.order) {
        const src = /** @type {Record<string, { set: string, id: string }>} */ (SYMBOL_SOURCES)[name];
        const file = path.join(textless, 'html', `${src.id}.html`);
        if (!existsSync(file)) throw new Error(`所属のアイコンの見本の面の SVG がありません: ${path.relative(source, file)}（${name}）`);
        const { svg } = extractAffinityIcon(parseSvg(readFileSync(file, 'utf8')));
        const cell = BOARD_SYMBOLS.cell;
        pngs.set(name, await renderer.png(symbolSvg(name, svg), cell, cell));
        sourceLines.push(`${sha(readFileSync(file))}  ${path.relative(source, file).split(path.sep).join('/')}`);
      }
      result.symbols = await buildSymbolSheet(pngs, out);
      result.symbolSources = sourceLines;
    }
  } finally {
    await renderer.close();
  }
  return result;
}

