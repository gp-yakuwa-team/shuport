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
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * 左半分（A〜H列）か右半分（J〜Q列）だけの、文字の入ったセルの値（上の行から順に）。
     *
     * @return list<string>
     */
    private function sideValues(Worksheet $sheet, string $from, string $to): array
    {
        $values = [];
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator($from, $to) as $cell) {
                $value = $cell->getValue();
                if (is_string($value) && $value !== '') {
                    $values[] = $value;
                }
            }
        }

        return $values;
    }

    /**
     * 指定の文字が入ったセルの行番号。
     */
    private function rowOf(Worksheet $sheet, string $column, string $value): ?int
    {
        foreach ($sheet->getRowIterator() as $row) {
            if ($sheet->getCell($column.$row->getRowIndex())->getValue() === $value) {
                return $row->getRowIndex();
            }
        }

        return null;
    }

    /**
     * 本人希望記入欄の下端（右半分）が、学歴の表の下端（左半分。注記のすぐ上）と同じ行になる。
     */
    private function assertBottomsAligned(Worksheet $sheet): void
    {
        $note = $this->rowOf($sheet, 'A', '※「性別」欄：記載は任意です。未記載とすることも可能です。');
        $header = $this->rowOf($sheet, 'J', '本人希望記入欄（特に給料・職種・勤務時間・勤務地・その他についての希望などがあれば記入）');
        $this->assertNotNull($note);
        $this->assertNotNull($header);

        // 本人希望記入欄は、見出しと3行（どれも2行を結合）
        $range = (string) $sheet->getCell('J'.($header + 6))->getMergeRange();
        $this->assertSame($note - 1, (int) substr(explode(':', $range)[1], 1));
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
        $this->assertContains('志望の動機、特技、好きな学科、アピールポイントなど', $values);
    }

    public function test_personal_fields_are_completely_blank(): void
    {
        // 学歴・資格・自己PR が無ければ、入っている文字は見出しと注記だけになる
        $sheet = $this->fetchSheet();
        // 左半分：個人情報の欄・学歴・注記
        $this->assertSame([
            '履　歴　書', '年　　月　　日現在', '写真欄',
            'ふりがな', '氏名', '生年月日', '※性別',
            'ふりがな', '電話番号', '現住所', 'メールアドレス',
            'ふりがな', '電話番号', '※連絡先',
            '年', '月', '学歴',
            '※「性別」欄：記載は任意です。未記載とすることも可能です。',
            '※「連絡先」欄：現住所以外に連絡を希望する場合のみ記入してください。',
        ], $this->sideValues($sheet, 'A', 'H'));
        // 右半分：学歴（続きを書く行）・免許・資格・志望の動機などの欄・本人希望記入欄
        $this->assertSame([
            '年', '月', '学歴',
            '年', '月', '免許・資格',
            '志望の動機、特技、好きな学科、アピールポイントなど',
            '本人希望記入欄（特に給料・職種・勤務時間・勤務地・その他についての希望などがあれば記入）',
        ], $this->sideValues($sheet, 'J', 'Q'));
        // 左右の間の列には何も入れない
        $this->assertSame([], $this->sideValues($sheet, 'I', 'I'));
    }

    public function test_prints_on_one_a4_landscape_sheet(): void
    {
        $sheet = $this->fetchSheet();
        $setup = $sheet->getPageSetup();

        $this->assertSame(PageSetup::PAPERSIZE_A4, $setup->getPaperSize());
        $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $setup->getOrientation());
        $this->assertSame('A1:Q'.$sheet->getHighestRow(), $setup->getPrintArea());

        // 1枚に収まるように縮小し、改ページはしない
        $this->assertTrue($setup->getFitToPage());
        $this->assertSame(1, $setup->getFitToWidth());
        $this->assertSame(1, $setup->getFitToHeight());
        $this->assertSame([], $sheet->getRowBreaks());
        $this->assertSame([], $sheet->getColumnBreaks());

        // 印刷しやすいように、上は下より、左は右より広く空ける
        $margins = $sheet->getPageMargins();
        $this->assertGreaterThan($margins->getBottom(), $margins->getTop());
        $this->assertGreaterThan($margins->getRight(), $margins->getLeft());

        // 右半分の先頭は学歴（6行）、その下に免許・資格。本人希望記入欄の下端は、学歴の表の下端にそろう
        $this->assertSame('学歴', $sheet->getCell('L1')->getValue());
        $this->assertSame('免許・資格', $sheet->getCell('L15')->getValue());
        $this->assertBottomsAligned($sheet);
    }

    public function test_education_over_fifteen_lines_continues_on_the_right_half(): void
    {
        // 8校 × 入学・卒業 = 16行
        $schools = array_map(fn (int $i) => [
            'school_name' => "第{$i}学校",
            'department' => '',
            'enrollment_ym' => '2010-04',
            'graduation_ym' => '2011-03',
        ], range(1, 8));
        $this->putProfile(['academic_background' => json_encode($schools)]);

        $sheet = $this->fetchSheet();
        $values = $this->allValues($sheet);
        $this->assertContains('第8学校 入学', $values);
        $this->assertContains('第8学校 卒業', $values);

        // 左半分は15行まで。16行目は右半分の先頭の学歴の表に入り、その後に免許・資格が続く
        $this->assertNotContains('第8学校 卒業', $this->sideValues($sheet, 'A', 'H'));
        $this->assertSame('学歴', $sheet->getCell('L1')->getValue());
        $this->assertSame('第8学校 卒業', $sheet->getCell('L3')->getValue());
        $this->assertSame('免許・資格', $sheet->getCell('L15')->getValue());
    }

    public function test_education_of_fifteen_lines_has_no_continuation(): void
    {
        // 入学年月の無い1校 + 7校 × 入学・卒業 = 15行
        $schools = array_map(fn (int $i) => [
            'school_name' => "第{$i}学校",
            'department' => '',
            'enrollment_ym' => $i === 1 ? '' : '2010-04',
            'graduation_ym' => '2011-03',
        ], range(1, 8));
        $this->putProfile(['academic_background' => json_encode($schools)]);

        $sheet = $this->fetchSheet();
        $this->assertContains('第8学校 卒業', $this->sideValues($sheet, 'A', 'H'));
        // 右半分の学歴の表は、空の行だけになる
        $this->assertSame('学歴', $sheet->getCell('L1')->getValue());
        $this->assertSame('', (string) $sheet->getCell('L3')->getValue());
    }

    #[DataProvider('longSelfPrs')]
    public function test_long_self_pr_fits_in_its_box(string $selfPr): void
    {
        $this->putProfile(['self_pr' => $selfPr]);

        $sheet = $this->fetchSheet();
        $found = $this->rowOf($sheet, 'J', $selfPr);
        $this->assertNotNull($found);

        // 自己PR の欄は、行を結合して作る。欄の高さは結合した行の高さの合計
        $range = (string) $sheet->getCell("J{$found}")->getMergeRange();
        $this->assertMatchesRegularExpression('/^J\d+:Q\d+$/', $range);
        [, $bottom] = explode(':', $range);
        $height = 0.0;
        for ($row = $found; $row <= (int) substr($bottom, 1); $row++) {
            $height += $sheet->getRowDimension($row)->getRowHeight();
        }
        $fontSize = $sheet->getStyle("J{$found}")->getFont()->getSize();
        $this->assertTrue($sheet->getStyle("J{$found}")->getAlignment()->getWrapText());
        // 欄の幅（約 460pt）で折り返したときの行数が、全部入る
        $lines = 0;
        foreach (explode("\n", $selfPr) as $paragraph) {
            $lines += max(1, (int) ceil(mb_strlen($paragraph) / intdiv(460, (int) $fontSize)));
        }
        $this->assertLessThanOrEqual($height, $lines * $fontSize * 1.3);

        // 長くても、本人希望記入欄の下端は学歴の表の下端より下に伸びない
        $this->assertBottomsAligned($sheet);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function longSelfPrs(): array
    {
        return [
            '1,000字' => [str_repeat('あ', 1000)],
            '改行が多い1,000字以内' => [implode("\n", array_fill(0, 45, '・粘り強く取り組みました'))],
        ];
    }

    public function test_excel_requires_authentication(): void
    {
        $this->get('/api/v1/resume/excel')->assertUnauthorized();
    }
}
