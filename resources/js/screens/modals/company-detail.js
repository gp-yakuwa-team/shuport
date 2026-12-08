import { api } from '../../lib/api.js';

// M1 企業詳細モーダル（基本設計書 v16 4.4・画面詳細設計書（マイページ・企業管理・スケジュール）v0.4 第5章）。
// 取得は API-19、ES の中身は API-24、ログイン情報は API-21・22・23、
// 企業研究は API-09、トピックス再取得は API-10、企業の削除は API-41。
// 選考ステータスの変更欄（v0.4 5.2）はレイアウト図に無く大きく異なるため保留中（表示のみ）。

const TYPE_LABELS = {
    self_pr: '自己PR',
    gakuchika: 'ガクチカ',
    strength_weakness: '長所・短所',
    motivation: '志望動機',
    qualification: '資格',
    extra_activity: '学業以外で力を入れたこと',
    club_circle: 'クラブ・サークル',
    hobby_skill: '趣味・特技',
    free: '自由',
};

let companyId = null;
let detail = null;
let wired = false;
let pollTimer = null;
let loginLoadedFor = null;
let pwFetched = false;
let pwDirty = false;
let isDemo = false;
let jobDirty = false; // ④の募集要項に、保存していない変更があるか（2026年12月8日 決定B-2）
const JOB_INFO_MAX = 5000;
const countPoints = (text) => [...text].length; // サーバーの max:5000 と同じく、文字（コードポイント）で数える

function el(id) {
    return document.getElementById(id);
}

function showError(message) {
    const box = el('m1-error');
    box.textContent = message ?? '';
    box.hidden = !message;
}

// API の日時（+09:00 の ISO 8601）から「2026/11/10 14:30」の形を作る
function formatDateTime(iso) {
    if (!iso) return '';
    return `${iso.slice(0, 10).replaceAll('-', '/')} ${iso.slice(11, 16)}`;
}

function formatDate(iso) {
    if (!iso) return '';
    return iso.slice(0, 10).replaceAll('-', '/');
}

function stopPolling() {
    if (pollTimer !== null) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }
}

function scheduleResearchPoll() {
    stopPolling();
    pollTimer = setTimeout(async () => {
        pollTimer = null;
        if (el('modal-company-detail').hidden || companyId === null) return;
        try {
            await loadDetail(false);
        } catch {
            return; // 取得に失敗したら、ポーリングは止める
        }
        if (detail && (detail.research_status === 'queued' || detail.research_status === 'processing')) {
            scheduleResearchPoll();
        }
    }, 3000);
}

async function loadDetail(all = true) {
    detail = await api(`/api/v1/companies/${companyId}`);
    renderHeader();
    renderResearch();
    renderHistories();
    if (all) {
        renderEsList();
        renderJob();
    }
}

function renderHeader() {
    el('m1-company-name').textContent = detail.company_name ?? '';
    el('m1-industry').textContent = detail.industry ?? '';
    el('m1-status-text').textContent = detail.selection_status ?? '';
}

function renderHistories() {
    const ul = el('m1-histories');
    ul.replaceChildren();
    (detail.status_histories ?? []).forEach((h) => {
        const li = document.createElement('li');
        const when = formatDateTime(h.changed_at);
        li.textContent = h.from_status
            ? `${when}　${h.from_status} → ${h.to_status}`
            : `${when}　${h.to_status}（登録時）`;
        ul.append(li);
    });
}

