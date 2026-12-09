<?php

namespace Lir\Kit\Services;

use Lir\Kit\Contracts\UserDirectory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\TenantInvitation;
use Lir\Kit\Notifications\TenantInvitationNotification;

/**
 * Undangan ke perusahaan: email dengan tautan yang kedaluwarsa. Tidak ada yang jadi anggota sebelum menerima. Email
 * yang sama dikirim, alamatnya sudah punya akun atau belum.
 */
class TenantInvitations
{
    public function days(): int
    {
        return max(1, (int) config('lir-kit.tenants.invite_days', 7));
    }

    /**
     * Menolak undangan begitu batas pengguna perusahaan habis: anggota (selain superadmin dan akun milik penerbit) dan
     * undangan yang masih terbuka untuk alamat lain.
     */
    public function guardSeat(Tenant $company, string $email): void
    {
        $visibility = app(SuperadminVisibility::class);
        $members = app(Tenancy::class)->members()->where('tenant_id', $company->getKey())->pluck('user_id')
            ->reject(fn ($id) => $visibility->holdsSuperadmin($id))->count();
        $pending = TenantInvitation::query()->where('tenant_id', $company->getKey())->where('email', '!=', $email)->where('expires_at', '>', now())->count();

        app(Subscription::class)->guardUserLimit($company, $members + $pending);
    }

    /**
     * Mengundang, atau mengirim tautan baru ke yang sudah diundang; tautan sebelumnya tidak berlaku lagi.
     */
    public function send(Tenant $company, string $email, string $level, ?Authenticatable $inviter = null): TenantInvitation
    {
        $token = Str::random(48);

        $invitation = TenantInvitation::query()->updateOrCreate(
            ['tenant_id' => $company->getKey(), 'email' => mb_strtolower(trim($email))],
            [
                'level' => $level,
                'token_hash' => hash('sha256', $token),
                'invited_by' => $inviter === null ? null : (string) $inviter->getAuthIdentifier(),
                'expires_at' => now()->addDays($this->days()),
            ],
        );

        Notification::route('mail', $invitation->email)->notify(new TenantInvitationNotification(
            route('lir-kit.invitation.show', $token),
            $company->name,
            $inviter?->name ?? null,
            $this->days(),
            app(DesignSettings::class)->mailAccent($company),
        ));

        $this->noticeAccount($invitation, $company);

        return $invitation;
    }

    /**
     * Yang sudah punya akun juga menemukan undangan di lonceng. Tautannya tetap hanya di email.
     */
    private function noticeAccount(TenantInvitation $invitation, Tenant $company): void
    {
        $user = app(UserDirectory::class)->query()->where('email', $invitation->email)->first();

        if ($user !== null) {
            app(Notifier::class)->send($user->getKey(), 'Undangan bergabung', 'Anda diundang ke :company. Buka tautan di email undangan untuk menerimanya.', null, ['company' => $company->name], 'invitation');
        }
    }
}
