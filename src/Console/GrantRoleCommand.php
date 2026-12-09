<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Support\Licensing\LicenseState;
use Lir\Kit\Support\UserPublicId;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Memberi peran ke pengguna dari terminal: cara membuat superadmin pertama, sebelum ada yang bisa membuka layar Pengguna.
 * Untuk superadmin, akun yang belum ada ditawarkan untuk dibuat; peran lain ditambahkan dari layar Pengguna.
 */
class GrantRoleCommand extends Command
{
    protected $signature = 'lir-kit:grant {email : Email pengguna} {role=superadmin : Kunci peran} {--company= : Slug perusahaan, untuk peran milik perusahaan itu}';

    protected $description = 'Beri peran kepada pengguna (bawaan: superadmin, akunnya dibuat bila belum ada).';

    public function handle(UserDirectory $users, Access $access, Tenancy $tenancy): int
    {
        $slug = (string) $this->option('company');

        // Hanya peran superadmin milik aplikasi; peran lain milik perusahaan, yaitu perusahaan default bila tidak disebut.
        if (! Tenancy::isolates() || ($slug === '' && $this->argument('role') === Role::SUPERADMIN)) {
            return $this->grant($users, $access);
        }

        if ($slug === '') {
            $slug = $tenancy->main()->slug;
        }

        $company = Tenant::query()->where('slug', $slug)->first();

        if ($company === null) {
            $this->error('Perusahaan tidak ditemukan.');

            return self::FAILURE;
        }

        $tenancy->provision($company);

        return $tenancy->actingAs($company->getKey(), fn () => $this->grant($users, $access));
    }

    private function grant(UserDirectory $users, Access $access): int
    {
        $key = (string) $this->argument('role');
        $user = $users->query()->where('email', $this->argument('email'))->first();

        if ($user === null && $key === Role::SUPERADMIN && $this->canAsk()) {
            return $this->createSuperadmin($users, $access);
        }

        if ($user === null) {
            $this->error('Pengguna tidak ditemukan.');
            $this->line($key === Role::SUPERADMIN
                ? 'Jalankan perintah ini langsung di terminal (tanpa --no-interaction) untuk membuat akunnya.'
                : 'Tambahkan dulu orangnya di layar Pengguna.');

            return self::FAILURE;
        }

        $role = $key === Role::SUPERADMIN ? $access->superadminRole() : Role::query()->where('key', $key)->first();

        if ($role === null) {
            $this->error("Peran \"{$key}\" tidak ada.");

            return self::FAILURE;
        }

        $current = $access->rolesOf($user->getKey())->pluck('id')->all();
        $access->syncRoles($user->getKey(), array_values(array_unique([...$current, $role->getKey()])));
        $this->info("{$user->getAttribute('email')} kini memegang peran {$role->name}.");

        return self::SUCCESS;
    }

    /**
     * Perlu terminal sungguhan: CI atau Docker tanpa TTY tidak bisa menjawab pertanyaan walau tanpa --no-interaction.
     */
    private function canAsk(): bool
    {
        return $this->input->isInteractive() && ($this->laravel->runningUnitTests() || stream_isatty(STDIN));
    }

    private function createSuperadmin(UserDirectory $users, Access $access): int
    {
        // Halaman masuk mencari email dalam huruf kecil.
        $email = Str::lower(trim((string) $this->argument('email')));
        $problem = $this->problem('email', $email, ['required', 'email', 'max:255', Rule::unique($users->table(), 'email')]);

        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }

        try {
            app(LicenseState::class)->guardUserQuota();
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! confirm("Akun {$email} belum ada. Buat sekarang sebagai Superadmin?", default: true)) {
            $this->line('Tidak ada akun yang dibuat.');

            return self::FAILURE;
        }

        $name = text('Nama', required: 'Nama wajib diisi.', validate: fn (string $value) => $this->problem('nama', $value, ['required', 'string', 'max:255']));
        $secret = password('Kata sandi', required: 'Kata sandi wajib diisi.', validate: fn (string $value) => $this->problem('kata sandi', $value, ['required', 'string', Password::defaults()]));
        password('Ulangi kata sandi', validate: fn (string $value) => $value === $secret ? null : 'Kata sandi tidak sama.');

        $user = DB::transaction(function () use ($users, $access, $name, $email, $secret) {
            $user = $users->create($this->accountAttributes($users, trim($name), $email, $secret));
            $access->syncRoles($user->getKey(), [$access->superadminRole()->getKey()]);

            return $user;
        });

        app(LoginHooks::class)->audit('tambah_pengguna', null, null, ['email' => $email, 'peran' => Role::SUPERADMIN]);
        $this->reportCreated($user);

        return self::SUCCESS;
    }

    /**
     * Kolom akun baru, sama dengan yang diisi layar Pengguna. Pemegang terminal dipercaya, jadi emailnya langsung terverifikasi.
     *
     * @return array<string, mixed>
     */
    private function accountAttributes(UserDirectory $users, string $name, string $email, string $secret): array
    {
        $attributes = ['name' => $name, 'email' => $email, 'password' => Hash::make($secret)];
        $logins = app(UsernameLogin::class);
        $publicIds = app(UserPublicId::class);

        if ($users->supportsStatus()) {
            $attributes['status'] = 'active';
        }

        if ($logins->enabled()) {
            $attributes[$logins->column()] = $logins->suggest($email);
        }

        if ($publicIds->enabled()) {
            $attributes[$publicIds->column()] = $publicIds->generate();
        }

        if (Schema::connection($users->query()->getModel()->getConnectionName())->hasColumn($users->table(), 'email_verified_at')) {
            $attributes['email_verified_at'] = now();
        }

        return $attributes;
    }

    private function reportCreated(Model $user): void
    {
        $logins = app(UsernameLogin::class);
        $username = $logins->enabled() ? " (username: {$user->getAttribute($logins->column())})" : '';

        $this->info("Akun {$user->getAttribute('email')}{$username} dibuat sebagai Superadmin. Silakan masuk.");
    }

    /**
     * Pesan pertama bila nilainya tidak memenuhi aturan; null bila sah.
     *
     * @param  list<mixed>  $rules
     */
    private function problem(string $label, string $value, array $rules): ?string
    {
        return Validator::make(['value' => $value], ['value' => $rules], attributes: ['value' => $label])->errors()->first('value') ?: null;
    }
}
