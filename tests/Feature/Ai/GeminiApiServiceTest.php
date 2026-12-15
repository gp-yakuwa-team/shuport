<?php

namespace Tests\Feature\Ai;

use App\Support\Ai\AiServiceException;
use App\Support\Ai\GeminiApiService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * GeminiApiService の2つの入口の検証。
 * generateResult()（P-04・P-05 が使う）の送る内容が変わらないことと、
 * generateContent()（P-01 が使う。4.11 2.2・2.6）の送る内容と応答の読み方を確かめる。
 */
class GeminiApiServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.gemini.api_key' => 'test-gemini-key',
            'ai.gemini.model' => 'gemini-3.5-flash-lite',
            'ai.gemini.paid_project_verified' => true,
        ]);
    }

    public function test_generate_result_request_body_is_unchanged(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{"industry":"商社"}']]]]],
            ]),
        ]);

        $result = app(GeminiApiService::class)->generateResult('prompt-text', 12);

        $this->assertSame(['industry' => '商社'], $result->data);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
            && $request->data() === [
                'contents' => [['parts' => [['text' => 'prompt-text']]]],
                'generationConfig' => ['responseMimeType' => 'application/json'],
            ]);
    }

    public function test_generate_content_sends_system_instruction_grounding_and_parameters(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'answer']]],
                    'finishReason' => 'STOP',
                ]],
            ]),
        ]);

        app(GeminiApiService::class)->generateContent('system-text', 'user-text', [
            'timeout' => 15,
            'grounding' => true,
            'temperature' => 0.2,
            'top_p' => 0.95,
            'max_output_tokens' => 8192,
            'thinking_budget' => 512,
        ]);

        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return $body['systemInstruction'] === ['parts' => [['text' => 'system-text']]]
                && $body['contents'] === [['role' => 'user', 'parts' => [['text' => 'user-text']]]]
                && $body['tools'] === [['google_search' => []]]
                && str_contains($request->body(), '"google_search":{}')
                && $body['generationConfig'] === [
                    'temperature' => 0.2,
                    'topP' => 0.95,
                    'maxOutputTokens' => 8192,
                    'thinkingConfig' => ['thinkingBudget' => 512],
                ];
        });
    }

    public function test_generate_content_omits_thinking_config_when_budget_is_null(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'answer']]],
                    'finishReason' => 'STOP',
                ]],
            ]),
        ]);

        app(GeminiApiService::class)->generateContent('system-text', 'user-text', [
            'timeout' => 15,
            'temperature' => 0.6,
            'top_p' => 0.95,
            'max_output_tokens' => 8192,
            'thinking_budget' => null,
        ]);

        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return $body['generationConfig'] === [
                'temperature' => 0.6,
                'topP' => 0.95,
                'maxOutputTokens' => 8192,
            ];
        });
    }

    public function test_generate_content_sends_json_schema_without_schema_keyword(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{}']]], 'finishReason' => 'STOP']],
            ]),
        ]);

        app(GeminiApiService::class)->generateContent('system-text', 'user-text', [
            'timeout' => 10,
            'json_schema' => [
                '$schema' => 'https://json-schema.org/draft/2020-12/schema',
                'type' => 'object',
            ],
        ]);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $body['generationConfig'] === [
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => ['type' => 'object'],
            ] && ! array_key_exists('tools', $body);
        });
    }

    public function test_generate_content_strips_length_constraints_from_sent_schema(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{}']]], 'finishReason' => 'STOP']],
            ]),
        ]);

        app(GeminiApiService::class)->generateContent('system-text', 'user-text', [
            'timeout' => 10,
            'json_schema' => [
                '$schema' => 'https://json-schema.org/draft/2020-12/schema',
                'type' => 'object',
                'maxProperties' => 5,
                'properties' => [
                    'title' => ['type' => 'string', 'maxLength' => 100, 'minLength' => 1, 'pattern' => '^.+$'],
                    'tags' => ['type' => 'array', 'maxItems' => 3, 'minItems' => 1, 'items' => ['type' => 'string', 'maxLength' => 20]],
                    'score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10],
                ],
                '$defs' => [
                    'item' => ['type' => 'string', 'maxLength' => 50],
                ],
            ],
        ]);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $body['generationConfig'] === [
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'pattern' => '^.+$'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10],
                    ],
                    '$defs' => [
                        'item' => ['type' => 'string'],
                    ],
                ],
            ] && ! array_key_exists('tools', $body);
        });
    }

    public function test_generate_content_returns_text_finish_reason_metadata_and_tokens(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [
                        ['text' => 'thinking...', 'thought' => true],
                        ['text' => '{"a":'],
                        ['text' => '1}'],
                    ]],
                    'finishReason' => 'MAX_TOKENS',
                    'groundingMetadata' => ['webSearchQueries' => ['q']],
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 20],
            ]),
        ]);

        $response = app(GeminiApiService::class)->generateContent('s', 'u', ['timeout' => 25]);

        $this->assertSame('{"a":1}', $response->text);
        $this->assertSame('MAX_TOKENS', $response->finishReason);
        $this->assertSame(['webSearchQueries' => ['q']], $response->groundingMetadata);
        $this->assertSame('gemini-3.5-flash-lite', $response->model);
        $this->assertSame(10, $response->inputTokens);
        $this->assertSame(20, $response->outputTokens);
    }

    public function test_generate_content_failure_carries_http_status(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 429)]);

        try {
            app(GeminiApiService::class)->generateContent('s', 'u', ['timeout' => 25]);
            $this->fail('AiServiceException was not thrown.');
        } catch (AiServiceException $e) {
            $this->assertSame(429, $e->getCode());
        }
    }

    public function test_generate_content_connection_failure_has_code_zero(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        try {
            app(GeminiApiService::class)->generateContent('s', 'u', ['timeout' => 25]);
            $this->fail('AiServiceException was not thrown.');
        } catch (AiServiceException $e) {
            $this->assertSame(0, $e->getCode());
        }
    }

    public function test_generate_content_is_not_sent_when_unavailable(): void
    {
        config(['ai.gemini.paid_project_verified' => false]);
        Http::fake();

        $this->expectException(AiServiceException::class);

        try {
            app(GeminiApiService::class)->generateContent('s', 'u', ['timeout' => 25]);
        } finally {
            Http::assertNothingSent();
        }
    }
}
