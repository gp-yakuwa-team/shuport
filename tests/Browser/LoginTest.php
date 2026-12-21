<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;

/**
 * ログインまわりの画面確認。
 * 資格情報の照合そのものは Supabase Auth の担当で、手元では通せない。
 * ここでは「ログイン画面が出る」「未ログインでは保護画面に入れず
 * ログイン画面へ戻る」「ログイン後の状態で保護画面が開ける」を確かめる。
 */
class LoginTest extends BrowserTestCase
{
    public function test_login_page_shows_form(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login')
                ->assertPresent('#login-form')
                ->assertPresent('input[name="email"]')
                ->assertPresent('input[name="password"]')
                ->assertPresent('#login-submit');
        });
    }

    public function test_protected_page_redirects_to_login_without_session(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/companies')
                ->waitForLocation('/login', 10)
                ->assertPathIs('/login');
        });
    }

    public function test_signed_in_user_can_open_protected_page(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signIn($browser);

            $browser->visit('/companies')
                ->waitForText('Dusk確認工業株式会社', 10)
                ->assertSee('Dusk確認工業株式会社');
        });
    }
}
