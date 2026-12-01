@extends('layouts.guest')

@section('title', '新規登録')
@section('page', 'register')

@section('content')
    {{-- No.2 新規登録（画面詳細設計書「認証・ホーム・設定」v0.3 第4章）。
         処理は resources/js/screens/register.js。
         年齢確認のチェックは設けない（決定12）。 --}}
    <h1 class="mt-6 text-center text-xl font-bold text-slate-800">就活を、前へ。</h1>
    <p class="mt-2 text-center text-sm text-slate-500">アカウントにログイン、または新規登録</p>

    <div class="mt-8 flex rounded-lg bg-slate-100 p-1 text-center text-sm font-semibold">
        <a href="{{ route('login') }}" class="flex-1 rounded-md py-2 text-slate-500 transition hover:text-navy">ログイン</a>
        <span class="flex-1 rounded-md bg-white py-2 text-navy shadow-sm">新規登録</span>
    </div>

    <p id="form-error" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden></p>
    <form id="register-form" class="mt-6 space-y-5" novalidate>
        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">メールアドレス</label>
            <input id="email" name="email" type="email" required autocomplete="email" placeholder="メールアドレス"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
            <p id="email-error" class="mt-1.5 text-sm text-red-700" hidden></p>
        </div>
        <div>
            <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">パスワード</label>
            <input id="password" name="password" type="password" required autocomplete="new-password" placeholder="パスワード"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
            <p class="mt-1.5 text-sm text-slate-500">8文字以上で、英大文字・英小文字・数字をすべて含めてください。</p>
            <p id="password-error" class="mt-1.5 text-sm text-red-700" hidden></p>
        </div>
        <div>
            <h2 class="mb-1.5 text-sm font-medium text-slate-700">利用規約</h2>
            {{-- TODO: 規約の本文は確定後にここへ入れる（（仮）の間は枠だけ） --}}
            <div id="terms-body" tabindex="0"
                class="h-40 overflow-y-auto rounded-lg border border-slate-300 bg-slate-50 px-3 py-2.5 text-sm text-slate-600">
                <p>（本文は確定後に掲載します）</p>
            </div>
        </div>
        <div>
            <h2 class="mb-1.5 text-sm font-medium text-slate-700">プライバシーポリシー</h2>
            <div id="privacy-body" tabindex="0"
                class="h-40 overflow-y-auto rounded-lg border border-slate-300 bg-slate-50 px-3 py-2.5 text-sm text-slate-600">
                <p>（本文は確定後に掲載します）</p>
            </div>
        </div>
        <div>
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input type="checkbox" name="agree" class="mt-0.5 h-4 w-4 shrink-0 accent-[#1e3a8a]">
                <span>利用規約・プライバシーポリシーと、入力した文章が外部のAIへ送信・処理されることに同意します</span>
            </label>
            <p id="agree-error" class="mt-1.5 text-sm text-red-700" hidden></p>
        </div>
        <button id="register-submit" type="submit" class="mx-auto block w-48 rounded-lg bg-navy py-3 font-semibold text-white transition hover:bg-brand">登録する</button>
        <p class="text-center text-sm text-slate-500">登録すると確認メールが届きます。メールのリンクを押すまで、ログインできません</p>
    </form>
    <div id="register-complete" class="mt-6 space-y-4" hidden>
        <p class="rounded-lg border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy">確認メールを送信しました。メールのリンクを押すと登録が完了します</p>
        <p class="text-sm text-slate-500">メールが届かない場合は、迷惑メールフォルダを確認してください</p>
        <p class="text-center text-sm"><a href="{{ route('login') }}" class="text-brand hover:underline">ログイン画面へ</a></p>
    </div>
    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="text-brand hover:underline">ログイン画面に戻る</a></p>
@endsection
