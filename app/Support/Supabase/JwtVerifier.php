<?php

namespace App\Support\Supabase;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use stdClass;
use Throwable;

class JwtVerifier
{
    /**
     * プロセス内に保持した JWKS と取得時刻（JWKS の URL ごと）。
     * Octane のワーカーは常駐するため、保持がリクエストをまたいで効く。
     * 以前は DB のキャッシュ表から毎回読んでおり、認証つき API の全リクエストに
     * DB 往復が1回余分に乗っていたため、プロセス内保持に変えた。
     *
     * @var array<string, array{jwks: array<string, mixed>, fetched_at: int}>
     */
    private static array $jwksMemory = [];

    /**
     * Supabase Auth のアクセストークン（JWT）を、ネットワーク越しでなく
     * ローカルで検証し、クレームを返す（基本設計書 v16 6.1）。
     * 署名・期限・発行者・対象者が正しくなければ例外を投げる（呼び出し側で 401 にする）。
     */
    public function verify(string $token): stdClass
    {
        $claims = JWT::decode($token, $this->keySet());

        $issuer = rtrim((string) config('supabase.url'), '/').'/auth/v1';
        if (($claims->iss ?? null) !== $issuer) {
            throw new InvalidArgumentException('トークンの発行者が一致しません');
        }
        if (($claims->aud ?? null) !== 'authenticated') {
            throw new InvalidArgumentException('トークンの対象者が一致しません');
        }

        return $claims;
    }

    /**
     * セッションの追加確認（API-22・23・38 の対象操作）:
     * トークン内の session_id が auth.sessions に存在するかを確かめる（DB定義書 v7）。
     */
    public function sessionExists(stdClass $claims): bool
    {
        $sessionId = $claims->session_id ?? null;
        if (! is_string($sessionId) || $sessionId === '') {
            return false;
        }

        return DB::table('auth.sessions')->where('id', $sessionId)->exists();
    }

    /**
     * 検証に使う鍵。プロジェクトの JWKS（公開鍵）を優先し、
     * JWKS が無い場合は旧式の対称鍵（HS256）に切り替える。
     *
     * @return array<string, Key>|Key
     */
    private function keySet(): array|Key
    {
        $jwks = $this->jwks();
        if ($jwks !== []) {
            return JWK::parseKeySet($jwks);
        }

        $secret = config('supabase.jwt_secret');
        if (is_string($secret) && $secret !== '') {
            return new Key($secret, 'HS256');
        }

        throw new InvalidArgumentException('検証用の鍵が設定されていません');
    }

    /**
     * プロジェクトの JWKS を取得し、プロセス内に保持する。
     * 保持の有効期間（TTL）は、以前の DB キャッシュと同じ supabase.jwks_cache_ttl。
     * 取得できなかった場合の結果（空）も TTL の間は保持する（以前のキャッシュの
     * 振る舞いに合わせた）。通信自体が例外になった場合は保持せず、空を返して
     * 次のリクエストで取り直す（以前と同じ）。
     *
     * @return array<string, mixed>
     */
    private function jwks(): array
    {
        $url = rtrim((string) config('supabase.url'), '/').'/auth/v1/.well-known/jwks.json';
        $ttl = config('supabase.jwks_cache_ttl', 600);
        $ttl = is_int($ttl) ? $ttl : 600;

        $held = self::$jwksMemory[$url] ?? null;
        if ($held !== null && now()->getTimestamp() - $held['fetched_at'] < $ttl) {
            return $held['jwks'];
        }

        try {
            $response = Http::timeout(5)->get($url);
        } catch (Throwable) {
            return [];
        }

        $keys = $response->successful() ? $response->json('keys') : null;
        $jwks = is_array($keys) ? ['keys' => $keys] : [];

        self::$jwksMemory[$url] = ['jwks' => $jwks, 'fetched_at' => now()->getTimestamp()];

        return $jwks;
    }
}
