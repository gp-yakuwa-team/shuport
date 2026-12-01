@extends('layouts.app')

@section('title', '企業を追加')
@section('page', 'company-create')

@section('content')
    <h1>企業を追加</h1>
    {{-- No.6（画面詳細設計書「企業追加・ES作成・帳票」v0.2 第3章）。
         業界の候補は API-17、登録は API-07。登録すると企業研究が始まる。
         処理は resources/js/screens/company-create.js --}}
    <p id="privacy-notice">個人名・連絡先は入力しないでください</p>
    <form id="company-form">
        <div>
            <label for="company-name">企業名</label>
            <input id="company-name" name="company_name" type="text" required>
            <p id="company-name-error" hidden></p>
        </div>
        <div>
            <label for="industry">業界</label>
            <select id="industry" name="industry" required></select>
            <span id="industry-loading" hidden>業界の候補を確認しています</span>
            <p id="industry-error" hidden></p>
        </div>
        <div>
            <label for="job-info-text">募集要項・企業情報の貼り付け（任意）</label>
            <textarea id="job-info-text" name="job_info_text" rows="8"></textarea>
            <p><span id="job-info-count">0</span> / 5,000字</p>
            <p id="job-info-error" hidden></p>
        </div>
        <p id="form-message" hidden></p>
        <button type="submit" name="action" value="register">登録</button>
        <button type="submit" name="action" value="register-and-es">登録してESを作成</button>
        <a href="{{ route('companies.index') }}">キャンセル</a>
    </form>
@endsection
