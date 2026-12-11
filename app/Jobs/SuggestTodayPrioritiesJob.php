<?php

namespace App\Jobs;

use App\Support\ErrorRecorder;
use App\Support\TodayPrioritiesSuggester;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * 「今日やること」AI 優先付けの生成（設計追記案 4.13 v0.1 機能⑨）。
 * 失敗したときは cache を作らずに終えるため、API は引き続き fallback を返す
 * （新規 AI 生成だけが休止になり、ダッシュボードのほかの機能は使える）。
 * 入力の本文（タイトル）はログに出さない（3.4 セキュリティ設計 8-4）。
 */
class SuggestTodayPrioritiesJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    public int $tries = 1;

    public function __construct(
        private readonly string $userId,
    ) {}

    public function handle(TodayPrioritiesSuggester $suggester): void
    {
        try {
            $suggester->generate($this->userId);
        } catch (Throwable $e) {
            // SQLSTATE とエラー種別だけを記録する（error_logs。個人情報は出さない）
            ErrorRecorder::record($e, 'AI処理', self::class);
        }
    }
}
