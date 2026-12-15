<?php

namespace Tests\Feature\Api;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * API-39 体験用ログイン（詳細設計書 v6 付録A）の検証。
 * Supabase へのサインインは Http::fake で再現する。
 */
class DemoLoginApiTest extends TestCase
{
    private function configureWindow(bool $inPeriod, bool $withAccount = true): void
    {
        $now = CarbonImmutable::now('Asia/Tokyo');

        config([
            'shuport.demo_login.start_at' => $inPeriod ? $now->subDay()->toIso8601String() : $now->subDays(10)->toIso8601String(),
            'shuport.demo_login.end_at' => $inPeriod ? $now->addDay()->toIso8601String() : $now->subDays(5)->toIso8601String(),
            'shuport.demo_login.email' => $withAccount ? 'demo@example.com' : null,
            'shuport.demo_login.password' => $withAccount ? 'demo-password' : null,
            'supabase.url' => 'https://example.supabase.co',
            'supabase.anon_key' => 'anon-key',
        ]);
    }

    public function test_login_returns_tokens_in_period(): void
    {
        $this->configureWindow(true);
        Http::fake([
            'example.supabase.co/*' => Http::response([
                'access_token' => 'access-123',
                'refresh_token' => 'refresh-456',
            ], 200),
        ]);

        $this->postJson('/api/v1/demo/login')
            ->assertOk()
            ->assertJsonPath('data.access_token', 'access-123')
            ->assertJsonPath('data.refresh_token', 'refresh-456');
    }

    public function test_login_on_last_day_with_date_only_end(): void
    {
        $now = CarbonImmutable::now('Asia/Tokyo');

        config([
            'shuport.demo_login.start_at' => $now->subDay()->toDateString(),
            'shuport.demo_login.end_at' => $now->toDateString(),
            'shuport.demo_login.email' => 'demo@example.com',
            'shuport.demo_login.password' => 'demo-password',
            'supabase.url' => 'https://example.supabase.co',
            'supabase.anon_key' => 'anon-key',
        ]);
        Http::fake([
            'example.supabase.co/*' => Http::response([
                'access_token' => 'access-123',
                'refresh_token' => 'refresh-456',
            ], 200),
        ]);

        $this->postJson('/api/v1/demo/login')->assertOk();
    }

    public function test_login_outside_period_is_403(): void
    {
        $this->configureWindow(false);
        Http::fake();

        $this->postJson('/api/v1/demo/login')->assertStatus(403);
        Http::assertNothingSent();
    }

    public function test_login_without_window_config_is_403(): void
    {
        config([
            'shuport.demo_login.start_at' => null,
            'shuport.demo_login.end_at' => null,
        ]);
        Http::fake();

        $this->postJson('/api/v1/demo/login')->assertStatus(403);
    }

    public function test_login_supabase_failure_is_503(): void
    {
        $this->configureWindow(true);
        Http::fake([
            'example.supabase.co/*' => Http::response(['message' => 'Invalid login credentials'], 400),
        ]);

        $this->postJson('/api/v1/demo/login')->assertStatus(503);
    }

    public function test_login_without_demo_account_config_is_503(): void
    {
        $this->configureWindow(true, false);
        Http::fake();

        $this->postJson('/api/v1/demo/login')->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_login_is_rate_limited_per_ip(): void
    {
        $this->configureWindow(true);
        Http::fake([
            'example.supabase.co/*' => Http::response([
                'access_token' => 'access-123',
                'refresh_token' => 'refresh-456',
            ], 200),
        ]);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/demo/login')->assertOk();
        }

        $this->postJson('/api/v1/demo/login')->assertStatus(429);
    }
}
