<?php

namespace App\Models;

use App\Support\Realtime;
use Illuminate\Database\Eloquent\Model;

class GameMatch extends Model
{
    protected $table = 'matches';

    protected $guarded = ['id'];

    /** Live match create/update events to the game room + a broadcast. */
    protected static function booted(): void
    {
        static::created(function (GameMatch $m): void {
            $payload = ['id' => (string) $m->id, 'gameId' => (string) $m->game_id, 'matchName' => $m->match_name, 'status' => $m->status];
            Realtime::toRoom('game:'.$m->game_id, 'match-created', $payload);
            Realtime::broadcast('match-created', $payload);
        });
        static::updated(function (GameMatch $m): void {
            $payload = ['id' => (string) $m->id, 'gameId' => (string) $m->game_id, 'matchName' => $m->match_name, 'status' => $m->status];
            Realtime::toRoom('game:'.$m->game_id, 'match-updated', $payload);
            Realtime::broadcast('match-updated', $payload);
        });
    }

    protected function casts(): array
    {
        return [
            'match_schedule' => 'datetime',
            'entry_fee' => 'float',
            'per_kill' => 'float',
            'platform_fee_percent' => 'float',
            'total_player' => 'integer',
            'total_kills' => 'integer',
            'result_screenshots' => 'array',
            'results' => 'array',
            'premium_only' => 'boolean',
            'winnings_distributed' => 'boolean',
            'entries_refunded' => 'boolean',
            // Module 01
            'room_release_minutes' => 'integer',
            'rules_override' => 'array',
            'ended_at' => 'datetime',
            'results_published_at' => 'datetime',
            'round_no' => 'integer',
        ];
    }

    public function game()
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    public function participants()
    {
        return $this->hasMany(MatchParticipant::class, 'match_id');
    }
}
