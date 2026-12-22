# 005: BGA Studio への自動同期

| 項目 | 内容 |
| --- | --- |
| ステータス | Draft |
| 対応タスク | T-005 |
| 作成日 | 2026-10-13 |
| 関連仕様書 | [003 BGA プロジェクト構成・技術方針](003-bga-architecture.md)、004（CI lint） |

## 目的

`main` にマージされた `src/`（と CI が生成するカードスプライト）を、GitHub Actions が SFTP で BGA Studio のプロジェクトフォルダ `/minimumjourney/` へ自動転送する仕組みを定義する。接続方式、転送ツール、削除の扱い、ワークフローの構成、Secrets、作者の準備手順、同期後の手動操作、運用、段階導入を、実装者がこの仕様書だけで導入できる粒度で決める。

## スコープ

- 対象: 接続仕様、転送方式の選定、初回同期、ワークフロー仕様、Secrets / Variables、作者の準備手順、同期後の手動操作、運用（ロールバック等）、段階導入
- 対象外: lint の内容（004）、スプライト生成スクリプトの設計（T-009）、`src/` の中身（003、006 以降）、ワークフローやスクリプトの実装（本仕様書の承認後に別タスク）
- 本仕様書の作成中（2026-10-13）は BGA Studio へ接続しておらず、接続に関する事実は公式ドキュメントの記述のみに基づいていた。2026-10-14 にメインエージェントが実機で SFTP 接続に成功し、結果を第 2.1 節ほかに反映した（【確認】2026-10-14）。認証情報は一切記載しない。

## 記法

- **【確認】** 公式ドキュメント等で確認した事実（URL 付き）。調査日は 2026-10-13。2026-10-14 の実機確認は「確認日 2026-10-14、メインエージェントの実機確認」と明記する。ページは WebFetch（本文を要約して返すツール）で取得したため要約を介した確認である。
- **【提案】** 本仕様書の提案。
- **【未確認】** 確認を試みたが判断できなかった事項。「導入時の接続テストで確かめる項目」（第 12 節）に集約する。
- 公式でない情報（フォーラム、サードパーティ）はその旨を明記する。

主な参照 URL:

| 略称 | URL |
| --- | --- |
| Tools | https://en.doc.boardgamearena.com/Tools_and_tips_of_BGA_Studio |
| FirstSteps | https://en.doc.boardgamearena.com/First_steps_with_BGA_Studio |
| FileRef | https://en.doc.boardgamearena.com/Studio_file_reference |
| VSCode | https://en.doc.boardgamearena.com/Setting_up_BGA_Development_environment_using_VSCode |
| Forum | https://forum.boardgamearena.com/viewtopic.php?t=13370&start=20（公式ドキュメントではなくコミュニティのフォーラム） |
| GH-concurrency | https://docs.github.com/en/actions/writing-workflows/choosing-what-your-workflow-does/control-the-concurrency-of-workflows-and-jobs |
| GH-environments | https://docs.github.com/en/actions/managing-workflow-runs-and-deployments/managing-deployments/managing-environments-for-deployment |
| GH-events | https://docs.github.com/en/actions/writing-workflows/choosing-when-your-workflow-runs/events-that-trigger-workflows |
| GH-security | https://docs.github.com/en/actions/security-for-github-actions/security-guides/security-hardening-for-github-actions |
| lftp | https://lftp.yar.ru/lftp-man.html |

## 仕様

### 1. 目的と全体の流れ

```text
PR（lint 通過 + 作者承認）──squash merge──▶ main
                                             │ push（src/・生成スクリプト・原本画像の変更時）
                                             ▼
                          ┌─────────────── bga-sync.yml ───────────────┐
                          │ job 1: lint（004 の再利用ワークフロー）      │
                          │    └ 失敗したら以降を実行しない              │
                          │ job 2: sync（environment: bga-studio）       │
                          │    1. checkout                               │
                          │    2. Node 準備 → スプライト生成（T-009）    │
                          │       data/cards/ → src/img/cards_*          │
                          │    3. 画像上限チェック（004 の検査を流用）   │
                          │    4. SSH 鍵・known_hosts を一時ファイルに   │
                          │    5. lftp: src/ → /minimumjourney/ へ転送   │
                          │    6. 転送結果と「今回必要な手動操作」を     │
                          │       Job Summary に出力                     │
                          └──────────────────────────────────────────────┘
                                             │ SFTP（ポート 2022、SSH 鍵）
                                             ▼
                            BGA Studio: /minimumjourney/（1 対 1）
                                             │
                          作者が Studio 側で必要な手動操作（第 8 節）
```

- 手動実行（`workflow_dispatch`）は同じワークフローを使う。
- 同期の方向は常に GitHub → Studio の一方向。Studio 側での直接編集は禁止する（第 9 節）。

### 2. 接続仕様

#### 2.1 確認できた事実

| 項目 | 内容 | 区分と根拠 |
| --- | --- | --- |
| ホスト | `1.studio.boardgamearena.com` | 【確認】Tools、VSCode |
| ポート | `2022`（22 ではない） | 【確認】Tools（「The ssh port is 2022」、`sftp://1.studio.boardgamearena.com:2022`）、VSCode |
| プロトコル | SFTP（SSH 上） | 【確認】VSCode（`"protocol": "sftp"`） |
| 認証 | 開発者登録時に受け取る SFTP パスワード、または SSH 鍵。**鍵をアップロードするとパスワード方式は自動で無効になる** | 【確認】Tools |
| ログイン情報 | SFTP のログイン名・パスワードは開発者アカウントのものとは別（初期メールで通知） | 【確認】FirstSteps |
| 鍵の登録場所 | Studio のコントロールパネル https://studio.boardgamearena.com/controlpanel で**公開鍵**をアップロード | 【確認】VSCode（手順 1）、FirstSteps（「via studio control panel」） |
| リモートパス | ログイン後の home にプロジェクト名のフォルダ。VSCode の設定例は `"remotePath": "/<プロジェクト名>/"` | 【確認】FirstSteps、VSCode |
| 同期の推奨 | 自動同期を設定する（手動 FTP は不可）。lftp `mirror --reverse --parallel=10 --delete /local/path/to/myproject/ myproject/`、rsync `rsync -vlrt $LOCAL/$GAME/ $REMOTE/$GAME`、sshfs + lsyncd、WinSCP | 【確認】FirstSteps、Tools |
| 認証情報の扱い | パスワードを含むファイルをコミットしない（GitHub は自動巡回される） | 【確認】Tools |
| SFTP のユーザー名 | **`ZoneTsuyoshi`**（末尾の 0 なし）。開発者登録メールの「SFTP user」に記載。`ZoneTsuyoshi0`〜`ZoneTsuyoshi9` は Studio の Web 画面にログインするためのテスト用アカウントで、SFTP では使えない | 【確認】確認日 2026-10-14、メインエージェントの実機確認 |
| SFTP のパスワード | BGA の通常のログインパスワードとは別物で、開発者登録メールに記載された専用のもの。DB（phpMyAdmin）用にも別のユーザー名・パスワードがある。いずれもリポジトリに書かない | 【確認】確認日 2026-10-14、メインエージェントの実機確認 |
| 鍵の登録画面 | コントロールパネルの「Upload your SSH public key」は、入力欄が 1 つ（見本は `ssh-rsa ...`）と Upload ボタンだけ。**登録済みの鍵を表示する場所はない**。ed25519 の鍵を 2 行まとめて貼ったときは接続できなかった（ユーザー名も誤っていたため、ed25519 が使えないのかは切り分けられていない）。RSA 4096 の鍵を 1 本だけ登録し、正しいユーザー名で接続に成功した | 【確認】確認日 2026-10-14、メインエージェントの実機確認 |
| 接続コマンドと結果 | `sftp -P 2022 -i ~/.ssh/bga_studio_rsa ZoneTsuyoshi@1.studio.boardgamearena.com` で接続し、`ls` で `minimumjourney` フォルダが見える。リモートのプロジェクトフォルダは `/minimumjourney` | 【確認】確認日 2026-10-14、メインエージェントの実機確認 |
| ホスト鍵 | `ssh-keyscan -p 2022 1.studio.boardgamearena.com` で rsa・ecdsa・ed25519 の 3 本が得られる。ed25519 の指紋は `SHA256:3UdM70K1ICn3gsVq20UwvnfIJ6TIR3R9f3byC2WgX4g`。サーバーソフトは SFTPGo 2.7.0（接続時のバナーより） | 【確認】確認日 2026-10-14、メインエージェントの実機確認 |
| 認証失敗の制限 | 認証の失敗が続くと「too many authentication failures」で切断される。短時間に失敗を繰り返さない | 【確認】確認日 2026-10-14、メインエージェントの実機確認 |
| 無視するファイル | VSCode の SFTP 設定例の ignore: `.vscode`、`.git`、`node_modules`、`_ide_helper.php`、`vendor`。`syncOption.delete: true` も例示 | 【確認】VSCode |
| GitHub Actions の実例（公式ではない） | フォーラムに、SamKirkland/FTP-Deploy-Action で `sftp://1.studio.boardgamearena.com` へ同期した例（2020-05、Spukyta）と、`pressidium/lftp-mirror-action@v1`（`onlyNewer: true`）に切り替えて動いた例（2023-09、John Riston）がある。VSCode 拡張では「remotePath は `/` で終わらせない（permission denied になる）」という報告もある | 【確認（公式ではない）】Forum。実例は鵜呑みにせず接続テストで確かめる |

#### 2.2 確認できなかった事項

- **【未確認】** 登録できる SSH 公開鍵の数（複数登録できるか、新しい鍵が古い鍵を置き換えるか）。2026-10-14 時点も未確認で、1 本を共用している。
- **【未確認】** ed25519 が使えるか（RSA 4096 は使える。公式の例は `~/.ssh/id_rsa`）。
- **【未確認】** SSH ホスト鍵のフィンガープリントの公式な掲載（公式に記載なし。実機で取得した値は第 2.1 節）。
- **【未確認】** GitHub-hosted runner の IP からの接続が許可されるか。同時接続数・帯域の制限。
- **【未確認】** サーバーが SFTP 以外（シェル、rsync）を許可するか。Tools の rsync 例は `$REMOTE` が sshfs のマウント先と読めるが、`rsync` の SSH 直接接続が通るかは不明。
- **【未確認】** 鍵を誤って登録してロックアウトされた場合の復旧手段。
- **【未確認】** 鍵の削除・取り消しの可否（登録画面は入力欄と Upload ボタンだけで、登録済みの鍵は表示されない。第 2.1 節）。

#### 2.3 接続パラメーター【提案】（2026-10-14 の実機確認で修正）

| 項目 | 値 |
| --- | --- |
| ホスト | `1.studio.boardgamearena.com` |
| ポート | `2022` |
| ユーザー | `ZoneTsuyoshi`（SFTP のユーザー名。開発者登録メールの「SFTP user」）。`ZoneTsuyoshi0` は Studio の Web ログイン用で SFTP では使えない |
| リモートパス | `/minimumjourney`（末尾スラッシュなし。フォーラムの報告に合わせる。接続テストで `/minimumjourney/` と比較） |
| 認証 | RSA 4096 の SSH 鍵 1 本（パスフレーズなし）を手元と CI で共用。パスワード認証は使わない |
| ホスト鍵の検証 | `StrictHostKeyChecking=yes`。`known_hosts` を Variables に持つ |

#### 2.4 ホスト鍵の固定方法とフィンガープリントの検証【提案】

公式にフィンガープリントの記載がないため、**作者が手元で一度取得して固定**する（初回接続時に信頼する方式）。CI の実行中に `ssh-keyscan` した結果をそのまま信頼してはならない（中間者攻撃を検知できなくなる）。

