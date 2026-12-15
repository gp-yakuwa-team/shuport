<?php

namespace Tests\Feature\Api;

use App\Jobs\GenerateEsDraftJob;
use App\Jobs\ResearchCompanyJob;
use App\Models\AiJob;
use App\Models\EntrySheet;
use App\Models\EsAnswer;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

/**
 * ES の作成・生成（API-08・13）とジョブ進捗（API-11）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックする。
 */
class EntrySheetsApiTest extends TestCase
{
    private string $userId;

    private string $otherUserId;

    private string $companyId;

    private string $otherCompanyId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('line_user_id')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('company_name');
            $table->string('normalized_company_name');
            $table->string('industry');
            $table->text('job_info_text')->nullable();
            $table->string('selection_status')->default('検討中');
            $table->timestamp('research_generated_at')->nullable();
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
            $table->string('status')->default('未処理');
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

        $this->userId = (string) Str::uuid();
        $this->otherUserId = (string) Str::uuid();
        $this->companyId = (string) Str::uuid();
        $this->otherCompanyId = (string) Str::uuid();

        foreach ([$this->userId, $this->otherUserId] as $id) {
            DB::table('users')->insert([
                'id' => $id, 'is_demo' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('companies')->insert([
            [
                'id' => $this->companyId, 'user_id' => $this->userId,
                'company_name' => '株式会社テスト', 'normalized_company_name' => '株式会社テスト',
                'industry' => 'IT・ソフトウェア・通信', 'selection_status' => '検討中',
                'research_generated_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'id' => $this->otherCompanyId, 'user_id' => $this->otherUserId,
                'company_name' => '株式会社タニン', 'normalized_company_name' => '株式会社タニン',
                'industry' => '商社', 'selection_status' => '検討中',
                'research_generated_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $verifier = Mockery::mock(JwtVerifier::class);
        $verifier->shouldReceive('verify')->andReturnUsing(
            fn (string $token) => (object) ['sub' => $token]
        );
        $this->app->instance(JwtVerifier::class, $verifier);

        config([
            'ai.gemini.api_key' => 'test-key',
            'ai.gemini.paid_project_verified' => true,
        ]);

        Queue::fake();
    }

    private function headers(string $userId): array
    {
        return ['Authorization' => 'Bearer '.$userId];
    }

    private function payload(string $companyId): array
    {
        return [
            'company_id' => $companyId,
            'title' => '本選考用ES',
            'questions' => [
                ['order' => 1, 'type' => 'motivation', 'question_text' => '当社を志望する理由を教えてください。', 'max_chars' => 400],
                ['order' => 2, 'type' => 'self_pr', 'question_text' => '自己PRをご記入ください。', 'max_chars' => 400],
            ],
        ];
    }

    public function test_store_creates_es_answers_and_starts_generation_and_research(): void
    {
        $response = $this->postJson('/api/v1/entry-sheets', $this->payload($this->companyId), $this->headers($this->userId));

        $response->assertStatus(202);
        $response->assertJsonPath('data.status', 'processing');
        $this->assertNotNull($response->json('data.generation_job_id'));
        // 企業研究の結果がない企業なので、企業研究も連動して開始する
        $this->assertNotNull($response->json('data.research_job_id'));

        $this->assertDatabaseHas('entry_sheets', ['title' => '本選考用ES']);
        $this->assertDatabaseHas('es_answers', ['item_type' => '志望動機', 'max_chars' => 400]);
        $this->assertDatabaseHas('es_answers', ['item_type' => '自己PR']);
        $this->assertDatabaseHas('ai_jobs', ['job_type' => 'ES生成', 'status' => '未処理']);
        $this->assertDatabaseHas('ai_jobs', ['job_type' => '企業研究', 'status' => '未処理']);
        // ES生成の ai_jobs 行は company_id を持たない（DB定義書 v7 の行形状チェック。
        // テスト用 DB には制約が無いため、ここで明示的に確認する）
        $generationJob = AiJob::query()->where('job_type', 'ES生成')->first();
        $this->assertNotNull($generationJob);
        $this->assertNull($generationJob->company_id);
        $this->assertSame($response->json('data.entry_sheet_id'), $generationJob->entry_sheet_id);
        $this->assertDatabaseHas('ai_usage_logs', ['purpose' => 'ES生成']);

        // 企業研究のジョブには ai_job_id・company_id・user_id・usage_log_id を渡す（4.10 BG-01 の入力）
        $usageLogId = DB::table('ai_usage_logs')->where('purpose', '企業研究')->value('id');
        Queue::assertPushed(ResearchCompanyJob::class, fn (ResearchCompanyJob $job): bool => $job->companyId === $this->companyId
            && $job->aiJobId === $response->json('data.research_job_id')
            && $job->userId === $this->userId
            && $job->usageLogId === $usageLogId);

        // ES生成のジョブには ai_job_id・entry_sheet_id・user_id・usage_log_id・tone を渡す（4.10 BG-03 の入力。API-08 は formal）
        $generationUsageLogId = DB::table('ai_usage_logs')->where('purpose', 'ES生成')->value('id');
        Queue::assertPushed(GenerateEsDraftJob::class, fn (GenerateEsDraftJob $job): bool => $job->aiJobId === $response->json('data.generation_job_id')
            && $job->entrySheetId === $response->json('data.entry_sheet_id')
            && $job->userId === $this->userId
            && $job->usageLogId === $generationUsageLogId
            && $job->tone === 'formal');
    }

    public function test_store_for_other_users_company_is_404(): void
    {
        $response = $this->postJson('/api/v1/entry-sheets', $this->payload($this->otherCompanyId), $this->headers($this->userId));

        $response->assertStatus(404);
    }

    public function test_store_rejects_invalid_questions(): void
    {
        $bad = $this->payload($this->companyId);
        $bad['questions'][0]['max_chars'] = 2001;

        $this->postJson('/api/v1/entry-sheets', $bad, $this->headers($this->userId))->assertStatus(422);

        $dup = $this->payload($this->companyId);
        $dup['questions'][1]['order'] = 1;

        $this->postJson('/api/v1/entry-sheets', $dup, $this->headers($this->userId))->assertStatus(422);
    }

    public function test_api_25_replaces_questions_and_returns_api_24_shape(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '旧タイトル']);
        $keptAnswer = EsAnswer::create([
            'entry_sheet_id' => $entrySheet->id,
            'item_type' => '自己PR',
            'question' => '旧設問',
            'answer' => '旧回答',
            'max_chars' => 100,
            'sort_order' => 1,
            'ai_draft' => '旧初案',
        ]);
        $removedAnswer = EsAnswer::create([
            'entry_sheet_id' => $entrySheet->id,
            'item_type' => 'ガクチカ',
            'question' => '削除する設問',
            'max_chars' => 200,
            'sort_order' => 2,
        ]);

        $response = $this->putJson("/api/v1/entry-sheets/{$entrySheet->id}", [
            'title' => '更新後タイトル',
            'questions' => [
                [
                    'id' => $keptAnswer->id,
                    'type' => 'self_pr',
                    'question_text' => '更新後の設問',
                    'answer' => '😀😀',
                    'ai_draft' => null,
                    'max_chars' => 2,
                    'order' => 2,
                ],
                [
                    'id' => null,
                    'type' => 'motivation',
                    'question_text' => '志望動機',
                    'answer' => null,
                    'ai_draft' => '採用した初案',
                    'max_chars' => 400,
                    'order' => 1,
                ],
            ],
        ], $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.id', $entrySheet->id);
        $response->assertJsonPath('data.company_id', $this->companyId);
        $response->assertJsonPath('data.company_name', '株式会社テスト');
        $response->assertJsonPath('data.industry', 'IT・ソフトウェア・通信');
        $response->assertJsonPath('data.title', '更新後タイトル');
        $response->assertJsonPath('data.questions.0.type', 'motivation');
        $response->assertJsonPath('data.questions.0.question_text', '志望動機');
        $response->assertJsonPath('data.questions.1.id', $keptAnswer->id);
        $response->assertJsonPath('data.questions.1.type', 'self_pr');
        $response->assertJsonPath('data.questions.1.answer', '😀😀');
        $response->assertJsonPath('data.questions.1.ai_draft', null);

        $this->assertDatabaseHas('es_answers', [
            'id' => $keptAnswer->id,
            'entry_sheet_id' => $entrySheet->id,
            'question' => '更新後の設問',
            'sort_order' => 2,
        ]);
        $this->assertDatabaseMissing('es_answers', ['id' => $removedAnswer->id]);
        $this->assertSame(2, EsAnswer::query()->where('entry_sheet_id', $entrySheet->id)->count());
    }

    public function test_api_25_rejects_invalid_question_data(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '編集対象']);
        $question = [
            'id' => null,
            'type' => 'self_pr',
            'question_text' => '自己PR',
            'answer' => null,
            'ai_draft' => null,
            'max_chars' => 100,
            'order' => 1,
        ];
        $url = "/api/v1/entry-sheets/{$entrySheet->id}";
        $headers = $this->headers($this->userId);

        $tooMany = array_fill(0, 31, $question);
        foreach ($tooMany as $index => &$item) {
            $item['order'] = $index + 1;
        }
        unset($item);
        $this->putJson($url, ['title' => '編集対象', 'questions' => $tooMany], $headers)->assertStatus(422);

        foreach ([0, 2001] as $maxChars) {
            $invalid = $question;
            $invalid['max_chars'] = $maxChars;
            $this->putJson($url, ['title' => '編集対象', 'questions' => [$invalid]], $headers)->assertStatus(422);
        }

        $tooLong = $question;
        $tooLong['max_chars'] = 2;
        $tooLong['answer'] = '😀😀😀';
        $this->putJson($url, ['title' => '編集対象', 'questions' => [$tooLong]], $headers)->assertStatus(422);

        $duplicateQuestion = $question;
        $duplicateQuestion['type'] = 'gakuchika';
        $duplicateOrder = [$question, $duplicateQuestion];
        $this->putJson($url, ['title' => '編集対象', 'questions' => $duplicateOrder], $headers)->assertStatus(422);

        $existingAnswer = EsAnswer::create([
            'entry_sheet_id' => $entrySheet->id,
            'item_type' => '自己PR',
            'question' => '既存設問',
            'max_chars' => 100,
            'sort_order' => 1,
        ]);
        $duplicateId = $question;
        $duplicateId['id'] = $existingAnswer->id;
        $duplicateIds = [$duplicateId, $duplicateId];
        $duplicateIds[1]['type'] = 'gakuchika';
        $duplicateIds[1]['order'] = 2;
        $this->putJson($url, ['title' => '編集対象', 'questions' => $duplicateIds], $headers)->assertStatus(422);

        $unknownId = $question;
        $unknownId['id'] = (string) Str::uuid();
        $this->putJson($url, ['title' => '編集対象', 'questions' => [$unknownId]], $headers)->assertStatus(422);
    }

    public function test_api_25_for_other_users_entry_sheet_is_404(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->otherCompanyId, 'title' => '他人のES']);

        $response = $this->putJson("/api/v1/entry-sheets/{$entrySheet->id}", [
            'title' => '更新不可',
            'questions' => [[
                'id' => null,
                'type' => 'self_pr',
                'question_text' => '自己PR',
                'answer' => null,
                'ai_draft' => null,
                'max_chars' => 100,
                'order' => 1,
            ]],
        ], $this->headers($this->userId));

        $response->assertStatus(404);
    }

