// 生成されたカード定義（CardDefinitions.php・CardTexts.php・CardKey.php）と、登録簿・017 の表の整合を確かめる（018 §3-6・§13-3、021 §3-5）。
// STANDARD 58 種（017 §4.1・§4.2）と ABYSS 56 種（017 §6.1・§6.2）の両方を検査する。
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

const SYMBOL_CASE = { earth: 'Earth', solar: 'SolarSystem', milkyway: 'MilkyWay', virgo: 'VirgoCluster', laniakea: 'Laniakea', abyss: 'Abyss', unknown: 'Unknown', amulet: 'Amulet' };
const TRIGGER_CASE = {
  draw: 'Draw', 'power-change': 'PowerChange', 'fame-change': 'FameChange', gain: 'Gain', exploring: 'Exploring',
  'explore-start': 'ExploreStart', return: 'Return', exclude: 'Banish', maintain: 'Dock', maintaining: 'Docked',
};
const INNER_CASE = { draw: 'Draw', 'power-change': 'PowerChange', 'fame-change': 'FameChange', gain: 'Gain', exploring: 'Exploring', preparing: 'Prepping' };
const EXPLORING_STAGES = new Set(['StartAction', 'Ongoing', 'Reaction']);
/** 017 の表の発動条件（`maintaining:draw` など）→ { trigger, inner } */
function triggerOf(/** @type {string} */ key) {
  if (key.startsWith('maintaining:')) {
    const inner = INNER_CASE[key.slice('maintaining:'.length)];
    return { trigger: 'Docked', inner: inner ?? `?${key}` };
  }
  return { trigger: TRIGGER_CASE[key] ?? `?${key}`, inner: null };
}
const unquote = (/** @type {string} */ s) => s.replace(/\\(.)/g, '$1');
const pascal = (/** @type {string} */ slug) => slug.split('_').map((w) => w[0].toUpperCase() + w.slice(1)).join('');
/** 表の行をセルに分ける（`\|` は区切りではない） */
const cells = (/** @type {string} */ line) => line.split(/(?<!\\)\|/).slice(1, -1).map((c) => c.trim());
const firstInt = (/** @type {string} */ s) => Number(/^\d+/.exec(s)?.[0] ?? (s === 'X' ? 0 : NaN));

