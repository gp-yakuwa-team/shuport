<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Task;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * API-32〜34 タスクの一覧・登録・変更（詳細設計書 v6 付録A）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 */
class TasksApiTest extends TestCase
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
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('company_id')->nullable();
            $table->string('title');
            $table->date('due_date');
            $table->boolean('is_done')->default(false);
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

    private function makeTask(string $userId, string $title, string $dueDate, bool $isDone = false, ?string $companyId = null): Task
    {
        return Task::create([
            'user_id' => $userId,
            'company_id' => $companyId,
            'title' => $title,
            'due_date' => $dueDate,
            'is_done' => $isDone,
        ]);
    }

    public function test_index_defaults_to_incomplete_sorted_by_due_date(): void
    {
        $company = $this->makeCompany($this->userId, '株式会社テスト');
        $this->makeTask($this->userId, '遅いタスク', '2026-12-20');
        $this->makeTask($this->userId, '早いタスク', '2026-12-10', false, $company->id);
        $this->makeTask($this->userId, '完了タスク', '2026-12-05', true);
        $this->makeTask($this->otherUserId, '他人のタスク', '2026-12-01');

        $response = $this->getJson('/api/v1/tasks', $this->headers($this->userId));

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        $this->assertSame('早いタスク', $response->json('data.0.title'));
        $this->assertSame('株式会社テスト', $response->json('data.0.company_name'));
        $this->assertSame('遅いタスク', $response->json('data.1.title'));
        $this->assertNull($response->json('data.1.company_name'));
    }

    public function test_index_include_done_puts_done_last(): void
    {
        $this->makeTask($this->userId, '未完了', '2026-12-20');
        $this->makeTask($this->userId, '完了', '2026-12-05', true);

        $response = $this->getJson('/api/v1/tasks?include_done=1', $this->headers($this->userId));

        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        $this->assertSame('未完了', $response->json('data.0.title'));
        $this->assertSame('完了', $response->json('data.1.title'));
    }

    public function test_store_creates_task(): void
    {
        $response = $this->postJson('/api/v1/tasks', [
            'title' => 'ESを書く',
            'due_date' => '2026-12-15',
        ], $this->headers($this->userId));

        $response->assertStatus(201);
        $response->assertJsonPath('data.title', 'ESを書く');
        $response->assertJsonPath('data.due_date', '2026-12-15');
        $response->assertJsonPath('data.is_done', false);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_store_with_other_users_company_is_404(): void
    {
        $otherCompany = $this->makeCompany($this->otherUserId, '他人の企業');

        $this->postJson('/api/v1/tasks', [
            'title' => 'ESを書く',
            'due_date' => '2026-12-15',
            'company_id' => $otherCompany->id,
        ], $this->headers($this->userId))->assertStatus(404);
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_store_validation_errors(): void
    {
        $this->postJson('/api/v1/tasks', ['due_date' => '2026-12-15'], $this->headers($this->userId))
            ->assertStatus(422);
        $this->postJson('/api/v1/tasks', ['title' => 'x', 'due_date' => '2026/12/15'], $this->headers($this->userId))
            ->assertStatus(422);
    }

    public function test_update_replaces_and_completes(): void
    {
        $company = $this->makeCompany($this->userId, '株式会社テスト');
        $task = $this->makeTask($this->userId, '旧タイトル', '2026-12-10', false, $company->id);

        $response = $this->putJson('/api/v1/tasks/'.$task->id, [
            'title' => '新タイトル',
            'due_date' => '2026-12-18',
            'is_done' => true,
        ], $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.title', '新タイトル');
        $response->assertJsonPath('data.is_done', true);
        $response->assertJsonPath('data.company_id', null);
        $response->assertJsonPath('data.company_name', null);
    }

    public function test_update_requires_all_fields(): void
    {
        $task = $this->makeTask($this->userId, 'タスク', '2026-12-10');

        $this->putJson('/api/v1/tasks/'.$task->id, [
            'title' => 'タスク',
            'due_date' => '2026-12-10',
        ], $this->headers($this->userId))->assertStatus(422);
    }

    public function test_update_other_users_task_is_404(): void
    {
        $task = $this->makeTask($this->otherUserId, '他人のタスク', '2026-12-10');

        $this->putJson('/api/v1/tasks/'.$task->id, [
            'title' => 'x',
            'due_date' => '2026-12-10',
            'is_done' => false,
        ], $this->headers($this->userId))->assertStatus(404);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/tasks')->assertStatus(401);
        $this->postJson('/api/v1/tasks', ['title' => 'x', 'due_date' => '2026-12-15'])->assertStatus(401);
    }
}
