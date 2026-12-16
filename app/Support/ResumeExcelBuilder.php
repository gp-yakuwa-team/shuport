<?php

namespace App\Support;

use App\Models\UserProfile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * API-27 履歴書Excel出力の帳票組み立て（基本設計書 v18 4.6 帳票2、
 * 画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.2）。
 *
 * 厚生労働省の履歴書様式例（A3 見開き）を、A4 縦の2ページに組み直した
 * 1シート（シート名「履歴書」）に、マイページの学歴・資格・自己PR だけを
 * 転記する。個人情報の欄と本人希望記入欄は完全な空欄。
 * 値はすべて文字列型で書き込み、表示形式も文字列（@）にして、
 * 先頭が = + - @ の値が数式として解釈されないようにする（セキュリティ設計 4-4）。
 */
class ResumeExcelBuilder
{
    private const FONT = 'ＭＳ 明朝';

    /** 列の幅。合計が A4 縦の印刷できる幅に収まるようにする。 */
    private const COLUMN_WIDTHS = ['A' => 9, 'B' => 5, 'C' => 21, 'D' => 6, 'E' => 8, 'F' => 9, 'G' => 8, 'H' => 16];

    /** 1ページ目の学歴の行数（様式例と同じ）。超えた分だけ2ページ目に続ける。 */
    private const EDUCATION_ROWS_PAGE1 = 15;

    private const QUALIFICATION_ROWS = 6;

    private const LINE_HEIGHT_PAGE1 = 28;

    private const LINE_HEIGHT = 25;

    /** Excel の行の高さの上限（pt）。 */
    private const MAX_ROW_HEIGHT = 409;

    public function build(?UserProfile $profile): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(11);
        $spreadsheet->getDefaultStyle()->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('履歴書');
        $sheet->setShowGridlines(false);
        foreach (self::COLUMN_WIDTHS as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $education = $this->educationLines($profile);
        $continued = array_slice($education, self::EDUCATION_ROWS_PAGE1);

        // 1ページ目
        $row = $this->personalFields($sheet);
        $row = $this->table($sheet, $row, '学歴', array_slice($education, 0, self::EDUCATION_ROWS_PAGE1),
            self::EDUCATION_ROWS_PAGE1, self::LINE_HEIGHT_PAGE1);
        $row = $this->notes($sheet, $row);
        $sheet->setBreak('A'.($row - 1), Worksheet::BREAK_ROW);

        // 2ページ目
        if ($continued !== []) {
            $row = $this->table($sheet, $row, '学歴（続き）', $continued, 0);
        }
        $row = $this->table($sheet, $row, '免許・資格',
            $this->qualificationLines($profile), self::QUALIFICATION_ROWS);
        $row = $this->gap($sheet, $row);
        $row = $this->selfPr($sheet, $row, (string) ($profile->self_pr ?? ''), $continued === [] ? 400 : 250);
        $row = $this->gap($sheet, $row);
        $lastRow = $this->requests($sheet, $row);

        $this->printSettings($sheet, $lastRow);

        return $spreadsheet;
    }

    /**
     * 題・写真欄・個人情報の欄（入力する欄はすべて完全な空欄）。戻り値は次の空き行。
     */
    private function personalFields(Worksheet $sheet): int
    {
        $this->heights($sheet, [1 => 34, 2 => 18, 3 => 62, 4 => 28, 5 => 18, 6 => 46, 7 => 24, 8 => 18, 9 => 46]);

        $sheet->mergeCells('A1:C1');
        $sheet->setCellValue('A1', '履　歴　書');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(20);
        $sheet->mergeCells('D1:F1');
        $sheet->setCellValue('D1', '年　　月　　日現在');
        $sheet->getStyle('D1')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_BOTTOM);

        // 写真欄（枠のみ。縦 40mm・横 30mm ほど）
        $sheet->mergeCells('H1:H3');
        $sheet->setCellValue('H1', '写真欄');
        $sheet->getStyle('H1')->getFont()->setSize(9)->getColor()->setRGB('808080');
        $sheet->getStyle('H1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('H1:H3')->getBorders()->getOutline()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('808080');

        $this->field($sheet, 'A2:B2', 'ふりがな', 'C2:F2');
        $this->field($sheet, 'A3:B3', '氏名', 'C3:F3');
        $sheet->getStyle('C3')->getFont()->setSize(18);
        $this->field($sheet, 'A4:B4', '生年月日', 'C4:F4');
        $this->field($sheet, 'G4', '※性別', 'H4');

        $this->field($sheet, 'A5:B5', 'ふりがな', 'C5:F5');
        $this->field($sheet, 'G5:H5', '電話番号', 'G6:H6');
        $this->field($sheet, 'A6:B6', '現住所', 'C6:F6');
        $this->field($sheet, 'A7:B7', 'メールアドレス', 'C7:H7');
        $sheet->getStyle('A7')->getFont()->setSize(9);
        $this->field($sheet, 'A8:B8', 'ふりがな', 'C8:F8');
        $this->field($sheet, 'G8:H8', '電話番号', 'G9:H9');
        $this->field($sheet, 'A9:B9', '※連絡先', 'C9:F9');

        $this->frame($sheet, 'A2:F3');
        $this->frame($sheet, 'A4:H9');

        return $this->gap($sheet, 10);
    }

