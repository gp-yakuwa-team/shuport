@extends('layouts.app')

@section('title', 'ES作成・編集')
@section('page', 'entry-sheet')

@section('content')
    <div class="mx-auto max-w-[880px]">
        <h1 class="text-[22px] font-bold text-navy">ES作成・編集</h1>
        {{-- No.7（画面詳細設計書「企業追加・ES作成・帳票」v0.2 第4章）。
             取得 API-24、保存 API-25、AI生成 API-08・API-13、状態 API-11、
             PDF API-26、Excel API-27。処理は resources/js/screens/entry-sheet.js --}}
        <p class="mt-2 text-sm text-slate-500">企業：<span id="es-company" class="font-bold text-slate-700"></span>（<span id="es-industry"></span>）</p>
        {{-- サイドバーの「ES作成」から企業未定で開いたときだけ、企業を選ぶ欄を出す
             （2026-12-01 の決定変更）。企業が決まっている入口では表示しない。 --}}
        <div id="es-company-picker" class="mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-5" hidden>
            <label for="es-company-select" class="mb-2 block text-xs font-bold text-slate-600">企業を選んでください</label>
            <select id="es-company-select" class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                <option value="">選択してください</option>
            </select>
            <p id="es-company-empty" class="mt-2 text-sm text-slate-500" hidden>企業がまだ登録されていません。先に<a href="{{ route('companies.create') }}" class="font-bold text-brand underline">企業追加</a>で登録してください。</p>
        </div>
        <p id="form-message" class="mt-4 rounded-xl border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden></p>
        {{-- 企業未定の入口では、企業を選ぶまで ES名と設問を表示しない（画面詳細「企業の選択」）。
             企業が決まっている入口と編集では、読み込み中も枠を先に表示する --}}
        <div id="es-form" @if (request()->routeIs('entry-sheets.create') && !request()->query('company_id')) hidden @endif>
        <div class="mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-5">
            <label for="es-title" class="mb-2 block text-xs font-bold text-slate-600">ES の名前</label>
            <input id="es-title" type="text" class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
            <p id="es-title-error" class="mt-1.5 text-sm text-red-600" hidden></p>
            <div class="mt-5 flex flex-wrap items-center gap-3">
                <button id="btn-generate" type="button" class="rounded-xl bg-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm disabled:opacity-60">AI生成</button>
                <button id="btn-save" type="button" class="rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white shadow-sm disabled:opacity-60">保存</button>
                <button id="btn-pdf" type="button" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-600 disabled:opacity-60">ES PDF出力</button>
                <button id="btn-excel" type="button" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-600 disabled:opacity-60">履歴書Excel出力</button>
            </div>
        </div>
        <div id="generate-progress" class="mt-4 rounded-xl border border-brand-light bg-brand-bg px-4 py-3" hidden>
            <p id="progress-text" class="text-sm font-bold text-navy">AI生成を受け付けました</p>
            <button id="btn-progress-dismiss" type="button" class="mt-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-600">研究を待たずに進める</button>
        </div>
        <div id="question-list">
            {{-- 読み込み中の仮表示（骨組み）。設問が描かれた時点で JS が置き換える --}}
            <div aria-hidden="true">
                @for ($i = 0; $i < 2; $i++)
                    <div class="mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-5">
                        <div class="skeleton-bar h-6 w-24 !rounded-full"></div>
                        <div class="skeleton-bar mt-4 h-10 w-full"></div>
                        <div class="skeleton-bar mt-3 h-24 w-full"></div>
                    </div>
                @endfor
            </div>
        </div>
        <div>
            <button id="btn-add-question" type="button" class="mt-5 w-full rounded-2xl border-2 border-dashed border-slate-300 py-4 text-sm font-bold text-slate-500 transition hover:border-brand hover:text-brand disabled:opacity-40">設問を追加</button>
        </div>
        </div>
    </div>

    {{-- 最初のデータ取得を、画面の JS が読み込まれる前から始める（往復の重なり待ちを無くす）。
         失敗した場合は画面側が通常どおり取り直す。利用者データは埋め込まない（決定13） --}}
    <script>
        (function () {
            try {
                var token = null;
                for (var i = 0; i < localStorage.length; i++) {
                    var key = localStorage.key(i);
                    if (key && /^sb-.*-auth-token$/.test(key)) {
                        var session = JSON.parse(localStorage.getItem(key) || 'null');
                        if (session && session.access_token) {
                            token = session.access_token;
                            break;
                        }
                    }
                }
                if (!token) return;
                var headers = { Accept: 'application/json', Authorization: 'Bearer ' + token };
                var start = function (url) {
                    return fetch(url, { headers: headers })
                        .then(function (res) {
                            if (!res.ok) return { ok: false };
                            return res.json().then(function (json) {
                                return { ok: true, data: (json && json.data) || json };
                            });
                        })
                        .catch(function () {
                            return { ok: false };
                        });
                };
                var prefetch = {};
                var parts = location.pathname.split('/').filter(Boolean);
                var id = parts[parts.length - 1];
                if (id && id !== 'new') {
                    var esUrl = '/api/v1/entry-sheets/' + id;
                    prefetch[esUrl] = start(esUrl);
                } else {
                    prefetch['/api/v1/profile'] = start('/api/v1/profile');
                    var companyId = new URLSearchParams(location.search).get('company_id');
                    var companyUrl = companyId ? '/api/v1/companies/' + companyId : '/api/v1/companies';
                    prefetch[companyUrl] = start(companyUrl);
                }
                window.__esPrefetch = prefetch;
            } catch (e) {
                // 先行取得できない環境では、画面側の通常取得に任せる
            }
        })();
    </script>
@endsection
