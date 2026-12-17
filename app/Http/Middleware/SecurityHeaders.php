<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

// 全ページの応答にセキュリティヘッダーを付ける（3.4 セキュリティ設計 9-1・9-4・9-5）。
// CSP の値は基本設計書の決定23（仮の値）。検索候補の表示とあわせて確認し、問題があれば値を直す。
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // このリクエスト用の nonce を作る。Vite のタグと、画面に書く script に付く
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));

        return $response;
    }

    private function contentSecurityPolicy(?string $nonce): string
    {
        $scriptSrc = ["'self'"];
        if (is_string($nonce) && $nonce !== '') {
            $scriptSrc[] = "'nonce-{$nonce}'";
        }

        // ブラウザから Supabase へ直接つなぐため、その URL を通信先に入れる
        $connectSrc = ["'self'"];
        $supabaseUrl = config('supabase.url');
        if (is_string($supabaseUrl) && $supabaseUrl !== '') {
            $connectSrc[] = $supabaseUrl;
        }

        $directives = [
            "default-src 'self'",
            'script-src '.implode(' ', $scriptSrc),
            // 検索候補の HTML に含まれる CSS のため、style は unsafe-inline を許す（決定23）
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self'",
            'connect-src '.implode(' ', $connectSrc),
            "frame-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ];

        return implode('; ', $directives);
    }
}
