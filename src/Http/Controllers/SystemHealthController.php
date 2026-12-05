<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\SystemHealth;

/**
 * Pengaturan > Sistem > Kesiapan Sistem: readiness of this installation. Needs the ability in config 'lir-kit.health_ability' (or 'ability').
 */
class SystemHealthController extends Controller
{
    public function show(SystemHealth $health): JsonResponse
    {
        Gate::authorize(Access::healthAbility());

        return response()->json(['data' => $health->checks()]);
    }
}
