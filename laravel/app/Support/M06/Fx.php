<?php

namespace App\Support\M06;

use App\Models\WalletCurrency;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Module 06 — OPTIONAL automatic FX refresh. Off by default; runs only when `wallet.fx_auto_refresh` is on AND a
 * source URL is set, and only for currencies flagged `auto_rate`. The base currency rate (BAC per base unit) is never
 * auto-changed. The source must return JSON `{"rates": {"USD": 0.0082, ...}}` = units of each currency per 1 base
 * unit (open.er-api.com / exchangerate.host format). A move larger than `fx_max_change_percent` is skipped and
 * logged — rates never change silently: every applied change is a snapshot (source=auto) + audit row.
 */
class Fx
{
    /** @return array{ran:bool, applied:array, skipped:array, error?:string} */
    public static function refresh(bool $force = false): array
    {
        $res = ['ran' => false, 'applied' => [], 'skipped' => []];
        $url = trim((string) Settings::get('wallet.fx_source_url', ''));
        if (! Settings::get('wallet.fx_auto_refresh', false) || $url === '') {
            return $res + ['error' => 'Auto refresh is off or no source URL is configured'];
        }
        $every = max(15, (int) Settings::get('wallet.fx_refresh_minutes', 60));
        if (! $force && Cache::has('m06:fx:last')) {
            return $res;
        }
        Cache::put('m06:fx:last', now()->toIso8601String(), now()->addMinutes($every));
        $res['ran'] = true;
        $base = strtoupper((string) Settings::get('wallet.base_currency', 'BDT'));
        $baseRate = Rates::current($base);
        if (! $baseRate || (float) $baseRate->bac_per_unit <= 0) {
            return $res + ['error' => 'Set a manual rate for the base currency '.$base.' first'];
        }
        try {
            $json = Http::timeout(10)->acceptJson()->get($url)->throw()->json();
        } catch (\Throwable $e) {
            Log::warning('m06 fx refresh failed', ['error' => $e->getMessage()]);

            return $res + ['error' => 'FX source unavailable'];
        }
        $rates = (array) ($json['rates'] ?? $json['conversion_rates'] ?? []);
        $maxMove = (float) Settings::get('wallet.fx_max_change_percent', 10);
        foreach (WalletCurrency::where('auto_rate', true)->where('enabled', true)->where('code', '!=', $base)->get() as $c) {
            $perBase = (float) ($rates[$c->code] ?? 0);
            if ($perBase <= 0) {
                $res['skipped'][] = ['currency' => $c->code, 'why' => 'missing in source'];

                continue;
            }
            $new = round((float) $baseRate->bac_per_unit / $perBase, 8);
            $cur = Rates::current($c->code);
            if ($cur && (float) $cur->bac_per_unit > 0) {
                $move = abs($new - (float) $cur->bac_per_unit) / (float) $cur->bac_per_unit * 100;
                if ($move < 0.0001) {
                    continue;
                }
                if ($move > $maxMove) {
                    $res['skipped'][] = ['currency' => $c->code, 'why' => 'change '.round($move, 2).'% exceeds '.$maxMove.'%'];

                    continue;
                }
            }
            Rates::set($c->code, $new, null, 'Auto FX refresh', null, 'auto');
            $res['applied'][] = ['currency' => $c->code, 'bacPerUnit' => $new];
        }

        return $res;
    }
}
