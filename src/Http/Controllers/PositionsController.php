<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\MenuSetting;
use Lir\Kit\Models\Position;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\UserProfile;

/**
 * The job titles (jabatan) offered on the Pengguna screen.
 */
class PositionsController extends Controller
{
    public function __construct(private UserDirectory $users, private UserProfile $profile, private LoginHooks $hooks) {}

    public function index(): JsonResponse
    {
        $this->authorizeManage();

        return $this->listing();
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeManage();
        $position = Position::query()->create($this->validated($request));
        $this->hooks->audit('tambah_jabatan', $request->user(), null, ['nama' => $position->name]);

        return $this->listing();
    }

    public function update(Request $request, string $position): JsonResponse
    {
        $this->authorizeManage();
        $model = Position::query()->where('ulid', $position)->firstOrFail();
        $before = ['nama' => $model->name, 'aktif' => $model->is_active];
        $model->update($this->validated($request, $model));
        $this->hooks->audit('ubah_jabatan', $request->user(), $before, ['nama' => $model->name, 'aktif' => $model->is_active]);

        return $this->listing();
    }

    public function destroy(Request $request, string $position): JsonResponse
    {
        $this->authorizeManage();
        $model = Position::query()->where('ulid', $position)->firstOrFail();

        DB::transaction(function () use ($model) {
            $this->users->query()->where('position_id', $model->getKey())->update(['position_id' => null]);
            $model->delete();
        });

        $this->hooks->audit('hapus_jabatan', $request->user(), ['nama' => $model->name], null);

        return $this->listing();
    }

    private function authorizeManage(): void
    {
        Gate::authorize(Access::usersAbility());
        abort_unless($this->profile->has('position_id'), 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Position $position = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:60', $this->uniqueCode($position)],
            'description' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * A code is unique within its company.
     */
    private function uniqueCode(?Position $position): Unique
    {
        $rule = Rule::unique((new Position)->getTable(), 'code')->ignore($position?->getKey());

        return Tenancy::isolates() ? $rule->where('tenant_id', MenuSetting::tenantId()) : $rule;
    }

    private function listing(): JsonResponse
    {
        return response()->json(['data' => Position::query()->orderByRaw('level is null')->orderBy('level')->orderBy('name')->get()->map(fn (Position $position) => [
            'id' => $position->ulid,
            'code' => $position->code,
            'name' => $position->name,
            'description' => $position->description,
            'level' => $position->level,
            'is_active' => $position->is_active ?? true,
        ])->all()]);
    }
}
