<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\CompanyUsers;
use Lir\Kit\Services\SessionPolicy;
use Lir\Kit\Services\SessionTracker;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Support\UserPublicId;

/**
 * Sign-in history and active sessions (your own, or a user's for whoever manages users), and the one-session rule.
 */
class SessionController extends Controller
{
    public function __construct(private SessionTracker $tracker, private SessionPolicy $policy, private LoginHooks $hooks) {}

    /**
     * Your own. Needs no ability.
     */
    public function mine(Request $request): JsonResponse
    {
        return response()->json($this->tracker->overview($request->user(), $request->session()));
    }

    public function ofUser(Request $request, UserDirectory $users, SuperadminVisibility $visibility, UserPublicId $publicIds, CompanyUsers $companyUsers, string $user): JsonResponse
    {
        Gate::authorize(Access::usersAbility());

        $user = $publicIds->keyFor($user) ?? abort(404);

        // "Not found" for a hidden superadmin, the same as for nobody.
        abort_if($users->find($user) === null || $visibility->hidesUser($request->user(), $user) || ! $companyUsers->belongs($user), 404);
        // Where and when someone signed in is part of the account, not of one company.
        abort_unless($companyUsers->manageable($request->user(), $user), 403, $companyUsers->refusal());

        return response()->json($this->tracker->overview($user));
    }

    public function showPolicy(): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));

        return response()->json(['single_session' => $this->policy->enabled()]);
    }

    public function updatePolicy(Request $request): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));
        $data = $request->validate(['single_session' => ['required', 'boolean']]);

        $before = $this->policy->enabled();
        $this->policy->save((bool) $data['single_session']);
        $this->hooks->audit('ubah_keamanan_sesi', $request->user(), ['single_session' => $before], ['single_session' => $this->policy->enabled()]);

        return response()->json(['single_session' => $this->policy->enabled()]);
    }
}
