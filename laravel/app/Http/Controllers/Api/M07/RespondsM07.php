<?php

namespace App\Http\Controllers\Api\M07;

use App\Models\User;
use App\Support\M07\SquadError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 07 — shared JSON helpers ({status,data} / {status:false,message,code,errors}). */
trait RespondsM07
{
    protected function ok(mixed $data = null, int $status = 200, ?string $message = null): JsonResponse
    {
        $body = ['status' => true, 'data' => $data];
        if ($message) {
            $body['message'] = $message;
        }

        return response()->json($body, $status);
    }

    protected function fail(string $message, int $status = 422, string $code = 'invalid', array $errors = [], array $headers = []): JsonResponse
    {
        $body = ['status' => false, 'message' => $message, 'code' => $code];
        if ($errors) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status, $headers);
    }

    protected function failSquad(SquadError $e): JsonResponse
    {
        return $this->fail($e->getMessage(), $e->status, $e->codeKey);
    }

    protected function authUser(Request $request): User
    {
        return $request->attributes->get('authUser');
    }

    protected function pageParams(Request $request, int $default = 20, int $max = 50): array
    {
        $page = max(1, (int) $request->query('page', 1));
        $per = max(1, min($max, (int) $request->query('perPage', $default)));

        return [$page, $per];
    }
}