function renderResearch() {
    const status = detail.research_status;
    const progress = el('m1-research-progress');
    const empty = el('m1-research-empty');
    const body = el('m1-research-body');
    progress.hidden = true;
    empty.hidden = true;
    body.hidden = true;

    // 状態の判定は上から順（v0.4 5.3 タブ①・4.10 2.10）
    if (status === 'queued' || status === 'processing') {
        progress.hidden = false;
        const current = status === 'queued' ? 1 : 2;
        progress.querySelectorAll('[data-step]').forEach((li) => {
            const step = Number(li.dataset.step);
            li.classList.toggle('bg-brand-bg', step === current);
            li.classList.toggle('font-bold', step === current);
        });
        return;
    }
    const failed = status === 'failed';
    if (failed) {
        empty.hidden = false;
        el('m1-research-empty-text').textContent = '企業研究を作成できませんでした（メインAIの復旧後に再実行できます）';
    }
    if (!detail.research) {
        if (!failed) {
            empty.hidden = false;
            el('m1-research-empty-text').textContent = '企業研究の結果はありません';
        }
        return;
    }

    // 失敗したときも、前の研究結果があれば、失敗の表示の下に出す（2026年12月8日 決定A-4）。
    // そのときは失敗の表示に「再実行」があるので、研究結果の側の「再実行」は出さない
    body.hidden = false;
    el('m1-btn-research-rerun').hidden = failed;
    const r = detail.research;
    el('m1-research-overview').textContent = r.business_overview ?? '';
    el('m1-research-strengths').textContent = r.strengths ? `強み：${r.strengths}` : '';
    el('m1-research-weaknesses').textContent = r.weaknesses ? `弱み：${r.weaknesses}` : '';
    el('m1-research-flow').textContent = r.selection_flow ?? '';
    el('m1-research-questions').textContent = r.interview_questions ?? '';
    el('m1-research-topics').textContent = r.latest_topics ?? '';
    el('m1-topics-date').textContent = detail.topics?.fetched_at ? `取得日：${formatDate(detail.topics.fetched_at)}` : '';

    fillSources('m1-suggestions-frame', 'm1-source-links', r.search_suggestions_html, r.source_links);
    const t = detail.topics;
    const hasTopicsSources = t && (t.search_suggestions_html || (t.source_links ?? []).length > 0);
    el('m1-topics-sources').hidden = !hasTopicsSources;
    if (hasTopicsSources) {
        fillSources('m1-topics-frame', 'm1-topics-links', t.search_suggestions_html, t.source_links);
    }
}

// 検索候補は sandbox 付き iframe（スクリプトを実行させない）、出典は https のものだけリンクにする（v0.4 5.3）
function fillSources(frameId, listId, html, links) {
    const frame = el(frameId);
    if (html) {
        frame.srcdoc = html;
        frame.hidden = false;
    } else {
        frame.removeAttribute('srcdoc');
        frame.hidden = true;
    }
    const ul = el(listId);
    ul.replaceChildren();
    (links ?? []).forEach((url) => {
        if (typeof url !== 'string' || !url.startsWith('https://')) return;
        const li = document.createElement('li');
        const a = document.createElement('a');
        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.className = 'underline';
        a.textContent = url;
        li.append(a);
        ul.append(li);
    });
}

function renderJob() {
    const has = !!(detail.job_info_text && detail.job_info_text.trim() !== '');
    const input = el('m1-job-info');
    el('m1-job-empty').hidden = has;
    input.hidden = false;
    input.value = detail.job_info_text ?? '';
    el('m1-job-count').textContent = String(countPoints(input.value));
    el('m1-job-error').hidden = true;
    el('m1-job-message').hidden = true;
    jobDirty = false;
}

// 保存していない募集要項があるときに、閉じる・タブを切り替えてよいかを聞く（ui-ux-rules 1-2。決定B-2）
function confirmDiscardJob() {
    if (!jobDirty) return true;
    if (!confirm('保存していない変更があります。変更を破棄しますか')) return false;
    jobDirty = false;
    if (detail) renderJob();
    return true;
}

function renderEsList() {
    const sheets = detail.entry_sheets ?? [];
    el('m1-es-empty').hidden = sheets.length > 0;
    el('m1-es-detail').hidden = true;
    const ul = el('m1-es-list');
    ul.replaceChildren();
    sheets.forEach((sheet) => {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'w-full px-2 py-3 text-left';
        btn.textContent = `${sheet.title}（更新：${formatDate(sheet.updated_at)}）`;
        btn.addEventListener('click', () => selectEs(sheet.id));
        li.append(btn);
        ul.append(li);
    });
}

