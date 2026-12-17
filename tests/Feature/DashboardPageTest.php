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
        // 2026-12-16 の指示の並び（選考ステータス別の企業数 → 今日やること → 直近7日間の予定｜未完了タスク）。
        // 画面詳細設計書 v0.3 7章の並びは、瀧下側で改訂する
        $response->assertSeeInOrder([
            'id="status-counts"',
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
            'id="upcoming-events"',
            'id="open-tasks"',
        ], false);
    }

    public function test_near_deadlines_card_is_removed(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        // 「締切が近いもの」の中身は「今日やること」と重なるため、2026-12-16 の指示で消した
        $response->assertDontSee('id="near-deadlines"', false);
        $response->assertDontSee('締切が近いもの');
    }

    public function test_upcoming_events_and_open_tasks_are_side_by_side(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        // 直近7日間の予定と未完了タスクは、同じ横並びの枠（lg:grid-cols-2）に入れる。
        // 枠の中に、ほかの section を入れない
        $pattern = '#<div class="mt-5 grid grid-cols-1 items-stretch gap-5 lg:grid-cols-2">(.*?)\n        </div>#s';
        $this->assertSame(1, preg_match($pattern, $response->getContent(), $matches), '横並びの枠が1つあること');
        preg_match_all('/<section id="([a-z-]+)"/', $matches[1], $ids);
        $this->assertSame(['upcoming-events', 'open-tasks'], $ids[1]);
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
