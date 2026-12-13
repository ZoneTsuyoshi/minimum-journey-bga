// 日本語訳の一覧 docs/publishing/card-text-ja.csv を作る（019 §5.5。I-27）。
//
//   node scripts/export-translation-list.mjs --source <revision のチェックアウト> [--out <file>]
//
// BGA の翻訳は Beta の後に利用者が行い、開発者が日本語訳を一括で入れる方法は見つかっていない（019 U-18）。
// Beta のとき作者（日本語の翻訳者）が貼れるよう、英文と和文を 1 行に対にした CSV を出す。画面には日本語を出さない（019 U-20）。
//
// 入力（読み取りだけ。revision のリポジトリには書き込まない）:
//   <source>/data/cards_v2.csv   和文（STANDARD = ext が BASE の 58 種、ABYSS = ext が ABYSS の 56 種。name・e1・e2）
//   <source>/data/en/cards.csv   英文（name・e1・e2。印刷の ID で結ぶ）
//   <source>/data/flavor.csv・data/en/flavor.csv   フレーバー（key で結ぶ）
//   <source>/data/icon_tokens.csv   和文のトークン（`[探査力]`）→ 英語のトークン（`[Power]`）
// 出力の列: key, kind, en, ja
//   key  = カード名・効果文は `<ID>:name`・`<ID>:e1`・`<ID>:e2`、フレーバーは `<ID>-<絵柄>:flavor`
//   kind = name / effect / flavor
// 行の並びは、STANDARD（名前・効果文・フレーバー）の後に ABYSS（同じ並び）。ABYSS を足しても STANDARD の行は変わらない（022 I-62）。
// 和文のトークンは英語のトークンに直す（翻訳ツールに貼れば、そのまま使える形）。
// revision の再取り込みのたびに作り直す。CI では検査しない（revision が読めない）。
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseCsvObjects } from './lib/csv.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
/** @param {string} name */
function option(name) {
  const index = args.indexOf(name);
  return index >= 0 ? args[index + 1] : undefined;
}
const sourceDir = option('--source');
if (sourceDir === undefined) {
  console.error('使い方: node scripts/export-translation-list.mjs --source <revision のチェックアウト> [--out <file>]');
  process.exit(2);
}
const outFile = path.resolve(root, option('--out') ?? 'docs/publishing/card-text-ja.csv');

/**
 * @param {string} rel
 * @returns {Record<string, string>[]}
 */
function readCsv(rel) {
  const file = path.join(path.resolve(sourceDir ?? ''), rel);
  if (!existsSync(file)) {
    console.error(`入力が見つかりません: ${file}`);
    process.exit(2);
  }
  return parseCsvObjects(readFileSync(file, 'utf8'));
}

const allCards = readCsv('data/cards_v2.csv');
/** 出力するセット（ext の値）の順。STANDARD の行を ABYSS が動かさないよう、ABYSS は後ろに足す */
const SETS = ['BASE', 'ABYSS'];
const enCards = new Map(readCsv('data/en/cards.csv').map((r) => [r.id, r]));
const jaFlavor = new Map(readCsv('data/flavor.csv').map((r) => [r.key, r.flavor]));
const enFlavor = new Map(readCsv('data/en/flavor.csv').map((r) => [r.key, r.flavor]));
const tokenMap = new Map(readCsv('data/icon_tokens.csv').map((r) => [r.token, r.en]));

const errors = [];
/**
 * 和文の `[探査力]` を `[Power]` に直す。表に無いトークンは警告して残す。
 *
 * @param {string} text
 * @param {string} where
 */
function convertTokens(text, where) {
  return text.replace(/\[([^\]]+)\]/g, (whole, name) => {
    const en = tokenMap.get(name) ?? (tokenMap.has(name) ? name : undefined);
    if (en === undefined) {
      errors.push(`${where}: 対応するトークンがありません: ${whole}`);
      return whole;
    }
    return `[${en}]`;
  });
}

/** 英語のトークン（`en` 列）そのものは、和文に書かれていてもそのまま通す（`[Unknown]` など） */
for (const en of tokenMap.values()) {
  tokenMap.set(en, en);
}

/** @type {{ key: string, kind: string, en: string, ja: string }[]} */
const rows = [];
for (const ext of SETS) {
  const jaCards = allCards.filter((r) => r.ext === ext);
  for (const card of jaCards) {
    const en = enCards.get(card.id);
    if (en === undefined) {
      errors.push(`${card.id}: 英文（data/en/cards.csv）がありません`);
      continue;
    }
    rows.push({ key: `${card.id}:name`, kind: 'name', en: en.name, ja: card.name });
    for (const slot of ['e1', 'e2']) {
      const enText = en[slot] ?? '';
      const jaText = card[slot] ?? '';
      if (enText === '' && jaText === '') {
        continue;
      }
      if (enText === '' || jaText === '') {
        errors.push(`${card.id}:${slot}: 英文と和文の片方だけにあります`);
        continue;
      }
      rows.push({ key: `${card.id}:${slot}`, kind: 'effect', en: enText, ja: convertTokens(jaText, `${card.id}:${slot}`) });
    }
  }
  const ids = new Set(jaCards.map((r) => r.id));
  for (const [key, flavor] of enFlavor) {
    if (!ids.has(key.split('-')[0] ?? '')) {
      continue;
    }
    const ja = jaFlavor.get(key);
    if (ja === undefined) {
      errors.push(`${key}: 和文のフレーバー（data/flavor.csv）がありません`);
      continue;
    }
    rows.push({ key: `${key}:flavor`, kind: 'flavor', en: flavor, ja });
  }
}

if (errors.length > 0) {
  console.error(errors.join('\n'));
  process.exit(1);
}

/** @param {string} value */
const quote = (value) => (/[",\n\r]/.test(value) ? `"${value.replaceAll('"', '""')}"` : value);
const lines = ['key,kind,en,ja', ...rows.map((r) => [r.key, r.kind, r.en, r.ja].map(quote).join(','))];
writeFileSync(outFile, `${lines.join('\n')}\n`);
const count = (/** @type {string} */ kind) => rows.filter((r) => r.kind === kind).length;
console.log(`${path.relative(root, outFile)}: ${rows.length} 行（名前 ${count('name')}・効果文 ${count('effect')}・フレーバー ${count('flavor')}）`);
