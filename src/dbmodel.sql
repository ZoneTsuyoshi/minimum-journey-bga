
-- ------
-- BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
-- MinimumJourney implementation : © <Your name here> <Your email address here>
-- 
-- This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
-- See http://en.boardgamearena.com/#!doc/Studio for more information.
-- -----

-- This is the file where you are describing the database schema of your game
-- Basically, you just have to export from PhpMyAdmin your table structure and copy/paste
-- this export here.
-- Note that the database itself and the standard tables ("global", "stats", "gamelog" and "player") are
-- already created and must not be created here

-- Note: The database schema is created from this file when the game starts. If you modify this file,
--       you have to restart a game to see your changes in database.

-- MINIMUM JOURNEY のテーブル定義（docs/specs/007-data-model.md §3.1、§4.1、§4.4）。
-- card テーブルは ItemManager / Deck ではなく自前の CardRepository が読み書きする（007 の確認済み（I-02）を参照）。

-- 列の意味（018 §11-2）:
--   card_location      deck / prep / attached / facedown / acquired / explore_deck / row / unknown / void（除外場）/ amulet（お守り）/ dock（整備場。ABYSS）
--   card_location_arg  置き場所ごと: プレイヤー ID（deck・prep・facedown・acquired・amulet・dock）、探査コスト（explore_deck・row）、
--                      付け先のカード ID（attached）、除外した人の ID（void。0 = なし。記録だけで持ち主ではない）、0（unknown）
--   card_order         山では上ほど大きい。探査列ではスロット番号（探査山札からいちばん遠い端が 0。穴を許す）。除外場では除外した順（先の除外が小さい）、整備場では整備した順（先が小さい = 左）
--   card_sideways      準備場（prep）では準備失敗で横向き、整備場（dock）では横向き（整備した直後・帰還で縦になるまで）。1 = 横向き、0 = 縦向き。ゾーンが違うので意味が衝突しない
--   card_no            カードの種類の番号 typeId（登録簿 CardKey の整数値。列名は旧いまま）
-- 注意: BGA は `--` を含む行を丸ごと捨てるので、コメントは必ず行頭から書く（行の途中に書かない。2026-12-14 に Studio で発生）。
CREATE TABLE IF NOT EXISTS `card` (
  `card_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `card_location` VARCHAR(16) NOT NULL,
  `card_location_arg` INT NOT NULL DEFAULT 0,
  `card_order` INT NOT NULL DEFAULT 0,
  `card_no` SMALLINT UNSIGNED NOT NULL,
  `card_art` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `card_sideways` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`card_id`),
  KEY `idx_card_loc` (`card_location`, `card_location_arg`, `card_order`),
  KEY `idx_card_no` (`card_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1;

CREATE TABLE IF NOT EXISTS `resolve_entry` (
  `entry_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entry_seq` SMALLINT NOT NULL,
  `entry_player` INT NOT NULL,
  `entry_card_id` INT UNSIGNED NULL DEFAULT NULL,
  `entry_type_id` SMALLINT UNSIGNED NOT NULL,
  `entry_origin` VARCHAR(8) NOT NULL,
  `entry_host` INT UNSIGNED NULL DEFAULT NULL,
  `entry_priority` SMALLINT NULL DEFAULT NULL,
  `entry_eff_priority` SMALLINT NULL DEFAULT NULL,
  `entry_status` VARCHAR(8) NOT NULL DEFAULT 'pending',
  `entry_borrowed_type_id` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `entry_decision` TINYINT NULL DEFAULT NULL,
  PRIMARY KEY (`entry_id`),
  KEY `idx_entry_status` (`entry_status`, `entry_eff_priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1;

-- 2 人用ルールの AI の席（仕様書 020 §5-2）。BGA のプレイヤーではない仮想のプレイヤー（player_id は負の値）の
-- 色・名前・得点を持つ。人が 2 人のときだけ 1 行。BGA 公式の bot のページの形。player_id は負の値を入れるので符号あり。
CREATE TABLE IF NOT EXISTS `playerextra` (
  `player_id` INT NOT NULL,
  `player_name` VARCHAR(32) NOT NULL,
  `player_color` VARCHAR(6) NOT NULL,
  `player_no` INT NOT NULL,
  `player_score` INT NOT NULL DEFAULT 0,
  `player_score_aux` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 席ごとのラウンドの値（仕様書 007 §4.1、021 I-41b）。BGA の player テーブルには列を足さず（公式: 内部のテーブルのスキーマは変えない）、
-- 専用のテーブルに持つ。人の全員と、2 人のときは AI（player_id は負の値なので符号あり）に 1 行ずつ。
-- prep_choice は確定まで本人以外に送らない。この行をそのまま JSON にして返さないこと。
CREATE TABLE IF NOT EXISTS `seat_values` (
  `player_id` INT NOT NULL,
  `prep_finished` TINYINT(1) NOT NULL DEFAULT 0,
  `prep_choice` VARCHAR(4) NULL DEFAULT NULL,
  `is_halved` TINYINT(1) NOT NULL DEFAULT 0,
  `explore_output` INT NULL DEFAULT NULL,
  PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
