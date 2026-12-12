// プレビュー用のカード情報 fixtures/card-info.json を、CardInfoView::build（CardTexts.php・カード定義・FaceCells.php）から作る（019 §10.1）。手で書かない。
//
//   node scripts/preview/build-card-info.mjs [--check]
//
// PHP は手元に無いので Docker を使う（tests/Dockerfile の PHP 8.4。無ければビルドする）。--check は、書き出さずに、いまのファイルと一致するかだけ確かめる。
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const OUT = path.join(root, 'scripts/preview/fixtures/card-info.json');

execFileSync('docker', ['build', '-q', '-t', 'mj-test-php', path.join(root, 'tests')], { stdio: ['ignore', 'ignore', 'inherit'] });
const json = execFileSync('docker', [
  'run', '--rm', '-v', `${root}:/app`, '-w', '/app', 'mj-test-php', 'php', 'scripts/preview/build-card-info.php',
], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
const text = `${JSON.stringify(JSON.parse(json), null, 1)}\n`;

if (process.argv.includes('--check')) {
  if (readFileSync(OUT, 'utf8') !== text) {
    console.error('build-card-info: fixtures/card-info.json が CardInfoView の出力と違います（node scripts/preview/build-card-info.mjs で作り直してください）');
    process.exit(1);
  }
  console.log('build-card-info: 一致');
} else {
  writeFileSync(OUT, text);
  console.log(`build-card-info: ${path.relative(root, OUT)} を書きました`);
}
