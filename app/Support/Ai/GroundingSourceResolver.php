<?php

namespace App\Support\Ai;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * 検索結果（groundingChunks）のリンクをサーバー側で開き、実際の URL とページの題を取る。
 * chunks の URL は vertexaisearch のリダイレクト URL で、題もドメイン名しか得られないため、
 * 出典カードにページの題（リンク）を出すには、リンク先を実際に開く必要がある（2026-12-11 の作り直し）。
 * 題が取れなかった出典は一覧に入れない（ドメイン名だけの出典は出さない）。
 * 失敗しても呼び出し側の処理は止めないよう、例外はこの部品の中で閉じる。
 */
final class GroundingSourceResolver
{
    /** 出典として返す上限 */
    private const MAX_SOURCES = 8;

    /** 確かめに行くリンクの上限（題が取れないものもあるため、返す上限より多めに見る） */
    private const MAX_LINKS = 12;

    /** リダイレクトをたどる回数の上限 */
    private const MAX_REDIRECTS = 5;

    /** 1回の取得の制限時間（秒） */
    private const TIMEOUT_SECONDS = 3;

    /** 解決全体の制限時間（秒）。ジョブの上限（40秒）に収めるため、長引かせない */
    private const TOTAL_SECONDS = 10;

    /** ページの先頭だけを読む上限（バイト）。題は先頭の head 内にある */
    private const MAX_BYTES = 65536;

    /**
     * @param  array<string, mixed>  $groundingMetadata
     * @return list<array{url: string, title: string, note: string}>
     */
    public function resolve(array $groundingMetadata): array
    {
        $sources = [];
        $seen = [];
        $startedAt = microtime(true);

        foreach ($this->chunkUris($groundingMetadata) as $uri) {
            if (count($sources) >= self::MAX_SOURCES || microtime(true) - $startedAt >= self::TOTAL_SECONDS) {
                break;
            }

            $page = $this->fetchPage($uri);

            if ($page === null || isset($seen[$page['url']])) {
                continue;
            }

            $seen[$page['url']] = true;
            $sources[] = ['url' => $page['url'], 'title' => $page['title'], 'note' => ''];
        }

        return $sources;
    }

    /**
     * chunks のリンク（https のものだけ）を、出てきた順に重複なく返す。
     *
     * @param  array<string, mixed>  $groundingMetadata
     * @return list<string>
     */
    private function chunkUris(array $groundingMetadata): array
    {
        $chunks = $groundingMetadata['groundingChunks'] ?? [];
        $uris = [];

        if (! is_array($chunks)) {
            return [];
        }

        foreach ($chunks as $chunk) {
            $web = is_array($chunk) ? ($chunk['web'] ?? null) : null;
            $uri = is_array($web) ? ($web['uri'] ?? null) : null;

            if (! is_string($uri) || ! str_starts_with($uri, 'https://') || filter_var($uri, FILTER_VALIDATE_URL) === false) {
                continue;
            }

            $uris[$uri] = true;

            if (count($uris) >= self::MAX_LINKS) {
                break;
            }
        }

        return array_keys($uris);
    }

    /**
     * リンクを開き、最終的な URL とページの題を返す。たどる先も https のものだけに限る。
     * リダイレクトが上限を超えた・取得に失敗した・題が無い場合は null。
     *
     * @return array{url: string, title: string}|null
     */
    private function fetchPage(string $uri): ?array
    {
        $url = $uri;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            try {
                $response = Http::withOptions(['stream' => true, 'allow_redirects' => false])
                    ->connectTimeout(2)
                    ->timeout(self::TIMEOUT_SECONDS)
                    ->get($url);
            } catch (Throwable) {
                return null;
            }

            $status = $response->status();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = $response->header('Location');
                $next = is_string($location) && trim($location) !== '' ? $this->resolveLocation($url, trim($location)) : null;

                if ($next === null) {
                    return null;
                }

                $url = $next;

                continue;
            }

            if ($status < 200 || $status >= 300) {
                return null;
            }

            $title = $this->extractTitle($this->readHead($response));

            return $title !== null ? ['url' => $url, 'title' => $title] : null;
        }

        return null;
    }

    /**
     * 応答の本文の先頭だけを読む（題は head 内にあるため、本文を全部は読まない）。
     */
    private function readHead(Response $response): string
    {
        try {
            $stream = $response->toPsrResponse()->getBody();
            $buffer = '';

            while (! $stream->eof() && strlen($buffer) < self::MAX_BYTES) {
                $piece = $stream->read(8192);

                if ($piece === '') {
                    break;
                }

                $buffer .= $piece;
            }

            $stream->close();

            return substr($buffer, 0, self::MAX_BYTES);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * HTML の先頭から title 要素の文を取り出す。実体参照を戻し、空白を整える。
     * 取れなければ null（題が無い出典は一覧に入れない）。
     */
    private function extractTitle(string $html): ?string
    {
        if (! preg_match('#<title[^>]*>(.*?)</title\s*>#is', $html, $matches)) {
            return null;
        }

        $title = $matches[1];

        if (! mb_check_encoding($title, 'UTF-8')) {
            $detected = mb_detect_encoding($title, ['SJIS-win', 'EUC-JP', 'ISO-2022-JP'], true);

            if (is_string($detected)) {
                $title = mb_convert_encoding($title, 'UTF-8', $detected);
            }
        }

        $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        return $title !== '' ? $title : null;
    }

    /**
     * リダイレクト先（Location）を、今の URL を基準に絶対 URL へ直す。https 以外は null。
     */
    private function resolveLocation(string $base, string $location): ?string
    {
        if (str_starts_with($location, 'https://')) {
            $url = $location;
        } elseif (str_starts_with($location, '//')) {
            $url = 'https:'.$location;
        } elseif (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) === 1) {
            return null;
        } else {
            $parts = parse_url($base);
            $host = is_array($parts) ? ($parts['host'] ?? '') : '';

            if ($host === '') {
                return null;
            }

            $origin = 'https://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');

            if (str_starts_with($location, '/')) {
                $url = $origin.$location;
            } elseif (str_starts_with($location, '?') || str_starts_with($location, '#')) {
                $url = $origin.($parts['path'] ?? '/').$location;
            } else {
                $suffixAt = strcspn($location, '?#');
                $relative = substr($location, 0, $suffixAt);
                $suffix = substr($location, $suffixAt);
                $path = $parts['path'] ?? '/';
                $directory = substr($path, 0, (int) strrpos($path, '/') + 1);
                $url = $origin.$this->normalizePath($directory.$relative).$suffix;
            }
        }

        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    /**
     * パスの中の . と .. を片付ける。
     */
    private function normalizePath(string $path): string
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if (count($segments) > 1) {
                    array_pop($segments);
                }

                continue;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }
}
