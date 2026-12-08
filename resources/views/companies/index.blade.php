@extends('layouts.app')

@section('title', '企業一覧')
@section('page', 'companies')

@section('content')
    {{-- 見出しの「企業一覧」、ボタンの「＋ 追加」、見出しを押して並べ替えることは、
         2026-12-07 の指示（画面詳細設計書 v0.5 4.2 と異なる。文書の改訂待ち）。
         並べ替えは API-18 の項目に無いため、取得した一覧を画面の中で並べる --}}
    <div class="mx-auto max-w-280">
        <div class="mb-5 flex items-center justify-between">
            <div>
                <h1 class="text-[22px] font-bold text-navy">企業一覧</h1>
                <p class="mt-1 text-sm text-slate-500">選考ステータス、企業情報、募集要項、企業研究、企業ごとのESを管理します。</p>
            </div>
            <a href="{{ route('companies.create') }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-bold text-white shadow-sm">＋ 追加</a>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white px-5 py-5">
            <div class="grid grid-cols-1 items-end gap-5 md:grid-cols-2">
                <div>
                    <label for="company-search" class="mb-2 block text-xs font-bold text-slate-600">企業名で検索</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-brand-light">⌕</span>
                        <input id="company-search" type="search" maxlength="100" placeholder="企業名を入力" class="h-11 w-full rounded-xl border border-slate-300 pl-9 pr-3 text-sm outline-none focus:border-brand">
                    </div>
                </div>
                <div>
                    <label for="company-status-filter" class="mb-2 block text-xs font-bold text-slate-600">選考ステータスで絞り込み</label>
                    <select id="company-status-filter" class="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm outline-none focus:border-brand">
                        <option value="">すべて</option>
                        @foreach ([
                            '検討中', 'エントリー済み', '書類選考中', '一次面接',
                            '二次面接', '最終面接', '内定', 'お見送り', '辞退',
                        ] as $status)
                            <option value="{{ $status }}">{{ $status }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full table-fixed text-left">
                    <thead id="company-sort-headers" class="bg-slate-50">
                        <tr class="h-12 divide-x divide-slate-100 text-xs text-slate-500">
                            <th class="w-[28%] p-0 font-bold" aria-sort="none">
                                <button type="button" data-sort="name" class="flex h-12 w-full items-center gap-1.5 px-5 text-left font-bold transition hover:text-navy">企業名<span data-sort-icon class="text-slate-300" aria-hidden="true">↕</span></button>
                            </th>
                            <th class="w-[24%] px-3 font-bold">業界</th>
                            <th class="w-[24%] p-0 font-bold" aria-sort="none">
                                <button type="button" data-sort="status" class="flex h-12 w-full items-center gap-1.5 px-3 text-left font-bold transition hover:text-navy">選考ステータス<span data-sort-icon class="text-slate-300" aria-hidden="true">↕</span></button>
                            </th>
                            <th class="w-[24%] p-0 font-bold" aria-sort="none">
                                <button type="button" data-sort="deadline" class="flex h-12 w-full items-center gap-1.5 px-3 text-left font-bold transition hover:text-navy">ES締切<span data-sort-icon class="text-slate-300" aria-hidden="true">↕</span></button>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="company-rows" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <p id="company-empty" hidden class="py-10 text-center text-sm text-slate-500"></p>
        </section>
    </div>

    @include('components.modals.company-detail')
@endsection
