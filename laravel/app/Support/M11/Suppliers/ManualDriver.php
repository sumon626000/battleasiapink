<?php

namespace App\Support\M11\Suppliers;

use App\Models\MarketOrderItem;
use App\Models\MarketSupplier;

/** Staff buy / top up by hand and record the supplier reference + proof in the fulfilment desk. */
final class ManualDriver implements SupplierDriver
{
    public function key(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Manual (staff fulfil by hand)';
    }

    public function credentialFields(): array
    {
        return [];
    }

    public function dispatch(MarketOrderItem $item, MarketSupplier $supplier, array $credentials): SupplierResult
    {
        return SupplierResult::queued();
    }
}
