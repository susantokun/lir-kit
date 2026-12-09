<?php

namespace Lir\Kit\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Features;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;

/**
 * Perusahaan (tenant) dan anggotanya. Perusahaan tempat orang bekerja disimpan di sesi dan dicocokkan dengan
 * keanggotaannya di setiap permintaan, jadi anggota yang dikeluarkan langsung kehilangan aksesnya.
 */
class Tenancy
{
    public const SESSION = 'lir_tenant';

    /** Key peran yang diberikan kepada pemilik dan admin perusahaan baru. */
    public const ADMIN_ROLE = 'admin';

    /** @var list<int> */
    private array $acting = [];

    /** True selama perusahaan aktif sedang ditentukan, agar query yang dibutuhkan tidak dibatasi olehnya. */
    private bool $resolving = false;

    /** @var array<int, bool> */
    private array $provisioned = [];

    public static function enabled(): bool
    {
        return filter_var(config('lir-kit.tenants.enabled', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Apakah pengguna, peran, menu, email pengirim, dan log audit milik tiap perusahaan (config 'lir-kit.tenants.isolate',
     * menyala secara bawaan). Aplikasi dengan 'tenant_resolver' sendiri tetap menentukan sendiri.
     */
    public static function isolates(): bool
    {
        return self::enabled()
            && filter_var(config('lir-kit.tenants.isolate', true), FILTER_VALIDATE_BOOL)
            && config('lir-kit.tenant_resolver') === null;
    }

    /**
     * Pengelola semua perusahaan: superadmin. Tanpa isolasi, pemegang ability pengaturan.
     */
    public function managesAll(?Authenticatable $user): bool
    {
        return self::isolates() ? $this->isSuperadmin($user) : $this->holdsSettings($user);
    }

    /**
     * Perusahaan yang punya nama dan tampilan sendiri untuk permintaan ini; null bila milik aplikasi yang berlaku:
     * perusahaan tidak dipisah, tidak ada yang masuk, atau perusahaan default aktif (pengaturannya milik aplikasi).
     */
    public function identityCompany(): ?Tenant
    {
        if (! self::isolates() || ($this->acting === [] && ! Auth::check())) {
            return null;
        }

        $company = $this->current(Auth::user());

        return $company === null || $company->isMain() ? null : $company;
    }

    /**
     * Apakah orang ini boleh mengubah yang dipakai bersama semua perusahaan (masuk, SSO, situs, desain, lisensi).
     */
    public function runsPlatform(?Authenticatable $user): bool
    {
        return ! self::isolates() || $this->isSuperadmin($user);
    }

    /**
     * Apakah orang ini boleh mengubah masuk, SSO, aturan sesi, situs, dan lisensi aplikasi: superadmin, dan yang bekerja
     * di perusahaan default, yang mewakili aplikasi (tiap layar tetap memeriksa ability-nya).
     */
    public function runsApplication(?Authenticatable $user): bool
    {
        if ($this->runsPlatform($user)) {
            return true;
        }

        return $user !== null && $this->current($user)?->isMain() === true;
    }

    /**
     * Hanya superadmin yang membuat dan menghapus perusahaan. Tanpa peran kit, pengelola semua yang menggantikan.
     */
    public function isSuperadmin(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (! Features::enabled(Features::ACCESS)) {
            return $this->holdsSettings($user);
        }

        $visibility = app(SuperadminVisibility::class);

        // Ditanyakan selagi perusahaan aktif masih ditentukan, jadi tidak boleh bergantung padanya.
        return self::isolates() ? $visibility->holdsSuperadmin($user->getAuthIdentifier()) : $visibility->isSuperadmin($user);
    }

    private function holdsSettings(?Authenticatable $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(config('lir-kit.ability'));
    }

    /**
     * Id tenant untuk menyaring peran, menu, dan sejenisnya: perusahaan aktif, '0' untuk aplikasi itu sendiri (tidak ada
     * yang masuk, console, seeder), 'none' untuk akun yang bukan anggota perusahaan mana pun.
     */
    public function scopeId(): string
    {
        if ($this->acting !== []) {
            return (string) end($this->acting);
        }

        if ($this->resolving || ! Auth::check()) {
            return '0';
        }

        $memo = 'lir_scope.'.Auth::id();

        if (! request()->attributes->has($memo)) {
            $this->resolving = true;

            try {
                $company = $this->current(Auth::user());
            } finally {
                $this->resolving = false;
            }

            request()->attributes->set($memo, $company === null ? 'none' : (string) $company->getKey());
        }

        return (string) request()->attributes->get($memo);
    }

    /**
     * Membuang yang diingat untuk permintaan ini setelah keanggotaan atau perusahaan terpilih berubah.
     */
    public function forgetScope(): void
    {
        foreach (request()->attributes->keys() as $key) {
            if (str_starts_with((string) $key, 'lir_scope.')) {
                request()->attributes->remove($key);
            }
        }

        app(Access::class)->forget();
    }

    public function canCreate(?Authenticatable $user): bool
    {
        return $user !== null && ($this->isSuperadmin($user) || filter_var(config('lir-kit.tenants.allow_create', false), FILTER_VALIDATE_BOOL));
    }

    /**
     * Perusahaan default, dibuat saat pertama dibutuhkan.
     */
    public function main(): Tenant
    {
        return Tenant::query()->firstOrCreate(['slug' => Tenant::MAIN], ['name' => 'MAIN']);
    }

    /**
     * Akun yang bukan anggota perusahaan mana pun dimasukkan ke perusahaan default (config 'tenants.join_main').
     */
    public function joinMain(Authenticatable $user): void
    {
        $key = (string) $user->getAuthIdentifier();

        if (! filter_var(config('lir-kit.tenants.join_main', true), FILTER_VALIDATE_BOOL) || $this->members()->where('user_id', $key)->exists()) {
            return;
        }

        $this->add($this->main(), $key, $this->isSuperadmin($user) ? Tenant::OWNER : Tenant::MEMBER);
    }

    /**
     * Perusahaan aktif yang boleh dibuka orang ini (semuanya untuk superadmin), masing-masing dengan atribut `level`.
     *
     * @return Collection<int, Tenant>
     */
    public function of(?Authenticatable $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        $this->joinMain($user);
        $levels = $this->members()->where('user_id', (string) $user->getAuthIdentifier())->pluck('level', 'tenant_id');
        $all = $this->isSuperadmin($user);

        return Tenant::query()->when(! $all, fn ($query) => $query->whereIn('id', $levels->keys()))->where('is_active', true)->orderBy('name')->get()
            ->each(fn (Tenant $tenant) => $tenant->setAttribute('level', $all ? Tenant::OWNER : $levels[$tenant->id]));
    }

    /**
     * Perusahaan aktif: yang ada di alamat, lalu yang dipilih di sesi ini bila masih anggota, lalu perusahaan default,
     * lalu yang pertama.
     */
    public function current(?Authenticatable $user = null): ?Tenant
    {
        if ($this->acting !== []) {
            return Tenant::query()->find(end($this->acting));
        }

        $routed = request()->attributes->get('lir_company');

        if ($routed instanceof Tenant && ($user === null || $user->getAuthIdentifier() === Auth::id())) {
            return $routed;
        }

        $person = $user ?? Auth::user();
        $tenants = $this->of($person);
        $chosen = request()->hasSession() ? request()->session()->get(self::SESSION) : null;

        // Masuk baru kembali ke perusahaan terakhir, selama orangnya masih anggota.
        if ($chosen === null && $person !== null) {
            $chosen = app(UserPreferences::class)->of($person)['tenant_id'];
        }

        $company = $tenants->firstWhere('id', $chosen) ?? $tenants->firstWhere('slug', Tenant::MAIN) ?? $tenants->first();

        if ($company !== null) {
            $this->provision($company);
        }

        return $company;
    }

    public function currentId(?Authenticatable $user = null): ?int
    {
        if ($this->acting !== []) {
            return end($this->acting);
        }

        return $this->current($user)?->getKey();
    }

    /**
     * Membuka perusahaan yang disebut di alamat untuk permintaan ini.
     */
    public function open(Tenant $tenant): void
    {
        $this->provision($tenant);
        request()->attributes->set('lir_company', $tenant);
        $this->forgetScope();

        if (request()->hasSession()) {
            $this->switchTo($tenant);
        }
    }

    public function switchTo(Tenant $tenant): void
    {
        if (request()->session()->get(self::SESSION) !== $tenant->getKey() && Auth::check()) {
            app(UserPreferences::class)->save(Auth::user(), ['tenant_id' => $tenant->getKey()]);
        }

        request()->session()->put(self::SESSION, $tenant->getKey());
        $this->forgetScope();
    }

    /**
     * Menjalankan callback di dalam sebuah perusahaan, untuk job queue dan perintah tanpa orang yang masuk.
     */
    public function actingAs(int $tenantId, Closure $callback): mixed
    {
        $this->acting[] = $tenantId;

        try {
            return $callback();
        } finally {
            array_pop($this->acting);
        }
    }

    public function levelOf(int|string $userId, Tenant $tenant): ?string
    {
        return $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->value('level');
    }

    public function add(Tenant $tenant, int|string $userId, string $level): void
    {
        if ($this->levelOf($userId, $tenant) !== null) {
            $this->setLevel($tenant, $userId, $level);

            return;
        }

        $this->members()->insert(['tenant_id' => $tenant->getKey(), 'user_id' => (string) $userId, 'level' => $level, 'created_at' => now(), 'updated_at' => now()]);
        $this->forgetScope();
        $this->provision($tenant);

        if (self::isolates() && $tenant->isMain()) {
            $this->moveAssignments($tenant, [(string) $userId]);
        }

        $this->assignAdminRole($tenant, $userId, $level);
    }

    public function setLevel(Tenant $tenant, int|string $userId, string $level): void
    {
        $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->update(['level' => $level, 'updated_at' => now()]);
        $this->forgetScope();
        $this->assignAdminRole($tenant, $userId, $level);
    }

    /**
     * Status Pemilik/Admin tidak memberi hak apa pun: hak hanya dari peran. Agar perusahaan baru tidak terkunci, orang
     * yang menjadi pemilik atau admin perusahaan (selain perusahaan default) diberi peran "Admin" perusahaan itu, yang
     * terlihat dan bisa diubah di editor peran. Yang sudah punya peran di sana tidak diubah, dan turun status tidak
     * mencabutnya: peran diatur di layar Pengguna.
     */
    private function assignAdminRole(Tenant $tenant, int|string $userId, string $level): void
    {
        if (! in_array($level, [Tenant::OWNER, Tenant::ADMIN], true) || ! self::isolates() || ! Features::enabled(Features::ACCESS) || $tenant->isMain()) {
            return;
        }

        if (app(SuperadminVisibility::class)->holdsSuperadmin((string) $userId)) {
            return;
        }

        $role = Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $tenant->getKey())->where('key', self::ADMIN_ROLE)->value('id');

        // Satu orang satu peran: yang sudah punya peran di perusahaan ini tidak diubah.
        if ($role === null || $this->assignments()->where('user_id', (string) $userId)->whereIn('role_id', $this->roleIds($tenant))->exists()) {
            return;
        }

        $this->assignments()->insertOrIgnore(['role_id' => $role, 'user_id' => (string) $userId]);
        app(Access::class)->forget();
    }

    /**
     * Mengeluarkan orang dari perusahaan, beserta peran yang dipegangnya di sana.
     */
    public function remove(Tenant $tenant, int|string $userId): void
    {
        $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->delete();

        if (self::isolates() && Features::enabled(Features::ACCESS)) {
            $this->assignments()->where('user_id', (string) $userId)->whereIn('role_id', $this->roleIds($tenant))->delete();
        }

        $this->forgetScope();
    }

    public function forgetUser(int|string $userId): void
    {
        $this->members()->where('user_id', (string) $userId)->delete();

        if (self::isolates() && Features::enabled(Features::ACCESS)) {
            $this->assignments()->where('user_id', (string) $userId)->delete();
        }

        $this->forgetScope();
    }

    /**
     * Jumlah perusahaan tempat orang ini bergabung. Akun di lebih dari satu perusahaan bukan hak satu perusahaan untuk diubah.
     */
    public function countOf(int|string $userId): int
    {
        return $this->members()->where('user_id', (string) $userId)->count();
    }

    /**
     * Memberi perusahaan peran sendiri saat pertama dipakai: salinan peran aplikasi (yang dibuat di luar perusahaan),
     * atau "Admin" dan "Anggota" bila tidak ada. Perusahaan default juga mengambil alih yang ada sebelum perusahaan
     * dipisah: penetapan peran dan susunan menu.
     */
    public function provision(Tenant $company): void
    {
        $id = (int) $company->getKey();

        if (! self::isolates() || ! Features::enabled(Features::ACCESS) || isset($this->provisioned[$id])) {
            return;
        }

        $this->provisioned[$id] = true;

        if (Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $id)->exists()) {
            return;
        }

        DB::transaction(function () use ($company, $id) {
            $templates = Role::withoutGlobalScope('tenant')->where('tenant_id', '0')->where('key', '!=', Role::SUPERADMIN)->with('permissions')->get()
                ->map(fn (Role $role) => [$role->key, $role->name, $role->getAttribute('description'), $role->permissions->pluck('permission')->all()])->all();

            if ($templates === []) {
                $templates = [
                    [self::ADMIN_ROLE, 'Admin', __('Mengelola pengguna dan pengaturan perusahaan.'), []],
                    ['anggota', 'Anggota', __('Tanpa akses pengaturan.'), []],
                ];
            }

            // Peran "Admin" perusahaan selain default selalu ada dan memegang hak pengelola (tanpa Peran & Hak Akses), agar
            // pemiliknya bisa langsung mengatur perusahaannya; isinya tetap bisa diubah di editor peran.
            if (! $company->isMain()) {
                $keys = array_column($templates, 0);

                if (! in_array(self::ADMIN_ROLE, $keys, true)) {
                    array_unshift($templates, [self::ADMIN_ROLE, 'Admin', __('Mengelola pengguna dan pengaturan perusahaan.'), []]);
                }

                $templates = array_map(fn (array $template) => $template[0] === self::ADMIN_ROLE
                    ? [$template[0], $template[1], $template[2], array_values(array_unique([...$template[3], ...Access::companyAdminAbilities()]))]
                    : $template, $templates);
            }

            foreach ($templates as [$key, $name, $description, $permissions]) {
                $role = Role::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => (string) $id, 'key' => $key], ['name' => $name, 'description' => $description]);

                if ($role->wasRecentlyCreated) {
                    app(Access::class)->syncPermissions($role, $permissions);
                }
            }

            if ($company->isMain()) {
                $this->adoptUsers($company);
                $this->moveAssignments($company, $this->members()->where('tenant_id', $id)->pluck('user_id')->map(fn ($user) => (string) $user)->all());
                $this->moveApplicationData($company);
            }
        });
    }

    /**
     * Akun yang belum jadi anggota perusahaan (dibuat sebelum ada perusahaan, belum masuk lagi sejak itu) bergabung ke
     * perusahaan default, agar layar Pengguna-nya tidak kehilangan mereka. Dimatikan lewat config 'tenants.join_main'.
     */
    private function adoptUsers(Tenant $company): void
    {
        if (! filter_var(config('lir-kit.tenants.join_main', true), FILTER_VALIDATE_BOOL)) {
            return;
        }

        $taken = $this->members()->distinct()->pluck('user_id')->flip();
        $query = app(UserDirectory::class)->query();
        $visibility = app(SuperadminVisibility::class);
        $now = now();

        $query->select($query->getModel()->getQualifiedKeyName())->lazyById(500)
            ->map(fn ($user) => (string) $user->getKey())
            ->reject(fn (string $id) => $taken->has($id))
            ->chunk(500)
            ->each(fn ($ids) => $this->members()->insert($ids->map(fn (string $id) => [
                'tenant_id' => $company->getKey(),
                'user_id' => $id,
                'level' => $visibility->holdsSuperadmin($id) ? Tenant::OWNER : Tenant::MEMBER,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all()));
    }

    /**
     * Menghapus yang hanya milik sebuah perusahaan, setelah perusahaannya dihapus.
     */
    public function purge(Tenant $company): void
    {
        $this->members()->where('tenant_id', $company->getKey())->delete();

        if (! self::isolates()) {
            return;
        }

        $id = (string) $company->getKey();

        if (Features::enabled(Features::ACCESS)) {
            $roles = $this->roleIds($company);
            $this->assignments()->whereIn('role_id', $roles)->delete();
            DB::table(config('lir-kit.tables.role_permissions', 'lir_role_permissions'))->whereIn('role_id', $roles)->delete();
            Role::withoutGlobalScope('tenant')->where('tenant_id', $id)->delete();
        }

        DB::table(config('lir-kit.tables.menu', 'lir_menu_settings'))->where('tenant_id', $id)->delete();
        app(SiteSettings::class)->forgetPictures($company);

        foreach (['mail', 'site', 'design'] as $key) {
            Setting::query()->whereKey($key.':'.$id)->delete();
            cache()->forget('lir-kit:setting:'.$key.':'.$id);
        }

        unset($this->provisioned[(int) $id]);
        $this->forgetScope();
    }

    /**
     * Memindahkan peran tingkat aplikasi yang dipegang orang-orang ini ke peran yang sama di perusahaan.
     *
     * @param  list<string>  $userIds
     */
    private function moveAssignments(Tenant $company, array $userIds): void
    {
        if ($userIds === [] || ! Features::enabled(Features::ACCESS)) {
            return;
        }

        $own = Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $company->getKey())->pluck('id', 'key');
        $application = Role::withoutGlobalScope('tenant')->where('tenant_id', '0')->where('key', '!=', Role::SUPERADMIN)->pluck('key', 'id');

        foreach ($this->assignments()->whereIn('user_id', $userIds)->whereIn('role_id', $application->keys())->get() as $row) {
            $target = $own[$application[$row->role_id]] ?? null;

            if ($target === null) {
                continue;
            }

            $this->assignments()->insertOrIgnore(['role_id' => $target, 'user_id' => (string) $row->user_id]);
            $this->assignments()->where('role_id', $row->role_id)->where('user_id', (string) $row->user_id)->delete();
        }

        app(Access::class)->forget();
    }

    private function moveApplicationData(Tenant $company): void
    {
        $id = (string) $company->getKey();
        $menu = config('lir-kit.tables.menu', 'lir_menu_settings');

        if (! DB::table($menu)->where('tenant_id', $id)->exists()) {
            DB::table($menu)->where('tenant_id', '0')->update(['tenant_id' => $id]);
        }
    }

    /**
     * @return list<int>
     */
    private function roleIds(Tenant $company): array
    {
        return Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $company->getKey())->pluck('id')->all();
    }

    private function assignments(): Builder
    {
        return DB::table(config('lir-kit.tables.role_user', 'lir_role_user'));
    }

    public function owners(Tenant $tenant): int
    {
        return $this->members()->where('tenant_id', $tenant->getKey())->where('level', Tenant::OWNER)->count();
    }

    public function members(): Builder
    {
        return DB::table(config('lir-kit.tables.tenant_user', 'lir_tenant_user'));
    }
}
