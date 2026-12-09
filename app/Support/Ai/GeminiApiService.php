<?php

namespace App\Support\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use stdClass;

/**
 * メインAI（Gemini）のクライアント。
 * 機能ごとのプロンプトと入出力の形式は AI設計書 V5 が正本で、ここでは
 * 「プロンプトを送って JSON の応答を配列で受け取る」ところだけを担う。
 */
class GeminiApiService
{
    /**
     * 呼び出しができる状態かどうか。
     * キーが未設定のときと、課金プロジェクトでの規約確認が済んでいないとき
     * （決定12）は false を返し、呼び出し側は「メインAIが使えない」として扱う。
     */
    public function isAvailable(): bool
    {
        return ! empty(config('ai.gemini.api_key'))
            && (bool) config('ai.gemini.paid_project_verified');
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
            throw new AiServiceException('Gemini is not available (API key missing or paid project not verified).');
        }

        $model = (string) config('ai.gemini.model');

        // 時間切れなどの接続エラーも AI の失敗として扱い、切り替えの対象にする
        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => (string) config('ai.gemini.api_key'),
            ])->timeout($timeoutSeconds ?? 30)->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [
                    ['parts' => [['text' => $prompt]]],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                ],
            ]);
        } catch (ConnectionException) {
            throw new AiServiceException('Gemini request could not be completed (connection or timeout).', 0);
        }

        if ($response->failed()) {
            throw new AiServiceException("Gemini request failed with status {$response->status()}.");
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if (! is_string($text)) {
            throw new AiServiceException('Gemini response did not contain text content.');
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw new AiServiceException('Gemini response was not valid JSON.');
        }

        /** @var array<string, mixed> $decoded */
        return new AiResult(
            $decoded,
            $model,
            $this->tokenCount($response->json('usageMetadata.promptTokenCount')),
            $this->tokenCount($response->json('usageMetadata.candidatesTokenCount')),
        );
    }

    /**
     * システム指示と入力を別の枠に分けて送る（4.11 2.2）。
     * 検索連携（Google Search Grounding）・応答の JSON Schema・生成パラメータを指定できる。
     * 本文はデコードせずに返し、finishReason の確認と JSON の検証は呼び出し側で行う（4.11 2.6.3）。
     * generateResult() とは別の入口で、generateResult() の送る内容は変えない。
     *
     * @param  array{
     *     timeout: int,
     *     grounding?: bool,
     *     json_schema?: array<string, mixed>,
     *     temperature?: float,
     *     top_p?: float,
     *     max_output_tokens?: int,
     *     thinking_budget?: ?int,
     * }  $options
     *
     * @throws AiServiceException 呼び出しに失敗したとき。コードは HTTP ステータス（接続の失敗・時間切れは 0）
     */
    public function generateContent(string $systemInstruction, string $userText, array $options): GeminiResponse
    {
        if (! $this->isAvailable()) {
            throw new AiServiceException('Gemini is not available (API key missing or paid project not verified).');
        }

        $model = (string) config('ai.gemini.model');

        $generationConfig = array_filter([
            'temperature' => $options['temperature'] ?? null,
            'topP' => $options['top_p'] ?? null,
            'maxOutputTokens' => $options['max_output_tokens'] ?? null,
        ], fn (mixed $value): bool => $value !== null);

        // thinking_budget が null のときは thinkingConfig を送らない。
        // 指定モデル（gemini-3.5-flash-lite）は thinkingConfig を受け付けず 400 になるため。
        if (($options['thinking_budget'] ?? null) !== null) {
            $generationConfig['thinkingConfig'] = ['thinkingBudget' => $options['thinking_budget']];
        }

        if (isset($options['json_schema'])) {
            $schema = $options['json_schema'];
            unset($schema['$schema']);
            $generationConfig['responseMimeType'] = 'application/json';
            $generationConfig['responseJsonSchema'] = $this->withoutLengthConstraints($schema);
        }

        $body = [
            'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userText]]],
            ],
        ];

        if ($generationConfig !== []) {
            $body['generationConfig'] = $generationConfig;
        }

        if (($options['grounding'] ?? false) === true) {
            $body['tools'] = [['google_search' => new stdClass]];
        }

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => (string) config('ai.gemini.api_key'),
            ])->timeout($options['timeout'])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $body);
        } catch (ConnectionException) {
            throw new AiServiceException('Gemini request could not be completed (connection or timeout).', 0);
        }

        if ($response->failed()) {
            throw new AiServiceException("Gemini request failed with status {$response->status()}.", $response->status());
        }

        $parts = $response->json('candidates.0.content.parts');
        $text = '';

        if (is_array($parts)) {
            foreach ($parts as $part) {
                // 思考の部分は本文に混ぜない（4.11 4.1）
                if (is_array($part) && is_string($part['text'] ?? null) && ($part['thought'] ?? false) !== true) {
                    $text .= $part['text'];
                }
            }
        }

        $finishReason = $response->json('candidates.0.finishReason');
        $groundingMetadata = $response->json('candidates.0.groundingMetadata');

        return new GeminiResponse(
            $text,
            is_string($finishReason) ? $finishReason : null,
            is_array($groundingMetadata) ? $groundingMetadata : [],
            $model,
            $this->tokenCount($response->json('usageMetadata.promptTokenCount')),
            $this->tokenCount($response->json('usageMetadata.candidatesTokenCount')),
        );
    }

    /**
     * 送信するスキーマから、長さの制限（文字数・件数・プロパティ数）を取り除く。
     * 企業研究・最新トピックスの整形用スキーマは長さの制限が多く、Gemini が
     * 「制約の状態数が多すぎる」として 400 を返すため（2026-12-09 に実測で確認）。
     * 長さの検証そのものは、応答を受けた側の検証（CompanyResearchValidator 等）で行う。
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function withoutLengthConstraints(array $schema): array
    {
        foreach (['minLength', 'maxLength', 'minItems', 'maxItems', 'minProperties', 'maxProperties'] as $key) {
            unset($schema[$key]);
        }

        foreach ($schema as $key => $value) {
            if (is_array($value)) {
                $schema[$key] = $this->withoutLengthConstraints($value);
            }
        }

        return $schema;
    }

    private function tokenCount(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }
}
