import { api } from '../lib/api.js';
import { SELECTION_STATUSES } from '../lib/constants.js';
import { openCompanyDetail } from './modals/company-detail.js';

// No.5 企業一覧（詳細設計書 第4章）。一覧は API-18、状態の変更は API-20。
export default async function init() {
    const tbody = document.getElementById('company-rows');
    const search = document.getElementById('company-search');
    const industryFilter = document.getElementById('industry-filter');
    const empty = document.getElementById('company-empty');
    const modal = document.getElementById('filter-sort-modal');
    const statusCheckboxes = document.getElementById('status-checkboxes');
    const sortOrder = document.getElementById('sort-order');
    let companies = [];
    let selectedStatuses = new Set(SELECTION_STATUSES);
    let appliedStatuses = new Set(SELECTION_STATUSES);
    let appliedSort = 'updated-desc';

    const allLabel = document.createElement('label');
    allLabel.className = 'flex items-center gap-2 text-sm';
    const allCheckbox = document.createElement('input');
    allCheckbox.type = 'checkbox';
    allCheckbox.checked = true;
    allCheckbox.className = 'h-4 w-4';
    const allText = document.createTextNode('すべて');
    const allCount = document.createElement('span');
    allCount.dataset.allCount = '';
    allCount.className = 'ml-auto text-xs text-slate-500';
    allLabel.append(allCheckbox, allText, allCount);
    statusCheckboxes.append(allLabel);

    SELECTION_STATUSES.forEach((status) => {
        const label = document.createElement('label');
        label.className = 'flex items-center gap-2 text-sm';
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.value = status;
        checkbox.checked = true;
        checkbox.className = 'h-4 w-4';
        const text = document.createElement('span');
        text.textContent = status;
        const count = document.createElement('span');
        count.dataset.statusCount = status;
        count.className = 'ml-auto text-xs text-slate-500';
        label.append(checkbox, text, count);
        statusCheckboxes.append(label);
    });

    function formatDate(value) {
        if (!value) return '—';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '—';
        const pad = (n) => String(n).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
    }

    function formatResearchStatus(status) {
        if (status === 'succeeded') return '完了';
        if (status === 'processing') return '処理中';
        if (status === 'failed') return '失敗';
        return '未実行';
    }

    function render() {
        const counts = new Map(SELECTION_STATUSES.map((status) => [status, 0]));
        companies.forEach((company) => {
            counts.set(company.selection_status, (counts.get(company.selection_status) ?? 0) + 1);
        });
        statusCheckboxes.querySelectorAll('[data-status-count]').forEach((count) => {
            count.textContent = String(counts.get(count.dataset.statusCount) ?? 0);
        });
        statusCheckboxes.querySelectorAll('[data-all-count]').forEach((count) => {
            count.textContent = String(companies.length);
        });

        let rows = companies.filter((company) => {
            if (!appliedStatuses.has(company.selection_status)) return false;
            if (industryFilter.value && company.industry !== industryFilter.value) return false;
            return true;
        });

        if (appliedSort === 'updated-asc') rows.sort((a, b) => new Date(a.updated_at) - new Date(b.updated_at));
        if (appliedSort === 'name-asc') rows.sort((a, b) => a.company_name.localeCompare(b.company_name, 'ja'));
        if (appliedSort === 'updated-desc') rows.sort((a, b) => new Date(b.updated_at) - new Date(a.updated_at));

        tbody.replaceChildren();
        rows.forEach((company) => {
            const tr = document.createElement('tr');
            tr.className = 'h-[68px] bg-white text-sm';
            tr.innerHTML = `
                <td class="px-5 font-bold text-slate-800">
                    <button type="button" data-detail="${company.id}" class="text-left text-slate-800 hover:text-brand">${escapeHtml(company.company_name)}</button>
                </td>
                <td class="px-3 text-brand-light">${escapeHtml(company.industry)}</td>
                <td class="px-3">
                    <span class="text-sm text-slate-700">${escapeHtml(company.selection_status)}</span>
                </td>
                <td class="px-3 text-sm">${escapeHtml(formatResearchStatus(company.research_status))}</td>
                <td class="px-3 text-xs text-slate-500">${formatDate(company.es_deadline_at)}</td>
                <td class="px-3 text-sm">${company.es_exists ? 'あり' : 'なし'}</td>
            `;
            tbody.append(tr);
        });
        empty.hidden = rows.length > 0;
    }

    function escapeHtml(value) {
        const element = document.createElement('span');
        element.textContent = value ?? '';
        return element.innerHTML;
    }

    async function load() {
        const params = new URLSearchParams();
        if (search.value) params.set('search', search.value);

        let data;
        if (appliedStatuses.size === 0) {
            data = [];
        } else if (appliedStatuses.size === SELECTION_STATUSES.length) {
            data = await api(`/api/v1/companies${params.size ? `?${params}` : ''}`);
        } else {
            const responses = await Promise.all(
                [...appliedStatuses].map(async (status) => {
                    const statusParams = new URLSearchParams(params);
                    statusParams.set('status', status);
                    return api(`/api/v1/companies?${statusParams}`);
                }),
            );
            data = responses.flat();
        }

        companies = data ?? [];
        render();
    }

    let searchTimer;
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(load, 250);
    });
    industryFilter.addEventListener('change', render);
    document.getElementById('filter-sort-button').addEventListener('click', () => {
        selectedStatuses = new Set(appliedStatuses);
        sortOrder.value = appliedSort;
        allCheckbox.checked = selectedStatuses.size === SELECTION_STATUSES.length;
        statusCheckboxes.querySelectorAll('input[value]').forEach((checkbox) => {
            checkbox.checked = selectedStatuses.has(checkbox.value);
        });
        modal.hidden = false;
        modal.querySelector('[data-filter-close]')?.focus();
    });
    modal.querySelectorAll('[data-filter-close]').forEach((button) =>
        button.addEventListener('click', () => {
            modal.hidden = true;
        }),
    );
    modal.addEventListener('click', (event) => {
        if (event.target === modal) modal.hidden = true;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) modal.hidden = true;
    });
    statusCheckboxes.addEventListener('change', (e) => {
        if (!e.target.matches('input')) return;
        if (e.target === allCheckbox) {
            if (e.target.checked) selectedStatuses = new Set(SELECTION_STATUSES);
            else selectedStatuses.clear();
            statusCheckboxes.querySelectorAll('input[value]').forEach((checkbox) => {
                checkbox.checked = e.target.checked;
            });
            return;
        }
        if (e.target.checked) selectedStatuses.add(e.target.value);
        else selectedStatuses.delete(e.target.value);
        allCheckbox.checked = selectedStatuses.size === SELECTION_STATUSES.length;
    });
    document.getElementById('filter-apply').addEventListener('click', async () => {
        appliedStatuses = new Set(selectedStatuses);
        appliedSort = sortOrder.value;
        modal.hidden = true;
        await load();
    });
    document.getElementById('filter-reset').addEventListener('click', async () => {
        selectedStatuses = new Set(SELECTION_STATUSES);
        appliedStatuses = new Set(SELECTION_STATUSES);
        industryFilter.value = '';
        sortOrder.value = 'updated-desc';
        appliedSort = 'updated-desc';
        allCheckbox.checked = true;
        statusCheckboxes.querySelectorAll('input[value]').forEach((checkbox) => {
            checkbox.checked = true;
        });
        await load();
    });
    tbody.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-detail]');
        if (btn) openCompanyDetail(btn.dataset.detail);
    });
    await load();
}
