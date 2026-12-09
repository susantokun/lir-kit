<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\SystemHealth;

/**
 * Pengaturan > Sistem > Kesiapan Sistem: kesiapan instalasi ini. Butuh ability di config 'lir-kit.health_ability' (atau 'ability').
 */
class SystemHealthController extends Controller
{
    public function show(SystemHealth $health): JsonResponse
    {
        Gate::authorize(Access::healthAbility());

        return response()->json(['data' => $health->checks()]);
    }
}
