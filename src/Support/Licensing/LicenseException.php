<?php

namespace Lir\Kit\Support\Licensing;

use RuntimeException;

/**
 * Ada yang salah saat mengaktifkan atau memeriksa lisensi; pesannya bisa ditampilkan ke pengguna apa adanya.
 */
class LicenseException extends RuntimeException {}