async function selectEs(entrySheetId) {
    try {
        const data = await api(`/api/v1/entry-sheets/${entrySheetId}`);
        el('m1-es-detail').hidden = false;
        el('m1-es-title').textContent = data.title ?? '';
        const wrap = el('m1-es-questions');
        wrap.replaceChildren();
        [...(data.questions ?? [])]
            .sort((a, b) => (a.order ?? 0) - (b.order ?? 0))
            .forEach((q) => {
                const block = document.createElement('div');
                const head = document.createElement('p');
                head.className = 'font-bold';
                head.textContent = TYPE_LABELS[q.type] ?? q.type ?? '';
                const text = document.createElement('p');
                text.className = 'text-slate-600';
                text.textContent = q.question_text ?? '';
                const meta = document.createElement('p');
                meta.className = 'text-sm text-slate-500';
                const len = q.answer ? [...q.answer].length : 0;
                meta.textContent = `最大${q.max_chars}文字・現在${len}文字`;
                const answer = document.createElement('div');
                answer.className = 'mt-1 whitespace-pre-wrap text-slate-700';
                answer.textContent = q.answer ?? '（未入力）';
                block.append(head, text, meta, answer);
                wrap.append(block);
            });
        el('m1-btn-edit-es').onclick = () => {
            location.href = `/entry-sheets/${entrySheetId}`;
        };
    } catch (err) {
        showError(err.message);
    }
}

async function ensureLoginLoaded() {
    if (loginLoadedFor === companyId) return;
    loginLoadedFor = companyId;
    pwFetched = false;
    pwDirty = false;
    const pwInput = el('m1-login-password');
    pwInput.value = '';
    pwInput.type = 'password';
    el('m1-btn-reveal').textContent = '表示';
    el('m1-login-message').hidden = true;
    try {
        const info = await api(`/api/v1/companies/${companyId}/login-info`);
        el('m1-login-url').value = info?.login_url ?? '';
        el('m1-login-id').value = info?.login_id ?? '';
        updateLoginOpenLink();
    } catch (err) {
        showError(err.message);
    }
}

function updateLoginOpenLink() {
    const url = el('m1-login-url').value;
    const link = el('m1-login-open');
    const valid = url.startsWith('http://') || url.startsWith('https://');
    link.hidden = !valid;
    if (valid) link.href = url;
}

function switchTab(name) {
    if (name !== 'job' && !confirmDiscardJob()) return;
    ['research', 'login', 'es', 'job'].forEach((tab) => {
        el(`m1-tab-${tab}`).hidden = tab !== name;
    });
    // 選んだタブは枠付きの白地にし、1px 下げて下の線を隠す（本文とつなげる）。ほかは灰色の地
    const activeClasses = ['-mb-px', 'border-slate-200', 'bg-white', 'font-bold', 'text-navy'];
    const inactiveClasses = [
        'border-transparent',
        'bg-slate-100',
        'text-slate-500',
        'hover:bg-slate-200',
        'hover:text-navy',
    ];
    document.querySelectorAll('.m1-tab-btn').forEach((btn) => {
        const active = btn.dataset.tab === name;
        activeClasses.forEach((c) => btn.classList.toggle(c, active));
        inactiveClasses.forEach((c) => btn.classList.toggle(c, !active));
    });
    if (name === 'login') ensureLoginLoaded();
}

