<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreEntrySheetRequest;
use App\Http\Requests\Api\V1\UpdateEntrySheetRequest;
use App\Jobs\AiJobBase;
use App\Jobs\GenerateEsDraftJob;
use App\Jobs\ResearchCompanyJob;
use App\Models\AiJob;
use App\Models\Company;
use App\Models\EntrySheet;
use App\Models\EsAnswer;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\Ai\GeminiApiService;
use App\Support\AiUsageGate;
use App\Support\EsPdfProfileLines;
use App\Support\ProblemDetails;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EntrySheetController extends Controller
{
    /**
     * API-08 ES新規作成＆一括AI生成開始（API定義書 v18 6.4）。
     * ES と設問を作成し、GenerateEsDraftJob を投入して 202 を返す。
     * 対象企業に企業研究の結果がない場合は、企業研究も開始する（企業研究の回数制限の範囲内）。
     * AI生成の上限に達している場合は、ジョブを開始せず 429 を返す。
     */
    public function store(StoreEntrySheetRequest $request): JsonResponse
    {
        $user = $request->user();

        $company = Company::query()
            ->where('user_id', $user->id)
            ->find($request->validated('company_id'));

        if ($company === null) {
            return ProblemDetails::response(404, '企業が見つかりません', $request);
        }

        if ($limitResponse = $this->generationLimitResponse($request, $user)) {
            return $limitResponse;
        }

        $entrySheet = DB::transaction(function () use ($request, $company) {
            $entrySheet = EntrySheet::create([
                'company_id' => $company->id,
                'title' => $request->validated('title'),
            ]);

            foreach ($request->validated('questions') as $question) {
                EsAnswer::create([
                    'entry_sheet_id' => $entrySheet->id,
                    'item_type' => EsAnswer::ITEM_TYPES[$question['type']],
                    'question' => $question['question_text'],
                    'max_chars' => $question['max_chars'],
                    'sort_order' => $question['order'],
                ]);
            }

            return $entrySheet;
        });

        $researchJobId = $this->startResearchIfNeeded($user, $company);
        $generationJob = $this->startGeneration($user, $company, $entrySheet);

        return response()->json(['data' => [
            'entry_sheet_id' => $entrySheet->id,
            'company_id' => $company->id,
            'generation_job_id' => $generationJob->id,
            'research_job_id' => $researchJobId,
            'status' => 'processing',
            'estimated_seconds' => 15,
        ]], 202);
    }

    /**
     * API-13 既存ESの一括AI生成開始（API定義書 v18 6.9）。
     * 同じ ES の生成ジョブが「未処理」「生成中」の間に呼ばれた場合は 409 を返す
     * （5分を経過して「失敗」として扱うジョブは含めない）。
     * 他人の ES、または存在しない場合は 404 を返す。
     */
    public function generate(Request $request, string $entrySheetId): JsonResponse
    {
        $request->validate([
            'tone' => ['nullable', 'string', 'in:formal,confident,passionate'],
        ]);

        $user = $request->user();

        $entrySheet = EntrySheet::query()
            ->whereHas('company', fn ($query) => $query->where('user_id', $user->id))
            ->find($entrySheetId);

        if ($entrySheet === null) {
            return ProblemDetails::response(404, 'ESが見つかりません', $request);
        }

        // 同じ ES の二重投入を防ぐ（4.10 2.4）。確認から投入までをロックの中で行う。
        // 取れないときは、ほかの受付が同じ ES のジョブを入れている途中なので、処理中と同じく 409 を返す
        try {
            return Cache::lock('es:gen:'.$entrySheet->id, 10)->block(10, function () use ($request, $user, $entrySheet): JsonResponse {
                $inFlight = AiJob::query()
                    ->where('entry_sheet_id', $entrySheet->id)
                    ->where('job_type', 'ES生成')
                    ->whereIn('status', ['未処理', '生成中'])
                    ->where('created_at', '>=', now()->subMinutes(5))
                    ->exists();

                if ($inFlight) {
                    return ProblemDetails::response(409, '同じESの生成ジョブが処理中です', $request);
                }

                if ($limitResponse = $this->generationLimitResponse($request, $user)) {
                    return $limitResponse;
                }

                $company = $entrySheet->company;
                $researchJobId = $this->startResearchIfNeeded($user, $company);
                // tone は指定があればその値、なければ formal（SV 回答 2026-12-04）
                $generationJob = $this->startGeneration($user, $company, $entrySheet, (string) ($request->input('tone') ?? 'formal'));

                return response()->json(['data' => [
                    'entry_sheet_id' => $entrySheet->id,
                    'company_id' => $company->id,
                    'generation_job_id' => $generationJob->id,
                    'research_job_id' => $researchJobId,
                    'status' => 'processing',
                    'estimated_seconds' => 15,
                ]], 202);
            });
        } catch (LockTimeoutException) {
            return ProblemDetails::response(409, '同じESの生成ジョブが処理中です', $request);
        }
    }

    /**
     * API-24 ES取得: ES作成・編集画面（No.7）の内容を返す（企業名・業界、ES名、設問、回答、AIの初案）。
     * 他人の ES・存在しない ES は 404。
     */
    public function show(Request $request, string $entrySheetId): JsonResponse
    {
        $entrySheet = EntrySheet::query()
            ->whereHas('company', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['company', 'answers'])
            ->find($entrySheetId);

        if ($entrySheet === null) {
            return ProblemDetails::response(404, 'ESが見つかりません', $request);
        }

        return response()->json(['data' => $this->toApiArray($entrySheet)]);
    }

    /**
     * API-25 ES保存: ES名、設問の追加・削除・並べ替え、回答を保存する
     * （AIの初案の採用・破棄の結果を含む）。設問は最大30件、最大文字数は2,000まで（サーバー側で確認）。
     */
    public function update(UpdateEntrySheetRequest $request, string $entrySheetId): JsonResponse
    {
        $user = $request->user();

        $entrySheet = EntrySheet::query()
            ->where('id', $entrySheetId)
            ->whereHas('company', fn ($q) => $q->where('user_id', $user->id))
            ->first();

        if ($entrySheet === null) {
            return ProblemDetails::response(404, 'ESが見つかりません', $request);
        }

        $questions = $request->validated('questions');
        $existingAnswerIds = $entrySheet->answers()->pluck('id')->all();
        $submittedAnswerIds = [];

        foreach ($questions as $index => $question) {
            $answer = $question['answer'] ?? null;
            if ($answer !== null && mb_strlen($answer, 'UTF-8') > (int) $question['max_chars']) {
                return ProblemDetails::response(422, '回答が最大文字数を超えています', $request);
            }

            $answerId = $question['id'] ?? null;
            if ($answerId !== null && ! in_array($answerId, $existingAnswerIds, true)) {
                return ProblemDetails::response(422, '設問IDが不正です', $request);
            }

            if ($answerId !== null) {
                $submittedAnswerIds[] = $answerId;
            }

            $questions[$index]['answer'] = $answer === '' ? null : $answer;
        }

        DB::transaction(function () use ($entrySheet, $request, $questions, $submittedAnswerIds): void {
            $entrySheet->title = $request->validated('title');
            $entrySheet->save();

            $entrySheet->answers()->whereNotIn('id', $submittedAnswerIds)->delete();

            foreach ($questions as $question) {
                $answerId = $question['id'] ?? null;
                $values = [
                    'item_type' => EsAnswer::ITEM_TYPES[$question['type']],
                    'question' => $question['question_text'],
                    'max_chars' => (int) $question['max_chars'],
                    'answer' => $question['answer'] ?? null,
                    'ai_draft' => $question['ai_draft'] ?? null,
                    'sort_order' => (int) $question['order'],
                ];

                if ($answerId === null) {
                    $entrySheet->answers()->create($values);

                    continue;
                }

                $entrySheet->answers()->whereKey($answerId)->update($values);
            }
        });

        $entrySheet->refresh();

        return response()->json(['data' => $this->toApiArray($entrySheet)]);
    }

    /**
     * API-26 ES PDF出力: ES の PDF を返す。生成ファイルはサーバーに保存せず、
     * 画面がアクセストークン付きで呼び、受け取ったファイルをブラウザで保存する（基本設計書 4.6）。
     * 出力する内容はタイトル部（企業名・ES名・氏名欄）と、設問ごとの設問文（見出し。
     * 設問の番号と種類は出さない）と回答で、AI の初案は含めない
     * （画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.1）。
     * 他人の ES・存在しない ES は 404。
     */
    public function pdf(Request $request, string $entrySheetId): Response
    {
        $entrySheet = EntrySheet::query()
            ->whereHas('company', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['company', 'answers'])
            ->find($entrySheetId);

        if ($entrySheet === null) {
            return ProblemDetails::response(404, 'ESが見つかりません', $request);
        }

        // 個人情報欄の学歴・資格はマイページから出す。未登録・未入力でも出力は止めず、空欄にする
        // （画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.1。2026-12-10 決定）
        $profile = UserProfile::query()->find($request->user()->id);
        $profileLines = new EsPdfProfileLines;

        // フォントは使った文字だけを埋め込む（画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.1）。
        // barryvdh/laravel-dompdf の既定ではサブセットが無効のため、ここで有効にする
        $pdf = Pdf::loadView('entry-sheets.pdf', [
            'entrySheet' => $entrySheet,
            'educationLines' => $profileLines->education($profile),
            'qualificationLines' => $profileLines->qualifications($profile),
        ])
            ->setPaper('a4', 'portrait')
            ->setOption('enable_font_subsetting', true);

        // フッターの「{ページ番号} / {総ページ数}」（帳票 5.1）。CSS の counter(pages) は
        // dompdf では総ページ数が 0 になるため、描画後に canvas へ書き込む。
        $domPdf = $pdf->getDomPDF();
        $domPdf->render();
        $fontMetrics = $domPdf->getFontMetrics();
        $font = $fontMetrics->getFont('IPAexMincho');
        $domPdf->getCanvas()->page_script(
            function (int $pageNumber, int $pageCount, Canvas $canvas, FontMetrics $fontMetrics) use ($font): void {
                $text = $pageNumber.' / '.$pageCount;
                $size = 9;
                $x = ($canvas->get_width() - $fontMetrics->getTextWidth($text, $font, $size)) / 2;
                $canvas->text($x, $canvas->get_height() - 30, $text, $font, $size);
            }
        );

        return $pdf->download($this->pdfFilename($entrySheet));
    }

    /**
     * PDF のファイル名「{企業名}_{ES名}.pdf」（画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.1）。
     * ファイル名に使えない文字（/ \ : * ? " < > | と制御文字）は「_」に置き換える。
     */
    private function pdfFilename(EntrySheet $entrySheet): string
    {
        $sanitize = static fn (string $value): string => (string) preg_replace(
            '/[\/\\\\:*?"<>|\x00-\x1F\x7F]/u',
            '_',
            $value
        );

        return $sanitize($entrySheet->company->company_name).'_'.$sanitize($entrySheet->title).'.pdf';
    }

    /**
     * API-24・API-25 の data の形に整える。
     *
     * @return array<string, mixed>
     */
    private function toApiArray(EntrySheet $entrySheet): array
    {
        $entrySheet->loadMissing(['company', 'answers']);

        return [
            'id' => $entrySheet->id,
            'company_id' => $entrySheet->company_id,
            'company_name' => $entrySheet->company->company_name,
            'industry' => $entrySheet->company->industry,
            'title' => $entrySheet->title,
            'questions' => $entrySheet->answers
                ->sortBy('sort_order')
                ->values()
                ->map(function (EsAnswer $answer): array {
                    $type = array_search($answer->item_type, EsAnswer::ITEM_TYPES, true);

                    return [
                        'id' => $answer->id,
                        'type' => $type === false ? 'free' : $type,
                        'question_text' => $answer->question,
                        'answer' => $answer->answer === '' ? null : $answer->answer,
                        'ai_draft' => $answer->ai_draft === '' ? null : $answer->ai_draft,
                        'max_chars' => (int) $answer->max_chars,
                        'order' => (int) $answer->sort_order,
                    ];
                })
                ->all(),
        ];
    }

    /**
     * AI生成の上限（一般は直前1時間に20回、体験用は全体で1日100回）に
     * 達していたら 429 の応答を返す（API定義書 v18 第5章）。
     */
    private function generationLimitResponse(Request $request, User $user): ?JsonResponse
    {
        if ($user->is_demo) {
            return AiUsageGate::demoAllowed()
                ? null
                : ProblemDetails::response(429, '本日の体験用AI生成の上限に達しました', $request);
        }

        return AiUsageGate::generationAllowed($user->id)
            ? null
            : ProblemDetails::response(429, '1時間あたりのAI生成の上限に達しました。時間をおいて再度お試しください', $request);
    }

    /**
     * ES生成を始めるときの企業研究（4.10 2.5 のパターン。確かめる順は BG-01 の事前チェックのとおり。SV 回答 2026-12-04）。
     * 返す research_job_id は、この受付に結びついた研究の行の ID。行が無いとき（パターン A・上限）だけ null。
     * 同じ企業の二重投入を防ぐため、確認から投入までを research:{company_id} のロックの中で行う（4.10 2.4）。
     */
    private function startResearchIfNeeded(User $user, Company $company): ?string
    {
        try {
            return Cache::lock('research:'.$company->id, 10)->block(10, function () use ($user, $company): ?string {
                // ① 処理中の研究がある → パターン C（始めない・数えない。その行の ID を返す）
                $inFlight = $this->inFlightResearch($company->id);

                if ($inFlight !== null) {
                    return $inFlight->id;
                }

                // ② 30日以内に完了した研究がある → パターン A（始めない・数えない）
                $generatedAt = $company->fresh()?->research_generated_at;

                if ($generatedAt !== null && $generatedAt->greaterThanOrEqualTo(now()->subDays(30))) {
                    return null;
                }

                // ③ メインAIを使えない → パターン B-②（研究の行を「失敗」で作る。数えない）
                if (! app(GeminiApiService::class)->isAvailable()) {
                    $job = AiJobBase::createRecord('企業研究', $company->id);
                    $job->update(['status' => '失敗', 'finished_at' => now()]);

                    return $job->id;
                }

                // ④ 企業研究の上限 → 始めない（行も作らない・数えない）
                if (! AiUsageGate::researchAllowed($user->id)) {
                    return null;
                }

                // ⑤ パターン B-①：行を作って数え、BG-01 を BG-03 より先に投入する
                $usageLog = AiUsageGate::record($user->id, (string) config('ai.gemini.model'), '企業研究');
                $job = AiJobBase::createRecord('企業研究', $company->id);
                ResearchCompanyJob::dispatch($job->id, $company->id, $user->id, $usageLog->id);

                return $job->id;
            });
        } catch (LockTimeoutException) {
            // ロックが取れないとき：処理中の研究があればパターン C、無ければ研究なしで ES生成だけ進める（SV 回答 2026-12-04）
            return $this->inFlightResearch($company->id)?->id;
        }
    }

    /**
     * その企業の、処理中（未処理・生成中で5分以内）の企業研究の行。
     */
    private function inFlightResearch(string $companyId): ?AiJob
    {
        return AiJob::query()
            ->where('company_id', $companyId)
            ->where('job_type', '企業研究')
            ->whereIn('status', ['未処理', '生成中'])
            ->where('created_at', '>=', now()->subMinutes(5))
            ->latest('created_at')
            ->first();
    }

    /**
     * AI生成の回数を記録し、ai_jobs 行を作って GenerateEsDraftJob を投入する。
     */
    private function startGeneration(User $user, Company $company, EntrySheet $entrySheet, string $tone = 'formal'): AiJob
    {
        $usageLog = AiUsageGate::record($user->id, (string) config('ai.gemini.model'), 'ES生成');
        // ai_jobs の行形状（DB定義書 v7 のチェック制約）: ES生成の行は company_id を
        // 持たず、entry_sheet_id のみで作る（企業は ES 経由で辿る）。company_id を入れると
        // 本番 DB のチェック違反で 500 になる（2026-12-01 本番検証で発見）。
        $job = AiJobBase::createRecord('ES生成', null, $entrySheet->id);
        // 入力は 4.10 BG-03 の「2. 入力」のとおり（ai_job_id・entry_sheet_id・user_id・usage_log_id・tone）
        GenerateEsDraftJob::dispatch($job->id, $entrySheet->id, $user->id, $usageLog->id, $tone);

        return $job;
    }
}
