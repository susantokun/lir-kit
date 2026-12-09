<?php

namespace Lir\Kit\Exceptions;

use RuntimeException;

/**
 * Masuk lewat penyedia tidak berhasil. Pesannya untuk orangnya; `reason` untuk log.
 */
class SsoFailed extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = '')
    {
        parent::__construct($message);
    }
}
