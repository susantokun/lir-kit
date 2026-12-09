<?php

namespace Lir\Kit\Http\Controllers;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Features;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\TenantInvitation;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Notifier;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\TenantInvitations;
use Lir\Kit\Support\Licensing\LicenseState;
use Lir\Kit\Support\UserPublicId;

/**
 * Perusahaan dan anggotanya. Hanya superadmin yang membuat dan menghapus perusahaan serta mengatur langganannya.
 * Pemegang ability pengaturan mengelola semuanya; selain itu pemilik dan admin mengelola miliknya. Orang bergabung
 * dengan menerima undangan. Tidak ada yang bisa mengubah akun orang lain di sini: hanya keanggotaan.
 */
class TenantsController extends Controller
{
    public function __construct(
        private Tenancy $tenancy,
        private UserDirectory $users,
        private UserPublicId $publicIds,
        private LoginHooks $hooks,
        private SuperadminVisibility $visibility,
        private Subscription $subscription,
        private SiteSettings $site,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->listing($request));
    }

    public function show(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);

        return response()->json($this->detail($request, $company));
    }

    public function store(Request $request, LicenseState $license): JsonResponse
    {
        abort_unless($this->tenancy->canCreate($request->user()), 403);

        $this->tidySlug($request);

        // Dibuat dulu, agar alamatnya dihitung sudah dipakai di bawah.
        $main = $this->tenancy->main();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            // Bila kosong, alamat mengikuti nama.
            'slug' => ['nullable', ...$this->slugRules($main)],
        ], $this->slugMessages());

        $max = $license->maxCompanies();

        if ($max !== null && Tenant::query()->count() >= $max) {
            $this->fail('name', __('Batas :count perusahaan dari license sudah tercapai.', ['count' => $max]));
        }

        $company = DB::transaction(function () use ($request, $data) {
            $company = Tenant::query()->create(['name' => trim($data['name']), 'slug' => $data['slug'] ?? null]);
            $this->tenancy->add($company, $request->user()->getAuthIdentifier(), Tenant::OWNER);
            // Perannya sudah ada sejak awal, tidak menunggu ada yang membukanya.
            $this->tenancy->provision($company);

            return $company;
        });

        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('tambah_perusahaan', $request->user(), null, ['name' => $company->name]));

        return response()->json($this->listing($request), 201);
    }

    public function update(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $this->guardWritable($request, $company);
        $this->tidySlug($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['sometimes', 'required', ...$this->slugRules($company, $company)],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->slugMessages());

        $before = ['name' => $company->name, 'slug' => $company->slug, 'is_active' => $company->is_active];
        $slug = (string) ($data['slug'] ?? $company->slug);

        // Alamat baru merusak tautan yang disimpan orang, jadi harus pemilik.
        if ($slug !== $company->slug) {
            $this->authorizeLevel($request, $company, [Tenant::OWNER]);

            if ($company->isMain()) {
                $this->fail('slug', __('Slug perusahaan utama tidak bisa diubah.'));
            }
        }
        $active = (bool) ($data['is_active'] ?? $company->is_active);

        if ($active !== $company->is_active) {
            $this->authorizeLevel($request, $company, [Tenant::OWNER]);

            if ($company->isMain()) {
                $this->fail('is_active', __('Perusahaan utama tidak bisa dinonaktifkan atau dihapus.'));
            }
        }

        $company->update(['name' => trim($data['name']), 'slug' => $slug, 'is_active' => $active]);
        $this->tenancy->forgetScope();
        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('ubah_perusahaan', $request->user(), $before, ['name' => $company->name, 'slug' => $slug, 'is_active' => $active]));

        return response()->json($this->detail($request, $company));
    }

    /**
     * Logo, favicon, baris deskripsi, dan kontak satu perusahaan, dikirim sebagai multipart. Perusahaan default memakai
     * milik aplikasi (Pengaturan > Situs).
     */
    public function updateIdentity(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $this->guardWritable($request, $company);
        abort_unless($this->keepsIdentity($company), 404);
        $data = $request->validate(SiteSettings::rules());

        $before = $this->site->own($company);
        $this->site->save(
            ['tagline' => $data['tagline'] ?? null, 'contact_email' => $data['contact_email'] ?? null],
            ['logo' => $request->file('logo'), 'favicon' => $request->file('favicon')],
            array_keys(array_filter(['logo' => $request->boolean('remove_logo'), 'favicon' => $request->boolean('remove_favicon')])),
            $company,
        );
        $after = $this->site->own($company);

        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('ubah_identitas_perusahaan', $request->user(), $before, $after));

        return response()->json($this->detail($request, $company));
    }

    /**
     * Paket, tanggal berakhir, dan batas pengguna: diatur superadmin, kosong berarti tanpa batas.
     */
    public function updateSubscription(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        abort_unless($this->tenancy->isSuperadmin($request->user()), 403);
        $data = $request->validate([
            'package' => ['sometimes', 'nullable', Rule::in(array_keys($this->subscription->packages()))],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'max_users' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $changes = array_intersect_key($data, array_flip(['package', 'max_users']));

        if (array_key_exists('expires_at', $data)) {
            $changes['subscription_expires_at'] = $data['expires_at'] === null ? null : now()->parse($data['expires_at'])->endOfDay();
        }

        $company->update($changes);

        if ($company->wasChanged()) {
            $notifier = app(Notifier::class);
            $notifier->send(
                array_diff($notifier->managers($company), [(string) $request->user()->getAuthIdentifier()]),
                'Langganan diubah',
                'Paket, batas user, atau masa berlaku langganan :company berubah.',
                "/{$company->slug}/settings/subscription",
                ['company' => $company->name],
                'subscription',
            );
        }

        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('ubah_langganan_perusahaan', $request->user(), null, ['perusahaan' => $company->name] + $data));

        return response()->json($this->detail($request, $company));
    }

    public function destroy(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        abort_unless($this->tenancy->isSuperadmin($request->user()), 403);

        if ($company->isMain()) {
            $this->fail('tenant', __('Perusahaan utama tidak bisa dinonaktifkan atau dihapus.'));
        }

        DB::transaction(function () use ($company) {
            $this->tenancy->purge($company);
            $company->delete();
        });

        $this->subscription->forgetProofs($company);

        $request->attributes->set('lir_platform', true);
        $this->hooks->audit('hapus_perusahaan', $request->user(), ['name' => $company->name], null);

        return response()->json($this->listing($request));
    }

    public function switch(Request $request): JsonResponse
    {
        $data = $request->validate(['tenant' => ['required', 'string']]);
        $company = $this->tenancy->of($request->user())->firstWhere('ulid', $data['tenant']) ?? abort(404);
        $this->tenancy->switchTo($company);

        return response()->json(['ok' => true]);
    }

    /**
     * Semua orang di perusahaan; dengan `search`, hingga sepuluh anggota biasa yang nama atau emailnya cocok, untuk yang
     * sedang memilih pemilik atau admin baru.
     */
    public function members(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $search = $request->validate(['search' => ['nullable', 'string', 'min:2', 'max:100']])['search'] ?? null;

        return response()->json(['data' => $search === null
            ? $this->memberList($request, $company, Tenant::LEVELS)
            : $this->memberList($request, $company, [Tenant::MEMBER], $search, 10)]);
    }

    /**
     * Mengundang sebuah alamat. Jawabannya sama, punya akun atau tidak, agar tidak ada info tentang orang di luar perusahaan.
     */
    public function invite(Request $request, TenantInvitations $invitations, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $this->guardWritable($request, $company);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'level' => ['required', Rule::in(Tenant::LEVELS)],
        ]);
        $this->guardOwnership($request, $company, $data['level']);
        $email = mb_strtolower(trim($data['email']));

        $user = $this->users->query()->where('email', $email)->first();

        if ($user !== null && $this->tenancy->levelOf($user->getKey(), $company) !== null && ! $this->visibility->hidesUser($request->user(), $user->getKey())) {
            $this->fail('email', __('Orang ini sudah menjadi anggota.'));
        }

        $invitations->guardSeat($company, $email);

        $invitations->send($company, $email, $data['level'], $request->user());
        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('undang_anggota_perusahaan', $request->user(), null, ['perusahaan' => $company->name, 'email' => $email, 'level' => $data['level']]));

        return response()->json($this->detail($request, $company), 201);
    }

    public function resendInvitation(Request $request, TenantInvitations $invitations, string $tenant, string $invitation): JsonResponse
    {
        [$company, $pending] = $this->invitation($request, $tenant, $invitation);
        $this->guardWritable($request, $company);
        $invitations->send($company, $pending->email, $pending->level, $request->user());

        return response()->json($this->detail($request, $company));
    }

    public function cancelInvitation(Request $request, string $tenant, string $invitation): JsonResponse
    {
        [$company, $pending] = $this->invitation($request, $tenant, $invitation);
        $pending->delete();
        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('batalkan_undangan_perusahaan', $request->user(), ['perusahaan' => $company->name, 'email' => $pending->email], null));

        return response()->json($this->detail($request, $company));
    }

    public function updateMember(Request $request, string $tenant, string $user): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $this->guardWritable($request, $company);
        $data = $request->validate(['level' => ['required', Rule::in(Tenant::LEVELS)]]);
        [$key, $current] = $this->member($request, $company, $user);
        $this->guardOwnership($request, $company, $data['level'], $current);

        if ($current === Tenant::OWNER && $data['level'] !== Tenant::OWNER) {
            $this->guardLastOwner($company);
        }

        $this->tenancy->setLevel($company, $key, $data['level']);

        if ($current !== $data['level'] && $key !== (string) $request->user()->getAuthIdentifier()) {
            app(Notifier::class)->send($key, 'Tingkat Anda diubah', 'Di :company Anda sekarang :level.', null, ['company' => $company->name, 'level' => $data['level']], 'membership');
        }

        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('ubah_anggota_perusahaan', $request->user(), ['level' => $current], ['perusahaan' => $company->name, 'level' => $data['level']]));

        return response()->json(['data' => $this->memberList($request, $company)]);
    }

    public function removeMember(Request $request, string $tenant, string $user): JsonResponse
    {
        $company = $this->find($request, $tenant);
        [$key, $current] = $this->member($request, $company, $user);

        // Siapa pun boleh keluar; mengeluarkan orang lain butuh pemilik atau admin.
        if ($key !== (string) $request->user()->getAuthIdentifier()) {
            $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
            $this->guardOwnership($request, $company, null, $current);
        }

        if ($current === Tenant::OWNER) {
            $this->guardLastOwner($company);
        }

        // Semua yang tanpa perusahaan dikembalikan ke perusahaan default, jadi keluar darinya sebagai satu-satunya tidak mengubah apa pun.
        if ($company->isMain() && $this->tenancy->members()->where('user_id', $key)->count() === 1 && config('lir-kit.tenants.join_main', true)) {
            $this->fail('user', __('Ini satu-satunya perusahaan orang ini. Nonaktifkan akunnya di Pengguna bila tidak boleh masuk.'));
        }

        // Peran orang itu di sana ikut lepas: perusahaan tidak boleh kehilangan orang terakhir yang mengelola perannya.
        $this->tenancy->actingAs((int) $company->getKey(), fn () => app(Access::class)->keepingRoleManager('user', fn () => $this->tenancy->remove($company, $key)));

        if ($key !== (string) $request->user()->getAuthIdentifier()) {
            app(Notifier::class)->send($key, 'Dikeluarkan dari perusahaan', 'Anda bukan lagi anggota :company.', null, ['company' => $company->name], 'membership');
        }

        $this->tenancy->actingAs($company->getKey(), fn () => $this->hooks->audit('hapus_anggota_perusahaan', $request->user(), ['perusahaan' => $company->name, 'level' => $current], null));

        return response()->json(['ok' => true]);
    }

    private function keepsIdentity(Tenant $company): bool
    {
        return Features::enabled(Features::SITE) && Tenancy::isolates() && ! $company->isMain();
    }

    private function tidySlug(Request $request): void
    {
        if (is_string($request->input('slug'))) {
            $request->merge(['slug' => Str::lower(trim($request->input('slug')))]);
        }
    }

    /**
     * @param  Tenant  $any  untuk nama tabel
     * @param  Tenant|null  $own  perusahaan yang boleh mempertahankan alamatnya
     * @return list<mixed>
     */
    private function slugRules(Tenant $any, ?Tenant $own = null): array
    {
        return ['string', 'max:100', 'regex:'.Tenant::SLUG_PATTERN, Rule::unique($any->getTable(), 'slug')->ignore($own?->getKey()), function (string $attribute, mixed $value, Closure $fail) use ($own) {
            if ($value !== $own?->slug && Tenant::isReserved((string) $value)) {
                $fail(__('Slug ini tidak bisa dipakai.'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    private function slugMessages(): array
    {
        return [
            'slug.regex' => __('Slug hanya boleh huruf kecil, angka, dan tanda hubung.'),
            'slug.unique' => __('Slug ini sudah dipakai perusahaan lain.'),
        ];
    }

    /**
     * Perusahaan tempat orang ini bergabung, atau perusahaan mana pun bagi pengelola semua; selain itu "tidak ditemukan".
     */
    private function find(Request $request, string $ulid): Tenant
    {
        $company = Tenant::query()->where('ulid', $ulid)->first() ?? abort(404);

        abort_unless($this->managesAll($request) || $this->tenancy->levelOf($request->user()->getAuthIdentifier(), $company) !== null, 404);

        return $company;
    }

    private function managesAll(Request $request): bool
    {
        return $this->tenancy->managesAll($request->user()) || $this->tenancy->isSuperadmin($request->user());
    }

    /**
     * Perusahaan yang dimatikan hanya terbuka untuk pemiliknya (untuk menyalakannya lagi) dan pengelola semua.
     *
     * @param  list<string>  $levels
     */
    private function authorizeLevel(Request $request, Tenant $company, array $levels): void
    {
        if ($this->managesAll($request)) {
            return;
        }

        $level = $this->tenancy->levelOf($request->user()->getAuthIdentifier(), $company);

        abort_unless(in_array($level, $levels, true) && ($company->is_active || $level === Tenant::OWNER), 403);
    }

    /**
     * Perusahaan yang langganannya habis hanya bisa dibaca. Mengeluarkan orang dan membatalkan undangan tetap terbuka,
     * begitu juga semuanya bagi superadmin.
     */
    private function guardWritable(Request $request, Tenant $company): void
    {
        abort_unless(
            $this->tenancy->isSuperadmin($request->user()) || $this->subscription->isWritable($company),
            403,
            __('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.'),
        );
    }

    /**
     * Hanya pemilik (atau pengelola semua) yang menjadikan atau mencabut pemilik.
     */
    private function guardOwnership(Request $request, Tenant $company, ?string $new, ?string $current = null): void
    {
        if ($new === Tenant::OWNER || $current === Tenant::OWNER) {
            $this->authorizeLevel($request, $company, [Tenant::OWNER]);
        }
    }

    private function guardLastOwner(Tenant $company): void
    {
        if ($this->tenancy->owners($company) <= 1) {
            $this->fail('user', __('Harus ada setidaknya satu pemilik.'));
        }
    }

    /**
     * @return array{0: Tenant, 1: TenantInvitation}
     */
    private function invitation(Request $request, string $tenant, string $invitation): array
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $pending = TenantInvitation::query()->where('tenant_id', $company->getKey())->where('ulid', $invitation)->firstOrFail();
        $this->guardOwnership($request, $company, $pending->level);

        return [$company, $pending];
    }

    /**
     * @return array{0: string, 1: string} primary key dan tingkat anggota
     */
    private function member(Request $request, Tenant $company, string $publicId): array
    {
        $key = $this->publicIds->keyFor($publicId) ?? abort(404);
        abort_if($this->visibility->hidesUser($request->user(), $key), 404);

        return [$key, $this->tenancy->levelOf($key, $company) ?? abort(404)];
    }

    /**
     * Orang di perusahaan pada tingkat yang diminta; tanpa itu, pemilik dan admin, yang tetap sedikit berapa pun jumlah orangnya.
     *
     * @param  list<string>  $only
     * @return list<array<string, mixed>>
     */
    private function memberList(Request $request, Tenant $company, array $only = [Tenant::OWNER, Tenant::ADMIN], ?string $search = null, ?int $limit = null): array
    {
        $levels = $this->tenancy->members()->where('tenant_id', $company->getKey())->whereIn('level', $only)->pluck('level', 'user_id')
            ->except($this->visibility->hiddenUserIds($request->user()));

        if ($levels->isEmpty()) {
            return [];
        }

        $query = $this->users->query();

        if ($search !== null) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($match) => $match->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }

        return $query->whereIn($query->getModel()->getKeyName(), $levels->keys()->all())->orderBy('name')
            ->when($limit !== null, fn ($page) => $page->limit($limit))->get()
            ->map(fn (Model $user) => [
                'id' => $this->publicIds->of($user),
                'name' => $user->getAttribute('name'),
                'email' => $user->getAttribute('email'),
                'level' => $levels[$user->getKey()],
                'is_self' => (string) $user->getKey() === (string) $request->user()->getAuthIdentifier(),
            ])->values()->all();
    }

    /**
     * Semua yang ditampilkan halaman satu perusahaan.
     *
     * @return array<string, mixed>
     */
    private function detail(Request $request, Tenant $company): array
    {
        $superadmin = $this->tenancy->isSuperadmin($request->user());

        return [
            'company' => $this->summary($request, $company),
            'members' => $this->memberList($request, $company),
            'invitations' => TenantInvitation::query()->where('tenant_id', $company->getKey())->orderBy('email')->get()
                ->map(fn (TenantInvitation $i) => [
                    'id' => $i->ulid,
                    'email' => $i->email,
                    'level' => $i->level,
                    'expires_at' => $i->expires_at->toIso8601String(),
                    'expired' => $i->isExpired(),
                ])->all(),
            'subscription' => [
                'package' => $company->package,
                'expires_at' => $company->subscription_expires_at?->toDateString(),
                'max_users' => $company->max_users,
                'status' => $this->subscription->status($company),
                'days_left' => $this->subscription->daysLeft($company),
            ],
            // Pilihan hanya untuk yang boleh mengubahnya.
            'packages' => $superadmin
                ? collect($this->subscription->packages())->map(fn (array $p, string $code) => ['code' => $code, 'name' => $p['name']])->values()->all()
                : [],
            'can_subscribe' => $superadmin && Subscription::enabled(),
            'identity' => $this->keepsIdentity($company) ? $this->site->own($company) : null,
            // Perusahaan default tampil seperti aplikasi, yang diatur di tempat lain.
            'identity_from_site' => $company->isMain() && Features::enabled(Features::SITE) && Tenancy::isolates(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Request $request, Tenant $company, ?int $members = null, ?string $level = null): array
    {
        $superadmin = $this->tenancy->isSuperadmin($request->user());
        $all = $this->managesAll($request);
        $level ??= $this->tenancy->levelOf($request->user()->getAuthIdentifier(), $company);

        return [
            'id' => $company->ulid,
            'name' => $company->name,
            'slug' => $company->slug,
            'is_active' => $company->is_active,
            'is_main' => $company->isMain(),
            'level' => $level,
            'members_count' => $members ?? $this->tenancy->members()->where('tenant_id', $company->getKey())->count(),
            'can_manage' => $all || in_array($level, [Tenant::OWNER, Tenant::ADMIN], true),
            'can_own' => $all || $level === Tenant::OWNER,
            'can_delete' => $superadmin && ! $company->isMain(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function listing(Request $request): array
    {
        $user = $request->user();
        $current = $this->tenancy->current($user);
        $all = $this->managesAll($request);
        $levels = $this->tenancy->members()->where('user_id', (string) $user->getAuthIdentifier())->pluck('level', 'tenant_id');
        $counts = $this->tenancy->members()->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        $companies = Tenant::query()->when(! $all, fn ($query) => $query->whereIn('id', $levels->keys()))->orderBy('name')->get();
        $owners = $this->ownerNames($request, $companies->modelKeys());

        return [
            'data' => $companies
                ->map(function (Tenant $company) use ($request, $counts, $levels, $owners) {
                    $summary = $this->summary($request, $company, (int) ($counts[$company->id] ?? 0), $levels[$company->id] ?? null);

                    // Sisa baris tabel untuk pengelola perusahaan.
                    return $summary['can_manage'] ? $summary + $this->overview($company, $owners[$company->id] ?? []) : $summary;
                })
                ->values()->all(),
            'current' => $current?->ulid,
            'can_create' => $this->tenancy->canCreate($user),
        ];
    }

    /**
     * Yang ditampilkan daftar perusahaan selain nama dan jumlah anggota.
     *
     * @param  list<string>  $owners
     * @return array<string, mixed>
     */
    private function overview(Tenant $company, array $owners): array
    {
        // Perusahaan default tampil seperti aplikasi.
        $identity = Features::enabled(Features::SITE) ? $this->site->own($this->keepsIdentity($company) ? $company : null) : null;

        return [
            'owners' => $owners,
            'contact_email' => $identity['contact_email'] ?? null,
            'logo' => $identity['logo'] ?? null,
            'created_at' => $company->created_at?->toDateString(),
        ] + (Subscription::enabled() ? [
            'subscription' => [
                'expires_at' => $company->subscription_expires_at?->toDateString(),
                'status' => $this->subscription->status($company),
            ],
        ] : []);
    }

    /**
     * Nama pemilik tiap perusahaan, tanpa akun yang disembunyikan dari penanya.
     *
     * @param  list<int>  $companies
     * @return array<int, list<string>>
     */
    private function ownerNames(Request $request, array $companies): array
    {
        $hidden = array_map('strval', collect($this->visibility->hiddenUserIds($request->user()))->all());
        $owners = $this->tenancy->members()->where('level', Tenant::OWNER)->whereIn('tenant_id', $companies)->get(['tenant_id', 'user_id'])
            ->reject(fn ($member) => in_array((string) $member->user_id, $hidden, true));

        if ($owners->isEmpty()) {
            return [];
        }

        $query = $this->users->query();
        $key = $query->getModel()->getKeyName();
        $names = $query->whereIn($key, $owners->pluck('user_id')->unique()->all())->pluck('name', $key);

        return $owners->groupBy('tenant_id')
            ->map(fn ($members) => $members->map(fn ($member) => $names[$member->user_id] ?? null)->filter()->sort()->values()->all())
            ->all();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
