<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 06 — suspicious-transaction hold on a withdrawal or transfer. */
class WalletHold extends Model
{
    protected $table = 'wallet_holds';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'reasons' => 'array', 'reviewed_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
