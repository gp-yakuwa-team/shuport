import { api } from '../lib/api.js';
import { SELECTION_STATUSES } from '../lib/constants.js';
import { openCompanyDetail } from './modals/company-detail.js';

// No.5 企業一覧。取得は API-18、選考ステータスの変更は API-20。
export default async function init() {
    const tbody = document.getElementById('company-rows');
    const search = document.getElementById('company-search');
    const statusFilter = document.getElementById('company-status-filter');
    const empty = document.getElementById('company-empty');
    let companies = [];
    let requestNumber = 0;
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

    function render() {
        tbody.replaceChildren();
        companies.forEach((company) => {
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

        empty.hidden = companies.length > 0;
        if (companies.length === 0) {
            empty.textContent = search.value.trim() || statusFilter.value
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
        if (statusFilter.value) params.set('status', statusFilter.value);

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

    statusFilter.addEventListener('change', () => {
        load().catch(showError);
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
