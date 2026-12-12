# Git 運用ルール

## 基本方針

- `main` は常に動作する状態を保つ。`main` への直接コミット・直接 push は禁止。
- 例外として、改訂版の段階 5A の実装は統合用のブランチ `feat/revised-5a` を経由する（下の「統合用のブランチ（段階 5A）」）。
- すべての変更は **タスク用ブランチ → Pull Request → squash merge** で取り込む。
- **1 タスク = 1 ブランチ = 1 ワークツリー = 1 PR**。
- リポジトリ直下の作業ツリーは常に `main` をチェックアウトしたままにし、作業は `.worktrees/` 配下で行う。

例外: リポジトリ立ち上げ時の初回コミット（README / CLAUDE.md / docs の雛形）のみ `main` に直接コミットする。

## ブランチ

`origin/main` から作成し（段階 5A のタスクは `origin/feat/revised-5a` から。下記）、`<type>/<slug>` と命名する。

| type | 用途 | 例 |
| --- | --- | --- |
| `docs` | 仕様書・ドキュメント | `docs/spec-001-game-rules` |
| `feat` | 機能の実装 | `feat/preparation-phase` |
| `fix` | 不具合の修正 | `fix/exploration-order-tiebreak` |
| `ci` | CI/CD | `ci/lint` |
| `chore` | 設定・雑務 | `chore/editorconfig` |
| `refactor` | 挙動を変えない整理 | `refactor/card-definitions` |

`slug` は英小文字とハイフンのみ。

## ワークツリー

タスクごとに `.worktrees/<slug>` を作成する（`.worktrees/` は `.gitignore` 済み）。

```bash
git fetch origin
git worktree add .worktrees/<slug> -b <type>/<slug> origin/main
```

- ワークツリーのディレクトリ名は、ブランチ名から `<type>/` を除いた `<slug>` とする。
- 並行するタスクは別々のワークツリーで進める。
- 現在のワークツリーは `git worktree list` で確認する。

## 統合用のブランチ（段階 5A）

改訂版への移行の段階 5A（I-22b〜I-28）は、途中の状態を `main` に入れると Studio のゲームが壊れる（定義・エンジン・カード面が全部入れ替わる）ので、統合用のブランチ `feat/revised-5a` に積み、最後に 1 回で `main` に入れる（仕様書 [018 §12-3](../specs/018-revised-engine.md) の案 A。2026-12-12 決定）。I-22a は挙動を変えないので、先に `main` へ入れ済み（#85）。

- **対象のタスク**: I-22b〜I-28（5A の実装）と、それに付随する 5A 専用の変更。
- **ワークツリー**: `origin/feat/revised-5a` から作る。ブランチ名・ワークツリー名の決まりは通常と同じ。

  ```bash
  git fetch origin
  git worktree add .worktrees/<slug> -b <type>/<slug> origin/feat/revised-5a
  ```

- **PR**: base を `feat/revised-5a` にする（`gh pr create --base feat/revised-5a ...`）。統合用のブランチへは **squash merge**。lint は `feat/revised-5a` 宛ての PR でも走る（仕様書 005 §14.4。`lint.yml` の `pull_request.branches` に足した。I-29a）。PHPUnit は CI にないので、実装者とメインエージェントが `npm run test:integration` を実行し、結果を PR の説明に書く。途中の PR でテストが赤い期間があるときは、赤の範囲と理由を書く。
- **`main` の取り込み**: メインエージェントが定期的に `main` を統合用のブランチへ取り込む（長命のブランチの衝突を小さく保つため。取り込みの PR か merge で、履歴を壊す操作はしない）。5A に関係しない `src/` の変更を `main` に入れたときは、すぐ取り込む。
- **`main` へ入れる**: 5A がそろったら、統合用のブランチから `main` へ **1 本の PR** で入れる。このときは個々のタスクの履歴を残すため、**squash せず merge commit** にする（理由: 統合用のブランチの上の squash 済みコミットが、タスクごとの履歴になっている。もう一度 squash すると、その履歴が消える）。指摘なし（2026-12-12）。暫定案で進める。入れた後に、統合用のブランチ（ローカル・リモート）を削除する。
- **5A に関係しない変更**（文書、緊急の修正）: 今までどおり `main` 向け。
- **Studio での途中の確認**: `workflow_dispatch` で `feat/revised-5a` を同期する（仕様書 005 §14.2。`bga-sync.yml` の `sync` job の条件に足した。I-29a。実行時に、どのブランチ・コミットを同期したかが Summary に出る。`main` に戻すには、`main` で `workflow_dispatch`（`mode: sync`）を実行する）。同期した内容は本番（Alpha のテーブル）にも自動で出る。同期している間に `main` の `src/` が変わると Studio が上書きされるので、確認中は `main` に `src/` を変える PR をマージしない。5A がそろうまで Public Alpha の再申請はしない。

## コミット

[Conventional Commits](https://www.conventionalcommits.org/ja/) に従い、説明は日本語で書く。

```text
<type>(<scope>): <要約>

<本文（任意）: なぜその変更が必要か>
```

- `type` はブランチと同じ語彙（`docs` / `feat` / `fix` / `ci` / `chore` / `refactor`）に `test` を加えたもの。
- `scope` は任意（例: `specs`, `states`, `cards`, `ui`, `ci`）。
- 意味のある単位で小さくコミットする。

## Pull Request

```bash
git -C .worktrees/<slug> push -u origin <type>/<slug>
gh pr create --base main --head <type>/<slug> --title "<コミットと同じ形式の要約>" --body "..."
```

- タイトルは Conventional Commits 形式（squash merge 時のコミットメッセージになる）。
- 本文には、目的・変更内容・確認方法・関連する仕様書 / タスク ID を書く。
- CI（lint）が通っていること。
- 段階 5A のタスクの PR は `--base feat/revised-5a`（下の「統合用のブランチ（段階 5A）」）。
- **マージはユーザー（リポジトリオーナー）の承認後**に行う。マージ方法は squash merge。
- 仕様書の PR と実装の PR は分ける。実装の PR は、対応する仕様書がマージ済みであること。

## マージ後の後始末

PR がマージされたら、必ず該当のワークツリー・ローカルブランチ・リモートブランチを削除する。

```bash
git worktree remove .worktrees/<slug>
git branch -D <type>/<slug>              # squash merge のため -d では削除できない
git push origin --delete <type>/<slug>   # GitHub 側で自動削除済みならスキップ
git fetch --prune
git pull --ff-only origin main
```

- 削除前に `git -C .worktrees/<slug> status` で未コミットの変更がないことを確認する。
- 後始末が済んだら [../tasks.md](../tasks.md) のタスクを完了に更新する。

## GitHub 側の推奨設定

リポジトリオーナーが設定する項目です。

- Settings → General → **Automatically delete head branches** を有効化（リモートブランチの削除漏れ防止）
- Settings → General → マージ方法は **Squash merging** のみ許可
- Settings → Branches（または Rulesets）で `main` を保護: PR 必須、ステータスチェック（lint）必須、force push 禁止
