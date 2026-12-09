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
 * Server mail keluar dan alamat pengirim: milik seluruh instalasi, atau milik perusahaan aktif bila perusahaan
 * dipisah (milik perusahaan default = milik instalasi). Kata sandi tidak pernah dikembalikan, dan setiap perubahan
 * dikirim ke hook audit (tanpa kata sandi). "Uji" mengirim contoh email masuk lewat pengaturan tersimpan.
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
            // Perusahaan yang servernya dimatikan boleh mengosongkan alamat.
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
     * Pengaturan perusahaan default adalah milik aplikasi: pemegang ability di sana yang mengubahnya, dan perubahannya
     * tercatat di log audit perusahaan itu. Perubahan oleh superadmin tidak masuk log perusahaan mana pun.
     */
    private function authorizeManage(): void
    {
        Gate::authorize(Access::mailAbility());

        if (! $this->mail->isCompanyOwn() && app(Tenancy::class)->runsPlatform(request()->user())) {
            request()->attributes->set('lir_platform', true);
        }
    }

    /**
     * Perusahaan hanya boleh menunjuk server mail di internet, pada port mail: kalau tidak, tombol uji bisa dipakai
     * memindai jaringan tempat aplikasi berjalan.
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
