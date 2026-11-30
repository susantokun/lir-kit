<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\UsernameLogin;

/**
 * Your own username, for the profile page. Kept by the kit so the application's profile form needs no change.
 */
class UsernameController extends Controller
{
    public function __construct(private UsernameLogin $logins, private LoginHooks $hooks) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request));
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($this->logins->enabled(), 404);

        $user = $request->user();
        $request->merge(['username' => UsernameLogin::normalize($request->input('username'))]);
        $username = $request->validate(
            ['username' => ['required', ...$this->logins->rules($user)]],
            ['username.regex' => __('Username hanya boleh berisi huruf kecil, angka, titik, strip, dan garis bawah.')],
        )['username'];

        $before = $user->getAttribute($this->logins->column());
        $user->forceFill([$this->logins->column() => $username])->save();
        $this->hooks->audit('ubah_pengguna', $user, ['username' => $before], ['username' => $username]);

        return response()->json($this->payload($request));
    }

    /**
     * @return array{enabled: bool, username: ?string}
     */
    private function payload(Request $request): array
    {
        $enabled = $this->logins->enabled();

        return ['enabled' => $enabled, 'username' => $enabled ? $request->user()->getAttribute($this->logins->column()) : null];
    }
}
