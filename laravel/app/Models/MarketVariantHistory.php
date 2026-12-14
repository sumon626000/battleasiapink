<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Module 11 — marketplace: price / stock / discount history (append-only) */
class MarketVariantHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'market_variant_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'before' => 'array', 'after' => 'array', 'is_public' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('market_variant_history rows are append-only'));
        static::deleting(fn () => throw new LogicException('market_variant_history rows are append-only'));
    }
}
