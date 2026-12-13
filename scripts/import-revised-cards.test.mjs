// import-revised-cards.mjs のテスト（018 §13-1）。実行: npm run test:scripts
// revision の CSV の代わりに、小さな合成の入力（3 枚）を一時ディレクトリに作って、スクリプトを実際に走らせる。
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, it } from 'node:test';

const script = path.resolve(path.dirname(fileURLToPath(import.meta.url)), 'import-revised-cards.mjs');

const CARD_HEADER = 'id,ext,kind,name,subtype,affiliations,cost,power,fame,return_maintain,t1,e1,p1,t2,e2,p2,status,note,v1_timing,v1_effect';
const baseCards = (/** @type {{ flagId?: string, p?: string }} */ o = {}) => [
  CARD_HEADER,
  `${o.flagId ?? '101'},BASE,card,国旗,国旗,earth,0,0,3,,,,,,,,no-effect,,,国旗`,
  '104,BASE,card,ギャンブルチャージャー,,solar,2,0+,1+,,power-change,"このカードが準備場のN枚目なら[探査力]+N（最大5）。",2,,,,draft,,,',
  `105,BASE,card,ロボットアーム,,solar,2,2*,X,,draw,山札の上2枚を見て、好きな順で戻す。,${o.p ?? ''},,,,sample,,,`,
  '999,BASE,card,新しいカード,,milkyway,4,1+X,2+X,,gain,何かする。,,,,,draft,,,',
  // ABYSS（読む）
  'A107,ABYSS,card,短気なスパナ,,solar,2,2,2,,exploring,獲得したカードを任意整備。,2,,,,draft,,,',
  'A110,ABYSS,card,常視の天体窓,,solar,2,2,2,1,maintaining,いつでも山札の上1枚を見てよい。,2,,,,draft,,,',
  'A152,ABYSS,card,惰眠香,,abyss,10,4,5,1,maintaining:draw,止める。,5,maintaining:exploring,止める2。,5,draft,,,',
  'A155,ABYSS,amulet,門出のお守り,,amulet,-,0,2,,power-change,探査力+1。,2,,,,draft,,,',
  'A156,ABYSS,amulet,招福のお守り,,amulet,-,0,2,,gain,整備か除外。,2,,,,draft,,,',
  // BLUR・CREW・DOUBLE・UNUSED（読まない。効果の表にも英文にも項目がなくても失敗しない）
  'B101,BLUR,card,ブラー,,earth,2,1,1,,draw,何か。,2,,,,draft,,,',
  'C001,CREW,card,クルー,,earth,2,1,1,,draw,何か。,2,,,,draft,,,',
  'D001,DOUBLE,card,ダブル,,earth,2,1,1,,draw,何か。,2,,,,draft,,,',
  'U001,UNUSED(-1),card,未使用,,earth,2,1,1,,draw,何か。,2,,,,draft,,,',
].join('\n');

