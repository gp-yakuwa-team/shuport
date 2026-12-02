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
        $response->assertSee('<span id="nav-user-email" class="min-w-0 flex-1 truncate text-[13px] text-slate-700">user@example.com</span>', false);
        $response->assertSee('id="nav-logout"', false);
        $response->assertSee('aria-label="ログアウト"', false);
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
