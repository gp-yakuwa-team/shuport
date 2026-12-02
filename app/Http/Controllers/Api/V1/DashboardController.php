<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Event;
use App\Models\Task;
use App\Support\LineDigestSuspension;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * API-14 ダッシュボード取得: 直近7日間の予定、締切が近い ES とタスク、選考状況別の件数、未完了のタスク、LINE 通知の停止状態を返す。
     * 日付の範囲は日本時間の暦日で数える（今日を含めて7日間／3日後まで。詳細設計書 v6 付録A）。
     */
    public function show(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $today = CarbonImmutable::now('Asia/Tokyo')->startOfDay();
        $todayDate = $today->format('Y-m-d');

        $upcomingEvents = Event::query()
            ->where('user_id', $userId)
            ->whereBetween('start_at', [$today, $today->addDays(6)->endOfDay()])
            ->with('company:id,company_name')
            ->orderBy('start_at')
            ->orderBy('created_at')
            ->limit(10)
            ->get()
            ->map(function (Event $event) {
                $attrs = $event->toArray();

                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'event_type' => $event->event_type,
                    'start_at' => $attrs['start_at'],
                    'end_at' => $attrs['end_at'],
                    'company_id' => $event->company_id,
                    'company_name' => $event->displayCompanyName(),
                ];
            })
            ->values();

        $dueSoonEvents = Event::query()
            ->where('user_id', $userId)
            ->where('event_type', 'ES締切')
            ->where('start_at', '>=', $today)
            ->where('start_at', '<', $today->addDays(4))
            ->with('company:id,company_name')
            ->orderBy('start_at')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Event $event) => [
                'kind' => 'event',
                'id' => $event->id,
                'title' => $event->title,
                // toArray() の start_at は日本時間の ISO 8601。その日付部分が締切日
                'due_at' => substr($event->toArray()['start_at'], 0, 10),
                'company_id' => $event->company_id,
                'company_name' => $event->displayCompanyName(),
            ]);

        $dueSoonTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_done', false)
            ->whereBetween('due_date', [$todayDate, $today->addDays(3)->format('Y-m-d')])
            ->with('company:id,company_name')
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Task $task) => [
                'kind' => 'task',
                'id' => $task->id,
                'title' => $task->title,
                'due_at' => $task->due_date->format('Y-m-d'),
                'company_id' => $task->company_id,
                'company_name' => $task->company?->company_name,
            ]);

        $dueSoon = $dueSoonEvents
            ->concat($dueSoonTasks)
            ->sortBy('due_at')
            ->take(10)
            ->values();

        $statusCounts = Company::query()
            ->where('user_id', $userId)
            ->selectRaw('selection_status, count(*) as aggregate')
            ->groupBy('selection_status')
            ->pluck('aggregate', 'selection_status');

        $selectionStatusCounts = [];
        foreach (Company::SELECTION_STATUSES as $status) {
            $selectionStatusCounts[$status] = (int) ($statusCounts[$status] ?? 0);
        }

        $incompleteTasks = Task::query()
            ->where('user_id', $userId)
            ->where('is_done', false)
            ->with('company:id,company_name')
            ->orderByRaw('case when due_date < ? then 0 else 1 end', [$todayDate])
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->limit(10)
            ->get()
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'due_date' => $task->due_date->format('Y-m-d'),
                'company_id' => $task->company_id,
                'company_name' => $task->company?->company_name,
            ])
            ->values();

        $user = $request->user();

        return response()->json(['data' => [
            'upcoming_events' => $upcomingEvents,
            'due_soon' => $dueSoon,
            'selection_status_counts' => $selectionStatusCounts,
            'incomplete_tasks' => $incompleteTasks,
            'is_demo' => (bool) $user->is_demo,
            'line_linked' => $user->line_user_id !== null && $user->line_user_id !== '',
            'line_digest_suspended' => LineDigestSuspension::isSuspended(),
        ]]);
    }
}