```bash
# 1. ホスト鍵を取得（作者の手元。rsa・ecdsa・ed25519 の 3 本が得られる）
ssh-keyscan -p 2022 1.studio.boardgamearena.com > bga_known_hosts.txt

# 2. フィンガープリントを表示して控える
ssh-keygen -lf bga_known_hosts.txt

# 3. 別の回線（例: スマートフォンのテザリング）から同じ手順を行い、フィンガープリントが一致することを確認
#    （一致しなければ中間者の疑い。固定しない）

# 4. known_hosts の中身を GitHub Variables BGA_SSH_KNOWN_HOSTS に登録（第 6 節）。
#    ホスト鍵は公開情報なので Secrets にする必要はない
cat bga_known_hosts.txt
```

- 取得した行の形式は `[1.studio.boardgamearena.com]:2022 ssh-ed25519 AAAA...`（ポート指定時は角括弧付き）。ssh-keyscan が `-p` 付きで出力する形式をそのまま貼る。
- 可能なら BGA の公式情報（ドキュメントやサポート）で照合する。**【未確認】** 公式に掲載はないため、初回は上記の複数回線での一致確認を代替とする。
- ホスト鍵が変わった場合（サーバー移行など）、CI は接続を拒否して失敗する。これは意図した動作。作者が上記手順で再確認して Variables を更新する。

### 3. 転送方式の比較と推奨

#### 3.1 方式の比較

| 方式 | 長所 | 短所 | 判定 |
| --- | --- | --- | --- |
| **lftp `mirror --reverse`** | 公式ドキュメントが推奨例を載せている（FirstSteps、Tools）。SFTP のみで動く。`--dry-run`、`--exclude`、`--parallel`、`--delete`、再試行設定がある（lftp man） | ランナーに lftp の導入が必要（`apt-get install lftp`）。パスワード入力を求められる挙動があり、鍵認証では設定にコツがいる（第 3.3 節） | **推奨** |
| rsync over ssh | 差分転送が強力。`--delete` と `--exclude`、`--dry-run` が使いやすい | サーバーが SFTP 専用だと動かない可能性が高い。**【未確認】**（公式の rsync 例は sshfs 経由と読める）。接続テストで確かめ、動いても推奨は変えない | 不採用（接続テストで動作を記録） |
| sftp バッチ（`sftp -b`） | OpenSSH 標準で追加導入が不要。確実に SFTP のみで動く | ディレクトリの再帰アップロードや差分判定が弱く、ディレクトリ作成や削除を自前で組む必要がある。`put -R` は全転送 | 予備（lftp が使えない場合）。接続テストの `ls` には使う |
| サードパーティ Action（`pressidium/lftp-mirror-action`、`SamKirkland/FTP-Deploy-Action` など） | 手軽。フォーラムに実例がある（公式ではない、Forum） | 秘密鍵を第三者のコードに渡すことになる（サプライチェーンリスク）。メンテナンス停止や侵害の影響を受ける。SamKirkland 版は「Not a Git project」エラーの報告あり（Forum） | **不採用**。使う場合は以下を守る |

サードパーティ Action を使う場合の条件【提案】: (1) 完全なコミット SHA で固定する（タグではなく。GH-security: 「Pin references to actions to a commit SHA」）、(2) 公式リポジトリ由来の SHA か確認する（フォーク不可）、(3) 秘密鍵を渡す job の権限を最小化し、Dependabot 等でも自動更新しない（更新は人が差分を確認）、(4) 秘密鍵を渡さずに済む構成（SSH 設定だけ自前）を優先。本仕様書では **GitHub 公式 Action（`actions/checkout`、`actions/setup-node`）以外は使わない**。これらも SHA 固定する。

#### 3.2 推奨と設計方針【提案】

**lftp mirror -R を、削除なし・全転送で使う。**

| 論点 | 方針 | 理由 |
| --- | --- | --- |
| 差分か全転送か | **全転送を基本とする**。ただし lftp の既定比較（サイズ・時刻）に任せる | CI の checkout では全ファイルの更新時刻が実行時刻になり、スプライトも毎回再生成される（003 §8 T-005 の検討事項 (a)）ため、差分判定は実質無効。総量は上限 15 MB 以内なので許容する。転送量が問題になったら、スプライトの決定的生成（T-009）と `--ignore-time` + サイズ比較、または内容ハッシュ比較を後から検討する |
| **サーバーにしかないファイルの削除** | **既定では削除しない（`--delete` を付けない）**。サーバー上にだけ残るファイル（`_ide_helper.php`、`bga-framework.d.ts`、TypeScript テンプレート（`package.json`、`rollup.config.mjs`、`tsconfig.json`、`src-disabled/`）、各 `README`）は、`--delete` を使わないのでそのまま残る（2026-10-14 の初期ファイルで確認） | Studio が生成した初期ファイル、`_ide_helper.php`（Studio が配置・更新）、将来 Studio が追加するファイルを誤って消さないため |
| 削除が必要なファイル（非推奨ファイルの除去、画像の差し替え） | `scripts/bga-sync/remote-delete.txt`（1 行 1 パス、`src/` 相対）に列挙し、転送後に `rm` する。存在しなくてもエラーにしない（冪等） | 意図したファイルだけを明示的に消す。画像の削除はコントロールパネルでの追加操作も必要（FileRef）。第 8 節に記載 |
| `--delete` を有効にする場合 | 今は有効にしない。将来有効にするなら、**除外リスト**（`--exclude`）に `_ide_helper.php`、Studio が生成するファイル、`misc/`、`.svn`（あれば）を必ず入れ、`--dry-run` の出力を人が確認してから。さらに削除対象を `modules/`・`img/` に限定する | 誤削除の影響が大きい。導入時の接続テストで、サーバー上のファイル一覧を取得してから判断する（第 4 節） |
| 転送順序 | 3 段階（2026-12-12 の I-29c で 4 段階に変更。下の追記を参照）: (1) `img/`、(2) `modules/` と `*.css`、(3) ルートの設定・スキーマ（`gameinfos.jsonc`、`gameoptions.jsonc`、`stats.jsonc`、`dbmodel.sql`、`gamepreferences.jsonc`）。lftp スクリプト内で `mirror` を順に実行する。**追記（2026-12-12、I-29c）**: `src/fonts/`（カード面の書体。BGA は `fonts` ディレクトリの書体を `@font-face` なしで使える。019 §4.4）を転送していなかった不具合を直した。段階は **img → fonts → modules → ルートのファイル**の 4 段階になった（書体は画像と同じく資源なので先に置く）。あわせて、`src/` の直下に転送の対象として知らないディレクトリ（`sync.sh` の `known_dirs` にないもの。隠しディレクトリも含む）があれば、転送を始める前にエラーで止める検査を足した（`dry-run`・`sync` 共通。ルート直下の `mirror` は再帰しないので、知らないディレクトリは黙って転送されないため）。新しいディレクトリを足すときは `known_dirs` と転送の段階の両方に足す。**確認（2026-12-13）**: 統合用のブランチで `dry-run` を実行した（run 49039433715、コミット 29bbb71）。転送の予定に `fonts` の 3 ファイル（`barlow-semi-condensed.woff2`・`barlow-semi-condensed-bold.woff2`・`barlow-semi-condensed.txt`）が入った。予定の件数は 122 | 画像が先にあれば、新しい JS・CSS が参照する画像が存在しない時間が最短になる。設定・スキーマは最後（部分失敗時に新設定と旧コードの組み合わせを避ける） |
| 失敗時の中途半端な状態 | 完全なアトミックにはできない（SFTP に一括置換の機構がない）。対処: (1) 転送前に lint と画像チェックで失敗しうる要因を排除、(2) 3 段階の順序で影響を小さく、(3) lftp の再試行（`net:max-retries 3`）、(4) 失敗したらワークフローを再実行（冪等）。Studio は開発環境なので、一時的な中途半端な状態は許容する | 本番ではないため、ブルー/グリーン切り替えのような仕組みは過剰 |
| 冪等性 | 同じコミットを何度同期しても同じ結果になる。`remote-delete.txt` の削除も存在確認不要。再実行・ロールバック（第 9 節）はこの性質に依存する | 失敗時の再実行を安全にするため |
| 並列度 | `--parallel=2`（公式例は 10 だが、同時接続の制限が**【未確認】**のため控えめにする。問題なければ引き上げ） | 安全側 |
| 権限ビット | `--no-perms` を付ける | ランナーの権限ビットを持ち込まない。サーバー側で拒否される場合の失敗を避ける |

#### 3.3 lftp の接続設定の骨子【提案】

実装者は以下を骨子にする。lftp の設定名は man（https://lftp.yar.ru/lftp-man.html ）で最終確認すること。

```bash
# ランナー上の一時ファイル（ログに出さない）
install -m 600 /dev/null "$RUNNER_TEMP/bga_key"
printf '%s\n' "$BGA_SSH_PRIVATE_KEY" > "$RUNNER_TEMP/bga_key"
printf '%s\n' "$BGA_SSH_KNOWN_HOSTS" > "$RUNNER_TEMP/bga_known_hosts"

lftp -c "
  set cmd:fail-exit yes
  set net:max-retries 3
  set net:timeout 30
  set sftp:auto-confirm no
  set sftp:connect-program 'ssh -a -x -i $RUNNER_TEMP/bga_key -o IdentitiesOnly=yes -o UserKnownHostsFile=$RUNNER_TEMP/bga_known_hosts -o StrictHostKeyChecking=yes -o BatchMode=yes'
  open -p $BGA_SFTP_PORT -u $BGA_SFTP_USER,dummy sftp://$BGA_SFTP_HOST
  mirror --reverse --no-perms --parallel=2 --verbose src/img /minimumjourney/img
  ...
"
```

- lftp は SFTP でパスワード欄が空だと入力を求めるため、ダミー値（`dummy`）を渡すのが定石。鍵認証が使われパスワードは送られない。**【未確認】** BGA のサーバーでその挙動になるかは接続テストで確かめる。
- `BatchMode=yes` で、鍵認証に失敗したときに対話を待ってジョブが固まるのを避ける。
- `-o StrictHostKeyChecking=yes` と `UserKnownHostsFile` で、固定したホスト鍵以外を拒否する。
- 終了処理で `shred`（または `rm -f`）により一時鍵を削除する。ホスト型ランナーは使い捨てだが、念のため。

### 4. 初回同期の手順

プロジェクトは作成済みで未デプロイ。サーバー上には Studio が生成した初期ファイルがある。**CI で初回同期をする前に、必ず初期ファイルを取り込む**（取り込まずに同期すると、新旧のファイルが混在して二重定義になりうる。003 のエッジケース）。

#### 4.1 初回だけ手動で行うことの一覧

| 順 | 作業 | 担当 | 時期 |
| --- | --- | --- | --- |
| 1 | 作者の SSH 鍵（RSA 4096 を 1 本、手元と CI で共用）を Studio に登録し、手元の SFTP クライアントを鍵に切り替える（第 7 節 手順 1〜4。2026-10-14 に完了） | 作者 | 実装タスクの着手前 |
| 2 | サーバー上の初期ファイルを一時ディレクトリへダウンロードして内容を確認する（下記 4.2） | 作者（または作者の手元でエージェント） | 同上 |
| 3 | **【実施済み（2026-10-14、`feat/src-skeleton`）。取り込んだ・取り込まなかったファイルの一覧は 003 第 2 節】** ダウンロードした初期ファイルを `src/` に取り込む PR を作る。非推奨ファイル（`states.inc.php`、`material.inc.php`、`*.action.php`、`*.view.php`、`*.tpl`）の扱いは 003 の方針（現行構成のみを採用。動作確認後に削除または空のスタブ）に従う。`_ide_helper.php` は取り込まない。名前空間・クラス名・JSON 拡張子は Studio の生成物に合わせる（003 の未確定事項 B の No.3〜5 に依存） | エージェント（作者承認） | 実装の最初 |
| 4 | ホスト鍵の取得・固定（第 2.4 節）、Secrets / Variables 登録（第 7 節 手順 3・6。2026-10-14 に完了） | 作者 | 実装タスクの前 |
| 5 | 接続テストのワークフローを実行（第 10 節の段階 1） | 作者（実行）、エージェント（実装） | 実装中 |
| 6 | 非推奨ファイルをサーバーから削除する場合は `remote-delete.txt` に列挙する（または SFTP で手動削除） | エージェント（作者承認） | 本番同期の前 |
| 7 | 初回の本番同期後、Studio 側の再読込・動作確認（第 8 節） | 作者 | 初回同期後 |

