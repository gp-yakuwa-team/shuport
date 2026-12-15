<?php

namespace App\Jobs;

use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use App\Support\ErrorRecorder;
use App\Support\Line\LineApiService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * LINE の定時 Push（翌日の予定・3日以内の ES 締切・未完了タスクを1通にまとめる）。
 * 20:00〜20:30 に5分ごとにスケジューラから投入され（C4）、
 * その日にまだ送っていない人にだけ送る。送信済みの記録は cache テーブルに
 * 利用者ごと・日付ごとで置く（決定事項）。月の送信数が上限に達している間は送らない。
 * 対象の項目がない連携ユーザーは送らない。
 *
 * 処理の正本は詳細設計書 4.10 v1.7 の 3.5 と 4.12 v1.4 の 2.5。
 */
class SendDailyLineDigestJob implements ShouldQueue
{
    use Queueable;

    /** 1回の実行の上限（4.10 3.5。残った利用者は次の実行で送る） */
    public int $timeout = 60;

    public int $tries = 1;

    public function handle(LineApiService $line): void
    {
        try {
            $this->run($line);
        } catch (Throwable $e) {
            ErrorRecorder::record($e, '定期処理', self::class);
        }
    }

    private function run(LineApiService $line): void
    {
        $now = CarbonImmutable::now('Asia/Tokyo');
        $today = $now->format('Y-m-d');

        // 今月の送信数と上限を LINE から取得する。取得できなければ送らずに
        // 停止扱いで終える（fail-closed。4.12 M-02）
        try {
            $remaining = $line->monthlyLimit() - $line->monthlyConsumption();
        } catch (Throwable $e) {
            ErrorRecorder::record($e, '外部サービス', 'line.api');
            $this->saveSuspension($now);

            return;
        }

        // LINE 側の反映の遅れに備え、当日にこのジョブが送った通数を差し引く（4.12 M-04）
        $pushCountKey = self::pushCountKey($today);
        $sentToday = (int) Cache::get($pushCountKey, 0);
        $effective = $remaining - $sentToday;

        if ($effective <= 0) {
            $this->saveSuspension($now);

            return;
        }

        // 残数が戻っていれば停止を解除する（停止の判定は残数が正。4.12 M-09〜M-11）
        $this->releaseSuspension();

        $tomorrow = $now->addDay();
        $sent = 0;

        User::query()
            ->whereNotNull('line_user_id')
            ->where('is_demo', false)
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($line, $today, $tomorrow, $effective, $pushCountKey, $sentToday, &$sent): bool {
                foreach ($users as $user) {
                    if ($sent >= $effective) {
                        return false;
                    }

                    if ($this->hasSent($user->line_user_id, $today)) {
                        continue;
                    }

                    $digest = $this->collect($user, $tomorrow);

                    if ($digest === null) {
                        // 送る内容がない人は記録を付けない（4.12 D-05）
                        continue;
                    }

                    try {
                        $line->push($user->line_user_id, [$this->flexMessage($digest, $tomorrow)], (string) Str::uuid());
                    } catch (Throwable $e) {
                        // 利用者ごとに記録し、残りの送信を続ける（4.12 M-08）
                        ErrorRecorder::record($e, '外部サービス', 'line.api');

                        continue;
                    }

                    $this->markSent($user->line_user_id, $today);
                    $sent++;
                    Cache::put($pushCountKey, $sentToday + $sent, $tomorrow->startOfDay());
                }

                return true;
            });

