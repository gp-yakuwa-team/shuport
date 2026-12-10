// 文章を箇条書きの項目に分ける純粋関数（企業詳細モーダルの企業研究の表示用）。
// 改行で区切り、行頭の「・」を取り除く。行頭が「・」の行は、途中の「・」でも分ける
// （「・A・B」のように詰めて書かれた分も1件ずつにする）。
// 文中の「・」（並列の中黒。例：「設計・製造」）は行頭パターンに当たらないため割らない。
export function bulletItems(text) {
    if (!text) return [];
    const items = [];
    for (const rawLine of String(text).split(/\r\n|\r|\n/)) {
        const line = rawLine.trim();
        if (line === '') continue;
        if (line.startsWith('・')) {
            for (const part of line.split('・')) {
                const item = part.trim();
                if (item !== '') items.push(item);
            }
        } else {
            items.push(line);
        }
    }
    return items;
}

// 文章を空行で区切った塊に分ける純粋関数（想定面接質問・最新トピックスの組ごとの表示用）。
export function textBlocks(text) {
    if (!text) return [];
    return String(text)
        .split(/\r?\n[ \t]*\r?\n/)
        .map((block) => block.trim())
        .filter((block) => block !== '');
}
