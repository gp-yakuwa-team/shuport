import { api } from '../../lib/api.js';

// M3 タスク登録モーダル（画面詳細設計書「マイページ・企業管理・スケジュール」v0.4 7.3）。
// 登録は API-33、変更は API-34（全項目の置き換え。is_done は編集前の値を保つ）。
// タスクの削除は「作らない」決定のため、このモーダルに削除ボタンは置かない（API-42）。
export function openTaskForm({ task = null, onSaved = null } = {}) {
    const modal = document.getElementById('modal-task-form');
    const form = document.getElementById('task-form');
    const errorBox = document.getElementById('task-form-error');
    const submit = form.querySelector('button[type="submit"]');
    modal.hidden = false;
    errorBox.hidden = true;

    // 企業紐付けの候補を API-18 で埋める
    const companySelect = document.getElementById('task-company');
    api('/api/v1/companies')
        .then((data) => {
            const companies = Array.isArray(data) ? data : [];
            companySelect.replaceChildren();
            const none = document.createElement('option');
            none.value = '';
            none.textContent = '指定なし';
            companySelect.append(none);
            companies.forEach((c) => {
                const opt = document.createElement('option');
                opt.value = c.id;
                opt.textContent = c.company_name;
                companySelect.append(opt);
            });
            companySelect.value = task?.company_id ?? '';
        })
        .catch(() => {});

    const field = (name) => form.elements.namedItem(name);
    field('title').value = task?.title ?? '';
    field('due_date').value = task?.due_date ?? '';
    companySelect.value = task?.company_id ?? '';
    form.dataset.taskId = task?.id ?? '';

    const showError = (text) => {
        errorBox.textContent = text;
        errorBox.hidden = false;
    };

    form.onsubmit = async (e) => {
        e.preventDefault();
        errorBox.hidden = true;

        const title = field('title').value.trim();
        if (title === '') return showError('タイトルを入力してください');
        if ([...title].length > 50) return showError('50文字以内で入力してください');
        const dueDate = field('due_date').value;
        if (dueDate === '') return showError('期限を入力してください');

        const body = {
            title,
            due_date: dueDate,
            company_id: companySelect.value === '' ? null : companySelect.value,
        };

        submit.disabled = true;
        try {
            if (form.dataset.taskId) {
                await api(`/api/v1/tasks/${form.dataset.taskId}`, {
                    method: 'PUT',
                    body: { ...body, is_done: task?.is_done ?? false },
                });
            } else {
                await api('/api/v1/tasks', { method: 'POST', body });
            }
            modal.hidden = true;
            if (onSaved) await onSaved();
            else location.reload();
        } catch (err) {
            showError(firstError(err) ?? '保存できませんでした。時間をおいて再度お試しください');
        } finally {
            submit.disabled = false;
        }
        return undefined;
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
