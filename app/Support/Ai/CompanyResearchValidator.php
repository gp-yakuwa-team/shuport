<?php

namespace App\Support\Ai;

use App\Models\Company;
use Normalizer;

/**
 * P-01 企業研究の応答の検証（4.11 3.1.4 の JSON Schema と 3.1.5 の R-P01）。
 * Schema の形を確かめたあと、アプリ側の規則で、ラベルの付け直し・要素の除外・
 * uncertain の付け直しを行う。保存してはいけない応答は InvalidAiResponseException を投げる。
 * meta（provider・model・grounded・retrieved_at）は AI に書かせず、サーバー側で入れる。
 * grounded は、1段目の groundingMetadata に検索の記録があるかどうかで決める
 * （整形結果の自己申告は当てにならないため、2026-12-09 に変更）。
 *
 * R-P01-15〜18（再利用・回数・メインAIが使えないとき）は投入する側（API）で、
 * R-P01-16・20（保存の決まり）は保存する側で扱う。
 */
final class CompanyResearchValidator
{
    public const FACT_LABEL = 'AI推定情報・公式情報要確認';

    public const ANALYSIS_LABEL = 'AI分析情報';

    private const TOP_KEYS = ['company_name', 'identified_company', 'business_overview', 'strengths', 'weaknesses', 'selection_flow', 'interview_questions', 'sources', 'job_info'];

    private const TAG = '/\[(?:電話番号|学校名|住所|メールアドレス|郵便番号|URL\d+)\]/u';

    /** 置換タグから元の値を推し量る表現（R-P01-12） */
    private const RESTORATION = '/\[(?:電話番号|学校名|住所|メールアドレス|郵便番号)\]\s*(?:は|＝|=|:|：)\s*(?:おそらく|恐らく|たぶん|多分|推定|[0-9０-９「『])/u';

    /** 出力に出た個人情報らしい文字列（R-P01-19） */
    private const PII_PATTERNS = [
        '/(?<![\w.+-])[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}(?![\w.-])/u',
        '/(?<!\d)(?:\+81[- ]?\(?0?\d{1,4}\)?|0\d{1,4})[-ー－ ]?\d{1,4}[-ー－ ]?\d{3,4}(?!\d)/u',
        '/(?<!\d)〒\d{3}[-ー－]?\d{4}(?!\d)/u',
    ];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> 除外した・捨てた項目と理由（warnings にも入る） */
    private array $excluded = [];

