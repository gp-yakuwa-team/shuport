<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Support\LoginInfoCipher;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-20 選考ステータス変更、API-22 ログイン情報保存、API-23 パスワード表示
 * （詳細設計書 v6 付録A）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 * API-22・23 はセッションの追加確認の対象なので sessionExists もモックする。
 */
class CompanyStatusLoginInfoApiTest extends TestCase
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
        Schema::create('company_login_infos', function (Blueprint $table) {
            $table->uuid('company_id')->primary();
            $table->text('login_url')->nullable();
            $table->text('login_id_encrypted')->nullable();
            $table->text('password_encrypted')->nullable();
        });
        Schema::create('selection_status_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->timestamp('changed_at')->nullable();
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

        config(['shuport.recruit_site_encryption_key' => 'base64:'.base64_encode(Encrypter::generateKey('aes-256-cbc'))]);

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

    private function makeCompany(string $userId, string $status = '検討中'): Company
    {
        return Company::create([
            'user_id' => $userId,
            'company_name' => '株式会社テスト',
            'normalized_company_name' => '株式会社テスト'.$userId,
            'industry' => 'IT・ソフトウェア・通信',
            'selection_status' => $status,
        ]);
    }

    public function test_update_status_changes_and_records_history(): void
    {
        $company = $this->makeCompany($this->userId);

        $response = $this->patchJson('/api/v1/companies/'.$company->id.'/status', [
            'selection_status' => '一次面接',
        ], $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.company_id', $company->id);
        $response->assertJsonPath('data.selection_status', '一次面接');
        $this->assertSame('一次面接', $company->fresh()->selection_status);
        $this->assertDatabaseHas('selection_status_histories', [
            'company_id' => $company->id,
            'from_status' => '検討中',
            'to_status' => '一次面接',
        ]);
    }

    public function test_update_status_same_value_records_no_history(): void
    {
        $company = $this->makeCompany($this->userId, '書類選考中');

        $this->patchJson('/api/v1/companies/'.$company->id.'/status', [
            'selection_status' => '書類選考中',
        ], $this->headers($this->userId))->assertOk();

        $this->assertDatabaseCount('selection_status_histories', 0);
    }

    public function test_update_status_validation_and_ownership(): void
    {
        $company = $this->makeCompany($this->userId);
        $otherCompany = $this->makeCompany($this->otherUserId);

        $this->patchJson('/api/v1/companies/'.$company->id.'/status', [
            'selection_status' => '三次面接',
        ], $this->headers($this->userId))->assertStatus(422);

        $this->patchJson('/api/v1/companies/'.$otherCompany->id.'/status', [
            'selection_status' => '内定',
        ], $this->headers($this->userId))->assertStatus(404);
    }

    public function test_update_login_info_encrypts_and_reveals(): void
    {
        $company = $this->makeCompany($this->userId);

        $response = $this->putJson('/api/v1/companies/'.$company->id.'/login-info', [
            'login_url' => 'https://example.com/login',
            'login_id' => 'student-123',
            'password' => 'secret-pass',
        ], $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.login_url', 'https://example.com/login');
        $response->assertJsonPath('data.login_id', 'student-123');
        $this->assertArrayNotHasKey('password', $response->json('data'));

        $row = DB::table('company_login_infos')->where('company_id', $company->id)->first();
        $this->assertNotSame('student-123', $row->login_id_encrypted);
        $cipher = new LoginInfoCipher;
        $this->assertSame('student-123', $cipher->decrypt($row->login_id_encrypted));
        $this->assertSame('secret-pass', $cipher->decrypt($row->password_encrypted));

        $reveal = $this->postJson('/api/v1/companies/'.$company->id.'/login-info/password', [], $this->headers($this->userId));
        $reveal->assertOk();
        $reveal->assertJsonPath('data.password', 'secret-pass');
    }

    public function test_update_login_info_full_replacement_clears_values(): void
    {
        $company = $this->makeCompany($this->userId);

        $this->putJson('/api/v1/companies/'.$company->id.'/login-info', [
            'login_url' => 'https://example.com/login',
            'login_id' => 'student-123',
            'password' => 'secret-pass',
        ], $this->headers($this->userId))->assertOk();

        $this->putJson('/api/v1/companies/'.$company->id.'/login-info', [], $this->headers($this->userId))
            ->assertOk()
            ->assertJsonPath('data.login_url', null)
            ->assertJsonPath('data.login_id', null);

        $this->postJson('/api/v1/companies/'.$company->id.'/login-info/password', [], $this->headers($this->userId))
            ->assertStatus(404);
    }

    public function test_reveal_password_not_registered_is_404(): void
    {
        $company = $this->makeCompany($this->userId);

        $this->postJson('/api/v1/companies/'.$company->id.'/login-info/password', [], $this->headers($this->userId))
            ->assertStatus(404);
    }

    public function test_login_info_demo_user_is_403_and_other_user_is_404(): void
    {
        $company = $this->makeCompany($this->userId);
        $demoCompany = $this->makeCompany($this->demoUserId);

        $this->putJson('/api/v1/companies/'.$demoCompany->id.'/login-info', [
            'login_id' => 'x',
        ], $this->headers($this->demoUserId))->assertStatus(403);

        $this->putJson('/api/v1/companies/'.$company->id.'/login-info', [
            'login_id' => 'x',
        ], $this->headers($this->otherUserId))->assertStatus(404);

        $this->postJson('/api/v1/companies/'.$company->id.'/login-info/password', [], $this->headers($this->otherUserId))
            ->assertStatus(404);
    }

    public function test_update_login_info_validation(): void
    {
        $company = $this->makeCompany($this->userId);

        $this->putJson('/api/v1/companies/'.$company->id.'/login-info', [
            'login_url' => 'not-a-url',
        ], $this->headers($this->userId))->assertStatus(422);

        $this->putJson('/api/v1/companies/'.$company->id.'/login-info', [
            'password' => str_repeat('a', 129),
        ], $this->headers($this->userId))->assertStatus(422);
    }
}
