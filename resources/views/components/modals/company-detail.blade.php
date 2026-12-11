{{-- M1 企業詳細モーダル（基本設計書 v16 4.4・画面詳細設計書（マイページ・企業管理・スケジュール）v0.4 第5章）。
     見た目の組み方は画面レイアウト v18 の図に寄せ、中身と動きは文書どおり。
     取得は API-19、ログイン情報は API-21・22・23、企業研究は API-09、トピックス再取得は API-10、
     企業の削除は API-41（決定13・決定14）。処理は resources/js/screens/modals/company-detail.js
     ※ 選考ステータスの変更欄（v0.4 5.2）はレイアウト図に無く大きく異なるため保留中。
        ステータスは表示のみとし、変更は No.5 企業一覧で行う（食い違い一覧に記録）。
     ※ 2026-12-08 の指示で次のように変えた（文書の改訂待ち）：見出しの帯に色を付けてタブの見出しを重ねる、
        タブの名前を短くして番号をなくす、「ES編集」ボタンをなくす、閉じるは × にする、外側を押しても閉じる、
        体験用アカウントもログイン情報タブを見られる、ID・パスワードは伏せ字を既定にして切り替えられる、
        ES はプルダウンで選ぶ、選考ステータスの履歴を左の欄に出し、欄を閉じられるようにする。 --}}
