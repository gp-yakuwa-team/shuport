<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * ログイン画面（No.1）と新規登録画面（No.2）の表示の確認。
 * 入力のチェックと Supabase Auth の呼び出しは画面の処理（JS）で行うため、
 * ここでは Blade が出力する項目だけを確かめる。
 */
class AuthPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_login_page_has_the_form_items(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('id="login-form"', false);
        $response->assertSee('autocomplete="username"', false);
        $response->assertSee('maxlength="254"', false);
        $response->assertSee('パスワードを忘れた方');
        $response->assertSee(route('register'), false);
    }

    /**
     * 体験用ログイン枠は、開催期間の中だけ出力する（表示は demo=1 のときだけ画面の処理で行う）。
     */
    public function test_login_page_outputs_demo_login_only_within_the_period(): void
    {
        config([
            'shuport.demo_login.start_at' => '2026-12-01 09:00:00',
            'shuport.demo_login.end_at' => '2026-12-03 18:00:00',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Tokyo'));
        $response = $this->get('/login?demo=1');
        $response->assertSee('id="demo-login"', false);
        $response->assertSee('体験用アカウントのため、本物の個人情報や採用サイトのリアルなID・パスワードは入力しないでください');

        $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00', 'Asia/Tokyo'));
        $response = $this->get('/login?demo=1');
        $response->assertDontSee('id="demo-login"', false);
        $response->assertDontSee('体験用アカウントでログイン');
    }

    public function test_login_page_does_not_output_demo_login_when_period_is_unset(): void
    {
        config([
            'shuport.demo_login.start_at' => null,
            'shuport.demo_login.end_at' => null,
        ]);

        $response = $this->get('/login?demo=1');

        $response->assertOk();
        $response->assertDontSee('id="demo-login"', false);
    }

    public function test_register_page_has_the_form_items(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('id="register-form"', false);
        $response->assertSee('autocomplete="new-password"', false);
        $response->assertSee('8文字以上で、英大文字・英小文字・数字をすべて含めてください');
        $response->assertSee('利用規約・プライバシーポリシーと、入力した文章が外部のAIへ送信・処理されることに同意します');
        $response->assertSee('登録すると確認メールが届きます。メールのリンクを押すまで、ログインできません');
        $response->assertSee(route('login'), false);
    }

    public function test_forgot_password_page_has_the_form_items(): void
    {
        $response = $this->get('/password/reset-request');

        $response->assertOk();
        $response->assertSee('id="forgot-form"', false);
        $response->assertSee('登録したメールアドレスを入力してください。再設定用のメールを送ります。');
        $response->assertSee('autocomplete="username"', false);
        $response->assertSee('maxlength="254"', false);
        $response->assertSee('再設定メールを送信');
        $response->assertSee('ログイン画面に戻る');
        $response->assertSee(route('login'), false);
    }

    public function test_reset_password_page_has_the_form_items(): void
    {
        $response = $this->get('/password/reset');

        $response->assertOk();
        $response->assertSee('id="reset-form"', false);
        $response->assertSee('autocomplete="new-password"', false);
        $response->assertSee('maxlength="72"', false);
        $response->assertSee('8文字以上で、英大文字・英小文字・数字をすべて含めてください');
        $response->assertSee('新しいパスワード（確認）');
        $response->assertSee('このリンクは無効か、有効期限が切れています。もう一度、再設定を申請してください');
        $response->assertSee(route('password.request'), false);
    }
}
