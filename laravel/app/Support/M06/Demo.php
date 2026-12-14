<?php

namespace App\Support\M06;

use App\Models\User;

/** Module 06 — demo players (seeded `@battleasia.demo` accounts) are excluded from real financial reports. */
class Demo
{
    private static ?array $ids = null;

    /** @return list<int> */
    public static function userIds(): array
    {
        if (self::$ids === null) {
            self::$ids = User::where('email', 'like', '%@battleasia.demo')->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        return self::$ids;
    }
}
