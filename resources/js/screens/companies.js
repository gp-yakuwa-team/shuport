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

    const STATUS_LABELS = {
        '検討中': '検討中',
        'エントリー済み': 'エントリー中',
        '書類選考中': '書類選考中',
        '一次面接': '一次面接中',
        '二次面接': '二次面接中',
        '最終面接': '最終面接中',
        '内定': '内定',
        '辞退': '辞退',
        'お見送り': '不採用',
    };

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
        text.textContent = STATUS_LABELS[status];
        const count = document.createElement('span');
        count.dataset.statusCount = status;
        count.className = 'ml-auto text-xs text-slate-500';
        label.append(checkbox, text, count);
        statusCheckboxes.append(label);
    });

    function industryGroup(industry) {
        if (industry?.startsWith('メーカー')) return 'メーカー';
        if (industry === '商社') return '商社';
        if (industry?.startsWith('金融')) return '金融';
        if (industry === 'IT・ソフトウェア・通信') return 'インターネット';
        return 'その他';
    }

    function formatDate(value) {
        if (!value) return '—';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '—';
        const pad = (n) => String(n).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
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
            if (industryFilter.value && industryGroup(company.industry) !== industryFilter.value) return false;
            return true;
        });

        if (appliedSort === 'updated-asc') rows.sort((a, b) => new Date(a.updated_at) - new Date(b.updated_at));
        if (appliedSort === 'created-desc') rows.sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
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
                    <select class="h-10 w-[150px] rounded-xl border border-slate-300 bg-white px-3 text-sm" data-status-view disabled>
                        ${SELECTION_STATUSES.map((status) => `<option${status === company.selection_status ? ' selected' : ''}>${escapeHtml(STATUS_LABELS[status])}</option>`).join('')}
                    </select>
                </td>
                <td class="px-3 text-xs text-slate-400">${formatDate(company.created_at)}</td>
                <td class="px-3 text-xs text-slate-400">${formatDate(company.updated_at)}</td>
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
        const data = await api(`/api/v1/companies${params.size ? `?${params}` : ''}`);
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
    document.getElementById('filter-apply').addEventListener('click', () => {
        appliedStatuses = new Set(selectedStatuses);
        appliedSort = sortOrder.value;
        modal.hidden = true;
        render();
    });
    document.getElementById('filter-reset').addEventListener('click', () => {
        selectedStatuses = new Set(SELECTION_STATUSES);
        appliedStatuses = new Set(SELECTION_STATUSES);
        industryFilter.value = '';
        sortOrder.value = 'updated-desc';
        appliedSort = 'updated-desc';
        allCheckbox.checked = true;
        statusCheckboxes.querySelectorAll('input[value]').forEach((checkbox) => {
            checkbox.checked = true;
        });
        render();
    });
    tbody.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-detail]');
        if (btn) openCompanyDetail(btn.dataset.detail);
    });
    await load();
}
