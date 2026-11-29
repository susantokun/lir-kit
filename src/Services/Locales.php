<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Lir\Kit\Features;
use Lir\Kit\Models\UserPreference;
use Throwable;

/**
 * The languages people may choose from, and what each person chose. Nobody who has not chosen is affected: the
 * application's own locale keeps deciding for them.
 */
class Locales
{
    /** Remembers the choice in this browser, so the sign-in pages follow it too. */
    public const COOKIE = 'lir_locale';

    /**
     * Code => name as speakers of that language write it.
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
     * The language this person chose, if it is still one on offer.
     */
    public function ofUser(?Authenticatable $user): ?string
    {
        if ($user === null || ! Features::enabled(Features::LOCALE)) {
            return null;
        }

        try {
            $locale = UserPreference::query()->where('user_id', (string) $user->getAuthIdentifier())->value('locale');
        } catch (Throwable) {
            // Updated but not migrated yet: every page must keep working.
            return null;
        }

        return $this->isAvailable($locale) ? $locale : null;
    }

    public function save(Authenticatable $user, string $locale): void
    {
        UserPreference::query()->updateOrCreate(['user_id' => (string) $user->getAuthIdentifier()], ['locale' => $locale]);
    }
}
