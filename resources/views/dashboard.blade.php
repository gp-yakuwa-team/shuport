@extends('layouts.app')

@section('title', 'ダッシュボード')
@section('page', 'dashboard')

@section('content')
    <div class="mx-auto max-w-[1120px]">
        <div class="flex items-center justify-between">
            <h1 class="text-[22px] font-bold text-navy">ダッシュボード</h1>
            <a href="{{ route('calendar') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-bold text-slate-700 hover:border-brand hover:text-brand">カレンダー</a>
        </div>

        {{-- No.3（詳細設計書 第4章）。データは API-14・API-35 で取得し、
             resources/js/screens/dashboard.js が各セクションへ描く（決定13） --}}
        <p id="load-error" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden>読み込みに失敗しました。時間をおいて再度開いてください。</p>
        <div id="line-suspension-banner" class="mt-4 rounded-lg border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800" hidden>
            今月のLINE通知は上限に達したため停止しています。予定と締切はWeb画面で確認してください
        </div>

        <div class="mt-5 grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
            <section id="upcoming-events" class="min-h-[190px] rounded-lg border border-slate-200 bg-white px-5 py-5" aria-busy="true">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-800">直近7日間の予定</h2>
                    <a href="{{ route('calendar') }}" class="text-xs font-bold text-slate-500 hover:text-brand">カレンダー</a>
                </div>
                <div data-dashboard-loading class="mt-4 space-y-3">
                    <div class="skeleton-bar h-10 w-full"></div>
                    <div class="skeleton-bar h-10 w-full"></div>
                    <div class="skeleton-bar h-10 w-4/5"></div>
                </div>
            </section>

            <section id="near-deadlines" class="min-h-[190px] rounded-lg border border-slate-200 bg-white px-5 py-5" aria-busy="true">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-800">締切が近いもの</h2>
                    <a href="{{ route('tasks.index') }}" class="text-xs font-bold text-slate-500 hover:text-brand">タスク一覧</a>
                </div>
                <div data-dashboard-loading class="mt-4 space-y-3">
                    <div class="skeleton-bar h-10 w-full"></div>
                    <div class="skeleton-bar h-10 w-full"></div>
                    <div class="skeleton-bar h-10 w-3/5"></div>
                </div>
            </section>
        </div>

        <section id="status-counts" class="mt-5 rounded-lg border border-slate-200 bg-white px-5 py-5" aria-busy="true">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-slate-800">選考ステータス別の企業数</h2>
            </div>
            <div data-dashboard-loading class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-9">
                @for ($i = 0; $i < 9; $i++)
                    <div class="h-[72px] rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <div class="skeleton-bar h-3 w-16"></div>
                        <div class="skeleton-bar mt-4 h-5 w-10"></div>
                    </div>
                @endfor
            </div>
        </section>

        <section id="open-tasks" class="mt-5 min-h-[190px] rounded-lg border border-slate-200 bg-white px-5 py-5" aria-busy="true">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-slate-800">未完了タスク</h2>
                <a href="{{ route('tasks.index') }}" class="text-xs font-bold text-slate-500 hover:text-brand">タスク一覧</a>
            </div>
            <div data-dashboard-loading class="mt-4 space-y-3">
                <div class="skeleton-bar h-10 w-full"></div>
                <div class="skeleton-bar h-10 w-full"></div>
                <div class="skeleton-bar h-10 w-4/5"></div>
            </div>
        </section>

        {{-- 今日やること（設計追記案 4.13 v0.1 1.2）。AI 提案は API-45（仮）の GET で取り、
             「再作成」は同じ API の POST。取得と描画は resources/js/screens/dashboard.js の initTodayPriorities。
             カードは API の結果によらず出し、AI 提案がまだのときも期限順の一覧を出す --}}
        <section id="today-priorities" class="mt-5 rounded-lg border border-slate-200 bg-white px-5 py-5" aria-busy="true" aria-labelledby="today-priorities-heading">
            <div class="flex items-center justify-between gap-3">
                <h2 id="today-priorities-heading" class="text-base font-bold text-slate-800">今日やること</h2>
                <button id="today-priorities-recreate" type="button"
                    class="rounded-lg border border-navy px-4 py-1 text-sm text-navy outline-none transition hover:bg-brand-bg focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-not-allowed disabled:opacity-60">再作成</button>
            </div>
            <div id="today-priorities-skeleton" class="mt-4 space-y-3">
                <div class="skeleton-bar h-10 w-full"></div>
                <div class="skeleton-bar h-10 w-full"></div>
                <div class="skeleton-bar h-10 w-3/5"></div>
            </div>
            <p id="today-priorities-error" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden>読み込みに失敗しました。時間をおいて再度開いてください。</p>

            <div id="today-priorities-ai" class="mt-3" hidden>
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-bold text-navy">AI提案</h3>
                    {{-- AI の提案であることの免責ラベル（AI-N-016。企業研究の「AI分析情報」と同じ形） --}}
                    <span class="rounded-full bg-brand-bg px-2 py-0.5 text-xs font-normal text-navy">AI分析情報</span>
                </div>
                <p id="today-priorities-ai-message" class="mt-2 rounded-lg border border-amber-500 bg-amber-50 px-4 py-2 text-sm text-amber-900" hidden></p>
                <ol id="today-priorities-ai-list" class="mt-2 space-y-2"></ol>
            </div>

            <div class="mt-4 border-t border-slate-200 pt-3">
                <h3 class="text-sm font-bold text-slate-600">期限と締切の一覧</h3>
                <p id="today-priorities-fallback-empty" class="mt-2 text-sm text-slate-700" hidden></p>
                <ul id="today-priorities-fallback" class="mt-1 divide-y divide-slate-100"></ul>
            </div>
        </section>
    </div>
@endsection
