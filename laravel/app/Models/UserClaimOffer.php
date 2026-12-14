<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserClaimOffer extends Model
{
    protected $table = 'user_claim_offers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime'];
    }
}
