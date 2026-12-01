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
 * マイページ保存（API-16）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックする。
 */
class ProfileUpdateApiTest extends TestCase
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
    private function fullPayload(): array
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

    public function test_update_saves_and_returns_profile(): void
    {
        $payload = $this->fullPayload();

        $response = $this->putJson('/api/v1/profile', $payload, $this->headers($this->userId));

        $response->assertOk();
        $this->assertSame($payload, $response->json('data'));
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $this->userId,
            'self_pr' => '自己PRです',
        ]);

        $show = $this->getJson('/api/v1/profile', $this->headers($this->userId));

        $show->assertOk();
        $this->assertSame($payload, $show->json('data'));
    }

    public function test_update_replaces_omitted_fields_with_null(): void
    {
        $this->putJson('/api/v1/profile', $this->fullPayload(), $this->headers($this->userId))
            ->assertOk();

        $response = $this->putJson('/api/v1/profile', ['self_pr' => '更新後'], $this->headers($this->userId));

        $response->assertOk();
        $data = $response->json('data');
        $this->assertSame('更新後', $data['self_pr']);
        $this->assertNull($data['gakuchika']);
        $this->assertSame([], $data['academic_background']);
        $this->assertNull($data['has_qualifications']);
        $this->assertSame([], $data['qualifications']);
        $this->assertSame([], $data['links']);
        $this->assertSame([], $data['free_entries']);

        $show = $this->getJson('/api/v1/profile', $this->headers($this->userId));

        $show->assertOk();
        $this->assertSame($data, $show->json('data'));
    }

    public function test_update_accepts_blank_required_fields(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'academic_background' => [
                ['school_name' => '', 'department' => '', 'enrollment_ym' => '', 'graduation_ym' => ''],
            ],
            'has_qualifications' => true,
            'qualifications' => [
                ['name' => '', 'acquired_ym' => ''],
            ],
            'links' => [
                ['kind' => '', 'url' => ''],
            ],
            'free_entries' => [
                ['title' => '', 'content' => ''],
            ],
        ], $this->headers($this->userId));

        $response->assertOk();
        $this->assertSame([
            'school_name' => null,
            'department' => null,
            'enrollment_ym' => null,
            'graduation_ym' => null,
        ], $response->json('data.academic_background.0'));
        $this->assertSame([
            'name' => null,
            'acquired_ym' => null,
        ], $response->json('data.qualifications.0'));
        $this->assertSame([
            'kind' => null,
            'url' => null,
        ], $response->json('data.links.0'));
        $this->assertSame([
            'title' => null,
            'content' => null,
        ], $response->json('data.free_entries.0'));
    }

    public function test_update_clears_qualifications_when_has_qualifications_is_false(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'has_qualifications' => false,
            'qualifications' => [
                ['name' => 'TOEIC 800', 'acquired_ym' => '2024-06'],
            ],
        ], $this->headers($this->userId));

        $response->assertOk();
        $this->assertSame([], $response->json('data.qualifications'));

        $profile = UserProfile::query()->find($this->userId);
        $this->assertNotNull($profile);
        $this->assertSame([], $profile->qualifications);
    }

    public function test_update_does_not_change_another_users_profile(): void
    {
        UserProfile::query()->create([
            'user_id' => $this->otherUserId,
            'self_pr' => '他の利用者の自己PR',
        ]);

        $this->putJson('/api/v1/profile', ['self_pr' => '自分の自己PR'], $this->headers($this->userId))
            ->assertOk();

        $other = UserProfile::query()->find($this->otherUserId);
        $this->assertNotNull($other);
        $this->assertSame('他の利用者の自己PR', $other->self_pr);
    }

    public function test_update_requires_authentication(): void
    {
        $this->putJson('/api/v1/profile', [])->assertStatus(401);
    }

    public function test_update_rejects_invalid_year_month(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'academic_background' => [
                ['school_name' => '青山大学', 'enrollment_ym' => '2024-13'],
            ],
            'qualifications' => [
                ['name' => 'TOEIC', 'acquired_ym' => '2024/06'],
            ],
        ], $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'academic_background.0.enrollment_ym',
            'qualifications.0.acquired_ym',
        ]);
    }

    public function test_update_rejects_invalid_link_kind(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'links' => [
                ['kind' => 'ブログ', 'url' => 'https://example.com'],
            ],
        ], $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('links.0.kind');
    }

    public function test_update_rejects_invalid_link_url(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'links' => [
                ['kind' => 'GitHub', 'url' => 'ftp://example.com'],
            ],
        ], $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('links.0.url');
    }

    public function test_update_rejects_more_than_five_links(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'links' => array_fill(0, 6, ['kind' => 'GitHub', 'url' => 'https://example.com']),
        ], $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('links');
    }

    public function test_update_rejects_more_than_five_free_entries(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'free_entries' => array_fill(0, 6, ['title' => 'タイトル', 'content' => '内容']),
        ], $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('free_entries');
    }

    public function test_update_rejects_too_long_text_fields(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'self_pr' => str_repeat('あ', 1001),
            'hobbies_skills' => str_repeat('あ', 201),
        ], $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['self_pr', 'hobbies_skills']);
    }

    public function test_update_rejects_too_long_academic_and_qualification_fields(): void
    {
        $response = $this->putJson('/api/v1/profile', [
            'academic_background' => [
                ['school_name' => str_repeat('あ', 51), 'department' => str_repeat('あ', 51)],
            ],
            'qualifications' => [
                ['name' => str_repeat('あ', 41)],
            ],
            'free_entries' => [
                ['title' => str_repeat('あ', 51), 'content' => str_repeat('あ', 1001)],
            ],
        ], $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'academic_background.0.school_name',
            'academic_background.0.department',
            'qualifications.0.name',
            'free_entries.0.title',
            'free_entries.0.content',
        ]);
    }
}
