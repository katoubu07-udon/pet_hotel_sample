# わんこのおうち｜ペットホテル・トリミング予約

犬の飼い主と施設スタッフを想定した予約管理アプリケーションです。飼い主がペット情報と予約を管理し、スタッフが予約状況や施術・お預かり記録を確認できます。

就職活動用の公開デモとして制作しています。実在する施設ではなく、実際の予約はできません。デモでは架空の情報を使用し、個人情報や私的な写真は登録しないでください。

- **公開URL**：未準備
- **画面写真**：未準備
- **公開状況**：AWSでの公開は2027年4月予定。現在はローカルのデモ環境まで確認済みです。
- 施設紹介の画像はAI生成による架空施設のイメージです。

## 想定利用者と課題

飼い主がペット情報とホテル・トリミングの予約を確認でき、施設スタッフが予約状況と対応に必要な情報を確認できることを想定しています。予約枠の重複や定員、ペットの食事・アレルギーなどの情報、来店後の対応履歴を扱います。

## 主な機能

### 飼い主向け

- 会員登録、ログイン・ログアウト
- ペットの登録・編集・削除。写真、ワクチン期限、食事やアレルギー、投薬に関する情報などを登録
- ホテル・トリミング・シャンプーのメニュー確認と予約。確認画面で内容を確認し、備考やトリミングの参考画像を添付
- 自分の予約の確認と、条件を満たす予約のキャンセル
- ワクチン有効期限の未登録・期限間近・期限切れの表示

### 管理者向け

- 日付を指定した予約一覧、ホテルの空室数、来店中のペット数の確認
- 予約ステータスの変更と変更履歴の確認
- ペットのカルテで飼い主情報、注意事項、予約履歴、施術・お預かり記録を確認し、記録を追加
- メニューの登録・編集・受付終了・削除

## 使用技術

バージョンは composer.json と package.json の指定です。^ は許容するバージョン範囲を表します。

| 技術 | 指定バージョン |
| --- | --- |
| PHP | ^8.3 |
| Laravel | ^13.17 |
| PHPUnit | ^12.5.12 |
| Bootstrap | 5.3 |
| Bootstrap Icons | ^1.13.2 |
| Vite | ^8.0.0 |
| Laravel Vite Plugin | ^3.1 |
| jQuery | ^4.1.0 |

画面はBlade、CSS、JavaScriptで実装しています。ローカル環境ではSQLiteを使用します。ComposerとNode.js・npmが必要です。

## 実装で工夫した点

- **所有者・管理者の権限制御**：ペットや予約はログイン中の飼い主との関連から取得し、管理画面には管理者向けの認可を適用しています。
- **非公開画像の配信**：ペット写真と予約の参考画像を非公開のlocalディスクに保存し、認証・権限を確認するルートから配信します。一時画像は利用者と入力中の予約に紐付けて扱い、期限切れの未使用画像を整理するコマンドも用意しています。
- **予約の重複・定員判定**：ホテルは全メニュー共通の2室、トリミングなどはメニューごとの定員を判定します。同じペットの同種予約の重複を防ぎ、ホテル滞在中のトリミングは施術時間全体が滞在期間に収まる場合に扱います。
- **同時確定・二重送信への対応**：SQLiteのトランザクション内で書き込み権を取得した後、入力と空き状況を再確認します。競合時は再確認を促し、同じ予約の再送は重複判定で受け付けません。
- **ステータス変更履歴とカルテ**：予約の状態変更時に変更者・変更前後・日時を記録します。カルテではペットの予約履歴と施術・お預かり記録を参照でき、来店済み・完了の予約に記録を追加できます。

予約や記録の日時は日本時間で入力・表示し、DBにはUTCで保存します。

## ローカルでの起動

以下はプロジェクトルートで実行します。PHP、Composer、SQLiteを利用できるPHP拡張、Node.js、npmを事前に用意してください。

### 通常環境の初回セットアップ

既存の .env やDBがある場合は、それらを上書きせず現在の設定を確認してください。新規環境では次の手順で準備します。

~~~sh
composer install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
php artisan migrate
npm install
npm run build
~~~

