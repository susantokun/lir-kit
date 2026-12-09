<?php

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    app()->setLocale('id');

    Route::middleware('web')->prefix('lir-kit')->name('lir-kit.')->group(function () {
        Route::get('uji-tolak', fn () => abort(403))->name('uji-tolak');
        Route::get('uji-hilang', fn () => abort(404))->name('uji-hilang');
        Route::get('uji-konflik', fn () => abort(409))->name('uji-konflik');
        Route::get('uji-alasan', fn () => abort(403, 'Hanya untuk pemilik.'))->name('uji-alasan');
    });
    Route::middleware('web')->get('aplikasi/tolak', fn () => abort(403))->name('aplikasi.tolak');
});

it('gives a refusal without a message one for its status on the kit routes', function (string $path, int $status, string $message) {
    $this->getJson($path)->assertStatus($status)->assertExactJson(['message' => $message]);
})->with([
    'forbidden' => ['/lir-kit/uji-tolak', 403, 'Anda tidak punya akses untuk ini.'],
    'not found' => ['/lir-kit/uji-hilang', 404, 'Data tidak ditemukan.'],
    'any other status' => ['/lir-kit/uji-konflik', 409, 'Permintaan tidak dapat diproses.'],
]);

it('keeps the message a kit route gave', function () {
    $this->getJson('/lir-kit/uji-alasan')->assertForbidden()->assertJsonPath('message', 'Hanya untuk pemilik.');
});

it('leaves the application\'s own routes as they are', function () {
    $this->getJson('/aplikasi/tolak')->assertForbidden()->assertJsonPath('message', '');
});

it('leaves a refusal that is not asked for as JSON as it is', function () {
    $response = $this->get('/lir-kit/uji-tolak');

    $response->assertForbidden();
    expect($response->headers->get('Content-Type'))->toContain('text/html');
});
