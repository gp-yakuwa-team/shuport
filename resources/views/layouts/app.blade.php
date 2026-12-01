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
<body data-page="@yield('page')">
    {{-- 共通レイアウト（基本設計書 v16 4.2）。
         ログイン状態の確認は画面の処理（supabase-js）で行い、未ログインなら
         ログイン画面へ移す（3.4 セキュリティ設計 1-3）。
         利用者のデータは埋め込まず、表示後に API で取得する（決定13）。
         共通ナビには ES作成・編集（No.7）も置く（2026-12-01 の決定変更で、
         当初の「置かない」から変更。リーダー承諾済み）。 --}}
    <div class="min-h-screen bg-slate-100">
        <aside class="fixed inset-y-0 left-0 z-20 w-[208px] bg-white border-r border-slate-200">
            <a href="{{ route('dashboard') }}" class="flex h-[72px] items-center gap-3 px-4 text-navy font-bold">
                <span class="flex h-8 w-8 items-center justify-center rounded-full text-brand">
                    <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="M8 13l2-5 6 3-2 5-6-3z"></path>
                    </svg>
                </span>
                <span class="text-[20px]">ShuPort</span>
            </a>
            <nav>
                <ul class="mt-2 space-y-1 px-4">
                    <li><a href="{{ route('dashboard') }}" class="{{ trim($__env->yieldContent('page')) === 'dashboard' ? 'bg-brand-bg text-brand font-semibold' : 'text-slate-700' }} flex h-11 items-center gap-3 rounded-xl px-3 text-sm"><span class="text-[20px]">⌘</span>ダッシュボード</a></li>
                    <li><a href="{{ route('mypage') }}" class="{{ trim($__env->yieldContent('page')) === 'mypage' ? 'bg-brand-bg text-brand font-semibold' : 'text-slate-700' }} flex h-11 items-center gap-3 rounded-xl px-3 text-sm"><span class="text-[20px]">♙</span>マイページ</a></li>
                    <li><a href="{{ route('companies.index') }}" class="{{ trim($__env->yieldContent('page')) === 'companies' || trim($__env->yieldContent('page')) === 'company-create' ? 'bg-brand-bg text-brand font-semibold' : 'text-slate-700' }} flex h-11 items-center gap-3 rounded-xl px-3 text-sm"><span class="text-[20px]">▦</span>企業一覧画面</a></li>
                    <li><a href="{{ route('entry-sheets.create') }}" class="{{ trim($__env->yieldContent('page')) === 'entry-sheet' ? 'bg-brand-bg text-brand font-semibold' : 'text-slate-700' }} flex h-11 items-center gap-3 rounded-xl px-3 text-sm"><span class="text-[20px]">✎</span>ES作成</a></li>
                    <li><a href="{{ route('calendar') }}" class="{{ trim($__env->yieldContent('page')) === 'calendar' ? 'bg-brand-bg text-brand font-semibold' : 'text-slate-700' }} flex h-11 items-center gap-3 rounded-xl px-3 text-sm"><span class="text-[20px]">▢</span>カレンダー画面</a></li>
                    <li><a href="{{ route('tasks.index') }}" class="{{ trim($__env->yieldContent('page')) === 'tasks' ? 'bg-brand-bg text-brand font-semibold' : 'text-slate-700' }} flex h-11 items-center gap-3 rounded-xl px-3 text-sm"><span class="text-[20px]">☑</span>タスク一覧</a></li>
                    <li><a href="{{ route('settings') }}" class="{{ trim($__env->yieldContent('page')) === 'settings' ? 'bg-brand-bg text-brand font-semibold' : 'text-slate-700' }} flex h-11 items-center gap-3 rounded-xl px-3 text-sm"><span class="text-[20px]">⚙</span>設定</a></li>
                </ul>
            </nav>
        </aside>
        <main class="ml-[208px] min-h-screen px-7 py-6">
            @yield('content')
        </main>
    </div>
</body>
</html>
