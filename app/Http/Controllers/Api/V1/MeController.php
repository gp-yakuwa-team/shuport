<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\LineDigestSuspension;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /**
     * API-35 ログイン中の利用者の情報: 体験用アカウントか、LINE 連携の状態、LINE 通知の停止状態を返す（設定画面 No.10 の表示と各画面のボタンの出し分けに使う）。
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'user_id' => $user->id,
            'is_demo' => (bool) $user->is_demo,
            'line_linked' => $user->line_user_id !== null && $user->line_user_id !== '',
            'line_digest_suspended' => LineDigestSuspension::isSuspended(),
        ]]);
    }
}
