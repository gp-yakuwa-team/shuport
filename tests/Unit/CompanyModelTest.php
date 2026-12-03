<?php

namespace Tests\Unit;

use App\Models\Company;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CompanyModelTest extends TestCase
{
    /**
     * Company モデルが companies テーブルに対応することを確認する。
     */
    public function test_company_model_uses_companies_table(): void
    {
        $this->assertSame('companies', (new Company)->getTable());
    }

    /**
     * 名寄せ企業名（DB定義書 v8 companies の normalized_company_name）。企業名は架空のもの。
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function normalizedNames(): array
    {
        return [
            '株式会社が前' => ['株式会社サンプル精機', 'サンプル精機'],
            '株式会社が後ろ' => ['サンプル精機株式会社', 'サンプル精機'],
            '㈱（NFKC で (株) になる）' => ['㈱サンプル精機', 'サンプル精機'],
            '全角の (株)' => ['サンプル精機（株）', 'サンプル精機'],
            '全角の英字は半角の小文字' => ['ＡＢＣテック株式会社', 'abcテック'],
            '空白入り' => [' 株式会社　サンプル 精機 ', 'サンプル精機'],
            '英語の法人の種類（Co., Ltd. は Ltd. より先）' => ['Sample Tech Co., Ltd.', 'sampletech'],
            '英語の法人の種類（Inc.）' => ['Sample Inc.', 'sample'],
            '先頭と末尾でそれぞれ1つ' => ['株式会社サンプル精機株式会社', 'サンプル精機'],
            '途中の法人の種類は取り除かない' => ['サンプル株式会社精機', 'サンプル株式会社精機'],
            'グループは取り除かない' => ['サンプルグループ株式会社', 'サンプルグループ'],
            'ホールディングスは取り除かない' => ['株式会社サンプルホールディングス', 'サンプルホールディングス'],
            '一般社団法人' => ['一般社団法人サンプル協会', 'サンプル協会'],
        ];
    }

    #[DataProvider('normalizedNames')]
    public function test_normalize_name_follows_db_definition(string $name, string $expected): void
    {
        $this->assertSame($expected, Company::normalizeName($name));
    }

    public function test_same_company_in_different_notation_normalizes_to_same_name(): void
    {
        $this->assertSame(
            Company::normalizeName('株式会社ＳＡＭＰＬＥ'),
            Company::normalizeName('sample ㈱'),
        );
    }
}
