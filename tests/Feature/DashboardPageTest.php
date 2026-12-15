<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * ホーム（ダッシュボード）の「今日やること」カード（設計追記案 4.13 v0.1 1.2）の表示の確認。
 * AI 提案と期限順の一覧の取得（API-45（仮））は画面の処理（resources/js/screens/dashboard.js）で行うため、
 * ここでは Blade が出力する骨組みだけを確かめる（データは埋め込まない）。
 */
class DashboardPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_today_priorities_card_markup(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('<title>ダッシュボード - ShuPort</title>', false);
        // 既にある4つのカードのあとに置く（画面詳細設計書 v0.3 7章・設計追記案 1.2）
        $response->assertSeeInOrder([
            'id="upcoming-events"',
            'id="near-deadlines"',
            'id="status-counts"',
            'id="open-tasks"',
            'id="today-priorities"',
            'id="today-priorities-heading"',
            '>今日やること</h2>',
            'id="today-priorities-recreate"',
            '>再作成</button>',
            'id="today-priorities-skeleton"',
            'id="today-priorities-error"',
            'id="today-priorities-ai"',
            '>AI提案</h3>',
            '>AI分析情報</span>',
            'id="today-priorities-ai-message"',
            'id="today-priorities-ai-list"',
            'id="today-priorities-fallback"',
        ], false);
    }

    public function test_today_priorities_card_is_empty_until_script_fills_it(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        // AI 提案・一覧・文言は、すべて画面上で入れる（文言は JS の MESSAGES に持つ）
        $response->assertSee('<ol id="today-priorities-ai-list" class="mt-2 space-y-2"></ol>', false);
        $response->assertSee('<ul id="today-priorities-fallback" class="mt-1 divide-y divide-slate-100"></ul>', false);
        $response->assertSee('id="today-priorities-error" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden', false);
        $response->assertSee('id="today-priorities-ai-message" class="mt-2 rounded-lg border border-amber-500 bg-amber-50 px-4 py-2 text-sm text-amber-900" hidden', false);
        foreach (['AI提案を作成中です', '今日やることはありません', '再作成は上限に達しました', '期限切れ', 'ES締切'] as $text) {
            $response->assertDontSee($text);
        }
        // カードの全体は、読み込みが終わるまで aria-busy="true" のまま
        $response->assertSee('<section id="today-priorities" class="mt-5 rounded-lg border border-slate-200 bg-white px-5 py-5" aria-busy="true"', false);
    }
}
