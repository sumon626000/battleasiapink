<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 06 — append-only BAC-per-unit rate history (latest effective row = current rate). */
class WalletRateSnapshot extends Model
{
    protected $table = 'wallet_rate_snapshots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bac_per_unit' => 'float', 'effective_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
