<?php

namespace Lir\Kit\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Features;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\RolePermission;

/**
 * Peran dan hak. Hak adalah string yang juga ability Gate (mis. "lir-kit.users"); aplikasi mendaftarkan miliknya di
 * config 'lir-kit.permissions'. Peran "superadmin" memegang semuanya.
 */
class Access
{
    /** @var array<string, list<string>> */
    private array $memo = [];

    /**
     * Hak yang dikelompokkan untuk editor peran, masing-masing dengan penjelasan singkat apa yang dibukanya.
     *
     * @return list<array{label: string, permissions: list<array{key: string, label: string, description?: string}>}>
     */
    public function groups(): array
    {
        $kit = [];
        $integrations = Features::enabled(Features::INTEGRATIONS);

        // [menu, ability, label, penjelasan]. Urutan baris menentukan label bila beberapa hak jatuh ke ability yang sama (mis. 'ability').
        foreach ([
            ['pengaturan', config('lir-kit.ability'), __('Kelola pengaturan'), __('Metode masuk, situs, dan halaman pengaturan lain yang belum punya hak sendiri.')],
            ['akses', self::usersAbility(), __('Kelola pengguna'), __('Menambah, mengundang, menonaktifkan, dan mengatur ulang kata sandi pengguna.')],
            ['akses', self::rolesAbility(), __('Kelola peran'), __('Membuat peran dan menentukan hak akses tiap peran.')],
            ['pengaturan', config('lir-kit.menu_ability'), __('Kelola menu'), __('Mengubah judul, ikon, urutan, dan tautan menu samping.')],
            ['akses', config('lir-kit.audit_ability'), __('Melihat log audit'), __('Membaca, mengekspor, dan memeriksa keutuhan catatan perubahan.')],
            ['pengaturan', config('lir-kit.mail_ability'), __('Mengatur email'), __('Server dan alamat pengirim email, email uji, dan CC.')],
            ['pengaturan', config('lir-kit.design_ability'), __('Mengatur desain'), __('Warna, huruf, sidebar, dan tampilan halaman masuk.')],
            ['sistem', config('lir-kit.health_ability'), config('lir-kit.queue_ability') === null ? __('Memantau sistem (kesiapan, antrean, jadwal)') : __('Memantau kesiapan sistem'), __('Melihat hasil pemeriksaan kesiapan aplikasi.')],
            ['sistem', config('lir-kit.queue_ability'), __('Melihat antrean & jadwal'), __('Memantau job dan tugas terjadwal, serta mengulang atau menghapus job gagal.')],
            ...($integrations ? [
                ['integrasi', self::apiAbility(), __('Mengelola token API'), __('Membuat, memperbarui, dan mencabut token yang dipakai aplikasi luar.')],
                ['integrasi', self::webhooksAbility(), __('Mengelola webhook'), __('Mendaftarkan alamat yang diberi tahu saat ada kejadian, dan melihat riwayat kirimnya.')],
                ['integrasi', self::whatsappAbility(), __('Mengatur WhatsApp'), __('Gateway, token, dan template pesan WhatsApp perusahaan ini.')],
                ['integrasi', self::telegramAbility(), __('Mengatur Telegram'), __('Bot, chat tujuan, dan template pesan Telegram perusahaan ini.')],
                ['integrasi', self::paymentAbility(), __('Mengatur pembayaran'), __('Kunci Midtrans atau Xendit dan mode uji perusahaan ini.')],
            ] : []),
            ['sistem', config('lir-kit.docs_ability'), __('Membaca panduan pengguna'), __('Membuka panduan pemakaian aplikasi di halaman Dokumentasi.')],
            ['sistem', config('lir-kit.changelog_ability'), __('Membaca riwayat perubahan'), __('Membuka catatan apa yang baru di tiap versi.')],
            ['sistem', self::commandsAbility(), __('Melihat daftar perintah artisan (khusus superadmin)'), __('Daftar perintah terminal beserta kapan dipakai.')],
            ['sistem', self::docsUsageAbility(), __('Membaca cara pakai untuk pengembang (khusus superadmin)'), __('Perintah sehari-hari untuk memasang dan memperbarui kit.')],
            ['sistem', self::docsSetupAbility(), __('Membaca penerapan untuk pengembang (khusus superadmin)'), __('Langkah memasang kit di proyek.')],
            ['sistem', self::docsEnvAbility(), __('Membaca pengaturan .env (khusus superadmin)'), __('Semua variabel LIR_ di berkas .env server.')],
        ] as [$menu, $key, $label, $description]) {
            if (is_string($key) && $key !== '') {
                $kit[$key] ??= [$menu, $label, $description];
            }
        }

        // Hak kit dikelompokkan sesuai menunya, agar editor peran mudah dibaca.
        $groups = [];

        foreach (['akses' => __('Akses'), 'pengaturan' => __('Pengaturan'), 'integrasi' => __('Integrasi'), 'sistem' => __('Sistem')] as $menu => $title) {
            $permissions = collect($kit)
                ->filter(fn (array $item) => $item[0] === $menu)
                ->map(fn (array $item, string $key) => ['key' => $key, 'label' => $item[1], 'description' => $item[2]])
                ->values()
                ->all();

            if ($permissions !== []) {
                $groups[] = ['label' => $title, 'permissions' => $permissions];
            }
        }

        foreach ((array) config('lir-kit.permissions', []) as $label => $permissions) {
            $groups[] = [
                'label' => (string) $label,
                'permissions' => collect((array) $permissions)->map(fn ($text, $key) => ['key' => (string) $key, 'label' => (string) $text])->values()->all(),
            ];
        }

        return $groups;
    }

