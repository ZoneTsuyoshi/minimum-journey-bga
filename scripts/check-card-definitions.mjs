// 生成されたカード定義（CardDefinitions.php・CardTexts.php・CardKey.php）と、登録簿・017 の表の整合を確かめる（018 §3-6・§13-3）。
// PHP は実行せず、生成物の定形を正規表現で読む。revision の CSV が無くても動く（CI で走る）。実行: npm run check:cards
//   --source <revision のチェックアウト> を付けると、さらに import-revised-cards.mjs --check（生成物が CSV から作り直した結果と一致するか）を走らせる。
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (/** @type {string} */ rel) => readFileSync(path.join(root, rel), 'utf8');
const MATERIAL = 'src/modules/php/Material';
const defsPhp = read(`${MATERIAL}/CardDefinitions.php`);
const textsPhp = read(`${MATERIAL}/CardTexts.php`);
const keyPhp = read(`${MATERIAL}/CardKey.php`);
const registry = JSON.parse(read('scripts/card-registry.json'));
const spec = read('docs/specs/017-revised-card-data.md');

const errors = [];
const fail = (/** @type {string} */ m) => errors.push(m);

const SYMBOL_CASE = { earth: 'Earth', solar: 'SolarSystem', milkyway: 'MilkyWay', virgo: 'VirgoCluster', laniakea: 'Laniakea', unknown: 'Unknown', amulet: 'Amulet' };
const TRIGGER_CASE = { draw: 'Draw', 'power-change': 'PowerChange', 'fame-change': 'FameChange', gain: 'Gain', exploring: 'Exploring' };
const unquote = (/** @type {string} */ s) => s.replace(/\\(.)/g, '$1');
const pascal = (/** @type {string} */ slug) => slug.split('_').map((w) => w[0].toUpperCase() + w.slice(1)).join('');
/** 表の行をセルに分ける（`\|` は区切りではない） */
const cells = (/** @type {string} */ line) => line.split(/(?<!\\)\|/).slice(1, -1).map((c) => c.trim());
const firstInt = (/** @type {string} */ s) => Number(/^\d+/.exec(s)?.[0] ?? (s === 'X' ? 0 : NaN));

// ---- 017 §4.1・§4.2 の表 ----
/** @type {Map<string, { v1: string, nameJa: string, nameEn: string, symbols: string[], cost: number|null, power: number, fame: number, key: string }>} */
const basic = new Map();
/** @type {Map<string, { trigger: string, priority: number }[]>} */
const effectRows = new Map();
let section = '';
for (const line of spec.split('\n')) {
  if (line.startsWith('#### ')) section = line.slice(5, 8);
  const m = /^\| (1\d\d) \|/.exec(line);
  if (m === null) continue;
  const c = cells(line);
  if (section === '4.1') {
    basic.set(m[1], {
      v1: c[1], nameJa: c[2], nameEn: c[3],
      symbols: c[4].replace(/`/g, '').replace(/\\\|/g, '|').split('|').map((k) => SYMBOL_CASE[k] ?? `?${k}`),
      cost: c[5] === '-' ? null : Number(c[5]), power: firstInt(c[6]), fame: firstInt(c[7]),
      key: c[10].replace(/`/g, ''),
    });
  } else if (section === '4.2') {
    const list = c[2] === '—' ? [] : c[2].split('<br>').map((t) => {
      const tm = /^`([a-z:-]+)` \((\d)\)$/.exec(t.trim());
      return tm === null ? { trigger: `?${t}`, priority: 0 } : { trigger: TRIGGER_CASE[tm[1]] ?? `?${tm[1]}`, priority: Number(tm[2]) };
    });
    effectRows.set(m[1], list);
  }
}
if (basic.size !== 58) fail(`017 §4.1 の表のカード数が 58 ではありません: ${basic.size}`);
if (effectRows.size !== 58) fail(`017 §4.2 の表のカード数が 58 ではありません: ${effectRows.size}`);

