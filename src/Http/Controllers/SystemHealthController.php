<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\SystemHealth;

/**
 * Pengaturan > Sistem > Kesiapan Sistem: kesiapan instalasi ini. Butuh ability di config 'lir-kit.health_ability' (atau 'ability').
 * Pemeriksaan peran Superadmin hanya tampil bagi superadmin.
 */
class SystemHealthController extends Controller
{
    public function show(Request $request, SystemHealth $health, SuperadminVisibility $visibility): JsonResponse
    {
        Gate::authorize(Access::healthAbility());

        $checks = $health->checks();

        if (! $visibility->isSuperadmin($request->user())) {
            $checks = array_values(array_filter($checks, fn (array $check): bool => $check['key'] !== 'superadmin'));
        }

        return response()->json(['data' => $checks]);
    }
}
