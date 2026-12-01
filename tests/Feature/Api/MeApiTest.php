<?php

namespace Tests\Feature\Api;

use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-35 ログイン中の利用者の情報（詳細設計書 v6 付録A）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 */
class MeApiTest extends TestCase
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
        Schema::create('app_states', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
            $table->timestamp('updated_at')->nullable();
        });

        $this->userId = (string) Str::uuid();
        $this->demoUserId = (string) Str::uuid();

        DB::table('users')->insert([
            ['id' => $this->userId, 'line_user_id' => 'U1234567890', 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->demoUserId, 'line_user_id' => null, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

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

    public function test_me_returns_user_flags(): void
    {
        $this->getJson('/api/v1/me', $this->headers($this->userId))
            ->assertOk()
            ->assertJsonPath('data.user_id', $this->userId)
            ->assertJsonPath('data.is_demo', false)
            ->assertJsonPath('data.line_linked', true)
            ->assertJsonPath('data.line_digest_suspended', false);
    }

    public function test_me_for_demo_user_without_line(): void
    {
        $this->getJson('/api/v1/me', $this->headers($this->demoUserId))
            ->assertOk()
            ->assertJsonPath('data.is_demo', true)
            ->assertJsonPath('data.line_linked', false);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401);
    }
}
