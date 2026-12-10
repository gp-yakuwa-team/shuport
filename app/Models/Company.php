<?php

namespace App\Models;

use App\Models\Concerns\FormatsDatesForApi;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Normalizer;

/**
 * 企業（DB定義書 v7 companies）。
 * 業界は確定17区分、選考ステータスは確定9種（DB のチェック制約と同じ）。
 */
class Company extends Model
{
    use FormatsDatesForApi;
    use HasUuids;

    /** @var list<string> */
    public const INDUSTRIES = [
        'メーカー（機械・電機・自動車）',
        'メーカー（素材・化学）',
        'メーカー（食品・日用品・医薬品）',
        '商社',
        '小売・流通',
        '金融（銀行・証券・保険）',
        'IT・ソフトウェア・通信',
        '広告・出版・マスコミ',
        'コンサルティング',
        '建設・不動産',
        '運輸・物流',
        '電力・ガス・エネルギー',
        '人材・教育',
        '医療・福祉',
        'ホテル・旅行・外食・レジャー',
        '官公庁・団体',
        'その他',
    ];

    /** @var list<string> */
    public const SELECTION_STATUSES = [
        '検討中',
        'エントリー済み',
        '書類選考中',
        '一次面接',
        '二次面接',
        '最終面接',
        '内定',
        'お見送り',
        '辞退',
    ];

    protected $guarded = [];

    /**
     * source_links・topics_source_links は jsonb（出典の配列。要素は URL の文字列か
     * {url, title, note} の組）。research_search_queries・topics_search_queries は
     * 実行された検索クエリの jsonb。いずれも配列で読み書きする。
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'research_generated_at' => 'datetime',
            'topics_fetched_at' => 'datetime',
            'source_links' => 'array',
            'topics_source_links' => 'array',
            'research_search_queries' => 'array',
            'topics_search_queries' => 'array',
        ];
    }

    /**
     * 名寄せの法人の種類（DB定義書 v8 companies の「法人の種類の一覧」）。
     *
     * @var list<string>
     */
    public const CORPORATE_TYPES = [
        '株式会社', '有限会社', '合同会社', '合資会社', '合名会社',
        '(株)', '(有)', '(同)', '(資)', '(名)',
        '一般社団法人', '一般財団法人', '公益社団法人', '公益財団法人', '特定非営利活動法人', '独立行政法人',
        'Inc.', 'Corp.', 'Corporation', 'Co., Ltd.', 'Ltd.', 'LLC', 'K.K.',
    ];

    /**
     * 名寄せ企業名（DB定義書 v8 companies の normalized_company_name）。次の順にそろえる。
     * 1 NFKC で全角・半角と記号をそろえる（㈱ → (株) など）
     * 2 空白を取り除き、英字を小文字にする
     * 3 法人の種類を、名前の先頭と末尾でそれぞれ1つだけ取り除く（手順1・2のあとの形で、長いものから照合する）
     * 4「グループ」「ホールディングス」は取り除かない
     * 二重登録は、この名寄せのあとの完全一致だけで判定する（曖昧な一致は検出しない。API定義書 v18 6.3）。
     */
    public static function normalizeName(string $name): string
    {
        $name = self::normalizeForm($name);

        $types = array_map(self::normalizeForm(...), self::CORPORATE_TYPES);
        usort($types, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($types as $type) {
            if (str_starts_with($name, $type)) {
                $name = mb_substr($name, mb_strlen($type));
                break;
            }
        }

        foreach ($types as $type) {
            if (str_ends_with($name, $type)) {
                $name = mb_substr($name, 0, mb_strlen($name) - mb_strlen($type));
                break;
            }
        }

        return $name;
    }

    /**
     * 名寄せの手順1・2（NFKC、空白の除去、英字の小文字化）。
     */
    private static function normalizeForm(string $value): string
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_KC);
        $value = is_string($normalized) ? $normalized : $value;

        return mb_strtolower(preg_replace('/\s+/u', '', $value) ?? $value);
    }
}
