<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Task;
use App\Support\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    /**
     * API-32 タスク一覧取得: タスクの一覧を返す（No.9）。
     * 既定は未完了のみ。include_done=true のときは完了済みも含め、
     * 完了済みは後ろに置く。並びは未完了・完了の区分ごとに due_date 昇順
     * （詳細設計書 v6 付録A）。企業名は紐づく企業から出す。
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'include_done' => ['nullable', 'boolean'],
        ]);

        $query = Task::query()
            ->where('user_id', $request->user()->id)
            ->with('company:id,company_name')
            ->orderBy('is_done')
            ->orderBy('due_date')
            ->orderBy('created_at');

        if (! ($validated['include_done'] ?? false)) {
            $query->where('is_done', false);
        }

        $tasks = $query->get()
            ->map(fn (Task $task) => $task->toApiArray())
            ->values();

        return response()->json(['data' => $tasks]);
    }

    /**
     * API-33 タスク登録: タスクを登録する（M3）。
     * 他人の企業を company_id に指定したら 404（詳細設計書 v6 で API-33 にも明記）。
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:50'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'company_id' => ['nullable', 'uuid'],
        ]);

        $company = $this->resolveCompany($request, $validated['company_id'] ?? null);
        if ($company instanceof JsonResponse) {
            return $company;
        }

        $task = Task::create([
            'user_id' => $request->user()->id,
            'company_id' => $validated['company_id'] ?? null,
            'title' => $validated['title'],
            'due_date' => $validated['due_date'],
        ]);
        $task->setRelation('company', $company);

        return response()->json(['data' => $task->toApiArray()], 201);
    }

    /**
     * API-34 タスク変更: タスクを変える（M3。完了チェックを含む）。
     * title・due_date・is_done は必須で、company_id は省略すると未選択に戻る
     * （全項目の置き換え）。他人のタスクは 404、他人の企業を指定しても 404。
     */
    public function update(Request $request, string $taskId): JsonResponse
    {
        $task = $this->ownTask($request, $taskId);
        if ($task instanceof JsonResponse) {
            return $task;
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:50'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'is_done' => ['required', 'boolean'],
            'company_id' => ['nullable', 'uuid'],
        ]);

        $company = $this->resolveCompany($request, $validated['company_id'] ?? null);
        if ($company instanceof JsonResponse) {
            return $company;
        }

        $task->update([
            'company_id' => $validated['company_id'] ?? null,
            'title' => $validated['title'],
            'due_date' => $validated['due_date'],
            'is_done' => $validated['is_done'],
        ]);
        $task->setRelation('company', $company);

        return response()->json(['data' => $task->toApiArray()]);
    }

    /**
     * API-42 タスク削除: タスクを削除する（M3・No.9）。
     * API定義書 v18 に受け口が無かったため新設した（予定の削除 API-31 と
     * そろえ、変更 API-34 とは分けている）。他人のタスクは 404 を返す。
     * API定義書と詳細設計書（付録A A.4）への追加が別途必要。
     * ※ タスク削除は作らない決定のため、受け口のまま残す。
     */
    public function destroy(Request $request, string $taskId): JsonResponse
    {
        return ProblemDetails::response(501, '未実装です', $request);
    }

    /**
     * 自分のタスクを返す。他人のタスク・存在しないタスクは 404 の problem+json。
     */
    private function ownTask(Request $request, string $taskId): Task|JsonResponse
    {
        $task = Task::query()
            ->where('user_id', $request->user()->id)
            ->find($taskId);

        if ($task === null) {
            return ProblemDetails::response(404, 'タスクが見つかりません', $request);
        }

        return $task;
    }

    /**
     * company_id が指す自分の企業を返す。指定が無ければ null、
     * 他人の企業・存在しない企業は 404 の problem+json。
     */
    private function resolveCompany(Request $request, ?string $companyId): Company|JsonResponse|null
    {
        if ($companyId === null) {
            return null;
        }

        $company = Company::query()
            ->where('user_id', $request->user()->id)
            ->find($companyId);

        if ($company === null) {
            return ProblemDetails::response(404, '企業が見つかりません', $request);
        }

        return $company;
    }
}