    /**
     * 「年・月・内容」の表。行が足りないときは増やす。戻り値は次の空き行。
     *
     * @param  list<array{ym: string, content: string}>  $lines
     */
    private function table(Worksheet $sheet, int $row, string $title, array $lines, int $minRows, int $lineHeight = self::LINE_HEIGHT): int
    {
        $top = $row;
        $this->heights($sheet, [$row => 22]);
        $sheet->mergeCells("C{$row}:H{$row}");
        foreach (['A' => '年', 'B' => '月', 'C' => $title] as $column => $label) {
            $sheet->setCellValue("{$column}{$row}", $label);
        }
        $sheet->getStyle("A{$row}:H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $row++;

        $count = max($minRows, count($lines));
        for ($i = 0; $i < $count; $i++, $row++) {
            $line = $lines[$i] ?? ['ym' => '', 'content' => ''];
            $this->heights($sheet, [$row => $lineHeight]);
            $sheet->mergeCells("C{$row}:H{$row}");

            $matched = preg_match('/^(\d{4})-(\d{2})$/', $line['ym'], $matches) === 1;
            $this->textCell($sheet, "A{$row}", $matched ? $matches[1] : '');
            $this->textCell($sheet, "B{$row}", $matched ? (string) (int) $matches[2] : '');
            $sheet->getStyle("A{$row}:B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $this->textCell($sheet, "C{$row}", $line['content']);
            $style = $sheet->getStyle("C{$row}");
            $style->getAlignment()->setWrapText(true);
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
            // 長い学校名などは、2行に折り返して行の高さに収まる大きさにする
            $width = mb_strwidth($line['content']);
            $style->getFont()->setSize($width <= 60 ? 11 : ($width <= 140 ? 9 : 6));
        }

        $this->grid($sheet, "A{$top}:H".($row - 1));
        $this->frame($sheet, "A{$top}:H".($row - 1));

        return $row;
    }

    private function notes(Worksheet $sheet, int $row): int
    {
        foreach ([
            '※「性別」欄：記載は任意です。未記載とすることも可能です。',
            '※「連絡先」欄：現住所以外に連絡を希望する場合のみ記入してください。',
        ] as $note) {
            $this->heights($sheet, [$row => 12]);
            $sheet->setCellValue("A{$row}", $note);
            $sheet->getStyle("A{$row}")->getFont()->setSize(8);
            $row++;
        }

        return $row;
    }

    /**
     * 自己PR（マイページの self_pr。1,000字まで）。長さに合わせて文字の大きさと
     * 行の高さを決め、途中で切れないようにする。戻り値は次の空き行。
     */
    private function selfPr(Worksheet $sheet, int $row, string $text, int $minHeight): int
    {
        $this->boxHeader($sheet, $row, '自己PR');
        $top = $row++;
        $sheet->mergeCells("A{$row}:H{$row}");
        $this->textCell($sheet, "A{$row}", $text);
        $sheet->getStyle("A{$row}")->getAlignment()
            ->setWrapText(true)
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_TOP);

        $size = 11;
        $height = 0.0;
        // 9pt までは欄の高さに収める。改行が多く、9pt でも行の高さの上限を超えるときだけ、さらに小さくする
        foreach ([11, 10, 9, 8, 7, 6] as $size) {
            $height = $this->textLines($text, $size) * $size * 1.35 + 8;
            if ($height <= ($size > 9 ? $minHeight : self::MAX_ROW_HEIGHT)) {
                break;
            }
        }
        $sheet->getStyle("A{$row}")->getFont()->setSize($size);
        $this->heights($sheet, [$row => min(self::MAX_ROW_HEIGHT, max($minHeight, $height))]);
        $this->frame($sheet, "A{$top}:H{$row}");

        return $row + 1;
    }

    /**
     * 折り返した後の行数の見積もり。
     */
    private function textLines(string $text, int $fontSize): int
    {
        // 印刷できる幅（約 460pt）に入る全角の文字数。禁則処理の分だけ少なめに数える
        $perLine = intdiv(460, $fontSize) - 2;
        $lines = 0;
        foreach (explode("\n", str_replace("\r\n", "\n", $text)) as $paragraph) {
            $lines += max(1, (int) ceil(mb_strwidth($paragraph) / 2 / $perLine));
        }

        return $lines;
    }

    /**
     * 本人希望記入欄（完全な空欄）。戻り値は最後の行。
     */
    private function requests(Worksheet $sheet, int $row): int
    {
        $this->boxHeader($sheet, $row, '本人希望記入欄（特に給料・職種・勤務時間・勤務地・その他についての希望などがあれば記入）');
        $sheet->getStyle("A{$row}")->getFont()->setSize(9);
        $top = $row;
        for ($i = 0; $i < 3; $i++) {
            $row++;
            $this->heights($sheet, [$row => self::LINE_HEIGHT]);
            $sheet->mergeCells("A{$row}:H{$row}");
            $this->textCell($sheet, "A{$row}", '');
        }
        $this->grid($sheet, "A{$top}:H{$row}");
        $this->frame($sheet, "A{$top}:H{$row}");

        return $row;
    }

    /**
     * 学歴（マイページの academic_background）。空の項目は出さない:
     * 学部学科が空なら学校名だけ、入学年月が空なら入学の行を出さない。
     *
     * @return list<array{ym: string, content: string}>
     */
    private function educationLines(?UserProfile $profile): array
    {
        $lines = [];
        $entries = $profile !== null && is_array($profile->academic_background)
            ? $profile->academic_background
            : [];
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $school = trim($this->stringValue($entry['school_name'] ?? null));
            $department = trim($this->stringValue($entry['department'] ?? null));
            $name = trim($school.' '.$department);
            if ($name === '') {
                continue;
            }
            $enrollmentYm = $this->stringValue($entry['enrollment_ym'] ?? null);
            if ($enrollmentYm !== '') {
                $lines[] = ['ym' => $enrollmentYm, 'content' => $name.' 入学'];
            }
            $graduationYm = $this->stringValue($entry['graduation_ym'] ?? null);
            if ($graduationYm !== '') {
                $suffix = $graduationYm >= now()->format('Y-m') ? ' 卒業見込' : ' 卒業';
                $lines[] = ['ym' => $graduationYm, 'content' => $name.$suffix];
            }
        }

        return $lines;
    }

