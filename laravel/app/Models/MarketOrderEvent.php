<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Module 11 — marketplace: order timeline (append-only) */
class MarketOrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'market_order_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'before' => 'array', 'after' => 'array', 'is_public' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('market_order_events rows are append-only'));
        static::deleting(fn () => throw new LogicException('market_order_events rows are append-only'));
    }
}
