<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * ES作成・編集画面（No.7）の表示の確認。
 * 企業の候補・設問の表示と API の呼び出しは画面の処理（JS）で行うため、
 * ここでは Blade が出力する項目だけを確かめる。
 */
class EntrySheetPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_page_has_the_company_and_title_fields(): void
    {
        $response = $this->get('/entry-sheets/new');

        $response->assertOk();
        $response->assertSee('<title>ES作成 - ShuPort</title>', false);
        $response->assertSee('text-navy">ES作成</h1>', false);
        // 見出しの上の「戻る」は置かない（2026-12-15 の指示）
        $response->assertDontSee('戻る');
        $response->assertSeeInOrder([
            '対象企業',
            'id="es-company-input" type="text" role="combobox"',
            'id="es-company-list" role="listbox"',
            '保存した後は、企業を変更できません。',
            'ES名',
            'placeholder="例：本選考、夏のインターンシップ"',
        ], false);
        // 企業が0件のときの案内（基本設計書 v18 4.4 No.7）
        $response->assertSee('企業がまだ登録されていません。先に', false);
    }

    /**
     * 見出しは、保存済みの ES（企業詳細モーダルの「編集する」から開く）だけ「ES編集」、
     * ほかの入口は「ES作成」（2026-12-04 の指示）。
     */
    public function test_heading_is_es_edit_only_for_a_saved_entry_sheet(): void
    {
        foreach (['/entry-sheets/new', '/entry-sheets/new?company_id=00000000-0000-0000-0000-000000000001'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('text-navy">ES作成</h1>', false)
                ->assertDontSee('text-navy">ES編集</h1>', false);
        }

        $this->get('/entry-sheets/00000000-0000-0000-0000-000000000002')->assertOk()
            ->assertSee('<title>ES編集 - ShuPort</title>', false)
            ->assertSee('text-navy">ES編集</h1>', false)
            ->assertDontSee('text-navy">ES作成</h1>', false);
    }

    public function test_actions_are_in_the_fixed_bar_in_order(): void
    {
        $response = $this->get('/entry-sheets/new');

        // 操作のボタンは、画面の下からヘッダー（高さ 64px）の下に移して固定する（2026-12-18 の指示）。
        // 重なり順は、ドラッグ中の設問（z-10）より前
        $response->assertSeeInOrder([
            'id="es-actions" class="sticky top-16 z-11 ',
            'id="btn-generate"',
            'AI生成',
            'id="btn-pdf"',
            'ES PDF出力',
            'id="btn-excel"',
            '履歴書Excel出力',
            'id="btn-save"',
            '保存',
            'id="es-company-input"',
        ], false);
        $response->assertDontSee('fixed right-0 bottom-0', false);
        $response->assertSee('id="btn-add-question"', false);
    }

    /**
     * 入口にかかわらず、ES名と設問を最初から出す（企業が未定の共通ナビの「ES作成」も同じ。2026-12-03 の指示）。
     */
    public function test_title_and_questions_are_shown_for_every_entry(): void
    {
        $paths = [
            '/entry-sheets/new',
            '/entry-sheets/new?company_id=00000000-0000-0000-0000-000000000001',
            '/entry-sheets/00000000-0000-0000-0000-000000000002',
        ];

        foreach ($paths as $path) {
            $content = (string) $this->get($path)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('#<div id="es-title-field"\s*>#', $content, $path);
            $this->assertMatchesRegularExpression('#<div id="es-form"\s*>#', $content, $path);
        }
    }

    public function test_prefetch_script_takes_the_company_list_for_a_new_es(): void
    {
        $response = $this->get('/entry-sheets/new');

        // 画面に直接書くスクリプトには nonce を付ける（決定23）
        $response->assertSee('<script nonce=', false);
        $response->assertSee("prefetch['/api/v1/companies'] = start('/api/v1/companies');", false);
    }
}
