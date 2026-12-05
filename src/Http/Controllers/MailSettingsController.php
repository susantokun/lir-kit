<?php

namespace Lir\Kit\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\MailSettings;
use Lir\Kit\Services\Tenancy;

/**
 * The outgoing mail server and sender address: of the whole installation, or of the company in use when companies are
 * separate (the default company's are the installation's). The password is never returned, and every
 * change goes to the audit hook (without it). "Test" sends a sample sign-in email through the saved settings.
 */
class MailSettingsController extends Controller
{
    private const MAX_CC = 10;

    public function __construct(private MailSettings $mail, private LoginHooks $hooks) {}

    public function show(): JsonResponse
    {
        $this->authorizeManage();

        return response()->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $this->authorizeManage();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'host' => ['required_if:enabled,true', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(MailSettings::ENCRYPTIONS)],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:500'],
            // A company with its server switched off may leave the address empty.
            'from_address' => [$this->mail->isCompanyOwn() ? 'required_if:enabled,true' : 'required', 'nullable', 'email', 'max:255'],
            'from_name' => ['required', 'string', 'max:100'],
            'cc' => ['sometimes', 'nullable', 'string', 'max:2000', $this->addressList()],
        ]);

        if ($this->mail->isCompanyOwn() && ($data['enabled'] ?? false)) {
            $this->guardPublicServer((string) $data['host'], (int) $data['port']);
        }

        $before = $this->mail->all();
        $this->mail->save($data + ['host' => $data['host'] ?? '']);
        $this->hooks->audit('ubah_pengaturan_email', $request->user(), $before, $this->mail->all());

        return response()->json($this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return $this->mail->all() + ['company' => $this->mail->company()?->name];
    }

    /**
     * The default company's settings are the application's: whoever holds the ability there changes them, and their
     * change stays in that company's audit log. The superadmin's change belongs to no company's log.
     */
    private function authorizeManage(): void
    {
        Gate::authorize(Access::mailAbility());

        if (! $this->mail->isCompanyOwn() && app(Tenancy::class)->runsPlatform(request()->user())) {
            request()->attributes->set('lir_platform', true);
        }
    }

    /**
     * A company may only point at a mail server on the internet, on a mail port: otherwise the test button would let
     * it probe the network the application runs in.
     */
    private function guardPublicServer(string $host, int $port): void
    {
        if (! in_array($port, [25, 465, 587, 2525], true)) {
            throw ValidationException::withMessages(['port' => __('Port email yang dipakai: 25, 465, 587, atau 2525.')]);
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);
        $public = array_filter($addresses, fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false);

        if ($addresses === [] || count($public) !== count($addresses)) {
            throw ValidationException::withMessages(['host' => __('Server email harus beralamat publik.')]);
        }
    }

    private function addressList(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $addresses = MailSettings::addresses((string) $value);

            if (count($addresses) > self::MAX_CC) {
                $fail(__('CC paling banyak :max alamat.', ['max' => self::MAX_CC]));
            }

            foreach ($addresses as $address) {
                if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                    $fail(__('Alamat CC tidak valid: :alamat', ['alamat' => $address]));
                }
            }
        };
    }

    public function test(Request $request): JsonResponse
    {
        $this->authorizeManage();
        $data = $request->validate(['to' => ['required', 'email', 'max:255']]);

        if ($this->mail->isCompanyOwn()) {
            $this->mail->applyFor(app(Tenancy::class)->current($request->user()));
        }

        return response()->json($this->mail->sendTest($data['to']));
    }
}
