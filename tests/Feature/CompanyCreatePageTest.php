<?php

namespace Tests\Feature;

use App\Models\Company;
use Tests\TestCase;

/**
 * 企業追加画面（No.6）の表示の確認。
 * 入力のチェックと API-07・API-17 の呼び出しは画面の処理（JS）で行うため、
 * ここでは Blade が出力する項目だけを確かめる。
 */
class CompanyCreatePageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_company_create_page_has_the_form_items(): void
    {
        $response = $this->get('/companies/create');

        $response->assertOk();
        $response->assertSee('企業追加・AI企業研究');
        $response->assertSee('id="company-form"', false);
        $response->assertSee('novalidate', false);
        $response->assertSee('個人名・連絡先は入力しないでください');
        $response->assertSee('id="company-name"', false);
        $response->assertSee('placeholder="例: 株式会社サンプル"', false);
        $response->assertSee('id="industry"', false);
        $response->assertSee('<option value="">選択してください</option>', false);
        // 業界は確定17区分を、この並びで出す（基本設計書 5.4）
        $response->assertSeeInOrder(array_map(
            fn (string $name): string => '<option value="'.e($name).'">'.e($name).'</option>',
            Company::INDUSTRIES,
        ), false);
        $this->assertCount(17, Company::INDUSTRIES);
        $response->assertSee('id="job-info-text"', false);
        $response->assertSee('placeholder="【募集職種】総合職（プロダクトマネージャー / エンジニア）…"', false);
        $response->assertSee('5,000字');
        // 「キャンセル」は、ES作成画面と同じ「戻る」にして本文の上へ移した（2026-12-09 の指示）。
        // 画面タイトルは共通のヘッダーに出す（2026-12-18 の指示）
        $response->assertSeeInOrder(['企業追加・AI企業研究</h1>', '戻る', 'value="register"', 'value="register-and-es"'], false);
        $response->assertDontSee('キャンセル</a>', false);
        $response->assertSee('value="register"', false);
        $response->assertSee('value="register-and-es"', false);
        $response->assertSee(route('companies.index'), false);
    }
}