const files = (/** @type {{ flagId?: string, p?: string, noNew?: boolean, strength155?: string }} */ o = {}) => ({
  'data/cards_v2.csv': baseCards(o).split('\n').filter((l) => !(o.noNew === true && l.startsWith('999,'))).join('\n'),
  'data/card_renumber.csv': [
    'id,v1,r62,name,r1129', `${o.flagId ?? '101'},001,101,国旗,101`, '104,018,118,x,104', '105,005,105,x,105', '999,,999,x,999',
    'A107,A007,A107,x,A107', 'A110,A009,A110,x,A110', 'A152,A052,A152,x,A152', 'A155,A055,A155,x,A155', 'A156,A056,A156,x,A156',
  ].join('\n'),
  'data/en/cards.csv': [
    'id,name,e1,e2,note', `${o.flagId ?? '101'},Flag,,,`,
    '104,Gamble Charger,"If this is the Nth card in your rig, +N [Power] (max 5 [Power]).",,',
    '105,Robot Arm,Look at your top 2 cards and put them back in any order.,,',
    '999,Brand New Card,Do [Fame] things.,,',
    'A107,Short-Fuse Wrench,You may dock the card you gained.,,',
    'A110,Ever-Watching Skylight,You may look at your top card at any time.,,',
    'A152,Slumber Incense,Others do not draw.,Others do not explore.,',
    'A155,Send-off Charm,+1 [Power] from round 2 on.,,',
    'A156,Fortune Charm,Dock or banish.,,',
  ].join('\n'),
  'data/en/flavor.csv': ['key,flavor', `${o.flagId ?? '101'}-1,A flag.`, `${o.flagId ?? '101'}-2,Another flag.`, '104,Hand on the lever.', '105,An arm.', '999,Newly new.', 'A107,A wrench.', 'A110,A window.', 'A152,Incense.', 'A155,A send-off.', 'A156,A fortune.'].join('\n'),
  'data/icon_tokens.csv': ['token,en,svg,category,note', '探査力,Power,stat-power,stat,', '名声,Fame,stat-fame,stat,'].join('\n'),
  'data/amulets.csv': [
    'key,name,strength,back', '157,航路安全のお守り,弱,158', '158,厄除けのお守り,弱,157', `A155,門出のお守り,${o.strength155 ?? '強'},A156`, 'A156,招福のお守り,強,A155',
    'B120,先見のお守り,弱,B121', 'B121,大成のお守り,弱,B120',
  ].join('\n'),
});

const effects = {
  version: 1,
  cards: {
    flag: [],
    gamble_charger: [{ trigger: 'power-change', priority: 2, kind: 'POWER_SELF_BONUS', params: { rule: 'INDEX_IN_PREP', max: 5 } }],
    robot_arm: [{ trigger: 'draw', priority: 2, kind: 'DECK_TOP_PEEK', params: { n: 2, mode: 'REORDER' } }],
    brand_new_card: [{ trigger: 'gain', priority: 2, kind: 'MARK_TOP_AFTER_SHUFFLE' }],
    short_fuse_wrench: [{ trigger: 'exploring', priority: 2, kind: 'CARD_DISPOSE', exploringStage: 'REACTION', params: { source: 'gained', dest: 'dock' }, optional: true }],
    ever_watching_skylight: [{ trigger: 'maintaining', priority: 2, kind: 'LOOK_TOP_ANYTIME', condition: { dock: 'any' } }],
    slumber_incense: [
      { trigger: 'maintaining:draw', priority: 5, kind: 'SUPPRESS_OTHERS', targets: ['draw'] },
      { trigger: 'maintaining:exploring', priority: 5, kind: 'SUPPRESS_OTHERS', targets: ['exploring'] },
    ],
    send_off_charm: [{ trigger: 'power-change', priority: 2, kind: 'POWER_SELF_BONUS', params: { rule: 'ROUND_AT_LEAST', round: 2, amount: 1 } }],
    fortune_charm: [{ trigger: 'gain', priority: 2, kind: 'CARD_DISPOSE', params: { source: 'deck', dest: ['dock', 'banish'] } }],
  },
};

const registry = (/** @type {{ flagLastId?: string }} */ o = {}) => ({
  version: 2,
  cards: [
    { typeId: 1, key: 'flag', v1: '001', lastId: o.flagLastId ?? '101', set: 'standard' },
    { typeId: 5, key: 'robot_arm', v1: '005', lastId: '105', set: 'standard' },
    { typeId: 18, key: 'gamble_charger', v1: '018', lastId: '104', set: 'standard' },
  ],
});

/** 入力一式を一時ディレクトリに作る */
function setup(/** @type {Parameters<typeof files>[0] & { flagLastId?: string, effects?: object }} */ o = {}) {
  const dir = mkdtempSync(path.join(os.tmpdir(), 'mj-import-'));
  const src = path.join(dir, 'revision');
  for (const [rel, text] of Object.entries(files(o))) {
    mkdirSync(path.dirname(path.join(src, rel)), { recursive: true });
    writeFileSync(path.join(src, rel), `${text}\n`);
  }
  mkdirSync(path.join(dir, 'out'));
  writeFileSync(path.join(dir, 'effects.json'), JSON.stringify(o.effects ?? effects));
  writeFileSync(path.join(dir, 'registry.json'), JSON.stringify(registry(o)));
  const run = (/** @type {string[]} */ extra = []) => spawnSync('node', [
    script, '--source', src, '--registry', path.join(dir, 'registry.json'), '--effects', path.join(dir, 'effects.json'),
    '--out-dir', path.join(dir, 'out'), '--source-commit', 'abc123', ...extra,
  ], { encoding: 'utf8' });
  const read = (/** @type {string} */ name) => readFileSync(path.join(dir, name), 'utf8');
  return { dir, run, read };
}

