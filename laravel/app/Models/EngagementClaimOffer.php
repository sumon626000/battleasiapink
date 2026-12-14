<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EngagementClaimOffer extends Model
{
    protected $table = 'engagement_claim_offers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bac_amount' => 'float', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean'];
    }
}
