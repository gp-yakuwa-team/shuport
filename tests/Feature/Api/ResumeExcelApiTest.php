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
                    $values[$cell->getCoordinate()] = $value;
                }
            }
        }

        return array_values($values);
    }

    /**
     * 文字の入ったセル（座標 => 値）。
     *
     * @return array<string, string>
     */
    private function filledCells(Worksheet $sheet): array
    {
        $values = [];
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $value = $cell->getValue();
                if ($value !== null && $value !== '') {
                    $values[$cell->getCoordinate()] = (string) $value;
                }
            }
        }

        return $values;
    }

    private function templateSheet(): Worksheet
    {
        return IOFactory::load(resource_path('templates/rirekisho_template.xlsx'))->getActiveSheet();
    }

    /**
     * @return list<array{school_name: string, department: string, enrollment_ym: string, graduation_ym: string}>
     */
    private function schools(int $count): array
    {
        return array_map(fn (int $i) => [
            'school_name' => "第{$i}学校",
            'department' => '',
            'enrollment_ym' => '2010-04',
            'graduation_ym' => '2011-03',
        ], range(1, $count));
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
        $this->assertContains('学　歴・職　歴（各別にまとめて書く）', $values);
        $this->assertContains('　志望の動機、特技、好きな学科、アピールポイントなど', $values);
        // 様式例に足したメールアドレスの欄（現住所の下）。書く所は空欄
        $this->assertSame(' メールアドレス', $sheet->getCell('B17')->getValue());
        $this->assertSame('D17:I17', (string) $sheet->getCell('D17')->getMergeRange());
        $this->assertSame('', (string) $sheet->getCell('D17')->getValue());
    }

    public function test_personal_fields_are_completely_blank(): void
    {
        // 学歴・資格・自己PR が無ければ、入っている文字はひな形の見出しと注記だけになる
        $this->assertSame($this->filledCells($this->templateSheet()), $this->filledCells($this->fetchSheet()));
    }

    public function test_uses_the_template_layout_and_print_settings(): void
    {
        $template = $this->templateSheet();
        $sheet = $this->fetchSheet();

        // 結合・行の高さ・列の幅は、ひな形のまま
        $this->assertSame(array_keys($template->getMergeCells()), array_keys($sheet->getMergeCells()));
        for ($row = 1; $row <= $template->getHighestRow(); $row++) {
            $this->assertSame(
                $template->getRowDimension($row)->getRowHeight(),
                $sheet->getRowDimension($row)->getRowHeight(),
                "行 {$row} の高さ"
            );
        }
        foreach (range('A', 'Q') as $column) {
            $this->assertSame(
                $template->getColumnDimension($column)->getWidth(),
                $sheet->getColumnDimension($column)->getWidth(),
                "列 {$column} の幅"
            );
        }

        // A3 横の1枚に収める（ひな形の印刷設定）
        $setup = $sheet->getPageSetup();
        $this->assertSame(PageSetup::PAPERSIZE_A3, $setup->getPaperSize());
        $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $setup->getOrientation());
        $this->assertTrue($setup->getFitToPage());
        $this->assertSame(1, $setup->getFitToWidth());
        $this->assertSame(1, $setup->getFitToHeight());
        $this->assertSame([], $sheet->getRowBreaks());
        $margins = $sheet->getPageMargins();
        $templateMargins = $template->getPageMargins();
        $this->assertEqualsWithDelta($templateMargins->getTop(), $margins->getTop(), 0.0001);
        $this->assertEqualsWithDelta($templateMargins->getLeft(), $margins->getLeft(), 0.0001);
    }

    public function test_keeps_the_photo_box_of_the_template(): void
    {
        $response = $this->get('/api/v1/resume/excel', $this->headers());
        $path = tempnam(sys_get_temp_dir(), 'resume').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $drawing = (string) $zip->getFromName('xl/drawings/drawing1.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('写真をはる位置', $drawing);
    }

    public function test_values_are_written_in_the_fixed_cells(): void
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
        $this->assertSame('2023', $sheet->getCell('B27')->getValue());
        $this->assertSame('4', $sheet->getCell('C27')->getValue());
        $this->assertSame('大阪情報大学 情報学部 入学', $sheet->getCell('D27')->getValue());
        $this->assertSame('2027', $sheet->getCell('B29')->getValue());
        $this->assertSame('3', $sheet->getCell('C29')->getValue());
        $this->assertSame('大阪情報大学 情報学部 卒業見込', $sheet->getCell('D29')->getValue());
        $this->assertSame('2025', $sheet->getCell('L19')->getValue());
        $this->assertSame('10', $sheet->getCell('M19')->getValue());
        $this->assertSame('基本情報技術者試験', $sheet->getCell('N19')->getValue());
        $this->assertSame('粘り強く取り組みます。', $sheet->getCell('L34')->getValue());

        // 値はすべて文字列型・表示形式は文字列。長い内容はセルに収まるように縮小する
        foreach (['B27', 'C27', 'D27', 'L19', 'M19', 'N19', 'L34'] as $coordinate) {
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell($coordinate)->getDataType());
            $this->assertSame('@', $sheet->getStyle($coordinate)->getNumberFormat()->getFormatCode());
        }
        // 空欄（氏名など）も含めて、全セルの表示形式が文字列
        for ($row = 1; $row <= $sheet->getHighestRow(); $row++) {
            foreach (range('A', 'Q') as $column) {
                $this->assertSame('@', $sheet->getStyle($column.$row)->getNumberFormat()->getFormatCode(), $column.$row);
            }
        }
        $this->assertTrue($sheet->getStyle('D27')->getAlignment()->getShrinkToFit());
        $this->assertTrue($sheet->getStyle('N19')->getAlignment()->getShrinkToFit());

        // 入れたセル以外は、ひな形のまま
        $expected = $this->filledCells($this->templateSheet()) + [
            'B27' => '2023', 'C27' => '4', 'D27' => '大阪情報大学 情報学部 入学',
            'B29' => '2027', 'C29' => '3', 'D29' => '大阪情報大学 情報学部 卒業見込',
            'L19' => '2025', 'M19' => '10', 'N19' => '基本情報技術者試験',
            'L34' => '粘り強く取り組みます。',
        ];
        $actual = $this->filledCells($sheet);
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    public function test_education_over_fifteen_lines_continues_on_the_right_half(): void
    {
        // 8校 × 入学・卒業 = 16行
        $this->putProfile(['academic_background' => json_encode($this->schools(8))]);

        $sheet = $this->fetchSheet();
        // 左は15行まで（最後は D50）。16行目は右の「学歴・職歴」の先頭（N4）に入る
        $this->assertSame('第8学校 入学', $sheet->getCell('D50')->getValue());
        $this->assertSame('2011', $sheet->getCell('L4')->getValue());
        $this->assertSame('3', $sheet->getCell('M4')->getValue());
        $this->assertSame('第8学校 卒業', $sheet->getCell('N4')->getValue());
        $this->assertSame('', (string) $sheet->getCell('N6')->getValue());
    }

    public function test_education_of_fifteen_lines_has_no_continuation(): void
    {
        // 入学年月の無い1校 + 7校 × 入学・卒業 = 15行
        $schools = $this->schools(8);
        $schools[0]['enrollment_ym'] = '';
        $this->putProfile(['academic_background' => json_encode($schools)]);

        $sheet = $this->fetchSheet();
        $this->assertSame('第8学校 卒業', $sheet->getCell('D50')->getValue());
        $this->assertSame('', (string) $sheet->getCell('N4')->getValue());
    }

    public function test_education_over_all_rows_is_joined_in_the_last_row(): void
    {
        // 12校 × 入学・卒業 = 24行（左15行 + 右7行 = 22行を超える）
        $this->putProfile(['academic_background' => json_encode($this->schools(12))]);

        $sheet = $this->fetchSheet();
        $this->assertSame('第11学校 入学', $sheet->getCell('N12')->getValue());
        // 最後の行（N14）に、残りの3行分を「、」でつないで入れる。年月は空
        $this->assertSame('第11学校 卒業、第12学校 入学、第12学校 卒業', $sheet->getCell('N14')->getValue());
        $this->assertSame('', (string) $sheet->getCell('L14')->getValue());
        $this->assertSame('', (string) $sheet->getCell('M14')->getValue());
    }

    public function test_qualifications_are_fixed_to_six_rows(): void
    {
        $this->putProfile([
            'has_qualifications' => true,
            'qualifications' => json_encode(array_map(fn (int $i) => [
                'name' => "資格{$i}",
                'acquired_ym' => '2024-0'.$i,
            ], range(1, 8))),
        ]);

        $sheet = $this->fetchSheet();
        foreach ([19 => '資格1', 22 => '資格2', 23 => '資格3', 26 => '資格4', 28 => '資格5'] as $row => $name) {
            $this->assertSame($name, $sheet->getCell("N{$row}")->getValue());
        }
        // 7件以上は、6行目（N30）に6件目以降を「、」でつないで入れる。年月は空
        $this->assertSame('資格6、資格7、資格8', $sheet->getCell('N30')->getValue());
        $this->assertSame('', (string) $sheet->getCell('L30')->getValue());
        // 本人希望記入欄などには入らない
        $this->assertSame([], array_values(array_filter(
            $this->allValues($sheet),
            fn (string $value) => str_starts_with($value, '資格') && ! in_array($value, ['資格1', '資格2', '資格3', '資格4', '資格5', '資格6、資格7、資格8'], true)
        )));
    }

    #[DataProvider('longSelfPrs')]
    public function test_long_self_pr_fits_in_its_box(string $selfPr): void
    {
        $this->putProfile(['self_pr' => $selfPr]);

        $sheet = $this->fetchSheet();
        $text = (string) $sheet->getCell('L34')->getValue();
        $this->assertSame('L34:P43', (string) $sheet->getCell('L34')->getMergeRange());

        // 文字はどれも消さない（改行が多すぎるときだけ、改行を全角の空白に置き換える）
        $this->assertSame(
            str_replace(["\n", '　'], '', $selfPr),
            str_replace(["\n", '　'], '', $text)
        );

        $height = 0.0;
        for ($row = 34; $row <= 43; $row++) {
            $height += $sheet->getRowDimension($row)->getRowHeight();
        }
        $fontSize = (int) $sheet->getStyle('L34')->getFont()->getSize();
        $this->assertGreaterThanOrEqual(6, $fontSize);
        $this->assertLessThanOrEqual(10, $fontSize);
        $this->assertTrue($sheet->getStyle('L34')->getAlignment()->getWrapText());
        // 欄の幅（約 460pt）で折り返したときの行数が、全部入る
        $lines = 0;
        foreach (explode("\n", $text) as $paragraph) {
            $lines += max(1, (int) ceil(mb_strlen($paragraph) / intdiv(460, $fontSize)));
        }
        $this->assertLessThanOrEqual($height, $lines * $fontSize * 1.3);
    }

    public function test_short_self_pr_keeps_the_template_font_size(): void
    {
        $this->putProfile(['self_pr' => '粘り強く取り組みます。']);

        $this->assertSame(10.0, (float) $this->fetchSheet()->getStyle('L34')->getFont()->getSize());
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
