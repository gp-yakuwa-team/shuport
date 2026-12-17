import { api } from '../../lib/api.js';
import { EVENT_TYPES } from '../../lib/constants.js';
import { setSaving } from '../../lib/feedback.js';

// 企業の候補（API-18）は、同じ画面の中では最初の1回だけ取り、2回目からは使い回す。
// 取るのに失敗したときは、次に開いたときにもう一度取る
let companiesRequest = null;
function loadCompanies() {
    if (!companiesRequest) {
        companiesRequest = api('/api/v1/companies').catch((err) => {
            companiesRequest = null;
            throw err;
        });
    }
    return companiesRequest;
}

// M2 予定登録モーダル（画面詳細設計書「マイページ・企業管理・スケジュール」v0.4 6.3・6.4）。
// 登録は API-29、変更は API-30、削除は API-31。
// 時間帯の重なりは、保存したうえで API が warnings に "overlap" を入れて返す
// （詳細設計書 v7 付録A）。画面は保存後にその旨を知らせる。
export function openEventForm({ event = null, date = null, time = null, onSaved = null, onOverlap = null } = {}) {
    const modal = document.getElementById('modal-event-form');
    const form = document.getElementById('event-form');
    const errorBox = document.getElementById('event-form-error');
    const submit = form.querySelector('button[type="submit"]');
    modal.hidden = false;
    errorBox.hidden = true;

    const typeSelect = document.getElementById('event-type');
    const companyInput = document.getElementById('event-company');
    const companyList = document.getElementById('event-company-list');
    const companyRequiredLabel = document.getElementById('event-company-required');
    const companyOptionalLabel = document.getElementById('event-company-optional');
    if (typeSelect.options.length === 0) {
        EVENT_TYPES.forEach((t) => typeSelect.add(new Option(t, t)));
    }

    let companies = [];
    let companyOptionsLoaded = false;
    let companyOptionsFailed = false;
    let filteredCompanies = [];
    let activeCompanyIndex = -1;

    const setActiveCompany = (index) => {
        activeCompanyIndex = index;
        [...companyList.children].forEach((option, i) => {
            option.classList.toggle('bg-brand-bg', i === index);
            option.setAttribute('aria-selected', String(i === index));
        });
        const activeOption = companyList.children[index];
        if (activeOption) {
            companyInput.setAttribute('aria-activedescendant', activeOption.id);
            activeOption.scrollIntoView({ block: 'nearest' });
        } else {
            companyInput.removeAttribute('aria-activedescendant');
        }
    };

    const closeCompanyList = () => {
        companyList.hidden = true;
        companyInput.setAttribute('aria-expanded', 'false');
        setActiveCompany(-1);
    };

    const renderCompanyList = () => {
        companyList.replaceChildren();
        filteredCompanies = [];
        if (!companyOptionsLoaded || companyOptionsFailed) {
            const message = companyOptionsFailed ? '企業候補を読み込めませんでした' : '企業候補を読み込み中…';
            const item = document.createElement('li');
            item.textContent = message;
            item.className = 'px-4 py-2.5 text-sm text-slate-500';
            companyList.append(item);
            companyList.hidden = false;
            companyInput.setAttribute('aria-expanded', 'true');
            return;
        }

        const query = companyInput.value.trim().toLowerCase();
        filteredCompanies = companies.filter((company) =>
            (company.company_name ?? '').toLowerCase().includes(query),
        );
        filteredCompanies.forEach((company, index) => {
            const option = document.createElement('li');
            option.id = `event-company-option-${index}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.className = 'cursor-pointer px-4 py-2.5 text-sm text-slate-800 hover:bg-slate-50';
            option.textContent = company.company_name;
            option.addEventListener('pointerdown', (event) => {
                event.preventDefault();
                companyInput.value = company.company_name;
                closeCompanyList();
            });
            companyList.append(option);
        });
        companyList.hidden = filteredCompanies.length === 0;
        companyInput.setAttribute('aria-expanded', String(!companyList.hidden));
        setActiveCompany(-1);
    };

    companyInput.onfocus = renderCompanyList;
    companyInput.onclick = () => {
        if (companyList.hidden) renderCompanyList();
    };
    companyInput.oninput = renderCompanyList;
    companyInput.onkeydown = (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (companyList.hidden) renderCompanyList();
            if (filteredCompanies.length === 0) return;
            const step = event.key === 'ArrowDown' ? 1 : -1;
            const nextIndex = activeCompanyIndex === -1
                ? (event.key === 'ArrowDown' ? 0 : filteredCompanies.length - 1)
                : (activeCompanyIndex + step + filteredCompanies.length) % filteredCompanies.length;
            setActiveCompany(nextIndex);
        } else if (event.key === 'Enter' && !companyList.hidden && filteredCompanies[activeCompanyIndex]) {
            event.preventDefault();
            companyInput.value = filteredCompanies[activeCompanyIndex].company_name;
            closeCompanyList();
        } else if (event.key === 'Escape') {
            closeCompanyList();
        }
    };
    companyInput.onblur = closeCompanyList;

    // 企業候補は API-18 から読み込み、入力中の候補表示に使う
    loadCompanies()
        .then((data) => {
            companies = Array.isArray(data) ? data : [];
            companyOptionsLoaded = true;
            if (document.activeElement === companyInput) renderCompanyList();
        })
        .catch(() => {
            companyOptionsFailed = true;
            companyOptionsLoaded = true;
            if (document.activeElement === companyInput) renderCompanyList();
        });

    // 欄へ値を入れる。編集のときは event、新規のときは date を開始日の初期値にする
    const field = (name) => form.elements.namedItem(name);
    field('title').value = event?.title ?? '';
    typeSelect.value = event?.event_type ?? '面接';
    const updateCompanyRequirement = () => {
        const required = typeSelect.value !== 'その他';
        companyInput.required = required;
        companyRequiredLabel.hidden = !required;
        companyOptionalLabel.hidden = required;
    };
    typeSelect.onchange = updateCompanyRequirement;
    updateCompanyRequirement();
    field('company').value = event?.company_name ?? '';
    field('starts_at').value = event ? event.start_at.slice(0, 16) : `${date ?? ''}T${time ?? '09:00'}`;
    field('ends_at').value = event?.end_at ? event.end_at.slice(0, 16) : '';
    field('meeting_url').value = event?.meeting_url ?? '';
    field('memo').value = event?.memo ?? '';
    form.dataset.eventId = event?.id ?? '';
    document.getElementById('event-delete').hidden = !event;

    const showError = (text) => {
        errorBox.textContent = text;
        errorBox.hidden = false;
    };

    form.onsubmit = async (e) => {
        e.preventDefault();
        errorBox.hidden = true;

        const eventType = typeSelect.value;
        if (!EVENT_TYPES.includes(eventType)) return showError('種別を選択してください');

        const title = field('title').value.trim();
        if (title === '') return showError('タイトルを入力してください');
        if ([...title].length > 50) return showError('50文字以内で入力してください');
        const companyText = field('company').value.trim();
        if (eventType !== 'その他' && companyText === '') return showError('企業を入力してください');
        const start = field('starts_at').value;
        if (start === '') return showError('開始日時を入力してください');
        const end = field('ends_at').value;
        if (end !== '' && end <= start) {
            return showError('終了日時は開始日時より後の時刻を指定してください');
        }
        const meetingUrl = field('meeting_url').value.trim();
        if (meetingUrl !== '' && !/^https?:\/\//.test(meetingUrl)) {
            return showError('URLは http:// または https:// で始まる形式で入力してください');
        }
        const memo = field('memo').value;
        if ([...memo].length > 1000) return showError('1000文字以内で入力してください');

        // 企業：候補と一致すれば company_id、自由入力は company_name として送る
        const matched = companies.find((c) => c.company_name === companyText);
        const body = {
            title,
            event_type: eventType,
            start_at: start.length === 16 ? `${start}:00` : start,
            end_at: end === '' ? null : end.length === 16 ? `${end}:00` : end,
            company_id: matched ? matched.id : null,
            company_name: companyText === '' || matched ? null : companyText,
            meeting_url: meetingUrl === '' ? null : meetingUrl,
            memo: memo === '' ? null : memo,
        };

        const created = !form.dataset.eventId;
        setSaving(submit, true);
        try {
            const data = form.dataset.eventId
                ? await api(`/api/v1/events/${form.dataset.eventId}`, { method: 'PUT', body })
                : await api('/api/v1/events', { method: 'POST', body });
            modal.hidden = true;
            if (Array.isArray(data?.warnings) && data.warnings.includes('overlap')) {
                onOverlap?.();
            }
            // 保存した予定（API-29・30 の応答の event）と、新しく登録したかどうかを呼び出し元へ渡す。
            // 呼び出し元が、予定の強調とトーストに使う（2026年12月15日 決定）
            if (onSaved) await onSaved(data?.event ?? null, created);
            else location.reload();
        } catch (err) {
            showError(firstError(err) ?? '保存できませんでした。時間をおいて再度お試しください');
        } finally {
            setSaving(submit, false);
        }
        return undefined;
    };

    const deleteBtn = document.getElementById('event-delete');
    deleteBtn.onclick = async () => {
        if (!window.confirm('この予定を削除しますか？')) return;
        try {
            await api(`/api/v1/events/${form.dataset.eventId}`, { method: 'DELETE' });
            modal.hidden = true;
            if (onSaved) await onSaved();
            else location.reload();
        } catch {
            showError('削除できませんでした。時間をおいて再度お試しください');
        }
    };
    modal.querySelector('[data-close]').onclick = () => {
        modal.hidden = true;
    };
}

// problem+json の errors から最初の文言を取る
function firstError(err) {
    const errors = err?.body?.errors;
    if (errors && typeof errors === 'object') {
        const first = Object.values(errors).flat()[0];
        if (first) return first;
    }
    return err?.body?.detail ?? null;
}
