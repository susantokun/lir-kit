<?php

namespace Lir\Kit\Http\Controllers;

use Lir\Kit\Services\Notifier;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\EmailChange;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\CompanyUsers;
use Lir\Kit\Services\TenantInvitations;
use Lir\Kit\Services\SessionTracker;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\Webhooks;
use Lir\Kit\Services\UserInvitation;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Services\UserPhone;
use Lir\Kit\Services\UserProfile;
use Lir\Kit\Support\AccountStatus;
use Lir\Kit\Support\Licensing\LicenseState;
use Lir\Kit\Support\RolePublicId;
use Lir\Kit\Support\UserPublicId;

/**
 * Layar Pengguna: tampilkan, undang, ubah (nama, email, status, peran, kata sandi), dan hapus orang. Pengguna tetap
 * milik aplikasi; kit menjangkaunya lewat UserDirectory dan hanya menambahkan peran.
 */
class UsersController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(
        private UserDirectory $users,
        private Access $access,
        private LoginHooks $hooks,
        private UserInvitation $invitation,
        private LicenseState $license,
        private SuperadminVisibility $visibility,
        private UsernameLogin $logins,
        private UserPhone $phones,
        private SessionTracker $sessions,
        private UserPublicId $publicIds,
        private RolePublicId $rolePublicIds,
        private UserProfile $profile,
        private CompanyUsers $companyUsers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize(Access::usersAbility());

        $search = trim((string) $request->query('q', ''));
        $query = $this->visible();

        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $columns = array_values(array_filter([
                'name', 'email',
                $this->logins->enabled() ? $this->logins->column() : null,
                $this->phones->enabled() ? $this->phones->column() : null,
            ]));
            $query->where(function ($q) use ($columns, $like) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        if ($request->filled('role')) {
            $holders = DB::table(config('lir-kit.tables.role_user', 'lir_role_user'))
                ->where('role_id', $this->rolePublicIds->keyFor((string) $request->query('role')) ?? 0)->pluck('user_id');
            $query->whereIn($query->getModel()->getKeyName(), $holders);
        }

        if ($this->users->supportsStatus() && in_array($request->query('status'), $this->profile->statuses(), true)) {
            $query->where('status', $request->query('status'));
        }

        if ($request->query('verification') === 'unverified' && $this->supportsVerification()) {
            $query->whereNull('email_verified_at');
        }

        $page = $query->orderBy('name')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => $this->present($page->getCollection()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()],
            'roles' => $this->roleChoices(),
            'supports_username' => $this->logins->enabled(),
            'supports_phone' => $this->phones->enabled(),
            'supports_activity' => $this->sessions->activity([]) !== null,
            'supports_status' => $this->users->supportsStatus(),
            'supports_verification' => $this->supportsVerification(),
            'supports_reset_link' => $this->canSendResetLink(),
            'supports_verification_mail' => $this->users->query()->getModel() instanceof MustVerifyEmail,
            'stats' => $this->stats(),
            // Perusahaan yang membatasi daftar; null bila pengguna tidak dipisah per perusahaan.
            'company' => $this->companyUsers->company()?->name,
            'supports_profile' => $this->profile->enabled() ? $this->profile->supports() : null,
            'statuses' => $this->users->supportsStatus() ? $this->profile->statuses() : [],
        ]);
    }

    /**
     * Jumlah untuk kartu di atas daftar, apa pun pencarian atau saringannya: semua, dan (bila akun punya status) jumlah
     * aktif dan nonaktif.
     *
     * @return array{total: int, active: int|null, inactive: int|null}
     */
    private function stats(): array
    {
        $total = $this->visible()->count();

        if (! $this->users->supportsStatus()) {
            return ['total' => $total, 'active' => null, 'inactive' => null];
        }

        return [
            'total' => $total,
            'active' => $this->visible()->where('status', 'active')->count(),
            // Semua yang tidak aktif: dimatikan, ditangguhkan, atau diblokir.
            'inactive' => $this->visible()->whereIn('status', array_values(array_diff($this->profile->statuses(), [AccountStatus::ACTIVE])))->count(),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize(Access::usersAbility());

        if (($invited = $this->inviteExisting($request)) !== null) {
            return $invited;
        }

        $this->normalizeUsername($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique($this->users->table(), 'email')],
            'roles' => ['array'],
            'roles.*' => [$this->rolePublicIds->enabled() ? 'string' : 'integer'],
            'send_invitation' => ['boolean'],
            'email_verified' => ['boolean'],
        ] + $this->usernameRules() + $this->phoneRules() + $this->accountRules($request), $this->fieldMessages());
        $roleIds = $this->validRoleIds($data['roles'] ?? []);
        $this->license->guardUserQuota();
        $company = $this->companyFor($request);

        $attributes = ['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'] ?? Str::random(40))];

        if ($this->users->supportsStatus()) {
            $attributes['status'] = $data['status'] ?? 'active';
        }

        $attributes += $this->profile->attributes($data);

        if ($this->logins->enabled()) {
            $attributes[$this->logins->column()] = $data['username'] ?? $this->logins->suggest($data['email']);
        }

        if ($this->phones->enabled() && isset($data['phone'])) {
            $attributes[$this->phones->column()] = $data['phone'];
        }

        if ($this->publicIds->enabled()) {
            $attributes[$this->publicIds->column()] = $this->publicIds->generate();
        }

        $verifies = $this->supportsVerification() && array_key_exists('email_verified', $data);

        if ($verifies && $data['email_verified']) {
            $attributes['email_verified_at'] = now();
        }

        $user = DB::transaction(function () use ($attributes, $roleIds, $company) {
            $user = $this->users->create($attributes);
            $this->access->syncRoles($user->getKey(), $roleIds);

            if ($company !== null) {
                app(Tenancy::class)->add($company, $user->getKey(), Tenant::MEMBER);
            }

            return $user;
        });

        // Sengaja belum diverifikasi: aplikasi yang mewajibkan email terverifikasi mengirim tautannya sekarang. Undangan
        // sudah memverifikasi email saat diterima, jadi tautan verifikasi hanya dikirim bila tanpa undangan.
        if ($verifies && ! $data['email_verified'] && ! ($data['send_invitation'] ?? true) && $user instanceof MustVerifyEmail) {
            $user->sendEmailVerificationNotification();
        }

        if ($data['send_invitation'] ?? true) {
            $this->invitation->send($user, $request->user());
        }

        $this->announce('user.created', $user);
        $this->hooks->audit('tambah_pengguna', $request->user(), null, ['email' => $user->getAttribute('email'), 'roles' => $roleIds] + ($verifies ? ['email_terverifikasi' => (bool) $data['email_verified']] : []));

        return response()->json(['data' => $this->present(collect([$user]))[0]], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::usersAbility());
        $user = $this->find($id);
        $this->normalizeUsername($request);

        if (! $this->companyUsers->manageable($request->user(), $user->getKey())) {
            return $this->updateRolesOnly($request, $user);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique($this->users->table(), 'email')->ignore($user->getKey(), $user->getKeyName())],
            'roles' => ['array'],
            'roles.*' => [$this->rolePublicIds->enabled() ? 'string' : 'integer'],
            'email_verified' => ['sometimes', 'boolean'],
        ] + $this->usernameRules($user) + $this->phoneRules() + $this->accountRules($request, $user), $this->fieldMessages());
        $roleIds = $this->keepingHiddenRoles($user, $this->validRoleIds($data['roles'] ?? []));
        $isSelf = (string) $user->getKey() === (string) $request->user()?->getAuthIdentifier();

        $leaving = ($data['status'] ?? 'active') !== 'active';

        if ($isSelf && $leaving) {
            $this->fail(__('Anda tidak bisa menonaktifkan akun Anda sendiri.'));
        }

        if (filled($data['password'] ?? null)) {
            $this->guardPassword($request, $user, $isSelf);
        }

        if ($this->users->supportsStatus() && ($data['status'] ?? null) === 'active' && ! in_array($user->getAttribute('status'), [null, 'active'], true)) {
            $this->license->guardUserQuota();
        }

        $this->guardLastSuperadmin($user, $roleIds, $leaving);

        $before = ['name' => $user->getAttribute('name'), 'email' => $user->getAttribute('email'), 'roles' => $this->access->rolesOf($user->getKey())->pluck('id')->all()];

        $attributes = ['name' => $data['name'], 'email' => $data['email']];

        if ($this->logins->enabled() && isset($data['username'])) {
            $attributes[$this->logins->column()] = $data['username'];
        }

        // Dikirim kosong berarti "hapus nomor"; tidak dikirim berarti dibiarkan.
        if ($this->phones->enabled() && array_key_exists('phone', $data)) {
            $attributes[$this->phones->column()] = $data['phone'];
        }

        if ($this->users->supportsStatus() && isset($data['status'])) {
            $attributes['status'] = $data['status'];
        }

        $attributes += $this->profile->attributes($data);

        // Verifikasi milik alamat lama tidak ikut pindah: email baru terverifikasi hanya bila admin mencentangnya.
        $emailChanged = strcasecmp((string) $user->getAttribute('email'), $data['email']) !== 0;
        $verifies = $this->supportsVerification() && (array_key_exists('email_verified', $data) || $emailChanged);
        $vouched = (bool) ($data['email_verified'] ?? false);

        if ($verifies) {
            $attributes['email_verified_at'] = $vouched ? ($emailChanged ? now() : ($user->getAttribute('email_verified_at') ?? now())) : null;
        }

        if (filled($data['password'] ?? null)) {
            $attributes += $this->passwordAttributes($user, $data['password']);
        }

        DB::transaction(function () use ($user, $attributes, $roleIds) {
            $this->users->update($user, $attributes);
            $this->access->keepingRoleManager('roles', fn () => $this->access->syncRoles($user->getKey(), $roleIds));
        });

        // Orang yang tidak boleh masuk lagi, atau yang kata sandinya diganti, dikeluarkan dari semua tempat.
        if (($this->profile->enabled() && $leaving) || filled($data['password'] ?? null)) {
            $this->sessions->endAll($user->getKey());
        }

        if ($verifies && $emailChanged && ! $vouched && $user instanceof MustVerifyEmail) {
            $user->refresh()->sendEmailVerificationNotification();
        }

        $this->noticeRoles($request, $user, $before['roles'], $roleIds);
        $this->announce('user.updated', $user);
        $this->hooks->audit('ubah_pengguna', $request->user(), $before, ['name' => $data['name'], 'email' => $data['email'], 'status' => $data['status'] ?? null, 'roles' => $roleIds]);

        return response()->json(['data' => $this->present(collect([$user->refresh()]))[0]]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::usersAbility());
        $user = $this->find($id);

        if ((string) $user->getKey() === (string) $request->user()?->getAuthIdentifier()) {
            $this->fail(__('Anda tidak bisa menghapus akun Anda sendiri.'));
        }

        if (($detached = $this->detach($request, $user)) !== null) {
            return $detached;
        }

        $this->guardLastSuperadmin($user, [], true);
        // Ditanyakan sebelum peran dicabut: sesudahnya superadmin tampak seperti orang biasa.
        $wasSuperadmin = $this->visibility->holdsSuperadmin($user->getKey());

        DB::transaction(function () use ($user) {
            $this->access->keepingRoleManager('roles', fn () => $this->access->syncRoles($user->getKey(), []));
            $this->profile->forgetAvatar($user);
            EmailChange::forgetUser($user->getKey());

            if (Tenancy::enabled()) {
                app(Tenancy::class)->forgetUser($user->getKey());
            }

            $this->users->delete($user);
        });

        app(Notifier::class)->forgetUser($user->getKey());

        if (! $wasSuperadmin) {
            app(Webhooks::class)->dispatch('user.deleted', Webhooks::userData($user));
        }

        $this->hooks->audit('hapus_pengguna', $request->user(), ['email' => $user->getAttribute('email')], null);

        return response()->json(['ok' => true]);
    }

    /**
     * Mengirim ulang undangan (untuk yang belum pernah masuk).
     */
    public function invite(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::usersAbility());
        $user = $this->find($id);
        $this->companyUsers->guardManageable($request->user(), $user->getKey());
        $this->oncePerMinute('undangan', $user);
        $this->invitation->send($user, $request->user());
        $this->hooks->audit('undang_ulang_pengguna', $request->user(), null, ['email' => $user->getAttribute('email')]);

        return response()->json(['ok' => true]);
    }

    /**
     * Mengatur kata sandi baru untuk orang yang terkunci dan mengeluarkannya dari semua tempat. Bukan untuk akun sendiri
     * (itu di halaman profil), dan hanya Superadmin yang boleh melakukannya pada Superadmin.
     */
    public function resetPassword(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::usersAbility());
        $user = $this->find($id);

        $this->companyUsers->guardManageable($request->user(), $user->getKey());
        $this->guardPassword($request, $user, (string) $user->getKey() === (string) $request->user()?->getAuthIdentifier());

        $data = $request->validate(['password' => ['required', 'string', Password::defaults()]]);

        $this->users->update($user, $this->passwordAttributes($user, $data['password']));
        $this->sessions->endAll($user->getKey());
        app(Notifier::class)->send($user->getKey(), 'Kata sandi Anda diatur ulang', 'Admin mengganti kata sandi akun Anda. Bila Anda tidak memintanya, segera hubungi admin.', '/settings/security', [], 'security');
        $this->hooks->audit('reset_kata_sandi_pengguna', $request->user(), null, ['email' => $user->getAttribute('email')]);

        return response()->json(['ok' => true]);
    }

    /**
     * Mengirim email tautan bawaan Laravel untuk memilih kata sandi baru. Kata sandi dan sesinya tetap sampai tautan
     * dipakai. Batasannya sama dengan mengatur kata sandi untuknya.
     */
    public function sendResetLink(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::usersAbility());
        $user = $this->find($id);

        $this->companyUsers->guardManageable($request->user(), $user->getKey());
        $this->guardPassword($request, $user, (string) $user->getKey() === (string) $request->user()?->getAuthIdentifier());

        if (! $this->canSendResetLink()) {
            $this->fail(__('Aplikasi ini belum punya halaman atur ulang kata sandi.'));
        }

        $status = PasswordBroker::broker()->sendResetLink(['email' => $user->getAttribute('email')]);

        if ($status === PasswordBroker::RESET_THROTTLED) {
            $this->fail(__('Tautan baru saja dikirim. Tunggu sebentar sebelum mengirim lagi.'));
        }

        if ($status !== PasswordBroker::RESET_LINK_SENT) {
            $this->fail(__('Tautan tidak bisa dikirim ke akun ini.'));
        }

        $this->hooks->audit('kirim_tautan_kata_sandi', $request->user(), null, ['email' => $user->getAttribute('email')]);

        return response()->json(['ok' => true]);
    }

    /** Mengirim ulang email verifikasi kepada pengguna yang emailnya belum diverifikasi. */
    public function sendVerification(Request $request, string $id): JsonResponse
    {
        Gate::authorize(Access::usersAbility());
        $user = $this->find($id);

        $this->companyUsers->guardManageable($request->user(), $user->getKey());

        if (! $user instanceof MustVerifyEmail) {
            $this->fail(__('Aplikasi ini tidak mewajibkan verifikasi email.'));
        }

        if ($user->hasVerifiedEmail()) {
            $this->fail(__('Email pengguna ini sudah diverifikasi.'));
        }

        $this->oncePerMinute('verifikasi', $user);
        $user->sendEmailVerificationNotification();
        $this->hooks->audit('kirim_verifikasi_email', $request->user(), null, ['email' => $user->getAttribute('email')]);

        return response()->json(['ok' => true]);
    }

    /** Tautan butuh halaman tujuan: rute "password.reset" (ada di Fortify), atau alamat milik aplikasi. */
    private function canSendResetLink(): bool
    {
        return Route::has('password.reset') || ResetPassword::$createUrlCallback !== null;
    }

    /**
     * Dengan perusahaan terpisah, alamat yang sudah punya akun tidak langsung ditambahkan: pemiliknya diundang dan baru
     * bergabung setelah menerima. Null bila alamatnya baru, jadi akun dibuat seperti biasa.
     */
    private function inviteExisting(Request $request): ?JsonResponse
    {
        $company = $this->companyUsers->company();

        if ($company === null) {
            return null;
        }

        $email = mb_strtolower(trim((string) $request->validate(['email' => ['required', 'email', 'max:255']])['email']));
        $user = $this->users->query()->where('email', $email)->first();

        if ($user === null) {
            return null;
        }

        $member = $this->companyUsers->belongs($user->getKey());
        $hidden = $this->visibility->hidesUser($request->user(), $user->getKey());

        if ($member && ! $hidden) {
            throw ValidationException::withMessages(['email' => __('Orang ini sudah menjadi anggota.')]);
        }

        // Superadmin tersembunyi mendapat jawaban yang sama dengan orang lain.
        if (! $member) {
            $invitations = app(TenantInvitations::class);
            $invitations->guardSeat($company, $email);
            $invitations->send($company, $email, Tenant::MEMBER, $request->user());
            $this->hooks->audit('undang_anggota_perusahaan', $request->user(), null, ['perusahaan' => $company->name, 'email' => $email, 'level' => Tenant::MEMBER]);
        }

        return response()->json(['invited' => true], 202);
    }

    /**
     * Memberi tahu seseorang bahwa yang boleh dibukanya berubah.
     *
     * @param  array<int, int|string>  $before
     * @param  array<int, int|string>  $after
     */
    private function noticeRoles(Request $request, Model $user, array $before, array $after): void
    {
        $same = array_diff($before, $after) === [] && array_diff($after, $before) === [];

        if ($same || (string) $user->getKey() === (string) $request->user()?->getAuthIdentifier()) {
            return;
        }

        app(Notifier::class)->send($user->getKey(), 'Peran Anda diubah', 'Hak akses akun Anda berubah. Muat ulang halaman bila menu belum menyesuaikan.', null, [], 'membership');
    }

    /**
     * Orang yang akunnya bukan hanya milik perusahaan ini: hanya perannya di sini yang bisa diatur.
     */
    private function updateRolesOnly(Request $request, Model $user): JsonResponse
    {
        $data = $request->validate(['roles' => ['array'], 'roles.*' => [$this->rolePublicIds->enabled() ? 'string' : 'integer']]);

        foreach (['name' => $user->getAttribute('name'), 'email' => $user->getAttribute('email'), 'status' => $user->getAttribute('status') ?? 'active'] as $field => $value) {
            if ($request->filled($field) && (string) $request->input($field) !== (string) $value) {
                $this->fail($this->companyUsers->refusal());
            }
        }

        if ($request->filled('password')) {
            $this->fail($this->companyUsers->refusal());
        }

        $roleIds = $this->keepingHiddenRoles($user, $this->validRoleIds($data['roles'] ?? []));
        $this->guardLastSuperadmin($user, $roleIds, false);
        $before = $this->access->rolesOf($user->getKey())->pluck('id')->all();
        $this->access->keepingRoleManager('roles', fn () => $this->access->syncRoles($user->getKey(), $roleIds));
        $this->noticeRoles($request, $user, $before, $roleIds);
        $this->hooks->audit('ubah_pengguna', $request->user(), ['roles' => $before], ['email' => $user->getAttribute('email'), 'roles' => $roleIds]);

        return response()->json(['data' => $this->present(collect([$user]))[0]]);
    }

    /**
     * Menghapus orang yang juga anggota tempat lain hanya mengeluarkannya dari perusahaan ini; akunnya tetap. Null bila
     * akunnya hanya milik perusahaan ini dan akan dihapus.
     */
    private function detach(Request $request, Model $user): ?JsonResponse
    {
        $company = $this->companyUsers->company();

        if ($company === null) {
            return null;
        }

        $tenancy = app(Tenancy::class);
        $key = $user->getKey();

        if (! $this->companyUsers->mayActOn($request->user(), $key)) {
            $this->fail($this->companyUsers->refusal());
        }

        if ($tenancy->levelOf($key, $company) === Tenant::OWNER && $tenancy->owners($company) <= 1) {
            $this->fail(__('Harus ada setidaknya satu pemilik.'));
        }

        if ($this->companyUsers->manageable($request->user(), $key) && $tenancy->countOf($key) <= 1) {
            return null;
        }

        $tenancy->actingAs((int) $company->getKey(), fn () => $this->access->keepingRoleManager('user', fn () => $tenancy->remove($company, $key)));
        $this->announce('user.deleted', $user);
        $this->hooks->audit('keluarkan_pengguna', $request->user(), ['email' => $user->getAttribute('email'), 'perusahaan' => $company->name], null);

        return response()->json(['ok' => true, 'detached' => true]);
    }

    /**
     * Webhook mengabarkan soal orang, tidak pernah soal superadmin, yang bukan milik perusahaan.
     */
    private function announce(string $event, Model $user): void
    {
        if (Webhooks::enabled() && ! $this->visibility->holdsSuperadmin($user->getKey())) {
            app(Webhooks::class)->dispatch($event, Webhooks::userData($user->refresh()));
        }
    }

    /**
     * Orang yang ditambahkan di sini masuk ke perusahaan tempat admin bekerja, dalam batas penggunanya.
     */
    private function companyFor(Request $request): ?Tenant
    {
        if (! Tenancy::enabled()) {
            return null;
        }

        $tenancy = app(Tenancy::class);
        $company = $this->companyUsers->company() ?? $tenancy->current($request->user()) ?? $tenancy->main();
        $members = $tenancy->members()->where('tenant_id', $company->getKey())->pluck('user_id')
            ->reject(fn ($id) => $this->visibility->holdsSuperadmin($id))->count();
        app(Subscription::class)->guardUserLimit($company, $members);

        return $company;
    }

    private function guardPassword(Request $request, Model $user, bool $isSelf): void
    {
        if ($isSelf) {
            $this->fail(__('Gunakan halaman Profil untuk mengubah kata sandi Anda sendiri.'));
        }

        if ($this->visibility->holdsSuperadmin($user->getKey()) && ! $this->visibility->isSuperadmin($request->user())) {
            $this->fail(__('Hanya Superadmin yang bisa mengatur ulang kata sandi Superadmin.'));
        }
    }

    /**
     * @return array<string, string>
     */
    private function passwordAttributes(Model $user, string $password): array
    {
        $attributes = ['password' => Hash::make($password)];

        // Token "ingat saya" baru, agar browser yang diingat tidak bisa masuk lagi.
        if ($user instanceof Authenticatable && array_key_exists($user->getRememberTokenName(), $user->getAttributes())) {
            $attributes[$user->getRememberTokenName()] = Str::random(60);
        }

        return $attributes;
    }

    /**
     * Aturan status, kata sandi opsional, dan kolom profil.
     *
     * @return array<string, list<mixed>>
     */
    private function accountRules(Request $request, ?Model $user = null): array
    {
        $rules = ['status' => ['nullable', Rule::in($this->profile->statuses())]] + $this->profile->rules($request->all(), $user);

        if ($this->profile->enabled()) {
            $rules['password'] = ['sometimes', 'nullable', 'string', 'confirmed', Password::defaults()];
        }

        return $rules;
    }

    private function supportsVerification(): bool
    {
        return Schema::connection($this->users->query()->getModel()->getConnectionName())->hasColumn($this->users->table(), 'email_verified_at');
    }

    private function find(string $id): Model
    {
        $key = $this->publicIds->keyFor($id) ?? abort(404);

        // Superadmin tersembunyi menjawab "tidak ditemukan", sama dengan id yang tidak ada.
        abort_if($this->visibility->hidesUser(request()->user(), $key), 404);
        // Orang di luar perusahaan aktif dianggap tidak ada.
        abort_unless($this->companyUsers->belongs($key), 404);

        return $this->users->find($key) ?? abort(404);
    }

    /**
     * Pengguna yang boleh diketahui orang yang melihat.
     */
    private function visible(): Builder
    {
        $query = $this->companyUsers->restrict($this->users->query());
        $hidden = $this->visibility->hiddenUserIds(request()->user());

        return $hidden === [] ? $query : $query->whereNotIn($query->getModel()->getQualifiedKeyName(), $hidden);
    }

    private function visibleRoles(): Builder
    {
        return Role::query()->when($this->visibility->hidesRole(request()->user()), fn (Builder $query) => $query->where('key', '!=', Role::SUPERADMIN));
    }

    /**
     * Yang tidak bisa melihat peran superadmin juga tidak bisa mencabutnya, mis. dari akunnya sendiri.
     *
     * @param  list<int>  $roleIds
     * @return list<int>
     */
    private function keepingHiddenRoles(Model $user, array $roleIds): array
    {
        if (! $this->visibility->hidesRole(request()->user())) {
            return $roleIds;
        }

        $held = $this->access->rolesOf($user->getKey())->where('key', Role::SUPERADMIN)->map(fn (Role $r) => (int) $r->getKey())->all();

        return array_values(array_unique([...$roleIds, ...$held]));
    }

    private function normalizeUsername(Request $request): void
    {
        if ($this->logins->enabled() && $request->has('username')) {
            $request->merge(['username' => UsernameLogin::normalize($request->input('username'))]);
        }
    }

    /**
     * Opsional, agar layar dari sebelum ada username tetap jalan; form kit saat ini memintanya.
     *
     * @return array<string, list<mixed>>
     */
    private function usernameRules(?Model $user = null): array
    {
        return $this->logins->enabled() ? ['username' => ['sometimes', 'nullable', ...$this->logins->rules($user)]] : [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function phoneRules(): array
    {
        return $this->phones->enabled() ? ['phone' => $this->phones->rules()] : [];
    }

    /**
     * @return array<string, string>
     */
    private function fieldMessages(): array
    {
        return [
            'username.regex' => __('Username hanya boleh berisi huruf kecil, angka, titik, strip, dan garis bawah.'),
            'phone.regex' => __('Nomor telepon berisi 6-30 angka, boleh diawali + dan diberi spasi, strip, atau kurung.'),
        ];
    }

    /**
     * Hanya id peran milik tenant ini, agar permintaan tidak bisa memberikan peran tenant lain.
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function validRoleIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map(fn ($id) => (int) $this->rolePublicIds->keyFor((string) $id), $ids)));
        $valid = $this->visibleRoles()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (count($valid) !== count($ids)) {
            throw ValidationException::withMessages(['roles' => __('Ada peran yang tidak dikenal.')]);
        }

        return $valid;
    }

    /**
     * Superadmin terakhir tidak bisa kehilangan perannya, dimatikan, atau dihapus, agar aplikasi tidak pernah tanpa superadmin.
     *
     * @param  list<int>  $newRoleIds
     */
    private function guardLastSuperadmin(Model $user, array $newRoleIds, bool $goingAway): void
    {
        $superadmin = $this->access->superadminRole();
        $holdsNow = $this->access->rolesOf($user->getKey())->contains(fn (Role $r) => $r->getKey() === $superadmin->getKey());
        $keeps = in_array($superadmin->getKey(), $newRoleIds, true) && ! $goingAway;

        if ($holdsNow && ! $keeps && $this->access->superadminCount() <= 1) {
            $this->fail(__('Harus ada setidaknya satu Superadmin yang aktif.'));
        }
    }

    /**
     * @param  Collection<int, Model>  $users
     * @return list<array<string, mixed>>
     */
    private function present(Collection $users): array
    {
        $ids = $users->map(fn (Model $u) => (string) $u->getKey())->all();
        $pivot = DB::table(config('lir-kit.tables.role_user', 'lir_role_user'))->whereIn('user_id', $ids)->get(['user_id', 'role_id'])->groupBy('user_id');
        $roles = $this->visibleRoles()->get()->keyBy('id');
        $withUsername = $this->logins->enabled();
        $withStatus = $this->users->supportsStatus();
        $suggestions = $withUsername ? $this->suggestions($users) : [];
        $activity = $this->sessions->activity($ids) ?? [];
        $viewer = request()->user();
        $separate = $this->companyUsers->company() !== null;

        return $users->map(fn (Model $user) => [
            'id' => $this->publicIds->of($user),
            'name' => $user->getAttribute('name'),
            'email' => $user->getAttribute('email'),
            'username' => $withUsername ? $user->getAttribute($this->logins->column()) : null,
            'suggested_username' => $suggestions[(string) $user->getKey()] ?? null,
            'phone' => $this->phones->of($user),
            'last_login_at' => $activity[(string) $user->getKey()]['last_login_at'] ?? null,
            'online' => $activity[(string) $user->getKey()]['online'] ?? false,
            'status' => $withStatus ? ($user->getAttribute('status') ?? 'active') : null,
            'roles' => collect($pivot->get((string) $user->getKey(), []))
                ->map(fn ($row) => $roles->get($row->role_id))->filter()
                ->map(fn (Role $r) => $this->roleSummary($r))->values()->all(),
        ] + ($separate ? [
            // False: hanya peran di sini yang bisa diubah. Menghapus lalu hanya mengeluarkannya dari perusahaan.
            'managed' => $this->companyUsers->manageable($viewer, $user->getKey()),
            'shared' => app(Tenancy::class)->countOf($user->getKey()) > 1,
        ] : []) + $this->profileOf($user))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function profileOf(Model $user): array
    {
        if (! $this->profile->enabled()) {
            return [];
        }

        $path = $this->profile->avatarPath($user);

        return [
            'email_verified' => $user->getAttribute('email_verified_at') !== null,
            'avatar' => $path === null ? null : route('lir-kit.users.avatar.show', $this->publicIds->of($user), false).'?v='.md5($path),
        ] + $this->profile->present($user);
    }

    /**
     * Username awal yang ditawarkan di form untuk tiap orang di daftar yang belum punya.
     *
     * @param  Collection<int, Model>  $users
     * @return array<string, string>
     */
    private function suggestions(Collection $users): array
    {
        $suggestions = [];

        foreach ($users as $user) {
            if (blank($user->getAttribute($this->logins->column()))) {
                $suggestions[(string) $user->getKey()] = $this->logins->suggest((string) $user->getAttribute('email'), $user, array_values($suggestions));
            }
        }

        return $suggestions;
    }

    /**
     * @return array{id: int|string, key: string, name: string}
     */
    private function roleSummary(Role $role): array
    {
        return ['id' => $this->rolePublicIds->of($role), 'key' => $role->key, 'name' => $role->name];
    }

    /**
     * Peran yang bisa dipilih, beserta keterangan dan hak yang dipegangnya per menu, untuk pratinjau di dialog peran.
     *
     * @return list<array<string, mixed>>
     */
    private function roleChoices(): array
    {
        // Sama dengan editor peran: hak yang tidak boleh dilihat orang ini tidak ikut disebut.
        $groups = $this->access->assignableGroups();

        return $this->visibleRoles()->with('permissions')->orderBy('name')->get()->map(function (Role $role) use ($groups) {
            $held = $role->permissions->pluck('permission')->all();

            return $this->roleSummary($role) + [
                'description' => $role->getAttribute('description'),
                'all' => $role->key === Role::SUPERADMIN,
                'groups' => $role->key === Role::SUPERADMIN ? [] : collect($groups)
                    ->map(fn (array $group) => [
                        'label' => $group['label'],
                        'permissions' => collect($group['permissions'])->whereIn('key', $held)->pluck('label')->unique()->values()->all(),
                    ])
                    ->filter(fn (array $group) => $group['permissions'] !== [])->values()->all(),
            ];
        })->all();
    }

    /** Satu kiriman per menit untuk tiap penerima, siapa pun admin yang mengirim, agar kotak masuknya tidak dibanjiri. */
    private function oncePerMinute(string $kind, Model $user): void
    {
        $key = "lir-kit:kirim-{$kind}:".$user->getKey();

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $this->fail(__('Email baru saja dikirim. Tunggu sebentar sebelum mengirim lagi.'));
        }

        RateLimiter::hit($key, 60);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['user' => $message]);
    }
}
