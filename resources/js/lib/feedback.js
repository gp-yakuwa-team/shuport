import { QUEUED_TOAST_KEY } from './constants.js';

// 保存などが終わったことを知らせる共通の部品（2026年12月15日 決定）。
// ・成功は、画面の下のトーストで知らせる（ui-ux-rules 2-3）。
//   失敗はトーストにせず、各画面の中に残す（ui-ux-rules 2-3「重要なエラーは画面内に残す」）
// ・モーダルが閉じる保存（タスク・予定）は、保存した項目をしばらく強調する
// ・画面を移る保存（企業追加）は、移った先の画面でトーストを出す
// ・保存中は、ボタンを「保存中…」にして押せなくする
// 秒数は（仮）。決まったら TOAST_MS・HIGHLIGHT_MS と、app.css の just-saved の長さを直す

const TOAST_MS = 3000; // （仮）
const HIGHLIGHT_MS = 2000; // （仮）。app.css の just-saved の長さと同じにする

let toastTimer = null;
let toastWatched = false;

// 「保存中…」にしている間、ボタンの元の中身（文字・アイコン）を覚えておく
const buttonContents = new WeakMap();

function hideToastLater(box) {
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        box.hidden = true;
    }, TOAST_MS);
}

// 画面の下にトーストを出す。出ているときは文言を入れ替えて、消えるまでの時間を数え直す。
// マウスを乗せている間は消さない（タスク一覧の通知と同じ）。
// 置き場所（layouts/app.blade.php の #app-toast）が無い画面では何もしない
export function showToast(text) {
    const box = document.getElementById('app-toast');
    if (!box) return;
    if (!toastWatched) {
        box.addEventListener('mouseenter', () => clearTimeout(toastTimer));
        box.addEventListener('mouseleave', () => hideToastLater(box));
        toastWatched = true;
    }
    box.textContent = text;
    box.hidden = false;
    hideToastLater(box);
}

// 次の画面で出すトーストを預ける。画面を移る直前に呼ぶ（企業追加の後など）
export function queueToast(text) {
    try {
        sessionStorage.setItem(QUEUED_TOAST_KEY, text);
    } catch {
        // 保存できない環境では、知らせを出さずに移る
    }
}

// 預けてあるトーストを出す。app.js が、ログイン後の画面を開いたときに呼ぶ
export function showQueuedToast() {
    let text = null;
    try {
        text = sessionStorage.getItem(QUEUED_TOAST_KEY);
        sessionStorage.removeItem(QUEUED_TOAST_KEY);
    } catch {
        return;
    }
    if (text) showToast(text);
}

// 保存した項目を、見える位置までスクロールして、しばらく強調する。
// 渡すのは要素1つか、要素の一覧（同じ予定のチップと一覧の行など。スクロールは最初の1つに合わせる）。
// 要素が無いとき（表示の範囲外・閉じたフォルダの中・絞り込みの外）は何もしない
export function highlight(targets) {
    const nodes = targets instanceof Element ? [targets] : [...(targets ?? [])];
    if (nodes.length === 0) return;
    const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    nodes[0].scrollIntoView({ block: 'nearest', behavior: reduce ? 'auto' : 'smooth' });
    nodes.forEach((node) => {
        node.classList.add('is-just-saved');
        setTimeout(() => node.classList.remove('is-just-saved'), HIGHLIGHT_MS);
    });
}

// 保存中は、ボタンを「保存中…」にして押せなくする。
// 終わったら（成功でも失敗でも）false で呼び、元の中身に戻して押せるようにする
export function setSaving(button, saving) {
    if (!button) return;
    if (saving) {
        if (!buttonContents.has(button)) buttonContents.set(button, [...button.childNodes]);
        button.textContent = '保存中…';
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        return;
    }
    const contents = buttonContents.get(button);
    if (contents) {
        button.replaceChildren(...contents);
        buttonContents.delete(button);
    }
    button.disabled = false;
    button.removeAttribute('aria-busy');
}
