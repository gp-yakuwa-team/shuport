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
            <div class="grid grid-cols-[minmax(240px,1fr)_minmax(220px,0.9fr)_auto] items-end gap-5">
                <div>
                    <label for="company-search" class="mb-2 block text-xs font-bold text-slate-600">企業名で検索</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-brand-light">⌕</span>
                        <input id="company-search" type="search" placeholder="企業名を入力" class="h-11 w-full rounded-xl border border-slate-300 pl-9 pr-3 text-sm outline-none focus:border-brand">
                    </div>
                </div>
                <div>
                    <label for="industry-filter" class="mb-2 block text-xs font-bold text-slate-600">業界で絞り込み</label>
                    <select id="industry-filter" class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                        <option value="">すべての業界</option>
                        <option value="メーカー（機械・電機・自動車）">メーカー（機械・電機・自動車）</option>
                        <option value="メーカー（素材・化学）">メーカー（素材・化学）</option>
                        <option value="メーカー（食品・日用品・医薬品）">メーカー（食品・日用品・医薬品）</option>
                        <option value="商社">商社</option>
                        <option value="小売・流通">小売・流通</option>
                        <option value="金融（銀行・証券・保険）">金融（銀行・証券・保険）</option>
                        <option value="IT・ソフトウェア・通信">IT・ソフトウェア・通信</option>
                        <option value="広告・出版・マスコミ">広告・出版・マスコミ</option>
                        <option value="コンサルティング">コンサルティング</option>
                        <option value="建設・不動産">建設・不動産</option>
                        <option value="運輸・物流">運輸・物流</option>
                        <option value="電力・ガス・エネルギー">電力・ガス・エネルギー</option>
                        <option value="人材・教育">人材・教育</option>
                        <option value="医療・福祉">医療・福祉</option>
                        <option value="ホテル・旅行・外食・レジャー">ホテル・旅行・外食・レジャー</option>
                        <option value="官公庁・団体">官公庁・団体</option>
                        <option value="その他">その他</option>
                    </select>
                </div>
                <button id="filter-sort-button" type="button" class="h-11 rounded-xl border border-slate-300 bg-white px-4 text-sm text-slate-700">⚙ 絞り込み・並び替え</button>
            </div>

            <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full table-fixed text-left">
                    <thead class="bg-slate-50">
                        <tr class="h-12 text-xs text-slate-500">
                            <th class="w-[22%] px-5 font-bold">企業名</th>
                            <th class="w-[20%] px-3 font-bold">業界</th>
                            <th class="w-[16%] px-3 font-bold">選考ステータス</th>
                            <th class="w-[14%] px-3 font-bold">研究の状態</th>
                            <th class="w-[14%] px-3 font-bold">ES締切</th>
                            <th class="w-[14%] px-3 font-bold">ESの有無</th>
                        </tr>
                    </thead>
                    <tbody id="company-rows" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <p id="company-empty" hidden class="py-10 text-center text-sm text-slate-500">該当する企業はありません。</p>
        </section>
    </div>

    <div id="filter-sort-modal" hidden class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 px-4">
        <div class="w-full max-w-[560px] rounded-2xl bg-white p-7 shadow-2xl">
            <div class="mb-5 flex items-center justify-between">
                <h2 class="text-xl font-bold text-navy">絞り込み・並び替え</h2>
                <button type="button" data-filter-close class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-700 text-xl">×</button>
            </div>
            <fieldset class="rounded-lg border border-slate-300 p-4">
                <legend class="px-2 text-sm font-bold">選考ステータス（複数選択可）</legend>
                <div id="status-checkboxes" class="grid grid-cols-2 gap-x-6 gap-y-3"></div>
            </fieldset>
            <div class="mt-5">
                <label for="sort-order" class="mb-2 block text-sm font-bold">並び替え</label>
                <select id="sort-order" class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm">
                    <option value="updated-desc">最終更新日：降順</option>
                    <option value="updated-asc">最終更新日：昇順</option>
                    <option value="name-asc">企業名：昇順</option>
                </select>
            </div>
            <div class="mt-7 flex items-center justify-between">
                <button id="filter-reset" type="button" class="rounded-xl border border-slate-800 px-5 py-3 text-sm font-bold">条件をリセット</button>
                <div class="flex gap-3">
                    <button type="button" data-filter-close class="rounded-xl border border-slate-300 px-5 py-3 text-sm">キャンセル</button>
                    <button id="filter-apply" type="button" class="rounded-xl bg-brand px-7 py-3 text-sm font-bold text-white">適用</button>
                </div>
            </div>
        </div>
    </div>

    @include('components.modals.company-detail')
@endsection
