<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — account_otps. */
class AccountOtp extends Model
{
    protected $table = 'account_otps';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
