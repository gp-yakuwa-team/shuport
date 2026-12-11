<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\EntrySheet;
use App\Models\EsAnswer;
use App\Models\Event;
use App\Models\SelectionStatusHistory;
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
 * API-44（仮）面接準備カード（設計追記案 4.13 v0.1 機能⑥）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックして認証済みリクエストを再現する。
 * 含めない情報（決定 D-32 案）: 採用サイトログイン情報・マイページの補足項目・AI 初案。
 */
class InterviewCardApiTest extends TestCase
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
        Schema::create('companies', function (Blueprint $table): void {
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
            $table->timestampTz('research_generated_at')->nullable();
            $table->timestampTz('topics_fetched_at')->nullable();
            $table->text('search_suggestions_html')->nullable();
            $table->string('research_stage')->nullable();
            $table->jsonb('source_links')->nullable();
            $table->jsonb('topics_source_links')->nullable();
            $table->jsonb('research_search_queries')->nullable();
            $table->jsonb('topics_search_queries')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'normalized_company_name']);
        });
        Schema::create('selection_status_histories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->timestampTz('changed_at')->nullable();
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
        Schema::create('entry_sheets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->text('title');
            $table->timestamps();
        });
        Schema::create('es_answers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('entry_sheet_id');
            $table->text('item_type');
            $table->text('question');
            $table->text('answer')->nullable();
            $table->integer('max_chars');
            $table->integer('sort_order');
            $table->text('ai_draft')->nullable();
            $table->timestamps();
        });
        Schema::create('company_login_infos', function (Blueprint $table): void {
            $table->uuid('company_id')->primary();
            $table->text('login_id_encrypted')->nullable();
            $table->text('password_encrypted')->nullable();
            $table->string('url_hint', 20)->nullable();
            $table->text('note')->nullable();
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

    private function makeCompany(string $userId, string $name = '株式会社テスト', bool $withResearch = true): Company
    {
        return Company::create([
            'user_id' => $userId,
            'company_name' => $name,
            'normalized_company_name' => $name,
            'industry' => '商社',
            'selection_status' => '一次面接',
            'research_business_overview' => $withResearch ? '繊維の専門商社' : null,
            'research_strengths' => $withResearch ? '海外販売網' : null,
            'research_weaknesses' => $withResearch ? '国内知名度' : null,
            'research_selection_flow' => $withResearch ? 'ES→面接1回' : null,
            'research_interview_questions' => $withResearch ? 'なぜ商社か' : null,
            'research_latest_topics' => null,
            'research_generated_at' => $withResearch ? CarbonImmutable::now('Asia/Tokyo') : null,
            'source_links' => $withResearch ? [['url' => 'https://example.com']] : null,
        ]);
    }

    public function test_card_returns_all_sections(): void
    {
        $company = $this->makeCompany($this->userId);

        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '一次面接',
            'event_type' => '面接',
            'start_at' => CarbonImmutable::now('Asia/Tokyo')->addDay()->setTime(14, 0),
            'end_at' => CarbonImmutable::now('Asia/Tokyo')->addDay()->setTime(15, 0),
            'meeting_url' => 'https://zoom.example.com/j/1',
            'memo' => '持ち物:学生証',
        ]);

        SelectionStatusHistory::create([
            'company_id' => $company->id,
            'user_id' => $this->userId,
            'from_status' => 'エントリー済み',
            'to_status' => '一次面接',
            'changed_at' => CarbonImmutable::now('Asia/Tokyo')->subDay(),
        ]);

        $sheet = EntrySheet::create([
            'company_id' => $company->id,
            'title' => '本選考',
        ]);
        EsAnswer::create([
            'entry_sheet_id' => $sheet->id,
            'item_type' => '志望動機',
            'question' => '志望動機を教えてください',
            'answer' => '繊維の専門商社だから',
            'max_chars' => 400,
            'sort_order' => 1,
            'ai_draft' => '初案の文章MARK',
        ]);

        Task::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '企業研究を読み直す',
            'due_date' => today()->addDay()->format('Y-m-d'),
        ]);

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.next_event.title', '一次面接');
        $response->assertJsonPath('data.next_event.event_type', '面接');
        $response->assertJsonPath('data.next_event.meeting_url', 'https://zoom.example.com/j/1');
        $response->assertJsonPath('data.next_event.company_name', '株式会社テスト');
        $response->assertJsonPath('data.selection_status', '一次面接');
        $response->assertJsonPath('data.status_history.0.from_status', 'エントリー済み');
        $response->assertJsonPath('data.status_history.0.to_status', '一次面接');
        $response->assertJsonPath('data.research.strengths', '海外販売網');
        $response->assertJsonPath('data.research.interview_questions', 'なぜ商社か');
        $response->assertJsonPath('data.entry_sheets.0.title', '本選考');
        $response->assertJsonPath('data.entry_sheets.0.questions.0.type', 'motivation');
        $response->assertJsonPath('data.entry_sheets.0.questions.0.answer', '繊維の専門商社だから');
        $response->assertJsonPath('data.tasks.0.title', '企業研究を読み直す');
        $response->assertJsonPath('data.tasks.0.due_date', today()->addDay()->format('Y-m-d'));
    }

    public function test_ai_draft_is_not_included(): void
    {
        $company = $this->makeCompany($this->userId);
        $sheet = EntrySheet::create(['company_id' => $company->id, 'title' => '本選考']);
        EsAnswer::create([
            'entry_sheet_id' => $sheet->id,
            'item_type' => '志望動機',
            'question' => '志望動機',
            'answer' => '回答MARK',
            'max_chars' => 400,
            'sort_order' => 1,
            'ai_draft' => '初案MARK',
        ]);

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertOk();
        $this->assertStringNotContainsString('初案MARK', $response->getContent());
        foreach ($response->json('data.entry_sheets.0.questions.0') as $key => $value) {
            $this->assertNotSame('ai_draft', $key);
        }
    }

    public function test_forbidden_sections_are_not_in_response(): void
    {
        $company = $this->makeCompany($this->userId);

        DB::table('company_login_infos')->insert([
            'company_id' => $company->id,
            'login_id_encrypted' => 'LOGIN-ID-MARKER',
            'password_encrypted' => 'PASS-MARKER-123',
            'url_hint' => 'myportal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringNotContainsString('LOGIN-ID-MARKER', $body);
        $this->assertStringNotContainsString('PASS-MARKER-123', $body);
        foreach (['login_info', 'password', 'links', 'free_entries'] as $key) {
            $this->assertArrayNotHasKey($key, $response->json('data'));
        }
    }

    public function test_company_without_research_returns_null_research_but_other_sections(): void
    {
        $company = $this->makeCompany($this->userId, '株式会社サンプル', withResearch: false);

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.research', null);
        $response->assertJsonPath('data.selection_status', '一次面接');
    }

    public function test_company_without_upcoming_event_returns_null_next_event(): void
    {
        $company = $this->makeCompany($this->userId);

        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '前日の説明会',
            'event_type' => '説明会',
            'start_at' => CarbonImmutable::now('Asia/Tokyo')->subDay()->setTime(10, 0),
        ]);

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.next_event', null);
    }

    public function test_next_event_is_the_closest_from_today_start(): void
    {
        $company = $this->makeCompany($this->userId);

        // 前日 23:59 は対象外
        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '前日の予定',
            'event_type' => 'その他',
            'start_at' => CarbonImmutable::now('Asia/Tokyo')->subDay()->setTime(23, 59),
        ]);
        // 今日 00:00（境界値の下限）が最も近い
        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '今日0時の予定',
            'event_type' => 'その他',
            'start_at' => CarbonImmutable::now('Asia/Tokyo')->startOfDay(),
        ]);
        // それ以降の予定は採らない
        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '翌週の予定',
            'event_type' => 'その他',
            'start_at' => CarbonImmutable::now('Asia/Tokyo')->addWeek(),
        ]);

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.next_event.title', '今日0時の予定');
    }

    public function test_javascript_url_is_not_returned_as_link(): void
    {
        $company = $this->makeCompany($this->userId);

        Event::create([
            'user_id' => $this->userId,
            'company_id' => $company->id,
            'title' => '説明会',
            'event_type' => '説明会',
            'start_at' => CarbonImmutable::now('Asia/Tokyo')->addDay(),
            'meeting_url' => 'javascript:alert(1)',
        ]);

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertOk();
        $response->assertJsonPath('data.next_event.meeting_url', null);
    }

    public function test_other_users_company_is_404(): void
    {
        $company = $this->makeCompany($this->otherUserId, '他人の株式会社');

        $response = $this->getJson("/api/v1/companies/{$company->id}/interview-card", $this->headers($this->userId));

        $response->assertStatus(404);
        $response->assertHeader('Content-Type', 'application/problem+json');
        $response->assertJsonPath('status', 404);
    }

    public function test_missing_company_is_404_with_same_response(): void
    {
        $missing = $this->getJson('/api/v1/companies/'.Str::uuid().'/interview-card', $this->headers($this->userId));
        $other = $this->makeCompany($this->otherUserId, '他人の株式会社');
        $foreign = $this->getJson("/api/v1/companies/{$other->id}/interview-card", $this->headers($this->userId));

        $missing->assertStatus(404);
        $foreign->assertStatus(404);

        // 存在しない ID と他人の ID は、detail が同じ 404 の problem+json
        // （instance は RFC 9457 のとおりリクエストのパスなので比べない。SEC-E-005 と同じ検証）
        $this->assertSame($missing->json('title'), $foreign->json('title'));
        $this->assertSame($missing->json('detail'), $foreign->json('detail'));
    }

    public function test_requires_authentication(): void
    {
        $company = $this->makeCompany($this->userId);

        $this->getJson("/api/v1/companies/{$company->id}/interview-card")->assertStatus(401);
    }
}