describe('import-revised-cards', () => {
  it('+・*・X の印は先頭の整数だけを持つ', () => {
    const t = setup();
    const r = t.run();
    assert.equal(r.status, 0, r.stderr);
    const defs = t.read('out/CardDefinitions.php');
    assert.match(defs, /CardKey::GambleCharger, '104', 'Gamble Charger', 'ギャンブルチャージャー', \[Symbol::SolarSystem\], 2, 0, 1,/);
    assert.match(defs, /CardKey::RobotArm, '105', 'Robot Arm', 'ロボットアーム', \[Symbol::SolarSystem\], 2, 2, 0,/, '2* → 2、X → 0');
    assert.match(defs, /CardKey::BrandNewCard, '999', 'Brand New Card', '新しいカード', \[Symbol::MilkyWay\], 4, 1, 2,/, '1+X → 1、2+X → 2');
    assert.doesNotMatch(defs, /'\d[+*]'/);
  });

  it('優先度は空なら 2、効果は発動条件・優先度つきで出る', () => {
    const t = setup();
    assert.equal(t.run().status, 0);
    const defs = t.read('out/CardDefinitions.php');
    assert.match(defs, /new EffectDefinition\(Trigger::Draw, 2, EffectKind::DeckTopPeek, \['n' => 2, 'mode' => 'REORDER'\]\)/);
    assert.match(defs, /new EffectDefinition\(Trigger::PowerChange, 2, EffectKind::PowerSelfBonus, \['rule' => 'INDEX_IN_PREP', 'max' => 5\]\)/);
  });

  it('初期カードの枚数はフレーバーの数、文は clienttranslate で包む', () => {
    const t = setup();
    assert.equal(t.run().status, 0);
    assert.match(t.read('out/CardDefinitions.php'), /CardKey::Flag, '101', 'Flag', '国旗', \[Symbol::Earth\], 0, 0, 3, \[\], 2, 'flag'\)/);
    const texts = t.read('out/CardTexts.php');
    assert.match(texts, /'flavors' => \[\s+clienttranslate\('A flag\.'\),\s+clienttranslate\('Another flag\.'\),/);
    assert.match(texts, /'trigger' => Trigger::PowerChange, 'text' => clienttranslate\('If this is the Nth card in your rig, \+N \[Power\] \(max 5 \[Power\]\)\.'\)/);
    assert.match(texts, /^\/\/ 生成物。手で編集しない。/m);
    assert.match(texts, /[0-9a-f]{64} {2}data\/cards_v2\.csv/);
  });

  it('登録簿にないカードは新しい typeId（2001 から）を振って報告する', () => {
    const t = setup();
    const r = t.run();
    assert.match(r.stdout, /新しいカードを登録簿に追加: 999 Brand New Card → typeId 2001, key brand_new_card/);
    const reg = JSON.parse(t.read('registry.json'));
    assert.deepEqual(reg.cards.at(-1), { typeId: 2001, key: 'brand_new_card', v1: '', lastId: '999', set: 'standard' });
    assert.equal(reg.revisionCommit, 'abc123');
    assert.match(t.read('out/CardKey.php'), /case BrandNewCard = 'brand_new_card';/);
    assert.match(t.read('out/CardKey.php'), /self::BrandNewCard => 2001,/);
  });

  it('印刷の ID が付け替わっても、v1 で突き合わせて typeId と key を保つ', () => {
    const t = setup({ flagId: '110', flagLastId: '101' });
    const r = t.run();
    assert.equal(r.status, 0, r.stderr);
    assert.match(r.stdout, /ID の変更: flag（typeId 1）の印刷の ID 101 → 110/);
    const reg = JSON.parse(t.read('registry.json'));
    assert.deepEqual(reg.cards[0], { typeId: 1, key: 'flag', v1: '001', lastId: '110', set: 'standard' });
    assert.match(t.read('out/CardDefinitions.php'), /CardKey::Flag, '110'/);
  });

  it('--check: 入力どおりなら通り、生成物が古ければ失敗する', () => {
    const t = setup();
    assert.equal(t.run().status, 0);
    const ok = t.run(['--check']);
    assert.equal(ok.status, 0, ok.stderr);
    assert.match(ok.stdout, /一致/);
    const file = path.join(t.dir, 'out/CardDefinitions.php');
    writeFileSync(file, `${readFileSync(file, 'utf8')}// 手で編集\n`);
    const ng = t.run(['--check']);
    assert.equal(ng.status, 1);
    assert.match(ng.stderr, /CardDefinitions\.php/);
  });

  it('--check は何も書かない', () => {
    const t = setup();
    const r = t.run(['--check']);
    assert.equal(r.status, 1);
    assert.throws(() => t.read('out/CardKey.php'));
  });

  it('同じ入力から 2 回作ると生成物は同じ', () => {
    const t = setup();
    t.run();
    const first = ['CardDefinitions', 'CardTexts', 'CardKey'].map((n) => t.read(`out/${n}.php`));
    t.run();
    assert.deepEqual(['CardDefinitions', 'CardTexts', 'CardKey'].map((n) => t.read(`out/${n}.php`)), first);
  });

  it('効果の表と CSV の優先度が食い違えば失敗する', () => {
    const bad = structuredClone(effects);
    bad.cards.robot_arm[0].priority = 3;
    const r = setup({ effects: bad }).run();
    assert.equal(r.status, 1);
    assert.match(r.stderr, /優先度が CSV（2）と表（3）で違います/);
  });

  it('効果の表と CSV の段の数・発動条件が食い違えば失敗する', () => {
    const noEffect = structuredClone(effects);
    noEffect.cards.robot_arm = [];
    assert.match(setup({ effects: noEffect }).run().stderr, /効果の段の数が CSV（1）と表（0）で違います/);
    const wrongTrigger = structuredClone(effects);
    wrongTrigger.cards.robot_arm[0].trigger = 'gain';
    assert.match(setup({ effects: wrongTrigger }).run().stderr, /発動条件が CSV（draw）と表（gain）で違います/);
  });

  it('未知のトークンは失敗する', () => {
    const t = setup();
    const file = path.join(t.dir, 'revision/data/en/cards.csv');
    writeFileSync(file, readFileSync(file, 'utf8').replace('Do [Fame] things.', 'Do [Bogus] things.'));
    const r = t.run();
    assert.equal(r.status, 1);
    assert.match(r.stderr, /未知のトークン \[Bogus\]/);
  });

  it('ABYSS の行を読み、typeId は 1000 + v1、set・帰還整備・探査中の Reaction・条件と対象を出す', () => {
    const t = setup();
    const r = t.run();
    assert.equal(r.status, 0, r.stderr);
    assert.match(r.stdout, /新しいカードを登録簿に追加: A110 Ever-Watching Skylight → typeId 1009, key ever_watching_skylight/);
    const reg = JSON.parse(t.read('registry.json'));
    assert.equal(reg.version, 2);
    const byKey = Object.fromEntries(reg.cards.map((/** @type {{ key: string }} */ c) => [c.key, c]));
    assert.deepEqual(byKey.short_fuse_wrench, { typeId: 1007, key: 'short_fuse_wrench', v1: 'A007', lastId: 'A107', set: 'abyss' });
    assert.equal(byKey.slumber_incense.typeId, 1052);
    assert.equal(byKey.flag.set, 'standard');
    const defs = t.read('out/CardDefinitions.php');
    assert.match(defs, /CardKey::ShortFuseWrench, 'A107', 'Short-Fuse Wrench', '短気なスパナ', \[Symbol::SolarSystem\], 2, 2, 2, \[\s+new EffectDefinition\(Trigger::Exploring, 2, EffectKind::CardDispose, \['source' => 'gained', 'dest' => 'dock'\], optional: true, exploringStage: ExploringStage::Reaction\),\s+\], set: CardSet::Abyss\),/);
    assert.match(defs, /CardKey::EverWatchingSkylight, 'A110'.*\], set: CardSet::Abyss, returnDock: true\),/s);
    assert.match(defs, /new EffectDefinition\(Trigger::Docked, 2, EffectKind::LookTopAnytime, condition: \['dock' => 'any'\]\)/);
    assert.match(defs, /new EffectDefinition\(Trigger::Docked, 5, EffectKind::SuppressOthers, dockedInner: Trigger::Exploring, targets: \['exploring'\]\)/);
    assert.match(defs, /CardKey::SlumberIncense, 'A152', .*\[Symbol::Abyss\], 10, 4, 5,/);
    // STANDARD の行には set も帰還整備も付かない
    assert.match(defs, /CardKey::RobotArm, '105', 'Robot Arm', 'ロボットアーム', \[Symbol::SolarSystem\], 2, 2, 0, \[\s+new EffectDefinition\(Trigger::Draw, 2, EffectKind::DeckTopPeek, \['n' => 2, 'mode' => 'REORDER'\]\),\s+\]\),/);
    assert.match(t.read('out/CardKey.php'), /self::ShortFuseWrench => 1007,/);
    assert.match(t.read('out/CardTexts.php'), /CardKey::ShortFuseWrench->value => \[\s+'name' => clienttranslate\('Short-Fuse Wrench'\)/);
  });

  it('BLUR・CREW・DOUBLE・UNUSED の行は読まない（登録簿にも生成物にも出ない）', () => {
    const t = setup();
    assert.equal(t.run().status, 0);
    const all = [t.read('registry.json'), t.read('out/CardDefinitions.php'), t.read('out/CardKey.php'), t.read('out/CardTexts.php')].join('\n');
    for (const id of ['B101', 'C001', 'D001', 'U001']) assert.doesNotMatch(all, new RegExp(id));
    assert.doesNotMatch(all, /ブラー|クルー|ダブル|未使用/);
    assert.match(t.run().stdout, /生成しました: 9 種/, 'STANDARD 4 + ABYSS 5');
  });

  it('お守りの表裏と強弱を amulets.csv から定義と登録簿に持たせる', () => {
    const t = setup();
    assert.equal(t.run().status, 0);
    const defs = t.read('out/CardDefinitions.php');
    assert.match(defs, /CardKey::SendOffCharm, 'A155'.*\], set: CardSet::Abyss, amuletStrength: AmuletStrength::Strong, amuletBack: CardKey::FortuneCharm\),/s);
    assert.match(defs, /CardKey::FortuneCharm, 'A156'.*\], set: CardSet::Abyss, amuletStrength: AmuletStrength::Strong, amuletBack: CardKey::SendOffCharm\),/s);
    const reg = JSON.parse(t.read('registry.json'));
    const a155 = reg.cards.find((/** @type {{ key: string }} */ c) => c.key === 'send_off_charm');
    assert.equal(a155.strength, 'strong');
    assert.equal(a155.back, 'fortune_charm');
  });

  it('お守りの表と裏の強さが違えば失敗する', () => {
    const r = setup({ strength155: '弱' }).run();
    assert.equal(r.status, 1);
    assert.match(r.stderr, /A155: 裏面 A156 が見つからない、または同じ強さの組になっていません/);
  });

  it('効果の表の exploringStage が未知なら失敗する', () => {
    const bad = structuredClone(effects);
    bad.cards.short_fuse_wrench[0].exploringStage = 'BOGUS';
    assert.match(setup({ effects: bad }).run().stderr, /未知の exploringStage BOGUS/);
  });

  it('A152 のように ABYSS の発動条件・優先度が CSV と表で違えば失敗する', () => {
    const bad = structuredClone(effects);
    bad.cards.slumber_incense[1].priority = 2;
    assert.match(setup({ effects: bad }).run().stderr, /優先度が CSV（5）と表（2）で違います/);
  });
});
