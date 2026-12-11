<?php

namespace Lir\Kit\Support;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Lir\Kit\LirKit;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Halaman error bermerek (Inertia) untuk halaman web, menggantikan halaman polos bawaan Laravel. Permintaan JSON,
 * status lain, aplikasi yang punya view `errors/{status}.blade.php` sendiri, dan proyek yang belum punya berkas
 * halamannya tetap ditangani Laravel.
 */
class ErrorPages
{
    /** @var list<int> */
    public const STATUSES = [403, 404, 429, 503];

    public static function render(HttpExceptionInterface $e, Request $request): ?Response
    {
        $status = $e->getStatusCode();
        $page = config('lir-kit.error_page');

        if (! is_string($page) || $page === '' || $request->expectsJson() || ! in_array($status, self::STATUSES, true)) {
            return null;
        }

        if (self::applicationHasView($status) || ! self::pageExists($page)) {
            return null;
        }

        // Rute yang tidak ditemukan tidak melewati middleware web, jadi prop bersama `site` dibawa sendiri.
        $props = ['status' => $status];

        if (Inertia::getShared('site') === null) {
            $props['site'] = rescue(fn () => LirKit::site(), null, false);
        }

        return Inertia::render($page, $props)->toResponse($request)->setStatusCode($status)->withHeaders($e->getHeaders());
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
