<?php

namespace Tests\Feature\Api;

use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
