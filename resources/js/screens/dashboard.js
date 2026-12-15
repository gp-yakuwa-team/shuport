import { api } from '../lib/api.js';
import { SELECTION_STATUSES } from '../lib/constants.js';
import { dateLabel } from '../lib/due-date.js';

// No.3 ホーム（ダッシュボード）（画面詳細設計書「認証・ホーム・設定」v0.3 7章）。
// データは API-14（/api/v1/dashboard）と API-35（/api/v1/me）で取る（決定13）。
// 表示専用で、この画面ではデータを編集しない。

const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

// ISO 8601（+09:00 付き）を日本時間の表示部品に分ける
function jstParts(iso) {
    const parts = new Intl.DateTimeFormat('ja-JP', {
        timeZone: 'Asia/Tokyo',
        month: 'numeric',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        weekday: 'short',
    }).formatToParts(new Date(iso));
    const get = (type) => parts.find((p) => p.type === type)?.value ?? '';
    return {
        month: Number(get('month')),
        day: Number(get('day')),
        hour: get('hour'),
        minute: get('minute'),
        weekday: get('weekday'),
    };
}

function todayJst() {
    const parts = new Intl.DateTimeFormat('ja-JP', {
        timeZone: 'Asia/Tokyo',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const get = (type) => parts.find((p) => p.type === type)?.value ?? '';
    return `${get('year')}-${get('month')}-${get('day')}`;
}

function el(tag, text, attrs = {}) {
    const node = document.createElement(tag);
    if (text != null) node.textContent = text;
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    return node;
}

export default async function init() {
    // 本体（API-14）は /me を待たずに描く。バナーは両方そろった時点で出す
    let me = null;
    let data = null;
    const showBannerIfReady = () => {
        // LINE通知停止バナー：一般ユーザーかつ LINE 連携済みで、停止中のときだけ出す
        if (me && data && !me.is_demo && me.line_linked && data.line_digest_suspended) {
            document.getElementById('line-suspension-banner').hidden = false;
        }
    };
    api('/api/v1/me')
        .then((result) => {
            me = result;
            showBannerIfReady();
        })
        .catch(() => {});

    try {
        data = await api('/api/v1/dashboard');
    } catch {
        // 失敗したら、読み込み中の表示を消して失敗を明示する
        document.querySelectorAll('[data-dashboard-loading]').forEach((node) => node.remove());
        document
            .querySelectorAll('section[aria-busy="true"]')
            .forEach((node) => node.setAttribute('aria-busy', 'false'));
        document.getElementById('load-error').hidden = false;
        return;
    }
    showBannerIfReady();

    renderUpcoming(data.upcoming_events ?? []);
    renderDueSoon(data.due_soon ?? []);
    renderStatusCounts(data.selection_status_counts ?? {});
    renderOpenTasks(data.incomplete_tasks ?? []);

    // 今日やること（API-45（仮））は、ほかのカードを待たずに取る
    initTodayPriorities();
}

// ---- 今日やること（設計追記案 4.13 v0.1 1.2・1.3。API-45 は仮採番） ----
// 「AI提案」と「期限と締切の一覧（fallback）」の2層で出す。
// AI 提案がまだできていない（202=生成中）・作れなかったときも、一覧のほうは必ず出す（MSG-DASH-002）。
// 生成は API 側でダッシュボードの表示時に投入され、終わるまでは 202 が返る。202 のあいだは少し待って取り直す。

const MESSAGES = {
    generating: 'AI提案を作成中です。しばらくしてから開き直してください', // MSG-DASH-001
    unavailable: '今日やることは、期限と締切の一覧をご確認ください', // MSG-DASH-002
    empty: '今日やることはありません', // MSG-DASH-003
    recreateLimit: '本日の提案の再作成は上限に達しました', // MSG-DASH-004
    recreateFailed: '再作成できませんでした。時間をおいて、もう一度お試しください',
};

const POLL_INTERVAL_MS = 3000;
const POLL_MAX_TIMES = 20; // 約1分。終わらなければ、一覧だけで表示する
const RECREATE_MAX_TIMES = 2; // 1日2回まで（サーバー側の上限と同じ。超過は 429）
const KIND_LABELS = { task: 'タスク', event: '予定' };
const GROUP_LABELS = { overdue: '期限切れ', es_deadline: 'ES締切', interview: '面接' };

function initTodayPriorities() {
    const section = document.getElementById('today-priorities');
    const skeleton = document.getElementById('today-priorities-skeleton');
    const error = document.getElementById('today-priorities-error');
    const ai = document.getElementById('today-priorities-ai');
    const aiMessage = document.getElementById('today-priorities-ai-message');
    const aiList = document.getElementById('today-priorities-ai-list');
    const fallbackEmpty = document.getElementById('today-priorities-fallback-empty');
    const fallback = document.getElementById('today-priorities-fallback');
    const recreate = document.getElementById('today-priorities-recreate');

    let snapshot = null;
    let pollTimer = null;
    let pollCount = 0;
    let recreateCount = 0;
    let recreateTimer = null;

    const showAiMessage = (text) => {
        aiMessage.textContent = text ?? '';
        aiMessage.hidden = !text;
    };

    const updateRecreate = () => {
        recreate.disabled = recreateCount >= RECREATE_MAX_TIMES || (snapshot?.status ?? 'empty') === 'empty';
        recreate.title = recreateCount >= RECREATE_MAX_TIMES ? MESSAGES.recreateLimit : 'AI提案を作り直す';
        recreate.setAttribute('aria-label', recreate.title);
    };

    // 一覧の項目を押したときの行き先（ES締切・面接・ほかの予定はカレンダーのその日、タスクはタスク一覧）
    function fallbackHref(item) {
        return item.kind === 'event' ? `/calendar?date=${item.due.slice(0, 10)}` : '/tasks';
    }

    // 一覧の期限の表示。期限切れのタスクと、3日以内（表示の対象期間のすべて）は赤にする（ui-ux-rules 2-1）
    function dueText(item) {
        if (item.kind === 'task') {
            const d = dateLabel(item.due);
            return item.group === 'overdue' ? `期限切れ ${d.month}/${d.day}（${d.weekday}）` : `${d.month}/${d.day}（${d.weekday}）`;
        }
        const p = jstParts(item.due);
        return `${p.month}/${p.day}（${p.weekday}）${p.hour}:${p.minute}`;
    }

    function renderFallback(items) {
        fallback.replaceChildren();
        fallbackEmpty.textContent = MESSAGES.empty;
        fallbackEmpty.hidden = items.length > 0;
        items.forEach((item) => {
            const row = el('li', null, { class: 'py-2.5' });
            const link = el('a', null, {
                href: fallbackHref(item),
                class: 'grid grid-cols-[96px_minmax(0,1fr)] items-center gap-2 text-sm text-red-700 hover:text-red-800',
            });
            link.append(el('span', dueText(item), { class: 'font-bold' }));
            const label = GROUP_LABELS[item.group] ?? KIND_LABELS[item.kind] ?? '';
            const title = el('span', null, { class: 'truncate font-bold' });
            title.append(el('span', label, { class: 'mr-1.5 rounded bg-brand-bg px-1.5 py-0.5 text-xs text-navy' }), item.title);
            link.append(title);
            row.append(link);
            fallback.append(row);
        });
    }

    // AI 提案（優先度の順に並んだ最大3件）。対象名と理由を1行ずつ出す
    function renderSuggestions(suggestions) {
        aiList.replaceChildren();
        suggestions.forEach((s, index) => {
            const item = el('li', null, { class: 'rounded-lg border border-slate-200 bg-slate-50 px-4 py-2.5' });
            const head = el('div', null, { class: 'flex items-start gap-2' });
            head.append(
                el('span', `${index + 1}`, { class: 'flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-navy text-xs font-bold text-white' }),
                el('span', s.title ?? '（対象の名前を取得できませんでした）', { class: 'min-w-0 flex-1 break-words font-bold text-slate-800' }),
            );
            item.append(head, el('p', s.reason, { class: 'mt-1 pl-7 text-xs text-slate-600' }));
            aiList.append(item);
        });
    }

    // data.status に合わせて、AI 提案の欄を出す（ready=提案 / generating・AI 失敗=文言だけ / empty=対象0件）
    function renderAi(data) {
        ai.hidden = data.status === 'empty';
        if (data.status === 'empty') {
            showAiMessage('');
            aiList.replaceChildren();
            return;
        }
        if (data.status === 'ready' && (data.suggestions ?? []).length > 0) {
            showAiMessage('');
            renderSuggestions(data.suggestions);
            return;
        }
        aiList.replaceChildren();
        showAiMessage(MESSAGES[data.status] ?? MESSAGES.unavailable);
    }

    function render(data) {
        snapshot = data;
        skeleton.hidden = true;
        error.hidden = true;
        section.setAttribute('aria-busy', 'false');
        renderAi(data);
        renderFallback(data.fallback_list ?? []);
        updateRecreate();
    }

    function showError() {
        skeleton.hidden = true;
        error.hidden = false;
        section.setAttribute('aria-busy', 'false');
    }

    const stopPolling = () => {
        clearTimeout(pollTimer);
        pollTimer = null;
    };

    // 202（生成中）のあと、cache に入るまで取り直す
    function schedulePoll() {
        if (pollCount >= POLL_MAX_TIMES) return;
        stopPolling();
        pollTimer = setTimeout(load, POLL_INTERVAL_MS);
    }

    async function load() {
        stopPolling();
        pollCount += 1;
        let data;
        try {
            data = await api('/api/v1/today-priorities');
        } catch {
            // 取得に失敗したら取り直しは止め、失敗を明示する（開き直したら取り直す）
            showError();
            return;
        }
        render(data);
        if (data.status === 'generating') schedulePoll();
    }

    recreate.addEventListener('click', async () => {
        clearTimeout(recreateTimer);
        recreate.disabled = true;
        showAiMessage('');
        try {
            await api('/api/v1/today-priorities/recreate', { method: 'POST' });
        } catch (err) {
            if (err.status === 429) {
                recreateCount = RECREATE_MAX_TIMES;
                updateRecreate();
            }
            showAiMessage(err.message || MESSAGES.recreateFailed);
            recreate.disabled = recreateCount >= RECREATE_MAX_TIMES;
            return;
        }
        recreateCount += 1;
        // 作り直しているあいだは、AI 提案の欄を暗くする（生成中の文言は load がすぐ出す）
        ai.classList.add('is-loading-fade');
        updateRecreate();
        clearTimeout(recreateTimer);
        recreateTimer = setTimeout(() => ai.classList.remove('is-loading-fade'), 6000);
        pollCount = 0;
        await load();
    });

    load();
}

// 直近7日間の選考予定（開始日時順。先頭10件までの制限は API-14 側）
function renderUpcoming(events) {
    const section = document.getElementById('upcoming-events');
    section.querySelector('[data-dashboard-loading]')?.remove();
    section.setAttribute('aria-busy', 'false');
    if (events.length === 0) {
        section.append(el('p', '直近7日間の予定はありません', { class: 'mt-5 rounded-lg border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-500' }));
        return;
    }
    const list = el('ul', null, { class: 'mt-3 divide-y divide-slate-100' });
    events.forEach((event) => {
        const p = jstParts(event.start_at);
        const item = el('li', null, { class: 'py-2.5' });
        const link = el('a', null, { href: `/calendar?date=${event.start_at.slice(0, 10)}`, class: 'grid grid-cols-[64px_42px_minmax(0,1fr)] items-center gap-2 text-sm text-slate-700 hover:text-brand' });
        link.append(
            el('span', `${p.month}/${p.day}（${p.weekday}）`, { class: 'font-bold text-navy' }),
            el('span', `${p.hour}:${p.minute}`, { class: 'text-xs text-slate-500' }),
            el('span', event.title, { class: 'truncate font-bold' }),
        );
        if (event.company_name) link.append(el('span', event.company_name, { class: 'col-start-3 truncate text-xs text-slate-500' }));
        item.append(link);
        list.append(item);
    });
    section.append(list);
}

// 締切が近いもの（ES締切の予定とタスクを混ぜて期限の近い順。最大10件は API-14 側）
function renderDueSoon(items) {
    const section = document.getElementById('near-deadlines');
    section.querySelector('[data-dashboard-loading]')?.remove();
    section.setAttribute('aria-busy', 'false');
    if (items.length === 0) {
        section.append(el('p', '3日以内の締切はありません', { class: 'mt-5 rounded-lg border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-500' }));
        return;
    }
    const list = el('ul', null, { class: 'mt-3 divide-y divide-slate-100' });
    items.forEach((item) => {
        const d = dateLabel(item.due_at);
        const kind = item.kind === 'event' ? 'ES締切' : 'タスク';
        const href = item.kind === 'event' ? `/calendar?date=${item.due_at}` : '/tasks';
        const row = el('li', null, { class: 'py-2.5' });
        const link = el('a', null, { href, class: 'grid grid-cols-[64px_52px_minmax(0,1fr)] items-center gap-2 text-sm text-red-700 hover:text-red-800' });
        link.append(
            el('span', `${d.month}/${d.day}（${d.weekday}）`, { class: 'font-bold' }),
            el('span', kind, { class: 'text-xs font-bold' }),
            el('span', item.title, { class: 'truncate font-bold' }),
        );
        if (item.company_name) link.append(el('span', item.company_name, { class: 'col-start-3 truncate text-xs text-red-400' }));
        row.append(link);
        list.append(row);
    });
    section.append(list);
}

// 選考状況（確定9種のタイルを固定順で表示。0件でもタイルを出す）
function renderStatusCounts(counts) {
    const section = document.getElementById('status-counts');
    section.querySelector('[data-dashboard-loading]')?.remove();
    section.setAttribute('aria-busy', 'false');
    const grid = el('div', null, { class: 'mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-9' });
    SELECTION_STATUSES.forEach((status) => {
        const link = el('a', null, {
            href: `/companies?status=${encodeURIComponent(status)}`,
            class: 'flex min-h-[72px] min-w-0 flex-col justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-3 transition hover:border-brand-light hover:bg-brand-bg',
        });
        link.append(
            el('span', status, { class: 'truncate text-xs text-slate-600' }),
            el('strong', `${counts[status] ?? 0}件`, { class: 'text-xl font-bold text-navy' }),
        );
        grid.append(link);
    });
    section.append(grid);
}

// 未完了タスク（期限切れを最上位に赤字。並びは API-14 側）
function renderOpenTasks(tasks) {
    const section = document.getElementById('open-tasks');
    section.querySelector('[data-dashboard-loading]')?.remove();
    section.setAttribute('aria-busy', 'false');
    if (tasks.length === 0) {
        section.append(el('p', '未完了のタスクはありません', { class: 'mt-5 rounded-lg border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-500' }));
        return;
    }
    const today = todayJst();
    const list = el('ul', null, { class: 'mt-3 divide-y divide-slate-100' });
    tasks.forEach((task) => {
        const d = dateLabel(task.due_date);
        const overdue = task.due_date < today;
        const row = el('li', null, { class: 'py-2.5' });
        const link = el('a', null, { href: '/tasks', class: overdue ? 'grid grid-cols-[64px_minmax(0,1fr)] items-center gap-2 text-sm text-red-700 hover:text-red-800' : 'grid grid-cols-[64px_minmax(0,1fr)] items-center gap-2 text-sm text-slate-700 hover:text-brand' });
        link.append(
            el('span', overdue ? '期限切れ' : `${d.month}/${d.day}（${d.weekday}）`, { class: 'font-bold' }),
            el('span', task.title, { class: 'truncate font-bold' }),
        );
        if (task.company_name) link.append(el('span', task.company_name, { class: 'col-start-2 truncate text-xs text-slate-500' }));
        row.append(link);
        list.append(row);
    });
    section.append(list);
}
