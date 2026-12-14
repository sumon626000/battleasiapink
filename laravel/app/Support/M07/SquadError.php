<?php

namespace App\Support\M07;

use RuntimeException;

/** Module 07 — business-rule failure with an HTTP status + machine code (rendered by the M07 controllers). */
class SquadError extends RuntimeException
{
    public function __construct(string $message, public int $status = 422, public string $codeKey = 'invalid')
    {
        parent::__construct($message);
    }
}
