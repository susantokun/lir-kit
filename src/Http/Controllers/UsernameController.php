<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Services\UserPhone;
use Lir\Kit\Services\UserProfile;

/**
 * Your own username, phone number, birth date, gender and biography, for the profile page. Kept by the kit so the
 * application's profile form needs no change.
 */
class UsernameController extends Controller
{
    /** What a person writes about themselves; the status and its reason are an administrator's. */
    private const OWN_PROFILE = ['birthday', 'gender', 'biodata'];

    public function __construct(private UsernameLogin $logins, private UserPhone $phones, private UserProfile $profile, private LoginHooks $hooks) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request));
    }

    public function update(Request $request): JsonResponse
    {
        // Each field is changed only when it is sent; a request with neither is about the username.
        $phone = $this->phones->enabled() && $request->has('phone');
        $profile = array_values(array_filter($this->ownProfile(), fn (string $column) => $request->has($column)));
        $username = $this->logins->enabled() && ($request->has('username') || (! $phone && $profile === []));
        abort_unless($username || $phone || $profile !== [], 404);

        $user = $request->user();
        $rules = [];

        if ($username) {
            $request->merge(['username' => UsernameLogin::normalize($request->input('username'))]);
            $rules['username'] = ['required', ...$this->logins->rules($user)];
        }

        if ($phone) {
            $rules['phone'] = $this->phones->rules();
        }

        $rules += Arr::only($this->profile->rules($request->all(), $user), $profile);

        $data = $request->validate($rules, [
            'username.regex' => __('Username hanya boleh berisi huruf kecil, angka, titik, strip, dan garis bawah.'),
            'phone.regex' => __('Nomor telepon berisi 6-30 angka, boleh diawali + dan diberi spasi, strip, atau kurung.'),
        ]);

        $changes = [];

        if ($username) {
            $changes[$this->logins->column()] = $data['username'];
        }

        if ($phone) {
            $changes[$this->phones->column()] = $data['phone'] ?? null;
        }

        $changes += $this->profile->attributes(Arr::only($data, $profile));

        $before = array_map(fn (string $column) => $user->getAttribute($column), array_combine(array_keys($changes), array_keys($changes)));
        $user->forceFill($changes)->save();
        $this->hooks->audit('ubah_pengguna', $user, $before, $changes);

        return response()->json($this->payload($request));
    }

    /**
     * @return list<string> the profile fields this application keeps
     */
    private function ownProfile(): array
    {
        return array_values(array_filter(self::OWN_PROFILE, fn (string $column) => $this->profile->has($column)));
    }

    /**
     * `profile` holds only the fields the application keeps; null when it keeps none.
     *
     * @return array{enabled: bool, username: ?string, phone_enabled: bool, phone: ?string, profile: ?array<string, mixed>}
     */
    private function payload(Request $request): array
    {
        $enabled = $this->logins->enabled();

        return [
            'enabled' => $enabled,
            'username' => $enabled ? $request->user()->getAttribute($this->logins->column()) : null,
            'phone_enabled' => $this->phones->enabled(),
            'phone' => $this->phones->of($request->user()),
            'profile' => $this->ownProfile() === [] ? null : Arr::only($this->profile->present($request->user()), $this->ownProfile()),
        ];
    }
}