    public function test_generate_starts_and_conflicts_while_in_flight(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $first = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId));
        $first->assertStatus(202);
        $first->assertJsonPath('data.status', 'processing');

        // 本番（セッション TZ = JST）では DB 既定の now() が JST で入る。SQLite は UTC のためそろえる
        DB::table('ai_jobs')->update(['created_at' => now()]);

        $second = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId));
        $second->assertStatus(409);
    }

    public function test_generate_releases_entry_sheet_lock(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId))->assertStatus(202);

        // 4.10 2.4 の es:gen:{entry_sheet_id} のロックは、応答の後に残さない
        $lock = Cache::lock('es:gen:'.$entrySheet->id, 10);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_generate_while_entry_sheet_lock_is_held_returns_409(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        // 別のリクエストが同じ ES のロックを持っている状態（待ち時間の10秒より長く持たせる）
        $held = Cache::lock('es:gen:'.$entrySheet->id, 60);
        $this->assertTrue($held->get());

        $response = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId));
        $held->release();

        // ジョブを入れず、回数も数えない（4.10 2.4）
        $response->assertStatus(409);
        $response->assertJsonPath('detail', '同じESの生成ジョブが処理中です');
        $this->assertSame(0, AiJob::count());
        $this->assertSame(0, DB::table('ai_usage_logs')->count());
        Queue::assertNothingPushed();
    }

    /**
     * 処理中の企業研究の行を作る（未処理・今の時刻）。
     */
    private function insertResearchJob(string $status = '未処理'): string
    {
        $id = (string) Str::uuid();
        DB::table('ai_jobs')->insert([
            'id' => $id, 'job_type' => '企業研究', 'company_id' => $this->companyId,
            'status' => $status, 'created_at' => now(),
        ]);

        return $id;
    }

    private function generateFor(EntrySheet $entrySheet): TestResponse
    {
        $response = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId));
        // 研究の状態にかかわらず、ES生成は受け付ける
        $response->assertStatus(202);
        $this->assertNotNull($response->json('data.generation_job_id'));

        return $response;
    }

    private function researchUsageCount(): int
    {
        return DB::table('ai_usage_logs')->where('purpose', '企業研究')->count();
    }

    public function test_store_while_research_in_flight_reuses_it(): void
    {
        // UT-BG-09：API-07 の直後で研究が未処理のときに API-08 を呼ぶ → パターン C
        $researchJobId = $this->insertResearchJob();

        $response = $this->postJson('/api/v1/entry-sheets', $this->payload($this->companyId), $this->headers($this->userId));

        $response->assertStatus(202);
        $response->assertJsonPath('data.research_job_id', $researchJobId);
        $this->assertSame(1, AiJob::query()->where('job_type', '企業研究')->count());
        $this->assertSame(0, $this->researchUsageCount());
        Queue::assertNotPushed(ResearchCompanyJob::class);
        Queue::assertPushed(GenerateEsDraftJob::class);
    }

    public function test_generate_while_research_in_flight_reuses_it_even_if_main_ai_unavailable(): void
    {
        // ① 処理中の研究が、③ メインAIが使えないより先（SV 回答 2026-12-04 の順）
        $researchJobId = $this->insertResearchJob('生成中');
        config(['ai.gemini.api_key' => '']);
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $response = $this->generateFor($entrySheet);

        $response->assertJsonPath('data.research_job_id', $researchJobId);
        $this->assertSame(1, AiJob::query()->where('job_type', '企業研究')->count());
        $this->assertSame(0, $this->researchUsageCount());
    }

    public function test_generate_with_research_within_30_days_does_not_start_research(): void
    {
        // パターン A：始めない・数えない
        DB::table('companies')->where('id', $this->companyId)->update(['research_generated_at' => now()->subDays(29)]);
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $response = $this->generateFor($entrySheet);

        $response->assertJsonPath('data.research_job_id', null);
        $this->assertSame(0, AiJob::query()->where('job_type', '企業研究')->count());
        $this->assertSame(0, $this->researchUsageCount());
        Queue::assertNotPushed(ResearchCompanyJob::class);
    }

    public function test_generate_with_research_older_than_30_days_starts_research(): void
    {
        // パターン B-①：30日を過ぎた研究は取り直す。行を作って数え、BG-01 を BG-03 より先に投入する
        DB::table('companies')->where('id', $this->companyId)->update(['research_generated_at' => now()->subDays(31)]);
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $response = $this->generateFor($entrySheet);

        $researchJobId = $response->json('data.research_job_id');
        $this->assertNotNull($researchJobId);
        $this->assertDatabaseHas('ai_jobs', ['id' => $researchJobId, 'job_type' => '企業研究', 'status' => '未処理']);
        $this->assertSame(1, $this->researchUsageCount());

        Queue::assertPushed(ResearchCompanyJob::class, fn (ResearchCompanyJob $job): bool => $job->aiJobId === $researchJobId);
    }

    public function test_generate_when_main_ai_unavailable_records_failed_research(): void
    {
        // パターン B-②：研究の行を「失敗」で作り、その行の ID を返す。数えない（SV 回答 2026-12-04）
        config(['ai.gemini.api_key' => '']);
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $response = $this->generateFor($entrySheet);

        $researchJobId = $response->json('data.research_job_id');
        $this->assertNotNull($researchJobId);
        $this->assertDatabaseHas('ai_jobs', ['id' => $researchJobId, 'job_type' => '企業研究', 'status' => '失敗']);
        $this->assertNotNull(DB::table('ai_jobs')->where('id', $researchJobId)->value('finished_at'));
        $this->assertSame(0, $this->researchUsageCount());
        Queue::assertNotPushed(ResearchCompanyJob::class);
    }

    public function test_generate_when_main_ai_unavailable_at_research_limit_records_failed_research(): void
    {
        // ③ メインAIが使えないが、④ 企業研究の上限より先
        config(['ai.gemini.api_key' => '']);
        $this->fillResearchLimit();
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $response = $this->generateFor($entrySheet);

        $this->assertDatabaseHas('ai_jobs', ['id' => $response->json('data.research_job_id'), 'status' => '失敗']);
        $this->assertSame(20, $this->researchUsageCount());
    }

    public function test_generate_at_research_limit_does_not_start_research(): void
    {
        // ④ 企業研究の上限：始めない（行も作らない・数えない）。ES生成は研究なしで進める
        $this->fillResearchLimit();
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $response = $this->generateFor($entrySheet);

        $response->assertJsonPath('data.research_job_id', null);
        $this->assertSame(0, AiJob::query()->where('job_type', '企業研究')->count());
        $this->assertSame(20, $this->researchUsageCount());
        Queue::assertNotPushed(ResearchCompanyJob::class);
    }

    public function test_generate_releases_research_lock(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $this->generateFor($entrySheet);

        // 4.10 2.4 の research:{company_id} のロックは、応答の後に残さない
        $lock = Cache::lock('research:'.$this->companyId, 10);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_generate_while_research_lock_is_held_without_research_skips_research(): void
    {
        // ロックが取れず、処理中の研究も無い → 研究なしで ES生成だけ進める（SV 回答 2026-12-04）
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);
        $held = Cache::lock('research:'.$this->companyId, 60);
        $this->assertTrue($held->get());

        $response = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId));
        $held->release();

        $response->assertStatus(202);
        $response->assertJsonPath('data.research_job_id', null);
        $this->assertSame(0, AiJob::query()->where('job_type', '企業研究')->count());
        $this->assertSame(0, $this->researchUsageCount());
        Queue::assertNotPushed(ResearchCompanyJob::class);
        Queue::assertPushed(GenerateEsDraftJob::class);
    }

    public function test_generate_while_research_lock_is_held_with_research_in_flight_reuses_it(): void
    {
        // ロックが取れず、処理中の研究がある → パターン C
        $researchJobId = $this->insertResearchJob();
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);
        $held = Cache::lock('research:'.$this->companyId, 60);
        $this->assertTrue($held->get());

        $response = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId));
        $held->release();

        $response->assertStatus(202);
        $response->assertJsonPath('data.research_job_id', $researchJobId);
        $this->assertSame(1, AiJob::query()->where('job_type', '企業研究')->count());
        $this->assertSame(0, $this->researchUsageCount());
    }

    private function fillResearchLimit(): void
    {
        for ($i = 0; $i < 20; $i++) {
            DB::table('ai_usage_logs')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $this->userId,
                'model_name' => 'test',
                'used_at' => now('UTC'),
                'purpose' => '企業研究',
            ]);
        }
    }

    public function test_generate_passes_inputs_and_tone_to_job(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $response = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", ['tone' => 'confident'], $this->headers($this->userId));
        $response->assertStatus(202);

        // API-13 は tone の指定があればその値を渡す（SV 回答 2026-12-04）
        $usageLogId = DB::table('ai_usage_logs')->where('purpose', 'ES生成')->value('id');
        Queue::assertPushed(GenerateEsDraftJob::class, fn (GenerateEsDraftJob $job): bool => $job->aiJobId === $response->json('data.generation_job_id')
            && $job->entrySheetId === $entrySheet->id
            && $job->userId === $this->userId
            && $job->usageLogId === $usageLogId
            && $job->tone === 'confident');
    }

    public function test_generate_without_tone_passes_formal(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId))->assertStatus(202);

        Queue::assertPushed(GenerateEsDraftJob::class, fn (GenerateEsDraftJob $job): bool => $job->tone === 'formal');
    }

    public function test_generate_at_generation_limit_returns_429(): void
    {
        $entrySheet = EntrySheet::create(['company_id' => $this->companyId, 'title' => '下書きES']);

        for ($i = 0; $i < 20; $i++) {
            DB::table('ai_usage_logs')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $this->userId,
                'model_name' => 'test',
                'used_at' => now(),
                'purpose' => 'ES生成',
            ]);
        }

        $response = $this->postJson("/api/v1/entry-sheets/{$entrySheet->id}/generate", [], $this->headers($this->userId));

        $response->assertStatus(429);
        $response->assertJsonPath('detail', '1時間あたりのAI生成の上限に達しました。時間をおいて再度お試しください');
    }

    public function test_job_show_maps_status_and_type(): void
    {
        $job = AiJob::create([
            'job_type' => 'ES生成',
            'company_id' => $this->companyId,
            'entry_sheet_id' => null,
            'status' => '完了',
            'progress_step' => 4,
        ]);
        DB::table('ai_jobs')->where('id', $job->id)->update(['created_at' => now()]);

        $response = $this->getJson("/api/v1/jobs/{$job->id}", $this->headers($this->userId));

        $response->assertStatus(200);
        $response->assertJsonPath('data.job_type', 'generate_es_draft');
        $response->assertJsonPath('data.status', 'succeeded');
        $response->assertJsonPath('data.progress_step', 4);
    }

    public function test_job_show_for_failed_job_returns_status_only_without_reason(): void
    {
        $job = AiJob::create([
            'job_type' => '企業研究',
            'company_id' => $this->companyId,
            'entry_sheet_id' => null,
            'status' => '失敗',
            'progress_step' => 2,
        ]);
        DB::table('ai_jobs')->where('id', $job->id)->update(['created_at' => now()]);

        $response = $this->getJson("/api/v1/jobs/{$job->id}", $this->headers($this->userId));

        // 決定27：失敗の理由は error_logs に置き、API-11 は status だけを返す
        $response->assertStatus(200);
        $response->assertJsonPath('data.status', 'failed');
        $this->assertSame(
            ['job_id', 'job_type', 'status', 'progress_step', 'company_id', 'entry_sheet_id'],
            array_keys($response->json('data')),
        );
    }

    public function test_job_show_treats_stale_job_as_failed(): void
    {
        $job = AiJob::create([
            'job_type' => '企業研究',
            'company_id' => $this->companyId,
            'status' => '未処理',
        ]);
        DB::table('ai_jobs')->where('id', $job->id)->update(['created_at' => now()->subMinutes(10)]);

        $response = $this->getJson("/api/v1/jobs/{$job->id}", $this->headers($this->userId));

        $response->assertJsonPath('data.status', 'failed');
    }

    public function test_job_show_for_other_users_job_is_404(): void
    {
        $job = AiJob::create([
            'job_type' => '企業研究',
            'company_id' => $this->otherCompanyId,
            'status' => '完了',
        ]);

        $response = $this->getJson("/api/v1/jobs/{$job->id}", $this->headers($this->userId));

        $response->assertStatus(404);
    }
}