    /**
     * 資格（マイページの qualifications）。「資格なし」のときは記載しない。
     *
     * @return list<array{ym: string, content: string}>
     */
    private function qualificationLines(?UserProfile $profile): array
    {
        $lines = [];
        $entries = $profile !== null && $profile->has_qualifications === true && is_array($profile->qualifications)
            ? $profile->qualifications
            : [];
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $name = trim($this->stringValue($entry['name'] ?? null));
            if ($name === '') {
                continue;
            }
            $lines[] = ['ym' => $this->stringValue($entry['acquired_ym'] ?? null), 'content' => $name];
        }

        return $lines;
    }

    private function printSettings(Worksheet $sheet, int $lastRow): void
    {
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setPrintArea("A1:H{$lastRow}")
            ->setHorizontalCentered(true);
        $sheet->getPageMargins()
            ->setTop(0.5)->setBottom(0.4)->setLeft(0.5)->setRight(0.5)
            ->setHeader(0.2)->setFooter(0.2);
    }

    private function field(Worksheet $sheet, string $labelRange, string $label, string $blankRange): void
    {
        foreach ([$labelRange, $blankRange] as $range) {
            if (str_contains($range, ':')) {
                $sheet->mergeCells($range);
            }
            $this->grid($sheet, $range);
        }
        $labelCell = explode(':', $labelRange)[0];
        $sheet->setCellValue($labelCell, $label);
        $sheet->getStyle($labelCell)->getFont()->setSize($label === 'ふりがな' ? 9 : 10);
        $sheet->getStyle($labelCell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $blankCell = explode(':', $blankRange)[0];
        $this->textCell($sheet, $blankCell, '');
        $sheet->getStyle($blankCell)->getAlignment()
            ->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
    }

    private function boxHeader(Worksheet $sheet, int $row, string $title): void
    {
        $this->heights($sheet, [$row => 22]);
        $sheet->mergeCells("A{$row}:H{$row}");
        $sheet->setCellValue("A{$row}", $title);
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        $this->grid($sheet, "A{$row}:H{$row}");
    }

    private function gap(Worksheet $sheet, int $row): int
    {
        $this->heights($sheet, [$row => 8]);

        return $row + 1;
    }

    /**
     * @param  array<int, float|int>  $heights
     */
    private function heights(Worksheet $sheet, array $heights): void
    {
        foreach ($heights as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }
    }

    private function grid(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }

    private function frame(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM);
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * 値を文字列型で書き込み、表示形式も文字列（@）にする（数式の防止）。
     */
    private function textCell(Worksheet $sheet, string $coordinate, string $value): void
    {
        $sheet->getCell($coordinate)->setValueExplicit($value, DataType::TYPE_STRING);
        $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('@');
    }
}
