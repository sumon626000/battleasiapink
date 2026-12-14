<?php

namespace App\Support\M12;

use RuntimeException;

/** Module 12 — user-safe error with an HTTP status and a machine-readable code. */
class CoverError extends RuntimeException
{
    public function __construct(string $message, public int $status = 422, public string $key = 'error')
    {
        parent::__construct($message);
    }
}
