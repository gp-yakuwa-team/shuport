import { supabase, authRedirectType, authRedirectError } from '../lib/supabase.js';

// No.12 新しいパスワードの設定（詳細設計書 v6 第4章、画面詳細設計書 v0.3 6章）。
// 再設定メールのリンクから来ると、Supabase が復旧用のセッションを自動で作る。
// 文言は基本設計書 v16 4.5 を優先し、4.5 に無いものは画面詳細設計書 v0.3 による。

// パスワード規則：8文字以上で、英大文字・英小文字・数字をすべて含む（要件定義書 v18 受入⑭）
function meetsPasswordRule(password) {
    return [...password].length >= 8 && /[A-Z]/.test(password) && /[a-z]/.test(password) && /[0-9]/.test(password);
}

const RULE_MESSAGE = 'パスワードは8文字以上で、英大文字・英小文字・数字をすべて含めてください';

export default async function init() {
    const form = document.getElementById('reset-form');
    const errorBox = document.getElementById('form-error');
    const submitButton = document.getElementById('reset-submit');
    if (!form || !supabase) return;

    // 再設定メールのリンクから開いたときだけフォームを出す。リンクが無効・期限切れのとき、
    // リンクを経ずに直接開いたとき（ログイン中を含む）は、無効なリンクの表示にする
    const { data } = await supabase.auth.getSession();
    if (authRedirectError || authRedirectType !== 'recovery' || !data.session) {
        document.getElementById('reset-invalid').hidden = false;
        return;
    }
    form.hidden = false;

    const setFieldError = (name, text) => {
        const box = document.getElementById(`${name}-error`);
        box.textContent = text ?? '';
        box.hidden = !text;
        form[name].setAttribute('aria-invalid', text ? 'true' : 'false');
    };

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        errorBox.hidden = true;

        // 入力内容は残したまま、欄の直下にエラーを出す
        const password = form.password.value;
        const confirmation = form.password_confirmation.value;
        let passwordError = null;
        if (password === '') {
            passwordError = '新しいパスワードを入力してください';
        } else if (!meetsPasswordRule(password)) {
            passwordError = RULE_MESSAGE;
        }
        let confirmationError = null;
        if (confirmation === '') {
            confirmationError = '新しいパスワード（確認）を入力してください';
        } else if (password !== '' && confirmation !== password) {
            confirmationError = 'パスワードが一致しません';
        }
        setFieldError('password', passwordError);
        setFieldError('password_confirmation', confirmationError);
        if (passwordError || confirmationError) return;

        submitButton.disabled = true;
        const { error } = await supabase.auth.updateUser({ password });
        if (error) {
            if (error.code === 'weak_password') {
                setFieldError('password', RULE_MESSAGE);
            } else {
                errorBox.textContent = 'パスワードを変更できませんでした。リンクの有効期限が切れている可能性があります';
                errorBox.hidden = false;
            }
            submitButton.disabled = false;
            return;
        }
        // この時点ではログイン状態にしない。新しいパスワードでログインし直してもらう
        await supabase.auth.signOut({ scope: 'local' });
        location.href = '/login?reason=password-changed';
    });
}
