<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

beforeEach(function () {
    // Halaman dibaca sebagai respons Inertia (JSON), tanpa root view aplikasi.
    $this->app->register(InertiaServiceProvider::class);
    // Skeleton testbench membawa view errors/503 sendiri; aplikasi di tes ini belum punya view error.
    config(['inertia.pages.paths' => [dirname(__DIR__).'/stubs/starter/js/pages'], 'view.paths' => [sys_get_temp_dir().'/lir-tanpa-view']]);

    Route::middleware('web')->group(function () {
        Route::get('uji/tolak', fn () => abort(403));
        Route::get('uji/sibuk', fn () => throw new TooManyRequestsHttpException(30));
        Route::get('uji/perawatan', fn () => abort(503));
        Route::get('uji/konflik', fn () => abort(409));
    });
});

it('shows the branded error page for a web page', function (string $path, int $status) {
    $this->withHeaders(['X-Inertia' => 'true'])->get($path)
        ->assertStatus($status)
        ->assertJsonPath('component', 'errors/error')
        ->assertJsonPath('props.status', $status);
})->with([
    'an address that does not exist' => ['/tidak-ada', 404],
    'forbidden' => ['/uji/tolak', 403],
    'too many requests' => ['/uji/sibuk', 429],
    'maintenance' => ['/uji/perawatan', 503],
]);

it('brings the site name to an address outside every route, which skips the web middleware', function () {
    config(['app.name' => 'Toko Contoh']);

    $this->withHeaders(['X-Inertia' => 'true'])->get('/tidak-ada')->assertNotFound()->assertJsonPath('props.site.name', 'Toko Contoh');
});

it('keeps the headers of the refusal', function () {
    $this->withHeaders(['X-Inertia' => 'true'])->get('/uji/sibuk')->assertStatus(429)->assertHeader('Retry-After', '30');
});

it('leaves JSON requests and other statuses to Laravel', function () {
    $this->getJson('/tidak-ada')->assertNotFound()->assertJsonMissingPath('component');
    $this->withHeaders(['X-Inertia' => 'true'])->get('/uji/konflik')->assertStatus(409)->assertHeaderMissing('X-Inertia');
});

it('falls back to the Laravel page when the project has no error page yet, or turned it off', function () {
    config(['inertia.pages.paths' => [sys_get_temp_dir().'/lir-tanpa-halaman']]);
    $this->withHeaders(['X-Inertia' => 'true'])->get('/tidak-ada')->assertNotFound()->assertHeaderMissing('X-Inertia');

    config(['inertia.pages.paths' => [dirname(__DIR__).'/stubs/starter/js/pages'], 'lir-kit.error_page' => null]);
    $this->withHeaders(['X-Inertia' => 'true'])->get('/tidak-ada')->assertNotFound()->assertHeaderMissing('X-Inertia');
});

it('respects an error view the application already has', function () {
    $views = sys_get_temp_dir().'/lir-error-views-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($views.'/errors');
    File::put($views.'/errors/404.blade.php', 'Halaman milik aplikasi');
    config(['view.paths' => [$views]]);

    try {
        $this->withHeaders(['X-Inertia' => 'true'])->get('/tidak-ada')->assertNotFound()->assertHeaderMissing('X-Inertia')->assertSee('Halaman milik aplikasi');
    } finally {
        File::deleteDirectory($views);
    }
});
