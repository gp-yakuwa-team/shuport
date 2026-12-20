@extends('layouts.app')

@section('title', 'カレンダー')
@section('page', 'calendar')

@section('content')
    {{-- 年・前へ／次へ・今日・日／週／月・「予定を登録」の操作バー（2026-12-18 の指示。文書の改訂待ち）。
         週・日の表示などで画面をスクロールしても、ヘッダー（高さ 64px）のすぐ下に残す。作りは企業一覧の操作バー（companies/index.blade.php）と同じ。
         固定されている間は、resources/js/lib/sticky-toolbar.js が data-stuck を付ける（背景を白くし、下に線と影を付ける） --}}
    <div id="calendar-toolbar" class="sticky top-16 z-10 -mx-6 -mt-3 border-b border-transparent bg-bg-page px-6 py-3 transition-[background-color,border-color,box-shadow] data-stuck:border-slate-200 data-stuck:bg-white data-stuck:shadow-[0_10px_18px_-14px_rgb(15_23_42/0.45)]">
        <div class="relative mx-auto flex max-w-[1120px] flex-wrap items-center gap-3">
            <span id="calendar-year" class="text-base font-bold text-slate-800"></span>
            {{-- No.8（詳細設計書 第4章）。予定の取得は API-28。処理は resources/js/screens/calendar.js --}}
            <button id="btn-add-event" type="button" class="ml-auto rounded-xl bg-navy px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-brand">予定を登録</button>
            <div class="flex w-full flex-wrap items-center justify-center gap-2 lg:absolute lg:left-1/2 lg:top-1/2 lg:w-auto lg:-translate-x-1/2 lg:-translate-y-1/2">
                <button id="btn-prev-month" type="button" class="h-11 w-12 shrink-0 whitespace-nowrap rounded-xl border border-slate-300 bg-white px-0 py-2 text-sm text-slate-600">前へ</button>
                <span id="calendar-title" class="min-w-40 shrink-0 whitespace-nowrap text-center text-base font-bold text-slate-800"></span>
                <button id="btn-next-month" type="button" class="h-11 w-12 shrink-0 whitespace-nowrap rounded-xl border border-slate-300 bg-white px-0 py-2 text-sm text-slate-600">次へ</button>
                <button id="btn-today" type="button" class="h-11 w-12 shrink-0 whitespace-nowrap rounded-xl border border-slate-300 bg-white px-0 py-2 text-sm text-slate-600">今日</button>
                <button id="btn-view-day" type="button" class="h-10 w-10 shrink-0 rounded-xl border border-slate-300 bg-white p-0 text-sm text-slate-600">日</button>
                <button id="btn-view-week" type="button" class="h-10 w-10 shrink-0 rounded-xl border border-slate-300 bg-white p-0 text-sm text-slate-600">週</button>
                <button id="btn-view-month" type="button" class="h-10 w-10 shrink-0 rounded-xl border border-slate-300 bg-white p-0 text-sm text-slate-600">月</button>
            </div>
        </div>
    </div>

    {{-- 操作バーとの間は、操作バーの下の余白（py-3）と合わせて 20px にする --}}
    <div class="mx-auto mt-2 max-w-[1120px]">
        <p id="calendar-notice" class="mb-5 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800" hidden></p>
        <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                <div id="calendar-grid"></div>
            </div>
            <section class="rounded-2xl border border-slate-200 bg-white px-5 py-5">
                <h2 id="event-list-title" class="text-base font-bold text-slate-800">この月の予定</h2>
                <ul id="event-list" class="mt-2 max-h-[60vh] divide-y divide-slate-100 overflow-y-auto overscroll-contain"></ul>
            </section>
        </div>
    </div>

    @include('components.modals.event-form')
@endsection
