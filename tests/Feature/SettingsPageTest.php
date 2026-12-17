<?php

namespace Tests\Feature;

use Tests\TestCase;

// 設定画面（No.10）の表示の確認。データの読み書きは画面の処理で行うため、
// ここでは Blade が出力する骨組みだけを確かめる（データは埋め込まない）。
class SettingsPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_line_section_has_add_friend_link_and_qr(): void
    {
        $response = $this->get('/settings');

        $response->assertOk();
        // 連携コードを送る前に、公式アカウントを友だち追加する入口が要る
        $response->assertSee('https://line.me/R/ti/p/%40328icpno', false);
        $response->assertSee('/images/line-add-friend-qr.svg', false);
        $response->assertSee('LINEで友だち追加', false);
    }
}
