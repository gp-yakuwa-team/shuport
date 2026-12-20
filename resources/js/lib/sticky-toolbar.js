// 画面の上部（ヘッダーの下）に固定する操作バー（2026-12-18 の指示。企業一覧・タスク一覧・カレンダー・ES作成・マイページ）。
// 固定されている間だけ data-stuck を付ける（背景を白くして影を付ける見た目は、Blade の data-stuck: のクラス）。
// 見張る範囲の上端を、固定される位置（top）より 1px 下にする。固定されると操作バーの上の 1px が範囲の外に出て、
// 全体が見えている状態（intersectionRatio が 1）でなくなるので、それで見分ける。
// 固定される位置（ヘッダーの高さ 64px）は、操作バーの top から読む（JS に数字を書かない）
export function setupStickyToolbar(toolbar) {
    if (!toolbar) return;
    const top = parseFloat(getComputedStyle(toolbar).top) || 0;
    new IntersectionObserver(
        ([entry]) => {
            const stuck = entry.intersectionRatio < 1 && entry.boundingClientRect.top <= top + 1;
            toolbar.toggleAttribute('data-stuck', stuck);
        },
        { rootMargin: `-${top + 1}px 0px 0px 0px`, threshold: 1 },
    ).observe(toolbar);

    // スクロールして見せる要素（保存した行の強調・フォーカスした入力欄など）が、操作バーの下に隠れないようにする。
    // 画面のスクロールの上の余白を、ヘッダーと操作バーの高さに合わせる（幅が変わってバーが2行になったときも追う）
    new ResizeObserver(() => {
        document.documentElement.style.scrollPaddingTop = `${top + toolbar.offsetHeight}px`;
    }).observe(toolbar);
}
