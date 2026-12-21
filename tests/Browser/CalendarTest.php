<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;

/**
 * カレンダー（No.8）の月表示で、複数日にまたがる予定が出ることの画面確認。
 * 土台（BrowserTestCase）で今月の10日から3日間の予定を入れている。
 */
class CalendarTest extends BrowserTestCase
{
    public function test_multi_day_event_appears_in_month_view(): void
    {
        $this->browse(function (Browser $browser) {
            $this->signIn($browser);

            $browser->visit('/calendar')
                ->waitForText('Dusk確認 合宿選考', 10)
                ->assertSee('Dusk確認 合宿選考');
        });
    }
}
