<?php

namespace App\Jobs;

use App\Models\AiJob;
use App\Models\AiUsageLog;
use App\Models\Company;
use App\Models\CompanyLoginInfo;
use App\Models\UserProfile;
use App\Support\Ai\AiJsonText;
use App\Support\Ai\AiServiceException;
use App\Support\Ai\CompanyResearchText;
use App\Support\Ai\CompanyResearchValidator;
use App\Support\Ai\GeminiApiService;
use App\Support\Ai\GeminiResponse;
use App\Support\Ai\GroundingSourceResolver;
use App\Support\Ai\GroundingSources;
use App\Support\Ai\InvalidAiResponseException;
use App\Support\Ai\PiiLeakBlockedException;
use App\Support\Ai\PiiMasker;
use App\Support\Ai\Prompt;
use App\Support\ErrorRecorder;
use App\Support\LoginInfoCipher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * BG-01 企業研究（4.10 3.1、4.11 3.1 の P-01）。
 * 検索連携（Google Search Grounding）の応答 → JSON Schema への整形、の2段で Gemini を呼ぶ
 * （4.11 第7章 No.5。1段目15秒・2段目10秒）。Workers AI には切り替えない。
 * 1段目は文章（prose）で受ける。1段目に JSON の形を課すと検索が発火しないことを
 * 実測で確かめたため（2026-12-09）。整形は2段目だけが担う。
 */
class ResearchCompanyJob extends AiJobBase
{
    /**
     * ジョブを止める上限（4.10）。処理の総期限は DEADLINE_SECONDS。
     */
    public int $timeout = 40;

    private const DEADLINE_SECONDS = 30;

    private const GROUNDING_SECONDS = 15;

    private const FORMAT_SECONDS = 10;

    /** 再試行・修復をするのに最低限ほしい残り時間 */
    private const MIN_CALL_SECONDS = 2;

    /** 生成パラメータ（4.11 2.6.2 の P-01） */
    private const PARAMETERS = [
        'temperature' => 0.2,
        'top_p' => 0.95,
        'max_output_tokens' => 8192,
        'thinking_budget' => null,
    ];

    /** 入力に入れてよいキー（4.11 3.1.3、2.4.4 の C-03） */
    private const INPUT_KEYS = ['company_name', 'industry', 'job_info_masked', 'job_info_truncated'];

    private float $deadline = 0.0;

    private ?int $inputTokens = null;

    private ?int $outputTokens = null;

    /**
     * 入力は4.10 BG-01 の「2. 入力」のとおり（ai_job_id・company_id・user_id・usage_log_id）。
     */
    public function __construct(
        string $aiJobId,
        public string $companyId,
        public string $userId,
        public string $usageLogId,
    ) {
        parent::__construct($aiJobId);
    }

