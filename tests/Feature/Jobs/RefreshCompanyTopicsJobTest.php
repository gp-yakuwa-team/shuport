<?php

namespace Tests\Feature\Jobs;

use App\Jobs\RefreshCompanyTopicsJob;
use App\Support\Ai\CompanyResearchValidator;
use App\Support\LoginInfoCipher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * BG-02 最新トピックス再取得ジョブ（4.10 3.2、4.11 3.2・5.2 の UT-P02）。
 * Gemini は Http::fake で置き換え、実際の AI には送らない。値はすべて架空のもの。
 */
class RefreshCompanyTopicsJobTest extends TestCase
{
    private const OLD_TOPICS = "新工場の稼働開始（2026-11-01）\n新工場が稼働した。\n出典：架空新聞 https://example.invalid/news/1\n\n架空大学との共同研究\n共同研究を始めた。\n出典：架空通信 https://example.invalid/news/2";

    private string $userId;

    private string $companyId;

    private string $aiJobId;

    private string $usageLogId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('company_name');
            $table->string('normalized_company_name');
            $table->string('industry');
            $table->text('job_info_text')->nullable();
            $table->string('selection_status')->default('検討中');
            $table->text('research_business_overview')->nullable();
            $table->text('research_strengths')->nullable();
            $table->text('research_weaknesses')->nullable();
            $table->text('research_selection_flow')->nullable();
            $table->text('research_interview_questions')->nullable();
            $table->text('research_latest_topics')->nullable();
            $table->timestamp('research_generated_at')->nullable();
            $table->timestamp('topics_fetched_at')->nullable();
            $table->text('search_suggestions_html')->nullable();
            $table->json('source_links')->nullable();
            $table->text('topics_search_suggestions_html')->nullable();
            $table->json('topics_source_links')->nullable();
            $table->json('topics_search_queries')->nullable();
            $table->timestamps();
        });
        Schema::create('company_login_infos', function (Blueprint $table) {
            $table->uuid('company_id')->primary();
            $table->text('login_url')->nullable();
            $table->text('login_id_encrypted')->nullable();
            $table->text('password_encrypted')->nullable();
        });
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->json('academic_background')->nullable();
            $table->timestamps();
        });
        Schema::create('ai_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('job_type');
            $table->uuid('company_id')->nullable();
            $table->uuid('entry_sheet_id')->nullable();
            $table->string('status');
            $table->integer('progress_step')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('model_name');
            $table->integer('input_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->timestamp('used_at');
            $table->string('purpose');
        });
        Schema::create('error_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamp('occurred_at');
            $table->string('error_type');
            $table->string('location')->nullable();
            $table->text('message');
            $table->text('stack_trace')->nullable();
        });

        config([
            'ai.gemini.api_key' => 'test-gemini-key',
            'ai.gemini.model' => 'gemini-3.5-flash-lite',
            'ai.gemini.paid_project_verified' => true,
            'ai.workers_ai.account_id' => 'test-account',
            'ai.workers_ai.api_token' => 'test-cf-token',
            'shuport.recruit_site_encryption_key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ]);

        $this->travelTo(now('Asia/Tokyo')->setDate(2026, 12, 3)->setTime(10, 0));
        Http::preventStrayRequests();

        $this->userId = (string) Str::uuid();
        $this->companyId = (string) Str::uuid();
        $this->aiJobId = (string) Str::uuid();
        $this->usageLogId = (string) Str::uuid();

        DB::table('companies')->insert([
            'id' => $this->companyId,
            'user_id' => $this->userId,
            'company_name' => '株式会社サンプル精機',
            'normalized_company_name' => '株式会社サンプル精機',
            'industry' => 'メーカー（機械・電機・自動車）',
            'job_info_text' => '【募集要項】生産設備の設計。問い合わせ 03-1234-5678 まで。',
            'research_business_overview' => '精密部品の設計・製造を行う企業。',
            'research_latest_topics' => self::OLD_TOPICS,
            'research_generated_at' => now()->subDays(10),
            'topics_fetched_at' => now()->subDays(10),
            'search_suggestions_html' => '<div>研究の候補</div>',
            'source_links' => json_encode(['https://example.invalid/research']),
            'topics_search_suggestions_html' => '<div>前のトピックスの候補</div>',
            'topics_source_links' => json_encode(['https://example.invalid/old-topic']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_profiles')->insert([
            'user_id' => $this->userId,
            'academic_background' => json_encode([['school_name' => '架空大学']]),
        ]);
        DB::table('ai_jobs')->insert([
            'id' => $this->aiJobId,
            'job_type' => '最新トピックス再取得',
            'company_id' => $this->companyId,
            'status' => '未処理',
            'progress_step' => 1,
        ]);
        DB::table('ai_usage_logs')->insert([
            'id' => $this->usageLogId,
            'user_id' => $this->userId,
            'model_name' => 'gemini-3.5-flash-lite',
            'used_at' => now(),
            'purpose' => '最新トピックス再取得',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function topics(): array
    {
        return [
            'latest_topics' => [
                ['title' => '新製品の発表', 'summary' => '新製品を発表した。', 'published_at' => '2026-11-20', 'url' => 'https://example.invalid/news/3', 'source_name' => '架空新聞', 'label' => CompanyResearchValidator::FACT_LABEL],
                ['title' => '採用説明会の開催', 'summary' => '説明会を開く。', 'published_at' => null, 'url' => 'https://example.invalid/news/4', 'source_name' => '架空通信', 'label' => CompanyResearchValidator::FACT_LABEL],
            ],
            'sources' => [['title' => '架空新聞', 'url' => 'https://example.invalid/news/3', 'source_type' => 'news']],
            'uncertain' => false,
        ];
    }

    /**
     * 1段目の答え（文章・prose。2026-12-09 からはこの形で受ける）。
     */
    private function prose(): string
    {
        return '新製品の発表：2026-11-20 に新製品を発表した。（出典：https://example.invalid/news/3）';
    }

    /**
     * @param  array<string, mixed>|null  $grounding
     * @return array<string, mixed>
     */
    private function geminiBody(string $text, string $finishReason = 'STOP', ?array $grounding = null, int $in = 100, int $out = 200): array
    {
        $candidate = ['content' => ['parts' => [['text' => $text]]], 'finishReason' => $finishReason];

        if ($grounding !== null) {
            $candidate['groundingMetadata'] = $grounding;
        }

        return ['candidates' => [$candidate], 'usageMetadata' => ['promptTokenCount' => $in, 'candidatesTokenCount' => $out]];
    }

    /**
     * @return array<string, mixed>
     */
    private function grounding(): array
    {
        return [
            'searchEntryPoint' => ['renderedContent' => '<div class="chip" onclick="alert(1)"><a href="javascript:alert(1)">候補</a><script>alert(1)</script></div>'],
            'groundingChunks' => [
                ['web' => ['uri' => 'https://example.invalid/a', 'title' => 'a']],
                ['web' => ['uri' => 'https://example.invalid/a', 'title' => 'a']],
                ['web' => ['uri' => 'http://example.invalid/b', 'title' => 'b']],
            ],
            'webSearchQueries' => ['サンプル精機 ニュース'],
        ];
    }

    private function runJob(): void
    {
        app()->call([new RefreshCompanyTopicsJob($this->aiJobId, $this->companyId, $this->userId, $this->usageLogId), 'handle']);
    }

    /**
     * @param  list<array<string, mixed>|int>  $responses  本文、または HTTP のステータス（失敗の応答）
     */
    private function fakeGemini(array $responses): void
    {
        $sequence = Http::fakeSequence('generativelanguage.googleapis.com/*');

        foreach ($responses as $response) {
            is_int($response) ? $sequence->push([], $response) : $sequence->push($response);
        }
    }

    private function assertNoWorkersAi(): void
    {
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.cloudflare.com'));
    }

    /**
     * 失敗したときは ai_jobs を「失敗」にし、トピックスの列を変えない（R-P02-05・UT-P02-02）。
     */
    private function assertFailedWith(string $reason): void
    {
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '失敗']);
        $this->assertDatabaseHas('error_logs', ['location' => 'RefreshCompanyTopicsJob ai_job_id='.$this->aiJobId, 'message' => $reason]);
        $this->assertTopicsUnchanged();
    }

    private function assertTopicsUnchanged(): void
    {
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame(self::OLD_TOPICS, $company->research_latest_topics);
        $this->assertSame(now()->subDays(10)->format('Y-m-d H:i:s'), substr((string) $company->topics_fetched_at, 0, 19));
        $this->assertSame('<div>前のトピックスの候補</div>', $company->topics_search_suggestions_html);
        $this->assertSame(['https://example.invalid/old-topic'], json_decode((string) $company->topics_source_links, true));
    }

    public function test_success_updates_only_topics_columns(): void
    {
        $topics = json_encode($this->topics(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($this->prose(), 'STOP', $this->grounding(), 100, 200),
            $this->geminiBody($topics, 'STOP', null, 300, 400),
        ]);

        $this->runJob();

        // 1段目は検索連携付きで文章（prose）を受け、2段目は Schema 指定。Workers AI には送らない
        Http::assertSentCount(2);
        $this->assertNoWorkersAi();
        $sent = Http::recorded();
        $first = json_decode($sent[0][0]->body(), true);
        $second = json_decode($sent[1][0]->body(), true);
        $this->assertSame([['google_search' => []]], $first['tools']);
        $this->assertStringStartsWith('あなたは日本の就職活動支援サービス「ShuPort」のニュース再取得AIである。', $first['systemInstruction']['parts'][0]['text']);
        $this->assertStringContainsString('ニュース再取得AI', $first['systemInstruction']['parts'][0]['text']);
        $this->assertStringContainsString('今日は 2026-12-03（日本時間）', $first['systemInstruction']['parts'][0]['text']);
        $this->assertStringContainsString('文章（prose）で返してください。JSON では返さないでください', $first['systemInstruction']['parts'][0]['text']);
        $this->assertStringNotContainsString('"$schema"', $first['systemInstruction']['parts'][0]['text']);
        $this->assertSame(4096, $first['generationConfig']['maxOutputTokens']);
        $this->assertArrayNotHasKey('tools', $second);
        $this->assertSame(['latest_topics', 'sources', 'uncertain'], $second['generationConfig']['responseJsonSchema']['required']);
        // 2段目には、1段目の文章がそのまま渡る
        $this->assertSame("# 1段目の答え\n".$this->prose(), $second['contents'][0]['parts'][0]['text']);

        // 入力は封筒で、今のトピックスの題名を添え、学校名はマスキングする（4.11 3.2.3）
        $envelope = json_decode($first['contents'][0]['parts'][0]['text'], true);
        $this->assertSame('refresh_topics', $envelope['task']);
        $this->assertSame('2026-12-03', $envelope['today_jst']);
        $this->assertSame([
            'company_name' => '株式会社サンプル精機',
            'industry' => 'メーカー（機械・電機・自動車）',
            'existing_titles' => ['新工場の稼働開始', '[学校名]との共同研究'],
        ], $envelope['input']);

        // UT-P02-01：トピックスの列だけが変わり、研究全体の列・検索候補・出典は変わらない
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame("新製品の発表（2026-11-20）\n新製品を発表した。\n出典：架空新聞 https://example.invalid/news/3\n\n採用説明会の開催\n説明会を開く。\n出典：架空通信 https://example.invalid/news/4", $company->research_latest_topics);
        $this->assertSame(now()->format('Y-m-d H:i:s'), substr((string) $company->topics_fetched_at, 0, 19));
        $this->assertSame('<div class="chip"><a>候補</a></div>', $company->topics_search_suggestions_html);
        // 出典は {url, title, note} の形になり、実行された検索クエリも控える（2026-12-10 のモーダル改善）
        $this->assertSame(
            [['url' => 'https://example.invalid/a', 'title' => 'a', 'note' => '']],
            json_decode((string) $company->topics_source_links, true),
        );
        $this->assertSame(['サンプル精機 ニュース'], json_decode((string) $company->topics_search_queries, true));
        $this->assertSame('<div>研究の候補</div>', $company->search_suggestions_html);
        $this->assertSame(['https://example.invalid/research'], json_decode((string) $company->source_links, true));
        $this->assertSame('精密部品の設計・製造を行う企業。', $company->research_business_overview);
        $this->assertSame(now()->subDays(10)->format('Y-m-d H:i:s'), substr((string) $company->research_generated_at, 0, 19));

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了', 'progress_step' => 4]);
        $this->assertDatabaseHas('ai_usage_logs', ['id' => $this->usageLogId, 'input_tokens' => 400, 'output_tokens' => 600, 'model_name' => 'gemini-3.5-flash-lite']);
        $this->assertDatabaseCount('error_logs', 0);
    }

    public function test_no_existing_topics_sends_empty_titles(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update(['research_latest_topics' => null]);
        $topics = json_encode($this->topics(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($topics)]);

        $this->runJob();

        $envelope = json_decode(json_decode(Http::recorded()[0][0]->body(), true)['contents'][0]['parts'][0]['text'], true);
        $this->assertSame([], $envelope['input']['existing_titles']);
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
    }

    public function test_excluded_items_are_logged_and_job_still_completes(): void
    {
        $topics = $this->topics();
        $topics['latest_topics'][0]['url'] = 'http://example.invalid/news/3';
        $text = json_encode($topics, JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($text)]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $this->assertDatabaseCount('error_logs', 1);
        $this->assertDatabaseHas('error_logs', ['message' => 'topics_items_excluded: /latest_topics/0: url is not https']);
    }

    public function test_invalid_format_is_repaired_once(): void
    {
        $topics = json_encode($this->topics(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($this->prose(), 'STOP', $this->grounding()),
            $this->geminiBody('not json'),
            $this->geminiBody($topics),
        ]);

        $this->runJob();

        Http::assertSentCount(3);
        $this->assertStringContainsString('前回の出力の誤り', json_decode(Http::recorded()[2][0]->body(), true)['contents'][0]['parts'][0]['text']);
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
    }

    public function test_invalid_format_fails_after_one_repair_and_keeps_topics(): void
    {
        $topics = json_encode($this->topics(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($topics, 'STOP', $this->grounding()),
            $this->geminiBody('not json'),
            $this->geminiBody('not json'),
        ]);

        $this->runJob();

        Http::assertSentCount(3);
        $this->assertNoWorkersAi();
        $this->assertFailedWith('gemini_invalid_response: /: not a JSON object (model: gemini-3.5-flash-lite)');
    }

    public function test_truncated_output_fails_and_keeps_topics(): void
    {
        $topics = json_encode($this->topics(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($topics, 'STOP', $this->grounding()),
            $this->geminiBody('{"latest_topics":', 'MAX_TOKENS'),
            $this->geminiBody('{"latest_topics":', 'MAX_TOKENS'),
        ]);

        $this->runJob();

        $this->assertFailedWith('output_truncated: finish_reason: MAX_TOKENS (model: gemini-3.5-flash-lite)');
    }

    public function test_missing_grounding_fails_and_keeps_topics(): void
    {
        $topics = json_encode($this->topics(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose()), $this->geminiBody($topics)]);

        $this->runJob();

        // R-P02-04。理由コードに検証エラーの詳細とモデル名が続く。
        // groundingMetadata 自体が無い場合は missing と記録される
        $this->assertFailedWith('grounded_unverified: groundingMetadata: missing (model: gemini-3.5-flash-lite)');
    }

    public function test_grounding_metadata_without_records_fails_with_present_detail(): void
    {
        // groundingMetadata はあるが検索の記録が無い場合は、無い場合（missing）と別の文言で記録される（診断用）
        $topics = json_encode($this->topics(), JSON_UNESCAPED_UNICODE);
        $metadata = ['webSearchQueries' => ['株式会社サンプル精機']];
        $this->fakeGemini([
            $this->geminiBody($topics, 'STOP', $metadata),
            $this->geminiBody($topics),
            $this->geminiBody($topics),
        ]);

        $this->runJob();

        Http::assertSentCount(3);
        $this->assertFailedWith('grounded_unverified: groundingMetadata: present but no search entry point and no grounding chunks (groundingChunks=0, searchEntryPoint=なし) (model: gemini-3.5-flash-lite)');
    }

    public function test_quota_error_fails_without_retry_or_fallback(): void
    {
        $this->fakeGemini([429]);

        $this->runJob();

        Http::assertSentCount(1);
        $this->assertNoWorkersAi();
        $this->assertFailedWith('gemini_quota_or_cost_cap (model: gemini-3.5-flash-lite)');
    }

    public function test_transient_error_is_retried_once_then_fails(): void
    {
        $this->fakeGemini([503, 503]);

        $this->runJob();

        Http::assertSentCount(2);
        $this->assertNoWorkersAi();
        $this->assertFailedWith('gemini_transient_failure (model: gemini-3.5-flash-lite)');
    }

    public function test_timeout_is_retried_once_then_fails(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::failedConnection()]);

        $this->runJob();

        Http::assertSentCount(2);
        $this->assertNoWorkersAi();
        $this->assertFailedWith('gemini_transient_failure (model: gemini-3.5-flash-lite)');
    }

    public function test_forbidden_fails_closed(): void
    {
        $this->fakeGemini([403]);

        $this->runJob();

        Http::assertSentCount(1);
        $this->assertFailedWith('gemini_configuration_error (model: gemini-3.5-flash-lite)');
    }

    public function test_login_secret_in_input_blocks_sending(): void
    {
        $cipher = new LoginInfoCipher;
        DB::table('company_login_infos')->insert([
            'company_id' => $this->companyId,
            'login_url' => 'https://recruit.example.invalid/login',
            'login_id_encrypted' => $cipher->encrypt('sample-login-77'),
            'password_encrypted' => $cipher->encrypt('Pa55word!'),
        ]);
        DB::table('companies')->where('id', $this->companyId)->update([
            'research_latest_topics' => "sample-login-77 の記事\n概要\n出典：架空 https://example.invalid/x",
        ]);
        Http::fake();

        $this->runJob();

        // C-02：AI には送らない。トピックスはそのまま
        Http::assertNothingSent();
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '失敗']);
        $this->assertDatabaseHas('error_logs', ['message' => 'pii_leak_blocked (C-02)']);
    }

    public function test_job_not_in_queued_state_does_nothing(): void
    {
        DB::table('ai_jobs')->where('id', $this->aiJobId)->update(['status' => '生成中']);
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '生成中']);
        $this->assertTopicsUnchanged();
    }

    public function test_deleted_company_ends_without_failure(): void
    {
        DB::table('companies')->where('id', $this->companyId)->delete();
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertDatabaseCount('error_logs', 0);
    }
}
