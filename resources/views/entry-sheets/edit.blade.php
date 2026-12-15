@extends('layouts.app')

{{-- 見出しは、保存済みの ES（企業詳細モーダルの「編集する」から開く）だけ「ES編集」、
     ほかの入口は「ES作成」（2026-12-04 の指示。文書の改訂待ち） --}}
@php
    $heading = request()->routeIs('entry-sheets.edit') ? 'ES編集' : 'ES作成';
@endphp

@section('title', $heading)
@section('page', 'entry-sheet')

@section('content')
    @php
        $badge = 'rounded bg-brand-bg px-1.5 py-0.5 text-[11px] font-bold text-brand';
    @endphp
    {{-- No.7（画面詳細設計書「企業追加・ES作成・帳票」v0.4 第4章）。
         企業の一覧 API-18、取得 API-24、保存 API-25、AI生成 API-08・API-13、状態 API-11、
         PDF API-26、Excel API-27。処理は resources/js/screens/entry-sheet.js。
         企業を保存の前まで選び直せること、最大文字数の選び方、ドラッグでの並べ替え、
         画面の下に固定したボタン、企業が未定でも ES名と設問を最初から出すことは、
         2026-12-03 の指示で画像に合わせた（文書の改訂待ち） --}}
    <div class="mx-auto max-w-[960px] pb-28">
        <a href="{{ route('companies.index') }}" class="inline-flex items-center gap-1 text-sm text-slate-500 transition hover:text-navy">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
            戻る
        </a>
        <h1 class="mt-2 text-[22px] font-bold text-navy">{{ $heading }}</h1>

        <div class="mt-6 grid gap-5 rounded-2xl border border-slate-200 bg-white px-5 py-4 md:grid-cols-[280px_1fr]">
            <div>
                <label for="es-company-input" class="flex items-center gap-2 text-sm font-bold text-navy">対象企業 <span class="{{ $badge }}">必須</span></label>
                {{-- 自分が登録した企業から選ぶ（API-18）。保存した ES では変えられない。
                     企業が未定（共通ナビの「ES作成」）でも、ES名と設問は最初から出す --}}
                <div id="es-company-field">
                    <div class="relative mt-2">
                        <input id="es-company-input" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="es-company-list" autocomplete="off" disabled
                            class="h-11 w-full rounded-lg border border-slate-300 bg-white px-3.5 text-sm text-slate-800 outline-none transition focus:border-brand focus:ring-2 focus:ring-brand/20 read-only:bg-slate-50 disabled:bg-slate-50">
                        <ul id="es-company-list" role="listbox" aria-label="企業の候補" class="absolute inset-x-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg" hidden></ul>
                    </div>
                    <p id="es-industry-line" class="mt-2 text-xs text-slate-500" hidden>業界：<span id="es-industry"></span></p>
                    <p class="mt-1.5 text-xs text-slate-500">保存した後は、企業を変更できません。</p>
                </div>
                <p id="es-company-empty" class="mt-2 text-sm text-slate-500" hidden>企業がまだ登録されていません。先に<a href="{{ route('companies.create') }}" class="font-bold text-brand underline">企業追加</a>で登録してください。</p>
            </div>
            <div id="es-title-field">
                <label for="es-title" class="flex items-center gap-2 text-sm font-bold text-navy">ES名 <span class="{{ $badge }}">必須</span></label>
                <input id="es-title" type="text" placeholder="例：本選考、夏のインターンシップ"
                    class="mt-2 h-11 w-full rounded-lg border border-slate-300 bg-white px-3.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand/20">
                <p id="es-title-error" class="mt-1.5 text-sm text-red-600" hidden></p>
            </div>
        </div>

        <p id="form-message" class="mt-4 rounded-xl border border-blue-200 bg-brand-bg px-4 py-3 text-sm text-navy" hidden></p>

        <div id="es-form">
            {{-- 生成中はプログレスバーと回る印を出す（企業詳細モーダルと同じ形。2026-12-11 の指示）。
                 「待たずに進める」を押すと待ち表示と設問のぼかしが外れ、生成は裏で続く --}}
            <div id="generate-progress" class="mt-4 rounded-xl border border-brand-light bg-brand-bg px-4 py-3" hidden>
                <div class="flex items-center gap-3">
                    <span class="h-5 w-5 shrink-0 animate-spin rounded-full border-2 border-slate-300 border-t-brand" aria-hidden="true"></span>
                    <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-slate-200">
                        <div id="generate-progress-bar" class="h-full rounded-full bg-brand transition-[width] duration-500" style="width: 0%"></div>
                    </div>
                    <span id="generate-progress-pct" class="w-10 shrink-0 text-right text-sm font-bold text-navy">0%</span>
                </div>
                <p id="progress-text" class="mt-2 text-sm font-bold text-navy">AI生成を受け付けました</p>
                <button id="btn-progress-dismiss" type="button" class="mt-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-600">待たずに進める</button>
            </div>

            <hr class="mt-6 border-slate-200">
            <h2 class="mt-6 text-base font-bold text-navy">設問</h2>

            <div id="question-list" class="mt-4 space-y-4">
                {{-- 読み込み中の仮表示（骨組み）。設問が描かれた時点で JS が置き換える --}}
                @for ($i = 0; $i < 2; $i++)
                    <div class="rounded-2xl border border-slate-200 bg-white px-5 py-4" aria-hidden="true">
                        <div class="skeleton-bar h-4 w-20"></div>
                        <div class="skeleton-bar mt-4 h-11 w-full"></div>
                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                            <div class="skeleton-bar h-36"></div>
                            <div class="skeleton-bar h-36"></div>
                        </div>
                    </div>
                @endfor
            </div>

            <div class="mt-6 flex justify-center">
                <button id="btn-add-question" type="button" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold text-navy transition hover:bg-white disabled:opacity-40">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full border border-dashed border-brand text-brand" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"></path></svg>
                    </span>
                    設問を追加
                </button>
            </div>

            {{-- 操作のボタンは、画面の下に固定する（左端はサイドバーの幅にそろえる） --}}
            <div id="es-actions" class="fixed right-0 bottom-0 left-(--sidebar-width) z-10 border-t border-slate-200 bg-white px-7 transition-[left] duration-200">
                <div class="mx-auto flex max-w-[960px] items-center gap-3 py-3">
                    <button id="btn-generate" type="button" class="rounded-lg bg-brand px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-blue-600 disabled:opacity-60">AI生成</button>
                    <div class="ml-auto flex items-center gap-3">
                        <button id="btn-pdf" type="button" class="rounded-lg bg-slate-500 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-slate-600 disabled:opacity-60">ES PDF出力</button>
                        <button id="btn-excel" type="button" class="rounded-lg bg-slate-500 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-slate-600 disabled:opacity-60">履歴書Excel出力</button>
                        <button id="btn-save" type="button" class="rounded-lg bg-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-blue-900 disabled:opacity-60">保存</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 最初のデータ取得を、画面の JS が読み込まれる前から始める（往復の重なり待ちを無くす）。
         失敗した場合は画面側が通常どおり取り直す。利用者データは埋め込まない（決定13） --}}
    <script nonce="{{ Vite::cspNonce() }}">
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
                    // 新しい ES は、保存するまで企業を選び直せるため、入口にかかわらず企業の一覧を取る
                    prefetch['/api/v1/profile'] = start('/api/v1/profile');
                    prefetch['/api/v1/companies'] = start('/api/v1/companies');
                }
                window.__esPrefetch = prefetch;
            } catch (e) {
                // 先行取得できない環境では、画面側の通常取得に任せる
            }
        })();
    </script>
@endsection
