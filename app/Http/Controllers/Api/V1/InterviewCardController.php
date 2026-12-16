<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\EntrySheet;
use App\Models\EsAnswer;
use App\Models\Event;
use App\Models\SelectionStatusHistory;
use App\Models\Task;
use App\Support\ProblemDetails;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API-44（仮）面接準備カード（設計追記案 4.13 v0.1 機能⑥）。
 * GET /api/v1/companies/{company_id}/interview-card
 *
 * 企業の次回の予定・選考ステータス・企業研究の要点・ES 回答・未完了タスクを
 * 1 つにまとめて返す（テンプレ合成。AI を呼ばない・保存をしない）。
 *
 * 含めない情報（決定 D-32 案）:
 * - 採用サイトログイン情報（company_login_infos の全部。LINE-N-025・DOC-E-006/007 と同じ扱い）
 * - マイページのリンク・自由記述（DOC-E-008/009 と同じ扱い）
 * - AI 初案（es_answers.ai_draft。DOC-E-010 と同じ扱い）
 */
class InterviewCardController extends Controller
{
    /**
     * 他人の company_id は、存在しない company_id と同じ 404 の problem+json
     * （API定義書 v18 の共通仕様。受入②・SEC-E-005 と同じ）。
     */
    public function show(Request $request, string $companyId): JsonResponse
    {
        $company = Company::query()
            ->where('user_id', $request->user()->id)
            ->find($companyId);

        if ($company === null) {
            return ProblemDetails::response(404, '企業が見つかりません', $request);
        }

        $today = CarbonImmutable::now('Asia/Tokyo')->startOfDay();

        // ① 次回の予定: 日本時間の今日 00:00 以降で最も近い 1 件
        $nextEvent = Event::query()
            ->where('user_id', $request->user()->id)
            ->where(function ($query) use ($company): void {
                $query->where('company_id', $company->id)
                    ->orWhere(function ($q) use ($company): void {
                        $q->whereNull('company_id')->where('company_name', $company->company_name);
                    });
            })
            ->where('start_at', '>=', $today)
            ->orderBy('start_at')
            ->orderBy('created_at')
            ->first();

        // ② 選考ステータスの直近 3 件の履歴（受入⑦と同じデータ）
        $history = SelectionStatusHistory::query()
            ->where('company_id', $company->id)
            ->orderByDesc('changed_at')
            ->limit(3)
            ->get();

        // ③ 企業研究の要点（免責ラベル「AI分析情報」は画面側で付ける）
        $research = $company->research_generated_at === null ? null : [
            'business_overview' => $company->research_business_overview,
            'strengths' => $company->research_strengths,
            'weaknesses' => $company->research_weaknesses,
            'selection_flow' => $company->research_selection_flow,
            'interview_questions' => $company->research_interview_questions,
            'generated_at' => $company->toArray()['research_generated_at'],
            'source_links' => $company->source_links,
        ];

        // ④ ES 回答（回答欄の全文。ai_draft は含めない）
        $sheets = EntrySheet::query()
            ->where('company_id', $company->id)
            ->orderBy('created_at')
            ->with('answers')
            ->get()
            ->map(fn (EntrySheet $sheet): array => [
                'id' => $sheet->id,
                'title' => $sheet->title,
                // answers の並びは sort_order の昇順（EntrySheet::answers）。設問の番号どおりに出す
                'questions' => $sheet->answers->sortBy('sort_order')->values()->map(fn (EsAnswer $answer): array => [
                    'id' => $answer->id,
                    'type' => array_flip(EsAnswer::ITEM_TYPES)[$answer->item_type] ?? 'free',
                    'question' => $answer->question,
                    'answer' => $answer->answer,
                    'max_chars' => $answer->max_chars,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        // ⑤ この企業の未完了タスク
        $tasks = Task::query()
            ->where('user_id', $request->user()->id)
            ->where('company_id', $company->id)
            ->where('is_done', false)
            ->orderBy('due_date')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'due_date' => $task->due_date->format('Y-m-d'),
            ])
            ->values()
            ->all();

        $eventCard = null;

        if ($nextEvent !== null) {
            $attrs = $nextEvent->toArray();

            $eventCard = [
                'id' => $nextEvent->id,
                'title' => $nextEvent->title,
                'event_type' => $nextEvent->event_type,
                'start_at' => $attrs['start_at'],
                'end_at' => $attrs['end_at'],
                // 決定23（受入③の2）: javascript: などの URL はリンクにしないので null にする
                'meeting_url' => $this->safeUrl($nextEvent->meeting_url),
                'memo' => $nextEvent->memo,
                'company_name' => $nextEvent->displayCompanyName(),
            ];
        }

        return response()->json([
            'data' => [
                'next_event' => $eventCard,
                'selection_status' => $company->selection_status,
                'status_history' => $history->map(fn (SelectionStatusHistory $h): array => [
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'changed_at' => $h->toArray()['changed_at'],
                ])->values()->all(),
                'research' => $research,
                'entry_sheets' => $sheets,
                'tasks' => $tasks,
            ],
        ]);
    }

    /**
     * 受入③の2（決定23）: http・https 以外の URL は null にしてリンク化しない。
     */
    private function safeUrl(?string $url): ?string
    {
        if ($url === null || preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        return $url;
    }
}
