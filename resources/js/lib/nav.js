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

    // ログアウトする前に、確認のダイアログを出す（2026-12-18 の指示）。「ログアウト」を押したときだけ進む。
    // Esc キーでは returnValue が変わらないので、開く前に空にしておく
    const logout = document.getElementById('nav-logout');
    const dialog = document.getElementById('logout-dialog');
    logout?.addEventListener('click', () => {
        dialog.returnValue = '';
        dialog.showModal();
    });
    dialog?.addEventListener('close', async () => {
        if (dialog.returnValue !== 'logout') return;
        logout.disabled = true;
        try {
            await supabase?.auth.signOut({ scope: 'local' });
        } finally {
            location.replace('/login');
        }
    });

    // スマホの下部タブの「その他」メニュー（layouts/app.blade.php）。タスク一覧・マイページ・設定へのリンクを出す。
    // 閉じるのは、もう一度押したとき・メニューの外を押したとき・Esc キーのとき
    const moreButton = document.getElementById('app-tab-more-button');
    const moreMenu = document.getElementById('app-tab-more-menu');
    if (moreButton && moreMenu) {
        const closeMore = () => {
            moreMenu.hidden = true;
            moreButton.setAttribute('aria-expanded', 'false');
        };
        moreButton.addEventListener('click', () => {
            const willOpen = moreMenu.hidden;
            moreMenu.hidden = !willOpen;
            moreButton.setAttribute('aria-expanded', String(willOpen));
        });
        document.addEventListener('click', (event) => {
            if (!moreMenu.hidden && !event.target.closest('.app-tab-more')) {
                closeMore();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !moreMenu.hidden) {
                closeMore();
                moreButton.focus();
            }
        });
    }
}
