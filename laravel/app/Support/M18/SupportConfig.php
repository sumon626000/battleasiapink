<?php

namespace App\Support\M18;

use App\Support\Settings;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Module 18 — settings helpers (categories, priorities, SLA math with optional business hours). */
final class SupportConfig
{
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const STATUSES = ['new', 'open', 'assigned', 'in_progress', 'waiting_user', 'escalated', 'resolved', 'closed', 'reopened'];

    /** Statuses in which the ticket is still "active" (counts toward open limits, SLA). */
    public const ACTIVE = ['new', 'open', 'assigned', 'in_progress', 'waiting_user', 'escalated', 'reopened'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return Settings::get('support.'.$key, $default);
    }

    /** @return array<int, array{key:string,label:string,default_priority:string,enabled:bool}> */
    public static function categories(bool $enabledOnly = false): array
    {
        $out = [];
        foreach ((array) self::get('categories', []) as $c) {
            $c = (array) $c;
            $key = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($c['key'] ?? '')));
            if ($key === '') {
                continue;
            }
            $row = [
                'key' => $key,
                'label' => (string) ($c['label'] ?? ucfirst($key)),
                'default_priority' => in_array($c['default_priority'] ?? '', self::PRIORITIES, true) ? $c['default_priority'] : 'normal',
                'enabled' => (bool) ($c['enabled'] ?? true),
            ];
            if (! $enabledOnly || $row['enabled']) {
                $out[] = $row;
            }
        }
        if (! $out) {
            $out[] = ['key' => 'technical', 'label' => 'Technical problem', 'default_priority' => 'normal', 'enabled' => true];
        }

        return $out;
    }

    public static function category(string $key): ?array
    {
        foreach (self::categories() as $c) {
            if ($c['key'] === $key) {
                return $c;
            }
        }

        return null;
    }

    public static function categoryLabel(?string $key): string
    {
        return self::category((string) $key)['label'] ?? ucfirst((string) $key ?: 'General');
    }

    public static function priorityLabel(string $p): string
    {
        return (string) (((array) self::get('priority_labels', []))[$p] ?? ucfirst($p));
    }

    public static function statusLabel(string $s): string
    {
        return [
            'new' => 'New', 'open' => 'Open', 'assigned' => 'Assigned', 'in_progress' => 'In progress',
            'waiting_user' => 'Waiting for you', 'escalated' => 'Escalated', 'resolved' => 'Resolved',
            'closed' => 'Closed', 'reopened' => 'Reopened',
        ][$s] ?? ucfirst(str_replace('_', ' ', $s));
    }

    public static function targetMinutes(string $kind, string $priority): int
    {
        $key = $kind === 'resolution' ? 'sla_resolution_minutes' : 'sla_first_response_minutes';
        $map = (array) self::get($key, []);
        $fallback = $kind === 'resolution' ? 2880 : 480;

        return max(1, (int) ($map[$priority] ?? $map['normal'] ?? $fallback));
    }

    public static function humanMinutes(int $m): string
    {
        if ($m < 60) {
            return $m.' min';
        }
        if ($m < 1440) {
            $h = round($m / 60, 1);

            return rtrim(rtrim((string) $h, '0'), '.').' hour'.($h == 1 ? '' : 's');
        }
        $d = round($m / 1440, 1);

        return rtrim(rtrim((string) $d, '0'), '.').' day'.($d == 1 ? '' : 's');
    }

    /** Adds SLA minutes to $from, counting only business hours when enabled. */
    public static function addSlaMinutes(CarbonInterface $from, int $minutes): Carbon
    {
        $from = Carbon::instance($from);
        if (! self::get('business_hours_enabled', false)) {
            return $from->copy()->addMinutes($minutes);
        }
        $bh = (array) self::get('business_hours', []);
        $tz = (string) ($bh['timezone'] ?? 'Asia/Dhaka');
        try {
            $cursor = $from->copy()->setTimezone($tz);
        } catch (\Throwable) {
            return $from->copy()->addMinutes($minutes);
        }
        $days = array_map('intval', (array) ($bh['days'] ?? [1, 2, 3, 4, 5, 6, 7]));
        [$sh, $sm] = array_map('intval', explode(':', (string) ($bh['start'] ?? '00:00')) + [0, 0]);
        [$eh, $em] = array_map('intval', explode(':', (string) ($bh['end'] ?? '23:59')) + [0, 0]);
        if (! $days || ($eh * 60 + $em) <= ($sh * 60 + $sm)) {
            return $from->copy()->addMinutes($minutes);
        }
        $left = $minutes;
        for ($i = 0; $i < 400 && $left > 0; $i++) {
            $dayStart = $cursor->copy()->setTime($sh, $sm);
            $dayEnd = $cursor->copy()->setTime($eh, $em);
            if (in_array($cursor->dayOfWeekIso, $days, true) && $cursor->lt($dayEnd)) {
                $start = $cursor->lt($dayStart) ? $dayStart : $cursor;
                $avail = (int) floor($start->diffInMinutes($dayEnd, true));
                if ($avail >= $left) {
                    return $start->copy()->addMinutes($left)->setTimezone(config('app.timezone', 'UTC'));
                }
                $left -= $avail;
            }
            $cursor = $cursor->copy()->addDay()->setTime(0, 0);
        }

        return $from->copy()->addMinutes($minutes);
    }

    /** Plain-text sanitizer for user / staff message bodies (no HTML is ever stored). */
    public static function clean(?string $text, int $max): string
    {
        $t = strip_tags((string) $text);
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = strip_tags($t);
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
        $t = preg_replace("/\r\n?/", "\n", $t) ?? '';
        $t = preg_replace("/\n{4,}/", "\n\n\n", $t) ?? '';

        return mb_substr(trim($t), 0, $max);
    }
}
