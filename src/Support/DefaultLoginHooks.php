<?php

namespace Lir\Kit\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Features;
use Lir\Kit\Services\AuditTrail;
use Lir\Kit\Services\SessionTracker;
use Throwable;

/**
 * Perilaku bila aplikasi belum bind LoginHooks sendiri: akun mana pun boleh menerima kode kecuali menyatakan nonaktif
 * (method isActive()), tidak ada faktor kedua yang diminta, dan entri audit masuk ke log audit anti-ubah (AuditTrail),
 * atau ke log aplikasi bila tabelnya belum ada.
 */
class DefaultLoginHooks implements LoginHooks
{
    public function canReceiveCode(Authenticatable $user): bool
    {
        return AccountStatus::allows($user);
    }

    public function sessionConflict(Authenticatable $user): ?array
    {
        // Null kecuali aturan satu sesi berlaku untuk orang ini dan ia sedang masuk di tempat lain.
        return app(SessionTracker::class)->conflictFor($user);
    }

    public function requiresSecondFactor(Authenticatable $user): bool
    {
        return false;
    }

    public function signedIn(Authenticatable $user): void {}

    public function recordLogin(string $event, ?Authenticatable $user, ?string $identifier, ?string $detail): void
    {
        app(SessionTracker::class)->record($event, $user, $identifier, $detail);
    }

    public function audit(string $action, ?Authenticatable $actor, mixed $before = null, mixed $after = null): void
    {
        if (! Features::enabled(Features::AUDIT)) {
            Log::info("lir-kit: {$action}", ['actor' => $actor?->getAuthIdentifier(), 'before' => $before, 'after' => $after]);

            return;
        }

        try {
            app(AuditTrail::class)->log($action, $actor, $before, $after);
        } catch (Throwable $e) {
            // Tabel audit mungkin belum ada (migrasi belum jalan): jangan merusak aksinya, cukup tulis satu baris di log.
            Log::info("lir-kit: {$action}", ['actor' => $actor?->getAuthIdentifier(), 'before' => $before, 'after' => $after, 'audit_error' => $e->getMessage()]);
        }
    }
}
