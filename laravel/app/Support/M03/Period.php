<?php

namespace App\Support\M03;

use App\Support\Settings;
use Carbon\Carbon;
use Throwable;

/** Module 03 — reset windows (daily / weekly / milestone) in the configured missions timezone. */
class Period
{
    public const DAYS = ['monday' => Carbon::MONDAY, 'tuesday' => Carbon::TUESDAY, 'wednesday' => Carbon::WEDNESDAY,
        'thursday' => Carbon::THURSDAY, 'friday' => Carbon::FRIDAY, 'saturday' => Carbon::SATURDAY, 'sunday' => Carbon::SUNDAY];

    public static function tz(): string
    {
        $tz = (string) (Settings::get('missions.timezone') ?: Settings::get('core.default_timezone') ?: 'Asia/Dhaka');
        try {
            new \DateTimeZone($tz);

            return $tz;
        } catch (Throwable) {
            return 'UTC';
        }
    }

    private static function appTz(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    /** [start, end, key] of the current day window (app timezone Carbon instances). */
    public static function day(?Carbon $at = null): array
    {
        $local = ($at ? $at->copy() : Carbon::now())->setTimezone(self::tz());
        $start = $local->copy()->startOfDay();

        return [$start->copy()->setTimezone(self::appTz()), $start->copy()->addDay()->setTimezone(self::appTz()), 'd:'.$start->toDateString()];
    }

    public static function week(?Carbon $at = null): array
    {
        $local = ($at ? $at->copy() : Carbon::now())->setTimezone(self::tz());
        $startDay = self::DAYS[(string) Settings::get('missions.week_start', 'monday')] ?? Carbon::MONDAY;
        $start = $local->copy()->startOfDay();
        while ($start->dayOfWeek !== $startDay) {
            $start->subDay();
        }

        return [$start->copy()->setTimezone(self::appTz()), $start->copy()->addWeek()->setTimezone(self::appTz()), 'w:'.$start->toDateString()];
    }

    /** Window for a mission category. Milestones are lifetime: start = null, end = null, key 'all'. */
    public static function forCategory(string $category, ?Carbon $at = null): array
    {
        return match ($category) {
            'daily' => self::day($at),
            'weekly' => self::week($at),
            default => [null, null, 'all'],
        };
    }
}
