import { api } from '../lib/api.js';
import { highlight, showToast } from '../lib/feedback.js';
import { setupStickyToolbar } from '../lib/sticky-toolbar.js';
import { openEventForm } from './modals/event-form.js';

// No.8 スケジュール カレンダー（画面詳細設計書「マイページ・企業管理・スケジュール」v0.4 6章）。
// 予定の取得は API-28（start・end は日本時間の暦日）。表示は予定（events）のみで、
// タスクは表示しない（確定）。月表示・週表示・日表示を切り替えられる。
// 表示は2段階：枠（年月・曜日・日付のマスと一覧の「読み込み中」）を先に描き、
// 予定が届いたらチップと一覧を差し込む。読み込みの失敗は一覧に明示する。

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
    let view = 'month'; // 'month' | 'week' | 'day'
    // ダッシュボードから来たときは、その日を含む表示にする
    let cursor = params.get('date') || todayJst();
    let events = [];

    const grid = document.getElementById('calendar-grid');
    // 日をまたぐ予定の帯を置く場所（週・日表示では、曜日と日にちの見出しの直下に枠の中で作る）
    let bandsSlot = null;
    const list = document.getElementById('event-list');
    const title = document.getElementById('calendar-title');
    const year = document.getElementById('calendar-year');
    const notice = document.getElementById('calendar-notice');

    // 年・前へ／次へ・表示の切り替え・予定を登録の操作バー（calendar.blade.php の calendar-toolbar）。固定されている間の見た目を切り替える
    setupStickyToolbar(document.getElementById('calendar-toolbar'));

    // 日付ごとのマス（予定のチップを後から差し込むため、枠の描画時に控える）
    let cellsByDate = new Map();
    let monthWeeks = [];
    // 読み込みの世代。古い読み込みの結果は画面に反映しない
    let loadSeq = 0;

    // 表示範囲（月表示はグリッドの端まで、週表示は日曜始まりの7日間）
    function range() {
        if (view === 'day') return { start: cursor, end: cursor };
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
        const seq = (loadSeq += 1);
        // 枠（年月・マス・一覧の骨組み）を先に描き、予定は届いてから差し込む
        renderFrame();
        // 読み込み中は全体を薄くして、読み込み中だと分かるようにする
        grid.classList.add('is-loading-fade');
        list.classList.add('is-loading-fade');
        const { start, end } = range();
        let failed = false;
        try {
            events = await api(`/api/v1/events?start=${start}&end=${end}`);
        } catch {
            failed = true;
            events = [];
        }
        if (seq !== loadSeq) return; // 先に始めた読み込みの結果は捨てる
        grid.classList.remove('is-loading-fade');
        list.classList.remove('is-loading-fade');
        if (failed) {
            list.replaceChildren(
                el('li', '予定の読み込みに失敗しました。時間をおいて、もう一度開いてください', { class: 'py-3 text-sm text-red-700' }),
            );
            return;
        }
        fillEvents();
    }

    // 枠だけを描く。予定データが無くても、日付だけで描ける部分
    function renderFrame() {
        const { start, end } = range();
        const { y, m } = parseDateStr(cursor);
        if (year) year.textContent = `${y}年`;
        if (view === 'month') {
            title.textContent = `${m}月`;
        } else if (view === 'day') {
            const { d } = parseDateStr(cursor);
            title.textContent = `${m}月${d}日`;
        } else {
            const sm = parseDateStr(start);
            const em = parseDateStr(end);
            title.textContent = `${sm.m}月${sm.d}日 〜 ${em.m}月${em.d}日`;
        }
        // 表示切替ボタンの選択状態（月表示・週表示・日表示）
        const seg = (active) =>
            active
                ? 'h-10 w-10 shrink-0 rounded-xl border border-slate-300 bg-brand-bg p-0 text-sm font-bold text-navy'
                : 'h-10 w-10 shrink-0 rounded-xl border border-slate-300 bg-white p-0 text-sm text-slate-600';
        const btnMonth = document.getElementById('btn-view-month');
        const btnWeek = document.getElementById('btn-view-week');
        const btnDay = document.getElementById('btn-view-day');
        const btnToday = document.getElementById('btn-today');
        if (btnMonth) btnMonth.className = seg(view === 'month');
        if (btnWeek) btnWeek.className = seg(view === 'week');
        if (btnDay) btnDay.className = seg(view === 'day');
        if (btnMonth) btnMonth.textContent = '月';
        if (btnWeek) btnWeek.textContent = '週';
        if (btnDay) btnDay.textContent = '日';
        if (btnToday) btnToday.textContent = '今日';
        renderGridSkeleton(start);
        // 一覧は、読み込み中は骨組みを出す（「予定はありません」とは出さない）
        const skeleton = document.createDocumentFragment();
        for (let i = 0; i < 3; i += 1) {
            const row = el('li', null, { class: 'py-2.5' });
            row.append(el('div', null, { class: 'skeleton-bar h-4 w-2/3' }));
            skeleton.append(row);
        }
        list.replaceChildren(skeleton);
    }

    function renderGridSkeleton(start) {
        grid.replaceChildren();
        cellsByDate = new Map();
        monthWeeks = [];
        grid.classList.toggle('calendar-day-view', view === 'day');
        grid.classList.toggle('calendar-week-view', view === 'week');
        bandsSlot = null;

        if (view === 'day') {
            // 曜日と日にちの見出しを、時間の枠の上に置く（週表示の見出しと同じ形）
            const dayHead = el('div', null, { class: 'calendar-hour-row' });
            dayHead.append(el('span', '', { class: 'calendar-hour-label' }));
            const { d } = parseDateStr(cursor);
            const dayWeekday = el('button', null, { type: 'button', class: 'calendar-weekday-button' });
            dayWeekday.append(
                el('span', WEEKDAYS[weekdayOf(cursor)], { class: 'calendar-weekday-name' }),
                el('span', `${d}日`, { class: 'calendar-weekday-date' }),
            );
            dayWeekday.onclick = () => openEventForm({ date: cursor, onSaved: afterSave, onOverlap: showOverlap });
            if (cursor === todayJst()) dayWeekday.classList.add('is-today');
            dayHead.append(dayWeekday);
            grid.append(dayHead);
            bandsSlot = el('div', null, { class: 'calendar-bands-slot' });
            bandsSlot.hidden = true;
            grid.append(bandsSlot);
            for (let hour = 0; hour < 24; hour += 1) {
                const time = `${String(hour).padStart(2, '0')}:00`;
                const row = el('div', null, { class: 'calendar-hour-row' });
                row.append(el('span', time, { class: 'calendar-hour-label' }));
                const lane = el('button', null, {
                    type: 'button',
                    class: 'calendar-hour-lane',
                    'aria-label': `${cursor} ${time}に予定を登録`,
                });
                lane.onclick = () =>
                    openEventForm({ date: cursor, time, onSaved: afterSave, onOverlap: showOverlap });
                row.append(lane);
                grid.append(row);
                cellsByDate.set(`${cursor}T${time}`, lane);
            }
            return;
        }

        if (view === 'week') {
            grid.append(el('span', '', { class: 'calendar-hour-label' }));
            for (let i = 0; i < 7; i += 1) {
                const dateStr = addDays(start, i);
                const { d } = parseDateStr(dateStr);
                const weekday = el('button', null, {
                    type: 'button',
                    class: 'calendar-weekday-button',
                });
                weekday.append(
                    el('span', WEEKDAYS[i], { class: 'calendar-weekday-name' }),
                    el('span', `${d}日`, { class: 'calendar-weekday-date' }),
                );
                weekday.onclick = () => openEventForm({ date: dateStr, onSaved: afterSave, onOverlap: showOverlap });
                if (dateStr === todayJst()) weekday.classList.add('is-today');
                grid.append(weekday);
            }
            // 日をまたぐ予定の帯の場所は、見出しの直下に枠の1行として作る
            bandsSlot = el('div', null, { class: 'calendar-bands-slot' });
            bandsSlot.style.gridColumn = '1 / -1';
            bandsSlot.hidden = true;
            grid.append(bandsSlot);
            for (let hour = 0; hour < 24; hour += 1) {
                const time = `${String(hour).padStart(2, '0')}:00`;
                grid.append(el('span', time, { class: 'calendar-hour-label' }));
                for (let i = 0; i < 7; i += 1) {
                    const dateStr = addDays(start, i);
                    const lane = el('button', null, {
                        type: 'button',
                        class: 'calendar-week-lane',
                        'aria-label': `${dateStr} ${time}に予定を登録`,
                    });
                    lane.onclick = () =>
                        openEventForm({ date: dateStr, time, onSaved: afterSave, onOverlap: showOverlap });
                    grid.append(lane);
                    cellsByDate.set(`${dateStr}T${time}`, lane);
                }
            }
            return;
        }

        const head = el('div');
        head.classList.add('calendar-weekdays');
        WEEKDAYS.forEach((w) => head.append(el('span', w)));
        grid.append(head);

        const today = todayJst();
        const { m: cursorMonth } = parseDateStr(cursor);
        for (let week = 0; week < 6; week += 1) {
            const weekGrid = el('div', null, { class: 'calendar-month-week' });
            const dates = [];
            for (let day = 0; day < 7; day += 1) {
                const dateStr = addDays(start, week * 7 + day);
                const { m, d } = parseDateStr(dateStr);
                const dayCell = el('div', null, { class: 'calendar-month-date' });
                if (m !== cursorMonth) dayCell.classList.add('is-outside');
                if (dateStr === today) dayCell.classList.add('is-today');
                const dayBtn = el('button', String(d), { type: 'button', class: 'calendar-daynum' });
                dayBtn.addEventListener('click', () => openEventForm({ date: dateStr, onSaved: afterSave, onOverlap: showOverlap }));
                dayCell.append(dayBtn);
                weekGrid.append(dayCell);
                dates.push(dateStr);
            }
            dates.forEach((dateStr, index) => {
                const cell = el('div', null, { class: 'calendar-month-events' });
                cell.style.gridRow = '2';
                cell.style.gridColumn = String(index + 1);
                weekGrid.append(cell);
                cellsByDate.set(dateStr, cell);
            });
            const overlay = el('div', null, { class: 'calendar-month-overlay' });
            weekGrid.append(overlay);
            monthWeeks.push({ dates, overlay });
            grid.append(weekGrid);
        }
    }

    // 予定が届いたら、マスへチップを差し込み、一覧を描く
    function fillEvents() {
        if (view === 'day' || view === 'week' || view === 'month') {
            renderMultiDayBands();
        }
        if (view === 'day') {
            for (let hour = 0; hour < 24; hour += 1) {
                const lane = cellsByDate.get(`${cursor}T${String(hour).padStart(2, '0')}:00`);
                if (!lane) continue;
                events
                    .filter((e) => e.start_at.slice(0, 10) === cursor)
                    .filter((e) => !isBandEvent(e))
                    .filter((e) => Number(e.start_at.slice(11, 13)) === hour)
                    .forEach((event) => {
                        appendHourEvent(lane, event, hour, 1);
                        lane.setAttribute('aria-label', `${timeOf(event.start_at)} ${event.title}を編集`);
                        lane.onclick = () => openEventForm({ event, onSaved: afterSave, onOverlap: showOverlap });
                    });
            }
            renderList();
            return;
        }
        if (view === 'week') {
            const { start } = range();
            for (let hour = 0; hour < 24; hour += 1) {
                const time = `${String(hour).padStart(2, '0')}:00`;
                for (let i = 0; i < 7; i += 1) {
                    const dateStr = addDays(start, i);
                    const lane = cellsByDate.get(`${dateStr}T${time}`);
                    if (!lane) continue;
                    events
                        .filter((e) => e.start_at.slice(0, 10) === dateStr)
                        .filter((e) => !isBandEvent(e))
                        .filter((e) => Number(e.start_at.slice(11, 13)) === hour)
                        .forEach((event) => {
                            appendHourEvent(lane, event, hour, 1);
                            lane.setAttribute('aria-label', `${timeOf(event.start_at)} ${event.title}を編集`);
                            lane.onclick = () => openEventForm({ event, onSaved: afterSave, onOverlap: showOverlap });
                        });
                }
            }
            renderList();
            return;
        }
        cellsByDate.forEach((cell, dateStr) => {
            events
                .filter((e) => e.start_at.slice(0, 10) === dateStr)
                .filter((e) => !isBandEvent(e))
                .slice(0, 3)
                .forEach((event) => {
                    const chip = el('button', `${timeOf(event.start_at)} ${event.title}`, { type: 'button', class: 'calendar-chip', 'data-event-id': event.id });
                    if (isDeadlineNear(event)) chip.classList.add('text-red-700');
                    chip.addEventListener('click', () => openEventForm({ event, onSaved: afterSave, onOverlap: showOverlap }));
                    cell.append(chip);
                });
        });
        renderList();
    }

    function appendHourEvent(lane, event, slotHour, slotLength) {
        const chip = el('span', `${timeOf(event.start_at)} ${event.title}`, { class: 'calendar-hour-chip', 'data-event-id': event.id });
        if (event.end_at && !hasMultiDaySpan(event)) {
            const startMinutes = Number(event.start_at.slice(11, 13)) * 60 + Number(event.start_at.slice(14, 16));
            const endMinutes = Number(event.end_at.slice(11, 13)) * 60 + Number(event.end_at.slice(14, 16));
            if (endMinutes > startMinutes) {
                const rowGap = Number.parseFloat(getComputedStyle(grid).rowGap) || 0;
                const hourHeight = (lane.getBoundingClientRect().height + rowGap) / slotLength;
                lane.classList.add('calendar-lane-has-event-span');
                chip.classList.add('calendar-hour-chip-span');
                chip.style.top = `${((startMinutes - slotHour * 60) / 60) * hourHeight}px`;
                chip.style.height = `${((endMinutes - startMinutes) / 60) * hourHeight}px`;
            }
        }
        lane.append(chip);
    }

    // 終わりが翌日の0時ちょうどの予定は、その日のうちに終わるものとして扱う
    function effectiveEndDate(event) {
        if (!event.end_at) return event.start_at.slice(0, 10);
        const endDate = event.end_at.slice(0, 10);
        const endTime = event.end_at.slice(11);
        if ((endTime === '00:00:00' || endTime === '00:00') && endDate > event.start_at.slice(0, 10)) {
            return addDays(endDate, -1);
        }
        return endDate;
    }

    function hasMultiDaySpan(event) {
        if (!event.end_at) return false;
        return effectiveEndDate(event) !== event.start_at.slice(0, 10);
    }

    // 日をまたぐ予定か。日をまたいでも24時間に満たない短い予定は、開始日だけの予定として出す
    function isBandEvent(event) {
        if (!hasMultiDaySpan(event)) return false;
        const startDate = event.start_at.slice(0, 10);
        if (effectiveEndDate(event) !== addDays(startDate, 1)) return true;
        const ms = Date.parse(event.end_at.replace(' ', 'T')) - Date.parse(event.start_at.replace(' ', 'T'));
        return ms >= 24 * 60 * 60 * 1000;
    }

    function renderMultiDayBands() {
        if (view === 'month') {
            // カレンダーの枠はそのままにして、予定の層を上に重ねる。日をまたぐ予定は週の層の上に1本で置き、
            // ふつうの予定はその下に流れるよう、マスの上の余白を層の高さぶん空ける
            const bandEvents = events
                .filter((event) => isBandEvent(event))
                .sort(
                    (a, b) =>
                        a.start_at.localeCompare(b.start_at) ||
                        effectiveEndDate(b).localeCompare(effectiveEndDate(a)),
                );
            const laneEndsAll = [];
            const laneByEventId = new Map();
            bandEvents.forEach((event) => {
                const startDate = event.start_at.slice(0, 10);
                let lane = laneEndsAll.findIndex((laneEnd) => laneEnd < startDate);
                if (lane === -1) lane = laneEndsAll.length;
                laneEndsAll[lane] = effectiveEndDate(event);
                laneByEventId.set(event.id, lane);
            });

            monthWeeks.forEach(({ dates, overlay }) => {
                overlay.replaceChildren();
                const weekStart = dates[0];
                const weekEnd = dates[6];
                const weekEvents = bandEvents.filter(
                    (event) => event.start_at.slice(0, 10) <= weekEnd && effectiveEndDate(event) >= weekStart,
                );
                let maxLane = -1;
                weekEvents.forEach((event) => {
                    const eventStart = event.start_at.slice(0, 10);
                    const eventEnd = effectiveEndDate(event);
                    const segmentStart = eventStart < weekStart ? weekStart : eventStart;
                    const segmentEnd = eventEnd > weekEnd ? weekEnd : eventEnd;
                    const lane = laneByEventId.get(event.id);
                    if (lane > maxLane) maxLane = lane;
                    const startInfo = parseDateStr(eventStart);
                    const endInfo = parseDateStr(eventEnd);
                    const bar = el('button', event.title, {
                        type: 'button',
                        class: 'calendar-band calendar-overlay-bar',
                        'data-event-id': event.id,
                        'aria-label': `${startInfo.m}/${startInfo.d} 〜 ${endInfo.m}/${endInfo.d} ${event.title}`,
                    });
                    bar.style.gridColumn = `${dates.indexOf(segmentStart) + 1} / ${dates.indexOf(segmentEnd) + 2}`;
                    bar.style.gridRow = String(lane + 1);
                    bar.addEventListener('click', () =>
                        openEventForm({ event, onSaved: afterSave, onOverlap: showOverlap }),
                    );
                    overlay.append(bar);
                });
                const lanes = maxLane + 1;
                dates.forEach((dateStr) => {
                    const cell = cellsByDate.get(dateStr);
                    if (cell) cell.style.paddingTop = lanes > 0 ? `${0.375 + lanes * 1.625}rem` : '';
                });
            });
            return;
        }
        if (!bandsSlot) return;
        bandsSlot.replaceChildren();
        const { start, end } = range();
        const multiDayEvents = events.filter((event) => {
            if (!isBandEvent(event)) return false;
            const eventStart = event.start_at.slice(0, 10);
            const eventEnd = effectiveEndDate(event);
            return eventStart <= end && eventEnd >= start;
        });
        if (multiDayEvents.length === 0) {
            bandsSlot.hidden = true;
            return;
        }
        bandsSlot.hidden = false;
        if (view === 'week') {
            // 週の帯は、枠（列の線）を全部描いてから、帯だけをその上に重ねる（月表示と同じ作り）。
            // 帯を枠のマスとして置くと帯の幅だけ列の線が消えるため、線は枠の側に残す。
            // 重なる予定だけ段を分け、重ならない予定は同じ段に並べる
            const sorted = [...multiDayEvents].sort(
                (a, b) =>
                    a.start_at.localeCompare(b.start_at) ||
                    effectiveEndDate(b).localeCompare(effectiveEndDate(a)),
            );
            const laneEnds = [];
            const placements = [];
            sorted.forEach((event) => {
                const eventStart = event.start_at.slice(0, 10);
                const eventEnd = effectiveEndDate(event);
                const visibleStart = eventStart < start ? start : eventStart;
                const visibleEnd = eventEnd > end ? end : eventEnd;
                let startIndex = 0;
                let endIndex = 6;
                for (let i = 0; i < 7; i += 1) {
                    const dateStr = addDays(start, i);
                    if (dateStr === visibleStart) startIndex = i;
                    if (dateStr === visibleEnd) endIndex = i;
                }
                let lane = laneEnds.findIndex((laneEnd) => laneEnd < eventStart);
                if (lane === -1) lane = laneEnds.length;
                laneEnds[lane] = eventEnd;
                placements.push({ event, startIndex, endIndex, lane });
            });
            const area = el('div', null, { class: 'calendar-band-area' });
            const frame = el('div', null, { class: 'calendar-band-frame' });
            for (let l = 0; l < laneEnds.length; l += 1) {
                frame.append(el('div', null, { class: 'calendar-band-frame-label' }));
                for (let i = 0; i < 7; i += 1) {
                    frame.append(el('div', null, { class: 'calendar-band-frame-cell' }));
                }
            }
            const overlay = el('div', null, { class: 'calendar-band-overlay' });
            placements.forEach(({ event, startIndex, endIndex, lane }) => {
                const eventStartInfo = parseDateStr(event.start_at.slice(0, 10));
                const eventEndInfo = parseDateStr(effectiveEndDate(event));
                const eventRange = `${eventStartInfo.m}/${eventStartInfo.d} 〜 ${eventEndInfo.m}/${eventEndInfo.d}`;
                const band = el('button', `${eventRange} ${event.title}`, { type: 'button', class: 'calendar-band calendar-overlay-bar', 'data-event-id': event.id });
                band.addEventListener('click', () =>
                    openEventForm({ event, onSaved: afterSave, onOverlap: showOverlap }),
                );
                band.style.gridColumn = `${startIndex + 2} / ${endIndex + 3}`;
                band.style.gridRow = String(lane + 1);
                overlay.append(band);
            });
            area.append(frame, overlay);
            bandsSlot.append(area);
            return;
        }
        multiDayEvents.forEach((event) => {
            const eventStart = event.start_at.slice(0, 10);
            const eventEnd = effectiveEndDate(event);
            const eventStartInfo = parseDateStr(eventStart);
            const eventEndInfo = parseDateStr(eventEnd);
            const eventRange = `${eventStartInfo.m}/${eventStartInfo.d} 〜 ${eventEndInfo.m}/${eventEndInfo.d}`;
            const band = el('button', `${eventRange} ${event.title}`, { type: 'button', class: 'calendar-band', 'data-event-id': event.id });
            band.addEventListener('click', () =>
                openEventForm({ event, onSaved: afterSave, onOverlap: showOverlap }),
            );
            bandsSlot.append(band);
        });
    }

    function renderList() {
        list.replaceChildren();
        let start;
        let end;
        const title = document.getElementById('event-list-title');
        if (view === 'day') {
            start = cursor;
            end = cursor;
            if (title) title.textContent = 'この日の予定';
        } else if (view === 'month') {
            const { y, m } = parseDateStr(cursor);
            start = fmt(y, m, 1);
            const nextMonth = new Date(Date.UTC(y, m, 1));
            end = addDays(fmt(nextMonth.getUTCFullYear(), nextMonth.getUTCMonth() + 1, 1), -1);
            if (title) title.textContent = 'この月の予定';
        } else {
            ({ start, end } = range());
            if (title) title.textContent = 'この週の予定';
        }
        const inRange = events.filter((e) => {
            const eventStart = e.start_at.slice(0, 10);
            const eventEnd = e.end_at ? e.end_at.slice(0, 10) : eventStart;
            return eventStart <= end && eventEnd >= start;
        });
        if (inRange.length === 0) {
            const emptyText = view === 'month'
                ? 'この月の予定はありません'
                : view === 'week'
                    ? 'この週の予定はありません'
                    : 'この日の予定はありません';
            list.append(el('li', emptyText, { class: 'py-3 text-sm text-slate-500' }));
            return;
        }
        inRange.forEach((event) => {
            const day = event.start_at.slice(0, 10);
            const { m, d } = parseDateStr(day);
            const label = `${m}/${d}（${WEEKDAYS[weekdayOf(day)]}）${timeOf(event.start_at)} ${event.event_type} ${event.title}`;
            const btn = el('button', label, { type: 'button', class: 'text-left text-slate-700 hover:text-brand', 'data-event-id': event.id });
            if (isDeadlineNear(event)) btn.classList.add('text-red-700');
            btn.addEventListener('click', () => openEventForm({ event, onSaved: afterSave, onOverlap: showOverlap }));
            const item = el('li', null, { class: 'py-2.5 text-sm' });
            item.append(btn);
            if (event.company_name) item.append(el('span', `（${event.company_name}）`, { class: 'text-xs text-slate-500' }));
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
        } else if (view === 'day') {
            cursor = addDays(cursor, -1);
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
        } else if (view === 'day') {
            cursor = addDays(cursor, 1);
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
    document.getElementById('btn-view-day')?.addEventListener('click', () => {
        view = 'day';
        load();
    });
    document.getElementById('btn-add-event')?.addEventListener('click', () =>
        openEventForm({ date: todayJst(), onSaved: afterSave, onOverlap: showOverlap }),
    );

    // 保存時に重なりの警告が返ったら、上部に知らせる（API-29・30 は保存してから warnings で返す）
    function showOverlap() {
        if (notice) {
            notice.textContent = '時間帯が重なる予定が存在します（保存しました）';
            notice.hidden = false;
        }
    }

    // 予定を登録・編集した後：予定を読み直し、保存した予定（チップ・帯・一覧の行）を強調して、
    // 画面の下のトーストで知らせる（2026年12月15日 決定）。
    // 表示している範囲の外の予定は、強調せずにトーストだけ出す。削除の後は saved が無いので、読み直しだけ行う
    async function afterSave(saved, created) {
        await load();
        if (!saved) return;
        // 予定登録モーダルの form にも data-event-id が付くので、form は強調しない
        highlight(document.querySelectorAll(`[data-event-id="${CSS.escape(String(saved.id))}"]:not(form)`));
        showToast(created ? '予定を登録しました' : '予定を保存しました');
    }

    await load();
}
