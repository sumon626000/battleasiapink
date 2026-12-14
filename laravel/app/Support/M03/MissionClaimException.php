<?php

namespace App\Support\M03;

use RuntimeException;

/** Refused mission claim / review action (HTTP status + machine code + extra payload for the client). */
class MissionClaimException extends RuntimeException
{
    public function __construct(string $message, public int $status = 409, public string $errorCode = 'refused', public array $extra = [])
    {
        parent::__construct($message);
    }

    public function toResponse(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['status' => false, 'message' => $this->getMessage(), 'code' => $this->errorCode] + $this->extra, $this->status);
    }
}
