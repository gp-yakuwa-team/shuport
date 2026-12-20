<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * タスク一覧画面（No.9）の表示の確認。
 * 一覧の取得（API-32）・期限の区分・完了の切り替え（API-34）は画面の処理（JS）で行うため、
 * ここでは Blade が出力する項目だけを確かめる。
 */
class TaskListPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_heading_filters_and_add_button(): void
    {
        $response = $this->get('/tasks');

        $response->assertOk();
        $response->assertSee('<title>タスク一覧 - ShuPort</title>', false);
        $response->assertSee('text-navy">タスク一覧</h1>', false);
        // 表示フィルタは3種で、初期表示は「すべて」（詳細設計書 第4章 No.9）
        $response->assertSeeInOrder([
            'data-filter="all" aria-pressed="true">すべて<',
            'data-filter="open" aria-pressed="false">未完了<',
            'data-filter="done" aria-pressed="false">完了済み<',
        ], false);
        // 画面の上のボタンは「追加」（2026-12-15 の指示）。本文の見出しは置かない（2026-12-18 の指示）。
        // 表示フィルタ・「絞り込み・並び替え」・「追加」は1行の操作バーにまとめ、ヘッダー（高さ 64px）の下に固定する（2026-12-18 の指示）
        $this->assertMatchesRegularExpression('/<div id="task-toolbar" class="sticky top-16 z-10 /', $response->getContent());
        $response->assertSeeInOrder([
            'id="task-toolbar"',
            'data-filter="all"',
            'id="task-filter-button"',
            'data-add-task',
            'id="task-loading"',
        ], false);
        $this->assertMatchesRegularExpression('/<button type="button" data-add-task[^>]*>\s*<svg.*?<\/svg>\s*追加\s*<\/button>/s', $response->getContent());
        // 絞り込みのパネルは画面に収まる高さにし、収まらないときはパネルの中でスクロールする
        $this->assertMatchesRegularExpression('/<div id="task-filter-panel"[^>]* max-h-\[calc\(100dvh-8\.75rem\)\][^>]* overflow-y-auto /', $response->getContent());
    }

    public function test_filter_panel_is_closed_at_first(): void
    {
        $response = $this->get('/tasks');

        $response->assertOk();
        $this->assertMatchesRegularExpression('/<div id="task-filter-panel"[^>]* hidden>/', $response->getContent());
        // 並び順の初期値は「期限が近い順」（API-32 の並び順と同じ）。絞り込みは何も選ばれていない
        $response->assertSeeInOrder([
            'id="task-filter-button"', 'aria-expanded="false"', '絞り込み・並び替え',
            'id="task-filter-close"', '>並び替え</span>', 'data-filter-summary="sort"', '>期限が近い順</span>',
            'data-sort="near" aria-pressed="true"', '期限が近い順</button>',
            'data-sort="far" aria-pressed="false"', '期限が遠い順</button>',
            'data-sort="company" aria-pressed="false"', '企業ごと</button>',
            '>期限</span>', 'data-filter-summary="due"', '>すべて</span>',
            'data-due="overdue" aria-pressed="false"', '期限切れ</button>',
            'data-due="soon" aria-pressed="false"', '3日以内</button>',
            'data-due="later" aria-pressed="false"', 'それ以降</button>',
            '>企業</span>', 'data-filter-summary="company"', '>すべて</span>', 'placeholder="企業名の一部を入力"',
            'リセット</button>',
        ], false);
        // 項目は3つともたたんでおく
        $this->assertSame(3, substr_count($response->getContent(), '<details '));
        $this->assertDoesNotMatchRegularExpression('/<details [^>]*\bopen\b/', $response->getContent());
    }

    public function test_empty_state_and_toast_are_hidden_at_first(): void
    {
        $response = $this->get('/tasks');

        $response->assertOk();
        // 0件の案内と、取得に失敗したときの文言は、API の応答を受けてから出す
        $this->assertMatchesRegularExpression('/<div id="task-empty"[^>]* hidden>/', $response->getContent());
        $this->assertMatchesRegularExpression('/<p id="task-message"[^>]* hidden>/', $response->getContent());
        $this->assertMatchesRegularExpression('/<div id="task-toast"[^>]* hidden>/', $response->getContent());
        $response->assertSeeInOrder([
            'タスクはまだありません',
            'やることを登録して、期限を管理しましょう',
            'タスクを追加',
            '元に戻す',
        ]);
        // タスクを単独で消す操作は置かない（決定14）
        $response->assertDontSee('削除');
    }

    public function test_task_form_modal_has_the_form_items(): void
    {
        $response = $this->get('/tasks');

        $response->assertOk();
        // M3 タスク登録モーダル（詳細設計書 第4章 M3）。タイトルと期限は必須、企業は任意
        $response->assertSeeInOrder([
            'id="task-form-heading"', 'タスクを追加</h2>', 'data-close title="閉じる"',
            '<form id="task-form"', 'novalidate',
            'タイトル<span', '必須</span>', 'id="task-title" name="title" type="text" maxlength="50"',
            'data-title-chip="ES提出"', 'data-title-chip="Webテスト受検"', 'data-title-chip="面接準備"',
            '期限<span', '必須</span>', 'id="task-due-date" name="due_date" type="date"',
            '企業<span', '任意</span>', 'id="task-company" type="text" role="combobox"', 'placeholder="企業名の一部を入力して選ぶ"',
            '保存</button>',
        ], false);
        // 共通レイアウトのログアウトの確認（2026-12-18 の指示）の「キャンセル」は、この画面のものではないので除いて確かめる
        $this->assertStringNotContainsString('キャンセル', (string) preg_replace('#<dialog id="logout-dialog".*?</dialog>#s', '', (string) $response->getContent()));
        // エラーと期限の注意は、入力を受けてから項目の直下に出す
        foreach (['task-title-error', 'task-due-date-error', 'task-due-past', 'task-company-error'] as $id) {
            $this->assertMatchesRegularExpression('/<p id="'.$id.'"[^>]* hidden>/', $response->getContent());
        }
    }
}
