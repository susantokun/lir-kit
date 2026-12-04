<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\UserInvitation;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Support\Licensing\LicenseState;
use Lir\Kit\Support\UserPublicId;

/**
 * Companies and their members. Whoever holds the settings ability manages all of them; otherwise owners and admins
 * manage their own. Nobody here can change another person's account (name, email, password): only memberships.
 */
class TenantsController extends Controller
{
    public function __construct(
        private Tenancy $tenancy,
        private UserDirectory $users,
        private UserPublicId $publicIds,
        private LoginHooks $hooks,
        private SuperadminVisibility $visibility,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->listing($request));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->tenancy->canCreate($request->user()), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        DB::transaction(function () use ($request, $data) {
            $tenant = Tenant::query()->create(['name' => trim($data['name'])]);
            $this->tenancy->add($tenant, $request->user()->getAuthIdentifier(), Tenant::OWNER);
        });

        $this->hooks->audit('tambah_perusahaan', $request->user(), null, ['name' => $data['name']]);

        return response()->json($this->listing($request), 201);
    }

    public function update(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'is_active' => ['sometimes', 'boolean']]);

        $before = ['name' => $company->name, 'is_active' => $company->is_active];
        $active = (bool) ($data['is_active'] ?? $company->is_active);

        if ($active !== $company->is_active) {
            $this->authorizeLevel($request, $company, [Tenant::OWNER]);
        }

        $company->update(['name' => trim($data['name']), 'is_active' => $active]);
        $this->hooks->audit('ubah_perusahaan', $request->user(), $before, ['name' => $company->name, 'is_active' => $active]);

        return response()->json($this->listing($request));
    }

    public function destroy(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER]);

        DB::transaction(function () use ($company) {
            $this->tenancy->members()->where('tenant_id', $company->getKey())->delete();
            $company->delete();
        });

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

    public function members(Request $request, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);

        return response()->json(['data' => $this->memberList($request, $company)]);
    }

    public function addMember(Request $request, LicenseState $license, UserInvitation $invitation, UsernameLogin $logins, string $tenant): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'level' => ['required', Rule::in(Tenant::LEVELS)],
        ]);
        $this->guardOwnership($request, $company, $data['level']);

        $user = $this->users->query()->where('email', $data['email'])->first();

        if ($user !== null && $this->visibility->hidesUser($request->user(), $user->getKey())) {
            $this->fail('email', __('Akun ini tidak bisa ditambahkan.'));
        }

        if ($user !== null && $this->tenancy->levelOf($user->getKey(), $company) !== null) {
            $this->fail('email', __('Orang ini sudah menjadi anggota.'));
        }

        $isNew = $user === null;

        if ($isNew) {
            if (blank($data['name'] ?? null)) {
                $this->fail('name', __('Isi nama untuk orang yang belum punya akun.'));
            }

            $license->guardUserQuota();
            $attributes = ['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make(Str::random(40))];

            if ($this->users->supportsStatus()) {
                $attributes['status'] = 'active';
            }

            if ($logins->enabled()) {
                $attributes[$logins->column()] = $logins->suggest($data['email']);
            }

            if ($this->publicIds->enabled()) {
                $attributes[$this->publicIds->column()] = $this->publicIds->generate();
            }

            $user = $this->users->create($attributes);
        }

        $this->tenancy->add($company, $user->getKey(), $data['level']);

        if ($isNew) {
            $invitation->send($user, $request->user());
        }

        $this->hooks->audit('tambah_anggota_perusahaan', $request->user(), null, ['perusahaan' => $company->name, 'email' => $data['email'], 'level' => $data['level']]);

        return response()->json(['data' => $this->memberList($request, $company)], 201);
    }

    public function updateMember(Request $request, string $tenant, string $user): JsonResponse
    {
        $company = $this->find($request, $tenant);
        $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
        $data = $request->validate(['level' => ['required', Rule::in(Tenant::LEVELS)]]);
        [$key, $current] = $this->member($request, $company, $user);
        $this->guardOwnership($request, $company, $data['level'], $current);

        if ($current === Tenant::OWNER && $data['level'] !== Tenant::OWNER) {
            $this->guardLastOwner($company);
        }

        $this->tenancy->setLevel($company, $key, $data['level']);
        $this->hooks->audit('ubah_anggota_perusahaan', $request->user(), ['level' => $current], ['perusahaan' => $company->name, 'level' => $data['level']]);

        return response()->json(['data' => $this->memberList($request, $company)]);
    }

    public function removeMember(Request $request, string $tenant, string $user): JsonResponse
    {
        $company = $this->find($request, $tenant);
        [$key, $current] = $this->member($request, $company, $user);

        // Anyone may leave; removing someone else takes an owner or admin.
        if ($key !== (string) $request->user()->getAuthIdentifier()) {
            $this->authorizeLevel($request, $company, [Tenant::OWNER, Tenant::ADMIN]);
            $this->guardOwnership($request, $company, null, $current);
        }

        if ($current === Tenant::OWNER) {
            $this->guardLastOwner($company);
        }

        $this->tenancy->remove($company, $key);
        $this->hooks->audit('hapus_anggota_perusahaan', $request->user(), ['perusahaan' => $company->name, 'level' => $current], null);

        return response()->json(['ok' => true]);
    }

    /**
     * A company the person belongs to, or any of them for whoever manages all; otherwise "not found".
     */
    private function find(Request $request, string $ulid): Tenant
    {
        $company = Tenant::query()->where('ulid', $ulid)->first() ?? abort(404);

        abort_unless($this->tenancy->managesAll($request->user()) || $this->tenancy->levelOf($request->user()->getAuthIdentifier(), $company) !== null, 404);

        return $company;
    }

    /**
     * A switched-off company is only open to its owners (to switch it on again) and whoever manages all.
     *
     * @param  list<string>  $levels
     */
    private function authorizeLevel(Request $request, Tenant $company, array $levels): void
    {
        if ($this->tenancy->managesAll($request->user())) {
            return;
        }

        $level = $this->tenancy->levelOf($request->user()->getAuthIdentifier(), $company);

        abort_unless(in_array($level, $levels, true) && ($company->is_active || $level === Tenant::OWNER), 403);
    }

    /**
     * Only an owner (or whoever manages all) makes or unmakes owners.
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
     * @return array{0: string, 1: string} the member's primary key and level
     */
    private function member(Request $request, Tenant $company, string $publicId): array
    {
        $key = $this->publicIds->keyFor($publicId) ?? abort(404);
        abort_if($this->visibility->hidesUser($request->user(), $key), 404);

        return [$key, $this->tenancy->levelOf($key, $company) ?? abort(404)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function memberList(Request $request, Tenant $company): array
    {
        $levels = $this->tenancy->members()->where('tenant_id', $company->getKey())->pluck('level', 'user_id')
            ->except($this->visibility->hiddenUserIds($request->user()));

        if ($levels->isEmpty()) {
            return [];
        }

        $query = $this->users->query();

        return $query->whereIn($query->getModel()->getKeyName(), $levels->keys()->all())->orderBy('name')->get()
            ->map(fn (Model $user) => [
                'id' => $this->publicIds->of($user),
                'name' => $user->getAttribute('name'),
                'email' => $user->getAttribute('email'),
                'level' => $levels[$user->getKey()],
                'is_self' => (string) $user->getKey() === (string) $request->user()->getAuthIdentifier(),
            ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function listing(Request $request): array
    {
        $user = $request->user();
        $all = $this->tenancy->managesAll($user);
        $levels = $this->tenancy->members()->where('user_id', (string) $user->getAuthIdentifier())->pluck('level', 'tenant_id');
        $counts = $this->tenancy->members()->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        return [
            'data' => Tenant::query()->when(! $all, fn ($query) => $query->whereIn('id', $levels->keys()))->orderBy('name')->get()
                ->map(fn (Tenant $company) => [
                    'id' => $company->ulid,
                    'name' => $company->name,
                    'is_active' => $company->is_active,
                    'level' => $levels[$company->id] ?? null,
                    'members_count' => (int) ($counts[$company->id] ?? 0),
                    'can_manage' => $all || in_array($levels[$company->id] ?? null, [Tenant::OWNER, Tenant::ADMIN], true),
                    'can_own' => $all || ($levels[$company->id] ?? null) === Tenant::OWNER,
                ])->values()->all(),
            'current' => $this->tenancy->current($user)?->ulid,
            'can_create' => $this->tenancy->canCreate($user),
        ];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