#### 4.2 初期ファイルのダウンロード

```bash
# 作者の手元。リポジトリの外の一時ディレクトリに取得する（誤ってコミットしない）
mkdir -p ~/tmp/bga-initial
lftp -c "
  set sftp:connect-program 'ssh -a -x -i ~/.ssh/bga_studio_rsa -o IdentitiesOnly=yes'
  open -p 2022 -u ZoneTsuyoshi,dummy sftp://1.studio.boardgamearena.com
  ls
  mirror /minimumjourney ~/tmp/bga-initial
"
find ~/tmp/bga-initial -type f | sort
```

- `ls` で `minimumjourney` フォルダが見えること（home 直下にあること）を確認する（sftp での確認は 2026-10-14 に済み）。
- 取得したファイル一覧は、第 12 節の【未確認】（初期ファイルの正確な一覧、003 の U3）の記録として PR に貼る。
- 取得物に認証情報が含まれていないことを確認してから取り込む。

### 5. ワークフロー仕様

#### 5.1 基本情報

| 項目 | 仕様【提案】 |
| --- | --- |
| ファイル | `.github/workflows/bga-sync.yml`（スクリプト本体は `scripts/bga-sync/sync.sh` に置き、ローカルでも `--dry-run` で試せるようにする） |
| 名前 | `BGA Studio Sync` |
| トリガー | `push`（`branches: [main]`、`paths` は下記）と `workflow_dispatch` |
| 実行環境 | `ubuntu-latest`（バージョンは実装時に固定を検討）。**【未確認】** ランナー IP からの接続可否（第 12 節） |

`push` の `paths`（変更があったときだけ同期する）:

```yaml
on:
  push:
    branches: [main]
    paths:
      - 'src/**'
      - 'data/cards/**'           # スプライトの原本
      - 'scripts/sprites/**'      # 生成スクリプト（T-009 でパスを確定）
      - 'scripts/bga-sync/**'     # 同期スクリプト自身
      - 'package.json'
      - 'package-lock.json'       # 画像ライブラリのバージョン変更
      - '.github/workflows/bga-sync.yml'
  workflow_dispatch:
    inputs:
      mode:
        description: 'test = ls のみ / dry-run = 転送せず差分表示 / sync = 本番'
        type: choice
        options: [test, dry-run, sync]
        default: dry-run
```

- 【提案】`docs/**`、`.github/workflows/` の他のファイルなどだけの変更では同期しない。
- `paths` の判定は、squash merge ではマージコミットの変更ファイルで行われる想定。**導入時に確かめる**（GH-events では `paths` の一般説明のみ確認、squash merge 固有の挙動は未確認）。

#### 5.2 lint の成功を前提にする方法

| 案 | 内容 | 評価 |
| --- | --- | --- |
| **A. 同一ワークフロー内で再利用ワークフローを呼ぶ（`needs`）** | 004 の lint を `workflow_call` 対応にし、`bga-sync.yml` の `lint` job で `uses:` して、`sync` job が `needs: lint` | **推奨**。同じコミットを同じ実行内で検証でき、`paths` の判定とも矛盾しない。lint の二重実行にはなるが数分程度 |
| B. `workflow_run` | lint ワークフローの完了後に起動し、`conclusion == 'success'` を条件に | `workflow_run` は既定ブランチ上のワークフローファイルだけが対象、成功・失敗に関わらず起動する（GH-events）。`paths` が使えず、`head_sha` の扱いが煩雑 |
| C. ブランチ保護に任せる | PR で lint が通らないとマージできないので、`main` は常に lint 通過済みとみなす | 管理者が保護を迂回した場合や、直接 push に弱い。004 が「`main` への push 時にも lint」を要求しているので、冗長な保証がない |

推奨は **A**。T-004 の実装に「lint ワークフローを `on: workflow_call` でも呼べるようにする」要件を申し送る（第 11 節）。A が難しければ C（ブランチ保護）＋ B を併用しない形で、`main` への push で同期前に最低限の検査（JSON 構文、画像上限）だけを同期ワークフロー内で再実行する。

#### 5.3 job と step の順序

> 2026-12-12 の追記（I-29b）: 改訂版の段階 5A からは、スプライトと背景は `src/img/` に**コミットする形**に変わった。CD は生成せず `npm run check:sprites` だけを行う。経緯と置き換えは第 14.3 節。以下は導入時（`main` の CD。5A の最後のマージまで有効）の記述。

1. `lint`（再利用ワークフロー）
2. `sync`（`needs: lint`、`environment: bga-studio`）:
   1. `actions/checkout`（SHA 固定、`persist-credentials: false`）
   2. `actions/setup-node`（バージョン固定）、`npm ci`
   3. **スプライト生成**（T-009 のスクリプト。`data/cards/` → `src/img/cards_*`）。**lint の後、転送の前**。生成物は `.gitignore` 対象で、コミットされない
   4. 画像上限チェック（1 枚 2 MB、総量 15 MB、4096×4096 px。004 のチェックを生成後の `src/img/` に対して実行。003 §8 T-004）
   5. `mode` に応じて、`test`（`ls` のみ）、`dry-run`（`mirror --dry-run`）、`sync`（本番）
   6. `remote-delete.txt` の削除（`sync` のときのみ）
   7. Job Summary に結果と手動操作チェックリストを出力（第 8 節）
   8. 一時鍵の削除（`if: always()`）

#### 5.4 運用パラメーター

| 項目 | 仕様【提案】 |
| --- | --- |
| concurrency | `group: bga-studio-sync`、**`cancel-in-progress: false`**。理由: 転送中のキャンセルは中途半端な状態を作る。既定動作で、待機中の古い実行は最新の 1 件に置き換わる（GH-concurrency: 「any existing `pending` job or workflow in the same concurrency group will be canceled」）ので、最新のコミットが最終的に同期される。`queue: max` は不要 |
| environment | `bga-studio`。Secrets / Variables をここに置く（GH-environments: 環境の Secrets は当該環境を使う job だけが参照できる）。**デプロイ先ブランチを `main` に限定**する。**必須レビュアーは設定しない**（作者 1 人で毎回承認するのは手間で、自分自身の承認を防ぐオプションとも相性が悪い）。private リポジトリで環境を使うには GitHub Pro / Team 以上が必要（GH-environments: 「Users with GitHub Free plans can only configure environments for public repositories」）。**契約を作者に確認**（未確定事項 No.3） |
| permissions | ワークフロー全体は `permissions: {}`（または `contents: read`）。`sync` job は `contents: read` のみ。`GITHUB_TOKEN` に書き込み権限は与えない（GH-security: 最小権限） |
| タイムアウト | `lint` は 004 に従う。`sync` は `timeout-minutes: 15`。lftp の `net:timeout 30`（秒）、`net:max-retries 3` |
| リトライ | lftp 内の再試行に加え、同期ステップが失敗したら**1 回だけ**自動で再実行する（冪等のため安全）。それでも失敗したら job を失敗にする。lint の失敗は再試行しない |
| 失敗時の通知 | GitHub が標準で、失敗した実行の起動者へメールを送る（リポジトリ所有者の通知設定による）。追加の仕組み（Issue 自動作成、Slack 等）は作らない。Job Summary に失敗した段階を記載する |
| ログの注意 | (1) `set -x` を使わない。(2) 秘密鍵を `echo` しない（`printf` でファイルへ）。(3) 秘密鍵をビルド引数・JSON・環境変数の連結で扱わない（GH-security: 構造化データや変換した値は自動マスクされにくい）。(4) lftp の `debug` を有効にしない（認証情報の断片が出うる）。(5) ホスト・ユーザーが Secrets の場合、ログの該当文字列は `***` に置き換わる。(6) 環境変数 `BGA_SSH_PRIVATE_KEY` は鍵を書き出す step だけに渡す |
| fork からの PR | `pull_request_target` は使わない。同期ワークフローは PR で起動させない |

#### 5.5 PR ブランチからの手動同期【提案】

> 2026-12-12 の追記: 改訂版 5A の統合ブランチについては、第 14 節が例外として手動同期を許す（実装後はそちらが優先）。以下は導入時の記録。

- 動作確認のために PR ブランチを Studio へ同期したい場面はある（Studio でしか確認できないため。003 §7）。ただし**同一のプロジェクトフォルダへの上書き**であり、後勝ちになる。`main` の同期との競合、PR 同士の競合が起きる。
- 初期導入では**許可しない**。`environment: bga-studio` を `main` 限定にすることで技術的に防ぐ（`workflow_dispatch` を PR ブランチで実行しても環境のブランチ制限で拒否される）。
- 必要になったら、別の環境 `bga-studio-preview`（必須レビュアーに作者を設定。同じ Secrets を登録）を作り、`workflow_dispatch` で `ref` を指定できるようにする。その場合の約束: 一度に 1 ブランチだけ。作業が終わったら `main` を再同期して元に戻す。Job Summary に「ブランチ `<name>` を同期しました。main に戻すには main を再同期」と表示。
- ブランチ同期でも生成ステップを必ず通す（スプライトはコミットされないため。003 §8）。

### 6. Secrets / Variables

登録場所（実際はリポジトリ単位）: GitHub リポジトリ Settings → Environments → `bga-studio`（環境の Secrets / Variables）。環境が使えない場合は Settings → Secrets and variables → Actions（リポジトリ単位）。値はこの仕様書に書かない。**導入時の実装（`bga-sync.yml`）は、プランが未確認のため、リポジトリ単位の登録を既定とし、`environment: bga-studio` はコメントアウトして残している**（環境が使えると確認できたら有効化し、登録先を環境へ移す。どちらの場合も `main` 限定は `if: github.ref == 'refs/heads/main'` でも担保している）。

| 名前 | 種別 | 内容 | 備考 |
| --- | --- | --- | --- |
| `BGA_SSH_PRIVATE_KEY` | Secret | SSH 秘密鍵 `~/.ssh/bga_studio_rsa` の全文（`-----BEGIN ... PRIVATE KEY-----` から最終行まで、改行を保持） | パスフレーズなし。手元と共用 |
| `BGA_SFTP_USER` | Secret | SFTP のユーザー名（`ZoneTsuyoshi`。Web ログイン名の `ZoneTsuyoshi0` ではない） | CLAUDE.md の「SFTP 情報は Secrets のみ」に従い Secret とする（未確定事項 No.2） |
| `BGA_SFTP_HOST` | Variable | `1.studio.boardgamearena.com` | 公式ドキュメントに公開されている値。Secret にするとログの該当部分が `***` になり調査しにくい。方針を CLAUDE.md に合わせて Secret にしてもよい（No.2） |
| `BGA_SFTP_PORT` | Variable | `2022` | 同上（Secret にすると、ログの「2022」が全て伏字になる） |
| `BGA_REMOTE_DIR` | Variable | `/minimumjourney` | 同上 |
| `BGA_SSH_KNOWN_HOSTS` | Variable | 第 2.4 節で取得した `known_hosts` の行 | 公開情報。改ざんされないよう、環境の Variables を編集できる人を作者のみにする |

