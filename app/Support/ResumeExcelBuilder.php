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
 * 厚生労働省の履歴書様式例と同じ見開きの形を A4 横1枚に縮小して印刷するようにし、1シート（シート名「履歴書」）の
 * 左半分（A〜H列）に個人情報の欄と学歴、右半分（J〜Q列）に学歴の続き・免許・資格・「志望の動機、特技、好きな学科、アピールポイントなど」・本人希望記入欄を置く。
 * マイページの学歴・資格・自己PR だけを転記し、個人情報の欄と本人希望記入欄は完全な空欄。
 * 左右で行を共有するため、行の高さはすべて同じ（UNIT）にし、欄の高さは行の結合で作る。
 * 値はすべて文字列型で書き込み、表示形式も文字列（@）にして、
 * 先頭が = + - @ の値が数式として解釈されないようにする（セキュリティ設計 4-4）。
 */
class ResumeExcelBuilder
{
    private const FONT = 'ＭＳ 明朝';

    /** 1行の高さ（pt）。欄の高さはこの倍数にする。 */
    private const UNIT = 14;

    /** 半分の列の幅。左（A〜H）と右（J〜Q）で同じにする。 */
    private const HALF_WIDTHS = [9, 5, 21, 6, 8, 9, 8, 16];

    /** 左右の間の列（I）の幅。 */
    private const GUTTER_WIDTH = 8;

    /** 左の学歴の行数（様式例と同じ）。超えた分は右の先頭の学歴の表に続ける。 */
    private const EDUCATION_ROWS_LEFT = 15;

    /** 右の先頭の学歴の表の行数（様式例と同じく、右にも学歴の続きを書く行を置く）。 */
    private const EDUCATION_ROWS_RIGHT = 6;

    private const QUALIFICATION_ROWS = 6;

    /** 表の1行・見出しに使う行の数。 */
    private const LINE_UNITS = 2;

    /** @var array{from: string, year: string, month: string, content: string, to: string} */
    private const LEFT = ['from' => 'A', 'year' => 'A', 'month' => 'B', 'content' => 'C', 'to' => 'H'];

    /** @var array{from: string, year: string, month: string, content: string, to: string} */
    private const RIGHT = ['from' => 'J', 'year' => 'J', 'month' => 'K', 'content' => 'L', 'to' => 'Q'];

    public function build(?UserProfile $profile): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(11);
        $spreadsheet->getDefaultStyle()->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('履歴書');
        $sheet->setShowGridlines(false);
        $sheet->getDefaultRowDimension()->setRowHeight(self::UNIT);
        $columns = range('A', 'Q');
        foreach ($columns as $i => $column) {
            $width = $i < 8 ? self::HALF_WIDTHS[$i] : ($i === 8 ? self::GUTTER_WIDTH : self::HALF_WIDTHS[$i - 9]);
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $education = $this->educationLines($profile);
        $continued = array_slice($education, self::EDUCATION_ROWS_LEFT);

        // 左半分
        $row = $this->personalFields($sheet);
        $row = $this->table($sheet, self::LEFT, $row, '学歴',
            array_slice($education, 0, self::EDUCATION_ROWS_LEFT), self::EDUCATION_ROWS_LEFT);
        $educationEnd = $row - 1;
        $notesEnd = $this->notes($sheet, $row) - 1;

        // 右半分（下端を学歴の表の下端にそろえる。志望の動機などの欄が残りの高さを使う）
        $selfPr = (string) ($profile->self_pr ?? '');
        $qualifications = $this->qualificationLines($profile);
        $educationRows = $this->rightEducationRows(count($continued), count($qualifications), $educationEnd, $selfPr);
        $row = 1;
        if ($educationRows > 0) {
            $row = $this->table($sheet, self::RIGHT, $row, '学歴', $continued, $educationRows);
        }
        $row = $this->table($sheet, self::RIGHT, $row, '免許・資格', $qualifications, self::QUALIFICATION_ROWS);
        $row++;
        $row = $this->selfPr($sheet, $row, $selfPr, $this->selfPrRows($educationRows, count($qualifications), $educationEnd));
        $row++;
        $lastRow = max($notesEnd, $this->requests($sheet, $row));

        $this->printSettings($sheet, $lastRow);

        return $spreadsheet;
    }

