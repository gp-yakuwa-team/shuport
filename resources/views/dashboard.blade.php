@extends('layouts.app')

@section('title', 'ダッシュボード')
@section('page', 'dashboard')

@section('content')
    <div class="dashboard-header">
        <div>
            <p class="dashboard-eyebrow">就職活動</p>
            <h1>ダッシュボード</h1>
        </div>
        <a href="/calendar" class="dashboard-action">カレンダー</a>
    </div>

    {{-- No.3（詳細設計書 第4章）。データは API-14 で取得し、
         resources/js/screens/dashboard.js が各カードへ描く（決定13） --}}
    <div id="load-error" class="dashboard-alert dashboard-alert-error" role="alert" hidden>
        <span>読み込みに失敗しました。</span>
        <button id="dashboard-retry" type="button" class="dashboard-alert-action">再読み込み</button>
    </div>
    <div id="line-suspension-banner" class="dashboard-alert" role="status" hidden>
        今月のLINE通知は上限に達したため停止しています。
    </div>

    <div id="dashboard-content" class="dashboard-layout" aria-busy="true">
        <section id="status-counts" class="dashboard-card dashboard-card-status">
            <div class="dashboard-card-header">
                <h2>選考ステータス</h2>
            </div>
            <div class="status-grid status-grid-loading" aria-label="読み込み中">
                @for ($i = 0; $i < 9; $i++)
                    <div class="status-tile status-tile-loading"><span></span><strong></strong></div>
                @endfor
            </div>
        </section>

        <section id="upcoming-events" class="dashboard-card">
            <div class="dashboard-card-header">
                <h2>直近7日間の予定</h2>
                <a href="/calendar">カレンダー</a>
            </div>
        </section>

        <section id="near-deadlines" class="dashboard-card">
            <div class="dashboard-card-header">
                <h2>締切が近いもの</h2>
                <a href="/tasks">タスク一覧</a>
            </div>
        </section>

        <section id="open-tasks" class="dashboard-card">
            <div class="dashboard-card-header">
                <h2>未完了タスク</h2>
                <a href="/tasks">タスク一覧</a>
            </div>
        </section>
    </div>
@endsection
