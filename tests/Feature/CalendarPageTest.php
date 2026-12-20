<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * カレンダー画面（No.8）の表示の確認。
 * 予定の取得（API-28）と格子の描画は画面の処理（JS）で行うため、ここでは Blade が出力する項目だけを確かめる。
 */
class CalendarPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_toolbar_sticks_below_header(): void
    {
        $response = $this->get('/calendar');

        $response->assertOk();
        // 年・前へ／次へ・今日・日／週／月・「予定を登録」の操作バーは、ヘッダー（高さ 64px）の下に固定する（2026-12-18 の指示）。
        // 重なり順は、共通ナビ（z-20）の画面名のタブより後ろ
        $this->assertMatchesRegularExpression('/<div id="calendar-toolbar" class="sticky top-16 z-10 /', $response->getContent());
        $response->assertSeeInOrder([
            'id="calendar-toolbar"',
            'id="calendar-year"',
            'id="btn-add-event"',
            'id="btn-prev-month"',
            'id="calendar-title"',
            'id="btn-next-month"',
            'id="btn-today"',
            'id="btn-view-day"',
            'id="btn-view-week"',
            'id="btn-view-month"',
            'id="calendar-notice"',
            'id="calendar-grid"',
        ], false);
    }
}
