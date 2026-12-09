<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserProfile;
use App\Support\ResumeExcelBuilder;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeController extends Controller
{
    /**
     * API-27 履歴書Excel出力: マイページの内容から作る履歴書の Excel を返す。
     * 生成ファイルはサーバーに保存せず、画面がアクセストークン付きで呼び、
     * 受け取ったファイルをブラウザで保存する（基本設計書 v18 4.6 帳票2）。
     * 必須項目の確認は画面側が呼び出しの直前に行う（詳細設計書 v9 付録A API-16）。
     */
    public function excel(Request $request): StreamedResponse
    {
        $profile = UserProfile::query()->find($request->user()->id);
        $spreadsheet = (new ResumeExcelBuilder)->build($profile);
        $writer = new Xlsx($spreadsheet);

        // ファイル名は「履歴書.xlsx」。Content-Disposition には日本語の名前（filename*）と
        // 英字だけの予備の名前（resume.xlsx）を付ける（API-26 と同じ形。詳細設計書 v9 付録A）
        return new StreamedResponse(
            function () use ($writer): void {
                $writer->save('php://output');
            },
            200,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="resume.xlsx"; filename*=UTF-8\'\''.rawurlencode('履歴書.xlsx'),
            ]
        );
    }
}
