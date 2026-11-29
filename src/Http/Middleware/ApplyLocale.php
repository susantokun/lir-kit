<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Lir\Kit\Services\Locales;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs the request in the language the person chose: their saved choice, otherwise the one remembered in this
 * browser. With neither, the application's locale is left alone.
 */
class ApplyLocale
{
    public function __construct(private Locales $locales) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->locales->ofUser(Auth::guard(config('lir-kit.guard'))->user())
            ?? $request->cookie(Locales::COOKIE);

        if ($this->locales->isAvailable($locale)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
