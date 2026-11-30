<?php

namespace Lir\Kit\Exceptions;

use RuntimeException;

/**
 * Signing in through the provider did not work. The message is for the person; `reason` is for the log.
 */
class SsoFailed extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = '')
    {
        parent::__construct($message);
    }
}
