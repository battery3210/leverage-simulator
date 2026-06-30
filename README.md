# レバレッジ投資比較シミュレーター

QQQ などの価格CSVを取り込み、その日次終値リターンを使って、1倍・2倍・3倍の理論値と現金保有を比較する、素のPHP製MVPです。実際の TQQQ やレバナスの価格は使わず、保存済み価格データの日次リターンから理論値を計算します。

## 構成

- public/index.php: 画面入口
- src/: 環境変数、DB接続、CSV取込、価格保存、シミュレーション、指標計算
- database/schema.sql: MySQLスキーマ

## 前提

- PHP 8.2 以上
- Composer
- MySQL

## セットアップ

1. MySQL でデータベースを作成します。

```sql
CREATE DATABASE IF NOT EXISTS leverage_simulator
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

2. スキーマを適用します。

```bash
mysql -u root -p leverage_simulator < database/schema.sql
```

3. 依存関係をインストールします。

```bash
composer install
```

4. 環境変数ファイルを作成します。

```bash
copy .env.example .env
```

5. .env を編集して MySQL 接続情報を設定します。

```env
APP_ENV=local
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=leverage_simulator
DB_USERNAME=root
DB_PASSWORD=
```

6. PHP ビルトインサーバーを起動します。

```bash
php -S 127.0.0.1:8000 -t public
```

7. ブラウザでアクセスします。

```text
http://127.0.0.1:8000
```

## 価格データの取り込み

1. 楽天証券のマーケットスピード II RSS や Excel で、日付・始値・高値・安値・終値・出来高を含む表を用意します。
2. Excel で CSV UTF-8 形式、または通常の CSV 形式で保存します。
3. 画面上部の「価格CSV取り込み」で symbol を入力します。初期値は QQQ です。
4. CSV を選択して取り込みを実行します。
5. 取り込んだデータは price_history に保存され、同じ symbol と日付が既にある場合は上書き更新されます。

対応する列名の例:

- 日本語: 日付, 始値, 高値, 安値, 終値, 出来高
- 英語: Date, Open, High, Low, Close, Volume

多少表記が違っても、Open Price や Close Price などは自動で吸収するようにしています。

## MVPの仕様

- ベースデータは price_history に保存済みの symbol の日足終値
- 日次リターン = 当日終値 / 前日終値 - 1
- 1倍理論値 = 前日評価額 × (1 + 日次リターン)
- 2倍理論値 = 前日評価額 × (1 + 日次リターン × 2)
- 3倍理論値 = 前日評価額 × (1 + 日次リターン × 3)
- 現金部分は固定
- レバレッジ部分の評価額は 0 未満にしない
- 手数料、税金、為替、分配金は未対応

## 保存データの利用

- price_history に取り込んだCSVの日足データを保存します。
- シミュレーションは保存済みデータのみを使います。
- 指定期間のデータが不足している場合は、先にCSVを取り込む必要があります。

## 今後追加しやすい拡張点

- 手数料、信託報酬
- 為替換算と円表示
- 積立投資
- 実際の ETF / 投信データ比較
- シナリオ件数の可変化