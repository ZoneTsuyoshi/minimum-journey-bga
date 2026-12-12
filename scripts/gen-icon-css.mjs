// 文中アイコンの CSS（`.mj-ti` と `.mj-ti-<名前>`）を、sprite-layout.mjs の一覧から作る（仕様書 019 §3.7）。
//
//   node scripts/gen-icon-css.mjs [--write]
//
// 引数なし: 生成した断片を標準出力に出す。--write: src/minimumjourney.css の印の間（BEGIN・END の行）を差し替える。
// check-sprites.mjs が、CSS の印の間がこの生成結果と一致することを検査する。
import { readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  INLINE_ICON_COLS, INLINE_ICON_FILE, INLINE_ICON_NAMES, INLINE_ICON_ROWS, inlineIconCells, inlineIconClass,
} from './lib/sprite-layout.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
export const CSS_FILE = path.join(root, 'src/minimumjourney.css');
export const BEGIN = '/* mj-ti:begin（生成。node scripts/gen-icon-css.mjs --write。手で編集しない） */';
export const END = '/* mj-ti:end */';

/** @param {number} n 列・行の番号 @param {number} count 列・行の数 */
const percent = (n, count) => (count <= 1 ? '0' : `${Number(((n / (count - 1)) * 100).toFixed(4))}%`);

/** 生成する CSS（BEGIN・END の行を含む） */
export function generateIconCss() {
  const cells = inlineIconCells();
  const lines = [
    BEGIN,
    '',
    `/* 文中アイコン（${INLINE_ICON_FILE}。セル 64×64 を ${INLINE_ICON_COLS} 列×${INLINE_ICON_ROWS} 行。表示は 1.1em。019 §3.7・§4.6） */`,
    '.mj-ti {',
    '    display: inline-block;',
    '    flex: none;',
    '    width: 1.1em;',
    '    height: 1.1em;',
    '    margin: 0 0.08em;',
    `    background-image: url("img/${INLINE_ICON_FILE}");`,
    '    background-repeat: no-repeat;',
    `    background-size: ${INLINE_ICON_COLS * 100}% ${INLINE_ICON_ROWS * 100}%;`,
    '    vertical-align: -0.2em;',
    '}',
    '',
  ];
  for (const name of INLINE_ICON_NAMES) {
    const c = cells[name];
    lines.push(`.mj-ti-${inlineIconClass(name)} { background-position: ${percent(c.col, INLINE_ICON_COLS)} ${percent(c.row, INLINE_ICON_ROWS)}; }`);
  }
  lines.push('', END);
  return `${lines.join('\n')}\n`;
}

/** CSS のファイルの印の間を取り出す（無ければ null） */
export function extractIconCss(/** @type {string} */ css) {
  const a = css.indexOf(BEGIN);
  const b = css.indexOf(END);
  if (a < 0 || b < a) return null;
  return `${css.slice(a, b + END.length)}\n`;
}

function main() {
  const generated = generateIconCss();
  if (!process.argv.includes('--write')) {
    process.stdout.write(generated);
    return;
  }
  const css = readFileSync(CSS_FILE, 'utf8');
  const current = extractIconCss(css);
  let next;
  if (current === null) {
    // 初回: ダークモードの節（最後に置く）の直前に入れる
    const marker = '/* ---- ダークモード';
    const at = css.indexOf(marker);
    if (at < 0) throw new Error('minimumjourney.css にダークモードの節が見つかりません');
    next = `${css.slice(0, at)}${generated}\n${css.slice(at)}`;
  } else {
    next = css.replace(current.trimEnd(), generated.trimEnd());
  }
  if (next !== css) writeFileSync(CSS_FILE, next);
  console.log(next === css ? 'gen-icon-css: 変更なし' : 'gen-icon-css: minimumjourney.css を更新しました');
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  main();
}
