<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Foundation (M00) — append-only audit trail.
 *
 *   Audit::log($adminId, 'settings.updated', 'module_settings', 'core', $before, $after, 'Raise limit for event');
 *
 * Captures request IP, user agent and a per-request correlation id automatically (X-Correlation-Id / X-Request-Id
 * header if sent, otherwise one generated uuid shared by every row written in the same request/command).
 * Values under sensitive keys (password, pin, secret, token, otp, ...) are masked before storage.
 */
class Audit
{
    private const SENSITIVE = '/(pass(word)?|pin|secret|token|otp|recovery|api[_-]?key|private|card|cvv|iban)/i';

    private static ?string $cliCorrelation = null;

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     * @param  array<string,mixed>  $meta
     */
    public static function log(
        ?int $actorId,
        string $action,
        ?string $entityType = null,
        ?string $entityId = null,
        array $before = [],
        array $after = [],
        ?string $reason = null,
        array $meta = []
    ): ?AuditLog {
        try {
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

            return AuditLog::create([
                'actor_id' => $actorId,
                'action' => Str::limit($action, 250, ''),
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'before' => $before === [] ? null : self::mask($before),
                'after' => $after === [] ? null : self::mask($after),
                'reason' => $reason !== null ? Str::limit($reason, 1000, '') : null,
                'meta' => $meta === [] ? null : self::mask($meta),
                'ip' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 500, '') : 'console',
                'correlation_id' => self::correlationId(),
            ]);
        } catch (Throwable $e) {
            // Auditing must never be silently lost: log loudly, but don't break the caller's business flow.
            Log::error('Audit::log failed', ['action' => $action, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** The correlation id shared by every audit row in the current request / console command. */
    public static function correlationId(): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return self::$cliCorrelation ??= (string) Str::uuid();
        }
        $request = request();
        $id = $request->attributes->get('correlationId');
        if (! $id) {
            $hdr = (string) ($request->header('X-Correlation-Id') ?: $request->header('X-Request-Id') ?: '');
            $id = preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $hdr) ? $hdr : (string) Str::uuid();
            $request->attributes->set('correlationId', $id);
        }

        return (string) $id;
    }

    /**
     * Mask sensitive values recursively (keeps keys so diffs still show *that* something changed).
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function mask(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match(self::SENSITIVE, $k)) {
                $out[$k] = ($v === null || $v === '') ? $v : '***';
            } elseif (is_array($v)) {
                $out[$k] = self::mask($v);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
