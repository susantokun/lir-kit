<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Integrations\IntegrationSettings;
use Lir\Kit\Services\Integrations\Payments;
use Lir\Kit\Services\Integrations\Telegram;
use Lir\Kit\Services\Integrations\Whatsapp;
use Lir\Kit\Services\Webhooks;

/**
 * Pengaturan > Integrasi > Notifikasi (WhatsApp, Telegram) dan Pembayaran, milik perusahaan aktif. Tiap bagian punya haknya
 * sendiri ('whatsapp_ability', 'telegram_ability', 'payment_ability'), diberikan lewat peran di tiap perusahaan. Token dan
 * kunci tersimpan terenkripsi dan tidak pernah dikirim balik; perubahan tercatat di log audit.
 */
class IntegrationsController extends Controller
{
    public function __construct(private IntegrationSettings $settings, private LoginHooks $hooks) {}

    public function show(): JsonResponse
    {
        abort_if($this->allowed() === [], 403);

        return response()->json($this->payload());
    }

    public function update(Request $request, string $section): JsonResponse
    {
        $this->authorizeSection($section);

        $data = $request->validate($this->rules($section));
        $data['enabled'] = (bool) $data['enabled'];

        // Template kosong kembali ke bawaan; baris baru dirapikan agar tersimpan sama di semua sistem operasi.
        if (array_key_exists('template', $data)) {
            $template = str_replace("\r\n", "\n", trim((string) $data['template']));
            $data['template'] = $template === '' ? IntegrationSettings::TEMPLATES[$section] : $template;
        }
        isset($data['sandbox']) && $data['sandbox'] = (bool) $data['sandbox'];
        $this->assertComplete($section, $data);

        $before = $this->settings->visible($section);
        $this->settings->save($section, $data);
        $this->hooks->audit('ubah_integrasi', $request->user(), ['bagian' => $section] + $before, ['bagian' => $section] + $this->settings->visible($section));

        return response()->json($this->payload());
    }

    /**
     * Pesan uji (WhatsApp, Telegram) atau pemeriksaan kunci (pembayaran), memakai isian yang sudah tersimpan.
     */
    public function test(Request $request, string $section, Whatsapp $whatsapp, Telegram $telegram, Payments $payments): JsonResponse
    {
        $this->authorizeSection($section);
        $app = $this->settings->appName();

        $result = match ($section) {
            'whatsapp' => $whatsapp->send(
                (string) $request->validate(['to' => ['required', 'string', 'max:30']])['to'],
                __('Pesan uji dari :app. Integrasi WhatsApp berfungsi.', ['app' => $app]),
            ),
            'telegram' => $telegram->send(__('Pesan uji dari :app. Integrasi Telegram berfungsi.', ['app' => $app])),
            default => $payments->check(),
        };

        $this->hooks->audit('uji_integrasi', $request->user(), null, ['bagian' => $section, 'hasil' => $result['ok'] ? 'berhasil' : 'gagal']);

        return response()->json(['ok' => $result['ok'], 'pesan' => $result['message']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $allowed = $this->allowed();
        $company = $this->settings->company()?->slug;
        $callback = fn (string $provider) => route('lir-kit.payments.notify', array_filter(['provider' => $provider, 'company' => $company]));

        return $this->settings->allVisible($allowed) + [
            'app' => $this->settings->appName(),
            'templates' => IntegrationSettings::TEMPLATES,
            'providers' => ['whatsapp' => IntegrationSettings::WHATSAPP_PROVIDERS, 'payment' => IntegrationSettings::PAYMENT_PROVIDERS],
            'callbacks' => in_array('payment', $allowed, true) ? ['midtrans' => $callback('midtrans'), 'xendit' => $callback('xendit')] : [],
        ];
    }

    /**
     * Bagian yang boleh dibuka orang ini di perusahaan aktif.
     *
     * @return list<string>
     */
    private function allowed(): array
    {
        return array_keys(array_filter(Access::integrationAbilities(), fn (string $ability) => Gate::allows($ability)));
    }

    private function authorizeSection(string $section): void
    {
        abort_unless(in_array($section, IntegrationSettings::SECTIONS, true), 404);
        Gate::authorize(Access::integrationAbilities()[$section]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(string $section): array
    {
        return match ($section) {
            'whatsapp' => [
                'enabled' => ['required', 'boolean'],
                'provider' => ['required', Rule::in(array_keys(IntegrationSettings::WHATSAPP_PROVIDERS))],
                'token' => ['nullable', 'string', 'max:1000'],
                'phone_id' => ['nullable', 'string', 'regex:/^\d{5,25}$/'],
                'sender' => ['nullable', 'string', 'max:30'],
                'url' => ['nullable', 'string', 'max:255', 'url:https'],
                'template' => $this->templateRule(),
            ],
            'telegram' => [
                'enabled' => ['required', 'boolean'],
                'bot_token' => ['nullable', 'string', 'regex:/^\d{5,}:[A-Za-z0-9_-]{20,}$/'],
                'chat_id' => ['nullable', 'string', 'regex:/^(-?\d{3,20}|@[A-Za-z0-9_]{5,32})$/'],
                'template' => $this->templateRule(),
            ],
            default => [
                'enabled' => ['required', 'boolean'],
                'provider' => ['required', Rule::in(array_keys(IntegrationSettings::PAYMENT_PROVIDERS))],
                'sandbox' => ['required', 'boolean'],
                'merchant_id' => ['nullable', 'string', 'max:100'],
                'client_key' => ['nullable', 'string', 'max:255'],
                'server_key' => ['nullable', 'string', 'max:500'],
                'callback_token' => ['nullable', 'string', 'max:255'],
            ],
        };
    }

    /**
     * Template pesan: boleh kosong (memakai bawaan), dan bila diisi wajib memuat {pesan} agar isi dari aplikasi tidak hilang.
     *
     * @return list<mixed>
     */
    private function templateRule(): array
    {
        return ['nullable', 'string', 'max:1000', function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value) && trim($value) !== '' && ! str_contains($value, '{pesan}')) {
                $fail(__('Template wajib memuat {pesan}, tempat isi pesan dari aplikasi.'));
            }
        }];
    }

    /**
     * Bagian yang dinyalakan wajib lengkap, agar tidak ada integrasi yang "aktif" tapi tidak bisa bekerja.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertComplete(string $section, array $data): void
    {
        if (! $data['enabled']) {
            return;
        }

        $current = $this->settings->section($section);
        $has = fn (string $field) => filled($data[$field] ?? null) || ($current[$field] ?? '') !== '';
        $errors = [];

        if ($section === 'whatsapp') {
            $has('token') || $errors['token'] = __('Isi token gateway.');

            if ($data['provider'] === 'meta' && blank($data['phone_id'] ?? null) && ($current['phone_id'] ?? '') === '') {
                $errors['phone_id'] = __('Isi Phone number ID.');
            }

            if ($data['provider'] === 'custom') {
                $reason = blank($data['url'] ?? null) ? __('Isi alamat gateway.') : app(Webhooks::class)->guard((string) $data['url'])['error'];
                $reason === null || $errors['url'] = $reason;
            }
        }

        if ($section === 'telegram') {
            $has('bot_token') || $errors['bot_token'] = __('Isi token bot.');
            blank($data['chat_id'] ?? null) && $errors['chat_id'] = __('Isi Chat ID tujuan.');
        }

        if ($section === 'payment') {
            $has('server_key') || $errors['server_key'] = __('Isi server key.');
            $data['provider'] === 'xendit' && ! $has('callback_token') && $errors['callback_token'] = __('Isi callback token Xendit.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
