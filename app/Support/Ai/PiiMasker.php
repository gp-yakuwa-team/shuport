<?php

namespace App\Support\Ai;

use Normalizer;

/**
 * AI に送る文字列の個人情報を置換タグに置き換え（4.11 2.4.1・2.4.2 の M-01〜M-05）、
 * 送る直前に残っていないかを確かめる（2.4.4 の C-01・C-02・C-04。C-03 のキーの照合は呼び出し側）。
 * URL の退避と日時の保護（M-06・M-07）は P-05 だけの処理なので、ここでは扱わない。
 */
final class PiiMasker
{
    private const EMAIL = '/(?<![\w.+-])[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}(?![\w.-])/u';

    private const PHONE = '/(?<!\d)(?:\+81[- ]?\(?0?\d{1,4}\)?|0\d{1,4})[-ー－ ]?\d{1,4}[-ー－ ]?\d{3,4}(?!\d)/u';

    private const POSTAL = '/(?<!\d)〒?\d{3}[-ー－]?\d{4}(?!\d)/u';

    /**
     * 住所（M-04）。都道府県名のあとに、市区町村などの文字と番地（数字＋丁目・番・号、
     * またはハイフンでつないだ数字）が続くものだけを住所とみなす（保守的なパターン）。
     */
    private const ADDRESS = '/(?:北海道|東京都|(?:京都|大阪)府|(?:青森|岩手|宮城|秋田|山形|福島|茨城|栃木|群馬|埼玉|千葉|神奈川|新潟|富山|石川|福井|山梨|長野|岐阜|静岡|愛知|三重|滋賀|兵庫|奈良|和歌山|鳥取|島根|岡山|広島|山口|徳島|香川|愛媛|高知|福岡|佐賀|長崎|熊本|大分|宮崎|鹿児島|沖縄)県)[^\s、。，,．「」『』（）()\[\]]{1,20}?[0-9０-９]+(?:丁目|番地|番|号|[-‐－ー−][0-9０-９]+)(?:[0-9０-９]+|丁目|番地|番|号|[-‐－ー−])*/u';

    /** 数値・日付以外で20桁以上の連続した数字（C-04） */
    private const LONG_DIGITS = '/\d{20,}/u';

    /**
     * M-01〜M-05 を、この順に1回だけ適用する（順を入れ替えない。4.11 2.4.1）。
     *
     * @param  list<string>  $schoolNames  登録済みの学校名（複数校すべて）
     */
    public function mask(string $text, array $schoolNames): string
    {
        $text = preg_replace(self::EMAIL, '[メールアドレス]', $text) ?? $text;
        $text = preg_replace(self::PHONE, '[電話番号]', $text) ?? $text;
        $text = preg_replace(self::POSTAL, '[郵便番号]', $text) ?? $text;
        $text = preg_replace(self::ADDRESS, '[住所]', $text) ?? $text;

        return $this->maskSchoolNames($text, $schoolNames);
    }

    /**
     * 送る直前の残存検査（fail-closed）。1件でも当たれば PiiLeakBlockedException を投げる。
     *
     * @param  list<string>  $schoolNames
     * @param  list<string>  $loginSecrets  採用サイトの URL・ID・パスワード（復号した値）
     *
     * @throws PiiLeakBlockedException
     */
    public function assertSafe(string $text, array $schoolNames, array $loginSecrets): void
    {
        foreach ([self::EMAIL, self::PHONE, self::POSTAL, self::ADDRESS] as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                throw new PiiLeakBlockedException('C-01');
            }
        }

        if ($this->maskSchoolNames($text, $schoolNames) !== $text) {
            throw new PiiLeakBlockedException('C-01');
        }

        foreach ($loginSecrets as $secret) {
            $secret = trim($secret);

            if ($secret !== '' && mb_stripos($text, $secret) !== false) {
                throw new PiiLeakBlockedException('C-02');
            }
        }

        if (preg_match(self::LONG_DIGITS, $text) === 1) {
            throw new PiiLeakBlockedException('C-04');
        }
    }

    /**
     * 登録済みの学校名（M-05）。NFKC と大文字小文字をそろえた照合用の文字列で探し、
     * 見つかった範囲を元の本文の上で置き換える（本文は原文のまま保つ）。長い名前から順に照合する。
     *
     * @param  list<string>  $schoolNames
     */
    private function maskSchoolNames(string $text, array $schoolNames): string
    {
        $names = array_values(array_unique(array_filter(
            array_map(fn (string $name): string => $this->normalize(trim($name)), $schoolNames),
            fn (string $name): bool => $name !== '',
        )));
        usort($names, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($names as $name) {
            $text = $this->replaceNormalized($text, $name);
        }

        return $text;
    }

    private function replaceNormalized(string $text, string $needle): string
    {
        $chars = mb_str_split($text);
        $normalized = '';
        // 照合用の文字列の1文字ごとに、元の本文の何文字目から来たかを持つ
        $origin = [];

        foreach ($chars as $index => $char) {
            foreach (mb_str_split($this->normalize($char)) as $piece) {
                $normalized .= $piece;
                $origin[] = $index;
            }
        }

        $needleLength = mb_strlen($needle);
        $ranges = [];
        $offset = 0;

        while (($position = mb_strpos($normalized, $needle, $offset)) !== false) {
            $ranges[] = [$origin[$position], $origin[$position + $needleLength - 1]];
            $offset = $position + $needleLength;
        }

        foreach (array_reverse($ranges) as [$start, $end]) {
            array_splice($chars, $start, $end - $start + 1, ['[学校名]']);
        }

        return implode('', $chars);
    }

    private function normalize(string $value): string
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_KC);

        return mb_strtolower(is_string($normalized) ? $normalized : $value);
    }
}
