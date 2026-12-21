<?php

namespace Tests\Browser;

use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * 画面テスト（Laravel Dusk）の共通土台。
 *
 * 認証は Supabase Auth が担うため、手元では実ログイン（Supabase への
 * メール・パスワード送信）を通せない。代わりに、既存の画面確認
 * （スクリーンショット撮影）と同じく、ログイン済みセッションを
 * ブラウザの localStorage に入れて「ログイン後の状態」を再現する。
 * トークンは JwtVerifier の対称鍵（HS256）予備経路で検証できるよう、
 * テスト専用の鍵（SUPABASE_JWT_SECRET）で署名する。Supabase の URL は
 * 接続を即座に断られるローカルのポートに向けてあり、JWKS の取得が
 * 失敗して予備経路に倒れる。
 *
 * DB はサーバー（artisan serve）とテストで同じ SQLite ファイル
 * （database/dusk.sqlite）を共有する。本番の migration は PostgreSQL
 * 専用の文を含むため流用せず、既存の API テストと同じく、対象画面に
 * 要る表だけをここで作る。
 */
abstract class BrowserTestCase extends DuskTestCase
{
    protected string $userId = '11111111-1111-4111-8111-111111111111';

    protected string $companyId = '22222222-2222-4222-8222-222222222222';

    protected string $secondCompanyId = '33333333-3333-4333-8333-333333333333';