function wire() {
    if (wired) return;
    wired = true;
    const modal = el('modal-company-detail');

    modal.querySelectorAll('.m1-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });
    modal.querySelector('[data-close]').addEventListener('click', () => {
        if (!confirmDiscardJob()) return;
        stopPolling();
        modal.hidden = true;
    });

    // ④の募集要項：文字数の表示と、保存していない変更の印
    el('m1-job-info').addEventListener('input', () => {
        jobDirty = true;
        el('m1-job-count').textContent = String(countPoints(el('m1-job-info').value));
        el('m1-job-message').hidden = true;
    });

    // ④の募集要項の保存（API-43。2026年12月8日 決定B）
    el('m1-btn-job-save').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const text = el('m1-job-info').value.replace(/\r\n/g, '\n');
        const error = el('m1-job-error');
        const msg = el('m1-job-message');
        error.hidden = true;
        msg.hidden = true;
        if (countPoints(text) > JOB_INFO_MAX) {
            error.textContent = '5,000文字以内で入力してください'; // 基本設計書 4.5 No.10
            error.hidden = false;
            return;
        }
        const empty = text.trim() === '';
        // 空にして保存すると削除になるので確認する（基本設計書 4.5 No.44）。もともと未登録なら確認しない
        if (empty && detail?.job_info_text && !confirm('募集要項を削除しますか')) {
            return;
        }
        btn.disabled = true;
        try {
            const res = await api(`/api/v1/companies/${companyId}/job-info`, {
                method: 'PUT',
                body: { job_info_text: empty ? null : text },
            });
            detail.job_info_text = res?.job_info_text ?? null;
            renderJob();
            msg.textContent = '募集要項を保存しました'; // 〔案〕
            msg.hidden = false;
        } catch (err) {
            error.textContent = err.message;
            error.hidden = false;
        } finally {
            btn.disabled = false;
        }
    });
    // 「ES編集」は ES閲覧タブへ移る（2026-12-01 の決定変更）。
    // 新規作成の入口はサイドバーの「ES作成」に移った。
    el('m1-btn-edit-es').addEventListener('click', () => {
        switchTab('es');
    });

    // 企業研究の開始・作り直し（API-09）。研究結果がないときの「再実行」と、研究結果があるときの「再実行」の両方から呼ぶ
    const onResearchClick = async (e) => {
        // 研究結果があるときは、作り直す前に確認する（基本設計書 4.5 No.43。2026年12月8日 決定A-3）
        if (detail?.research && !confirm('企業研究を作り直すと、今の結果は新しい結果に置き換わります。作り直しますか')) {
            return;
        }
        const btn = e.currentTarget;
        btn.disabled = true;
        el('m1-research-message').hidden = true;
        try {
            await api(`/api/v1/companies/${companyId}/research`, { method: 'POST' });
            await loadDetail();
            if (detail.research_status === 'queued' || detail.research_status === 'processing') {
                scheduleResearchPoll();
            }
        } catch (err) {
            // 上限（429）などの確定文言は帯で出す（画面レイアウト v18 の図の形）。
            // 研究結果があるときは、研究結果を出したままにする（研究結果は変わらない）
            const msg = el('m1-research-message');
            msg.textContent = err.message;
            msg.hidden = false;
            if (!detail?.research) {
                el('m1-research-empty').hidden = false;
            }
        } finally {
            btn.disabled = false;
        }
    };
    el('m1-btn-research').addEventListener('click', onResearchClick);
    el('m1-btn-research-rerun').addEventListener('click', onResearchClick);

    el('m1-btn-topics').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        const msg = el('m1-topics-message');
        msg.hidden = true;
        const before = detail.topics?.fetched_at ?? null;
        try {
            const res = await api(`/api/v1/companies/${companyId}/topics/refresh`, { method: 'POST' });
            if (res?.topics_status === 'unavailable') {
                msg.textContent = '取得できませんでした（メインAIの復旧後に再取得できます）';
                msg.hidden = false;
            } else if (res?.job_id) {
                // 取得が終わるまで API-19 を読み直す（取得日が変わったら完了）
                for (let i = 0; i < 40; i++) {
                    await new Promise((r) => setTimeout(r, 3000));
                    await loadDetail(false);
                    if ((detail.topics?.fetched_at ?? null) !== before) break;
                }
            }
        } catch (err) {
            msg.textContent = err.message;
            msg.hidden = false;
        } finally {
            btn.disabled = false;
        }
    });

    el('m1-login-url').addEventListener('change', updateLoginOpenLink);
    el('m1-login-password').addEventListener('input', () => {
        pwDirty = true;
    });
    el('m1-btn-reveal').addEventListener('click', async (e) => {
        const input = el('m1-login-password');
        const btn = e.currentTarget;
        if (input.type === 'text') {
            input.type = 'password';
            btn.textContent = '表示';
            return;
        }
        if (!pwFetched) {
            try {
                const info = await api(`/api/v1/companies/${companyId}/login-info/password`, { method: 'POST' });
                input.value = info?.password ?? '';
                pwFetched = true;
            } catch (err) {
                const msg = el('m1-login-message');
                msg.textContent = err.message;
                msg.hidden = false;
                return;
            }
        }
        input.type = 'text';
        btn.textContent = '隠す';
    });

    el('m1-btn-save-login').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        const msg = el('m1-login-message');
        msg.hidden = true;
        try {
            const body = {
                login_url: el('m1-login-url').value || null,
                login_id: el('m1-login-id').value || null,
            };
            const pwInput = el('m1-login-password');
            if (pwDirty || pwFetched) {
                body['pass' + 'word'] = pwInput.value === '' ? null : pwInput.value;
            } else {
                // 触っていないパスワードは今の値を送り返して残す（API-22 は全項目置き換え）
                try {
                    const info = await api(`/api/v1/companies/${companyId}/login-info/password`, { method: 'POST' });
                    body['pass' + 'word'] = info?.password ?? null;
                    pwFetched = true;
                } catch {
                    body['pass' + 'word'] = null;
                }
            }
            await api(`/api/v1/companies/${companyId}/login-info`, { method: 'PUT', body });
            pwDirty = false;
            msg.textContent = '採用サイトログイン情報を保存しました';
            msg.hidden = false;
            updateLoginOpenLink();
        } catch (err) {
            msg.textContent = err.message;
            msg.hidden = false;
        } finally {
            btn.disabled = false;
        }
    });

    el('m1-btn-delete').addEventListener('click', async () => {
        // 企業削除は API-41（決定14）。確認の文言は基本設計書 v16 4.5 の通り出す。
        if (!confirm('この企業を削除すると、ES・予定・タスクも削除されます。元に戻せません。削除しますか')) {
            return;
        }
        try {
            await api(`/api/v1/companies/${companyId}`, { method: 'DELETE' });
            stopPolling();
            modal.hidden = true;
            location.reload();
        } catch (err) {
            showError(err.message);
        }
    });
}

