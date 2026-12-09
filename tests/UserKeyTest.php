<?php

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Models\UserPreference;
use Lir\Kit\Support\UserKey;

class UuidKeyUser extends Model
{
    use HasUuids;
}

class UlidKeyUser extends Model
{
    use HasUlids;
}

class CodeKeyUser extends Model
{
    protected $keyType = 'string';

    public $incrementing = false;
}

it('follows the key of the user model', function (string $model, string $type) {
    config(['lir-kit.user_model' => $model]);

    expect(UserKey::type())->toBe($type);
})->with([
    'auto-increment id' => [Lir\Kit\Tests\TestUser::class, UserKey::INT],
    'uuid' => [UuidKeyUser::class, UserKey::UUID],
    'ulid' => [UlidKeyUser::class, UserKey::ULID],
    'other string key' => [CodeKeyUser::class, UserKey::STRING],
    'model that cannot be loaded' => ['App\\Models\\Missing', UserKey::INT],
]);

it('lets the config choose the type when the model cannot tell', function () {
    config(['lir-kit.user_model' => Lir\Kit\Tests\TestUser::class, 'lir-kit.user_key' => UserKey::UUID]);

    expect(UserKey::type())->toBe(UserKey::UUID);

    config(['lir-kit.user_key' => 'bukan-tipe']);

    expect(UserKey::type())->toBe(UserKey::INT);
});

it('stores user references as integers when users.id is a number', function () {
    expect(Schema::getColumnType(config('lir-kit.tables.preferences'), 'user_id'))->toBe('integer')
        ->and(Schema::getColumnType(config('lir-kit.tables.user_sessions'), 'user_id'))->toBe('integer');
});

it('still reads the user reference back as a string', function () {
    UserPreference::query()->create(['user_id' => 7, 'locale' => 'id']);

    expect(UserPreference::query()->firstOrFail()->user_id)->toBe('7');
});
