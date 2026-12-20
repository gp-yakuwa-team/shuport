<?php

namespace Tests\Feature;

use App\Models\Company;
use Tests\TestCase;

/**
 * 企業一覧画面（No.5）と企業詳細モーダル（M1）の表示の確認。
 * 一覧の取得（API-18）と並べ替えは画面の処理（JS）で行うため、
 * ここでは Blade が出力する項目だけを確かめる。
 */
class CompanyListPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_heading_and_add_button(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        $response->assertSee('<title>企業一覧 - ShuPort</title>', false);
        $response->assertSee('text-navy">企業一覧</h1>', false);
        $response->assertDontSee('企業一覧・選考状況管理');
        $response->assertSee('href="'.route('companies.create').'"', false);
        $response->assertSee('＋ 追加</a>', false);
        $response->assertDontSee('新規企業追加');
    }

    public function test_sortable_column_headers(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 企業名・選考ステータス・ES締切の見出しを押して並べ替える。業界では並べ替えない
        $response->assertSeeInOrder([
            'data-sort="name"',
            '>業界</th>',
            'data-sort="status"',
            'data-sort="deadline"',
        ], false);
        $response->assertDontSee('data-sort="industry"', false);
        $this->assertSame(3, substr_count($response->getContent(), 'aria-sort="none"'));
    }

    public function test_industry_and_deadline_columns_are_hidden_on_mobile(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // スマホ幅（640px以下）では企業名・選考ステータス・削除の3列にし、業界とES締切の列は出さない（2026-12-21 の決定）
        $response->assertSee('<th class="w-[22%] px-3 font-bold narrow:hidden">業界</th>', false);
        $response->assertSee('<th class="w-[22%] p-0 font-bold narrow:hidden" aria-sort="none">', false);
        // 選考ステータスの列は、スマホ幅では広げてプルダウンの値を読めるようにする
        $response->assertSee('<th class="w-[22%] p-0 font-bold narrow:w-[46%]" aria-sort="none">', false);
    }

    public function test_filter_panel_is_closed_at_first(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        $response->assertSeeInOrder(['id="company-search"', 'id="company-filter-button"', 'aria-expanded="false"'], false);
        $this->assertMatchesRegularExpression('/<div id="company-filter-panel"[^>]* hidden>/', $response->getContent());
        // 並び順の初期値は「更新が新しい順」（API-18 の並び順と同じ）。絞り込みは何も選ばれていない
        $response->assertSeeInOrder([
            '>並び替え</span>', 'data-filter-summary="sort"', '>更新が新しい順</span>',
            'data-filter-sort="" data-asc="更新が新しい順" aria-pressed="true"',
            'data-filter-sort="deadline"', 'data-filter-sort="name"', 'data-filter-sort="status"',
            '>選考ステータス</span>', 'data-filter-summary="status"', '>すべて</span>',
            '>業界</span>', 'data-filter-summary="industry"', '>すべて</span>',
            'id="company-filter-industries"',
            'リセット</button>',
        ], false);
        // 項目は3つともたたんでおく
        $this->assertSame(3, substr_count($response->getContent(), '<details '));
        $this->assertDoesNotMatchRegularExpression('/<details [^>]*\bopen\b/', $response->getContent());
        // 業界の選択肢は、登録した企業がある業界だけを画面の処理で出す。ES締切では絞り込まない
        $this->assertMatchesRegularExpression('/<details id="company-filter-industry-group"[^>]* hidden>/', $response->getContent());
        $response->assertDontSee('data-filter-deadline', false);
        // 選考ステータスは確定9種（DB定義書 v8 の companies）
        $response->assertSeeInOrder(array_map(
            fn (string $status) => 'data-filter-status="'.$status.'" aria-pressed="false"',
            Company::SELECTION_STATUSES,
        ), false);
    }

    public function test_toolbar_sticks_below_header(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 検索・絞り込み・並び替え・「＋ 追加」は1行の操作バーにまとめ、ヘッダー（高さ 64px）の下に固定する（2026-12-18 の指示）。
        // 重なり順は、共通ナビ（z-20）の画面名のタブより後ろ
        $this->assertMatchesRegularExpression('/<div id="company-toolbar" class="sticky top-16 z-10 /', $response->getContent());
        $response->assertSeeInOrder([
            'id="company-toolbar"',
            '<label for="company-search" class="sr-only">企業名で検索</label>',
            'placeholder="企業名で検索"',
            'id="company-filter-button"',
            '＋ 追加</a>',
            '<table id="company-table"',
        ], false);
        // 「＋ 追加」は操作バーの1つだけ
        $this->assertSame(1, substr_count($response->getContent(), '＋ 追加</a>'));
        // 説明文は置かない（2026-12-18 の指示）
        $response->assertDontSee('企業ごとのESを管理します。', false);
        // 絞り込みのパネルは画面に収まる高さにし、収まらないときはパネルの中でスクロールする
        $this->assertMatchesRegularExpression('/<div id="company-filter-panel"[^>]* max-h-\[calc\(100dvh-12\.5rem\)\][^>]* overflow-y-auto /', $response->getContent());
    }

    public function test_delete_column_and_toast_are_hidden_at_first(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 削除の列は、体験用アカウントでないと分かってから画面の処理で出す（決定14）
        $response->assertSee('<table id="company-table" class="group w-full table-fixed text-left">', false);
        $response->assertSee('<th class="hidden w-14 p-0 group-data-can-delete:table-cell"><span class="sr-only">削除</span></th>', false);
        $this->assertMatchesRegularExpression('/<p id="company-toast"[^>]* hidden>/', $response->getContent());
    }

    public function test_delete_dialog_is_closed_and_only_in_the_list(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 削除の確認はアプリのダイアログ（2026年12月15日 決定）。初めは閉じておき、画面の処理が開く
        preg_match('/<dialog id="company-delete-dialog"[^>]*>/', $response->getContent(), $dialog);
        $this->assertNotEmpty($dialog);
        $this->assertDoesNotMatchRegularExpression('/\sopen[\s>=]/', $dialog[0]);
        $response->assertSeeInOrder([
            'id="company-delete-name"', '」を削除しますか？',
            'ES（この企業で作ったESすべて）', '予定（ES締切を含む）', 'タスク', '採用サイトログイン情報', '選考ステータスの履歴',
            '>キャンセル</button>', '>削除</button>',
        ], false);
        // 企業詳細（M1）には削除のボタンを置かない（一覧の行のゴミ箱からだけ削除する）
        $response->assertDontSee('id="m1-btn-delete"', false);
        $response->assertDontSee('企業を削除');
    }

    public function test_company_detail_modal_has_four_tabs(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // タブの名前は短くし、番号を付けない（2026-12-08 の指示）
        $response->assertSeeInOrder([
            'data-tab="research"',
            '>企業研究</button>',
            'data-tab="login"',
            '>ログイン情報</button>',
            'data-tab="es"',
            '>ES</button>',
            'data-tab="job"',
            '>募集要項</button>',
        ], false);
        foreach (['①企業研究', '②ログイン情報', '②採用サイトログイン情報', '③ES', '④募集要項'] as $oldName) {
            $response->assertDontSee($oldName);
        }
    }

    public function test_company_detail_modal_header_and_history_panel(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 見出しの「ES編集」ボタンはなくし、閉じるは × のボタンにする。ES タブの「編集する」は残す
        $response->assertDontSee('>ES編集</button>', false);
        $response->assertDontSee('>閉じる</button>', false);
        $response->assertSee('data-close title="閉じる" aria-label="閉じる"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'id="m1-btn-edit-es"'));
        // タブの見出しは見出しの帯の中に置き、その下の左の欄に選考ステータスの履歴と、欄を閉じるボタンを出す
        $response->assertSeeInOrder([
            'id="m1-company-name"',
            'data-close',
            'id="m1-tab-bar"',
            'data-tab="research"',
            'data-tab="job"',
            'id="m1-history-panel"',
            'id="m1-btn-history-toggle"',
            'aria-controls="m1-history-body" aria-expanded="true"',
            'id="m1-histories"',
            'id="m1-tab-research"',
        ], false);
    }

    public function test_login_tab_masks_id_and_password(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // ID とパスワードは伏せ字を既定にし、それぞれ目のアイコンのボタンで切り替える（2026-12-08 の指示）
        $response->assertSee('<input id="m1-login-id" type="password"', false);
        $response->assertSee('<input id="m1-login-password" type="password"', false);
        $response->assertSee('id="m1-btn-reveal-id" type="button" title="IDを表示する" aria-label="IDを表示する" aria-pressed="false"', false);
        $response->assertSee('id="m1-btn-reveal" type="button" title="パスワードを表示する" aria-label="パスワードを表示する" aria-pressed="false"', false);
        $response->assertDontSee('>表示</button>', false);
        // 項目名は「URL」「ID」「パスワード」。どの欄にもコピーのアイコンのボタンを付け、URL には「サイトを開く」を付ける
        $response->assertSeeInOrder([
            'id="m1-login-demo-note"',
            '<label for="m1-login-url">URL</label>',
            'id="m1-login-url"',
            'id="m1-login-open"',
            'title="サイトを開く" aria-label="サイトを開く"',
            'id="m1-btn-copy-url"',
            'aria-label="URLをコピー"',
            '<label for="m1-login-id">ID</label>',
            'id="m1-login-id"',
            'id="m1-btn-reveal-id"',
            'id="m1-btn-copy-id"',
            'aria-label="IDをコピー"',
            '<label for="m1-login-password">パスワード</label>',
            'id="m1-login-password"',
            'id="m1-btn-reveal"',
            'id="m1-btn-copy-password"',
            'aria-label="パスワードをコピー"',
            'id="m1-btn-save-login"',
        ], false);
        $response->assertDontSee('採用サイトURL');
        $response->assertDontSee('採用サイトID');
        $response->assertDontSee('採用サイトパスワード');
        $response->assertDontSee('>開く</a>', false);
    }

    public function test_es_tab_selects_entry_sheet_with_pulldown(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 表示する ES はプルダウンで選び、選んだ ES の「編集する」を置く（2026-12-08 の指示）
        $response->assertSeeInOrder([
            'id="m1-tab-es"',
            '<label for="m1-es-select"',
            '<select id="m1-es-select"',
            'id="m1-es-detail"',
            'id="m1-btn-edit-es"',
            'id="m1-es-questions"',
        ], false);
        $response->assertDontSee('id="m1-es-list"', false);
        // PC では設問の一覧だけをスクロールする（ES の選択・タイトル・「編集する」は固定）
        $response->assertSee('<div id="m1-es-questions" class="mt-3 space-y-3 rounded-xl border border-slate-200 bg-slate-100 p-3 md:min-h-0 md:flex-1 md:overflow-y-auto">', false);
    }

    public function test_research_tab_has_interview_card_button_and_sheet(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 面接準備カード（設計追記案 4.13 v0.1 2.1）は①企業研究タブの本文の先頭に置き、
        // カード自体はモーダルの中に全面で重ねる（固定の要素なので、モーダルの外に置かない）
        $response->assertSeeInOrder([
            'id="m1-research-body"',
            'id="m1-btn-interview-card"',
            '>面接準備カードを表示</button>',
            'id="m1-btn-research-rerun"',
        ], false);
        $response->assertSeeInOrder([
            'id="modal-company-detail"',
            'id="interview-card"',
            'id="interview-card-heading"',
            'id="interview-card-close"',
            'id="interview-card-skeleton"',
            'id="interview-card-error"',
            'id="interview-card-event"',
            'id="interview-card-event-empty"',
            'id="interview-card-event-body"',
            'id="interview-card-event-type"',
            'id="interview-card-event-time"',
            'id="interview-card-event-title"',
            'id="interview-card-event-memo"',
            'id="interview-card-event-link"',
            'id="interview-card-status"',
            'id="interview-card-status-text"',
            'id="interview-card-status-history"',
            'id="interview-card-research"',
            'id="interview-card-research-overview"',
            'id="interview-card-research-strengths"',
            'id="interview-card-research-weaknesses"',
            'id="interview-card-research-flow"',
            'id="interview-card-es"',
            'id="interview-card-es-body"',
            'id="interview-card-tasks"',
            'id="interview-card-task-list"',
        ], false);
    }

    public function test_interview_card_hides_login_info_and_free_entries(): void
    {
        $response = $this->get('/companies');

        $response->assertOk();
        // 設計追記案 2.1：ログイン情報・リンク・自由記入の欄は出さない。
        // 読むだけの欄なので、カードの中に持たせるのは「次の面接のURLを開く」のリンクだけ
        $response->assertSeeInOrder([
            'id="interview-card-event-body"',
            '<a id="interview-card-event-link"',
            'id="interview-card-status"',
        ], false);
        $response->assertDontSee('id="interview-card-login', false);
        $response->assertDontSee('id="interview-card-memo-input', false);
        // 空の状態の文言は初期値を伏せて置き、取得した結果に合わせて出し入れする
        $response->assertSee('id="interview-card-event-empty" hidden', false);
        $response->assertSee('id="interview-card-research-empty" hidden', false);
        $response->assertSee('id="interview-card-es-empty" hidden', false);
        $response->assertSee('id="interview-card-tasks-empty" hidden', false);
    }
}
