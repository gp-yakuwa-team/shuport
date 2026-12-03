import { api, apiFile } from '../lib/api.js';
import { COMPANY_CREATE_NOTICE_KEY } from '../lib/constants.js';

// No.7 ES作成・編集（画面詳細設計書「企業追加・ES作成・帳票」v0.2 第4章）。
// 新規（/entry-sheets/new?company_id=…）は API-08 で作成と生成開始を1回で行う。
// 保存済みの ES は、取得 API-24、保存 API-25、AI生成 API-13、状態 API-11、PDF API-26、Excel API-27。
// 項目の形は詳細設計書 v7 付録A A.4（API-24・25）に従う。

// 設問の種類（API の英語形 → 画面の表示名）
const TYPE_LABELS = {
    self_pr: '自己PR',
    gakuchika: 'ガクチカ',
    strength_weakness: '長所・短所',
    motivation: '志望動機',
    qualification: '資格',
    extra_activity: '学業以外で力を入れたこと',
    club_circle: 'クラブ・サークル',
    hobby_skill: '趣味・特技',
    free: '自由',
};

// 最初の設問の初期値（v0.2 4.4）。常に作る4つ。
// 資格はマイページに書く内容のため、ES の設問には入れない（2026-12-02 の決定）。
const ALWAYS_QUESTIONS = [
    { type: 'self_pr', question_text: '自己PRをご記入ください。', max_chars: 400 },
    { type: 'gakuchika', question_text: '学生時代に力を入れたことを教えてください。', max_chars: 400 },
    { type: 'strength_weakness', question_text: 'あなたの長所と短所を教えてください。', max_chars: 400 },
    { type: 'motivation', question_text: '当社を志望する理由を教えてください。', max_chars: 400 },
];

// マイページに入力があるときだけ足す3つ（v0.2 4.4）。profileKey は API-15 の項目名。
const OPTIONAL_QUESTIONS = [
    { profileKey: 'extracurricular', type: 'extra_activity', question_text: '学業以外で力を入れたことを教えてください。', max_chars: 400 },
    { profileKey: 'club_circle', type: 'club_circle', question_text: 'クラブ・サークル活動について教えてください。', max_chars: 400 },
    { profileKey: 'hobbies_skills', type: 'hobby_skill', question_text: 'あなたの趣味・特技を教えてください。', max_chars: 200 },
];

const MAX_QUESTIONS = 30;

function buildInitialQuestions(profile) {
    const questions = [...ALWAYS_QUESTIONS];
    OPTIONAL_QUESTIONS.forEach(({ profileKey, ...question }) => {
        if (profile?.[profileKey]) questions.push(question);
    });
    return questions.map((q) => ({
        id: null,
        answer: '',
        ai_draft: null,
        ...q,
    }));
}

// AI生成の直前に確かめるマイページの必須項目（v0.2 4.5 手順1）
function missingForGenerate(profile) {
    if (!profile) return ['マイページ'];
    const missing = [];
    if (!profile.self_pr) missing.push('自己PR');
    if (!profile.gakuchika) missing.push('ガクチカ');
    if (!profile.strengths) missing.push('長所');
    if (!profile.weaknesses) missing.push('短所');
    if (profile.has_qualifications === null || profile.has_qualifications === undefined) {
        missing.push('資格あり／なし');
    }
    return missing;
}

// 履歴書Excel出力の直前に確かめるマイページの必須項目（v0.2 4.3・5.2）
function missingForExcel(profile) {
    if (!profile) return ['マイページ'];
    const missing = [];
    const background = Array.isArray(profile.academic_background)
        ? profile.academic_background
        : [];
    if (!background.some((entry) => entry?.school_name)) missing.push('学校名');
    if (!background.some((entry) => entry?.graduation_ym)) missing.push('卒業（見込）年月');
    if (!profile.self_pr) missing.push('自己PR');
    if (profile.has_qualifications === null || profile.has_qualifications === undefined) {
        missing.push('資格あり／なし');
    }
    return missing;
}