        if ($sent >= $effective) {
            $this->saveSuspension($now);
        }
    }

    /**
     * 利用者ごとに3要素を集める（4.12 2.5.3 E-01〜E-03）。
     * すべて0件なら null を返す。
     *
     * @return array{events: Collection<int, Event>, deadlines: Collection<int, Event>, tasks: Collection<int, Task>}|null
     */
    private function collect(User $user, CarbonImmutable $tomorrow): ?array
    {
        $dayStart = $tomorrow->startOfDay();
        $dayEnd = $tomorrow->endOfDay();

        $events = Event::query()
            ->where('user_id', $user->id)
            ->whereIn('event_type', ['面接', '説明会', 'その他'])
            ->whereBetween('start_at', [$dayStart, $dayEnd])
            ->orderBy('start_at')
            ->limit(10)
            ->with('company')
            ->get();

        $deadlines = Event::query()
            ->where('user_id', $user->id)
            ->where('event_type', 'ES締切')
            ->whereBetween('start_at', [$dayStart, $tomorrow->addDays(2)->endOfDay()])
            ->orderBy('start_at')
            ->limit(10)
            ->with('company')
            ->get();

        $tasks = Task::query()
            ->where('user_id', $user->id)
            ->where('is_done', false)
            ->where('due_date', '<=', $tomorrow->format('Y-m-d'))
            ->orderBy('due_date')
            ->limit(10)
            ->get();

        if ($events->isEmpty() && $deadlines->isEmpty() && $tasks->isEmpty()) {
            return null;
        }

        return ['events' => $events, 'deadlines' => $deadlines, 'tasks' => $tasks];
    }

    /**
     * Flex Message を組み立てる（4.12 2.5.3 の構成）。
     * 該当なしのセクションは見出しごと省略する。採用サイトの情報と
     * ES の本文は含めない。
     *
     * @param  array{events: Collection<int, Event>, deadlines: Collection<int, Event>, tasks: Collection<int, Task>}  $digest
     * @return array<string, mixed>
     */
    private function flexMessage(array $digest, CarbonImmutable $tomorrow): array
    {
        $sections = [];

        if ($digest['events']->isNotEmpty()) {
            $lines = [['type' => 'text', 'text' => '■ 明日の予定', 'weight' => 'bold', 'size' => 'sm']];
            foreach ($digest['events'] as $event) {
                $lines[] = [
                    'type' => 'text',
                    'text' => $event->start_at->format('H:i').' '.$this->eventLabel($event),
                    'size' => 'sm',
                    'wrap' => true,
                ];
            }
            $sections[] = $lines;
        }

        if ($digest['deadlines']->isNotEmpty()) {
            $lines = [['type' => 'text', 'text' => '■ 3日以内のES締切', 'weight' => 'bold', 'size' => 'sm']];
            foreach ($digest['deadlines'] as $event) {
                $lines[] = [
                    'type' => 'text',
                    'text' => $event->start_at->format('n/j').' '.$this->eventLabel($event),
                    'size' => 'sm',
                    'color' => '#D32F2F',
                    'wrap' => true,
                ];
            }
            $sections[] = $lines;
        }

        if ($digest['tasks']->isNotEmpty()) {
            $lines = [['type' => 'text', 'text' => '■ 未完了タスク', 'weight' => 'bold', 'size' => 'sm']];
            foreach ($digest['tasks'] as $task) {
                // 期限が実行日以前なら期限切れ（実行日の翌日が対象日のため）
                $overdue = $task->due_date->format('Y-m-d') < $tomorrow->format('Y-m-d');
                $line = [
                    'type' => 'text',
                    'text' => $task->due_date->format('n/j').' '.$task->title.($overdue ? '（期限切れ）' : ''),
                    'size' => 'sm',
                    'wrap' => true,
                ];
                if ($overdue) {
                    $line['color'] = '#D32F2F';
                }
                $lines[] = $line;
            }
            $sections[] = $lines;
        }

        $body = [];
        foreach ($sections as $i => $lines) {
            if ($i > 0) {
                $body[] = ['type' => 'separator'];
            }
            array_push($body, ...$lines);
        }

        return [
            'type' => 'flex',
            'altText' => '明日の予定と締切（'.$tomorrow->format('n月j日').'）',
            'contents' => [
                'type' => 'bubble',
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        ['type' => 'text', 'text' => '明日の予定と締切', 'weight' => 'bold', 'size' => 'md'],
                    ],
                ],
                'body' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'spacing' => 'md',
                    'contents' => $body,
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [
                        [
                            'type' => 'button',
                            'action' => [
                                'type' => 'uri',
                                'label' => 'カレンダーを開く',
                                'uri' => rtrim((string) config('app.url'), '/').'/calendar',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function eventLabel(Event $event): string
    {
        $company = $event->company?->company_name;

        return $company === null || $company === '' ? $event->title : $company.' '.$event->title;
    }

    private function saveSuspension(CarbonImmutable $now): void
    {
        $resumeOn = $now->addMonthNoOverflow()->startOfMonth()->format('Y-m-d');

        DB::table('app_states')->updateOrInsert(
            ['key' => 'line_digest_suspension'],
            [
                'value' => json_encode(['suspended' => true, 'resume_on' => $resumeOn]),
                'updated_at' => now(),
            ],
        );
    }

    private function releaseSuspension(): void
    {
        DB::table('app_states')->updateOrInsert(
            ['key' => 'line_digest_suspension'],
            [
                'value' => json_encode(['suspended' => false, 'resume_on' => null]),
                'updated_at' => now(),
            ],
        );
    }

    public function hasSent(string $lineUserId, string $date): bool
    {
        return Cache::has(self::sentKey($lineUserId, $date));
    }

    public function markSent(string $lineUserId, string $date): void
    {
        // 記録の期限は翌日の 0:00（JST）
        $expiresAt = CarbonImmutable::now('Asia/Tokyo')->addDay()->startOfDay();

        Cache::put(self::sentKey($lineUserId, $date), true, $expiresAt);
    }

    /**
     * キーは LINEユーザーID のハッシュ値と日本時間の日付（決定事項）。
     */
    private static function sentKey(string $lineUserId, string $date): string
    {
        return 'line:digest:'.hash('sha256', $lineUserId).':'.$date;
    }

    /**
     * 当日にこのジョブが送った通数のキー（4.12 M-04）。
     */
    private static function pushCountKey(string $date): string
    {
        return 'line:push:'.$date;
    }
}