    /**
     * 題・写真欄・個人情報の欄（入力する欄はすべて完全な空欄）。戻り値は次の空き行。
     */
    private function personalFields(Worksheet $sheet): int
    {
        $sheet->mergeCells('A1:C3');
        $sheet->setCellValue('A1', '履　歴　書');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(20);
        $sheet->mergeCells('D1:F3');
        $sheet->setCellValue('D1', '年　　月　　日現在');
        $sheet->getStyle('D1')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_BOTTOM);

        // 写真欄（枠のみ。縦 40mm・横 30mm ほど）
        $sheet->mergeCells('H1:H8');
        $sheet->setCellValue('H1', '写真欄');
        $sheet->getStyle('H1')->getFont()->setSize(9)->getColor()->setRGB('808080');
        $sheet->getStyle('H1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('H1:H8')->getBorders()->getOutline()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('808080');

        $this->field($sheet, 'A4:B4', 'ふりがな', 'C4:F4');
        $this->field($sheet, 'A5:B8', '氏名', 'C5:F8');
        $sheet->getStyle('C5')->getFont()->setSize(18);
        $this->field($sheet, 'A9:B10', '生年月日', 'C9:F10');
        $this->field($sheet, 'G9:G10', '※性別', 'H9:H10');

        $this->field($sheet, 'A11:B11', 'ふりがな', 'C11:F11');
        $this->field($sheet, 'G11:H11', '電話番号', 'G12:H14');
        $this->field($sheet, 'A12:B14', '現住所', 'C12:F14');
        $this->field($sheet, 'A15:B16', 'メールアドレス', 'C15:H16');
        $sheet->getStyle('A15')->getFont()->setSize(9);
        $this->field($sheet, 'A17:B17', 'ふりがな', 'C17:F17');
        $this->field($sheet, 'G17:H17', '電話番号', 'G18:H20');
        $this->field($sheet, 'A18:B20', '※連絡先', 'C18:F20');

        $this->frame($sheet, 'A4:F8');
        $this->frame($sheet, 'A9:H20');

        return 22;
    }

