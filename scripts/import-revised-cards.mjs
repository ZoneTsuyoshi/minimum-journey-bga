// 改訂版（revision リポジトリ）の STANDARD 58 種と ABYSS 56 種の CSV から、カード定義の PHP を生成する（018 §3-4・021 §3。I-22b・I-40）。
// `ext` が BASE（STANDARD）か ABYSS の行だけを読む。BLUR・CREW・DOUBLE などは読まない。
//
//   node scripts/import-revised-cards.mjs --source <revision のチェックアウト> [--registry <file>] [--check]
//
// 入力: <source>/data/cards_v2.csv・card_renumber.csv・en/cards.csv・en/flavor.csv・icon_tokens.csv・amulets.csv と、
//       手で書く効果の表 scripts/card-effects.json（kind・params など。CSV にない情報）。
// 出力: src/modules/php/Material/CardDefinitions.php・CardTexts.php・CardKey.php と、登録簿 scripts/card-registry.json。
// --out-dir・--effects は出力先と効果の表の差し替え（テスト用）。--check は何も書かず、いまの生成物が入力から作り直した結果と一致するかだけを調べる（一致しなければ終了コード 1）。
// `data/` には何も足さない。revision のリポジトリには書き込まない。
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseCsvObjects } from './lib/csv.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

// ---- 変換表 ----

/** CSV の所属のキー → Symbol の case 名 */
const SYMBOLS = {
  earth: 'Earth', solar: 'SolarSystem', milkyway: 'MilkyWay', virgo: 'VirgoCluster', laniakea: 'Laniakea',
  abyss: 'Abyss', unknown: 'Unknown', amulet: 'Amulet',
};

/** CSV の ext → セット（021 §3-4。ここにない ext の行は読まない） */
const EXT_SETS = { BASE: 'standard', ABYSS: 'abyss' };
const SET_CASES = { standard: 'Standard', abyss: 'Abyss' };
/** amulets.csv の強弱 → AmuletStrength の case 名 */
const STRENGTHS = { 強: ['strong', 'Strong'], 弱: ['weak', 'Weak'] };

/** CSV の発動条件のキー → Trigger の case 名（018 §4-1。exclude・maintain は用語に合わせて Banish・Dock） */
const TRIGGERS = {
  draw: 'Draw', 'power-change': 'PowerChange', 'fame-change': 'FameChange', gain: 'Gain', exploring: 'Exploring',
  'explore-start': 'ExploreStart', return: 'Return', exclude: 'Banish', maintain: 'Dock', maintaining: 'Docked',
};
/** `maintaining:<中>` の中の発動条件 */
const INNER_TRIGGERS = {
  draw: 'Draw', 'power-change': 'PowerChange', 'fame-change': 'FameChange', gain: 'Gain', exploring: 'Exploring', preparing: 'Prepping',
};
/** CSV の種別 → CardDefinition の subtype */
const SUBTYPES = { 国旗: 'flag', 乗組員: 'crew', 探査船: 'ship' };

/** 効果の表の exploringStage → ExploringStage の case 名 */
const EXPLORING_STAGES = { START_ACTION: 'StartAction', ONGOING: 'Ongoing', REACTION: 'Reaction' };

/** 効果文に使えるトークンの種類（icon_tokens.csv の category） */
const TOKEN_CATEGORIES = new Set(['affiliation', 'stat', 'trigger', 'subtype']);

// ---- 引数 ----

const args = process.argv.slice(2);
/** @param {string} name */
function option(name) {
  const index = args.indexOf(name);
  return index >= 0 ? args[index + 1] : undefined;
}
const check = args.includes('--check');
const sourceDir = option('--source');
const registryPath = path.resolve(root, option('--registry') ?? 'scripts/card-registry.json');
if (sourceDir === undefined) {
  console.error('使い方: node scripts/import-revised-cards.mjs --source <revision のチェックアウト> [--registry <file>] [--check]');
  process.exit(2);
}
const source = path.resolve(sourceDir);
// 出力先と効果の表は、テストのために差し替えられる（既定はリポジトリの src/ と scripts/card-effects.json）
const outDir = path.resolve(root, option('--out-dir') ?? 'src/modules/php/Material');

