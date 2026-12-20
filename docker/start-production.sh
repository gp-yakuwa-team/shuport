#!/bin/bash
# 本番（Render）の起動スクリプト。
# Web（Apache）とキューワーカー、スケジューラを1台で並行起動する。
# ワーカーやスケジューラが落ちても Web は出し続け、落ちた側は自動で立て直す。
# 起動時に cache:clear / optimize:clear は実行しない（決定9）。

cd /var/www/html || exit 1

# Web サーバーの切り替え（apache｜octane。既定は apache）。
# それ以外の値のときは apache で起動し、ログに出す。
APP_SERVER="${APP_SERVER:-apache}"
if [ "$APP_SERVER" != "apache" ] && [ "$APP_SERVER" != "octane" ]; then
    echo "[startup] APP_SERVER=${APP_SERVER} は使えない値なので apache で起動します"
    APP_SERVER=apache
fi
echo "[startup] Web サーバー：${APP_SERVER}"

# Octane ではワーカーが DB の接続を持ち続けるので、PDO の持続的な接続は使わない
# （接続が切れたときに、切れた接続が返されるのを避ける）。
# optimize が設定をキャッシュするので、optimize より前に上書きする。
if [ "$APP_SERVER" = "octane" ]; then
    export DB_PERSISTENT=false
fi

# 設定・ルート・ビュー・イベントのキャッシュを作成する（毎回の読み直しをなくす）。
# キャッシュの「削除」（cache:clear / optimize:clear）は実行しない（決定9）。
# php artisan optimize（キャッシュの作成）は決定9で使用可とされている。
# 失敗しても起動は止めない（キャッシュ無しでも動作はする）。
# 結果は Render の Logs からも見えるよう、標準出力にも出す（tee でファイルにも残す）。
# 無料プランではコンテナ内のファイルが見られないため、失敗に気づけるようにする。
echo "[startup] php artisan optimize を実行します"
su -s /bin/bash www-data -c "php artisan optimize" 2>&1 | tee -a storage/logs/optimize.log || true
echo "[startup] php artisan optimize が終わりました"
# OPcache が読み込まれているかも Render の Logs で確定できるよう、モジュール一覧の該当行も出す
echo "[startup] OPcache module: $(php -m | grep -i opcache || echo 'not loaded')"

# キューワーカー（AI ジョブ・LINE 処理などの実行役）。
# ジョブごとの制限時間は各ジョブの $timeout（最長40秒）が正で、
# ワーカー側の上限（60秒）はそれを打ち切らない値にする。再試行はしない。
run_worker() {
    while true; do
        su -s /bin/bash www-data -c "php artisan queue:work --tries=1 --timeout=60 --sleep=3" >> storage/logs/worker.log 2>&1
        sleep 10
    done
}

# スケジューラ（定時 Push・自動削除・CR-05 などの起動役）。
run_scheduler() {
    while true; do
        su -s /bin/bash www-data -c "php artisan schedule:work" >> storage/logs/scheduler.log 2>&1
        sleep 10
    done
}

# 手元で試すときに止められるよう、false のときだけ動かさない（既定は動かす）。
if [ "${RUN_QUEUE_WORKER:-true}" = "false" ]; then
    echo "[startup] キューのワーカーは動かしません（RUN_QUEUE_WORKER=false）"
else
    run_worker &
fi
if [ "${RUN_SCHEDULER:-true}" = "false" ]; then
    echo "[startup] スケジューラは動かしません（RUN_SCHEDULER=false）"
else
    run_scheduler &
fi

# Web はフォアグラウンドで起動する（コンテナの本体）。
# octane：RoadRunner（.rr.yaml。10000番・ワーカー3つ・500回で入れ替え）を www-data で動かす。
if [ "$APP_SERVER" = "octane" ]; then
    exec su -s /bin/bash www-data -c "exec rr serve -c /var/www/html/.rr.yaml"
fi
exec apache2-foreground
