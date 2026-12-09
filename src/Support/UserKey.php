<?php

namespace Lir\Kit\Support;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Throwable;

/**
 * Tipe kunci tabel pengguna aplikasi, agar kolom kit yang merujuk pengguna (user_id, actor_id, invited_by, ...)
 * setipe dengan users.id: bigint untuk id angka, uuid, atau ulid. Kolom setipe membuat indeks dan join lebih cepat
 * daripada string.
 */
final class UserKey
{
    public const INT = 'int';

    public const UUID = 'uuid';

    public const ULID = 'ulid';

    public const STRING = 'string';

    /**
     * Dari config 'lir-kit.user_key' bila diisi, selain itu dibaca dari model 'lir-kit.user_model'.
     */
    public static function type(): string
    {
        $configured = config('lir-kit.user_key');

        if (in_array($configured, [self::INT, self::UUID, self::ULID, self::STRING], true)) {
            return $configured;
        }

        $model = config('lir-kit.user_model');

        try {
            $user = is_string($model) && class_exists($model) ? new $model : null;
        } catch (Throwable) {
            $user = null;
        }

        if (! $user instanceof Model) {
            return self::INT;
        }

        $traits = class_uses_recursive($user);
        $generated = method_exists($user, 'uniqueIds') && in_array($user->getKeyName(), $user->uniqueIds(), true);

        return match (true) {
            $generated && in_array(HasUlids::class, $traits, true) => self::ULID,
            $generated && in_array(HasUuids::class, $traits, true) => self::UUID,
            $user->getKeyType() === 'int' => self::INT,
            default => self::STRING,
        };
    }

    /**
     * Kolom yang merujuk pengguna, setipe dengan users.id.
     */
    public static function column(Blueprint $table, string $name): ColumnDefinition
    {
        return match (self::type()) {
            self::INT => $table->unsignedBigInteger($name),
            self::UUID => $table->uuid($name),
            self::ULID => $table->ulid($name),
            default => $table->string($name, 64),
        };
    }
}
