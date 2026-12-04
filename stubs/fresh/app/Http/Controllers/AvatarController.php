<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The profile photo. Kept on the private disk and served through a route to signed-in people.
 */
class AvatarController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $user = $request->user();
        $this->forget($user);
        $user->forceFill(['avatar_path' => $data['avatar']->store('avatars', 'local')])->save();

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->forget($user);
        $user->forceFill(['avatar_path' => null])->save();

        return back();
    }

    public function show(User $user): StreamedResponse
    {
        abort_if($user->avatar_path === null || ! Storage::disk('local')->exists($user->avatar_path), 404);

        return Storage::disk('local')->response($user->avatar_path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function forget(User $user): void
    {
        if ($user->avatar_path !== null) {
            Storage::disk('local')->delete($user->avatar_path);
        }
    }
}
