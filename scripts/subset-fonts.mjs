// カード面の文字の層に使う書体（Barlow Semi Condensed。019 §4.4）を、ラテン文字のサブセットの woff2 にして src/fonts/ に作る。
//
//   node scripts/subset-fonts.mjs --source <revision のチェックアウト>   （または環境変数 REVISION_DIR）
//
// 入力: <source>/build/fonts/barlowsemicondensed__BarlowSemiCondensed-{Medium,ExtraBold}.ttf（SIL OFL 1.1。Reserved Font Name なし）。
// 出力: src/fonts/barlow-semi-condensed.woff2（Medium = 500。通常）、barlow-semi-condensed-bold.woff2（ExtraBold = 800。font-weight: bold で使う）。
// BGA の fonts ディレクトリの決まり: ファイル名（拡張子なし・ダッシュを空白に）が font-family、`-bold` のファイルは font-weight: bold で使える。
// `--check` は、コミットされた woff2 の存在・サイズ・字の範囲（CardTexts.php の全文字を含むこと）だけを検査する（revision なしで動く）。
// ライセンスの全文（OFL.txt）は src/fonts/barlow-semi-condensed.txt に同梱する（元の配布元のもの。手で置く）。
import { existsSync, readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import subsetFont from 'subset-font';
import { readCmap } from './lib/ttf-cmap.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const FONT_DIR = path.join(root, 'src/fonts');
const CARD_TEXTS = path.join(root, 'src/modules/php/Material/CardTexts.php');

/** 出力ファイル → 元の TTF（<source>/build/fonts/ 内） */
export const FONT_FILES = [
  { out: 'barlow-semi-condensed.woff2', ttf: 'barlowsemicondensed__BarlowSemiCondensed-Medium.ttf' },
  { out: 'barlow-semi-condensed-bold.woff2', ttf: 'barlowsemicondensed__BarlowSemiCondensed-ExtraBold.ttf' },
];
/** ライセンスの同梱ファイル（GameFonts: 書体と同じ場所に .txt） */
export const LICENSE_FILE = 'barlow-semi-condensed.txt';
/** 1 ファイルの大きさの目安（バイト。019 §4.4 は 20〜40 KB の想定） */
export const MAX_FONT_BYTES = 60_000;

/** サブセットに含めるコードポイントの範囲（基本ラテン・Latin-1・ラテン拡張 A・句読点・数学記号の一部） */
export const RANGES = [
  [0x20, 0x7e], [0xa0, 0xff], [0x100, 0x17f],
  [0x2010, 0x2015], [0x2018, 0x201f], [0x2022, 0x2022], [0x2026, 0x2026], [0x2030, 0x2030], [0x2039, 0x203a], [0x20ac, 0x20ac], [0x2122, 0x2122],
  [0x2212, 0x2212], [0x2264, 0x2265],
];

/** カードの文面（CardTexts.php）に出る全ての文字（clienttranslate の引数を走査する） */
export function cardTextChars() {
  const php = readFileSync(CARD_TEXTS, 'utf8');
  /** @type {Set<string>} */
  const chars = new Set();
  for (const m of php.matchAll(/clienttranslate\('((?:[^'\\]|\\.)*)'\)/g)) {
    for (const c of m[1].replace(/\\(.)/g, '$1')) chars.add(c);
  }
  return chars;
}

/** サブセットに含めるコードポイントのうち、元の書体にあるもの */
function wantedChars(/** @type {Set<number>} */ cmap) {
  /** @type {number[]} */
  const cps = [];
  for (const [lo, hi] of RANGES) for (let c = lo; c <= hi; c++) if (cmap.has(c)) cps.push(c);
  return cps;
}

async function build(/** @type {string} */ source) {
  mkdirSync(FONT_DIR, { recursive: true });
  const needed = cardTextChars();
  for (const f of FONT_FILES) {
    const ttf = path.join(source, 'build/fonts', f.ttf);
    if (!existsSync(ttf)) throw new Error(`書体の元ファイルがありません: ${ttf}`);
    const buf = readFileSync(ttf);
    const cmap = readCmap(buf);
    const cps = wantedChars(cmap);
    const missing = [...needed].filter((c) => !cmap.has(/** @type {number} */ (c.codePointAt(0))));
    if (missing.length > 0) throw new Error(`${f.ttf} に、カードの文面で使う字がありません: ${JSON.stringify(missing)}`);
    const out = await subsetFont(buf, String.fromCodePoint(...cps), { targetFormat: 'woff2' });
    writeFileSync(path.join(FONT_DIR, f.out), out);
    console.log(`  ${f.out}  ${out.length} バイト（${cps.length} 字。元 ${buf.length} バイト）`);
  }
}

/** コミットされた woff2 の検査（CI でも動く）。エラーの一覧を返す */
export function checkFonts() {
  /** @type {string[]} */
  const errors = [];
  for (const f of [...FONT_FILES.map((x) => x.out), LICENSE_FILE]) {
    if (!existsSync(path.join(FONT_DIR, f))) errors.push(`src/fonts/${f} がありません`);
  }
  for (const f of FONT_FILES) {
    const file = path.join(FONT_DIR, f.out);
    if (!existsSync(file)) continue;
    const buf = readFileSync(file);
    if (buf.toString('latin1', 0, 4) !== 'wOF2') errors.push(`${f.out} が woff2 ではありません`);
    if (buf.length > MAX_FONT_BYTES) errors.push(`${f.out} が ${buf.length} バイトで、目安 ${MAX_FONT_BYTES} を超えています`);
  }
  return errors;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const args = process.argv.slice(2);
  if (args.includes('--check')) {
    const errors = checkFonts();
    for (const e of errors) console.error(`subset-fonts: ${e}`);
    process.exit(errors.length > 0 ? 1 : 0);
  }
  const i = args.indexOf('--source');
  const source = i >= 0 ? args[i + 1] : process.env.REVISION_DIR;
  if (!source) {
    console.error('使い方: node scripts/subset-fonts.mjs --source <revision のチェックアウト>');
    process.exit(2);
  }
  console.log('subset-fonts:');
  build(path.resolve(source)).catch((e) => {
    console.error(`subset-fonts: ${e.message}`);
    process.exit(1);
  });
}
