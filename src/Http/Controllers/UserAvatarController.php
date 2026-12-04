<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\CompanyUsers;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\UserProfile;
use Lir\Kit\Support\UserPublicId;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The photo of another person, set from the Pengguna screen. Changing your own stays on the application's Profil page.
 */
class UserAvatarController extends Controller
{
    public function __construct(
        private UserDirectory $users,
        private UserProfile $profile,
        private UserPublicId $publicIds,
        private SuperadminVisibility $visibility,
        private LoginHooks $hooks,
        private CompanyUsers $companyUsers,
    ) {}

    public function show(Request $request, string $user): StreamedResponse
    {
        $model = $this->find($request, $user);
        $path = $this->profile->avatarPath($model);
        $disk = Storage::disk($this->profile->disk());

        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, string $user): JsonResponse
    {
        $model = $this->find($request, $user);
        $this->companyUsers->guardManageable($request->user(), $model->getKey());
        $data = $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        $this->profile->storeAvatar($model, $data['avatar']);
        $this->hooks->audit('ubah_foto_pengguna', $request->user(), null, ['email' => $model->getAttribute('email')]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, string $user): JsonResponse
    {
        $model = $this->find($request, $user);
        $this->companyUsers->guardManageable($request->user(), $model->getKey());

        $this->profile->removeAvatar($model);
        $this->hooks->audit('hapus_foto_pengguna', $request->user(), null, ['email' => $model->getAttribute('email')]);

        return response()->json(['ok' => true]);
    }

    private function find(Request $request, string $id): Model
    {
        Gate::authorize(Access::usersAbility());
        abort_if($this->profile->avatarColumn() === null, 404);

        $key = $this->publicIds->keyFor($id) ?? abort(404);
        abort_if($this->visibility->hidesUser($request->user(), $key), 404);
        abort_unless($this->companyUsers->belongs($key), 404);

        return $this->users->find($key) ?? abort(404);
    }
}
