{{-- M3 タスクの登録・編集モーダル（詳細設計書 第4章）。
     登録 API-33、変更 API-34、企業の候補 API-18。処理は resources/js/screens/modals/task-form.js。
     タスクの削除は「作らない」決定のため、削除ボタンは置かない（API-42）。
     「よくあるタスク」、期限の横の残り日数と過ぎた日の注意、企業名の一部を入力して選ぶ形、
     × か外側を押して閉じることは、2026-12-10 の指示による（文書の改訂待ち） --}}
@php
    $required = 'rounded-full bg-brand-bg px-2 text-xs font-bold leading-[21px] text-navy';
    $optional = 'rounded-full bg-slate-100 px-2 text-xs font-normal leading-[21px] text-slate-600';
    $input = 'h-10 rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-500 focus:border-brand focus:ring-2 focus:ring-brand/20 aria-[invalid=true]:border-red-700';
    $alert = '<svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 8v4M12 16h.01"></path></svg>';
@endphp
<div id="modal-task-form" role="dialog" aria-modal="true" aria-labelledby="task-form-heading" class="fixed inset-0 z-30 overflow-y-auto bg-slate-900/50 p-4" hidden>
    <div class="mx-auto mb-10 mt-10 w-full max-w-[560px] rounded-xl bg-white p-6 shadow-xl">
        <div class="-my-1.5 flex items-center justify-between gap-3">
            {{-- 編集のときは「タスクを編集」にする（画面の処理で切り替える） --}}
            <h2 id="task-form-heading" class="text-xl font-bold text-slate-900">タスクを追加</h2>
            <button type="button" data-close title="閉じる" aria-label="閉じる" class="-mr-1.5 flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-lg text-slate-700 outline-none transition hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-brand">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
            </button>
        </div>
        {{-- 項目に結びつかないエラー（通信の失敗など） --}}
        <p id="task-form-error" role="alert" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden></p>
        {{-- 入力のチェックは画面の処理で行い、項目の直下にエラーを出す（novalidate） --}}
        <form id="task-form" class="mt-7" novalidate>
            <div>
                <label for="task-title" class="flex items-center gap-2 text-sm font-bold text-slate-900">タイトル<span class="{{ $required }}">必須</span></label>
                <input id="task-title" name="title" type="text" maxlength="50" required autocomplete="off" aria-describedby="task-title-error" class="{{ $input }} mt-2 w-full">
                <p id="task-title-error" class="mt-2 flex items-center gap-1.5 text-sm leading-[22px] text-red-700" hidden>{!! $alert !!}<span></span></p>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span id="task-title-chips" class="text-xs text-slate-600">よくあるタスク</span>
                    @foreach (['ES提出', 'Webテスト受検', '面接準備'] as $chip)
                        <button type="button" data-title-chip="{{ $chip }}" aria-pressed="false" aria-describedby="task-title-chips" class="h-9 cursor-pointer rounded-lg border border-slate-300 bg-white px-2.5 text-sm text-slate-700 outline-none transition hover:border-navy focus-visible:ring-2 focus-visible:ring-brand aria-pressed:border-navy aria-pressed:bg-brand-bg aria-pressed:text-navy">{{ $chip }}</button>
                    @endforeach
                </div>
            </div>
            <div class="mt-5">
                <label for="task-due-date" class="flex items-center gap-2 text-sm font-bold text-slate-900">期限<span class="{{ $required }}">必須</span></label>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <input id="task-due-date" name="due_date" type="date" required aria-describedby="task-due-date-error task-due-note task-due-past" class="{{ $input }} w-[172px]">
                    <p id="task-due-note" class="flex items-center gap-3 text-sm text-slate-900" hidden><span data-date></span><span data-remaining></span></p>
                </div>
                <p id="task-due-date-error" class="mt-2 flex items-center gap-1.5 text-sm leading-[22px] text-red-700" hidden>{!! $alert !!}<span></span></p>
                {{-- 過ぎた日でも保存はできる（注意だけ） --}}
                <p id="task-due-past" class="mt-2 flex items-center gap-2 rounded-lg bg-amber-100 px-3 py-2 text-sm leading-[23px] text-amber-800" hidden>{!! $alert !!}<span></span></p>
            </div>
            <div class="mt-5">
                <label for="task-company" class="flex items-center gap-2 text-sm font-bold text-slate-900">企業<span class="{{ $optional }}">任意</span></label>
                <div class="relative mt-2">
                    <input id="task-company" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="task-company-list" aria-describedby="task-company-error" autocomplete="off" placeholder="企業名の一部を入力して選ぶ" class="{{ $input }} w-full pr-11">
                    <button id="task-company-clear" type="button" title="企業の入力を消す" aria-label="企業の入力を消す" class="absolute inset-y-0 right-1.5 my-auto flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-slate-600 outline-none transition hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-brand" hidden>
                        <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
                    </button>
                    {{-- 高さは4件半。5件目を半分見せて、スクロールできることを分かるようにする --}}
                    <ul id="task-company-list" role="listbox" aria-label="企業の候補" class="absolute inset-x-0 top-full z-10 mt-1 max-h-[186px] overflow-y-auto overscroll-contain rounded-lg border border-slate-200 bg-white py-1 shadow-lg" hidden></ul>
                </div>
                <p id="task-company-error" class="mt-2 flex items-center gap-1.5 text-sm leading-[22px] text-red-700" hidden>{!! $alert !!}<span></span></p>
            </div>
            <div class="mt-6 flex justify-end">
                <button type="submit" class="h-10 cursor-pointer rounded-lg bg-navy px-6 text-sm font-bold text-white outline-none transition hover:bg-brand focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60">保存</button>
            </div>
        </form>
    </div>
</div>
