import { daysLeft, dueGroup } from '../lib/due-date.js';

// No.9 タスク一覧の「絞り込み・並び替え」のパネル（2026-12-10 の指示。文書の改訂待ち）。
// API-32 に絞り込みと並び順の項目は無いため、取得した一覧を画面の中で絞り込む。
// 選ぶとすぐに一覧に反映する。条件どうしは「かつ」、同じ条件の中は「または」でつなぐ。

const NO_COMPANY = 'none';

// 企業に紐づいていないタスクは、「企業の指定なし」としてまとめる
export const companyKey = (task) => task.company_id ?? NO_COMPANY;
export const companyLabel = (task) => task.company_name ?? '企業の指定なし';

// 企業ごとにまとめる。企業名の順で、「企業の指定なし」は最後に置く。[キー, 企業名, タスクの配列] の配列を返す
export function groupByCompany(tasks) {
    const groups = new Map();
    tasks.forEach((task) => {
        const key = companyKey(task);
        if (!groups.has(key)) groups.set(key, [key, companyLabel(task), []]);
        groups.get(key)[2].push(task);
    });
    return [...groups.values()].sort(
        (a, b) => Number(a[0] === NO_COMPANY) - Number(b[0] === NO_COMPANY) || a[1].localeCompare(b[1], 'ja'),
    );
}

const normalize = (text) => text.normalize('NFKC').trim().toLowerCase();

export function setupTaskFilter({ onChange }) {
    const byId = (id) => document.getElementById(id);
    const root = byId('task-filter');
    const button = byId('task-filter-button');
    const panel = byId('task-filter-panel');
    const badge = byId('task-filter-badge');
    const search = byId('task-filter-company');
    const companyList = byId('task-filter-companies');
    const noMatch = byId('task-filter-no-company');
    const sortButtons = [...panel.querySelectorAll('[data-sort]')];
    const dueButtons = [...panel.querySelectorAll('[data-due]')];

    let sort = 'near'; // near（期限が近い順）/ far（期限が遠い順）/ company（企業ごと）
    const dues = new Set(); // overdue / soon / later。空なら絞り込まない
    const companies = new Set(); // 企業のキー。空なら絞り込まない
    const rows = new Map(); // 企業のキー → 選択肢の行

    // 期限の条件は、未完了のタスクだけに当てる（完了済みに期限切れは無い）
    const matchesDue = (task) => dues.size === 0 || (!task.is_done && dues.has(dueGroup(daysLeft(task.due_date))));
    const matchesCompany = (task) => companies.size === 0 || companies.has(companyKey(task));

    function showState() {
        sortButtons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.sort === sort)));
        dueButtons.forEach((b) => b.setAttribute('aria-pressed', String(dues.has(b.dataset.due))));
        rows.forEach((row, key) => {
            row.checkbox.checked = companies.has(key);
        });
        // パネルを閉じていても、条件が効いていることが分かるようにする
        const count = Number(sort !== 'near') + dues.size + companies.size;
        badge.textContent = String(count);
        badge.hidden = count === 0;
        button.toggleAttribute('data-active', count > 0);
    }

    function changed() {
        showState();
        onChange();
    }

    // 企業の選択肢は、タスクに紐づいている企業だけにする
    function setTasks(tasks) {
        rows.clear();
        groupByCompany(tasks).forEach(([key, name]) => {
            const item = document.createElement('li');
            const label = document.createElement('label');
            label.className = 'flex min-h-10 cursor-pointer items-center gap-3 rounded text-sm text-slate-900 hover:bg-slate-50';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'h-[18px] w-[18px] shrink-0 cursor-pointer accent-navy';
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) companies.add(key);
                else companies.delete(key);
                changed();
            });
            const text = document.createElement('span');
            text.className = 'min-w-0 flex-1 truncate';
            text.textContent = name;
            text.title = name;
            const count = document.createElement('span');
            count.className = 'shrink-0 text-xs text-slate-600';
            label.append(checkbox, text, count);
            item.append(label);
            rows.set(key, { item, checkbox, count, name: normalize(name) });
        });
        companies.forEach((key) => {
            if (!rows.has(key)) companies.delete(key);
        });
        companyList.replaceChildren(...[...rows.values()].map((row) => row.item));
        // 紐づいている企業が1つも無ければ、企業の欄は出さない
        byId('task-filter-company-group').hidden = !tasks.some((t) => t.company_id);
        searchCompanies();
        showState();
    }

    function searchCompanies() {
        const query = normalize(search.value);
        let matched = 0;
        rows.forEach((row) => {
            row.item.hidden = !row.name.includes(query);
            if (!row.item.hidden) matched += 1;
        });
        noMatch.hidden = matched > 0;
    }

    // 件数。企業の横は、その企業を選んだときに出る数（ほかの条件とタブは効かせる）。下は、いま出ている数
    function showCounts(tasksInTab) {
        const counts = new Map();
        tasksInTab.filter(matchesDue).forEach((t) => counts.set(companyKey(t), (counts.get(companyKey(t)) ?? 0) + 1));
        rows.forEach((row, key) => {
            row.count.textContent = `${counts.get(key) ?? 0}件`;
        });
        byId('task-filter-total').textContent = `${tasksInTab.filter((t) => matchesDue(t) && matchesCompany(t)).length}件`;
    }

    // ---- 開け閉め ----

    function toggle(open) {
        panel.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        // 縦の狭い画面で下が隠れるときは、見える位置まで動かす
        if (open) panel.scrollIntoView({ block: 'nearest' });
    }

    button.addEventListener('click', () => toggle(panel.hidden));
    byId('task-filter-close').addEventListener('click', () => {
        toggle(false);
        button.focus();
    });
    root.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape' || e.isComposing || panel.hidden) return;
        toggle(false);
        button.focus();
    });
    // パネルの外を押すと閉じる（画面のスクロールバーを押したときは閉じない）
    document.addEventListener('pointerdown', (e) => {
        if (!panel.hidden && !root.contains(e.target) && e.target !== document.documentElement) toggle(false);
    });

    // ---- 条件 ----

    sortButtons.forEach((b) =>
        b.addEventListener('click', () => {
            sort = b.dataset.sort;
            changed();
        }),
    );
    dueButtons.forEach((b) =>
        b.addEventListener('click', () => {
            if (!dues.delete(b.dataset.due)) dues.add(b.dataset.due);
            changed();
        }),
    );
    search.addEventListener('input', searchCompanies);
    byId('task-filter-reset').addEventListener('click', () => {
        sort = 'near';
        dues.clear();
        companies.clear();
        search.value = '';
        searchCompanies();
        changed();
    });

    showState();

    return {
        sort: () => sort,
        isFiltered: () => dues.size + companies.size > 0,
        apply: (tasks) => tasks.filter((t) => matchesDue(t) && matchesCompany(t)),
        setTasks,
        showCounts,
    };
}
