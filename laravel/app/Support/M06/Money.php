<?php

namespace App\Support\M06;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/** Module 06 — money formatting / rounding / user-local time helpers. BAC has 2 decimals everywhere. */
class Money
{
    public static function r(float $n): float
    {
        return round($n + 0.0, 2);
    }

    public static function bac(float|int|string|null $n): string
    {
        return number_format((float) $n, 2).' BAC';
    }

    public static function fiat(?float $n, string $code, int $decimals = 2): string
    {
        return $n === null ? '—' : number_format($n, $decimals).' '.$code;
    }

    public static function tz(?User $u): string
    {
        $tz = $u?->timezone ?: (string) Settings::get('core.default_timezone', 'Asia/Dhaka');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC';
    }

    public static function locale(?User $u): string
    {
        return $u?->language ?: (string) Settings::get('core.default_locale', 'en');
    }

    /** "13 Dec 2026, 18:30 (Asia/Dhaka)" in the user's timezone. */
    public static function when(?Carbon $at, ?User $u): string
    {
        if (! $at) {
            return '—';
        }
        $tz = self::tz($u);

        return $at->copy()->setTimezone($tz)->format('d M Y, H:i').' ('.$tz.')';
    }

    public static function ref(string $kind, int|string $id): string
    {
        $p = ['deposit' => 'DEP', 'withdrawal' => 'WDR', 'transfer' => 'TRF', 'order' => 'ORD', 'balance' => 'BAL', 'hold' => 'HLD'][$kind] ?? 'TXN';

        return $p.'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }
}
