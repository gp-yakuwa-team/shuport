<?php

namespace App\Support\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * サブAI（Cloudflare Workers AI）のクライアント。
 * 入出力は GeminiApiService と同じ形（プロンプト → JSON の配列）にそろえる。
 */
class WorkersAiApiService
{
    public function isAvailable(): bool
    {
        return ! empty(config('ai.workers_ai.account_id'))
            && ! empty(config('ai.workers_ai.api_token'));
    }

    /**
     * プロンプトを送り、JSON 形式の応答をデコードして返す。
     *
     * @return array<string, mixed>
     *
     * @throws AiServiceException 呼び出しに失敗した、または応答を JSON として読めなかったとき
     */
    public function generateJson(string $prompt): array
    {
        return $this->generateResult($prompt)->data;
    }

    /**
     * 応答本文に加えて、実際に使ったモデルとトークン数を返す。
     *
     * @throws AiServiceException
     */
    public function generateResult(string $prompt, ?int $timeoutSeconds = null): AiResult
    {
        if (! $this->isAvailable()) {
            throw new AiServiceException('Workers AI is not available (account id or token missing).');
        }

        $accountId = (string) config('ai.workers_ai.account_id');
        $model = (string) config('ai.workers_ai.model');

        // 時間切れなどの接続エラーも AI の失敗として扱う（GeminiApiService と同じ）
        try {
            $response = Http::withToken((string) config('ai.workers_ai.api_token'))
                ->timeout($timeoutSeconds ?? 30)
                ->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/{$model}", [
                    'messages' => [
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new AiServiceException('Workers AI request could not be completed (connection or timeout).', 0);
        }

        if ($response->failed()) {
            throw new AiServiceException("Workers AI request failed with status {$response->status()}.");
        }

        $result = $response->json('result.response');

        if (is_array($result)) {
            /** @var array<string, mixed> $result */
            return new AiResult(
                $result,
                $model,
                $this->tokenCount($response->json('result.usage.prompt_tokens')),
                $this->tokenCount($response->json('result.usage.completion_tokens')),
            );
        }

        if (is_string($result)) {
            $decoded = json_decode($result, true);

            if (is_array($decoded)) {
                /** @var array<string, mixed> $decoded */
                return new AiResult(
                    $decoded,
                    $model,
                    $this->tokenCount($response->json('result.usage.prompt_tokens')),
                    $this->tokenCount($response->json('result.usage.completion_tokens')),
                );
            }
        }

        throw new AiServiceException('Workers AI response was not valid JSON.');
    }

    /**
     * システム指示と入力を分けて送り、応答の本文と finish_reason を返す（4.11 2.2・4.1）。
     * JSON Schema は response_format で指定する。対応していないモデルもあるため、
     * Schema はシステム指示の末尾にも書いておく（呼び出し側）。
     * generateResult() とは別の入口で、generateResult() の送る内容は変えない。
     *
     * @param  array{
     *     timeout: int,
     *     json_schema?: array<string, mixed>,
     *     temperature?: float,
     *     top_p?: float,
     *     max_tokens?: int,
     * }  $options
     *
     * @throws AiServiceException 呼び出しに失敗したとき。コードは HTTP ステータス（接続の失敗・時間切れは 0）
     */
    public function generateContent(string $systemInstruction, string $userText, array $options): WorkersAiResponse
    {
        if (! $this->isAvailable()) {
            throw new AiServiceException('Workers AI is not available (account id or token missing).');
        }

        $accountId = (string) config('ai.workers_ai.account_id');
        $model = (string) config('ai.workers_ai.model');

        $body = array_filter([
            'messages' => [
                ['role' => 'system', 'content' => $systemInstruction],
                ['role' => 'user', 'content' => $userText],
            ],
            'temperature' => $options['temperature'] ?? null,
            'top_p' => $options['top_p'] ?? null,
            'max_tokens' => $options['max_tokens'] ?? null,
        ], fn (mixed $value): bool => $value !== null);

        if (isset($options['json_schema'])) {
            $schema = $options['json_schema'];
            unset($schema['$schema']);
            $body['response_format'] = ['type' => 'json_schema', 'json_schema' => $schema];
        }

        try {
            $response = Http::withToken((string) config('ai.workers_ai.api_token'))
                ->timeout($options['timeout'])
                ->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/{$model}", $body);
        } catch (ConnectionException) {
            throw new AiServiceException('Workers AI request could not be completed (connection or timeout).', 0);
        }

        if ($response->failed()) {
            throw new AiServiceException("Workers AI request failed with status {$response->status()}.", $response->status());
        }

        $result = $response->json('result.response');

        // JSON の形式を指定すると、本文がデコード済みで返ることがある
        $text = match (true) {
            is_string($result) => $result,
            is_array($result) => (string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => '',
        };

        $finishReason = $response->json('result.finish_reason') ?? $response->json('result.choices.0.finish_reason');

        return new WorkersAiResponse(
            $text,
            is_string($finishReason) ? $finishReason : null,
            $model,
            $this->tokenCount($response->json('result.usage.prompt_tokens')),
            $this->tokenCount($response->json('result.usage.completion_tokens')),
        );
    }

    private function tokenCount(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }
}
