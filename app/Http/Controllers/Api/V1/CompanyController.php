<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCompanyRequest;
use App\Http\Requests\Api\V1\UpdateJobInfoRequest;
use App\Jobs\AiJobBase;
use App\Jobs\RefreshCompanyTopicsJob;
use App\Jobs\ResearchCompanyJob;
use App\Models\AiJob;
use App\Models\Company;
use App\Models\CompanyLoginInfo;
use App\Models\EntrySheet;
use App\Models\SelectionStatusHistory;
use App\Support\Ai\GeminiApiService;
use App\Support\Ai\IndustrySuggestion;
use App\Support\AiUsageGate;
use App\Support\ErrorRecorder;
use App\Support\LoginInfoCipher;
use App\Support\LoginInfoCipherException;
use App\Support\ProblemDetails;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    /**
     * API-07 企業登録＆AI研究開始判断（API定義書 v18 6.3）。
     * 企業を登録し、原則として ResearchCompanyJob を投入して 202 を返す。
     * 企業研究の上限（体験用は全体の上限）に達している場合とメインAIが使えない場合は、
     * 企業登録のみ完了して 201 を返す（研究を始めなかった場合は回数に数えない）。
     * 同じ企業の二重登録は 409（登録済み企業の company_id を含める）。
     */
    public function store(StoreCompanyRequest $request): JsonResponse
    {
        $user = $request->user();
        $companyName = trim((string) $request->validated('name'));
        $name = Company::normalizeName($companyName);

        $existing = Company::query()
            ->where('user_id', $user->id)
            ->where('normalized_company_name', $name)
            ->first();

        if ($existing !== null) {
            return new JsonResponse([
                'type' => 'about:blank',
                'title' => 'Conflict',
                'status' => 409,
                'detail' => 'この企業はすでに登録されています',
                'instance' => '/'.$request->path(),
                'company_id' => $existing->id,
            ], 409, ['Content-Type' => 'application/problem+json']);
        }

        $company = Company::create([
            'user_id' => $user->id,
            // 企業名は入力したまま保存し、画面にはこの名前を出す（DB定義書 v8）
            'company_name' => $companyName,
            'normalized_company_name' => $name,
            'industry' => $request->validated('industry'),
            'job_info_text' => $request->validated('job_description'),
            'selection_status' => '検討中',
        ]);

        $base = [
            'company_id' => $company->id,
            'name' => $company->company_name,
        ];

        if ($user->is_demo && ! AiUsageGate::demoAllowed()) {
            return response()->json(['data' => $base + [
                'job_id' => null,
                'research_job_status' => 'limit_reached',
                'message' => '本日の体験用AI生成の上限に達しました',
            ]], 201);
        }

        if (! AiUsageGate::researchAllowed($user->id)) {
            return response()->json(['data' => $base + [
                'job_id' => null,
                'research_job_status' => 'limit_reached',
                'message' => '企業を登録しました。本日の企業研究の上限（20回）に達したため、企業研究は行っていません',
            ]], 201);
        }

        if (! app(GeminiApiService::class)->isAvailable()) {
            $this->recordFailedJob('企業研究', $company->id);

            return response()->json(['data' => $base + [
                'job_id' => null,
                'research_job_status' => 'skipped_ai_unavailable',
                'message' => '企業研究を作成できませんでした（メインAIの復旧後に再実行できます）',
            ]], 201);
        }

        $job = $this->startResearch($user->id, $company->id);

        return response()->json(['data' => $base + [
            'job_id' => $job->id,
            'research_job_status' => 'queued',
            'estimated_seconds' => 30,
            'message' => '企業登録を完了し、AI企業研究ジョブをキューへ投入しました。',
        ]], 202);
    }

    /**
     * API-09 企業研究の開始・再実行（API定義書 v18 6.5）。
     * 他人の企業は 404。処理中の同じジョブがあれば 202 でその job_id を返す（決定25）。
     * 上限到達時は 429、メインAIが使えない場合は 200 で skipped_ai_unavailable を返す。
     * 研究結果がある企業でも受け付け、30日以内の研究結果があっても作り直す（2026年12月8日 決定A-2）。
     */
    public function research(Request $request, string $companyId): JsonResponse
    {
        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        // 同じ企業の二重投入を防ぐ（4.10 2.4）。確認から投入までをロックの中で行う。取れないときは SV 判断（2026-12-04）
        try {
            return Cache::lock('research:'.$company->id, 10)->block(10, function () use ($request, $company): JsonResponse {
                $inFlight = $this->inFlightJob($company->id, '企業研究');

                if ($inFlight !== null) {
                    return response()->json(['data' => [
                        'company_id' => $company->id,
                        'job_id' => $inFlight->id,
                        'research_job_status' => 'queued',
                        'estimated_seconds' => 30,
                    ]], 202);
                }

                if (! AiUsageGate::researchAllowed($request->user()->id)) {
                    return ProblemDetails::response(429, '本日の企業研究の上限（20回）に達しました。明日以降に再実行できます', $request);
                }

                if (! app(GeminiApiService::class)->isAvailable()) {
                    $this->recordFailedJob('企業研究', $company->id);

                    return response()->json(['data' => [
                        'company_id' => $company->id,
                        'job_id' => null,
                        'research_job_status' => 'skipped_ai_unavailable',
                    ]]);
                }

                $job = $this->startResearch($request->user()->id, $company->id);

                return response()->json(['data' => [
                    'company_id' => $company->id,
                    'job_id' => $job->id,
                    'research_job_status' => 'queued',
                    'estimated_seconds' => 30,
                ]], 202);
            });
        } catch (LockTimeoutException) {
            return $this->lockTimeoutResponse($request, $company->id, '企業研究', 'research_job_status');
        }
    }

    /**
     * API-10 最新トピックス再取得（API定義書 v18 6.6）。
     * 他人の企業は 404。処理中の同じジョブがあれば 202 でその job_id を返す（決定25）。
     * 上限到達時は 429、メインAIが使えない場合は 200 で topics_status = unavailable を返す。
     */
    public function refreshTopics(Request $request, string $companyId): JsonResponse
    {
        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        // 同じ企業のトピックスの二重投入を防ぐ（4.10 2.4）。確認から投入までをロックの中で行う。取れないときは SV 判断（2026-12-04）
        try {
            return Cache::lock('topics:'.$company->id, 10)->block(10, function () use ($request, $company): JsonResponse {
                $inFlight = $this->inFlightJob($company->id, '最新トピックス再取得');

                if ($inFlight !== null) {
                    return response()->json(['data' => [
                        'company_id' => $company->id,
                        'job_id' => $inFlight->id,
                        'topics_status' => 'queued',
                        'estimated_seconds' => 30,
                    ]], 202);
                }

                if (! AiUsageGate::researchAllowed($request->user()->id)) {
                    return ProblemDetails::response(429, '本日の企業研究の上限（20回）に達しました。明日以降に再実行できます', $request);
                }

                if (! app(GeminiApiService::class)->isAvailable()) {
                    return response()->json(['data' => [
                        'company_id' => $company->id,
                        'job_id' => null,
                        'topics_status' => 'unavailable',
                    ]]);
                }

                $usageLog = AiUsageGate::record($request->user()->id, (string) config('ai.gemini.model'), '最新トピックス再取得');
                $job = AiJobBase::createRecord('最新トピックス再取得', $company->id);
                RefreshCompanyTopicsJob::dispatch($job->id, $company->id, $request->user()->id, $usageLog->id);

                return response()->json(['data' => [
                    'company_id' => $company->id,
                    'job_id' => $job->id,
                    'topics_status' => 'queued',
                    'estimated_seconds' => 30,
                ]], 202);
            });
        } catch (LockTimeoutException) {
            return $this->lockTimeoutResponse($request, $company->id, '最新トピックス再取得', 'topics_status');
        }
    }

    /**
     * API-17 業界の候補: 企業名から業界の候補を1つ返す（No.6）。AI を同期で呼び、
     * AI生成の回数制限（1時間20回）の対象。総 deadline は15秒（仮。AI設計書 V5 3.2.4）。
     * 上限・AI の失敗・分類できない場合は 200 で industry=null を返す（R-P04-04）。
     */
    public function industrySuggestion(Request $request, IndustrySuggestion $suggestion): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:100'],
        ]);

        return response()->json(['data' => [
            'industry' => $suggestion->suggest($request->user(), $validated['company_name']),
        ]]);
    }

    /**
     * API-18 企業一覧取得: 企業一覧（No.5）を返す（検索・絞り込み。詳細設計書 v5 付録A A.4）。
     * 並び順は updated_at 降順・同値は id 昇順、es_deadline_at を含める（2026-11-27 SV 回答）。
     * search は企業名の部分一致（大文字・小文字は区別せず、全角・半角は区別する。% _ \ は文字として扱う）。
     * research_status・es_deadline_at は企業の数によらず1回ずつの問い合わせで取る。
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Company::SELECTION_STATUSES)],
        ]);

        $query = Company::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')
            ->orderBy('id');

        if (isset($validated['search'])) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $validated['search']);
            $query->whereRaw("lower(company_name) like lower(?) escape '\\'", ['%'.$escaped.'%']);
        }

        if (isset($validated['status'])) {
            $query->where('selection_status', $validated['status']);
        }

        $companies = $query->get();

        if ($companies->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $ids = $companies->pluck('id')->all();

        $researchJobs = AiJob::query()
            ->whereIn('company_id', $ids)
            ->where('job_type', '企業研究')
            ->orderByDesc('created_at')
            ->get()
            ->unique('company_id')
            ->keyBy('company_id');

        $now = now();
        $deadlines = DB::table('events')
            ->whereIn('company_id', $ids)
            ->where('event_type', 'ES締切')
            ->groupBy('company_id')
            ->selectRaw('company_id, min(case when start_at >= ? then start_at end) as next_at, max(case when start_at < ? then start_at end) as last_at', [$now, $now])
            ->get()
            ->keyBy('company_id');

        $data = $companies->map(function (Company $company) use ($researchJobs, $deadlines) {
            // toArray() で日時を +09:00 の形にする（FormatsDatesForApi。決定20）
            $attrs = $company->toArray();
            $deadline = $deadlines->get($company->id);
            $deadlineAt = $deadline->next_at ?? $deadline->last_at ?? null;

            return [
                'id' => $company->id,
                'company_name' => $company->company_name,
                'industry' => $company->industry,
                'selection_status' => $company->selection_status,
                'research_status' => $researchJobs->get($company->id)?->apiStatus(),
                // 集計の値はモデルの casts が効かないため、FormatsDatesForApi::serializeDate と同じ形（Y-m-d\TH:i:sP）にする
                'es_deadline_at' => $deadlineAt === null ? null
                    : CarbonImmutable::parse((string) $deadlineAt)->setTimezone('Asia/Tokyo')->format('Y-m-d\TH:i:sP'),
                'created_at' => $attrs['created_at'],
                'updated_at' => $attrs['updated_at'],
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    /**
     * API-19 企業詳細取得: 企業詳細モーダル（M1）の①③④タブの内容と、選考ステータスの履歴を返す。
     * 他人の企業・存在しない企業は 404（詳細設計書 v5 付録A A.4）。
     * research は research_generated_at、topics は topics_fetched_at が空なら null。
     * research_status は最新の企業研究ジョブの状態（API-11 と同じ形）。
     * entry_sheets は③タブの ES の一覧（設問と回答は含めない。中身は API-24。2026-11-28 決定 No.8）。
     */
    public function show(Request $request, string $companyId): JsonResponse
    {
        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        // toArray() で日時を +09:00 の形にする（FormatsDatesForApi。決定20）
        $attrs = $company->toArray();

        $research = $company->research_generated_at === null ? null : [
            'business_overview' => $company->research_business_overview,
            'strengths' => $company->research_strengths,
            'weaknesses' => $company->research_weaknesses,
            'selection_flow' => $company->research_selection_flow,
            'interview_questions' => $company->research_interview_questions,
            'latest_topics' => $company->research_latest_topics,
            'generated_at' => $attrs['research_generated_at'],
            'source_links' => $company->source_links,
            'search_suggestions_html' => $company->search_suggestions_html,
            'search_queries' => $company->research_search_queries,
        ];

        $topics = $company->topics_fetched_at === null ? null : [
            'search_suggestions_html' => $company->topics_search_suggestions_html,
            'source_links' => $company->topics_source_links,
            'search_queries' => $company->topics_search_queries,
            'fetched_at' => $attrs['topics_fetched_at'],
        ];

        $researchJob = AiJob::query()
            ->where('company_id', $company->id)
            ->where('job_type', '企業研究')
            ->latest('created_at')
            ->first();

        $histories = SelectionStatusHistory::query()
            ->where('company_id', $company->id)
            ->orderByDesc('changed_at')
            ->orderBy('id')
            ->get(['id', 'from_status', 'to_status', 'changed_at'])
            ->toArray();

        $entrySheets = EntrySheet::query()
            ->where('company_id', $company->id)
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->get(['id', 'title', 'updated_at'])
            ->toArray();

        return response()->json(['data' => [
            'id' => $company->id,
            'company_name' => $company->company_name,
            'industry' => $company->industry,
            'job_info_text' => $company->job_info_text,
            'selection_status' => $company->selection_status,
            'research' => $research,
            'topics' => $topics,
            'research_status' => $researchJob?->apiStatus(),
            'research_stage' => $company->research_stage,
            'status_histories' => $histories,
            'entry_sheets' => $entrySheets,
            'has_login_info' => CompanyLoginInfo::query()->whereKey($company->id)->exists(),
            'created_at' => $attrs['created_at'],
            'updated_at' => $attrs['updated_at'],
        ]]);
    }

    /**
     * API-20 選考ステータス変更: ステータスを変え、変更の履歴（selection_status_histories）を残す。
     * ステータスは確定9種のみ。他人の企業・存在しない企業は 404。
     * 同じ値への変更は 200 を返すが履歴は残さない（詳細設計書 v6 付録A）。
     */
    public function updateStatus(Request $request, string $companyId): JsonResponse
    {
        $validated = $request->validate([
            'selection_status' => ['required', Rule::in(Company::SELECTION_STATUSES)],
        ]);

        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        $newStatus = $validated['selection_status'];

        if ($company->selection_status !== $newStatus) {
            $fromStatus = $company->selection_status;

            DB::transaction(function () use ($company, $fromStatus, $newStatus) {
                $company->update(['selection_status' => $newStatus]);

                SelectionStatusHistory::create([
                    'company_id' => $company->id,
                    'from_status' => $fromStatus,
                    'to_status' => $newStatus,
                ]);
            });
        }

        return response()->json(['data' => [
            'company_id' => $company->id,
            'selection_status' => $newStatus,
        ]]);
    }

    /**
     * API-21 採用サイトログイン情報取得: ②タブの URL と ID を返す（パスワードは返さない。3.4 3-1）。
     * 未登録はどちらも null。他人の企業・存在しない企業は 404。体験用アカウントも使える。
     * 復号できないとき（鍵が無い・鍵が違う・暗号文が壊れている）は、値を返さず 500 にする。
     */
    public function showLoginInfo(Request $request, string $companyId, LoginInfoCipher $cipher): JsonResponse
    {
        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        $info = CompanyLoginInfo::query()
            ->whereKey($company->id)
            ->first(['company_id', 'login_url', 'login_id_encrypted']);

        $loginUrl = $info?->login_url;
        $encryptedId = $info?->login_id_encrypted;

        try {
            $loginId = is_string($encryptedId) ? $cipher->decrypt($encryptedId) : null;
        } catch (LoginInfoCipherException $e) {
            ErrorRecorder::record($e, '例外', 'api.login-info.show');

            return ProblemDetails::response(500, 'サーバーエラーが発生しました。時間をおいて再度お試しください。', $request);
        }

        return response()->json(['data' => [
            'login_url' => $loginUrl,
            'login_id' => $loginId,
        ]]);
    }

    /**
     * API-22 採用サイトログイン情報保存: 登録・変更する。セッションの追加確認の対象
     * （トークンの session_id が auth.sessions に存在すること。3.4 1-10）。体験用アカウントは 403。
     * PUT の全項目置き換え（空は消去）。ID とパスワードは専用の鍵で暗号化して保存し、
     * 応答にはパスワードを含めない（詳細設計書 v6 付録A、基本設計書 v16 8.4）。
     */
    public function updateLoginInfo(Request $request, string $companyId, LoginInfoCipher $cipher): JsonResponse
    {
        $validated = $request->validate([
            'login_url' => ['nullable', 'url', 'max:2000'],
            'login_id' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:128'],
        ]);

        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        try {
            $loginIdEncrypted = ($validated['login_id'] ?? null) !== null
                ? $cipher->encrypt($validated['login_id']) : null;
            $passwordEncrypted = ($validated['password'] ?? null) !== null
                ? $cipher->encrypt($validated['password']) : null;
        } catch (LoginInfoCipherException $e) {
            ErrorRecorder::record($e, '例外', 'api.login-info.update');

            return ProblemDetails::response(500, 'サーバーエラーが発生しました。時間をおいて再度お試しください。', $request);
        }

        CompanyLoginInfo::updateOrCreate(
            ['company_id' => $company->id],
            [
                'login_url' => $validated['login_url'] ?? null,
                'login_id_encrypted' => $loginIdEncrypted,
                'password_encrypted' => $passwordEncrypted,
            ]
        );

        return response()->json(['data' => [
            'login_url' => $validated['login_url'] ?? null,
            'login_id' => $validated['login_id'] ?? null,
        ]]);
    }

    /**
     * API-23 採用サイトのパスワード表示: 伏せ字を外すときにパスワードを返す。
     * セッションの追加確認の対象（3.4 1-10）。
     * パスワードが登録されていない場合は 404（詳細設計書 v6 付録A）。
     */
    public function revealPassword(Request $request, string $companyId, LoginInfoCipher $cipher): JsonResponse
    {
        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        $info = CompanyLoginInfo::query()
            ->whereKey($company->id)
            ->first(['company_id', 'password_encrypted']);

        if ($info === null || ! is_string($info->password_encrypted)) {
            return ProblemDetails::response(404, 'パスワードが登録されていません', $request);
        }

        try {
            $password = $cipher->decrypt($info->password_encrypted);
        } catch (LoginInfoCipherException $e) {
            ErrorRecorder::record($e, '例外', 'api.login-info.reveal');

            return ProblemDetails::response(500, 'サーバーエラーが発生しました。時間をおいて再度お試しください。', $request);
        }

        return response()->json(['data' => [
            'password' => $password,
        ]]);
    }

    /**
     * API-43 募集要項保存: ④タブで募集要項を貼り直す・削除する（2026年12月8日 決定B。詳細設計書 付録A への追記待ち）。
     * job_info_text だけを置き換える。空文字・null・項目なしは null にして保存する（削除）。
     * AI は呼ばず、企業研究も始めない（AI の回数制限に数えない）。体験用アカウントも使える。
     * 他人の企業は 404。
     */
    public function updateJobInfo(UpdateJobInfoRequest $request, string $companyId): JsonResponse
    {
        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        $text = $request->validated('job_info_text');
        $text = ($text === null || $text === '') ? null : $text;

        $company->update(['job_info_text' => $text]);

        return response()->json(['data' => [
            'job_info_text' => $text,
        ]]);
    }

    /**
     * API-41 企業削除: 企業と、その企業に紐づく ES・予定・タスク・
     * 採用サイトログイン情報・選考ステータス履歴を連鎖して削除する。
     * AI の利用記録（ai_usage_logs）は消さない（回数は戻らない）。
     * 他人の企業は 404 を返す。体験用アカウントは not.demo で 403（決定14）。
     */
    public function destroy(Request $request, string $companyId): JsonResponse
    {
        $company = $this->ownCompany($request, $companyId);

        if ($company instanceof JsonResponse) {
            return $company;
        }

        $company->delete();

        return response()->json(null, 204);
    }

    /**
     * 自分の企業を返す。他人の企業・存在しない企業は 404 の problem+json。
     */
    private function ownCompany(Request $request, string $companyId): Company|JsonResponse
    {
        $company = Company::query()
            ->where('user_id', $request->user()->id)
            ->find($companyId);

        if ($company === null) {
            return ProblemDetails::response(404, '企業が見つかりません', $request);
        }

        return $company;
    }

    /**
     * 処理中（未処理・生成中で5分以内）の同じジョブがあれば返す（決定25）。
     */
    private function inFlightJob(string $companyId, string $jobType): ?AiJob
    {
        return AiJob::query()
            ->where('company_id', $companyId)
            ->where('job_type', $jobType)
            ->whereIn('status', ['未処理', '生成中'])
            ->where('created_at', '>=', now()->subMinutes(5))
            ->latest('created_at')
            ->first();
    }

    /**
     * API-09・API-10 で10秒待ってもロックが取れなかったときの応答（SV 判断 2026-12-04）。
     * ロックの外で処理中のジョブを1回だけ確かめ、あれば 202 でその job_id、無ければ 409 を返す。
     */
    private function lockTimeoutResponse(Request $request, string $companyId, string $jobType, string $statusKey): JsonResponse
    {
        $inFlight = $this->inFlightJob($companyId, $jobType);

        if ($inFlight !== null) {
            return response()->json(['data' => [
                'company_id' => $companyId,
                'job_id' => $inFlight->id,
                $statusKey => 'queued',
                'estimated_seconds' => 30,
            ]], 202);
        }

        return ProblemDetails::response(409, '同じ企業の処理が進んでいます。時間をおいて再度お試しください', $request);
    }

    /**
     * メインAIが使えないときに作る、状態「失敗」の ai_jobs 行（API定義書 v18 6.3 の注記）。
     */
    private function recordFailedJob(string $jobType, string $companyId): void
    {
        $job = AiJobBase::createRecord($jobType, $companyId);
        $job->update(['status' => '失敗', 'finished_at' => now()]);
    }

    /**
     * 企業研究の回数を記録し、ai_jobs 行を作って ResearchCompanyJob を投入する。
     */
    private function startResearch(string $userId, string $companyId): AiJob
    {
        $usageLog = AiUsageGate::record($userId, (string) config('ai.gemini.model'), '企業研究');
        $job = AiJobBase::createRecord('企業研究', $companyId);
        ResearchCompanyJob::dispatch($job->id, $companyId, $userId, $usageLog->id);

        return $job;
    }
}
