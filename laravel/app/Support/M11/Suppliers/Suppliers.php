<?php

namespace App\Support\M11\Suppliers;

use App\Models\MarketOrderItem;
use App\Models\MarketSupplier;
use App\Support\M11\Catalog;
use App\Support\M11\Orders;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Driver registry + dispatch (called after the checkout transaction commits). */
final class Suppliers
{
    /** @var array<string, class-string<SupplierDriver>> */
    private static array $drivers = ['manual' => ManualDriver::class, 'http_api' => HttpApiDriver::class];

    public static function register(string $key, string $class): void
    {
        self::$drivers[$key] = $class;
    }

    public static function driver(string $key): SupplierDriver
    {
        $c = self::$drivers[$key] ?? ManualDriver::class;

        return new $c();
    }

    public static function list(): array
    {
        return array_values(array_map(function ($c) {
            $d = new $c();

            return ['key' => $d->key(), 'label' => $d->label(), 'credentialFields' => $d->credentialFields()];
        }, self::$drivers));
    }

    public static function credentials(MarketSupplier $s): array
    {
        if (! $s->credentials) {
            return [];
        }
        try {
            $v = json_decode(Crypt::decryptString($s->credentials), true);

            return is_array($v) ? $v : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** Try the supplier API for an item. Never throws; never marks delivered. */
    public static function dispatch(MarketOrderItem $item): void
    {
        if (! Catalog::s('supplier_api_enabled', false) || ! $item->supplier_id || $item->delivery_method !== 'supplier') {
            return;
        }
        try {
            $s = MarketSupplier::find($item->supplier_id);
            if (! $s || ! $s->is_active || $s->driver === 'manual') {
                return;
            }
            $res = self::driver($s->driver)->dispatch($item, $s, self::credentials($s));
            $order = \App\Models\MarketOrder::find($item->order_id);
            if ($order) {
                Orders::event($order, (int) $item->id, 'supplier_'.$res->state, null, null, null, 'system', $res->message, false,
                    ['supplier' => $s->code, 'reference' => $res->reference]);
            }
            if ($res->state === 'accepted' && $res->reference) {
                MarketOrderItem::whereKey($item->id)->update(['supplier_ref' => mb_substr($res->reference, 0, 120)]);
            }
        } catch (Throwable $e) {
            Log::warning('M11 supplier dispatch failed: '.$e->getMessage());
        }
    }
}
