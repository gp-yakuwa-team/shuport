import { api } from '../../lib/api.js';
import { bulletItems } from '../../lib/bullets.js';
import { dateLabel, todayJst } from '../../lib/due-date.js';

// 面接準備カード（設計追記案 4.13 v0.1 2.1〜2.3）。M1 企業詳細モーダルの①企業研究タブの
// 「面接準備カードを表示」から、モーダルの上に全面で重ねて出す（2.1 の表：全画面にわたるカード）。
// 中身は API-44（仮）の GET /api/v1/companies/{company_id}/interview-card から取る。
// 出すのは 次の面接・選考ステータスと履歴（直近3件）・企業研究の要点・ES の回答・未完了のタスク。
// ログイン情報・リンク・自由記入の欄は出さない（2.1）。

const EVENT_TYPE_LABELS = { interview: '面接', briefing: '説明会', deadline: '締切', other: 'その他' };

function el(id) {
    return document.getElementById(id);
}

function text(tag, className, content) {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = content ?? '';
    return node;
}

let request = 0; // 取得の番号（開き直したときに、前の応答で上書きしないため）
let onClosed = null;

// API の日時（+09:00 の ISO 8601）から「2026/11/10(火) 14:30」の形を作る
function formatDateTime(iso) {
    if (!iso) return '';
    const weekday = ['日', '月', '火', '水', '木', '金', '土'][new Date(iso).getDay()];
    return `${iso.slice(0, 10).replaceAll('-', '/')}(${weekday}) ${iso.slice(11, 16)}`;
}

function formatDate(iso) {
    if (!iso) return '';
    return iso.slice(0, 10).replaceAll('-', '/');
}

function showError(message) {
    el('interview-card-skeleton').hidden = true;
    el('interview-card-error').textContent = message;
    el('interview-card-error').hidden = false;
    ['event', 'status', 'research', 'es', 'tasks'].forEach((name) => {
        el(`interview-card-${name}`).hidden = true;
    });
}

// 2.2 の2番目。次の面接。予定が無いときも文言だけ出す（2.3 MSG-STD-101）
function renderEvent(card) {
    const section = el('interview-card-event');
    const event = card.next_event;
    section.hidden = false;
    el('interview-card-event-empty').hidden = !!event;
    el('interview-card-event-body').hidden = !event;
    if (!event) return;

    el('interview-card-event-type').textContent = EVENT_TYPE_LABELS[event.event_type] ?? EVENT_TYPE_LABELS.other;
    el('interview-card-event-time').textContent =
        event.end_at && event.end_at.slice(0, 10) !== event.start_at.slice(0, 10)
            ? `${formatDateTime(event.start_at)} 〜 ${formatDateTime(event.end_at)}`
            : `${formatDateTime(event.start_at)} 〜 ${event.end_at ? event.end_at.slice(11, 16) : ''}`;
    el('interview-card-event-title').textContent = event.title ?? '';
    el('interview-card-event-memo').textContent = event.memo ?? '';
    el('interview-card-event-memo').hidden = !event.memo;

    // 予定の URL は http(s) のときだけ出す（API 側でそれ以外は null にしてある）
    const link = el('interview-card-event-link');
    link.hidden = !event.meeting_url;
    if (event.meeting_url) link.href = event.meeting_url;
}

// 2.2 の3番目。選考ステータスと、直近3件の履歴（API は新しい順に返す）
function renderStatus(card) {
    const section = el('interview-card-status');
    const history = card.status_history ?? [];
    section.hidden = false;
    el('interview-card-status-text').textContent = card.selection_status ? `現在：${card.selection_status}` : '選考ステータスは未設定です';
    el('interview-card-status-empty').hidden = history.length > 0;
    const ol = el('interview-card-status-history');
    ol.replaceChildren();
    history.forEach((h) => {
        const li = text('li', 'flex items-center gap-2 text-sm text-slate-700', null);
        li.append(
            text('span', 'shrink-0 text-xs text-slate-500', formatDateTime(h.changed_at)),
            text('span', 'rounded bg-slate-200 px-1.5 py-0.5 text-slate-600', h.from_status || '未設定'),
            text('span', 'shrink-0 text-slate-400', '→'),
            text('span', 'rounded bg-brand-bg px-1.5 py-0.5 font-bold text-navy', h.to_status),
        );
        ol.append(li);
    });
}

