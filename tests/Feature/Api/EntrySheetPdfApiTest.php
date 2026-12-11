<?php

namespace Tests\Feature\Api;

use App\Models\EntrySheet;
use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * ES PDF出力（API-26）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックする。
 */
class EntrySheetPdfApiTest extends TestCase
{
    private string $userId;

    private string $otherUserId;

    private string $entrySheetId;

    private string $otherEntrySheetId;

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
            $table->string('industry');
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
            $table->timestamps();
        });

        $this->userId = (string) Str::uuid();
        $this->otherUserId = (string) Str::uuid();
        $companyId = (string) Str::uuid();
        $otherCompanyId = (string) Str::uuid();
        $this->entrySheetId = (string) Str::uuid();
        $this->otherEntrySheetId = (string) Str::uuid();

        foreach ([$this->userId, $this->otherUserId] as $id) {
            DB::table('users')->insert([
                'id' => $id, 'is_demo' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('companies')->insert([
            [
                'id' => $companyId, 'user_id' => $this->userId,
                'company_name' => '株式会社テスト', 'industry' => 'IT・ソフトウェア・通信',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'id' => $otherCompanyId, 'user_id' => $this->otherUserId,
                'company_name' => '株式会社タニン', 'industry' => '商社',
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        DB::table('entry_sheets')->insert([
            [
                'id' => $this->entrySheetId, 'company_id' => $companyId,
                'title' => '本選考用ES', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'id' => $this->otherEntrySheetId, 'company_id' => $otherCompanyId,
                'title' => '他の利用者のES', 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        DB::table('es_answers')->insert([
            [
                'id' => (string) Str::uuid(), 'entry_sheet_id' => $this->entrySheetId,
                'item_type' => '志望動機', 'question' => '当社を志望する理由を教えてください。',
                'answer' => '御社の事業に共感しました。', 'max_chars' => 400, 'sort_order' => 1,
                'ai_draft' => 'AIの初案です。',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(), 'entry_sheet_id' => $this->entrySheetId,
                'item_type' => '自己PR', 'question' => '自己PRをご記入ください。',
                'answer' => null, 'max_chars' => 400, 'sort_order' => 2,
                'ai_draft' => null,
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $verifier = Mockery::mock(JwtVerifier::class);
        $verifier->shouldReceive('verify')->andReturnUsing(
            fn (string $token) => (object) ['sub' => $token]
        );
        $this->app->instance(JwtVerifier::class, $verifier);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insertProfile(array $attributes): void
    {
        DB::table('user_profiles')->insert(array_merge([
            'user_id' => $this->userId,
            'academic_background' => null,
            'has_qualifications' => null,
            'qualifications' => null,
            'created_at' => now(), 'updated_at' => now(),
        ], $attributes));
    }

    /**
     * API-26 を呼び、PDF 用のビューに渡されたデータを受け取る。
     *
     * @return array<string, mixed>
     */
    private function requestPdfViewData(): array
    {
        $data = [];
        View::creator('entry-sheets.pdf', function ($view) use (&$data): void {
            $data = $view->getData();
        });

        $this->get(
            '/api/v1/entry-sheets/'.$this->entrySheetId.'/pdf',
            $this->headers($this->userId)
        )->assertOk()->assertHeader('Content-Type', 'application/pdf');

        return $data;
    }

    /**
     * PDF 用のビューの個人情報欄（table.profile）の中身を返す。
     *
     * @param  array<string, mixed>  $data
     */
    private function profileTableHtml(array $data): string
    {
        $html = view('entry-sheets.pdf', $data)->render();
        $this->assertSame(1, preg_match('/<table class="profile">(.*?)<\/table>/s', $html, $matches));

        return $matches[1];
    }

    private function headers(string $userId): array
    {
        return ['Authorization' => 'Bearer '.$userId];
    }

    public function test_pdf_returns_pdf_with_filename(): void
    {
        $response = $this->get(
            '/api/v1/entry-sheets/'.$this->entrySheetId.'/pdf',
            $this->headers($this->userId)
        );

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');

        // ファイル名は「{企業名}_{ES名}.pdf」。画面は Content-Disposition の
        // filename*（RFC 5987）を読むため、その形で返ることを確かめる
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString(
            "filename*=utf-8''".rawurlencode('株式会社テスト_本選考用ES.pdf'),
            $disposition
        );

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_pdf_filename_replaces_characters_not_allowed_in_filenames(): void
    {
        $companyId = (string) Str::uuid();
        $entrySheetId = (string) Str::uuid();

        DB::table('companies')->insert([
            'id' => $companyId, 'user_id' => $this->userId,
            'company_name' => '株式会社/テスト:商事', 'industry' => '商社',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('entry_sheets')->insert([
            'id' => $entrySheetId, 'company_id' => $companyId,
            'title' => '本選考*ES?', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get(
            '/api/v1/entry-sheets/'.$entrySheetId.'/pdf',
            $this->headers($this->userId)
        );

        $response->assertOk();

        // ファイル名に使えない文字は「_」に置き換える（画面詳細 v0.4 5.1）
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString(
            "filename*=utf-8''".rawurlencode('株式会社_テスト_商事_本選考_ES_.pdf'),
            $disposition
        );
    }

    public function test_pdf_layout_has_blank_profile_fields_and_char_counts(): void
    {
        $entrySheet = EntrySheet::with(['company', 'answers'])->findOrFail($this->entrySheetId);
        $html = view('entry-sheets.pdf', [
            'entrySheet' => $entrySheet,
            'educationLines' => [],
            'qualificationLines' => [],
        ])->render();

        $this->assertStringContainsString('エントリーシート', $html);
        $this->assertStringContainsString('株式会社テスト', $html);
        // ES名は利用者が ES を見分けるための名前なので、PDF には出さない（ファイル名には使う）
        $this->assertStringNotContainsString('本選考用ES', $html);

        // 個人情報の欄は見出しだけを置き、値は空欄で出す
        $this->assertSame(1, preg_match('/<table class="profile">(.*?)<\/table>/s', $html, $matches));
        foreach (['ふりがな', '氏名', '生年月日', '性別', '住所', '電話番号', 'メールアドレス', '学歴', '資格'] as $label) {
            $this->assertStringContainsString('>'.$label.'</th>', $matches[1]);
        }
        $this->assertSame(0, preg_match('/<td[^>]*>\s*[^<\s]/u', $matches[1]));

        // 設問の見出しの右に「回答の文字数 / 最大文字数」を出す。AI の初案は出さない
        $this->assertStringContainsString('13 / 400文字', $html);
        $this->assertStringContainsString('0 / 400文字', $html);
        $this->assertStringNotContainsString('AIの初案です。', $html);
    }

    public function test_pdf_shows_education_and_qualifications_from_mypage(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');
        $this->insertProfile([
            'academic_background' => json_encode([
                ['school_name' => 'テスト高等学校', 'department' => '', 'enrollment_ym' => '2019-04', 'graduation_ym' => '2022-03'],
                ['school_name' => 'テスト大学', 'department' => '経済学部 経済学科', 'enrollment_ym' => '', 'graduation_ym' => '2026-12'],
                ['school_name' => '<b>大学院</b>', 'department' => null, 'enrollment_ym' => null, 'graduation_ym' => '2029-03'],
            ]),
            'has_qualifications' => true,
            'qualifications' => json_encode([
                ['name' => '基本情報技術者', 'acquired_ym' => '2024-10'],
                ['name' => 'TOEIC 800点', 'acquired_ym' => ''],
            ]),
        ]);

        $data = $this->requestPdfViewData();

        // 学歴は1件1行、登録順。入学年月が空なら入学の行を出さない。出力した月と同じか後なら「卒業見込」
        $this->assertSame([
            '2019年4月　テスト高等学校 入学',
            '2022年3月　テスト高等学校 卒業',
            '2026年12月　テスト大学 経済学部 経済学科 卒業見込',
            '2029年3月　<b>大学院</b> 卒業見込',
        ], $data['educationLines']);
        // 資格は「{年}年{月}月　{資格名}」。取得年月が空なら資格名だけ
        $this->assertSame([
            '2024年10月　基本情報技術者',
            'TOEIC 800点',
        ], $data['qualificationLines']);

        $profileHtml = $this->profileTableHtml($data);
        // 1件を1行にし、行の間に線を引く（最後の行には引かない）
        $this->assertStringContainsString('<div class="profile-line">2019年4月　テスト高等学校 入学</div>', $profileHtml);
        $this->assertStringContainsString('<div class="profile-line last">2029年3月　&lt;b&gt;大学院&lt;/b&gt; 卒業見込</div>', $profileHtml);
        $this->assertStringContainsString('<div class="profile-line">2024年10月　基本情報技術者</div>', $profileHtml);
        $this->assertStringContainsString('<div class="profile-line last">TOEIC 800点</div>', $profileHtml);
        // 値はエスケープして出す
        $this->assertStringContainsString('&lt;b&gt;大学院&lt;/b&gt;', $profileHtml);
        $this->assertStringNotContainsString('<b>大学院</b>', $profileHtml);
        // 学歴・資格以外の欄は空欄のまま
        $this->assertSame(0, preg_match('/<td(?![^>]*profile-lines)[^>]*>\s*[^<\s]/u', $profileHtml));
    }

    public function test_pdf_without_mypage_is_output_with_blank_education_and_qualifications(): void
    {
        // マイページが未登録でも、必須の確認はせずに 200 で出力する（詳細設計書 v9 API-26）
        $data = $this->requestPdfViewData();

        $this->assertSame([], $data['educationLines']);
        $this->assertSame([], $data['qualificationLines']);
        $this->assertSame(0, preg_match('/<td[^>]*>\s*[^<\s]/u', $this->profileTableHtml($data)));
    }

    public function test_pdf_does_not_show_qualifications_unless_has_qualifications_is_true(): void
    {
        $qualifications = json_encode([['name' => '基本情報技術者', 'acquired_ym' => '2024-10']]);

        foreach ([false, null] as $hasQualifications) {
            DB::table('user_profiles')->delete();
            $this->insertProfile([
                'academic_background' => json_encode([]),
                'has_qualifications' => $hasQualifications,
                'qualifications' => $qualifications,
            ]);

            $data = $this->requestPdfViewData();

            $this->assertSame([], $data['educationLines']);
            $this->assertSame([], $data['qualificationLines']);
        }
    }

    public function test_pdf_for_other_users_entry_sheet_is_404(): void
    {
        $this->get(
            '/api/v1/entry-sheets/'.$this->otherEntrySheetId.'/pdf',
            $this->headers($this->userId)
        )->assertStatus(404);
    }

    public function test_pdf_for_missing_entry_sheet_is_404(): void
    {
        $this->get(
            '/api/v1/entry-sheets/'.Str::uuid().'/pdf',
            $this->headers($this->userId)
        )->assertStatus(404);
    }

    public function test_pdf_requires_authentication(): void
    {
        $this->get('/api/v1/entry-sheets/'.$this->entrySheetId.'/pdf')->assertStatus(401);
    }
}