- **登録状況（2026-10-14）**: 上の 6 つは全て登録済み。**リポジトリ単位**で登録しており、Environments は使っていない。値は第 7 節 手順 6 の表のとおり。
- 003 の暫定案（`BGA_SFTP_HOST` 等を Secrets に置く）から、公開情報を Variables に分けた点を変更している。作者が CLAUDE.md の規則 7 を文字どおり適用したい場合は、全て Secrets に置いてよい（実装は `secrets.*` を `vars.*` に替えるだけ）。
- 秘密鍵は Secrets のみ。リポジトリ・Issue・PR・ログ・仕様書には書かない。004 の「認証情報混入チェック」が秘密鍵のヘッダー（`BEGIN OPENSSH PRIVATE KEY` など）を検知する（003 §8 T-004）。

### 7. 作者が行う準備手順

実装タスクの着手前に、リポジトリオーナー（作者）が行う。**順序を守ること**（鍵を登録した瞬間にパスワード認証が無効になる。第 2.1 節）。手順 1〜4 と 6 は 2026-10-14 に完了している。

#### 7.1 前提: SSH 鍵とは

- SSH 鍵は**秘密鍵と公開鍵の 1 組**でできている。
  - **秘密鍵**: 接続する側が持つ「合鍵」。他人や GitHub のリポジトリ・チャット・Issue に絶対に渡さない。
  - **公開鍵**（ファイル名が `.pub`）: 接続される側（BGA Studio）に登録する「錠前」。見られても困らない。
- 鍵は**作者の Mac で作る**。GitHub の画面で作るものではない。Studio のコントロールパネルで作るものでもない。
- CI（GitHub Actions）は、Mac で作った秘密鍵を GitHub の Secrets に預けて使う。Secrets は一度登録すると画面では中身を見られず、ワークフローの実行中だけ使われる。
- 公開鍵のほうは Studio に登録する。GitHub に登録するのは**秘密鍵**であり、公開鍵ではない点に注意。

**ユーザー名とパスワードの区別**（2026-10-14 の実機確認。第 2.1 節）:

| 名前 | 使う場所 | 備考 |
| --- | --- | --- |
| `ZoneTsuyoshi` | **SFTP のユーザー名**（開発者登録メールの「SFTP user」） | CI の `BGA_SFTP_USER` もこれ |
| `ZoneTsuyoshi0`〜`ZoneTsuyoshi9` | Studio の Web 画面へのログイン用テストアカウント | SFTP では使えない |
| SFTP 用パスワード | 開発者登録メールに記載。BGA の通常のログインパスワードとは別物 | 鍵を登録すると SFTP のパスワード認証は無効になる。リポジトリに書かない |
| DB（phpMyAdmin）用のユーザー名・パスワード | 開発者登録メールに記載。SFTP とは別 | 同期では使わない。リポジトリに書かない |

#### 7.2 鍵は RSA 4096 を 1 本、手元と CI で共用する

2026-10-14 の実機確認で、鍵の登録画面は入力欄が 1 つとアップロードボタンだけで、複数登録できるか分からなかったため、**1 本を手元と CI で共用する**形にした（未確定事項 No.4）。

```text
作者の Mac
  秘密鍵 ~/.ssh/bga_studio_rsa      ─ 手元の接続に使い、同じ中身を GitHub の Secrets にも預ける
  公開鍵 ~/.ssh/bga_studio_rsa.pub  ─ Studio に登録（1 本のみ）
```

- 秘密鍵は Mac と GitHub の両方にあるので、`chmod 600` を守り、バックアップ先にも注意する。パスフレーズはなし（CI が入力できないため）。
- 先に作った ed25519 の 2 組（`~/.ssh/bga_studio`、`~/.ssh/bga_studio_ci`）は使わず、削除済み。
- **将来案**: 複数の鍵を登録できると確認できたら、手元用と CI 用の 2 組に分ける（CI 用の鍵が漏れたときに、手元用を変えずに差し替えられる）。登録画面は登録済みの鍵を表示しないため、確認するには 2 本目を登録して両方で接続を試す必要がある（1 本目が置き換えられても、共用鍵を再登録すれば戻せる）。

> 前提: Studio のコントロールパネル https://studio.boardgamearena.com/controlpanel にログインできること。

#### 7.3 手順

各手順の冒頭に「どこで行うか」を書く。**認証に失敗を繰り返すと接続を切られる**（第 2.1 節）ので、うまくいかないときは続けて試さず、原因を確かめてからやり直す。

##### 手順 1. 鍵を作る（作成済みのため、作り直すときだけ）

**場所: Mac のターミナル。**

```bash
mkdir -p ~/.ssh && chmod 700 ~/.ssh

# RSA 4096、パスフレーズなし（-N ""）。CI は人がパスフレーズを入力できないため
ssh-keygen -t rsa -b 4096 -N "" -C "bga-studio-minimumjourney" -f ~/.ssh/bga_studio_rsa
```

- 同名のファイルがあると上書きの確認が出る。**既存の鍵を上書きすると元に戻せない**ので、作り直すとき以外は実行しない。
- `ls ~/.ssh/bga_studio_rsa*` で 2 つのファイル（`bga_studio_rsa`、`bga_studio_rsa.pub`）があれば作成済み。
- 公開鍵（`.pub`）だけが外に出してよいファイル。秘密鍵（拡張子なしのほう）は**絶対にリポジトリ内に置かない**。
- ed25519 が使えるかは未確認（第 12 節 C2）。RSA は接続できたため、これを使う。

##### 手順 2. 公開鍵を Studio に登録する

**場所: Mac のターミナル → ブラウザ（コントロールパネル）。**

1. Mac のターミナルで、公開鍵をクリップボードにコピーする（画面には出さなくてよい）。

   ```bash
   pbcopy < ~/.ssh/bga_studio_rsa.pub
   ```

2. ブラウザで https://studio.boardgamearena.com/controlpanel を開き、「Upload your SSH public key」の入力欄を**空にして**（見本の `ssh-rsa ...` が入っているため）貼り付け、Upload を押す。
3. 貼るのは **`.pub` の中身の 1 行だけ**。秘密鍵（`.pub` が付かないほう）を貼らない。2 行以上まとめて貼らない（ed25519 を 2 行貼ったときは接続できなかった）。
4. 鍵を登録すると、**パスワード認証は自動で無効になる**（第 2.1 節）。以後は鍵でしか接続できない。
5. **登録済みの鍵は画面に表示されない**。登録できたかは、手順 4 の接続で確かめる。

##### 手順 3. ホスト鍵を取得して確認する（接続先が本物かを固定する）

**場所: Mac のターミナル。**

「ホスト鍵」はサーバーの身元を示す鍵。最初に控えておくと、あとで偽のサーバーに接続させられても気付ける。BGA は公式にフィンガープリント（ホスト鍵の指紋）を公開していないため、**複数の回線で同じ結果になること**を確認して代わりにする（第 2.4 節）。

```bash
# (a) ホスト鍵を取得して保存する（rsa・ecdsa・ed25519 の 3 本が得られる）
ssh-keyscan -p 2022 1.studio.boardgamearena.com > ~/bga_known_hosts.txt

# (b) フィンガープリントを表示して控える
ssh-keygen -lf ~/bga_known_hosts.txt

# (c) 手元の known_hosts にも追記する（手元用の接続確認で使う）
cat ~/bga_known_hosts.txt >> ~/.ssh/known_hosts
```

- 取得した行は `[1.studio.boardgamearena.com]:2022 ssh-ed25519 AAAA...` の形になる（ポートを指定したため角括弧付き）。
- 2026-10-14 時点の ed25519 の指紋は `SHA256:3UdM70K1ICn3gsVq20UwvnfIJ6TIR3R9f3byC2WgX4g`（第 2.1 節）。(b) の出力と見比べ、別の回線でも同じ値になることを確認する。一致しなければ中間者の疑いがあるため、先に進まずに相談する。
- `~/bga_known_hosts.txt` の中身は、手順 6 で GitHub の Variables `BGA_SSH_KNOWN_HOSTS` に登録する。ホスト鍵は公開情報なので Secrets にしなくてよい。
- **CI の実行中に `ssh-keyscan` した結果をそのまま信頼しない**（毎回取り直すと偽サーバーを検知できない）。

##### 手順 4. 接続を確認する

**場所: Mac のターミナル。** ユーザー名は開発者登録メールの「SFTP user」（`ZoneTsuyoshi`。`ZoneTsuyoshi0` ではない）。

```bash
sftp -P 2022 -i ~/.ssh/bga_studio_rsa -o IdentitiesOnly=yes ZoneTsuyoshi@1.studio.boardgamearena.com
# sftp> ls
# sftp> exit
```

- **成功**: `sftp>` というプロンプトが出て、`ls` で `minimumjourney` が見える（2026-10-14 に確認済み）。
- **失敗**: `Permission denied (publickey)` と出る場合は、「7.4 困ったとき」を参照。**失敗を繰り返さない**（「too many authentication failures」で切断される）。
- 登録直後に接続できない場合は、数分待ってからもう一度試す（反映の遅延は未確認。C13）。

##### 手順 5. 手元用の `~/.ssh/config` を設定する（任意）

**場所: Mac のターミナル（エディタで `~/.ssh/config` を開く）。** 設定すると毎回のオプション指定が不要になる。

```text
Host bga-studio
  HostName 1.studio.boardgamearena.com
  Port 2022
  User ZoneTsuyoshi
  IdentityFile ~/.ssh/bga_studio_rsa
  IdentitiesOnly yes
```

設定後は `sftp bga-studio` で接続できる。この設定には秘密鍵の中身は含まれない（置き場所を書いているだけ）。

##### 手順 6. GitHub に登録する（2026-10-14 に完了済み）

**場所: Mac のターミナル（`gh` コマンド）、または GitHub の画面。** どちらか一方でよい。**登録済みなので、やり直すとき（鍵やホスト鍵の更新など）だけ行う。**

登録済みの内容（第 6 節）:

| 名前 | 種別 | 値 |
| --- | --- | --- |
| `BGA_SSH_PRIVATE_KEY` | Secret | `~/.ssh/bga_studio_rsa`（**秘密鍵**）の全文 |
| `BGA_SFTP_USER` | Secret | `ZoneTsuyoshi` |
| `BGA_SFTP_HOST` | Variable | `1.studio.boardgamearena.com` |
| `BGA_SFTP_PORT` | Variable | `2022` |
| `BGA_REMOTE_DIR` | Variable | `/minimumjourney` |
| `BGA_SSH_KNOWN_HOSTS` | Variable | 手順 3 の `~/bga_known_hosts.txt` の中身（3 本のホスト鍵の行） |

登録場所はリポジトリ単位（Settings → Secrets and variables → Actions）。Environments は使っていない。Environments（Pro / Team 以上の private、または public リポジトリ）が使える場合は、Settings → Environments → `bga-studio` に登録してもよい。その場合は `.github/workflows/bga-sync.yml` の `# environment: bga-studio` のコメントを外す（未確定事項 No.3）。

**A. `gh` コマンドで登録し直す（秘密鍵の中身が画面に出ない）**

```bash
cd ~/Developments/minimum-journey-bga   # リポジトリのフォルダ

# 秘密鍵: ファイルからそのまま読み込む（< は「ファイルの中身を入力にする」。画面には出ない）
gh secret set BGA_SSH_PRIVATE_KEY < ~/.ssh/bga_studio_rsa

# ユーザー名: 実行後に値の入力を求められる（入力は画面に表示されない）。ZoneTsuyoshi と入力する
gh secret set BGA_SFTP_USER

# Variables
gh variable set BGA_SFTP_HOST --body "1.studio.boardgamearena.com"
gh variable set BGA_SFTP_PORT --body "2022"
gh variable set BGA_REMOTE_DIR --body "/minimumjourney"
gh variable set BGA_SSH_KNOWN_HOSTS < ~/bga_known_hosts.txt

# 登録の確認（名前だけが表示される。値は表示されない）
gh secret list
gh variable list
```

Environments に登録する場合は、各コマンドに `--env bga-studio` を付ける。

**B. GitHub の画面で登録し直す**

