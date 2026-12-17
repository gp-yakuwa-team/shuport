@extends('layouts.app')

@section('title', '設定')
@section('page', 'settings')

@section('content')
    <div class="mx-auto max-w-[880px]">
        <h1 class="text-[22px] font-bold text-navy">設定</h1>
        {{-- No.10（画面詳細設計書「認証・ホーム・設定」v0.3 第8章）。処理は resources/js/screens/settings.js --}}
        <div id="demo-banner" class="mt-4 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800" hidden>
            <p>体験用アカウントのため、アカウント設定・LINE連携・退会は利用できません</p>
        </div>
        <p id="settings-toast" class="mt-4 rounded-xl border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden></p>

        <section id="account-card" class="mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-5">
            <h2 class="text-base font-bold text-slate-800">アカウント</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                <button id="btn-change-email" type="button" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-600">メールアドレスを変更</button>
                <button id="btn-change-password" type="button" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-600">パスワードを変更</button>
            </div>
            <form id="email-form" class="mt-5 border-t border-slate-100 pt-5" hidden>
                <label for="email" class="mb-2 block text-xs font-bold text-slate-600">新しいメールアドレス</label>
                <input id="email" name="email" type="email" required maxlength="254" autocomplete="email" class="h-11 w-full max-w-md rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                <div class="mt-4">
                    <button type="submit" class="rounded-xl bg-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm disabled:opacity-60">変更する</button>
                </div>
                <p id="email-error" class="mt-3 text-sm text-red-600" hidden></p>
                <p id="email-notice" class="mt-3 rounded-xl border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden>確認メールを送信しました。メール内のリンクを押すと変更が完了します</p>
            </form>
            <form id="password-form" class="mt-5 border-t border-slate-100 pt-5" hidden>
                <div>
                    <label for="current-password" class="mb-2 block text-xs font-bold text-slate-600">現在のパスワード</label>
                    <input id="current-password" name="current-password" type="password" required autocomplete="current-password" class="h-11 w-full max-w-md rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                </div>
                <div class="mt-4">
                    <label for="password" class="mb-2 block text-xs font-bold text-slate-600">新しいパスワード</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" class="h-11 w-full max-w-md rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                </div>
                <div class="mt-4">
                    <label for="password-confirm" class="mb-2 block text-xs font-bold text-slate-600">新しいパスワード（確認）</label>
                    <input id="password-confirm" name="password-confirm" type="password" required autocomplete="new-password" class="h-11 w-full max-w-md rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                </div>
                <p class="mt-3 text-sm text-slate-500">パスワードは8文字以上で、英大文字・英小文字・数字をすべて含めてください</p>
                <div class="mt-4">
                    <button type="submit" class="rounded-xl bg-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm disabled:opacity-60">変更する</button>
                </div>
                <p id="password-error" class="mt-3 text-sm text-red-600" hidden></p>
            </form>
        </section>

        <section id="line-card" class="mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-5">
            <h2 class="text-base font-bold text-slate-800">LINE連携</h2>
            <p id="line-suspension-notice" class="mt-3 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800" hidden>今月のLINE通知は上限に達したため停止しています。予定と締切はWeb画面で確認してください</p>
            <p class="mt-3 text-sm leading-relaxed text-slate-600">連携コードを発行し、ShuPortのLINE公式アカウントに送ると連携できます。毎日20:00に、翌日の予定・3日以内のES締切・未完了のタスクが届きます</p>
            <div class="mt-4 flex flex-wrap items-center gap-4">
                <a href="https://line.me/R/ti/p/%40328icpno" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-navy px-4 py-2.5 text-sm font-bold text-white shadow-sm">LINEで友だち追加</a>
                <img src="/images/line-add-friend-qr.svg" alt="ShuPort LINE公式アカウントの友だち追加用QRコード" class="h-24 w-24 rounded-lg border border-slate-200 bg-white p-1">
                <p class="max-w-md text-sm text-slate-600">まだ追加していない場合は、先に公式アカウントを友だち追加してください（スマホではボタン、パソコンではQRコードをお使いください）</p>
            </div>
            <p id="line-status" class="mt-3 text-sm font-bold text-slate-700"></p>
            <div class="mt-4 flex flex-wrap gap-3">
                <button id="btn-link-code" type="button" class="rounded-xl bg-brand px-4 py-2.5 text-sm font-bold text-white shadow-sm disabled:opacity-60">連携コードを発行</button>
                <button id="btn-unlink" type="button" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-600">LINE連携の解除（通知を止める）</button>
            </div>
            <div id="link-code-display" class="mt-4 rounded-xl bg-brand-bg px-4 py-4" hidden>
                <p class="text-sm text-navy">連携コード（10分間・1回だけ有効）：<strong id="link-code" class="text-lg tracking-widest"></strong></p>
                <p class="mt-1 text-sm text-slate-600">ShuPort の LINE 公式アカウントに、このコードを送ってください。</p>
            </div>
        </section>

        <section class="mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-5">
            <h2 class="text-base font-bold text-slate-800">利用規約・プライバシーポリシー</h2>
            {{-- 規約・プライバシーポリシーの本文は未確定（B-4）のため、確定後にここへ入れる --}}
            <div id="terms-body" class="mt-3 text-sm text-slate-500">
                <p>（本文は確定後に掲載します）</p>
            </div>
        </section>

        <section id="withdraw-card" class="mt-5 rounded-2xl border border-red-200 bg-white px-6 py-5">
            <h2 class="text-base font-bold text-red-700">退会</h2>
            <p class="mt-3 text-sm leading-relaxed text-slate-600">退会すると、登録したデータはすぐに削除されます。バックアップの中には最大30日間残り、その後自動で削除されます</p>
            <button id="btn-delete-account" type="button" class="mt-4 rounded-xl border border-red-200 bg-white px-4 py-2.5 text-sm font-bold text-red-600">退会する</button>
        </section>
    </div>
@endsection
