<?php

namespace Tests\Unit;

use App\Support\Ai\GroundingSourceResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 検索結果のリンク解決（GroundingSourceResolver）。
 * chunks のリダイレクト URL をたどって実際の URL とページの題を取り、出典を作る。
 * 題が取れない出典は入れない（ドメイン名だけの出典は出さない。2026-12-11 の作り直し）。
 * 値はすべて架空のもの。取得は Http::fake で置き換え、実際のページには行かない。
 */
class GroundingSourceResolverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * @param  list<string>  $uris
     * @return array<string, mixed>
     */
    private function grounding(array $uris): array
    {
        return [
            'groundingChunks' => array_map(
                fn (string $uri): array => ['web' => ['uri' => $uri, 'title' => 'example.co.jp']],
                $uris,
            ),
        ];
    }

    private function resolver(): GroundingSourceResolver
    {
        return new GroundingSourceResolver;
    }

    public function test_resolves_redirect_to_real_url_and_page_title(): void
    {
        Http::fake([
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA' => Http::response('', 302, ['Location' => 'https://example.co.jp/recruit']),
            'https://example.co.jp/recruit' => Http::response('<html><head><title>採用情報 | 架空商事</title></head><body>本文</body></html>'),
        ]);

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => ''],
        ], $this->resolver()->resolve($this->grounding(['https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA'])));
    }

    public function test_direct_page_without_redirect(): void
    {
        Http::fake([
            'https://example.co.jp/about' => Http::response('<html><head><title> 会社概要&#xFF5C;架空商事 </title></head><body>本文</body></html>'),
        ]);

        // 実体参照を戻し、前後の空白を整える
        $this->assertSame([
            ['url' => 'https://example.co.jp/about', 'title' => '会社概要｜架空商事', 'note' => ''],
        ], $this->resolver()->resolve($this->grounding(['https://example.co.jp/about'])));
    }

    public function test_relative_redirect_locations_are_resolved(): void
    {
        Http::fake([
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA' => Http::response('', 302, ['Location' => '/recruit/']),
            'https://vertexaisearch.cloud.google.com/recruit/' => Http::response('', 302, ['Location' => 'jobs']),
            'https://vertexaisearch.cloud.google.com/recruit/jobs' => Http::response('<html><head><title>求人一覧</title></head></html>'),
        ]);

        $this->assertSame([
            ['url' => 'https://vertexaisearch.cloud.google.com/recruit/jobs', 'title' => '求人一覧', 'note' => ''],
        ], $this->resolver()->resolve($this->grounding(['https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA'])));
    }

    public function test_page_without_title_is_excluded(): void
    {
        Http::fake([
            'https://example.co.jp/no-title' => Http::response('<html><head></head><body>題なし</body></html>'),
            'https://example.co.jp/titled' => Http::response('<html><head><title>題あり</title></head></html>'),
        ]);

        $this->assertSame([
            ['url' => 'https://example.co.jp/titled', 'title' => '題あり', 'note' => ''],
        ], $this->resolver()->resolve($this->grounding(['https://example.co.jp/no-title', 'https://example.co.jp/titled'])));
    }

    public function test_failed_fetches_are_excluded_and_others_still_resolve(): void
    {
        Http::fake([
            'https://example.co.jp/error' => Http::response('server error', 500),
            'https://example.co.jp/broken' => fn () => throw new ConnectionException('接続できない'),
            'https://example.co.jp/ok' => Http::response('<html><head><title>正常なページ</title></head></html>'),
        ]);

        $this->assertSame([
            ['url' => 'https://example.co.jp/ok', 'title' => '正常なページ', 'note' => ''],
        ], $this->resolver()->resolve($this->grounding([
            'https://example.co.jp/error',
            'https://example.co.jp/broken',
            'https://example.co.jp/ok',
        ])));
    }

    public function test_http_links_and_http_redirect_targets_are_not_followed(): void
    {
        Http::fake([
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA' => Http::response('', 302, ['Location' => 'http://example.co.jp/insecure']),
        ]);

        // chunks が http のものは最初から見ず、https から http へのリダイレクトもたどらない
        $this->assertSame([], $this->resolver()->resolve($this->grounding([
            'http://example.co.jp/direct',
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA',
        ])));
        Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), 'http://'));
    }

    public function test_too_many_redirects_is_excluded(): void
    {
        Http::fake([
            'https://example.co.jp/loop/*' => function ($request) {
                $next = (int) basename($request->url()) + 1;

                return Http::response('', 302, ['Location' => 'https://example.co.jp/loop/'.$next]);
            },
        ]);

        $this->assertSame([], $this->resolver()->resolve($this->grounding(['https://example.co.jp/loop/0'])));
    }

    public function test_duplicate_final_urls_are_merged(): void
    {
        Http::fake([
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA' => Http::response('', 302, ['Location' => 'https://example.co.jp/recruit']),
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/BBB' => Http::response('', 302, ['Location' => 'https://example.co.jp/recruit']),
            'https://example.co.jp/recruit' => Http::response('<html><head><title>採用情報</title></head></html>'),
        ]);

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報', 'note' => ''],
        ], $this->resolver()->resolve($this->grounding([
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA',
            'https://vertexaisearch.cloud.google.com/grounding-api-redirect/BBB',
        ])));
    }

    public function test_sources_are_capped_at_eight(): void
    {
        $uris = [];
        $pages = [];

        for ($i = 1; $i <= 10; $i++) {
            $uris[] = "https://example.co.jp/page/{$i}";
            $pages["https://example.co.jp/page/{$i}"] = Http::response("<html><head><title>ページ{$i}</title></head></html>");
        }

        Http::fake($pages);

        $resolved = $this->resolver()->resolve($this->grounding($uris));

        $this->assertCount(8, $resolved);
        $this->assertSame('https://example.co.jp/page/1', $resolved[0]['url']);
        $this->assertSame('https://example.co.jp/page/8', $resolved[7]['url']);
    }

    public function test_no_chunks_returns_empty(): void
    {
        Http::fake();

        $this->assertSame([], $this->resolver()->resolve([]));
        $this->assertSame([], $this->resolver()->resolve(['groundingChunks' => []]));
    }
}
