@extends('layouts.app')

@section('title', 'タスク一覧')
@section('page', 'tasks')

@section('content')
    {{-- No.9（詳細設計書 第4章）。一覧は API-32、完了の切り替えは API-34。処理は resources/js/screens/tasks.js。
         期限の区分（期限切れ・3日以内・それ以降）、完了済みの年・月のフォルダ、件数、「絞り込み・並び替え」、
         「2月1日(月)」の形の日付、空の状態、「元に戻す」は、2026-12-10 の指示で画像に合わせた（文書の改訂待ち）。
         画面の上のボタンの「追加」は、2026-12-15 の指示（企業一覧の「＋ 追加」とそろえた。文書の改訂待ち） --}}
    @php
        $chip = 'h-8 cursor-pointer rounded-lg border border-slate-300 bg-white px-2.5 text-[13px] text-slate-700 outline-none transition hover:border-navy focus-visible:ring-2 focus-visible:ring-brand aria-pressed:border-navy aria-pressed:bg-brand-bg aria-pressed:text-navy';
        $row = 'flex h-11 cursor-pointer list-none items-center gap-3 rounded text-sm outline-none focus-visible:ring-2 focus-visible:ring-brand [&::-webkit-details-marker]:hidden';
    @endphp
    {{-- 表示フィルタ・「絞り込み・並び替え」・「追加」を1行にまとめた操作バー（2026-12-18 の指示。文書の改訂待ち）。
         一覧をスクロールしても、ヘッダー（高さ 64px）のすぐ下に残す。作りは企業一覧の操作バー（companies/index.blade.php）と同じ。
         表示フィルタの下線の行を操作バーの下端にするため、下の余白と線は付けない（固定されている間は、背景を白くし、影だけを付ける）。
         固定されている間は、resources/js/lib/sticky-toolbar.js が data-stuck を付ける --}}
    <div id="task-toolbar" class="sticky top-16 z-10 -mx-6 -mt-3 bg-bg-page px-6 pt-3 transition-[background-color,box-shadow] data-stuck:bg-white data-stuck:shadow-[0_10px_18px_-14px_rgb(15_23_42/0.45)]">
        <div class="@container mx-auto max-w-[960px]">
            {{-- 狭いときは、「絞り込み・並び替え」と「追加」を1行目（右寄せ）、表示フィルタを2行目にする --}}
            <div class="flex flex-col-reverse gap-3 border-b border-slate-200 @lg:flex-row @lg:items-end @lg:justify-between">
                {{-- 選択中の見た目と件数は、画面の処理で付ける --}}
                <div role="group" aria-label="表示フィルタ" class="flex gap-6">
                    <button type="button" data-filter="all" aria-pressed="true">すべて<span data-count></span></button>
                    <button type="button" data-filter="open" aria-pressed="false">未完了<span data-count></span></button>
                    <button type="button" data-filter="done" aria-pressed="false">完了済み<span data-count></span></button>
                </div>
                {{-- パネルは、この行の右端（「追加」の右端）にそろえて開く --}}
                <div class="relative flex items-center justify-end gap-3 @lg:mb-1">
                    {{-- 絞り込み・並び替え。処理は resources/js/screens/tasks-filter.js --}}
                    <div id="task-filter">
                        <button id="task-filter-button" type="button" aria-haspopup="dialog" aria-expanded="false" aria-controls="task-filter-panel"
                            class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-700 outline-none transition hover:border-navy focus-visible:ring-2 focus-visible:ring-brand aria-expanded:border-navy aria-expanded:bg-brand-bg aria-expanded:text-navy data-active:border-navy data-active:bg-brand-bg data-active:text-navy">
                            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4"></path></svg>
                            絞り込み・並び替え
                            {{-- 効いている条件の数 --}}
                            <span id="task-filter-badge" class="min-w-5 rounded-full bg-navy px-1.5 text-center text-xs font-bold leading-5 text-white" hidden></span>
                            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                        </button>
                        {{-- 高さは画面に収まるまでにし、収まらないときはパネルの中でスクロールする（操作バーごと固定されているため）。
                             8.75rem（140px）は、固定中のパネルの上端（画面の上から約124px）と、下の余白 16px を足したもの --}}
                        <div id="task-filter-panel" role="dialog" aria-labelledby="task-filter-heading" class="absolute right-0 top-full z-10 mt-2 max-h-[calc(100dvh-8.75rem)] w-[min(320px,100cqw)] scroll-mb-4 overflow-y-auto overscroll-contain rounded-xl border border-slate-200 bg-white px-4 pb-2 pt-3 shadow-xl" hidden>
                            <div class="flex items-center justify-between">
                                <h2 id="task-filter-heading" class="text-base font-bold text-slate-900">絞り込み・並び替え</h2>
                                <button id="task-filter-close" type="button" title="閉じる" aria-label="閉じる" class="-mr-1 flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg text-slate-700 outline-none transition hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-brand">
                                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
                                </button>
                            </div>
                            {{-- 場所を取らないように、項目ごとに1行にたたみ、押した項目だけを開く（同じ name の details は1つだけ開く）。
                                 たたんだ行の右には、選んでいる内容を出す --}}
                            <details name="task-filter" class="group border-b border-slate-200">
                                <summary class="{{ $row }}">
                                    <span class="shrink-0 font-bold text-slate-900">並び替え</span>
                                    <span data-filter-summary="sort" class="ml-auto min-w-0 truncate text-slate-600 data-active:text-navy">期限が近い順</span>
                                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                                </summary>
                                <div role="group" aria-label="並び替え" class="flex flex-wrap gap-1.5 pb-3">
                                    <button type="button" data-sort="near" aria-pressed="true" class="{{ $chip }}">期限が近い順</button>
                                    <button type="button" data-sort="far" aria-pressed="false" class="{{ $chip }}">期限が遠い順</button>
                                    <button type="button" data-sort="company" aria-pressed="false" class="{{ $chip }}">企業ごと</button>
                                </div>
                            </details>
                            {{-- 期限の条件は、未完了のタスクだけに当てる --}}
                            <details name="task-filter" class="group border-b border-slate-200">
                                <summary class="{{ $row }}">
                                    <span class="shrink-0 font-bold text-slate-900">期限</span>
                                    <span data-filter-summary="due" class="ml-auto min-w-0 truncate text-slate-600 data-active:text-navy">すべて</span>
                                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                                </summary>
                                <div role="group" aria-label="期限" class="flex flex-wrap gap-1.5 pb-3">
                                    <button type="button" data-due="overdue" aria-pressed="false" class="{{ $chip }}">期限切れ</button>
                                    <button type="button" data-due="soon" aria-pressed="false" class="{{ $chip }}">3日以内</button>
                                    <button type="button" data-due="later" aria-pressed="false" class="{{ $chip }}">それ以降</button>
                                </div>
                            </details>
                            {{-- 選べる企業は、タスクに紐づいている企業だけ（API-32 の応答から作る） --}}
                            <details id="task-filter-company-group" name="task-filter" class="group border-b border-slate-200" hidden>
                                <summary class="{{ $row }}">
                                    <span class="shrink-0 font-bold text-slate-900">企業</span>
                                    <span data-filter-summary="company" class="ml-auto min-w-0 truncate text-slate-600 data-active:text-navy">すべて</span>
                                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                                </summary>
                                <input id="task-filter-company" type="text" autocomplete="off" aria-label="企業名の一部を入力" placeholder="企業名の一部を入力" class="h-9 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-500 focus:border-brand focus:ring-2 focus:ring-brand/20">
                                {{-- 高さは4件半。5件目を半分見せて、スクロールできることを分かるようにする --}}
                                <ul id="task-filter-companies" aria-label="企業" class="-mx-1 mb-2 mt-1 max-h-[162px] overflow-y-auto overscroll-contain px-1"></ul>
                                <p id="task-filter-no-company" class="pb-4 pt-1 text-sm text-slate-500" hidden>該当する企業はありません</p>
                            </details>
                            <div class="flex items-center justify-between pt-2 text-sm">
                                <button id="task-filter-reset" type="button" class="h-9 cursor-pointer rounded-lg px-1.5 text-navy outline-none transition hover:bg-brand-bg focus-visible:ring-2 focus-visible:ring-brand">リセット</button>
                                <span id="task-filter-total" role="status" class="text-slate-900"></span>
                            </div>
                        </div>
                    </div>
                    <button type="button" data-add-task class="inline-flex h-10 shrink-0 items-center gap-2 rounded-lg bg-navy px-4 text-sm font-bold text-white outline-none transition hover:bg-brand focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg>
                        追加
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="@container mx-auto max-w-[960px]">
        <div id="task-loading" class="mt-7" aria-hidden="true">
            <div class="skeleton-bar h-5 w-28"></div>
            <div class="mt-3 space-y-5 rounded-xl border border-slate-200 bg-white px-6 py-6">
                <div class="skeleton-bar h-8 w-full"></div>
                <div class="skeleton-bar h-8 w-full"></div>
                <div class="skeleton-bar h-8 w-4/5"></div>
            </div>
        </div>

        <p id="task-message" class="mt-6 rounded-xl border border-slate-200 bg-white px-6 py-10 text-center text-sm text-slate-500" hidden></p>

        <div id="task-empty" class="mt-6 flex flex-col items-center rounded-xl border border-slate-200 bg-white px-6 py-16 text-center" hidden>
            <svg viewBox="0 0 80 66" class="h-[66px] w-20" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 63h76" class="stroke-slate-200" stroke-width="4"></path>
                <rect x="16" y="7" width="48" height="56" rx="5" class="fill-white stroke-navy" stroke-width="2"></rect>
                <rect x="30" y="2" width="20" height="10" rx="2" class="fill-brand-light stroke-navy" stroke-width="2"></rect>
                <path d="m24 26 3 3 5-6M24 40l3 3 5-6" class="stroke-brand" stroke-width="2.5"></path>
                <path d="M38 27h18M38 41h18M26 53h30" class="stroke-slate-300" stroke-width="3"></path>
            </svg>
            <p class="mt-7 text-base font-bold text-slate-900">タスクはまだありません</p>
            <p class="mt-2 text-sm text-slate-600">やることを登録して、期限を管理しましょう</p>
            <button type="button" data-add-task class="mt-5 inline-flex h-10 items-center gap-2 rounded-lg bg-navy px-4 text-sm font-bold text-white outline-none transition hover:bg-brand focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg>
                タスクを追加
            </button>
        </div>

        <div id="task-list" class="pb-24"></div>
    </div>

    {{-- 完了を切り替えたときの通知。しばらくすると消える --}}
    <div role="status" class="app-toast-wrap pointer-events-none fixed inset-x-0 bottom-6 z-40 flex justify-center px-4">
        <div id="task-toast" class="pointer-events-auto flex max-w-full items-center gap-7 rounded-lg bg-slate-900 px-5 py-4 text-sm text-white shadow-xl" hidden>
            <p class="flex min-w-0"><span id="task-toast-title" class="truncate"></span><span id="task-toast-text" class="shrink-0"></span></p>
            <button id="task-toast-undo" type="button" class="shrink-0 cursor-pointer rounded font-bold text-brand-light outline-none transition hover:text-white focus-visible:ring-2 focus-visible:ring-brand-light">元に戻す</button>
        </div>
    </div>

    @include('components.modals.task-form')
@endsection
