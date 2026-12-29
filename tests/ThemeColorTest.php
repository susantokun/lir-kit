<?php

use Illuminate\Support\Facades\Gate;
use Lir\Kit\Console\InstallCommand;
use Lir\Kit\LirKit;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Setting;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Services\LoginCodeEmail;
use Lir\Kit\Support\ThemeColor;
use Lir\Kit\Tests\TestUser;

function colorAdmin(bool $allowed = true): TestUser
{
    config(['lir-kit.register_gate' => false]);
    $user = TestUser::query()->create(['name' => 'Pengelola', 'email' => 'warna@contoh.co.id']);

    if ($allowed) {
        Gate::define('lir-kit.manage', fn ($u) => $u->is($user));
    }

    return $user;
}

it('accepts presets, hex codes and default, and nothing that could break out of CSS', function (mixed $value, ?string $expected) {
    expect(ThemeColor::normalize($value))->toBe($expected);
})->with([
    'preset' => ['Blue', 'blue'],
    'hex' => ['#0EA5E9', '#0ea5e9'],
    'default' => ['default', 'default'],
    'short hex' => ['#fff', null],
    'css injection' => ['#000000;}body{display:none', null],
    'trailing newline' => ["#000000\n}", null],
    'unknown name' => ['pelangi', null],
    'not text' => [['blue'], null],
]);

it('keeps the design settings closed without the ability', function () {
    $user = colorAdmin(false);

    $this->actingAs($user)->getJson('/lir-kit/design')->assertForbidden();
    $this->actingAs($user)->putJson('/lir-kit/design', ['color' => 'blue'])->assertForbidden();

    expect(Setting::query()->whereKey('design')->exists())->toBeFalse();
});

it('uses the color set at installation until the administrator chooses another', function () {
    config(['lir-kit.design.color' => 'green']);
    $user = colorAdmin();

    expect(LirKit::site()['design']['color'])->toBe('green');

    $this->actingAs($user)->putJson('/lir-kit/design', ['color' => '#0EA5E9'])->assertOk()
        ->assertJsonPath('design.color', '#0ea5e9')->assertJsonPath('chosen.color', '#0ea5e9')->assertJsonPath('installed.color', 'green');
    expect(LirKit::design()['color'])->toBe('#0ea5e9')
        ->and(AuditLog::query()->where('action', 'ubah_desain')->count())->toBe(1);

    $this->actingAs($user)->putJson('/lir-kit/design', ['color' => ''])->assertOk()->assertJsonPath('design.color', 'green');
});

it('lets the administrator go back to the application\'s own colors', function () {
    config(['lir-kit.design.color' => 'green']);

    $this->actingAs(colorAdmin())->putJson('/lir-kit/design', ['color' => 'default'])->assertOk()->assertJsonPath('design.color', null);

    expect(LirKit::design()['color'])->toBeNull();
});

it('keeps the saved color when a request does not send one', function () {
    $user = colorAdmin();
    $this->actingAs($user)->putJson('/lir-kit/design', ['color' => 'rose'])->assertOk();

    $this->actingAs($user)->putJson('/lir-kit/design', [])->assertOk()->assertJsonPath('design.color', 'rose');
});

it('refuses a color it does not accept', function () {
    $this->actingAs(colorAdmin())->putJson('/lir-kit/design', ['color' => 'red;}'])
        ->assertUnprocessable()->assertJsonValidationErrors('color');
});

it('colors the emails the same way, and keeps the old accent without a color', function (?string $configured, string $accent) {
    config(['lir-kit.design.color' => $configured]);

    expect(app(LoginCodeEmail::class)->render('Budi', '123456', 10)['accent'])->toBe($accent);
})->with([
    'nothing set' => [null, '#2563eb'],
    'preset' => ['green', '#15803d'],
    'hex' => ['#0ea5e9', '#0ea5e9'],
    'typo' => ['hijauu', '#2563eb'],
]);

it('writes the color chosen at installation into the config, old or new', function (string $contents) {
    $updated = InstallCommand::applyColorToConfig($contents, 'Violet');
    $config = eval(str_replace('<?php', '', $updated));

    expect($config['design']['color'])->toBe('violet')
        ->and(substr_count($updated, "'design' => ["))->toBe(1)
        ->and(substr_count($updated, "env('LIR_THEME_COLOR'"))->toBe(1);
})->with([
    'the shipped config' => [fn () => file_get_contents(__DIR__.'/../config/lir-kit.php')],
    'a design group without the color' => ["<?php\n\nreturn [\n    'design' => [\n    ],\n    'guard' => 'web',\n];\n"],
    'published before designs existed' => ["<?php\n\nreturn [\n    'guard' => 'web',\n];\n"],
]);

it('stops the installer on a color it does not accept, before changing anything', function () {
    $this->artisan('lir-kit:install', ['--color' => 'pelangi', '--all' => true])->assertFailed();
});

it('leaves every setting empty until someone sets it, so existing pages keep their look', function () {
    expect(LirKit::design())->toBe(array_fill_keys(DesignSettings::keys(), null));
});

it('saves every design setting and keeps the ones not sent', function () {
    $user = colorAdmin();
    $all = array_map(fn (array $values) => $values[1], DesignSettings::OPTIONS);

    $this->actingAs($user)->putJson('/lir-kit/design', $all)->assertOk();
    $this->actingAs($user)->putJson('/lir-kit/design', ['radius' => 'large'])->assertOk();

    expect(LirKit::design())->toEqual(array_merge($all, ['color' => null, 'radius' => 'large']));
});

