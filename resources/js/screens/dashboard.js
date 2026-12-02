import { api } from "../lib/api.js";
import { SELECTION_STATUSES } from "../lib/constants.js";

// No.3 ホーム（ダッシュボード）（画面詳細設計書「認証・ホーム・設定」v0.3 7章）。
// データは API-14（/api/v1/dashboard）と API-35（/api/v1/me）で取る（決定13）。
// 表示専用で、この画面ではデータを編集しない。

const WEEKDAYS = ["日", "月", "火", "水", "木", "金", "土"];

// ISO 8601（+09:00 付き）を日本時間の表示部品に分ける
function jstParts(iso) {
    const parts = new Intl.DateTimeFormat("ja-JP", {
        timeZone: "Asia/Tokyo",
        month: "numeric",
        day: "numeric",
        hour: "2-digit",
        minute: "2-digit",
        hour12: false,
        weekday: "short",
    }).formatToParts(new Date(iso));
    const get = (type) => parts.find((p) => p.type === type)?.value ?? "";
    return {
        month: Number(get("month")),
        day: Number(get("day")),
        hour: get("hour"),
        minute: get("minute"),
        weekday: get("weekday"),
    };
}

// 'YYYY-MM-DD'（日本時間の暦日）の表示部品
function dateLabel(dateStr) {
    const [y, m, d] = dateStr.split("-").map(Number);
    return {
        month: m,
        day: d,
        weekday: WEEKDAYS[new Date(Date.UTC(y, m - 1, d)).getUTCDay()],
    };
}

function todayJst() {
    const parts = new Intl.DateTimeFormat("ja-JP", {
        timeZone: "Asia/Tokyo",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).formatToParts(new Date());
    const get = (type) => parts.find((p) => p.type === type)?.value ?? "";
    return `${get("year")}-${get("month")}-${get("day")}`;
}

function el(tag, text, attrs = {}) {
    const node = document.createElement(tag);
    if (text != null) node.textContent = text;
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
    return node;
}

export default async function init() {
    await loadDashboard();

    document
        .getElementById("dashboard-retry")
        ?.addEventListener("click", () => {
            location.reload();
        });
}

async function loadDashboard() {
    const root = document.getElementById("dashboard-content");
    root?.setAttribute("aria-busy", "true");

    let data;
    try {
        data = await api("/api/v1/dashboard");
    } catch {
        root?.setAttribute("aria-busy", "false");
        document.getElementById("load-error").hidden = false;
        return;
    }

    root?.setAttribute("aria-busy", "false");

    // LINE通知停止バナー：一般ユーザーかつ LINE 連携済みで、停止中のときだけ出す
    if (!data.is_demo && data.line_linked && data.line_digest_suspended) {
        document.getElementById("line-suspension-banner").hidden = false;
    }

    renderUpcoming(data.upcoming_events ?? []);
    renderDueSoon(data.due_soon ?? []);
    renderStatusCounts(data.selection_status_counts ?? {});
    renderOpenTasks(data.incomplete_tasks ?? []);
}

// 直近7日間の選考予定（開始日時順。先頭10件までの制限は API-14 側）
function renderUpcoming(events) {
    const section = document.getElementById("upcoming-events");
    if (events.length === 0) {
        section.append(
            el("p", "直近7日間の予定はありません", {
                class: "dashboard-empty",
            }),
        );
        return;
    }
    const list = el("ul", null, { class: "dashboard-list" });
    events.forEach((event) => {
        const p = jstParts(event.start_at);
        const item = el("li", null, { class: "dashboard-list-item" });
        const link = el("a", null, {
            href: `/calendar?date=${event.start_at.slice(0, 10)}`,
            class: "dashboard-list-link",
        });
        link.append(
            el("span", `${p.month}/${p.day}`, { class: "dashboard-date" }),
            el("span", `${p.hour}:${p.minute}`, { class: "dashboard-time" }),
            el("span", event.title, { class: "dashboard-list-title" }),
        );
        if (event.company_name)
            link.append(
                el("span", event.company_name, { class: "dashboard-company" }),
            );
        item.append(link);
        list.append(item);
    });
    section.append(list);
}

// 締切が近いもの（ES締切の予定とタスクを混ぜて期限の近い順。最大10件は API-14 側）
function renderDueSoon(items) {
    const section = document.getElementById("near-deadlines");
    if (items.length === 0) {
        section.append(
            el("p", "締切が近いものはありません", { class: "dashboard-empty" }),
        );
        return;
    }
    const list = el("ul", null, { class: "dashboard-list" });
    items.forEach((item) => {
        const d = dateLabel(item.due_at);
        const kind = item.kind === "event" ? "ES締切" : "タスク";
        const href =
            item.kind === "event" ? `/calendar?date=${item.due_at}` : "/tasks";
        const row = el("li", null, { class: "dashboard-list-item" });
        const link = el("a", null, {
            href,
            class: "dashboard-list-link dashboard-list-link-urgent",
        });
        link.append(
            el("span", `${d.month}/${d.day}`, { class: "dashboard-date" }),
            el("span", kind, { class: "dashboard-kind" }),
            el("span", item.title, { class: "dashboard-list-title" }),
        );
        if (item.company_name)
            link.append(
                el("span", item.company_name, { class: "dashboard-company" }),
            );
        row.append(link);
        list.append(row);
    });
    section.append(list);
}

// 選考状況（確定9種のタイルを固定順で表示。0件でもタイルを出す）
function renderStatusCounts(counts) {
    const section = document.getElementById("status-counts");
    section.querySelector(".status-grid-loading")?.remove();
    const grid = el("div", null, { class: "status-grid" });
    SELECTION_STATUSES.forEach((status) => {
        const count = counts[status] ?? 0;
        const link = el("a", null, {
            href: `/companies?status=${encodeURIComponent(status)}`,
            class: "status-tile",
        });
        link.append(
            el("span", status, { class: "status-name" }),
            el("strong", `${count}件`, { class: "status-count" }),
        );
        grid.append(link);
    });
    section.append(grid);
}

// 未完了タスク（期限切れを最上位に赤字。並びは API-14 側）
function renderOpenTasks(tasks) {
    const section = document.getElementById("open-tasks");
    if (tasks.length === 0) {
        section.append(
            el("p", "未完了のタスクはありません", { class: "dashboard-empty" }),
        );
        return;
    }
    const today = todayJst();
    const list = el("ul", null, { class: "dashboard-list" });
    tasks.forEach((task) => {
        const d = dateLabel(task.due_date);
        const overdue = task.due_date < today;
        const row = el("li", null, { class: "dashboard-list-item" });
        const link = el("a", null, {
            href: "/tasks",
            class: overdue
                ? "dashboard-list-link dashboard-list-link-urgent"
                : "dashboard-list-link",
        });
        link.append(
            el("span", overdue ? "期限切れ" : `${d.month}/${d.day}`, {
                class: overdue
                    ? "dashboard-kind dashboard-kind-overdue"
                    : "dashboard-date",
            }),
            el("span", task.title, { class: "dashboard-list-title" }),
        );
        if (task.company_name)
            link.append(
                el("span", task.company_name, { class: "dashboard-company" }),
            );
        row.append(link);
        list.append(row);
    });
    section.append(list);
}
