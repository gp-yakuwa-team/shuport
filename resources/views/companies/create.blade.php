@extends('layouts.app')

@section('title', '企業追加・AI企業研究')
@section('page', 'company-create')

@section('content')
    <div class="mx-auto max-w-[880px]">
        {{-- 「キャンセル」は、ES作成画面の「戻る」と同じ形にして見出しの上へ移した
             （2026-12-09 の指示。文書の改訂待ち）。No.5 に戻り、入力は保存しない --}}
        <a href="{{ route('companies.index') }}" class="inline-flex items-center gap-1 text-sm text-slate-500 transition hover:text-navy">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
            戻る
        </a>
        <h1 class="mt-2 text-[22px] font-bold text-navy">企業追加・AI企業研究</h1>
        {{-- No.6（画面詳細設計書「企業追加・ES作成・帳票」v0.2 第3章）。
             業界の候補は API-17、登録は API-07。登録すると企業研究が始まる。
             処理は resources/js/screens/company-create.js --}}
        {{-- 入力のチェックは画面の処理で行い、項目の直下にエラーを出す（novalidate） --}}
        <form id="company-form" class="mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-6 sm:px-8 sm:py-8" novalidate>
            <p id="privacy-notice" class="flex items-center gap-1.5 text-xs text-slate-500">
                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 11v5"></path>
                    <path d="M12 8h.01"></path>
                </svg>
                個人名・連絡先は入力しないでください
            </p>
            <div class="mt-6">
                <label for="company-name" class="mb-2 flex items-center gap-2 text-sm font-bold text-slate-800">企業名<span class="rounded bg-brand-bg px-1.5 py-0.5 text-[11px] font-bold text-brand">必須</span></label>
                <input id="company-name" name="company_name" type="text" required placeholder="例: 株式会社サンプル" aria-describedby="company-name-error"
                    class="h-11 w-full rounded-lg border border-slate-300 px-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand-light/40">
                <p id="company-name-error" class="mt-1.5 text-sm text-red-600" hidden></p>
            </div>
            <div class="mt-6">
                <label for="industry" class="mb-2 flex items-center gap-2 text-sm font-bold text-slate-800">業界<span class="rounded bg-brand-bg px-1.5 py-0.5 text-[11px] font-bold text-brand">必須</span></label>
                <select id="industry" name="industry" required aria-describedby="industry-error"
                    class="h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm outline-none transition focus:border-brand focus:ring-2 focus:ring-brand-light/40">
                    {{-- 初期値は未選択（v0.2 3.4）。選択肢は確定17区分（基本設計書 5.4）で、
                         API-07 の入力チェックと同じ Company::INDUSTRIES から出す --}}
                    <option value="">選択してください</option>
                    @foreach (\App\Models\Company::INDUSTRIES as $industryName)
                        <option value="{{ $industryName }}">{{ $industryName }}</option>
                    @endforeach
                </select>
                <span id="industry-loading" class="mt-1.5 block text-xs text-slate-500" hidden>業界の候補を確認しています</span>
                <p id="industry-error" class="mt-1.5 text-sm text-red-600" hidden></p>
            </div>
            <div class="mt-6">
                <label for="job-info-text" class="mb-2 flex items-center gap-2 text-sm font-bold text-slate-800">募集要項・企業情報の貼り付け<span class="text-xs font-normal text-slate-500">任意</span></label>
                <textarea id="job-info-text" name="job_info_text" rows="12" placeholder="【募集職種】総合職（プロダクトマネージャー / エンジニア）…" aria-describedby="job-info-error"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand-light/40"></textarea>
                <p class="mt-1.5 text-right text-xs text-slate-500"><span id="job-info-count">0</span> / 5,000字</p>
                <p id="job-info-error" class="mt-1.5 text-sm text-red-600" hidden></p>
            </div>
            <p id="form-message" class="mt-5 rounded-xl border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden></p>
            <div class="mt-6 flex flex-wrap items-center justify-end gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" name="action" value="register" class="h-11 rounded-lg bg-brand px-5 text-sm font-bold text-white shadow-sm transition hover:bg-brand-light disabled:cursor-not-allowed disabled:opacity-60">登録</button>
                    <button type="submit" name="action" value="register-and-es" class="h-11 rounded-lg bg-navy px-5 text-sm font-bold text-white shadow-sm transition hover:bg-brand disabled:cursor-not-allowed disabled:opacity-60">登録してESを作成</button>
                </div>
            </div>
        </form>
    </div>
@endsection
