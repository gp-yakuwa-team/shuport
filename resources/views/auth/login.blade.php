@extends('layouts.guest')

@section('title', 'ログイン')
@section('page', 'login')

@section('content')
    {{-- No.1 ログイン（詳細設計書 第4章）。処理は resources/js/screens/login.js。
         見た目はローカルデモのログイン画面に寄せた（タブは新規登録へのリンク）。 --}}
    <h1 class="mt-6 text-center text-xl font-bold text-slate-800">就活を、前へ。</h1>
    <p class="mt-2 text-center text-sm text-slate-500">アカウントにログイン、または新規登録</p>

    <div class="mt-8 flex rounded-lg bg-slate-100 p-1 text-center text-sm font-semibold">
        <span class="flex-1 rounded-md bg-white py-2 text-navy shadow-sm">ログイン</span>
        <a href="{{ route('register') }}" class="flex-1 rounded-md py-2 text-slate-500 transition hover:text-navy">新規登録</a>
    </div>

    <p id="login-notice" class="mt-6 rounded-lg border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden></p>
    <p id="form-error" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden></p>
    <form id="login-form" class="mt-6 space-y-5">
        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">メールアドレス</label>
            <input id="email" name="email" type="email" required autocomplete="email" placeholder="メールアドレス"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
        </div>
        <div>
            <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">パスワード</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="パスワード"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
        </div>
        <button type="submit" class="mx-auto block w-48 rounded-lg bg-navy py-3 font-semibold text-white transition hover:bg-brand">ログイン</button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('password.request') }}" class="text-brand hover:underline">パスワードを忘れた方</a></p>

    {{-- 体験用ログインは URL に demo=1 があるときだけ出す（公開期間中だけ有効） --}}
    <div id="demo-login" class="mt-8 border-t border-slate-200 pt-6 text-center" hidden>
        <h2 class="text-base font-semibold text-navy">体験用ログイン</h2>
        <p class="mt-2 text-sm text-slate-500">登録なしで、サンプルのデータで試せます。</p>
        <button id="demo-login-button" type="button" class="mt-4 w-full rounded-lg border border-brand py-2.5 font-semibold text-brand transition hover:bg-brand-bg">体験用アカウントでログイン</button>
    </div>
@endsection
