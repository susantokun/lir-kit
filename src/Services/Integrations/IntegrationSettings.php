<?php

namespace Lir\Kit\Services\Integrations;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\Tenancy;
use Throwable;

/**
 * Pengaturan integrasi (WhatsApp, Telegram, payment gateway) di Pengaturan > Integrasi, milik tiap perusahaan: perusahaan
 * utama (dan instalasi tanpa perusahaan) memakai kunci `integrations`, perusahaan lain `integrations:{id}`. Seluruh nilainya
 * disimpan terenkripsi (lihat Setting); token dan kunci tidak pernah dikirim balik ke browser, hanya penanda `has_*`.
 * Perusahaan yang dipakai adalah perusahaan aktif (lihat Tenancy::current()), atau yang dipilih lewat Tenancy::actingAs().
 */
class IntegrationSettings
{
    private const KEY = 'integrations';

    public const SECTIONS = ['whatsapp', 'telegram', 'payment'];

    public const WHATSAPP_PROVIDERS = ['fonnte' => 'Fonnte', 'meta' => 'WhatsApp Cloud API (Meta)', 'custom' => 'Gateway sendiri'];

    public const PAYMENT_PROVIDERS = ['midtrans' => 'Midtrans', 'xendit' => 'Xendit'];

    /** Kolom rahasia tiap bagian: kosong saat disimpan berarti "pertahankan yang tersimpan". */
    private const SECRETS = [
        'whatsapp' => ['token'],
        'telegram' => ['bot_token'],
        'payment' => ['server_key', 'callback_token'],
    ];

    /**
     * Template pesan bawaan. Isian yang dikenali: {app} (nama perusahaan atau aplikasi), {pesan} (isi dari aplikasi),
     * {waktu}. WhatsApp memakai format teksnya sendiri (*tebal*, _miring_, ~coret~); Telegram dikirim sebagai teks biasa.
     */
    public const TEMPLATES = [
        'whatsapp' => "*{app}*\n{pesan}",
        'telegram' => "{app}\n{pesan}",
    ];

    private const DEFAULTS = [
        'whatsapp' => ['enabled' => false, 'provider' => 'fonnte', 'phone_id' => '', 'sender' => '', 'url' => '', 'template' => self::TEMPLATES['whatsapp']],
        'telegram' => ['enabled' => false, 'chat_id' => '', 'template' => self::TEMPLATES['telegram']],
        'payment' => ['enabled' => false, 'provider' => 'midtrans', 'sandbox' => true, 'merchant_id' => '', 'client_key' => ''],
    ];

    /**
     * Perusahaan pemilik pengaturan yang dibaca dan ditulis; null untuk perusahaan utama atau instalasi tanpa perusahaan.
     */
    public function company(): ?Tenant
    {
        if (! Tenancy::isolates()) {
            return null;
        }

        $company = app(Tenancy::class)->current(Auth::user());

        return $company === null || $company->isMain() ? null : $company;
    }

    /**
     * Nama yang mengisi {app}: nama perusahaan, atau nama situs untuk perusahaan utama.
     */
    public function appName(): string
    {
        return (string) app(SiteSettings::class)->presentFor($this->company())['name'];
    }

    /**
     * Isi sebuah bagian lengkap dengan rahasianya, untuk dipakai server. Jangan pernah dikirim ke browser.
     *
     * @return array<string, mixed>
     */
    public function section(string $section): array
    {
        $stored = $this->stored()[$section] ?? [];
        $values = array_replace(self::DEFAULTS[$section] ?? [], is_array($stored) ? $stored : []);
        $values['enabled'] = (bool) ($values['enabled'] ?? false) && Features::enabled(Features::INTEGRATIONS);

        foreach (self::SECRETS[$section] ?? [] as $secret) {
            $values[$secret] = (string) ($values[$secret] ?? '');
        }

        return $values;
    }

    /**
     * Isi sebuah bagian untuk browser dan log audit: tanpa rahasia, dengan penanda `has_*`.
     *
     * @return array<string, mixed>
     */
    public function visible(string $section): array
    {
        $values = $this->section($section);

        foreach (self::SECRETS[$section] ?? [] as $secret) {
            $values['has_'.$secret] = $values[$secret] !== '';
            unset($values[$secret]);
        }

        return $values;
    }

    /**
     * Bagian yang diminta (yang boleh dilihat orangnya), tanpa rahasia.
     *
     * @param  list<string>  $sections
     * @return array<string, array<string, mixed>>
     */
    public function allVisible(array $sections = self::SECTIONS): array
    {
        $visible = [];

        foreach (array_intersect(self::SECTIONS, $sections) as $section) {
            $visible[$section] = $this->visible($section);
        }

        return $visible;
    }

    /**
     * Isi pesan yang benar-benar dikirim: template bagian itu dengan {app}, {pesan}, dan {waktu} terisi. Template kosong
     * memakai bawaan; isi pesan tidak ikut diganti walau memuat teks seperti "{app}".
     */
    public function compose(string $section, string $message): string
    {
        $template = trim((string) ($this->section($section)['template'] ?? ''));
        $template = $template === '' ? (self::TEMPLATES[$section] ?? '{pesan}') : $template;

        return strtr($template, [
            '{app}' => $this->appName(),
            '{waktu}' => now()->format('d/m/Y H:i'),
            '{pesan}' => $message,
        ]);
    }

    public function enabled(string $section): bool
    {
        return (bool) ($this->section($section)['enabled'] ?? false);
    }

    /**
     * Menyimpan satu bagian milik perusahaan aktif; rahasia yang kosong mempertahankan yang tersimpan.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(string $section, array $values): void
    {
        $current = $this->section($section);
        $next = array_replace(self::DEFAULTS[$section], array_intersect_key($values, self::DEFAULTS[$section]));

        foreach (self::SECRETS[$section] as $secret) {
            $next[$secret] = filled($values[$secret] ?? null) ? trim((string) $values[$secret]) : $current[$secret];
        }

        $key = $this->key();
        Setting::query()->updateOrCreate(['key' => $key], ['value' => [$section => $next] + $this->stored()]);
        Cache::forget('lir-kit:setting:'.$key);
    }

    private function key(): string
    {
        $company = $this->company();

        return $company === null ? self::KEY : self::KEY.':'.$company->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        try {
            return Setting::read($this->key());
        } catch (Throwable) {
            return [];
        }
    }
}
