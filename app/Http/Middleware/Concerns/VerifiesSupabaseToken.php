<?php

namespace App\Http\Middleware\Concerns;

use App\Support\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;
use Throwable;

trait VerifiesSupabaseToken
{
    /**
     * Authorization: Bearer の Supabase JWT を検証し、クレームを返す。
     * トークンがない・検証できない場合は 401 の problem+json を返す。
     */
    private function verifiedClaims(Request $request): stdClass|JsonResponse
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return ProblemDetails::response(401, '認証が必要です', $request);
        }

        try {
            return $this->verifier->verify($token);
        } catch (Throwable) {
            return ProblemDetails::response(401, 'トークンが無効です', $request);
        }
    }
}
