<?php

namespace App\Support\M11\Suppliers;

use App\Models\MarketOrderItem;
use App\Models\MarketSupplier;

/**
 * Placeholder for a real top-up / voucher supplier API (to be implemented once the client signs a supplier and
 * receives API documentation + credentials). Deliberately does NOT call anything and does NOT pretend success:
 * it reports "unavailable" so the item stays in the manual queue.
 */
final class HttpApiDriver implements SupplierDriver
{
    public function key(): string
    {
        return 'http_api';
    }

    public function label(): string
    {
        return 'Supplier HTTP API (not implemented — falls back to manual)';
    }

    public function credentialFields(): array
    {
        return ['api_key', 'api_secret', 'merchant_id'];
    }

    public function dispatch(MarketOrderItem $item, MarketSupplier $supplier, array $credentials): SupplierResult
    {
        if (! $credentials) {
            return SupplierResult::unavailable('Supplier '.$supplier->name.' has no API credentials; routed to the manual queue');
        }

        return SupplierResult::unavailable('The '.$supplier->name.' API integration is not built yet; routed to the manual queue');
    }
}
