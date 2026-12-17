import { supabase } from '../lib/supabase.js';
import { api } from '../lib/api.js';

// No.10 設定（画面詳細設計書「認証・ホーム・設定」v0.3 第8章）。
// メールアドレス・パスワードの変更は Supabase Auth、LINE 連携は API-36・37、退会は API-38。
// 状態の取得は API-35（/api/v1/me）。
export default async function init() {
    const toast = document.getElementById('settings-toast');
    const showToast = (text) => {
        toast.textContent = text;
        toast.hidden = false;
    };

    // 状態（API-35）が届くまでは「読み込み中」を出す
    document.getElementById('line-status').textContent = '読み込み中…';

    let me;
    try {
        me = await api('/api/v1/me');
    } catch {
        me = null;
    }

    // 体験用アカウントでは、アカウント・LINE連携・退会のカードを出さない
    if (me?.is_demo) {
        document.getElementById('demo-banner').hidden = false;
        document.getElementById('account-card').hidden = true;
        document.getElementById('line-card').hidden = true;
        document.getElementById('withdraw-card').hidden = true;
        return;
    }

    // ---- LINE連携の状態 ----
    const lineStatus = document.getElementById('line-status');
    const linkCodeBtn = document.getElementById('btn-link-code');
    const unlinkBtn = document.getElementById('btn-unlink');
    const addFriend = document.getElementById('line-add-friend');
    function renderLineState() {
        if (!me) {
            // 状態が取れなかったときは「未連携」とは表示しない
            lineStatus.textContent = '取得できませんでした。時間をおいて再度開いてください';
            linkCodeBtn.disabled = true;
            unlinkBtn.hidden = true;
            return;
        }
        if (me?.line_linked) {
            lineStatus.textContent = '連携済み';
            linkCodeBtn.hidden = true;
            unlinkBtn.hidden = false;
            unlinkBtn.disabled = false;
            // 連携済みなら、友だち追加の入口は出さない
            addFriend.hidden = true;
        } else {
            lineStatus.textContent = '未連携';
            linkCodeBtn.hidden = false;
            // 連携前は、解除ボタンを出さない
            unlinkBtn.hidden = true;
            addFriend.hidden = false;
        }
        if (me?.line_digest_suspended) {
            document.getElementById('line-suspension-notice').hidden = false;
        }
    }
    renderLineState();

    // ---- メールアドレスの変更 ----
    const emailForm = document.getElementById('email-form');
    const emailError = document.getElementById('email-error');
    document.getElementById('btn-change-email')?.addEventListener('click', () => {
        emailForm.hidden = false;
    });
    emailForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        emailError.hidden = true;
        document.getElementById('email-notice').hidden = true;
        const submit = emailForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            const { error } = await supabase.auth.updateUser(
                { email: e.target.email.value.trim() },
                // 確認メールの URL を押した後は、自前の設定画面へ戻す（決定22）。
                { emailRedirectTo: `${location.origin}/settings` },
            );
            if (error) {
                emailError.textContent = '確認メールを送信できませんでした。時間をおいて再度お試しください';
                emailError.hidden = false;
            } else {
                document.getElementById('email-notice').hidden = false;
            }
        } finally {
            submit.disabled = false;
        }
    });

    // ---- パスワードの変更（現在のパスワードを検証してから更新する） ----
    const pwForm = document.getElementById('password-form');
    const pwError = document.getElementById('password-error');
    document.getElementById('btn-change-password')?.addEventListener('click', () => {
        pwForm.hidden = false;
    });
    pwForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        pwError.hidden = true;
        const current = e.target.elements.namedItem('current-password').value;
        const password = e.target.elements.namedItem('password').value;
        const confirm = e.target.elements.namedItem('password-confirm').value;
        const fail = (text) => {
            pwError.textContent = text;
            pwError.hidden = false;
        };
        if (!/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/.test(password)) {
            return fail('パスワードは8文字以上で、英大文字・英小文字・数字をすべて含めてください');
        }
        if (password !== confirm) return fail('新しいパスワードが一致しません');

        const submit = pwForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            const { data: userData } = await supabase.auth.getUser();
            const email = userData?.user?.email;
            const { error: verifyError } = await supabase.auth.signInWithPassword({
                email,
                password: current,
            });
            if (verifyError) return fail('現在のパスワードが正しくありません');
            const { error } = await supabase.auth.updateUser({ password });
            if (error) return fail('パスワードを変更できませんでした。時間をおいて再度お試しください');
            pwForm.reset();
            showToast('パスワードを変更しました');
            return undefined;
        } finally {
            submit.disabled = false;
        }
    });

    // ---- LINE 連携コードの発行（API-36。有効期限10分・1回だけ使える） ----
    linkCodeBtn?.addEventListener('click', async () => {
        linkCodeBtn.disabled = true;
        try {
            const data = await api('/api/v1/line/link-code', { method: 'POST' });
            document.getElementById('link-code').textContent = data?.code ?? '';
            document.getElementById('link-code-display').hidden = false;
        } catch (err) {
            showToast(err?.body?.detail ?? '連携コードを発行できませんでした');
        } finally {
            linkCodeBtn.disabled = false;
        }
    });

    // ---- LINE 連携の解除（API-37） ----
    unlinkBtn?.addEventListener('click', async () => {
        unlinkBtn.disabled = true;
        try {
            await api('/api/v1/line/link', { method: 'DELETE' });
            me.line_linked = false;
            document.getElementById('link-code-display').hidden = true;
            renderLineState();
            showToast('LINE連携を解除しました');
        } catch {
            showToast('連携を解除できませんでした。時間をおいて再度お試しください');
            unlinkBtn.disabled = false;
        }
    });

    // ---- 退会（API-38。確認ダイアログで同意したときだけ実行する） ----
    document.getElementById('btn-delete-account')?.addEventListener('click', async () => {
        const agreed = window.confirm(
            '退会すると登録データはすぐに削除され、元に戻せません。バックアップの中には最大30日間残ります。退会しますか？',
        );
        if (!agreed) return;
        try {
            await api('/api/v1/account', { method: 'DELETE' });
        } catch {
            showToast('退会できませんでした。時間をおいて再度お試しください');
            return;
        }
        await supabase.auth.signOut({ scope: 'local' });
        location.href = '/login';
    });
}
