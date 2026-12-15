import { api } from '../../lib/api.js';
import { dateLabel, daysLeft, remaining } from '../../lib/due-date.js';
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

const byId = (id) => document.getElementById(id);

// 項目ごとの入力欄とエラーの表示先。キーは API-33・API-34 の項目名
const FIELDS = {
    title: { input: 'task-title', error: 'task-title-error' },
    due_date: { input: 'task-due-date', error: 'task-due-date-error' },
    company_id: { input: 'task-company', error: 'task-company-error' },
};

function setFieldError(name, text = null) {
    const error = byId(FIELDS[name].error);
    error.querySelector('span').textContent = text ?? '';
    error.hidden = text === null;
    if (text === null) byId(FIELDS[name].input).removeAttribute('aria-invalid');
    else byId(FIELDS[name].input).setAttribute('aria-invalid', 'true');
}

// ---- タイトルと「よくあるタスク」 ----

// タイトルの先頭が一致する間は、選んだ見た目にする（「ES提出（一次締切）」のように書き足せる）
function syncChips() {
    const title = byId('task-title').value.trim();
    document.querySelectorAll('[data-title-chip]').forEach((chip) => {
        chip.setAttribute('aria-pressed', String(title.startsWith(chip.dataset.titleChip)));
    });
}

function setupTitle() {
    const input = byId('task-title');
    input.addEventListener('input', () => {
        setFieldError('title');
        syncChips();
    });
    document.querySelectorAll('[data-title-chip]').forEach((chip) =>
        chip.addEventListener('click', () => {
            // 選んであるものをもう一度押しても、書き足した文字は消さない
            if (chip.getAttribute('aria-pressed') !== 'true') input.value = chip.dataset.titleChip;
            setFieldError('title');
            syncChips();
            input.focus();
        }),
    );
}

// ---- 期限 ----

// 入力した日の曜日と残りの日数を横に出す。過ぎた日は注意を出す（保存はできる）。
// 完了済みのタスクは期限を過ぎていてもよいので、日付だけを出す
function showDueNote(isDone) {
    const note = byId('task-due-note');
    const past = byId('task-due-past');
    const value = byId('task-due-date').value;
    note.hidden = true;
    past.hidden = true;
    if (value === '') return;
    const left = daysLeft(value);
    if (left < 0 && !isDone) {
        past.querySelector('span').textContent = `${dateLabel(value)}は、すでに過ぎています`;
        past.hidden = false;
        return;
    }
    const badge = note.querySelector('[data-remaining]');
    const { text, tone } = remaining(left);
    note.querySelector('[data-date]').textContent = dateLabel(value);
    badge.textContent = text;
    badge.className = `rounded-full px-2.5 text-xs leading-[23px] ${tone}`;
    badge.hidden = isDone;
    note.hidden = false;
}

// ---- 企業（候補から選ぶ。操作は ES作成画面の「対象企業」と同じ） ----

const normalize = (text) => (text ?? '').normalize('NFKC').trim().toLowerCase();

