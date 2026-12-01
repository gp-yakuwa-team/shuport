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
<body data-page="@yield('page')" class="min-h-screen bg-brand-bg font-sans text-slate-800 antialiased">
    {{-- 認証画面用レイアウト（共通ナビなし）。
         ログイン・新規登録・パスワード再設定は、画面から Supabase Auth を
         直接呼ぶ（API定義書 v18 6.2）。
         色はデザインボードのパレット（app.css の @theme）に従う。
         ロゴは正式なロゴファイルが来るまでの仮のマーク（SVG）。 --}}
    <main class="mx-auto flex min-h-screen w-full max-w-lg flex-col items-center justify-center px-4 py-10">
        <div class="w-full rounded-2xl border border-blue-100 bg-white px-8 py-10 shadow-lg shadow-blue-100">
            <p class="flex items-center justify-center gap-2 text-2xl font-bold tracking-wide text-navy">
                <svg class="h-8 w-8 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M15.5 8.5l-2 5-5 2 2-5z" fill="currentColor" stroke="none" />
                </svg>
                ShuPort
            </p>
            @yield('content')
        </div>
    </main>
</body>
</html>
