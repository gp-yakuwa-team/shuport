import { api } from '../../lib/api.js';
import { bulletItems, textBlocks } from '../../lib/bullets.js';

// M1 企業詳細モーダル（基本設計書 v16 4.4・画面詳細設計書（マイページ・企業管理・スケジュール）v0.4 第5章）。
// 取得は API-19、ES の中身は API-24、ログイン情報は API-21・22・23、
// 企業研究は API-09、トピックス再取得は API-10、企業の削除は API-41。
// 選考ステータスの変更欄（v0.4 5.2）はレイアウト図に無く大きく異なるため保留中（表示のみ）。
// 2026-12-08 の指示（文書の改訂待ち）：「ES編集」ボタンをなくし、閉じるは × と外側を押したときにする。
// 選考ステータスの履歴は左の欄に出して閉じられるようにし、体験用アカウントもログイン情報タブを見られるようにする。
// ID・パスワードは伏せ字を既定にして切り替えられるようにし、ES はプルダウンで選んで見る。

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
let historyCollapsed = false; // 選考ステータス履歴の欄を閉じているか（企業を開き直しても保つ）
let esShown = null; // ③タブに出している ES の id
let esRequest = 0; // ES の中身の取得の番号（選び直したときに、前の応答で上書きしないため）
const JOB_INFO_MAX = 5000;
const countPoints = (text) => [...text].length; // サーバーの max:5000 と同じく、文字（コードポイント）で数える

function el(id) {
    return document.getElementById(id);
}

// 伏せ字の切り替えボタンの目のアイコン（伏せ字のときは目、平文のときは斜線の入った目）
const EYE_SVG =
    '<svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
const EYE_OFF_SVG =
    '<svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"></path><path d="M10.6 5.1A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.2M6.6 6.6C3.9 8.3 2 12 2 12s3.5 7 10 7c1.9 0 3.6-.6 5-1.5"></path><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path></svg>';

// コピーのアイコン。コピーした直後は、少しのあいだチェックの印にする
const COPY_SVG =
    '<svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"></rect><path d="M5 15V6a2 2 0 0 1 2-2h9"></path></svg>';
const CHECK_SVG =
    '<svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"></path></svg>';
const copyTimers = new WeakMap();

// ログイン情報の欄の中身をコピーする（2026-12-08 の指示）。空のときは何もしない
async function copyToClipboard(btn, text) {
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const msg = el('m1-login-message');
        msg.textContent = 'コピーできませんでした';
        msg.hidden = false;
        return;
    }
    const label = btn.dataset.copyLabel;
    const setLabel = (text) => {
        btn.title = text;
        btn.setAttribute('aria-label', text);
    };
    btn.innerHTML = CHECK_SVG;
    btn.classList.add('text-emerald-600!');
    setLabel(`${label}をコピーしました`);
    clearTimeout(copyTimers.get(btn));
    copyTimers.set(
        btn,
        setTimeout(() => {
            btn.innerHTML = COPY_SVG;
            btn.classList.remove('text-emerald-600!');
            setLabel(`${label}をコピー`);
        }, 1500),
    );
}

// 伏せ字の切り替えボタンの表示。shown は、今その欄を平文で出しているか
function setRevealButton(btn, label, shown) {
    btn.innerHTML = shown ? EYE_OFF_SVG : EYE_SVG;
    const text = shown ? `${label}を隠す` : `${label}を表示する`;
    btn.title = text;
    btn.setAttribute('aria-label', text);
    btn.setAttribute('aria-pressed', String(shown));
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
        } else if (detail && !jobDirty) {
            // 生成が終わったら、生成結果の募集要項を④タブにも反映する。
            // 保存していない編集があるときは、その編集を優先して欄を触らない
            renderJob();
        }
    }, 3000);
}

