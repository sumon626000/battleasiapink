<?php

namespace App\Support\M11\Suppliers;

final class SupplierResult
{
    private function __construct(public string $state, public string $message = '', public ?string $reference = null)
    {
    }

    public static function queued(string $message = 'Queued for manual fulfilment'): self
    {
        return new self('queued', $message);
    }

    public static function accepted(string $reference, string $message = 'Accepted by supplier'): self
    {
        return new self('accepted', $message, $reference);
    }

    public static function unavailable(string $message): self
    {
        return new self('unavailable', $message);
    }
}