const errors = [];
/** @param {string} message */
const fail = (message) => errors.push(message);

// ---- 入力 ----

/** @param {string} rel */
function readInput(rel) {
  const file = path.join(source, rel);
  if (!existsSync(file)) {
    console.error(`入力が見つかりません: ${file}`);
    process.exit(2);
  }
  return readFileSync(file);
}
const inputs = {
  'data/cards_v2.csv': readInput('data/cards_v2.csv'),
  'data/card_renumber.csv': readInput('data/card_renumber.csv'),
  'data/en/cards.csv': readInput('data/en/cards.csv'),
  'data/en/flavor.csv': readInput('data/en/flavor.csv'),
  'data/icon_tokens.csv': readInput('data/icon_tokens.csv'),
  'data/amulets.csv': readInput('data/amulets.csv'),
};
const effectsFile = path.resolve(root, option('--effects') ?? 'scripts/card-effects.json');
const effectsText = readFileSync(effectsFile);
const sha = (/** @type {Buffer} */ buffer) => createHash('sha256').update(buffer).digest('hex');
const hashLines = [
  ...Object.entries(inputs).map(([name, buffer]) => `${sha(buffer)}  ${name}`),
  `${sha(effectsText)}  card-effects.json`,
];
const csv = (/** @type {keyof typeof inputs} */ name) => parseCsvObjects(inputs[name].toString('utf8'));

const cardRows = csv('data/cards_v2.csv').filter((r) => Object.hasOwn(EXT_SETS, r.ext));
const amuletRows = new Map(csv('data/amulets.csv').map((r) => [r.key, r]));
const renumber = new Map(csv('data/card_renumber.csv').map((r) => [r.id, r]));
const enRows = new Map(csv('data/en/cards.csv').map((r) => [r.id, r]));
const flavorRows = new Map(csv('data/en/flavor.csv').map((r) => [r.key, r.flavor]));
const tokens = new Set(csv('data/icon_tokens.csv').filter((r) => TOKEN_CATEGORIES.has(r.category)).map((r) => r.en));
const effectTable = JSON.parse(effectsText.toString('utf8'));

// ---- 登録簿 ----

const registryText = readFileSync(registryPath, 'utf8');
const registry = JSON.parse(registryText);
/** 登録簿の項目。set は version 1 の登録簿にはない（typeId が 1000 以上なら ABYSS）。strength・back はお守りだけ（amulets.csv から毎回作り直す） */
/** @type {{ typeId: number, key: string, v1: string, lastId: string, set: string, strength?: string, back?: string }[]} */
const regCards = registry.cards.map((c) => ({ ...c, set: c.set ?? (c.typeId >= 1000 ? 'abyss' : 'standard') }));
const reported = [];

