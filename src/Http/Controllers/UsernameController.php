<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Services\UserPhone;

/**
 * Your own username and phone number, for the profile page. Kept by the kit so the application's profile form needs
 * no change.
 */
class UsernameController extends Controller
{
    public function __construct(private UsernameLogin $logins, private UserPhone $phones, private LoginHooks $hooks) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request));
    }

    public function update(Request $request): JsonResponse
    {
        // Each field is changed only when it is sent; a request with neither is about the username.
        $phone = $this->phones->enabled() && $request->has('phone');
        $username = $this->logins->enabled() && ($request->has('username') || ! $phone);
        abort_unless($username || $phone, 404);

        $user = $request->user();
        $rules = [];

        if ($username) {
            $request->merge(['username' => UsernameLogin::normalize($request->input('username'))]);
            $rules['username'] = ['required', ...$this->logins->rules($user)];
        }

        if ($phone) {
            $rules['phone'] = $this->phones->rules();
        }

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

        $before = array_map(fn (string $column) => $user->getAttribute($column), array_combine(array_keys($changes), array_keys($changes)));
        $user->forceFill($changes)->save();
        $this->hooks->audit('ubah_pengguna', $user, $before, $changes);

        return response()->json($this->payload($request));
    }

    /**
     * @return array{enabled: bool, username: ?string, phone_enabled: bool, phone: ?string}
     */
    private function payload(Request $request): array
    {
        $enabled = $this->logins->enabled();

        return [
            'enabled' => $enabled,
            'username' => $enabled ? $request->user()->getAttribute($this->logins->column()) : null,
            'phone_enabled' => $this->phones->enabled(),
            'phone' => $this->phones->of($request->user()),
        ];
    }
}
