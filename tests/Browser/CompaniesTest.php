<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;

/**
 * 企業一覧（No.5）と企業詳細モーダル（M1）の画面確認。
 */
class CompaniesTest extends BrowserTestCase
{
    public function test_companies_list_shows_seeded_companies(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signIn($browser);

            $browser->visit('/companies')
                ->waitForText('Dusk確認工業株式会社', 10)
                ->assertSee('Dusk確認工業株式会社')
                ->assertSee('Dusk確認商事株式会社');
        });
    }

    public function test_company_detail_modal_opens(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signIn($browser);

            $browser->visit('/companies')
                ->waitForText('Dusk確認工業株式会社', 10)
                ->press('Dusk確認工業株式会社')
                ->waitForText('Dusk確認用の事業概要です', 10)
                ->assertSee('Dusk確認用の事業概要です');
        });
    }
}
