@extends('layouts.guest')

@section('title', 'パスワードの再設定')
@section('page', 'forgot-password')

@section('content')
    {{-- No.11 パスワード再設定の申請（詳細設計書 第4章）。処理は resources/js/screens/forgot-password.js --}}
    <h1 class="mt-6 text-lg font-bold text-slate-800">パスワードの再設定</h1>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">登録したメールアドレスを入力してください。再設定用のメールを送ります。</p>

    <p id="form-error" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden></p>
    {{-- 入力のチェックは画面の処理で行い、欄の直下にエラーを出す（novalidate） --}}
    <form id="forgot-form" class="mt-6 space-y-5" novalidate>
        <div>
            <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">メールアドレス</label>
            <input id="email" name="email" type="email" required maxlength="254" autocomplete="username" aria-describedby="email-error"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
            <p id="email-error" class="mt-1.5 text-sm text-red-700" hidden></p>
        </div>
        <button id="forgot-submit" type="submit" class="block w-full rounded-lg bg-navy py-3 font-semibold text-white transition hover:bg-brand disabled:cursor-not-allowed disabled:opacity-60">再設定メールを送信</button>
    </form>
    {{-- 登録の有無にかかわらず、送信後は同じメッセージを出す（アカウントの有無を示さない） --}}
    <p id="forgot-complete" class="mt-5 rounded-lg border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden>パスワード再設定用のメールを送信しました</p>
    <p class="mt-6 text-sm"><a href="{{ route('login') }}" class="text-brand underline hover:text-navy">ログイン画面に戻る</a></p>
@endsection
