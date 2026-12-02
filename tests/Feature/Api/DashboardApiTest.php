<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Event;
use App\Models\Task;
use App\Support\Supabase\JwtVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-14 ダッシュボード取得（詳細設計書 v6 付録A）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 * 日付の範囲は日本時間の暦日で判定するため、データは日本時間の今日を基準に作る。
 */
class DashboardApiTest extends TestCase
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
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('company_id')->nullable();
            $table->string('title');
            $table->date('due_date');
            $table->boolean('is_done')->default(false);
            $table->timestamps();
        });
        Schema::create('app_states', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
            $table->timestamp('updated_at')->nullable();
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

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Tokyo')->startOfDay();
    }

    private function makeCompany(string $userId, string $name, string $status): Company
    {
        return Company::create([
            'user_id' => $userId,
            'company_name' => $name,
            'normalized_company_name' => $name,
            'industry' => 'IT・ソフトウェア・通信',
            'selection_status' => $status,
        ]);
    }

    public function test_empty_dashboard(): void
    {
        $response = $this->getJson('/api/v1/dashboard', $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.upcoming_events', []);
        $response->assertJsonPath('data.due_soon', []);
        $response->assertJsonPath('data.incomplete_tasks', []);
        $response->assertJsonPath('data.is_demo', false);
        $response->assertJsonPath('data.line_linked', false);
        $response->assertJsonPath('data.line_digest_suspended', false);
        $this->assertSame(
            ['検討中' => 0, 'エントリー済み' => 0, '書類選考中' => 0, '一次面接' => 0, '二次面接' => 0, '最終面接' => 0, '内定' => 0, 'お見送り' => 0, '辞退' => 0],
            $response->json('data.selection_status_counts')
        );
    }

    public function test_dashboard_aggregates_own_data(): void
    {
        $today = $this->today();
        $company = $this->makeCompany($this->userId, '株式会社テスト', '一次面接');
        $this->makeCompany($this->userId, '株式会社サンプル', '検討中');
        $this->makeCompany($this->otherUserId, '他人の企業', '内定');

        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '一次面接',
            'event_type' => '面接',
            'start_at' => $today->setTime(13, 0),
        ]);
        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => 'ES提出',
            'event_type' => 'ES締切',
            'start_at' => $today->addDays(2)->setTime(12, 0),
        ]);
        Event::create([
            'user_id' => $this->userId,
            'title' => '範囲外の説明会',
            'event_type' => '説明会',
            'start_at' => $today->addDays(7)->setTime(10, 0),
        ]);
        Event::create([
            'user_id' => $this->otherUserId,
            'title' => '他人の予定',
            'event_type' => '面接',
            'start_at' => $today->setTime(10, 0),
        ]);

        Task::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '期限切れタスク',
            'due_date' => $today->subDay()->format('Y-m-d'),
        ]);
        Task::create([
            'user_id' => $this->userId,
            'title' => '明日のタスク',
            'due_date' => $today->addDay()->format('Y-m-d'),
        ]);
        Task::create([
            'user_id' => $this->userId,
            'title' => '完了済みタスク',
            'due_date' => $today->addDay()->format('Y-m-d'),
            'is_done' => true,
        ]);

        $response = $this->getJson('/api/v1/dashboard', $this->headers($this->userId));

        $response->assertOk();

        $upcoming = $response->json('data.upcoming_events');
        $this->assertCount(2, $upcoming);
        $this->assertSame('一次面接', $upcoming[0]['title']);
        $this->assertSame('株式会社テスト', $upcoming[0]['company_name']);

        $dueSoon = $response->json('data.due_soon');
        $this->assertCount(2, $dueSoon);
        $this->assertSame('task', $dueSoon[0]['kind']);
        $this->assertSame($today->addDay()->format('Y-m-d'), $dueSoon[0]['due_at']);
        $this->assertSame('event', $dueSoon[1]['kind']);
        $this->assertSame($today->addDays(2)->format('Y-m-d'), $dueSoon[1]['due_at']);

        $counts = $response->json('data.selection_status_counts');
        $this->assertSame(1, $counts['一次面接']);
        $this->assertSame(1, $counts['検討中']);
        $this->assertSame(0, $counts['内定']);

        $incomplete = $response->json('data.incomplete_tasks');
        $this->assertCount(2, $incomplete);
        $this->assertSame('期限切れタスク', $incomplete[0]['title']);
        $this->assertSame('明日のタスク', $incomplete[1]['title']);
    }

    public function test_line_digest_suspension_window(): void
    {
        $today = $this->today();

        DB::table('app_states')->insert([
            'key' => 'line_digest_suspension',
            'value' => json_encode(['suspended' => true, 'resume_on' => $today->addMonth()->startOfMonth()->format('Y-m-d')]),
            'updated_at' => now(),
        ]);
        $this->getJson('/api/v1/dashboard', $this->headers($this->userId))
            ->assertOk()
            ->assertJsonPath('data.line_digest_suspended', true);

        DB::table('app_states')->where('key', 'line_digest_suspension')->update([
            'value' => json_encode(['suspended' => true, 'resume_on' => $today->format('Y-m-d')]),
        ]);
        $this->getJson('/api/v1/dashboard', $this->headers($this->userId))
            ->assertOk()
            ->assertJsonPath('data.line_digest_suspended', false);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/dashboard')->assertStatus(401);
    }
}
