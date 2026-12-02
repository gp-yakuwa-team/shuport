@extends('layouts.app')

@section('title', '企業一覧')
@section('page', 'companies')

@section('content')
    <div class="mx-auto max-w-280">
        <div class="mb-5 flex items-center justify-between">
            <div>
                <h1 class="text-[22px] font-bold text-navy">企業一覧・選考状況管理</h1>
                <p class="mt-1 text-sm text-slate-500">選考ステータス、企業情報、募集要項、企業研究、企業ごとのESを管理します。</p>
            </div>
            <a href="{{ route('companies.create') }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-bold text-white shadow-sm">＋ 新規企業追加</a>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white px-5 py-5">
            <div class="grid grid-cols-1 items-end gap-5 md:grid-cols-[minmax(0,1fr)_auto]">
                <div>
                    <label for="company-search" class="mb-2 block text-xs font-bold text-slate-600">企業名で検索</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-brand-light">⌕</span>
                        <input id="company-search" type="search" maxlength="100" placeholder="企業名を入力" class="h-11 w-full rounded-xl border border-slate-300 pl-9 pr-3 text-sm outline-none focus:border-brand">
                    </div>
                </div>
                <button id="company-filter-open" type="button" class="h-11 rounded-xl border border-slate-300 bg-white px-4 text-sm font-bold text-slate-700 hover:border-brand hover:text-brand">
                    絞り込み・並び替え
                </button>
            </div>

            <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full table-fixed text-left">
                    <thead class="bg-slate-50">
                        <tr class="h-12 text-xs text-slate-500">
                            <th class="w-[28%] px-5 font-bold">企業名</th>
                            <th class="w-[24%] px-3 font-bold">業界</th>
                            <th class="w-[24%] px-3 font-bold">選考ステータス</th>
                            <th class="w-[24%] px-3 font-bold">ES締切</th>
                        </tr>
                    </thead>
                    <tbody id="company-rows" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <p id="company-empty" hidden class="py-10 text-center text-sm text-slate-500"></p>
        </section>
    </div>

    <div id="company-filter-modal" hidden class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/40 p-4">
        <section class="w-full max-w-190 rounded-lg border border-slate-300 bg-white p-6 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="company-filter-title">
            <div class="flex items-center justify-between">
                <h2 id="company-filter-title" class="text-lg font-bold text-slate-800">絞り込み・並び替え</h2>
                <button id="company-filter-close" type="button" class="h-9 w-9 rounded-lg border border-slate-300 text-xl leading-none text-slate-600" aria-label="閉じる">×</button>
            </div>

            <fieldset class="mt-5 border border-slate-300 p-4">
                <legend class="px-2 text-sm font-bold text-slate-700">選考ステータス（複数選択可）</legend>
                <div class="grid grid-cols-2 gap-x-5 gap-y-3 md:grid-cols-4">
                    <label class="flex items-center gap-2 text-sm text-slate-700"><input id="company-status-all" type="checkbox" checked>すべて</label>
                    @foreach ([
                        '検討中', 'エントリー済み', '書類選考中', '一次面接',
                        '二次面接', '最終面接', '内定', 'お見送り', '辞退',
                    ] as $status)
                        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="company-status" value="{{ $status }}" checked>{{ $status }}</label>
                    @endforeach
                </div>
            </fieldset>

            <div class="mt-5">
                <label for="company-sort" class="mb-2 block text-sm font-bold text-slate-700">並び替え</label>
                <select id="company-sort" class="h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                    <option value="updated-desc">最終更新日：降順</option>
                    <option value="updated-asc">最終更新日：昇順</option>
                    <option value="name-asc">企業名：昇順</option>
                    <option value="name-desc">企業名：降順</option>
                    <option value="created-desc">登録日：降順</option>
                    <option value="created-asc">登録日：昇順</option>
                    <option value="status-asc">選考状況：昇順</option>
                    <option value="status-desc">選考状況：降順</option>
                </select>
            </div>

            <div class="mt-6 flex items-center justify-between">
                <button id="company-filter-reset" type="button" class="h-10 rounded-lg border border-slate-800 px-4 text-sm font-bold text-slate-800">条件をリセット</button>
                <div class="flex gap-3">
                    <button id="company-filter-cancel" type="button" class="h-10 rounded-lg border border-slate-300 px-4 text-sm font-bold text-slate-700">キャンセル</button>
                    <button id="company-filter-apply" type="button" class="h-10 rounded-lg bg-brand px-5 text-sm font-bold text-white">適用</button>
                </div>
            </div>
        </section>
    </div>

    @include('components.modals.company-detail')
@endsection
