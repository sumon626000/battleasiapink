<?php

namespace App\Support\M06;

use App\Models\BusinessWallet;
use App\Models\PaymentChannel;
use Illuminate\Support\Collection;

/** Module 06 — payment channel lookup + serialization (country / currency / network / limits / fees / ETA). */
class Channels
{
    /** Resolve a channel from an id, a code, a name or a legacy wallet_type ("bkash", "nagad", "crypto"). */
    public static function resolve(mixed $ref): ?PaymentChannel
    {
        $ref = trim((string) $ref);
        if ($ref === '') {
            return null;
        }
        if (ctype_digit($ref)) {
            $c = PaymentChannel::find((int) $ref);
            if ($c) {
                return $c;
            }
        }
        $lc = strtolower($ref);
        $byCode = PaymentChannel::whereRaw('LOWER(code) = ?', [$lc])->first();
        if ($byCode) {
            return $byCode;
        }
        $byName = PaymentChannel::whereRaw('LOWER(channel_name) = ?', [$lc])->first();
        if ($byName) {
            return $byName;
        }
        if (in_array($lc, ['crypto', 'usdt', 'trc20', 'usdt_trc20'], true)) {
            return PaymentChannel::where('kind', 'crypto')->orderBy('sort')->orderBy('id')->first();
        }

        return null;
    }

    public static function supports(PaymentChannel $c, string $direction): bool
    {
        $d = $c->direction ?: 'both';

        return $d === 'both' || $d === $direction;
    }

    public static function availableIn(PaymentChannel $c, ?string $country): bool
    {
        $list = array_map('strtoupper', (array) ($c->countries ?: []));

        return ! $list || ! $country || in_array(strtoupper($country), $list, true);
    }

    /** Enabled channels for a direction (+ optional country filter). */
    public static function list(string $direction, ?string $country = null, bool $includeDemo = true): Collection
    {
        return PaymentChannel::where('enabled', true)
            ->when(! $includeDemo, fn ($q) => $q->where('is_demo', false))
            ->orderBy('sort')->orderBy('id')->get()
            ->filter(fn ($c) => self::supports($c, $direction) && self::availableIn($c, $country))
            ->values();
    }

    public static function destination(PaymentChannel $c): ?BusinessWallet
    {
        return BusinessWallet::where('channel_id', $c->id)->where('enabled', true)->orderBy('id')->first();
    }

    public static function serialize(PaymentChannel $c, bool $withDestination = false, bool $admin = false): array
    {
        $out = [
            'id' => (string) $c->id,
            'code' => $c->code ?: strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string) $c->channel_name)),
            'name' => $c->channel_name,
            'channelName' => $c->channel_name,
            'channel_name' => $c->channel_name,
            'description' => $c->description,
            'icon' => $c->icon,
            'kind' => $c->kind ?: 'mobile',
            'direction' => $c->direction ?: 'both',
            'countries' => $c->countries ?: [],
            'currency' => $c->currency_code,
            'network' => $c->network,
            'minBac' => (float) $c->min_bac,
            'maxBac' => (float) $c->max_bac,
            'feeFixedBac' => (float) $c->fee_fixed_bac,
            'feePercent' => (float) $c->fee_percent,
            'estConfirmMinutes' => (int) $c->est_confirm_minutes,
            'warning' => $c->warning_text,
            'instructions' => $c->instructions,
        ];
        if ($withDestination) {
            $w = self::destination($c);
            $out['destination'] = $w ? ['address' => $w->wallet_address, 'qrCode' => $w->qr_code, 'currency' => $w->currency_type] : null;
        }
        if ($admin) {
            $out += ['enabled' => (bool) $c->enabled, 'sort' => (int) $c->sort, 'isDemo' => (bool) $c->is_demo,
                'createdAt' => $c->created_at?->toIso8601String(), 'updatedAt' => $c->updated_at?->toIso8601String()];
        }

        return $out;
    }
}
