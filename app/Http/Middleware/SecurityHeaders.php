<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

// 全ページの応答にセキュリティヘッダーを付ける（3.4 セキュリティ設計 9-1・9-4・9-5）。
// CSP の値は基本設計書 10.2 の確定値（決定23。2026-12-22 に正式確定）。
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
            // style は自前のものだけ。画面に style 属性は使わない（進捗バーはクラスで幅を表す）
            "style-src 'self'",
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
