# 仕様書

実装の前に、必ずここへ仕様書を作成します。作り方は [../development/task-workflow.md](../development/task-workflow.md) を参照してください。

- ファイル名: `NNN-<slug>.md`（`NNN` は 3 桁の連番、`slug` は英小文字とハイフン）
- 雛形: [_template.md](_template.md)
- ステータス: `Draft`（作成中）→ `Approved`（PR マージ済み）→ `Implemented`（実装済み）

## 一覧

| No. | タイトル | ステータス | 対応タスク |
| --- | --- | --- | --- |
| 001 | ゲームルール仕様 | Implemented | T-001 |
| 002 | カードデータ仕様 | Implemented | T-002 |
| 003 | BGA プロジェクト構成・技術方針 | Implemented | T-003 |
| 004 | CI（lint チェック） | Approved | T-004 |
| 005 | BGA Studio への自動同期 | Implemented | T-005 |
| 006 | 状態遷移 | Implemented | T-006 |
| 007 | データモデル・通知 | Implemented | T-007 |
| 008 | カード効果の実装方針 | Implemented | T-008 |
| 009 | UI・アセット設計 | Approved | T-009 |
| 010 | ドロー時効果の優先度 | Implemented | T-010 |
| 011 | 探査力変動効果の適用順 | Implemented | T-011 |
| 012 | チュートリアルの台本 | Approved | T-012 |
| 013 | Public Alpha 審査の UI 指摘への対応 | Approved | T-013 |
| 014 | Public Alpha 再申請前の UX 点検（ツールチップ・浮いた操作部・入れ子のスクロール） | Approved | T-014 |
| 015 | 改訂版への移行と拡張の全体方針 | Approved | T-015 |
| 016 | 改訂版のルール（STANDARD の変更・ABYSS・2〜6 人） | Approved（5A の範囲は実装済み） | T-016 |
| 017 | 改訂版のカードデータ（STANDARD・ABYSS） | Approved（5A の範囲は実装済み） | T-017 |
| 018 | 改訂版のエンジン（段階 5A: STANDARD・3〜4 人） | Implemented | T-018 |
| 019 | 改訂版のカード面・アセット・UI（段階 5A） | Implemented | T-019 |
| 020 | 2 人用 AI ルールの実装方針（段階 5B） | Implemented | T-020 |
| 021 | ABYSS のエンジン（段階 5C: 整備場・新しい発動条件・コスト 10・5〜6 人） | Approved | T-021 |
| 022 | ABYSS の UI（段階 5C） | Approved | T-022 |
| 023 | PC で読めるカードの大きさと背景（盤面用カードの面） | Implemented（I-56・I-57・I-58・I-71・I-72。§5.3 は 2026-12-15 に改訂。実機の確認は作者） | T-027・T-028・T-029 |
| 024 | PC で遊んだ指摘への対応（除外場の列・整備場・帰還整備・選択の見せ方） | Implemented（I-73・I-74・I-75。実機の確認は作者） | T-030 |
| 025 | BGA 版の遊び方動画（英語） | Implemented | T-032・I-87 |

各仕様書は別ブランチ（`docs/spec-NNN-<slug>`）で作成し、PR のマージで `main` に入る。
