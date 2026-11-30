@extends('layouts.guest')

@section('title', 'ログイン')
@section('page', 'login')

@section('content')
    <h1 class="text-center text-2xl font-bold text-navy">ログイン</h1>
    {{-- No.1 ログイン（詳細設計書 第4章）。処理は resources/js/screens/login.js --}}
    <p class="mt-2 text-center text-sm text-slate-500">就活のすべてを、ひとつのアプリに。</p>
    <p id="login-notice" class="mt-6 rounded-lg border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden></p>
    <p id="form-error" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden></p>
    <form id="login-form" class="mt-6 space-y-5">
        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">メールアドレス</label>
            <input id="email" name="email" type="email" required autocomplete="email"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
        </div>
        <div>
            <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">パスワード</label>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
        </div>
        <button type="submit" class="w-full rounded-lg bg-brand py-2.5 font-semibold text-white transition hover:bg-navy">ログイン</button>
    </form>
    <div class="mt-6 space-y-2 text-center text-sm">
        <p><a href="{{ route('password.request') }}" class="text-brand hover:underline">パスワードを忘れた方</a></p>
        <p><a href="{{ route('register') }}" class="text-brand hover:underline">新規登録はこちら</a></p>
    </div>

    {{-- 体験用ログインは URL に demo=1 があるときだけ出す（公開期間中だけ有効） --}}
    <div id="demo-login" class="mt-8 border-t border-slate-200 pt-6 text-center" hidden>
        <h2 class="text-base font-semibold text-navy">体験用ログイン</h2>
        <p class="mt-2 text-sm text-slate-500">登録なしで、サンプルのデータで試せます。</p>
        <button id="demo-login-button" type="button" class="mt-4 w-full rounded-lg border border-brand py-2.5 font-semibold text-brand transition hover:bg-brand-bg">体験用アカウントでログイン</button>
    </div>
@endsection
