<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Lir\Kit\Features;
use Lir\Kit\Models\UserPreference;
use Throwable;

/**
 * Bahasa yang bisa dipilih, dan pilihan tiap orang. Yang belum memilih tidak terpengaruh: locale aplikasi tetap menentukan.
 */
class Locales
{
    /** Mengingat pilihan di browser ini, agar halaman masuk ikut mengikutinya. */
    public const COOKIE = 'lir_locale';

    /**
     * Kode => nama bahasa seperti ditulis penuturnya.
     *
     * @return array<string, string>
     */
    public function available(): array
    {
        return (array) config('lir-kit.locales', ['id' => 'Bahasa Indonesia', 'en' => 'English']);
    }

    public function isAvailable(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, $this->available());
    }

    /**
     * Bahasa pilihan orang ini, bila masih tersedia.
     */
    public function ofUser(?Authenticatable $user): ?string
    {
        if ($user === null || ! Features::enabled(Features::LOCALE)) {
            return null;
        }

        try {
            $locale = UserPreference::query()->where('user_id', (string) $user->getAuthIdentifier())->value('locale');
        } catch (Throwable) {
            // Sudah diperbarui tapi belum migrasi: semua halaman harus tetap jalan.
            return null;
        }

        return $this->isAvailable($locale) ? $locale : null;
    }

    public function save(Authenticatable $user, string $locale): void
    {
        UserPreference::query()->updateOrCreate(['user_id' => (string) $user->getAuthIdentifier()], ['locale' => $locale]);
    }
}
