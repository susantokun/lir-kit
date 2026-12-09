<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\ApiToken;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Services\Tenancy;

/**
 * Pengaturan > Integrasi > API & Webhook: token milik perusahaan aktif. Butuh hak 'lir-kit.api_ability' (lewat peran).
 */
class ApiTokensController extends Controller
{
    public function __construct(
        private ApiTokens $tokens,
        private UserDirectory $users,
        private LoginHooks $hooks,
        private Tenancy $tenancy,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize(Access::apiAbility());

        $rows = ApiToken::query()->where('tenant_id', ApiTokens::scope())->latest('id')->get();

        return response()->json([
            'data' => $rows->map(fn (ApiToken $token) => $this->present($token, $request->user()))->all(),
            'abilities' => $this->tokens->grantable($request->user()),
            'base_url' => url((string) config('lir-kit.api.prefix', 'lir-api/v1')),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize(Access::apiAbility());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['present', 'array'],
            'abilities.*' => ['string', Rule::in(array_column($this->tokens->grantable($request->user()), 'key'))],
            'expires_in_days' => ['nullable', 'integer', 'between:1,3650'],
        ], [], $this->fieldNames());

        $days = $data['expires_in_days'] ?? null;
        $token = $this->tokens->create(
            $request->user(),
            trim($data['name']),
            $data['abilities'],
            $days === null ? null : now()->addDays((int) $days),
        );

        $this->hooks->audit('buat_token_api', $request->user(), null, ['nama' => $token->name, 'hak' => $token->abilities]);

        return response()->json(['data' => $this->present($token, $request->user()), 'token' => $token->token], 201);
    }

    /**
     * Token itu sendiri, untuk yang lupa menyimpannya. Setiap kali dilihat dicatat di log audit.
     */
    public function show(Request $request, string $token): JsonResponse
    {
        $model = $this->openable($request, $token);
        $this->hooks->audit('lihat_token_api', $request->user(), null, ['nama' => $model->name]);

        return response()->json(['data' => $this->present($model, $request->user()), 'token' => $model->token])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Pilihan untuk token yang sudah ada mengikuti pembuatnya, karena token bertindak sebagai orang itu.
     */
    public function update(Request $request, string $token): JsonResponse
    {
        $model = $this->openable($request, $token);
        $maker = $this->users->find($model->user_id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['present', 'array'],
            'abilities.*' => ['string', Rule::in($maker === null ? [] : array_column($this->tokens->grantable($maker), 'key'))],
            // Tidak dikirim: tanggal berakhir tetap. Null: tanpa tanggal berakhir. Angka: sekian hari dari hari ini.
            'expires_in_days' => ['sometimes', 'nullable', 'integer', 'between:1,3650'],
        ], [], $this->fieldNames());

        $before = ['nama' => $model->name, 'hak' => $model->abilities];
        $model->fill(['name' => trim($data['name']), 'abilities' => array_values($data['abilities'])]);

        if (array_key_exists('expires_in_days', $data)) {
            $model->expires_at = $data['expires_in_days'] === null ? null : now()->addDays((int) $data['expires_in_days']);
        }

        $model->save();
        $this->hooks->audit('ubah_token_api', $request->user(), $before, ['nama' => $model->name, 'hak' => $model->abilities]);

        return response()->json(['data' => $this->present($model, $request->user())]);
    }

    public function regenerate(Request $request, string $token): JsonResponse
    {
        $model = $this->openable($request, $token);
        $this->tokens->regenerate($model);
        $this->hooks->audit('buat_ulang_token_api', $request->user(), null, ['nama' => $model->name]);

        return response()->json(['data' => $this->present($model, $request->user()), 'token' => $model->token]);
    }

    public function destroy(Request $request, string $token): JsonResponse
    {
        Gate::authorize(Access::apiAbility());

        $model = $this->find($token);
        $model->delete();

        $this->hooks->audit('cabut_token_api', $request->user(), ['nama' => $model->name], null);

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, string>
     */
    private function fieldNames(): array
    {
        return ['name' => __('nama'), 'expires_in_days' => __('masa berlaku')];
    }

    private function find(string $ulid): ApiToken
    {
        return ApiToken::query()->where('tenant_id', ApiTokens::scope())->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * Melihat atau mengubah token hanya untuk pembuatnya dan superadmin: selain itu berarti meminjam hak pembuatnya.
     * Pemegang hak lain tetap melihatnya di daftar dan boleh mencabutnya.
     */
    private function openable(Request $request, string $ulid): ApiToken
    {
        Gate::authorize(Access::apiAbility());

        $token = $this->find($ulid);
        abort_unless($this->mayOpen($token, $request->user()), 403, __('Hanya pembuat token atau Superadmin yang boleh membuka token ini.'));

        return $token;
    }

    private function mayOpen(ApiToken $token, Authenticatable $viewer): bool
    {
        return $token->user_id === (string) $viewer->getAuthIdentifier() || $this->tenancy->isSuperadmin($viewer);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ApiToken $token, Authenticatable $viewer): array
    {
        return [
            'id' => $token->getAttribute('ulid'),
            'name' => $token->name,
            'prefix' => $token->prefix,
            'abilities' => $token->abilities,
            'owner' => $this->users->find($token->user_id)?->getAttribute('name'),
            'can_open' => $this->mayOpen($token, $viewer),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'expired' => $token->expires_at !== null && $token->expires_at->isPast(),
            'last_used_at' => $token->last_used_at?->toIso8601String(),
        ];
    }
}
