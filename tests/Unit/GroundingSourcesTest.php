<?php

namespace Tests\Unit;

use App\Support\Ai\GroundingSources;
use Tests\TestCase;

/**
 * 出典の取り出し（GroundingSources::sources）。
 * 整形結果（2段目）の sources を正とし、1段目の答え（prose）に URL が含まれるものか、
 * URL のホストが検索で実際に返ったドメイン（groundingChunks の title）と一致するものだけを残す。
 * prose は URL を本文に書かないため、ドメインの照合が本体になる（2026-12-11 の追加決定）。
 * 1件も残らなければ groundingChunks 由来にフォールバックする。値はすべて架空のもの。
 */
class GroundingSourcesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function grounding(): array
    {
        return [
            'groundingChunks' => [
                ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA', 'title' => 'example.co.jp']],
                ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA', 'title' => 'example.co.jp']],
                ['web' => ['uri' => 'http://example.co.jp/insecure', 'title' => 'example.co.jp']],
            ],
            'webSearchQueries' => ['架空商事 採用'],
        ];
    }

    public function test_stage_sources_in_prose_are_used_with_their_titles(): void
    {
        $stage = [
            ['title' => '採用情報 | 架空商事', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official', 'note' => '募集職種の一覧'],
            ['title' => '架空商事の新製品', 'url' => 'https://news.example.co.jp/article/1', 'source_type' => 'news', 'note' => '新製品の発表'],
        ];
        $prose = '事業概要。（出典：https://example.co.jp/recruit）新製品を発表した。（出典：https://news.example.co.jp/article/1）';

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => '募集職種の一覧'],
            ['url' => 'https://news.example.co.jp/article/1', 'title' => '架空商事の新製品', 'note' => '新製品の発表'],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_stage_source_on_ungrounded_domain_is_dropped(): void
    {
        // prose に無く、検索で返ったドメインでもない出典は残さない（出典の捏造防止）
        $stage = [
            ['title' => '採用情報 | 架空商事', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official', 'note' => '募集職種の一覧'],
            ['title' => '無関係なページ', 'url' => 'https://unrelated.example.com/never-grounded', 'source_type' => 'other', 'note' => '検索で返っていない'],
        ];
        $prose = '事業概要。（出典：https://example.co.jp/recruit）';

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => '募集職種の一覧'],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_stage_source_on_grounded_domain_is_used_even_if_not_in_prose(): void
    {
        // prose は URL を本文に書かないので、ドメインが検索で返ったものと一致すれば残す（2026-12-11 の追加決定）
        $stage = [
            ['title' => '採用情報 | 架空商事', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official', 'note' => '募集職種の一覧'],
        ];
        $prose = '事業概要。出典の URL は本文に書かれていない。';

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => '募集職種の一覧'],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_stage_source_on_subdomain_of_grounded_domain_is_used(): void
    {
        // 出典がサブドメイン（recruit.example.co.jp）で、検索で返ったのが親ドメイン（example.co.jp）でも同じドメインとして残す
        $stage = [
            ['title' => '採用情報 | 架空商事', 'url' => 'https://recruit.example.co.jp/jobs', 'source_type' => 'official', 'note' => '募集職種の一覧'],
        ];
        $prose = '事業概要。出典の URL は本文に書かれていない。';

        $this->assertSame([
            ['url' => 'https://recruit.example.co.jp/jobs', 'title' => '採用情報 | 架空商事', 'note' => '募集職種の一覧'],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_stage_source_with_www_host_matches_grounded_domain(): void
    {
        // ホストの先頭の www. は外して比べる
        $stage = [
            ['title' => '採用情報 | 架空商事', 'url' => 'https://www.example.co.jp/recruit', 'source_type' => 'official', 'note' => '募集職種の一覧'],
        ];
        $prose = '事業概要。出典の URL は本文に書かれていない。';

        $this->assertSame([
            ['url' => 'https://www.example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => '募集職種の一覧'],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_stage_source_similar_but_different_domain_is_dropped(): void
    {
        // ドメインの一部が似ているだけの別ドメイン（evil-example.co.jp）は一致とみなさない
        $stage = [
            ['title' => '紛らわしいページ', 'url' => 'https://evil-example.co.jp/recruit', 'source_type' => 'other', 'note' => '別ドメイン'],
            ['title' => '採用情報 | 架空商事', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official', 'note' => '募集職種の一覧'],
        ];
        $prose = '事業概要。出典の URL は本文に書かれていない。';

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => '募集職種の一覧'],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_falls_back_to_chunks_when_no_stage_source_remains(): void
    {
        $stage = [
            ['title' => '無関係なページ', 'url' => 'https://unrelated.example.com/never-grounded', 'source_type' => 'other', 'note' => '検索で返っていない'],
        ];
        $prose = '事業概要。出典の URL は本文に書かれていない。';

        // フォールバックでは題は chunks の値（ドメイン名）、URL はリダイレクト URL になる。
        // note は、整形結果に同じ URL のものが無いので付かない
        $this->assertSame([
            ['url' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA', 'title' => 'example.co.jp', 'note' => ''],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_falls_back_to_chunks_when_stage_sources_are_empty(): void
    {
        $this->assertSame([
            ['url' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AAA', 'title' => 'example.co.jp', 'note' => ''],
        ], GroundingSources::sources($this->grounding(), [], '本文'));
    }

    public function test_stage_sources_are_filtered_to_https_and_deduplicated(): void
    {
        $stage = [
            ['title' => 'http のページ', 'url' => 'http://example.co.jp/a', 'source_type' => 'other', 'note' => ''],
            ['title' => '採用情報 | 架空商事', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official', 'note' => '1件目'],
            ['title' => '採用情報（重複）', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official', 'note' => '2件目'],
        ];
        $prose = '出典：http://example.co.jp/a と https://example.co.jp/recruit';

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => '1件目'],
        ], GroundingSources::sources($this->grounding(), $stage, $prose));
    }

    public function test_from_stage_returns_empty_when_no_stage_source_is_grounded(): void
    {
        // fromStage はフォールバックせず、照合に通った整形結果だけを返す（後段の判断は呼び出し側）
        $grounded = [
            ['title' => '採用情報 | 架空商事', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official', 'note' => '募集職種の一覧'],
        ];
        $ungrounded = [
            ['title' => '無関係なページ', 'url' => 'https://unrelated.example.com/never-grounded', 'source_type' => 'other', 'note' => '検索で返っていない'],
        ];
        $prose = '事業概要。出典の URL は本文に書かれていない。';

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => '募集職種の一覧'],
        ], GroundingSources::fromStage($this->grounding(), $grounded, $prose));
        $this->assertSame([], GroundingSources::fromStage($this->grounding(), $ungrounded, $prose));
        $this->assertSame([], GroundingSources::fromStage($this->grounding(), [], $prose));
    }

    public function test_stage_sources_without_prose_are_not_matched(): void
    {
        // prose が渡されなければ照合はせず、整形結果をそのまま使う（呼び出し側は常に prose を渡す）
        $stage = [
            ['title' => '採用情報 | 架空商事', 'url' => 'https://example.co.jp/recruit', 'source_type' => 'official'],
        ];

        $this->assertSame([
            ['url' => 'https://example.co.jp/recruit', 'title' => '採用情報 | 架空商事', 'note' => ''],
        ], GroundingSources::sources($this->grounding(), $stage));
    }
}
