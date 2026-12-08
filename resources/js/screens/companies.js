import { api } from '../lib/api.js';
import { SELECTION_STATUSES } from '../lib/constants.js';
import { openCompanyDetail } from './modals/company-detail.js';

// No.5 企業一覧。取得は API-18、選考ステータスの変更は API-20。
export default async function init() {
    const tbody = document.getElementById('company-rows');
    const search = document.getElementById('company-search');
    const statusFilter = document.getElementById('company-status-filter');
    const empty = document.getElementById('company-empty');
    const sortHeaders = document.getElementById('company-sort-headers');
    let companies = [];
    let requestNumber = 0;
    // 一覧の表示の状態（loading／error／ready）。並べ替えで描き直してよいのは ready のときだけ
    let listState = 'loading';
    // 並べ替え（2026-12-07 の指示）。key が null のときは API-18 の並び（更新日時の新しい順）のまま
    let sort = { key: null, dir: 'asc' };
    const collator = new Intl.Collator('ja');
    const initialParams = new URLSearchParams(location.search);
    const initialSearch = initialParams.get('search') ?? '';
    const initialStatus = initialParams.get('status') ?? '';
    search.value = initialSearch.slice(0, 100);
    statusFilter.value = SELECTION_STATUSES.includes(initialStatus) ? initialStatus : '';

    function formatDate(value) {
        if (!value) return '—';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '—';

        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Tokyo',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).formatToParts(date);
        const part = (type) => parts.find((item) => item.type === type)?.value ?? '';

        return `${part('year')}-${part('month')}-${part('day')} ${part('hour')}:${part('minute')}`;
    }

    function deadlineCell(value) {
        if (!value) return '<span class="text-slate-400">—</span>';

        const deadline = new Date(value);
        const now = new Date();
        const threeDaysFromNow = new Date(now.getTime() + 3 * 24 * 60 * 60 * 1000);
        const className = deadline < now
            ? 'text-xs text-slate-400'
            : deadline <= threeDaysFromNow
                ? 'text-xs font-bold text-red-600'
                : 'text-xs text-slate-600';

        return `<span class="${className}">${escapeHtml(formatDate(value))}</span>`;
    }

    // ES締切の時刻（ミリ秒）。締切が無い・読めないときは null
    function deadlineTime(company) {
        if (!company.es_deadline_at) return null;
        const time = new Date(company.es_deadline_at).getTime();
        return Number.isNaN(time) ? null : time;
    }

    // 各列の昇順の比べ方。同じ値どうしは、API-18 の並びのまま（sort は安定）
    const comparers = {
        name: (a, b) => collator.compare(a.company_name ?? '', b.company_name ?? ''),
        status: (a, b) =>
            SELECTION_STATUSES.indexOf(a.selection_status) -
            SELECTION_STATUSES.indexOf(b.selection_status),
        // 未経過を近い順に並べ、その後に経過済みを近い順（新しい順）に並べる
        deadline: (a, b, now) => {
            const timeA = deadlineTime(a);
            const timeB = deadlineTime(b);
            const pastA = timeA < now;
            const pastB = timeB < now;
            if (pastA !== pastB) return pastA ? 1 : -1;
            return pastA ? timeB - timeA : timeA - timeB;
        },
    };

    function sortedCompanies() {
        if (!sort.key) return companies;
        const compare = comparers[sort.key];
        const sign = sort.dir === 'asc' ? 1 : -1;
        const now = Date.now();
        return [...companies].sort((a, b) => {
            if (sort.key === 'deadline') {
                // ES締切が無い企業は、向きにかかわらず最後に置く
                const noneA = deadlineTime(a) === null;
                const noneB = deadlineTime(b) === null;
                if (noneA || noneB) return Number(noneA) - Number(noneB);
            }
            return sign * compare(a, b, now);
        });
    }

    // 見出しの印（↕：並べていない、▲：昇順、▼：降順）と aria-sort を、今の並びに合わせる
    function renderSortHeaders() {
        sortHeaders.querySelectorAll('[data-sort]').forEach((button) => {
            const active = button.dataset.sort === sort.key;
            const icon = button.querySelector('[data-sort-icon]');
            button.closest('th').setAttribute(
                'aria-sort',
                active ? (sort.dir === 'asc' ? 'ascending' : 'descending') : 'none',
            );
            icon.textContent = active ? (sort.dir === 'asc' ? '▲' : '▼') : '↕';
            icon.classList.toggle('text-brand', active);
            icon.classList.toggle('text-slate-300', !active);
        });
    }

    function render() {
        listState = 'ready';
        tbody.replaceChildren();
        sortedCompanies().forEach((company) => {
            const tr = document.createElement('tr');
            tr.className = 'h-[68px] divide-x divide-slate-100 bg-white text-sm';
            // 企業名は紺色の文字にし、押せることが分かるよう、カーソルを重ねると薄い灰色の地にする（2026-12-08 の指示）
            tr.innerHTML = `
                <td class="p-0 font-bold" data-detail="${escapeHtml(company.id)}">
                    <button type="button" class="flex h-full min-h-[68px] w-full cursor-pointer items-center px-5 text-left text-navy transition hover:bg-slate-100">${escapeHtml(company.company_name)}</button>
                </td>
                <td class="px-3 text-slate-800">${escapeHtml(company.industry)}</td>
                <td class="px-3">
                    <select class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm" data-status-select="${escapeHtml(company.id)}" aria-label="選考ステータス">
                        ${SELECTION_STATUSES.map((status) => `<option value="${escapeHtml(status)}"${status === company.selection_status ? ' selected' : ''}>${escapeHtml(status)}</option>`).join('')}
                    </select>
                </td>
                <td class="px-3">${deadlineCell(company.es_deadline_at)}</td>
            `;
            tbody.append(tr);
        });

        empty.hidden = companies.length > 0;
        if (companies.length === 0) {
            empty.textContent = search.value.trim() || statusFilter.value
                ? '条件に一致する企業が見つかりません'
                : '登録されている企業がありません。「追加」から企業を登録してください';
        }
    }

    function escapeHtml(value) {
        const element = document.createElement('span');
        element.textContent = value ?? '';
        return element.innerHTML;
    }

    // 読み込み中は、表の中に1行で示す（枠は先に出ている）
    function renderLoading() {
        listState = 'loading';
        empty.hidden = true;
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = 4;
        td.className = 'px-5 py-10 text-center text-sm text-slate-500';
        td.textContent = '読み込み中…';
        tr.append(td);
        tbody.replaceChildren(tr);
    }

    // 取得に失敗したときは、空の一覧と区別して表の中に示す
    function renderLoadError() {
        listState = 'error';
        empty.hidden = true;
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = 4;
        td.className = 'px-5 py-10 text-center text-sm text-red-700';
        td.textContent = '企業一覧の読み込みに失敗しました。時間をおいて、もう一度開いてください';
        tr.append(td);
        tbody.replaceChildren(tr);
    }

    async function load() {
        const currentRequest = ++requestNumber;
        renderLoading();
        const params = new URLSearchParams();
        const searchValue = search.value.trim();
        if (searchValue) params.set('search', searchValue);
        if (statusFilter.value) params.set('status', statusFilter.value);

        let data;
        try {
            data = await api(`/api/v1/companies${params.size ? `?${params}` : ''}`);
        } catch {
            if (currentRequest === requestNumber) renderLoadError();
            return;
        }
        if (currentRequest !== requestNumber) return;

        companies = data ?? [];
        render();
    }

    function showError(error) {
        alert(error.message || '企業一覧を読み込めませんでした');
    }

    let searchTimer;
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => load(), 250);
    });

    statusFilter.addEventListener('change', () => {
        load();
    });

    // 見出しを押すたびに、昇順 → 降順 → 最初の並び（更新日時の新しい順）と切り替える。
    // 昇順は、企業名は日本語の文字の順（かなは五十音順。漢字は読みでは並ばない）、
    // 選考ステータスは確定9種の順、ES締切は近い順
    sortHeaders.addEventListener('click', (event) => {
        const button = event.target.closest('[data-sort]');
        if (!button) return;

        const key = button.dataset.sort;
        if (sort.key !== key) sort = { key, dir: 'asc' };
        else if (sort.dir === 'asc') sort = { key, dir: 'desc' };
        else sort = { key: null, dir: 'asc' };
        renderSortHeaders();
        // 読み込み中・失敗の表示は消さない（読み込みが終わったときに、この並びで描く）
        if (listState === 'ready') render();
    });

    tbody.addEventListener('change', async (event) => {
        const select = event.target.closest('[data-status-select]');
        if (!select) return;

        const company = companies.find((item) => item.id === select.dataset.statusSelect);
        if (!company || company.selection_status === select.value) return;

        const previousStatus = company.selection_status;
        select.disabled = true;
        try {
            const response = await api(`/api/v1/companies/${encodeURIComponent(company.id)}/status`, {
                method: 'PATCH',
                body: { selection_status: select.value },
            });
            company.selection_status = response.selection_status;
        } catch (error) {
            select.value = previousStatus;
            showError(error);
            return;
        } finally {
            select.disabled = false;
        }

        // 変更後は一覧を取り直さない。その企業の行だけが手元で直っている状態にする
        // （取り直すと、絞り込み中は条件から外れた企業が消え、失敗すると一覧が空になるため。
        // タスク一覧の完了切り替えと同じ方式）
    });

    tbody.addEventListener('click', (event) => {
        const button = event.target.closest('[data-detail]');
        if (button) openCompanyDetail(button.dataset.detail);
    });

    await load();

    // No.6 で「登録」した直後は、その企業の詳細（M1）を①企業研究タブで開く（画面詳細 v0.4 4.3）
    const openCompanyId = initialParams.get('company_id');
    if (openCompanyId) openCompanyDetail(openCompanyId);
}
