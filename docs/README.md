# 開発用ドキュメント

MINIMUM JOURNEY の BGA 実装に関する開発用ドキュメントの索引です。

## 構成

| パス | 内容 |
| --- | --- |
| [tasks.md](tasks.md) | タスク一覧と進捗 |
| [specs/](specs/README.md) | 仕様書。実装の前に必ずここへ作成する |
| [development/git-workflow.md](development/git-workflow.md) | Git 運用ルール（ブランチ・ワークツリー・コミット・PR・後始末） |
| [development/task-workflow.md](development/task-workflow.md) | タスクの進め方とサブエージェントへの委託方法 |
| [publishing/game-description.md](publishing/game-description.md) | 英語のゲーム紹介文（BGG・BGA の説明文） |
| [publishing/bga-license.md](publishing/bga-license.md) | BGA のライセンス申請（作者が権利者として許諾する）の手順とフォームへの記入例 |
| [publishing/rules-summary.md](publishing/rules-summary.md) | BGA のルール概要（wiki の Gamehelp）の英語・日本語の文面と掲載手順 |
| [publishing/terms.md](publishing/terms.md) | 英語の用語の表（画面・ログの語を改訂版の `terms.csv` に揃える） |
| [publishing/card-text-ja.csv](publishing/card-text-ja.csv) | カードの名前・効果文・フレーバーの英文と和文の対（Beta で翻訳者が使う。`scripts/export-translation-list.mjs` で作る） |
| [development/cicd.md](development/cicd.md) | CI（lint）と BGA Studio への自動同期の方針 |
| [development/ui-conventions.md](development/ui-conventions.md) | UI の決まり（原則・手順・PR に貼るチェックリスト） |
| [development/revised-5a-acceptance-audit.md](development/revised-5a-acceptance-audit.md) | 改訂版（段階 5A）の受け入れ条件の監査（2026-12-13） |
| [development/revised-rulings-coverage.md](development/revised-rulings-coverage.md) | 改訂版の Q&A の裁定とテストの対応表（食い違いの記録を含む） |
| [development/revision-diff-2026-12-13.md](development/revision-diff-2026-12-13.md) | revision の版の差分の確認（段階 5C の前。STANDARD・2 人用への影響と、ABYSS の ID の付け替え） |
| [development/revision-diff-2026-12-21.md](development/revision-diff-2026-12-21.md) | revision の版の差分の確認（2026-12-21。STANDARD・ABYSS で変わった 5 枚・絵・裁定・ルールの文章と、取り込み直しの手順） |
| [development/studio-playtest-2026-12-21.md](development/studio-playtest-2026-12-21.md) | BGA Studio の実物での通しの確認の記録（2026-12-21 の 1・2 回目と 2026-12-22 の 3・4 回目。卓ごとの結果、見つかった不具合、確かめていないこと） |

## 一次情報

- ルールブック: [../data/rulebook/minimum_journey_rulebook.pdf](../data/rulebook/minimum_journey_rulebook.pdf)
- カード画像: [../data/cards/](../data/cards/)
- BGA Studio 公式ドキュメント: <https://en.doc.boardgamearena.com/Studio>

## ドキュメントを書くときのルール

- 日本語で書く。
- 仕様書とルールブックが食い違う場合はルールブックが正。ルールブックに記載のない点は「未確定事項」として明記し、作者に確認する。
- BGA フレームワークに関する記述には、確認した公式ドキュメントの URL を添える。