.env.example はSQLiteを既定としています。起動後は表示されたローカルURLにアクセスします。

~~~sh
php artisan serve
~~~

CSSやJavaScriptを開発中に更新する場合は、別のターミナルで npm run dev を実行できます。管理画面を確認する管理者は、対話式の php artisan app:create-admin で作成できます。

### デモ環境の準備と起動

デモ用の .env.demo はGit管理対象外です。新規環境では通常環境のセットアップで依存関係を用意した後、次のファイルとディレクトリを準備します。既存の .env.demo がある場合、コピーやキーの再生成は行わず、設定を確認してください。

~~~sh
cp .env.example .env.demo
touch database/demo.sqlite
mkdir -p storage/app/demo storage/framework/demo-sessions
~~~

.env.demo を編集し、次の値を設定します。パスは使用する環境のプロジェクトルートからの**絶対パス**に置き換えてください。DB接続を上書きする DB_URL を使用しないことも確認します。

~~~dotenv
APP_ENV=demo
DB_CONNECTION=sqlite
DB_DATABASE="/プロジェクトの絶対パス/database/demo.sqlite"
FILESYSTEM_DISK=local
LOCAL_FILESYSTEM_ROOT="/プロジェクトの絶対パス/storage/app/demo"
SESSION_DRIVER=file
SESSION_FILES_PATH="/プロジェクトの絶対パス/storage/framework/demo-sessions"
SESSION_COOKIE=pet_hotel_demo_session
CACHE_STORE=database
QUEUE_CONNECTION=sync
~~~

新規作成したデモ環境に専用のアプリケーションキーを生成します。設定キャッシュがあると環境切り替えが反映されないため、切り替える前に解除します。

~~~sh
php artisan config:clear
APP_ENV=demo php artisan key:generate
~~~

マイグレーションの前に、実際のSQLite接続先と画像ディスクがデモ用の場所であることを確認します。次の確認は接続先が条件に合わなければエラーになります。

~~~sh
APP_ENV=demo php artisan tinker --execute="app(\\App\\Services\\DemoSeed::class)->assertDestination(); echo 'デモ用保存先を確認しました';"
APP_ENV=demo php artisan migrate
APP_ENV=demo php artisan migrate:status
~~~

架空データの計画はDBに登録せずに表示できます。基準日を省略すると日本時間の今日を使います。

~~~sh
APP_ENV=demo php artisan app:demo-plan --date=2027-04-30
~~~

デモデータの初回登録は対話式です。計画を確認してから、画面の指示に従って管理者用・飼い主用のパスワードを設定します。対象テーブルに既存データがある場合は登録を中止します。

~~~sh
APP_ENV=demo php artisan app:demo-seed
~~~

基準日を指定する場合は、例えば次のように実行します。

~~~sh
APP_ENV=demo php artisan app:demo-seed --date=2027-04-30
~~~

デモ環境を起動します。

~~~sh
APP_ENV=demo php artisan serve --port=8001
~~~

ブラウザで http://127.0.0.1:8001/ を開きます。

デモ用SQLite、画像、一時画像、ファイルセッションは通常環境と分離しています。通常環境に戻すときは、設定キャッシュがないことを確認し、APP_ENV=demo を付けずに起動します。

### 一時画像の整理

予約に使われていない期限切れの参考画像を整理するコマンドは、Laravelのスケジュールで1時間ごとに定義されています。ローカルのデモ環境で手動実行する場合は、プロジェクトルートで次を実行します。

~~~sh
APP_ENV=demo php artisan reservations:prune-cut-images
~~~

AWS公開時には、デモ環境の設定でスケジュールを定期実行し、実行結果を確認する必要があります。公開サーバーの具体的な設定は、構成決定後に行います。

## 自動テストとビルド

~~~sh
php artisan test
npm run build
~~~

テストには、所有者・管理者のアクセス制御、非公開画像、予約の重複や同時確定、ステータス変更と履歴、カルテ、デモ環境の表示・初回登録などの検証が含まれます。テスト設定はSQLiteのメモリDBを使い、同時実行などの一部テストでは一時DBを使用します。

## 開発について

AIを活用して開発し、本人が仕様の決定とブラウザ確認を行いました。
