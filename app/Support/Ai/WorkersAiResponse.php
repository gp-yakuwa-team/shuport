<?php

namespace App\Support\Ai;

/**
 * WorkersAiApiService::generateContent() の応答。
 * 本文はデコードせずに文字列で返し、finish_reason の確認と JSON の検証は呼び出し側で行う（4.11 2.6.3・4.1）。
 */
final readonly class WorkersAiResponse
{
    public function __construct(
        public string $text,
        public ?string $finishReason,
        public string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}
}