    /**
     * @param  array<string, mixed>  $data  AI の応答（JSON をデコードしたもの）
     * @param  array<string, mixed>  $groundingMetadata  Gemini の groundingMetadata
     * @param  string  $model  1段目に応答したモデル（meta のサーバー側生成に使う）
     * @return array{result: array<string, mixed>, warnings: list<string>, excluded: list<string>}
     *
     * @throws InvalidAiResponseException
     */
    public function validate(array $data, string $inputCompanyName, string $inputIndustry, array $groundingMetadata, string $todayJst, string $model): array
    {
        $this->errors = [];
        $this->warnings = [];
        $this->excluded = [];

        $this->checkSchema($data);

        if ($this->errors !== []) {
            throw new InvalidAiResponseException('gemini_invalid_response', $this->errors);
        }

        /** @var array{company_name: string, identified_company: array{name: string, industry: string, official_site_url: string}, business_overview: array<string, mixed>, strengths: list<array<string, mixed>>, weaknesses: list<array<string, mixed>>, selection_flow: array<string, mixed>, interview_questions: list<array<string, mixed>>, sources: list<array<string, mixed>>} $data */

        // R-P01-09：検索候補も引用もない（grounded_unverified の発生条件はこれだけ。
        // grounded の印は整形結果の自己申告ではなく、この確認で決める）
        if (! $this->hasGrounding($groundingMetadata)) {
            throw new InvalidAiResponseException('grounded_unverified', [$this->groundingError($groundingMetadata)]);
        }

        // R-P01-13：別の企業の研究結果を保存しない。
        // 対象企業を特定できなかった応答は、会社名の照合より先に落とす。
        $identified = $data['identified_company'];

        if (trim((string) $identified['name']) === '') {
            throw new InvalidAiResponseException('gemini_invalid_response', ['/identified_company/name: company not identified']);
        }

        if (Company::normalizeName($data['company_name']) !== Company::normalizeName($inputCompanyName)) {
            // 名前の形が違う場合は、同定情報（業種と公式サイト）で同じ会社か確かめる。
            // 証拠が揃えば表記ゆれとして通し、揃わなければ別の企業として保存しない。
            if (! $this->identityEvidenceMatches($data, $inputIndustry)) {
                throw new InvalidAiResponseException('gemini_invalid_response', ['/company_name: does not match the input company name']);
            }

            $this->warnings[] = '/company_name: differs from the input company name but identity evidence matches';
        }

        $year = substr($todayJst, 0, 4);

        foreach (['business_overview', 'selection_flow', 'job_info'] as $key) {
            $data[$key] = $this->factText($data[$key], $key, $year);
        }

        foreach (['strengths', 'weaknesses'] as $key) {
            $data[$key] = $this->analysisList($data[$key], $key);
        }

        $data['interview_questions'] = $this->interviewQuestions($data['interview_questions']);
        $data['sources'] = $this->sources($data['sources']);
        $data['meta'] = self::serverMeta($model);

        return ['result' => $data, 'warnings' => $this->warnings, 'excluded' => $this->excluded];
    }

    /**
     * 名前の形が入力と違う場合に、同じ会社だと言える証拠が揃っているか。
     * 出力の中での整合（company_name と同定した正式名が同じ会社を指すこと）、
     * 業種の一致、公式サイトのドメインが出典に含まれることの3つをすべて要求する。
     *
     * @param  array<string, mixed>  $data
     */
    private function identityEvidenceMatches(array $data, string $inputIndustry): bool
    {
        $identified = $data['identified_company'] ?? null;

        if (! is_array($identified)) {
            return false;
        }

        if (Company::normalizeName((string) ($identified['name'] ?? '')) !== Company::normalizeName((string) ($data['company_name'] ?? ''))) {
            return false;
        }

        $input = self::normalizeIndustry($inputIndustry);
        $found = self::normalizeIndustry((string) ($identified['industry'] ?? ''));

        if ($input === '' || $found === '' || mb_strlen($input) < 2 || mb_strlen($found) < 2) {
            return false;
        }

        if (! str_contains($input, $found) && ! str_contains($found, $input)) {
            return false;
        }

        $domain = self::registrableDomain((string) ($identified['official_site_url'] ?? ''));

        if ($domain === '') {
            return false;
        }

        foreach ($data['sources'] ?? [] as $source) {
            if (is_array($source) && self::registrableDomain((string) ($source['url'] ?? '')) === $domain) {
                return true;
            }
        }

        return false;
    }