1. ブラウザでリポジトリを開き、Settings → Secrets and variables → Actions を開く。
2. Secrets タブ → 該当の Secret を更新（または New repository secret）。秘密鍵の全文は Mac のターミナルで `pbcopy < ~/.ssh/bga_studio_rsa` を実行するとクリップボードに入る（画面には出ない）。`-----BEGIN OPENSSH PRIVATE KEY-----` などの開始行から終了行まで、改行を含めてそのまま貼る。
3. Variables タブで上の表の 4 つを更新する。`BGA_SSH_KNOWN_HOSTS` は `pbcopy < ~/bga_known_hosts.txt` でコピーして貼る。
4. 貼り付けたあと、クリップボードに秘密鍵が残るので、別の文字列をコピーして上書きしておく。

##### 手順 7. 接続テストを実行する

**場所: GitHub の画面（ブラウザ）。** `bga-sync.yml` が `main` にマージされた後に行う。

1. リポジトリの Actions タブを開く。
2. 左の一覧から **BGA sync** を選ぶ。
3. 右上の **Run workflow** を押し、Branch は `main`、**mode は `test`** を選んで Run workflow。
4. 実行が終わったら、実行の画面の Summary に接続テストの結果（ホーム、`/minimumjourney`、`/minimumjourney/` の一覧）が出ている。`minimumjourney` フォルダの中身が見えれば成功。
5. 「未設定のためスキップ」と出た場合は、手順 6 の登録が足りない（スキップされた名前が表示される）。
6. 結果（ランナーからの接続、末尾スラッシュの有無など）を PR に記録する（第 12 節 C3〜C6）。複数鍵と ed25519（C1、C2）は、2 本目の鍵を登録して試すときに確かめる。

#### 7.4 困ったとき

| 状況 | 症状 | 対処 |
| --- | --- | --- |
| 接続が拒否される | `Permission denied (publickey)` | (1) ユーザー名が正しいか（SFTP のユーザー名は開発者登録メールの「SFTP user」で、`ZoneTsuyoshi`。Web ログイン用の `ZoneTsuyoshi0` ではない）。(2) Studio に登録した公開鍵が、使っている秘密鍵と対応しているか。`ssh-keygen -y -f ~/.ssh/bga_studio_rsa` の出力が、登録した `.pub` の 1 行（コメントを除く部分）と一致するか。(3) 貼り間違い（途中の改行、秘密鍵を貼った、2 行以上貼った）がないか。登録画面は登録済みの鍵を表示しないので、貼り直して確かめる。(4) 登録直後なら数分待つ。それでもだめなら欄を空にして公開鍵を貼り直す（上書き）。失敗を繰り返すと切断されるので、間隔を空ける。解決しない場合は BGA のフォーラム／サポートに相談する（**【未確認】** パスワード認証を再び有効にする公式手順は不明、C12） |
| ホスト鍵が一致しない | `REMOTE HOST IDENTIFICATION HAS CHANGED` や `Host key verification failed` | 偽のサーバーか、サーバー移行の可能性がある。**自動では回避しない。** 別の回線で手順 3 をやり直してフィンガープリントを確認し、正当なら `~/.ssh/known_hosts` から古い行を `ssh-keygen -R "[1.studio.boardgamearena.com]:2022"` で消して追記し直し、GitHub の Variables `BGA_SSH_KNOWN_HOSTS` を更新する |
| パスワードを入れても弾かれる | パスワードを入力しても拒否される | (1) ユーザー名（開発者登録メールの「SFTP user」。`ZoneTsuyoshi`）と、SFTP 専用パスワード（BGA の通常のログインパスワードや DB 用のパスワードとは別）を確認する。(2) 鍵を登録済みなら、パスワード認証は無効になっているので鍵で接続する |
| 鍵を複数登録したい | — | 現在は **RSA 4096 の 1 本を手元と CI で共用**している（2026-10-14）。複数登録できるかは未確認。複数登録できると確認できたら、手元用と CI 用の 2 組に分ける（CI 用の鍵だけ差し替えられるようになる）。2 本目を登録して、片方でも接続できなくなったら、共用鍵を貼り直して戻す。パスフレーズなしの秘密鍵が Mac と GitHub の両方にあるので、`chmod 600`、バックアップ先に注意する |
| パスワード認証に戻したい | — | **【未確認】** 公式の手順は不明（C12）。コントロールパネルに鍵の削除や取り消しの項目があるか画面で確認し、なければ BGA のサポートに問い合わせる。鍵を登録した状態を前提に運用する |
| GitHub に貼った秘密鍵の形式が壊れた | CI で `BGA_SSH_PRIVATE_KEY の形式が不正です`、`error in libcrypto`、`invalid format` | `gh secret set BGA_SSH_PRIVATE_KEY < ~/.ssh/bga_studio_rsa` で再登録する（ファイルから読むと改行が保たれる）。画面から貼る場合は `pbcopy < ~/.ssh/bga_studio_rsa` を使い、前後に余計な空白を入れない |
| 鍵の漏えいが疑われる | — | 鍵を作り直し（手順 1。ファイル名を変える。共用なので手元も CI も同時に切り替わる）、Studio の公開鍵を差し替え（手順 2）、GitHub の Secret を更新（手順 6）し、古い鍵を削除する |
| 鍵を登録する前にパスワードで作業していた | 鍵の登録直後からパスワードで接続できない | 手順 4 の鍵での接続に切り替える。登録した鍵が間違っていた場合は、正しい公開鍵を再度アップロード（上書き）する |
| ワークフローが「未設定のためスキップ」になる | Actions のログに警告が出て、何も接続しない | 表示された名前の Secrets / Variables を手順 6 で登録する |

### 8. 同期後に Studio 側で必要な手動操作

CI が転送しても、Studio 側の再読込は人手が必要（自動化できる公式手段は確認できなかった。003 §6 U8）。

#### 8.1 変更したファイル種別ごとのチェックリスト

出典: FileRef https://en.doc.boardgamearena.com/Studio_file_reference 、FirstSteps（Control Panel）、gameinfos https://en.doc.boardgamearena.com/Game_meta-information:_gameinfos.jsonc 。

| 変更したファイル | 同期後に必要な操作 | 区分 |
| --- | --- | --- |
| `dbmodel.sql` | **進行中のゲームを破棄して、新しくゲームを開始（再起動）する**。本番公開後は DB 移行（`upgradeTableDb`）が必要 | 【確認】FileRef |
| `gameinfos.jsonc` | コントロールパネルの「Reload game informations」 | 【確認】003 の gameinfos ページ参照 |
| `gameoptions.jsonc`（`.json`）、`gamepreferences.jsonc` | コントロールパネルで該当の再読込（「Reload game options configuration」など。正式な名称は画面で確認） | 【確認】FileRef（「special reloading using control panel」）。ボタン名は【未確認】 |
| `stats.jsonc`（`.json`） | コントロールパネルで該当の再読込（統計の再読込） | 【確認】FileRef。ボタン名は【未確認】 |
| `modules/js/Game.js` | 開いているゲーム画面を再読込（F5）。**他のブラウザタブは手動で再読込**（Tools） | 【確認】FileRef、Tools |
| `minimumjourney.css` | 強制再読込（Ctrl+F5 / Cmd+Shift+R） | 【確認】FileRef |
| `modules/php/**`（`Game.php`、状態クラスなど） | 新しいゲームの開始、または進行中のゲームの再読込。状態クラスの `id` や遷移を変えた場合は、進行中のゲームを破棄して新規開始 | 【提案】（公式に明示なし）。動作確認で確かめる |
| `img/` の追加・変更（ゲーム箱・アイコン以外） | 通常は即時反映。キャッシュ消去が必要な場合あり | 【確認】003 §5 |
| `img/` のゲーム箱・アイコン画像 | コントロールパネルの「Reload game box image」 | 【確認】003 §5（FAQ） |
| `img/` の**ファイルを削除**した | コントロールパネルでの追加操作が必要（FileRef: 「deleting files require extra actions from control panel」）。具体的な操作は【未確認】 | 【確認】FileRef |
| スプライトの再生成・差し替え | 通常は即時反映。旧ファイル名が残るのでスプライトのファイル名を変えたら `remote-delete.txt` に旧名を追加し、上記の削除操作 | 【提案】 |
| 非推奨ファイルの削除（`states.inc.php` など） | `remote-delete.txt` で削除後、新規ゲームで起動できることを確認 | 【提案】 |
| いずれの変更後も | 1 回、Express Start で新しいゲームを開始して動作確認。「Commit my modifications now」（Studio 内蔵 SVN）は任意（第 9 節） | 【提案】 |

#### 8.2 ワークフローのサマリーに「今回必要な手動操作」を自動表示する案【提案】

`sync` job の最後に、同期したコミットの変更ファイル（`git diff --name-only ${{ github.event.before }} ${{ github.sha }}`）から、必要な操作を `$GITHUB_STEP_SUMMARY` に書き出す。`workflow_dispatch` 時や `before` が使えない場合（新規ブランチ、強制 push）は「全項目を確認」のチェックリストを出す。

```bash
# scripts/bga-sync/summary.sh の骨子
changed="$(git diff --name-only "$BEFORE" "$AFTER" -- src/)"
{
  echo "## 今回必要な Studio 側の手動操作"
  grep -q '^src/dbmodel.sql$'          <<<"$changed" && echo "- [ ] dbmodel.sql 変更: 進行中のゲームを破棄して新規開始"
  grep -q '^src/gameinfos.jsonc$'      <<<"$changed" && echo "- [ ] gameinfos 変更: コントロールパネルで Reload game informations"
  grep -qE '^src/(gameoptions|gamepreferences)\.' <<<"$changed" && echo "- [ ] オプション/設定 変更: コントロールパネルで再読込"
  grep -q '^src/stats\.'               <<<"$changed" && echo "- [ ] 統計 変更: コントロールパネルで再読込"
  grep -q '\.css$'                     <<<"$changed" && echo "- [ ] CSS 変更: ブラウザで強制再読込"
  grep -q '^src/modules/js/'           <<<"$changed" && echo "- [ ] JS 変更: 全タブを再読込"
  # 削除された画像（git diff --diff-filter=D の src/img/）があれば、コントロールパネルでの削除操作を表示
} >> "$GITHUB_STEP_SUMMARY"
```

- 手動操作が不要なら「手動操作なし」と表示する。
- スプライトは生成物でコミットされない。スプライトの内容が変わったか（原本 `data/cards/` や生成スクリプトの変更）も判定に含める。

### 9. 運用

| 論点 | 方針【提案】 |
| --- | --- |
| ロールバック | 戻したいコミットを `git revert` した PR を `main` に入れる（履歴を残す）。急ぐ場合は `workflow_dispatch` で `ref` を指定して再同期できるようにしてもよいが、初期導入では許可しない（第 5.5 節）ため、revert の PR で行う。同期は冪等なので、戻すコミットも同じ手順で転送される。**ただしサーバーにあって `src/` に無いファイルは戻らない**（削除しない方針）。`remote-delete.txt` で削除したものは、戻すと再アップロードされる |
| Studio 側での直接編集 | **禁止**。次の同期で上書きされる（全転送のため）。やむを得ず Studio 側で試す場合は、同じ内容を直ちに GitHub に反映する |
| 直接編集の検知 | 手動実行用の `drift-check` モード（`workflow_dispatch` の `mode`）を追加できる: サーバーを一時ディレクトリにダウンロードして `src/` とバイト比較し、差分のあるファイル名だけを Summary に出す（`_ide_helper.php`、非推奨で残したファイルなどは除外リストで無視）。定期実行はしない（Studio への負荷と、失敗通知のノイズを避ける）。導入は段階 3 以降の任意 |
| Studio 内蔵の SVN との関係 | Studio には内蔵 SVN があり、コントロールパネルの「Commit my modifications now」でサーバー上の現在のファイルをコミットできる（FirstSteps、Tools。外部の GitHub 併用を推奨）。**SVN のコミットは GitHub の履歴と独立**する。運用: GitHub が正、SVN は Studio 側の保険（マイルストーン時に作者が手動でコミット）。SVN から GitHub への逆同期はしない。SVN の履歴から復元する場合は、復元結果を GitHub に PR で反映してから再同期する |
| 秘密鍵のローテーション | 年 1 回、または漏えいが疑われるとき。第 7 節の手順 1・2・6 を繰り返し、公開鍵を差し替える（1 本共用のため、手元と CI が同時に切り替わる） |
| 権限 | 環境 `bga-studio` の Secrets / Variables を編集できる人は作者のみ |