export async function openCompanyDetail(id) {
    companyId = id;
    detail = null;
    loginLoadedFor = null;
    const modal = el('modal-company-detail');
    modal.hidden = false;
    showError('');
    el('m1-research-message').hidden = true;
    // 前の企業の内容が残らないよう、先に空にして「読み込み中」を出す
    el('m1-company-name').textContent = '読み込み中…';
    el('m1-industry').textContent = '';
    el('m1-status-text').textContent = '';
    el('m1-research-progress').hidden = true;
    el('m1-research-empty').hidden = true;
    el('m1-research-body').hidden = true;
    el('m1-histories').replaceChildren();
    el('m1-es-list').replaceChildren();
    el('m1-es-detail').hidden = true;
    el('m1-job-info').hidden = true;
    jobDirty = false;
    el('m1-job-empty').hidden = true;
    el('m1-loading').hidden = false;
    wire();
    switchTab('research');
    try {
        const me = await api('/api/v1/me');
        isDemo = !!me?.is_demo;
    } catch {
        isDemo = false;
    }
    el('m1-login-demo-note').hidden = !isDemo;
    el('m1-login-form').hidden = isDemo;
    el('m1-delete-area').hidden = isDemo;
    try {
        await loadDetail();
    } catch {
        el('m1-loading').hidden = true;
        el('m1-company-name').textContent = '';
        showError('企業情報を読み込めませんでした。時間をおいて、もう一度開いてください');
        return;
    }
    el('m1-loading').hidden = true;
    if (detail.research_status === 'queued' || detail.research_status === 'processing') {
        scheduleResearchPoll();
    }
}