// ---- 017 の表: §4.1・§4.2（STANDARD）と §6.1・§6.2（ABYSS） ----
/** @type {Map<string, { v1: string, nameJa: string, nameEn: string, symbols: string[], cost: number|null, power: number, fame: number, key: string, returnDock: boolean }>} */
const basic = new Map();
/** @type {Map<string, { trigger: string, inner: string|null, priority: number }[]>} */
const effectRows = new Map();
let section = '';
for (const line of spec.split('\n')) {
  if (line.startsWith('#### ')) section = line.slice(5, 8);
  const m = /^\| (A?1\d\d) \|/.exec(line);
  if (m === null) continue;
  const c = cells(line);
  if (section === '4.1') {
    basic.set(m[1], {
      v1: c[1], nameJa: c[2], nameEn: c[3],
      symbols: c[4].replace(/`/g, '').replace(/\\\|/g, '|').split('|').map((k) => SYMBOL_CASE[k] ?? `?${k}`),
      cost: c[5] === '-' ? null : Number(c[5]), power: firstInt(c[6]), fame: firstInt(c[7]),
      key: c[10].replace(/`/g, ''), returnDock: false,
    });
  } else if (section === '6.1') {
    // ID | 初版 ID | 名前 | 英名 | 所属 | コスト | 探査力 | 名声 | 帰還整備 | 複雑度 | status | 暫定識別子
    basic.set(m[1], {
      v1: c[1], nameJa: c[2], nameEn: c[3],
      symbols: c[4].replace(/`/g, '').split('|').map((k) => SYMBOL_CASE[k] ?? `?${k}`),
      cost: c[5] === '-' ? null : Number(c[5]), power: firstInt(c[6]), fame: firstInt(c[7]),
      returnDock: c[8] === '○', key: c[11].replace(/`/g, ''),
    });
  } else if (section === '4.2' || section === '6.2') {
    const list = c[2] === '—' ? [] : c[2].split('<br>').map((t) => {
      const tm = /^`([a-z:-]+)` \((\d)\)$/.exec(t.trim());
      return tm === null ? { trigger: `?${t}`, inner: null, priority: 0 } : { ...triggerOf(tm[1]), priority: Number(tm[2]) };
    });
    effectRows.set(m[1], list);
  }
}
const isAbyssId = (/** @type {string} */ id) => id.startsWith('A');
const basicStd = [...basic.keys()].filter((id) => !isAbyssId(id));
const basicAbyss = [...basic.keys()].filter(isAbyssId);
if (basicStd.length !== 58) fail(`017 §4.1 の表のカード数が 58 ではありません: ${basicStd.length}`);
if (basicAbyss.length !== 56) fail(`017 §6.1 の表のカード数が 56 ではありません: ${basicAbyss.length}`);
if (effectRows.size !== 114) fail(`017 §4.2・§6.2 の表のカード数が 114 ではありません: ${effectRows.size}`);
// 017 §3.6 の本文の「帰還整備の 19 枚」
const returnDockText = /ABYSS の 19 枚: ([^。]+)。/.exec(spec)?.[1] ?? '';
const returnDockSpec = returnDockText.split('・').flatMap((t) => {
  const range = /^(A\d+)〜(A\d+)$/.exec(t.trim());
  if (range === null) return [t.trim()];
  const [a, b] = [Number(range[1].slice(1)), Number(range[2].slice(1))];
  return Array.from({ length: b - a + 1 }, (_, i) => `A${a + i}`);
});
if (returnDockSpec.length !== 19) fail(`017 §3.6 の帰還整備が 19 枚ではありません: ${returnDockSpec.length}`);
const returnDockTable = basicAbyss.filter((id) => basic.get(id)?.returnDock);
if (JSON.stringify(returnDockTable) !== JSON.stringify(returnDockSpec)) fail(`017 §6.1 の帰還整備の列と §3.6 の ID の並びが違います: ${returnDockTable} / ${returnDockSpec}`);

