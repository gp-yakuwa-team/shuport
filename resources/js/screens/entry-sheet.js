import { api, apiFile } from '../lib/api.js';
import { COMPANY_CREATE_NOTICE_KEY } from '../lib/constants.js';
import { setSaving, showToast } from '../lib/feedback.js';
import { setupStickyToolbar } from '../lib/sticky-toolbar.js';

// No.7 ES作成・編集（画面詳細設計書「企業追加・ES作成・帳票」v0.4 第4章）。
// 新規（/entry-sheets/new）は API-08 で作成と生成開始を1回で行う。
// 保存済みの ES は、取得 API-24、保存 API-25、AI生成 API-13、状態 API-11、PDF API-26、Excel API-27。
// 項目の形は詳細設計書 v9 付録A A.4（API-18・24・25）に従う。
// 企業を保存の前まで選び直せること、最大文字数を選ぶ形、ドラッグでの並べ替え、
// 企業が未定でも ES名と設問を最初から出すことは、2026-12-03 の指示で画像に合わせた（文書の改訂待ち）。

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

// 最初の設問の初期値（v0.4 4.4）。常に作る4つ。
// 資格は最初の設問に入れない（2026-12-02 の決定・2026-12-04 の指示。基本設計書 v18 4.4 No.7 は改訂待ち）。
const ALWAYS_QUESTIONS = [
    { type: 'self_pr', question_text: '自己PRをご記入ください。', max_chars: 400 },
    { type: 'gakuchika', question_text: '学生時代に力を入れたことを教えてください。', max_chars: 400 },
    { type: 'strength_weakness', question_text: 'あなたの長所と短所を教えてください。', max_chars: 400 },
    { type: 'motivation', question_text: '当社を志望する理由を教えてください。', max_chars: 400 },
];

// マイページに入力があるときだけ足す3つ（v0.4 4.4）。profileKey は API-15 の項目名。
const OPTIONAL_QUESTIONS = [
    { profileKey: 'extracurricular', type: 'extra_activity', question_text: '学業以外で力を入れたことを教えてください。', max_chars: 400 },
    { profileKey: 'club_circle', type: 'club_circle', question_text: 'クラブ・サークル活動について教えてください。', max_chars: 400 },
    { profileKey: 'hobbies_skills', type: 'hobby_skill', question_text: 'あなたの趣味・特技を教えてください。', max_chars: 200 },
];

const MAX_QUESTIONS = 30;

// 最大文字数は 100〜1,000 を100ずつ選ぶ。保存済みの値が選択肢に無いときは、その値も選択肢に入れる
const MAX_CHAR_OPTIONS = Array.from({ length: 10 }, (_, i) => (i + 1) * 100);

const ANSWER_PLACEHOLDER_FIRST = 'ここに自分の回答を書きます。下書きのメモや箇条書きでもかまいません。';
const ANSWER_PLACEHOLDER = 'ここに自分の回答を書きます。';
const DRAFT_EMPTY = '「AI生成」を押すと、ここに初案が表示されます。';
const DRAFT_EMPTY_QUALIFICATION = 'AI生成の対象外です。「AI生成」を押すと、マイページの資格がここに写されます。';

const INPUT_CLS =
    'mt-2 block h-11 w-full rounded-lg border border-slate-300 bg-white px-3.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand/20';
const BADGE_CLS = 'rounded bg-brand-bg px-1.5 py-0.5 text-[11px] font-bold text-brand';

// つまみ（6つの点）と、削除の × のアイコン
const GRIP_SVG =
    '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor"><circle cx="9" cy="6" r="1.6"></circle><circle cx="15" cy="6" r="1.6"></circle><circle cx="9" cy="12" r="1.6"></circle><circle cx="15" cy="12" r="1.6"></circle><circle cx="9" cy="18" r="1.6"></circle><circle cx="15" cy="18" r="1.6"></circle></svg>';
