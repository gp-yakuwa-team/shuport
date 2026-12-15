<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

/**
 * API-43 募集要項保存（2026年12月8日 決定B。詳細設計書 付録A への追記待ち）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 */
class CompanyJobInfoApiTest extends TestCase
{
    private string $userId;

    private string $otherUserId;

    private string $demoUserId;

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
            $table->timestamps();
            $table->unique(['user_id', 'normalized_company_name']);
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
        $this->demoUserId = (string) Str::uuid();

        foreach ([$this->userId => false, $this->otherUserId => false, $this->demoUserId => true] as $id => $isDemo) {
            DB::table('users')->insert([
                'id' => $id,
                'is_demo' => $isDemo,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $verifier = Mockery::mock(JwtVerifier::class);
        $verifier->shouldReceive('verify')->andReturnUsing(
            fn (string $token) => (object) ['sub' => $token]
        );
        $this->app->instance(JwtVerifier::class, $verifier);
    }

    private function headers(string $userId): array
    {
        return ['Authorization' => 'Bearer '.$userId];
    }

    private function makeCompany(string $userId, ?string $jobInfo = null): Company
    {
        return Company::create([
            'user_id' => $userId,
            'company_name' => '株式会社テスト',
            'normalized_company_name' => '株式会社テスト',
            'industry' => 'IT・ソフトウェア・通信',
            'job_info_text' => $jobInfo,
            'selection_status' => '検討中',
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function saveJobInfo(string $companyId, array $body, string $userId): TestResponse
    {
        return $this->putJson('/api/v1/companies/'.$companyId.'/job-info', $body, $this->headers($userId));
    }

    private function storedJobInfo(string $companyId): ?string
    {
        return DB::table('companies')->where('id', $companyId)->value('job_info_text');
    }

    public function test_saves_job_info_for_own_company(): void
    {
        $company = $this->makeCompany($this->userId);

        $this->saveJobInfo($company->id, ['job_info_text' => "【募集要項】\n設計職"], $this->userId)
            ->assertOk()
            ->assertExactJson(['data' => ['job_info_text' => "【募集要項】\n設計職"]]);

        $this->assertSame("【募集要項】\n設計職", $this->storedJobInfo($company->id));
    }

    public function test_overwrites_existing_job_info(): void
    {
        $company = $this->makeCompany($this->userId, '前の募集要項');

        $this->saveJobInfo($company->id, ['job_info_text' => '新しい募集要項'], $this->userId)->assertOk();

        $this->assertSame('新しい募集要項', $this->storedJobInfo($company->id));
    }

    public function test_empty_string_deletes_job_info(): void
    {
        $company = $this->makeCompany($this->userId, '前の募集要項');

        $this->saveJobInfo($company->id, ['job_info_text' => ''], $this->userId)
            ->assertOk()
            ->assertExactJson(['data' => ['job_info_text' => null]]);

        $this->assertNull($this->storedJobInfo($company->id));
    }

    public function test_null_deletes_job_info(): void
    {
        $company = $this->makeCompany($this->userId, '前の募集要項');

        $this->saveJobInfo($company->id, ['job_info_text' => null], $this->userId)
            ->assertOk()
            ->assertExactJson(['data' => ['job_info_text' => null]]);

        $this->assertNull($this->storedJobInfo($company->id));
    }

    public function test_accepts_5000_characters(): void
    {
        $company = $this->makeCompany($this->userId);

        $this->saveJobInfo($company->id, ['job_info_text' => str_repeat('あ', 5000)], $this->userId)->assertOk();

        $this->assertSame(str_repeat('あ', 5000), $this->storedJobInfo($company->id));
    }

    public function test_rejects_5001_characters(): void
    {
        $company = $this->makeCompany($this->userId, '前の募集要項');

        $this->saveJobInfo($company->id, ['job_info_text' => str_repeat('あ', 5001)], $this->userId)->assertStatus(422);

        $this->assertSame('前の募集要項', $this->storedJobInfo($company->id));
    }

    public function test_other_users_company_is_404(): void
    {
        $company = $this->makeCompany($this->otherUserId, '他人の募集要項');

        $this->saveJobInfo($company->id, ['job_info_text' => '書き換え'], $this->userId)->assertNotFound();

        $this->assertSame('他人の募集要項', $this->storedJobInfo($company->id));
    }

    public function test_demo_account_can_save(): void
    {
        $company = $this->makeCompany($this->demoUserId);

        $this->saveJobInfo($company->id, ['job_info_text' => '体験用の募集要項'], $this->demoUserId)->assertOk();

        $this->assertSame('体験用の募集要項', $this->storedJobInfo($company->id));
    }

    public function test_does_not_start_research(): void
    {
        Queue::fake();
        $company = $this->makeCompany($this->userId);
        $jobs = DB::table('ai_jobs')->count();
        $logs = DB::table('ai_usage_logs')->count();

        $this->saveJobInfo($company->id, ['job_info_text' => '募集要項'], $this->userId)->assertOk();

        // 決定B-3：保存しても企業研究は始めず、AI の回数にも数えない
        $this->assertSame($jobs, DB::table('ai_jobs')->count());
        $this->assertSame($logs, DB::table('ai_usage_logs')->count());
        Queue::assertNothingPushed();
    }
}
