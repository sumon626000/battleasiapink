<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessWallet extends Model
{
    protected $table = 'business_wallets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
