<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\EmailChange;
use Lir\Kit\Services\EmailChanges;

/**
 * Permintaan ganti email milik orang yang sedang masuk (halaman Profil): lihat, minta, kirim ulang, batalkan.
 */
class EmailChangeController extends Controller
{
    public function __construct(private EmailChanges $changes, private UserDirectory $users) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->state($this->user($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! EmailChanges::enabled()) {
            abort(404);
        }

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($this->users->table(), 'email')->ignore($user->getKey(), $user->getKeyName())],
        ], [
            'email.unique' => __('Email itu sudah dipakai akun lain.'),
        ]);

        $email = trim($data['email']);

        if (strcasecmp($email, (string) $user->getAttribute('email')) === 0) {
            throw ValidationException::withMessages(['email' => __('Itu sudah email akun Anda.')]);
        }

        $this->changes->request($user, $email);

        return response()->json($this->state($user), 201);
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->changes->resend($user)) {
            throw ValidationException::withMessages(['email' => __('Tidak ada penggantian email yang sedang menunggu.')]);
        }

        return response()->json($this->state($user));
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->changes->cancel($user);

        return response()->json($this->state($user));
    }

    /**
     * @return array{enabled: bool, pending: array{email: string, expires_at: string}|null}
     */
    private function state(Model $user): array
    {
        $change = EmailChanges::enabled() ? $this->changes->pending($user) : null;

        return [
            'enabled' => EmailChanges::enabled(),
            'pending' => $change instanceof EmailChange ? [
                'email' => $change->email,
                'expires_at' => $change->expires_at->toIso8601String(),
            ] : null,
        ];
    }

    private function user(Request $request): Model
    {
        $user = $this->users->find((string) $request->user()?->getAuthIdentifier());

        abort_if($user === null, 404);

        return $user;
    }
}
