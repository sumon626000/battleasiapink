<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchReport extends Model
{
    protected $table = 'match_reports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
