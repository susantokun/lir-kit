<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Lir\Kit\Services\UserPreferences;

/**
 * A person's own theme and sidebar, so they follow them to another device. No ability to check: it only ever writes
 * the signed-in person's own row.
 */
class PreferenceController
{
    public function update(Request $request, UserPreferences $preferences): Response
    {
        $data = $request->validate([
            'appearance' => ['sometimes', 'required', Rule::in(UserPreferences::APPEARANCES)],
            'sidebar_open' => ['sometimes', 'required', 'boolean'],
        ]);

        if (array_key_exists('sidebar_open', $data)) {
            $data['sidebar_open'] = (bool) $data['sidebar_open'];
        }

        $preferences->save(Auth::guard(config('lir-kit.guard'))->user(), $data);

        return response()->noContent();
    }
}
