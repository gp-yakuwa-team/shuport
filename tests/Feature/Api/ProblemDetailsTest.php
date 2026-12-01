<?php

namespace Tests\Feature\Api;

use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ProblemDetailsTest extends TestCase
{
    /**
     * 共通エラーハンドリング（C1）: 存在しない API は problem+json の 404 を返す。
     */
    public function test_unknown_api_returns_problem_details_404(): void
    {
        $response = $this->getJson('/api/v1/unknown-endpoint');

        $response->assertStatus(404);
        $response->assertHeader('Content-Type', 'application/problem+json');
        $response->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance']);
        $response->assertJsonPath('status', 404);
    }

    /**
     * API の枠（C6）: 未実装の受け口は problem+json の 501 を返す。
     * 例として API-42（タスク削除）を使う。「タスク削除は作らない」決定のため
     * 受け口のままであり、認証を通したうえで 501 になる。
     * （以前の例だった API-39 体験用ログインは実装に置き換わったため、対象を変更した。）
     */
    public function test_unimplemented_endpoint_returns_problem_details_501(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('line_user_id')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        $userId = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $verifier = Mockery::mock(JwtVerifier::class);
        $verifier->shouldReceive('verify')->andReturnUsing(
            fn (string $token) => (object) ['sub' => $token]
        );
        $this->app->instance(JwtVerifier::class, $verifier);

        $response = $this->deleteJson('/api/v1/tasks/'.Str::uuid(), [], [
            'Authorization' => 'Bearer '.$userId,
        ]);

        $response->assertStatus(501);
        $response->assertHeader('Content-Type', 'application/problem+json');
        $response->assertJsonPath('status', 501);
    }
}
