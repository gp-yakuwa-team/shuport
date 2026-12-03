<?php

namespace App\Support\Ai;

/**
 * GeminiApiService::generateContent() の応答。
 * 本文はデコードせずに文字列で返し、finishReason と groundingMetadata を
 * 呼び出し側で確かめられるようにする（4.11 2.6.3・3.1.6）。
 */
final readonly class GeminiResponse
{
    /**
     * @param  array<string, mixed>  $groundingMetadata
     */
    public function __construct(
        public string $text,
        public ?string $finishReason,
        public array $groundingMetadata,
        public string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}
}
