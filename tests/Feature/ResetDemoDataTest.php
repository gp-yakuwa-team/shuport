<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Company;
use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use App\Models\UserProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * CR-05（仮）: shuport:reset-demo-data（詳細設計書 v7 第5章・決定29）。
 * 体験用アカウントのデータだけが初期状態へ戻り、ai_usage_logs は残る。
 * 表は SQLite に必要最小限だけ作る（既存テストと同じ作法）。
 * 企業に紐づく ES 等の連鎖削除は本番の外部キーで行われるため、ここでは検証しない。
 */
class ResetDemoDataTest extends TestCase
{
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
            $table->text('topics_search_suggestions_html')->nullable();
            $table->json('source_links')->nullable();
            $table->json('topics_source_links')->nullable();
            $table->timestamps();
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
            $table->string('meeting_url')->nullable();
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
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('model_name');
            $table->integer('input_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->timestamp('used_at');
            $table->string('purpose');
            $table->timestamps();
        });
    }

    private function makeUser(bool $demo): User
    {
        $user = new User;
        $user->forceFill([
            'id' => (string) Str::uuid(),
            'is_demo' => $demo,
        ])->save();

        return $user;
    }

    private function setPeriod(bool $coversToday): void
    {
        $today = CarbonImmutable::now('Asia/Tokyo');
        config([
            'shuport.demo_login.start_at' => ($coversToday ? $today->subDay() : $today->addDays(2))->format('Y-m-d').'T00:00:00+09:00',
            'shuport.demo_login.end_at' => ($coversToday ? $today->addDay() : $today->addDays(3))->format('Y-m-d').'T23:59:59+09:00',
        ]);
    }

    private function seedJunk(User $user): void
    {
        Company::create([
            'user_id' => $user->id,
            'company_name' => '消えるはずの企業',
            'normalized_company_name' => '消えるはずの企業',
            'industry' => 'その他',
            'selection_status' => '検討中',
        ]);
        Event::create([
            'user_id' => $user->id,
            'title' => '消えるはずの予定',
            'event_type' => 'その他',
            'start_at' => now()->addDay(),
        ]);
        Task::create([
            'user_id' => $user->id,
            'title' => '消えるはずのタスク',
            'due_date' => now()->addDay()->format('Y-m-d'),
        ]);
        UserProfile::create(['user_id' => $user->id, 'self_pr' => '消えるはず']);
    }

    public function test_resets_only_demo_user_data_and_keeps_ai_usage_logs(): void
    {
        $this->setPeriod(true);
        $demo = $this->makeUser(true);
        $other = $this->makeUser(false);
        $this->seedJunk($demo);
        $this->seedJunk($other);
        AiUsageLog::create([
            'user_id' => $demo->id,
            'model_name' => 'test-model',
            'purpose' => '企業研究',
            'used_at' => now(),
        ]);

        $this->artisan('shuport:reset-demo-data')->assertExitCode(0);

        // 体験用: 初期データ（企業2・予定3・タスク2・マイページ）へ戻る
        $this->assertSame(2, Company::where('user_id', $demo->id)->count());
        $this->assertSame(3, Event::where('user_id', $demo->id)->count());
        $this->assertSame(2, Task::where('user_id', $demo->id)->count());
        $this->assertSame(
            'サンプル大学',
            UserProfile::find($demo->id)->academic_background[0]['school_name'],
        );
        $this->assertDatabaseMissing('companies', ['company_name' => '消えるはずの企業', 'user_id' => $demo->id]);

        // AI の利用記録は消さない
        $this->assertSame(1, AiUsageLog::where('user_id', $demo->id)->count());

        // 通常の利用者は手つかず
        $this->assertSame(1, Company::where('user_id', $other->id)->count());
        $this->assertSame('消えるはず', UserProfile::find($other->id)->self_pr);
    }

    public function test_does_nothing_outside_the_demo_period(): void
    {
        $this->setPeriod(false);
        $demo = $this->makeUser(true);
        Company::create([
            'user_id' => $demo->id,
            'company_name' => '残るはずの企業',
            'normalized_company_name' => '残るはずの企業',
            'industry' => 'その他',
            'selection_status' => '検討中',
        ]);

        $this->artisan('shuport:reset-demo-data')->assertExitCode(0);

        $this->assertSame(1, Company::where('user_id', $demo->id)->count());
        $this->assertDatabaseHas('companies', ['company_name' => '残るはずの企業']);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->setPeriod(true);
        $demo = $this->makeUser(true);

        $this->artisan('shuport:reset-demo-data')->assertExitCode(0);
        $this->artisan('shuport:reset-demo-data')->assertExitCode(0);

        $this->assertSame(2, Company::where('user_id', $demo->id)->count());
        $this->assertSame(2, Task::where('user_id', $demo->id)->count());
    }
}
