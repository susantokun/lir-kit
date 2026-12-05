<?php

namespace Lir\Kit\Services;

use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The SMTP server and sender address that all email of the installation (sign-in codes, password resets, notifications)
 * goes out through. Set in the app by a Superadmin; when left off, the .env values (MAIL_*) stay in charge.
 * The password is kept encrypted and never sent back to the browser.
 *
 * With separate companies each one may keep a server of its own, used on its pages ("/{company}/..."). The settings of
 * the default company are the application's: they carry everything else, including sign-in codes, password resets and
 * invitations, which must never pass through a server that one company controls.
 */
class MailSettings
{
    private const KEY = 'mail';

    public const ENCRYPTIONS = ['tls', 'ssl', 'none'];

    /**
     * Where the screen reads and writes: the application's settings, or the company's own.
     */
    private function ownKey(): string
    {
        if (! Tenancy::isolates() || ! Auth::check()) {
            return self::KEY;
        }

        $company = app(Tenancy::class)->current(Auth::user());

        return $company === null || $company->isMain() ? self::KEY : self::KEY.':'.$company->getKey();
    }

    public function isCompanyOwn(): bool
    {
        return $this->ownKey() !== self::KEY;
    }

    /**
     * The company whose own server the screen reads and writes; null for the application's.
     */
    public function company(): ?Tenant
    {
        return $this->isCompanyOwn() ? app(Tenancy::class)->current(Auth::user()) : null;
    }

    /**
     * Puts a company's own server over the application's for the rest of this request, if it has one switched on.
     */
    public function applyFor(Tenant $company): void
    {
        if (! Tenancy::isolates() || $company->isMain()) {
            return;
        }

        $this->apply(self::KEY.':'.$company->getKey());
    }

    /**
     * @return array{enabled: bool, host: string, port: int, encryption: string, username: string, from_address: string, from_name: string, cc: string, has_password: bool}
     */
    public function all(): array
    {
        $stored = $this->stored($this->ownKey());
        $company = $this->company();

        // A company never starts from the application's sender: its own name, and an address it has to fill in.
        return [
            'enabled' => (bool) ($stored['enabled'] ?? false),
            'host' => (string) ($stored['host'] ?? ''),
            'port' => (int) ($stored['port'] ?? 587),
            'encryption' => (string) ($stored['encryption'] ?? 'tls'),
            'username' => (string) ($stored['username'] ?? ''),
            'from_address' => (string) ($stored['from_address'] ?? ($company === null ? config('mail.from.address') : '')),
            'from_name' => (string) ($stored['from_name'] ?? $company?->name ?? config('mail.from.name')),
            'cc' => (string) ($stored['cc'] ?? ''),
            'has_password' => filled($stored['password'] ?? null),
        ];
    }

    /**
     * An empty password keeps the saved one.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        $key = $this->ownKey();
        $stored = $this->stored($key);
        $password = filled($values['password'] ?? null) ? Crypt::encryptString($values['password']) : ($stored['password'] ?? null);

        Setting::query()->updateOrCreate(['key' => $key], ['value' => [
            'enabled' => (bool) $values['enabled'],
            'host' => $values['host'],
            'port' => (int) $values['port'],
            'encryption' => $values['encryption'],
            'username' => $values['username'] ?? '',
            'password' => $password,
            'from_address' => (string) ($values['from_address'] ?? ''),
            'from_name' => $values['from_name'],
            // A screen from before CC existed does not send it, and must not wipe it.
            'cc' => array_key_exists('cc', $values) ? implode(', ', self::addresses((string) $values['cc'])) : ($stored['cc'] ?? ''),
        ]]);
        Cache::forget('lir-kit:setting:'.$key);
        $this->apply($key);
    }

    /**
     * The addresses in what was typed: separated by commas, semicolons or spaces, each one once.
     *
     * @return list<string>
     */
    public static function addresses(string $typed): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', $typed, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /**
     * Who gets a copy of outgoing mail: only while the settings saved here are in use.
     *
     * @return list<string>
     */
    public function ccAddresses(): array
    {
        $stored = $this->stored((string) config('lir-kit.applied_mail', self::KEY));

        return ($stored['enabled'] ?? false) ? self::addresses((string) ($stored['cc'] ?? '')) : [];
    }

    /**
     * True when the app sends through the server saved here, or when the .env already points to a real mail server.
     */
    public function canDeliver(): bool
    {
        $stored = $this->stored();

        return (($stored['enabled'] ?? false) && filled($stored['host'] ?? null))
            || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /**
     * Puts the saved settings over the .env ones for this request (and for queue workers, which boot the app too).
     */
    public function apply(string $key = self::KEY): void
    {
        try {
            $stored = $this->stored($key);
        } catch (Throwable) {
            // The table does not exist yet (fresh install, running migrations).
            return;
        }

        if (! ($stored['enabled'] ?? false) || blank($stored['host'] ?? null)) {
            return;
        }

        config([
            'lir-kit.applied_mail' => $key,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $stored['host'],
            'mail.mailers.smtp.port' => (int) $stored['port'],
            'mail.mailers.smtp.scheme' => ($stored['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.username' => filled($stored['username'] ?? null) ? $stored['username'] : null,
            'mail.mailers.smtp.password' => filled($stored['password'] ?? null) ? Crypt::decryptString($stored['password']) : null,
            'mail.mailers.smtp.auto_tls' => ($stored['encryption'] ?? 'tls') !== 'none',
            'mail.from.address' => $stored['from_address'],
            'mail.from.name' => $stored['from_name'],
        ]);
        Mail::purge('smtp');
    }

    /**
     * Sends a sample of the sign-in code email through the current settings: it proves the server and sender work
     * and shows the template as people will see it.
     *
     * @return array{ok: bool, pesan: string}
     */
    public function sendTest(string $to): array
    {
        return app(LoginCodeEmail::class)->sendSample($to);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(string $key = self::KEY): array
    {
        return (array) Cache::rememberForever('lir-kit:setting:'.$key, fn () => Setting::query()->whereKey($key)->value('value') ?? []);
    }
}
