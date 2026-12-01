<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ProblemDetails;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

class DemoController extends Controller
{
    /**
     * API-39 体験用ログイン: 体験用アカウントでログインし、トークンを画面に返す。認証の対象外。有効期間の外は拒否し、接続元の IP ごとに回数を制限する（制限の文言は詳細設計で決める）。
     * 有効期間は環境変数 DEMO_LOGIN_START_AT / DEMO_LOGIN_END_AT（基本設計書 v16 12.9、決定29）。
     * 未設定の間は期間外として扱う。回数制限（1分間に10回まで・IPごと）はルートの throttle で行う（決定26）。
     * Supabase へのサインインは単一の体験用アカウント（環境変数で指定）で行い、
     * 失敗した場合は 503 を返す（詳細設計書 v6 付録A。文言は仮）。
     */
    public function login(Request $request): JsonResponse
    {
        $unavailable = '体験用ログインを利用できません。開催期間を確認してください';

        $startAt = config('shuport.demo_login.start_at');
        $endAt = config('shuport.demo_login.end_at');
        $email = config('shuport.demo_login.email');
        $password = config('shuport.demo_login.password');

        $now = CarbonImmutable::now('Asia/Tokyo');
        $inPeriod = is_string($startAt) && $startAt !== ''
            && is_string($endAt) && $endAt !== ''
            && $now->greaterThanOrEqualTo(CarbonImmutable::parse($startAt, 'Asia/Tokyo'))
            && $now->lessThanOrEqualTo(CarbonImmutable::parse($endAt, 'Asia/Tokyo'));

        if (! $inPeriod) {
            return ProblemDetails::response(403, $unavailable, $request);
        }

        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            return ProblemDetails::response(503, $unavailable, $request);
        }

        $base = rtrim((string) config('supabase.url'), '/');
        $anonKey = config('supabase.anon_key');

        if ($base === '' || ! is_string($anonKey) || $anonKey === '') {
            return ProblemDetails::response(503, $unavailable, $request);
        }

        try {
            $response = Http::withHeaders([
                'apikey' => $anonKey,
                'Content-Type' => 'application/json',
            ])->timeout(10)->post($base.'/auth/v1/token?grant_type=password', [
                'email' => $email,
                'password' => $password,
            ]);
        } catch (Throwable) {
            return ProblemDetails::response(503, $unavailable, $request);
        }

        $accessToken = $response->json('access_token');
        $refreshToken = $response->json('refresh_token');

        if (! $response->successful() || ! is_string($accessToken) || ! is_string($refreshToken)) {
            return ProblemDetails::response(503, $unavailable, $request);
        }

        return response()->json(['data' => [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
        ]]);
    }
}
