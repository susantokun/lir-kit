<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Models\Role;
use Lir\Kit\Support\ClientInfo;

it('creates the tenant columns as numbers, like lir_tenants.id', function (string $table) {
    expect(Schema::getColumnType(config("lir-kit.tables.{$table}"), 'tenant_id'))->toBe('integer');
})->with(['menu', 'roles', 'audit_logs', 'api_tokens', 'webhooks']);

it('makes the role that holds everything the first one', function () {
    $first = DB::table(config('lir-kit.tables.roles'))->orderBy('id')->first();

    expect($first->id)->toBe(1)
        ->and($first->key)->toBe(Role::SUPERADMIN)
        ->and((bool) $first->is_system)->toBeTrue()
        ->and((int) $first->tenant_id)->toBe(0);
});

it('recognises a device without its version or language', function (string $agent, string $key) {
    expect(ClientInfo::deviceKey($agent))->toBe($key);
})->with([
    'chrome on windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', 'chrome|windows|komputer'],
    'an older chrome' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36', 'chrome|windows|komputer'],
    'safari on iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'safari|ios|ponsel'],
    'edge on mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36 Edg/130.0.0.0', 'edge|macos|komputer'],
]);
