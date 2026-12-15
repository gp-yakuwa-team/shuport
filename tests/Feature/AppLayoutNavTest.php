<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ログイン後の画面の共通ナビ（PC の左サイドバー）の表示の確認。
 * メールアドレスの表示とログアウトは画面の処理（JS）で行うため、
 * ここでは Blade が出力する項目だけを確かめる。
 */
class AppLayoutNavTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_nav_has_the_items_in_order(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSeeInOrder([
            'aria-label="共通ナビ"',
            route('dashboard').'"',
            'ダッシュボード',
            route('mypage').'"',
            'マイページ',
            route('companies.index').'"',
            '企業一覧',
            route('entry-sheets.create').'"',
            'ES作成',
            route('calendar').'"',
            'カレンダー',
            route('tasks.index').'"',
            'タスク一覧',
            route('settings').'"',
            '設定',
        ], false);
        $response->assertDontSee('企業一覧画面');
        $response->assertDontSee('カレンダー画面');
    }

    public function test_nav_has_the_email_area_and_logout_button(): void
    {
        $response = $this->get('/dashboard');

        // 利用者のメールアドレスは埋め込まず、固定のサンプルを出しておく（画面の処理が本物に置き換える）
        $this->assertMatchesRegularExpression(
            '#<span id="nav-user-email" class="[^"]*">user@example\.com</span>#',
            (string) $response->getContent(),
        );
        $response->assertSee('id="nav-logout"', false);
        $response->assertSee('aria-label="ログアウト"', false);
    }

    public function test_layout_has_a_hidden_toast_area(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        // 保存などが終わったことを知らせるトーストの置き場所（2026年12月15日 決定）。初めは隠しておき、画面の処理が出す
        $this->assertMatchesRegularExpression('/<div role="status"[^>]*z-\[60\][^>]*>\s*<div id="app-toast"[^>]* hidden>/', $response->getContent());
    }

    public function test_logo_is_the_sidebar_toggle(): void
    {
        $response = $this->get('/dashboard');

        // ロゴ「ShuPort」は、サイドバーを折りたたむボタン（切り替えは画面の処理で行う）
        $response->assertSee('<aside id="app-sidebar"', false);
        $response->assertSeeInOrder([
            '<button id="nav-toggle" type="button" aria-controls="app-sidebar" aria-expanded="true" title="サイドバーを折りたたむ"',
            'ShuPort</span>',
            '</button>',
            'aria-label="共通ナビ"',
        ], false);
        // 折りたたみ中は、ロゴのアイコンだけを出す（白い背景・ロゴの文字・ナビの項目・下の部分を隠す）
        $content = (string) $response->getContent();
        $this->assertMatchesRegularExpression('#<aside id="app-sidebar" class="[^"]*nav-collapsed:border-r-0 nav-collapsed:bg-transparent"#', $content);
        $this->assertMatchesRegularExpression('#<span class="[^"]*nav-collapsed:sr-only">ShuPort</span>#', $content);
        $this->assertMatchesRegularExpression('#<nav aria-label="共通ナビ" class="[^"]*nav-collapsed:hidden"#', $content);
        $this->assertMatchesRegularExpression('#<div class="[^"]*nav-collapsed:hidden">\s*<span[^>]*>\s*<svg[^>]*>\s*<circle cx="12" cy="8" r="4">#', $content);
        // 折りたたんだ状態は、表示する前に head のスクリプトで反映する
        $response->assertSeeInOrder([
            '<head>',
            "localStorage.getItem('shuport:sidebar') === 'collapsed'",
            "document.documentElement.dataset.sidebar = 'collapsed'",
            '</head>',
        ], false);
    }

    /**
     * 現在の画面の項目だけに aria-current を付ける。No.6 は「企業一覧」、No.7 は「ES作成」。
     *
     * @return array<string, array{string, string}>
     */
    public static function currentPageProvider(): array
    {
        return [
            'ダッシュボード' => ['/dashboard', 'dashboard'],
            '企業一覧' => ['/companies', 'companies.index'],
            '企業追加' => ['/companies/create', 'companies.index'],
            'ES作成' => ['/entry-sheets/new', 'entry-sheets.create'],
            'カレンダー' => ['/calendar', 'calendar'],
            '設定' => ['/settings', 'settings'],
        ];
    }

    #[DataProvider('currentPageProvider')]
    public function test_only_the_current_item_is_marked(string $path, string $currentRoute): void
    {
        $content = (string) $this->get($path)->assertOk()->getContent();

        $this->assertSame(1, substr_count($content, 'aria-current="page"'));
        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route($currentRoute), '#').'"\s+aria-current="page"#',
            $content,
        );
    }
}
