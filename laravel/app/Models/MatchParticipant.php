<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchParticipant extends Model
{
    protected $table = 'match_participants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_fee' => 'float',
            'placement' => 'integer',
            'kills' => 'integer',
            'points' => 'integer',
            'ready' => 'boolean',
            'joined_at' => 'datetime',
            // Module 01
            'team_no' => 'integer',
            'identity_confirmed_at' => 'datetime',
        ];
    }

    public function match()
    {
        return $this->belongsTo(GameMatch::class, 'match_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
