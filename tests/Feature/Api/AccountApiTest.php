<?php

namespace Tests\Feature\Api;

use App\Support\Supabase\AdminClient;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-38 退会（詳細設計書 v6 付録A）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier と AdminClient をモックして再現する。
 * セッションの追加確認の対象なので sessionExists もモックする。
 */
class AccountApiTest extends TestCase
{
    private string $userId;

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
            $table->uuid('company_id')->nullable();
            $table->string('job_type');
            $table->string('status')->default('未処理');
            $table->timestamps();
        });
        Schema::create('deleted_accounts', function (Blueprint $table) {
            $table->string('user_id_hash')->primary();
            $table->timestamp('deleted_at');
        });
        Schema::create('error_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamp('occurred_at');
            $table->string('error_type');
            $table->string('location')->nullable();
            $table->text('message');
            $table->text('stack_trace')->nullable();
        });

        $this->userId = (string) Str::uuid();
        $this->demoUserId = (string) Str::uuid();

        DB::table('users')->insert([
            ['id' => $this->userId, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->demoUserId, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $verifier = Mockery::mock(JwtVerifier::class);
        $verifier->shouldReceive('verify')->andReturnUsing(
            fn (string $token) => (object) ['sub' => $token]
        );
        $verifier->shouldReceive('sessionExists')->andReturn(true);
        $this->app->instance(JwtVerifier::class, $verifier);
    }

    private function headers(string $userId): array
    {
        return ['Authorization' => 'Bearer '.$userId];
    }

    private function mockAdmin(bool $result): void
    {
        $admin = Mockery::mock(AdminClient::class);
        $admin->shouldReceive('deleteUser')->with($this->userId)->andReturn($result);
        $this->app->instance(AdminClient::class, $admin);
    }

    public function test_destroy_records_hash_deletes_jobs_and_user(): void
    {
        $companyId = (string) Str::uuid();
        DB::table('companies')->insert([
            'id' => $companyId,
            'user_id' => $this->userId,
            'company_name' => '株式会社テスト',
            'normalized_company_name' => '株式会社テスト',
            'industry' => 'IT・ソフトウェア・通信',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ai_jobs')->insert([
            'id' => (string) Str::uuid(),
            'company_id' => $companyId,
            'job_type' => '企業研究',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->mockAdmin(true);

        $this->deleteJson('/api/v1/account', [], $this->headers($this->userId))->assertStatus(204);

        $this->assertDatabaseHas('deleted_accounts', [
            'user_id_hash' => hash('sha256', $this->userId),
        ]);
        $this->assertDatabaseCount('ai_jobs', 0);
    }

    public function test_destroy_admin_failure_is_500_and_rolls_back_record(): void
    {
        $this->mockAdmin(false);

        $this->deleteJson('/api/v1/account', [], $this->headers($this->userId))->assertStatus(500);

        $this->assertDatabaseCount('deleted_accounts', 0);
    }

    public function test_destroy_demo_user_is_403(): void
    {
        $this->deleteJson('/api/v1/account', [], $this->headers($this->demoUserId))->assertStatus(403);
    }

    public function test_requires_authentication(): void
    {
        $this->deleteJson('/api/v1/account')->assertStatus(401);
    }
}
