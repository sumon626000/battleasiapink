<?php

namespace App\Support\M19;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Module 19 — reads only the TAIL of the newest Laravel log file (bounded bytes, never the whole file) and counts
 * ERROR+ entries by time. Headlines are truncated and scrubbed of tokens/emails/secrets before leaving this class.
 */
class LogScanner
{
    private const LEVELS = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR'];

    public static function scan(int $maxBytes = 1048576): array
    {
        $file = self::newestLog();
        $out = ['file' => $file ? basename($file) : null, 'bytesScanned' => 0, 'errorsLastHour' => 0, 'errorsLast24h' => 0,
            'warningsLastHour' => 0, 'windowStart' => null, 'recent' => [], 'byLevel' => []];
        if (! $file) {
            return $out;
        }
        try {
            $size = (int) filesize($file);
            $fh = fopen($file, 'rb');
            if (! $fh) {
                return $out;
            }
            $start = max(0, $size - $maxBytes);
            fseek($fh, $start);
            $chunk = (string) stream_get_contents($fh, $maxBytes);
            fclose($fh);
            $out['bytesScanned'] = strlen($chunk);
            if ($start > 0) { // drop the partial first line
                $nl = strpos($chunk, "\n");
                $chunk = $nl === false ? '' : substr($chunk, $nl + 1);
            }
            $tz = (string) config('app.timezone', 'UTC');
            $hourAgo = now()->subHour();
            $dayAgo = now()->subDay();
            $recent = [];
            if (preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\]\s+[\w-]+\.([A-Z]+):\s?(.*)$/m', $chunk, $m, PREG_SET_ORDER)) {
                foreach ($m as $i => $row) {
                    if ($i === 0) {
                        $out['windowStart'] = self::when($row[1], $tz)?->toIso8601String();
                    }
                    $level = $row[2];
                    $at = self::when($row[1], $tz);
                    if (! $at) {
                        continue;
                    }
                    if ($level === 'WARNING' && $at->gte($hourAgo)) {
                        $out['warningsLastHour']++;
                    }
                    if (! in_array($level, self::LEVELS, true)) {
                        continue;
                    }
                    if ($at->gte($dayAgo)) {
                        $out['errorsLast24h']++;
                        $out['byLevel'][$level] = ($out['byLevel'][$level] ?? 0) + 1;
                    }
                    if ($at->gte($hourAgo)) {
                        $out['errorsLastHour']++;
                    }
                    $recent[] = ['at' => $at->toIso8601String(), 'level' => $level, 'message' => self::scrub($row[3])];
                }
            }
            $out['recent'] = array_slice(array_reverse($recent), 0, 8);
        } catch (Throwable) {
        }

        return $out;
    }

    private static function newestLog(): ?string
    {
        $files = glob(storage_path('logs/*.log')) ?: [];
        $best = null;
        $bestT = 0;
        foreach ($files as $f) {
            $t = (int) @filemtime($f);
            if ($t > $bestT) {
                $bestT = $t;
                $best = $f;
            }
        }

        return $best;
    }

    private static function when(string $s, string $tz): ?Carbon
    {
        try {
            return Carbon::parse(str_replace('T', ' ', $s), $tz);
        } catch (Throwable) {
            return null;
        }
    }

    /** First line only, max 220 chars, secrets/tokens/emails/paths masked. */
    public static function scrub(string $msg): string
    {
        $msg = trim(strtok($msg, "\n") ?: '');
        $msg = preg_replace('/\{"(exception|userId)".*$/', '', $msg) ?? $msg;               // context json tail
        $msg = preg_replace('/eyJ[\w-]+\.[\w-]+\.[\w-]+/', '[jwt]', $msg) ?? $msg;
        $msg = preg_replace('/(bearer|token|password|passwd|pwd|secret|api[_-]?key|otp|pin)(["\'\s:=]+)[^\s,"\'&]+/i', '$1$2***', $msg) ?? $msg;
        $msg = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[email]', $msg) ?? $msg;
        $msg = preg_replace('/\b[a-f0-9]{32,}\b/i', '[hex]', $msg) ?? $msg;
        $msg = str_replace(base_path(), '', $msg);

        return mb_substr($msg, 0, 220);
    }
}