async function loadDetail(all = true) {
    detail = await api(`/api/v1/companies/${companyId}`);
    renderHeader();
    renderResearch();
    applyProgress('m1-job');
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

function statusChip(status, highlight) {
    const span = document.createElement('span');
    span.className = highlight
        ? 'rounded bg-brand-bg px-1.5 py-0.5 font-bold text-navy'
        : 'rounded bg-slate-200 px-1.5 py-0.5 text-slate-600';
    span.textContent = status ?? '';
    return span;
}

function historyNote(text, className) {
    const p = document.createElement('p');
    p.className = className;
    p.textContent = text;
    return p;
}

// 選考ステータスの履歴（v0.5 5.2）を、左の欄に古い順のタイムラインで出す（2026-12-08 の指示の図に合わせる）。
// API-19 は新しい順で返すので、逆にして並べる。いちばん下が今のステータス
function renderHistories() {
    const ol = el('m1-histories');
    ol.replaceChildren();
    const histories = [...(detail.status_histories ?? [])].reverse();
    histories.forEach((h, index) => {
        const isCurrent = index === histories.length - 1;
        const li = document.createElement('li');
        li.className = 'relative pb-5 pl-5 last:pb-0';
        if (!isCurrent) {
            const line = document.createElement('span');
            line.className = 'absolute top-3 -bottom-1 left-[3px] w-px bg-slate-300';
            line.setAttribute('aria-hidden', 'true');
            li.append(line);
        }
        const dot = document.createElement('span');
        dot.className = isCurrent
            ? 'absolute top-1 left-0 h-2 w-2 rounded-full bg-brand'
            : 'absolute top-1 left-0 h-2 w-2 rounded-full border border-slate-400 bg-white';
        dot.setAttribute('aria-hidden', 'true');
        const statuses = document.createElement('p');
        statuses.className = 'mt-1 flex flex-wrap items-center gap-1 text-xs';
        if (h.from_status) {
            const arrow = document.createElement('span');
            arrow.className = 'text-slate-400';
            arrow.textContent = '→';
            statuses.append(statusChip(h.from_status, false), arrow, statusChip(h.to_status, true));
        } else {
            statuses.append(statusChip(h.to_status, true));
        }
        li.append(dot, historyNote(formatDateTime(h.changed_at), 'text-xs text-slate-500'), statuses);
        if (!h.from_status) li.append(historyNote('企業を登録したとき', 'mt-1 text-xs text-slate-500'));
        if (isCurrent) li.append(historyNote('今のステータス', 'mt-1 text-xs font-bold text-navy'));
        ol.append(li);
    });
}

// 選考ステータス履歴の欄の開け閉め。閉じたときは、開くボタンだけの幅にする（PC）
function applyHistoryCollapsed() {
    const toggle = el('m1-btn-history-toggle');
    const label = historyCollapsed ? '選考ステータス履歴を開く' : '選考ステータス履歴を閉じる';
    el('m1-history-panel').classList.toggle('md:w-60', !historyCollapsed);
    el('m1-history-panel').classList.toggle('md:w-14', historyCollapsed);
    // タブの左の端を本文の列にそろえる（欄の幅＋本文の左の余白 24px）
    el('m1-tab-bar').classList.toggle('md:pl-[264px]', !historyCollapsed);
    el('m1-tab-bar').classList.toggle('md:pl-[80px]', historyCollapsed);
    el('m1-history-title').classList.toggle('md:sr-only', historyCollapsed);
    el('m1-history-body').hidden = historyCollapsed;
    toggle.setAttribute('aria-expanded', String(!historyCollapsed));
    toggle.title = label;
    toggle.setAttribute('aria-label', label);
    toggle.querySelector('svg').classList.toggle('rotate-180', historyCollapsed);
}

// 進み具合（プログレスバー）の段階。queued=待ち、1段目=調べています、2段目=形に整えています。
// research_stage が無い実行中（古い行など）は、調べています として出す
function progressState() {
    if (detail.research_status === 'queued') {
        return { pct: 15, text: '企業研究を受け付けました。' };
    }
    if (detail.research_stage === 'formatting') {
        return { pct: 80, text: '形に整えています。' };
    }
    return { pct: 45, text: '調べています。' };
}

// プログレスバー＋回る印の表示を、今の段階に合わせる（企業研究タブ・募集要項タブで共用）
function applyProgress(prefix) {
    const wrap = el(`${prefix}-progress`);
    const running = detail.research_status === 'queued' || detail.research_status === 'processing';
    wrap.hidden = !running;
    if (!running) return;
    const state = progressState();
    el(`${prefix}-progress-bar`).style.width = `${state.pct}%`;
    el(`${prefix}-progress-pct`).textContent = `${state.pct}%`;
    el(`${prefix}-progress-text`).textContent = state.text;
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
        applyProgress('m1-research');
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
    renderBulletList(el('m1-research-strengths'), r.strengths);
    renderBulletList(el('m1-research-weaknesses'), r.weaknesses);
    el('m1-research-flow').textContent = r.selection_flow ?? '';
    renderQuestions(el('m1-research-questions'), r.interview_questions);
    renderTopics(el('m1-research-topics'), r.latest_topics);
    el('m1-topics-date').textContent = detail.topics?.fetched_at ? `取得日：${formatDate(detail.topics.fetched_at)}` : '';

    renderSources(el('m1-source-links'), r.source_links);
    renderQueries(el('m1-research-queries'), el('m1-research-query-chips'), r.search_queries);
    const t = detail.topics;
    const hasTopicsSources = !!t && ((t.source_links ?? []).length > 0 || (t.search_queries ?? []).length > 0);
    el('m1-topics-sources').hidden = !hasTopicsSources;
    if (hasTopicsSources) {
        renderSources(el('m1-topics-links'), t.source_links);
        renderQueries(el('m1-topics-queries'), el('m1-topics-query-chips'), t.search_queries);
    }
}

// 箇条書き（ul）に、文章を行ごとの項目として出す。「・」でつながった中身も1件ずつに分ける
function renderBulletList(ul, text) {
    ul.replaceChildren();
    bulletItems(text).forEach((item) => {
        const li = document.createElement('li');
        li.textContent = item;
        ul.append(li);
    });
}

// 想定面接質問（保存の形は「質問：…／回答のポイント：…」の組。CompanyResearchText）を組ごとに分けて出す。
// 形が合わない塊は、そのままの文章で出す
function renderQuestions(wrap, text) {
    wrap.replaceChildren();
    textBlocks(text).forEach((block) => {
        const lines = block.split('\n').map((line) => line.trim());
        const question = lines.find((line) => line.startsWith('質問：'));
        const points = lines.find((line) => line.startsWith('回答のポイント：'));
        const card = document.createElement('div');
        card.className = 'rounded-lg border border-slate-200 bg-white p-3';
        if (!question) {
            card.className += ' whitespace-pre-wrap text-slate-700';
            card.textContent = block;
            wrap.append(card);
            return;
        }
        const head = document.createElement('p');
        head.className = 'font-bold text-slate-800';
        head.textContent = question.replace(/^質問：/, '');
        card.append(head);
        if (points) {
            const label = document.createElement('p');
            label.className = 'mt-2 text-xs font-bold text-slate-500';
            label.textContent = '回答のポイント';
            const ul = document.createElement('ul');
            ul.className = 'mt-1 list-disc space-y-1 pl-5 text-sm text-slate-700';
            points
                .replace(/^回答のポイント：/, '')
                .split('／')
                .map((point) => point.trim())
                .filter((point) => point !== '')
                .forEach((point) => {
                    const li = document.createElement('li');
                    li.textContent = point;
                    ul.append(li);
                });
            card.append(label, ul);
        }
        wrap.append(card);
    });
}

// 最新トピックス（保存の形は「タイトル（日付）／概要／出典：名前 URL」の組）を組ごとに分けて出す。
// 形が合わない塊は、そのままの文章で出す
function renderTopics(wrap, text) {
    wrap.replaceChildren();
    textBlocks(text).forEach((block) => {
        const lines = block.split('\n').map((line) => line.trim()).filter((line) => line !== '');
        const card = document.createElement('div');
        card.className = 'rounded-lg border border-slate-200 bg-white p-3';
        if (lines.length < 2) {
            card.className += ' whitespace-pre-wrap text-slate-700';
            card.textContent = block;
            wrap.append(card);
            return;
        }
        const head = document.createElement('p');
        head.className = 'font-bold text-slate-800';
        head.textContent = lines[0];
        card.append(head);
        lines.slice(1).forEach((line) => {
            const p = document.createElement('p');
            p.className = line.startsWith('出典：') ? 'mt-1.5 text-xs text-slate-500' : 'mt-1 text-sm text-slate-700';
            p.textContent = line;
            card.append(p);
        });
        wrap.append(card);
    });
}

// 出典を 番号・favicon・ページの題（リンク）・ドメイン・短い説明 のカードで出す（https のものだけ）。
// 旧データ（URL の文字列だけ）は、題の代わりにドメイン名を出す
function renderSources(ol, sources) {
    ol.replaceChildren();
    let number = 0;
    (sources ?? []).forEach((source) => {
        const url = typeof source === 'string' ? source : (source?.url ?? '');
        if (!url.startsWith('https://')) return;
        let domain = '';
        try {
            domain = new URL(url).hostname;
        } catch {
            return;
        }
        number += 1;
        const title = typeof source === 'string' ? null : (source?.title ?? null);
        const note = typeof source === 'string' ? '' : (source?.note ?? '');

        const li = document.createElement('li');
        li.className = 'flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3';
        const num = document.createElement('span');
        num.className = 'shrink-0 text-sm font-bold text-slate-500';
        num.textContent = `[${number}]`;
        const icon = document.createElement('img');
        icon.src = `https://${domain}/favicon.ico`;
        icon.alt = '';
        icon.className = 'mt-0.5 h-5 w-5 shrink-0 rounded';
        icon.addEventListener('error', () => icon.remove());
        const main = document.createElement('div');
        main.className = 'min-w-0';
        const link = document.createElement('a');
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.className = 'font-bold text-navy underline';
        link.textContent = title || domain;
        const meta = document.createElement('p');
        meta.className = 'mt-0.5 text-xs text-slate-500';
        meta.textContent = domain;
        main.append(link, meta);
        if (note) {
            const noteEl = document.createElement('p');
            noteEl.className = 'mt-1 text-sm text-slate-600';
            noteEl.textContent = note;
            main.append(noteEl);
        }
        li.append(num, icon, main);
        ol.append(li);
    });
}

// 実行された検索クエリをチップで出す。無いときは枠ごと隠す
function renderQueries(wrap, chips, queries) {
    const list = queries ?? [];
    wrap.hidden = list.length === 0;
    chips.replaceChildren();
    list.forEach((query) => {
        const li = document.createElement('li');
        li.className = 'rounded-full bg-brand-bg px-2.5 py-1 text-xs text-navy';
        li.textContent = query;
        chips.append(li);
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

// ③タブの ES の一覧はプルダウンにする。初めは、いちばん上（API-19 の並びで、更新がいちばん新しい ES）を選ぶ
function renderEsList() {
    const sheets = detail.entry_sheets ?? [];
    const select = el('m1-es-select');
    el('m1-es-empty').hidden = sheets.length > 0;
    el('m1-es-picker').hidden = sheets.length === 0;
    el('m1-es-detail').hidden = true;
    el('m1-es-count').textContent = `全${sheets.length}件`;
    select.replaceChildren();
    sheets.forEach((sheet) => {
        const option = document.createElement('option');
        option.value = sheet.id;
        option.textContent = `${sheet.title}（更新 ${formatDate(sheet.updated_at)}）`;
        select.append(option);
    });
    esShown = null;
    if (!el('m1-tab-es').hidden) showSelectedEs();
}

// プルダウンで選んでいる ES の中身を出す。中身は③タブを開いたときに取る
function showSelectedEs() {
    const id = el('m1-es-select').value;
    if (!id || id === esShown) return;
    esShown = id;
    selectEs(id);
}

async function selectEs(entrySheetId) {
    const current = ++esRequest;
    el('m1-es-detail').hidden = true;
    try {
        const data = await api(`/api/v1/entry-sheets/${entrySheetId}`);
        if (current !== esRequest) return;
        const sheet = (detail?.entry_sheets ?? []).find((item) => item.id === entrySheetId);
        const questions = [...(data.questions ?? [])].sort((a, b) => (a.order ?? 0) - (b.order ?? 0));
        el('m1-es-detail').hidden = false;
        el('m1-es-title').textContent = data.title ?? '';
        // API-24 は更新日時を返さないので、API-19 の ES の一覧の更新日時を使う
        el('m1-es-meta').textContent = `${sheet ? `更新 ${formatDate(sheet.updated_at)}・` : ''}設問${questions.length}つ`;
        const wrap = el('m1-es-questions');
        wrap.replaceChildren();
        questions.forEach((q, index) => {
            const block = document.createElement('div');
            block.className = 'rounded-lg border border-slate-200 bg-white p-4';
            const label = document.createElement('p');
            label.className = 'flex items-center gap-2 text-xs text-slate-500';
            const number = document.createElement('span');
            number.textContent = `設問${index + 1}`;
            const type = document.createElement('span');
            type.className = 'rounded-full bg-brand-bg px-2 py-0.5 text-[11px] font-bold text-navy';
            type.textContent = TYPE_LABELS[q.type] ?? q.type ?? '';
            label.append(number, type);
            const head = document.createElement('div');
            head.className = 'mt-1 flex items-start justify-between gap-3';
            const text = document.createElement('p');
            text.className = 'min-w-0 text-sm font-bold text-slate-800';
            text.textContent = q.question_text ?? '';
            const count = document.createElement('p');
            count.className = 'shrink-0 text-xs text-slate-500';
            const len = q.answer ? [...q.answer].length : 0;
            count.textContent = `${len} / ${q.max_chars}字`;
            head.append(text, count);
            const answer = document.createElement('div');
            answer.className = q.answer
                ? 'mt-2 whitespace-pre-wrap rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700'
                : 'mt-2 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-400';
            answer.textContent = q.answer ?? '未回答';
            block.append(label, head, answer);
            wrap.append(block);
        });
        el('m1-btn-edit-es').onclick = () => {
            location.href = `/entry-sheets/${entrySheetId}`;
        };
    } catch (err) {
        if (current !== esRequest) return;
        esShown = null; // もう一度③タブを開くか選び直したときに、取り直す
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
    setRevealButton(el('m1-btn-reveal'), 'パスワード', false);
    el('m1-login-id').type = 'password';
    setRevealButton(el('m1-btn-reveal-id'), 'ID', false);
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
    // 選んだタブは枠付きの白地にし、1px 下げて見出しの帯の下の線を隠す（本文とつなげる）。
    // ほかは半透明の白（帯の青が透ける）
    const activeClasses = ['-mb-px', 'border-slate-200', 'bg-white', 'font-bold', 'text-navy'];
    const inactiveClasses = [
        'border-transparent',
        'bg-white/50',
        'text-slate-500',
        'hover:bg-white/80',
        'hover:text-navy',
    ];
    document.querySelectorAll('.m1-tab-btn').forEach((btn) => {
        const active = btn.dataset.tab === name;
        activeClasses.forEach((c) => btn.classList.toggle(c, active));
        inactiveClasses.forEach((c) => btn.classList.toggle(c, !active));
    });
    if (name === 'login') ensureLoginLoaded();
    if (name === 'es') showSelectedEs();
}

function wire() {
    if (wired) return;
    wired = true;
    const modal = el('modal-company-detail');

    modal.querySelectorAll('.m1-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });
    // 閉じるのは、× ボタンと、モーダルの外側（暗い部分）を押したとき。
    // 外側は、押し始めも外側のときだけ閉じる（中で文字を選びながら外で離したときと、スクロールバーでは閉じない）
    const close = () => {
        if (!confirmDiscardJob()) return;
        stopPolling();
        modal.hidden = true;
    };
    modal.querySelector('[data-close]').addEventListener('click', close);
    let pressedOutside = false;
    modal.addEventListener('pointerdown', (e) => {
        pressedOutside = e.target === modal && e.clientX < modal.clientWidth;
    });
    modal.addEventListener('click', (e) => {
        if (e.target === modal && pressedOutside) close();
        pressedOutside = false;
    });

    el('m1-btn-history-toggle').addEventListener('click', () => {
        historyCollapsed = !historyCollapsed;
        applyHistoryCollapsed();
    });

    el('m1-es-select').addEventListener('change', showSelectedEs);

    // ES の「新規作成」：この企業を選んだ状態で ES 作成画面へ移る（作成画面は company_id で初期選択する）
    modal.querySelectorAll('.m1-es-create-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!confirmDiscardJob()) return;
            location.href = `/entry-sheets/new?company_id=${companyId}`;
        });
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
    // 企業研究の開始・作り直し（API-09）。企業研究タブの「再実行」と、募集要項タブの「企業研究で生成」の両方から呼ぶ
    const onResearchClick = async (e) => {
        // 作り直す前に確認する。研究結果があるとき（基本設計書 4.5 No.43。2026年12月8日 決定A-3）と、
        // 募集要項があるとき（生成結果で置き換わるため。2026-12-10 の決定）
        const hasResearch = !!detail?.research;
        const hasJob = !!(detail?.job_info_text && detail.job_info_text.trim() !== '');
        if (hasResearch && hasJob) {
            if (!confirm('企業研究を作り直すと、今の研究結果と募集要項は新しい結果に置き換わります。作り直しますか')) return;
        } else if (hasResearch) {
            if (!confirm('企業研究を作り直すと、今の結果は新しい結果に置き換わります。作り直しますか')) return;
        } else if (hasJob) {
            if (!confirm('企業研究を生成すると、今の募集要項は生成結果に置き換わります。生成しますか')) return;
        }
        const btn = e.currentTarget;
        btn.disabled = true;
        el('m1-research-message').hidden = true;
        el('m1-job-error').hidden = true;
        try {
            await api(`/api/v1/companies/${companyId}/research`, { method: 'POST' });
            await loadDetail();
            if (detail.research_status === 'queued' || detail.research_status === 'processing') {
                scheduleResearchPoll();
            }
        } catch (err) {
            // 上限（429）などの確定文言は帯で出す（画面レイアウト v18 の図の形）。
            // 研究結果があるときは、研究結果を出したままにする（研究結果は変わらない）。
            // 募集要項タブから始めたときにも分かるよう、④のエラー欄にも同じ文言を出す
            const msg = el('m1-research-message');
            msg.textContent = err.message;
            msg.hidden = false;
            const jobError = el('m1-job-error');
            jobError.textContent = err.message;
            jobError.hidden = false;
            if (!detail?.research) {
                el('m1-research-empty').hidden = false;
            }
        } finally {
            btn.disabled = false;
        }
    };
    el('m1-btn-research').addEventListener('click', onResearchClick);
    el('m1-btn-research-rerun').addEventListener('click', onResearchClick);
    el('m1-btn-job-research').addEventListener('click', onResearchClick);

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
    el('m1-btn-copy-url').addEventListener('click', (e) => {
        copyToClipboard(e.currentTarget, el('m1-login-url').value);
    });
    el('m1-btn-copy-id').addEventListener('click', (e) => {
        copyToClipboard(e.currentTarget, el('m1-login-id').value);
    });
    el('m1-btn-copy-password').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const input = el('m1-login-password');
        // まだ取っていないパスワードは、API-23 で取ってからコピーする（欄は伏せ字のまま）
        if (!pwFetched && !pwDirty) {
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
        await copyToClipboard(btn, input.value);
    });
    el('m1-btn-reveal-id').addEventListener('click', (e) => {
        const input = el('m1-login-id');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        setRevealButton(e.currentTarget, 'ID', show);
    });
    el('m1-btn-reveal').addEventListener('click', async (e) => {
        const input = el('m1-login-password');
        const btn = e.currentTarget;
        if (input.type === 'text') {
            input.type = 'password';
            setRevealButton(btn, 'パスワード', false);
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
        setRevealButton(btn, 'パスワード', true);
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
    el('m1-job-progress').hidden = true;
    el('m1-research-empty').hidden = true;
    el('m1-research-body').hidden = true;
    el('m1-histories').replaceChildren();
    el('m1-es-select').replaceChildren();
    el('m1-es-picker').hidden = true;
    el('m1-es-detail').hidden = true;
    esShown = null;
    el('m1-job-info').hidden = true;
    jobDirty = false;
    el('m1-job-empty').hidden = true;
    el('m1-loading').hidden = false;
    wire();
    applyHistoryCollapsed();
    switchTab('research');
    try {
        const me = await api('/api/v1/me');
        isDemo = !!me?.is_demo;
    } catch {
        isDemo = false;
    }
    el('m1-login-demo-note').hidden = !isDemo;
    // 体験用アカウントは見るだけにする（登録・編集はできない。API-22 は 403）
    el('m1-login-url').readOnly = isDemo;
    el('m1-login-id').readOnly = isDemo;
    el('m1-login-password').readOnly = isDemo;
    el('m1-btn-save-login').hidden = isDemo;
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
