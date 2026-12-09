<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Lir\Kit\Services\Locales;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menjalankan permintaan dalam bahasa pilihan orangnya: pilihan tersimpan, kalau tidak yang diingat browser ini.
 * Tanpa keduanya, locale aplikasi dibiarkan.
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
