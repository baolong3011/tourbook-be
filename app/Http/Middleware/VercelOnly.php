<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accept only the production web server on Vercel. Without this anyone could call the usage
 * endpoints directly, invent addresses and spend the daily limit of the whole site.
 */
class VercelOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('ai.vercel.required') && !$this->valid((string) $request->header('X-TourBook-Vercel'))) {
            return response()->json(['success' => false, 'message' => 'Yêu cầu không hợp lệ.'], 403);
        }

        return $next($request);
    }

    private function valid(string $token): bool
    {
        $parts = explode('.', $token);
        if (strlen($token) > 6000 || count($parts) !== 3) {
            return false;
        }
        [$header, $claims] = array_map(fn ($part) => json_decode($this->decode($part), true), [$parts[0], $parts[1]]);
        if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? null) !== 'RS256' || !is_string($header['kid'] ?? null)) {
            return false;
        }
        // Cheap checks first, so a made-up token never causes a request to Vercel.
        $now = time();
        $expected = config('ai.vercel');
        if (($claims['iss'] ?? null) !== $expected['issuer'] || ($claims['sub'] ?? null) !== $expected['subject']
            || !in_array($expected['audience'], (array) ($claims['aud'] ?? []), true)
            || !is_int($claims['exp'] ?? null) || $claims['exp'] < $now - 30
            || (int) ($claims['nbf'] ?? 0) > $now + 60) {
            return false;
        }
        $pem = $this->key($header['kid']);

        return $pem && openssl_verify($parts[0].'.'.$parts[1], $this->decode($parts[2]), $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    private function key(string $id): ?string
    {
        $keys = Cache::get('vercel-oidc-keys', []);
        // An unknown key may be a new one, but ask Vercel at most once a minute.
        if (!isset($keys[$id]) && Cache::add('vercel-oidc-asked', 1, 60)) {
            try {
                $response = Http::timeout(4)->withoutRedirecting()->get(config('ai.vercel.issuer').'/.well-known/jwks');
                $list = $response->successful() ? $response->json('keys') : null;
            } catch (\Throwable) {
                $list = null;
            }
            $fresh = [];
            foreach (is_array($list) ? $list : [] as $key) {
                if (($key['kty'] ?? null) === 'RSA' && is_string($key['kid'] ?? null) && is_string($key['n'] ?? null) && is_string($key['e'] ?? null)) {
                    $pem = $this->pem($this->decode($key['n']), $this->decode($key['e']));
                    $parsed = @openssl_pkey_get_public($pem);
                    if ($parsed && (openssl_pkey_get_details($parsed)['bits'] ?? 0) >= 2048) {
                        $fresh[$key['kid']] = $pem;
                    }
                }
            }
            // Keep the known keys when Vercel does not answer.
            if ($fresh) {
                Cache::put('vercel-oidc-keys', $keys = $fresh, 86400);
            }
        }

        return $keys[$id] ?? null;
    }

    private function decode(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/'), true);
    }

    /** RSA public key from its modulus and exponent (SubjectPublicKeyInfo). */
    private function pem(string $n, string $e): string
    {
        $wrap = static function (int $tag, string $body): string {
            $size = strlen($body);
            $length = $size < 128 ? chr($size) : (static fn ($bytes) => chr(0x80 | strlen($bytes)).$bytes)(ltrim(pack('N', $size), "\0"));
            return chr($tag).$length.$body;
        };
        $integer = static fn (string $v) => $wrap(0x02, ord($v[0] ?? "\0") > 0x7f ? "\0".$v : $v);
        $rsa = $wrap(0x30, $integer($n).$integer($e));
        $algorithm = $wrap(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00");

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($wrap(0x30, $algorithm.$wrap(0x03, "\0".$rsa))), 64)."-----END PUBLIC KEY-----\n";
    }
}
