<?php

namespace Lir\Kit\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Nilai pengaturan, terenkripsi dengan application key. Disimpan sebagai string JSON agar tipe kolomnya tetap, dan
 * baris yang ditulis sebelum enkripsi (objek JSON) tetap terbaca apa adanya.
 *
 * @implements CastsAttributes<array<mixed>, array<mixed>>
 */
class SealedSetting implements CastsAttributes
{
    public function get($model, string $key, mixed $value, array $attributes): ?array
    {
        return $value === null ? null : self::open((string) $value);
    }

    public function set($model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::seal((array) $value);
    }

    /**
     * @param  array<mixed>  $value
     */
    public static function seal(array $value): string
    {
        return json_encode(Crypt::encryptString(json_encode($value, JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR);
    }

    /**
     * Kosong bila baris tidak bisa didekripsi (application key berubah): default yang berlaku, agar aplikasi dan halaman
     * masuknya tetap jalan. Kegagalannya dilaporkan.
     *
     * @return array<mixed>
     */
    public static function open(string $stored): array
    {
        $decoded = json_decode($stored, true);

        if (! is_string($decoded)) {
            return (array) $decoded;
        }

        try {
            return (array) json_decode(Crypt::decryptString($decoded), true);
        } catch (DecryptException $e) {
            report($e);

            return [];
        }
    }
}