    /**
     * Grup yang ditawarkan editor peran: groups() tanpa centang yang tidak mengubah apa pun. Dengan perusahaan terpisah,
     * pemeriksaan kesiapan hanya untuk superadmin (dan Antrean & Jadwal bila hak sendirinya diatur, hanya di perusahaan default), dan begitu menu, log audit, email pengirim, dan desain punya ability
     * sendiri, begitu juga semua yang masih di bawah ability umum, kecuali di perusahaan default, tempat ability itu
     * membuka masuk, SSO, aturan sesi, dan situs. keys() tetap memuat semuanya, agar superadmin tetap lolos.
     *
     * @return list<array{label: string, permissions: list<array{key: string, label: string}>}>
     */
    public function assignableGroups(): array
    {
        $groups = $this->groups();
        $restricted = $this->superadminOnly();

        // Hak khusus superadmin hanya terlihat oleh superadmin: admin tidak bisa menyalakan atau mematikannya.
        if (! app(SuperadminVisibility::class)->isSuperadmin(auth()->user())) {
            $groups = $this->without($groups, $restricted);
        }

        if (! Tenancy::isolates()) {
            return $groups;
        }

        $idle = [config('lir-kit.health_ability')];

        $needed = [config('lir-kit.menu_ability'), config('lir-kit.audit_ability'), config('lir-kit.mail_ability'), config('lir-kit.design_ability')];

        $inMain = auth()->check() && app(Tenancy::class)->current()?->isMain() === true;

        // Antrean & Jadwal dengan hak sendiri bisa dipakai di perusahaan default (routes: lir.platform:main), seperti halaman
        // aplikasi lainnya; di perusahaan lain hak itu tidak berarti.
        if (! $inMain) {
            $idle[] = config('lir-kit.queue_ability');
        }

        if (! $inMain && ! in_array(null, $needed, true)) {
            $idle[] = config('lir-kit.ability');
        }

        return $this->without($groups, $idle);
    }

    /**
     * Grup tanpa hak yang disebut (selalu hak kit); grup yang jadi kosong ikut dibuang.
     *
     * @param  list<array{label: string, permissions: list<array{key: string, label: string}>}>  $groups
     * @param  list<mixed>  $keys
     * @return list<array{label: string, permissions: list<array{key: string, label: string}>}>
     */
    private function without(array $groups, array $keys): array
    {
        foreach ($groups as $index => $group) {
            $groups[$index]['permissions'] = array_values(array_filter($group['permissions'], fn (array $permission) => ! in_array($permission['key'], $keys, true)));
        }

        return array_values(array_filter($groups, fn (array $group) => $group['permissions'] !== []));
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return collect($this->groups())->flatMap(fn (array $g) => array_column($g['permissions'], 'key'))->unique()->values()->all();
    }

