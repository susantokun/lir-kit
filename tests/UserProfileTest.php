<?php

use Illuminate\Auth\MustVerifyEmail as VerifiesEmail;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Lir\Kit\Services\UserProfile;
use Lir\Kit\Support\AccountStatus;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    (require __DIR__.'/../stubs/migrations/2026_07_04_000000_add_profile_to_users_table.php')->up();
    config(['lir-kit.profile.enabled' => true]);
    Gate::define('lir-kit.manage', fn () => true);

    $this->admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $this->other = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

function updateOther(array $data)
{
    return test()->actingAs(test()->admin)->putJson('/lir-kit/users/'.test()->other->id, $data + ['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
}

it('adds the profile columns', function () {
    expect(Schema::hasColumns('users', ['avatar', 'birthday', 'gender', 'biodata', 'status_reason', 'suspended_until']))->toBeTrue();
});

it('saves the profile and shows it again', function () {
    updateOther(['birthday' => '1990-05-17', 'gender' => 'female', 'biodata' => 'Halo', 'email_verified' => true])
        ->assertOk()
        ->assertJsonPath('data.birthday', '1990-05-17')
        ->assertJsonPath('data.gender', 'female')
        ->assertJsonPath('data.biodata', 'Halo')
        ->assertJsonPath('data.email_verified', true);
});

it('leaves fields that were not sent alone', function () {
    $this->other->forceFill(['biodata' => 'Tetap', 'email_verified_at' => now()])->save();

    updateOther([])->assertOk();

    expect($this->other->refresh()->biodata)->toBe('Tetap')
        ->and($this->other->email_verified_at)->not->toBeNull();
});

it('does not carry the old verification over to a new email', function (?bool $vouched, bool $verified) {
    Notification::fake();
    config(['lir-kit.user_model' => VerifiableTestUser::class]);
    $this->other->forceFill(['email_verified_at' => now()->subYear()])->save();

    updateOther(['email' => 'budi.baru@contoh.co.id'] + ($vouched === null ? [] : ['email_verified' => $vouched]))->assertOk();

    $person = VerifiableTestUser::query()->findOrFail($this->other->id);
    expect($person->email_verified_at !== null)->toBe($verified)
        ->and($person->email_verified_at === null || Carbon::parse($person->email_verified_at)->isToday())->toBeTrue();
    $verified
        ? Notification::assertNotSentTo($person, VerifyEmail::class)
        : Notification::assertSentTo($person, VerifyEmail::class);
})->with([
    'the admin vouches for it' => [true, true],
    'the box is left unticked' => [false, false],
    'an older screen that does not send it' => [null, false],
]);

it('keeps the verification when the email stays the same, written differently', function () {
    $this->other->forceFill(['email_verified_at' => now()->subYear()])->save();

    updateOther(['email' => 'Budi@Contoh.co.id', 'email_verified' => true])->assertOk();

    expect(Carbon::parse($this->other->refresh()->email_verified_at)->isToday())->toBeFalse();
});

it('asks for a reason when an account is switched off and clears it when it comes back', function () {
    updateOther(['status' => 'banned'])->assertJsonValidationErrors('status_reason');
    updateOther(['status' => 'banned', 'status_reason' => 'Melanggar aturan'])->assertOk()->assertJsonPath('data.status', 'banned');

    expect(AccountStatus::allows($this->other->refresh()))->toBeFalse();

    updateOther(['status' => 'active'])->assertOk()->assertJsonPath('data.status_reason', null);
});

it('asks until when an account is suspended', function () {
    updateOther(['status' => 'suspended', 'status_reason' => 'Cuti'])->assertJsonValidationErrors('suspended_until');
    updateOther(['status' => 'suspended', 'status_reason' => 'Cuti', 'suspended_until' => now()->addDay()->format('Y-m-d\TH:i')])->assertOk();

    expect(AccountStatus::blocks('suspended', $this->other->refresh()->suspended_until))->toBeTrue()
        ->and(AccountStatus::blocks('suspended', now()->subMinute()))->toBeFalse();
});

it('sets a password only when it is confirmed, and never your own', function () {
    updateOther(['password' => 'rahasia-sekali-9'])->assertJsonValidationErrors('password');
    updateOther(['password' => 'rahasia-sekali-9', 'password_confirmation' => 'rahasia-sekali-9'])->assertOk();

    expect(Hash::check('rahasia-sekali-9', $this->other->refresh()->password))->toBeTrue();

    $this->actingAs($this->admin)->putJson('/lir-kit/users/'.$this->admin->id, [
        'name' => 'Admin', 'email' => 'admin@contoh.co.id', 'password' => 'rahasia-sekali-9', 'password_confirmation' => 'rahasia-sekali-9',
    ])->assertJsonValidationErrors('user');
});

it('keeps another person photo behind the users screen', function () {
    Storage::fake('local');

    $this->actingAs($this->admin)
        ->postJson('/lir-kit/users/'.$this->other->id.'/avatar', ['avatar' => UploadedFile::fake()->image('foto.png')])
        ->assertOk();

    $path = $this->other->refresh()->avatar;
    Storage::disk('local')->assertExists($path);

    $this->actingAs($this->admin)->get('/lir-kit/users/'.$this->other->id.'/avatar')->assertOk();

    $this->actingAs($this->admin)->deleteJson('/lir-kit/users/'.$this->other->id.'/avatar')->assertOk();
    Storage::disk('local')->assertMissing($path);

    Gate::define('lir-kit.manage', fn () => false);
    $this->actingAs($this->admin)->get('/lir-kit/users/'.$this->other->id.'/avatar')->assertForbidden();
});

it('stays as before while profiles are off', function () {
    config(['lir-kit.profile.enabled' => false]);

    updateOther(['status' => 'banned'])->assertJsonValidationErrors('status');

    $this->actingAs($this->admin)->getJson('/lir-kit/users')->assertOk()
        ->assertJsonPath('supports_profile', null)
        ->assertJsonMissingPath('data.0.birthday');
});

it('lets people write their own profile, but not their status', function () {
    $this->actingAs($this->other)->getJson('/lir-kit/username')->assertOk()
        ->assertJsonPath('profile', ['birthday' => null, 'gender' => null, 'biodata' => null]);

    $this->actingAs($this->other)
        ->putJson('/lir-kit/username', ['birthday' => '1990-05-17', 'gender' => 'male', 'biodata' => 'Halo', 'status' => 'banned', 'status_reason' => 'x'])
        ->assertOk()
        ->assertJsonPath('profile.birthday', '1990-05-17')
        ->assertJsonPath('profile.gender', 'male');

    expect($this->other->refresh()->biodata)->toBe('Halo')
        ->and($this->other->status_reason)->toBeNull()
        ->and($this->other->status)->not->toBe('banned');

    $this->actingAs($this->other)->putJson('/lir-kit/username', ['birthday' => now()->addDay()->toDateString()])->assertUnprocessable();

    config(['lir-kit.profile.enabled' => false]);
    $this->actingAs($this->other)->putJson('/lir-kit/username', ['biodata' => 'Lagi'])->assertNotFound();
});

it('shares one profile service per request, so the users columns are read once', function () {
    expect(app(UserProfile::class))->toBe(app(UserProfile::class));
});

class VerifiableTestUser extends TestUser implements MustVerifyEmail
{
    use VerifiesEmail;
}