    /** 業種の照合用に、NFKC・空白の除去・小文字化で整える（Company::normalizeName の手順1・2と同じ）。 */
    private static function normalizeIndustry(string $value): string
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_KC);
        $value = is_string($normalized) ? $normalized : $value;

        return mb_strtolower(preg_replace('/\s+/u', '', $value) ?? $value);
    }

    /**
     * URL から登録ドメイン（www とサブドメインを除いた本体）を取り出す。
     * co.jp などの第2レベルドメインは3ラベルで取る。取り出せなければ空文字。
     */
    private static function registrableDomain(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return '';
        }

        $labels = explode('.', mb_strtolower($host));

        if (($labels[0] ?? '') === 'www') {
            array_shift($labels);
        }

        $jpSecondLevel = ['co.jp', 'or.jp', 'ne.jp', 'ac.jp', 'go.jp', 'ed.jp', 'gr.jp', 'lg.jp', 'ad.jp'];
        $take = in_array(implode('.', array_slice($labels, -2)), $jpSecondLevel, true) ? 3 : 2;

        if (count($labels) < $take) {
            return '';
        }

        return implode('.', array_slice($labels, -$take));
    }

    /**
     * meta は AI に書かせず、サーバー側で入れる。grounded は、1段目の groundingMetadata に
     * 検索の記録があることを確かめた後にだけ true になる（このメソッドは確認の後に呼ぶ）。
     *
     * @return array{provider: string, model: string, grounded: bool, retrieved_at: string}
     */
    private static function serverMeta(string $model): array
    {
        return [
            'provider' => 'gemini',
            'model' => $model,
            'grounded' => true,
            'retrieved_at' => now('Asia/Tokyo')->toIso8601String(),
        ];
    }

    /**
     * 事実系の項目。R-P01-01（ラベル）・10・11・12・14・19。
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function factText(array $item, string $key, string $year): array
    {
        $item['label'] = self::FACT_LABEL;
        $text = (string) $item['text'];

        // R-P01-12・19：推し量る表現・個人情報らしい文字列を含む本文は捨てる
        if ($this->isRestoration($text) || $this->hasPii($text)) {
            $this->exclude("/{$key}: discarded (personal information)");

            return ['text' => '', 'uncertain' => true, 'label' => self::FACT_LABEL];
        }

        // R-P01-10：「確かな情報」なのに本文が空なのは矛盾した出力
        if ($item['uncertain'] === false && trim($text) === '') {
            throw new InvalidAiResponseException('gemini_invalid_response', ["/{$key}: uncertain is false but text is empty"]);
        }

        // R-P01-11：置換タグが残っている
        if (preg_match(self::TAG, $text) === 1) {
            $item['uncertain'] = true;
            $this->warnings[] = "/{$key}: masking tag remains";
        }

        // R-P01-14：今日の日付と合わない「〇年現在」などの時点の表現
        if (preg_match_all('/(\d{4})年(?:\d{1,2}月)?(?:\d{1,2}日)?(?:現在|時点)/u', $text, $matches) > 0) {
            foreach ($matches[1] as $stated) {
                if ($stated !== $year) {
                    $item['uncertain'] = true;
                    $this->warnings[] = "/{$key}: point-in-time expression does not match today_jst";
                    break;
                }
            }
        }

        return $item;
    }

    /**
     * 解釈系の配列（強み・弱み）。R-P01-01・11・12・19。
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function analysisList(array $items, string $key): array
    {
        $kept = [];

        foreach ($items as $index => $item) {
            $text = (string) $item['text'];

            if ($this->isRestoration($text) || $this->hasPii($text)) {
                $this->exclude("/{$key}/{$index}: discarded (personal information)");

                continue;
            }

            if (preg_match(self::TAG, $text) === 1) {
                $this->warnings[] = "/{$key}/{$index}: masking tag remains";
            }

            $kept[] = ['text' => $text, 'label' => self::ANALYSIS_LABEL];
        }

        return $kept;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function interviewQuestions(array $items): array
    {
        $kept = [];

        foreach ($items as $index => $item) {
            /** @var list<string> $points */
            $points = $item['answer_points'];
            $joined = $item['question'].' '.implode(' ', $points);

            if ($this->isRestoration($joined) || $this->hasPii($joined)) {
                $this->exclude("/interview_questions/{$index}: discarded (personal information)");

                continue;
            }

            if (preg_match(self::TAG, $joined) === 1) {
                $this->warnings[] = "/interview_questions/{$index}: masking tag remains";
            }

            $kept[] = ['question' => $item['question'], 'answer_points' => $points, 'label' => self::ANALYSIS_LABEL];
        }

        return $kept;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function sources(array $items): array
    {
        $kept = [];

        foreach ($items as $index => $item) {
            if (! str_starts_with((string) $item['url'], 'https://')) {
                $this->exclude("/sources/{$index}: url is not https");

                continue;
            }

            $kept[] = $item;
        }

        return $kept;
    }

    /**
     * 4.11 3.1.4 の Schema の形の確認。ラベルの値（const）と URL の https は、
     * 拒否せずに R-P01-01・06 で扱うため、ここでは確かめない。
     */
    private function checkSchema(mixed $data): void
    {
        if (! $this->object($data, '', self::TOP_KEYS)) {
            return;
        }

        /** @var array<string, mixed> $data */
        $this->string($data['company_name'], '/company_name', 120);

        if ($this->object($data['identified_company'], '/identified_company', ['name', 'industry', 'official_site_url'])) {
            /** @var array<string, mixed> $identified */
            $identified = $data['identified_company'];
            $this->string($identified['name'], '/identified_company/name', 120);
            $this->string($identified['industry'], '/identified_company/industry', 120);
            $this->string($identified['official_site_url'], '/identified_company/official_site_url', 500);
        }
        $this->factShape($data['business_overview'], '/business_overview');
        $this->factShape($data['selection_flow'], '/selection_flow');
        $this->factShape($data['job_info'], '/job_info');

        foreach (['strengths', 'weaknesses'] as $key) {
            foreach ($this->list($data[$key], "/{$key}", 5) as $i => $item) {
                if ($this->object($item, "/{$key}/{$i}", ['text', 'label'])) {
                    /** @var array<string, mixed> $item */
                    $this->string($item['text'], "/{$key}/{$i}/text", 700);
                    $this->string($item['label'], "/{$key}/{$i}/label");
                }
            }
        }

        foreach ($this->list($data['interview_questions'], '/interview_questions', 10) as $i => $item) {
            if ($this->object($item, "/interview_questions/{$i}", ['question', 'answer_points', 'label'])) {
                /** @var array<string, mixed> $item */
                $this->string($item['question'], "/interview_questions/{$i}/question", 300);
                $this->string($item['label'], "/interview_questions/{$i}/label");

                foreach ($this->list($item['answer_points'], "/interview_questions/{$i}/answer_points", 5) as $j => $point) {
                    $this->string($point, "/interview_questions/{$i}/answer_points/{$j}", 200);
                }
            }
        }

        $this->sourcesShape($data['sources']);
    }

    private function sourcesShape(mixed $value): void
    {
        foreach ($this->list($value, '/sources', 10) as $i => $item) {
            if (! is_array($item) || ($item !== [] && array_is_list($item))) {
                $this->errors[] = "/sources/{$i}: must be an object";

                continue;
            }

            // note は任意（出典の説明が無い応答もありうるため、必須にはしない）
            $missing = array_diff(['title', 'url', 'source_type'], array_keys($item));
            $extra = array_diff(array_keys($item), ['title', 'url', 'source_type', 'note']);

            foreach ($missing as $key) {
                $this->errors[] = "/sources/{$i}/{$key}: is required";
            }

            foreach ($extra as $key) {
                $this->errors[] = "/sources/{$i}/{$key}: is not allowed";
            }

            if ($missing !== []) {
                continue;
            }

            $this->string($item['title'], "/sources/{$i}/title", 200);

            // 題は出典カードの見出しとしてそのまま画面に出るため、空は認めない（2026-12-11 の決定）
            if (is_string($item['title']) && trim($item['title']) === '') {
                $this->errors[] = "/sources/{$i}/title: must not be empty";
            }

            $this->string($item['url'], "/sources/{$i}/url");

            if (array_key_exists('note', $item)) {
                $this->string($item['note'], "/sources/{$i}/note", 200);
            }

            if (! in_array($item['source_type'], ['official', 'news', 'other'], true)) {
                $this->errors[] = "/sources/{$i}/source_type: must be one of official, news, other";
            }
        }
    }

    private function factShape(mixed $item, string $path): void
    {
        if ($this->object($item, $path, ['text', 'uncertain', 'label'])) {
            /** @var array<string, mixed> $item */
            $this->string($item['text'], "{$path}/text", 1800);
            $this->string($item['label'], "{$path}/label");

            if (! is_bool($item['uncertain'])) {
                $this->errors[] = "{$path}/uncertain: must be a boolean";
            }
        }
    }

    /**
     * 必須のキーがすべてあり、ほかのキーがない（additionalProperties: false）オブジェクトか。
     *
     * @param  list<string>  $keys
     */
    private function object(mixed $value, string $path, array $keys): bool
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            $this->errors[] = ($path === '' ? '/' : $path).': must be an object';

            return false;
        }

        $missing = array_diff($keys, array_keys($value));
        $extra = array_diff(array_keys($value), $keys);

        foreach ($missing as $key) {
            $this->errors[] = "{$path}/{$key}: is required";
        }

        foreach ($extra as $key) {
            $this->errors[] = "{$path}/{$key}: is not allowed";
        }

        return $missing === [];
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $path, int $maxItems): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->errors[] = "{$path}: must be an array";

            return [];
        }

        if (count($value) > $maxItems) {
            $this->errors[] = "{$path}: must have at most {$maxItems} items";
        }

        return $value;
    }

    private function string(mixed $value, string $path, ?int $maxLength = null): void
    {
        if (! is_string($value)) {
            $this->errors[] = "{$path}: must be a string";

            return;
        }

        // 文字数は Unicode のコードポイントで数える（R-P01-02）
        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            $this->errors[] = "{$path}: must be at most {$maxLength} characters";
        }
    }

    /**
     * @param  array<string, mixed>  $groundingMetadata
     */
    private function hasGrounding(array $groundingMetadata): bool
    {
        $rendered = $groundingMetadata['searchEntryPoint']['renderedContent'] ?? null;
        $chunks = $groundingMetadata['groundingChunks'] ?? null;

        return (is_string($rendered) && trim($rendered) !== '')
            || (is_array($chunks) && $chunks !== []);
    }

    /**
     * R-P01-09 の検証エラーの文言。
     * groundingMetadata 自体が応答に無いのか、あるが検索の記録が無いのかで文言を分け、
     * error_logs の記録だけで失敗の段階を切り分けられるようにする（診断用）。
     *
     * @param  array<string, mixed>  $groundingMetadata
     */
    private function groundingError(array $groundingMetadata): string
    {
        return $groundingMetadata === []
            ? 'groundingMetadata: missing'
            : 'groundingMetadata: present but no search entry point and no grounding chunks ('.$this->groundingSummary($groundingMetadata).')';
    }

    /**
     * 検索の記録の概要（groundingChunks の件数と searchEntryPoint の有無）。
     * 検証エラーの文言に含め、/meta/grounded で落ちた場合にも検索の記録が
     * あったかどうかを error_logs から分かるようにする（診断用）。
     *
     * @param  array<string, mixed>  $groundingMetadata
     */
    private function groundingSummary(array $groundingMetadata): string
    {
        $chunks = $groundingMetadata['groundingChunks'] ?? null;
        $rendered = $groundingMetadata['searchEntryPoint']['renderedContent'] ?? null;

        return 'groundingChunks='.(is_array($chunks) ? count($chunks) : 0)
            .', searchEntryPoint='.(is_string($rendered) && trim($rendered) !== '' ? 'あり' : 'なし');
    }

    private function exclude(string $message): void
    {
        $this->warnings[] = $message;
        $this->excluded[] = $message;
    }

    private function isRestoration(string $text): bool
    {
        return preg_match(self::RESTORATION, $text) === 1;
    }

    private function hasPii(string $text): bool
    {
        foreach (self::PII_PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