function setupCompany() {
    const input = byId('task-company');
    const list = byId('task-company-list');
    const clear = byId('task-company-clear');
    let companies = [];
    let selected = null; // 選んである企業（{ id, company_name }）。無ければ null
    let options = [];
    let active = -1;

    const setActive = (index) => {
        active = index;
        [...list.children].forEach((li, i) => li.classList.toggle('bg-brand-bg', i === index));
        const current = list.children[index];
        if (current) {
            input.setAttribute('aria-activedescendant', current.id);
            current.scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    };

    const close = () => {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        setActive(-1);
    };

    const select = (company) => {
        selected = company;
        input.value = company?.company_name ?? '';
        clear.hidden = input.value === '';
        setFieldError('company_id');
        close();
    };

    // 選んだ後に開いたときは、ほかの企業も選べるようにすべての候補を出す
    const open = () => {
        const query = selected ? '' : normalize(input.value);
        options = companies.filter((c) => normalize(c.company_name).includes(query));
        list.replaceChildren(
            ...options.map((company, i) => {
                const li = document.createElement('li');
                li.id = `task-company-option-${i}`;
                li.className = 'flex min-h-10 cursor-pointer items-center px-4 py-2 text-sm text-slate-900 hover:bg-slate-50';
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', String(company.id === selected?.id));
                li.textContent = company.company_name;
                li.addEventListener('mousedown', () => select(company));
                return li;
            }),
        );
        list.hidden = options.length === 0;
        input.setAttribute('aria-expanded', String(options.length > 0));
        setActive(-1);
        // 縦の狭い画面で一覧の下が隠れるときは、見える位置まで動かす
        if (!list.hidden) list.scrollIntoView({ block: 'nearest' });
    };

    // 候補から選ばなくても、企業名を全部入力してあれば選んだことにする
    const resolve = () => {
        if (selected || input.value.trim() === '') return;
        const match = companies.find((c) => normalize(c.company_name) === normalize(input.value));
        if (match) select(match);
    };

    // 一覧の中（候補・スクロールバー）を押しても、入力欄からフォーカスを外さない（外れると閉じるため）
    list.addEventListener('mousedown', (e) => e.preventDefault());

    input.addEventListener('focus', open);
    input.addEventListener('click', () => {
        if (list.hidden) open();
    });
    input.addEventListener('input', () => {
        selected = null;
        clear.hidden = input.value === '';
        setFieldError('company_id');
        open();
    });
    input.addEventListener('blur', () => {
        resolve();
        close();
    });
    input.addEventListener('keydown', (e) => {
        if (e.isComposing) return; // 日本語の変換中のキーは、変換の操作に使う
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (list.hidden) open();
            if (options.length === 0) return;
            if (active < 0) setActive(e.key === 'ArrowDown' ? 0 : options.length - 1);
            else setActive((active + (e.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length);
        } else if (e.key === 'Enter' && !list.hidden && options[active]) {
            e.preventDefault();
            select(options[active]);
        } else if (e.key === 'Escape') {
            close();
        }
    });
    clear.addEventListener('click', () => {
        select(null);
        input.focus();
    });

    return {
        select,
        setCompanies(items) {
            companies = items;
            if (document.activeElement === input) open(); // 候補が届く前に入力を始めていたとき
        },
        // 選んである企業の ID。未入力なら null、候補に無い文字のままなら undefined
        value() {
            resolve();
            if (selected) return selected.id;
            return input.value.trim() === '' ? null : undefined;
        },
    };
}

// ---- 閉じる ----

// × か、モーダルの外側（暗い部分）を押すと閉じる（M1 企業詳細モーダルと同じ）。
// 中で文字を選んで外で離したときや、スクロールバーを押したときは閉じない
function setupClose() {
    const modal = byId('modal-task-form');
    const close = () => {
        modal.hidden = true;
    };
    modal.querySelector('[data-close]').addEventListener('click', close);
    let pressedOutside = false;
    modal.addEventListener('pointerdown', (e) => {
        pressedOutside = e.target === modal && e.clientX < modal.clientWidth;
    });
    modal.addEventListener('click', (e) => {
        if (e.target === modal && pressedOutside) close();
        pressedOutside = false;
    });
}

let company = null; // 企業の欄の操作。初めて開いたときに用意する

// M3 タスク登録モーダル（詳細設計書 第4章 M3）。
// 登録は API-33、変更は API-34（全項目の置き換え。is_done は編集前の値を保つ）。
// タスクの削除は「作らない」決定のため、このモーダルに削除ボタンは置かない（API-42）。
export function openTaskForm({ task = null, onSaved = null } = {}) {
    const modal = byId('modal-task-form');
    const form = byId('task-form');
    const errorBox = byId('task-form-error');
    const submit = form.querySelector('button[type="submit"]');
    const title = byId('task-title');
    const dueDate = byId('task-due-date');
    const isDone = task?.is_done ?? false;

    if (!company) {
        setupTitle();
        company = setupCompany();
        setupClose();
    }

    byId('task-form-heading').textContent = task ? 'タスクを編集' : 'タスクを追加';
    errorBox.hidden = true;
    Object.keys(FIELDS).forEach((name) => setFieldError(name));
    title.value = task?.title ?? '';
    dueDate.value = task?.due_date ?? '';
    // 紐づいている企業は、候補（API-18）が届く前から出す。届く前に保存しても、紐づけは外れない
    company.select(task?.company_id ? { id: task.company_id, company_name: task.company_name ?? '' } : null);
    syncChips();
    showDueNote(isDone);
    modal.hidden = false;

    loadCompanies()
        .then((data) => company.setCompanies(Array.isArray(data) ? data : []))
        .catch(() => {});

    dueDate.oninput = () => {
        setFieldError('due_date');
        showDueNote(isDone);
    };

    // 入力のチェック。エラーは項目の直下に出し、最初のエラーの欄に移る
    const check = () => {
        const errors = {};
        const text = title.value.trim();
        if (text === '') errors.title = 'タイトルを入力してください';
        else if ([...text].length > 50) errors.title = '50文字以内で入力してください';
        if (dueDate.value === '') errors.due_date = '期限を入力してください';
        if (company.value() === undefined) errors.company_id = '企業は候補から選んでください';
        return errors;
    };
    const showErrors = (errors) => {
        Object.keys(FIELDS).forEach((name) => setFieldError(name, errors[name] ?? null));
        const first = Object.keys(FIELDS).find((name) => errors[name]);
        if (first) byId(FIELDS[first].input).focus();
        return Boolean(first);
    };

    form.onsubmit = async (e) => {
        e.preventDefault();
        errorBox.hidden = true;
        if (showErrors(check())) return;

        const body = { title: title.value.trim(), due_date: dueDate.value, company_id: company.value() };
        setSaving(submit, true);
        try {
            // 保存したタスク（API-33・34 の応答）と、新しく追加したかどうかを呼び出し元へ渡す。
            // 呼び出し元が、行の強調と通知に使う（2026年12月15日 決定）
            const saved = task
                ? await api(`/api/v1/tasks/${task.id}`, { method: 'PUT', body: { ...body, is_done: isDone } })
                : await api('/api/v1/tasks', { method: 'POST', body });
            modal.hidden = true;
            if (onSaved) await onSaved(saved, !task);
            else location.reload();
        } catch (err) {
            if (!showErrors(apiErrors(err))) {
                errorBox.textContent = err?.body?.detail ?? '保存できませんでした。時間をおいて再度お試しください';
                errorBox.hidden = false;
            }
        } finally {
            setSaving(submit, false);
        }
    };
}

// problem+json の errors から、項目ごとに最初の文言を取る
function apiErrors(err) {
    const errors = err?.body?.errors;
    if (!errors || typeof errors !== 'object') return {};
    return Object.fromEntries(Object.entries(errors).map(([name, texts]) => [name, [texts].flat()[0]]));
}