const countPoints = (text) => [...(text ?? '')].length;

export default async function init() {
    const id = location.pathname.split('/').pop();
    const isNew = id === 'new';
    let companyId = new URLSearchParams(location.search).get('company_id');
    const titleInput = document.getElementById('es-title');
    const titleError = document.getElementById('es-title-error');
    const message = document.getElementById('form-message');
    const list = document.getElementById('question-list');
    const progress = document.getElementById('generate-progress');
    const progressText = document.getElementById('progress-text');
    const btnGenerate = document.getElementById('btn-generate');
    const btnSave = document.getElementById('btn-save');
    const btnPdf = document.getElementById('btn-pdf');
    const btnAdd = document.getElementById('btn-add-question');

    const state = {
        companyName: '',
        questions: [],
        dirty: false,
        generating: false,
    };

    function showMessage(html) {
        message.innerHTML = html;
        message.hidden = false;
    }

    function markDirty() {
        state.dirty = true;
    }

    // 回答が最大文字数を超えている設問がある間は「保存」を押せない（v0.2 4.3・受入⑬）
    function refreshSaveAvailability() {
        const over = state.questions.some(
            (q) => countPoints(q.answer) > (Number(q.max_chars) || 0),
        );
        if (btnSave) btnSave.disabled = isNew || over;
        if (btnAdd) btnAdd.disabled = state.questions.length >= MAX_QUESTIONS;
    }

    function renderQuestions() {
        list.innerHTML = '';
        state.questions.forEach((q, index) => {
            const card = document.createElement('section');
            card.className = 'mt-5 rounded-2xl border border-slate-200 bg-white px-6 py-5';

            const head = document.createElement('div');
            head.className = 'flex items-center gap-2';
            const typePill = document.createElement('span');
            typePill.className = 'rounded-full bg-brand-bg px-3 py-1 text-xs font-bold text-navy';
            typePill.textContent = TYPE_LABELS[q.type] ?? q.type;
            head.append(typePill);
            const smallBtn = 'rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-600 disabled:opacity-40';
            const btnUp = document.createElement('button');
            btnUp.type = 'button';
            btnUp.className = `${smallBtn} ml-auto`;
            btnUp.textContent = '上へ';
            btnUp.disabled = index === 0;
            btnUp.addEventListener('click', () => {
                [state.questions[index - 1], state.questions[index]] = [
                    state.questions[index],
                    state.questions[index - 1],
                ];
                markDirty();
                renderQuestions();
            });
            const btnDown = document.createElement('button');
            btnDown.type = 'button';
            btnDown.className = smallBtn;
            btnDown.textContent = '下へ';
            btnDown.disabled = index === state.questions.length - 1;
            btnDown.addEventListener('click', () => {
                [state.questions[index + 1], state.questions[index]] = [
                    state.questions[index],
                    state.questions[index + 1],
                ];
                markDirty();
                renderQuestions();
            });
            const btnDelete = document.createElement('button');
            btnDelete.type = 'button';
            btnDelete.className = `${smallBtn} text-red-600`;
            btnDelete.textContent = '削除';
            // 設問は最低1件。残り1件のときは押せない（v0.2 4.3）
            btnDelete.disabled = state.questions.length <= 1;
            btnDelete.addEventListener('click', () => {
                if (!confirm('この設問を削除しますか')) return;
                state.questions.splice(index, 1);
                markDirty();
                renderQuestions();
            });
            head.append(btnUp, btnDown, btnDelete);
            card.append(head);

            const labelCls = 'mt-4 block text-xs font-bold text-slate-600';
            const inputCls = 'mt-2 block h-11 w-full rounded-xl border border-slate-300 px-3 text-sm font-normal text-slate-800 outline-none focus:border-brand';
            const textLabel = document.createElement('label');
            textLabel.className = labelCls;
            textLabel.textContent = '設問文';
            const textInput = document.createElement('input');
            textInput.className = inputCls;
            textInput.type = 'text';
            textInput.value = q.question_text ?? '';
            textInput.addEventListener('input', () => {
                q.question_text = textInput.value;
                markDirty();
            });
            textLabel.append(textInput);
            card.append(textLabel);

            const maxLabel = document.createElement('label');
            maxLabel.className = labelCls;
            maxLabel.textContent = '最大文字数';
            const maxInput = document.createElement('input');
            maxInput.className = 'mt-2 block h-11 w-32 rounded-xl border border-slate-300 px-3 text-sm font-normal text-slate-800 outline-none focus:border-brand';
            maxInput.type = 'number';
            maxInput.min = '1';
            maxInput.max = '2000';
            maxInput.value = q.max_chars ?? 400;
            maxInput.addEventListener('input', () => {
                q.max_chars = Number(maxInput.value);
                updateCount();
                refreshSaveAvailability();
                markDirty();
            });
            maxLabel.append(maxInput);
            card.append(maxLabel);

            const answerLabel = document.createElement('label');
            answerLabel.className = labelCls;
            answerLabel.textContent = '回答';
            const answerInput = document.createElement('textarea');
            answerInput.className = 'mt-2 block w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-normal leading-relaxed text-slate-800 outline-none focus:border-brand';
            answerInput.rows = 6;
            answerInput.value = q.answer ?? '';
            const count = document.createElement('p');
            count.className = 'mt-1.5 text-right text-xs text-slate-500';
            const updateCount = () => {
                const n = countPoints(q.answer);
                const max = Number(q.max_chars) || 0;
                count.textContent = `${n} / ${max}文字`;
                count.style.color = n > max ? 'red' : '';
            };
            answerInput.addEventListener('input', () => {
                q.answer = answerInput.value;
                updateCount();
                refreshSaveAvailability();
                markDirty();
            });
            updateCount();
            answerLabel.append(answerInput);
            card.append(answerLabel, count);

            // AI の初案（最大文字数の判定対象にしない。v0.2 4.3）
            if (q.ai_draft) {
                const draftBox = document.createElement('div');
                draftBox.className = 'mt-4 rounded-xl bg-brand-bg px-4 py-4';
                const draftHead = document.createElement('p');
                draftHead.className = 'text-xs font-bold text-navy';
                draftHead.textContent = `AIの初案（PDFには出力されません）（${countPoints(q.ai_draft)}文字）`;
                const draftBody = document.createElement('div');
                draftBody.className = 'mt-2 whitespace-pre-wrap text-sm leading-relaxed text-slate-700';
                draftBody.textContent = q.ai_draft;
                const btnAdopt = document.createElement('button');
                btnAdopt.type = 'button';
                btnAdopt.className = 'mt-3 rounded-lg bg-navy px-3 py-1.5 text-xs font-bold text-white';
                btnAdopt.textContent = '採用';
                btnAdopt.addEventListener('click', () => {
                    if (
                        q.answer &&
                        !confirm('今の回答を、AIの初案で置き換えますか')
                    ) {
                        return;
                    }
                    q.answer = q.ai_draft;
                    markDirty();
                    renderQuestions();
                });
                const btnDiscard = document.createElement('button');
                btnDiscard.type = 'button';
                btnDiscard.className = 'mt-3 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-600';
                btnDiscard.textContent = '破棄';
                btnDiscard.addEventListener('click', () => {
                    q.ai_draft = null;
                    markDirty();
                    renderQuestions();
                });
                draftBox.append(draftHead, draftBody, btnAdopt, ' ', btnDiscard);
                card.append(draftBox);
            }

            list.append(card);
        });
        refreshSaveAvailability();
    }

    // 企業未定で開いたときの企業選択（サイドバー「ES作成」からの入口）。
    // 企業を選ぶまで、ES名と設問は表示しない。企業が0件なら企業追加への案内を出す。
    async function setupCompanyPicker() {
        const picker = document.getElementById('es-company-picker');
        const select = document.getElementById('es-company-select');
        if (!picker || !select) return;
        picker.hidden = false;
        if (btnGenerate) btnGenerate.disabled = true;

        let companies;
        try {
            companies = await fetchInitial('/api/v1/companies');
        } catch {
            showMessage('企業の一覧を取得できませんでした。再読み込みしてください');
            return;
        }
        const list = Array.isArray(companies) ? companies : [];
        if (list.length === 0) {
            select.hidden = true;
            const empty = document.getElementById('es-company-empty');
            if (empty) empty.hidden = false;
            return;
        }
        list.forEach((c) => {
            const opt = document.createElement('option');
            opt.value = c.id;
            opt.textContent = c.company_name ?? '';
            opt.dataset.industry = c.industry ?? '';
            select.append(opt);
        });
        select.addEventListener('change', () => {
            companyId = select.value || null;
            const opt = select.selectedOptions[0];
            state.companyName = companyId ? (opt?.textContent ?? '') : '';
            document.getElementById('es-company').textContent = state.companyName;
            document.getElementById('es-industry').textContent = companyId ? (opt?.dataset.industry ?? '') : '';
            if (btnGenerate) btnGenerate.disabled = !companyId;
            // 企業が選ばれたら ES名と設問を出す（未選択に戻したら隠す）
            const form = document.getElementById('es-form');
            if (form) {
                const wasHidden = form.hidden;
                form.hidden = !companyId;
                if (companyId && wasHidden) renderQuestions();
            }
        });
    }

    // Blade 側で先行取得が始まっていれば、その結果を使う（往復の重なり待ちを無くす）。
    // 先行取得が無い・失敗した場合は、通常どおり API を呼ぶ。
    async function fetchInitial(url) {
        const pre = window.__esPrefetch;
        if (pre && pre[url]) {
            const pending = pre[url];
            delete pre[url];
            const result = await pending;
            if (result && result.ok) return result.data;
        }
        return api(url);
    }

    // プロフィールはこの画面にいる間は変わらないため、1回だけ取って使い回す
    let profilePromise = null;
    function fetchProfile() {
        if (!profilePromise) {
            profilePromise = (async () => {
                try {
                    return await fetchInitial('/api/v1/profile');
                } catch {
                    return null;
                }
            })();
        }
        return profilePromise;
    }

    function validateInputs() {
        titleError.hidden = true;
        if (!titleInput.value.trim()) {
            titleError.textContent = 'ES名を入力してください';
            titleError.hidden = false;
            titleInput.focus();
            return false;
        }
        if (state.questions.some((q) => !(q.question_text ?? '').trim())) {
            showMessage('設問文を入力してください');
            return false;
        }
        if (
            state.questions.some(
                (q) =>
                    !Number.isInteger(Number(q.max_chars)) ||
                    Number(q.max_chars) < 1 ||
                    Number(q.max_chars) > 2000,
            )
        ) {
            showMessage('最大文字数は1〜2,000の整数で入力してください');
            return false;
        }
        if (
            state.questions.some((q) => countPoints(q.answer) > (Number(q.max_chars) || 0))
        ) {
            showMessage('最大文字数を超えている回答があります');
            return false;
        }
        return true;
    }

    function payloadQuestions() {
        // API-25 は全体置換（A.4）。並び順はこの並びで振り直す
        return state.questions.map((q, i) => ({
            id: q.id ?? null,
            type: q.type,
            question_text: q.question_text,
            answer: q.answer ?? '',
            ai_draft: q.ai_draft ?? null,
            max_chars: Number(q.max_chars),
            order: i + 1,
        }));
    }

    // 保存済み ES の保存（画面遷移なし）。「保存」ボタンと AI生成・PDF の前段で使う
    async function saveInternal() {
        await api(`/api/v1/entry-sheets/${id}`, {
            method: 'PUT',
            body: { title: titleInput.value.trim(), questions: payloadQuestions() },
        });
        state.dirty = false;
    }

    async function load() {
        const data = await fetchInitial(`/api/v1/entry-sheets/${id}`);
        state.companyName = data?.company_name ?? '';
        document.getElementById('es-company').textContent = state.companyName;
        document.getElementById('es-industry').textContent = data?.industry ?? '';
        titleInput.value = data?.title ?? '';
        state.questions = (data?.questions ?? []).map((q) => ({
            id: q.id ?? null,
            type: q.type,
            question_text: q.question_text ?? '',
            answer: q.answer ?? '',
            ai_draft: q.ai_draft ?? null,
            max_chars: q.max_chars ?? 400,
        }));
        state.dirty = false;
        renderQuestions();
    }

    // 状態は API-11 で確かめる（3秒ごと）。5分を過ぎても終わらなければ失敗として扱う（v0.2 4.6）
    async function pollJob(jobId) {
        const deadline = Date.now() + 5 * 60 * 1000;
        for (;;) {
            const job = await api(`/api/v1/jobs/${jobId}`);
            if (job?.status === 'succeeded' || job?.status === 'failed') return job.status;
            if (Date.now() > deadline) return 'failed';
            await new Promise((r) => setTimeout(r, 3000));
        }
    }

    function setGenerating(on, text) {
        state.generating = on;
        btnGenerate.disabled = on;
        progress.hidden = !on;
        if (text) progressText.textContent = text;
    }

    document.getElementById('btn-progress-dismiss')?.addEventListener('click', () => {
        // 生成待ち表示を閉じる。生成とポーリングは裏で続く（v0.2 4.5）
        progress.hidden = true;
    });

    btnAdd?.addEventListener('click', () => {
        if (state.questions.length >= MAX_QUESTIONS) return;
        state.questions.push({
            id: null,
            type: 'free',
            question_text: '',
            answer: '',
            ai_draft: null,
            max_chars: 400,
        });
        markDirty();
        renderQuestions();
    });

    btnGenerate?.addEventListener('click', async () => {
        if (state.generating) return;
        message.hidden = true;
        if (!validateInputs()) return;
        const profile = await fetchProfile();
        const missing = missingForGenerate(profile);
        if (missing.length > 0) {
            showMessage(
                `マイページの${missing[0]}を入力してから、AI生成を行ってください <a href="/mypage" class="font-bold underline">マイページを開く</a>`,
            );
            return;
        }
        try {
            if (isNew) {
                setGenerating(true, 'AI生成を受け付けました');
                const data = await api('/api/v1/entry-sheets', {
                    method: 'POST',
                    body: {
                        company_id: companyId,
                        title: titleInput.value.trim(),
                        questions: payloadQuestions(),
                    },
                });
                state.dirty = false;
                if (data?.generation_job_id) {
                    progressText.textContent = 'ESの初案を作成しています';
                    const status = await pollJob(data.generation_job_id);
                    if (status !== 'succeeded') {
                        setGenerating(false);
                        showMessage('生成に失敗しました。再実行してください');
                        return;
                    }
                }
                location.href = `/entry-sheets/${data.entry_sheet_id}`;
                return;
            }
            // 保存済みの ES は、先に保存してから生成を呼ぶ（決定7・v0.2 4.5 手順3）
            await saveInternal();
            setGenerating(true, 'AI生成を受け付けました');
            const data = await api(`/api/v1/entry-sheets/${id}/generate`, {
                method: 'POST',
            });
            if (data?.generation_job_id) {
                progressText.textContent = 'ESの初案を作成しています';
                const status = await pollJob(data.generation_job_id);
                setGenerating(false);
                if (status !== 'succeeded') {
                    showMessage('生成に失敗しました。再実行してください');
                    return;
                }
            } else {
                setGenerating(false);
            }
            await load();
        } catch (err) {
            setGenerating(false);
            // 上限（429）などは API の文言をそのまま出す（v0.2 4.7）
            showMessage(err.message || '生成できませんでした');
        }
    });

    btnSave?.addEventListener('click', async () => {
        if (isNew) return;
        message.hidden = true;
        if (!validateInputs()) return;
        try {
            await saveInternal();
            // 「保存」で保存して No.5 企業一覧へ移る（v0.2 4.1）
            location.href = '/companies';
        } catch (err) {
            showMessage(err.message || '保存できませんでした');
        }
    });

    btnPdf?.addEventListener('click', async () => {
        if (isNew) return;
        message.hidden = true;
        try {
            if (state.dirty) {
                // 保存していない変更があるときは、保存してから出力する（v0.2 5.1）
                if (!confirm('保存してから出力します')) return;
                if (!validateInputs()) return;
                await saveInternal();
            }
            const blob = await apiFile(`/api/v1/entry-sheets/${id}/pdf`);
            download(blob, `${state.companyName}_${titleInput.value.trim()}.pdf`);
        } catch (err) {
            showMessage(err.message || '出力できませんでした');
        }
    });

    document.getElementById('btn-excel')?.addEventListener('click', async () => {
        message.hidden = true;
        const profile = await fetchProfile();
        const missing = missingForExcel(profile);
        if (missing.length > 0) {
            showMessage(
                `マイページの${missing[0]}を入力してから、出力してください <a href="/mypage" class="font-bold underline">マイページを開く</a>`,
            );
            return;
        }
        try {
            const blob = await apiFile('/api/v1/resume/excel');
            download(blob, '履歴書.xlsx');
        } catch (err) {
            showMessage(err.message || '出力できませんでした');
        }
    });

    // 保存していない変更があるまま離れるときは確かめる（v0.2 4.7・第7章 #4）
    window.addEventListener('beforeunload', (e) => {
        if (state.dirty) e.preventDefault();
    });
    titleInput?.addEventListener('input', markDirty);

    if (isNew) {
        // 新規は保存・PDF を押せない（v0.2 4.6）。最初の設問を入れて表示する
        if (btnSave) btnSave.disabled = true;
        if (btnPdf) btnPdf.disabled = true;
        // No.6 の「登録してESを作成」で、企業研究の上限のため研究を始めなかったときの案内（v0.2 3.4）
        let notice = null;
        try {
            notice = sessionStorage.getItem(COMPANY_CREATE_NOTICE_KEY);
            sessionStorage.removeItem(COMPANY_CREATE_NOTICE_KEY);
        } catch {
            // 読めない環境では案内を出さない
        }
        if (notice) {
            message.textContent = notice;
            message.hidden = false;
        }
        // プロフィールと企業情報は並行して取り、揃ってから一度に表示する
        const profileRequest = fetchProfile();
        if (companyId) {
            const companyPromise = fetchInitial(`/api/v1/companies/${companyId}`).catch(() => null);
            const [profile, company] = await Promise.all([profileRequest, companyPromise]);
            state.questions = buildInitialQuestions(profile);
            if (company) {
                state.companyName = company?.name ?? company?.company_name ?? '';
                document.getElementById('es-company').textContent = state.companyName;
                document.getElementById('es-industry').textContent = company?.industry ?? '';
            }
            renderQuestions();
        } else {
            const profile = await profileRequest;
            state.questions = buildInitialQuestions(profile);
            // サイドバーの「ES作成」から企業未定で開いたときは、企業を選ぶ欄を出す。
            // ES名と設問は、企業が選ばれるまで表示しない（選んだ時点で描く）
            await setupCompanyPicker();
        }
        return;
    }

    await load();
}

function download(blob, filename) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
    URL.revokeObjectURL(a.href);
}
