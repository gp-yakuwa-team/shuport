#!/bin/bash
# 本番（Render）の起動スクリプト。
# Web（Apache）とキューワーカー、スケジューラを1台で並行起動する。
# ワーカーやスケジューラが落ちても Web は出し続け、落ちた側は自動で立て直す。
# 起動時に cache:clear / optimize:clear は実行しない（決定9）。

cd /var/www/html || exit 1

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

run_worker &
run_scheduler &

# Web はフォアグラウンドで起動する（コンテナの本体）。
exec apache2-foreground
