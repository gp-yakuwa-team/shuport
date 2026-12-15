<?php

namespace Tests\Unit;

use App\Support\Ai\EsDraftValidator;
use App\Support\Ai\InvalidAiResponseException;
use Tests\TestCase;

/**
 * P-03 の応答の検証（4.11 3.3.3・3.3.5 の R-P03）。値はすべて架空のもの。
 */
class EsDraftValidatorTest extends TestCase
{
    private const IDS = ['q-1', 'q-2'];

    /**
     * @return array<string, mixed>
     */
    private function response(): array
    {
        return [
            'es_group_id' => 'es-1',
            'answers' => [
                ['question_id' => 'q-1', 'answer' => '志望の理由です。', 'count' => 8, 'status' => 'draft'],
                ['question_id' => 'q-2', 'answer' => '', 'count' => 0, 'status' => 'insufficient_information'],
            ],
            'warnings' => ['自己PRの材料が足りません'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $secrets
     * @return array{answers: array<string, array{answer: ?string, count: int, status: string}>, excluded: list<string>}
     */
    private function validate(array $data, array $secrets = []): array
    {
        return (new EsDraftValidator)->validate($data, self::IDS, $secrets);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function errors(array $data): array
    {
        try {
            $this->validate($data);
            $this->fail('InvalidAiResponseException was not thrown.');
        } catch (InvalidAiResponseException $e) {
            $this->assertSame('gemini_invalid_response', $e->reason);

            return $e->errors;
        }
    }

    public function test_valid_response_passes(): void
    {
        $validated = $this->validate($this->response());

        $this->assertSame(['answer' => '志望の理由です。', 'count' => 8, 'status' => 'draft'], $validated['answers']['q-1']);
        $this->assertSame('insufficient_information', $validated['answers']['q-2']['status']);
        $this->assertSame([], $validated['excluded']);
    }

    public function test_count_is_recounted_by_server(): void
    {
        $data = $this->response();
        $data['answers'][0]['count'] = 999;

        // R-P03-02
        $this->assertSame(8, $this->validate($data)['answers']['q-1']['count']);
    }

    public function test_missing_duplicated_and_unknown_ids_are_rejected(): void
    {
        $data = $this->response();
        $data['answers'][1]['question_id'] = 'q-1';
        $data['answers'][] = ['question_id' => 'q-9', 'answer' => 'x', 'count' => 1, 'status' => 'draft'];

        // R-P03-01・04
        $errors = $this->errors($data);

        $this->assertContains('/answers/1/question_id: is duplicated', $errors);
        $this->assertContains('/answers/2/question_id: is not in the input questions', $errors);
        $this->assertContains('/answers: question_id q-2 is missing', $errors);
        $this->assertContains('/answers: must have exactly 2 items', $errors);
    }

    public function test_missing_or_empty_es_group_id_is_rejected(): void
    {
        $data = $this->response();
        $data['es_group_id'] = '';
        // R-P03-15
        $this->assertContains('/es_group_id: must be a non-empty string', $this->errors($data));

        unset($data['es_group_id']);
        $this->assertContains('/es_group_id: is required', $this->errors($data));
    }

    public function test_warnings_limits_and_unknown_keys_are_rejected(): void
    {
        $data = $this->response();
        $data['warnings'] = array_fill(0, 21, 'a');
        $data['warnings'][0] = str_repeat('あ', 301);
        $data['answers'][0]['status'] = 'generated';
        $data['answers'][0]['draft'] = '古い形式';

        // R-P03-06
        $errors = $this->errors($data);

        $this->assertContains('/warnings: must have at most 20 items', $errors);
        $this->assertContains('/warnings/0: must be at most 300 characters', $errors);
        $this->assertContains('/answers/0/status: must be one of draft, transcribed_by_application, insufficient_information', $errors);
        $this->assertContains('/answers/0/draft: is not allowed', $errors);
    }

    public function test_tag_restoration_and_personal_information_discard_only_that_answer(): void
    {
        $data = $this->response();
        $data['answers'][0]['answer'] = '〒100-0001 東京都千代田区架空町1-2-3 に住んでいます。';
        $data['answers'][1]['answer'] = 'ログインIDは sample-login-id です。';

        // R-P03-07・08
        $validated = $this->validate($data, ['sample-login-id']);

        $this->assertNull($validated['answers']['q-1']['answer']);
        $this->assertNull($validated['answers']['q-2']['answer']);
        $this->assertSame([
            '/answers/0: discarded (personal information)',
            '/answers/1: discarded (personal information)',
        ], $validated['excluded']);
    }
}