### 10. 段階導入

実装は 3 段階で、各段階を別の PR とし、作者が結果を確認してから次に進む（CLAUDE.md の「1 タスク = 1 PR」に従い、実装タスクを分ける）。

| 段階 | 内容 | 完了条件 |
| --- | --- | --- |
| 1. 接続テスト | `workflow_dispatch` のみのワークフロー。鍵と `known_hosts` を設定し、`ls /minimumjourney`（`sftp -b` または lftp）を実行して、一覧を Summary に出す。**書き込みはしない**。第 12 節の【未確認】項目のうち接続に関するものを確認し、結果を PR に記録 | `ls` が成功する。複数鍵、ed25519、ランナー IP、`/minimumjourney` と `/minimumjourney/` の違い、rsync の可否が分かる |
| 2. dry-run | `mode: dry-run` を追加。lint とスプライト生成、画像チェックまで実行し、`lftp mirror --dry-run` で転送予定のファイル一覧を Summary に出す。**サーバーは変更しない** | 転送予定の一覧が想定どおり。サーバーにしかないファイルが触られないことを確認 |
| 3. 本番同期 | `push` トリガーと `mode: sync` を有効化。`remote-delete.txt`、手動操作サマリー（第 8.2 節）を追加。初回の `src/` 取り込み（第 4 節）が済んでいること | `main` へのマージで同期が成功し、Express Start でゲームが起動する |

- 段階 1・2 の間は `push` トリガーを入れない。
- 段階 3 の最初の同期は、作者が見ている状態で `workflow_dispatch` で実行し、成功を確認してから `push` トリガーを有効にする。

### 11. 後続への申し送り

#### T-004（CI lint）

- lint ワークフローを `on: workflow_call` でも呼べるようにする（第 5.2 節 案 A）。
- 画像上限チェック（1 枚 2 MB、総量 15 MB、4096×4096 px）を、スプライト生成後の `src/img/` に対して実行できる形で用意する。
- 認証情報混入チェックに `BEGIN OPENSSH PRIVATE KEY` などを含める。

#### T-009（スプライト生成）

> 2026-12-12 の追記（I-29b）: 5A からは、スプライトと背景は `.gitignore` から外してコミットし、CD は `check:sprites` だけを行う（第 14.3 節、019 §2.3）。以下は導入時の申し送りで、`main` の CD は 5A の最後のマージまで生成のままである。

- 接続点: 同期ワークフローが、`npm ci` の後・転送の前に、**1 つのコマンド**（例: `npm run build:sprites`）で `data/cards/` → `src/img/cards_*` を生成できること。終了コードで成否が分かること。
- 決定的な生成（同じ原本から同じバイト列。画像ライブラリのバージョン固定、メタデータ出力の抑制）にして、将来の差分転送に備える。
- 生成物は `.gitignore`。ファイル名を変更した場合は、旧名を `scripts/bga-sync/remote-delete.txt` に追加し、第 8 節の画像削除の操作を行う。
- `push` の `paths` に生成スクリプトと依存定義のパスを追加する（第 5.1 節）。

#### 実装タスク（本仕様書の承認後）

- `.github/workflows/bga-sync.yml`、`scripts/bga-sync/sync.sh`、`summary.sh`、`remote-delete.txt`（空で作成）
- 段階 1 → 2 → 3 の順に別 PR。段階 1 の前に作者の準備（第 7 節）が済んでいること
- 全ての Action を SHA 固定。lftp は `apt-get install` 後に `lftp --version` をログに残す
- 003 の Q3〜Q5（初期ファイルの取り込み・名前空間・拡張子）の回答待ち。第 4 節の取り込みは実装の前提

### 12. 導入時の接続テストで確かめる項目（【未確認】一覧）

| No. | 項目 | 確認方法 | 結果の影響 |
| --- | --- | --- | --- |
| C1 | 複数の SSH 公開鍵を登録できるか | 2 本目を登録して両方で接続（第 7.2 節） | **未確認**（2026-10-14 時点）。1 本を共用して運用中。複数登録できれば手元用と CI 用の 2 組に移行 |
| C2 | ed25519 が使えるか | ed25519 の鍵を 1 本だけ、正しいユーザー名で登録して接続 | **未確認**（2026-10-14 時点。ed25519 を 2 行貼ったときは接続できなかったが、ユーザー名も誤っていたため切り分けられていない）。RSA 4096 は**確認済み**（接続成功） |
| C3 | GitHub-hosted runner の IP から接続できるか | 段階 1 | 不可なら self-hosted runner か運用の見直し（作者に相談） |
| C4 | lftp の鍵認証（ダミーパスワード、`connect-program`）が動くか | 段階 1 | 動かなければ `sftp -b` で実装 |
| C5 | rsync が使えるか | 段階 1（`rsync --dry-run`） | 使えても本仕様書は lftp 推奨を変えない（差分転送が必要になったときの選択肢） |
| C6 | `remotePath` の末尾スラッシュの有無で挙動が変わるか | 段階 1 | 変わる場合はどちらかに固定 |
| C7 | 初期ファイルの正確な一覧、`_ide_helper.php` の位置、`.svn` 等の隠しファイルの有無 | 第 4.2 節 | `--delete` を有効にしないため影響は小さい |
| C8 | 同時接続数・帯域の制限、`--parallel` の上限 | 段階 2〜3 | 超えたら 1 に下げる |
| C9 | ホスト鍵のフィンガープリントの公式な出典 | BGA サポート／フォーラム | 公式な出典は未確認。実機で取得した値（第 2.1 節）を、複数回線の一致確認で固定する。**ホスト鍵 3 本の取得は確認済み**（2026-10-14） |
| C10 | `push` の `paths` が squash merge で期待どおり動くか | 段階 3 の最初のマージ | 動かなければ `paths` を外し全 `main` push で同期 |
| C11 | 各再読込ボタンの正式名称、画像削除の具体的操作、`modules/php` 変更後の再読込要否 | 初回同期後に作者が確認 | 第 8.1 節を更新 |
| C12 | 鍵登録の取り消し・パスワード認証の再有効化の方法 | コントロールパネルの画面確認 | 復旧表（第 7 節）を更新 |
| C13 | 鍵がサーバー側で有効になるまでの遅延 | 登録直後の接続 | 遅延があれば待機手順を追加。2026-10-14 は登録後に接続できた（遅延の有無の詳細は未記録） |
| C14 | SFTP のユーザー名、sftp での接続、`ls` で `minimumjourney` が見えること | 第 7 節 手順 4 | **確認済み**（2026-10-14、メインエージェントの実機確認）。ユーザー名は `ZoneTsuyoshi`。ただし GitHub-hosted runner からの接続（C3）は未確認 |

### 13. 導入の記録

- 2026-10-14: PR #15 のマージ時の push で同期ワークフローが起動し、Secrets / Variables が登録済みだったため、接続テストを経ずに初めての本番同期（`sync`）が実行された。この時点で `src/` には生成画像しか無く、転送されたのはスプライト 6 ファイルのみ（当時の出力先の都合で `img/zoom/` のサブフォルダが作られた）。CI からの接続・認証・転送が成功することを確認できた。`img/zoom/` は BGA の `img/README`（サブディレクトリ禁止）に反するため、メインエージェントが手元の鍵で SFTP から削除した（3 ファイルとフォルダ）。以後、拡大用スプライトは `img/` 直下に出力する（009）。
- 教訓: Secrets / Variables の登録後は、同期対象のパスに触れる PR をマージするたびに本番同期が走る。段階導入（第 10 節）の「接続テスト → dry-run → 本番」の順を守るには、登録を `test` / `dry-run` の確認後に行うか、マージ前に `workflow_dispatch` で確認する。

### 14. 改訂版（段階 5A）の統合ブランチに伴う追記（2026-12-12）

改訂版への移行の段階 5A は、統合用のブランチ `feat/revised-5a` に PR で積み、最後に 1 回だけ `main` へ入れる（018 §12-3 の案 A。作者が N-14 に回答し、案 A で進めると決めた）。そのために、この仕様書の次の 3 点を足す。既存の記述（特に第 5.5 節の「初期導入では許可しない」）は、(i) が実装されるまでの記録として残し、(i) の実装後は**この節が優先**する。実装は別のタスク（`docs/tasks.md` の I-29。(ii) は I-25）。

実装の区切り:

| 変更 | タスク | 内容 |
| --- | --- | --- |
| (i) 14.2 と (iii) 14.4 | I-29a | `bga-sync.yml` の `if` と Summary の step、`lint.yml` の `pull_request.branches`。**先に `main` に入れ**、その後に `main` を統合用のブランチへ取り込む（14.1 の【未確認】のため） |
| (ii) 14.3 のスプライトのコミットと `.gitignore` の変更 | I-25（#88） | 統合用のブランチに入った |
| (ii) 14.3 のワークフローの変更（`Build sprites` を `check:sprites` だけにする、`paths` の変更）。あわせて `lint.yml` の `node` job に `check:cards`・`check:sprites`・`test:scripts` を足し、`remote-delete.txt` に 5A で不要になるファイルを足し、古くなった文書（003・004・009・005 §5.3・§11）に注記する | I-29b | 統合用のブランチ側で行う。`main` にはスプライトがまだコミットされていないので、`main` の版は 5A の最後のマージまで `build:sprites` のままにする（やめると `main` の同期が壊れる） |

作者の回答（018 N-14、2026-12-12。引用は作者の言葉）:「今の状態使わない、本番への反映は自動」。意味は次のとおり。

- 移行の間、Studio と本番（Alpha のテーブル）の**いまの状態に頼る作業はない**。
- Studio に同期した内容は、**本番（Alpha のテーブル）にも自動で反映される**。したがって、統合用のブランチを確認のために Studio に同期すると、その途中の内容も本番に出る。いまの状態を使う人はいないので許容する。**5A がそろうまで、Public Alpha の再申請はしない**。

**2026-12-22 の訂正**: 同期で変わるのは Studio のファイルだけで、本番（Alpha のテーブル）の版は、管理画面でビルドしてデプロイしたときに変わる（本節と 14.2 の「本番にも自動で出る」は当時の理解。[cicd.md](../development/cicd.md) を参照）。

#### 14.1 公式ドキュメントで確かめた点【確認】と確かめられなかった点【未確認】（調査日 2026-12-12）

出典は GitHub Docs（WebFetch で本文を要約して取得した確認。2026-10-13 の調査と同じ限界がある）。