// ---- 生成物: CardDefinitions.php ----
/** @typedef {{ trigger: string, inner: string|null, priority: number, kind: string, stage: string|null, hasTargets: boolean }} GenEffect */
/** @type {Map<string, { printedId: string, nameEn: string, nameJa: string, symbols: string[], cost: number|null, power: number, fame: number, effects: GenEffect[], count: number|null, key: string, set: string, returnDock: boolean, strength: string|null, back: string|null }>} */
const defs = new Map();
for (const chunk of defsPhp.split('self::card(CardKey::').slice(1)) {
  if (!/^\w+, '(?:A\d{3}|\d{3})'/.test(chunk)) continue;
  const m = /^(\w+), '(A?\d+)', '((?:[^'\\]|\\.)*)', '((?:[^'\\]|\\.)*)', \[((?:Symbol::\w+(?:, )?)+)\], (null|\d+), (\d+), (\d+), \[/.exec(chunk);
  if (m === null) {
    fail(`CardDefinitions.php のカード定義を読めません: ${chunk.slice(0, 80)}`);
    continue;
  }
  const effects = chunk.split('new EffectDefinition(').slice(1).map((piece) => {
    const e = /^Trigger::(\w+), (\d), EffectKind::(\w+)/.exec(piece);
    if (e === null) {
      fail(`${m[2]}: 効果の定義を読めません: ${piece.slice(0, 60)}`);
      return { trigger: '?', inner: null, priority: 0, kind: '?', stage: null, hasTargets: false };
    }
    return {
      trigger: e[1], priority: Number(e[2]), kind: e[3], inner: /dockedInner: Trigger::(\w+)/.exec(piece)?.[1] ?? null,
      stage: /exploringStage: ExploringStage::(\w+)/.exec(piece)?.[1] ?? null, hasTargets: piece.includes('targets: ['),
    };
  });
  const tail = /\], (\d+), '(\w+)'[,)]/.exec(chunk);
  const amulet = /amuletStrength: AmuletStrength::(\w+), amuletBack: CardKey::(\w+)/.exec(chunk);
  defs.set(m[2], {
    key: m[1], printedId: m[2], nameEn: unquote(m[3]), nameJa: m[4], symbols: [...m[5].matchAll(/Symbol::(\w+)/g)].map((s) => s[1]),
    cost: m[6] === 'null' ? null : Number(m[6]), power: Number(m[7]), fame: Number(m[8]), effects, count: tail === null ? null : Number(tail[1]),
    set: /set: CardSet::(\w+)/.exec(chunk)?.[1] ?? 'Standard', returnDock: /returnDock: true/.test(chunk),
    strength: amulet?.[1] ?? null, back: amulet?.[2] ?? null,
  });
}
const defsStd = [...defs.values()].filter((d) => d.set === 'Standard');
const defsAbyss = [...defs.values()].filter((d) => d.set === 'Abyss');
if (defsStd.length !== 58) fail(`CardDefinitions.php の STANDARD のカード数が 58 ではありません: ${defsStd.length}`);
if (defsAbyss.length !== 56) fail(`CardDefinitions.php の ABYSS のカード数が 56 ではありません: ${defsAbyss.length}`);
if (defs.size !== 114) fail(`CardDefinitions.php のカード数が 114 ではありません: ${defs.size}`);

// ---- 登録簿・CardKey.php ----
const regCards = registry.cards;
if (registry.version !== 2) fail(`登録簿の version が 2 ではありません: ${registry.version}`);
for (const field of ['typeId', 'key', 'lastId']) {
  const values = regCards.map((c) => c[field]);
  if (new Set(values).size !== values.length) fail(`登録簿の ${field} が一意ではありません`);
}
for (const c of regCards) {
  if (!/^[a-z][a-z0-9_]*$/.test(c.key)) fail(`登録簿 ${c.key}: key は小文字・数字・アンダースコアです`);
  if (c.set === 'standard') {
    if (!(c.typeId >= 1 && c.typeId <= 58)) fail(`登録簿 ${c.key}: STANDARD の typeId は 1〜58 のはずです（${c.typeId}）`);
    if (c.v1 !== '' && c.v1 !== String(c.typeId).padStart(3, '0')) fail(`登録簿 ${c.key}: STANDARD の typeId は v1 の数値のはずです（typeId=${c.typeId}, v1=${c.v1}）`);
  } else if (c.set === 'abyss') {
    if (!(c.typeId >= 1001 && c.typeId <= 1056)) fail(`登録簿 ${c.key}: ABYSS の typeId は 1001〜1056 のはずです（${c.typeId}）`);
    if (!/^A\d{3}$/.test(c.v1) || c.typeId !== 1000 + Number(c.v1.slice(1))) fail(`登録簿 ${c.key}: ABYSS の typeId は 1000 + v1 の数値のはずです（typeId=${c.typeId}, v1=${c.v1}）`);
  } else {
    fail(`登録簿 ${c.key}: set が standard か abyss ではありません: ${c.set}`);
  }
}
if (regCards.length !== 114) fail(`登録簿のカード数が 114 ではありません: ${regCards.length}`);
if (regCards.filter((c) => c.set === 'standard').length !== 58) fail('登録簿の STANDARD が 58 種ではありません');
if (regCards.filter((c) => c.set === 'abyss').length !== 56) fail('登録簿の ABYSS が 56 種ではありません');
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
  if ((reg.set === 'abyss') !== isAbyssId(id)) fail(`${id}: 登録簿の set が ID と合いません（${reg.set}）`);
  const d = defs.get(id);
  if (d === undefined) { fail(`${id}: CardDefinitions.php に定義がありません`); continue; }
  if (d.key !== pascal(row.key)) fail(`${id}: CardKey が不一致（定義=${d.key}, 017=${pascal(row.key)}）`);
  if (d.set !== (isAbyssId(id) ? 'Abyss' : 'Standard')) fail(`${id}: 定義の set が ID と合いません（${d.set}）`);
  for (const field of ['nameJa', 'nameEn', 'cost', 'power', 'fame']) {
    if (d[field] !== row[field]) fail(`${id}: ${field} が不一致（定義=${d[field]}, 017=${row[field]}）`);
  }
  if (d.returnDock !== row.returnDock) fail(`${id}: 帰還整備が不一致（定義=${d.returnDock}, 017=${row.returnDock}）`);
  if (JSON.stringify(d.symbols) !== JSON.stringify(row.symbols)) fail(`${id}: symbols が不一致（定義=${d.symbols}, 017=${row.symbols}）`);
  const expected = effectRows.get(id) ?? [];
  const actual = d.effects.map((e) => ({ trigger: e.trigger, inner: e.inner, priority: e.priority }));
  if (JSON.stringify(actual) !== JSON.stringify(expected)) {
    fail(`${id}: 発動条件・優先度が不一致（定義=${JSON.stringify(actual)}, 017=${JSON.stringify(expected)}）`);
  }
}
for (const id of defs.keys()) if (!basic.has(id)) fail(`${id}: 017 §4.1・§6.1 にありません`);

