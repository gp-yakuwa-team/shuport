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
        // タブの名前は短くし、番号を付けない（2026-12-08 の指示）
        $response->assertSeeInOrder([
            'data-tab="research"',
            '>企業研究</button>',
            'data-tab="login"',
            '>ログイン情報</button>',
            'data-tab="es"',
            '>ES</button>',
            'data-tab="job"',
            '>募集要項</button>',
        ], false);
        foreach (['①企業研究', '②ログイン情報', '②採用サイトログイン情報', '③ES', '④募集要項'] as $oldName) {
            $response->assertDontSee($oldName);
        }
    }

    public function test_company_detail_modal_header_and_history_panel(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 見出しの「ES編集」ボタンはなくし、閉じるは × のボタンにする。ES タブの「編集する」は残す
        $response->assertDontSee('>ES編集</button>', false);
        $response->assertDontSee('>閉じる</button>', false);
        $response->assertSee('data-close title="閉じる" aria-label="閉じる"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'id="m1-btn-edit-es"'));
        // タブの見出しは見出しの帯の中に置き、その下の左の欄に選考ステータスの履歴と、欄を閉じるボタンを出す
        $response->assertSeeInOrder([
            'id="m1-company-name"',
            'data-close',
            'id="m1-tab-bar"',
            'data-tab="research"',
            'data-tab="job"',
            'id="m1-history-panel"',
            'id="m1-btn-history-toggle"',
            'aria-controls="m1-history-body" aria-expanded="true"',
            'id="m1-histories"',
            'id="m1-tab-research"',
        ], false);
    }

    public function test_login_tab_masks_id_and_password(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // ID とパスワードは伏せ字を既定にし、それぞれ目のアイコンのボタンで切り替える（2026-12-08 の指示）
        $response->assertSee('<input id="m1-login-id" type="password"', false);
        $response->assertSee('<input id="m1-login-password" type="password"', false);
        $response->assertSee('id="m1-btn-reveal-id" type="button" title="IDを表示する" aria-label="IDを表示する" aria-pressed="false"', false);
        $response->assertSee('id="m1-btn-reveal" type="button" title="パスワードを表示する" aria-label="パスワードを表示する" aria-pressed="false"', false);
        $response->assertDontSee('>表示</button>', false);
        // 項目名は「URL」「ID」「パスワード」。どの欄にもコピーのアイコンのボタンを付け、URL には「サイトを開く」を付ける
        $response->assertSeeInOrder([
            'id="m1-login-demo-note"',
            '<label for="m1-login-url">URL</label>',
            'id="m1-login-url"',
            'id="m1-login-open"',
            'title="サイトを開く" aria-label="サイトを開く"',
            'id="m1-btn-copy-url"',
            'aria-label="URLをコピー"',
            '<label for="m1-login-id">ID</label>',
            'id="m1-login-id"',
            'id="m1-btn-reveal-id"',
            'id="m1-btn-copy-id"',
            'aria-label="IDをコピー"',
            '<label for="m1-login-password">パスワード</label>',
            'id="m1-login-password"',
            'id="m1-btn-reveal"',
            'id="m1-btn-copy-password"',
            'aria-label="パスワードをコピー"',
            'id="m1-btn-save-login"',
        ], false);
        $response->assertDontSee('採用サイトURL');
        $response->assertDontSee('採用サイトID');
        $response->assertDontSee('採用サイトパスワード');
        $response->assertDontSee('>開く</a>', false);
    }

    public function test_es_tab_selects_entry_sheet_with_pulldown(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 表示する ES はプルダウンで選び、選んだ ES の「編集する」を置く（2026-12-08 の指示）
        $response->assertSeeInOrder([
            'id="m1-tab-es"',
            '<label for="m1-es-select"',
            '<select id="m1-es-select"',
            'id="m1-es-detail"',
            'id="m1-btn-edit-es"',
            'id="m1-es-questions"',
        ], false);
        $response->assertDontSee('id="m1-es-list"', false);
        // PC では設問の一覧だけをスクロールする（ES の選択・タイトル・「編集する」は固定）
        $response->assertSee('<div id="m1-es-questions" class="mt-3 space-y-3 rounded-xl border border-slate-200 bg-slate-100 p-3 md:min-h-0 md:flex-1 md:overflow-y-auto">', false);
    }
}
