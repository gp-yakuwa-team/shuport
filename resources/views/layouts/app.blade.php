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
<body data-page="@yield('page')" class="font-base">
    {{-- 共通レイアウト（基本設計書 v17 4.2）。
         ログイン状態の確認は画面の処理（supabase-js）で行い、未ログインなら
         ログイン画面へ移す（3.4 セキュリティ設計 1-3）。
         利用者のデータは埋め込まず、表示後に API で取得する（決定13）。
         共通ナビには ES作成・編集（No.7）も置く（2026-12-01 の決定変更で、
         当初の「置かない」から変更。リーダー承諾済み）。 --}}
    <div class="min-h-screen bg-bg-page text-text-primary">
        <aside class="fixed inset-y-0 left-0 z-20 hidden w-sidebar-width border-r border-border bg-bg-surface md:flex md:flex-col">
            <a href="{{ route('dashboard') }}" class="flex h-16 items-center gap-space-3 px-space-4 font-bold text-navy">
                <span class="flex h-8 w-8 items-center justify-center rounded-full text-brand">
                    <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="M8 13l2-5 6 3-2 5-6-3z"></path>
                    </svg>
                </span>
                <span class="text-subheading">ShuPort</span>
            </a>
            <nav class="flex-1" aria-label="メインナビゲーション">
                <ul class="mt-space-4 space-y-space-2 px-space-4">
                    <li><a href="{{ route('dashboard') }}" class="{{ trim($__env->yieldContent('page')) === 'dashboard' ? 'bg-selected-bg font-bold text-brand-main' : 'text-text-secondary' }} flex h-12 items-center gap-space-3 rounded-lg px-space-3 text-body hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"><span class="flex h-8 w-8 items-center justify-center rounded-md bg-bg-page" aria-hidden="true">▦</span>ホーム画面</a></li>
                    <li><a href="{{ route('mypage') }}" class="{{ trim($__env->yieldContent('page')) === 'mypage' ? 'bg-selected-bg font-bold text-brand-main' : 'text-text-secondary' }} flex h-12 items-center gap-space-3 rounded-lg px-space-3 text-body hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"><span class="flex h-8 w-8 items-center justify-center rounded-md bg-bg-surface" aria-hidden="true">♙</span>マイページ</a></li>
                    <li><a href="{{ route('companies.index') }}" class="{{ trim($__env->yieldContent('page')) === 'companies' || trim($__env->yieldContent('page')) === 'company-create' ? 'bg-selected-bg font-bold text-brand-main' : 'text-text-secondary' }} flex h-12 items-center gap-space-3 rounded-lg px-space-3 text-body hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"><span class="flex h-8 w-8 items-center justify-center rounded-md bg-bg-page" aria-hidden="true">▤</span>企業一覧画面</a></li>
                    <li><a href="{{ route('entry-sheets.create') }}" class="{{ trim($__env->yieldContent('page')) === 'entry-sheet' ? 'bg-selected-bg font-bold text-brand-main' : 'text-text-secondary' }} flex h-12 items-center gap-space-3 rounded-lg px-space-3 text-body hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"><span class="flex h-8 w-8 items-center justify-center rounded-md bg-bg-page" aria-hidden="true">✎</span>ES作成</a></li>
                    <li><a href="{{ route('calendar') }}" class="{{ trim($__env->yieldContent('page')) === 'calendar' ? 'bg-selected-bg font-bold text-brand-main' : 'text-text-secondary' }} flex h-12 items-center gap-space-3 rounded-lg px-space-3 text-body hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"><span class="flex h-8 w-8 items-center justify-center rounded-md bg-bg-page" aria-hidden="true">▢</span>カレンダー画面</a></li>
                    <li><a href="{{ route('tasks.index') }}" class="{{ trim($__env->yieldContent('page')) === 'tasks' ? 'bg-selected-bg font-bold text-brand-main' : 'text-text-secondary' }} flex h-12 items-center gap-space-3 rounded-lg px-space-3 text-body hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"><span class="flex h-8 w-8 items-center justify-center rounded-md bg-bg-page" aria-hidden="true">☑</span>タスク一覧</a></li>
                    <li><a href="{{ route('settings') }}" class="{{ trim($__env->yieldContent('page')) === 'settings' ? 'bg-selected-bg font-bold text-brand-main' : 'text-text-secondary' }} flex h-12 items-center gap-space-3 rounded-lg px-space-3 text-body hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring"><span class="flex h-8 w-8 items-center justify-center rounded-md bg-bg-page" aria-hidden="true">⚙</span>設定</a></li>
                </ul>
            </nav>
        </aside>
        <nav class="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-bg-surface md:hidden" aria-label="メインナビゲーション">
            <ul class="flex min-h-16 overflow-x-auto">
                <li class="min-w-16 flex-1"><a href="{{ route('dashboard') }}" class="{{ trim($__env->yieldContent('page')) === 'dashboard' ? 'text-brand-main' : 'text-text-muted' }} flex h-full min-h-16 flex-col items-center justify-center gap-1 text-caption"><span aria-hidden="true">▦</span><span>ホーム</span></a></li>
                <li class="min-w-16 flex-1"><a href="{{ route('mypage') }}" class="{{ trim($__env->yieldContent('page')) === 'mypage' ? 'text-brand-main' : 'text-text-muted' }} flex h-full min-h-16 flex-col items-center justify-center gap-1 text-caption"><span aria-hidden="true">♙</span><span>マイページ</span></a></li>
                <li class="min-w-16 flex-1"><a href="{{ route('companies.index') }}" class="{{ trim($__env->yieldContent('page')) === 'companies' || trim($__env->yieldContent('page')) === 'company-create' ? 'text-brand-main' : 'text-text-muted' }} flex h-full min-h-16 flex-col items-center justify-center gap-1 text-caption"><span aria-hidden="true">▤</span><span>企業一覧</span></a></li>
                <li class="min-w-16 flex-1"><a href="{{ route('entry-sheets.create') }}" class="{{ trim($__env->yieldContent('page')) === 'entry-sheet' ? 'text-brand-main' : 'text-text-muted' }} flex h-full min-h-16 flex-col items-center justify-center gap-1 text-caption"><span aria-hidden="true">✎</span><span>ES作成</span></a></li>
                <li class="min-w-16 flex-1"><a href="{{ route('calendar') }}" class="{{ trim($__env->yieldContent('page')) === 'calendar' ? 'text-brand-main' : 'text-text-muted' }} flex h-full min-h-16 flex-col items-center justify-center gap-1 text-caption"><span aria-hidden="true">▢</span><span>カレンダー</span></a></li>
                <li class="min-w-16 flex-1"><a href="{{ route('tasks.index') }}" class="{{ trim($__env->yieldContent('page')) === 'tasks' ? 'text-brand-main' : 'text-text-muted' }} flex h-full min-h-16 flex-col items-center justify-center gap-1 text-caption"><span aria-hidden="true">☑</span><span>タスク</span></a></li>
                <li class="min-w-16 flex-1"><a href="{{ route('settings') }}" class="{{ trim($__env->yieldContent('page')) === 'settings' ? 'text-brand-main' : 'text-text-muted' }} flex h-full min-h-16 flex-col items-center justify-center gap-1 text-caption"><span aria-hidden="true">⚙</span><span>設定</span></a></li>
            </ul>
        </nav>
        <main class="min-h-screen min-w-0 px-space-4 pb-20 pt-space-4 md:ml-sidebar-width md:px-space-8 md:py-space-6">
            @yield('content')
        </main>
    </div>
</body>
</html>
