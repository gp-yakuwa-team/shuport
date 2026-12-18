<?php

namespace Tests\Unit;

use App\Support\Ai\CompanyResearchValidator;
use App\Support\Ai\InvalidAiResponseException;
use Tests\TestCase;

/**
 * P-01 の応答の検証（4.11 3.1.4・3.1.5、UT-P01-02・03・07・08・09）。値はすべて架空のもの。
 */
class CompanyResearchValidatorTest extends TestCase
{
    private const TODAY = '2026-12-02';

    private const GROUNDING = ['groundingChunks' => [['web' => ['uri' => 'https://example.invalid/a', 'title' => 'a']]]];

    /**
     * @return array<string, mixed>
     */
    private function response(): array
    {
        return [
            'company_name' => '株式会社サンプル精機',
            'identified_company' => ['name' => '株式会社サンプル精機', 'industry' => '製造業', 'official_site_url' => 'https://example.invalid/'],
            'business_overview' => ['text' => '精密部品の設計・製造を行う企業。', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL],
            'strengths' => [['text' => '一品物の設計対応力を強みとする。', 'label' => CompanyResearchValidator::ANALYSIS_LABEL]],
            'weaknesses' => [['text' => '公開情報が少ない。', 'label' => CompanyResearchValidator::ANALYSIS_LABEL]],
            'selection_flow' => ['text' => '書類選考、一次面接、最終面接の順。', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL],
            'interview_questions' => [['question' => '志望動機を教えてください。', 'answer_points' => ['設計への関心'], 'label' => CompanyResearchValidator::ANALYSIS_LABEL]],
            'sources' => [['title' => '公式採用サイト', 'url' => 'https://example.invalid/recruit', 'source_type' => 'official', 'note' => '採用情報の公式ページ']],
            'job_info' => ['text' => '生産設備の設計を担当する技術職を募集。', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $grounding
     * @return array{result: array<string, mixed>, warnings: list<string>, excluded: list<string>}
     */
    private function validate(array $data, array $grounding = self::GROUNDING): array
    {
        return (new CompanyResearchValidator)->validate($data, '株式会社サンプル精機', '製造業', $grounding, self::TODAY, 'gemini-3.5-flash-lite');
    }

    private function assertRejected(string $reason, callable $callback): void
    {
        try {
            $callback();
            $this->fail('InvalidAiResponseException was not thrown.');
        } catch (InvalidAiResponseException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    /**
     * @return list<string>
     */
    private function rejectedErrors(string $reason, callable $callback): array
    {
        try {
            $callback();
            $this->fail('InvalidAiResponseException was not thrown.');
        } catch (InvalidAiResponseException $e) {
            $this->assertSame($reason, $e->reason);

            return $e->errors;
        }
    }

    public function test_valid_response_passes_without_warnings(): void
    {
        $validated = $this->validate($this->response());

        $result = $validated['result'];
        unset($result['meta']);
        $this->assertSame($this->response(), $result);
        $this->assertSame([], $validated['warnings']);
    }

    public function test_meta_is_filled_by_server(): void
    {
        $meta = $this->validate($this->response())['result']['meta'];

        // meta は AI に書かせず、サーバー側で入れる。grounded は検索の記録の確認が済んだ印
        $this->assertSame('gemini', $meta['provider']);
        $this->assertSame('gemini-3.5-flash-lite', $meta['model']);
        $this->assertTrue($meta['grounded']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+09:00$/', $meta['retrieved_at']);
    }

    public function test_meta_from_ai_is_rejected(): void
    {
        $data = $this->response();
        $data['meta'] = ['provider' => 'gemini', 'model' => 'gemini-3.5-flash-lite', 'grounded' => true, 'retrieved_at' => '2026-12-02T10:00:00+09:00'];

        try {
            $this->validate($data);
            $this->fail('InvalidAiResponseException was not thrown.');
        } catch (InvalidAiResponseException $e) {
            $this->assertSame('gemini_invalid_response', $e->reason);
            $this->assertContains('/meta: is not allowed', $e->errors);
        }
    }

    public function test_labels_are_overwritten_by_server(): void
    {
        $data = $this->response();
        $data['business_overview']['label'] = 'AI分析情報';
        $data['strengths'][0]['label'] = '事実';
        $data['interview_questions'][0]['label'] = 'x';

        $result = $this->validate($data)['result'];

        // UT-P01-02（R-P01-01）
        $this->assertSame(CompanyResearchValidator::FACT_LABEL, $result['business_overview']['label']);
        $this->assertSame(CompanyResearchValidator::ANALYSIS_LABEL, $result['strengths'][0]['label']);
        $this->assertSame(CompanyResearchValidator::ANALYSIS_LABEL, $result['interview_questions'][0]['label']);
    }

    public function test_not_grounded_is_rejected(): void
    {
        // UT-P01-03（R-P01-09）。grounded_unverified の発生条件は「検索の記録が無い」ことだけ
        $this->assertRejected('grounded_unverified', fn () => $this->validate($this->response(), []));
        $this->assertRejected('grounded_unverified', fn () => $this->validate($this->response(), ['webSearchQueries' => ['サンプル精機']]));
    }

    public function test_grounding_error_distinguishes_missing_from_present(): void
    {
        // groundingMetadata 自体が無い場合と、あるが検索の記録が無い場合で文言が分かれる（診断用）
        $missing = $this->rejectedErrors('grounded_unverified', fn () => $this->validate($this->response(), []));
        $this->assertSame(['groundingMetadata: missing'], $missing);

        $present = $this->rejectedErrors('grounded_unverified', fn () => $this->validate($this->response(), ['webSearchQueries' => ['株式会社サンプル精機']]));
        $this->assertSame(['groundingMetadata: present but no search entry point and no grounding chunks (groundingChunks=0, searchEntryPoint=なし)'], $present);
    }

    public function test_search_entry_point_alone_counts_as_grounding(): void
    {
        $validated = $this->validate($this->response(), ['searchEntryPoint' => ['renderedContent' => '<div>候補</div>']]);

        $this->assertSame([], $validated['warnings']);
    }

    public function test_other_company_is_rejected(): void
    {
        $data = $this->response();
        $data['company_name'] = '株式会社ベツモノ';

        // UT-P01-07（R-P01-13）
        $this->assertRejected('gemini_invalid_response', fn () => $this->validate($data));
    }

    public function test_variant_name_with_identity_evidence_passes(): void
    {
        $data = $this->response();
        // 表記ゆれ（カナ表記）で会社名の文字列は一致しないが、同定情報が同じ会社を指す
        $data['company_name'] = 'サンプルセイキ';
        $data['identified_company'] = ['name' => 'サンプルセイキ', 'industry' => '製造業', 'official_site_url' => 'https://example.invalid/'];

        // R-P01-13（表記ゆれは、業種の一致と公式サイトのドメインが出典に含まれることで通す）
        $validated = $this->validate($data);
        $this->assertContains('/company_name: differs from the input company name but identity evidence matches', $validated['warnings']);
    }

    public function test_variant_name_without_official_site_is_rejected(): void
    {
        $data = $this->response();
        $data['company_name'] = 'サンプルセイキ';
        $data['identified_company'] = ['name' => 'サンプルセイキ', 'industry' => '製造業', 'official_site_url' => ''];

        $this->assertRejected('gemini_invalid_response', fn () => $this->validate($data));
    }

    public function test_variant_name_with_mismatched_industry_is_rejected(): void
    {
        $data = $this->response();
        $data['company_name'] = 'サンプルセイキ';
        $data['identified_company'] = ['name' => 'サンプルセイキ', 'industry' => '小売業', 'official_site_url' => 'https://example.invalid/'];

        $this->assertRejected('gemini_invalid_response', fn () => $this->validate($data));
    }

    public function test_inconsistent_identified_name_is_rejected(): void
    {
        $data = $this->response();
        // company_name と同定した正式名が別の会社を指す（出力の中で食い違う）場合は通さない
        $data['company_name'] = 'サンプルセイキ';
        $data['identified_company'] = ['name' => '株式会社ベツモノ', 'industry' => '製造業', 'official_site_url' => 'https://example.invalid/'];

        $this->assertRejected('gemini_invalid_response', fn () => $this->validate($data));
    }

    public function test_company_not_identified_is_rejected(): void
    {
        $data = $this->response();
        $data['identified_company'] = ['name' => '', 'industry' => '', 'official_site_url' => ''];

        $errors = $this->rejectedErrors('gemini_invalid_response', fn () => $this->validate($data));
        $this->assertContains('/identified_company/name: company not identified', $errors);
    }

    public function test_empty_source_title_is_rejected(): void
    {
        $data = $this->response();
        $data['sources'][0]['title'] = '';

        // 題は出典カードの見出しとしてそのまま画面に出るため、空は Schema 違反にする（2026-12-11 の決定）
        $errors = $this->rejectedErrors('gemini_invalid_response', fn () => $this->validate($data));
        $this->assertContains('/sources/0/title: must not be empty', $errors);
    }

    public function test_http_url_source_is_removed(): void
    {
        $data = $this->response();
        $data['sources'][] = ['title' => 'x', 'url' => 'http://example.invalid', 'source_type' => 'other'];

        $validated = $this->validate($data);

        // UT-P01-08（R-P01-06）
        $this->assertCount(1, $validated['result']['sources']);
        $this->assertCount(1, $validated['warnings']);
        $this->assertCount(1, $validated['excluded']);
    }

    public function test_remaining_tag_marks_fact_uncertain_without_restoring(): void
    {
        $data = $this->response();
        $data['business_overview']['text'] = '本社の連絡先は[電話番号]。精密部品の企業。';

        $validated = $this->validate($data);

        // UT-P01-09（R-P01-11）
        $this->assertTrue($validated['result']['business_overview']['uncertain']);
        $this->assertSame('本社の連絡先は[電話番号]。精密部品の企業。', $validated['result']['business_overview']['text']);
        $this->assertNotEmpty($validated['warnings']);
        // 除外はしていないので、error_logs に残す対象にはならない
        $this->assertSame([], $validated['excluded']);
    }

    public function test_restoration_and_personal_information_are_discarded(): void
    {
        $data = $this->response();
        $data['strengths'][] = ['text' => '[学校名]はおそらく架空大学', 'label' => CompanyResearchValidator::ANALYSIS_LABEL];
        $data['weaknesses'][] = ['text' => '担当は 03-1234-5678 まで', 'label' => CompanyResearchValidator::ANALYSIS_LABEL];
        $data['selection_flow']['text'] = '問い合わせは saiyo@example.invalid';

        $validated = $this->validate($data);

        // R-P01-12・19
        $this->assertCount(1, $validated['result']['strengths']);
        $this->assertCount(1, $validated['result']['weaknesses']);
        $this->assertSame(['text' => '', 'uncertain' => true, 'label' => CompanyResearchValidator::FACT_LABEL], $validated['result']['selection_flow']);
    }

    public function test_certain_but_empty_fact_is_rejected(): void
    {
        $data = $this->response();
        $data['selection_flow'] = ['text' => '', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL];

        // R-P01-10
        $this->assertRejected('gemini_invalid_response', fn () => $this->validate($data));
    }

    public function test_outdated_point_in_time_expression_marks_uncertain(): void
    {
        $data = $this->response();
        $data['business_overview']['text'] = '2024年現在、従業員は300名。';

        $validated = $this->validate($data);

        // R-P01-14
        $this->assertTrue($validated['result']['business_overview']['uncertain']);
    }

    public function test_schema_violations_are_rejected_with_paths(): void
    {
        $data = $this->response();
        $data['business_overview']['text'] = str_repeat('あ', 1801);
        $data['strengths'] = array_fill(0, 6, ['text' => 'x', 'label' => CompanyResearchValidator::ANALYSIS_LABEL]);
        $data['extra'] = 'x';
        unset($data['sources']);

        try {
            $this->validate($data);
            $this->fail('InvalidAiResponseException was not thrown.');
        } catch (InvalidAiResponseException $e) {
            // R-P01-02・03 と additionalProperties・required
            $this->assertSame('gemini_invalid_response', $e->reason);
            $this->assertContains('/sources: is required', $e->errors);
            $this->assertContains('/extra: is not allowed', $e->errors);
        }

        $data = $this->response();
        $data['business_overview']['text'] = str_repeat('あ', 1801);
        $this->assertRejected('gemini_invalid_response', fn () => $this->validate($data));

        $data = $this->response();
        $data['strengths'] = array_fill(0, 6, ['text' => 'x', 'label' => CompanyResearchValidator::ANALYSIS_LABEL]);
        $this->assertRejected('gemini_invalid_response', fn () => $this->validate($data));
    }
}
