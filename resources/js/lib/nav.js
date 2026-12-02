import { supabase } from './supabase.js';

// 共通ナビの下の部分（resources/views/layouts/app.blade.php）。
// メールアドレスは Blade に埋め込まず、ログインの情報から入れる（決定13）。
// ログアウトはこの端末だけでサインアウトし（3.4 セキュリティ設計 1-8）、
// 履歴を残さずにログイン画面へ移る（同 9-3）。
export function setupNav(session) {
    const email = document.getElementById('nav-user-email');
    if (email) {
        email.textContent = session?.user?.email ?? '';
        email.title = email.textContent;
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
