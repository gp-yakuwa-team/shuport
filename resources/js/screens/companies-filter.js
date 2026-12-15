import { INDUSTRIES } from '../lib/constants.js';
import { setupFilterPanel } from '../lib/filter-panel.js';

// No.5 企業一覧の「絞り込み・並び替え」のパネル（2026-12-11 の指示。文書の改訂待ち）。
// API-18 の絞り込みは選考ステータス1つだけで、並び順の項目も無いため、取得した一覧を画面の中で絞り込む。
// 選ぶとすぐに一覧に反映する。条件どうしは「かつ」、同じ条件の中は「または」でつなぐ。

// state は { sort: { key, dir }, statuses: Set, industries: Set }。
// 並び替えは一覧の見出しからも変わるため、呼び出し元と同じものを使い、変わったら refresh() で表示を合わせる
export function setupCompanyFilter({ state, onChange }) {
    const byId = (id) => document.getElementById(id);
    const { panel, showSummary, showCount } = setupFilterPanel('company');
    const sortButtons = [...panel.querySelectorAll('[data-filter-sort]')];
    const statusButtons = [...panel.querySelectorAll('[data-filter-status]')];

    // 業界の選択肢（確定17区分の順）。行は初めに全部作り、出すかどうかは showCounts で決める
    const industryRows = INDUSTRIES.map((industry) => {
        const item = document.createElement('li');
        item.hidden = true;
        const label = document.createElement('label');
        label.className = 'flex min-h-9 cursor-pointer items-center gap-3 rounded text-sm text-slate-900 hover:bg-slate-50';
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = 'h-[18px] w-[18px] shrink-0 cursor-pointer accent-navy';
        checkbox.addEventListener('change', () => toggleIn(state.industries, industry));
        const text = document.createElement('span');
        text.className = 'min-w-0 flex-1 truncate';
        text.textContent = industry;
        text.title = industry;
        const count = document.createElement('span');
        count.className = 'shrink-0 text-xs text-slate-600';
        label.append(checkbox, text, count);
        item.append(label);
        return { industry, item, checkbox, count };
    });
    byId('company-filter-industries').replaceChildren(...industryRows.map((row) => row.item));

    const matchesStatus = (c) => state.statuses.size === 0 || state.statuses.has(c.selection_status);
    const matchesIndustry = (c) => state.industries.size === 0 || state.industries.has(c.industry);

    function refresh() {
        const { sort, statuses, industries } = state;
        sortButtons.forEach((b) => {
            const active = b.dataset.filterSort === (sort.key ?? '');
            b.setAttribute('aria-pressed', String(active));
            // 見出しを押して降順にしたときは、逆順であることを示す
            b.textContent = active && sort.dir === 'desc' ? b.dataset.desc : b.dataset.asc;
        });
        statusButtons.forEach((b) => b.setAttribute('aria-pressed', String(statuses.has(b.dataset.filterStatus))));
        industryRows.forEach((row) => {
            row.checkbox.checked = industries.has(row.industry);
        });
        showSummary('sort', [sortButtons.find((b) => b.getAttribute('aria-pressed') === 'true').textContent], sort.key !== null);
        showSummary('status', statusButtons.map((b) => b.dataset.filterStatus).filter((s) => statuses.has(s)));
        showSummary('industry', INDUSTRIES.filter((i) => industries.has(i)));
        showCount(Number(sort.key !== null) + statuses.size + industries.size);
    }

    function changed() {
        refresh();
        onChange();
    }

    // ---- 条件 ----

    sortButtons.forEach((b) =>
        b.addEventListener('click', () => {
            state.sort = { key: b.dataset.filterSort || null, dir: 'asc' };
            changed();
        }),
    );
    function toggleIn(set, value) {
        if (!set.delete(value)) set.add(value);
        changed();
    }
    statusButtons.forEach((b) => b.addEventListener('click', () => toggleIn(state.statuses, b.dataset.filterStatus)));
    byId('company-filter-reset').addEventListener('click', () => {
        state.sort = { key: null, dir: 'asc' };
        state.statuses.clear();
        state.industries.clear();
        changed();
    });

    refresh();

    return {
        refresh,
        isFiltered: () => state.statuses.size + state.industries.size > 0,
        apply: (companies) => companies.filter((c) => matchesStatus(c) && matchesIndustry(c)),
        // 件数。業界の横は、その業界を選んだときに出る数（検索と選考ステータスは効かせる）。下は、いま出ている数。
        // 読み込み中と失敗のとき（null）は、下の数を消すだけにする
        showCounts(companies) {
            const total = byId('company-filter-total');
            if (companies === null) {
                total.textContent = '';
                return;
            }
            total.textContent = `${companies.filter((c) => matchesStatus(c) && matchesIndustry(c)).length}件`;
            industryRows.forEach(({ industry, item, count }) => {
                const inIndustry = companies.filter((c) => c.industry === industry);
                count.textContent = `${inIndustry.filter(matchesStatus).length}件`;
                // 登録した企業がある業界だけを出す。選んである業界は、検索で0件になっても外せるように残す
                item.hidden = inIndustry.length === 0 && !state.industries.has(industry);
            });
            byId('company-filter-industry-group').hidden = industryRows.every((row) => row.item.hidden);
        },
    };
}
