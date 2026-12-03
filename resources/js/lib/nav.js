import { supabase } from './supabase.js';
import { SIDEBAR_STATE_KEY } from './constants.js';

// 共通ナビの折りたたみ（resources/views/layouts/app.blade.php のロゴ「ShuPort」のボタン）。
// 状態は html の data-sidebar に持ち、localStorage に残して画面を移っても保つ。
// 利用者のデータではないため、ログインの情報を待たずに動かす。
export function setupSidebarToggle() {
    const toggle = document.getElementById('nav-toggle');
    if (!toggle) return;
    const root = document.documentElement;

    const apply = (collapsed) => {
        if (collapsed) {
            root.dataset.sidebar = 'collapsed';
        } else {
            delete root.dataset.sidebar;
        }
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.title = collapsed ? 'サイドバーを広げる' : 'サイドバーを折りたたむ';
    };

    apply(root.dataset.sidebar === 'collapsed');

    toggle.addEventListener('click', () => {
        const collapsed = root.dataset.sidebar !== 'collapsed';
        apply(collapsed);
        try {
            if (collapsed) {
                localStorage.setItem(SIDEBAR_STATE_KEY, 'collapsed');
            } else {
                localStorage.removeItem(SIDEBAR_STATE_KEY);
            }
        } catch {
            // 保存できない環境（プライベートブラウズなど）では、この画面の中だけで切り替える
        }
    });
}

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
