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
use App\Support\Ai\GroundingSources;
use App\Support\Ai\InvalidAiResponseException;
use App\Support\Ai\PiiLeakBlockedException;
use App\Support\Ai\PiiMasker;
use App\Support\Ai\Prompt;
use App\Support\ErrorRecorder;
use App\Support\LoginInfoCipher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * BG-02 最新トピックス再取得（4.10 3.2、4.11 3.2 の P-02）。
 * BG-01 と同じく、検索連携（Google Search Grounding）の応答 → JSON Schema への整形、の2段で Gemini を呼ぶ
 * （1段目15秒・2段目10秒）。Workers AI には切り替えない。
 * 1段目は文章（prose）で受ける（BG-01 と同じ理由。2026-12-09）。
 * 保存するのはトピックスの列だけで、研究全体の検索候補・出典は書き換えない（R-P02-06）。
 * 失敗したときは、それまでのトピックス・取得日時・トピックスの検索候補と出典を変えない（R-P02-05）。
 */
class RefreshCompanyTopicsJob extends AiJobBase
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

    /** 生成パラメータ（4.11 2.6.2 の P-02） */
    private const PARAMETERS = [
        'temperature' => 0.2,
        'top_p' => 0.95,
        'max_output_tokens' => 4096,
        'thinking_budget' => null,
    ];

    /** 入力に入れてよいキー（4.11 3.2.3、2.4.4 の C-03） */
    private const INPUT_KEYS = ['company_name', 'industry', 'existing_titles'];

    /** existing_titles の件数と1件の文字数の上限（4.11 3.2.3） */
    private const EXISTING_TITLES_MAX = 5;

    private const EXISTING_TITLE_LENGTH = 200;

    private float $deadline = 0.0;

    private ?int $inputTokens = null;

    private ?int $outputTokens = null;

    /**
     * 入力は4.10 BG-02 の「2. 入力」のとおり（ai_job_id・company_id・user_id・usage_log_id）。
     */
    public function __construct(
        string $aiJobId,
        public string $companyId,
        public string $userId,
        public string $usageLogId,
    ) {
        parent::__construct($aiJobId);
    }

    public function handle(GeminiApiService $gemini, PiiMasker $masker, CompanyResearchValidator $validator, LoginInfoCipher $cipher): void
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

            // 3. 企業名・業界・今のトピックスの題名をマスキングし、残っていないか確かめる
            $this->markProgress(2);
            $envelope = $this->buildInput($company, $masker, $cipher);

            // 4. 1段目：検索連携を付けて送る
            $grounded = $this->callGemini(fn (int $timeout): GeminiResponse => $gemini->generateContent(
                Prompt::system('P-02'),
                $envelope,
                ['timeout' => $timeout, 'grounding' => true] + self::PARAMETERS,
            ), self::GROUNDING_SECONDS);

            if ($grounded->finishReason !== 'STOP') {
                throw new InvalidAiResponseException($this->finishReasonCode($grounded->finishReason));
            }

            // 5. 2段目：Schema の形に直し、finish_reason・Schema・R-P02 を確かめる（修復は1回）
            $this->markProgress(3);
            $validated = $this->formatAndValidate($gemini, $validator, $grounded);

            // 6. 1つのトランザクションで保存する
            $this->save($company, $validated['result'], $grounded->groundingMetadata, $grounded->model);

            if ($validated['excluded'] !== []) {
                ErrorRecorder::record(
                    new RuntimeException('topics_items_excluded: '.implode('; ', $validated['excluded'])),
                    'バックグラウンド処理',
                    $this->location(),
                );
            }
        } catch (AiServiceException $e) {
            $this->failWithReason($this->providerFailureCode($e).$this->modelSuffix(), '外部サービス');
        } catch (InvalidAiResponseException $e) {
            // 検証エラーの詳細（パスと理由）と、実際に使ったモデル名も理由コードに続けて error_logs に残す。
            // 理由コードだけでは切り分けられない失敗の原因を特定するため（API-11 の応答は変えない）
            $this->failWithReason($e->reason.($e->errors !== [] ? ': '.implode('; ', $e->errors) : '').$this->modelSuffix(), '外部サービス');
        } catch (PiiLeakBlockedException $e) {
            $this->failWithReason($e->getMessage(), 'バックグラウンド処理');
        } catch (Throwable $e) {
            $this->markFailed();
            ErrorRecorder::record($e, $e instanceof QueryException ? 'データベース' : 'バックグラウンド処理', $this->location());
        }
    }

    /**
     * 送る入力（4.11 3.2.3）の封筒を作り、送る直前の残存検査（2.4.4）をする。
     *
     * @throws PiiLeakBlockedException
     */
    private function buildInput(Company $company, PiiMasker $masker, LoginInfoCipher $cipher): string
    {
        $schoolNames = $this->schoolNames();

        $input = [
            'company_name' => $masker->mask((string) $company->company_name, $schoolNames),
            'industry' => $masker->mask((string) $company->industry, $schoolNames),
            'existing_titles' => array_map(
                fn (string $title): string => $masker->mask($title, $schoolNames),
                $this->existingTitles($company->research_latest_topics),
            ),
        ];

        // C-03：決めたキーのほかに何も入っていないこと
        if (array_keys($input) !== self::INPUT_KEYS) {
            throw new PiiLeakBlockedException('C-03');
        }

        $envelope = Prompt::envelope('refresh_topics', $input);
        $masker->assertSafe($envelope, $schoolNames, $this->loginSecrets($cipher));

        return $envelope;
    }

    /**
     * 今保存しているトピックスの題名（4.11 3.2.3 の existing_titles。最大5件・各200字）。
     * 保存の形（CompanyResearchText::latestTopics）の各組の1行目から、末尾の「（日付）」を除いて取り出す。
     *
     * @return list<string>
     */
    private function existingTitles(mixed $topics): array
    {
        if (! is_string($topics) || trim($topics) === '') {
            return [];
        }

        $titles = [];

        foreach (preg_split('/\R\R+/u', trim($topics)) ?: [] as $block) {
            $firstLine = trim(preg_split('/\R/u', $block)[0] ?? '');
            $title = trim((string) preg_replace('/（\d{4}-\d{2}-\d{2}）$/u', '', $firstLine));

            if ($title !== '') {
                $titles[] = mb_substr($title, 0, self::EXISTING_TITLE_LENGTH);
            }

            if (count($titles) === self::EXISTING_TITLES_MAX) {
                break;
            }
        }

        return $titles;
    }

    /**
     * @return array{result: array<string, mixed>, warnings: list<string>, excluded: list<string>}
     *
     * @throws AiServiceException
     * @throws InvalidAiResponseException
     */
    private function formatAndValidate(GeminiApiService $gemini, CompanyResearchValidator $validator, GeminiResponse $grounded): array
    {
        $userText = "# 1段目の答え\n".$grounded->text;
        $last = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $budget = min(self::FORMAT_SECONDS, $this->remainingSeconds());

            if ($attempt > 0 && $budget < self::MIN_CALL_SECONDS) {
                break;
            }

            $formatted = $this->callGemini(fn (int $timeout): GeminiResponse => $gemini->generateContent(
                Prompt::system('P-02', 'format_system.txt'),
                $userText,
                ['timeout' => $timeout, 'json_schema' => Prompt::schema('P-02', 'format_schema.json')] + self::PARAMETERS,
            ), self::FORMAT_SECONDS);

            try {
                if ($formatted->finishReason !== 'STOP') {
                    throw new InvalidAiResponseException($this->finishReasonCode($formatted->finishReason), ['finish_reason: '.($formatted->finishReason ?? 'missing')]);
                }

                $data = AiJsonText::decode($formatted->text);

                if ($data === null) {
                    throw new InvalidAiResponseException('gemini_invalid_response', ['/: not a JSON object']);
                }

                return $validator->validateTopics($data, $grounded->groundingMetadata, Prompt::todayJst(), $grounded->model);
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
     * Gemini を呼ぶ。一時的な失敗（5xx・接続・時間切れ）は、総期限の中で1回だけ再試行する（4.10 BG-02 の6）。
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
                throw new AiServiceException('Topics deadline exceeded.', 0);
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
     * トピックスの列だけを更新する（4.11 3.2.1 の保存先。R-P02-06）。
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $groundingMetadata
     */
    private function save(Company $company, array $result, array $groundingMetadata, string $model): void
    {
        /** @var list<array{title: string, summary: string, published_at: ?string, url: string, source_name: string}> $topics */
        $topics = $result['latest_topics'];

        $columns = [
            'research_latest_topics' => CompanyResearchText::latestTopics($topics),
            'topics_fetched_at' => now(),
            'topics_search_suggestions_html' => GroundingSources::searchSuggestionsHtml($groundingMetadata),
            'topics_source_links' => GroundingSources::sources($groundingMetadata, $result['sources'] ?? []),
            'topics_search_queries' => GroundingSources::searchQueries($groundingMetadata),
        ];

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
        return 'RefreshCompanyTopicsJob ai_job_id='.$this->aiJobId;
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
