<?php

namespace App\Support\M20;

use Illuminate\Database\Query\Builder as QB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 20 — one definition of "demo data" for every report.
 *  - demo users:   email ends with @battleasia.demo (DemoPlayersSeeder / all module demo seeders)
 *  - demo matches: room_id starts with DEMO-
 *  - demo rows:    is_demo = true on module tables
 * Analytics, the command center and fraud views exclude all three unless "include demo" is on.
 */
class Demo
{
    public const USER_EMAIL_LIKE = '%@battleasia.demo';

    /** @var array<string,bool> */
    private static array $cols = [];

    public static function hasFlag(string $table): bool
    {
        return self::$cols[$table] ??= Schema::hasTable($table) && Schema::hasColumn($table, 'is_demo');
    }

    /** Exclude rows whose user column points at a demo user (subquery; portable). */
    public static function excludeUsers($q, string $userCol, bool $include = false)
    {
        if ($include) {
            return $q;
        }

        return $q->where(function ($w) use ($userCol) {
            $w->whereNull($userCol)->orWhereNotIn($userCol, function (QB $s) {
                $s->select('id')->from('users')->where('email', 'like', self::USER_EMAIL_LIKE);
            });
        });
    }

    /** Exclude is_demo rows when the table has the flag. $col may be qualified ("t.is_demo"). */
    public static function excludeFlag($q, string $table, bool $include = false, ?string $col = null)
    {
        if ($include || ! self::hasFlag($table)) {
            return $q;
        }
        $c = $col ?? $table.'.is_demo';

        return $q->where(fn ($w) => $w->whereNull($c)->orWhere($c, false));
    }

    /** Both filters at once (the usual case). */
    public static function exclude($q, string $table, string $userCol = 'user_id', bool $include = false)
    {
        self::excludeFlag($q, $table, $include);

        return $userCol === '' ? $q : self::excludeUsers($q, $table.'.'.$userCol, $include);
    }

    public static function excludeMatches($q, bool $include = false, string $col = 'matches.room_id')
    {
        if ($include) {
            return $q;
        }

        return $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, 'not like', 'DEMO-%'));
    }

    public static function isDemoEmail(?string $email): bool
    {
        return $email !== null && str_ends_with(strtolower($email), '@battleasia.demo');
    }
}
