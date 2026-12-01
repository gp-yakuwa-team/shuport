import { supabase } from '../lib/supabase.js';
import { TERMS_VERSION } from '../lib/constants.js';

// No.2 新規登録（画面詳細設計書「認証・ホーム・設定」v0.3 第4章）。
// 登録は Supabase Auth を直接呼ぶ（signUp）。利用者の行は DB のトリガーが作る。
// 年齢確認のチェックは設けない（決定12）。
// 「登録する」を押した時点で、メール形式・パスワード規則・同意を検証し、
// 満たさない項目のエラーを表示する（v0.3 の状態表）。
export default function init() {
    const form = document.getElementById('register-form');
    const errorBox = document.getElementById('form-error');
    const submit = document.getElementById('register-submit');
    const fieldErrors = {
        email: document.getElementById('email-error'),
        password: document.getElementById('password-error'),
        agree: document.getElementById('agree-error'),
    };

    function showFieldError(key, message) {
        const box = fieldErrors[key];
        if (!box) return;
        box.textContent = message ?? '';
        box.hidden = !message;
    }

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        errorBox.hidden = true;
        Object.keys(fieldErrors).forEach((key) => showFieldError(key, null));

        let valid = true;
        const email = form.email.value.trim();
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            showFieldError('email', 'メールアドレスの形式を確認してください');
            valid = false;
        }
        const password = form.password.value;
        if (
            password.length < 8 ||
            !/[A-Z]/.test(password) ||
            !/[a-z]/.test(password) ||
            !/[0-9]/.test(password)
        ) {
            showFieldError(
                'password',
                '8文字以上で、英大文字・英小文字・数字をすべて含めてください',
            );
            valid = false;
        }
        if (!form.agree.checked) {
            showFieldError(
                'agree',
                '利用規約・プライバシーポリシーと外部AIへの送信に同意してください',
            );
            valid = false;
        }
        if (!valid) return;

        // 送信中は「登録する」を無効化する（v0.3 の状態表）
        submit.disabled = true;
        const { error } = await supabase.auth.signUp({
            email,
            password,
            options: {
                // 確認メールの URL を押した後は、自前のログイン画面へ戻す（決定22）。
                emailRedirectTo: `${location.origin}/login`,
                // 同意した規約の版。トリガーが users.terms_version に写し、同意日時はトリガーが入れる。
                // 版が無いと登録そのものが失敗する（DB定義書 v7 users）
                data: { terms_version: TERMS_VERSION },
            },
        });
        submit.disabled = false;
        if (error) {
            // 登録済みのメールアドレスは、登録の有無を示さないよう送信完了と同じ表示にする
            // （アカウントの列挙を防ぐ。v0.3 第4章のメッセージ表）
            if (error.code === 'user_already_exists') {
                form.hidden = true;
                document.getElementById('register-complete').hidden = false;
                return;
            }
            if (error.code === 'over_email_send_rate_limit') {
                errorBox.textContent =
                    '現在メールを送信できません。時間をおいて再度お試しください';
            } else if (error.code === 'over_request_rate_limit' || error.status === 429) {
                errorBox.textContent = '時間をおいて再度お試しください';
            } else {
                errorBox.textContent = '登録できませんでした。入力内容を確認してください';
            }
            errorBox.hidden = false;
            return;
        }
        form.hidden = true;
        document.getElementById('register-complete').hidden = false;
    });
}