<div id="modal-company-detail" hidden class="fixed inset-0 z-50 overflow-y-auto bg-slate-700/70 p-4">
    {{-- PC では、モーダルの高さを画面に収め、本文の列の中でスクロールする（右端にスクロールバーが2つ並ばないように。
         ES タブでは設問の一覧だけをスクロールする。2026-12-08 の指示）。スマホは今までどおり外側でスクロールする --}}
    <div class="mx-auto my-8 max-w-4xl overflow-hidden rounded-2xl bg-white shadow-xl md:flex md:max-h-[calc(100dvh-6rem)] md:flex-col">
        {{-- 見出しの帯は淡い青の地にして、本文と分ける。閉じるは ES作成画面の設問の削除と同じ × のボタン --}}
        <div class="shrink-0 border-b border-slate-200 bg-brand-bg">
            <div class="flex items-start justify-between gap-4 px-6 pt-4 pb-3">
                <div>
                    <h2 class="text-xl font-bold text-navy"><span id="m1-company-name"></span>
                        <span id="m1-industry" class="ml-2 text-sm font-normal text-slate-500"></span>
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">選考ステータス：<span id="m1-status-text"></span></p>
                </div>
                <button type="button" data-close title="閉じる" aria-label="閉じる"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-white hover:text-slate-600">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"></path></svg>
                </button>
            </div>

            {{-- タブは見出し型（2026-12-07 の指示）で、タブの見出しだけを見出しの帯の下の端に重ねる（2026-12-08 の指示）。
                 選んだタブは枠付きの白地にして、下の本文とつなげる。ほかのタブは半透明の白。切り替えは company-detail.js の switchTab。
                 左の端は本文の列にそろえる（PC。履歴の欄を閉じたときは applyHistoryCollapsed で詰める） --}}
            <div id="m1-tab-bar" class="flex items-end gap-1 px-6 transition-[padding] duration-200 md:pl-[264px]">
                <button type="button" data-tab="research" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-white/50 px-4 py-2 text-sm text-slate-500 transition hover:bg-white/80 hover:text-navy">企業研究</button>
                <button type="button" data-tab="login" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-white/50 px-4 py-2 text-sm text-slate-500 transition hover:bg-white/80 hover:text-navy">ログイン情報</button>
                <button type="button" data-tab="es" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-white/50 px-4 py-2 text-sm text-slate-500 transition hover:bg-white/80 hover:text-navy">ES</button>
                <button type="button" data-tab="job" class="m1-tab-btn rounded-t-lg border-x border-t border-transparent bg-white/50 px-4 py-2 text-sm text-slate-500 transition hover:bg-white/80 hover:text-navy">募集要項</button>
            </div>
        </div>

        <div class="flex flex-col md:min-h-0 md:flex-1 md:flex-row">
            {{-- 選考ステータスの履歴（v0.5 5.2 のタイムライン）。左の欄に出し、共通ナビと同じように閉じられる。
                 開け閉めは company-detail.js の applyHistoryCollapsed。スマホでは、タブと本文をつなげるため本文の下に出す --}}
            <aside id="m1-history-panel" class="order-last shrink-0 border-t border-slate-200 bg-slate-50 px-3 py-4 transition-[width] duration-200 md:order-none md:w-60 md:overflow-y-auto md:border-t-0 md:border-r">
                <div class="flex items-center justify-between gap-2">
                    <h3 id="m1-history-title" class="pl-1 text-sm font-bold text-navy">選考ステータス履歴</h3>
                    <button id="m1-btn-history-toggle" type="button" aria-controls="m1-history-body" aria-expanded="true" title="選考ステータス履歴を閉じる" aria-label="選考ステータス履歴を閉じる"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-200 hover:text-slate-600">
                        <svg viewBox="0 0 24 24" class="h-4 w-4 transition-transform" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"></path></svg>
                    </button>
                </div>
                <div id="m1-history-body" class="px-1">
                    <p class="mt-1 text-xs text-slate-500">古い順。記録の編集・削除はできません</p>
                    <ol id="m1-histories" class="mt-4"></ol>
                </div>
            </aside>

            <div class="min-w-0 flex-1 px-6 pt-2 pb-6 md:flex md:flex-col md:overflow-y-auto">
                <p id="m1-error" hidden class="mt-4 rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-red-700"></p>
                <p id="m1-loading" hidden class="mt-4 text-sm text-slate-500">読み込み中…</p>

                <section id="m1-tab-research" class="mt-4">
                    {{-- 進み具合はプログレスバーで出す（2026-12-10 の決定）。左の回る印と、実際の段階に合わせた幅・文言は company-detail.js が付ける --}}
                    <div id="m1-research-progress" hidden>
                        <div class="flex items-center gap-3">
                            <span class="h-5 w-5 shrink-0 animate-spin rounded-full border-2 border-slate-300 border-t-brand" aria-hidden="true"></span>
                            <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-slate-200">
                                <div id="m1-research-progress-bar" class="h-full rounded-full bg-brand transition-[width] duration-500" style="width: 0%"></div>
                            </div>
                            <span id="m1-research-progress-pct" class="w-10 shrink-0 text-right text-sm font-bold text-navy">0%</span>
                        </div>
                        <p id="m1-research-progress-text" class="mt-3 text-slate-600">企業研究を作成しています。</p>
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

                        {{-- 見出しは左の帯で区切り、項目ごとに分かれて見えるようにする（2026-12-10 の決定） --}}
                        <h3 class="mt-6 border-l-4 border-brand pl-2 font-bold text-navy">事業概要</h3>
                        <div id="m1-research-overview" class="mt-2 whitespace-pre-wrap text-slate-700"></div>

                        <h3 class="mt-6 border-l-4 border-brand pl-2 font-bold text-navy">強み・弱み <span class="ml-1 rounded-full bg-brand-bg px-2 py-0.5 text-xs font-normal text-navy">AI分析情報</span></h3>
                        <h4 class="mt-3 text-sm font-bold text-slate-600">強み</h4>
                        <ul id="m1-research-strengths" class="mt-1 list-disc space-y-1 pl-5 text-slate-700"></ul>
                        <h4 class="mt-3 text-sm font-bold text-slate-600">弱み</h4>
                        <ul id="m1-research-weaknesses" class="mt-1 list-disc space-y-1 pl-5 text-slate-700"></ul>

                        <h3 class="mt-6 border-l-4 border-brand pl-2 font-bold text-navy">選考フロー・選考傾向</h3>
                        <div id="m1-research-flow" class="mt-2 whitespace-pre-wrap text-slate-700"></div>

                        <h3 class="mt-6 border-l-4 border-brand pl-2 font-bold text-navy">想定面接質問と回答ポイント <span class="ml-1 rounded-full bg-brand-bg px-2 py-0.5 text-xs font-normal text-navy">AI分析情報</span></h3>
                        <div id="m1-research-questions" class="mt-2 space-y-3"></div>

                        <div class="mt-6 flex items-center justify-between">
                            <h3 class="border-l-4 border-brand pl-2 font-bold text-navy">最新トピックス・ニュース <span id="m1-topics-date" class="ml-2 text-sm font-normal text-slate-500"></span></h3>
                            <button id="m1-btn-topics" type="button" class="rounded-lg border border-navy px-4 py-1 text-navy">再取得</button>
                        </div>
                        <div id="m1-research-topics" class="mt-2 space-y-3"></div>
                        <p id="m1-topics-message" hidden class="mt-2 rounded-lg border border-amber-500 bg-amber-50 px-4 py-2 text-amber-900"></p>

                        <div id="m1-topics-sources" hidden class="mt-4 rounded-lg border border-slate-200 p-4">
                            <h4 class="font-bold">トピックスの出典</h4>
                            <ol id="m1-topics-links" class="mt-2 space-y-2"></ol>
                            <div id="m1-topics-queries" hidden class="mt-3">
                                <h5 class="text-sm font-bold text-slate-600">実行された検索クエリ</h5>
                                <ul id="m1-topics-query-chips" class="mt-1.5 flex flex-wrap gap-1.5"></ul>
                            </div>
                        </div>

                        <div class="mt-4 rounded-lg border border-slate-200 p-4">
                            <h4 class="font-bold">出典</h4>
                            <ol id="m1-source-links" class="mt-2 space-y-2"></ol>
                            <div id="m1-research-queries" hidden class="mt-3">
                                <h5 class="text-sm font-bold text-slate-600">実行された検索クエリ</h5>
                                <ul id="m1-research-query-chips" class="mt-1.5 flex flex-wrap gap-1.5"></ul>
                            </div>
                        </div>
                    </div>
                </section>

                <section id="m1-tab-login" hidden class="mt-4">
                    <p id="m1-login-demo-note" hidden class="mb-4 rounded-lg border border-slate-300 bg-slate-50 px-4 py-2 text-slate-600">体験用アカウントでは、採用サイトログイン情報の登録・編集はできません。</p>
                    {{-- 項目名は「URL」「ID」「パスワード」（2026-12-08 の指示）。どの欄も、右の端のアイコンで中身をコピーできる。
                         URL は、右の端の「サイトを開く」アイコンで別のタブに開く（http:// か https:// で始まるときだけ）。
                         ID とパスワードは伏せ字を既定にし、目のアイコンで切り替える。
                         体験用アカウントは見るだけにする（入力欄は読み取り専用にし、保存ボタンは出さない） --}}
                    <div id="m1-login-form">
                        <div>
                            <label for="m1-login-url">URL</label>
                            <div class="relative mt-1">
                                <input id="m1-login-url" type="url" class="w-full rounded-lg border border-slate-300 py-2 pr-20 pl-3 read-only:bg-slate-50">
                                <div class="absolute inset-y-0 right-1 flex items-center gap-0.5">
                                    <a id="m1-login-open" href="#" target="_blank" rel="noopener noreferrer" hidden title="サイトを開く" aria-label="サイトを開く"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6"></path><path d="M20 4l-9 9"></path><path d="M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4"></path></svg>
                                    </a>
                                    <button id="m1-btn-copy-url" type="button" data-copy-label="URL" title="URLをコピー" aria-label="URLをコピー"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"></rect><path d="M5 15V6a2 2 0 0 1 2-2h9"></path></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3">
                            <label for="m1-login-id">ID</label>
                            <div class="relative mt-1">
                                <input id="m1-login-id" type="password" autocomplete="off" class="w-full rounded-lg border border-slate-300 py-2 pr-20 pl-3 read-only:bg-slate-50">
                                <div class="absolute inset-y-0 right-1 flex items-center gap-0.5">
                                    <button id="m1-btn-reveal-id" type="button" title="IDを表示する" aria-label="IDを表示する" aria-pressed="false"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </button>
                                    <button id="m1-btn-copy-id" type="button" data-copy-label="ID" title="IDをコピー" aria-label="IDをコピー"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"></rect><path d="M5 15V6a2 2 0 0 1 2-2h9"></path></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3">
                            <label for="m1-login-password">パスワード</label>
                            <div class="relative mt-1">
                                <input id="m1-login-password" type="password" class="w-full rounded-lg border border-slate-300 py-2 pr-20 pl-3 read-only:bg-slate-50">
                                <div class="absolute inset-y-0 right-1 flex items-center gap-0.5">
                                    <button id="m1-btn-reveal" type="button" title="パスワードを表示する" aria-label="パスワードを表示する" aria-pressed="false"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </button>
                                    <button id="m1-btn-copy-password" type="button" data-copy-label="パスワード" title="パスワードをコピー" aria-label="パスワードをコピー"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"></rect><path d="M5 15V6a2 2 0 0 1 2-2h9"></path></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <p id="m1-login-message" hidden class="mt-3 text-sm text-slate-600"></p>
                        <button id="m1-btn-save-login" type="button" class="mt-4 rounded-lg bg-navy px-6 py-2 text-white">保存する</button>
                    </div>
                </section>

                <section id="m1-tab-es" hidden class="mt-4 md:flex md:min-h-0 md:flex-1 md:flex-col">
                    <div id="m1-es-empty" hidden>
                        <p class="text-slate-600">作成済みのESはありません</p>
                        <button type="button" class="m1-es-create-btn mt-3 rounded-lg bg-navy px-5 py-2 text-sm text-white">新規作成</button>
                    </div>
                    {{-- 表示する ES はプルダウンで選ぶ（2026-12-08 の指示）。選んだ ES の中身は API-24 で取る。
                         プルダウンの右の「新規作成」は、この企業を選んだ状態で ES 作成画面へ移る（2026-12-10 の決定） --}}
                    <div id="m1-es-picker" hidden class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3">
                        <label for="m1-es-select" class="shrink-0 text-sm font-bold text-slate-700">表示するES</label>
                        <select id="m1-es-select" class="h-10 min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 text-sm"></select>
                        <span id="m1-es-count" class="shrink-0 text-xs text-slate-500"></span>
                        <button type="button" class="m1-es-create-btn shrink-0 rounded-lg bg-navy px-4 py-2 text-sm text-white">新規作成</button>
                    </div>
                    <div id="m1-es-detail" hidden class="mt-5 md:flex md:min-h-0 md:flex-1 md:flex-col">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <h3 id="m1-es-title" class="font-bold"></h3>
                                <p id="m1-es-meta" class="mt-0.5 text-xs text-slate-500"></p>
                            </div>
                            <button id="m1-btn-edit-es" type="button" class="shrink-0 rounded-lg bg-navy px-5 py-2 text-sm text-white">編集する</button>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">閲覧のみです。書き換えるときは「編集する」を押してください</p>
                        {{-- 設問の一覧だけをスクロールする（PC）。ES の選択・タイトル・「編集する」は上に固定する。
                             スクロールする部分と分かるよう、一覧は灰色の枠の中に、設問ごとの白いカードで並べる（2026-12-08 の指示） --}}
                        <div id="m1-es-questions" class="mt-3 space-y-3 rounded-xl border border-slate-200 bg-slate-100 p-3 md:min-h-0 md:flex-1 md:overflow-y-auto"></div>
                    </div>
                </section>

                <section id="m1-tab-job" hidden class="mt-4">
                    {{-- 生成中は企業研究タブと同じプログレスバーを出す（2026-12-10 の決定） --}}
                    <div id="m1-job-progress" hidden class="mb-4">
                        <div class="flex items-center gap-3">
                            <span class="h-5 w-5 shrink-0 animate-spin rounded-full border-2 border-slate-300 border-t-brand" aria-hidden="true"></span>
                            <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-slate-200">
                                <div id="m1-job-progress-bar" class="h-full rounded-full bg-brand transition-[width] duration-500" style="width: 0%"></div>
                            </div>
                            <span id="m1-job-progress-pct" class="w-10 shrink-0 text-right text-sm font-bold text-navy">0%</span>
                        </div>
                        <p id="m1-job-progress-text" class="mt-3 text-slate-600">企業研究を作成しています。</p>
                    </div>
                    <p id="m1-job-empty" hidden class="text-slate-600">募集要項は登録されていません</p>
                    <label for="m1-job-info" class="sr-only">募集要項・企業情報テキスト</label>
                    <textarea id="m1-job-info" rows="12" placeholder="募集要項や企業情報を貼り付けてください" aria-describedby="m1-job-error"
                        class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand-light/40"></textarea>
                    <p class="mt-1.5 text-right text-xs text-slate-500"><span id="m1-job-count">0</span> / 5,000字</p>
                    <p id="m1-job-error" class="mt-1.5 text-sm text-red-600" hidden></p>
                    <div class="mt-3 flex items-center gap-3">
                        <button id="m1-btn-job-save" type="button" class="rounded-lg bg-navy px-6 py-2 text-white">保存</button>
                        <button id="m1-btn-job-research" type="button" class="rounded-lg border border-navy px-6 py-2 text-navy">企業研究で生成</button>
                        <p id="m1-job-message" hidden class="text-sm text-slate-700"></p>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">「企業研究で生成」を押すと企業研究が始まり、生成結果で募集要項も埋まります。手で直して保存することもできます。</p>
                </section>
            </div>
        </div>

        <div id="m1-delete-area" class="shrink-0 border-t border-slate-200 px-6 py-4 text-right">
            <button id="m1-btn-delete" type="button" class="rounded-lg border border-red-300 px-4 py-2 text-red-600">企業を削除</button>
        </div>
    </div>
</div>
