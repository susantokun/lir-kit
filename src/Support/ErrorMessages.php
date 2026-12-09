<?php

namespace Lir\Kit\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Layar kit menampilkan pesan server saat permintaan ditolak. `abort(403)` dan `abort(404)` tidak membawa pesan, jadi
 * layar mendapat toast kosong atau kartu yang tidak selesai dimuat: di rute JSON kit (nama rute `lir-kit.*`) pesan
 * kosong diganti pesan sesuai status. Rute lain, dan pesan yang sudah ada, dibiarkan.
 */
class ErrorMessages
{
    public static function render(HttpExceptionInterface $e, Request $request): ?JsonResponse
    {
        if ($e->getMessage() !== '' || ! $request->expectsJson() || ! $request->routeIs('lir-kit.*')) {
            return null;
        }

        return response()->json(['message' => self::forStatus($e->getStatusCode())], $e->getStatusCode(), $e->getHeaders());
    }

    public static function forStatus(int $status): string
    {
        return match ($status) {
            403 => __('Anda tidak punya akses untuk ini.'),
            404 => __('Data tidak ditemukan.'),
            default => __('Permintaan tidak dapat diproses.'),
        };
    }
}
