import { api } from '../lib/api.js';
import { dateLabel, daysLeft, dueGroup, remaining, todayJst } from '../lib/due-date.js';
import { openTaskForm } from './modals/task-form.js';
import { highlight } from '../lib/feedback.js';
import { setupStickyToolbar } from '../lib/sticky-toolbar.js';
import { groupByCompany, setupTaskFilter } from './tasks-filter.js';

// No.9 スケジュール タスク一覧（詳細設計書 第4章 No.9）。
// 一覧は API-32、登録は API-33、変更は API-34（全項目の置き換え）。
// 初期表示は「すべて」で、未完了を上・完了済みを下に表示する（確定）。
// 一覧は完了済みも含めて1回で取り、タブ・絞り込み・並び替えと区分は画面の中で行う
// （区分・フォルダ・「元に戻す」は 2026-12-10 の指示。文書の改訂待ち）。
// 編集（M3）は、行を押して開く。鉛筆のボタンは置かない（2026-12-11 の指示。文書の改訂待ち）。

const svg = (cls, body) =>
    `<svg viewBox="0 0 24 24" class="${cls}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`;
const ALERT_SVG = svg('h-[18px] w-[18px] shrink-0', '<circle cx="12" cy="12" r="10"></circle><path d="M12 8v4M12 16h.01"></path>');
const CHEVRON_RIGHT_SVG = svg('h-4 w-4 shrink-0 text-slate-600', '<path d="m9 18 6-6-6-6"></path>');
const CHEVRON_DOWN_SVG = svg('h-4 w-4 shrink-0 text-slate-600', '<path d="m6 9 6 6 6-6"></path>');
const FOLDER_SVG = svg('h-5 w-5 shrink-0 text-navy', '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"></path>');
const FOLDER_OPEN_SVG = svg('h-5 w-5 shrink-0 text-navy', '<path d="m6 14 1.5-2.9A2 2 0 0 1 9.24 10H20a2 2 0 0 1 1.94 2.5l-1.54 6a2 2 0 0 1-1.95 1.5H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.9a2 2 0 0 1 1.69.9l.81 1.2a2 2 0 0 0 1.67.9H18a2 2 0 0 1 2 2v2"></path>');

const TAB_BASE = '-mb-px cursor-pointer whitespace-nowrap border-b-2 px-1 pb-3 pt-2 text-sm outline-none transition focus-visible:ring-2 focus-visible:ring-brand';
const TAB_ON = `${TAB_BASE} border-brand font-bold text-navy`;
const TAB_OFF = `${TAB_BASE} border-transparent text-slate-600 hover:text-navy`;

// 通知（「元に戻す」付き）を出しておく時間。「元に戻す」を押す時間を残すため、ほかのトースト（3秒）より少し長くする
// （2026年12月15日 決定で6秒から短くした。秒数は仮）
const TOAST_MS = 4000;

function el(tag, className = '', text = null) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== null) node.textContent = text;
    return node;
}

