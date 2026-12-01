import { supabase } from '../lib/supabase.js';

// No.11 パスワード再設定の申請（詳細設計書 v6 第4章、画面詳細設計書 v0.3 5章）。
// Supabase Auth のメール送信を使う。登録の有無は明かさない（登録が無いときは、メールは送られない）。
// 文言は基本設計書 v16 4.5 を優先し、4.5 に無いものは画面詳細設計書 v0.3 による。

// 送信後にボタンを止めておく時間（同一ユーザーへは60秒に1回まで、の制限に合わせる。〔案〕）
const RESEND_WAIT_MS = 60 * 1000;

export default function init() {
    const form = document.getElementById('forgot-form');
    const errorBox = document.getElementById('form-error');
    const submitButton = document.getElementById('forgot-submit');
    const complete = document.getElementById('forgot-complete');

    const setEmailError = (text) => {
        const box = document.getElementById('email-error');
        box.textContent = text ?? '';
        box.hidden = !text;
        form.email.setAttribute('aria-invalid', text ? 'true' : 'false');
    };
    // 送信完了の表示。連続送信を防ぐため、ボタンを60秒間押せないようにする
    const showComplete = () => {
        complete.hidden = false;
        submitButton.disabled = true;
        setTimeout(() => {
            submitButton.disabled = false;
        }, RESEND_WAIT_MS);
    };

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        errorBox.hidden = true;
        complete.hidden = true;

        // メールアドレスは前後の空白を除いて送る
        form.email.value = form.email.value.trim();
        const email = form.email.value;
        let emailError = null;
        if (email === '') {
            emailError = 'メールアドレスを入力してください';
        } else if (form.email.validity.typeMismatch) {
            emailError = 'メールアドレスの形式を確認してください';
        }
        setEmailError(emailError);
        if (emailError) return;

        submitButton.disabled = true;
        const { error } = await supabase.auth.resetPasswordForEmail(email, {
            redirectTo: `${location.origin}/password/reset`,
        });
        if (!error) {
            showComplete();
            return;
        }
        // 同一ユーザーへの60秒の制限は、送信完了と同じ表示にする（制限の有無を外から判別できないようにする）。
        // Supabase は、この制限を「〜秒後に」と秒数を示すメッセージで返す
        if (error.code === 'over_email_send_rate_limit' && /seconds/i.test(error.message ?? '')) {
            showComplete();
            return;
        }
        // IP 単位の上限（5分に30回）・メール送信の上限（1時間に30通）。
        // それ以外の失敗（通信の失敗など）は文言の定めが無いため、同じ文言にする
        errorBox.textContent = '時間をおいて再度お試しください';
        errorBox.hidden = false;
        submitButton.disabled = false;
    });
}
