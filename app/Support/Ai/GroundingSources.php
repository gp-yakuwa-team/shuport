<?php

namespace App\Support\Ai;

/**
 * Gemini の groundingMetadata から、検索候補（HTML）と出典の URL をサーバー側で取り出す（4.11 3.1.6）。
 */
final class GroundingSources
{
    /**
     * 検索候補の HTML。保存の前に、script 要素・on で始まる属性・javascript: の URL だけを取り除く。
     * 許可したタグだけを残す処理はしない（Google の決まりで、返されたとおりに表示するため。決定23）。
     *
     * @param  array<string, mixed>  $groundingMetadata
     */
    public static function searchSuggestionsHtml(array $groundingMetadata): ?string
    {
        $html = $groundingMetadata['searchEntryPoint']['renderedContent'] ?? null;

        if (! is_string($html) || trim($html) === '') {
            return null;
        }

        $html = preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $html) ?? '';
        $html = preg_replace('#<script\b[^>]*/?>#i', '', $html) ?? '';
        $html = preg_replace('#\s+on[a-z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? '';
        $html = preg_replace('#\s+([a-z0-9_:-]+)\s*=\s*(?:"\s*javascript:[^"]*"|\'\s*javascript:[^\']*\'|javascript:[^\s>]+)#i', '', $html) ?? '';

        return trim($html) === '' ? null : $html;
    }

    /**
     * 出典の URL の一覧。https:// で始まるものだけを、出てきた順に重複なく返す。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @return list<string>
     */
    public static function sourceLinks(array $groundingMetadata): array
    {
        $chunks = $groundingMetadata['groundingChunks'] ?? [];
        $links = [];

        if (! is_array($chunks)) {
            return [];
        }

        foreach ($chunks as $chunk) {
            $uri = is_array($chunk) ? ($chunk['web']['uri'] ?? null) : null;

            if (is_string($uri) && str_starts_with($uri, 'https://') && filter_var($uri, FILTER_VALIDATE_URL) !== false) {
                $links[$uri] = true;
            }
        }

        return array_keys($links);
    }
}
