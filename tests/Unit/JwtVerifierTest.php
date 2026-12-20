<?php

namespace Tests\Unit;

use App\Support\Supabase\JwtVerifier;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * JwtVerifier の JWKS 取得と保持の振る舞い。
 * JWKS はプロセス内に TTL 付きで保持し、認証のたびに DB のキャッシュ表を
 * 読みに行かないことを守る（2026-12-21 の高速化）。
 * 鍵・URL はすべて架空のもの。取得は Http::fake で置き換える。
 */
class JwtVerifierTest extends TestCase
{
    private string $privateKeyPem = '';

    /** @var array<string, mixed> */
    private array $jwk;

    private string $baseUrl;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // テストごとに URL を変え、プロセス内保持（URL 単位）が他のテストと混ざらないようにする
        $this->baseUrl = 'https://project-'.uniqid().'.example.invalid';

        $resource = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        openssl_pkey_export($resource, $this->privateKeyPem);
        $details = openssl_pkey_get_details($resource);

        $this->jwk = [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => 'test-key-1',
            'n' => self::base64UrlEncode($details['rsa']['n']),
            'e' => self::base64UrlEncode($details['rsa']['e']),
        ];

        config([
            'supabase.url' => $this->baseUrl,
            'supabase.jwt_secret' => null,
            'supabase.jwks_cache_ttl' => 600,
        ]);
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function jwksUrl(): string
    {
        return $this->baseUrl.'/auth/v1/.well-known/jwks.json';
    }

    private function rs256Token(): string
    {
        return JWT::encode([
            'iss' => $this->baseUrl.'/auth/v1',
            'aud' => 'authenticated',
            'sub' => '00000000-0000-0000-0000-000000000001',
            'exp' => now()->addHour()->getTimestamp(),
        ], $this->privateKeyPem, 'RS256', 'test-key-1');
    }

    public function test_verifies_with_jwks_and_holds_it_in_process_without_cache_store(): void
    {
        Cache::spy();
        Http::fake([
            $this->jwksUrl() => Http::response(['keys' => [$this->jwk]]),
        ]);

        // 別々のインスタンス（リクエストごとに作り直される解決）でも保持が効くこと
        $claims = (new JwtVerifier)->verify($this->rs256Token());
        $this->assertSame('00000000-0000-0000-0000-000000000001', $claims->sub);

        (new JwtVerifier)->verify($this->rs256Token());

        Http::assertSentCount(1);
        Cache::shouldNotHaveReceived('remember');
    }

    public function test_refetches_jwks_after_ttl_expires(): void
    {
        Http::fake([
            $this->jwksUrl() => Http::response(['keys' => [$this->jwk]]),
        ]);

        (new JwtVerifier)->verify($this->rs256Token());
        Http::assertSentCount(1);

        $this->travel(601)->seconds();

        (new JwtVerifier)->verify($this->rs256Token());
        Http::assertSentCount(2);
    }

    public function test_failed_jwks_response_is_held_for_the_ttl_and_falls_back_to_hs256(): void
    {
        $secret = str_repeat('test-hs256-secret-', 4);
        config(['supabase.jwt_secret' => $secret]);
        Http::fake([
            $this->jwksUrl() => Http::response('server error', 500),
        ]);

        $token = JWT::encode([
            'iss' => $this->baseUrl.'/auth/v1',
            'aud' => 'authenticated',
            'sub' => '00000000-0000-0000-0000-000000000002',
            'exp' => now()->addHour()->getTimestamp(),
        ], $secret, 'HS256');

        $claims = (new JwtVerifier)->verify($token);
        $this->assertSame('00000000-0000-0000-0000-000000000002', $claims->sub);

        // 失敗した取得結果（空）も TTL の間は保持し、取り直さない（以前のキャッシュと同じ）
        (new JwtVerifier)->verify($token);
        Http::assertSentCount(1);
    }

    public function test_failed_jwks_response_without_secret_throws(): void
    {
        Http::fake([
            $this->jwksUrl() => Http::response('server error', 500),
        ]);

        $this->expectException(InvalidArgumentException::class);

        (new JwtVerifier)->verify($this->rs256Token());
    }

    public function test_connection_failure_is_not_held_and_retries_on_next_call(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('connection failed');
        });

        try {
            (new JwtVerifier)->verify($this->rs256Token());
            $this->fail('例外が投げられませんでした');
        } catch (InvalidArgumentException) {
            // 鍵が無いため検証できない、が正しい結果
        }

        try {
            (new JwtVerifier)->verify($this->rs256Token());
            $this->fail('例外が投げられませんでした');
        } catch (InvalidArgumentException) {
        }

        // 通信の例外は保持しないため、次の呼び出しで取り直しに行く（以前と同じ）
        $this->assertSame(2, $attempts);
    }
}
