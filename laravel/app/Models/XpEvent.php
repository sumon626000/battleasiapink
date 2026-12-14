<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foundation (M00): XP ledger row. Write through App\Support\Xp::award(). Never mixed with BAC. */
class XpEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'xp_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'amount' => 'integer'];
    }
}
