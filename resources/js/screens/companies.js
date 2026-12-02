import { api } from '../lib/api.js';
import { SELECTION_STATUSES } from '../lib/constants.js';
import { openCompanyDetail } from './modals/company-detail.js';

// No.5 企業一覧。取得は API-18、選考ステータスの変更は API-20。
export default async function init() {
    const tbody = document.getElementById('company-rows');
    const search = document.getElementById('company-search');
    const empty = document.getElementById('company-empty');
    const filterModal = document.getElementById('company-filter-modal');
    const sortSelect = document.getElementById('company-sort');
    const statusAll = document.getElementById('company-status-all');
    const statusInputs = [...document.querySelectorAll('input[name="company-status"]')];
    let companies = [];
    let requestNumber = 0;
    const initialParams = new URLSearchParams(location.search);
    const initialSearch = initialParams.get('search') ?? '';
    const initialStatus = initialParams.get('status') ?? '';
    let selectedStatuses = new Set(SELECTION_STATUSES.includes(initialStatus) ? [initialStatus] : SELECTION_STATUSES);
    let sortValue = 'updated-desc';
    search.value = initialSearch.slice(0, 100);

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

    function compareText(a, b) {
        return (a ?? '').localeCompare(b ?? '', 'ja', { numeric: true, sensitivity: 'base' });
    }

    function compareDate(a, b) {
        const aTime = a ? new Date(a).getTime() : 0;
        const bTime = b ? new Date(b).getTime() : 0;
        return aTime - bTime;
    }

    function sortedAndFilteredCompanies() {
        const [field, direction] = sortValue.split('-');
        const multiplier = direction === 'asc' ? 1 : -1;
        return companies
            .filter((company) => selectedStatuses.has(company.selection_status))
            .slice()
            .sort((a, b) => {
                let result = 0;
                if (field === 'name') result = compareText(a.company_name, b.company_name);
                if (field === 'created') result = compareDate(a.created_at, b.created_at);
                if (field === 'updated') result = compareDate(a.updated_at, b.updated_at);
                if (field === 'status') {
                    result = SELECTION_STATUSES.indexOf(a.selection_status) - SELECTION_STATUSES.indexOf(b.selection_status);
                }
                if (result === 0) result = compareText(a.company_name, b.company_name);
                return result * multiplier;
            });
    }

    function render() {
        tbody.replaceChildren();
        const visibleCompanies = sortedAndFilteredCompanies();
        visibleCompanies.forEach((company) => {
            const tr = document.createElement('tr');
            tr.className = 'h-[68px] bg-white text-sm';
            tr.innerHTML = `
                <td class="px-5 font-bold text-slate-800">
                    <button type="button" data-detail="${escapeHtml(company.id)}" class="text-left text-slate-800 hover:text-brand">${escapeHtml(company.company_name)}</button>
                </td>
                <td class="px-3 text-brand-light">${escapeHtml(company.industry)}</td>
                <td class="px-3">
                    <select class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm" data-status-select="${escapeHtml(company.id)}" aria-label="選考ステータス">
                        ${SELECTION_STATUSES.map((status) => `<option value="${escapeHtml(status)}"${status === company.selection_status ? ' selected' : ''}>${escapeHtml(status)}</option>`).join('')}
                    </select>
                </td>
                <td class="px-3">${deadlineCell(company.es_deadline_at)}</td>
            `;
            tbody.append(tr);
        });

        empty.hidden = visibleCompanies.length > 0;
        if (visibleCompanies.length === 0) {
            empty.textContent = search.value.trim() || selectedStatuses.size !== SELECTION_STATUSES.length
                ? '条件に一致する企業が見つかりません'
                : '登録されている企業がありません。「企業を追加」から企業を登録してください';
        }
    }

    function escapeHtml(value) {
        const element = document.createElement('span');
        element.textContent = value ?? '';
        return element.innerHTML;
    }

    async function load() {
        const currentRequest = ++requestNumber;
        const params = new URLSearchParams();
        const searchValue = search.value.trim();
        if (searchValue) params.set('search', searchValue);

        const data = await api(`/api/v1/companies${params.size ? `?${params}` : ''}`);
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
        searchTimer = setTimeout(() => load().catch(showError), 250);
    });

    function syncModalToAppliedValues() {
        statusAll.checked = selectedStatuses.size === SELECTION_STATUSES.length;
        statusInputs.forEach((input) => {
            input.checked = selectedStatuses.has(input.value);
        });
        sortSelect.value = sortValue;
    }

    document.getElementById('company-filter-open').addEventListener('click', () => {
        syncModalToAppliedValues();
        filterModal.hidden = false;
    });

    function closeFilterModal() {
        filterModal.hidden = true;
        syncModalToAppliedValues();
    }

    document.getElementById('company-filter-close').addEventListener('click', closeFilterModal);
    document.getElementById('company-filter-cancel').addEventListener('click', closeFilterModal);

    filterModal.addEventListener('click', (event) => {
        if (event.target === filterModal) closeFilterModal();
    });

    statusAll.addEventListener('change', () => {
        statusInputs.forEach((input) => {
            input.checked = statusAll.checked;
        });
    });

    statusInputs.forEach((input) => {
        input.addEventListener('change', () => {
            statusAll.checked = statusInputs.every((statusInput) => statusInput.checked);
        });
    });

    document.getElementById('company-filter-reset').addEventListener('click', () => {
        statusAll.checked = true;
        statusInputs.forEach((input) => {
            input.checked = true;
        });
        sortSelect.value = 'updated-desc';
    });

    document.getElementById('company-filter-apply').addEventListener('click', () => {
        selectedStatuses = new Set(statusInputs.filter((input) => input.checked).map((input) => input.value));
        sortValue = sortSelect.value;
        filterModal.hidden = true;
        render();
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

        try {
            await load();
        } catch (error) {
            showError(error);
        }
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