// ---- 生成物: CardDefinitions.php ----
/** @type {Map<string, { printedId: string, nameEn: string, nameJa: string, symbols: string[], cost: number|null, power: number, fame: number, effects: { trigger: string, priority: number }[], count: number|null, key: string, typeId: string }>} */
const defs = new Map();
for (const chunk of defsPhp.split('self::card(CardKey::').slice(1)) {
  if (!chunk.startsWith('Flag, ') && !/^\w+, '1\d\d'/.test(chunk)) continue;
  const m = /^(\w+), '(\d+)', '((?:[^'\\]|\\.)*)', '((?:[^'\\]|\\.)*)', \[((?:Symbol::\w+(?:, )?)+)\], (null|\d+), (\d+), (\d+), \[/.exec(chunk);
  if (m === null) {
    fail(`CardDefinitions.php のカード定義を読めません: ${chunk.slice(0, 80)}`);
    continue;
  }
  const effects = [...chunk.matchAll(/new EffectDefinition\(Trigger::(\w+), (\d), /g)].map((e) => ({ trigger: e[1], priority: Number(e[2]) }));
  const tail = /\], (\d+), '(\w+)'\),\n/.exec(chunk);
  defs.set(m[2], {
    key: m[1], typeId: '', printedId: m[2], nameEn: unquote(m[3]), nameJa: m[4], symbols: [...m[5].matchAll(/Symbol::(\w+)/g)].map((s) => s[1]),
    cost: m[6] === 'null' ? null : Number(m[6]), power: Number(m[7]), fame: Number(m[8]), effects, count: tail === null ? null : Number(tail[1]),
  });
}
if (defs.size !== 58) fail(`CardDefinitions.php のカード数が 58 ではありません: ${defs.size}`);

// ---- 登録簿・CardKey.php ----
const regCards = registry.cards;
for (const field of ['typeId', 'key', 'lastId']) {
  const values = regCards.map((c) => c[field]);
  if (new Set(values).size !== values.length) fail(`登録簿の ${field} が一意ではありません`);
}
for (const c of regCards) {
  if (!/^[a-z][a-z0-9_]*$/.test(c.key)) fail(`登録簿 ${c.key}: key は小文字・数字・アンダースコアです`);
  if (c.v1 !== '' && c.v1 !== String(c.typeId).padStart(3, '0')) fail(`登録簿 ${c.key}: STANDARD の typeId は v1 の数値のはずです（typeId=${c.typeId}, v1=${c.v1}）`);
}
if (regCards.length !== 58) fail(`登録簿のカード数が 58 ではありません: ${regCards.length}`);
const enumCases = new Map([...keyPhp.matchAll(/^\s*case (\w+) = '([a-z0-9_]+)';/gm)].map((m) => [m[1], m[2]]));
const enumIds = new Map([...keyPhp.matchAll(/^\s*self::(\w+) => (\d+),/gm)].map((m) => [m[1], Number(m[2])]));
if (enumCases.size !== regCards.length) fail(`CardKey の case 数が登録簿と違います: ${enumCases.size} != ${regCards.length}`);
if (enumIds.size !== regCards.length) fail(`CardKey::typeId() の分岐数が登録簿と違います: ${enumIds.size} != ${regCards.length}`);
const regByKey = new Map(regCards.map((c) => [c.key, c]));
for (const [name, slug] of enumCases) {
  const reg = regByKey.get(slug);
  if (reg === undefined) { fail(`CardKey::${name}（${slug}）が登録簿にありません`); continue; }
  if (enumIds.get(name) !== reg.typeId) fail(`CardKey::${name}: typeId が登録簿と不一致（CardKey=${enumIds.get(name)}, 登録簿=${reg.typeId}）`);
  if (name !== pascal(slug)) fail(`CardKey::${name}: case 名は slug の PascalCase（${pascal(slug)}）のはずです`);
}

// ---- 017 の表 ↔ 登録簿 ↔ 生成物 ----
for (const [id, row] of basic) {
  const reg = regCards.find((c) => c.lastId === id);
  if (reg === undefined) { fail(`${id}: 登録簿に lastId=${id} のカードがありません`); continue; }
  if (reg.key !== row.key) fail(`${id}: 登録簿の key が 017 の暫定識別子と不一致（登録簿=${reg.key}, 017=${row.key}）`);
  if (reg.v1 !== row.v1) fail(`${id}: 登録簿の v1 が 017 と不一致（登録簿=${reg.v1}, 017=${row.v1}）`);
  const d = defs.get(id);
  if (d === undefined) { fail(`${id}: CardDefinitions.php に定義がありません`); continue; }
  if (d.key !== pascal(row.key)) fail(`${id}: CardKey が不一致（定義=${d.key}, 017=${pascal(row.key)}）`);
  for (const field of ['nameJa', 'nameEn', 'cost', 'power', 'fame']) {
    if (d[field] !== row[field]) fail(`${id}: ${field} が不一致（定義=${d[field]}, 017=${row[field]}）`);
  }
  if (JSON.stringify(d.symbols) !== JSON.stringify(row.symbols)) fail(`${id}: symbols が不一致（定義=${d.symbols}, 017=${row.symbols}）`);
  const expected = effectRows.get(id) ?? [];
  if (JSON.stringify(d.effects) !== JSON.stringify(expected)) {
    fail(`${id}: 発動条件・優先度が不一致（定義=${JSON.stringify(d.effects)}, 017=${JSON.stringify(expected)}）`);
  }
}
for (const id of defs.keys()) if (!basic.has(id)) fail(`${id}: 017 §4.1 にありません`);

// ---- 生成物: CardTexts.php（キーと発動条件が定義と合う） ----
const textKeys = [...textsPhp.matchAll(/^ {12}CardKey::(\w+)->value => \[/gm)].map((m) => m[1]);
if (textKeys.length !== 58) fail(`CardTexts.php のカード数が 58 ではありません: ${textKeys.length}`);
for (const [id, d] of defs) {
  const marker = `CardKey::${d.key}->value => [`;
  const start = textsPhp.indexOf(marker);
  if (start < 0) { fail(`${id}: CardTexts.php にありません`); continue; }
  const next = textsPhp.indexOf('->value => [', start + marker.length);
  const block = textsPhp.slice(start, next < 0 ? undefined : next);
  const triggers = [...block.matchAll(/'trigger' => Trigger::(\w+),/g)].map((m) => m[1]);
  if (JSON.stringify(triggers) !== JSON.stringify(d.effects.map((e) => e.trigger))) fail(`${id}: CardTexts.php の発動条件が定義と不一致`);
  const nameMatch = /'name' => clienttranslate\('((?:[^'\\]|\\.)*)'\)/.exec(block);
  if (nameMatch === null || unquote(nameMatch[1]) !== d.nameEn) fail(`${id}: CardTexts.php の英語名が定義と不一致`);
}
if (/\{\w+\}/.test(textsPhp.replace(/\/\/.*$/gm, ''))) fail('CardTexts.php に旧い波括弧のトークンが残っています');

// ---- 検算（016 §3-9。018 §3-6 の 4） ----
const all = [...defs.values()];
const drift = all.filter((d) => d.cost !== null && [2, 4, 6, 8].includes(d.cost));
const costCounts = [2, 4, 6, 8].map((n) => drift.filter((d) => d.cost === n).length);
if (drift.length !== 52) fail(`漂流カードが 52 枚ではありません: ${drift.length}`);
if (costCounts.join('/') !== '15/15/12/10') fail(`コスト別枚数が 15/15/12/10 ではありません: ${costCounts.join('/')}`);
const starterCounts = ['101', '102', '103'].map((id) => defs.get(id)?.count);
if (starterCounts.join('/') !== '6/12/6') fail(`初期カードの枚数が 6/12/6 ではありません: ${starterCounts.join('/')}`);
// 初期 24 + 探査 52 + Unknown 1 + お守り 1（157 と 158 は両面 1 枚）
const total = 24 + drift.length + 1 + 1;
if (total !== 78) fail(`総枚数が 78 ではありません: ${total}`);
const effectCount = all.reduce((a, d) => a + d.effects.length, 0);
if (effectCount !== 59) fail(`効果の段の数が 59 ではありません: ${effectCount}`);

// ---- --source: CSV から作り直した結果との一致 ----
const sourceIndex = process.argv.indexOf('--source');
if (sourceIndex >= 0) {
  const r = spawnSync('node', [path.join(root, 'scripts/import-revised-cards.mjs'), '--source', process.argv[sourceIndex + 1], '--check'], { encoding: 'utf8' });
  process.stdout.write(r.stdout);
  if (r.status !== 0) fail(`import-revised-cards.mjs --check が失敗しました\n${r.stderr.trim()}`);
}

if (errors.length > 0) {
  console.error(errors.join('\n'));
  console.error(`NG: ${errors.length} 件`);
  process.exit(1);
}
console.log('OK: 58 種すべて 017 §4.1・§4.2 と一致（ID・識別子・名前・所属・コスト・探査力・名声・発動条件・優先度）');
console.log('OK: 登録簿・CardKey・CardDefinitions・CardTexts の typeId と key が一致');
console.log(`検算: 漂流 ${drift.length} 枚（コスト 2/4/6/8 = ${costCounts.join('/')}）、初期カード ${starterCounts.join('/')} 枚、合計 ${total} 枚、効果の段 ${effectCount}`);
