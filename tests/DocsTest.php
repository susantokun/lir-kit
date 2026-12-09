<?php

use Illuminate\Support\Str;
use Lir\Kit\Models\Role;
use Lir\Kit\Services\Access;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

beforeAll(fn () => TestCase::$gate = true);
afterAll(fn () => TestCase::$gate = false);

/** Pengguna dengan satu peran yang memegang hak-hak ini. */
function docsUser(array $permissions): TestUser
{
    config(['lir-kit.users_ability' => 'lir-kit.users', 'lir-kit.roles_ability' => 'lir-kit.roles']);
    $access = app(Access::class);
    $role = Role::query()->create(['key' => 'peran', 'name' => 'Peran']);
    $access->syncPermissions($role, $permissions);
    $user = TestUser::query()->create(['name' => 'Orang', 'email' => 'orang@contoh.co.id']);
    $access->syncRoles($user->id, [$role->id]);

    return $user;
}

function docsSuperadmin(): TestUser
{
    $access = app(Access::class);
    $user = TestUser::query()->create(['name' => 'Super', 'email' => 'super@contoh.co.id']);
    $access->syncRoles($user->id, [$access->superadminRole()->id]);

    return $user;
}

it('is closed to guests and to people without the ability', function () {
    $this->getJson('/lir-kit/docs')->assertUnauthorized();
    $this->actingAs(TestUser::query()->create(['name' => 'Lain', 'email' => 'lain@contoh.test']))->getJson('/lir-kit/docs')->assertForbidden();
});

it('lists only the user guide and the changelog for someone with the docs ability', function () {
    $response = $this->actingAs($this->manager())->getJson('/lir-kit/docs')->assertOk();

    expect(array_column($response->json('topics'), 'slug'))->toBe(['panduan', 'changelog']);
});

it('keeps the developer guides closed to an admin, even by direct address', function () {
    $this->actingAs($this->manager());

    foreach (['cara-pakai', 'penerapan', 'env'] as $slug) {
        $this->getJson('/lir-kit/docs/'.$slug)->assertNotFound();
    }
});

it('opens the developer guides and the .env list for a superadmin', function () {
    $response = $this->actingAs(docsSuperadmin())->getJson('/lir-kit/docs')->assertOk();

    expect(array_column($response->json('topics'), 'slug'))->toBe(['panduan', 'changelog', 'cara-pakai', 'penerapan', 'env']);
    $this->getJson('/lir-kit/docs/env')->assertOk()->assertJsonPath('title', fn (string $title) => str_contains($title, 'LIR_'));
});

it('opens only the developer guide a superadmin gave the role, one permission per topic', function () {
    $user = docsUser(['lir-kit.docs.env']);

    $response = $this->actingAs($user)->getJson('/lir-kit/docs')->assertOk();

    expect(array_column($response->json('topics'), 'slug'))->toBe(['env']);
    $this->getJson('/lir-kit/docs/env')->assertOk();
    $this->getJson('/lir-kit/docs/cara-pakai')->assertNotFound();
    $this->getJson('/lir-kit/docs/penerapan')->assertNotFound();
    $this->getJson('/lir-kit/docs/panduan')->assertNotFound();
});

it('gives the user guide and the change history their own permissions once they are separated', function () {
    config(['lir-kit.docs_ability' => 'lir-kit.docs', 'lir-kit.changelog_ability' => 'lir-kit.changelog']);

    $this->actingAs(docsUser(['lir-kit.changelog']));
    expect(array_column($this->getJson('/lir-kit/docs')->assertOk()->json('topics'), 'slug'))->toBe(['changelog']);
    $this->getJson('/lir-kit/docs/panduan')->assertNotFound();
});

it('lets the change history follow the user guide permission until it gets its own', function () {
    config(['lir-kit.docs_ability' => 'lir-kit.docs', 'lir-kit.changelog_ability' => null]);

    $this->actingAs(docsUser(['lir-kit.docs']));

    expect(array_column($this->getJson('/lir-kit/docs')->assertOk()->json('topics'), 'slug'))->toBe(['panduan', 'changelog']);
});

it('hides the developer documentation permission from admins in the role editor', function () {
    $keys = fn (array $groups) => collect($groups)->flatMap(fn ($group) => array_column($group['permissions'], 'key'));

    $this->actingAs(docsUser(['lir-kit.manage', 'lir-kit.roles']))->getJson('/lir-kit/roles')->assertOk();
    expect($keys($this->getJson('/lir-kit/roles')->json('groups'))->intersect(['lir-kit.docs.usage', 'lir-kit.docs.setup', 'lir-kit.docs.env'])->all())->toBe([]);

    $this->actingAs(docsSuperadmin());
    expect($keys($this->getJson('/lir-kit/roles')->json('groups')))->toContain('lir-kit.docs.usage', 'lir-kit.docs.setup', 'lir-kit.docs.env');
});

it('documents every LIR_ variable that the config reads from .env', function () {
    $config = (string) file_get_contents(dirname(__DIR__).'/config/lir-kit.php');
    preg_match_all('/env\(\'(LIR_[A-Z0-9_]+)\'/', $config, $matches);
    $documented = (string) file_get_contents(dirname(__DIR__).'/docs/PENGATURAN_ENV.md');

    expect($matches[1])->not->toBeEmpty();

    foreach (array_unique($matches[1]) as $variable) {
        expect($documented)->toContain('`'.$variable.'`');
    }
});

it('renders a guide to html with anchors and a table of contents', function () {
    $response = $this->actingAs($this->manager())->getJson('/lir-kit/docs/changelog')->assertOk();

    expect($response->json('html'))->toContain('<h2 id=')
        ->and($response->json('toc.0'))->toHaveKeys(['id', 'text', 'level']);
});

it('only opens guides from the list', function () {
    $this->actingAs($this->manager());

    $this->getJson('/lir-kit/docs/README')->assertNotFound();
    $this->getJson('/lir-kit/docs/..%2F..%2F.env')->assertNotFound();
});

it('strips raw html and unsafe links from the markdown', function () {
    $rendered = Str::markdown("# Judul\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))", ['html_input' => 'strip', 'allow_unsafe_links' => false]);

    expect($rendered)->not->toContain('<script')->not->toContain('javascript:');
});

it('never shows the word superadmin to other readers, in any topic they can open', function () {
    $this->actingAs(docsUser(['lir-kit.manage', 'lir-kit.docs.usage', 'lir-kit.docs.setup', 'lir-kit.docs.env']));
    $topics = array_column($this->getJson('/lir-kit/docs')->assertOk()->json('topics'), 'slug');

    expect($topics)->toContain('panduan', 'changelog', 'cara-pakai', 'penerapan', 'env');

    foreach ($topics as $slug) {
        $html = (string) $this->getJson('/lir-kit/docs/'.$slug)->assertOk()->json('html');

        expect(stripos($html, 'superadmin'))->toBeFalse("Topik {$slug} masih menyebut superadmin.");
    }
});

it('shows the superadmin parts to a superadmin without the markers', function () {
    $this->actingAs(docsSuperadmin());

    $html = (string) $this->getJson('/lir-kit/docs/panduan')->assertOk()->json('html');

    expect($html)->toContain('Superadmin')->not->toContain('<!--')->not->toContain('superadmin:begin');
});

it('keeps the superadmin parts in the upgrade steps printed in the terminal, without the markers', function () {
    $steps = \Lir\Kit\Support\Changelog::upgradeSteps((string) file_get_contents(dirname(__DIR__).'/CHANGELOG.md'), '0.0.0');

    expect(implode("\n", $steps))->toContain('khusus superadmin')->not->toContain('<!--');
});
