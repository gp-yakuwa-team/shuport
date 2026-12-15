<?php

namespace App\Support;

use App\Models\UserProfile;

/**
 * ES の PDF（API-26）の個人情報欄に出す、マイページの学歴・資格の行
 * （画面詳細設計書〔企業追加・ES作成・帳票〕v0.4 5.1。2026-12-10 決定）。
 * 空の項目の扱いと「卒業見込」の判定は、履歴書の Excel（ResumeExcelBuilder）と同じにする。
 * マイページが未登録・未入力のときは空の配列を返す（出力は止めない）。
 */
class EsPdfProfileLines
{
    /**
     * 学歴。1件を1行にし、登録順に「{年}年{月}月　{学校名} {学部学科} 入学／卒業／卒業見込」。
     * 学部学科が空なら学校名だけ、入学年月が空なら入学の行を出さない。
     *
     * @return list<string>
     */
    public function education(?UserProfile $profile): array
    {
        $entries = $profile !== null && is_array($profile->academic_background)
            ? $profile->academic_background
            : [];

        $lines = [];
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
                $lines[] = $this->line($enrollmentYm, $name.' 入学');
            }
            $graduationYm = $this->stringValue($entry['graduation_ym'] ?? null);
            if ($graduationYm !== '') {
                // 卒業（見込）年月が出力した月（日本時間）と同じか後なら「卒業見込」
                $suffix = $graduationYm >= now()->format('Y-m') ? ' 卒業見込' : ' 卒業';
                $lines[] = $this->line($graduationYm, $name.$suffix);
            }
        }

        return $lines;
    }

    /**
     * 資格。資格の「あり／なし」が「あり」のときだけ、1件を1行にして「{年}年{月}月　{資格名}」。
     * 取得年月が空なら資格名だけ。
     *
     * @return list<string>
     */
    public function qualifications(?UserProfile $profile): array
    {
        $entries = $profile !== null && $profile->has_qualifications === true && is_array($profile->qualifications)
            ? $profile->qualifications
            : [];

        $lines = [];
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $name = trim($this->stringValue($entry['name'] ?? null));
            if ($name === '') {
                continue;
            }
            $lines[] = $this->line($this->stringValue($entry['acquired_ym'] ?? null), $name);
        }

        return $lines;
    }

    /**
     * 年月は "YYYY-MM" の形で保持されている（ResumeExcelBuilder と同じ）。読めないときは年月を付けない。
     */
    private function line(string $ym, string $content): string
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $ym, $matches) !== 1) {
            return $content;
        }

        return $matches[1].'年'.(int) $matches[2].'月　'.$content;
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
