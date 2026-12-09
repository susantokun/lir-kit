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
 * Teks panel bermerek halaman masuk, bagian dari Pengaturan > Desain. Butuh ability desain dan, dengan perusahaan,
 * superadmin atau bekerja di perusahaan default (middleware `lir.platform:main`): halaman masuk milik aplikasi.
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
