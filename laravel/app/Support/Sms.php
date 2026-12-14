<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 16 — pluggable SMS sender for OTPs. Driver + credentials come from the Settings Hub (`sms` module).
 *   log       : writes the message to laravel.log (development only — reported as unavailable in production)
 *   bulksmsbd : BulkSMSBD HTTP API (api_key + sender_id secret fields)
 */
class Sms
{
    public static function driver(): string
    {
        return (string) Settings::get('sms.driver', 'log');
    }

    /** Can the platform really deliver an SMS right now? */
    public static function available(): bool
    {
        $driver = self::driver();
        if ($driver === 'log') {
            return ! app()->isProduction();
        }
        if ($driver === 'bulksmsbd') {
            return Settings::get('sms.bulksmsbd_api_key', '') !== '' && Settings::get('sms.bulksmsbd_sender_id', '') !== '';
        }

        return false;
    }

    /** @return array{ok:bool,error?:string,driver:string} */
    public static function send(string $to, string $message): array
    {
        $driver = self::driver();
        $to = preg_replace('/\D/', '', $to);
        try {
            if ($driver === 'bulksmsbd') {
                $res = Http::timeout(10)->asForm()->post((string) Settings::get('sms.bulksmsbd_url', 'http://bulksmsbd.net/api/smsapi'), [
                    'api_key' => (string) Settings::get('sms.bulksmsbd_api_key', ''),
                    'senderid' => (string) Settings::get('sms.bulksmsbd_sender_id', ''),
                    'number' => $to,
                    'message' => $message,
                    'type' => 'text',
                ]);
                $body = $res->json() ?? [];
                // BulkSMSBD returns {"response_code":202,...} on success
                $ok = $res->successful() && (int) ($body['response_code'] ?? 0) === 202;
                if (! $ok) {
                    Log::warning('[sms] bulksmsbd send failed', ['status' => $res->status(), 'code' => $body['response_code'] ?? null]);
                }

                return ['ok' => $ok, 'driver' => $driver] + ($ok ? [] : ['error' => 'SMS provider rejected the message']);
            }
            // log driver (dev)
            Log::info("[sms] to={$to} message={$message}");

            return ['ok' => true, 'driver' => 'log'];
        } catch (Throwable $e) {
            Log::warning('[sms] send error: '.$e->getMessage());

            return ['ok' => false, 'driver' => $driver, 'error' => 'SMS provider unavailable'];
        }
    }
}
