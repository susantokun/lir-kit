<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Lir\Kit\Actions\ResolveSsoUser;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Exceptions\SsoFailed;
use Lir\Kit\Services\OidcClient;
use Lir\Kit\Services\SsoSettings;

/**
 * Masuk lewat penyedia OpenID Connect: pergi ke penyedia, kembali ke callback, lalu langkah akhir yang sama dengan
 * jalan masuk lain (faktor kedua, satu sesi per orang, audit).
 */
class SsoLoginController extends Controller
{
    private const FLOW = 'lir_sso_flow';

    /** Orang yang menunggu konfirmasi mengambil alih sesi lainnya. */
    public const PENDING = 'lir_sso_pending';

    /** Lama konfirmasi itu berlaku, dalam detik. */
    private const PENDING_SECONDS = 300;

    public function __construct(private SsoSettings $settings, private OidcClient $client, private LoginHooks $hooks) {}

    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->settings->ready()) {
            return $this->back(__('Masuk dengan SSO tidak diaktifkan.'));
        }

        $flow = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64)];
        $request->session()->put(self::FLOW, $flow);
        $request->session()->forget(self::PENDING);

        try {
            return redirect()->away($this->client->authorizationUrl($this->callbackUrl(), $flow['state'], $flow['nonce'], $flow['verifier']));
        } catch (SsoFailed $e) {
            return $this->failed($e);
        }
    }

    public function callback(Request $request, ResolveSsoUser $resolve): RedirectResponse
    {
        // Dikeluarkan dari sesi apa pun yang terjadi, agar jawaban hanya bisa dipakai sekali.
        $flow = $request->session()->pull(self::FLOW);

        if (! $this->settings->ready()) {
            return $this->back(__('Masuk dengan SSO tidak diaktifkan.'));
        }

        $state = $request->query('state');

        if (! is_array($flow) || ! is_string($state) || ! hash_equals($flow['state'], $state)) {
            return $this->back(__('Permintaan masuk SSO sudah kedaluwarsa. Silakan ulangi.'));
        }

        $code = $request->query('code');

        if (! is_string($code) || $code === '' || $request->query('error') !== null) {
            return $this->back(__('Masuk dengan SSO dibatalkan.'));
        }

        try {
            $user = $resolve->handle($this->client->claims($code, $this->callbackUrl(), $flow['nonce'], $flow['verifier']));
        } catch (SsoFailed $e) {
            return $this->failed($e);
        }

        if (($conflict = $this->hooks->sessionConflict($user)) !== null) {
            $request->session()->put(self::PENDING, ['id' => $user->getAuthIdentifier(), 'at' => now()->getTimestamp(), 'conflict' => $conflict]);

            return redirect()->route(config('lir-kit.login_route'));
        }

        return $this->finish($request, $user);
    }

    /**
     * Orangnya mengonfirmasi mengakhiri sesi lainnya.
     */
    public function takeover(Request $request): RedirectResponse
    {
        $pending = $request->session()->pull(self::PENDING);

        if (! $this->settings->ready() || ! is_array($pending) || $pending['at'] < now()->getTimestamp() - self::PENDING_SECONDS) {
            return $this->back(__('Permintaan masuk SSO sudah kedaluwarsa. Silakan ulangi.'));
        }

        $user = config('lir-kit.user_model')::query()->whereKey($pending['id'])->first();

        return $user === null ? $this->back(__('Permintaan masuk SSO sudah kedaluwarsa. Silakan ulangi.')) : $this->finish($request, $user);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING);

        return redirect()->route(config('lir-kit.login_route'));
    }

    private function finish(Request $request, Authenticatable $user): RedirectResponse
    {
        $this->hooks->audit('masuk_sso', $user, null, $user->email ?? null);

        if ($this->hooks->requiresSecondFactor($user)) {
            $request->session()->put(['login.id' => $user->getAuthIdentifier(), 'login.remember' => false]);

            return redirect()->route(config('lir-kit.two_factor_route'));
        }

        $this->hooks->signedIn($user);
        Auth::guard(config('lir-kit.guard'))->login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('lir-kit.redirect_after_login'));
    }

    private function callbackUrl(): string
    {
        return route('lir.sso.callback');
    }

    private function failed(SsoFailed $e): RedirectResponse
    {
        Log::warning('lir-kit: masuk SSO gagal', ['reason' => $e->reason ?: $e->getMessage()]);

        return $this->back($e->getMessage());
    }

    private function back(string $message): RedirectResponse
    {
        // Di bawah "email" agar halaman login yang dibuat sebelum ada SSO juga menampilkannya.
        return redirect()->route(config('lir-kit.login_route'))->withErrors(['email' => $message]);
    }
}