| 点 | 結果 | 出典 |
| --- | --- | --- |
| `workflow_dispatch` を既定以外のブランチで実行できるか | **できる**。UI の Branch の選択、`gh workflow run --ref`、REST API の `ref` で指定する。【確認】 | <https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow> |
| そのときの `github.ref` と `GITHUB_SHA` | `GITHUB_REF` は「dispatch を受けたブランチかタグ」、`GITHUB_SHA` は「その `GITHUB_REF` の最後のコミット」。【確認】したがって `github.ref == 'refs/heads/feat/revised-5a'` のようになる | <https://docs.github.com/en/actions/reference/workflows-and-actions/events-that-trigger-workflows> |
| `workflow_dispatch` の前提 | このトリガーは**ワークフローのファイルが既定ブランチにあるときだけ**イベントを受ける。【確認】`bga-sync.yml` は `main` にあるので満たす。**(i) の変更は先に `main` に入れる必要がある**（統合ブランチだけにあると、UI にもイベントにも現れない可能性がある） | 同上 |
| dispatch で、どのブランチの版のワークフローのファイルが実行されるか | **選んだブランチの版**が使われる。【確認】（2026-12-12 の実行。公式ドキュメントではなく実測）。`main` の版は step の名前が `Build sprites`、統合用のブランチの版は `Check sprites` だった。統合用のブランチを選んで手動実行（run 48988208230）したところ、`Check sprites` の step が実行された。したがって (i) の変更を両方のブランチに入れなくても、選んだブランチのファイルの内容どおりに動く（ただし (i) は `main` にも先に入っている） | 実行の記録（run 48988208230） |
| `pull_request` の `branches` の対象 | **PR の宛先（base）のブランチ**に対するフィルター。glob（`*`・`**`）が使える。【確認】 | <https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-syntax>（`on.pull_request.branches`） |
| `pull_request` で、どのコミットの版のワークフローのファイルが使われるか | **【未確認】**（上のページは書いていない。`GITHUB_REF` が `refs/pull/N/merge` になることは【確認】）。このため (iii) の `lint.yml` の変更は、**先に `main` に入れる**（`main` 上の版に `feat/revised-5a` が入っていれば、どちらの読み方でも動く） | events-that-trigger-workflows |
| Secrets をブランチで制限できるか | リポジトリの Secrets は、ブランチによる制限が書かれていない（制限するのは Environments の機能で、この仕様書は使わない。未確定事項 No.3）。fork の PR と Dependabot には渡されない。【確認】したがって **Secrets の保護は `if` の条件（ブランチの限定）で行う** | <https://docs.github.com/en/actions/security-for-github-actions/security-guides/using-secrets-in-github-actions> |
| 再利用ワークフロー（`uses:`）に Secrets が渡るか | 自動では渡らない（`secrets:` で明示するか `secrets: inherit`）。【確認】`bga-sync.yml` の `lint` job は渡していないので、lint の `static`（PHPStan・tsc）は同期ワークフローの中ではスキップになる。これは今も同じで、変えない | 同上、<https://docs.github.com/en/actions/reference/workflows-and-actions/reusable-workflows> |
| 呼ばれた側の `vars` が、呼び出し元のリポジトリの値か | **【未確認】**（同上のページは書いていない）。いまの動作から変えない | — |

#### 14.2 (i) 選んだブランチを手動で Studio に同期する

目的: `workflow_dispatch` のときだけ、`main` 以外のブランチ（統合ブランチ `feat/revised-5a`）を Studio に同期できるようにする。統合ブランチを Studio の実機で確かめるため（018 §12-3 の (4)）。

変える所と変えない所（`.github/workflows/bga-sync.yml` の現在の構造に対して）:

| 箇所 | 変更 |
| --- | --- |
| `on.push`（`branches: [main]`、`paths`） | **変えない**。自動同期は `main` への push だけ（(ii) の `paths` の変更を除く） |
| `on.workflow_dispatch.inputs.mode` | **変えない**（`test` / `dry-run` / `sync`。既定 `test`）。選ぶブランチは `inputs` ではなく、GitHub の Branch の選択（`--ref`）で指定する |
| `lint` job（`uses: ./.github/workflows/lint.yml`） | **変えない**。同期するブランチの版の lint が前提として走る |
| `sync` job の `if: github.ref == 'refs/heads/main'` | **変える**。次の条件にする【提案】: `github.ref == 'refs/heads/main' \|\| (github.event_name == 'workflow_dispatch' && github.ref == 'refs/heads/feat/revised-5a')`。`push` のときは `main` だけ。許可するブランチは**この 2 つの完全一致**（パターンにしない。Secrets を使える範囲を狭く保つため。5A の後は `feat/revised-5a` の行を消す） |
| `concurrency`（`group: bga-studio-sync`、`cancel-in-progress: false`） | **変えない**。ブランチが違っても同じ Studio のプロジェクトフォルダに書くので、同じ group で直列にする |
| `env.MODE`、`Check configuration`（Secrets 未登録のときのスキップ） | **変えない**。未登録ならブランチにかかわらずスキップして成功終了する |
| `Checkout` | 既定のまま（dispatch されたブランチを取得する）。`ref:` は足さない |
| Job Summary と `::notice` | **足す**。どのブランチ・どのコミットを同期したか（`github.ref_name`、`github.sha`）を、`Check configuration` の前の step でログと Summary に出す。`main` 以外のときは「Studio は `<branch>` の内容になります。本番（Alpha）にも自動で出ます。`main` に戻すには `main` を同期してください」と警告する |
| `sync.sh` | **変えない**（ブランチを知らない。転送の方式・削除なしの方針は同じ） |
| 戻し方 | `main` に対して `workflow_dispatch`（`mode: sync`）を実行する。`main` の最新が Studio に戻る |

安全のための条件:

- push による自動同期は `main` だけ（`on.push.branches` を変えない）。ブランチを選べるのは手動のときだけ。
- 許可するブランチは完全一致の 2 つだけ。PR のブランチ（`pull_request`）や fork からは同期しない（第 5.4 節の「同期ワークフローは PR で起動させない」を維持する）。
- どのブランチを同期したかを、ログと Job Summary に必ず出す。

注意（Job Summary と PR・運用の文書にも書く）:

- Studio のプロジェクトフォルダは 1 つしかないので、**後から同期した方が勝つ**。統合ブランチを同期している間に `main` の `src/` が変わる PR がマージされると、`push` の自動同期が走り、Studio は `main` の内容に**上書き**される。確認の最中は、`main` に `src/` を変える PR をマージしない（5A に関係しない `src/` の変更も、確認が終わるまで待つ）。上書きに気づいたら、統合ブランチをもう一度同期する。
- Studio に同期した内容は**本番（Alpha のテーブル）にも自動で出る**（作者の回答。N-14）。統合ブランチの途中の状態が本番に出るが、いまの状態を使う人はいないので許容する。そのため 5A がそろうまで再申請はしない。
- `dbmodel.sql` やカード定義の変更を含むブランチを同期すると、Studio 上の進行中のテーブルは壊れうる（018 §3-7。引き継がない方針）。

受け入れ条件:

実行して確かめた結果（メインエージェント、2026-12-12）:

- [x] `main` で `workflow_dispatch`（`mode: test`）が従来どおり動く（回帰がない）。成功（run 48981799661）。
- [x] `feat/revised-5a` で `workflow_dispatch`（`mode: dry-run`）が動き、Summary に「ブランチ `feat/revised-5a`・コミット SHA」と、本番にも出る旨の警告が出る。成功（run 48981971325。ログに「ブランチ feat/revised-5a・コミット 34f5699…・モード dry-run」と、本番にも出る旨の警告）。
- [x] 許可リストにないブランチで `workflow_dispatch` を実行すると、`sync` job がスキップされる。確認（`main` から作った一時的なブランチで実行。run 48981805106。`Sync` がスキップ）。
- [x] `push` では `main` 以外で `sync` が動かない（`feat/revised-5a` への push で起動しない）。確認（`feat/revised-5a` への push では同期のワークフローが起動していない）。
- [x] dispatch で、どのブランチの版のワークフローのファイルが実行されるかを確かめた（14.1 の【確認】）。2026-12-12、`main` は `Build sprites`、統合用のブランチは `Check sprites` という違いのある状態で、統合用のブランチを選んで実行（run 48988208230）し、`Check sprites` の step が実行された。選んだブランチの版が使われる。
- [x] `bga-sync.yml` の変更が `main` と `feat/revised-5a` の両方に入っている。確認（#89 を `main` に入れ、`main` を統合用のブランチに取り込んだ）。

運用上の注意: 同時に複数の手動実行を起動すると、`concurrency` の決まりで、待機中の 1 件が後から来た 1 件に置き換えられて取り消される（2026-12-12 に発生）。**手動実行は 1 件ずつ起動する**（前の実行の終了を待つ）。

#### 14.3 (ii) スプライトをコミットする形への変更（019 §2.3 の A1。実装は I-25）

019 の決定（2026-12-12）: スプライトのもとになる改訂版の画像は `data/` に置かない。作者の手元の revision から取り込み、**スプライトをリポジトリにコミットする**。これに合わせて、この仕様書の第 5.3 節（生成を CD で行う）・第 11 節（T-009 への申し送りの「生成物は `.gitignore`」）を次のとおり置き換える（実装後）。

| 箇所 | 変更 |
| --- | --- |
| `bga-sync.yml` の `Build sprites` step | `npm run build:sprites` をやめ、**`npm run check:sprites` だけ**にする。スプライトの生成は作者の Mac（019 §2.2 の `import-revised-faces.mjs`）で、PR の直前の区切りのときだけ行う。`Setup Node` と `npm ci` は残す（検査に要る）。`mode: test` では従来どおり飛ばす |
| `on.push.paths` | `data/cards/**` と `data/icons/**` を**外す**（入力の原本は `data/` に無い、または同期の契機でなくなるため）。残す: `src/**`、`scripts/build-sprites.mjs`、`scripts/lib/**`、`scripts/bga-sync/**`、`package.json`、`package-lock.json`、`.github/workflows/bga-sync.yml`。`data/banner/**` の扱いは下の【提案】 |
| `.gitignore` | `/src/img/cards_*.webp` と `/src/img/icons.webp` を**外す**（コミットする）。`/src/img/background.webp` の扱いは下の【提案】 |
| 画像の上限（第 5.3 節の 4。1 枚 2 MB、総量 15 MB、4096×4096 px） | 検査は `check:sprites` と lint（第 3 段階）で、コミットされたスプライトに対して行う。総量の警告の閾値は 019 §3.5 |

【提案】`background.webp`: いまの `build:sprites` は `data/banner/thumbnail_banner.png` から `background.webp` も生成する【実測】。019 はこの扱いを書いていない。**案: スプライトと同じくコミットする**（`.gitignore` から外し、`data/banner/**` を `paths` から外す。入力は `data/banner/` に残る）。理由: CD でスプライトの生成だけをやめると、背景だけのために `build:sprites` が残り、「CD は検査だけ」の整理が崩れる。サイズは小さい（容量は実装時に実測）。代案: 背景だけ CD で生成し続ける。

受け入れ条件:

- [x] CD（`mode: sync`・`dry-run`）が `build:sprites` を呼ばず、`check:sprites` が通れば転送に進む（`bga-sync.yml` の `Check sprites` step。I-29b。実行での確認: 2026-12-12、統合用のブランチを選んだ `dry-run`（run 48988208230）で `Check sprites` が成功し、`Run (dry-run)` に進んだ）。
- [x] `data/cards/**`・`data/icons/**`（と `data/banner/**`）だけの変更では同期が起動しない（`on.push.paths` から外した。I-29b）。
- [x] コミットしたスプライトが `src/img/` に入り、`git status` にスプライトが未追跡で残らない（I-25）。
- [x] 第 5.3 節・第 11 節の記述に本節への参照が付いている（I-29b）。

実装メモ（I-29b）: `paths` には、検査のスクリプト `scripts/check-sprites.mjs` も足した（変わったら検査し直すため。`scripts/lib/**` はスプライトの配置の定義なので元から残る）。`scripts/bga-sync/remote-delete.txt` には、5A で `src/` から消えた PHP ファイル 4 つと、使わなくなった `img/cards_drift.webp`（`main` の CD が置いていた。5A は `cards_drift_a.webp`・`cards_drift_b.webp`）を足した。

#### 14.4 (iii) `lint.yml` を統合ブランチ向けの PR でも走らせる（018 §12-3 の (3)）

統合ブランチ（`feat/revised-5a`）へ積む PR の宛先は `feat/revised-5a` なので、`lint.yml` の `on.pull_request.branches: [main]` のままでは lint が走らない。`branches` に何を足すかの案:

