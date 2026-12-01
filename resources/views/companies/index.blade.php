@extends('layouts.app')

@section('title', '企業一覧')
@section('page', 'companies')

@section('content')
    <div class="mx-auto max-w-[1120px]">
        <div class="mb-5 flex items-center justify-between">
            <div>
                <h1 class="text-[22px] font-bold text-navy">企業一覧・選考状況管理</h1>
                <p class="mt-1 text-sm text-slate-500">選考ステータス、企業情報、募集要項、企業研究、企業ごとのESを管理します。</p>
            </div>
            <a href="{{ route('companies.create') }}" class="rounded-xl bg-brand px-5 py-3 text-sm font-bold text-white shadow-sm">＋ 新規企業追加</a>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white px-5 py-5">
            <div class="grid grid-cols-2 items-end gap-5">
                <div>
                    <label for="company-search" class="mb-2 block text-xs font-bold text-slate-600">企業名で検索</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-brand-light">⌕</span>
                        <input id="company-search" type="search" maxlength="100" placeholder="企業名を入力" class="h-11 w-full rounded-xl border border-slate-300 pl-9 pr-3 text-sm outline-none focus:border-brand">
                    </div>
                </div>
                <div>
                    <label for="status-filter" class="mb-2 block text-xs font-bold text-slate-600">選考ステータスで絞り込み</label>
                    <select id="status-filter" class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                        <option value="">すべて</option>
                        <option value="検討中">検討中</option>
                        <option value="エントリー済み">エントリー済み</option>
                        <option value="書類選考中">書類選考中</option>
                        <option value="一次面接">一次面接</option>
                        <option value="二次面接">二次面接</option>
                        <option value="最終面接">最終面接</option>
                        <option value="内定">内定</option>
                        <option value="お見送り">お見送り</option>
                        <option value="辞退">辞退</option>
                    </select>
                </div>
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

    @include('components.modals.company-detail')
@endsection
