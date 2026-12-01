import { api } from '../lib/api.js';

// No.4 マイページ（画面詳細設計書「マイページ・企業管理・スケジュール」v0.4 第3章）。
// 取得は API-15、保存は API-16。項目の形は詳細設計書 v7 付録A A.4 の API-15・16。
// 保存は途中保存ができる形で、必須の確認は AI 生成と履歴書出力の直前に行う
// （2026-11-30 の決定）。このため保存時には、文字数と URL の形式だけを確認する。

const LINK_KINDS = ['GitHub', 'ポートフォリオ', 'Qiita', 'X', 'その他'];
const LIMITS = {
    school: 50,
    department: 50,
    longText: 1000,
    qualification: 40,
    hobby: 200,
    freeTitle: 50,
    freeContent: 1000,
};

function el(tag, attrs = {}) {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    return node;
}

function labeledInput(labelText, input) {
    const wrap = el('div');
    const label = el('label');
    label.textContent = labelText;
    label.append(input);
    wrap.append(label);
    return wrap;
}

function removeButton(onRemove) {
    const btn = el('button', { type: 'button' });
    btn.textContent = '削除';
    btn.addEventListener('click', onRemove);
    return btn;
}

export default async function init() {
    const form = document.getElementById('profile-form');
    const errorBox = document.getElementById('form-error');
    const saveComplete = document.getElementById('save-complete');

    let profile;
    try {
        profile = await api('/api/v1/profile');
    } catch {
        document.getElementById('load-error').hidden = false;
        return;
    }

    // ---- 学歴（最低1行は残す） ----
    const educationsBox = document.getElementById('educations');
    function addEducationRow(item = {}) {
        const row = el('div');
        row.classList.add('education-row');
        const school = el('input', { type: 'text', maxlength: LIMITS.school });
        school.value = item.school_name ?? '';
        school.dataset.field = 'school_name';
        const department = el('input', { type: 'text', maxlength: LIMITS.department });
        department.value = item.department ?? '';
        department.dataset.field = 'department';
        const enrollment = el('input', { type: 'month' });
        enrollment.value = item.enrollment_ym ?? '';
        enrollment.dataset.field = 'enrollment_ym';
        const graduation = el('input', { type: 'month' });
        graduation.value = item.graduation_ym ?? '';
        graduation.dataset.field = 'graduation_ym';
        row.append(
            labeledInput('学校名', school),
            labeledInput('学部学科', department),
            labeledInput('入学年月', enrollment),
            labeledInput('卒業（見込）年月', graduation),
            removeButton(() => {
                if (educationsBox.querySelectorAll('.education-row').length > 1) row.remove();
            }),
        );
        educationsBox.append(row);
    }
    const educations = profile.academic_background ?? [];
    (educations.length > 0 ? educations : [{}]).forEach(addEducationRow);
    document.getElementById('btn-add-education')?.addEventListener('click', () => addEducationRow());

    // ---- 長文の項目（文字数カウントつき） ----
    const textFields = [
        ['self-pr', 'self_pr', LIMITS.longText],
        ['gakuchika', 'gakuchika', LIMITS.longText],
        ['strengths', 'strengths', LIMITS.longText],
        ['weaknesses', 'weaknesses', LIMITS.longText],
        ['academic-other', 'extracurricular', LIMITS.longText],
        ['club', 'club_circle', LIMITS.longText],
        ['hobby', 'hobbies_skills', LIMITS.hobby],
    ];
    textFields.forEach(([id, key, limit]) => {
        const area = document.getElementById(id);
        if (!area) return;
        area.value = profile[key] ?? '';
        area.maxLength = limit;
        const counter = el('span');
        const update = () => {
            counter.textContent = `${[...area.value].length} / ${limit}文字`;
        };
        area.addEventListener('input', update);
        update();
        area.after(counter);
    });

    // ---- 資格（あり／なし） ----
    const qualBox = document.getElementById('qualifications');
    const radioYes = document.getElementById('has-qual-yes');
    const radioNo = document.getElementById('has-qual-no');
    function addQualificationRow(item = {}) {
        const row = el('div');
        row.classList.add('qualification-row');
        const name = el('input', { type: 'text', maxlength: LIMITS.qualification });
        name.value = item.name ?? '';
        name.dataset.field = 'name';
        const acquired = el('input', { type: 'month' });
        acquired.value = item.acquired_ym ?? '';
        acquired.dataset.field = 'acquired_ym';
        row.append(
            labeledInput('資格名', name),
            labeledInput('取得年月', acquired),
            removeButton(() => row.remove()),
        );
        qualBox.append(row);
    }
    const qualifications = profile.qualifications ?? [];
    (qualifications.length > 0 ? qualifications : [{}, {}, {}]).forEach(addQualificationRow);
    if (profile.has_qualifications === true) radioYes.checked = true;
    if (profile.has_qualifications === false) radioNo.checked = true;
    function applyQualificationState() {
        const disabled = radioNo.checked;
        qualBox.querySelectorAll('input, button').forEach((n) => {
            n.disabled = disabled;
        });
        document.getElementById('btn-add-qualification').disabled = disabled;
    }
    radioYes?.addEventListener('change', applyQualificationState);
    radioNo?.addEventListener('change', applyQualificationState);
    applyQualificationState();
    document
        .getElementById('btn-add-qualification')
        ?.addEventListener('click', () => addQualificationRow());

    // ---- リンク（最大5件） ----
    const linksBox = document.getElementById('links');
    function addLinkRow(item = {}) {
        if (linksBox.querySelectorAll('.link-row').length >= 5) return;
        const row = el('div');
        row.classList.add('link-row');
        const kind = el('select');
        LINK_KINDS.forEach((k) => kind.add(new Option(k, k)));
        kind.value = item.kind ?? 'GitHub';
        kind.dataset.field = 'kind';
        const url = el('input', { type: 'text' });
        url.value = item.url ?? '';
        url.dataset.field = 'url';
        row.append(labeledInput('種別', kind), labeledInput('URL', url), removeButton(() => row.remove()));
        linksBox.append(row);
    }
    (profile.links ?? []).forEach(addLinkRow);
    document.getElementById('btn-add-link')?.addEventListener('click', () => addLinkRow());

    // ---- 自由記述（最大5組） ----
    const freeBox = document.getElementById('free-entries');
    function addFreeRow(item = {}) {
        if (freeBox.querySelectorAll('.free-row').length >= 5) return;
        const row = el('div');
        row.classList.add('free-row');
        const title = el('input', { type: 'text', maxlength: LIMITS.freeTitle });
        title.value = item.title ?? '';
        title.dataset.field = 'title';
        const content = el('textarea', { rows: 3, maxlength: LIMITS.freeContent });
        content.value = item.content ?? '';
        content.dataset.field = 'content';
        row.append(
            labeledInput('タイトル', title),
            labeledInput('本文', content),
            removeButton(() => row.remove()),
        );
        freeBox.append(row);
    }
    (profile.free_entries ?? []).forEach(addFreeRow);
    document.getElementById('btn-add-free')?.addEventListener('click', () => addFreeRow());

    // ---- 保存 ----
    const showError = (text) => {
        errorBox.textContent = text;
        errorBox.hidden = false;
    };
    const rowValues = (row, fields) => {
        const values = {};
        fields.forEach((f) => {
            values[f] = row.querySelector(`[data-field="${f}"]`)?.value ?? '';
        });
        return values;
    };
    const tooLong = (value, limit) => [...value].length > limit;

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        errorBox.hidden = true;
        saveComplete.hidden = true;

        // 学歴：すべて空の行は送らない
        const academic = [...educationsBox.querySelectorAll('.education-row')]
            .map((row) => rowValues(row, ['school_name', 'department', 'enrollment_ym', 'graduation_ym']))
            .filter((v) => Object.values(v).some((x) => x.trim() !== ''))
            .map((v) => ({
                school_name: v.school_name.trim() === '' ? null : v.school_name.trim(),
                department: v.department.trim() === '' ? null : v.department.trim(),
                enrollment_ym: v.enrollment_ym === '' ? null : v.enrollment_ym,
                graduation_ym: v.graduation_ym === '' ? null : v.graduation_ym,
            }));
        if (academic.some((v) => tooLong(v.school_name ?? '', LIMITS.school))) {
            return showError(`${LIMITS.school}文字以内で入力してください`);
        }

        // 資格：「なし」で入力があるときは、削除の確認を出す
        const hasQualifications = radioYes.checked ? true : radioNo.checked ? false : null;
        let qualificationRows = [...qualBox.querySelectorAll('.qualification-row')].map((row) =>
            rowValues(row, ['name', 'acquired_ym']),
        );
        const hasQualificationInput = qualificationRows.some(
            (v) => v.name.trim() !== '' || v.acquired_ym !== '',
        );
        if (hasQualifications === false && hasQualificationInput) {
            if (!window.confirm('入力した資格は削除されます。よろしいですか？')) return undefined;
        }
        qualificationRows = qualificationRows
            .filter((v) => v.name.trim() !== '' || v.acquired_ym !== '')
            .map((v) => ({
                name: v.name.trim() === '' ? null : v.name.trim(),
                acquired_ym: v.acquired_ym === '' ? null : v.acquired_ym,
            }));
        if (qualificationRows.some((v) => tooLong(v.name ?? '', LIMITS.qualification))) {
            return showError(`${LIMITS.qualification}文字以内で入力してください`);
        }

        // リンク：URL の形式だけ確認する
        const links = [...linksBox.querySelectorAll('.link-row')]
            .map((row) => rowValues(row, ['kind', 'url']))
            .filter((v) => v.url.trim() !== '')
            .map((v) => ({ kind: v.kind, url: v.url.trim() }));
        if (links.some((v) => !/^https?:\/\//.test(v.url))) {
            return showError('URLは http:// または https:// で始まる形式で入力してください');
        }

        // 自由記述
        const freeEntries = [...freeBox.querySelectorAll('.free-row')]
            .map((row) => rowValues(row, ['title', 'content']))
            .filter((v) => v.title.trim() !== '' || v.content.trim() !== '')
            .map((v) => ({
                title: v.title.trim() === '' ? null : v.title.trim(),
                content: v.content.trim() === '' ? null : v.content.trim(),
            }));

        const body = { academic_background: academic };
        textFields.forEach(([id, key]) => {
            const value = document.getElementById(id)?.value ?? '';
            body[key] = value === '' ? null : value;
        });
        body.has_qualifications = hasQualifications;
        body.qualifications = hasQualifications === false ? [] : qualificationRows;
        body.links = links;
        body.free_entries = freeEntries;

        const submit = form.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            await api('/api/v1/profile', { method: 'PUT', body });
            saveComplete.hidden = false;
        } catch (err) {
            showError(firstError(err) ?? '保存できませんでした。時間をおいて再度お試しください');
        } finally {
            submit.disabled = false;
        }
        return undefined;
    });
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
