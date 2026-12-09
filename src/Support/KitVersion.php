<?php

namespace Lir\Kit\Support;

use Composer\InstalledVersions;

/**
 * Versi kit yang dipasang Composer, untuk dibandingkan perintah update dan pemeriksaan kesiapan.
 */
class KitVersion
{
    public const PACKAGE = 'susantokun/lir-kit';

    /**
     * "1.0.0" untuk rilis; branch membawa commit-nya, mis. "dev-main@919a895", agar dua checkout berbeda.
     */
    public static function current(): string
    {
        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled(self::PACKAGE)) {
            return 'dev';
        }

        $version = (string) InstalledVersions::getPrettyVersion(self::PACKAGE);
        $reference = (string) InstalledVersions::getReference(self::PACKAGE);

        if (self::release($version) !== null) {
            return self::release($version);
        }

        return $reference === '' ? $version : $version.'@'.substr($reference, 0, 7);
    }

    /**
     * Nomor rilis dari "v1.0.0" atau "1.0.0"; null untuk lainnya (branch, nilai kosong).
     */
    public static function release(?string $version): ?string
    {
        return $version !== null && preg_match('/^v?(\d+\.\d+\.\d+)$/', trim($version), $match) === 1 ? $match[1] : null;
    }
}