    public function knows(string $ability): bool
    {
        return in_array($ability, $this->keys(), true);
    }

    public static function usersAbility(): string
    {
        return config('lir-kit.users_ability') ?? config('lir-kit.ability');
    }

    public static function rolesAbility(): string
    {
        return config('lir-kit.roles_ability') ?? config('lir-kit.ability');
    }

    public static function designAbility(): string
    {
        return config('lir-kit.design_ability') ?? config('lir-kit.ability');
    }

    public static function healthAbility(): string
    {
        return config('lir-kit.health_ability') ?? config('lir-kit.ability');
    }

    /**
     * Antrean & Jadwal: 'queue_ability', atau yang dipakai Kesiapan Sistem selama belum dipisah (proyek lama tetap jalan).
     */
    public static function queueAbility(): string
    {
        return config('lir-kit.queue_ability') ?? self::healthAbility();
    }


    public static function docsAbility(): string
    {
        return config('lir-kit.docs_ability') ?? config('lir-kit.ability');
    }

    /**
     * Ability riwayat perubahan; selama belum diatur mengikuti hak panduan pengguna.
     */
    public static function changelogAbility(): string
    {
        return config('lir-kit.changelog_ability') ?? self::docsAbility();
    }

    /**
     * Ability halaman Perintah Artisan. Tidak pernah jatuh ke 'ability' umum: halaman ini khusus superadmin.
     */
    public static function commandsAbility(): string
    {
        return (string) (config('lir-kit.commands_ability') ?: 'lir-kit.commands');
    }

    /**
     * Ability topik Cara pakai. Seperti dua di bawahnya, tidak pernah jatuh ke hak umum: isinya untuk pengembang dan
     * pengelola server, khusus superadmin.
     */
    public static function docsUsageAbility(): string
    {
        return (string) (config('lir-kit.docs_usage_ability') ?: 'lir-kit.docs.usage');
    }

    public static function docsSetupAbility(): string
    {
        return (string) (config('lir-kit.docs_setup_ability') ?: 'lir-kit.docs.setup');
    }

    public static function docsEnvAbility(): string
    {
        return (string) (config('lir-kit.docs_env_ability') ?: 'lir-kit.docs.env');
    }

    /**
     * Topik dokumentasi yang boleh dibaca orang ini; tiap topik punya haknya sendiri.
     *
     * @return list<string>
     */
    public function readableDocs(?Authenticatable $user): array
    {
        if ($user === null) {
            return [];
        }

        $gate = Gate::forUser($user);

        return array_keys(array_filter([
            'panduan' => $gate->allows(self::docsAbility()),
            'changelog' => $gate->allows(self::changelogAbility()),
            'cara-pakai' => $this->canUseSuperadminOnly($user, self::docsUsageAbility()),
            'penerapan' => $this->canUseSuperadminOnly($user, self::docsSetupAbility()),
            'env' => $this->canUseSuperadminOnly($user, self::docsEnvAbility()),
        ]));
    }

    /**
     * Hak yang hanya boleh dilihat dan diberikan superadmin.
     *
     * @return list<string>
     */
    public function superadminOnly(): array
    {
        return [self::commandsAbility(), self::docsUsageAbility(), self::docsSetupAbility(), self::docsEnvAbility()];
    }

    /**
     * Apakah orang ini boleh membuka halaman Perintah Artisan: superadmin, atau yang perannya diberi hak itu oleh superadmin.
     */
    public function canViewCommands(?Authenticatable $user): bool
    {
        return $this->canUseSuperadminOnly($user, self::commandsAbility());
    }


    private function canUseSuperadminOnly(?Authenticatable $user, string $ability): bool
    {
        if ($user === null) {
            return false;
        }

        if (! Features::enabled(Features::ACCESS)) {
            return Gate::forUser($user)->allows($ability);
        }

        return app(SuperadminVisibility::class)->isSuperadmin($user) || $this->allows($user, $ability);
    }

    public static function mailAbility(): string
    {
        return config('lir-kit.mail_ability') ?? config('lir-kit.ability');
    }

