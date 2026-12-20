<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ResearchCompanyJob;
use App\Support\Ai\CompanyResearchValidator;
use App\Support\LoginInfoCipher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * BG-01 企業研究ジョブ（4.10 3.1、4.11 3.1・5.2 の UT-P01、5.3 の UT-M）。
 * Gemini は Http::fake で置き換え、実際の AI には送らない。値はすべて架空のもの。
 */
class ResearchCompanyJobTest extends TestCase
{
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
            $table->timestamp('research_generated_at')->nullable();
            $table->text('search_suggestions_html')->nullable();
            $table->json('source_links')->nullable();
            $table->string('research_stage')->nullable();
            $table->json('research_search_queries')->nullable();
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

        $this->travelTo(now('Asia/Tokyo')->setDate(2026, 12, 2)->setTime(10, 0));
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
            'job_info_text' => '【募集要項】生産設備の設計。問い合わせ 03-1234-5678 まで。架空大学 の先輩も在籍。',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_profiles')->insert([
            'user_id' => $this->userId,
            'academic_background' => json_encode([['school_name' => '架空大学']]),
        ]);
        DB::table('ai_jobs')->insert([
            'id' => $this->aiJobId,
            'job_type' => '企業研究',
            'company_id' => $this->companyId,
            'status' => '未処理',
            'progress_step' => 1,
        ]);
        DB::table('ai_usage_logs')->insert([
            'id' => $this->usageLogId,
            'user_id' => $this->userId,
            'model_name' => 'gemini-3.5-flash-lite',
            'used_at' => now(),
            'purpose' => '企業研究',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function research(): array
    {
        return [
            'company_name' => '株式会社サンプル精機',
            'identified_company' => ['name' => '株式会社サンプル精機', 'industry' => 'メーカー（機械・電機・自動車）', 'official_site_url' => 'https://example.invalid/'],
            'business_overview' => ['text' => '精密部品の設計・製造を行う企業。', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL],
            'strengths' => [
                ['text' => '一品物の設計対応力。', 'label' => CompanyResearchValidator::ANALYSIS_LABEL],
                ['text' => '短納期の対応。', 'label' => CompanyResearchValidator::ANALYSIS_LABEL],
            ],
            'weaknesses' => [['text' => '公開情報が少ない。', 'label' => CompanyResearchValidator::ANALYSIS_LABEL]],
            'selection_flow' => ['text' => '書類選考、一次面接、最終面接の順。', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL],
            'interview_questions' => [
                ['question' => '志望動機は？', 'answer_points' => ['設計への関心', 'ものづくりの経験'], 'label' => CompanyResearchValidator::ANALYSIS_LABEL],
                ['question' => '強みは？', 'answer_points' => ['粘り強さ'], 'label' => CompanyResearchValidator::ANALYSIS_LABEL],
            ],
            'sources' => [['title' => 'サンプル精機 公式採用サイト', 'url' => 'https://example.invalid/a', 'source_type' => 'official', 'note' => '採用情報のまとめページ']],
            'job_info' => ['text' => '生産設備の設計を担当する技術職を募集。', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL],
        ];
    }

    /**
     * 1段目の答え（文章・prose。2026-12-09 からはこの形で受ける）。
     */
    private function prose(): string
    {
        return '事業概要：精密部品の設計・製造を行う企業。（出典：https://example.invalid/a）'
            .'選考フロー：書類選考、一次面接、最終面接の順。（出典：https://example.invalid/recruit）';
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
                ['web' => ['uri' => 'https://example.invalid/a', 'title' => 'example.invalid']],
                ['web' => ['uri' => 'https://example.invalid/a', 'title' => 'example.invalid']],
                ['web' => ['uri' => 'http://example.invalid/b', 'title' => 'example.invalid']],
            ],
            'webSearchQueries' => ['株式会社サンプル精機 採用', 'サンプル精機 選考フロー'],
        ];
    }

    private function runJob(): void
    {
        app()->call([new ResearchCompanyJob($this->aiJobId, $this->companyId, $this->userId, $this->usageLogId), 'handle']);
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

    private function assertFailedWith(string $reason): void
    {
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '失敗']);
        $this->assertDatabaseHas('error_logs', ['location' => 'ResearchCompanyJob ai_job_id='.$this->aiJobId, 'message' => $reason]);
        $this->assertDatabaseHas('companies', ['id' => $this->companyId, 'research_generated_at' => null]);
    }

    public function test_success_grounds_formats_and_saves_research_as_text(): void
    {
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($this->prose(), 'STOP', $this->grounding(), 100, 200),
            $this->geminiBody($research, 'STOP', null, 300, 400),
        ]);

        $this->runJob();

        // UT-P01-01：1段目は検索連携付きで文章（prose）を受け、2段目は Schema 指定。Workers AI には送らない
        Http::assertSentCount(2);
        $this->assertNoWorkersAi();
        $sent = Http::recorded();
        $first = json_decode($sent[0][0]->body(), true);
        $second = json_decode($sent[1][0]->body(), true);
        $this->assertSame([['google_search' => []]], $first['tools']);
        $this->assertStringStartsWith('あなたは日本の就職活動支援サービス「ShuPort」の企業研究AIである。', $first['systemInstruction']['parts'][0]['text']);
        $this->assertStringContainsString('今日は 2026-12-02（日本時間）', $first['systemInstruction']['parts'][0]['text']);
        $this->assertStringContainsString('文章（prose）で返してください。JSON では返さないでください', $first['systemInstruction']['parts'][0]['text']);
        $this->assertStringNotContainsString('"$schema"', $first['systemInstruction']['parts'][0]['text']);
        $this->assertArrayNotHasKey('responseJsonSchema', $first['generationConfig']);
        $this->assertArrayNotHasKey('tools', $second);
        $this->assertSame('application/json', $second['generationConfig']['responseMimeType']);
        $this->assertSame(['company_name', 'identified_company', 'business_overview', 'strengths', 'weaknesses', 'selection_flow', 'interview_questions', 'sources', 'job_info'], $second['generationConfig']['responseJsonSchema']['required']);
        // 2段目には、1段目の文章がそのまま渡る
        $this->assertSame("# 1段目の答え\n".$this->prose(), $second['contents'][0]['parts'][0]['text']);

        // 入力は封筒で、募集要項はマスキング済み（UT-M-01 の P-01 分）
        $envelope = json_decode($first['contents'][0]['parts'][0]['text'], true);
        $this->assertSame('research_company', $envelope['task']);
        $this->assertSame('2026-12-02', $envelope['today_jst']);
        $this->assertSame(['company_name', 'industry', 'job_info_masked', 'job_info_truncated'], array_keys($envelope['input']));
        $this->assertSame('【募集要項】生産設備の設計。問い合わせ [電話番号] まで。[学校名] の先輩も在籍。', $envelope['input']['job_info_masked']);

        // 保存の形（SV の決定 2026-12-02）
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame('精密部品の設計・製造を行う企業。', $company->research_business_overview);
        $this->assertSame('書類選考、一次面接、最終面接の順。', $company->research_selection_flow);
        $this->assertSame("・一品物の設計対応力。\n・短納期の対応。", $company->research_strengths);
        $this->assertSame('・公開情報が少ない。', $company->research_weaknesses);
        $this->assertSame("質問：志望動機は？\n回答のポイント：設計への関心／ものづくりの経験\n\n質問：強みは？\n回答のポイント：粘り強さ", $company->research_interview_questions);
        $this->assertNotNull($company->research_generated_at);
        // 出典は {url, title, note} の形（整形結果の sources を正とし、題も整形結果のものを使う）
        $this->assertSame(
            [['url' => 'https://example.invalid/a', 'title' => 'サンプル精機 公式採用サイト', 'note' => '採用情報のまとめページ']],
            json_decode($company->source_links, true),
        );
        $this->assertSame('<div class="chip"><a>候補</a></div>', $company->search_suggestions_html);
        // 実行された検索クエリを控え、進み具合は実行していない状態に戻る。募集要項も生成結果で埋まる
        $this->assertSame(['株式会社サンプル精機 採用', 'サンプル精機 選考フロー'], json_decode((string) $company->research_search_queries, true));
        $this->assertNull($company->research_stage);
        $this->assertSame('生産設備の設計を担当する技術職を募集。', $company->job_info_text);

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了', 'progress_step' => 4]);
        $this->assertDatabaseHas('ai_usage_logs', ['id' => $this->usageLogId, 'input_tokens' => 400, 'output_tokens' => 600, 'model_name' => 'gemini-3.5-flash-lite']);
        $this->assertDatabaseCount('error_logs', 0);
    }

    public function test_research_sources_are_replaced_on_rerun(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update([
            'search_suggestions_html' => '<div>前の候補</div>',
            'source_links' => json_encode(['https://example.invalid/old']),
        ]);
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($research)]);

        $this->runJob();

        // R-P01-16：研究全体の検索候補・出典は、研究のたびに今回の研究のものになる
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame('<div class="chip"><a>候補</a></div>', $company->search_suggestions_html);
        $this->assertSame(
            [['url' => 'https://example.invalid/a', 'title' => 'サンプル精機 公式採用サイト', 'note' => '採用情報のまとめページ']],
            json_decode((string) $company->source_links, true),
        );
    }

    public function test_sources_on_ungrounded_domain_are_not_saved(): void
    {
        // 整形結果の出典のうち、1段目の答えに URL が無く、検索で返ったドメインでもないものは保存しない（出典の捏造防止）
        $research = $this->research();
        $research['sources'][] = ['title' => '無関係なページ', 'url' => 'https://unrelated.example.net/never-grounded', 'source_type' => 'other', 'note' => '検索で返っていない'];
        $text = json_encode($research, JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($text)]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame(
            [['url' => 'https://example.invalid/a', 'title' => 'サンプル精機 公式採用サイト', 'note' => '採用情報のまとめページ']],
            json_decode((string) $company->source_links, true),
        );
    }

    public function test_sources_on_grounded_domain_are_saved_even_if_not_cited_in_prose(): void
    {
        // 1段目の答え（prose）は URL を本文に書かないため、ドメインが検索で返ったものと一致する出典は、
        // 本文に URL が無くても保存する（2026-12-11 の追加決定）
        $research = $this->research();
        $research['sources'][] = ['title' => 'サンプル精機 会社概要', 'url' => 'https://example.invalid/company', 'source_type' => 'official', 'note' => '会社概要のページ'];
        $text = json_encode($research, JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($text)]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame(
            [
                ['url' => 'https://example.invalid/a', 'title' => 'サンプル精機 公式採用サイト', 'note' => '採用情報のまとめページ'],
                ['url' => 'https://example.invalid/company', 'title' => 'サンプル精機 会社概要', 'note' => '会社概要のページ'],
            ],
            json_decode((string) $company->source_links, true),
        );
    }

    public function test_sources_fall_back_to_chunks_when_no_stage_source_is_grounded(): void
    {
        // 整形結果の出典が1件も照合に通らなければ、groundingChunks 由来（題は chunks の値）にする
        $research = $this->research();
        $research['sources'] = [['title' => '無関係なページ', 'url' => 'https://unrelated.example.net/never-grounded', 'source_type' => 'other', 'note' => '検索で返っていない']];
        $text = json_encode($research, JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($text)]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame(
            [['url' => 'https://example.invalid/a', 'title' => 'example.invalid', 'note' => '']],
            json_decode((string) $company->source_links, true),
        );
    }

    public function test_sources_are_resolved_from_chunk_links_when_stage_sources_are_empty(): void
    {
        // 1段目の答えに URL が書かれていないと、整形結果（2段目）の出典は空になる。
        // その場合は、検索結果のリンクをサーバー側で開いて、実際の URL とページの題から出典を作る（2026-12-11 の作り直し）
        $research = $this->research();
        $research['sources'] = [];
        $text = json_encode($research, JSON_UNESCAPED_UNICODE);
        $grounding = [
            'searchEntryPoint' => ['renderedContent' => '<div class="chip">候補</div>'],
            'groundingChunks' => [
                ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA', 'title' => 'example.invalid']],
                ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/BBB', 'title' => 'example.invalid']],
            ],
            'webSearchQueries' => ['株式会社サンプル精機 採用'],
        ];
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $grounding), $this->geminiBody($text)]);
        Http::fake([
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA' => Http::response('', 302, ['Location' => 'https://example.invalid/recruit']),
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/BBB' => Http::response('', 302, ['Location' => 'https://example.invalid/company']),
            'https://example.invalid/recruit' => Http::response('<html><head><title>サンプル精機 公式採用サイト</title></head></html>'),
            'https://example.invalid/company' => Http::response('<html><head><title>サンプル精機 会社概要</title></head></html>'),
        ]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame(
            [
                ['url' => 'https://example.invalid/recruit', 'title' => 'サンプル精機 公式採用サイト', 'note' => ''],
                ['url' => 'https://example.invalid/company', 'title' => 'サンプル精機 会社概要', 'note' => ''],
            ],
            json_decode((string) $company->source_links, true),
        );
    }

    public function test_sources_fall_back_to_chunks_when_chunk_links_cannot_be_resolved(): void
    {
        // 検索結果のリンクを開けなければ、従来どおり chunks 由来（題は chunks の値）にする。
        // リンクを開く処理の失敗で、研究自体は失敗にしない
        $research = $this->research();
        $research['sources'] = [];
        $text = json_encode($research, JSON_UNESCAPED_UNICODE);
        $grounding = [
            'searchEntryPoint' => ['renderedContent' => '<div class="chip">候補</div>'],
            'groundingChunks' => [
                ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA', 'title' => 'example.invalid']],
            ],
            'webSearchQueries' => ['株式会社サンプル精機 採用'],
        ];
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $grounding), $this->geminiBody($text)]);
        Http::fake([
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA' => Http::response('error', 500),
        ]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame(
            [['url' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA', 'title' => 'example.invalid', 'note' => '']],
            json_decode((string) $company->source_links, true),
        );
    }

    public function test_excluded_items_are_logged_and_job_still_completes(): void
    {
        $research = $this->research();
        $research['sources'][0]['url'] = 'http://example.invalid/a';
        $text = json_encode($research, JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($text)]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $this->assertDatabaseCount('error_logs', 1);
        $this->assertDatabaseHas('error_logs', ['message' => 'research_items_excluded: /sources/0: url is not https']);
    }

    public function test_invalid_format_is_repaired_once(): void
    {
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($this->prose(), 'STOP', $this->grounding()),
            $this->geminiBody('not json'),
            $this->geminiBody($research),
        ]);

        $this->runJob();

        Http::assertSentCount(3);
        $repair = Http::recorded()[2][0]->data();
        $this->assertStringContainsString('前回の出力の誤り', $repair['contents'][0]['parts'][0]['text']);
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
    }

    public function test_truncated_output_fails_after_one_repair(): void
    {
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($research, 'STOP', $this->grounding()),
            $this->geminiBody('{"company_name":', 'MAX_TOKENS'),
            $this->geminiBody('{"company_name":', 'MAX_TOKENS'),
        ]);

        $this->runJob();

        // UT-P01-04
        Http::assertSentCount(3);
        $this->assertNoWorkersAi();
        $this->assertFailedWith('output_truncated: finish_reason: MAX_TOKENS (model: gemini-3.5-flash-lite)');
    }

    public function test_truncated_grounding_answer_fails(): void
    {
        $this->fakeGemini([$this->geminiBody('{"company_name":', 'MAX_TOKENS', $this->grounding())]);

        $this->runJob();

        Http::assertSentCount(1);
        $this->assertFailedWith('output_truncated (model: gemini-3.5-flash-lite)');
    }

    public function test_missing_grounding_fails_without_saving(): void
    {
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose()), $this->geminiBody($research)]);

        $this->runJob();

        // UT-P01-03（R-P01-09）。理由コードに検証エラーの詳細とモデル名が続く。
        // groundingMetadata 自体が無い場合は missing と記録される
        $this->assertFailedWith('grounded_unverified: groundingMetadata: missing (model: gemini-3.5-flash-lite)');
    }

    public function test_grounding_metadata_without_records_fails_with_present_detail(): void
    {
        // groundingMetadata はあるが検索の記録が無い場合は、無い場合（missing）と別の文言で記録される（診断用）
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $metadata = ['webSearchQueries' => ['株式会社サンプル精機']];
        $this->fakeGemini([
            $this->geminiBody($research, 'STOP', $metadata),
            $this->geminiBody($research),
            $this->geminiBody($research),
        ]);

        $this->runJob();

        Http::assertSentCount(3);
        $this->assertFailedWith('grounded_unverified: groundingMetadata: present but no search entry point and no grounding chunks (groundingChunks=0, searchEntryPoint=なし) (model: gemini-3.5-flash-lite)');
    }

    public function test_meta_in_format_output_is_repaired_once(): void
    {
        // meta は AI に書かせない。整形結果に meta が混ざっていたら Schema 違反として修復し、
        // 直れば保存する（meta はサーバー側で入れる）
        $withMeta = $this->research();
        $withMeta['meta'] = ['provider' => 'gemini', 'model' => 'gemini-2.5', 'grounded' => false, 'retrieved_at' => '2026-12-02T10:00:00+09:00'];
        $withMetaText = json_encode($withMeta, JSON_UNESCAPED_UNICODE);
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([
            $this->geminiBody($this->prose(), 'STOP', $this->grounding()),
            $this->geminiBody($withMetaText),
            $this->geminiBody($research),
        ]);

        $this->runJob();

        Http::assertSentCount(3);
        $repair = Http::recorded()[2][0]->data();
        $this->assertStringContainsString('/meta: is not allowed', $repair['contents'][0]['parts'][0]['text']);
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $this->assertDatabaseHas('companies', ['id' => $this->companyId, 'research_business_overview' => '精密部品の設計・製造を行う企業。']);
    }

    public function test_quota_error_fails_without_retry_or_fallback(): void
    {
        $this->fakeGemini([429]);

        $this->runJob();

        // UT-P01-05（429）
        Http::assertSentCount(1);
        $this->assertNoWorkersAi();
        $this->assertFailedWith('gemini_quota_or_cost_cap (model: gemini-3.5-flash-lite)');
        // 失敗しても進み具合は実行していない状態に戻る
        $this->assertNull(DB::table('companies')->where('id', $this->companyId)->value('research_stage'));
    }

    public function test_transient_error_is_retried_once_then_fails(): void
    {
        $this->fakeGemini([503, 503]);

        $this->runJob();

        // UT-P01-05（503）
        Http::assertSentCount(2);
        $this->assertNoWorkersAi();
        $this->assertFailedWith('gemini_transient_failure (model: gemini-3.5-flash-lite)');
    }

    public function test_forbidden_fails_closed(): void
    {
        $this->fakeGemini([403]);

        $this->runJob();

        // UT-P01-06
        Http::assertSentCount(1);
        $this->assertNoWorkersAi();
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
        DB::table('companies')->where('id', $this->companyId)->update(['job_info_text' => '応募は sample-login-77 で']);
        Http::fake();

        $this->runJob();

        // UT-M-03（C-02）：AI には送らない
        Http::assertNothingSent();
        $this->assertFailedWith('pii_leak_blocked (C-02)');
    }

    public function test_job_not_in_queued_state_does_nothing(): void
    {
        DB::table('ai_jobs')->where('id', $this->aiJobId)->update(['status' => '生成中']);
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '生成中']);
    }

    public function test_deleted_company_ends_without_failure(): void
    {
        DB::table('companies')->where('id', $this->companyId)->delete();
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '生成中']);
        $this->assertDatabaseCount('error_logs', 0);
    }

    public function test_research_finished_by_another_job_completes_without_calling_ai(): void
    {
        DB::table('ai_jobs')->where('id', $this->aiJobId)->update(['created_at' => now()->subMinutes(2)]);
        DB::table('companies')->where('id', $this->companyId)->update(['research_generated_at' => now()->subMinute()]);
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
    }

    public function test_research_within_30_days_is_redone(): void
    {
        // 決定A-2（単体テスト設計書 No.444）：30日以内の研究結果があっても、このジョブより前の研究なら作り直す
        $previous = now()->subDays(3);
        DB::table('ai_jobs')->where('id', $this->aiJobId)->update(['created_at' => now()]);
        DB::table('companies')->where('id', $this->companyId)->update(['research_generated_at' => $previous]);
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($research)]);

        $this->runJob();

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'generativelanguage.googleapis.com'));
        $generatedAt = DB::table('companies')->where('id', $this->companyId)->value('research_generated_at');
        $this->assertTrue(Carbon::parse($generatedAt)->greaterThan($previous));
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
    }

    public function test_research_stage_follows_the_two_stages(): void
    {
        // 進み具合（research_stage）は、1段目の呼び出し中は searching、2段目の呼び出し中は formatting、
        // 終わったら null に戻る（詳細APIのプログレスバー用。2026-12-10 のモーダル改善）
        $research = json_encode($this->research(), JSON_UNESCAPED_UNICODE);
        $bodies = [
            $this->geminiBody($this->prose(), 'STOP', $this->grounding()),
            $this->geminiBody($research),
        ];
        $stages = [];
        $call = 0;
        Http::fake([
            'generativelanguage.googleapis.com/*' => function () use (&$stages, &$call, $bodies) {
                $stages[] = DB::table('companies')->where('id', $this->companyId)->value('research_stage');

                return Http::response($bodies[$call++]);
            },
        ]);

        $this->runJob();

        $this->assertSame(['searching', 'formatting'], $stages);
        $this->assertNull(DB::table('companies')->where('id', $this->companyId)->value('research_stage'));
        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
    }

    public function test_empty_job_info_keeps_existing_text(): void
    {
        // 生成結果の募集要項が空のときは、今の募集要項を消さない
        $research = $this->research();
        $research['job_info'] = ['text' => '', 'uncertain' => true, 'label' => CompanyResearchValidator::FACT_LABEL];
        $text = json_encode($research, JSON_UNESCAPED_UNICODE);
        $this->fakeGemini([$this->geminiBody($this->prose(), 'STOP', $this->grounding()), $this->geminiBody($text)]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '完了']);
        $company = DB::table('companies')->where('id', $this->companyId)->first();
        $this->assertSame('【募集要項】生産設備の設計。問い合わせ 03-1234-5678 まで。架空大学 の先輩も在籍。', $company->job_info_text);
    }

    public function test_failed_redo_keeps_previous_research(): void
    {
        // 決定A-4：作り直しに失敗しても、前の研究結果・検索候補・出典は変えない
        $previous = now()->subDays(3);
        DB::table('ai_jobs')->where('id', $this->aiJobId)->update(['created_at' => now()]);
        DB::table('companies')->where('id', $this->companyId)->update([
            'research_business_overview' => '前の事業概要',
            'research_generated_at' => $previous,
            'search_suggestions_html' => '<div>前の候補</div>',
            'source_links' => json_encode(['https://example.invalid/old']),
        ]);
        $this->fakeGemini([429]);

        $this->runJob();

        $this->assertDatabaseHas('ai_jobs', ['id' => $this->aiJobId, 'status' => '失敗']);
        $this->assertDatabaseHas('companies', [
            'id' => $this->companyId,
            'research_business_overview' => '前の事業概要',
            'research_generated_at' => $previous,
            'search_suggestions_html' => '<div>前の候補</div>',
        ]);
        $this->assertSame(['https://example.invalid/old'], json_decode((string) DB::table('companies')->where('id', $this->companyId)->value('source_links'), true));
    }
}
