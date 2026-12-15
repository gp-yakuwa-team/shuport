<?php

namespace App\Console\Commands;

use App\Support\DemoLoginPeriod;
use App\Support\ErrorRecorder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 体験用データの初期化（CR-05（仮）・決定29・詳細設計書 v7 第5章）。
 *
 * 体験用ログインの期間中だけ動く（スケジューラが毎日 3:30 に呼ぶ）。
 * 失敗したら error_logs に「定期処理」として記録し、失敗で終わる。
 */
class ResetDemoDataCommand extends Command
{
    protected $signature = 'shuport:reset-demo-data';

    protected $description = '体験用アカウントのデータを初期状態へ戻す（CR-05）';

    public function handle(DemoDataSeeder $seeder): int
    {
        if (! DemoLoginPeriod::coversToday()) {
            $this->info('体験用ログインの期間外のため、初期化しません。');

            return self::SUCCESS;
        }

        try {
            DB::transaction(static function () use ($seeder): void {
                $seeder->run();
            });
        } catch (Throwable $e) {
            ErrorRecorder::record($e, '定期処理');
            $this->error('体験用データの初期化に失敗しました。');

            return self::FAILURE;
        }

        $this->info('体験用データを初期化しました。');

        return self::SUCCESS;
    }
}
