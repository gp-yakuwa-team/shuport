import { api } from '../lib/api.js';
import { COMPANY_CREATE_NOTICE_KEY, INDUSTRIES } from '../lib/constants.js';
import { queueToast, showToast } from '../lib/feedback.js';

// 上限（API定義書 v18 6.3）。文字数はコードポイントで数える（v0.2 第2章）
const NAME_MAX = 100;
const JOB_INFO_MAX = 5000;
const countPoints = (text) => [...text].length;

// No.6 企業追加（画面詳細設計書「企業追加・ES作成・帳票」v0.2 第3章）。
// 業界の候補は API-17（同期）、登録は API-07。登録すると企業研究（BG-01）が始まる。
export default function init() {
    const form = document.getElementById('company-form');
    const nameInput = document.getElementById('company-name');
    const industry = document.getElementById('industry');
    const message = document.getElementById('form-message');
    const loading = document.getElementById('industry-loading');
    const jobInfo = document.getElementById('job-info-text');
    const jobInfoCount = document.getElementById('job-info-count');
    const fieldErrors = {
        name: document.getElementById('company-name-error'),
        industry: document.getElementById('industry-error'),
        job_description: document.getElementById('job-info-error'),
    };
    // 業界の選択肢（「選択してください」と17区分）は Blade に書いてある。
    // 初期値は未選択（v0.2 3.4）。AI の候補が入るか、利用者が選ぶまで空欄。

    // 募集要項・企業情報の文字数（コードポイントで数える）
    jobInfo?.addEventListener('input', () => {
        jobInfoCount.textContent = String([...jobInfo.value].length);
    });

    function showFieldError(key, text) {
        const box = fieldErrors[key];
        if (!box) return;
        box.textContent = text ?? '';
        box.hidden = !text;
    }

    // 業界の候補（API-17）: 企業名を入れ終わったときに聞く。
    // 業界が空欄か、前回の候補のまま変わっていないときだけ聞き、同じ企業名では聞き直さない。
    // 失敗・時間切れ（15秒）のときは表示を変えない（v0.2 3.3）。
    // 問い合わせ中は「業界の候補を確認しています」を出す（表示は最大2秒。v0.2 3.2）。
    let suggestedIndustry = '';
    let lastQueriedName = '';
    nameInput?.addEventListener('blur', async () => {
        const name = nameInput.value.trim();
        if (!name || name === lastQueriedName) return;
        if (industry.value && industry.value !== suggestedIndustry) return;
        lastQueriedName = name;
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 15000);
        loading.hidden = false;
        const loadingTimer = setTimeout(() => {
            loading.hidden = true;
        }, 2000);
        try {
            const data = await api('/api/v1/companies/industry-suggestion', {
                method: 'POST',
                body: { company_name: name },
                signal: controller.signal,
            });
            if (data?.industry && INDUSTRIES.includes(data.industry)) {
                industry.value = data.industry;
                suggestedIndustry = data.industry;
            }
        } catch {
            // 候補が取れなくても、手で選べるので続ける
        } finally {
            clearTimeout(timer);
            clearTimeout(loadingTimer);
            loading.hidden = true;
        }
    });

    function showMessage(html) {
        message.innerHTML = html;
        message.hidden = false;
    }

    // 送信前の入力チェック。エラーは項目の直下に出す（v0.2 3.5、基本設計書 4.5 No.8・No.10）
    function validate() {
        let valid = true;
        const name = nameInput.value.trim();
        if (name === '') {
            showFieldError('name', '企業名を入力してください');
            valid = false;
        } else if (countPoints(name) > NAME_MAX) {
            showFieldError('name', '100文字以内で入力してください');
            valid = false;
        }
        if (!industry.value) {
            showFieldError('industry', '業界を入力してください');
            valid = false;
        }
        if (countPoints(jobInfo.value.replace(/\r\n/g, '\n')) > JOB_INFO_MAX) {
            showFieldError('job_description', '5,000文字以内で入力してください');
            valid = false;
        }
        return valid;
    }

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const action = e.submitter?.value; // register / register-and-es
        Object.keys(fieldErrors).forEach((key) => showFieldError(key, null));
        message.hidden = true;
        if (!validate()) return;
        // 送信中は両ボタンを無効化する（v0.2 3.4）
        const buttons = form.querySelectorAll('button[type="submit"]');
        buttons.forEach((b) => {
            b.disabled = true;
        });
        let data;
        try {
            // 項目名は API定義書 v18 6.3（name / industry / job_description）
            data = await api('/api/v1/companies', {
                method: 'POST',
                body: {
                    name: nameInput.value.trim(),
                    industry: industry.value,
                    job_description: jobInfo.value,
                },
            });
        } catch (err) {
            buttons.forEach((b) => {
                b.disabled = false;
            });
            if (err.status === 409) {
                // 二重登録（6.3）。応答の company_id で、登録済みの企業を No.5 の M1 で開く（v0.2 3.4）
                const existingId = err.body?.company_id;
                const href = existingId ? `/companies?company_id=${encodeURIComponent(existingId)}` : '/companies';
                showMessage(`${err.message} <a href="${href}" class="font-bold underline">登録済みの企業を開く</a>`);
            } else if (err.status === 422 && err.errors) {
                // 入力エラーは項目の直下に表示する（v0.2 3.4）
                let shown = false;
                Object.entries(err.errors).forEach(([key, messages]) => {
                    if (fieldErrors[key] && messages?.[0]) {
                        showFieldError(key, messages[0]);
                        shown = true;
                    }
                });
                if (!shown) showMessage(Object.values(err.errors).flat()[0] ?? err.message);
            } else {
                showMessage(err.message || '登録できませんでした');
            }
            return;
        }
        // 企業研究の上限で研究を始めなかった場合、「登録してESを作成」なら
        // No.7 を開いてから、API が返す文言を表示する（v0.2 3.4）
        if (data?.research_job_status === 'limit_reached' && action === 'register-and-es') {
            try {
                sessionStorage.setItem(COMPANY_CREATE_NOTICE_KEY, data.message ?? '');
            } catch {
                // 保存できない環境では、案内を出さずに No.7 を開く
            }
            // 登録できたことは、移った先の画面のトーストで知らせる（2026年12月15日 決定）
            queueToast('企業を登録しました');
            location.href = `/entry-sheets/new?company_id=${data.company_id}`;
            return;
        }
        // 研究を始めなかった場合（本日の上限・メインAI不可）は、
        // API が返す文言を出してこの画面に留まる（v0.2 3.4）
        if (
            data?.research_job_status === 'limit_reached' ||
            data?.research_job_status === 'skipped_ai_unavailable'
        ) {
            // 登録はできているので、トーストでも知らせる（2026年12月15日 決定）
            showToast('企業を登録しました');
            showMessage(`${data.message ?? ''} <a href="/companies" class="font-bold underline">企業一覧を開く</a>`);
            buttons.forEach((b) => {
                b.disabled = false;
            });
            return;
        }
        // 登録できたことは、移った先の画面のトーストで知らせる（2026年12月15日 決定）
        queueToast('企業を登録しました');
        if (action === 'register-and-es') {
            location.href = `/entry-sheets/new?company_id=${data.company_id}`;
        } else {
            // 登録した企業の詳細（M1）を企業一覧側で開く（画面詳細 v0.4 4.3）
            location.href = `/companies?company_id=${data.company_id}`;
        }
    });
}
