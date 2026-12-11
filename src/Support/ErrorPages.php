<?php

namespace Lir\Kit\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Lir\Kit\LirKit;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Halaman error bermerek (Inertia) untuk halaman web, sama di semua aplikasi: di dalam layout aplikasi bagi yang sudah
 * masuk, berdiri sendiri bagi tamu. Prop bersama aplikasi ikut terbawa (middleware Inertia aplikasi), dan alamat yang
 * tidak dikenal melewati rute fallback agar sesi dan akun terbaca. Permintaan JSON, aplikasi yang punya view
 * `errors/{status}.blade.php` sendiri, dan proyek yang belum punya berkas halamannya tetap ditangani Laravel.
 */
class ErrorPages
{
    /** @var list<int> */
    public const STATUSES = [403, 404, 419, 429, 500, 503];

    /**
     * Halaman error menyala: config `error_page` terisi dan berkas halamannya ada.
     */
    public static function enabled(): bool
    {
        $page = config('lir-kit.error_page');

        return is_string($page) && $page !== '' && self::pageExists($page);
    }

    /**
     * Alamat yang tidak cocok dengan rute mana pun diarahkan ke 404 lewat middleware `web`. Alamat API tidak ikut.
     * Fallback milik aplikasi yang didaftarkan sesudahnya menggantikan yang ini.
     */
    public static function registerFallback(): void
    {
        if (! self::enabled()) {
            return;
        }

        $prefixes = implode('|', array_map(fn (string $prefix) => preg_quote($prefix, '#'), self::apiPrefixes()));

        Route::fallback([self::class, 'notFound'])->middleware('web')->where('fallbackPlaceholder', "^(?!(?:{$prefixes})(?:/|$)).*");
    }

    public function notFound(): never
    {
        abort(404);
    }

    public static function render(Throwable $e, Request $request): ?SymfonyResponse
    {
        $status = self::statusOf($e);
        $page = config('lir-kit.error_page');

        if ($status === null || ! is_string($page) || $page === '' || $request->expectsJson() || self::isApi($request)) {
            return null;
        }

        if (self::applicationHasView($status) || ! self::pageExists($page)) {
            return null;
        }

        try {
            $response = (new ExceptionResponse($e, $request, new Response('', $status), app(Router::class), app(Kernel::class)))
                ->render($page, ['status' => $status] + (Inertia::getShared('site') === null ? ['site' => LirKit::site()] : []))
                ->withSharedData()
                ->toResponse($request);
        } catch (Throwable) {
            // Halaman error yang ikut gagal (mis. database mati saat galat 500): halaman bawaan Laravel yang tampil.
            return null;
        }

        if ($e instanceof HttpExceptionInterface) {
            $response->headers->add($e->getHeaders());
        }

        return $response;
    }

    /**
     * Status yang ditangani, atau null. Galat selain HTTP menjadi 500, kecuali selama APP_DEBUG menyala (halaman debug
     * Laravel lebih berguna) dan galat yang punya penanganan sendiri di Laravel (login, validasi, respons jadi).
     */
    private static function statusOf(Throwable $e): ?int
    {
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return in_array($status, self::STATUSES, true) && ($status !== 500 || ! config('app.debug')) ? $status : null;
        }

        if ($e instanceof AuthenticationException || $e instanceof ValidationException || $e instanceof HttpResponseException) {
            return null;
        }

        return config('app.debug') ? null : 500;
    }

    /**
     * Segmen pertama alamat API (aplikasi, API publik kit, dan API layar kit): tidak pernah mendapat halaman.
     *
     * @return list<string>
     */
    private static function apiPrefixes(): array
    {
        return collect(['api', config('lir-kit.api.prefix', 'lir-api/v1'), config('lir-kit.routes.api_prefix', 'lir-kit')])
            ->map(fn ($prefix) => explode('/', trim((string) $prefix, '/'))[0])
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private static function isApi(Request $request): bool
    {
        return in_array(explode('/', trim($request->path(), '/'))[0], self::apiPrefixes(), true);
    }

    /**
     * View `errors/{status}` milik aplikasi, dicari di tempat yang sama dengan Laravel (`view.paths`).
     */
    private static function applicationHasView(int $status): bool
    {
        foreach ((array) config('view.paths', []) as $path) {
            if (is_file(rtrim((string) $path, '/\\')."/errors/{$status}.blade.php")) {
                return true;
            }
        }

        return false;
    }

    private static function pageExists(string $page): bool
    {
        $paths = (array) config('inertia.pages.paths', [resource_path('js/pages')]);
        $extensions = (array) config('inertia.pages.extensions', ['tsx', 'jsx', 'ts', 'js', 'vue', 'svelte']);

        foreach ($paths as $path) {
            foreach ($extensions as $extension) {
                if (is_file(rtrim((string) $path, '/\\').'/'.$page.'.'.$extension)) {
                    return true;
                }
            }
        }

        return false;
    }
}
