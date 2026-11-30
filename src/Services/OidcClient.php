<?php

namespace Lir\Kit\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Lir\Kit\Exceptions\SsoFailed;
use Throwable;

/**
 * The OpenID Connect authorization-code flow with PKCE, with the provider found through its discovery document.
 *
 * The ID token is only ever read from the token endpoint, over a TLS connection this server opened itself, which
 * OpenID Connect Core 3.1.3.7 accepts in place of checking the token's signature. Its claims are still checked.
 * Never feed it a token that arrived through the browser.
 */
class OidcClient
{
    private const LEEWAY = 60;

    public function __construct(private SsoSettings $settings) {}

    /**
     * HTTPS everywhere; plain HTTP only to this machine while developing.
     */
    public static function isSecureUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user'])) {
            return false;
        }

        if ($parts['scheme'] === 'https') {
            return true;
        }

        return $parts['scheme'] === 'http' && app()->environment(['local', 'testing']) && in_array($parts['host'], ['localhost', '127.0.0.1'], true);
    }

    /**
     * @return array{issuer: string, authorization_endpoint: string, token_endpoint: string, userinfo_endpoint: ?string, auth_methods: list<string>}
     *
     * @throws SsoFailed
     */
    public function discover(string $issuer, bool $fresh = false): array
    {
        $issuer = rtrim($issuer, '/');

        if (! self::isSecureUrl($issuer)) {
            throw new SsoFailed(__('Alamat penyedia SSO harus berawalan https://.'));
        }

        $key = 'lir-kit:sso:discovery:'.sha1($issuer);

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 600, function () use ($issuer) {
            try {
                $document = $this->http()->get($issuer.'/.well-known/openid-configuration')->throw()->json();
            } catch (Throwable $e) {
                throw new SsoFailed(__('Penyedia SSO tidak bisa dihubungi atau alamatnya salah.'), $e->getMessage());
            }

            // The document must speak for the address that was asked, or one provider could pose as another.
            if (! is_array($document) || rtrim((string) ($document['issuer'] ?? ''), '/') !== $issuer) {
                throw new SsoFailed(__('Alamat penyedia SSO tidak cocok dengan yang disebut penyedianya.'));
            }

            foreach (['authorization_endpoint', 'token_endpoint'] as $endpoint) {
                if (! self::isSecureUrl((string) ($document[$endpoint] ?? ''))) {
                    throw new SsoFailed(__('Data penyedia SSO tidak lengkap atau tidak aman.'), $endpoint);
                }
            }

            $userinfo = (string) ($document['userinfo_endpoint'] ?? '');

            return [
                'issuer' => (string) $document['issuer'],
                'authorization_endpoint' => (string) $document['authorization_endpoint'],
                'token_endpoint' => (string) $document['token_endpoint'],
                'userinfo_endpoint' => self::isSecureUrl($userinfo) ? $userinfo : null,
                'auth_methods' => array_values((array) ($document['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'])),
            ];
        });
    }

    /**
     * @throws SsoFailed
     */
    public function authorizationUrl(string $redirectUri, string $state, string $nonce, string $verifier): string
    {
        $settings = $this->settings->all();
        $provider = $this->discover($settings['issuer']);
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $settings['client_id'],
            'redirect_uri' => $redirectUri,
            'scope' => $settings['scopes'],
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);

        return $provider['authorization_endpoint'].(str_contains($provider['authorization_endpoint'], '?') ? '&' : '?').$query;
    }

    /**
     * Trades the code for the person's claims.
     *
     * @return array<string, mixed> includes "iss" and "sub"
     *
     * @throws SsoFailed
     */
    public function claims(string $code, string $redirectUri, string $nonce, string $verifier): array
    {
        $settings = $this->settings->all();
        $provider = $this->discover($settings['issuer']);
        $body = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri, 'code_verifier' => $verifier];
        $request = $this->http()->asForm();

        if (in_array('client_secret_post', $provider['auth_methods'], true)) {
            $body += ['client_id' => $settings['client_id'], 'client_secret' => $this->settings->secret()];
        } else {
            $request = $request->withBasicAuth(rawurlencode($settings['client_id']), rawurlencode($this->settings->secret()));
        }

        try {
            $tokens = (array) $request->post($provider['token_endpoint'], $body)->throw()->json();
        } catch (Throwable $e) {
            throw new SsoFailed(__('Penyedia SSO menolak permintaan masuk. Periksa Client ID, Client Secret, dan alamat callback.'), $e->getMessage());
        }

        $claims = $this->checkIdToken((string) ($tokens['id_token'] ?? ''), $provider['issuer'], $settings['client_id'], $nonce);

        if ($provider['userinfo_endpoint'] !== null && filled($tokens['access_token'] ?? null)) {
            try {
                $info = (array) $this->http()->withToken($tokens['access_token'])->get($provider['userinfo_endpoint'])->throw()->json();
            } catch (Throwable $e) {
                throw new SsoFailed(__('Data akun tidak bisa diambil dari penyedia SSO.'), $e->getMessage());
            }

            if (($info['sub'] ?? null) !== $claims['sub']) {
                throw new SsoFailed(__('Jawaban penyedia SSO tidak cocok.'), 'userinfo sub');
            }

            $claims = array_merge($claims, array_intersect_key($info, array_flip(['email', 'email_verified', 'name', 'preferred_username'])));
        }

        return $claims;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws SsoFailed
     */
    private function checkIdToken(string $token, string $issuer, string $clientId, string $nonce): array
    {
        $parts = explode('.', $token);
        $claims = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), false), true) : null;
        $fail = fn (string $reason) => new SsoFailed(__('Jawaban penyedia SSO tidak cocok.'), $reason);

        if (! is_array($claims)) {
            throw $fail('id_token');
        }

        $audience = (array) ($claims['aud'] ?? []);

        match (true) {
            ($claims['iss'] ?? null) !== $issuer => throw $fail('iss'),
            ! in_array($clientId, $audience, true) => throw $fail('aud'),
            count($audience) > 1 && ($claims['azp'] ?? null) !== $clientId => throw $fail('azp'),
            (int) ($claims['exp'] ?? 0) < now()->getTimestamp() - self::LEEWAY => throw $fail('exp'),
            ! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce']) => throw $fail('nonce'),
            blank($claims['sub'] ?? null) => throw $fail('sub'),
            default => null,
        };

        return $claims;
    }

    private function http(): PendingRequest
    {
        // No redirects: a request that carries the client secret must not be sent on elsewhere.
        return Http::acceptJson()->timeout((int) config('lir-kit.sso.timeout', 10))->withoutRedirecting();
    }
}