const CLOSE_SVG =
    '<svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"></path></svg>';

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

// AI生成の直前に確かめるマイページの必須項目（v0.4 4.5 手順1）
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

// 履歴書Excel出力の直前に確かめるマイページの必須項目（v0.4 4.3・5.2）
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

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

export default async function init() {
    const id = location.pathname.split('/').pop();
    const isNew = id === 'new';
    let companyId = new URLSearchParams(location.search).get('company_id');
    const titleInput = document.getElementById('es-title');
    const titleError = document.getElementById('es-title-error');
    const message = document.getElementById('form-message');
    const list = document.getElementById('question-list');

    // AI生成・PDF・Excel・保存の操作バー（edit.blade.php の es-actions）。固定されている間の見た目を切り替える
    setupStickyToolbar(document.getElementById('es-actions'));

    const progress = document.getElementById('generate-progress');
    const progressBar = document.getElementById('generate-progress-bar');
    const progressPct = document.getElementById('generate-progress-pct');
    const progressText = document.getElementById('progress-text');
    const btnGenerate = document.getElementById('btn-generate');
    const btnSave = document.getElementById('btn-save');
    const btnPdf = document.getElementById('btn-pdf');
    const btnAdd = document.getElementById('btn-add-question');
    const companyInput = document.getElementById('es-company-input');
    const companyList = document.getElementById('es-company-list');

    const state = {
        companyName: '',
        questions: [],
        dirty: false,
        generating: false,
        // 「待たずに進める」を押したかどうか。生成は裏で続き、完了時の扱いが変わる
        proceeded: false,
    };

    function showMessage(html) {
        message.innerHTML = html;
        message.hidden = false;
    }

    function markDirty() {
        state.dirty = true;
    }

    // 回答が最大文字数を超えている設問がある間は「保存」を押せない（v0.4 4.3・受入⑬）
    function refreshSaveAvailability() {
        const over = state.questions.some(
            (q) => countPoints(q.answer) > (Number(q.max_chars) || 0),
        );
        if (btnSave) btnSave.disabled = isNew || over;
        if (btnAdd) btnAdd.disabled = state.generating || state.questions.length >= MAX_QUESTIONS;
    }

    // ---- 対象企業 ----

    function showCompany(name, industry) {
        companyInput.value = name ?? '';
        document.getElementById('es-industry').textContent = industry ?? '';
        document.getElementById('es-industry-line').hidden = !industry;
    }

    // 保存した ES では、企業を表示だけにする
    function lockCompany(name, industry) {
        companyInput.disabled = false;
        companyInput.readOnly = true;
        companyInput.removeAttribute('role');
        companyInput.removeAttribute('aria-autocomplete');
        companyInput.removeAttribute('aria-expanded');
        companyInput.removeAttribute('aria-controls');
        showCompany(name, industry);
    }

    // 新しい ES では、保存するまで企業を選び直せる（候補から選ぶ。API-18）
    function setupCompanyCombobox(companies) {
        let options = [];
        let active = -1;

        const setActive = (index) => {
            active = index;
            [...companyList.children].forEach((li, i) => {
                li.classList.toggle('bg-brand-bg', i === index);
            });
            const current = companyList.children[index];
            if (current) {
                companyInput.setAttribute('aria-activedescendant', current.id);
                current.scrollIntoView({ block: 'nearest' });
            } else {
                companyInput.removeAttribute('aria-activedescendant');
            }
        };

        const close = () => {
            companyList.hidden = true;
            companyInput.setAttribute('aria-expanded', 'false');
            setActive(-1);
        };

        const choose = (company) => {
            const changed = companyId !== company.id;
            companyId = company.id;
            state.companyName = company.company_name ?? '';
            showCompany(state.companyName, company.industry);
            close();
            // 企業が決まったら AI生成を押せるようにする
            if (btnGenerate) btnGenerate.disabled = state.generating;
            if (changed) markDirty();
        };

        const open = (query) => {
            const q = (query ?? '').trim().toLowerCase();
            options = companies.filter(
                (c) => !q || (c.company_name ?? '').toLowerCase().includes(q),
            );
            companyList.innerHTML = '';
            options.forEach((c, i) => {
                const li = el(
                    'li',
                    'flex cursor-pointer items-center justify-between gap-3 px-4 py-2.5 text-sm text-slate-800 hover:bg-slate-50',
                );
                li.id = `es-company-option-${i}`;
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', String(c.id === companyId));
                li.append(
                    el('span', 'min-w-0', c.company_name ?? ''),
                    el('span', 'max-w-[45%] shrink-0 text-right text-xs text-slate-500', c.industry ?? ''),
                );
                // 入力欄からフォーカスを外さずに選ぶ
                li.addEventListener('mousedown', (e) => {
                    e.preventDefault();
                    choose(c);
                });
                companyList.append(li);
            });
            const hasOptions = options.length > 0;
            companyList.hidden = !hasOptions;
            companyInput.setAttribute('aria-expanded', String(hasOptions));
            setActive(-1);
        };

        companyInput.disabled = false;
        companyInput.placeholder = '選択してください';
        companyInput.addEventListener('focus', () => open(''));
        companyInput.addEventListener('click', () => {
            if (companyList.hidden) open('');
        });
        companyInput.addEventListener('input', () => open(companyInput.value));
        companyInput.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (companyList.hidden) open('');
                if (options.length === 0) return;
                const step = e.key === 'ArrowDown' ? 1 : -1;
                setActive((active + step + options.length) % options.length);
            } else if (e.key === 'Enter') {
                if (!companyList.hidden && options[active]) {
                    e.preventDefault();
                    choose(options[active]);
                }
            } else if (e.key === 'Escape') {
                close();
                showCompany(state.companyName, companies.find((c) => c.id === companyId)?.industry);
            }
        });
        // 候補から選ばずに離れたときは、選んである企業の名前に戻す
        companyInput.addEventListener('blur', () => {
            close();
            showCompany(state.companyName, companies.find((c) => c.id === companyId)?.industry);
        });
    }

    // ---- 設問 ----

    function renderQuestions() {
        list.innerHTML = '';
        state.questions.forEach((q, index) => {
            const number = index + 1;
            const card = el('section', 'rounded-2xl border border-slate-200 bg-white px-5 py-4');
            card.dataset.index = String(index);
            card.setAttribute('aria-label', `設問 ${number}`);

            const head = el('div', 'flex items-center gap-2');
            // つまみをドラッグして並べ替える（2026-12-03 の指示。キーボードでの並べ替えは無い）
            const handle = el(
                'span',
                'flex h-7 w-6 cursor-grab touch-none select-none items-center justify-center rounded text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing',
            );
            handle.title = 'ドラッグして並べ替え';
            handle.setAttribute('aria-hidden', 'true');
            handle.innerHTML = GRIP_SVG;
            handle.addEventListener('pointerdown', (e) => startDrag(e, card, handle));
            head.append(handle, el('span', 'text-base font-bold text-navy', `設問 ${number}`));
            // 設問の種類を表示する（v0.4 4.2・4.3）
            head.append(
                el('span', BADGE_CLS, TYPE_LABELS[q.type] ?? q.type),
            );
            const btnDelete = el(
                'button',
                'ml-auto flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 disabled:opacity-40 disabled:hover:bg-transparent',
            );
            btnDelete.type = 'button';
            btnDelete.title = '削除';
            btnDelete.setAttribute('aria-label', `設問 ${number} を削除`);
            btnDelete.innerHTML = CLOSE_SVG;
            // 設問は最低1件。残り1件のときは押せない（v0.4 4.3）
            btnDelete.disabled = state.questions.length <= 1;
            btnDelete.addEventListener('click', () => {
                if (!confirm('この設問を削除しますか')) return;
                state.questions.splice(index, 1);
                markDirty();
                renderQuestions();
            });
            head.append(btnDelete);
            card.append(head);

            // 設問文と最大文字数
            const row = el('div', 'mt-3 flex items-end gap-3');
            const textField = el('div', 'min-w-0 flex-1');
            const textLabel = el('label', 'flex items-center gap-2 text-sm font-bold text-navy');
            textLabel.htmlFor = `q-${index}-text`;
            textLabel.append('設問文', el('span', BADGE_CLS, '必須'));
            const textInput = el('input', INPUT_CLS);
            textInput.id = `q-${index}-text`;
            textInput.type = 'text';
            textInput.value = q.question_text ?? '';
            textInput.addEventListener('input', () => {
                q.question_text = textInput.value;
                markDirty();
            });
            textField.append(textLabel, textInput);

            const maxField = el('div', 'w-[130px] shrink-0');
            const maxLabel = el('label', 'block text-sm font-bold text-navy', '最大文字数');
            maxLabel.htmlFor = `q-${index}-max`;
            const maxSelect = el('select', INPUT_CLS);
            maxSelect.id = `q-${index}-max`;
            const current = Number(q.max_chars) || 400;
            const values = MAX_CHAR_OPTIONS.includes(current)
                ? MAX_CHAR_OPTIONS
                : [...MAX_CHAR_OPTIONS, current].sort((a, b) => a - b);
            values.forEach((v) => {
                const opt = el('option', '', `${v.toLocaleString('ja-JP')}文字`);
                opt.value = String(v);
                opt.selected = v === current;
                maxSelect.append(opt);
            });
            maxField.append(maxLabel, maxSelect);
            row.append(textField, maxField);
            card.append(row);

            // 回答欄（左）と AI の初案（右）
            const cols = el('div', 'mt-4 grid gap-4 md:grid-cols-2');
            const answerField = el('div');
            const answerLabel = el('label', 'block text-sm font-bold text-navy', '回答欄（提出用）');
            answerLabel.htmlFor = `q-${index}-answer`;
            const answerInput = el(
                'textarea',
                'mt-2 block w-full resize-y rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm leading-relaxed text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-2 focus:ring-brand/20',
            );
            answerInput.id = `q-${index}-answer`;
            answerInput.rows = 6;
            answerInput.placeholder = index === 0 ? ANSWER_PLACEHOLDER_FIRST : ANSWER_PLACEHOLDER;
            answerInput.value = q.answer ?? '';
            const count = el('p', 'mt-2 text-xs text-slate-500');
            const countError = el('p', 'mt-1 text-xs text-red-600');
            countError.hidden = true;
            // 入力のたびに文字数を出し、超えたら赤字で知らせる（v0.4 4.3・4.7）
            const updateCount = () => {
                const n = countPoints(q.answer);
                const max = Number(q.max_chars) || 0;
                count.textContent = `${n} / ${max}文字`;
                count.classList.toggle('text-red-600', n > max);
                count.classList.toggle('text-slate-500', n <= max);
                countError.hidden = n <= max;
                countError.textContent = `${max}文字以内で入力してください（現在 ${n} 文字）`;
            };
            answerInput.addEventListener('input', () => {
                q.answer = answerInput.value;
                updateCount();
                refreshSaveAvailability();
                markDirty();
            });
            maxSelect.addEventListener('change', () => {
                q.max_chars = Number(maxSelect.value);
                updateCount();
                refreshSaveAvailability();
                markDirty();
            });
            updateCount();
            answerField.append(answerLabel, answerInput, count, countError);

            // AI の初案（最大文字数の判定対象にしない。v0.4 4.3）
            // 形は回答欄にそろえる（見出し・枠の形・文字数の位置）。色は青のままにして、入力欄と見分ける
            // 高さは回答欄に合わせ、長い初案は回答欄と同じく枠の中でスクロールする。右下をつまんで高さを変えられる
            const draftBox = el('div', 'flex flex-col');
            draftBox.append(el('p', 'block text-sm font-bold text-navy', 'AIの初案（PDFには出力されません）'));
            const draftBodyClass =
                'mt-2 block h-[9.875rem] w-full resize-y overflow-y-auto whitespace-pre-wrap break-words rounded-lg border border-blue-100 bg-brand-bg px-3.5 py-2.5 text-sm leading-relaxed';
            // 文字数は参考の表示。最大文字数を超えていても赤字にしない（v0.4 4.3）。初案が無いときは 0 を出す
            const draftCount = el('p', 'mt-2 text-xs text-slate-500');
            const updateDraftCount = () => {
                draftCount.textContent = `${countPoints(q.ai_draft)} / ${Number(q.max_chars) || 0}文字`;
            };
            maxSelect.addEventListener('change', updateDraftCount);
            updateDraftCount();
            if (q.ai_draft) {
                draftBox.append(el('div', `${draftBodyClass} text-slate-700`, q.ai_draft), draftCount);
                const actions = el('div', 'mt-3 flex gap-2');
                const btnAdopt = el('button', 'rounded-lg bg-navy px-3 py-1.5 text-xs font-bold text-white', '採用');
                btnAdopt.type = 'button';
                btnAdopt.addEventListener('click', () => {
                    if (q.answer && !confirm('今の回答を、AIの初案で置き換えますか')) {
                        return;
                    }
                    q.answer = q.ai_draft;
                    markDirty();
                    renderQuestions();
                });
                const btnDiscard = el('button', 'rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-600', '破棄');
                btnDiscard.type = 'button';
                btnDiscard.addEventListener('click', () => {
                    q.ai_draft = null;
                    markDirty();
                    renderQuestions();
                });
                actions.append(btnAdopt, btnDiscard);
                draftBox.append(actions);
            } else {
                // 資格は AI生成の対象外で、マイページの資格が写される（v0.4 4.4）。
                // 最初の設問には入れないが、前に作った ES に資格の設問が残っているときのために表示を残す
                draftBox.append(
                    q.type === 'qualification'
                        ? el('p', `${draftBodyClass} text-slate-500 underline decoration-dotted underline-offset-4`, DRAFT_EMPTY_QUALIFICATION)
                        : el('p', `${draftBodyClass} text-slate-500`, DRAFT_EMPTY),
                );
                draftBox.append(draftCount);
            }
            cols.append(answerField, draftBox);
            card.append(cols);

            list.append(card);
        });
        refreshSaveAvailability();
    }

    // つまみを押したまま上下に動かすと、前後の設問と入れ替わる。離したときの並びを保つ。
    // つかんだ設問は DOM から外さず、前後の設問の方を動かす（外すとポインターのキャプチャーが切れるため）
    function startDrag(e, card, handle) {
        if (e.button !== 0 || state.questions.length < 2) return;
        e.preventDefault();
        handle.setPointerCapture(e.pointerId);
        const bar = document.getElementById('es-actions');
        let pointerY = e.clientY;
        let dragging = true;
        card.classList.add('relative', 'z-10', 'shadow-lg', 'ring-2', 'ring-brand');
        document.body.classList.add('select-none');

        const reorder = () => {
            for (;;) {
                const prev = card.previousElementSibling;
                if (prev) {
                    const r = prev.getBoundingClientRect();
                    if (pointerY < r.top + r.height / 2) {
                        card.after(prev);
                        continue;
                    }
                }
                const next = card.nextElementSibling;
                if (next) {
                    const r = next.getBoundingClientRect();
                    if (pointerY > r.top + r.height / 2) {
                        card.before(next);
                        continue;
                    }
                }
                break;
            }
        };

        // 画面の上端（ヘッダーの下に固定したボタンの帯の下）・下端に近づいたら、自動でスクロールする
        const tick = () => {
            if (!dragging) return;
            const topEdge = (bar?.getBoundingClientRect().bottom ?? 64) + 16;
            if (pointerY < topEdge) window.scrollBy(0, -12);
            else if (pointerY > window.innerHeight - 60) window.scrollBy(0, 12);
            reorder();
            requestAnimationFrame(tick);
        };

        const onMove = (ev) => {
            pointerY = ev.clientY;
        };
        const onEnd = () => {
            dragging = false;
            handle.removeEventListener('pointermove', onMove);
            handle.removeEventListener('pointerup', onEnd);
            handle.removeEventListener('pointercancel', onEnd);
            document.body.classList.remove('select-none');
            const order = [...list.children].map((c) => Number(c.dataset.index));
            if (order.some((v, i) => v !== i)) {
                state.questions = order.map((i) => state.questions[i]);
                markDirty();
            }
            renderQuestions();
        };
        handle.addEventListener('pointermove', onMove);
        handle.addEventListener('pointerup', onEnd);
        handle.addEventListener('pointercancel', onEnd);
        requestAnimationFrame(tick);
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
        lockCompany(state.companyName, data?.industry);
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

    // 状態は API-11 で確かめる（3秒ごと）。5分を過ぎても終わらなければ失敗として扱う（v0.4 4.6）
    async function pollJob(jobId) {
        const deadline = Date.now() + 5 * 60 * 1000;
        for (;;) {
            const job = await api(`/api/v1/jobs/${jobId}`);
            if (job?.status === 'succeeded' || job?.status === 'failed') return job.status;
            if (Date.now() > deadline) return 'failed';
            await new Promise((r) => setTimeout(r, 3000));
        }
    }

    // 生成中は設問のところをうっすらぼかして触れないようにする（2026-12-11 の指示）
    const BLUR_CLS = ['pointer-events-none', 'select-none', 'opacity-60', 'blur-xs'];
    function blurQuestions(on) {
        BLUR_CLS.forEach((cls) => list.classList.toggle(cls, on));
        list.inert = on;
    }
    function blurAddButton(on) {
        if (!btnAdd) return;
        BLUR_CLS.forEach((cls) => btnAdd.classList.toggle(cls, on));
    }

    // プログレスバーの段階表示。API-11 は状態だけを返すため、経過時間で段階を進める。
    // 100% にはせず、完了が返ってから setGenerating(false) で表示を閉じる
    let progressTimer = null;
    function paintProgress(pct, text) {
        progressBar.style.width = `${pct}%`;
        progressPct.textContent = `${pct}%`;
        if (text) progressText.textContent = text;
    }
    function startProgressStages() {
        paintProgress(15, 'AI生成を受け付けました');
        const startedAt = Date.now();
        progressTimer = setInterval(() => {
            const sec = (Date.now() - startedAt) / 1000;
            if (sec >= 15) paintProgress(80, '初案の仕上げをしています');
            else if (sec >= 4) paintProgress(45, 'ESの初案を作成しています');
        }, 1000);
    }
    function stopProgressStages() {
        if (progressTimer) {
            clearInterval(progressTimer);
            progressTimer = null;
        }
    }

    function setGenerating(on, text) {
        state.generating = on;
        if (on) state.proceeded = false;
        btnGenerate.disabled = on;
        // 新しい ES は生成の受付で保存されるため、生成中は企業を選び直せないようにする
        if (isNew) companyInput.disabled = on;
        progress.hidden = !on;
        if (on) {
            startProgressStages();
            blurQuestions(true);
            blurAddButton(true);
            if (btnAdd) btnAdd.disabled = true;
        } else {
            stopProgressStages();
            blurQuestions(false);
            blurAddButton(false);
            refreshSaveAvailability();
        }
        if (text) progressText.textContent = text;
    }

    document.getElementById('btn-progress-dismiss')?.addEventListener('click', () => {
        // 待ち表示を閉じ、設問のぼかしを外す。生成とポーリングは裏で続く（v0.4 4.5・2026-12-11 の指示）
        state.proceeded = true;
        progress.hidden = true;
        blurQuestions(false);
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
                if (data?.generation_job_id && !state.proceeded) {
                    const status = await pollJob(data.generation_job_id);
                    if (status !== 'succeeded') {
                        setGenerating(false);
                        showMessage('生成に失敗しました。再実行してください');
                        return;
                    }
                }
                // 「待たずに進める」を押したときは、生成の完了を待たずに編集画面へ移る。
                // 生成はサーバー側で続き、初案は次に開いたときに表示される
                location.href = `/entry-sheets/${data.entry_sheet_id}`;
                return;
            }
            // 保存済みの ES は、先に保存してから生成を呼ぶ（決定7・v0.4 4.5 手順3）
            await saveInternal();
            setGenerating(true, 'AI生成を受け付けました');
            const data = await api(`/api/v1/entry-sheets/${id}/generate`, {
                method: 'POST',
            });
            if (data?.generation_job_id) {
                const status = await pollJob(data.generation_job_id);
                setGenerating(false);
                if (status !== 'succeeded') {
                    showMessage('生成に失敗しました。再実行してください');
                    return;
                }
                if (state.proceeded && state.dirty) {
                    // 裏で進めている間に編集が入ったときは、編集を消さないよう読み直さない
                    showMessage(
                        'AI生成が完了しました。編集中の内容があるため、画面は切り替えていません。再読み込みすると初案が表示されます',
                    );
                    return;
                }
            } else {
                setGenerating(false);
            }
            await load();
        } catch (err) {
            setGenerating(false);
            // 上限（429）などは API の文言をそのまま出す（v0.4 4.7）
            showMessage(err.message || '生成できませんでした');
        }
    });

    btnSave?.addEventListener('click', async () => {
        if (isNew) return;
        message.hidden = true;
        if (!validateInputs()) return;
        setSaving(btnSave, true);
        try {
            await saveInternal();
            // 保存は遷移なしで、その場で完了を表示する（2026-12-10 の決定。
            // v0.4 4.1 の「保存して No.5 企業一覧へ移る」は、この決定で変更）。
            // 完了は、画面の下のトーストで知らせる（2026年12月15日 決定）
            showToast('ESを保存しました');
        } catch (err) {
            showMessage(err.message || '保存できませんでした');
        } finally {
            setSaving(btnSave, false);
            // setSaving は押せる状態に戻すので、最大文字数を超えた回答があるときは押せない状態に戻す
            refreshSaveAvailability();
        }
    });

    // 出力の失敗の表示（詳細設計書 v9 第3章「共通 応募書類出力」、v0.4 4.7）。
    // サーバーエラーと通信の失敗は決まった文言、それ以外（404 など）はサーバーが返した detail を出す。
    // サーバーや通信から来た文言は、HTML として解釈させない（textContent で出す）。
    // 501（未実装。API-27 ができるまで返る）は一時的な障害ではないため、サーバーの文言を出す
    function showOutputError(err) {
        const serverSide =
            err?.network || !err?.status || (err.status >= 500 && err.status !== 501);
        message.textContent = serverSide
            ? 'しばらくしてから再度お試しください'
            : err.message || '出力できませんでした';
        message.hidden = false;
    }

    // 出力の途中（PDF の前の保存を含む）は、押したボタンを押せなくする。
    // 終わったら、成功でも失敗でも元に戻す。もともと押せないボタンでは何もしない
    async function whileBusy(button, task) {
        if (button.disabled) return;
        button.disabled = true;
        try {
            await task();
        } finally {
            button.disabled = false;
        }
    }

    btnPdf?.addEventListener('click', () => {
        if (isNew) return;
        message.hidden = true;
        whileBusy(btnPdf, async () => {
            try {
                if (state.dirty) {
                    // 保存していない変更があるときは、保存してから出力する（v0.4 5.1）
                    if (!confirm('保存してから出力します')) return;
                    if (!validateInputs()) return;
                    await saveInternal();
                }
                const { blob, filename } = await apiFile(`/api/v1/entry-sheets/${id}/pdf`);
                // ファイル名はサーバーが返した名前を使う。無いときだけ、画面で同じ決まりの名前を作る
                download(
                    blob,
                    filename ??
                        safeFilename(`${state.companyName}_${titleInput.value.trim()}.pdf`),
                );
            } catch (err) {
                showOutputError(err);
            }
        });
    });

    const btnExcel = document.getElementById('btn-excel');
    btnExcel?.addEventListener('click', () => {
        message.hidden = true;
        whileBusy(btnExcel, async () => {
            // マイページは押すたびに取り直す（別のタブで入力して戻ったときに、古い内容で止めないため）
            let profile;
            try {
                profile = await api('/api/v1/profile');
            } catch (err) {
                showOutputError(err);
                return;
            }
            const missing = missingForExcel(profile);
            if (missing.length > 0) {
                showMessage(
                    `マイページの${missing[0]}を入力してから、出力してください <a href="/mypage" class="font-bold underline">マイページを開く</a>`,
                );
                return;
            }
            try {
                const { blob, filename } = await apiFile('/api/v1/resume/excel');
                download(blob, filename ?? '履歴書.xlsx');
            } catch (err) {
                showOutputError(err);
            }
        });
    });

    // 保存していない変更があるまま離れるときは確かめる（v0.4 4.7・第7章 #4）
    window.addEventListener('beforeunload', (e) => {
        if (state.dirty) e.preventDefault();
    });
    titleInput?.addEventListener('input', markDirty);

    if (isNew) {
        // 新規は保存・PDF を押せない（v0.4 4.6）。企業が決まるまで AI生成も押せない
        if (btnSave) btnSave.disabled = true;
        if (btnPdf) btnPdf.disabled = true;
        if (btnGenerate) btnGenerate.disabled = true;
        // No.6 の「登録してESを作成」で、企業研究の上限のため研究を始めなかったときの案内（v0.4 3.4）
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
        // プロフィールと企業の一覧は並行して取り、揃ってから一度に表示する。
        // 入口（共通ナビの「ES作成」・No.6 の「登録してESを作成」）にかかわらず、同じ画面を出す
        const companiesRequest = fetchInitial('/api/v1/companies').catch(() => null);
        const [profile, companiesData] = await Promise.all([fetchProfile(), companiesRequest]);
        state.questions = buildInitialQuestions(profile);
        renderQuestions();
        if (!Array.isArray(companiesData)) {
            companyId = null;
            showMessage('企業の一覧を取得できませんでした。再読み込みしてください');
            return;
        }
        if (companiesData.length === 0) {
            // 企業が0件のときは、欄の代わりに企業追加への案内を出す（v0.4 4.3）
            companyId = null;
            document.getElementById('es-company-field').hidden = true;
            document.getElementById('es-company-empty').hidden = false;
            return;
        }
        setupCompanyCombobox(companiesData);
        // No.6 の「登録してESを作成」から来たときは、その企業を選んだ状態で開く
        const preset = companiesData.find((c) => c.id === companyId);
        if (preset) {
            state.companyName = preset.company_name ?? '';
            showCompany(state.companyName, preset.industry);
            if (btnGenerate) btnGenerate.disabled = false;
        } else {
            companyId = null;
        }
        return;
    }

    await load();
}

// サーバーと同じ決まりで、ファイル名に使えない文字（/ \ : * ? " < > | と制御文字）を「_」に置き換える
function safeFilename(name) {
    return name.replace(/[/\\:*?"<>|\u0000-\u001f\u007f]/g, '_');
}

function download(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.hidden = true;
    // ページに足してからクリックし、URL は保存が始まった後に消す（すぐ消すと、保存が始まらないブラウザがある）
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
