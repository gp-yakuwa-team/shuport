<?php

namespace App\Support;

use App\Models\UserProfile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * API-27 履歴書Excel出力の帳票組み立て（基本設計書 v18 4.6 帳票2、
 * 画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.2）。
 *
 * 厚生労働省の履歴書様式例を xlsx にしたひな形（resources/templates/rirekisho_template.xlsx。様式例に
 * メールアドレスの行〈17行目〉を足したもの）を読み込み、
 * 決まったセルにマイページの学歴・資格・自己PR だけを入れて返す。罫線・結合・列幅・行の高さ・フォント・
 * 印刷設定（A3 横1枚）はひな形のものを使い、コードでは作らない。シート名は「履歴書」にする。
 * 個人情報の欄と本人希望記入欄は完全な空欄（ひな形の見出し・注記はそのまま）。
 * 値はすべて文字列型で書き込み、表示形式も文字列（@）にして、
 * 先頭が = + - @ の値が数式として解釈されないようにする（セキュリティ設計 4-4）。
 */
class ResumeExcelBuilder
{
    private const TEMPLATE = 'templates/rirekisho_template.xlsx';

    /** 左の「学歴・職歴」の1件ずつの行（年 B・月 C・内容 D）。 */
    private const EDUCATION_LEFT_ROWS = [27, 29, 31, 33, 35, 36, 38, 40, 41, 43, 45, 47, 48, 49, 50];

    /** 右の「学歴・職歴」の行（左に入りきらない分の続き。年 L・月 M・内容 N）。 */
    private const EDUCATION_RIGHT_ROWS = [4, 6, 8, 9, 10, 12, 14];

    /** 「免許・資格」の行（6行で固定。年 L・月 M・内容 N）。 */
    private const QUALIFICATION_ROWS = [19, 22, 23, 26, 28, 30];

    /** @var array{year: string, month: string, content: string} */
    private const LEFT = ['year' => 'B', 'month' => 'C', 'content' => 'D'];

    /** @var array{year: string, month: string, content: string} */
    private const RIGHT = ['year' => 'L', 'month' => 'M', 'content' => 'N'];

    /** 「志望の動機、特技、好きな学科、アピールポイントなど」の欄（L34:P43 の結合）。 */
    private const SELF_PR_CELL = 'L34';

    private const SELF_PR_FIRST_ROW = 34;

    private const SELF_PR_LAST_ROW = 43;

    /** 欄の中の文の幅（pt）の見積もり（L〜P列。禁則処理の分だけ少なめ）。 */
    private const SELF_PR_WIDTH = 460;

    public function build(?UserProfile $profile): Spreadsheet
    {
        $spreadsheet = IOFactory::createReader('Xlsx')->load(resource_path(self::TEMPLATE));
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('履歴書');
        // 利用者が後から書き込む空欄も含めて、全セルの表示形式を文字列（@）にする（セキュリティ設計 4-4）
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().$sheet->getHighestRow())
            ->getNumberFormat()->setFormatCode('@');

        // 学歴：左の15行に入りきらない分は、右の「学歴・職歴」に続ける
        $slots = array_merge(
            array_map(fn (int $row) => [self::LEFT, $row], self::EDUCATION_LEFT_ROWS),
            array_map(fn (int $row) => [self::RIGHT, $row], self::EDUCATION_RIGHT_ROWS),
        );
        $this->fill($sheet, $slots, $this->educationLines($profile));

        $this->fill(
            $sheet,
            array_map(fn (int $row) => [self::RIGHT, $row], self::QUALIFICATION_ROWS),
            $this->qualificationLines($profile),
        );

        $this->selfPr($sheet, (string) ($profile->self_pr ?? ''));

        return $spreadsheet;
    }

    /**
     * 1件を1行に入れる。行が足りないときは、最後の行に残りの内容を「、」でつないで入れる（年月は空）。
     * 長い内容は、セルの幅に収まるように縮小して表示する。
     *
     * @param  list<array{array{year: string, month: string, content: string}, int}>  $slots
     * @param  list<array{ym: string, content: string}>  $lines
     */
    private function fill(Worksheet $sheet, array $slots, array $lines): void
    {
        if (count($lines) > count($slots)) {
            $rest = array_slice($lines, count($slots) - 1);
            $lines = array_slice($lines, 0, count($slots) - 1);
            $lines[] = ['ym' => '', 'content' => implode('、', array_column($rest, 'content'))];
        }

        foreach ($lines as $i => $line) {
            [$side, $row] = $slots[$i];
            $matched = preg_match('/^(\d{4})-(\d{2})$/', $line['ym'], $matches) === 1;
            $this->textCell($sheet, $side['year'].$row, $matched ? $matches[1] : '');
            $this->textCell($sheet, $side['month'].$row, $matched ? (string) (int) $matches[2] : '');
            $this->textCell($sheet, $side['content'].$row, $line['content']);
            $sheet->getStyle($side['content'].$row)->getAlignment()->setShrinkToFit(true);
        }
    }

    /**
     * 「志望の動機、特技、好きな学科、アピールポイントなど」の欄（中身はマイページの self_pr。1,000字まで）。
     * 欄は折り返して表示するので Excel の縮小が効かない。欄の高さに収まる大きさ（10pt〜6pt）の文字にする。
     * 6pt でも収まらないほど改行が多いときは、改行を全角の空白に置き換えて詰める。
     */
    private function selfPr(Worksheet $sheet, string $text): void
    {
        $text = str_replace("\r\n", "\n", $text);
        $boxHeight = 0.0;
        for ($row = self::SELF_PR_FIRST_ROW; $row <= self::SELF_PR_LAST_ROW; $row++) {
            $boxHeight += $sheet->getRowDimension($row)->getRowHeight();
        }

        $size = $this->fitSize($text, $boxHeight);
        if ($size === null) {
            $text = (string) preg_replace('/\n+/', '　', $text);
            $size = $this->fitSize($text, $boxHeight) ?? 6;
        }

        $this->textCell($sheet, self::SELF_PR_CELL, $text);
        $sheet->getStyle(self::SELF_PR_CELL)->getFont()->setSize($size);
    }

    /**
     * 欄の高さに収まるいちばん大きい文字の大きさ。6pt でも収まらないときは null。
     */
    private function fitSize(string $text, float $boxHeight): ?int
    {
        foreach ([10, 9, 8, 7, 6] as $size) {
            if ($this->textLines($text, $size) * $size * 1.35 + 8 <= $boxHeight) {
                return $size;
            }
        }

        return null;
    }

    /**
     * 折り返した後の行数の見積もり。
     */
    private function textLines(string $text, int $fontSize): int
    {
        $perLine = intdiv(self::SELF_PR_WIDTH, $fontSize) - 2;
        $lines = 0;
        foreach (explode("\n", $text) as $paragraph) {
            $lines += max(1, (int) ceil(mb_strwidth($paragraph) / 2 / $perLine));
        }

        return $lines;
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
