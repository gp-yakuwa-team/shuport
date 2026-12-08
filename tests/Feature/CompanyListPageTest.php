<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * 企業一覧画面（No.5）と企業詳細モーダル（M1）の表示の確認。
 * 一覧の取得（API-18）と並べ替えは画面の処理（JS）で行うため、
 * ここでは Blade が出力する項目だけを確かめる。
 */
class CompanyListPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_heading_and_add_button(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        $response->assertSee('<title>企業一覧 - ShuPort</title>', false);
        $response->assertSee('text-navy">企業一覧</h1>', false);
        $response->assertDontSee('企業一覧・選考状況管理');
        $response->assertSee('href="'.route('companies.create').'"', false);
        $response->assertSee('＋ 追加</a>', false);
        $response->assertDontSee('新規企業追加');
    }

    public function test_sortable_column_headers(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 企業名・選考ステータス・ES締切の見出しを押して並べ替える。業界では並べ替えない
        $response->assertSeeInOrder([
            'data-sort="name"',
            '>業界</th>',
            'data-sort="status"',
            'data-sort="deadline"',
        ], false);
        $response->assertDontSee('data-sort="industry"', false);
        $this->assertSame(3, substr_count($response->getContent(), 'aria-sort="none"'));
    }

    public function test_company_detail_modal_has_four_tabs(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        $response->assertSeeInOrder([
            'data-tab="research"',
            '①企業研究結果',
            'data-tab="login"',
            '②採用サイトログイン情報',
            'data-tab="es"',
            '③ES閲覧専用',
            'data-tab="job"',
            '④募集要項',
        ], false);
    }
}
