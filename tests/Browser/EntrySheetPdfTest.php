<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;

/**
 * ES 作成画面（No.7）から ES の PDF（API-26）が出力できることの画面確認。
 * 出力ボタンがダウンロードを始めるため、保存されたファイルの中身（PDF の
 * 先頭）まで確かめる。保存先は tests/Browser/downloads（DuskTestCase で設定）。
 */
class EntrySheetPdfTest extends BrowserTestCase
{
    public function test_pdf_is_downloaded_from_entry_sheet_page(): void
    {
        $downloadDir = base_path('tests/Browser/downloads');
        if (! is_dir($downloadDir)) {
            mkdir($downloadDir, 0777, true);
        }
        foreach (glob($downloadDir.'/*') ?: [] as $file) {
            unlink($file);
        }

        $this->browse(function (Browser $browser) {
            $this->signIn($browser);

            // 企業名と ES 名は input の値に入るため、値で読み込み完了を確かめる
            $browser->visit('/entry-sheets/'.$this->entrySheetId)
                ->waitFor('#btn-pdf', 10)
                ->waitUsing(10, 250, function () use ($browser) {
                    $values = $browser->script(
                        "return [document.getElementById('es-company-input')?.value, document.getElementById('es-title')?.value];"
                    );

                    return ($values[0] ?? []) === ['Dusk確認工業株式会社', '本選考用ES'];
                })
                ->click('#btn-pdf');
        });

        $downloaded = null;
        for ($i = 0; $i < 40; $i++) {
            foreach (glob($downloadDir.'/*.pdf') ?: [] as $file) {
                if (filesize($file) > 0) {
                    $downloaded = $file;
                    break 2;
                }
            }
            usleep(500_000);
        }

        $this->assertNotNull($downloaded, 'PDF がダウンロードされませんでした');
        $this->assertStringStartsWith(
            '%PDF',
            (string) file_get_contents((string) $downloaded, false, null, 0, 4)
        );
    }
}