| 案 | 内容 | 評価 |
| --- | --- | --- |
| **L-1（暫定案）** `feat/revised-5a` だけを足す | `branches: [main, feat/revised-5a]` | 範囲が最小。5A の後に 1 行消せば元に戻る。Secrets を使う `static` job が走る PR の宛先を、決めた 2 つに限る |
| L-2 パターン（`feat/**`） | `branches: [main, 'feat/**']` | 今後の統合ブランチにも使える。ただし宛先がほかの `feat/*` の PR でも走る。いまは統合ブランチが 1 つだけなので過剰 |

`push.branches` は変えない（統合ブランチへの push では走らない。PR の lint で足りる）。`workflow_dispatch` は既にある。lint は PR のたびに `main` と同じ内容が走り、`Lint gate` が必須チェックの代わりになる。

PHPUnit は CI に入っていない【実測】（`lint.yml` の job は Markdown・Secrets・PHP の `composer lint`・JS/CSS/JSONC・静的解析で、`npm run test:integration` は Docker が要るので手元で実行する）。統合ブランチでのテストの確かめ方【提案】: **実装者（サブエージェント）とメインエージェントが、PR ごとに `npm run test:integration`（と PHPUnit の単体テスト）を実行し、結果（通った数・失敗の数・失敗の理由）を PR の説明に書く**。途中の PR で PHPUnit が赤い期間（018 §12-3。I-22b〜I-23）は、赤の範囲と理由を説明に書く。統合ブランチから `main` への最後の PR の前に、全てのテストが通ることを確かめる。CI への PHPUnit の組み込みは、このタスクの範囲外（別の提案）。

受け入れ条件:

- [x] `feat/revised-5a` 宛ての PR で lint（`Lint gate`）が走り、結果が PR に出る（#94 以降の PR で、自動で起動し、6 件とも成功。2026-12-12）。
- [x] `main` 宛ての PR の lint は従来どおり走る（#89 で確認。2026-12-12）。
- [x] `lint.yml` の変更が先に `main` に入っている（14.1 の【未確認】のため）。（監査 2026-12-13）
- [ ] 統合ブランチ宛ての PR の説明に、`npm run test:integration` の結果が書かれている。（監査 2026-12-13: 14 件中 10 件。#93・#94・#97・#98 は無い。src の PHP は変えていない）

#### 14.6 5A が終わった後の記録（2026-12-13、T-024b）

5A は 2026-12-13 に PR #106 で `main` に入り、統合用のブランチ `feat/revised-5a` は削除した。これに合わせて、この節の (i) と (iii) の「統合用のブランチ」の条件を外した。

- `bga-sync.yml` の `sync` job の `if` を `github.ref == 'refs/heads/main'` に戻した。手動実行（`workflow_dispatch`）で同期できるのも `main` だけになった。`Show sync target` の step（同期したブランチ・コミット・モードをログと Summary に出す）は残した。`main` 以外のときの警告の分岐は、`main` 以外では `sync` job が動かず到達しないので消した。
- `lint.yml` の `pull_request.branches` を `[main]` に戻した。
- 最後の同期の記録: 入れる前に、統合用のブランチ（コミット `29bbb71`）を手動実行の `mode: sync` で Studio に同期した（run 49040185999。成功。122 ファイル）。入れた直後の `main` の自動同期も成功した（run 49050227478。`Check sprites` が通り、122 ファイルを転送した。`fonts/` の 3 ファイルを含む）。
- 運用の決まり（2026-12-13 に作者が決定）: 「同期は常にしていいよ」（Studio への同期は、事前の確認なしに行ってよい）。
- 14.2〜14.4 の受け入れ条件のうち、14.4 の「統合ブランチ宛ての PR の説明に `test:integration` の結果が書かれている」だけは、14 件中 10 件のままで、チェックを付けない（#93・#94・#97・#98 は PHP の `src` を変えていない PR。統合用のブランチが終わったので、これ以上は直さない）。それ以外の 14.2〜14.4 の受け入れ条件は満たしている。

#### 14.5 未確定事項（この節の追加分）

| No. | 質問 | 暫定案と理由 | 回答 |
| --- | --- | --- | --- |
| 11 | 統合ブランチ宛ての PR で lint を走らせる `branches` は、`feat/revised-5a` だけか、パターン（`feat/**`）か | **L-1（`feat/revised-5a` だけ）**。理由: 統合ブランチは 1 つだけで、範囲が最小（14.4） | 指摘なし（2026-12-12。#86 のマージを承認したときに異論がなかった）。暫定案で進める |
| 12 | `background.webp`（バナーから生成）を、スプライトと一緒にコミットしてよいか | **コミットする**。理由: CD を「検査だけ」に揃えられる（14.3） | 指摘なし（2026-12-12。#86 のマージを承認したときに異論がなかった）。暫定案で進める |
| 13 | `workflow_dispatch` で同期を許すブランチを `main` と `feat/revised-5a` の完全一致の 2 つに限ってよいか（任意のブランチを許さない） | **2 つに限る**。理由: Secrets を使える範囲を狭く保つ。5A の後に 1 行消す（14.2） | 指摘なし（2026-12-12。#86 のマージを承認したときに異論がなかった）。暫定案で進める |

## エッジケース

- **鍵の貼り付けミス**: 秘密鍵の改行が壊れると `invalid format`。`gh secret set < ファイル` で登録する（第 7 節）。
- **同時に 2 回マージされた**: concurrency により 1 件目は実行中、2 件目は待機。3 件目が来たら 2 件目は取り消され、3 件目だけが残る。最後のコミットが同期されるので問題ない。
- **lint が通るのにスプライト生成が失敗**: `sync` job が失敗し、転送は行われない（サーバーは前回のまま）。
- **転送の途中で失敗**: 再実行する（冪等）。画像は転送済み・JS は未転送、のような状態は再実行で解消する。
- **Studio 側のメンテナンスやホスト鍵の変更**: 接続失敗または鍵不一致。ホスト鍵不一致のときは自動で回避せず、作者が第 2.4 節で再確認する。
- **`remote-delete.txt` に誤ったパス**: 存在しないファイルは無視するが、`src/` 外へのパス（`..` を含む）や絶対パスはスクリプトが拒否する。ディレクトリの再帰削除は対応しない（ファイルのみ）。
- **PR ブランチを同期したまま main の同期を忘れた**: Studio が PR ブランチの状態のまま。第 5.5 節の約束と Job Summary の注意書きで防ぐ。
- **スプライトのファイル名が変わった**: サーバーに旧画像が残る（削除しない方針）。`remote-delete.txt` と画像削除操作（第 8 節）が必要。残っても動作には影響しないが、総量 15 MB の制限（Checklist）に影響する。
- **BGA が鍵認証を拒否する設定に変わった**: 接続テスト（段階 1）で早期に検出。公式ドキュメントの更新を確認する。

## 未確定事項

| No. | 質問 | 暫定案 | 回答 |
| --- | --- | --- | --- |
| 1 | `main` への push のたびに自動で同期してよいか（承認なし）。Studio は開発環境で、進行中のテストゲームがあると壊れる可能性がある | 自動同期する。必須レビュアーは設定しない。必要なら `workflow_dispatch` のみに切り替え可能 | 「ok」（2026-10-13）。暫定案どおり確定: `main` への push で承認なしに自動同期する。必須レビュアーは設定しない |
| 2 | ホスト・ポート・リモートパス・known_hosts を Variables（公開情報）に置いてよいか。CLAUDE.md の規則 7 は「SFTP 情報は Secrets のみ」 | ユーザー名と秘密鍵のみ Secrets。ホスト鍵・ホスト・ポート・パスは Variables。全て Secrets にする方針なら可 | 「ok」（2026-10-13）。暫定案どおり確定: Secrets はユーザー名と秘密鍵のみ。ホスト・ポート・リモートパス・known_hosts は Variables。CLAUDE.md の規則 7 の文言（「SFTP 情報は Secrets のみ」）は「認証情報（秘密鍵・ユーザー名）は Secrets のみ」に改める（導入タスクで更新） |
| 3 | GitHub のプランとリポジトリの公開範囲（private で Free プランだと Environments が使えない） | Environments を使う。使えなければリポジトリ単位の Secrets とし、ブランチ制限は `if: github.ref == 'refs/heads/main'` で代替 | **確定（2026-10-22）**: リポジトリを **public** に変更し、**Environments は使わない**。public にしたのは、private のままでは Actions の無料枠の上限に達したため。`data/` のカード画像も含めて公開してよいと作者が判断した。Secrets / Variables はリポジトリ単位のまま置き、ブランチは `if: github.ref == 'refs/heads/main'` で `main` に限る。姉妹プロジェクトと同じ構成で、`bga-sync.yml` の `# environment: bga-studio` はコメントアウトのまま残す。経緯: 2026-10-13 の時点では private で、メインエージェントは private のままにすることを勧めていた（原本のカード画像が印刷に近い解像度で含まれるため） |
| 4 | CI 専用の鍵と手元用の鍵を分けてよいか。Studio が鍵を 1 本しか登録できない場合は、1 本を共用してよいか | 分ける。1 本のみなら共用（鍵の保管を厳格に） | 実際の結果（2026-10-14）: **共用**。登録画面が入力欄 1 つで、複数登録できるか未確認のため、RSA 4096 の 1 本（`~/.ssh/bga_studio_rsa`）を手元と CI で共用した。複数登録できると確認できたら 2 組に移行する |
| 5 | サーバーにしかないファイルは削除しない運用（`--delete` なし）でよいか。不要ファイルは `remote-delete.txt` で明示削除 | 削除しない | |
| 6 | PR ブランチからの手動同期を初期は禁止してよいか（後から別環境で許可） | 禁止 | |
| 7 | 失敗時の通知は GitHub 標準のメールのみでよいか | メールのみ | |
| 8 | lint の前提をどの方式にするか（再利用ワークフロー `needs` を推奨） | 案 A（T-004 に `workflow_call` 対応を依頼） | |
| 9 | 初回のサーバー上の初期ファイルのダウンロードと取り込みを、誰がいつ行うか（作者の手元で実行するか、結果を共有してもらうか） | 作者がダウンロード結果（ファイル一覧）を共有、取り込みはエージェントが PR で | 「ok」（2026-10-13）。暫定案どおり確定: 作者がダウンロードしてファイル一覧を共有し、取り込みはエージェントが PR で行う |
| 10 | Studio 側でのテストゲームを同期中に破棄してよいか（`dbmodel.sql` 変更時） | 開発中は破棄可 | |

## 受け入れ条件

- [ ] 接続のホスト・ポート・認証方式が出典 URL つきで書かれ、確認できなかった事項が【未確認】として第 12 節に一覧されている
- [ ] 転送方式が比較され、推奨（lftp mirror -R、削除なし、全転送）と理由がある。サーバーにしかないファイルを削除しない設計と、削除を有効にする場合の除外リストがある
- [ ] 初回同期の手順と担当、初回だけ手動で行うことの一覧がある
- [ ] ワークフローのファイル名、トリガー、lint 前提、スプライト生成の位置、concurrency、environment、permissions、タイムアウト、リトライ、通知、ログの注意、PR ブランチの扱いが決まっている
- [ ] Secrets / Variables の一覧がある（値は書かれていない）
- [ ] 作者の準備手順が番号つき・コマンドつきで書かれ、登録順序を誤った場合の復旧がある
- [ ] 変更ファイル種別ごとの手動操作チェックリストと、サマリー自動表示の案がある
- [ ] ロールバック、Studio 側直接編集、内蔵 SVN との関係が書かれている
- [ ] 段階導入（接続テスト → dry-run → 本番）の計画がある
- [ ] T-004・T-009・実装タスクへの申し送りがある
- [ ] 「未確定事項」に作者が回答し、回答に合わせて更新されたうえでステータスが Approved になる
