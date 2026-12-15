<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendDailyLineDigestJob;
use App\Support\Line\LineApiService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SendDailyLineDigestJobTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $pushes = [];

    private int $consumption = 0;

    private int $limit = 200;

    private bool $quotaFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['line.channel_access_token' => 'test-token']);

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
            $table->timestamps();
        });
        Schema::create('events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('company_id')->nullable();
            $table->text('title');
            $table->text('event_type');
            $table->timestamp('start_at');
            $table->timestamp('end_at')->nullable();
            $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('company_id')->nullable();
            $table->text('title');
            $table->date('due_date');
            $table->boolean('is_done')->default(false);
            $table->timestamps();
        });
        Schema::create('app_states', function (Blueprint $table) {
            $table->text('key')->primary();
            $table->json('value');
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('error_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamp('occurred_at');
            $table->text('error_type');
            $table->text('location');
            $table->text('message');
            $table->text('stack_trace')->nullable();
        });
    }

    private function fakeLine(int $consumption = 0, int $limit = 200, bool $quotaFails = false): void
    {
        $this->pushes = [];
        $this->consumption = $consumption;
        $this->limit = $limit;
        $this->quotaFails = $quotaFails;

        Http::preventStrayRequests();
        Http::fake([
            'https://api.line.me/v2/bot/message/quota/consumption' => fn () => $this->quotaFails
            ? Http::response([], 500)
            : Http::response(['totalUsage' => $this->consumption]),
            'https://api.line.me/v2/bot/message/quota' => fn () => $this->quotaFails
            ? Http::response([], 500)
            : Http::response(['type' => 'limited', 'value' => $this->limit]),
            'https://api.line.me/v2/bot/message/push' => function ($request) {
                $this->pushes[] = $request->data();

                return Http::response([]);
            },
        ]);
    }

    private function makeUser(?string $lineUserId, bool $isDemo = false): string
    {
        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $id,
            'line_user_id' => $lineUserId,
            'is_demo' => $isDemo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function makeEvent(string $userId, string $type, string $title, string $startAt, ?string $companyId = null): void
    {
        DB::table('events')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'company_id' => $companyId,
            'title' => $title,
            'event_type' => $type,
            'start_at' => $startAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeTask(string $userId, string $title, string $dueDate, bool $isDone = false): void
    {
        DB::table('tasks')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'title' => $title,
            'due_date' => $dueDate,
            'is_done' => $isDone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_sent_key_uses_design_prefix_and_expires_at_next_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:05:00', 'Asia/Tokyo'));

        $job = new SendDailyLineDigestJob;
        $job->markSent('U1234567890', '2026-11-27');

        $key = 'line:digest:'.hash('sha256', 'U1234567890').':2026-11-27';

        $this->assertTrue(Cache::has($key));
        $this->assertFalse(Cache::has('line-digest:sent:'.hash('sha256', 'U1234567890').':2026-11-27'));

        $this->travelTo(CarbonImmutable::parse('2026-11-27 23:59:59', 'Asia/Tokyo'));
        $this->assertTrue(Cache::has($key));

        $this->travelTo(CarbonImmutable::parse('2026-11-28 00:00:01', 'Asia/Tokyo'));
        $this->assertFalse(Cache::has($key));
    }

    public function test_same_day_second_run_does_not_send_again(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:05:00', 'Asia/Tokyo'));

        $job = new SendDailyLineDigestJob;
        $sent = 0;

        for ($run = 0; $run < 2; $run++) {
            if ($job->hasSent('U1234567890', '2026-11-27')) {
                continue;
            }

            $sent++;
            $job->markSent('U1234567890', '2026-11-27');
        }

        $this->assertSame(1, $sent);
    }

    /** UT-BG-18: 20:00 と 20:05 の2回実行でも1人1通 */
    public function test_two_runs_send_one_message_per_user(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:00:00', 'Asia/Tokyo'));
        $this->fakeLine();

        foreach (['U1', 'U2', 'U3'] as $lineId) {
            $userId = $this->makeUser($lineId);
            $this->makeEvent($userId, '面接', '一次面接', '2026-11-28 10:00:00');
        }

        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:05:00', 'Asia/Tokyo'));
        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));

        $this->assertCount(3, $this->pushes);
    }

    /** UT-BG-19: 内容がない人・体験用・未連携には送らない */
    public function test_skips_users_without_content_demo_and_unlinked(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:00:00', 'Asia/Tokyo'));
        $this->fakeLine();

        $this->makeUser('U-empty');
        $demoId = $this->makeUser('U-demo', isDemo: true);
        $this->makeEvent($demoId, '面接', '一次面接', '2026-11-28 10:00:00');
        $unlinkedId = $this->makeUser(null);
        $this->makeEvent($unlinkedId, '面接', '一次面接', '2026-11-28 10:00:00');

        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));

        $this->assertCount(0, $this->pushes);
    }

    /** UT-BG-20: 入る内容と入らない内容 */
    public function test_message_contains_only_the_due_items(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:00:00', 'Asia/Tokyo'));
        $this->fakeLine();

        $userId = $this->makeUser('U1');
        $companyId = (string) Str::uuid();
        DB::table('companies')->insert([
            'id' => $companyId,
            'user_id' => $userId,
            'company_name' => '株式会社サンプル精機',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->makeEvent($userId, '面接', '一次面接', '2026-11-28 14:00:00', $companyId);
        $this->makeEvent($userId, 'ES締切', '本選考ES', '2026-11-28 23:59:00', $companyId);
        $this->makeEvent($userId, 'ES締切', '4日後の締切', '2026-12-01 23:59:00', $companyId);
        $this->makeTask($userId, '昨日期限のタスク', '2026-11-26');
        $this->makeTask($userId, '2日後期限のタスク', '2026-11-29');

        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));

        $this->assertCount(1, $this->pushes);
        $json = json_encode($this->pushes[0], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('一次面接', $json);
        $this->assertStringContainsString('本選考ES', $json);
        $this->assertStringContainsString('昨日期限のタスク（期限切れ）', $json);
        $this->assertStringNotContainsString('4日後の締切', $json);
        $this->assertStringNotContainsString('2日後期限のタスク', $json);
        $this->assertStringContainsString('明日の予定と締切（11月28日）', $json);
    }

    /** UT-BG-24: 上限の手前で止まり、停止が保存される */
    public function test_stops_at_monthly_limit_and_saves_suspension(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:00:00', 'Asia/Tokyo'));
        $this->fakeLine(consumption: 199, limit: 200);

        foreach (['U1', 'U2'] as $lineId) {
            $userId = $this->makeUser($lineId);
            $this->makeEvent($userId, '面接', '一次面接', '2026-11-28 10:00:00');
        }

        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));

        $this->assertCount(1, $this->pushes);
        $this->assertSame(1, (int) Cache::get('line:push:2026-11-27'));

        $state = DB::table('app_states')->where('key', 'line_digest_suspension')->first();
        $value = json_decode($state->value, true);
        $this->assertTrue($value['suspended']);
        $this->assertSame('2026-12-01', $value['resume_on']);

        // 20:05 の実行でも送らない
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:05:00', 'Asia/Tokyo'));
        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));
        $this->assertCount(1, $this->pushes);
    }

    /** UT-BG-25: 翌月に再開する。取得に失敗したら送らない */
    public function test_resumes_next_month_and_fail_closed_on_quota_error(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 20:00:00', 'Asia/Tokyo'));
        $this->fakeLine(consumption: 200, limit: 200);

        $userId = $this->makeUser('U1');
        $this->makeEvent($userId, '面接', '一次面接', '2026-11-28 10:00:00');

        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));
        $this->assertCount(0, $this->pushes);

        // 翌月1日: 送信数が戻れば停止が解除され、送信を再開する
        $this->travelTo(CarbonImmutable::parse('2026-12-01 20:00:00', 'Asia/Tokyo'));
        $this->consumption = 0;
        $this->makeEvent($userId, '面接', '二次面接', '2026-12-02 10:00:00');

        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));

        $this->assertCount(1, $this->pushes);
        $state = DB::table('app_states')->where('key', 'line_digest_suspension')->first();
        $value = json_decode($state->value, true);
        $this->assertFalse($value['suspended']);

        // 取得に失敗する設定では送らない
        $this->travelTo(CarbonImmutable::parse('2026-12-02 20:00:00', 'Asia/Tokyo'));
        $this->quotaFails = true;
        $this->pushes = [];
        $this->makeEvent($userId, '面接', '最終面接', '2026-12-03 10:00:00');

        (new SendDailyLineDigestJob)->handle(app(LineApiService::class));

        $this->assertCount(0, $this->pushes);
    }
}
