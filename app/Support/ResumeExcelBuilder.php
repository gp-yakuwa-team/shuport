<?php

namespace App\Support;

use App\Models\UserProfile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * API-27 履歴書Excel出力の帳票組み立て（基本設計書 v18 4.6 帳票2、
 * 画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.2）。
 *
 * 厚生労働省の履歴書様式例を参考にした1シート（シート名「履歴書」）に、
 * マイページの学歴・資格・自己PR だけを転記する。氏名・ふりがな・生年月日・
 * 住所・電話番号・メールアドレス・写真欄・本人希望記入欄は完全な空欄。
 * 値はすべて文字列型で書き込み、表示形式も文字列（@）にして、
 * 先頭が = + - @ の値が数式として解釈されないようにする（セキュリティ設計 4-4）。
 */
class ResumeExcelBuilder
{
    public function build(?UserProfile $profile): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('履歴書');
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4);

        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $column) {
            $sheet->getColumnDimension($column)->setWidth(16);
        }

        $row = 1;
        $this->title($sheet, $row);
        $row += 2;
        $row = $this->personalFields($sheet, $row);
        $row = $this->education($sheet, $row, $profile);
        $row = $this->qualifications($sheet, $row, $profile);
        $row = $this->selfPr($sheet, $row, $profile);
        $this->requests($sheet, $row);

        return $spreadsheet;
    }

    private function title(Worksheet $sheet, int $row): void
    {
        $sheet->mergeCells("A{$row}:F{$row}");
        $cell = $sheet->getCell("A{$row}");
        $cell->setValue('履歴書');
        $cell->getStyle()->getFont()->setBold(true)->setSize(16);
        $sheet->getRowDimension($row)->setRowHeight(28);
    }

    /**
     * 個人情報の欄（すべて完全な空欄）。写真欄は右上に枠だけを置く。
     * 戻り値は次の空き行。
     */
    private function personalFields(Worksheet $sheet, int $row): int
    {
        $photoTop = $row;
        $this->labelAndBlank($sheet, $row, 'ふりがな', 'B', 'D');
        $row++;
        $this->labelAndBlank($sheet, $row, '氏名', 'B', 'D');
        $sheet->getRowDimension($row)->setRowHeight(30);
        $row++;
        $this->labelAndBlank($sheet, $row, '生年月日', 'B', 'D');
        $row++;
        $this->labelAndBlank($sheet, $row, '住所', 'B', 'D');
        $row++;

        // 写真欄（空欄・枠のみ）
        $photoBottom = $row - 1;
        $sheet->mergeCells("E{$photoTop}:F{$photoBottom}");
        $photo = $sheet->getCell("E{$photoTop}");
        $photo->setValue('写真欄');
        $photo->getStyle()->getFont()->setSize(9)->getColor()->setRGB('666666');
        $photo->getStyle()->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_TOP);
        $this->border($sheet, "E{$photoTop}:F{$photoBottom}");

        // 電話番号・メールアドレス（同じ行に左右）
        $this->label($sheet, "A{$row}", '電話番号');
        $this->blank($sheet, "B{$row}:C{$row}");
        $this->label($sheet, "D{$row}", 'メールアドレス');
        $this->blank($sheet, "E{$row}:F{$row}");

        return $row + 2;
    }

    /**
     * 学歴（マイページの academic_background）。空の項目は出さない:
     * 学部学科が空なら学校名だけ、入学年月が空なら入学の行を出さない。
     * 戻り値は次の空き行。
     */
    private function education(Worksheet $sheet, int $row, ?UserProfile $profile): int
    {
        $row = $this->sectionHeader($sheet, $row, '学歴');
        $row = $this->ymHeader($sheet, $row);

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
                $this->ymRow($sheet, $row, $enrollmentYm, $name.' 入学');
                $row++;
            }
            $graduationYm = $this->stringValue($entry['graduation_ym'] ?? null);
            if ($graduationYm !== '') {
                $suffix = $graduationYm >= now()->format('Y-m') ? ' 卒業見込' : ' 卒業';
                $this->ymRow($sheet, $row, $graduationYm, $name.$suffix);
                $row++;
            }
        }

        return $row + 1;
    }

    /**
     * 資格（マイページの qualifications）。「資格なし」のときは記載しない。
     * 戻り値は次の空き行。
     */
    private function qualifications(Worksheet $sheet, int $row, ?UserProfile $profile): int
    {
        $row = $this->sectionHeader($sheet, $row, '資格・免許');
        $row = $this->ymHeader($sheet, $row);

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
            $this->ymRow($sheet, $row, $this->stringValue($entry['acquired_ym'] ?? null), $name);
            $row++;
        }

        return $row + 1;
    }

    /**
     * 自己PR（マイページの self_pr）。戻り値は次の空き行。
     */
    private function selfPr(Worksheet $sheet, int $row, ?UserProfile $profile): int
    {
        $row = $this->sectionHeader($sheet, $row, '自己PR');
        $sheet->mergeCells("A{$row}:F{$row}");
        $this->textCell($sheet, "A{$row}", (string) ($profile?->self_pr ?? ''));
        $sheet->getCell("A{$row}")->getStyle()->getAlignment()
            ->setWrapText(true)
            ->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getRowDimension($row)->setRowHeight(90);
        $this->border($sheet, "A{$row}:F{$row}");

        return $row + 2;
    }

    /**
     * 本人希望記入欄（完全な空欄）。
     */
    private function requests(Worksheet $sheet, int $row): void
    {
        $row = $this->sectionHeader($sheet, $row, '本人希望記入欄');
        $sheet->mergeCells("A{$row}:F{$row}");
        $sheet->getRowDimension($row)->setRowHeight(60);
        $this->border($sheet, "A{$row}:F{$row}");
    }

    private function sectionHeader(Worksheet $sheet, int $row, string $title): int
    {
        $sheet->mergeCells("A{$row}:F{$row}");
        $cell = $sheet->getCell("A{$row}");
        $cell->setValue($title);
        $style = $cell->getStyle();
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F2F2');
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $this->border($sheet, "A{$row}:F{$row}");

        return $row + 1;
    }

    /**
     * 年月表の見出し行（年・月・内容）。戻り値は次の行。
     */
    private function ymHeader(Worksheet $sheet, int $row): int
    {
        foreach (['A' => '年', 'B' => '月'] as $column => $label) {
            $cell = $sheet->getCell("{$column}{$row}");
            $cell->setValue($label);
            $cell->getStyle()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $this->border($sheet, "{$column}{$row}");
        }
        $sheet->mergeCells("C{$row}:F{$row}");
        $sheet->getCell("C{$row}")->setValue('');
        $this->border($sheet, "C{$row}:F{$row}");

        return $row + 1;
    }

    /**
     * 年月の1行。年月は "YYYY-MM" の形で保持されている（A.1）。
     * 年月が空のときは年・月を空欄にする。
     */
    private function ymRow(Worksheet $sheet, int $row, string $ym, string $content): void
    {
        $year = '';
        $month = '';
        if (preg_match('/^(\d{4})-(\d{2})$/', $ym, $matches) === 1) {
            $year = $matches[1];
            $month = (string) (int) $matches[2];
        }
        $this->textCell($sheet, "A{$row}", $year);
        $sheet->getCell("A{$row}")->getStyle()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $this->border($sheet, "A{$row}");
        $this->textCell($sheet, "B{$row}", $month);
        $sheet->getCell("B{$row}")->getStyle()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $this->border($sheet, "B{$row}");
        $sheet->mergeCells("C{$row}:F{$row}");
        $this->textCell($sheet, "C{$row}", $content);
        $this->border($sheet, "C{$row}:F{$row}");
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function labelAndBlank(Worksheet $sheet, int $row, string $label, string $from, string $to): void
    {
        $this->label($sheet, "A{$row}", $label);
        $this->blank($sheet, "{$from}{$row}:{$to}{$row}");
    }

    private function label(Worksheet $sheet, string $coordinate, string $label): void
    {
        $cell = $sheet->getCell($coordinate);
        $cell->setValue($label);
        $cell->getStyle()->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $this->border($sheet, $coordinate);
    }

    private function blank(Worksheet $sheet, string $range): void
    {
        $start = strstr($range, ':', true) ?: $range;
        $sheet->mergeCells($range);
        $this->textCell($sheet, $start, '');
        $this->border($sheet, $range);
    }

    /**
     * 値を文字列型で書き込み、表示形式も文字列（@）にする（数式の防止）。
     */
    private function textCell(Worksheet $sheet, string $coordinate, string $value): void
    {
        $cell = $sheet->getCell($coordinate);
        $cell->setValueExplicit($value, DataType::TYPE_STRING);
        $cell->getStyle()->getNumberFormat()->setFormatCode('@');
    }

    private function border(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setRGB('999999');
    }
}
