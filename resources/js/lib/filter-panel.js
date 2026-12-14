// 「絞り込み・並び替え」のパネルの開け閉めと見た目（2026-12-10・2026-12-11 の指示。文書の改訂待ち）。
// No.5 企業一覧（companies-filter.js）と No.9 タスク一覧（tasks-filter.js）で使う。条件の中身は各画面が持つ。
// 場所を取らないように、項目ごとに1行にたたみ（details）、たたんだ行の右に選んでいる内容を出す。
// prefix は id の頭（company／task）
export function setupFilterPanel(prefix) {
    const byId = (id) => document.getElementById(`${prefix}-filter${id}`);
    const root = byId('');
    const button = byId('-button');
    const panel = byId('-panel');
    const badge = byId('-badge');
    const sections = [...panel.querySelectorAll('details')];

    function toggle(open) {
        panel.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        if (!open) return;
        // 開くたびに、すべての項目をたたんだ状態から始める
        sections.forEach((section) => {
            section.open = false;
        });
        panel.scrollIntoView({ block: 'nearest' });
    }

    // 縦の狭い画面で、開いた項目の下が隠れるときは、見える位置まで動かす
    sections.forEach((section) =>
        section.addEventListener('toggle', () => {
            if (section.open) panel.scrollIntoView({ block: 'nearest' });
        }),
    );

    button.addEventListener('click', () => toggle(panel.hidden));
    byId('-close').addEventListener('click', () => {
        toggle(false);
        button.focus();
    });
    root.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape' || e.isComposing || panel.hidden) return;
        toggle(false);
        button.focus();
    });
    // パネルの外を押すと閉じる（画面のスクロールバーを押したときは閉じない）
    document.addEventListener('pointerdown', (e) => {
        if (!panel.hidden && !root.contains(e.target) && e.target !== document.documentElement) toggle(false);
    });

    return {
        panel,
        // たたんだ行の右に出す内容。chosen は選んでいる名前の配列で、空なら「すべて」と出す
        showSummary(key, chosen, active = chosen.length > 0) {
            const summary = panel.querySelector(`[data-filter-summary="${key}"]`);
            summary.textContent = chosen.join('、') || 'すべて';
            summary.title = summary.textContent;
            summary.toggleAttribute('data-active', active);
        },
        // 効いている条件の数。パネルを閉じていても、条件が効いていることが分かるようにする
        showCount(count) {
            badge.textContent = String(count);
            badge.hidden = count === 0;
            button.toggleAttribute('data-active', count > 0);
        },
    };
}
