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
    let me;
    let data;
    try {
        [me, data] = await Promise.all([api('/api/v1/me'), api('/api/v1/dashboard')]);
    } catch {
        document.getElementById('load-error').hidden = false;
        return;
    }

    // LINE通知停止バナー：一般ユーザーかつ LINE 連携済みで、停止中のときだけ出す
    if (!me?.is_demo && me?.line_linked && data.line_digest_suspended) {
        document.getElementById('line-suspension-banner').hidden = false;
    }

    renderUpcoming(data.upcoming_events ?? []);
    renderDueSoon(data.due_soon ?? []);
    renderStatusCounts(data.selection_status_counts ?? {});
    renderOpenTasks(data.incomplete_tasks ?? []);
}

// 直近7日間の選考予定（開始日時順。先頭10件までの制限は API-14 側）
function renderUpcoming(events) {
    const section = document.getElementById('upcoming-events');
    if (events.length === 0) {
        section.append(el('p', '直近7日間の予定はありません'));
        return;
    }
    const list = el('ul');
    events.forEach((event) => {
        const p = jstParts(event.start_at);
        const label = `${p.month}/${p.day}（${p.weekday}）${p.hour}:${p.minute} ${event.title}`;
        const item = el('li');
        item.append(el('a', label, { href: `/calendar?date=${event.start_at.slice(0, 10)}` }));
        if (event.company_name) item.append(el('span', `（${event.company_name}）`));
        list.append(item);
    });
    section.append(list);
}

// 締切が近いもの（ES締切の予定とタスクを混ぜて期限の近い順。最大10件は API-14 側）
function renderDueSoon(items) {
    const section = document.getElementById('near-deadlines');
    if (items.length === 0) {
        section.append(el('p', '3日以内の締切はありません'));
        return;
    }
    const list = el('ul');
    items.forEach((item) => {
        const d = dateLabel(item.due_at);
        const kind = item.kind === 'event' ? 'ES締切' : 'タスク';
        const label = `${d.month}/${d.day}（${d.weekday}）まで ${kind}：${item.title}`;
        const href = item.kind === 'event' ? `/calendar?date=${item.due_at}` : '/tasks';
        const row = el('li');
        row.classList.add('text-red-700');
        row.append(el('a', label, { href }));
        if (item.company_name) row.append(el('span', `（${item.company_name}）`));
        list.append(row);
    });
    section.append(list);
}

// 選考状況（確定9種のタイルを固定順で表示。0件でもタイルを出す）
function renderStatusCounts(counts) {
    const section = document.getElementById('status-counts');
    const grid = el('div');
    SELECTION_STATUSES.forEach((status) => {
        const link = el('a', null, { href: `/companies?status=${encodeURIComponent(status)}` });
        link.append(el('span', status), el('strong', `${counts[status] ?? 0}件`));
        grid.append(link);
    });
    section.append(grid);
}

// 未完了タスク（期限切れを最上位に赤字。並びは API-14 側）
function renderOpenTasks(tasks) {
    const section = document.getElementById('open-tasks');
    if (tasks.length === 0) {
        section.append(el('p', '未完了のタスクはありません'));
        return;
    }
    const today = todayJst();
    const list = el('ul');
    tasks.forEach((task) => {
        const d = dateLabel(task.due_date);
        const overdue = task.due_date < today;
        const label = overdue
            ? `期限切れ ${d.month}/${d.day} ${task.title}`
            : `${d.month}/${d.day}（${d.weekday}）まで ${task.title}`;
        const row = el('li');
        if (overdue) row.classList.add('text-red-700');
        row.append(el('a', label, { href: '/tasks' }));
        if (task.company_name) row.append(el('span', `（${task.company_name}）`));
        list.append(row);
    });
    section.append(list);
}
