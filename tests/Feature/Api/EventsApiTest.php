<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Event;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-28〜31 予定の一覧・登録・変更・削除（詳細設計書 v6 付録A）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 */
class EventsApiTest extends TestCase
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
        Schema::create('events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('company_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('title');
            $table->string('event_type');
            $table->timestamp('start_at');
            $table->timestamp('end_at')->nullable();
            $table->text('meeting_url')->nullable();
            $table->text('memo')->nullable();
            $table->timestamps();
        });

        $this->userId = (string) Str::uuid();
        $this->otherUserId = (string) Str::uuid();

        foreach ([$this->userId, $this->otherUserId] as $id) {
            DB::table('users')->insert([
                'id' => $id,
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

    private function makeCompany(string $userId, string $name): Company
    {
        return Company::create([
            'user_id' => $userId,
            'company_name' => $name,
            'normalized_company_name' => $name,
            'industry' => 'IT・ソフトウェア・通信',
            'selection_status' => '検討中',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => '一次面接',
            'event_type' => '面接',
            'start_at' => '2026-12-10T13:00:00+09:00',
            'end_at' => '2026-12-10T14:00:00+09:00',
        ], $overrides);
    }

    public function test_index_requires_period_and_filters_by_range(): void
    {
        $this->getJson('/api/v1/events', $this->headers($this->userId))->assertStatus(422);

        Event::create(['user_id' => $this->userId, 'title' => '範囲内', 'event_type' => '説明会', 'start_at' => '2026-12-10 10:00:00']);
        Event::create(['user_id' => $this->userId, 'title' => '範囲外', 'event_type' => '説明会', 'start_at' => '2026-12-20 10:00:00']);
        Event::create(['user_id' => $this->otherUserId, 'title' => '他人の予定', 'event_type' => '説明会', 'start_at' => '2026-12-10 11:00:00']);

        $response = $this->getJson('/api/v1/events?start=2026-12-01&end=2026-12-15', $this->headers($this->userId));

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('範囲内', $response->json('data.0.title'));
    }

    public function test_index_rejects_reversed_period(): void
    {
        $this->getJson('/api/v1/events?start=2026-12-15&end=2026-12-01', $this->headers($this->userId))
            ->assertStatus(422);
    }

    public function test_index_includes_multi_day_event_that_overlaps_the_period(): void
    {
        Event::create([
            'user_id' => $this->userId,
            'title' => '跨日予定',
            'event_type' => '説明会',
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-04 10:00:00',
        ]);

        $this->getJson('/api/v1/events?start=2026-12-02&end=2026-12-02', $this->headers($this->userId))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', '跨日予定');
    }

    public function test_store_creates_event_with_company_name(): void
    {
        $company = $this->makeCompany($this->userId, '株式会社テスト');

        $response = $this->postJson('/api/v1/events', $this->payload(['company_id' => $company->id]), $this->headers($this->userId));

        $response->assertStatus(201);
        $response->assertJsonPath('data.event.title', '一次面接');
        $response->assertJsonPath('data.event.company_id', $company->id);
        $response->assertJsonPath('data.event.company_name', '株式会社テスト');
        $response->assertJsonPath('data.warnings', []);
        $this->assertDatabaseCount('events', 1);
    }

    public function test_store_warns_on_overlap_but_not_on_touching(): void
    {
        $this->postJson('/api/v1/events', $this->payload(), $this->headers($this->userId))->assertStatus(201);

        $overlap = $this->postJson('/api/v1/events', $this->payload([
            'title' => '重なる予定',
            'start_at' => '2026-12-10T13:30:00+09:00',
            'end_at' => '2026-12-10T14:30:00+09:00',
        ]), $this->headers($this->userId));
        $overlap->assertStatus(201);
        $overlap->assertJsonPath('data.warnings', ['overlap']);

        $touching = $this->postJson('/api/v1/events', $this->payload([
            'title' => '接する予定',
            'start_at' => '2026-12-10T14:30:00+09:00',
            'end_at' => '2026-12-10T15:30:00+09:00',
        ]), $this->headers($this->userId));
        $touching->assertStatus(201);
        $touching->assertJsonPath('data.warnings', []);
    }

    public function test_store_with_other_users_company_is_404(): void
    {
        $otherCompany = $this->makeCompany($this->otherUserId, '他人の企業');

        $this->postJson('/api/v1/events', $this->payload(['company_id' => $otherCompany->id]), $this->headers($this->userId))
            ->assertStatus(404);
        $this->assertDatabaseCount('events', 0);
    }

    public function test_store_validation_errors(): void
    {
        $this->postJson('/api/v1/events', $this->payload(['title' => str_repeat('あ', 51)]), $this->headers($this->userId))
            ->assertStatus(422);
        $this->postJson('/api/v1/events', $this->payload(['event_type' => '二次面接']), $this->headers($this->userId))
            ->assertStatus(422);
        $this->postJson('/api/v1/events', $this->payload(['end_at' => '2026-12-10T12:00:00+09:00']), $this->headers($this->userId))
            ->assertStatus(422);
    }

    public function test_update_replaces_all_fields(): void
    {
        $event = Event::create([
            'user_id' => $this->userId,
            'title' => '旧タイトル',
            'event_type' => '説明会',
            'start_at' => '2026-12-10 10:00:00',
            'memo' => '旧メモ',
        ]);

        $response = $this->putJson('/api/v1/events/'.$event->id, $this->payload(), $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.event.title', '一次面接');
        $response->assertJsonPath('data.event.memo', null);
    }

    public function test_update_and_destroy_other_users_event_is_404(): void
    {
        $event = Event::create([
            'user_id' => $this->otherUserId,
            'title' => '他人の予定',
            'event_type' => '説明会',
            'start_at' => '2026-12-10 10:00:00',
        ]);

        $this->putJson('/api/v1/events/'.$event->id, $this->payload(), $this->headers($this->userId))->assertStatus(404);
        $this->deleteJson('/api/v1/events/'.$event->id, [], $this->headers($this->userId))->assertStatus(404);
        $this->assertDatabaseCount('events', 1);
    }

    public function test_destroy_deletes_own_event(): void
    {
        $event = Event::create([
            'user_id' => $this->userId,
            'title' => '消す予定',
            'event_type' => 'その他',
            'start_at' => '2026-12-10 10:00:00',
        ]);

        $this->deleteJson('/api/v1/events/'.$event->id, [], $this->headers($this->userId))->assertStatus(204);
        $this->assertDatabaseCount('events', 0);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/events?start=2026-12-01&end=2026-12-15')->assertStatus(401);
        $this->postJson('/api/v1/events', $this->payload())->assertStatus(401);
    }
}
