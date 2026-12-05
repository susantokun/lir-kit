<?php

namespace Lir\Kit\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A setting's value, encrypted with the application key. It is stored as a JSON string, so the column keeps its type,
 * and a row written before encryption (a JSON object) is still read as it is.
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
     * Empty when the row cannot be decrypted (the application key changed): the defaults then apply, which keeps the
     * application and its sign-in page working. The failure is reported.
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
