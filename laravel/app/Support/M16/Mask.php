<?php

namespace App\Support\M16;

/** Module 16 — display masking for contacts. */
class Mask
{
    public static function email(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email === '' ? '' : '***';
        }
        [$local, $domain] = explode('@', $email, 2);
        $keep = mb_strlen($local) <= 2 ? mb_substr($local, 0, 1) : mb_substr($local, 0, 2);

        return $keep.str_repeat('*', max(3, mb_strlen($local) - mb_strlen($keep) - 1)).mb_substr($local, -1).'@'.$domain;
    }

    public static function phone(string $cc, string $mobile): string
    {
        $cc = preg_replace('/\D/', '', $cc);
        $m = preg_replace('/\D/', '', $mobile);
        if ($m === '') {
            return '';
        }
        $tail = substr($m, -4);
        $head = substr($m, 0, 1);

        return trim(($cc !== '' ? "+{$cc} " : '').$head.str_repeat('*', max(3, strlen($m) - 5)).$tail);
    }
}
