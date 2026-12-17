{{-- M2 予定の登録・編集モーダル（詳細設計書 第4章）。
     登録 API-29、変更 API-30、削除 API-31。処理は resources/js/screens/modals/event-form.js --}}
<div id="modal-event-form" class="fixed inset-0 z-30 overflow-y-auto bg-slate-900/50 p-4" hidden>
    <div class="relative mx-auto mt-10 w-full max-w-[560px] rounded-2xl bg-white px-6 py-6 shadow-xl">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-navy">予定</h2>
            <button type="button" data-close class="rounded-lg px-2 py-1 text-sm text-slate-500 hover:text-navy">閉じる</button>
        </div>
        <p id="event-form-error" class="mt-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" hidden></p>
        <form id="event-form" class="mt-4">
            <div>
                <label for="event-title" class="mb-2 block text-xs font-bold text-slate-600">
                    タイトル <span class="text-red-600" aria-hidden="true">*</span> <span class="font-normal text-slate-500">（必須）</span>
                </label>
                <input id="event-title" name="title" type="text" maxlength="50" required class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
            </div>
            <div class="mt-4">
                <label for="event-type" class="mb-2 block text-xs font-bold text-slate-600">
                    種別 <span class="text-red-600" aria-hidden="true">*</span> <span class="font-normal text-slate-500">（必須）</span>
                </label>
                <div class="relative">
                    <select id="event-type" name="event_type" required class="h-11 w-full appearance-none rounded-xl border border-slate-300 px-3 pr-12 text-sm outline-none focus:border-brand"></select>
                    <svg class="pointer-events-none absolute right-5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.09 1.032l-4.25 4.51a.75.75 0 0 1-1.09 0l-4.25-4.51a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"></path>
                    </svg>
                </div>
            </div>
            <div class="mt-4">
                <label for="event-company" class="mb-2 block text-xs font-bold text-slate-600">
                    企業
                    <span id="event-company-required" class="font-normal text-slate-500"><span class="text-red-600" aria-hidden="true">*</span>（必須）</span>
                    <span id="event-company-optional" class="font-normal text-slate-500" hidden>（任意）</span>
                </label>
                <div class="relative">
                    <input id="event-company" name="company" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="event-company-list" autocomplete="off" class="h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-800 outline-none focus:border-brand">
                    <ul id="event-company-list" role="listbox" aria-label="企業の候補" class="absolute inset-x-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 text-slate-800 shadow-lg" hidden></ul>
                </div>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <div>
                    <label for="event-starts-at" class="mb-2 block text-xs font-bold text-slate-600">開始</label>
                    <input id="event-starts-at" name="starts_at" type="datetime-local" required class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                </div>
                <div>
                    <label for="event-ends-at" class="mb-2 block text-xs font-bold text-slate-600">終了</label>
                    <input id="event-ends-at" name="ends_at" type="datetime-local" class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
                </div>
            </div>
            <div class="mt-4">
                <label for="event-meeting-url" class="mb-2 block text-xs font-bold text-slate-600">面接のURL（任意）</label>
                <input id="event-meeting-url" name="meeting_url" type="url" class="h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-brand">
            </div>
            <div class="mt-4">
                <label for="event-memo" class="mb-2 block text-xs font-bold text-slate-600">メモ（任意）</label>
                <textarea id="event-memo" name="memo" rows="3" maxlength="1000" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-brand"></textarea>
            </div>
            <div class="mt-6 flex items-center gap-3">
                <button type="submit" class="rounded-xl bg-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm disabled:opacity-60">保存する</button>
                <button id="event-delete" type="button" class="rounded-xl border border-red-200 bg-white px-4 py-2.5 text-sm font-bold text-red-600" hidden>削除する</button>
            </div>
        </form>
    </div>
</div>
