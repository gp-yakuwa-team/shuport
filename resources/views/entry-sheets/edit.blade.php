@extends('layouts.app')

@section('title', 'ES作成・編集')
@section('page', 'entry-sheet')

@section('content')
    <h1>ES作成・編集</h1>
    {{-- No.7（画面詳細設計書「企業追加・ES作成・帳票」v0.2 第4章）。
         取得 API-24、保存 API-25、AI生成 API-08・API-13、状態 API-11、
         PDF API-26、Excel API-27。処理は resources/js/screens/entry-sheet.js --}}
    <p>企業：<span id="es-company"></span>（<span id="es-industry"></span>）</p>
    <div>
        <label for="es-title">ES の名前</label>
        <input id="es-title" type="text">
        <p id="es-title-error" hidden></p>
    </div>
    <div>
        <button id="btn-generate" type="button">AI生成</button>
        <button id="btn-save" type="button">保存</button>
        <button id="btn-pdf" type="button">ES PDF出力</button>
        <button id="btn-excel" type="button">履歴書Excel出力</button>
    </div>
    <p id="form-message" hidden></p>
    <div id="generate-progress" hidden>
        <p id="progress-text">AI生成を受け付けました</p>
        <button id="btn-progress-dismiss" type="button">研究を待たずに進める</button>
    </div>
    <div id="question-list"></div>
    <div>
        <button id="btn-add-question" type="button">設問を追加</button>
    </div>
@endsection