// ---- 効果の定義の規則（021 §3-5 の 5） ----
const effectKindCases = new Set([...read(`${MATERIAL}/EffectKind.php`).matchAll(/^\s*case (\w+) = '[A-Z_]+';/gm)].map((m) => m[1]));
const innerAllowed = new Set(Object.values(INNER_CASE));
for (const [id, d] of defs) {
  for (const [i, e] of d.effects.entries()) {
    const where = `${id} 段 ${i + 1}`;
    if (!effectKindCases.has(e.kind)) fail(`${where}: EffectKind::${e.kind} が列挙にありません`);
    if (!(e.priority >= 1 && e.priority <= 6)) fail(`${where}: 優先度が 1〜6 ではありません: ${e.priority}`);
    if (e.trigger === 'Docked') {
      if (e.inner !== null && !innerAllowed.has(e.inner)) fail(`${where}: dockedInner が許される値ではありません: ${e.inner}`);
    } else if (e.inner !== null) {
      fail(`${where}: dockedInner は整備中の効果にだけ付けます`);
    }
    if ((e.trigger === 'Exploring') !== (e.stage !== null)) fail(`${where}: exploringStage は探査中の効果にだけ付けます`);
    if (e.stage !== null && !EXPLORING_STAGES.has(e.stage)) fail(`${where}: 未知の exploringStage ${e.stage}`);
    if (e.hasTargets !== (e.kind === 'SuppressOthers')) fail(`${where}: targets は SUPPRESS_OTHERS にだけ付けます`);
  }
}

// ---- お守り（017 §3.7・021 §8-1）: 表裏は同じ強さの組。157・158 は弱、A155・A156 は強 ----
const amuletExpected = { 157: 'Weak', 158: 'Weak', A155: 'Strong', A156: 'Strong' };
for (const d of defs.values()) {
  const isAmulet = d.symbols.length === 1 && d.symbols[0] === 'Amulet';
  if (!isAmulet) {
    if (d.strength !== null || d.back !== null) fail(`${d.printedId}: お守りでないカードに強弱・裏面があります`);
    continue;
  }
  if (d.strength !== amuletExpected[d.printedId]) fail(`${d.printedId}: お守りの強弱が 017 §3.7 と不一致（${d.strength}）`);
  const back = d.back === null ? undefined : [...defs.values()].find((o) => o.key === d.back);
  if (back === undefined || back.back !== d.key || back.strength !== d.strength) fail(`${d.printedId}: お守りの裏面が、お互いを指す同じ強さの組になっていません`);
  const reg = regByKey.get(regCards.find((c) => c.lastId === d.printedId)?.key ?? '');
  if (reg?.strength !== d.strength?.toLowerCase() || reg?.back !== (back === undefined ? undefined : regCards.find((c) => c.lastId === back.printedId)?.key)) {
    fail(`${d.printedId}: 登録簿の strength・back が定義と不一致`);
  }
}

