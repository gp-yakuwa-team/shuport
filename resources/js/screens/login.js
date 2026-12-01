import { supabase, authRedirectType } from '../lib/supabase.js';

// No.1 ログイン（詳細設計書 v6 第4章、画面詳細設計書 v0.3 3章）。
// ログインは Supabase Auth を直接呼ぶ（API定義書 v18 6.2）。ShuPort の API は呼ばない。
// 文言は基本設計書 v16 4.5 を優先し、4.5 に無いものは画面詳細設計書 v0.3 による。
export default async function init() {
    const params = new URLSearchParams(location.search);
    const notice = document.getElementById('login-notice');
    if (notice && params.get('reason') === 'inactive') {
        notice.textContent = 'しばらく操作がなかったため、ログアウトしました';
        notice.hidden = false;
    }
    if (notice && params.get('reason') === 'password-changed') {
        notice.textContent = 'パスワードを変更しました。新しいパスワードでログインしてください';
        notice.hidden = false;
    }

    // 体験用ログイン枠は、開催期間の中だけ Blade が出力する。そのうえで、
    // URL に demo=1 があるとき（展示会の QR コードから開いたとき）だけ表示する。
    const demoLogin = document.getElementById('demo-login');
    if (demoLogin && params.get('demo') === '1') {
        demoLogin.hidden = false;
    }

    const form = document.getElementById('login-form');
    const errorBox = document.getElementById('form-error');
    const submitButton = document.getElementById('login-submit');
    const demoButton = document.getElementById('demo-login-button');

    // 送信中は、ログインボタンと体験用ボタンを押せないようにする（二重送信の防止）
    const setSending = (sending) => {
        if (submitButton) submitButton.disabled = sending;
        if (demoButton) demoButton.disabled = sending;
    };
    const showError = (text) => {
        errorBox.textContent = text;
        errorBox.hidden = false;
    };
    const setFieldError = (name, text) => {
        const input = form[name];
        const box = document.getElementById(`${name}-error`);
        box.textContent = text ?? '';
        box.hidden = !text;
        input.setAttribute('aria-invalid', text ? 'true' : 'false');
    };

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        errorBox.hidden = true;

        // メールアドレスは前後の空白を除いて送る。パスワードは規則を確かめない（認証の結果だけで判定）
        form.email.value = form.email.value.trim();
        const email = form.email.value;
        const password = form.password.value;
        let emailError = null;
        if (email === '') {
            emailError = 'メールアドレスを入力してください';
        } else if (form.email.validity.typeMismatch) {
            emailError = 'メールアドレスの形式を確認してください';
        }
        const passwordError = password === '' ? 'パスワードを入力してください' : null;
        setFieldError('email', emailError);
        setFieldError('password', passwordError);
        if (emailError || passwordError) return;

        setSending(true);
        const { error } = await supabase.auth.signInWithPassword({ email, password });
        if (error) {
            // メールアドレスは残し、パスワードは空にする
            form.password.value = '';
            if (error.status === 429) {
                showError('時間をおいて再度お試しください');
            } else if (error.code === 'email_not_confirmed') {
                showError('メールアドレスの確認が完了していません。確認メールのリンクを開いてください');
            } else {
                // どの項目が違うかは明かさない
                showError('メールアドレスまたはパスワードが正しくありません');
            }
            setSending(false);
            return;
        }
        // 保護対象の画面から来た場合も、戻り先はホーム（No.3）にそろえる
        location.href = '/dashboard';
    });

    demoButton?.addEventListener('click', async () => {
        errorBox.hidden = true;
        setSending(true);
        try {
            // API-39 は認証の対象外なので、Authorization ヘッダーは付けない（詳細設計書 v6 付録A）
            const res = await fetch('/api/v1/demo/login', {
                method: 'POST',
                headers: { Accept: 'application/json' },
            });
            const json = await res.json().catch(() => null);
            if (!res.ok || !json?.data) {
                const err = new Error(`HTTP ${res.status}`);
                err.status = res.status;
                throw err;
            }
            const { error } = await supabase.auth.setSession({
                access_token: json.data.access_token,
                refresh_token: json.data.refresh_token,
            });
            if (error) throw error;
            location.href = '/dashboard';
        } catch (err) {
            showError(
                err.status === 429
                    ? '時間をおいて再度お試しください'
                    : '体験用ログインを利用できません。開催期間を確認してください',
            );
            setSending(false);
        }
    });

    // 確認メールのリンクから戻ってきたとき（No.2 の登録の続き）。
    // リンクで自動にできたセッションはこの端末から外し、利用者が自分でログインする形にする
    // （2026-11-30 確認）。フォームの処理を付けた後に行う。
    if (authRedirectType === 'signup' && supabase) {
        if (notice) {
            notice.textContent = 'メールアドレスの確認が完了しました';
            notice.hidden = false;
        }
        await supabase.auth.signOut({ scope: 'local' });
    }
}
