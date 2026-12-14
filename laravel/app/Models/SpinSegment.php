<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class SpinSegment extends Model
{
    protected $table = 'spin_segments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reward_amount' => 'float', 'reward_meta' => 'array', 'weight' => 'integer', 'active' => 'boolean', 'sort_order' => 'integer', 'is_demo' => 'boolean'];
    }
}
