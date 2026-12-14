// S2: 禁止ファイル・src/ 衛生の検査（仕様書 004 第 2.3 節・第 6.2 節）。
// 外部依存なし。git ls-files の出力を検査する。実行: npm run lint:repo
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import {
  SHEET_PLAN, ICON_FILE, INLINE_ICON_FILE, BOARD_SHEETS, BOARD_BACK, BOARD_SYMBOLS,
} from '../lib/sprite-layout.mjs';

const files = execFileSync('git', ['ls-files', '-z'], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 })
  .split('\0')
  .filter(Boolean);

/** src/img/ 直下にコミットしてよいスプライト（SHEET_PLAN のシート、盤面用カードの素材〔023 §5〕、アイコン 2 つ、背景） */
const SPRITE_FILES = new Set([
  ...Object.values(SHEET_PLAN).flatMap((t) => t.sheets.map((sh) => sh.file)),
  ...BOARD_SHEETS.map((sh) => sh.file), BOARD_BACK.file, BOARD_SYMBOLS.file,
  ICON_FILE, INLINE_ICON_FILE, 'background.webp',
]);

/** src/fonts/ にコミットしてよい書体（019 §4.4。scripts/subset-fonts.mjs が作る woff2 と、OFL のライセンス文） */
const FONT_FILES = new Set(['barlow-semi-condensed.woff2', 'barlow-semi-condensed-bold.woff2', 'barlow-semi-condensed.txt']);

const errors = [];
const fail = (file, message) => errors.push(`${file}: ${message}`);

// 1. 認証情報などの禁止ファイル（.gitignore と同じ集合）
const forbiddenGlobal = [
  { test: (b) => b === '.env' || (b.startsWith('.env.') && b !== '.env.example'), label: '.env 系ファイル' },
  { test: (b) => b === 'sftp.json', label: 'sftp.json' },
  { test: (b) => b.endsWith('.pem'), label: '*.pem' },
  { test: (b) => b.startsWith('id_rsa'), label: 'id_rsa*' },
  { test: (b) => b.startsWith('id_ed25519'), label: 'id_ed25519*' },
];
for (const file of files) {
  const base = path.posix.basename(file);
  for (const rule of forbiddenGlobal) {
    if (rule.test(base)) fail(file, `コミット禁止のファイルです（${rule.label}）`);
  }
}

// 2. src/ 配下に置いてはいけない開発用ファイル
const devFile = [
  { test: (b) => b === 'package.json' || b === 'package-lock.json', label: 'package.json 系' },
  { test: (b) => b === 'composer.json' || b === 'composer.lock', label: 'composer 系' },
  { test: (b) => /^tsconfig.*\.json$/.test(b), label: 'tsconfig*.json' },
  { test: (b) => /^eslint\.config\./.test(b), label: 'eslint.config.*' },
  { test: (b) => /^stylelint\.config\./.test(b), label: 'stylelint.config.*' },
  { test: (b) => /^\..*rc/.test(b), label: '.*rc* 設定ファイル' },
  { test: (b) => /^phpcs\.xml/.test(b), label: 'phpcs.xml*' },
  { test: (b) => /^phpstan\.neon/.test(b), label: 'phpstan.neon*' },
  { test: (b) => /\.(test|spec)\./.test(b), label: '*.test.* / *.spec.*' },
];
const devDirs = ['node_modules', 'tests'];

// 4. src/ 配下のファイル名に使える文字（空白・括弧・非 ASCII を禁止）
const safeName = /^[A-Za-z0-9_.\-/]+$/;

for (const file of files) {
  if (!file.startsWith('src/')) continue;
  const parts = file.split('/');
  const base = parts[parts.length - 1];

  for (const rule of devFile) {
    if (rule.test(base)) fail(file, `src/ に開発用ファイルは置けません（${rule.label}）`);
  }
  for (const dir of devDirs) {
    if (parts.slice(0, -1).includes(dir)) fail(file, `src/ に開発用ディレクトリは置けません（${dir}/）`);
  }
  // 3. スプライト（019 §2.3 の A1: コミットする）。src/img/ に置けるのは、いまの構成のファイルと 5C 用の abyss/ だけ。
  //    生成物らしい名前（cards_*・icons*.webp・background.webp）で一覧に無いもの（旧い cards_drift.webp など）と、abyss/ 以外のサブフォルダは弾く
  if (file.startsWith('src/img/')) {
    const rel = file.slice('src/img/'.length);
    if (rel.includes('/')) {
      if (!(rel.startsWith('abyss/') && /^abyss\/cards_[A-Za-z0-9_]+\.webp$/.test(rel))) {
        fail(file, 'src/img/ のサブフォルダは abyss/（cards_*.webp）だけです（019 §3.8）');
      }
    } else if ((/^cards?_/.test(rel) || /^icons.*\.webp$/.test(rel) || rel === 'background.webp') && !SPRITE_FILES.has(rel)) {
      fail(file, 'スプライトの一覧（scripts/lib/sprite-layout.mjs）に無い生成物です（旧い版の残りなど）');
    }
  }
  // 3b. 書体（BGA の fonts ディレクトリ。一覧にあるファイルだけ。サブセット化していない TTF などを置かせない）
  if (file.startsWith('src/fonts/') && !FONT_FILES.has(file.slice('src/fonts/'.length))) {
    fail(file, 'src/fonts/ に置けるのは scripts/subset-fonts.mjs が作る woff2 とライセンス文だけです（check-repo.mjs の FONT_FILES）');
  }
  if (!safeName.test(file)) {
    fail(file, 'ファイル名に空白・括弧・非 ASCII 文字などは使えません（使える文字: A-Z a-z 0-9 _ . -）');
  }
}

if (errors.length > 0) {
  console.error(`check-repo: ${errors.length} 件の問題があります。`);
  for (const e of errors) console.error(`  ${e}`);
  process.exit(1);
}
const srcCount = files.filter((f) => f.startsWith('src/')).length;
console.log(`check-repo: OK（追跡ファイル ${files.length} 件、うち src/ ${srcCount} 件）`);