    /**
     * Hak token API. Seperti empat hak integrasi lain di bawahnya, tidak pernah jatuh ke 'ability' umum: tanpa hak ini
     * fiturnya tertutup, dan hanya diberikan lewat peran di tiap perusahaan.
     */
    public static function apiAbility(): string
    {
        return (string) (config('lir-kit.api_ability') ?: 'lir-kit.api');
    }

    public static function webhooksAbility(): string
    {
        return (string) (config('lir-kit.webhooks_ability') ?: 'lir-kit.webhooks');
    }

    public static function whatsappAbility(): string
    {
        return (string) (config('lir-kit.whatsapp_ability') ?: 'lir-kit.whatsapp');
    }

    public static function telegramAbility(): string
    {
        return (string) (config('lir-kit.telegram_ability') ?: 'lir-kit.telegram');
    }

    public static function paymentAbility(): string
    {
        return (string) (config('lir-kit.payment_ability') ?: 'lir-kit.payment');
    }

    /**
     * Hak tiap bagian di Pengaturan > Integrasi.
     *
     * @return array<string, string> whatsapp, telegram, payment => ability
     */
    public static function integrationAbilities(): array
    {
        return ['whatsapp' => self::whatsappAbility(), 'telegram' => self::telegramAbility(), 'payment' => self::paymentAbility()];
    }

    public static function auditAbility(): string
    {
        return config('lir-kit.audit_ability') ?? config('lir-kit.ability');
    }

    /**
     * Semua hak yang dipegang orang ini (semuanya untuk superadmin).
     *
     * @return list<string>
     */
    public function permissionsOf(?Authenticatable $user): array
    {
        if ($user === null) {
            return [];
        }

        $id = (string) $user->getAuthIdentifier();
        $scope = Tenancy::isolates() ? app(Tenancy::class)->scopeId() : '';

        return $this->memo[$scope.':'.$id] ??= $this->load($id, $scope);
    }

    public function allows(?Authenticatable $user, string $permission): bool
    {
        return in_array($permission, $this->permissionsOf($user), true);
    }

    /**
     * @return Collection<int, Role>
     */
    public function rolesOf(Authenticatable|string|int $user): Collection
    {
        $id = $user instanceof Authenticatable ? (string) $user->getAuthIdentifier() : (string) $user;

        return Role::query()->whereIn('id', $this->pivot()->where('user_id', $id)->pluck('role_id'))->orderBy('name')->get();
    }

    /**
     * Mengganti peran seorang pengguna.
     *
     * @param  list<int|string>  $roleIds
     */
    public function syncRoles(int|string $userId, array $roleIds): void
    {
        $userId = (string) $userId;
        $valid = Role::query()->whereIn('id', $roleIds)->pluck('id')->all();

        DB::transaction(function () use ($userId, $valid) {
            // Hanya peran tenant ini yang diganti; peran pengguna yang sama di tenant lain tetap.
            $this->pivot()->where('user_id', $userId)->whereIn('role_id', Role::query()->pluck('id'))->delete();

            foreach ($valid as $roleId) {
                $this->pivot()->insert(['role_id' => $roleId, 'user_id' => $userId]);
            }
        });

        $this->forget();
    }

