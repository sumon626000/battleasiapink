<?php

namespace App\Support\M11;

use RuntimeException;

/** Module 11 — user-safe business error (HTTP status + machine code + optional field errors / extra payload). */
class MarketError extends RuntimeException
{
    public function __construct(string $message, public int $status = 422, public string $errorCode = 'invalid', public array $fields = [], public array $extra = [])
    {
        parent::__construct($message);
    }

    public function toResponse(): \Illuminate\Http\JsonResponse
    {
        $body = ['status' => false, 'message' => $this->getMessage(), 'code' => $this->errorCode] + $this->extra;
        if ($this->fields) {
            $body['errors'] = $this->fields;
        }

        return response()->json($body, $this->status);
    }
}
