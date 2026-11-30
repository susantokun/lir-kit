<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Signing in with a username as well as an email. Off unless config 'lir-kit.username.enabled' is on and the users
 * table has the column (the kit never changes that table by itself; see the lir-kit-username publish tag).
 */
class UsernameLogin
{
    /** Letters, digits, dot, dash and underscore: never an "@", so a username cannot be mistaken for an email. */
    private const PATTERN = '/^[a-z0-9._-]+$/';

    private ?bool $enabled = null;

    public function column(): string
    {
        return (string) config('lir-kit.username.column', 'username');
    }

    public function enabled(): bool
    {
        if (! filter_var(config('lir-kit.username.enabled', false), FILTER_VALIDATE_BOOL)) {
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
     * Rules for a username that is being set. The value must be normalized first.
     *
     * @return list<mixed>
     */
    public function rules(?Model $ignore = null): array
    {
        $unique = Rule::unique($this->model()->getTable(), $this->column());

        return ['string', 'min:3', 'max:40', 'regex:'.self::PATTERN, $ignore === null ? $unique : $unique->ignore($ignore->getKey(), $ignore->getKeyName())];
    }

    /**
     * The account for what was typed in the sign-in form: its email, or its username when usernames are on.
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
     * The account when the password is right and it may sign in; null otherwise. An unknown account still costs a
     * password check, so the answer does not come back faster.
     */
    public function attempt(string $login, string $password): ?Authenticatable
    {
        $user = $this->find($login);
        $hash = (string) ($user?->getAttribute('password') ?: $this->decoy());
        $matches = Hash::check($password, $hash);

        if ($user === null || ! $matches || (method_exists($user, 'isActive') && ! $user->isActive())) {
            return null;
        }

        return $user instanceof Authenticatable ? $user : null;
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
