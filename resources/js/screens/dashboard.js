import { api } from '../lib/api.js';
import { SELECTION_STATUSES } from '../lib/constants.js';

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

// 'YYYY-MM-DD'（日本時間の暦日）の表示部品
function dateLabel(dateStr) {
    const [y, m, d] = dateStr.split('-').map(Number);
    return { month: m, day: d, weekday: WEEKDAYS[new Date(Date.UTC(y, m - 1, d)).getUTCDay()] };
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
