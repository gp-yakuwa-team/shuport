// タスクの期限（YYYY-MM-DD。時刻なし）の表示。No.9 タスク一覧と M3 タスク登録モーダルで使う。

const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];
const DAY_MS = 86400000;

// 日付だけの値は、時差の影響を受けないように UTC の0時として計算する
function toUtc(dateStr) {
    const [y, m, d] = dateStr.split('-').map(Number);
    return Date.UTC(y, m - 1, d);
}

export function todayJst() {
    const parts = new Intl.DateTimeFormat('ja-JP', {
        timeZone: 'Asia/Tokyo',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const get = (type) => parts.find((p) => p.type === type)?.value ?? '';
    return `${get('year')}-${get('month')}-${get('day')}`;
}

// 「2月1日(月)」の形
export function dateLabel(dateStr) {
    const date = new Date(toUtc(dateStr));
    return `${date.getUTCMonth() + 1}月${date.getUTCDate()}日(${WEEKDAYS[date.getUTCDay()]})`;
}

// 月・日・曜日に分けた形（「2/1（月）」のように、画面側で組み立てるときに使う）。日付だけの値（YYYY-MM-DD）を渡す
export function dateParts(dateStr) {
    const date = new Date(toUtc(dateStr.slice(0, 10)));
    return { month: date.getUTCMonth() + 1, day: date.getUTCDate(), weekday: WEEKDAYS[date.getUTCDay()] };
}

// 期限までの日数（今日が 0、過ぎていればマイナス）
export const daysLeft = (dateStr, today = todayJst()) => Math.round((toUtc(dateStr) - toUtc(today)) / DAY_MS);

// 期限の区分（overdue = 期限切れ、soon = 3日以内、later = それ以降）。期限当日は期限切れにしない
export function dueGroup(left) {
    if (left < 0) return 'overdue';
    return left <= 3 ? 'soon' : 'later';
}

// 残りの日数の文言と色。期限当日は期限切れにしない。3日以内は警告の色にする
export function remaining(left) {
    if (left < 0) return { text: `${-left}日超過`, tone: 'bg-red-100 font-bold text-red-700' };
    if (left > 3) return { text: `あと${left}日`, tone: 'text-slate-700' };
    return { text: left === 0 ? '今日まで' : `あと${left}日`, tone: 'bg-amber-100 font-bold text-amber-800' };
}
