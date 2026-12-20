@extends('layouts.app')

@section('title', '企業一覧')
@section('page', 'companies')

@section('content')
    {{-- 見出しの「企業一覧」、ボタンの「＋ 追加」、見出しを押して並べ替えることは、
         2026-12-07 の指示（画面詳細設計書 v0.5 4.2 と異なる。文書の改訂待ち）。
         並べ替えは API-18 の項目に無いため、取得した一覧を画面の中で並べる。
         「絞り込み・並び替え」のパネルと、行の削除のボタンは、2026-12-11 の指示（文書の改訂待ち） --}}
    @php
        $chip = 'h-8 cursor-pointer rounded-lg border border-slate-300 bg-white px-2.5 text-[13px] text-slate-700 outline-none transition hover:border-navy focus-visible:ring-2 focus-visible:ring-brand aria-pressed:border-navy aria-pressed:bg-brand-bg aria-pressed:text-navy';
        $row = 'flex h-11 cursor-pointer list-none items-center gap-3 rounded text-sm outline-none focus-visible:ring-2 focus-visible:ring-brand [&::-webkit-details-marker]:hidden';
    @endphp
    {{-- 検索・絞り込み・並び替え・「＋ 追加」を1行にまとめた操作バー（2026-12-18 の指示。文書の改訂待ち）。
         一覧をスクロールしても、ヘッダー（高さ 64px）のすぐ下に残す。説明文は置かない（2026-12-18 の指示）。
         左右は main の余白（p-6）まで広げ、背景で下を通る一覧を隠す。上は -mt-3 で main の余白に重ね、
         検索欄の上端をほかの画面の本文と同じ位置（ヘッダーの 24px 下）にそろえる。
         重なり順は z-10：ヘッダー（z-30）と、共通ナビ（z-20）の画面名のタブより後ろにする。
         固定されている間は、resources/js/lib/sticky-toolbar.js が data-stuck を付ける（背景を白くし、下に線と影を付ける） --}}
    <div id="company-toolbar" class="sticky top-16 z-10 -mx-6 -mt-3 border-b border-transparent bg-bg-page px-6 py-3 transition-[background-color,border-color,box-shadow] data-stuck:border-slate-200 data-stuck:bg-white data-stuck:shadow-[0_10px_18px_-14px_rgb(15_23_42/0.45)]">
        <div class="mx-auto max-w-280">
            {{-- 幅が 640px 未満のときは、検索欄を1行目、絞り込みと「＋ 追加」を2行目（右寄せ）にする --}}
            <div class="relative flex flex-wrap items-center gap-3">
                <div class="min-w-[200px] flex-1 max-sm:basis-full md:max-w-[480px]">
                    {{-- 見出しは画面に出さず、読み上げ用にだけ置く（入力欄の薄い文字で伝える） --}}
                    <label for="company-search" class="sr-only">企業名で検索</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-brand-light">⌕</span>
                        <input id="company-search" type="search" maxlength="100" placeholder="企業名で検索" class="h-11 w-full rounded-xl border border-slate-300 bg-white pl-9 pr-3 text-sm outline-none focus:border-brand">
                    </div>
                </div>
                {{-- 絞り込み・並び替え。処理は resources/js/screens/companies-filter.js --}}
                <div id="company-filter" class="ml-auto">
                    <button id="company-filter-button" type="button" aria-haspopup="dialog" aria-expanded="false" aria-controls="company-filter-panel"
                        class="inline-flex h-11 cursor-pointer items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-700 outline-none transition hover:border-navy focus-visible:ring-2 focus-visible:ring-brand aria-expanded:border-navy aria-expanded:bg-brand-bg aria-expanded:text-navy data-active:border-navy data-active:bg-brand-bg data-active:text-navy">
                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4"></path></svg>
                        絞り込み・並び替え
                        {{-- 効いている条件の数 --}}
                        <span id="company-filter-badge" class="min-w-5 rounded-full bg-navy px-1.5 text-center text-xs font-bold leading-5 text-white" hidden></span>
                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                    </button>
                    {{-- 高さは画面に収まるまでにし、収まらないときはパネルの中でスクロールする
                         （操作バーごと固定されているので、画面をスクロールしてもパネルの下は見えてこない） --}}
                    <div id="company-filter-panel" role="dialog" aria-labelledby="company-filter-heading" class="absolute right-0 top-full z-10 mt-2 max-h-[calc(100dvh-12.5rem)] w-[320px] max-w-full scroll-mb-4 overflow-y-auto overscroll-contain rounded-xl border border-slate-200 bg-white px-4 pb-2 pt-3 shadow-xl" hidden>
                        <div class="flex items-center justify-between">
                            <h2 id="company-filter-heading" class="text-base font-bold text-slate-900">絞り込み・並び替え</h2>
                            <button id="company-filter-close" type="button" title="閉じる" aria-label="閉じる" class="-mr-1 flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg text-slate-700 outline-none transition hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-brand">
                                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
                            </button>
                        </div>
                        {{-- 場所を取らないように、項目ごとに1行にたたみ、押した項目だけを開く（同じ name の details は1つだけ開く）。
                             たたんだ行の右には、選んでいる内容を出す --}}
                        {{-- 並びは、表の見出しを押したときと同じ。見出しで降順にしたときは data-desc の名前に変わる --}}
                        <details name="company-filter" class="group border-b border-slate-200">
                            <summary class="{{ $row }}">
                                <span class="shrink-0 font-bold text-slate-900">並び替え</span>
                                <span data-filter-summary="sort" class="ml-auto min-w-0 truncate text-slate-600 data-active:text-navy">更新が新しい順</span>
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                            </summary>
                            <div role="group" aria-label="並び替え" class="flex flex-wrap gap-1.5 pb-3">
                                <button type="button" data-filter-sort="" data-asc="更新が新しい順" aria-pressed="true" class="{{ $chip }}">更新が新しい順</button>
                                <button type="button" data-filter-sort="deadline" data-asc="ES締切が近い順" data-desc="ES締切の逆順" aria-pressed="false" class="{{ $chip }}">ES締切が近い順</button>
                                <button type="button" data-filter-sort="name" data-asc="企業名順" data-desc="企業名の逆順" aria-pressed="false" class="{{ $chip }}">企業名順</button>
                                <button type="button" data-filter-sort="status" data-asc="選考ステータス順" data-desc="選考ステータスの逆順" aria-pressed="false" class="{{ $chip }}">選考ステータス順</button>
                            </div>
                        </details>
                        <details name="company-filter" class="group border-b border-slate-200">
                            <summary class="{{ $row }}">
                                <span class="shrink-0 font-bold text-slate-900">選考ステータス</span>
                                <span data-filter-summary="status" class="ml-auto min-w-0 truncate text-slate-600 data-active:text-navy">すべて</span>
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                            </summary>
                            <div role="group" aria-label="選考ステータス" class="flex flex-wrap gap-1.5 pb-3">
                                @foreach ([
                                    '検討中', 'エントリー済み', '書類選考中', '一次面接',
                                    '二次面接', '最終面接', '内定', 'お見送り', '辞退',
                                ] as $status)
                                    <button type="button" data-filter-status="{{ $status }}" aria-pressed="false" class="{{ $chip }}">{{ $status }}</button>
                                @endforeach
                            </div>
                        </details>
                        {{-- 選べる業界は、登録した企業がある業界だけ（API-18 の応答から決める） --}}
                        <details id="company-filter-industry-group" name="company-filter" class="group border-b border-slate-200" hidden>
                            <summary class="{{ $row }}">
                                <span class="shrink-0 font-bold text-slate-900">業界</span>
                                <span data-filter-summary="industry" class="ml-auto min-w-0 truncate text-slate-600 data-active:text-navy">すべて</span>
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                            </summary>
                            {{-- 高さは4件半。5件目を半分見せて、スクロールできることを分かるようにする --}}
                            <ul id="company-filter-industries" aria-label="業界" class="-mx-1 mb-2 max-h-[162px] overflow-y-auto overscroll-contain px-1"></ul>
                        </details>
                        <div class="flex items-center justify-between pt-2 text-sm">
                            <button id="company-filter-reset" type="button" class="h-9 cursor-pointer rounded-lg px-1.5 text-navy outline-none transition hover:bg-brand-bg focus-visible:ring-2 focus-visible:ring-brand">リセット</button>
                            <span id="company-filter-total" role="status" class="text-slate-900"></span>
                        </div>
                    </div>
                </div>
                <a href="{{ route('companies.create') }}" class="shrink-0 rounded-xl bg-navy px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-brand">＋ 追加</a>
            </div>
        </div>
    </div>

    <div class="mx-auto max-w-280">
        <section class="rounded-2xl border border-slate-200 bg-white px-5 py-5 narrow:px-3">
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                {{-- data-can-delete は、体験用アカウントでないと分かってから画面の処理で付ける（決定14） --}}
                {{-- スマホ幅（640px以下）では企業名・選考ステータス・削除の3列にし、業界とES締切の列は出さない（2026-12-21 の決定）。
                     ES締切の近さは、列の代わりに企業名の前の色の印で表す（companies.js の deadlineDot） --}}
                <table id="company-table" class="group w-full table-fixed text-left">
                    <thead id="company-sort-headers" class="bg-slate-50">
                        <tr class="h-12 divide-x divide-slate-100 text-xs text-slate-500">
                            <th class="p-0 font-bold" aria-sort="none">
                                <button type="button" data-sort="name" class="flex h-12 w-full items-center gap-1.5 px-5 text-left font-bold transition hover:text-navy">企業名<span data-sort-icon class="text-slate-300" aria-hidden="true">↕</span></button>
                            </th>
                            <th class="w-[22%] px-3 font-bold narrow:hidden">業界</th>
                            <th class="w-[22%] p-0 font-bold narrow:w-[46%]" aria-sort="none">
                                <button type="button" data-sort="status" class="flex h-12 w-full items-center gap-1.5 px-3 text-left font-bold transition hover:text-navy">選考ステータス<span data-sort-icon class="text-slate-300" aria-hidden="true">↕</span></button>
                            </th>
                            <th class="w-[22%] p-0 font-bold narrow:hidden" aria-sort="none">
                                <button type="button" data-sort="deadline" class="flex h-12 w-full items-center gap-1.5 px-3 text-left font-bold transition hover:text-navy">ES締切<span data-sort-icon class="text-slate-300" aria-hidden="true">↕</span></button>
                            </th>
                            <th class="hidden w-14 p-0 group-data-can-delete:table-cell"><span class="sr-only">削除</span></th>
                        </tr>
                    </thead>
                    <tbody id="company-rows" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <p id="company-empty" hidden class="py-10 text-center text-sm text-slate-500"></p>
        </section>
    </div>

    {{-- 企業を削除したときの通知。約3秒で消える（2026年12月15日 決定で5秒から短くした。秒数は仮） --}}
    <div role="status" class="app-toast-wrap pointer-events-none fixed inset-x-0 bottom-6 z-40 flex justify-center px-4">
        <p id="company-toast" class="flex max-w-full rounded-lg bg-slate-900 px-5 py-4 text-sm text-white shadow-xl" hidden><span id="company-toast-name" class="truncate"></span><span class="shrink-0">」を削除しました</span></p>
    </div>

    {{-- 企業を削除する前の確認（ui-ux-rules 1-1。2026年12月15日 決定）。開くのは resources/js/screens/companies.js の confirmDelete。
         何を削除するか（企業名と、一緒に消えるもの）を明記する。開いたときは「キャンセル」を選んだ状態にする。
         Esc キーと「キャンセル」で閉じる（form method="dialog" のボタンは、押すとダイアログを閉じて value を returnValue に入れる） --}}
    <dialog id="company-delete-dialog" aria-labelledby="company-delete-title" aria-describedby="company-delete-desc"
        class="m-auto w-[440px] max-w-[calc(100%-2rem)] rounded-2xl bg-white p-6 text-slate-900 shadow-xl backdrop:bg-slate-900/45">
        <div class="flex items-start gap-3.5">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"></path><path d="M12 9v4M12 17h.01"></path></svg>
            </span>
            <div class="min-w-0">
                <h2 id="company-delete-title" class="text-lg font-bold">「<span id="company-delete-name"></span>」を削除しますか？</h2>
                <p id="company-delete-desc" class="mt-1 text-sm text-slate-700">次のデータも一緒に削除されます。元に戻せません。</p>
            </div>
        </div>
        <ul class="mt-4 list-disc space-y-0.5 rounded-xl border border-slate-200 bg-slate-50 py-3 pr-4 pl-9 text-sm text-slate-700">
            <li>ES（この企業で作ったESすべて）</li>
            <li>予定（ES締切を含む）</li>
            <li>タスク</li>
            <li>採用サイトログイン情報</li>
            <li>選考ステータスの履歴</li>
        </ul>
        <form method="dialog" class="mt-4 grid grid-cols-2 gap-3 sm:flex sm:justify-end">
            <button value="cancel" autofocus class="h-11 cursor-pointer rounded-xl border border-slate-300 bg-white px-5 text-sm font-bold text-slate-700 outline-none transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">キャンセル</button>
            <button value="delete" class="h-11 cursor-pointer rounded-xl bg-red-600 px-5 text-sm font-bold text-white outline-none transition hover:bg-red-700 focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2">削除</button>
        </form>
    </dialog>

    @include('components.modals.company-detail')
@endsection
