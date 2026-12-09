<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\ApiToken;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\Webhooks;

/**
 * Beberapa alamat yang dijawab kit sendiri untuk aplikasi luar. Aplikasi menambah miliknya di balik `lir.api`.
 */
class PublicApiController extends Controller
{
    public function me(Request $request, Tenancy $tenancy): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('lir_api_token');
        $company = Tenancy::enabled() ? $tenancy->current($request->user()) : null;

        return response()->json([
            'token' => ['name' => $token->name, 'abilities' => $token->abilities, 'expires_at' => $token->expires_at?->toIso8601String()],
            'company' => $company === null ? null : ['name' => $company->name, 'slug' => $company->slug],
        ]);
    }

    public function users(Request $request, UserDirectory $users, Tenancy $tenancy, SuperadminVisibility $visibility): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('lir_api_token');
        $ability = Access::usersAbility();
        abort_unless(in_array($ability, $token->abilities, true) && Gate::allows($ability), 403, __('Token ini tidak punya hak :ability.', ['ability' => $ability]));

        $query = $users->query();
        $key = $query->getModel()->getKeyName();

        if (Tenancy::enabled()) {
            $company = $tenancy->current($request->user());
            abort_unless($company instanceof Tenant, 404);
            $query->whereIn($key, $tenancy->members()->where('tenant_id', $company->getKey())->pluck('user_id')->all());
        }

        // Superadmin tidak terlihat oleh yang bukan superadmin, sama seperti di layar Pengguna.
        $query->whereNotIn($key, $visibility->hiddenUserIds($request->user()));
        $page = $query->orderBy($key)->paginate(25);

        return response()->json([
            'data' => collect($page->items())->map(fn (Model $user) => Webhooks::userData($user))->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }
}
