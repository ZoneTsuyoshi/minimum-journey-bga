// プレビュー用のカード情報 fixtures/card-info.json（STANDARD）と fixtures/card-info-abyss.json（ABYSS を使うゲーム。022 I-62）を、CardInfoView::build（CardTexts.php・カード定義・FaceCells.php）から作る（019 §10.1）。手で書かない。
//
//   node scripts/preview/build-card-info.mjs [--check]
//
// PHP は手元に無いので Docker を使う（tests/Dockerfile の PHP 8.4。無ければビルドする）。--check は、書き出さずに、いまのファイルと一致するかだけ確かめる。
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
/** 出力先と、CardInfoView::build に渡す引数（abyss は ABYSS を使うゲームの形） */
const TARGETS = [
  { out: path.join(root, 'scripts/preview/fixtures/card-info.json'), args: [] },
  { out: path.join(root, 'scripts/preview/fixtures/card-info-abyss.json'), args: ['abyss'] },
];

execFileSync('docker', ['build', '-q', '-t', 'mj-test-php', path.join(root, 'tests')], { stdio: ['ignore', 'ignore', 'inherit'] });
let failed = false;
for (const target of TARGETS) {
  const json = execFileSync('docker', [
    'run', '--rm', '-v', `${root}:/app`, '-w', '/app', 'mj-test-php', 'php', 'scripts/preview/build-card-info.php', ...target.args,
  ], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
  const text = `${JSON.stringify(JSON.parse(json), null, 1)}\n`;
  const name = path.relative(root, target.out);
  if (process.argv.includes('--check')) {
    if (readFileSync(target.out, 'utf8') !== text) {
      console.error(`build-card-info: ${name} が CardInfoView の出力と違います（node scripts/preview/build-card-info.mjs で作り直してください）`);
      failed = true;
    } else {
      console.log(`build-card-info: ${name} 一致`);
    }
  } else {
    writeFileSync(target.out, text);
    console.log(`build-card-info: ${name} を書きました`);
  }
}
process.exit(failed ? 1 : 0);