    protected string $entrySheetId = '44444444-4444-4444-8444-444444444444';

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetDatabase();
        $this->seedData();
    }

    /**
     * SQLite ファイルを作り直し、対象画面に要る表だけを用意する。
     * 表の形は既存の API テスト（CompanyListApiTest など）と同じ。
     */
    private function resetDatabase(): void
    {
        $path = base_path((string) config('database.connections.sqlite.database'));
        DB::disconnect('sqlite');
        if (file_exists($path)) {
            unlink($path);
        }
        touch($path);
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('line_user_id')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
        Schema::create('app_states', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
            $table->timestamp('updated_at')->nullable();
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
            $table->timestamp('research_generated_at')->nullable();
            $table->text('search_suggestions_html')->nullable();
            $table->json('source_links')->nullable();
            $table->string('research_stage')->nullable();
            $table->json('research_search_queries')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'normalized_company_name']);
        });
        Schema::create('company_login_infos', function (Blueprint $table) {
            $table->uuid('company_id')->primary();
            $table->text('login_url')->nullable();
            $table->text('login_id_encrypted')->nullable();
            $table->text('password_encrypted')->nullable();
        });
        Schema::create('selection_status_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->timestamp('changed_at')->useCurrent();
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
        Schema::create('entry_sheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('company_id');
            $table->string('title');
            $table->timestamps();
        });
        Schema::create('es_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('entry_sheet_id');
            $table->string('item_type');
            $table->text('question');
            $table->text('answer')->nullable();
            $table->integer('max_chars');
            $table->integer('sort_order');
            $table->text('ai_draft')->nullable();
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
    }

    /**
     * 確認用の利用者・企業・予定・ES を入れる。
     */
    private function seedData(): void
    {
        DB::table('users')->insert([
            'id' => $this->userId,
            'is_demo' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2社は入れる項目が違うため、1社ずつ入れる（まとめて入れると項目数が合わない）
        DB::table('companies')->insert([
            [
                'id' => $this->companyId,
                'user_id' => $this->userId,
                'company_name' => 'Dusk確認工業株式会社',
                'normalized_company_name' => 'dusk確認工業',
                'industry' => 'IT・情報通信',
                'selection_status' => '一次面接',
                'job_info_text' => '募集要項の確認用テキストです。',
                'research_business_overview' => 'Dusk確認用の事業概要です。産業機械の開発と保守を行っています。',
                'research_strengths' => '・自社製品を持つ',
                'research_weaknesses' => '・知名度は高くない',
                'research_selection_flow' => '書類選考 → 一次面接 → 最終面接 → 内定',
                'research_interview_questions' => '質問：志望動機を教えてください',
                'research_generated_at' => now(),
                'source_links' => json_encode([['title' => '公式サイト', 'url' => 'https://example.com']]),
                'created_at' => now()->subDays(9),
                'updated_at' => now()->subDays(1),
            ],
        ]);
        DB::table('companies')->insert([
            [
                'id' => $this->secondCompanyId,
                'user_id' => $this->userId,
                'company_name' => 'Dusk確認商事株式会社',
                'normalized_company_name' => 'dusk確認商事',
                'industry' => '商社',
                'selection_status' => '検討中',
                'created_at' => now()->subDays(5),
                'updated_at' => now()->subDays(2),
            ],
        ]);

        DB::table('selection_status_histories')->insert([
            [
                'id' => (string) Str::uuid(),
                'company_id' => $this->companyId,
                'from_status' => null,
                'to_status' => '検討中',
                'changed_at' => now()->subDays(9),
            ],
            [
                'id' => (string) Str::uuid(),
                'company_id' => $this->companyId,
                'from_status' => '検討中',
                'to_status' => '一次面接',
                'changed_at' => now()->subDays(1),
            ],
        ]);

        // 今月の10日から3日間にまたがる予定（カレンダーの月表示の確認用）
        $start = now()->startOfMonth()->addDays(9)->setTime(10, 0);
        DB::table('events')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $this->userId,
            'company_id' => $this->companyId,
            'company_name' => 'Dusk確認工業株式会社',
            'title' => 'Dusk確認 合宿選考',
            'event_type' => '面接',
            'start_at' => $start,
            'end_at' => $start->copy()->addDays(2)->setTime(12, 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('entry_sheets')->insert([
            'id' => $this->entrySheetId,
            'company_id' => $this->companyId,
            'title' => '本選考用ES',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('es_answers')->insert([
            [
                'id' => (string) Str::uuid(),
                'entry_sheet_id' => $this->entrySheetId,
                'item_type' => '志望動機',
                'question' => '当社を志望する理由を教えてください。',
                'answer' => '御社の事業に共感しました。',
                'max_chars' => 400,
                'sort_order' => 1,
                'ai_draft' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'entry_sheet_id' => $this->entrySheetId,
                'item_type' => '自己PR',
                'question' => '自己PRをご記入ください。',
                'answer' => null,
                'max_chars' => 400,
                'sort_order' => 2,
                'ai_draft' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('user_profiles')->insert([
            'user_id' => $this->userId,
            'academic_background' => json_encode([
                ['school_name' => 'Dusk確認大学', 'department' => '情報学部', 'enrollment_ym' => '2023-04', 'graduation_ym' => '2027-03'],
            ]),
            'has_qualifications' => false,
            'qualifications' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * テスト専用の鍵で署名したアクセストークン（HS256）。
     * JwtVerifier の予備経路で検証される。
     */
    protected function accessToken(): string
    {
        $now = time();

        return JWT::encode([
            'sub' => $this->userId,
            'email' => 'dusk@example.com',
            'role' => 'authenticated',
            'aud' => 'authenticated',
            'iss' => rtrim((string) config('supabase.url'), '/').'/auth/v1',
            'iat' => $now,
            'exp' => $now + 60 * 60 * 24 * 365,
            'session_id' => (string) Str::uuid(),
            'app_metadata' => ['provider' => 'email'],
            'user_metadata' => ['name' => 'Dusk確認'],
        ], (string) config('supabase.jwt_secret'), 'HS256');
    }

    /**
     * ログイン済みセッションを localStorage に入れる。
     * supabase-js の保存キーは URL のホスト名の先頭から決まる。
     */
    protected function signIn(Browser $browser): void
    {
        $host = (string) parse_url((string) config('supabase.url'), PHP_URL_HOST);
        $storageKey = 'sb-'.explode('.', $host)[0].'-auth-token';

        $session = [
            'access_token' => $this->accessToken(),
            'token_type' => 'bearer',
            'expires_in' => 60 * 60 * 24 * 365,
            'expires_at' => time() + 60 * 60 * 24 * 365,
            'refresh_token' => 'dusk-refresh-token',
            'user' => [
                'id' => $this->userId,
                'aud' => 'authenticated',
                'role' => 'authenticated',
                'email' => 'dusk@example.com',
                'app_metadata' => ['provider' => 'email'],
                'user_metadata' => ['name' => 'Dusk確認'],
                'created_at' => '2026-01-01T00:00:00Z',
            ],
        ];

        $browser->visit('/login')
            ->script('localStorage.setItem('
                .json_encode($storageKey).', '
                .json_encode(json_encode($session))
                .');');
    }
}
