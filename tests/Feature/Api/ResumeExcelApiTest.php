<?php

namespace Tests\Feature\Api;

use App\Support\Supabase\JwtVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/**
 * 履歴書Excel出力（API-27）の検証。
 * SQLite に必要最小限の表を作り、JwtVerifier をモックする。
 */
class ResumeExcelApiTest extends TestCase
{
    private string $userId;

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

        $this->userId = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $this->userId, 'is_demo' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $verifier = Mockery::mock(JwtVerifier::class);
        $verifier->shouldReceive('verify')->andReturnUsing(
            fn (string $token) => (object) ['sub' => $token]
        );
        $this->app->instance(JwtVerifier::class, $verifier);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->userId];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function putProfile(array $attributes): void
    {
        DB::table('user_profiles')->insert(array_merge([
            'user_id' => $this->userId,
            'created_at' => now(), 'updated_at' => now(),
        ], $attributes));
    }

    private function fetchSheet(): Worksheet
    {
        $response = $this->get('/api/v1/resume/excel', $this->headers());
        $response->assertOk();
        $response->assertHeader(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString(
            'filename*=UTF-8\'\''.rawurlencode('履歴書.xlsx'),
            $disposition
        );

        $path = tempnam(sys_get_temp_dir(), 'resume').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        return $sheet;
    }

    /**
     * @return list<string>
     */
    private function allValues(Worksheet $sheet): array
    {
        $values = [];
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $value = $cell->getValue();
                if (is_string($value) && $value !== '') {
                    $values[] = $value;
                }
            }
        }

        return $values;
    }

    public function test_excel_contains_profile_contents(): void
    {
        $this->putProfile([
            'academic_background' => json_encode([[
                'school_name' => '大阪情報大学',
                'department' => '情報学部',
                'enrollment_ym' => '2023-04',
                'graduation_ym' => '2027-03',
            ]]),
            'has_qualifications' => true,
            'qualifications' => json_encode([[
                'name' => '基本情報技術者試験',
                'acquired_ym' => '2025-10',
            ]]),
            'self_pr' => '粘り強く取り組みます。',
        ]);

        $sheet = $this->fetchSheet();
        $this->assertSame('履歴書', $sheet->getTitle());

        $values = $this->allValues($sheet);
        $joined = implode("\n", $values);
        $this->assertStringContainsString('大阪情報大学 情報学部 入学', $joined);
        $this->assertStringContainsString('大阪情報大学 情報学部 卒業見込', $joined);
        $this->assertStringContainsString('基本情報技術者試験', $joined);
        $this->assertStringContainsString('粘り強く取り組みます。', $joined);
        // 年月の列（年・月は文字列で分かれて入る）
        $this->assertContains('2023', $values);
        $this->assertContains('4', $values);
        $this->assertContains('2027', $values);
        $this->assertContains('3', $values);
    }

    public function test_education_omits_empty_parts(): void
    {
        $this->putProfile([
            'academic_background' => json_encode([[
                'school_name' => '大津高校',
                'department' => '',
                'enrollment_ym' => '',
                'graduation_ym' => '2020-03',
            ]]),
            'has_qualifications' => false,
            'qualifications' => json_encode([]),
            'self_pr' => '自己PRです。',
        ]);

        $values = $this->allValues($this->fetchSheet());
        $joined = implode("\n", $values);
        // 学部学科が空なら学校名だけ、入学年月が空なら入学の行は出ない
        $this->assertStringContainsString('大津高校 卒業', $joined);
        $this->assertStringNotContainsString('入学', $joined);
    }

    public function test_no_qualifications_when_declared_none(): void
    {
        $this->putProfile([
            'academic_background' => json_encode([]),
            'has_qualifications' => false,
            'qualifications' => json_encode([[
                'name' => '残っている資格',
                'acquired_ym' => '2024-01',
            ]]),
            'self_pr' => '自己PRです。',
        ]);

        $joined = implode("\n", $this->allValues($this->fetchSheet()));
        $this->assertStringNotContainsString('残っている資格', $joined);
    }

    public function test_formula_like_values_are_written_as_strings(): void
    {
        $this->putProfile([
            'academic_background' => json_encode([]),
            'has_qualifications' => true,
            'qualifications' => json_encode([]),
            'self_pr' => '=1+1',
        ]);

        $sheet = $this->fetchSheet();
        $found = null;
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ($cell->getValue() === '=1+1') {
                    $found = $cell;
                }
            }
        }
        $this->assertNotNull($found);
        $this->assertSame(DataType::TYPE_STRING, $found->getDataType());
    }

    public function test_excel_without_profile_returns_blank_resume(): void
    {
        $sheet = $this->fetchSheet();
        $this->assertSame('履歴書', $sheet->getTitle());
        $values = $this->allValues($sheet);
        $this->assertContains('学歴', $values);
        $this->assertContains('自己PR', $values);
    }

    public function test_excel_requires_authentication(): void
    {
        $this->get('/api/v1/resume/excel')->assertUnauthorized();
    }
}
