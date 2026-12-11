<?php

namespace Tests\Feature\Jobs;

use App\Jobs\GenerateEsDraftJob;
use App\Support\Ai\AiGenerationSuspension;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * BG-03 ES設問の一括生成ジョブ（4.10 3.3、4.11 3.3・5.2 の UT-P03、5.3 の UT-M）。
 * Gemini と Workers AI は Http::fake で置き換え、実際の AI には送らない。値はすべて架空のもの。
 */
class GenerateEsDraftJobTest extends TestCase
{
    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    private const WORKERS_URL = 'api.cloudflare.com/*';

    private string $userId;

    private string $companyId;

    private string $entrySheetId;

    private string $aiJobId;

    private string $usageLogId;

    /** @var array<string, string> 種類 => es_answers.id */
    private array $questionIds = [];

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
            $table->timestamp('research_generated_at')->nullable();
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
            $table->boolean('has_qualifications')->nullable();
            $table->json('qualifications')->nullable();
            $table->text('self_pr')->nullable();
            $table->text('gakuchika')->nullable();
            $table->text('strengths')->nullable();
            $table->text('weaknesses')->nullable();
            $table->text('extracurricular')->nullable();
            $table->text('club_circle')->nullable();
            $table->text('hobbies_skills')->nullable();
            $table->json('links')->nullable();
            $table->json('free_entries')->nullable();
            $table->timestamps();
        });
        Schema::create('entry_sheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('title');
            $table->timestamps();
        });
        Schema::create('es_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('entry_sheet_id');
            $table->string('item_type');
            $table->text('question');
            $table->text('answer')->nullable();
            $table->integer('max_chars');
            $table->integer('sort_order');
            $table->text('ai_draft')->nullable();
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
            'ai.workers_ai.model' => '@cf/test/workers-model',
            'shuport.recruit_site_encryption_key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ]);

        $this->travelTo(now('Asia/Tokyo')->setDate(2026, 12, 4)->setTime(10, 0));
        Http::preventStrayRequests();
        Cache::flush();

        $this->userId = (string) Str::uuid();
        $this->companyId = (string) Str::uuid();
        $this->entrySheetId = (string) Str::uuid();
        $this->aiJobId = (string) Str::uuid();
        $this->usageLogId = (string) Str::uuid();

        DB::table('companies')->insert([
            'id' => $this->companyId,
            'user_id' => $this->userId,
            'company_name' => '株式会社サンプル精機',
            'normalized_company_name' => 'サンプル精機',
            'industry' => 'メーカー（機械・電機・自動車）',
            'job_info_text' => '【募集要項】生産設備の設計。問い合わせ 03-1234-5678 まで。',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_profiles')->insert([
            'user_id' => $this->userId,
            'academic_background' => json_encode([['school_name' => '架空大学']]),
            'has_qualifications' => true,
            'qualifications' => json_encode([
                ['name' => '基本情報技術者', 'acquired_ym' => '2025-06'],
                ['name' => 'TOEIC 800点', 'acquired_ym' => '2026-01'],
            ]),
            'self_pr' => '架空大学で培った粘り強さが強みです。連絡先 090-1111-2222。',
            'gakuchika' => '学園祭の実行委員で来場者を2割増やした。',
            'strengths' => '粘り強い',
            'weaknesses' => '慎重すぎる',
            'hobbies_skills' => '将棋',
            'links' => json_encode([['kind' => 'GitHub', 'url' => 'https://github.example.invalid/sample-user']]),
            'free_entries' => json_encode([['title' => '研究活動について', 'content' => '制御工学の研究をしている。']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('entry_sheets')->insert([
            'id' => $this->entrySheetId,
            'company_id' => $this->companyId,
            'title' => '本選考用ES',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->addQuestion('motivation', '志望動機', '当社を志望する理由を教えてください。', 400, 1);
        $this->addQuestion('self_pr', '自己PR', '自己PRをご記入ください。', 400, 2);
        $this->addQuestion('qualification', '資格', '保有資格を記入してください。', 200, 3);

        DB::table('ai_jobs')->insert([
            'id' => $this->aiJobId,
            'job_type' => 'ES生成',
            'entry_sheet_id' => $this->entrySheetId,
            'status' => '未処理',
            'progress_step' => 1,
            'created_at' => now(),
        ]);
        DB::table('ai_usage_logs')->insert([
            'id' => $this->usageLogId,
            'user_id' => $this->userId,
            'model_name' => 'gemini-3.5-flash-lite',
            'used_at' => now(),
            'purpose' => 'ES生成',
        ]);
    }

    private function addQuestion(string $type, string $itemType, string $question, int $maxChars, int $order, ?string $answer = null): void
    {
        $id = (string) Str::uuid();
        $this->questionIds[$type] = $id;

        DB::table('es_answers')->insert([
            'id' => $id,
            'entry_sheet_id' => $this->entrySheetId,
            'item_type' => $itemType,
            'question' => $question,
            'answer' => $answer,
            'max_chars' => $maxChars,
            'sort_order' => $order,
            'ai_draft' => '前の初案',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function runJob(string $tone = 'formal'): void
    {
        $this->app->call([new GenerateEsDraftJob($this->aiJobId, $this->entrySheetId, $this->userId, $this->usageLogId, $tone), 'handle']);
    }

    /**
     * @return array<string, mixed>
     */
    private function answers(): array
    {
        return [
            'es_group_id' => $this->entrySheetId,
            'answers' => [
                ['question_id' => $this->questionIds['motivation'], 'answer' => '精密部品の設計に携わりたいと考えています。', 'count' => 1, 'status' => 'draft'],
                ['question_id' => $this->questionIds['self_pr'], 'answer' => '私の強みは粘り強さです。', 'count' => 12, 'status' => 'draft'],
            ],
            'warnings' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function gemini(array $data, string $finishReason = 'STOP'): PromiseInterface
    {
        return Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => json_encode($data, JSON_UNESCAPED_UNICODE)]]],
                'finishReason' => $finishReason,
            ]],
            'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 50],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function workers(array $data, ?string $finishReason = 'stop'): PromiseInterface
    {
        return Http::response([
            'result' => [
                'response' => $data,
                'finish_reason' => $finishReason,
                'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 40],
            ],
            'success' => true,
        ]);
    }

    /**
     * @return array<string, mixed> Gemini に送った封筒の input
     */
    private function sentInput(): array
    {
        $sent = null;

        Http::assertSent(function (Request $request) use (&$sent): bool {
            if (str_contains($request->url(), 'generativelanguage') && $sent === null) {
                $sent = json_decode((string) $request['contents'][0]['parts'][0]['text'], true)['input'];
            }

            return true;
        });

        $this->assertIsArray($sent);

        return $sent;
    }

    private function draft(string $type): ?string
    {
        return DB::table('es_answers')->where('id', $this->questionIds[$type])->value('ai_draft');
    }

    private function errorMessages(): string
    {
        return implode("\n", DB::table('error_logs')->pluck('message')->all());
    }

    public function test_generates_all_drafts_in_one_request_and_transcribes_qualifications(): void
    {
        // 最低字数（400字の80%＝320字）に届く回答なら、膨らましの修復は走らず送信は1回
        $data = $this->answers();
        $data['answers'][0]['answer'] = str_repeat('精密部品の設計に携わりたいと考えています。', 16);
        $data['answers'][1]['answer'] = str_repeat('私の強みは粘り強さです。', 27);
        Http::fake([self::GEMINI_URL => $this->gemini($data)]);

        $this->runJob();

        // UT-BG-03・UT-P03-01・02：送信は1回。資格の設問は送らない
        Http::assertSentCount(1);
        $input = $this->sentInput();
        $this->assertSame([$this->questionIds['motivation'], $this->questionIds['self_pr']], array_column($input['questions'], 'question_id'));
        $this->assertSame($this->entrySheetId, $input['es_group_id']);

        $this->assertSame($data['answers'][0]['answer'], $this->draft('motivation'));
        $this->assertSame($data['answers'][1]['answer'], $this->draft('self_pr'));
        // R-P03-10：資格はマイページから1件1行で写す
        $this->assertSame("基本情報技術者（2025年6月取得）\nTOEIC 800点（2026年1月取得）", $this->draft('qualification'));

        $job = DB::table('ai_jobs')->where('id', $this->aiJobId)->first();
        $this->assertSame('完了', $job->status);
        $this->assertSame(4, (int) $job->progress_step);

        $usage = DB::table('ai_usage_logs')->where('id', $this->usageLogId)->first();
        $this->assertSame('gemini-3.5-flash-lite', $usage->model_name);
        $this->assertSame(100, (int) $usage->input_tokens);
        $this->assertSame(50, (int) $usage->output_tokens);
    }

    public function test_answer_column_is_not_changed(): void
    {
        DB::table('es_answers')->where('id', $this->questionIds['self_pr'])->update(['answer' => '利用者が書いた回答']);
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        // R-P03-14
        $this->assertSame('利用者が書いた回答', DB::table('es_answers')->where('id', $this->questionIds['self_pr'])->value('answer'));
    }

    public function test_input_shape_instruction_tone_and_parameters(): void
    {
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob('passionate');

        $input = $this->sentInput();
        $this->assertSame(['es_group_id', 'es_name', 'company', 'profile', 'questions'], array_keys($input));
        $this->assertSame(['self_pr', 'gakuchika', 'strength', 'weakness', 'extra_activity', 'club_circle', 'hobby_skill'], array_keys($input['profile']));
        $this->assertSame('', $input['profile']['extra_activity']);
        $this->assertSame(['instruction', 'question_id', 'type', 'question_text', 'max_chars', 'min_chars', 'tone'], array_keys($input['questions'][0]));
        $this->assertSame(400, $input['questions'][0]['max_chars']);
        $this->assertSame(320, $input['questions'][0]['min_chars']);
        $this->assertSame('志望動機：研究結果がある場合は事業概要・強みと接続。ない場合は企業名・業界・募集要項の範囲のみ。', $input['questions'][0]['instruction']);
        $this->assertSame('passionate', $input['questions'][0]['tone']);

        Http::assertSent(function (Request $request): bool {
            $config = $request['generationConfig'];

            return str_contains($request['systemInstruction']['parts'][0]['text'], 'エントリーシート作成支援AI')
                && $config['temperature'] === 0.6
                && $config['maxOutputTokens'] === 8192
                && ! isset($config['thinkingConfig'])
                && $config['responseMimeType'] === 'application/json';
        });
    }

    public function test_without_research_sends_empty_overview_and_strengths(): void
    {
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        // 3.3.6・UT-P03-05・11：キーは省略しない。募集要項はマスキングして送る
        $company = $this->sentInput()['company'];
        $this->assertSame('', $company['business_overview']);
        $this->assertSame([], $company['strengths']);
        $this->assertSame('【募集要項】生産設備の設計。問い合わせ [電話番号] まで。', $company['job_info_masked']);
    }

    public function test_with_recent_research_sends_overview_and_strengths(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update([
            'research_business_overview' => '精密部品の設計・製造を行う企業。',
            'research_strengths' => "・精密加工の技術\n・海外の取引先が多い",
            'research_generated_at' => now()->subDays(10),
        ]);
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        $company = $this->sentInput()['company'];
        $this->assertSame('精密部品の設計・製造を行う企業。', $company['business_overview']);
        $this->assertSame(['精密加工の技術', '海外の取引先が多い'], $company['strengths']);
    }

    public function test_research_older_than_30_days_is_not_used(): void
    {
        DB::table('companies')->where('id', $this->companyId)->update([
            'research_business_overview' => '古い事業概要。',
            'research_strengths' => '・古い強み',
            'research_generated_at' => now()->subDays(31),
        ]);
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        $company = $this->sentInput()['company'];
        $this->assertSame('', $company['business_overview']);
        $this->assertSame([], $company['strengths']);
    }

    public function test_personal_information_is_masked_and_links_are_not_sent(): void
    {
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        // UT-M-01・04
        Http::assertSent(function (Request $request): bool {
            $body = $request->body();

            return ! str_contains($body, '090-1111-2222')
                && ! str_contains($body, '架空大学')
                && ! str_contains($body, 'github.example.invalid')
                && ! str_contains($body, '基本情報技術者');
        });
        $this->assertSame('[学校名]で培った粘り強さが強みです。連絡先 [電話番号]。', $this->sentInput()['profile']['self_pr']);
    }

    public function test_free_entries_are_sent_only_with_free_question(): void
    {
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);
        $this->runJob();

        // UT-P03-06
        $this->assertArrayNotHasKey('free_entries', $this->sentInput());
    }

    public function test_free_entries_are_sent_with_free_question(): void
    {
        $this->addQuestion('free', '自由', '研究内容を教えてください。', 300, 4);
        $data = $this->answers();
        $data['answers'][] = ['question_id' => $this->questionIds['free'], 'answer' => '制御工学の研究をしています。', 'count' => 14, 'status' => 'draft'];
        Http::fake([self::GEMINI_URL => $this->gemini($data)]);

        $this->runJob();

        // UT-P03-07
        $this->assertSame([['title' => '研究活動について', 'body' => '制御工学の研究をしている。']], $this->sentInput()['free_entries']);
        $this->assertSame('制御工学の研究をしています。', $this->draft('free'));
    }

    public function test_draft_over_max_chars_is_saved(): void
    {
        DB::table('es_answers')->where('id', $this->questionIds['self_pr'])->update(['max_chars' => 5]);
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        // UT-P03-04・R-P03-03
        $this->assertSame('私の強みは粘り強さです。', $this->draft('self_pr'));
    }

    public function test_insufficient_information_is_saved_as_is(): void
    {
        $data = $this->answers();
        $data['answers'][0] = ['question_id' => $this->questionIds['motivation'], 'answer' => '', 'count' => 0, 'status' => 'insufficient_information'];
        $data['warnings'] = ['志望動機の材料が足りません'];
        Http::fake([self::GEMINI_URL => $this->gemini($data)]);

        $this->runJob();

        // R-P03-05
        $this->assertSame('', $this->draft('motivation'));
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_es_group_id_mismatch_is_overwritten(): void
    {
        $data = $this->answers();
        $data['es_group_id'] = 'other-id';
        Http::fake([self::GEMINI_URL => $this->gemini($data)]);

        $this->runJob();

        // UT-P03-10：不一致は入力の値で続ける
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_unknown_question_id_rejects_whole_group_then_switches_to_workers_ai(): void
    {
        $bad = $this->answers();
        $bad['answers'][1]['question_id'] = 'unknown-id';
        Http::fake([
            self::GEMINI_URL => Http::sequence()->push($this->gemini($bad)->wait()->getBody()->getContents())->push($this->gemini($bad)->wait()->getBody()->getContents()),
            self::WORKERS_URL => $this->workers($this->answers()),
        ]);

        $this->runJob();

        // UT-P03-03：修復1回 → Workers AI に1回切り替える
        Http::assertSentCount(3);
        $this->assertSame('私の強みは粘り強さです。', $this->draft('self_pr'));
        $usage = DB::table('ai_usage_logs')->where('id', $this->usageLogId)->first();
        $this->assertSame('@cf/test/workers-model', $usage->model_name);
        $this->assertSame(280, (int) $usage->input_tokens);

        // 修復の依頼には、検証のエラーを添える
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'generativelanguage')
            && str_contains((string) $request['contents'][0]['parts'][0]['text'], 'question_id: is not in the input questions'));

        // Workers AI にはシステム指示と JSON Schema を分けて送る
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'cloudflare')
            && $request['messages'][0]['role'] === 'system'
            && str_contains($request['messages'][0]['content'], 'エントリーシート作成支援AI')
            && $request['messages'][1]['role'] === 'user'
            && $request['response_format']['type'] === 'json_schema'
            && $request['max_tokens'] === 8192);
    }

    public function test_invalid_on_both_providers_fails_without_saving(): void
    {
        $bad = $this->answers();
        array_pop($bad['answers']);
        Http::fake([
            self::GEMINI_URL => $this->gemini($bad),
            self::WORKERS_URL => $this->workers($bad),
        ]);

        $this->runJob();

        // R-P03-01・04：一部の設問だけを上書きしない
        $this->assertSame('失敗', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertSame('前の初案', $this->draft('motivation'));
        $this->assertSame('前の初案', $this->draft('qualification'));
        $this->assertStringContainsString('workers_ai_invalid_response', $this->errorMessages());
    }

    public function test_failure_log_includes_validation_details_after_reason_code(): void
    {
        $bad = $this->answers();
        $bad['answers'][1]['question_id'] = 'unknown-id';
        Http::fake([
            self::GEMINI_URL => $this->gemini($bad),
            self::WORKERS_URL => $this->workers($bad),
        ]);

        $this->runJob();

        // 理由コードだけでは切り分けられない失敗に備え、検証エラーの詳細（パスと理由）も error_logs に残す
        $this->assertSame('失敗', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertStringContainsString('workers_ai_invalid_response: ', $this->errorMessages());
        $this->assertStringContainsString('question_id: is not in the input questions', $this->errorMessages());
    }

    public function test_truncated_output_is_repaired_then_switched(): void
    {
        Http::fake([
            self::GEMINI_URL => $this->gemini($this->answers(), 'MAX_TOKENS'),
            self::WORKERS_URL => $this->workers($this->answers()),
        ]);

        $this->runJob();

        // UT-P03-09：修復1回 → Workers AI へ1回切り替え
        Http::assertSentCount(3);
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_short_answers_are_expanded_once_with_actual_numbers(): void
    {
        $long = $this->answers();
        $long['answers'][0]['answer'] = str_repeat('精密部品の設計に携わりたいと考えています。', 16);
        $long['answers'][1]['answer'] = str_repeat('私の強みは粘り強さです。', 27);
        Http::fake([
            self::GEMINI_URL => Http::sequence()
                ->push($this->gemini($this->answers())->wait()->getBody()->getContents())
                ->push($this->gemini($long)->wait()->getBody()->getContents()),
        ]);

        $this->runJob();

        // 検証は通っても最低字数（400字の80%＝320字）に満たない回答は、修復で1回だけ膨らませる
        Http::assertSentCount(2);
        $this->assertSame($long['answers'][0]['answer'], $this->draft('motivation'));
        $this->assertSame($long['answers'][1]['answer'], $this->draft('self_pr'));
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));

        // 膨らましの依頼には、設問ごとの実数（今の字数・最低字数・目安）を渡す
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'generativelanguage')
            && str_contains((string) $request['contents'][0]['parts'][0]['text'], '前回の出力の不足')
            && str_contains((string) $request['contents'][0]['parts'][0]['text'], '今の字数：21字／最低字数：320字／目安：360〜400字')
            && str_contains((string) $request['contents'][0]['parts'][0]['text'], '今の字数：12字／最低字数：320字／目安：360〜400字'));
    }

    public function test_expansion_is_done_at_most_once_and_result_is_accepted_as_is(): void
    {
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        // 膨らましは1回まで。修復の後も届かなければ、そのまま受け入れる（Workers AI へは切り替えない）
        Http::assertSentCount(2);
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertSame('精密部品の設計に携わりたいと考えています。', $this->draft('motivation'));
        $this->assertSame('私の強みは粘り強さです。', $this->draft('self_pr'));
    }

    public function test_failed_expansion_falls_back_to_the_first_result(): void
    {
        $bad = $this->answers();
        $bad['answers'][1]['question_id'] = 'unknown-id';
        Http::fake([
            self::GEMINI_URL => Http::sequence()
                ->push($this->gemini($this->answers())->wait()->getBody()->getContents())
                ->push($this->gemini($bad)->wait()->getBody()->getContents()),
        ]);

        $this->runJob();

        // 膨らましの応答が検証を通らなくても、最初の検証済みの結果を受け入れて完了する
        Http::assertSentCount(2);
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertSame('精密部品の設計に携わりたいと考えています。', $this->draft('motivation'));
    }

    public function test_insufficient_information_does_not_trigger_expansion(): void
    {
        $data = $this->answers();
        $data['answers'][0] = ['question_id' => $this->questionIds['motivation'], 'answer' => '', 'count' => 0, 'status' => 'insufficient_information'];
        $data['answers'][1]['answer'] = str_repeat('私の強みは粘り強さです。', 27);
        $data['warnings'] = ['志望動機の材料が足りません'];
        Http::fake([self::GEMINI_URL => $this->gemini($data)]);

        $this->runJob();

        // 材料不足の設問は膨らましの対象にしない。ほかの回答が届いていれば送信は1回で、材料不足はそのまま保存する
        Http::assertSentCount(1);
        $this->assertSame('', $this->draft('motivation'));
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_workers_ai_truncated_output_fails(): void
    {
        Http::fake([
            self::GEMINI_URL => Http::response([], 503),
            self::WORKERS_URL => $this->workers($this->answers(), 'length'),
        ]);

        $this->runJob();

        $this->assertSame('失敗', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertStringContainsString('output_truncated', $this->errorMessages());
    }

    public function test_gemini_quota_switches_to_workers_ai_without_retry(): void
    {
        Http::fake([
            self::GEMINI_URL => Http::response([], 429),
            self::WORKERS_URL => $this->workers($this->answers()),
        ]);

        $this->runJob();

        Http::assertSentCount(2);
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_gemini_transient_failure_is_retried_once_then_switched(): void
    {
        Http::fake([
            self::GEMINI_URL => Http::response([], 503),
            self::WORKERS_URL => $this->workers($this->answers()),
        ]);

        $this->runJob();

        Http::assertSentCount(3);
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_gemini_unavailable_goes_to_workers_ai(): void
    {
        config(['ai.gemini.paid_project_verified' => false]);
        Http::fake([self::WORKERS_URL => $this->workers($this->answers())]);

        $this->runJob();

        Http::assertSentCount(1);
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_gemini_forbidden_fails_closed_without_switching(): void
    {
        Http::fake([self::GEMINI_URL => Http::response([], 403)]);

        $this->runJob();

        Http::assertSentCount(1);
        $this->assertSame('失敗', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertStringContainsString('gemini_configuration_error', $this->errorMessages());
        $this->assertSame('前の初案', $this->draft('motivation'));
    }

    public function test_workers_ai_daily_limit_fails_and_sets_suspension(): void
    {
        Http::fake([
            self::GEMINI_URL => Http::response([], 429),
            self::WORKERS_URL => Http::response([], 429),
        ]);

        $this->runJob();

        $this->assertSame('失敗', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertStringContainsString('sub_ai_daily_limit_exceeded', $this->errorMessages());
        $this->assertTrue(AiGenerationSuspension::isSuspended());
        $this->assertSame('前の初案', $this->draft('self_pr'));

        // 印は次の日本時間 9:00 まで
        $this->travelTo(now('Asia/Tokyo')->addDay()->setTime(8, 59));
        $this->assertTrue(AiGenerationSuspension::isSuspended());
        $this->travelTo(now('Asia/Tokyo')->setTime(9, 0));
        $this->assertFalse(AiGenerationSuspension::isSuspended());
    }

    public function test_tagged_or_personal_answers_are_discarded(): void
    {
        $data = $this->answers();
        $data['answers'][0]['answer'] = '[学校名]はおそらく東京の大学です。';
        $data['answers'][1]['answer'] = '連絡は sample@example.invalid まで。';
        Http::fake([self::GEMINI_URL => $this->gemini($data)]);

        $this->runJob();

        // R-P03-07・08・11：その回答だけを捨て、ジョブは完了のまま
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertNull($this->draft('motivation'));
        $this->assertNull($this->draft('self_pr'));
        $this->assertNotNull($this->draft('qualification'));
        $this->assertStringContainsString('es_answers_excluded: /answers/0: discarded (replacement tag); /answers/1: discarded (personal information)', $this->errorMessages());
    }

    public function test_no_qualifications_leaves_transcription_empty(): void
    {
        DB::table('user_profiles')->where('user_id', $this->userId)->update(['has_qualifications' => false, 'qualifications' => json_encode([])]);
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        $this->assertNull($this->draft('qualification'));
    }

    public function test_only_qualification_questions_does_not_call_ai(): void
    {
        DB::table('es_answers')->where('item_type', '!=', '資格')->delete();
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertSame("基本情報技術者（2025年6月取得）\nTOEIC 800点（2026年1月取得）", $this->draft('qualification'));
    }

    public function test_waits_for_research_in_progress(): void
    {
        DB::table('ai_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => '企業研究',
            'company_id' => $this->companyId,
            'status' => '生成中',
            'created_at' => now()->subSeconds(10),
        ]);
        Http::fake();

        $job = (new GenerateEsDraftJob($this->aiJobId, $this->entrySheetId, $this->userId, $this->usageLogId))->withFakeQueueInteractions();
        $this->app->call([$job, 'handle']);

        // 4.10 2.5.1：progress_step を 2 にして3秒後に並び直す。「未処理」のまま
        $job->assertReleased(3);
        Http::assertNothingSent();
        $row = DB::table('ai_jobs')->where('id', $this->aiJobId)->first();
        $this->assertSame('未処理', $row->status);
        $this->assertSame(2, (int) $row->progress_step);
    }

    public function test_stops_waiting_for_research_after_35_seconds(): void
    {
        DB::table('ai_jobs')->insert([
            'id' => (string) Str::uuid(),
            'job_type' => '企業研究',
            'company_id' => $this->companyId,
            'status' => '生成中',
            'created_at' => now()->subSeconds(36),
        ]);
        Http::fake([self::GEMINI_URL => $this->gemini($this->answers())]);

        $this->runJob();

        // 待たずに研究結果なしで生成する
        $this->assertSame('', $this->sentInput()['company']['business_overview']);
        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
    }

    public function test_deleted_entry_sheet_ends_without_failure(): void
    {
        DB::table('entry_sheets')->delete();
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('error_logs')->count());
    }

    public function test_job_already_started_is_not_processed_again(): void
    {
        DB::table('ai_jobs')->where('id', $this->aiJobId)->update(['status' => '生成中']);
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
    }

    public function test_ids_with_digit_runs_are_not_treated_as_personal_information(): void
    {
        // UUID の数字の並びが電話番号・郵便番号の形に当たっても、送信を止めない
        DB::table('es_answers')->delete();
        DB::table('entry_sheets')->update(['id' => '00000000-0312-3456-7890-012345678901']);
        DB::table('ai_jobs')->update(['entry_sheet_id' => '00000000-0312-3456-7890-012345678901']);
        $this->entrySheetId = '00000000-0312-3456-7890-012345678901';
        $this->addQuestion('motivation', '志望動機', '当社を志望する理由を教えてください。', 400, 1);
        DB::table('es_answers')->update(['id' => '090-1234-5678-0000-123-4567']);
        $this->questionIds['motivation'] = '090-1234-5678-0000-123-4567';
        $data = $this->answers();
        $data['answers'] = [$data['answers'][0]];
        Http::fake([self::GEMINI_URL => $this->gemini($data)]);

        $this->runJob();

        $this->assertSame('完了', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertSame('精密部品の設計に携わりたいと考えています。', $this->draft('motivation'));
    }

    public function test_login_secret_in_input_blocks_sending(): void
    {
        DB::table('company_login_infos')->insert([
            'company_id' => $this->companyId,
            'login_url' => 'https://recruit.example.invalid/login',
        ]);
        DB::table('user_profiles')->where('user_id', $this->userId)->update(['gakuchika' => '採用サイト https://recruit.example.invalid/login を見た。']);
        Http::fake();

        $this->runJob();

        // UT-M-03・2.4.4 の C-02：送らない
        Http::assertNothingSent();
        $this->assertSame('失敗', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertStringContainsString('pii_leak_blocked', $this->errorMessages());
    }

    public function test_server_ids_are_excluded_only_from_their_own_fields(): void
    {
        // 検査から除くのはサーバーが振った ID の欄だけ。利用者の入力は、ID と同じ文字列を含んでいても書き換えずに検査する
        $id = 'abcdef12-3abc-4def-8abc-def123abcdef';
        DB::table('es_answers')->delete();
        $this->addQuestion('motivation', '志望動機', '当社を志望する理由を教えてください。', 400, 1);
        DB::table('es_answers')->update(['id' => $id]);
        $this->questionIds['motivation'] = $id;
        DB::table('company_login_infos')->insert([
            'company_id' => $this->companyId,
            'login_url' => "https://recruit.example.invalid/{$id}",
        ]);
        DB::table('user_profiles')->where('user_id', $this->userId)->update(['gakuchika' => "採用サイト https://recruit.example.invalid/{$id} を見た。"]);
        Http::fake();

        $this->runJob();

        Http::assertNothingSent();
        $this->assertSame('失敗', DB::table('ai_jobs')->where('id', $this->aiJobId)->value('status'));
        $this->assertStringContainsString('pii_leak_blocked', $this->errorMessages());
    }
}