/** @param {string} name */
function slugOf(name) {
  return name.toLowerCase().replace(/['’]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
}
const pascal = (/** @type {string} */ slug) => slug.split('_').map((w) => w[0].toUpperCase() + w.slice(1)).join('');

/** 印刷の ID の行ごとに、登録簿の項目を引く（v1 → lastId → 英名の順。018 §3-4 の 2・3）。見つからなければ追加する */
function findOrRegister(row) {
  const v1 = renumber.get(row.id)?.v1 ?? '';
  const en = enRows.get(row.id)?.name ?? '';
  let entry = (v1 !== '' ? regCards.find((c) => c.v1 === v1) : undefined)
    ?? regCards.find((c) => c.lastId === row.id)
    ?? regCards.find((c) => c.key === slugOf(en));
  if (entry === undefined) {
    const max = Math.max(...regCards.map((c) => c.typeId));
    // STANDARD は v1 の数値、ABYSS は 1000 + v1 の数値（A001 → 1001。018 §3-3・021 §3-3）。それ以外は 2001 から
    const typeId = row.ext === 'BASE' && /^\d+$/.test(v1) ? Number(v1)
      : row.ext === 'ABYSS' && /^A\d+$/.test(v1) ? 1000 + Number(v1.slice(1))
        : Math.max(max, 2000) + 1;
    entry = { typeId, key: slugOf(en), v1, lastId: row.id, set: EXT_SETS[row.ext] };
    regCards.push(entry);
    reported.push(`新しいカードを登録簿に追加: ${row.id} ${en} → typeId ${typeId}, key ${entry.key}`);
  } else if (entry.lastId !== row.id) {
    reported.push(`ID の変更: ${entry.key}（typeId ${entry.typeId}）の印刷の ID ${entry.lastId} → ${row.id}`);
    entry.lastId = row.id;
  }
  if (entry.set !== EXT_SETS[row.ext]) fail(`${row.id}: 登録簿のセット（${entry.set}）が CSV の ext（${row.ext}）と合いません`);
  return entry;
}

// ---- 値の変換 ----

/** 探査力・名声の表記（`+`・`*`・`X`）→ 先頭の整数（017 §3.3） */
function stat(/** @type {string} */ value, /** @type {string} */ where) {
  const m = /^(\d+)(?:\+X|[+*])?$/.exec(value.trim());
  if (m !== null) {
    return Number(m[1]);
  }
  if (value.trim() === 'X') {
    return 0;
  }
  fail(`${where}: 数値を読めません: ${JSON.stringify(value)}`);
  return 0;
}

/** CSV の発動条件のキー → { trigger, inner } */
function triggerOf(/** @type {string} */ key, /** @type {string} */ where) {
  if (key.startsWith('maintaining:')) {
    const inner = INNER_TRIGGERS[key.slice('maintaining:'.length)];
    if (inner === undefined) {
      fail(`${where}: 未知の発動条件 ${key}`);
    }
    return { trigger: 'Docked', inner: inner ?? null };
  }
  const trigger = TRIGGERS[key];
  if (trigger === undefined) {
    fail(`${where}: 未知の発動条件 ${key}`);
  }
  return { trigger: trigger ?? 'Draw', inner: null };
}

/** PHP のリテラル */
function php(/** @type {unknown} */ value) {
  if (value === null || value === undefined) return 'null';
  if (typeof value === 'boolean') return value ? 'true' : 'false';
  if (typeof value === 'number') return String(value);
  if (typeof value === 'string') return `'${value.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
  if (Array.isArray(value)) return `[${value.map(php).join(', ')}]`;
  if (typeof value === 'object') {
    return `[${Object.entries(value).map(([k, v]) => `${php(k)} => ${php(v)}`).join(', ')}]`;
  }
  throw new Error(`PHP にできない値: ${String(value)}`);
}

// ---- カードを組み立てる ----

/** @type {Map<string, number>} */
const seen = new Map();
const cards = [];
const knownKeys = new Set(Object.keys(effectTable.cards));
const usedKeys = new Set();
for (const row of cardRows) {
  const where = row.id;
  const en = enRows.get(row.id);
  if (en === undefined) {
    fail(`${where}: data/en/cards.csv に行がありません`);
    continue;
  }
  const entry = findOrRegister(row);
  seen.set(entry.key, (seen.get(entry.key) ?? 0) + 1);
  usedKeys.add(entry.key);

  const symbols = row.affiliations.split('|').map((k) => {
    const symbol = SYMBOLS[k];
    if (symbol === undefined) fail(`${where}: 5A で扱えない所属 ${k}`);
    return symbol ?? 'Earth';
  });
  const cost = row.cost === '-' ? null : stat(row.cost, `${where} cost`);
  const subtype = row.subtype === '' ? null : (SUBTYPES[row.subtype] ?? null);
  if (!['', '1'].includes(row.return_maintain)) fail(`${where}: return_maintain は空か 1 のはずです: ${row.return_maintain}`);
  const returnDock = row.return_maintain === '1';
  if (row.subtype !== '' && subtype === null) fail(`${where}: 未知の種別 ${row.subtype}`);

  // 効果: CSV の t・p と、効果の表（kind・params ほか）を突き合わせる
  const table = effectTable.cards[entry.key];
  const effects = [];
  const texts = [];
  if (table === undefined) {
    fail(`${where} ${entry.key}: card-effects.json に項目がありません`);
  }
  const segments = [1, 2].map((n) => ({ t: row[`t${n}`], p: row[`p${n}`], e: en[`e${n}`] })).filter((s) => s.t !== '');
  if (table !== undefined && table.length !== segments.length) {
    fail(`${where} ${entry.key}: 効果の段の数が CSV（${segments.length}）と表（${table.length}）で違います`);
  }
  for (const [i, seg] of segments.entries()) {
    const def = table?.[i];
    const { trigger, inner } = triggerOf(seg.t, where);
    const priority = seg.p === '' ? 2 : Number(seg.p);
    if (!(priority >= 1 && priority <= 6)) fail(`${where}: 優先度が 1〜6 ではありません: ${seg.p}`);
    if (def !== undefined) {
      const defTrigger = triggerOf(def.trigger, `${where} 表`);
      if (defTrigger.trigger !== trigger || defTrigger.inner !== inner) fail(`${where} ${entry.key} 段 ${i + 1}: 発動条件が CSV（${seg.t}）と表（${def.trigger}）で違います`);
      if (def.priority !== priority) fail(`${where} ${entry.key} 段 ${i + 1}: 優先度が CSV（${priority}）と表（${def.priority}）で違います`);
      if (def.exploringStage !== undefined && EXPLORING_STAGES[def.exploringStage] === undefined) fail(`${where} ${entry.key} 段 ${i + 1}: 未知の exploringStage ${def.exploringStage}`);
      if ((trigger === 'Exploring') !== (def.exploringStage !== undefined)) fail(`${where} ${entry.key} 段 ${i + 1}: exploringStage は探査中の効果にだけ付けます`);
    }
    if (seg.e === '') fail(`${where}: 段 ${i + 1} の英語の効果文がありません`);
    for (const m of seg.e.matchAll(/\[(\w+)\]/g)) {
      if (!tokens.has(m[1])) fail(`${where}: 未知のトークン [${m[1]}]`);
    }
    if (/\{\w+\}/.test(seg.e) || seg.e.includes('\n')) fail(`${where}: 効果文に波括弧の表記か改行があります`);
    effects.push({ trigger, inner, priority, def: def ?? { kind: 'DECK_TOP_PEEK' } });
    texts.push({ trigger, text: seg.e });
  }
  if (row.t1 === '' && row.t2 !== '') fail(`${where}: t1 が空で t2 だけがあります`);

  // フレーバーと枚数（初期カードは絵柄ごとに 1 つ。枚数 = 絵柄の数）
  let flavor = null;
  let flavors = null;
  if (subtype !== null) {
    flavors = [...flavorRows.keys()]
      .filter((k) => k.startsWith(`${row.id}-`))
      .sort((a, b) => Number(a.split('-')[1]) - Number(b.split('-')[1]))
      .map((k) => flavorRows.get(k));
    if (flavors.length === 0) fail(`${where}: フレーバーがありません`);
  } else {
    flavor = flavorRows.get(row.id) ?? null;
    if (flavor === null) fail(`${where}: フレーバーがありません`);
  }

  cards.push({
    entry, row, nameEn: en.name, nameJa: row.name, symbols, cost,
    power: stat(row.power, `${where} power`), fame: stat(row.fame, `${where} fame`),
    count: flavors === null ? 1 : flavors.length, subtype, effects, texts, flavor, flavors, returnDock,
  });
}
// お守りの表裏と強弱（amulets.csv。021 §8-1）。表と裏は同じ強さの組で、お互いを指す
const entryByPrintedId = new Map(cards.map((c) => [c.row.id, c.entry]));
for (const c of cards) {
  if (c.symbols.length !== 1 || c.symbols[0] !== 'Amulet') continue;
  const a = amuletRows.get(c.row.id);
  const strength = a === undefined ? undefined : STRENGTHS[a.strength];
  if (a === undefined || strength === undefined) {
    fail(`${c.row.id}: amulets.csv に行がない、または強弱を読めません`);
    continue;
  }
  const back = entryByPrintedId.get(a.back);
  const backRow = amuletRows.get(a.back);
  if (back === undefined || backRow === undefined || backRow.back !== c.row.id || backRow.strength !== a.strength) {
    fail(`${c.row.id}: 裏面 ${a.back} が見つからない、または同じ強さの組になっていません`);
    continue;
  }
  c.entry.strength = strength[0];
  c.entry.back = back.key;
  c.strength = strength[1];
  c.back = back.key;
}
for (const [key, n] of seen) if (n > 1) fail(`key ${key} が複数の行に当たります`);
for (const key of knownKeys) if (!usedKeys.has(key)) fail(`card-effects.json の ${key} に対応する CSV の行がありません`);
const regKeys = new Set(regCards.map((c) => c.key));
if (regKeys.size !== regCards.length || new Set(regCards.map((c) => c.typeId)).size !== regCards.length) fail('登録簿の typeId か key が重複しています');
for (const c of cards) {
  for (const e of c.effects) {
    for (const k of e.def.supersetOf ?? []) if (!regKeys.has(k)) fail(`${c.entry.key}: supersetOf の ${k} が登録簿にありません`);
  }
}
if (errors.length > 0) {
  console.error(errors.join('\n'));
  console.error(`NG: ${errors.length} 件`);
  process.exit(1);
}
cards.sort((a, b) => a.entry.typeId - b.entry.typeId);
regCards.sort((a, b) => a.typeId - b.typeId);

// ---- 出力 ----

const header = [
  '// 生成物。手で編集しない。`node scripts/import-revised-cards.mjs --source <revision のチェックアウト>` で作る（018 §3-4）。',
  '// 入力の SHA-256:',
  ...hashLines.map((l) => `//   ${l}`),
].join('\n');

function renderEffect(/** @type {any} */ e, /** @type {string} */ indent) {
  const d = e.def;
  const named = [];
  if (d.optional === true) named.push('optional: true');
  if (e.inner !== null) named.push(`dockedInner: Trigger::${e.inner}`);
  if (d.exploringStage !== undefined) named.push(`exploringStage: ExploringStage::${EXPLORING_STAGES[d.exploringStage]}`);
  if (d.supersetOf !== undefined && d.supersetOf.length > 0) named.push(`supersetOf: [${d.supersetOf.map((k) => `CardKey::${pascal(k)}`).join(', ')}]`);
  if (d.fameChangeExempt === true) named.push('fameChangeExempt: true');
  if (d.suppressRule !== undefined) named.push(`suppressRule: ${php(d.suppressRule)}`);
  if (d.choice !== undefined) named.push(`choice: ${php(d.choice)}`);
  if (d.readsDeck === true) named.push('readsDeck: true');
  if (d.condition !== undefined) named.push(`condition: ${php(d.condition)}`);
  if (d.targets !== undefined) named.push(`targets: ${php(d.targets)}`);
  const kind = pascal(d.kind.toLowerCase());
  const parts = [`Trigger::${e.trigger}`, String(e.priority), `EffectKind::${kind}`];
  if (d.params !== undefined && Object.keys(d.params).length > 0) parts.push(php(d.params));
  parts.push(...named);
  return `${indent}new EffectDefinition(${parts.join(', ')}),`;
}

function renderDefinitions() {
  const symbolList = (/** @type {string[]} */ s) => `[${s.map((x) => `Symbol::${x}`).join(', ')}]`;
  const body = cards.map((c) => {
    const effects = c.effects.length === 0 ? '' : `\n${c.effects.map((e) => renderEffect(e, '                ')).join('\n')}\n            `;
    const tail = [];
    if (c.subtype !== null) tail.push(String(c.count), php(c.subtype));
    // STANDARD の既定値（set・帰還整備なし・お守りでない）と同じ引数は書かない
    if (c.entry.set !== 'standard') tail.push(`set: CardSet::${SET_CASES[c.entry.set]}`);
    if (c.returnDock) tail.push('returnDock: true');
    if (c.strength !== undefined) tail.push(`amuletStrength: AmuletStrength::${c.strength}`, `amuletBack: CardKey::${pascal(c.back)}`);
    return `            self::card(CardKey::${pascal(c.entry.key)}, ${php(c.row.id)}, ${php(c.nameEn)}, ${php(c.nameJa)}, ${symbolList(c.symbols)}, ${c.cost === null ? 'null' : c.cost}, ${c.power}, ${c.fame}, [${effects}]${tail.length > 0 ? `, ${tail.join(', ')}` : ''}),`;
  }).join('\n');
  return `<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength
${header}

namespace Bga\\Games\\MinimumJourney\\Material;

/**
 * 改訂版 STANDARD 58 種と ABYSS 56 種のカードの静的な定義（017 §4・§6、018 §4、021 §3）。typeId（K-1）の昇順。
 *
 * 一覧を返す関数（\`all\`・\`byCost\`・\`bySymbol\`・\`byCategory\`・\`byTrigger\`・\`totalCount\`）は、既定で STANDARD だけを返す。
 * ABYSS のカードがゲームのどこからも使われない（ゲームオプションで選べるのは 5C の最後。021 §15-2）ようにするため。
 * ABYSS を引くときは \`CardSet::Abyss\` を、全セットを引くときは null を渡す。\`get\`・\`getById\` は、セットによらず引ける。
 */
final class CardDefinitions
{
    /** @var array<string, CardDefinition>|null 全セットのカード。カード番号（typeId を 3 桁以上にした文字列）=> 定義 */
    private static ?array $cache = null;

    /**
     * カード番号（STANDARD は '001'〜'058'、ABYSS は '1001'〜'1056'。typeId を 3 桁に 0 埋めした文字列）で定義を引く。
     * セットによらず引ける。存在しなければ null。
     */
    public static function get(string $cardNo): ?CardDefinition
    {
        return self::everything()[$cardNo] ?? null;
    }

    /**
     * 英語識別子（CardKey の値）で定義を引く。セットによらず引ける。存在しなければ null。
     */
    public static function getById(string $id): ?CardDefinition
    {
        foreach (self::everything() as $card) {
            if ($card->id === $id) {
                return $card;
            }
        }
        return null;
    }

    /**
     * 指定のセットの全カード（typeId の昇順、カード番号がキー）。既定は STANDARD だけ。null なら全セット。
     *
     * @return array<string, CardDefinition>
     */
    public static function all(?CardSet $set = CardSet::Standard): array
    {
        $everything = self::everything();
        if ($set === null) {
            return $everything;
        }
        return array_filter($everything, static fn(CardDefinition $c): bool => $c->set === $set);
    }

    /**
     * 探査コスト別のカード。お守りは $cost = null で引く。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function byCost(?int $cost, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => $c->cost === $cost,
        ));
    }

    /**
     * 指定のシンボルを（複数のうち 1 つでも）持つカード。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function bySymbol(Symbol $symbol, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => $c->hasSymbol($symbol),
        ));
    }

    /**
     * 指定の区分のカード。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function byCategory(CardCategory $category, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => $c->category === $category,
        ));
    }

    /**
     * 指定の発動条件の効果を持つカード。既定は STANDARD だけ。
     *
     * @return list<CardDefinition>
     */
    public static function byTrigger(Trigger $trigger, ?CardSet $set = CardSet::Standard): array
    {
        return array_values(array_filter(
            self::all($set),
            static fn(CardDefinition $c): bool => in_array($trigger, $c->triggers(), true),
        ));
    }

    /**
     * 物理的な総枚数（STANDARD は 78 枚になる）。お守りは表と裏が両面 1 枚なので、組を 1 枚と数える。既定は STANDARD だけ。
     */
    public static function totalCount(?CardSet $set = CardSet::Standard): int
    {
        $total = 0;
        $charms = 0;
        foreach (self::all($set) as $c) {
            if ($c->category === CardCategory::CharmCard) {
                $charms++;
            } else {
                $total += $c->count;
            }
        }
        return $total + intdiv($charms, 2);
    }

    /**
     * 全セットのカード（キャッシュ）。
     *
     * @return array<string, CardDefinition>
     */
    private static function everything(): array
    {
        return self::$cache ??= self::build();
    }

    /**
     * @param list<Symbol> $symbols
     * @param list<EffectDefinition> $effects
     */
    private static function card(
        CardKey $key,
        string $printedId,
        string $nameEn,
        string $nameJa,
        array $symbols,
        ?int $cost,
        int $power,
        int $fame,
        array $effects = [],
        int $count = 1,
        ?string $subtype = null,
        CardSet $set = CardSet::Standard,
        bool $returnDock = false,
        ?AmuletStrength $amuletStrength = null,
        ?CardKey $amuletBack = null,
    ): CardDefinition {
        // 区分は番号の範囲でなく、種別（初期カード）とシンボル（未確認帯域・お守り）で決める（018 §3-5）
        $category = match (true) {
            $subtype !== null => CardCategory::Starter,
            $symbols === [Symbol::Unknown] => CardCategory::UnknownBand,
            $symbols === [Symbol::Amulet] => CardCategory::CharmCard,
            default => CardCategory::Drift,
        };
        // 絵柄の数は枚数と同じ（初期カードは絵柄違い。他は 1）
        return new CardDefinition(
            $key->cardNo(),
            $key->value,
            $printedId,
            $nameEn,
            $nameJa,
            $category,
            $symbols,
            $cost,
            $power,
            $fame,
            $count,
            $count,
            $effects,
            $subtype,
            $set,
            $returnDock,
            $amuletStrength,
            $amuletBack,
        );
    }

    /**
     * @return array<string, CardDefinition>
     */
    private static function build(): array
    {
        $cards = [
${body}
        ];

        $map = [];
        foreach ($cards as $card) {
            $map[$card->cardNo] = $card;
        }
        return $map;
    }
}
`;
}

function renderKey() {
  const cases = regCards.map((c) => `    case ${pascal(c.key)} = '${c.key}';`).join('\n');
  const ids = regCards.map((c) => `            self::${pascal(c.key)} => ${c.typeId},`).join('\n');
  return `<?php

declare(strict_types=1);

${header}

namespace Bga\\Games\\MinimumJourney\\Material;

/**
 * カードを参照するキー（018 §3-5）。値は英語の識別子（slug）で、\`scripts/card-registry.json\` の \`key\` と一致する。
 * コードはカードを数字で直接参照せず、このキーで参照する。
 *
 * \`typeId()\` は DB の \`card_no\`・通知の \`cardNo\` と同じ整数（初版の番号。K-1）で、印刷の ID でも順序でもない。
 * 一覧は登録簿から生成する。STANDARD の typeId は 1〜58、ABYSS は 1001〜1056（1000 + 初版の番号。021 §3-3）。
 */
enum CardKey: string
{
${cases}

    /**
     * DB の \`card_no\`・通知の \`cardNo\` と同じ整数。
     */
    public function typeId(): int
    {
        return match ($this) {
${ids}
        };
    }

    /**
     * \`typeId\` からキーを引く。存在しなければ null。
     */
    public static function tryFromTypeId(int $typeId): ?self
    {
        foreach (self::cases() as $key) {
            if ($key->typeId() === $typeId) {
                return $key;
            }
        }
        return null;
    }

    /**
     * \`typeId\` からキーを引く。存在しなければ例外。
     */
    public static function fromTypeId(int $typeId): self
    {
        return self::tryFromTypeId($typeId) ?? throw new \\ValueError('unknown card typeId: ' . $typeId);
    }

    /**
     * この \`typeId\` のカードか。カードの種類の判定は、数字を直接書かずこのメソッドか \`Card::is()\` などから行う。
     */
    public function matches(int $typeId): bool
    {
        return $this->typeId() === $typeId;
    }

    /**
     * \`CardDefinitions\` の引き用の文字列（typeId を 3 桁に 0 埋めしたもの。STANDARD は '001'〜'058'、ABYSS は '1001'〜'1056'）。
     */
    public function cardNo(): string
    {
        return sprintf('%03d', $this->typeId());
    }
}
`;
}

function renderTexts() {
  const ct = (/** @type {string} */ s) => `clienttranslate(${php(s)})`;
  const body = cards.map((c) => {
    const effects = c.texts.length === 0 ? '[]' : `[\n${c.texts.map((t) => `                    ['trigger' => Trigger::${t.trigger}, 'text' => ${ct(t.text)}],`).join('\n')}\n                ]`;
    const extra = c.flavors !== null
      ? `\n                'flavors' => [\n${c.flavors.map((f) => `                    ${ct(f)},`).join('\n')}\n                ],`
      : `\n                'flavor' => ${ct(c.flavor)},`;
    return `            CardKey::${pascal(c.entry.key)}->value => [
                'name' => ${ct(c.nameEn)},
                'effects' => ${effects},${extra}
            ],`;
  }).join('\n');
  return `<?php

declare(strict_types=1);

// 行の長い英文を 1 つの文字列として持つ（clienttranslate が 1 つのリテラルを要求するため）
// phpcs:disable Generic.Files.LineLength
${header}

namespace Bga\\Games\\MinimumJourney\\Material;

/**
 * カードの英語名・英語の効果文・フレーバー（019 §5.3。原文は revision の data/en/）。
 * BGA の翻訳機構に載せるため、全ての文字列を clienttranslate() で包む。
 * 効果文のトークン（[Power] [MilkyWay] [OnDraw] など）は revision の英語のまま持ち、クライアントがアイコンに置き換える。
 * 効果は発動条件ごとの 1 文で、CardDefinition の効果記述子と同じ順に並ぶ。
 * 初期カードのフレーバーは絵柄ごとに 1 つ（'flavors'。art − 1 の添字）、それ以外は 'flavor'。
 */
final class CardTexts
{
    /**
     * @return array<string, array{name: string, effects: list<array{trigger: Trigger, text: string}>, flavor?: string, flavors?: list<string>}> CardKey の値 => 英語の内容
     */
    public static function all(): array
    {
        return [
${body}
        ];
    }

    /**
     * カード番号（typeId を 3 桁にした文字列）で引く。
     *
     * @return array{name: string, effects: list<array{trigger: Trigger, text: string}>, flavor?: string, flavors?: list<string>}|null
     */
    public static function get(string $cardNo): ?array
    {
        $key = CardKey::tryFromTypeId((int) $cardNo);
        return $key === null ? null : (self::all()[$key->value] ?? null);
    }
}
`;
}

// 登録簿の書き出し（1 行 1 枚。既存の形式のまま）
function renderRegistry() {
  const commit = (() => {
    const given = option('--source-commit');
    if (given !== undefined) return given;
    try {
      return execFileSync('git', ['-C', source, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim();
    } catch {
      return registry.revisionCommit ?? null;
    }
  })();
  const lines = regCards.map((c) => {
    const amulet = c.strength === undefined ? '' : `, "strength": "${c.strength}", "back": "${c.back}"`;
    return `    { "typeId": ${c.typeId}, "key": "${c.key}", "v1": "${c.v1}", "lastId": "${c.lastId}", "set": "${c.set}"${amulet} }`;
  });
  const commitLine = check ? registry.revisionCommit : commit;
  return `{
  "version": 2,${commitLine ? `\n  "revisionCommit": "${commitLine}",` : ''}
  "cards": [
${lines.join(',\n')}
  ]
}
`;
}

const outputs = [
  [path.join(outDir, 'CardDefinitions.php'), renderDefinitions()],
  [path.join(outDir, 'CardTexts.php'), renderTexts()],
  [path.join(outDir, 'CardKey.php'), renderKey()],
  [registryPath, renderRegistry()],
];

for (const line of reported) console.log(line);
if (check) {
  const stale = outputs.filter(([file, text]) => !existsSync(file) || readFileSync(file, 'utf8') !== text).map(([file]) => path.relative(root, file));
  if (stale.length > 0) {
    console.error(`NG: 生成物が入力と一致しません（import-revised-cards.mjs を実行してください）: ${stale.join(', ')}`);
    process.exit(1);
  }
  console.log(`OK: 生成物 ${outputs.length} 件が入力（${cards.length} 種）と一致`);
} else {
  for (const [file, text] of outputs) writeFileSync(file, text);
  console.log(`生成しました: ${cards.length} 種 → ${outputs.map(([f]) => path.relative(root, f)).join(', ')}`);
}
