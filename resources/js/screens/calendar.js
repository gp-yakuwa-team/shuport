import { api } from '../lib/api.js';
import { openEventForm } from './modals/event-form.js';

// No.8 スケジュール カレンダー（画面詳細設計書「マイページ・企業管理・スケジュール」v0.4 6章）。
// 予定の取得は API-28（start・end は日本時間の暦日）。表示は予定（events）のみで、
// タスクは表示しない（確定）。月表示と週表示を切り替えられる。

const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

function fmt(y, m, d) {
    return `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

function parseDateStr(s) {
    const [y, m, d] = s.split('-').map(Number);
    return { y, m, d };
}

function addDays(dateStr, days) {
    const { y, m, d } = parseDateStr(dateStr);
    const t = new Date(Date.UTC(y, m - 1, d) + days * 86400000);
    return fmt(t.getUTCFullYear(), t.getUTCMonth() + 1, t.getUTCDate());
}

function weekdayOf(dateStr) {
    const { y, m, d } = parseDateStr(dateStr);
    return new Date(Date.UTC(y, m - 1, d)).getUTCDay();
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

function timeOf(iso) {
    return iso.slice(11, 16);
}

function el(tag, text, attrs = {}) {
    const node = document.createElement(tag);
    if (text != null) node.textContent = text;
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    return node;
}

export default async function init() {
    const params = new URLSearchParams(location.search);
    let view = 'month'; // 'month' | 'week'
    // ダッシュボードから来たときは、その日を含む表示にする
    let cursor = params.get('date') || todayJst();
    let events = [];

    const grid = document.getElementById('calendar-grid');
    const list = document.getElementById('event-list');
    const title = document.getElementById('calendar-title');
    const notice = document.getElementById('calendar-notice');

    // 表示範囲（月表示はグリッドの端まで、週表示は日曜始まりの7日間）
    function range() {
        if (view === 'week') {
            const start = addDays(cursor, -weekdayOf(cursor));
            return { start, end: addDays(start, 6) };
        }
        const { y, m } = parseDateStr(cursor);
        const first = fmt(y, m, 1);
        const start = addDays(first, -weekdayOf(first));
        return { start, end: addDays(start, 41) };
    }

    async function load() {
        const { start, end } = range();
        try {
            events = await api(`/api/v1/events?start=${start}&end=${end}`);
        } catch {
            events = [];
        }
        render();
    }

    function render() {
        const { start, end } = range();
        const { y, m } = parseDateStr(cursor);
        title.textContent =
            view === 'month'
                ? `${y}年${m}月`
                : `${start.replaceAll('-', '/')} 〜 ${end.replaceAll('-', '/')}`;
        renderGrid(start);
        renderList(start, end);
    }

    function renderGrid(start) {
        grid.replaceChildren();
        const head = el('div');
        head.classList.add('calendar-weekdays');
        WEEKDAYS.forEach((w) => head.append(el('span', w)));
        grid.append(head);

        const today = todayJst();
        const { m: cursorMonth } = parseDateStr(cursor);
        const days = view === 'month' ? 42 : 7;
        for (let i = 0; i < days; i += 1) {
            const dateStr = addDays(start, i);
            const { m, d } = parseDateStr(dateStr);
            const cell = el('div');
            cell.classList.add('calendar-day');
            if (view === 'month' && m !== cursorMonth) cell.classList.add('is-outside');
            if (dateStr === today) cell.classList.add('is-today');
            const dayBtn = el('button', String(d), { type: 'button' });
            dayBtn.addEventListener('click', () => openEventForm({ date: dateStr, onSaved: load, onOverlap: showOverlap }));
            cell.append(dayBtn);
            events
                .filter((e) => e.start_at.slice(0, 10) === dateStr)
                .slice(0, 3)
                .forEach((event) => {
                    const chip = el('button', `${timeOf(event.start_at)} ${event.title}`, { type: 'button' });
                    if (isDeadlineNear(event)) chip.classList.add('text-red-700');
                    chip.addEventListener('click', () => openEventForm({ event, onSaved: load, onOverlap: showOverlap }));
                    cell.append(chip);
                });
            grid.append(cell);
        }
    }

    function renderList(start, end) {
        list.replaceChildren();
        const inRange = events.filter((e) => {
            const day = e.start_at.slice(0, 10);
            return day >= start && day <= end;
        });
        if (inRange.length === 0) {
            list.append(el('li', view === 'month' ? 'この月の予定はありません' : 'この週の予定はありません'));
            return;
        }
        inRange.forEach((event) => {
            const day = event.start_at.slice(0, 10);
            const { m, d } = parseDateStr(day);
            const label = `${m}/${d}（${WEEKDAYS[weekdayOf(day)]}）${timeOf(event.start_at)} ${event.event_type} ${event.title}`;
            const btn = el('button', label, { type: 'button' });
            if (isDeadlineNear(event)) btn.classList.add('text-red-700');
            btn.addEventListener('click', () => openEventForm({ event, onSaved: load, onOverlap: showOverlap }));
            const item = el('li');
            item.append(btn);
            if (event.company_name) item.append(el('span', `（${event.company_name}）`));
            list.append(item);
        });
    }

    // ES締切のうち、本日〜3日後以内に期限を迎えるものを強調する（F-5）
    function isDeadlineNear(event) {
        if (event.event_type !== 'ES締切') return false;
        const day = event.start_at.slice(0, 10);
        const today = todayJst();
        return day >= today && day <= addDays(today, 3);
    }

    document.getElementById('btn-prev-month')?.addEventListener('click', () => {
        if (view === 'month') {
            const { y, m } = parseDateStr(cursor);
            const prev = new Date(Date.UTC(y, m - 2, 1));
            cursor = fmt(prev.getUTCFullYear(), prev.getUTCMonth() + 1, 1);
        } else {
            cursor = addDays(cursor, -7);
        }
        load();
    });
    document.getElementById('btn-next-month')?.addEventListener('click', () => {
        if (view === 'month') {
            const { y, m } = parseDateStr(cursor);
            const next = new Date(Date.UTC(y, m, 1));
            cursor = fmt(next.getUTCFullYear(), next.getUTCMonth() + 1, 1);
        } else {
            cursor = addDays(cursor, 7);
        }
        load();
    });
    document.getElementById('btn-today')?.addEventListener('click', () => {
        cursor = todayJst();
        load();
    });
    document.getElementById('btn-view-month')?.addEventListener('click', () => {
        view = 'month';
        load();
    });
    document.getElementById('btn-view-week')?.addEventListener('click', () => {
        view = 'week';
        load();
    });
    document.getElementById('btn-add-event')?.addEventListener('click', () =>
        openEventForm({ date: todayJst(), onSaved: load, onOverlap: showOverlap }),
    );

    // 保存時に重なりの警告が返ったら、上部に知らせる（API-29・30 は保存してから warnings で返す）
    function showOverlap() {
        if (notice) {
            notice.textContent = '時間帯が重なる予定が存在します（保存しました）';
            notice.hidden = false;
        }
    }

    await load();
}