// ---- 生成物: CardTexts.php（キーと発動条件が定義と合う） ----
const textKeys = [...textsPhp.matchAll(/^ {12}CardKey::(\w+)->value => \[/gm)].map((m) => m[1]);
if (textKeys.length !== 114) fail(`CardTexts.php のカード数が 114 ではありません: ${textKeys.length}`);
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

// ---- 検算（016 §3-9。018 §3-6 の 4。021 §3-5 の 2） ----
const drift = defsStd.filter((d) => d.cost !== null && [2, 4, 6, 8].includes(d.cost));
const costCounts = [2, 4, 6, 8].map((n) => drift.filter((d) => d.cost === n).length);
if (drift.length !== 52) fail(`漂流カードが 52 枚ではありません: ${drift.length}`);
if (costCounts.join('/') !== '15/15/12/10') fail(`コスト別枚数が 15/15/12/10 ではありません: ${costCounts.join('/')}`);
const starterCounts = ['101', '102', '103'].map((id) => defs.get(id)?.count);
if (starterCounts.join('/') !== '6/12/6') fail(`初期カードの枚数が 6/12/6 ではありません: ${starterCounts.join('/')}`);
// 初期 24 + 探査 52 + Unknown 1 + お守り 1（157 と 158 は両面 1 枚）
const total = 24 + drift.length + 1 + 1;
if (total !== 78) fail(`総枚数が 78 ではありません: ${total}`);
const effectCount = defsStd.reduce((a, d) => a + d.effects.length, 0);
if (effectCount !== 59) fail(`STANDARD の効果の段の数が 59 ではありません: ${effectCount}`);
// ABYSS: 探査カード（コスト 2/4/6/8/10）13/8/8/7/16、Unknown 2、お守り 2、合計 56
const abyssExplore = defsAbyss.filter((d) => d.cost !== null && [2, 4, 6, 8, 10].includes(d.cost));
const abyssCosts = [2, 4, 6, 8, 10].map((n) => abyssExplore.filter((d) => d.cost === n).length);
if (abyssCosts.join('/') !== '13/8/8/7/16') fail(`ABYSS のコスト別枚数が 13/8/8/7/16 ではありません: ${abyssCosts.join('/')}`);
const abyssUnknown = defsAbyss.filter((d) => d.symbols.length === 1 && d.symbols[0] === 'Unknown').length;
const abyssAmulets = defsAbyss.filter((d) => d.symbols.length === 1 && d.symbols[0] === 'Amulet').length;
if (abyssExplore.length !== 52 || abyssUnknown !== 2 || abyssAmulets !== 2) fail(`ABYSS の内訳が 探査 52・Unknown 2・お守り 2 ではありません: ${abyssExplore.length}/${abyssUnknown}/${abyssAmulets}`);
// STANDARD とあわせた探査カードが、全人数の規定枚数に足りる（016 §3-9。コスト 2 は 28 ≥ 21、10 は 16 ≥ 12）
if (costCounts[0] + abyssCosts[0] !== 28 || abyssCosts[4] < 12) fail('STANDARD と ABYSS を合わせた探査カードが規定枚数に足りません');
const abyssEffectCount = defsAbyss.reduce((a, d) => a + d.effects.length, 0);
const abyssWithEffects = defsAbyss.filter((d) => d.effects.length > 0).length;
if (abyssEffectCount !== 68 || abyssWithEffects !== 54) fail(`ABYSS の効果の段・効果のあるカードが 68・54 ではありません: ${abyssEffectCount}・${abyssWithEffects}`);
const returnDockCount = defsAbyss.filter((d) => d.returnDock).length;
if (returnDockCount !== 19 || defsStd.some((d) => d.returnDock)) fail(`帰還整備が ABYSS の 19 枚だけではありません: ${returnDockCount}`);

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
console.log('OK: STANDARD 58 種・ABYSS 56 種すべて 017 §4.1・§4.2・§6.1・§6.2 と一致（ID・識別子・名前・所属・コスト・探査力・名声・帰還整備・発動条件・優先度）');
console.log('OK: 登録簿・CardKey・CardDefinitions・CardTexts の typeId と key が一致');
console.log(`検算: 漂流 ${drift.length} 枚（コスト 2/4/6/8 = ${costCounts.join('/')}）、初期カード ${starterCounts.join('/')} 枚、合計 ${total} 枚、効果の段 ${effectCount}`);
console.log(`検算（ABYSS）: 探査 ${abyssExplore.length} 枚（コスト 2/4/6/8/10 = ${abyssCosts.join('/')}）、Unknown ${abyssUnknown}、お守り ${abyssAmulets}、帰還整備 ${returnDockCount}、効果の段 ${abyssEffectCount}`);
