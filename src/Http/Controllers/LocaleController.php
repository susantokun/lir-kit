<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Lir\Kit\Services\Locales;

/**
 * A person chooses their own language, so there is no ability to check: guests (on the sign-in pages) only get a
 * cookie, signed-in people also have it saved on their account.
 */
class LocaleController
{
    public function update(Request $request, Locales $locales): JsonResponse
    {
        $locale = $request->validate(
            ['locale' => ['required', 'string', Rule::in(array_keys($locales->available()))]],
            ['locale.in' => __('Bahasa ini tidak tersedia.')],
        )['locale'];

        $user = Auth::guard(config('lir-kit.guard'))->user();

        if ($user !== null) {
            $locales->save($user, $locale);
        }

        Cookie::queue(Cookie::forever(Locales::COOKIE, $locale));

        return response()->json(['locale' => $locale]);
    }
}
