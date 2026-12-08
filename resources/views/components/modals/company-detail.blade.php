{{-- M1 企業詳細モーダル（基本設計書 v16 4.4・画面詳細設計書（マイページ・企業管理・スケジュール）v0.4 第5章）。
     見た目の組み方は画面レイアウト v18 の図に寄せ、中身と動きは文書どおり。
     取得は API-19、ログイン情報は API-21・22・23、企業研究は API-09、トピックス再取得は API-10、
     企業の削除は API-41（決定13・決定14）。処理は resources/js/screens/modals/company-detail.js
     ※ 選考ステータスの変更欄（v0.4 5.2）はレイアウト図に無く大きく異なるため保留中。
        ステータスは表示のみとし、変更は No.5 企業一覧で行う（食い違い一覧に記録）。 --}}
<div id="modal-company-detail" hidden class="fixed inset-0 z-50 overflow-y-auto bg-slate-700/70 p-4">
    <div class="mx-auto my-8 max-w-4xl rounded-2xl bg-white p-6 shadow-xl">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold"><span id="m1-company-name"></span>
                    <span id="m1-industry" class="ml-2 text-sm font-normal text-slate-500"></span>
                </h2>
                <p class="mt-1 text-sm text-slate-600">選考ステータス：<span id="m1-status-text"></span></p>
            </div>
            <div class="flex shrink-0 gap-2">
                <button id="m1-btn-edit-es" type="button" class="rounded-lg bg-navy px-4 py-2 text-white">ES編集</button>
                <button type="button" data-close class="rounded-lg border border-slate-300 px-4 py-2">閉じる</button>
            </div>
        </div>

        <p id="m1-error" hidden class="mt-4 rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-red-700"></p>
        <p id="m1-loading" hidden class="mt-4 text-sm text-slate-500">読み込み中…</p>

        {{-- タブは見出し型（2026-12-07 の指示）。選んだタブだけ枠で囲んで白地にし、下の本文とつなげる。
             ほかのタブは灰色の地。切り替えは company-detail.js の switchTab --}}
        <div class="mt-4 flex items-end gap-1 border-b border-slate-200">
            <button type="button" data-tab="research" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-slate-100 px-4 py-2 text-sm text-slate-500 transition hover:bg-slate-200 hover:text-navy">①企業研究結果</button>
            <button type="button" data-tab="login" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-slate-100 px-4 py-2 text-sm text-slate-500 transition hover:bg-slate-200 hover:text-navy">②採用サイトログイン情報</button>
            <button type="button" data-tab="es" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-slate-100 px-4 py-2 text-sm text-slate-500 transition hover:bg-slate-200 hover:text-navy">③ES閲覧専用</button>
            <button type="button" data-tab="job" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-slate-100 px-4 py-2 text-sm text-slate-500 transition hover:bg-slate-200 hover:text-navy">④募集要項</button>
        </div>

        <section id="m1-tab-research" class="mt-4">
            <div id="m1-research-progress" hidden>
                <ol class="flex gap-2 text-sm">
                    <li data-step="1" class="rounded-full border border-slate-300 px-3 py-1">1 受付</li>
                    <li data-step="2" class="rounded-full border border-slate-300 px-3 py-1">2 検索・研究中</li>
                    <li data-step="3" class="rounded-full border border-slate-300 px-3 py-1">3 まとめ中</li>
                    <li data-step="4" class="rounded-full border border-slate-300 px-3 py-1">4 完了</li>
                </ol>
                <p class="mt-3 text-slate-600">企業研究を作成しています。</p>
            </div>

            <div id="m1-research-empty" hidden class="py-8 text-center">
                <p id="m1-research-empty-text" class="text-slate-700">企業研究の結果はありません</p>
                <button id="m1-btn-research" type="button" class="mt-4 rounded-lg bg-navy px-6 py-2 text-white">再実行</button>
            </div>

            <p id="m1-research-message" hidden class="mt-4 rounded-lg border border-amber-500 bg-amber-50 px-4 py-2 text-amber-900"></p>

            <div id="m1-research-body" hidden>
                <div class="flex justify-end">
                    <button id="m1-btn-research-rerun" type="button" class="rounded-lg border border-navy px-4 py-1 text-navy">再実行</button>
                </div>
                <p class="mt-3 rounded-lg border border-amber-500 bg-amber-50 px-4 py-2 text-amber-900">AI推定情報・公式情報要確認</p>

                <h3 class="mt-5 font-bold">事業概要</h3>
                <div id="m1-research-overview" class="mt-1 whitespace-pre-wrap text-slate-700"></div>

                <h3 class="mt-5 font-bold">強み・弱み <span class="ml-1 rounded-full bg-brand-bg px-2 py-0.5 text-xs font-normal text-navy">AI分析情報</span></h3>
                <div id="m1-research-strengths" class="mt-1 whitespace-pre-wrap text-slate-700"></div>
                <div id="m1-research-weaknesses" class="mt-2 whitespace-pre-wrap text-slate-700"></div>

                <h3 class="mt-5 font-bold">選考フロー・選考傾向</h3>
                <div id="m1-research-flow" class="mt-1 whitespace-pre-wrap text-slate-700"></div>

                <h3 class="mt-5 font-bold">想定面接質問と回答ポイント <span class="ml-1 rounded-full bg-brand-bg px-2 py-0.5 text-xs font-normal text-navy">AI分析情報</span></h3>
                <div id="m1-research-questions" class="mt-1 whitespace-pre-wrap text-slate-700"></div>

                <div class="mt-5 flex items-center justify-between">
                    <h3 class="font-bold">最新トピックス・ニュース <span id="m1-topics-date" class="ml-2 text-sm font-normal text-slate-500"></span></h3>
                    <button id="m1-btn-topics" type="button" class="rounded-lg border border-navy px-4 py-1 text-navy">再取得</button>
                </div>
                <div id="m1-research-topics" class="mt-1 whitespace-pre-wrap text-slate-700"></div>
                <p id="m1-topics-message" hidden class="mt-2 rounded-lg border border-amber-500 bg-amber-50 px-4 py-2 text-amber-900"></p>

                <div id="m1-topics-sources" hidden class="mt-3 rounded-lg border border-slate-200 p-4">
                    <h4 class="font-bold">トピックスの検索候補と出典</h4>
                    <iframe id="m1-topics-frame" sandbox class="mt-2 h-40 w-full border border-slate-200" title="トピックスの検索候補"></iframe>
                    <ul id="m1-topics-links" class="mt-2 list-disc pl-5 text-brand"></ul>
                </div>

                <div class="mt-4 rounded-lg border border-slate-200 p-4">
                    <h4 class="font-bold">検索候補と出典</h4>
                    <iframe id="m1-suggestions-frame" sandbox class="mt-2 h-40 w-full border border-slate-200" title="検索候補"></iframe>
                    <ul id="m1-source-links" class="mt-2 list-disc pl-5 text-brand"></ul>
                </div>
            </div>
        </section>

        <section id="m1-tab-login" hidden class="mt-4">
            <p id="m1-login-demo-note" hidden class="rounded-lg border border-slate-300 bg-slate-50 px-4 py-2 text-slate-600">体験用アカウントでは、採用サイトログイン情報の登録・編集はできません。</p>
            <div id="m1-login-form">
                <div>
                    <label for="m1-login-url">採用サイトURL</label>
                    <input id="m1-login-url" type="url" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
                    <a id="m1-login-open" href="#" target="_blank" rel="noopener noreferrer" hidden class="text-sm text-brand underline">開く</a>
                </div>
                <div class="mt-3">
                    <label for="m1-login-id">採用サイトID</label>
                    <input id="m1-login-id" type="text" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div class="mt-3">
                    <label for="m1-login-password">採用サイトパスワード</label>
                    <div class="mt-1 flex gap-2">
                        <input id="m1-login-password" type="password" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <button id="m1-btn-reveal" type="button" class="shrink-0 rounded-lg border border-slate-300 px-4 py-2">表示</button>
                    </div>
                </div>
                <p id="m1-login-message" hidden class="mt-3 text-sm text-slate-600"></p>
                <button id="m1-btn-save-login" type="button" class="mt-4 rounded-lg bg-navy px-6 py-2 text-white">保存する</button>
            </div>
        </section>

        <section id="m1-tab-es" hidden class="mt-4">
            <p id="m1-es-empty" hidden class="text-slate-600">作成済みのESはありません</p>
            <ul id="m1-es-list" class="divide-y divide-slate-200"></ul>
            <div id="m1-es-detail" hidden class="mt-4">
                <h3 id="m1-es-title" class="font-bold"></h3>
                <div id="m1-es-questions" class="mt-2 space-y-4"></div>
                <button id="m1-btn-edit-es" type="button" class="mt-4 rounded-lg bg-navy px-6 py-2 text-white">編集する</button>
            </div>
        </section>

        <section id="m1-tab-job" hidden class="mt-4">
            <p id="m1-job-empty" hidden class="text-slate-600">募集要項は登録されていません</p>
            <label for="m1-job-info" class="sr-only">募集要項・企業情報テキスト</label>
            <textarea id="m1-job-info" rows="12" placeholder="募集要項や企業情報を貼り付けてください" aria-describedby="m1-job-error"
                class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand-light/40"></textarea>
            <p class="mt-1.5 text-right text-xs text-slate-500"><span id="m1-job-count">0</span> / 5,000字</p>
            <p id="m1-job-error" class="mt-1.5 text-sm text-red-600" hidden></p>
            <div class="mt-3 flex items-center gap-3">
                <button id="m1-btn-job-save" type="button" class="rounded-lg bg-navy px-6 py-2 text-white">保存</button>
                <p id="m1-job-message" hidden class="text-sm text-slate-700"></p>
            </div>
        </section>

        <div class="mt-8 border-t border-slate-200 pt-4">
            <h3 class="font-bold">選考ステータスの履歴</h3>
            <ul id="m1-histories" class="mt-2 list-disc space-y-1 pl-5 text-slate-700"></ul>
        </div>

        <div id="m1-delete-area" class="mt-6 text-right">
            <button id="m1-btn-delete" type="button" class="rounded-lg border border-red-300 px-4 py-2 text-red-600">企業を削除</button>
        </div>
    </div>
</div>
