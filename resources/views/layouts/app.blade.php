<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- 画面の supabase-js が使う公開情報（秘密キーは渡さない。基本設計書 v16 6.1） --}}
    <meta name="supabase-url" content="{{ config('supabase.url') }}">
    <meta name="supabase-anon-key" content="{{ config('supabase.anon_key') }}">
    <title>@yield('title', 'ShuPort') - ShuPort</title>
    {{-- 共通ナビを折りたたんだ状態を、表示する前に反映する（画面を移るたびに広がって見えないように）。
         切り替えは resources/js/lib/nav.js。キーは constants.js の SIDEBAR_STATE_KEY と同じ --}}
    <script nonce="{{ Vite::cspNonce() }}">
        try {
            if (localStorage.getItem('shuport:sidebar') === 'collapsed') {
                document.documentElement.dataset.sidebar = 'collapsed';
            }
        } catch (e) {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-page="@yield('page')">
    {{-- 共通レイアウト（基本設計書 v17 4.2）。
         ログイン状態の確認は画面の処理（supabase-js）で行い、未ログインなら
         ログイン画面へ移す（3.4 セキュリティ設計 1-3）。
         利用者のデータは埋め込まず、表示後に API で取得する（決定13）。
         共通ナビには ES作成・編集（No.7）も置く（2026-12-01 の決定変更で、
         当初の「置かない」から変更。リーダー承諾済み）。 --}}
    @php
        $currentPage = trim($__env->yieldContent('page'));
        // 共通ナビの項目と並び（基本設計書 v17 4.2）。「企業一覧」「カレンダー」は
        // v17 の「企業一覧画面」「カレンダー画面」を短くしたもの（2026-12-02。文書の改訂待ち）。
        // 現在の画面の項目を強調する（No.6 は「企業一覧」、No.7 は「ES作成」。画面詳細設計書 v0.3 第2章）。
        $navItems = [
            ['route' => 'dashboard', 'label' => 'ダッシュボード', 'pages' => ['dashboard'], 'icon' => '<rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect>'],
            ['route' => 'mypage', 'label' => 'マイページ', 'pages' => ['mypage'], 'icon' => '<circle cx="12" cy="8" r="4"></circle><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"></path>'],
            ['route' => 'companies.index', 'label' => '企業一覧', 'pages' => ['companies', 'company-create'], 'icon' => '<path d="M4 21V5a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v16"></path><path d="M15 9h4a1 1 0 0 1 1 1v11"></path><path d="M3 21h18"></path><path d="M8 8h3M8 12h3M8 16h3"></path>'],
            ['route' => 'entry-sheets.create', 'label' => 'ES作成', 'pages' => ['entry-sheet'], 'icon' => '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"></path><path d="M14 3v5h5"></path><path d="M9 13h6M9 17h4"></path>'],
            ['route' => 'calendar', 'label' => 'カレンダー', 'pages' => ['calendar'], 'icon' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M8 3v4M16 3v4M3 10h18"></path>'],
            ['route' => 'tasks.index', 'label' => 'タスク一覧', 'pages' => ['tasks'], 'icon' => '<rect x="3" y="3" width="18" height="18" rx="2"></rect><path d="m8 12 3 3 5-6"></path>'],
            ['route' => 'settings', 'label' => '設定', 'pages' => ['settings'], 'icon' => '<path d="M10.2 4.8 L10.4 2.1 L13.6 2.1 L13.8 4.8 L15.8 5.7 L17.9 3.9 L20.1 6.1 L18.3 8.2 L19.2 10.2 L21.9 10.4 L21.9 13.6 L19.2 13.8 L18.3 15.8 L20.1 17.9 L17.9 20.1 L15.8 18.3 L13.8 19.2 L13.6 21.9 L10.4 21.9 L10.2 19.2 L8.2 18.3 L6.1 20.1 L3.9 17.9 L5.7 15.8 L4.8 13.8 L2.1 13.6 L2.1 10.4 L4.8 10.2 L5.7 8.2 L3.9 6.1 L6.1 3.9 L8.2 5.7 Z"></path><circle cx="12" cy="12" r="3"></circle>'],
        ];
    @endphp
    <div class="min-h-screen bg-slate-100">
        {{-- 幅は画面の幅に対する割合（--sidebar-width。resources/css/app.css）。
             ロゴ「ShuPort」を押すと、アイコンだけの幅に折りたたむ／広げる（2026-12-02 の指示。文書に記載なし） --}}
        <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-20 flex w-(--sidebar-width) flex-col overflow-x-hidden border-r border-slate-200 bg-white transition-[width] duration-200 nav-collapsed:bottom-auto nav-collapsed:border-r-0 nav-collapsed:bg-transparent">
            <button id="nav-toggle" type="button" aria-controls="app-sidebar" aria-expanded="true" title="サイドバーを折りたたむ"
                class="flex h-[72px] w-full shrink-0 cursor-pointer items-center gap-2.5 border-b border-slate-200 px-6 font-bold text-navy outline-none transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand nav-collapsed:justify-center nav-collapsed:border-b-0 nav-collapsed:px-0">
                <svg viewBox="0 0 24 24" class="h-6 w-6 shrink-0 text-brand" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M8 13l2-5 6 3-2 5-6-3z"></path>
                </svg>
                <span class="text-[20px] nav-collapsed:sr-only">ShuPort</span>
            </button>
            {{-- 折りたたみ中は、ロゴのアイコンだけを出す（ナビの項目と下の部分、サイドバーの白い背景と区切り線は隠す） --}}
            <nav aria-label="共通ナビ" class="flex-1 overflow-y-auto px-3 py-4 nav-collapsed:hidden">
                <ul class="space-y-1">
                    @foreach ($navItems as $item)
                        @php $isCurrent = in_array($currentPage, $item['pages'], true); @endphp
                        <li>
                            <a href="{{ route($item['route']) }}" @if ($isCurrent) aria-current="page" @endif
                                class="relative flex h-[52px] items-center gap-3 pl-2.5 pr-3 text-sm outline-none transition focus-visible:ring-2 focus-visible:ring-brand {{ $isCurrent ? 'rounded-r-xl bg-brand-bg font-bold text-navy before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-brand' : 'rounded-xl text-slate-700 hover:bg-slate-50' }}">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $isCurrent ? 'bg-brand text-white' : 'bg-slate-100 text-slate-600' }}">
                                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
                                </span>
                                <span class="min-w-0 truncate">{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
            {{-- 下の部分：利用者のメールアドレスとログアウト（ログアウトはナビの末尾。画面詳細設計書 v0.4 第2章）。
                 利用者のメールアドレスは埋め込まない。最初は固定のサンプルを出し、
                 画面の処理がログインの情報から本物に置き換える（resources/js/lib/nav.js） --}}
            <div class="mx-3 flex shrink-0 items-center gap-2.5 border-t border-slate-200 px-1.5 py-4 nav-collapsed:hidden">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-navy text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="4"></circle>
                        <path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"></path>
                    </svg>
                </span>
                <span id="nav-user-email" class="min-w-0 flex-1 truncate text-[13px] text-slate-700">user@example.com</span>
                <button id="nav-logout" type="button" aria-label="ログアウト" title="ログアウト"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 outline-none transition hover:bg-slate-100 hover:text-navy focus-visible:ring-2 focus-visible:ring-brand disabled:opacity-60">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <path d="m16 17 5-5-5-5"></path>
                        <path d="M21 12H9"></path>
                    </svg>
                </button>
            </div>
        </aside>
        <main class="ml-(--sidebar-width) min-h-screen px-7 py-6 transition-[margin] duration-200">
            @yield('content')
        </main>
    </div>
    {{-- 保存などが終わったことを知らせるトースト（ui-ux-rules 2-3。出すのは resources/js/lib/feedback.js。2026年12月15日 決定）。
         見た目はタスク一覧の通知（tasks/index.blade.php の task-toast）と同じ。モーダル（M1 は z-50）より手前に出す --}}
    <div role="status" class="pointer-events-none fixed inset-x-0 bottom-6 z-[60] flex justify-center px-4">
        <div id="app-toast" class="pointer-events-auto max-w-full rounded-lg bg-slate-900 px-5 py-4 text-sm text-white shadow-xl" hidden></div>
    </div>
</body>
</html>