    /**
     * Peran bawaan yang memegang semua hak; dibuat saat pertama kali dibutuhkan.
     */
    public function superadminRole(): Role
    {
        // Dengan perusahaan terpisah tetap hanya satu, dan milik aplikasi.
        $query = Tenancy::isolates() ? Role::withoutGlobalScope('tenant') : Role::query();

        return $query->firstOrCreate(
            ['key' => Role::SUPERADMIN] + (Tenancy::isolates() ? ['tenant_id' => '0'] : []),
            ['name' => __('Superadmin'), 'description' => __('Memegang semua hak akses.'), 'is_system' => true],
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    public function syncPermissions(Role $role, array $permissions): void
    {
        $permissions = array_values(array_intersect(array_unique($permissions), $this->keys()));

        DB::transaction(function () use ($role, $permissions) {
            RolePermission::query()->where('role_id', $role->getKey())->delete();

            foreach ($permissions as $permission) {
                RolePermission::query()->create(['role_id' => $role->getKey(), 'permission' => $permission]);
            }
        });

        $this->forget();
    }

    /**
     * Key untuk peran baru yang belum dipakai peran lain di tenant ini.
     */
    public function uniqueKey(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'peran';
        $key = $base;
        $n = 2;

        while (Role::query()->where('key', $key)->exists()) {
            $key = $base.'_'.$n++;
        }

        return $key;
    }

    /**
     * Jumlah pengguna yang memegang peran superadmin.
     */
    public function superadminCount(): int
    {
        return $this->pivot()->where('role_id', $this->superadminRole()->getKey())->count();
    }

    /**
     * Jumlah pengguna per peran, dengan key id peran.
     *
     * @return array<int|string, int>
     */
    public function userCounts(): array
    {
        return $this->pivot()->selectRaw('role_id, count(*) as total')->groupBy('role_id')->pluck('total', 'role_id')->map(fn ($n) => (int) $n)->all();
    }

    public function forget(): void
    {
        $this->memo = [];
    }

    /**
     * @return list<string>
     */
    private function load(string $id, string $scope = ''): array
    {
        $roles = Role::query()->whereIn('id', $this->pivot()->where('user_id', $id)->pluck('role_id'))->with('permissions')->get();

        if ($roles->contains(fn (Role $role) => $role->key === Role::SUPERADMIN)) {
            return $this->keys();
        }

        $permissions = $roles->flatMap(fn (Role $role) => $role->permissions->pluck('permission'));

        return $permissions->unique()->values()->all();
    }

    /**
     * Isi bawaan peran "Admin" perusahaan baru: pengaturan, pengguna, menu, log audit, email pengirim, dan desain.
     * Peran & Hak Akses dan integrasi tidak termasuk: diberikan lewat editor peran bila perlu.
     *
     * @return list<string>
     */
    public static function companyAdminAbilities(): array
    {
        return array_values(array_unique(array_filter([
            config('lir-kit.ability'), self::usersAbility(), config('lir-kit.menu_ability'),
            self::auditAbility(), self::mailAbility(), self::designAbility(),
        ])));
    }

    /**
     * Jumlah orang di tenant ini yang bisa mengelola peran: pemegang hak Peran & Hak Akses lewat peran, ditambah
     * superadmin yang menjadi anggotanya.
     */
    public function roleManagers(): int
    {
        $roles = Role::query()->where('is_system', false)
            ->whereHas('permissions', fn ($query) => $query->where('permission', self::rolesAbility()))
            ->pluck('id');
        $holders = $this->pivot()->whereIn('role_id', $roles)->distinct()->pluck('user_id');

        $superadmins = $this->pivot()->where('role_id', $this->superadminRole()->getKey());
        $scope = Tenancy::isolates() ? app(Tenancy::class)->scopeId() : '';

        if (ctype_digit($scope) && $scope !== '0') {
            $superadmins->whereIn('user_id', app(Tenancy::class)->members()->where('tenant_id', (int) $scope)->select('user_id'));
        }

        return $holders->merge($superadmins->pluck('user_id'))->map(fn ($id) => (string) $id)->unique()->count();
    }

    /**
     * Menjalankan perubahan peran, dan membatalkannya bila tidak ada lagi orang yang memegang hak Peran & Hak Akses
     * padahal sebelumnya ada: perusahaan tidak boleh terkunci dari editor perannya sendiri.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     *
     * @throws ValidationException
     */
    public function keepingRoleManager(string $field, Closure $change): mixed
    {
        // Superadmin selalu bisa membukanya kembali, jadi perubahannya tidak dibatasi.
        if (app(SuperadminVisibility::class)->isSuperadmin(auth()->user())) {
            return $change();
        }

        $before = $this->roleManagers();

        return DB::transaction(function () use ($before, $change, $field) {
            $result = $change();
            $this->forget();

            if ($before > 0 && $this->roleManagers() === 0) {
                throw ValidationException::withMessages([$field => __('Harus ada setidaknya satu orang yang memegang hak Peran & Hak Akses di perusahaan ini.')]);
            }

            return $result;
        });
    }
    private function pivot(): Builder
    {
        return DB::table(config('lir-kit.tables.role_user', 'lir_role_user'));
    }
}
