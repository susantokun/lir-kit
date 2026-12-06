<?php

namespace Lir\Kit\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Exceptions\SsoFailed;
use Lir\Kit\Models\SsoIdentity;
use Lir\Kit\Services\OidcClient;
use Lir\Kit\Services\SsoSettings;

/**
 * The single sign-on part of Pengaturan > Metode Masuk. Needs the ability in config 'lir-kit.ability'.
 */
class SsoSettingsController extends Controller
{
    public function __construct(private SsoSettings $settings, private OidcClient $client, private LoginHooks $hooks) {}

    public function show(): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));

        return response()->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'label' => ['nullable', 'string', 'max:40'],
            'issuer' => ['nullable', 'string', 'max:255', $this->secureUrl()],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'scopes' => ['nullable', 'string', 'max:255', 'regex:/\bopenid\b/'],
            'allowed_domains' => ['nullable', 'string', 'max:1000'],
            'auto_create' => ['required', 'boolean'],
            'require_verified_email' => ['required', 'boolean'],
            'only' => ['sometimes', 'boolean'],
        ], ['scopes.regex' => __('Scope harus memuat "openid".')]);

        $errors = [];

        if ($data['enabled']) {
            foreach (['issuer' => __('Isi alamat penyedia (issuer).'), 'client_id' => __('Isi Client ID.')] as $field => $message) {
                if (blank($data[$field] ?? null)) {
                    $errors[$field] = $message;
                }
            }

            if (blank($data['client_secret'] ?? null) && $this->settings->secret() === '') {
                $errors['client_secret'] = __('Isi Client Secret.');
            }
        }

        $domains = SsoSettings::domains($data['allowed_domains'] ?? '');

        if ($data['auto_create'] && $domains === []) {
            $errors['allowed_domains'] = __('Membuat akun otomatis wajib dibatasi ke domain email tertentu.');
        }

        // Whoever closes the other ways in must already get in through SSO, or they lock themselves out.
        if (($data['only'] ?? false) && ! $this->settings->all()['only']) {
            if (! $data['enabled']) {
                $errors['only'] = __('Aktifkan SSO dulu.');
            } elseif (! SsoIdentity::query()->where('user_id', (string) $request->user()->getAuthIdentifier())->exists()) {
                $errors['only'] = __('Masuk sekali lewat SSO dengan akun Anda sebelum mewajibkannya, supaya Anda tidak terkunci.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $before = $this->forAudit();
        $this->settings->save(['allowed_domains' => $domains] + $data);
        $this->hooks->audit('ubah_sso', $request->user(), $before, $this->forAudit());

        return response()->json($this->payload());
    }

    /**
     * Whether the provider at this address answers as an OpenID Connect provider.
     */
    public function test(Request $request): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));
        $data = $request->validate(['issuer' => ['required', 'string', 'max:255', $this->secureUrl()]]);

        try {
            $this->client->discover($data['issuer'], fresh: true);
        } catch (SsoFailed $e) {
            return response()->json(['ok' => false, 'pesan' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'pesan' => __('Penyedia SSO ditemukan. Client ID dan Secret baru teruji saat ada yang masuk.')]);
    }

    private function secureUrl(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! OidcClient::isSecureUrl((string) $value)) {
                $fail(__('Alamat penyedia SSO harus berawalan https://.'));
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return $this->settings->all() + ['callback_url' => route('lir.sso.callback')];
    }

    /**
     * @return array<string, mixed>
     */
    private function forAudit(): array
    {
        return array_diff_key($this->settings->all(), array_flip(['has_secret', 'saved']));
    }
}