export default async function init() {
    const list = document.getElementById('task-list');
    const loading = document.getElementById('task-loading');
    const message = document.getElementById('task-message');
    const empty = document.getElementById('task-empty');
    const tabs = [...document.querySelectorAll('[data-filter]')];

    // 表示フィルタ・絞り込み・追加の操作バー（index.blade.php の task-toolbar）。固定されている間の見た目を切り替える
    setupStickyToolbar(document.getElementById('task-toolbar'));

    let tasks = null; // API-32 の応答（完了済みを含む）。取れるまでは null
    let filter = 'all'; // all / open / done
    let doneShown = false; // 「すべて」の「完了済み」を開いているか
    let openFolders = null; // 開いている年（YYYY）・月（YYYY-MM）・企業。初めて出すときに決める
    const saving = new Map(); // 完了の切り替えを送っている途中のタスク（id → 切り替え後の値）

    const panel = setupTaskFilter({
        onChange: () => {
            openFolders = null; // 条件に合う中で、いちばん上のフォルダを開き直す
            render();
        },
    });

    // ---- 取得（API-32） ----

    let loadSeq = 0;
    async function load() {
        const seq = ++loadSeq;
        list.classList.add('is-loading-fade');
        let result;
        try {
            result = await api('/api/v1/tasks?include_done=1');
        } catch {
            result = null;
        }
        if (seq !== loadSeq) return; // 先に始めた読み込みの結果は捨てる
        list.classList.remove('is-loading-fade');
        loading.hidden = true;
        tasks = result;
        panel.setTasks(tasks ?? []);
        render();
    }

    // ---- 表示 ----

    function showMessage(text) {
        message.textContent = text;
        message.hidden = false;
    }

    function render() {
        const shown = panel.apply(tasks ?? []);
        // 応答は期限の昇順。完了の切り替えの後も並びを保つため、ここで並べ直す（sort は安定）
        const open = shown.filter((t) => !t.is_done).sort((a, b) => a.due_date.localeCompare(b.due_date));
        // 完了済みは、今日に近い（期限の新しい）順にする
        const done = shown.filter((t) => t.is_done).sort((a, b) => b.due_date.localeCompare(a.due_date));
        if (panel.sort() === 'far') {
            open.reverse();
            done.reverse();
        }
        panel.showCounts((tasks ?? []).filter((t) => filter === 'all' || t.is_done === (filter === 'done')));

        const counts = { all: shown.length, open: open.length, done: done.length };
        tabs.forEach((tab) => {
            const on = tab.dataset.filter === filter;
            tab.className = on ? TAB_ON : TAB_OFF;
            tab.setAttribute('aria-pressed', String(on));
            tab.querySelector('[data-count]').textContent = tasks ? `（${counts[tab.dataset.filter]}）` : '';
        });

        message.hidden = true;
        empty.hidden = true;
        const blocks = [];
        if (!tasks) {
            // 取得に失敗したときは、空の一覧と区別して表示する（詳細設計書 第4章 No.3 の文言）
            if (loading.hidden) showMessage('読み込めませんでした。再読み込みしてください');
        } else if (tasks.length === 0) {
            empty.hidden = false;
        } else if ({ all: shown, open, done }[filter].length === 0 && panel.isFiltered()) {
            showMessage('条件に合うタスクはありません');
        } else if (filter === 'open' && open.length === 0) {
            showMessage('未完了のタスクはありません');
        } else if (filter === 'done' && done.length === 0) {
            showMessage('完了済みのタスクはありません');
        } else if (filter === 'done') {
            blocks.push(doneTree(done, 'mt-6'));
        } else {
            blocks.push(...openSections(open));
            if (filter === 'all' && done.length > 0) blocks.push(doneSection(done));
        }
        replaceList(blocks);
    }

    // 一覧を作り直しても、キーボードの操作の位置を保つ。
    // 押していた行が一覧から消えたときは、同じ位置に来た行のチェックに移す
    function replaceList(blocks) {
        const active = list.contains(document.activeElement) ? document.activeElement : null;
        const key = active?.dataset.focusKey;
        const index = [...list.querySelectorAll('[data-toggle]')].indexOf(active);
        list.replaceChildren(...blocks);
        if (!key) return;
        const checkboxes = [...list.querySelectorAll('[data-toggle]')];
        const next =
            list.querySelector(`[data-focus-key="${key}"]`) ??
            (index >= 0 ? checkboxes[Math.min(index, checkboxes.length - 1)] : null);
        next?.focus({ preventScroll: true });
    }

    // 未完了の区分。期限の3つの区分（「期限が遠い順」では逆に並べる）か、企業ごとに分ける。0件の区分は出さない
    function openSections(open) {
        const today = todayJst();
        if (panel.sort() === 'company') {
            return groupByCompany(open).map(([, name, items]) =>
                openSection({ title: name, tone: 'text-slate-700', border: 'border-slate-200' }, items, today),
            );
        }
        const groups = [
            { key: 'overdue', title: '期限切れ', tone: 'text-red-700', border: 'border-red-300', icon: ALERT_SVG },
            { key: 'soon', title: '3日以内', tone: 'text-amber-800', border: 'border-slate-200' },
            { key: 'later', title: 'それ以降', tone: 'text-slate-700', border: 'border-slate-200' },
        ];
        if (panel.sort() === 'far') groups.reverse();
        return groups.flatMap((group) => {
            const items = open.filter((t) => dueGroup(daysLeft(t.due_date, today)) === group.key);
            return items.length > 0 ? [openSection(group, items, today)] : [];
        });
    }

    function openSection({ title, tone, border, icon }, items, today) {
        const section = el('section', 'mt-7');
        const heading = el('h2', `flex items-center gap-2 text-base font-bold ${tone}`);
        if (icon) heading.innerHTML = icon;
        heading.append(el('span', 'min-w-0 truncate', title), el('span', 'shrink-0 text-sm font-normal', `${items.length}件`));
        const rows = el('ul', `mt-2.5 divide-y divide-slate-200 overflow-hidden rounded-xl border bg-white ${border}`);
        rows.append(...items.map((t) => taskRow(t, today)));
        section.append(heading, rows);
        return section;
    }

    // 「すべて」の一番下の「完了済み」。初めは閉じておき、開くと年・月のフォルダを出す
    function doneSection(done) {
        const section = el('section', 'mt-9');
        const heading = el('h2');
        const button = el('button', 'flex cursor-pointer items-center gap-2 rounded text-base font-bold text-slate-700 outline-none transition hover:text-navy focus-visible:ring-2 focus-visible:ring-brand');
        button.type = 'button';
        button.dataset.focusKey = 'done-section';
        button.setAttribute('aria-expanded', String(doneShown));
        button.innerHTML = doneShown ? CHEVRON_DOWN_SVG : CHEVRON_RIGHT_SVG;
        button.append(el('span', '', '完了済み'), el('span', 'text-sm font-normal', `${done.length}件`));
        button.addEventListener('click', () => {
            doneShown = !doneShown;
            render();
        });
        heading.append(button);
        section.append(heading);
        if (doneShown) section.append(doneTree(done, 'mt-2.5'));
        return section;
    }

    // 完了済みを、期限の年・月のフォルダ（「企業ごと」では企業のフォルダ）に分けて出す。
    // 初めは、いちばん上のフォルダだけを開く
    function doneTree(done, margin) {
        const today = todayJst();
        const card = el('div', `${margin} divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white`);
        if (panel.sort() === 'company') {
            const groups = groupByCompany(done);
            openFolders ??= new Set([groups[0][0]]);
            groups.forEach(([key, name, items]) => {
                const box = el('div');
                box.append(folderButton(key, name, items.length, 'h-[52px] pl-4 text-base'));
                if (openFolders.has(key)) box.append(folderRows(items, today));
                card.append(box);
            });
            return card;
        }
        openFolders ??= new Set([done[0].due_date.slice(0, 4), done[0].due_date.slice(0, 7)]);
        for (const [year, inYear] of groupBy(done, (t) => t.due_date.slice(0, 4))) {
            const yearBox = el('div', 'divide-y divide-slate-200');
            yearBox.append(folderButton(year, `${Number(year)}年`, inYear.length, 'h-[52px] pl-4 text-base'));
            if (openFolders.has(year)) {
                for (const [month, inMonth] of groupBy(inYear, (t) => t.due_date.slice(0, 7))) {
                    const monthBox = el('div');
                    monthBox.append(folderButton(month, `${Number(month.slice(5))}月`, inMonth.length, 'h-12 pl-8 text-sm @lg:pl-12'));
                    if (openFolders.has(month)) monthBox.append(folderRows(inMonth, today));
                    yearBox.append(monthBox);
                }
            }
            card.append(yearBox);
        }
        return card;
    }

    function folderRows(items, today) {
        const body = el('div', 'bg-slate-50 pl-6 @lg:pl-[72px]');
        const rows = el('ul', 'divide-y divide-slate-200 border-t border-slate-200');
        rows.append(...items.map((t) => taskRow(t, today)));
        body.append(rows);
        return body;
    }

    function folderButton(key, label, count, size) {
        const opened = openFolders.has(key);
        const button = el('button', `flex w-full cursor-pointer items-center gap-2 pr-4 text-left font-bold text-slate-900 outline-none transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand ${size}`);
        button.type = 'button';
        button.dataset.focusKey = `folder-${key}`;
        button.setAttribute('aria-expanded', String(opened));
        button.innerHTML = opened ? CHEVRON_DOWN_SVG + FOLDER_OPEN_SVG : CHEVRON_RIGHT_SVG + FOLDER_SVG;
        button.append(el('span', 'min-w-0 truncate', label), el('span', 'ml-auto shrink-0 text-sm font-normal text-slate-600', `${count}件`));
        button.addEventListener('click', () => {
            if (opened) openFolders.delete(key);
            else openFolders.add(key);
            render();
        });
        return button;
    }

    function taskRow(task, today) {
        // 期限は右端に1行で並べる。行そのものの幅が狭い（448px 未満）ときだけ、タスク名の下に出す
        const item = el('li', '@container');
        item.dataset.taskId = task.id; // 保存した後に強調する行を探すため
        // 行は、チェックボックスの周りの余白も含めて、どこを押しても編集を開く。
        // 完了の切り替えは、チェックボックスそのものを押したときだけ（2026-12-18 の指示）
        const row = el('div', 'flex min-h-[67px] cursor-pointer transition hover:bg-slate-100 has-[button:focus-visible]:ring-2 has-[button:focus-visible]:ring-inset has-[button:focus-visible]:ring-brand');

        const hit = el('div', 'flex shrink-0 items-center pl-6 pr-3');
        const checkbox = el('input', 'h-5 w-5 cursor-pointer accent-navy');
        checkbox.type = 'checkbox';
        checkbox.checked = saving.get(task.id) ?? task.is_done;
        checkbox.dataset.toggle = task.id;
        checkbox.dataset.focusKey = `toggle-${task.id}`;
        checkbox.setAttribute('aria-label', `「${task.title}」を完了にする`);
        hit.append(checkbox);

        const main = el('div', 'min-w-0 flex-1 @md:flex @md:items-center @md:gap-4');
        const names = el('div', 'min-w-0 flex-1');
        // キーボードでも編集を開けるように、タスク名をボタンにする（押したときの処理は下の body）
        const title = el('button', `block w-full cursor-pointer select-text break-words text-left text-base outline-none ${task.is_done ? 'text-slate-600 line-through' : 'text-slate-900'}`, task.title);
        title.type = 'button';
        title.setAttribute('aria-label', `「${task.title}」を編集`);
        title.dataset.focusKey = `edit-${task.id}`;
        names.append(title);
        if (task.company_name) names.append(el('p', 'mt-1 truncate text-xs text-slate-500', task.company_name));

        // 期限と残りの日数。期限当日は期限切れにしない
        const left = daysLeft(task.due_date, today);
        const due = el('div', 'mt-1.5 flex shrink-0 items-center gap-3 @md:mt-0');
        const date = el('time', `text-sm ${task.is_done ? 'text-slate-600' : left < 0 ? 'text-red-700' : 'text-slate-900'}`, dateLabel(task.due_date));
        date.dateTime = task.due_date;
        due.append(date, dueBadge(task, left));
        main.append(names, due);

        const body = el('div', 'flex min-w-0 flex-1 items-center py-2.5 pl-2 pr-6');
        body.append(main);
        let selectedBefore = '';
        row.addEventListener('pointerdown', () => {
            selectedBefore = String(window.getSelection());
        });
        row.addEventListener('click', (e) => {
            // チェックボックスを押したときは、完了の切り替えだけを行う（下の list の change）
            if (e.target.closest('[data-toggle]')) return;
            // コピーするために文字を選んだときは開かない（前から選んであった文字の上を押したときは開く）。
            // detail が 0 のときは、キーボードで押している
            const selected = String(window.getSelection());
            if (e.detail > 0 && selected !== '' && selected !== selectedBefore) return;
            // 完了の切り替えを送っている途中でも、切り替えた後の値を保存する
            openTaskForm({ task: { ...task, is_done: saving.get(task.id) ?? task.is_done }, onSaved: afterSave });
        });

        row.append(hit, body);
        item.append(row);
        return item;
    }

    function dueBadge(task, left) {
        const base = 'min-w-20 rounded-full px-2 py-0.5 text-center text-xs leading-[19px]';
        if (task.is_done) return el('span', `${base} text-slate-600`, '完了');
        const { text, tone } = remaining(left);
        return el('span', `${base} ${tone}`, text);
    }

    // ---- 完了の切り替え（API-34。全項目の置き換え） ----

    async function setDone(id, next, { undoable = true } = {}) {
        const task = tasks?.find((t) => t.id === id);
        if (!task || saving.has(id)) return;
        saving.set(id, next);
        let ok = true;
        try {
            await api(`/api/v1/tasks/${id}`, {
                method: 'PUT',
                body: {
                    title: task.title,
                    due_date: task.due_date,
                    is_done: next,
                    company_id: task.company_id ?? null,
                },
            });
        } catch {
            ok = false;
        }
        saving.delete(id);
        if (ok) {
            // 取り直さず、手元の一覧を直して表示し直す
            const current = tasks?.find((t) => t.id === id);
            if (current) current.is_done = next;
            if (undoable) showToast(task.title, next ? '完了にしました' : '未完了に戻しました', () => setDone(id, !next, { undoable: false }));
        } else {
            showToast(task.title, '変更できませんでした');
        }
        render(); // 失敗したときは、ここでチェックが元の状態に戻る（詳細設計書 第4章 No.9）
    }

    list.addEventListener('change', (e) => {
        const checkbox = e.target.closest('[data-toggle]');
        if (!checkbox) return;
        const id = checkbox.dataset.toggle;
        if (saving.has(id)) {
            checkbox.checked = saving.get(id); // 送っている途中は、重ねて切り替えない
            return;
        }
        setDone(id, checkbox.checked);
    });

    // ---- 通知（「元に戻す」付き） ----

    const toast = document.getElementById('task-toast');
    const toastUndo = document.getElementById('task-toast-undo');
    let toastTimer = null;

    function hideToastLater() {
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            toast.hidden = true;
        }, TOAST_MS);
    }

    function showToast(title, text, onUndo = null) {
        document.getElementById('task-toast-title').textContent = `「${title}`;
        document.getElementById('task-toast-text').textContent = `」を${text}`;
        toastUndo.hidden = !onUndo;
        toastUndo.onclick = () => {
            clearTimeout(toastTimer);
            toast.hidden = true;
            onUndo?.();
        };
        toast.hidden = false;
        hideToastLater();
    }

    // 読んでいる・押そうとしている間は消さない
    ['mouseenter', 'focusin'].forEach((type) => toast.addEventListener(type, () => clearTimeout(toastTimer)));
    ['mouseleave', 'focusout'].forEach((type) => toast.addEventListener(type, hideToastLater));

    // タスクを追加・編集した後：一覧を読み直し、保存した行を強調して、この画面の通知で知らせる（2026年12月15日 決定）。
    // 共通のトースト（lib/feedback.js）は使わない（完了の「元に戻す」の通知と2つ重ならないように）。
    // 行が見えないとき（完了済みの閉じたフォルダの中・絞り込みの外）は、強調せずに通知だけ出す
    async function afterSave(saved, created) {
        await load();
        if (!saved) return;
        highlight(list.querySelector(`[data-task-id="${CSS.escape(String(saved.id))}"]`));
        showToast(saved.title, created ? '追加しました' : '保存しました');
    }

    // ---- 操作 ----

    tabs.forEach((tab) =>
        tab.addEventListener('click', () => {
            filter = tab.dataset.filter;
            render();
        }),
    );
    document.querySelectorAll('[data-add-task]').forEach((button) =>
        button.addEventListener('click', () => openTaskForm({ onSaved: afterSave })),
    );

    render();
    await load();
}

// 並びを保ったまま、キーごとにまとめる
function groupBy(items, keyOf) {
    const groups = new Map();
    items.forEach((item) => {
        const key = keyOf(item);
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(item);
    });
    return groups;
}
