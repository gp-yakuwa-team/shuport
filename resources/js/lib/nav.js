import { supabase } from './supabase.js';

// ヘッダーのアカウントとログアウト（resources/views/layouts/app.blade.php）。
// メールアドレスは Blade に埋め込まず、ログインの情報から入れる（決定13）。
// 利用者の名前は持っていないので、頭文字はメールアドレスの1文字目を大文字にして出す（2026-12-18 の共通レイアウトの指示書）。
// ログアウトはこの端末だけでサインアウトし（3.4 セキュリティ設計 1-8）、
// 履歴を残さずにログイン画面へ移る（同 9-3）。
export function setupNav(session) {
    const email = document.getElementById('nav-user-email');
    if (email) {
        email.textContent = session?.user?.email ?? '';
        email.title = email.textContent;
    }
    const initial = document.getElementById('nav-user-initial');
    if (initial) {
        initial.textContent = (session?.user?.email ?? '').charAt(0).toUpperCase();
    }

    const logout = document.getElementById('nav-logout');
    logout?.addEventListener('click', async () => {
        logout.disabled = true;
        try {
            await supabase?.auth.signOut({ scope: 'local' });
        } finally {
            location.replace('/login');
        }
    });
}
