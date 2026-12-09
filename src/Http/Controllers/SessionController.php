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
use Lir\Kit\Services\LoginNotice;
use Lir\Kit\Services\SessionPolicy;
use Lir\Kit\Services\SessionTracker;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Support\UserPublicId;

/**
 * Riwayat masuk dan sesi aktif (milik sendiri, atau milik pengguna bagi pengelola pengguna), dan aturan satu sesi.
 */
class SessionController extends Controller
{
    public function __construct(private SessionTracker $tracker, private SessionPolicy $policy, private LoginHooks $hooks) {}

    /**
     * Milik sendiri. Tanpa ability.
     */
    public function mine(Request $request): JsonResponse
    {
        return response()->json($this->tracker->overview($request->user(), $request->session()));
    }

    public function ofUser(Request $request, UserDirectory $users, SuperadminVisibility $visibility, UserPublicId $publicIds, CompanyUsers $companyUsers, string $user): JsonResponse
    {
        Gate::authorize(Access::usersAbility());

        $user = $publicIds->keyFor($user) ?? abort(404);

        // "Tidak ditemukan" untuk superadmin tersembunyi, sama seperti untuk yang tidak ada.
        abort_if($users->find($user) === null || $visibility->hidesUser($request->user(), $user) || ! $companyUsers->belongs($user), 404);
        // Tempat dan waktu masuk adalah bagian akun, bukan bagian satu perusahaan.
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

    /**
     * Email peringatan masuk (akun lama tidak dipakai atau perangkat baru).
     */
    public function showLoginNotice(LoginNotice $notice): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));

        return response()->json($notice->settings());
    }

    public function updateLoginNotice(Request $request, LoginNotice $notice): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'new_device' => ['required', 'boolean'],
        ]);

        $before = $notice->settings();
        $notice->save($data);
        $this->hooks->audit('ubah_peringatan_masuk', $request->user(), $before, $notice->settings());

        return response()->json($notice->settings());
    }
}
