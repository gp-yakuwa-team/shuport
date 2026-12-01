@extends('layouts.guest')

@section('title', '新しいパスワードの設定')
@section('page', 'reset-password')

@section('content')
    {{-- No.12 新しいパスワードの設定（詳細設計書 第4章）。処理は resources/js/screens/reset-password.js。
         再設定メールのリンクから開いたときだけフォームを出す（それ以外は無効なリンクの表示） --}}
    <h1 class="mt-6 text-lg font-bold text-slate-800">新しいパスワードの設定</h1>

    <p id="form-error" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden></p>
    {{-- 入力のチェックは画面の処理で行い、欄の直下にエラーを出す（novalidate） --}}
    <form id="reset-form" class="mt-6 space-y-5" novalidate hidden>
        <div>
            <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">新しいパスワード</label>
            <input id="password" name="password" type="password" required maxlength="72" autocomplete="new-password" aria-describedby="password-rule password-error"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
            <p id="password-rule" class="mt-1.5 text-sm text-slate-500">8文字以上で、英大文字・英小文字・数字をすべて含めてください</p>
            <p id="password-error" class="mt-1.5 text-sm text-red-700" hidden></p>
        </div>
        <div>
            <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-700">新しいパスワード（確認）</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required maxlength="72" autocomplete="new-password" aria-describedby="password_confirmation-error"
                class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-base outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
            <p id="password_confirmation-error" class="mt-1.5 text-sm text-red-700" hidden></p>
        </div>
        <button id="reset-submit" type="submit" class="block w-full rounded-lg bg-navy py-3 font-semibold text-white transition hover:bg-brand disabled:cursor-not-allowed disabled:opacity-60">パスワードを設定</button>
    </form>
    <div id="reset-invalid" class="mt-6 space-y-3 text-sm" hidden>
        <p class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-700">このリンクは無効か、有効期限が切れています。もう一度、再設定を申請してください</p>
        <p><a href="{{ route('password.request') }}" class="text-brand underline hover:text-navy">パスワードの再設定を申請する</a></p>
    </div>
@endsection
