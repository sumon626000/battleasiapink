<?php

namespace App\Support\M11\Suppliers;

use App\Models\MarketOrderItem;
use App\Models\MarketSupplier;

/**
 * Module 11 — supplier / top-up API adapter. A driver either:
 *  - returns SupplierResult::queued()   => the item stays in the manual fulfilment queue (nothing claimed as done);
 *  - returns SupplierResult::accepted() => the supplier took the order; a later callback/poll must confirm delivery;
 *  - returns SupplierResult::unavailable($why) => not configured / failed to reach; the item falls back to manual.
 * A driver must NEVER report delivery without a verifiable supplier reference. Only staff (or a signed callback, not
 * built yet) can mark an item delivered.
 */
interface SupplierDriver
{
    public function key(): string;

    public function label(): string;

    /** Field names this driver needs in the (encrypted) credentials blob — shown in admin as write-only inputs. */
    public function credentialFields(): array;

    public function dispatch(MarketOrderItem $item, MarketSupplier $supplier, array $credentials): SupplierResult;
}
