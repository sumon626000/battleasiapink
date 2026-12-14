<?php

namespace App\Support\M20;

use App\Support\LiveStats;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Module 20 — reporting calendar. "A day" is a calendar day in the platform timezone (Settings `core.default_timezone`),
 * while timestamps are stored in the app timezone (UTC). SQL day bucketing shifts by the zone's current UTC offset —
 * portable expressions for MySQL and Postgres (the configured Asian zones have no DST).
 */
class Time
{
    public static function tz(): string
    {
        return LiveStats::timezone();
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz())->startOfDay();
    }

    /** Start of a local day as an app-timezone Carbon (for WHERE col >= ?). */
    public static function startOf(string $day): Carbon
    {
        return Carbon::parse($day, self::tz())->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
    }

    public static function endOf(string $day): Carbon
    {
        return Carbon::parse($day, self::tz())->endOfDay()->setTimezone(config('app.timezone', 'UTC'));
    }

    public static function offsetMinutes(): int
    {
        $appTz = config('app.timezone', 'UTC');
        $local = CarbonImmutable::now(self::tz())->getOffset();
        $app = CarbonImmutable::now($appTz)->getOffset();

        return intdiv($local - $app, 60);
    }

    /** SQL expression returning the local calendar date of a timestamp column. */
    public static function dayExpr(string $col): string
    {
        $m = self::offsetMinutes();
        $driver = DB::connection()->getDriverName();
        if ($m === 0) {
            return "DATE({$col})";
        }
        if ($driver === 'pgsql') {
            return "DATE({$col} + INTERVAL '{$m} minutes')";
        }
        if ($driver === 'sqlite') {
            return "DATE({$col}, '{$m} minutes')";
        }

        return "DATE(DATE_ADD({$col}, INTERVAL {$m} MINUTE))";
    }

    /** Bucket key for a Y-m-d day at a granularity: day => Y-m-d, week => Monday Y-m-d, month => Y-m-01. */
    public static function bucket(string $day, string $gran): string
    {
        $d = CarbonImmutable::parse($day);

        return match ($gran) {
            'week' => $d->startOfWeek(Carbon::MONDAY)->toDateString(),
            'month' => $d->startOfMonth()->toDateString(),
            default => $d->toDateString(),
        };
    }

    /** @return list<string> every day from..to inclusive (Y-m-d) */
    public static function days(string $from, string $to): array
    {
        $out = [];
        $d = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        while ($d->lte($end)) {
            $out[] = $d->toDateString();
            $d = $d->addDay();
        }

        return $out;
    }

    /** DB date value -> Y-m-d string (drivers return strings or DateTime). */
    public static function ymd(mixed $v): string
    {
        return substr((string) $v, 0, 10);
    }
}
