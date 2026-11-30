<?php

namespace Tests\Feature;

use Tests\TestCase;

class ForwardedProtoTest extends TestCase
{
    /**
     * プロキシ経由（X-Forwarded-Proto: https）のアクセスでは、
     * アセットの URL が https で生成されることを確認する。
     * http のままだと、https のページでブラウザに遮断され、
     * CSS と JS が読み込まれない。
     */
    public function test_login_page_asset_urls_use_forwarded_https(): void
    {
        $response = $this->call('GET', '/login', [], [], [], [
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'shuport.onrender.com',
        ]);

        $response->assertOk();
        $response->assertSee('https://shuport.onrender.com/build/assets/', false);
        $response->assertDontSee('http://shuport.onrender.com/build/assets/', false);
    }
}
