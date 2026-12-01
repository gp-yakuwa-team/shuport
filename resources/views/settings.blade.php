@extends('layouts.app')

@section('title', '設定')
@section('page', 'settings')

@section('content')
    <h1>設定</h1>
    {{-- No.10（画面詳細設計書「認証・ホーム・設定」v0.3 第8章）。処理は resources/js/screens/settings.js --}}
    <div id="demo-banner" hidden>
        <p>体験用アカウントのため、アカウント設定・LINE連携・退会は利用できません</p>
    </div>
    <p id="settings-toast" hidden></p>

    <section id="account-card">
        <h2>アカウント</h2>
        <button id="btn-change-email" type="button">メールアドレスを変更</button>
        <form id="email-form" hidden>
            <label for="email">新しいメールアドレス</label>
            <input id="email" name="email" type="email" required maxlength="254" autocomplete="email">
            <button type="submit">変更する</button>
            <p id="email-error" hidden></p>
            <p id="email-notice" hidden>確認メールを送信しました。メール内のリンクを押すと変更が完了します</p>
        </form>
        <button id="btn-change-password" type="button">パスワードを変更</button>
        <form id="password-form" hidden>
            <div>
                <label for="current-password">現在のパスワード</label>
                <input id="current-password" name="current-password" type="password" required autocomplete="current-password">
            </div>
            <div>
                <label for="password">新しいパスワード</label>
                <input id="password" name="password" type="password" required autocomplete="new-password">
            </div>
            <div>
                <label for="password-confirm">新しいパスワード（確認）</label>
                <input id="password-confirm" name="password-confirm" type="password" required autocomplete="new-password">
            </div>
            <p>パスワードは8文字以上で、英大文字・英小文字・数字をすべて含めてください</p>
            <button type="submit">変更する</button>
            <p id="password-error" hidden></p>
        </form>
    </section>

    <section id="line-card">
        <h2>LINE連携</h2>
        <p id="line-suspension-notice" hidden>今月のLINE通知は上限に達したため停止しています。予定と締切はWeb画面で確認してください</p>
        <p>連携コードを発行し、ShuPortのLINE公式アカウントに送ると連携できます。毎日20:00に、翌日の予定・3日以内のES締切・未完了のタスクが届きます</p>
        <p id="line-status"></p>
        <button id="btn-link-code" type="button">連携コードを発行</button>
        <div id="link-code-display" hidden>
            <p>連携コード（10分間・1回だけ有効）：<strong id="link-code"></strong></p>
            <p>ShuPort の LINE 公式アカウントに、このコードを送ってください。</p>
        </div>
        <button id="btn-unlink" type="button">LINE連携の解除（通知を止める）</button>
    </section>

    <section>
        <h2>利用規約・プライバシーポリシー</h2>
        {{-- 規約・プライバシーポリシーの本文は未確定（B-4）のため、確定後にここへ入れる --}}
        <div id="terms-body">
            <p>（本文は確定後に掲載します）</p>
        </div>
    </section>

    <section id="withdraw-card">
        <h2>退会</h2>
        <p>退会すると、登録したデータはすぐに削除されます。バックアップの中には最大30日間残り、その後自動で削除されます</p>
        <button id="btn-delete-account" type="button">退会する</button>
    </section>
@endsection
