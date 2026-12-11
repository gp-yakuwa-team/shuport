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
        return array_map(fn (array $source): string => $source['url'], self::sources($groundingMetadata));
    }

    /**
     * 出典の一覧（URL・ページの題・短い説明）。整形結果（2段目）の sources を正とする。
     * groundingChunks の題はドメイン名しか得られず、URL もリダイレクト URL になるため、
     * 実際のページの題と URL が書ける整形結果を使う（2026-12-11 の決定）。
     * 捏造を防ぐため、整形結果の出典は、次のどちらかに当てはまるものだけを残す。
     * (1) URL が1段目の答え（prose）の本文に含まれている。
     * (2) URL のホストが、検索で実際に返ったドメイン（groundingChunks の title）と同じドメインである。
     * prose は URL を本文に書かないため、(1) だけでは全件が落ちて chunks 由来（ドメイン名・
     * リダイレクト URL）にフォールバックしてしまう。そのため (2) を足した（2026-12-11 の追加決定）。
     * 整形結果から1件も残らなかった場合は、groundingChunks 由来の一覧にフォールバックする
     * （その場合の題はドメイン名、URL はリダイレクト URL になり、note は URL が一致した
     * 整形結果のものだけが付く）。
     * https:// で始まるものだけを、出てきた順に重複なく返す。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @param  list<array<string, mixed>>  $stageSources  整形結果の sources
     * @param  string|null  $prose  1段目の答えの本文。渡されたときだけ、出典の照合をする
     * @return list<array{url: string, title: ?string, note: string}>
     */
    public static function sources(array $groundingMetadata, array $stageSources = [], ?string $prose = null): array
    {
        $fromStage = self::stageSources($groundingMetadata, $stageSources, $prose);

        if ($fromStage !== []) {
            return $fromStage;
        }

        return self::chunkSources($groundingMetadata, $stageSources);
    }

    /**
     * 整形結果（2段目）の出典だけの一覧。照合に1件も通らなければ空を返す
     * （フォールバックは呼び出し側が決める。企業研究の保存では、この後段に
     * GroundingSourceResolver で検索結果のリンクから作る出典が入る）。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @param  list<array<string, mixed>>  $stageSources  整形結果の sources
     * @param  string|null  $prose  1段目の答えの本文。渡されたときだけ、出典の照合をする
     * @return list<array{url: string, title: ?string, note: string}>
     */
    public static function fromStage(array $groundingMetadata, array $stageSources = [], ?string $prose = null): array
    {
        return self::stageSources($groundingMetadata, $stageSources, $prose);
    }

    /**
     * 整形結果（2段目）の sources から作る出典の一覧。題・URL・note は整形結果の値をそのまま使う。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @param  list<array<string, mixed>>  $stageSources
     * @return list<array{url: string, title: ?string, note: string}>
     */
    private static function stageSources(array $groundingMetadata, array $stageSources, ?string $prose): array
    {
        $domains = $prose !== null ? self::groundedDomains($groundingMetadata) : [];
        $sources = [];

        foreach ($stageSources as $source) {
            $url = $source['url'] ?? null;

            if (! is_string($url) || ! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false) {
                continue;
            }

            // 1段目の答えに無く、検索で返ったドメインでもない出典は、実際に参照したとは言えないので残さない
            if ($prose !== null && ! str_contains($prose, $url) && ! self::hostIsGrounded($url, $domains)) {
                continue;
            }

            if (isset($sources[$url])) {
                continue;
            }

            $title = $source['title'] ?? null;
            $note = $source['note'] ?? null;

            $sources[$url] = [
                'url' => $url,
                'title' => is_string($title) && trim($title) !== '' ? $title : null,
                'note' => is_string($note) ? $note : '',
            ];
        }

        return array_values($sources);
    }

    /**
     * 検索で実際に返ったドメインの一覧。groundingChunks の title はドメイン名そのもの
     * （例：example.co.jp）なので、それを正規化して集める。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @return list<string>
     */
    private static function groundedDomains(array $groundingMetadata): array
    {
        $chunks = $groundingMetadata['groundingChunks'] ?? [];
        $domains = [];

        if (! is_array($chunks)) {
            return [];
        }

        foreach ($chunks as $chunk) {
            $web = is_array($chunk) ? ($chunk['web'] ?? null) : null;
            $title = is_array($web) ? ($web['title'] ?? null) : null;

            if (! is_string($title)) {
                continue;
            }

            $domain = self::normalizeDomain($title);

            if ($domain !== '') {
                $domains[$domain] = true;
            }
        }

        return array_keys($domains);
    }

    /**
     * ドメインの表記をそろえる。小文字にし、先頭の www. を外す。
     * URL の形で来た場合はホスト部分だけを取り出す。
     */
    private static function normalizeDomain(string $value): string
    {
        $domain = strtolower(trim($value));

        if (str_contains($domain, '://')) {
            $host = parse_url($domain, PHP_URL_HOST);
            $domain = is_string($host) ? $host : '';
        } else {
            $domain = explode('/', $domain)[0];
        }

        return str_starts_with($domain, 'www.') ? substr($domain, 4) : $domain;
    }

    /**
     * 出典 URL のホストが、検索で返ったドメインのどれかと同じドメインか。
     * サブドメイン違い（出典が recruit.example.co.jp で、返ったドメインが example.co.jp、
     * またはその逆）は同じドメインとして扱う。
     *
     * @param  list<string>  $domains
     */
    private static function hostIsGrounded(string $url, array $domains): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = self::normalizeDomain($host);

        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain) || str_ends_with($domain, '.'.$host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * groundingChunks から作る出典の一覧（フォールバック用）。題は chunks の値
     * （ドメイン名になる）、URL は chunks の値（リダイレクト URL になる）で、
     * note だけを、整形結果の sources から URL が一致するものの値で補う。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @param  list<array<string, mixed>>  $stageSources
     * @return list<array{url: string, title: ?string, note: string}>
     */
    private static function chunkSources(array $groundingMetadata, array $stageSources): array
    {
        $notes = [];

        foreach ($stageSources as $source) {
            $url = $source['url'] ?? null;
            $note = $source['note'] ?? null;

            if (is_string($url) && is_string($note)) {
                $notes[$url] = $note;
            }
        }

        $chunks = $groundingMetadata['groundingChunks'] ?? [];
        $sources = [];

        if (! is_array($chunks)) {
            return [];
        }

        foreach ($chunks as $chunk) {
            $web = is_array($chunk) ? ($chunk['web'] ?? null) : null;
            $uri = is_array($web) ? ($web['uri'] ?? null) : null;

            if (! is_string($uri) || ! str_starts_with($uri, 'https://') || filter_var($uri, FILTER_VALIDATE_URL) === false) {
                continue;
            }

            if (isset($sources[$uri])) {
                continue;
            }

            $title = is_array($web) ? ($web['title'] ?? null) : null;

            $sources[$uri] = [
                'url' => $uri,
                'title' => is_string($title) && trim($title) !== '' ? $title : null,
                'note' => $notes[$uri] ?? '',
            ];
        }

        return array_values($sources);
    }

    /**
     * 実行された検索クエリ（groundingMetadata の webSearchQueries）。
     * 文字列だけを、出てきた順に重複なく返す。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @return list<string>
     */
    public static function searchQueries(array $groundingMetadata): array
    {
        $queries = $groundingMetadata['webSearchQueries'] ?? [];
        $result = [];

        if (! is_array($queries)) {
            return [];
        }

        foreach ($queries as $query) {
            if (is_string($query) && trim($query) !== '') {
                $result[$query] = true;
            }
        }

        return array_keys($result);
    }
}
