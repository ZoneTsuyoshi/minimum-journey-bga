# Git 運用ルール

## 基本方針

- `main` は常に動作する状態を保つ。`main` への直接コミット・直接 push は禁止。
- 改訂版の段階 5A は、例外として統合用のブランチを経由した。2026-12-13 に `main` へ入れて終わっている（下の「統合用のブランチ（段階 5A。終わった記録）」）。
- すべての変更は **タスク用ブランチ → Pull Request → squash merge** で取り込む。
- **1 タスク = 1 ブランチ = 1 ワークツリー = 1 PR**。
- リポジトリ直下の作業ツリーは常に `main` をチェックアウトしたままにし、作業は `.worktrees/` 配下で行う。

例外: リポジトリ立ち上げ時の初回コミット（README / CLAUDE.md / docs の雛形）のみ `main` に直接コミットする。

## ブランチ

`origin/main` から作成し、`<type>/<slug>` と命名する。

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

## 統合用のブランチ（段階 5A。終わった記録）

改訂版への移行の段階 5A（I-22b〜I-28b）は、途中の状態を `main` に入れると Studio のゲームが壊れる（定義・エンジン・カード面が全部入れ替わる）ので、統合用のブランチ `feat/revised-5a` に PR（#87〜#105）で積み、最後に 1 回で `main` に入れた（仕様書 [018 §12-3](../specs/018-revised-engine.md) の案 A。2026-12-12 決定）。I-22a は挙動を変えないので、先に `main` へ入れてある（#85）。

- **2026-12-13、PR #106 で `main` に入れた**。個々のタスクの履歴を残すため、squash せず merge commit にした（`main` のコミットは `339f1c0`）。
- 入れる前に、統合用のブランチ（コミット `29bbb71`）を、手動実行の `mode: sync` で Studio に同期した（run 49040185999。成功。122 ファイル）。入れた直後の `main` の自動同期も成功した（run 49050227478。`Check sprites` が通り、122 ファイルを転送した）。
- 統合用のブランチは、ローカル・リモートとも削除した。`lint.yml` の `pull_request.branches` と `bga-sync.yml` の `sync` job の `if` から、統合用のブランチの条件も外した（T-024b）。
- **今後は使わない**。今後のタスクは、通常どおり `origin/main` からワークツリーを作り、PR の base は `main` にする。同期できるのも `main` だけ。
- 経緯の詳細は仕様書 [005 第 14 節](../specs/005-bga-sync.md)・[018 §12-3](../specs/018-revised-engine.md)・[監査の記録](revised-5a-acceptance-audit.md)。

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
- **マージは、メインエージェントが差分を確認し、CI が通ったことを確かめてから、作者の確認を待たずに行ってよい**（2026-12-13 に作者が決定。「ぼくに確認せずにマージは全てしていいよ」）。マージしたら、何をマージしたかを作者に報告する。マージ方法は squash merge。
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
