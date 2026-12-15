<?php

namespace Tests\Feature\Api;

use App\Jobs\SuggestTodayPrioritiesJob;
use App\Models\Event;
use App\Models\Task;
use App\Support\Ai\AiGateway;
use App\Support\Ai\AiResult;
use App\Support\Ai\AiServiceException;
use App\Support\Supabase\JwtVerifier;
use App\Support\TodayPrioritiesSuggester;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-45（仮）今日やること AI 優先付け（設計追記案 4.13 v0.1 機能⑨）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier と AiGateway をモックする。
 * AI が失敗・休止中でも fallback（期限順の一覧）は必ず返すことを確かめる。
 */
class TodayPrioritiesApiTest extends TestCase
{
    private string $userId;

    private string $otherUserId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('line_user_id')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->jsonb('academic_background')->nullable();
            $table->jsonb('qualifications')->nullable();
            $table->jsonb('links')->nullable();
            $table->jsonb('free_entries')->nullable();
            $table->timestamps();
        });
        Schema::create('companies', function (Blueprint $table): void {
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
        Schema::create('events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('company_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('title');
            $table->string('event_type');
            $table->timestampTz('start_at');
            $table->timestampTz('end_at')->nullable();
            $table->text('meeting_url')->nullable();
            $table->text('memo')->nullable();
            $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('company_id')->nullable();
            $table->string('title');
            $table->date('due_date');
            $table->boolean('is_done')->default(false);
            $table->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('model_name')->nullable();
            $table->integer('input_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->timestampTz('used_at');
            $table->text('purpose');
        });
        Schema::create('app_states', function (Blueprint $table): void {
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

        DB::table('user_profiles')->insert([
            'user_id' => $this->userId,
            'academic_background' => json_encode([['school_name' => 'テスト大学']], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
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

    private function makeTask(string $userId, string $title, string $dueDate, string $schoolName = ''): Task
    {
        return Task::create([
            'user_id' => $userId,
            'title' => $title !== '' ? $title : $schoolName.' の願書を取りに行く',
            'due_date' => $dueDate,
        ]);
    }

    private function makeEvent(string $userId, string $title, string $type, string $startAt): Event
    {
        return Event::create([
            'user_id' => $userId,
            'title' => $title,
            'event_type' => $type,
            'start_at' => CarbonImmutable::parse($startAt, 'Asia/Tokyo'),
        ]);
    }

    private function mockGatewaySuccess(?array &$capturedPrompt = null, ?int $badNumber = null): void
    {
        $gateway = Mockery::mock(AiGateway::class);
        $gateway->shouldReceive('generateResult')
            ->andReturnUsing(function (string $purpose, string $prompt) use (&$capturedPrompt): AiResult {
                $capturedPrompt = $prompt;
                // Prompt::render の出力は「本文 + \n\n# 入力\n + JSON」のため、JSON の部分だけを取り出す
                $marker = "\n# 入力\n";
                $pos = strrpos($prompt, $marker);
                $json = $pos === false ? $prompt : substr($prompt, $pos + strlen($marker));
                $envelope = json_decode($json, true);
                $items = $envelope['input'] ?? [];

                $suggestions = [];
                $first = $items[0] ?? null;
                $second = $items[1] ?? null;

                if ($first !== null) {
                    $suggestions[] = ['no' => $first['no'], 'priority' => 1, 'reason' => '期限を過ぎているため最優先'];
                }
                if ($second !== null) {
                    $suggestions[] = ['no' => $second['no'], 'priority' => 2, 'reason' => '明日の面接の準備を整えるため'];
                }

                return new AiResult(['suggestions' => $suggestions], 'gemini-test', 100, 50);
            });
        $this->app->instance(AiGateway::class, $gateway);
    }

    public function test_first_request_returns_202_with_fallback_and_dispatches_job(): void
    {
        Bus::fake();

        $this->makeTask($this->userId, '期限切れのタスク', today()->subDay()->format('Y-m-d'));
        $this->makeEvent($this->userId, '一次面接', '面接', now('Asia/Tokyo')->addDay()->setTime(14, 0)->format('Y-m-d H:i'));

        $response = $this->getJson('/api/v1/today-priorities', $this->headers($this->userId));

        $response->assertStatus(202);
        $response->assertJsonPath('data.status', 'generating');
        $response->assertJsonPath('data.fallback_list.0.title', '期限切れのタスク');
        $response->assertJsonPath('data.fallback_list.0.group', 'overdue');
        Bus::assertDispatched(SuggestTodayPrioritiesJob::class);
    }

    public function test_empty_target_returns_200_without_ai(): void
    {
        Bus::fake();
        $gateway = Mockery::mock(AiGateway::class);
        $gateway->shouldNotReceive('generateResult');
        $this->app->instance(AiGateway::class, $gateway);

        $response = $this->getJson('/api/v1/today-priorities', $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.status', 'empty');
        $response->assertJsonPath('data.suggestions', []);
        $response->assertJsonPath('data.fallback_list', []);
        Bus::assertNotDispatched(SuggestTodayPrioritiesJob::class);
    }

    public function test_ready_after_generation_returns_200_with_suggestions(): void
    {
        $task = $this->makeTask($this->userId, '期限切れのタスク', today()->subDay()->format('Y-m-d'));
        $event = $this->makeEvent($this->userId, '一次面接', '面接', now('Asia/Tokyo')->addDay()->setTime(14, 0)->format('Y-m-d H:i'));

        $this->mockGatewaySuccess();

        $suggester = $this->app->make(TodayPrioritiesSuggester::class);
        $suggester->generate($this->userId);

        $response = $this->getJson('/api/v1/today-priorities', $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.status', 'ready');
        $response->assertJsonPath('data.suggestions.0.ref_type', 'task');
        $response->assertJsonPath('data.suggestions.0.ref_id', $task->id);
        $response->assertJsonPath('data.suggestions.0.priority', 1);
        $response->assertJsonPath('data.suggestions.1.ref_id', $event->id);
        $response->assertJsonPath('data.suggestions.1.priority', 2);
        $response->assertJsonPath('data.fallback_list.0.title', '期限切れのタスク');

        // purpose「優先度提案」で ai_usage_logs に記録する（決定 D-30 案）
        $log = DB::table('ai_usage_logs')->where('user_id', $this->userId)->first();
        $this->assertNotNull($log);
        $this->assertSame('優先度提案', $log->purpose);
        $this->assertSame('gemini-test', $log->model_name);
    }

    public function test_title_in_input_is_masked(): void
    {
        // 学校名をタイトルに含める。マスキングされなければ残存検査（fail-closed）で提案は作られない
        $this->makeTask($this->userId, 'テスト大学 の願書を取りに行く', today()->subDay()->format('Y-m-d'));
        $this->makeEvent($this->userId, '一次面接', '面接', now('Asia/Tokyo')->addDay()->setTime(14, 0)->format('Y-m-d H:i'));

        $captured = null;
        $this->mockGatewaySuccess($captured);

        $suggester = $this->app->make(TodayPrioritiesSuggester::class);
        $suggester->generate($this->userId);

        $this->assertIsString($captured);
        $this->assertStringNotContainsString('テスト大学', $captured);
        $this->assertStringContainsString('[学校名]', $captured);
    }

    public function test_suggestions_for_deleted_rows_are_discarded(): void
    {
        $task = $this->makeTask($this->userId, '期限切れのタスク', today()->subDay()->format('Y-m-d'));
        $this->makeEvent($this->userId, '一次面接', '面接', now('Asia/Tokyo')->addDay()->setTime(14, 0)->format('Y-m-d H:i'));

        $captured = null;
        $this->mockGatewaySuccess($captured);

        $suggester = $this->app->make(TodayPrioritiesSuggester::class);
        $suggester->generate($this->userId);

        // 生成後にタスクが削除された（企業の削除など）場合、その提案は返さない
        DB::table('tasks')->where('id', $task->id)->delete();

        $snapshot = $suggester->snapshot($this->userId);

        $this->assertCount(1, $snapshot['suggestions']);
        $this->assertSame('event', $snapshot['suggestions'][0]['ref_type']);
    }

    public function test_schema_violation_repairs_once_then_gives_up(): void
    {
        $this->makeTask($this->userId, '期限切れのタスク', today()->subDay()->format('Y-m-d'));

        $calls = 0;
        $gateway = Mockery::mock(AiGateway::class);
        $gateway->shouldReceive('generateResult')
            ->andReturnUsing(function () use (&$calls): AiResult {
                $calls++;

                return new AiResult(['suggestions' => [['no' => 999, 'priority' => 1, 'reason' => 'OK']]], 'gemini-test');
            });
        $this->app->instance(AiGateway::class, $gateway);

        $suggester = $this->app->make(TodayPrioritiesSuggester::class);
        $suggester->generate($this->userId);

        $this->assertSame(2, $calls); // 初回 + 修復リトライ 1 回のみ
        $this->assertNull(Cache::get(TodayPrioritiesSuggester::CACHE_KEY_PREFIX.$this->userId));
    }

    public function test_ai_failure_keeps_fallback(): void
    {
        $gateway = Mockery::mock(AiGateway::class);
        $gateway->shouldReceive('generateResult')
            ->andThrow(new AiServiceException('メインAIが利用できません'));
        $this->app->instance(AiGateway::class, $gateway);

        $this->makeTask($this->userId, '期限切れのタスク', today()->subDay()->format('Y-m-d'));

        // QUEUE_CONNECTION=sync のため、GET の中でジョブがその場で動く。失敗しても応答は 202 + fallback
        $response = $this->getJson('/api/v1/today-priorities', $this->headers($this->userId));

        $response->assertStatus(202);
        $response->assertJsonPath('data.status', 'generating');
        $response->assertJsonPath('data.suggestions', []);
        $response->assertJsonPath('data.fallback_list.0.title', '期限切れのタスク');
        $this->assertNull(Cache::get(TodayPrioritiesSuggester::CACHE_KEY_PREFIX.$this->userId));
    }

    public function test_cache_expires_at_jst_midnight(): void
    {
        $this->makeTask($this->userId, '期限切れのタスク', today()->subDay()->format('Y-m-d'));

        // 今日生成した cache を、昨日の日替わりで無効化された状態にする（AI-N-026 と同じ日替わり）
        $yesterday = CarbonImmutable::now('Asia/Tokyo')->subDay()->endOfDay();
        Cache::put(
            TodayPrioritiesSuggester::CACHE_KEY_PREFIX.$this->userId,
            ['generated_at' => $yesterday->format('Y-m-d\TH:i:sP'), 'suggestions' => []],
            $yesterday,
        );

        Bus::fake();
        $response = $this->getJson('/api/v1/today-priorities', $this->headers($this->userId));

        $response->assertStatus(202);
        $response->assertJsonPath('data.status', 'generating');
        Bus::assertDispatched(SuggestTodayPrioritiesJob::class);
    }

    public function test_recreate_is_limited_twice_per_day(): void
    {
        $this->makeTask($this->userId, '期限切れのタスク', today()->subDay()->format('Y-m-d'));

        $first = $this->postJson('/api/v1/today-priorities/recreate', [], $this->headers($this->userId));
        $first->assertStatus(202);
        $first->assertJsonPath('data.status', 'generating');

        $second = $this->postJson('/api/v1/today-priorities/recreate', [], $this->headers($this->userId));
        $second->assertStatus(202);

        $third = $this->postJson('/api/v1/today-priorities/recreate', [], $this->headers($this->userId));
        $third->assertStatus(429);
        $third->assertHeader('Content-Type', 'application/problem+json');
        $third->assertJsonPath('detail', '本日の提案の再作成は上限に達しました');
    }

    public function test_fallback_order_overdue_then_es_deadline_then_interview(): void
    {
        $this->makeEvent($this->userId, '普通の面接', '面接', now('Asia/Tokyo')->addDay()->setTime(10, 0)->format('Y-m-d H:i'));
        $this->makeEvent($this->userId, 'ES締切', 'ES締切', now('Asia/Tokyo')->addDay()->setTime(23, 59)->format('Y-m-d H:i'));
        $this->makeTask($this->userId, '翌日のタスク', today()->addDay()->format('Y-m-d'));
        $this->makeTask($this->userId, '期限切れタスク', today()->subDay()->format('Y-m-d'));
        $this->makeEvent($this->userId, '説明会', '説明会', now('Asia/Tokyo')->addDays(2)->setTime(9, 0)->format('Y-m-d H:i'));

        $suggester = $this->app->make(TodayPrioritiesSuggester::class);
        $fallback = $suggester->fallbackList($this->userId);

        $this->assertSame([
            '期限切れタスク',
            'ES締切',
            '普通の面接',
            '翌日のタスク',
            '説明会',
        ], array_column($fallback, 'title'));
    }

    public function test_fallback_is_limited_to_five(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            $this->makeTask($this->userId, "タスク{$i}", today()->subDays($i)->format('Y-m-d'));
        }

        $suggester = $this->app->make(TodayPrioritiesSuggester::class);
        $this->assertCount(TodayPrioritiesSuggester::FALLBACK_LIMIT, $suggester->fallbackList($this->userId));
    }

    public function test_other_users_data_is_not_included(): void
    {
        $this->makeTask($this->otherUserId, '他人の期限切れタスク', today()->subDay()->format('Y-m-d'));

        $response = $this->getJson('/api/v1/today-priorities', $this->headers($this->userId));

        $this->assertStringNotContainsString('他人の期限切れタスク', $response->getContent());
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/today-priorities')->assertStatus(401);
        $this->postJson('/api/v1/today-priorities/recreate')->assertStatus(401);
    }
}
