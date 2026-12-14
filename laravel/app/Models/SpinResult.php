<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class SpinResult extends Model
{
    protected $table = 'spin_results';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['segment' => 'array', 'wheel' => 'array', 'reward_amount' => 'float', 'segment_index' => 'integer', 'is_demo' => 'boolean'];
    }
}