it('refuses a value a setting does not offer', function (string $key) {
    $this->actingAs(colorAdmin())->putJson('/lir-kit/design', [$key => 'url(javascript:x)'])
        ->assertUnprocessable()->assertJsonValidationErrors($key);
})->with(fn () => array_keys(DesignSettings::OPTIONS));

it('lets the administrator override an installation setting and go back to it', function () {
    config(['lir-kit.design' => ['auth_layout' => 'centered', 'radius' => 'bukan-pilihan']]);
    $user = colorAdmin();

    expect(LirKit::design())->toMatchArray(['auth_layout' => 'centered', 'radius' => null, 'color' => null]);

    $this->actingAs($user)->putJson('/lir-kit/design', ['auth_layout' => 'split'])->assertOk()->assertJsonPath('design.auth_layout', 'split');
    $this->actingAs($user)->putJson('/lir-kit/design', ['auth_layout' => ''])->assertOk()->assertJsonPath('design.auth_layout', 'centered');
});

it('keeps the design to superadmins once it has an ability of its own', function () {
    config(['lir-kit.design_ability' => 'lir-kit.design', 'lir-kit.register_gate' => false]);
    $access = app(Access::class);
    Gate::define('lir-kit.design', fn ($user) => app(Access::class)->allows($user, 'lir-kit.design'));
    Gate::define('lir-kit.manage', fn ($user) => app(Access::class)->allows($user, 'lir-kit.manage'));

    $role = Role::query()->create(['key' => 'admin', 'name' => 'Admin']);
    $access->syncPermissions($role, ['lir-kit.manage']);
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $access->syncRoles($admin->id, [$role->id]);
    $super = TestUser::query()->create(['name' => 'Super', 'email' => 'super@contoh.co.id']);
    $access->syncRoles($super->id, [$access->superadminRole()->id]);

    $this->actingAs($admin)->getJson('/lir-kit/design')->assertForbidden();
    $this->actingAs($admin)->putJson('/lir-kit/design', ['color' => 'blue'])->assertForbidden();
    $this->actingAs($super)->getJson('/lir-kit/design')->assertOk();

    expect(LirKit::permissions($admin))->not->toContain('lir-kit.design')
        ->and(LirKit::permissions($super))->toContain('lir-kit.design');
});

it('lets the design page follow the settings ability when it has none of its own', function () {
    $access = app(Access::class);
    $role = Role::query()->create(['key' => 'admin', 'name' => 'Admin']);
    $access->syncPermissions($role, ['lir-kit.manage']);
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $access->syncRoles($admin->id, [$role->id]);

    expect(LirKit::permissions($admin))->toContain('lir-kit.design');
});

it('accepts the named theme presets and colors emails with them', function (string $preset) {
    expect(ThemeColor::normalize($preset))->toBe($preset)
        ->and(ThemeColor::hex($preset))->toMatch('/\A#[0-9a-f]{6}\z/');
})->with(['health', 'finance', 'education', 'construction', 'culinary', 'logistics', 'creative', 'batik', 'ocean', 'sunset', 'gold', 'hacker', 'programmer', 'sap']);

it('offers the same presets with the same light colors on both sides', function () {
    $script = (string) file_get_contents(dirname(__DIR__).'/resources/js/theme-color.ts');
    preg_match_all("/^\s+(\w+): preset\('([^']+)', '(#[0-9a-f]{6})'/m", $script, $matches);

    expect(array_combine($matches[1], $matches[3]))->toBe(ThemeColor::PRESETS)
        ->and(array_combine($matches[1], $matches[2]))->toBe(ThemeColor::LABELS);
});

it('reads a design saved before the background and card settings existed', function () {
    Setting::query()->create(['key' => 'design', 'value' => ['color' => 'teal', 'radius' => 'large']]);

    expect(LirKit::design())->toMatchArray(['color' => 'teal', 'radius' => 'large', 'background' => null, 'card_style' => null]);
});

it('saves the page background and card style', function () {
    $user = colorAdmin();

    $this->actingAs($user)->putJson('/lir-kit/design', ['background' => 'kawung', 'card_style' => 'glass'])
        ->assertOk()
        ->assertJsonPath('design.background', 'kawung')
        ->assertJsonPath('design.card_style', 'glass');
});

it('saves the themes for technical teams with their own backgrounds and cards', function (array $theme) {
    $this->actingAs(colorAdmin())->putJson('/lir-kit/design', $theme)->assertOk();

    expect(LirKit::design())->toMatchArray($theme);
})->with([
    'hacker' => [['color' => 'hacker', 'font' => 'mono', 'background' => 'binary', 'auth_background' => 'binary']],
    'programmer' => [['color' => 'programmer', 'font' => 'mono', 'background' => 'code', 'auth_background' => 'code']],
    'sap signature' => [['color' => 'sap', 'font' => 'system', 'background' => 'window', 'card_style' => 'titled', 'auth_background' => 'abap']],
]);

it('offers the same design values on the settings page as the server accepts', function (string $key) {
    $script = (string) file_get_contents(dirname(__DIR__).'/resources/js/design-options.tsx');
    preg_match('/^  '.$key.': \[$(.*?)^  \],$/ms', $script, $section);
    preg_match_all("/value: '([\w-]+)'/", $section[1] ?? '', $matches);

    expect($matches[1])->toEqualCanonicalizing(DesignSettings::OPTIONS[$key]);
})->with(['background', 'card_style', 'auth_layout', 'auth_background']);
