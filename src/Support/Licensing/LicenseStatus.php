<?php

namespace Lir\Kit\Support\Licensing;

enum LicenseStatus: string
{
    case Unconfigured = 'unconfigured';
    case Missing = 'missing';
    case Invalid = 'invalid';
    case Active = 'active';
    case Grace = 'grace';
    case Expired = 'expired';
    case Revoked = 'revoked';
    case Rejected = 'rejected';

    /**
     * Penggunaan penuh hanya diizinkan selama lisensi aktif atau dalam masa tenggang.
     */
    public function isFullAccess(): bool
    {
        return $this === self::Active || $this === self::Grace;
    }
}
