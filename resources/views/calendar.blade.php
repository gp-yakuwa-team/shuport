@extends('layouts.app')

@section('title', 'カレンダー')
@section('page', 'calendar')

@section('content')
    <h1>カレンダー</h1>
    {{-- No.8（詳細設計書 第4章）。予定の取得は API-28。処理は resources/js/screens/calendar.js --}}
    <div>
        <button id="btn-prev-month" type="button">前へ</button>
        <span id="calendar-title"></span>
        <button id="btn-next-month" type="button">次へ</button>
        <button id="btn-today" type="button">今日</button>
        <button id="btn-view-month" type="button">月表示</button>
        <button id="btn-view-week" type="button">週表示</button>
        <button id="btn-add-event" type="button">予定を登録</button>
    </div>
    <p id="calendar-notice" hidden></p>
    <div id="calendar-grid"></div>
    <section>
        <h2>この月の予定</h2>
        <ul id="event-list"></ul>
    </section>

    @include('components.modals.event-form')
@endsection