// 2.2 の4番目。企業研究の要点（4.13 2.4 の最小限の提示）。研究が無いときは、その旨だけ出す（MSG-STD-102）
function renderResearch(card) {
    const section = el('interview-card-research');
    const research = card.research;
    section.hidden = false;
    el('interview-card-research-empty').hidden = !!research;
    el('interview-card-research-body').hidden = !research;
    if (!research) return;

    el('interview-card-research-overview').textContent = research.business_overview ?? '';
    el('interview-card-research-flow').textContent = research.selection_flow ?? '';
    [['interview-card-research-strengths', research.strengths], ['interview-card-research-weaknesses', research.weaknesses]].forEach(
        ([id, value]) => {
            const ul = el(id);
            ul.replaceChildren();
            bulletItems(value).forEach((item) => ul.append(text('li', null, item)));
        },
    );
}

// 2.2 の5番目。ES の回答（AI の初案は出さない）。
// 回答が無い設問は、設問文だけ出して「未回答」と分かるようにする
function renderEntrySheets(card) {
    const section = el('interview-card-es');
    const sheets = card.entry_sheets ?? [];
    const body = el('interview-card-es-body');
    section.hidden = false;
    el('interview-card-es-empty').hidden = sheets.length > 0;
    body.replaceChildren();
    sheets.forEach((sheet) => {
        const block = text('div', 'rounded-lg border border-slate-200 px-4 py-3', null);
        block.append(text('h4', 'break-words font-bold text-slate-800', sheet.title));
        const questions = sheet.questions ?? [];
        if (questions.length === 0) {
            block.append(text('p', 'mt-1 text-sm text-slate-700', '設問はありません'));
            body.append(block);
            return;
        }
        questions.forEach((q) => {
            const item = text('div', 'mt-3', null);
            item.append(text('p', 'text-sm font-bold text-slate-600', q.question));
            item.append(
                q.answer
                    ? text('p', 'mt-1 whitespace-pre-wrap break-words text-slate-800', q.answer)
                    : text('p', 'mt-1 text-sm text-slate-500', '未回答'),
            );
            item.append(text('p', 'mt-1 text-right text-xs text-slate-500', `${[...(q.answer ?? '')].length} / ${q.max_chars}字`));
            block.append(item);
        });
        body.append(block);
    });
}

// 2.2 の6番目。未完了のタスク（期限の昇順は API 側）
function renderTasks(card) {
    const section = el('interview-card-tasks');
    const tasks = card.tasks ?? [];
    const ul = el('interview-card-task-list');
    section.hidden = false;
    el('interview-card-tasks-empty').hidden = tasks.length > 0;
    ul.replaceChildren();
    const today = todayJst();
    tasks.forEach((task) => {
        const li = text('li', 'flex items-center gap-2 text-sm', null);
        const overdue = task.due_date < today;
        li.append(
            text('span', `shrink-0 ${overdue ? 'font-bold text-red-700' : 'text-slate-600'}`, `${dateLabel(task.due_date)}${overdue ? '（期限切れ）' : ''}`),
            text('span', 'min-w-0 truncate text-slate-800', task.title),
        );
        ul.append(li);
    });
}

async function load(companyId) {
    const seq = ++request;
    el('interview-card-skeleton').hidden = false;
    el('interview-card-error').hidden = true;
    let card;
    try {
        card = await api(`/api/v1/companies/${companyId}/interview-card`);
    } catch (err) {
        if (seq !== request) return;
        showError(err?.message || '面接準備カードを読み込めませんでした');
        return;
    }
    if (seq !== request) return; // 閉じた・別の企業を開いたあとの応答は捨てる

    el('interview-card-skeleton').hidden = true;
    el('interview-card-company').textContent = card.next_event?.company_name ?? '';
    renderEvent(card);
    renderStatus(card);
    renderResearch(card);
    renderEntrySheets(card);
    renderTasks(card);
}

export function closeInterviewCard() {
    const sheet = el('interview-card');
    if (!sheet || sheet.hidden) return;
    sheet.hidden = true;
    request += 1; // 取得中の応答を捨てる
    onClosed?.();
    onClosed = null;
}

// モーダルの「面接準備カードを表示」から呼ぶ。onClose は、カードを閉じたとき（Esc を含む）に呼ぶ
export async function openInterviewCard(companyId, { onClose = null } = {}) {
    onClosed = onClose;
    el('interview-card').hidden = false;
    await load(companyId);
}

// 開け閉めは、モーダルを開く前に1回だけ付ける
export function wireInterviewCard() {
    const sheet = el('interview-card');
    if (!sheet || sheet.dataset.wired) return;
    sheet.dataset.wired = 'true';
    el('interview-card-close').addEventListener('click', closeInterviewCard);
    sheet.addEventListener('click', (e) => {
        if (e.target === sheet) closeInterviewCard();
    });
    // Esc でも閉じられるようにする（開いているときだけ）
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !sheet.hidden) closeInterviewCard();
    });
}
