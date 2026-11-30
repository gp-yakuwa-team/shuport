<?php

namespace Tests\Feature\Api;

use App\Models\UserProfile;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * マイページ取得（API-15）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックする。
 */
class ProfileApiTest extends TestCase
{
    private string $userId;

    private string $otherUserId;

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

        $this->userId = (string) Str::uuid();
        $this->otherUserId = (string) Str::uuid();

        foreach ([$this->userId, $this->otherUserId] as $id) {
            DB::table('users')->insert([
                'id' => $id, 'is_demo' => false,
                'created_at' => now(), 'updated_at' => now(),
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

    /**
     * @return array<string, mixed>
     */
    private function fullProfile(): array
    {
        return [
            'academic_background' => [
                [
                    'school_name' => '青山大学',
                    'department' => '経済学部',
                    'enrollment_ym' => '2022-04',
                    'graduation_ym' => '2026-03',
                ],
                [
                    'school_name' => '青山高校',
                    'department' => null,
                    'enrollment_ym' => null,
                    'graduation_ym' => null,
                ],
            ],
            'has_qualifications' => true,
            'qualifications' => [
                ['name' => 'TOEIC 800', 'acquired_ym' => '2024-06'],
                ['name' => null, 'acquired_ym' => '2025-01'],
            ],
            'self_pr' => '自己PRです',
            'gakuchika' => 'ガクチカです',
            'strengths' => '長所です',
            'weaknesses' => '短所です',
            'extracurricular' => '課外活動です',
            'club_circle' => '部活・サークルです',
            'hobbies_skills' => '趣味・特技です',
            'links' => [
                ['kind' => 'GitHub', 'url' => 'https://github.com/example'],
                ['kind' => 'その他', 'url' => 'http://example.com'],
            ],
            'free_entries' => [
                ['title' => '研究内容', 'content' => '研究の内容です'],
            ],
        ];
    }

    public function test_show_returns_empty_items_when_profile_does_not_exist(): void
    {
        UserProfile::query()->create([
            'user_id' => $this->otherUserId,
            'self_pr' => '他の利用者の自己PR',
        ]);

        $response = $this->getJson('/api/v1/profile', $this->headers($this->userId));

        $response->assertOk();
        $this->assertSame([
            'academic_background' => [],
            'has_qualifications' => null,
            'qualifications' => [],
            'self_pr' => null,
            'gakuchika' => null,
            'strengths' => null,
            'weaknesses' => null,
            'extracurricular' => null,
            'club_circle' => null,
            'hobbies_skills' => null,
            'links' => [],
            'free_entries' => [],
        ], $response->json('data'));
    }

    public function test_show_returns_saved_profile_of_the_authenticated_user(): void
    {
        $profile = $this->fullProfile();

        UserProfile::query()->create(['user_id' => $this->userId] + $profile);

        $response = $this->getJson('/api/v1/profile', $this->headers($this->userId));

        $response->assertOk();
        $this->assertSame($profile, $response->json('data'));
    }

    public function test_show_returns_empty_qualifications_when_has_qualifications_is_false(): void
    {
        UserProfile::query()->create([
            'user_id' => $this->userId,
            'has_qualifications' => false,
            'qualifications' => [
                ['name' => 'TOEIC 800', 'acquired_ym' => '2024-06'],
            ],
        ]);

        $response = $this->getJson('/api/v1/profile', $this->headers($this->userId));

        $response->assertOk();
        $this->assertSame([], $response->json('data.qualifications'));
    }

    public function test_show_requires_authentication(): void
    {
        $this->getJson('/api/v1/profile')->assertStatus(401);
    }
}