    /**
     * 「年・月・内容」の表。1行は LINE_UNITS 行を結合して作る。行が足りないときは増やす。
     * 戻り値は次の空き行。
     *
     * @param  array{from: string, year: string, month: string, content: string, to: string}  $side
     * @param  list<array{ym: string, content: string}>  $lines
     */
    private function table(Worksheet $sheet, array $side, int $row, string $title, array $lines, int $minRows): int
    {
        ['from' => $from, 'year' => $year, 'month' => $month, 'content' => $content, 'to' => $to] = $side;
        $top = $row;
        $count = max($minRows, count($lines));
        $header = ['ym' => '', 'content' => ''];
        for ($i = -1; $i < $count; $i++, $row += self::LINE_UNITS) {
            $bottom = $row + self::LINE_UNITS - 1;
            foreach ([$year, $month] as $column) {
                $sheet->mergeCells("{$column}{$row}:{$column}{$bottom}");
            }
            $sheet->mergeCells("{$content}{$row}:{$to}{$bottom}");

            if ($i < 0) {
                $sheet->setCellValue("{$year}{$row}", '年');
                $sheet->setCellValue("{$month}{$row}", '月');
                $sheet->setCellValue("{$content}{$row}", $title);
                $sheet->getStyle("{$from}{$row}:{$to}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                continue;
            }

            $line = $lines[$i] ?? $header;
            $matched = preg_match('/^(\d{4})-(\d{2})$/', $line['ym'], $matches) === 1;
            $this->textCell($sheet, "{$year}{$row}", $matched ? $matches[1] : '');
            $this->textCell($sheet, "{$month}{$row}", $matched ? (string) (int) $matches[2] : '');
            $sheet->getStyle("{$year}{$row}:{$month}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $this->textCell($sheet, "{$content}{$row}", $line['content']);
            $style = $sheet->getStyle("{$content}{$row}");
            $style->getAlignment()->setWrapText(true);
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
            // 長い学校名などは、2行に折り返して行の高さに収まる大きさにする
            $width = mb_strwidth($line['content']);
            $style->getFont()->setSize($width <= 60 ? 11 : ($width <= 140 ? 9 : 6));
        }

        $this->grid($sheet, "{$from}{$top}:{$to}".($row - 1));
        $this->frame($sheet, "{$from}{$top}:{$to}".($row - 1));

        return $row;
    }

    private function notes(Worksheet $sheet, int $row): int
    {
        foreach ([
            '※「性別」欄：記載は任意です。未記載とすることも可能です。',
            '※「連絡先」欄：現住所以外に連絡を希望する場合のみ記入してください。',
        ] as $note) {
            $sheet->setCellValue("A{$row}", $note);
            $sheet->getStyle("A{$row}")->getFont()->setSize(8);
            $row++;
        }

        return $row;
    }

    /**
     * 右の先頭の学歴の表の行数。ふだんは EDUCATION_ROWS_RIGHT 行（続きが多ければその行数）。
     * 志望の動機などの欄の文が 6pt でも入りきらないときだけ、学歴の空の行を減らして欄を広げる。
     */
    private function rightEducationRows(int $continued, int $qualifications, int $bottom, string $text): int
    {
        $needed = (int) ceil(($this->textLines($text, 6) * 6 * 1.35 + 8) / self::UNIT);
        $candidates = range(max(self::EDUCATION_ROWS_RIGHT, $continued), $continued);
        foreach ($candidates as $rows) {
            if ($this->selfPrRows($rows, $qualifications, $bottom) >= $needed) {
                return $rows;
            }
        }

        return $continued;
    }

    /**
     * 志望の動機などの欄に使える行の数（右半分の下端を $bottom にそろえたとき）。
     */
    private function selfPrRows(int $educationRows, int $qualifications, int $bottom): int
    {
        $used = ($educationRows > 0 ? (1 + $educationRows) * self::LINE_UNITS : 0)
            + (1 + max(self::QUALIFICATION_ROWS, $qualifications)) * self::LINE_UNITS
            + 1                                 // 資格の下の空き
            + self::LINE_UNITS                  // 欄の見出し
            + 1                                 // 欄の下の空き
            + (1 + 3) * self::LINE_UNITS;       // 本人希望記入欄

        return $bottom - $used;
    }

    /**
     * 「志望の動機、特技、好きな学科、アピールポイントなど」の欄（中身はマイページの self_pr。1,000字まで）。欄の高さ（$rows 行）に収まる大きさの
     * 文字にする。6pt でも収まらないときだけ、欄の行を増やす。戻り値は次の空き行。
     */
    private function selfPr(Worksheet $sheet, int $row, string $text, int $rows): int
    {
        $this->boxHeader($sheet, $row, '志望の動機、特技、好きな学科、アピールポイントなど');
        $top = $row;
        $row += self::LINE_UNITS;

        $rows = max(1, $rows);
        $size = 11;
        $height = 0.0;
        foreach ([11, 10, 9, 8, 7, 6] as $size) {
            $height = $this->textLines($text, $size) * $size * 1.35 + 8;
            if ($height <= $rows * self::UNIT) {
                break;
            }
        }
        $rows = max($rows, (int) ceil($height / self::UNIT));
        $bottom = $row + $rows - 1;

        $sheet->mergeCells("J{$row}:Q{$bottom}");
        $this->textCell($sheet, "J{$row}", $text);
        $sheet->getStyle("J{$row}")->getAlignment()
            ->setWrapText(true)
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle("J{$row}")->getFont()->setSize($size);
        $this->frame($sheet, "J{$top}:Q{$bottom}");

        return $bottom + 1;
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
        $sheet->getStyle("J{$row}")->getFont()->setSize(9);
        $top = $row;
        for ($i = 0; $i < 3; $i++) {
            $row += self::LINE_UNITS;
            $sheet->mergeCells("J{$row}:Q".($row + self::LINE_UNITS - 1));
            $this->textCell($sheet, "J{$row}", '');
        }
        $last = $row + self::LINE_UNITS - 1;
        $this->grid($sheet, "J{$top}:Q{$last}");
        $this->frame($sheet, "J{$top}:Q{$last}");

        return $last;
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

    /**
     * A4 横の1枚に、左右の両方を縮小して収める。印刷しやすいように、左と上は広めに空ける。
     */
    private function printSettings(Worksheet $sheet, int $lastRow): void
    {
        for ($row = 1; $row <= $lastRow; $row++) {
            $sheet->getRowDimension($row)->setRowHeight(self::UNIT);
        }
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setPrintArea("A1:Q{$lastRow}")
            ->setFitToWidth(1)
            ->setFitToHeight(1)
            ->setHorizontalCentered(true);
        $sheet->getPageMargins()
            ->setTop(0.9)->setBottom(0.4)->setLeft(0.9)->setRight(0.4)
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
        $bottom = $row + self::LINE_UNITS - 1;
        $sheet->mergeCells("J{$row}:Q{$bottom}");
        $sheet->setCellValue("J{$row}", $title);
        $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        $this->grid($sheet, "J{$row}:Q{$bottom}");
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
