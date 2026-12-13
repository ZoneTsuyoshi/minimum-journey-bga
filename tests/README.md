# テスト

## 結合テスト（MariaDB）

データ層（`CardRepository`・`PlayerValues`・`GlobalValues`）とセットアップ（`GameSetup`）を、実際の MariaDB で動かして確かめる。
BGA のフレームワーク（`Table`）は使わない。

```bash
npm run test:integration
```

必要なもの: Docker だけ。`tests/run-integration.sh` が次を行う。

1. `tests/Dockerfile` から PHP 8.4（`pdo_mysql` と Composer 入り）のイメージ `mj-test-php` を作る。
2. 使い捨てのネットワークと MariaDB（`mariadb:11`）のコンテナを作り、起動を待つ。
3. リポジトリを PHP コンテナにマウントし、`composer install` の後に `composer test:integration`（PHPUnit）を実行する。
4. 終わったらコンテナとネットワークを消す。

`vendor/` はリポジトリ直下に作られる（`.gitignore` 済み）。

## 通しのテスト（2 人用。`TwoPlayerPlaythroughTest`）

本物の `Game` と `States/*.php` の全部の状態クラスを、MariaDB の実テーブルの上で、`setupNewGame` から最終得点（状態 60）まで流す（I-36）。BGA のフレームワークは `tests/Support/Bga/`（`Table`・`GameState`・`StateType`・属性など。`tests/bootstrap.php` の autoload で読む）と `tests/Support/Framework/` の代用品で置き換える。

| パス | 内容 |
| --- | --- |
| `Support/Framework/StateMachine.php` | `$this->gamestate` の代用品。状態クラスの遷移の宣言どおりに動かし、宣言のない遷移・止まった GAME 状態・AI のアクティブ化・アクティブでない人のアクションを失敗にする |
| `Support/Framework/RandomHumans.php` | 人の操作。`getArgs` から許される操作を作り、種を固定した乱数で選び、本物の `act*` を呼ぶ |
| `Support/Framework/PlaythroughChecker.php` | 状態に入る直前ごとの見張り（カードの総数・置き場所・AI のダイスと探査の規則・最終得点） |
| `Support/Framework/Environment.php` ほか | 通知・得点・オプション・乱数（`bga_rand`）の代用品。通知の args は JSON にでき、`${key}` に対応する値があること、個人あての通知は player テーブルの人にだけ送ることを確かめる |

100 ゲームで約 3 分かかる（1 ラウンドあたり SQL が約 500 本。`MJ_PLAYTHROUGH_REPORT=1 npm run test:integration` のように付けると、集計（AI のダイス・探査・強制の効果の回数、状態ごとの入場数、アクションの回数）を標準エラーに出す）。末尾の `[digest]`（と 3〜4 人の `[digest 3-4 players]`）と、`player_score_aux` の列だけを除いた `[digest-no-aux]`（`[digest-no-aux 3-4 players]`）は、全ゲームの全通知と最後のカード・プレイヤーの表のハッシュで、挙動を変えないリファクタの前後で一致することを確かめるのに使う（I-41））。

## 単体テスト

`Unit/` は BGA にも DB にも依存しない純粋なロジック（`Flow/RoundFlow` の状態遷移の判定と進行度、`Flow/PrepClassifier` の準備フェイズの分類と開示後の計画、`Flow/ExploreOutput` の探査出力、`Flow/PowerMod` の探査力変動（011 §6 の検証例）、`Flow/ExploreOrder` の探査手番（001 §8-1 の例）、`Flow/ExploreRules` の探査できる対象の判定、`Flow/DrawRules` の解決順の規則、`Flow/CostContext` の探査中の補正と禁止、`Flow/FameModifiers` の名声変動）のテスト。`composer test:integration` が一緒に実行する（DB 接続は使わない）。

## 構成

| パス | 内容 |
| --- | --- |
| `Unit/` | 状態遷移の純粋な判定の単体テスト（`RoundFlowTest`、`PrepClassifierTest`） |
| `Integration/` | テスト本体。`SetupNewGameTest`（3 人・4 人のセットアップ）、`CardRepositoryTest`（SQL の動作）、`BoardViewTest`（getAllDatas の盤面に非公開情報が出ない）、`PrepPhaseTest`（準備フェイズ 20〜24 を実 DB で回す）、`ExplorePhaseTest`（探査出力・探査手番・探査・パス・自動パス・終了フラグ。準備 → 探査）、`DrawResolverTest`（ドロー時効果の解決エンジン。010 §7 の検証例と 008 のカード別テストケース）、`ExploreEffectsTest`（探査時 011・013、探査中の補正と禁止、012 の追加探査）、`AcquireEffectsTest`（獲得時 004・034・040・055・058 と 036 の入れ替えで山札に加わったカード） |
| `Support/PdoDatabase.php` | データ層の `Database` interface を PDO で実装したテスト用クラス |
| `Support/Schema.php` | `src/dbmodel.sql` を流し、BGA が先に作る `player` テーブルを最小限で代用する |
| `Support/ArrayGlobals.php` | BGA の `globals` の代わり（値を JSON にして配列に持つ） |
| `Support/SeededRandom.php` | `bga_rand` の代わりの、種を指定できる乱数 |
| `Support/BgaStubs.php` | BGA の `Globals` クラスの最小のスタブ（`tests/` の中だけで使う） |

## 環境変数

`composer test:integration` を直接実行する場合は、DB への接続を環境変数で渡す。

| 変数 | 既定 |
| --- | --- |
| `DB_HOST` | `127.0.0.1` |
| `DB_PORT` | `3306` |
| `DB_NAME` | `minimumjourney_test` |
| `DB_USER` | `root` |
| `DB_PASSWORD` | 空 |

テストごとに `card`・`resolve_entry`・`player`・`playerextra`・`seat_values` テーブルを作り直すので、専用のデータベースを指定すること。

## CI

結合テストは CI に組み込んでいない（組み込むかどうかは I-13 で決める）。
