@extends('layouts.app')

@section('title', 'タスク')
@section('page', 'tasks')

@section('content')
    <div class="mx-auto max-w-[880px]">
        <div class="flex items-center gap-3">
            <h1 class="text-[22px] font-bold text-navy">タスク</h1>
            {{-- No.9（詳細設計書 第4章）。一覧は API-32。処理は resources/js/screens/tasks.js --}}
            <span class="ml-auto flex rounded-xl border border-slate-300 bg-white p-1">
                <button type="button" data-filter="all">すべて</button>
                <button type="button" data-filter="open">未完了</button>
                <button type="button" data-filter="done">完了済み</button>
            </span>
            <button id="btn-add-task" type="button" class="rounded-xl bg-brand px-4 py-2.5 text-sm font-bold text-white shadow-sm">タスクを追加</button>
        </div>
        <div class="mt-5 rounded-2xl border border-slate-200 bg-white px-5 py-2">
            <ul id="task-list" class="divide-y divide-slate-100"></ul>
        </div>
    </div>

    @include('components.modals.task-form')
@endsection
