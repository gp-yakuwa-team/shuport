<?php

namespace App\Support\Ai;

/**
 * AI の応答本文を JSON として読む。BOM・前後の空白・Markdown のコードフェンスを
 * 取り除いてからデコードする（4.11 2.6.3 の手順2）。
 */
final class AiJsonText
{
    /**
     * @return array<string, mixed>|null オブジェクトとして読めなかったときは null
     */
    public static function decode(string $text): ?array
    {
        $text = trim(preg_replace('/^\x{FEFF}/u', '', $text) ?? $text);

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $text, $matches) === 1) {
            $text = $matches[1];
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
