<?php

namespace Tests\Unit;

use App\Support\Ai\CompanyResearchValidator;
use App\Support\Ai\InvalidAiResponseException;
use Tests\TestCase;

/**
 * P-02 の応答の検証（4.11 3.2.3・3.2.4 の R-P02-01〜04）。値はすべて架空のもの。
 */
class CompanyTopicsValidatorTest extends TestCase
{
    private const TODAY = '2026-12-03';

    private const GROUNDING = ['groundingChunks' => [['web' => ['uri' => 'https://example.invalid/a', 'title' => 'a']]]];

    /**
     * @return array<string, mixed>
     */
    private function response(): array
    {
        return [
            'latest_topics' => [[
                'title' => '新製品の発表', 'summary' => '新製品を発表した。', 'published_at' => '2026-11-20',
                'url' => 'https://example.invalid/news/3', 'source_name' => '架空新聞', 'label' => CompanyResearchValidator::FACT_LABEL,
            ]],
            'sources' => [['title' => '架空新聞', 'url' => 'https://example.invalid/news/3', 'source_type' => 'news']],
            'uncertain' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $grounding
     * @return array{result: array<string, mixed>, warnings: list<string>, excluded: list<string>}
     */
    private function validate(array $data, array $grounding = self::GROUNDING): array
    {
        return (new CompanyResearchValidator)->validateTopics($data, $grounding, self::TODAY, 'gemini-3.5-flash-lite');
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

        $this->assertSame('gemini', $meta['provider']);
        $this->assertSame('gemini-3.5-flash-lite', $meta['model']);
        $this->assertTrue($meta['grounded']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+09:00$/', $meta['retrieved_at']);
    }

    public function test_empty_topics_with_uncertain_passes(): void
    {
        $data = $this->response();
        $data['latest_topics'] = [];
        $data['uncertain'] = true;

        $this->assertSame([], $this->validate($data)['result']['latest_topics']);
    }

    public function test_label_is_overwritten_by_server(): void
    {
        $data = $this->response();
        $data['latest_topics'][0]['label'] = 'AI分析情報';

        $this->assertSame(CompanyResearchValidator::FACT_LABEL, $this->validate($data)['result']['latest_topics'][0]['label']);
    }

    public function test_limits_are_rejected(): void
    {
        $data = $this->response();
        $data['latest_topics'] = array_fill(0, 6, $data['latest_topics'][0]);
        $data['latest_topics'][0]['title'] = str_repeat('あ', 201);
        $data['latest_topics'][1]['summary'] = str_repeat('あ', 701);

        // R-P02-01
        $errors = $this->rejectedErrors('gemini_invalid_response', fn () => $this->validate($data));

        $this->assertContains('/latest_topics: must have at most 5 items', $errors);
        $this->assertContains('/latest_topics/0/title: must be at most 200 characters', $errors);
        $this->assertContains('/latest_topics/1/summary: must be at most 700 characters', $errors);
    }

    public function test_research_keys_and_missing_uncertain_are_rejected(): void
    {
        $data = $this->response();
        unset($data['uncertain']);
        $data['business_overview'] = ['text' => '出力しない項目', 'uncertain' => false, 'label' => CompanyResearchValidator::FACT_LABEL];

        $errors = $this->rejectedErrors('gemini_invalid_response', fn () => $this->validate($data));

        $this->assertContains('/uncertain: is required', $errors);
        $this->assertContains('/business_overview: is not allowed', $errors);
    }

    public function test_http_url_and_future_date_elements_are_removed(): void
    {
        $data = $this->response();
        $data['latest_topics'][] = ['title' => '古い形式', 'summary' => 'http の記事。', 'published_at' => '2026-11-01', 'url' => 'http://example.invalid/news/4', 'source_name' => '架空通信', 'label' => CompanyResearchValidator::FACT_LABEL];
        $data['latest_topics'][] = ['title' => '未来の記事', 'summary' => '明日の記事。', 'published_at' => '2026-12-04', 'url' => 'https://example.invalid/news/5', 'source_name' => '架空通信', 'label' => CompanyResearchValidator::FACT_LABEL];

        $validated = $this->validate($data);

        // R-P02-02・03
        $this->assertCount(1, $validated['result']['latest_topics']);
        $this->assertSame([
            '/latest_topics/1: url is not https',
            '/latest_topics/2: published_at is in the future',
        ], $validated['excluded']);
    }

    public function test_not_grounded_is_rejected(): void
    {
        // R-P02-04。grounded_unverified の発生条件は「検索の記録が無い」ことだけ
        $this->rejectedErrors('grounded_unverified', fn () => $this->validate($this->response(), []));
        $this->rejectedErrors('grounded_unverified', fn () => $this->validate($this->response(), ['webSearchQueries' => ['サンプル精機']]));
    }

    public function test_personal_information_in_topic_is_discarded(): void
    {
        $data = $this->response();
        $data['latest_topics'][0]['summary'] = '問い合わせは 03-1234-5678 まで。';

        $validated = $this->validate($data);

        $this->assertSame([], $validated['result']['latest_topics']);
        $this->assertSame(['/latest_topics/0: discarded (personal information)'], $validated['excluded']);
    }
}