    public function handle(GeminiApiService $gemini, PiiMasker $masker, CompanyResearchValidator $validator, LoginInfoCipher $cipher, GroundingSourceResolver $sourceResolver): void
    {
        // 1. 「未処理」の行だけを「生成中」にする。できなければ終える
        if (! $this->claimStarted()) {
            return;
        }

        $this->deadline = microtime(true) + self::DEADLINE_SECONDS;

        try {
            // 2. 企業を読み直す。削除されていれば、失敗にせずに終える
            $company = Company::query()->whereKey($this->companyId)->where('user_id', $this->userId)->first();

            if ($company === null) {
                return;
            }

            // 3. このジョブを投入した後に、ほかのジョブが先に研究を終えていれば、研究をせずに完了にする。
            //    30日以内かどうかでは判定しない（API-09 の「再実行」は30日以内でも研究する。4.10 3.1 処理の手順3。2026年12月8日 決定A-2）
            $queuedAt = AiJob::query()->whereKey($this->aiJobId)->value('created_at');

            if ($company->research_generated_at !== null && $queuedAt !== null
                && $company->research_generated_at->greaterThan(Carbon::parse($queuedAt))) {
                $this->clearResearchStage();
                $this->markCompleted();

                return;
            }

            // 4. 企業名・業界・募集要項をマスキングし、残っていないか確かめる
            $this->markProgress(2);
            [$input, $envelope] = $this->buildInput($company, $masker, $cipher);

            // 5. 1段目：検索連携を付けて送る。進み具合（詳細APIのプログレスバー用）も合わせて記録する
            $company->update(['research_stage' => 'searching']);
            $grounded = $this->callGemini(fn (int $timeout): GeminiResponse => $gemini->generateContent(
                Prompt::system('P-01'),
                $envelope,
                ['timeout' => $timeout, 'grounding' => true] + self::PARAMETERS,
            ), self::GROUNDING_SECONDS);

            if ($grounded->finishReason !== 'STOP') {
                throw new InvalidAiResponseException($this->finishReasonCode($grounded->finishReason));
            }

            // 6. 2段目：Schema の形に直し、finish_reason・Schema・R-P01 を確かめる（修復は1回）
            $this->markProgress(3);
            $company->update(['research_stage' => 'formatting']);
            $validated = $this->formatAndValidate($gemini, $validator, $grounded, $input['company_name'], $input['industry']);

            // 7. 1つのトランザクションで保存する
            $this->save($company, $validated['result'], $grounded->groundingMetadata, $grounded->model, $grounded->text, $sourceResolver);

            if ($validated['excluded'] !== []) {
                ErrorRecorder::record(
                    new RuntimeException('research_items_excluded: '.implode('; ', $validated['excluded'])),
                    'バックグラウンド処理',
                    $this->location(),
                );
            }
        } catch (AiServiceException $e) {
            $this->clearResearchStage();
            $this->failWithReason($this->providerFailureCode($e).$this->modelSuffix(), '外部サービス');
        } catch (InvalidAiResponseException $e) {
            $this->clearResearchStage();
            // 検証エラーの詳細（パスと理由）と、実際に使ったモデル名も理由コードに続けて error_logs に残す。
            // 理由コードだけでは切り分けられない失敗の原因を特定するため（API-11 の応答は変えない）
            $this->failWithReason($e->reason.($e->errors !== [] ? ': '.implode('; ', $e->errors) : '').$this->modelSuffix(), '外部サービス');
        } catch (PiiLeakBlockedException $e) {
            $this->clearResearchStage();
            $this->failWithReason($e->getMessage(), 'バックグラウンド処理');
        } catch (Throwable $e) {
            $this->clearResearchStage();
            $this->markFailed();
            ErrorRecorder::record($e, $e instanceof QueryException ? 'データベース' : 'バックグラウンド処理', $this->location());
        }
    }

    /**
     * 送る入力（4.11 3.1.3）と封筒を作り、送る直前の残存検査（2.4.4）をする。
     *
     * @return array{0: array{company_name: string, industry: string, job_info_masked: ?string, job_info_truncated: bool}, 1: string}
     *
     * @throws PiiLeakBlockedException
     */
    private function buildInput(Company $company, PiiMasker $masker, LoginInfoCipher $cipher): array
    {
        $schoolNames = $this->schoolNames();
        $jobInfo = is_string($company->job_info_text) && trim($company->job_info_text) !== '' ? $company->job_info_text : null;

        $input = [
            'company_name' => $masker->mask((string) $company->company_name, $schoolNames),
            'industry' => $masker->mask((string) $company->industry, $schoolNames),
            'job_info_masked' => $jobInfo !== null ? $masker->mask($jobInfo, $schoolNames) : null,
            // 登録で 5,000字を超えるものはエラーになる（切り詰めない）ため、常に false
            'job_info_truncated' => false,
        ];

        // C-03：決めたキーのほかに何も入っていないこと
        if (array_keys($input) !== self::INPUT_KEYS) {
            throw new PiiLeakBlockedException('C-03');
        }

        $envelope = Prompt::envelope('research_company', $input);
        $masker->assertSafe($envelope, $schoolNames, $this->loginSecrets($cipher));

        return [$input, $envelope];
    }

