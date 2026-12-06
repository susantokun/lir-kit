<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\AuthPageSettings;

/**
 * The words of the sign-in pages' branded panel, part of Pengaturan > Desain. Needs the design ability and, with
 * companies, the superadmin or work in the default company (middleware `lir.platform:main`): the sign-in pages belong
 * to the application.
 */
class AuthPageController extends Controller
{
    public function __construct(private AuthPageSettings $page, private LoginHooks $hooks) {}

    public function show(): JsonResponse
    {
        Gate::authorize(Access::designAbility());

        return response()->json($this->page->all());
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize(Access::designAbility());

        $data = $request->validate(AuthPageSettings::rules());

        $before = $this->page->all();
        $this->page->save($data);
        $this->hooks->audit('ubah_halaman_masuk', $request->user(), $before, $this->page->all());

        return response()->json($this->page->all());
    }
}
