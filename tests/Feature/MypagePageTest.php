<?php

namespace Tests\Feature;

use Tests\TestCase;

class MypagePageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_mypage_renders_an_initial_education_row(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertSeeInOrder(['form="profile-form"', '保存', '</button>'], false);
        $response->assertDontSee('変更を保存');
        $response->assertSeeInOrder([
            '<div id="educations" class="space-y-space-3">',
            '<div class="education-row relative grid gap-space-3 rounded-md bg-bg-page p-space-3 sm:grid-cols-2">',
            'data-field="school_name"',
            'data-field="department"',
            'data-field="enrollment_ym"',
            'data-field="graduation_ym"',
            'aria-label="この学歴を削除"',
        ], false);
        $response->assertSee('h-6 w-6 items-center justify-center rounded-full', false);
        $response->assertSee('group-hover:bg-border', false);
    }

    public function test_month_fields_have_group_labels_for_the_custom_picker(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertSee('<legend class="block text-caption font-bold text-text-secondary">年月</legend>', false);
        $response->assertSee('<legend class="block">取得年月</legend>', false);
        $this->assertSame(4, substr_count($response->getContent(), 'type="month"'));
    }

    public function test_education_row_has_a_type_choice_and_a_hidden_graduation_field(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertSeeInOrder([
            '<legend class="block text-caption font-bold text-text-secondary">区分</legend>',
            'data-field="education_type"',
            '<option value="入学">入学</option>',
            '<option value="卒業">卒業</option>',
            '<option value="卒業見込み">卒業見込み</option>',
            '<option value="中退">中退</option>',
            '<input type="hidden" data-field="graduation_ym">',
        ], false);
    }

    public function test_profile_does_not_render_required_markers(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertDontSee('必須');
        $response->assertDontSee('>*</span>', false);
        $response->assertDontSee('aria-hidden="true">*</span>', false);
    }

    public function test_profile_hides_removed_helper_text(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertSee('学歴</h2>', false);
        $response->assertSee('資格</h2>', false);
        $response->assertDontSee('学歴プロフィール');
        $response->assertDontSee('大学・学部情報を入力してください');
        $response->assertDontSee('各1,000字以内');
        $response->assertDontSee('外部AI未接続');
        $response->assertDontSee('資格（任意）');
        $response->assertDontSee('資格名40字以内・取得年月');
    }

    public function test_mypage_renders_three_initial_qualification_rows(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertSee('id="has-qual-no"', false);
        $response->assertSee('id="btn-add-qualification"', false);
        $response->assertSee('aria-label="この資格を削除"', false);
        $response->assertSee('sm:w-64 sm:flex-none', false);
        $response->assertSee('h-6 w-6 items-center justify-center rounded-full', false);
        $response->assertSee('group-hover:bg-border', false);
        $this->assertSame(
            3,
            substr_count($response->getContent(), 'class="qualification-row relative flex flex-col items-end gap-space-2 rounded-md bg-bg-page p-space-3 sm:flex-row sm:gap-space-4"'),
        );
    }

    public function test_qualification_choice_is_a_no_qualifications_checkbox(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertSeeInOrder(['id="has-qual-no" type="checkbox"', '資格なし'], false);
        $response->assertDontSee('id="has-qual-yes"', false);
        $response->assertDontSee('type="radio"', false);
    }

    public function test_save_result_is_a_banner_above_the_form(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        // 保存できたことは、フォームの上の帯で知らせる（チームの決定）
        $response->assertSeeInOrder([
            '<p id="save-complete"',
            'role="status" hidden>',
            '保存しました',
            '<form id="profile-form"',
        ], false);
    }

    public function test_mypage_has_copy_buttons(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        $response->assertSee('data-copy-target', false);
        $response->assertSee('をコピー', false);
    }

    public function test_tabs_and_save_button_are_in_the_sticky_toolbar(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        // プロフィールの種類のタブと「保存」は1行の操作バーにまとめ、ヘッダー（高さ 64px）の下に固定する（2026-12-18 の指示）
        $response->assertSeeInOrder([
            '</header>',
            '<div id="mypage-toolbar" class="sticky top-16 z-10 ',
            'role="tablist"',
            'id="tab-required"',
            'id="tab-optional"',
            '<button type="submit" form="profile-form"',
            '保存',
            '</button>',
            '<form id="profile-form"',
        ], false);
        $this->assertSame(1, substr_count($response->getContent(), 'form="profile-form"'));
        $response->assertDontSee('fixed right-0 bottom-0', false);
    }

    public function test_mypage_title_is_only_in_the_common_header(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        // 本文の見出しは置かず、画面タイトルは共通のヘッダーに出す（2026-12-18 の指示）
        $this->assertSame(1, substr_count((string) $response->getContent(), '<h1'));
        $response->assertSee('<h1 id="app-page-title" class="min-w-0 flex-1 truncate text-lg font-bold text-navy">マイページ</h1>', false);
        $response->assertDontSee('<header class="mb-space-4">', false);
        $response->assertDontSee('ES作成の参照元となるプロフィールを管理します');
    }

    public function test_profile_notice_is_below_the_toolbar_without_the_heading(): void
    {
        $response = $this->get('/mypage');

        $response->assertOk();
        // 注意書きは、操作バーの下（入力欄の上）に置く（2026-12-18 の指示）
        $response->assertSeeInOrder([
            '<div id="mypage-toolbar"',
            '<button type="submit" form="profile-form"',
            '<div role="note" aria-label="個人情報に関する注意"',
            '氏名・生年月日・住所・電話番号・顔写真などの個人情報は入力しないでください。',
            '<form id="profile-form"',
        ], false);
        $response->assertSee(
            'role="note" aria-label="個人情報に関する注意" class="text-caption leading-relaxed text-slate-500 sm:text-body"',
            false,
        );
        $response->assertDontSee('個人情報データ最小化方針・セキュリティ注意書き');
    }
}
