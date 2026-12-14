<?php

namespace App\Support\M06;

use App\Models\CoinRate;
use App\Models\WalletCurrency;
use App\Models\WalletRateSnapshot;
use App\Support\Audit;
use Illuminate\Support\Carbon;

/**
 * Module 06 — currencies and BAC rates. A rate is "BAC per 1 unit of the currency" and lives in append-only
 * snapshots: the current rate is the newest snapshot whose effective_at <= now (so admins can schedule a change).
 * Rates never change silently: manual changes and optional auto-FX refreshes each write a snapshot + audit row.
 * The legacy `coin_rates` table (currency per 1 BAC, used by older clients) is kept in sync on every change.
 */
class Rates
{
    /** @var array<string, WalletRateSnapshot|null> */
    private static array $memo = [];

    public static function current(string $code, ?Carbon $at = null): ?WalletRateSnapshot
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }
        $key = $code.'@'.($at ? $at->timestamp : 'now');
        if (! $at && array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }
        $row = WalletRateSnapshot::where('currency_code', $code)
            ->where('effective_at', '<=', $at ?? now())
            ->orderByDesc('effective_at')->orderByDesc('id')->first();
        if (! $at) {
            self::$memo[$key] = $row;
        }

        return $row;
    }

    public static function forget(): void
    {
        self::$memo = [];
    }

    public static function currency(string $code): ?WalletCurrency
    {
        return WalletCurrency::where('code', strtoupper(trim($code)))->first();
    }

    /** Snapshot stored on every deposit / withdrawal. */
    public static function snapshot(?WalletRateSnapshot $r, ?WalletCurrency $c = null): ?array
    {
        if (! $r) {
            return null;
        }

        return [
            'snapshotId' => (string) $r->id,
            'currency' => $r->currency_code,
            'bacPerUnit' => (float) $r->bac_per_unit,
            'unitsPerBac' => (float) $r->bac_per_unit > 0 ? round(1 / (float) $r->bac_per_unit, 8) : null,
            'source' => $r->source,
            'effectiveAt' => $r->effective_at?->toIso8601String(),
            'decimals' => $c ? (int) $c->decimals : 2,
            'symbol' => $c?->symbol,
        ];
    }

    /**
     * Record a new rate. Returns the snapshot. Audited. Mirrors into coin_rates (legacy) when effective now.
     */
    public static function set(string $code, float $bacPerUnit, ?Carbon $effectiveAt, string $reason, ?int $actorId, string $source = 'manual'): WalletRateSnapshot
    {
        $code = strtoupper(trim($code));
        $before = self::current($code);
        $row = WalletRateSnapshot::create([
            'currency_code' => $code,
            'bac_per_unit' => round($bacPerUnit, 8),
            'source' => $source,
            'effective_at' => $effectiveAt ?? now(),
            'created_by' => $actorId,
            'reason' => mb_substr($reason, 0, 255),
        ]);
        self::forget();
        if ($row->effective_at->lte(now())) {
            self::mirrorLegacy($code, $bacPerUnit);
        }
        Audit::log($actorId, 'wallet.rate_set', 'wallet_rate', (string) $row->id,
            $before ? ['currency' => $code, 'bacPerUnit' => (float) $before->bac_per_unit] : [],
            ['currency' => $code, 'bacPerUnit' => (float) $row->bac_per_unit, 'effectiveAt' => $row->effective_at->toIso8601String(), 'source' => $source],
            $reason);

        return $row;
    }

    /** Keep the legacy coin_rates row (currency per 1 BAC) aligned with the current rate. */
    public static function mirrorLegacy(string $code, float $bacPerUnit): void
    {
        if ($bacPerUnit <= 0) {
            return;
        }
        $perBac = round(1 / $bacPerUnit, 4);
        $rows = CoinRate::where('currency', $code)->get();
        if ($rows->isEmpty()) {
            $cur = self::currency($code);
            $region = strtolower((string) (($cur?->countries ?: [])[0] ?? 'global'));
            CoinRate::create(['region' => $region, 'currency' => $code, 'rate' => $perBac, 'is_active' => (bool) ($cur?->enabled ?? true)]);

            return;
        }
        foreach ($rows as $r) {
            $r->rate = $perBac;
            $r->save();
        }
    }

    /** Round a fiat amount to the currency's decimals. */
    public static function roundFiat(float $amount, ?WalletCurrency $c): float
    {
        return round($amount, $c ? max(0, min(8, (int) $c->decimals)) : 2);
    }

    public static function serializeCurrency(WalletCurrency $c, bool $admin = false): array
    {
        $r = self::current($c->code);
        $next = WalletRateSnapshot::where('currency_code', $c->code)->where('effective_at', '>', now())->orderBy('effective_at')->first();
        $out = [
            'id' => (string) $c->id,
            'code' => $c->code,
            'name' => $c->name,
            'symbol' => $c->symbol,
            'decimals' => (int) $c->decimals,
            'countries' => $c->countries ?: [],
            'enabled' => (bool) $c->enabled,
            'bacPerUnit' => $r ? (float) $r->bac_per_unit : null,
            'unitsPerBac' => $r && (float) $r->bac_per_unit > 0 ? round(1 / (float) $r->bac_per_unit, 8) : null,
            'rateUpdatedAt' => $r?->effective_at?->toIso8601String(),
            'rateSource' => $r?->source,
        ];
        if ($admin) {
            $out += [
                'autoRate' => (bool) $c->auto_rate,
                'sort' => (int) $c->sort,
                'isDemo' => (bool) $c->is_demo,
                'scheduled' => $next ? ['bacPerUnit' => (float) $next->bac_per_unit, 'effectiveAt' => $next->effective_at->toIso8601String()] : null,
            ];
        }

        return $out;
    }
}