    /**
     * @return array{result: array<string, mixed>, warnings: list<string>, excluded: list<string>}
     *
     * @throws AiServiceException
     * @throws InvalidAiResponseException
     */
    private function formatAndValidate(GeminiApiService $gemini, CompanyResearchValidator $validator, GeminiResponse $grounded, string $companyName, string $industry): array
    {
        $userText = "# 1段目の答え\n".$grounded->text;
        $last = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $budget = min(self::FORMAT_SECONDS, $this->remainingSeconds());

            if ($attempt > 0 && $budget < self::MIN_CALL_SECONDS) {
                break;
            }

            $formatted = $this->callGemini(fn (int $timeout): GeminiResponse => $gemini->generateContent(
                Prompt::system('P-01', 'format_system.txt'),
                $userText,
                ['timeout' => $timeout, 'json_schema' => Prompt::schema('P-01', 'format_schema.json')] + self::PARAMETERS,
            ), self::FORMAT_SECONDS);

            try {
                if ($formatted->finishReason !== 'STOP') {
                    throw new InvalidAiResponseException($this->finishReasonCode($formatted->finishReason), ['finish_reason: '.($formatted->finishReason ?? 'missing')]);
                }

                $data = AiJsonText::decode($formatted->text);

                if ($data === null) {
                    throw new InvalidAiResponseException('gemini_invalid_response', ['/: not a JSON object']);
                }

                return $validator->validate($data, $companyName, $industry, $grounded->groundingMetadata, Prompt::todayJst(), $grounded->model);
            } catch (InvalidAiResponseException $e) {
                $last = $e;

                // 検索の記録が無いことは、整形をやり直しても直らない
                if ($e->reason === 'grounded_unverified' && $grounded->groundingMetadata === []) {
                    throw $e;
                }

                // 修復は1回だけ。検証のエラー（パスと理由）を添えて、同じ誤りを繰り返さないよう頼む
                $userText = "# 1段目の答え\n".$grounded->text
                    ."\n\n# 前回の出力の誤り（同じ誤りを繰り返さない。簡潔に収める）\n- ".implode("\n- ", $e->errors !== [] ? $e->errors : [$e->reason]);
            }
        }

