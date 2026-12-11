<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Middleware;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Lir\Kit\Support\ErrorPages;
use Lir\Kit\Tests\TestUser;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Middleware Inertia milik aplikasi: membagikan pengguna yang masuk, seperti HandleInertiaRequests. */
class ErrorPagesSharing extends Middleware
{
    public function share(Request $request): array
    {
        return [...parent::share($request), 'auth' => ['user' => $request->user()?->only('id', 'name')]];
    }
}

beforeEach(function () {
    // Halaman dibaca sebagai respons Inertia (JSON), tanpa root view aplikasi.
    $this->app->register(InertiaServiceProvider::class);
    $this->app['router']->pushMiddlewareToGroup('web', ErrorPagesSharing::class);
    // Skeleton testbench membawa view errors/503 sendiri; aplikasi di tes ini belum punya view error.
    config([
        'app.debug' => false,
        'inertia.pages.paths' => [dirname(__DIR__).'/stubs/starter/js/pages'],
        'view.paths' => [sys_get_temp_dir().'/lir-tanpa-view'],
    ]);
    ErrorPages::registerFallback();

    Route::middleware('web')->group(function () {
        Route::get('uji/tolak', fn () => abort(403));
        Route::get('uji/sesi', fn () => abort(419));
        Route::get('uji/sibuk', fn () => throw new TooManyRequestsHttpException(30));
        Route::get('uji/rusak', fn () => throw new RuntimeException('Database mati'));
        Route::get('uji/perawatan', fn () => abort(503));
        Route::get('uji/konflik', fn () => abort(409));
        Route::get('uji/validasi', fn () => throw ValidationException::withMessages(['nama' => 'Wajib diisi.']));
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
    'session expired' => ['/uji/sesi', 419],
    'too many requests' => ['/uji/sibuk', 429],
    'a server error' => ['/uji/rusak', 500],
    'maintenance' => ['/uji/perawatan', 503],
]);

it('knows who is signed in on an address that does not exist, so the page can keep the application layout', function () {
    $user = TestUser::query()->create(['name' => 'Rina', 'email' => 'rina@contoh.co.id']);

    $this->actingAs($user)->withHeaders(['X-Inertia' => 'true'])->get('/tidak/ada/sama-sekali')
        ->assertNotFound()
        ->assertJsonPath('component', 'errors/error')
        ->assertJsonPath('props.auth.user.name', 'Rina');
});

it('brings the site name along', function () {
    config(['app.name' => 'Toko Contoh']);

    $this->withHeaders(['X-Inertia' => 'true'])->get('/tidak-ada')->assertNotFound()->assertJsonPath('props.site.name', 'Toko Contoh');
});

it('keeps the headers of the refusal', function () {
    $this->withHeaders(['X-Inertia' => 'true'])->get('/uji/sibuk')->assertStatus(429)->assertHeader('Retry-After', '30');
});

it('leaves the Laravel debug page for a server error while APP_DEBUG is on', function () {
    config(['app.debug' => true]);

    $this->withHeaders(['X-Inertia' => 'true'])->get('/uji/rusak')->assertStatus(500)->assertHeaderMissing('X-Inertia');
});

it('leaves validation, JSON requests, API addresses and other statuses to Laravel', function () {
    $this->from('/formulir')->get('/uji/validasi')->assertRedirect('/formulir')->assertSessionHasErrors('nama');
    $this->getJson('/tidak-ada')->assertNotFound()->assertJsonMissingPath('component');
    $this->withHeaders(['X-Inertia' => 'true'])->get('/api/tidak-ada')->assertNotFound()->assertHeaderMissing('X-Inertia');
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
