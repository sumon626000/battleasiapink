<?php

namespace App\Http\Controllers\Api\M19;

use Illuminate\Http\JsonResponse;

trait Responds
{
    protected function ok($data = null, int $code = 200, array $extra = []): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data] + $extra, $code);
    }

    protected function fail(string $message, int $code = 422, array $errors = [], ?string $reason = null): JsonResponse
    {
        $body = ['status' => false, 'message' => $message];
        if ($errors) {
            $body['errors'] = $errors;
        }
        if ($reason) {
            $body['code'] = $reason;
        }

        return response()->json($body, $code);
    }

    protected function reason($request, bool $required = true): ?string
    {
        $r = trim((string) $request->input('reason', ''));

        return $r === '' && $required ? null : mb_substr($r, 0, 500);
    }
}
