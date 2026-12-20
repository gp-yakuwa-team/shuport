import { api } from '../lib/api.js';
import { SELECTION_STATUSES } from '../lib/constants.js';
import { daysLeft } from '../lib/due-date.js';
import { setupStickyToolbar } from '../lib/sticky-toolbar.js';
import { setupCompanyFilter } from './companies-filter.js';
import { openCompanyDetail } from './modals/company-detail.js';

const TRASH_SVG =
    '<svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1L5 6M10 11v6M14 11v6"></path></svg>';

// No.5 企業一覧。取得は API-18、選考ステータスの変更は API-20、企業の削除は API-41。
export default async function init() {
    const table = document.getElementById('company-table');
    const tbody = document.getElementById('company-rows');
    const search = document.getElementById('company-search');
    const empty = document.getElementById('company-empty');
    const sortHeaders = document.getElementById('company-sort-headers');
    let companies = [];
    let requestNumber = 0;
    // 一覧の表示の状態（loading／error／ready）。並べ替えで描き直してよいのは ready のときだけ
    let listState = 'loading';
    // 一覧を取っている途中か。取り直しの間も今の行は残るため、listState とは別に持つ
    let loading = false;
    const collator = new Intl.Collator('ja');
    const initialParams = new URLSearchParams(location.search);
    const initialSearch = initialParams.get('search') ?? '';
    const initialStatus = initialParams.get('status') ?? '';
    search.value = initialSearch.slice(0, 100);

    // 並べ替え（2026-12-07 の指示）と絞り込み。sort.key が null のときは API-18 の並び（更新日時の新しい順）のまま。
    // ダッシュボードの選考状況から来たときは、そのステータスで絞り込んでおく
    const state = {
        sort: { key: null, dir: 'asc' },
        statuses: new Set(SELECTION_STATUSES.includes(initialStatus) ? [initialStatus] : []),
        industries: new Set(),
    };
    const panel = setupCompanyFilter({ state, onChange: applyConditions });

    // 検索・絞り込み・追加の操作バー（index.blade.php の company-toolbar）。固定されている間の見た目を切り替える
    setupStickyToolbar(document.getElementById('company-toolbar'));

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

    // ES締切までの日数（日本時間の日付で数える。当日は 0、過ぎていればマイナス）。締切が無い・読めないときは null
    function deadlineDaysLeft(value) {
        if (!value) return null;
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return null;

        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Tokyo',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(date);
        const part = (type) => parts.find((item) => item.type === type)?.value ?? '';

        return daysLeft(`${part('year')}-${part('month')}-${part('day')}`);
    }

    // スマホ幅でだけ出す、ES締切の近さの色の印（2026-12-21 の決定。ES締切の列を出さない代わりに色で表す）。
    // 過ぎた・当日は赤、3日以内はオレンジ、7日以内は黄。それ以外と締切が無い企業には付けない
    function deadlineDot(company) {
        const left = deadlineDaysLeft(company.es_deadline_at);
        if (left === null) return '';
        const color = left <= 0 ? 'bg-red-500' : left <= 3 ? 'bg-orange-500' : left <= 7 ? 'bg-yellow-400' : null;
        if (!color) return '';

        return `<span class="mr-2 hidden h-2.5 w-2.5 shrink-0 rounded-full ${color} narrow:block" title="ES締切 ${escapeHtml(formatDate(company.es_deadline_at))}"></span>`;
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

    function sortCompanies(companies) {
        const { sort } = state;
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
        const { sort } = state;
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

    // 並べ替え・絞り込みを変えたときに描き直す
    function applyConditions() {
        renderSortHeaders();
        // 読み込み中・失敗の表示は消さない（読み込みが終わったときに、この条件で描く）
        if (listState === 'ready') render();
    }

    function render() {
        // 行は組み立ててから差し替える。途中で例外が出ても、今の行は消えない
        const fragment = document.createDocumentFragment();
        const shown = sortCompanies(panel.apply(companies));
        shown.forEach((company) => {
            const tr = document.createElement('tr');
            tr.className = 'h-[68px] divide-x divide-slate-100 bg-white text-sm';
            // 企業名は紺色の文字にし、押せることが分かるよう、カーソルを重ねると薄い灰色の地にする（2026-12-08 の指示）
            tr.innerHTML = `
                <td class="p-0 font-bold" data-detail="${escapeHtml(company.id)}">
                    <button type="button" class="flex h-full min-h-[68px] w-full cursor-pointer items-center px-5 text-left text-navy transition hover:bg-slate-100 narrow:px-3">${deadlineDot(company)}${escapeHtml(company.company_name)}</button>
                </td>
                <td class="px-3 text-slate-800 narrow:hidden">${escapeHtml(company.industry)}</td>
                <td class="px-3 narrow:px-2">
                    <select class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm narrow:px-1.5 narrow:text-[13px]" data-status-select="${escapeHtml(company.id)}" aria-label="選考ステータス">
                        ${SELECTION_STATUSES.map((status) => `<option value="${escapeHtml(status)}"${status === company.selection_status ? ' selected' : ''}>${escapeHtml(status)}</option>`).join('')}
                    </select>
                </td>
                <td class="px-3 narrow:hidden">${deadlineCell(company.es_deadline_at)}</td>
                <td class="hidden p-0 text-center group-data-can-delete:table-cell">
                    <button type="button" data-delete="${escapeHtml(company.id)}" title="削除" class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-lg text-slate-500 outline-none transition hover:bg-red-50 hover:text-red-600 focus-visible:ring-2 focus-visible:ring-brand disabled:cursor-default disabled:opacity-40">${TRASH_SVG}</button>
                </td>
            `;
            // escapeHtml は引用符を変えないため、企業名は属性の文字列に埋め込まず、後から入れる
            tr.querySelector('[data-delete]').setAttribute('aria-label', `「${company.company_name}」を削除`);
            fragment.append(tr);
        });

        tbody.replaceChildren(fragment);
        listState = 'ready';
        panel.showCounts(companies);

        empty.hidden = shown.length > 0;
        if (shown.length === 0) {
            empty.textContent = search.value.trim() || panel.isFiltered()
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
        panel.showCounts(null);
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
        loading = true;
        // 取り直しの間も今の行は消さない（読み込み中表示は、まだ行が無い初回だけ）。
        // 行を先に消すと、取得に時間がかかったり失敗したりしたときに一覧全体が消えて見えるため
        if (companies.length === 0) renderLoading();
        const params = new URLSearchParams();
        const searchValue = search.value.trim();
        if (searchValue) params.set('search', searchValue);

        let data;
        try {
            data = await api(`/api/v1/companies${params.toString() ? `?${params}` : ''}`);
        } catch {
            if (currentRequest !== requestNumber) return;
            loading = false;
            // 失敗しても今の行は残す。行が無いときだけ、表の中に失敗を示す
            if (companies.length > 0) {
                showError(new Error('企業一覧の読み込みに失敗しました。時間をおいて、もう一度お試しください'));
            } else {
                renderLoadError();
            }
            return;
        }
        if (currentRequest !== requestNumber) return;
        loading = false;

        const previous = companies;
        companies = data ?? [];
        try {
            render();
        } catch {
            // 描画で例外が出ても、今の行は残す（行が無いときだけ失敗の表示にする）
            companies = previous;
            if (previous.length > 0) {
                showError(new Error('企業一覧の表示に失敗しました。時間をおいて、もう一度お試しください'));
            } else {
                renderLoadError();
            }
        }
    }

    function showError(error) {
        alert(error.message || '企業一覧を読み込めませんでした');
    }

    let searchTimer;
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => load(), 250);
    });

    // 見出しを押すたびに、昇順 → 降順 → 最初の並び（更新日時の新しい順）と切り替える。
    // 昇順は、企業名は日本語の文字の順（かなは五十音順。漢字は読みでは並ばない）、
    // 選考ステータスは確定9種の順、ES締切は近い順
    sortHeaders.addEventListener('click', (event) => {
        const button = event.target.closest('[data-sort]');
        if (!button) return;

        const key = button.dataset.sort;
        if (state.sort.key !== key) state.sort = { key, dir: 'asc' };
        else if (state.sort.dir === 'asc') state.sort = { key, dir: 'desc' };
        else state.sort = { key: null, dir: 'asc' };
        panel.refresh();
        applyConditions();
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

    // ---- 企業の削除（API-41）。一覧の行のゴミ箱からだけ削除する（2026-12-11 の指示・2026年12月15日 決定。文書の改訂待ち） ----

    tbody.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-delete]');
        const company = button && companies.find((item) => item.id === button.dataset.delete);
        if (!company) return;

        // 確認はアプリのダイアログで出す（企業名と、一緒に消えるものを明記する。2026年12月15日 決定）
        if (!(await confirmDelete(company.company_name))) return;

        button.disabled = true;
        try {
            await api(`/api/v1/companies/${encodeURIComponent(company.id)}`, { method: 'DELETE' });
        } catch (error) {
            button.disabled = false;
            // 403・404 は、API の文をそのまま出す
            alert([403, 404].includes(error.status) ? error.message : '企業を削除できませんでした。時間をおいて再度お試しください');
            return;
        }
        showToast(company.company_name);
        const index = [...tbody.querySelectorAll('[data-delete]')].findIndex((item) => item.dataset.delete === company.id);
        companies = companies.filter((item) => item.id !== company.id);
        if (listState === 'ready') render();
        // 削除を待つ間に検索していたら、消した企業が応答に残ることがあるため、取り直す
        if (loading || listState !== 'ready') {
            load();
            return;
        }
        // キーボードの操作の位置を保つ。消した行の次の行（無ければ前の行、1件も無ければ検索欄）に移す
        const rest = [...tbody.querySelectorAll('[data-delete]')];
        (rest[Math.min(Math.max(index, 0), rest.length - 1)] ?? search).focus();
    });

    // 削除する前の確認（ui-ux-rules 1-1。2026年12月15日 決定）。「削除」を押したときだけ true を返す。
    // 「キャンセル」と Esc キーでは false（Esc キーでは returnValue が変わらないので、開く前に空にしておく）
    const deleteDialog = document.getElementById('company-delete-dialog');
    function confirmDelete(name) {
        document.getElementById('company-delete-name').textContent = name;
        deleteDialog.returnValue = '';
        deleteDialog.showModal();
        return new Promise((resolve) => {
            deleteDialog.addEventListener('close', () => resolve(deleteDialog.returnValue === 'delete'), { once: true });
        });
    }

    let toastTimer;
    function showToast(name) {
        const toast = document.getElementById('company-toast');
        document.getElementById('company-toast-name').textContent = `「${name}`;
        toast.hidden = false;
        clearTimeout(toastTimer);
        // 約3秒で消す（2026年12月15日 決定で5秒から短くした。秒数は仮）
        toastTimer = setTimeout(() => {
            toast.hidden = true;
        }, 3000);
    }

    // 体験用アカウントには削除のボタンを出さない（決定14。API-41 は 403）。分からないときは出す
    api('/api/v1/me')
        .catch(() => null)
        .then((me) => table.toggleAttribute('data-can-delete', !me?.is_demo));

    await load();

    // No.6 で「登録」した直後は、その企業の詳細（M1）を①企業研究タブで開く（画面詳細 v0.4 4.3）
    const openCompanyId = initialParams.get('company_id');
    if (openCompanyId) openCompanyDetail(openCompanyId);
}
