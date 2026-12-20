<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ログイン後の画面の共通レイアウト（ヘッダーと共通ナビ。PC は左サイドバー、スマホは下部タブ）の表示の確認。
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
        // 並びは 2026-12-18 の共通レイアウトの指示書 6章（マイページを設定の前に移した）
        $response->assertSeeInOrder([
            '<nav aria-label="メインメニュー"',
            route('dashboard').'"',
            'ダッシュボード',
            route('companies.index').'"',
            '企業一覧',
            route('entry-sheets.create').'"',
            'ES作成',
            route('calendar').'"',
            'カレンダー',
            route('tasks.index').'"',
            'タスク一覧',
            route('mypage').'"',
            'マイページ',
            route('settings').'"',
            '設定',
            '</nav>',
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

    public function test_logout_asks_for_confirmation_in_a_closed_dialog(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        // ログアウトする前に確認する（2026-12-18 の指示）。ダイアログは初めは閉じておき、画面の処理が開く
        preg_match('#<dialog id="logout-dialog"[^>]*>#', (string) $response->getContent(), $dialog);
        $this->assertNotEmpty($dialog);
        $this->assertDoesNotMatchRegularExpression('/\sopen[\s>=]/', $dialog[0]);
        $response->assertSeeInOrder([
            '<dialog id="logout-dialog"',
            'ログアウトしますか？',
            '<form method="dialog"',
            '<button value="cancel" autofocus',
            '>キャンセル</button>',
            '<button value="logout"',
            '>ログアウト</button>',
            '</dialog>',
        ], false);
    }

    public function test_layout_has_a_hidden_toast_area(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        // 保存などが終わったことを知らせるトーストの置き場所（2026年12月15日 決定）。初めは隠しておき、画面の処理が出す
        $this->assertMatchesRegularExpression('/<div role="status"[^>]*z-\[60\][^>]*>\s*<div id="app-toast"[^>]* hidden>/', $response->getContent());
    }

    public function test_nav_items_are_icons_with_a_hidden_name_tab(): void
    {
        $response = $this->get('/dashboard');

        // 画面名はリンクの aria-label で伝え、カーソルを合わせたときのタブは読ませない（指示書 6章・7章）
        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route('companies.index'), '#').'"\s+aria-label="企業一覧" class="app-nav-link">#',
            (string) $response->getContent(),
        );
        $response->assertSee('<span class="app-nav-tab" aria-hidden="true">企業一覧</span>', false);
        $this->assertSame(7, substr_count((string) $response->getContent(), 'class="app-nav-link"'));
    }

    public function test_header_has_logo_title_account_and_logout(): void
    {
        $response = $this->get('/dashboard');

        // ヘッダー：ロゴ → 区切り線 → 画面タイトル、右端にアカウントとログアウト（指示書 5章・2026-12-18 の指示）
        $response->assertSeeInOrder([
            '<header class="sticky top-0',
            // ロゴ（マークと「ShuPort」）は、ダッシュボードへのリンク（2026-12-18 の指示）
            '<a href="'.route('dashboard').'" class="flex h-full',
            'ShuPort</span>',
            '</a>',
            '<h1 id="app-page-title" class="min-w-0 flex-1 truncate text-lg font-bold text-navy">ダッシュボード</h1>',
            'id="nav-user-initial"',
            'id="nav-user-email"',
            'id="nav-logout"',
            '</header>',
            '<nav aria-label="メインメニュー"',
        ], false);
        // 幅 640px 以下では、利用者名（メールアドレス）を隠す
        $this->assertMatchesRegularExpression('#<span id="nav-user-email" class="[^"]*narrow:hidden">#', (string) $response->getContent());
        // サイドバーの折りたたみはやめた（アイコンだけのサイドバーにしたため）
        $response->assertDontSee('id="nav-toggle"', false);
        $response->assertDontSee('shuport:sidebar', false);
    }

    /**
     * ヘッダーの画面タイトルは、表示中の画面名。本文には見出しを置かない（2026-12-18 の指示）。
     *
     * @return array<string, array{string, string}>
     */
    public static function pageTitleProvider(): array
    {
        return [
            'ダッシュボード' => ['/dashboard', 'ダッシュボード'],
            'マイページ' => ['/mypage', 'マイページ'],
            '企業一覧' => ['/companies', '企業一覧'],
            '企業追加' => ['/companies/create', '企業追加・AI企業研究'],
            'ES作成' => ['/entry-sheets/new', 'ES作成'],
            'カレンダー' => ['/calendar', 'カレンダー'],
            'タスク一覧' => ['/tasks', 'タスク一覧'],
            '設定' => ['/settings', '設定'],
        ];
    }

    #[DataProvider('pageTitleProvider')]
    public function test_header_title_is_the_page_name(string $path, string $title): void
    {
        $content = (string) $this->get($path)->assertOk()->getContent();

        $this->assertSame(1, substr_count($content, '<h1'));
        $this->assertStringContainsString('<h1 id="app-page-title" class="min-w-0 flex-1 truncate text-lg font-bold text-navy">'.$title.'</h1>', $content);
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

        // 現在の画面の項目は、サイドバーと下部タブの両方で1つずつだけ印を付ける
        $this->assertSame(2, substr_count($content, 'aria-current="page"'));
        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route($currentRoute), '#').'"\s+aria-current="page"#',
            $content,
        );
    }

    public function test_tabbar_has_direct_tabs_and_a_more_menu(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        // 下部タブ（基本設計書 v18 4.2・画面遷移図）。直接のタブは ダッシュボード・企業一覧・ES作成・カレンダー で、
        // タスク一覧・マイページ・設定は「その他」にまとめる（画面遷移図の注記）
        $response->assertSeeInOrder([
            '<nav aria-label="メインメニュー" class="app-tabbar">',
            route('dashboard').'"',
            'ダッシュボード',
            route('companies.index').'"',
            '企業一覧',
            route('entry-sheets.create').'"',
            'ES作成',
            route('calendar').'"',
            'カレンダー',
            'id="app-tab-more-button"',
            'その他',
            'id="app-tab-more-menu"',
            route('tasks.index').'"',
            'タスク一覧',
            route('mypage').'"',
            'マイページ',
            route('settings').'"',
            '設定',
            '</nav>',
        ], false);
        // 「その他」のメニューは初めは隠しておき、ボタンは閉じた状態にする（開閉は画面の処理）
        $this->assertMatchesRegularExpression(
            '/<ul id="app-tab-more-menu" class="app-tab-more-menu" hidden>/',
            (string) $response->getContent(),
        );
        $response->assertSee('aria-expanded="false"', false);
    }

    public function test_tabbar_more_button_is_marked_on_a_more_page(): void
    {
        // 「その他」の中の画面（タスク一覧・マイページ・設定）を開いているときは、「その他」のボタンを選択中の色にする
        $content = (string) $this->get('/tasks')->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/<button type="button" id="app-tab-more-button" class="app-tab-link is-current"/',
            $content,
        );

        $content = (string) $this->get('/dashboard')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression(
            '/<button type="button" id="app-tab-more-button" class="app-tab-link is-current"/',
            $content,
        );
    }

    public function test_tabbar_is_not_shown_before_login(): void
    {
        // ログイン前の画面（認証系）には下部タブを出さない
        $this->get('/login')->assertOk()->assertDontSee('app-tabbar', false);
    }
}
