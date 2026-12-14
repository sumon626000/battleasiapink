<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FraudHold extends Model
{
    protected $table = 'fraud_holds';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
