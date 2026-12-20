<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- 画面の supabase-js が使う公開情報（秘密キーは渡さない。基本設計書 v16 6.1） --}}
    <meta name="supabase-url" content="{{ config('supabase.url') }}">
    <meta name="supabase-anon-key" content="{{ config('supabase.anon_key') }}">
    <title>@yield('title', 'ShuPort') - ShuPort</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-page="@yield('page')" class="bg-bg-page">
    {{-- 共通レイアウト（基本設計書 v17 4.2）。
         ログイン状態の確認は画面の処理（supabase-js）で行い、未ログインなら
         ログイン画面へ移す（3.4 セキュリティ設計 1-3）。
         利用者のデータは埋め込まず、表示後に API で取得する（決定13）。
         共通ナビには ES作成・編集（No.7）も置く（2026-12-01 の決定変更で、
         当初の「置かない」から変更。リーダー承諾済み）。
         ※ 2026-12-18 の共通レイアウトの指示書で次のように変えた（文書の改訂待ち）：上にヘッダー（ロゴ・画面タイトル・アカウント）を置き、
            共通ナビはアイコンだけにして、画面名はカーソルを合わせたときのタブで出す。項目の並びを変え、マイページを設定の前に移す。
            ログアウトは、ヘッダーの右端に置く（2026-12-18 の指示。画面詳細設計書 v0.4 第2章の「ナビの末尾」から変更）。
            各画面の本文の見出しは置かず、画面タイトルはヘッダーに出す（2026-12-18 の指示） --}}
    @php
        $currentPage = trim($__env->yieldContent('page'));
        // 共通ナビの項目と並び（2026-12-18 の共通レイアウトの指示書 6章）。アイコンは Lucide の線画を、そのまま書き写したもの。
        // 「企業一覧」「カレンダー」は v17 の「企業一覧画面」「カレンダー画面」を短くしたもの（2026-12-02。文書の改訂待ち）。
        // 現在の画面の項目を強調する（No.6 は「企業一覧」、No.7 は「ES作成」。画面詳細設計書 v0.3 第2章）。
        $navItems = [
            // layout-dashboard
            ['route' => 'dashboard', 'label' => 'ダッシュボード', 'pages' => ['dashboard'], 'icon' => '<rect width="7" height="9" x="3" y="3" rx="1"></rect><rect width="7" height="5" x="14" y="3" rx="1"></rect><rect width="7" height="9" x="14" y="12" rx="1"></rect><rect width="7" height="5" x="3" y="16" rx="1"></rect>'],
            // building-2
            ['route' => 'companies.index', 'label' => '企業一覧', 'pages' => ['companies', 'company-create'], 'icon' => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"></path><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"></path><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"></path><path d="M10 6h4"></path><path d="M10 10h4"></path><path d="M10 14h4"></path><path d="M10 18h4"></path>'],
            // file-pen-line
            ['route' => 'entry-sheets.create', 'label' => 'ES作成', 'pages' => ['entry-sheet'], 'icon' => '<path d="m18 5-2.414-2.414A2 2 0 0 0 14.172 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2"></path><path d="M21.378 12.626a1 1 0 0 0-3.004-3.004l-4.01 4.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z"></path><path d="M8 18h1"></path>'],
            // calendar
            ['route' => 'calendar', 'label' => 'カレンダー', 'pages' => ['calendar'], 'icon' => '<path d="M8 2v4"></path><path d="M16 2v4"></path><rect width="18" height="18" x="3" y="4" rx="2"></rect><path d="M3 10h18"></path>'],
            // list-checks
            ['route' => 'tasks.index', 'label' => 'タスク一覧', 'pages' => ['tasks'], 'icon' => '<path d="m3 17 2 2 4-4"></path><path d="m3 7 2 2 4-4"></path><path d="M13 6h8"></path><path d="M13 12h8"></path><path d="M13 18h8"></path>'],
            // circle-user
            ['route' => 'mypage', 'label' => 'マイページ', 'pages' => ['mypage'], 'icon' => '<circle cx="12" cy="12" r="10"></circle><circle cx="12" cy="10" r="3"></circle><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"></path>'],
            // settings
            ['route' => 'settings', 'label' => '設定', 'pages' => ['settings'], 'icon' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"></path><circle cx="12" cy="12" r="3"></circle>'],
        ];
        // スマホの下部タブの振り分け（画面遷移図の注記：スマホの「その他」＝タスク一覧・マイページ・設定）。
        // 直接のタブは、共通ナビの並びから「その他」の3項目を除いたものにする
        $tabMoreRoutes = ['tasks.index', 'mypage', 'settings'];
        $directTabs = array_values(array_filter($navItems, fn ($item) => ! in_array($item['route'], $tabMoreRoutes, true)));
        $moreTabs = array_values(array_filter($navItems, fn ($item) => in_array($item['route'], $tabMoreRoutes, true)));
        $moreIsCurrent = (bool) array_filter($moreTabs, fn ($item) => in_array($currentPage, $item['pages'], true));
        $moreButtonClass = 'app-tab-link'.($moreIsCurrent ? ' is-current' : '');
    @endphp
    {{-- 2列×2行の格子（1列目はサイドバーの幅 --sidebar-width、1行目はヘッダー。resources/css/app.css の .app-shell）。
         ヘッダーとサイドバーは、画面をスクロールしても上・左に残す --}}
    <div class="app-shell">
        <header class="sticky top-0 z-30 col-span-2 flex h-16 items-center border-b border-nav-line bg-bg-surface pr-4">
            {{-- ロゴ。左の余白 18px で、マークの中心をサイドバーの中心にそろえる。マークは仮（正式なデータがあれば差し替える）。
                 押すとダッシュボードへ移る（2026-12-18 の指示。文書の改訂待ち） --}}
            <a href="{{ route('dashboard') }}" class="flex h-full shrink-0 items-center gap-2.5 pr-5 pl-4.5 outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus-ring narrow:pr-3.5">
                <svg viewBox="0 0 36 36" class="size-9 shrink-0" aria-hidden="true">
                    <defs><linearGradient id="shuport-logo-bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1E3A8A"></stop><stop offset="1" stop-color="#3B82F6"></stop></linearGradient></defs>
                    <rect x=".5" y=".5" width="35" height="35" rx="8.5" fill="url(#shuport-logo-bg)"></rect>
                    <g transform="translate(3.4 0) skewX(-10)"><path d="M23.4 12.2C21.8 9.5 15.4 9.2 13.6 12.4C11.5 16.1 22.9 16.4 22.7 21.8C22.5 27 14.4 27.6 11 24.6" fill="none" stroke="#fff" stroke-width="4.6" stroke-linecap="round" stroke-linejoin="round"></path></g>
                    <path d="M28.4 3.8Q28.8 7.1 32 7.5Q28.8 7.9 28.4 11.2Q28 7.9 24.8 7.5Q28 7.1 28.4 3.8Z" fill="#fff"></path>
                </svg>
                <span class="text-xl font-bold text-navy narrow:text-lg">ShuPort</span>
            </a>
            <span class="mr-5 h-7 w-px shrink-0 bg-nav-line narrow:mr-3.5" aria-hidden="true"></span>
            <h1 id="app-page-title" class="min-w-0 flex-1 truncate text-lg font-bold text-navy">@yield('title', 'ShuPort')</h1>
            {{-- アカウント（表示だけ。押したときの動きは未決定）とログアウト。
                 利用者のメールアドレスは埋め込まない。最初は固定のサンプルを出し、
                 画面の処理がログインの情報から本物に置き換える（resources/js/lib/nav.js）。
                 利用者の名前は持っていないので、メールアドレスを出し、頭文字はその1文字目にする --}}
            <div class="ml-3 flex shrink-0 items-center gap-2 text-sm whitespace-nowrap">
                <span id="nav-user-initial" class="flex size-8.5 shrink-0 items-center justify-center rounded-full border border-avatar-line bg-selected-bg font-bold text-navy" aria-hidden="true">U</span>
                <span id="nav-user-email" class="max-w-60 truncate text-text-primary narrow:hidden">user@example.com</span>
                <button id="nav-logout" type="button" aria-label="ログアウト" title="ログアウト"
                    class="ml-1 flex size-10 shrink-0 items-center justify-center rounded-md text-nav-icon outline-none transition hover:bg-border hover:text-text-primary focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 disabled:opacity-60">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <path d="m16 17 5-5-5-5"></path>
                        <path d="M21 12H9"></path>
                    </svg>
                </button>
            </div>
        </header>
        {{-- 共通ナビ。背景色と区切り線は付けない。画面名はボタンの aria-label で伝え、
             カーソルを合わせたとき・キーボードで選んだときのタブ（.app-nav-tab）は飾りとして読ませない --}}
        <nav aria-label="メインメニュー" class="sticky top-16 z-20 self-start py-3">
            <ul class="flex flex-col items-center gap-1.5">
                @foreach ($navItems as $item)
                    @php $isCurrent = in_array($currentPage, $item['pages'], true); @endphp
                    <li>
                        <a href="{{ route($item['route']) }}" @if ($isCurrent) aria-current="page" @endif aria-label="{{ $item['label'] }}" class="app-nav-link">
                            <svg viewBox="0 0 24 24" class="size-5.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
                            <span class="app-nav-tab" aria-hidden="true">{{ $item['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
        <main class="min-w-0 p-6">
            @yield('content')
        </main>
    </div>
    {{-- スマホの下部タブ（基本設計書 v18 4.2・画面遷移図：共通ナビは PC＝左サイドバー／スマホ＝下部タブ）。
         直接のタブは ダッシュボード・企業一覧・ES作成・カレンダー で、タスク一覧・マイページ・設定は
         「その他」にまとめる（画面遷移図の注記）。PC では出さずサイドバーを使う
         （resources/css/app.css の .app-tabbar）。「その他」の開閉は resources/js/lib/nav.js --}}
    <nav aria-label="メインメニュー" class="app-tabbar">
        <ul class="app-tabbar-list">
            @foreach ($directTabs as $item)
                @php $isCurrent = in_array($currentPage, $item['pages'], true); @endphp
                <li>
                    <a href="{{ route($item['route']) }}" @if ($isCurrent) aria-current="page" @endif class="app-tab-link">
                        <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
                        <span>{{ $item['label'] }}</span>
                    </a>
                </li>
            @endforeach
            <li class="app-tab-more">
                <button type="button" id="app-tab-more-button" class="{{ $moreButtonClass }}" aria-haspopup="true" aria-expanded="false" aria-controls="app-tab-more-menu">
                    {{-- ellipsis（Lucide の線画を、そのまま書き写したもの） --}}
                    <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="1"></circle><circle cx="19" cy="12" r="1"></circle><circle cx="5" cy="12" r="1"></circle></svg>
                    <span>その他</span>
                </button>
                <ul id="app-tab-more-menu" class="app-tab-more-menu" hidden>
                    @foreach ($moreTabs as $item)
                        @php $isCurrent = in_array($currentPage, $item['pages'], true); @endphp
                        <li>
                            <a href="{{ route($item['route']) }}" @if ($isCurrent) aria-current="page" @endif class="app-tab-more-link">
                                <svg viewBox="0 0 24 24" class="size-5.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </li>
        </ul>
    </nav>
    {{-- 保存などが終わったことを知らせるトースト（ui-ux-rules 2-3。出すのは resources/js/lib/feedback.js。2026年12月15日 決定）。
         見た目はタスク一覧の通知（tasks/index.blade.php の task-toast）と同じ。モーダル（M1 は z-50）より手前に出す --}}
    <div role="status" class="app-toast-wrap pointer-events-none fixed inset-x-0 bottom-6 z-[60] flex justify-center px-4">
        <div id="app-toast" class="pointer-events-auto max-w-full rounded-lg bg-slate-900 px-5 py-4 text-sm text-white shadow-xl" hidden></div>
    </div>
    {{-- ログアウトする前の確認（2026-12-18 の指示。文書の改訂待ち）。開くのは resources/js/lib/nav.js。
         見た目は企業一覧の削除の確認（companies/index.blade.php の company-delete-dialog）にそろえる。
         開いたときは「キャンセル」を選んだ状態にし、Esc キーと「キャンセル」で閉じる --}}
    <dialog id="logout-dialog" aria-labelledby="logout-dialog-title"
        class="m-auto w-[400px] max-w-[calc(100%-2rem)] rounded-2xl bg-white p-6 text-slate-900 shadow-xl backdrop:bg-slate-900/45">
        <h2 id="logout-dialog-title" class="text-lg font-bold">ログアウトしますか？</h2>
        <form method="dialog" class="mt-5 grid grid-cols-2 gap-3 sm:flex sm:justify-end">
            <button value="cancel" autofocus class="h-11 cursor-pointer rounded-xl border border-slate-300 bg-white px-5 text-sm font-bold text-slate-700 outline-none transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">キャンセル</button>
            <button value="logout" class="h-11 cursor-pointer rounded-xl bg-navy px-5 text-sm font-bold text-white outline-none transition hover:bg-brand focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">ログアウト</button>
        </form>
    </dialog>
</body>
</html>
