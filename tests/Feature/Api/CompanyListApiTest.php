<?php

namespace Tests\Feature\Api;

use App\Models\AiJob;
use App\Models\Company;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-18 企業一覧取得（詳細設計書 v5 付録A A.4。並び順と es_deadline_at は 2026-11-27 の SV 回答）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 */
class CompanyListApiTest extends TestCase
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
            $table->text('research_business_overview')->nullable();
            $table->text('research_strengths')->nullable();
            $table->text('research_weaknesses')->nullable();
            $table->text('research_selection_flow')->nullable();
            $table->text('research_interview_questions')->nullable();
            $table->text('research_latest_topics')->nullable();
            $table->timestamp('research_generated_at')->nullable();
            $table->timestamp('topics_fetched_at')->nullable();
            $table->text('search_suggestions_html')->nullable();
            $table->json('source_links')->nullable();
            $table->text('topics_search_suggestions_html')->nullable();
            $table->json('topics_source_links')->nullable();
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
                'is_demo' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $verifier = Mockery::mock(JwtVerifier::class);
        $verifier->shouldReceive('verify')->andReturnUsing(
            fn (string $token) => (object) ['sub' => $token]
        );
        $this->app->instance(JwtVerifier::class, $verifier);

        $this->travelTo(Carbon::parse('2026-11-20 10:00:00', 'Asia/Tokyo'));
    }

    private function headers(string $userId): array
    {
        return ['Authorization' => 'Bearer '.$userId];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeCompany(string $userId, string $name = '株式会社テスト', array $attributes = []): Company
    {
        return Company::create($attributes + [
            'user_id' => $userId,
            'company_name' => $name,
            'normalized_company_name' => $name,
            'industry' => 'IT・ソフトウェア・通信',
            'job_info_text' => '募集要項の原文',
            'selection_status' => '検討中',
        ]);
    }

    private function setUpdatedAt(Company $company, string $updatedAt): void
    {
        DB::table('companies')->where('id', $company->id)->update(['updated_at' => $updatedAt]);
    }

    private function makeJob(string $companyId, string $status, Carbon $createdAt, string $jobType = '企業研究'): AiJob
    {
        $job = AiJob::create([
            'job_type' => $jobType,
            'company_id' => $companyId,
            'status' => $status,
        ]);
        DB::table('ai_jobs')->where('id', $job->id)->update(['created_at' => $createdAt->format('Y-m-d H:i:s')]);

        return $job;
    }

    private function addEvent(?string $companyId, string $startAt, string $eventType = 'ES締切', ?string $userId = null): void
    {
        DB::table('events')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId ?? $this->userId,
            'company_id' => $companyId,
            'title' => '予定',
            'event_type' => $eventType,
            'start_at' => $startAt,
            'created_at' => '2026-11-01 09:00:00',
            'updated_at' => '2026-11-01 09:00:00',
        ]);
    }

    /**
     * @return list<string>
     */
    private function listedNames(string $query = ''): array
    {
        $response = $this->getJson('/api/v1/companies'.$query, $this->headers($this->userId));
        $response->assertStatus(200);

        return array_column($response->json('data'), 'company_name');
    }

    public function test_index_returns_all_fields(): void
    {
        $company = $this->makeCompany($this->userId, '株式会社テスト', ['selection_status' => 'エントリー済み']);
        $this->makeJob($company->id, '完了', now());
        $this->addEvent($company->id, '2026-11-25 17:00:00');

        $response = $this->getJson('/api/v1/companies', $this->headers($this->userId));

        $response->assertStatus(200);
        $response->assertExactJson(['data' => [[
            'id' => $company->id,
            'company_name' => '株式会社テスト',
            'industry' => 'IT・ソフトウェア・通信',
            'selection_status' => 'エントリー済み',
            'research_status' => 'succeeded',
            'es_exists' => false,
            'es_deadline_at' => '2026-11-25T17:00:00+09:00',
            'created_at' => '2026-11-20T10:00:00+09:00',
            'updated_at' => '2026-11-20T10:00:00+09:00',
        ]]]);
    }

    public function test_index_without_token_returns_401(): void
    {
        $response = $this->getJson('/api/v1/companies');

        $response->assertStatus(401);
        $response->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_index_excludes_other_users_companies(): void
    {
        $this->makeCompany($this->userId, '自分の企業');
        $this->makeCompany($this->otherUserId, 'ほかの人の企業');

        $this->assertSame(['自分の企業'], $this->listedNames());
    }

    public function test_index_returns_empty_array_when_no_companies(): void
    {
        $this->makeCompany($this->otherUserId, 'ほかの人の企業');

        $response = $this->getJson('/api/v1/companies', $this->headers($this->userId));

        $response->assertStatus(200);
        $response->assertExactJson(['data' => []]);
    }

    public function test_index_is_ordered_by_updated_at_desc(): void
    {
        $old = $this->makeCompany($this->userId, '古い企業');
        $new = $this->makeCompany($this->userId, '新しい企業');
        $mid = $this->makeCompany($this->userId, '中間の企業');
        $this->setUpdatedAt($old, '2026-11-18 10:00:00');
        $this->setUpdatedAt($new, '2026-11-20 09:00:00');
        $this->setUpdatedAt($mid, '2026-11-19 10:00:00');

        $this->assertSame(['新しい企業', '中間の企業', '古い企業'], $this->listedNames());
    }

    public function test_index_with_same_updated_at_is_ordered_by_id_asc(): void
    {
        $ids = [];
        foreach (['企業A', '企業B', '企業C'] as $name) {
            $company = $this->makeCompany($this->userId, $name);
            $this->setUpdatedAt($company, '2026-11-19 10:00:00');
            $ids[] = $company->id;
        }
        sort($ids);

        $response = $this->getJson('/api/v1/companies', $this->headers($this->userId));

        $response->assertStatus(200);
        $this->assertSame($ids, array_column($response->json('data'), 'id'));
    }

    public function test_index_search_matches_partial_company_name(): void
    {
        $this->makeCompany($this->userId, 'サンプル商事');
        $this->makeCompany($this->userId, '株式会社サンプル');
        $this->makeCompany($this->userId, '東京サンプル工業');
        $this->makeCompany($this->userId, '株式会社テスト');

        $names = $this->listedNames('?search='.urlencode('サンプル'));

        $expected = ['サンプル商事', '株式会社サンプル', '東京サンプル工業'];
        sort($names);
        sort($expected);
        $this->assertSame($expected, $names);
    }

    public function test_index_search_treats_percent_underscore_and_backslash_literally(): void
    {
        $this->makeCompany($this->userId, '100%商事');
        $this->makeCompany($this->userId, '1000商事');
        $this->makeCompany($this->userId, 'A_B株式会社');
        $this->makeCompany($this->userId, 'AXB株式会社');
        $this->makeCompany($this->userId, 'C\\D株式会社');
        $this->makeCompany($this->userId, 'CD株式会社');

        $this->assertSame(['100%商事'], $this->listedNames('?search='.urlencode('100%')));
        $this->assertSame(['A_B株式会社'], $this->listedNames('?search='.urlencode('A_B')));
        $this->assertSame(['C\\D株式会社'], $this->listedNames('?search='.urlencode('C\\D')));
    }

    public function test_index_search_ignores_ascii_case(): void
    {
        $this->makeCompany($this->userId, 'ShuPort株式会社');

        $this->assertSame(['ShuPort株式会社'], $this->listedNames('?search=shuport'));
        $this->assertSame(['ShuPort株式会社'], $this->listedNames('?search=SHUPORT'));
    }

    public function test_index_search_distinguishes_full_and_half_width(): void
    {
        $this->makeCompany($this->userId, 'ABC株式会社');
        $this->makeCompany($this->userId, 'カワサキ商事');

        $this->assertSame([], $this->listedNames('?search='.urlencode('ＡＢＣ')));
        $this->assertSame([], $this->listedNames('?search='.urlencode('ｶﾜｻｷ')));
    }

    public function test_index_with_empty_search_returns_all(): void
    {
        $this->makeCompany($this->userId, '企業A');
        $this->makeCompany($this->userId, '企業B');

        $this->assertCount(2, $this->listedNames('?search='));
    }

    public function test_index_with_100_char_search_is_accepted(): void
    {
        $name = str_repeat('あ', 100);
        $this->makeCompany($this->userId, $name);

        $this->assertSame([$name], $this->listedNames('?search='.urlencode($name)));
    }

    public function test_index_with_101_char_search_returns_422(): void
    {
        $response = $this->getJson('/api/v1/companies?search='.urlencode(str_repeat('あ', 101)), $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertHeader('Content-Type', 'application/problem+json');
        $this->assertArrayHasKey('search', $response->json('errors'));
    }

    public function test_index_with_array_search_returns_422(): void
    {
        $response = $this->getJson('/api/v1/companies?search[]=a', $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertHeader('Content-Type', 'application/problem+json');
        $this->assertArrayHasKey('search', $response->json('errors'));
    }

    public function test_index_filters_by_status(): void
    {
        $this->makeCompany($this->userId, '一次面接の企業', ['selection_status' => '一次面接']);
        $this->makeCompany($this->userId, '検討中の企業');

        $this->assertSame(['一次面接の企業'], $this->listedNames('?status='.urlencode('一次面接')));
        $this->assertSame([], $this->listedNames('?status='.urlencode('内定')));
    }

    public function test_index_with_empty_status_returns_all(): void
    {
        $this->makeCompany($this->userId, '企業A', ['selection_status' => '一次面接']);
        $this->makeCompany($this->userId, '企業B');

        $this->assertCount(2, $this->listedNames('?status='));
    }

    public function test_index_with_invalid_status_returns_422(): void
    {
        $response = $this->getJson('/api/v1/companies?status='.urlencode('面接中'), $this->headers($this->userId));

        $response->assertStatus(422);
        $response->assertHeader('Content-Type', 'application/problem+json');
        $this->assertArrayHasKey('status', $response->json('errors'));
    }

    public function test_index_research_status(): void
    {
        $none = $this->makeCompany($this->userId, 'ジョブ無し');
        $latest = $this->makeCompany($this->userId, '最新が完了');
        $stale = $this->makeCompany($this->userId, '生成中で5分超');
        $topicsOnly = $this->makeCompany($this->userId, 'トピックスだけ');

        $this->makeJob($latest->id, '失敗', now()->subHour());
        $this->makeJob($latest->id, '完了', now()->subMinute());
        $this->makeJob($stale->id, '生成中', now()->subMinutes(6));
        $this->makeJob($topicsOnly->id, '完了', now(), '最新トピックス再取得');

        $response = $this->getJson('/api/v1/companies', $this->headers($this->userId));

        $response->assertStatus(200);
        $statuses = array_column($response->json('data'), 'research_status', 'id');
        $this->assertNull($statuses[$none->id]);
        $this->assertSame('succeeded', $statuses[$latest->id]);
        $this->assertSame('failed', $statuses[$stale->id]);
        $this->assertNull($statuses[$topicsOnly->id]);
        $this->assertArrayHasKey('research_status', $response->json('data.0'));
    }

    /**
     * @return array<string, mixed>
     */
    private function deadlines(): array
    {
        $response = $this->getJson('/api/v1/companies', $this->headers($this->userId));
        $response->assertStatus(200);

        return array_column($response->json('data'), 'es_deadline_at', 'id');
    }

    public function test_es_deadline_at_is_nearest_upcoming(): void
    {
        $company = $this->makeCompany($this->userId);
        $this->addEvent($company->id, '2026-11-19 10:00:00');
        $this->addEvent($company->id, '2026-11-30 17:00:00');
        $this->addEvent($company->id, '2026-11-22 23:59:00');

        $this->assertSame('2026-11-22T23:59:00+09:00', $this->deadlines()[$company->id]);
    }

    public function test_es_deadline_at_includes_event_starting_now(): void
    {
        $company = $this->makeCompany($this->userId);
        $this->addEvent($company->id, '2026-11-20 10:00:00');
        $this->addEvent($company->id, '2026-11-21 10:00:00');

        $this->assertSame('2026-11-20T10:00:00+09:00', $this->deadlines()[$company->id]);
    }

    public function test_es_deadline_at_falls_back_to_latest_past(): void
    {
        $company = $this->makeCompany($this->userId);
        $this->addEvent($company->id, '2026-11-10 17:00:00');
        $this->addEvent($company->id, '2026-11-19 17:00:00');
        $this->addEvent($company->id, '2026-11-15 17:00:00');

        $this->assertSame('2026-11-19T17:00:00+09:00', $this->deadlines()[$company->id]);
    }

    public function test_es_deadline_at_is_null_without_events(): void
    {
        $company = $this->makeCompany($this->userId);

        $response = $this->getJson('/api/v1/companies', $this->headers($this->userId));

        $response->assertStatus(200);
        $this->assertArrayHasKey('es_deadline_at', $response->json('data.0'));
        $this->assertNull($response->json('data.0.es_deadline_at'));
        $this->assertSame($company->id, $response->json('data.0.id'));
    }

    public function test_es_deadline_at_ignores_other_event_types_and_other_companies(): void
    {
        $company = $this->makeCompany($this->userId, '自分の企業A');
        $mine = $this->makeCompany($this->userId, '自分の企業B');
        $others = $this->makeCompany($this->otherUserId, 'ほかの人の企業');

        foreach (['面接', '説明会', 'その他'] as $type) {
            $this->addEvent($company->id, '2026-11-21 10:00:00', $type);
        }
        $this->addEvent($company->id, '2026-11-28 17:00:00');
        $this->addEvent($mine->id, '2026-11-22 17:00:00');
        $this->addEvent($others->id, '2026-11-21 12:00:00', 'ES締切', $this->otherUserId);
        $this->addEvent(null, '2026-11-21 09:00:00');

        $deadlines = $this->deadlines();

        $this->assertSame('2026-11-28T17:00:00+09:00', $deadlines[$company->id]);
        $this->assertSame('2026-11-22T17:00:00+09:00', $deadlines[$mine->id]);
        $this->assertCount(2, $deadlines);
    }

    public function test_es_deadline_at_is_null_when_only_other_event_types(): void
    {
        $company = $this->makeCompany($this->userId);
        $this->addEvent($company->id, '2026-11-21 10:00:00', '面接');

        $this->assertNull($this->deadlines()[$company->id]);
    }
}
