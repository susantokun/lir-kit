<?php

namespace Lir\Kit\Services;

use Lir\Kit\Support\AccountStatus;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Masuk dengan username selain email. Menyala bila tabel users punya kolomnya, kecuali config 'lir-kit.username.enabled'
 * mematikannya (kit tidak pernah mengubah tabel itu sendiri; lihat tag publish lir-kit-username).
 */
class UsernameLogin
{
    /** Huruf, angka, titik, tanda hubung, dan garis bawah: tidak pernah "@", agar username tidak tertukar dengan email. */
    private const PATTERN = '/^[a-z0-9._-]+$/';

    private ?bool $enabled = null;

    public function column(): string
    {
        return (string) config('lir-kit.username.column', 'username');
    }

    public function enabled(): bool
    {
        if (! filter_var(config('lir-kit.username.enabled', true), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        return $this->enabled ??= Schema::hasColumn($this->model()->getTable(), $this->column());
    }

    public static function normalize(mixed $value): ?string
    {
        $value = Str::lower(trim((string) $value));

        return $value === '' ? null : $value;
    }

    /**
     * Aturan untuk username yang sedang diatur. Nilainya harus dinormalisasi dulu.
     *
     * @return list<mixed>
     */
    public function rules(?Model $ignore = null): array
    {
        $unique = Rule::unique($this->model()->getTable(), $this->column());

        return ['string', 'min:3', 'max:40', 'regex:'.self::PATTERN, $ignore === null ? $unique : $unique->ignore($ignore->getKey(), $ignore->getKeyName())];
    }

    /**
     * Username bebas dari bagian email sebelum "@": yang didapat orang bila tidak memilih.
     *
     * @param  list<string>  $reserved  nama yang sudah dijanjikan ke orang lain dalam proses yang sama
     */
    public function suggest(string $email, ?Model $ignore = null, array $reserved = []): string
    {
        $base = (string) preg_replace('/[^a-z0-9._-]+/', '', Str::lower(Str::ascii(Str::before($email, '@'))));
        $base = Str::substr(strlen($base) < 3 ? 'user'.$base : $base, 0, 34);
        $name = $base;

        for ($number = 2; in_array($name, $reserved, true) || $this->taken($name, $ignore); $number++) {
            $name = $base.$number;
        }

        return $name;
    }

    /**
     * Memberi username default ke setiap akun yang belum punya.
     *
     * @return int jumlah akun yang mendapatkannya
     */
    public function fillMissing(): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $column = $this->column();
        $model = $this->model();
        $filled = 0;

        $model->newQuery()
            ->where(fn ($query) => $query->whereNull($column)->orWhere($column, ''))
            ->eachById(function (Model $user) use ($column, &$filled) {
                // Update biasa: ini perapian, bukan perubahan yang perlu ditanggapi event akun.
                $user->newQuery()->whereKey($user->getKey())
                    ->update([$column => $this->suggest((string) $user->getAttribute('email'), $user)]);
                $filled++;
            }, 200, $model->getKeyName());

        return $filled;
    }

    private function taken(string $name, ?Model $ignore): bool
    {
        $model = $this->model();

        return $model->newQuery()
            ->where($this->column(), $name)
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->exists();
    }

    /**
     * Akun untuk isian form masuk: emailnya, atau username bila username menyala.
     */
    public function find(string $login): ?Model
    {
        $login = Str::lower(trim($login));

        if ($login === '') {
            return null;
        }

        $column = str_contains($login, '@') || ! $this->enabled() ? 'email' : $this->column();

        return $this->model()::query()->where($column, $login)->first();
    }

    /**
     * Akunnya bila kata sandi benar dan boleh masuk; null bila akun tidak dikenal atau kata sandi salah (jawaban yang sama,
     * agar keberadaan akun tidak terbaca). Akun yang tidak dikenal tetap memeriksa kata sandi, agar jawabannya tidak lebih
     * cepat. Akun yang tidak boleh masuk dengan kata sandi benar mendapat alasannya di field email.
     *
     * @throws ValidationException
     */
    public function attempt(string $login, string $password): ?Authenticatable
    {
        $user = $this->find($login);
        $hash = (string) ($user?->getAttribute('password') ?: $this->decoy());
        $matches = Hash::check($password, $hash);

        if (! $user instanceof Authenticatable || ! $matches) {
            return null;
        }

        $refusal = AccountStatus::refusal($user);

        if ($refusal !== null) {
            throw ValidationException::withMessages(['email' => $refusal]);
        }

        return $user;
    }

    private function decoy(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(40));
    }

    private function model(): Model
    {
        $class = config('lir-kit.user_model');

        return new $class;
    }
}