        throw $last ?? new InvalidAiResponseException('gemini_transient_failure');
    }

    /**
     * Gemini を呼ぶ。一時的な失敗（5xx・接続・時間切れ）は、総期限の中で1回だけ再試行する（4.10 BG-01 の6）。
     *
     * @param  callable(int): GeminiResponse  $call
     *
     * @throws AiServiceException
     */
    private function callGemini(callable $call, int $budgetSeconds): GeminiResponse
    {
        for ($attempt = 0; ; $attempt++) {
            $timeout = (int) floor(min($budgetSeconds, $this->remainingSeconds()));

            if ($timeout < 1) {
                throw new AiServiceException('Research deadline exceeded.', 0);
            }

            try {
                $response = $call($timeout);
                $this->addTokens($response);

                return $response;
            } catch (AiServiceException $e) {
                $transient = $e->getCode() === 0 || $e->getCode() >= 500;

                if ($attempt > 0 || ! $transient || $this->remainingSeconds() < self::MIN_CALL_SECONDS) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $groundingMetadata
     */
    private function save(Company $company, array $result, array $groundingMetadata, string $model, string $prose, GroundingSourceResolver $sourceResolver): void
    {
        $columns = CompanyResearchText::columns($result) + [
            'research_generated_at' => now(),
        ];

        // 研究全体の検索候補・出典は、研究のたびに今回の研究のものにする（R-P01-16）
        $columns['search_suggestions_html'] = GroundingSources::searchSuggestionsHtml($groundingMetadata);
        $columns['source_links'] = $this->sourceLinks($groundingMetadata, $result['sources'] ?? [], $prose, $sourceResolver);

        // 進み具合は実行していない状態に戻し、実行された検索クエリを控える（2026-12-10 のモーダル改善）
        $columns['research_stage'] = null;
        $columns['research_search_queries'] = GroundingSources::searchQueries($groundingMetadata);

        // 募集要項も生成結果で埋める。生成結果が空のときは、今の募集要項を消さない
        $jobInfo = $result['job_info']['text'] ?? null;

        if (is_string($jobInfo) && trim($jobInfo) !== '') {
            $columns['job_info_text'] = $jobInfo;
        }

        DB::transaction(function () use ($company, $columns, $model): void {
            $company->update($columns);

            AiJob::query()->whereKey($this->aiJobId)->update([
                'status' => '完了',
                'progress_step' => 4,
                'finished_at' => now(),
            ]);

            AiUsageLog::query()->whereKey($this->usageLogId)->update([
                'model_name' => $model,
                'input_tokens' => $this->inputTokens,
                'output_tokens' => $this->outputTokens,
            ]);
        });
    }

    /**
     * 保存する出典。優先順位は、整形結果（2段目）の出典 → 検索結果のリンクをサーバー側で
     * 開いて作る出典（実際の URL とページの題）→ chunks 由来（題はドメイン名）。
     * 1段目の答え（prose）は URL を本文に書かないため、2段目の出典は空になりやすく、
     * その場合は検索結果のリンクから作る（2026-12-11 の作り直し）。
     * リンクを開く処理の失敗で、研究自体を失敗にはしない。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @param  list<array<string, mixed>>  $stageSources
     * @return list<array{url: string, title: ?string, note: string}>
     */
    private function sourceLinks(array $groundingMetadata, array $stageSources, ?string $prose, GroundingSourceResolver $sourceResolver): array
    {
        $fromStage = GroundingSources::fromStage($groundingMetadata, $stageSources, $prose);

        if ($fromStage !== []) {
            return $fromStage;
        }

        try {
            $resolved = $sourceResolver->resolve($groundingMetadata);

            if ($resolved !== []) {
                return $resolved;
            }
        } catch (Throwable) {
            // 出典を作れなくても、研究の保存は続ける
        }

        return GroundingSources::sources($groundingMetadata, $stageSources, $prose);
    }

    /**
     * 進み具合（research_stage）を実行していない状態に戻す。完了・失敗のどちらでも呼ぶ。
     */
    private function clearResearchStage(): void
    {
        Company::query()->whereKey($this->companyId)->where('user_id', $this->userId)->update(['research_stage' => null]);
    }

    /**
     * ai_jobs を「失敗」にし、理由コードを error_logs に記録する（4.10 2.2.3。決定27）。
     */
    private function failWithReason(string $reason, string $errorType): void
    {
        $this->markFailed();
        ErrorRecorder::record(new RuntimeException($reason), $errorType, $this->location());
    }

    /**
     * 失敗の記録に添える、実際に使ったモデル名（診断用）。
     * GeminiApiService は呼び出しごとに config('ai.gemini.model') を読み、その値を応答の
     * model にも入れているため、この値がそのまま実際に使ったモデル名になる。
     * モデル名は秘密情報ではない（モデル ID は環境変数から読む前提の値。決定2）。
     */
    private function modelSuffix(): string
    {
        return ' (model: '.config('ai.gemini.model').')';
    }

    private function location(): string
    {
        return 'ResearchCompanyJob ai_job_id='.$this->aiJobId;
    }

    /**
     * 理由コード（4.11 2.7.2）。
     */
    private function providerFailureCode(AiServiceException $e): string
    {
        return match (true) {
            $e->getCode() === 429 => 'gemini_quota_or_cost_cap',
            $e->getCode() === 0, $e->getCode() >= 500 => 'gemini_transient_failure',
            default => 'gemini_configuration_error',
        };
    }

    private function finishReasonCode(?string $finishReason): string
    {
        return $finishReason === 'MAX_TOKENS' ? 'output_truncated' : 'gemini_invalid_response';
    }

    private function remainingSeconds(): float
    {
        return $this->deadline - microtime(true);
    }

    private function addTokens(GeminiResponse $response): void
    {
        if ($response->inputTokens !== null) {
            $this->inputTokens = ($this->inputTokens ?? 0) + $response->inputTokens;
        }

        if ($response->outputTokens !== null) {
            $this->outputTokens = ($this->outputTokens ?? 0) + $response->outputTokens;
        }
    }

    /**
     * 登録済みの学校名（複数校すべて。4.11 2.4.2 の M-05）。
     *
     * @return list<string>
     */
    private function schoolNames(): array
    {
        $background = UserProfile::query()->whereKey($this->userId)->value('academic_background');

        if (is_string($background)) {
            $background = json_decode($background, true);
        }

        $names = [];

        foreach (is_array($background) ? $background : [] as $item) {
            if (is_array($item) && is_string($item['school_name'] ?? null) && trim($item['school_name']) !== '') {
                $names[] = $item['school_name'];
            }
        }

        return $names;
    }

    /**
     * 採用サイトの URL・ID・パスワード（復号した値。4.11 2.4.4 の C-02）。
     * 復号できないときは確かめられないので、送らない（fail-closed）。
     *
     * @return list<string>
     *
     * @throws PiiLeakBlockedException
     */
    private function loginSecrets(LoginInfoCipher $cipher): array
    {
        $rows = CompanyLoginInfo::query()
            ->whereIn('company_id', Company::query()->select('id')->where('user_id', $this->userId))
            ->get(['login_url', 'login_id_encrypted', 'password_encrypted']);

        $secrets = [];

        try {
            foreach ($rows as $row) {
                foreach (['login_url' => false, 'login_id_encrypted' => true, 'password_encrypted' => true] as $column => $encrypted) {
                    $value = $row->getAttribute($column);

                    if (is_string($value) && $value !== '') {
                        $secrets[] = $encrypted ? $cipher->decrypt($value) : $value;
                    }
                }
            }
        } catch (Throwable) {
            throw new PiiLeakBlockedException('C-02');
        }

        return $secrets;
    }
}
